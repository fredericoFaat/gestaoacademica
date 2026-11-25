<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace local_gestaoacademica\local\servicos;

/**
 * Perfil cognitivo por estudante: seletor, item do drill-down e parecer livre.
 *
 * A leitura do perfil (a régua da TRI, o traço e o estado de cada função e a
 * categoria — dificuldade prolongada, momentânea, inconclusiva ou sem
 * dificuldade) mora em `perfil_cognitivo`; aqui ficam o seletor de discentes, o
 * enunciado do item aberto no drill-down (`item()`, com a guarda do curso) e o
 * parecer de texto livre (`_neuro_parecer`). Não existe papel próprio nem
 * capability nova: a leitura usa as chaves dos relatórios por estudante e o
 * parecer, `local/gestaoacademica:manage`.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class neuro {
    /** Parecer técnico do perfil cognitivo de um estudante. */
    public const TABELA_PARECER = 'local_gestaoacademica_neuro_parecer';

    /** Entidade da trilha de auditoria do parecer. */
    public const ENTIDADE = 'neuro_parecer';

    /**
     * Estudantes que estão em alguma turma e têm tentativa finalizada de questionário.
     *
     * O relatório é por estudante do plugin: quem não está no snapshot de nenhuma
     * turma (`_turma.userids`) fica fora da lista, mesmo tendo respondido.
     *
     * @param int $limite máximo de linhas
     * @return array
     */
    public static function usuarios(int $limite = tentativas::LIMITE_USUARIOS, int $solicitante = 0): array {
        // Escopo antes do teto e na consulta (GA-05), como no de questionários.
        $turmaids = gestor::usuarios_em_turmas();
        if ($solicitante > 0) {
            $turmaids = array_values(array_filter(
                $turmaids,
                static fn(int $userid): bool => historico_discente::pode_ver($userid, $solicitante)
            ));
            if (!$turmaids) {
                return [];
            }
        }
        return tentativas::usuarios($limite, $turmaids);
    }

    /**
     * Enunciado e alternativas de um item do relatório, com a procedência.
     *
     * O `questionid` do drill-down não autoriza nada sozinho: a questão precisa
     * ter sido respondida **por aquele estudante** em tentativa finalizada, e o
     * chamador precisa lecionar o curso dela (ou responder pela unidade didática
     * vinculada a ele). Só
     * então o detalhe é servido, sem gabarito para quem não lê o banco (§14).
     *
     * @param int $estudanteid estudante do relatório
     * @param int $questionid questão do banco do Moodle
     * @param int $userid 0 usa o usuário da sessão
     * @return array
     */
    public static function item(int $estudanteid, int $questionid, int $userid = 0): array {
        $courseids = tentativas::cursos_da_questao($estudanteid, $questionid);
        if (!$courseids) {
            throw new \moodle_exception('erro_questao_fora_do_relatorio', 'local_gestaoacademica');
        }
        if (!self::pode_ver_cursos($courseids, $userid)) {
            throw new \moodle_exception('erro_questao_sem_permissao', 'local_gestaoacademica');
        }
        return classificador::questao($questionid, $userid);
    }

    /**
     * Indica se o usuário tem vínculo com algum dos cursos da resposta.
     *
     * É o vínculo ao **curso ou à atividade que originou o relatório**: gestão
     * vê tudo; docente do curso entra pelo papel de edição; e o docente
     * designado entra pelas unidades didáticas em vigor cujos vínculos apontam
     * para aquele curso.
     *
     * @param int[] $courseids cursos das tentativas com o item
     * @param int $userid 0 usa o usuário da sessão
     * @return bool
     */
    private static function pode_ver_cursos(array $courseids, int $userid = 0): bool {
        global $USER;

        $userid = $userid ?: (int) $USER->id;
        if ($userid <= 0) {
            return false;
        }
        // A gestão é conferida para o usuário pedido, não para a sessão: o helper
        // recebe `$userid` e a decisão precisa acompanhar (GA-02).
        if (
            \local_gestaoacademica\local\capabilities::can_for(
                \local_gestaoacademica\local\capabilities::MANAGE,
                $userid
            )
        ) {
            return true;
        }
        foreach ($courseids as $courseid) {
            $contexto = \context_course::instance((int) $courseid, IGNORE_MISSING);
            if ($contexto && has_capability('moodle/course:update', $contexto, $userid)) {
                return true;
            }
        }
        $unidades = docencias::unidades_em_vigor($userid);
        if (!$unidades) {
            return false;
        }
        return (bool) array_intersect($courseids, listas_presenca::cursos_das_unidades($unidades));
    }

    /**
     * Pareceres registrados para o estudante, do mais recente para o mais antigo.
     *
     * @param int $userid estudante
     * @return array
     */
    public static function pareceres(int $userid): array {
        global $DB;

        $sql = "SELECT p.id, p.parecer, p.data, p.timecreated, p.usermodified,
                       u.firstname, u.lastname, u.firstnamephonetic, u.lastnamephonetic,
                       u.middlename, u.alternatename
                  FROM {" . self::TABELA_PARECER . "} p
             LEFT JOIN {user} u ON u.id = p.usermodified
                 WHERE p.userid = :userid
              ORDER BY p.id DESC";
        $registros = $DB->get_records_sql($sql, ['userid' => $userid]);
        $removido = get_string('usuario_removido', 'local_gestaoacademica');

        $saida = [];
        foreach ($registros as $registro) {
            $autor = $registro->firstname === null ? $removido : fullname($registro);
            $saida[] = [
                'id' => (int) $registro->id,
                'parecer' => (string) $registro->parecer,
                'data' => (int) $registro->data,
                'timecreated' => (int) $registro->timecreated,
                'autor' => $autor,
            ];
        }
        return $saida;
    }

    /**
     * Grava um parecer do usuário da sessão sobre o relatório do estudante.
     *
     * @param array $payload corpo da requisição (`userid`, `parecer`, `data`)
     * @param int $autorid usuário da sessão
     * @return int id do parecer
     */
    public static function salvar_parecer(array $payload, int $autorid): int {
        global $DB;

        $userid = (int) ($payload['userid'] ?? 0);
        if ($userid <= 0 || !$DB->record_exists('user', ['id' => $userid, 'deleted' => 0])) {
            throw new \moodle_exception('erro_usuario_invalido', 'local_gestaoacademica');
        }
        $parecer = trim((string) ($payload['parecer'] ?? ''));
        if ($parecer === '') {
            throw new \moodle_exception('erro_parecer_obrigatorio', 'local_gestaoacademica');
        }
        $data = (int) ($payload['data'] ?? 0);
        if ($data <= 0) {
            $data = time();
        }
        // A data do parecer é só o dia escolhido: normaliza para a meia-noite.
        $data = usergetmidnight($data);

        $agora = time();
        $registro = (object) [
            'userid' => $userid,
            'parecer' => $parecer,
            'data' => $data,
            'usermodified' => $autorid,
            'timecreated' => $agora,
            'timemodified' => $agora,
        ];
        return (int) $DB->insert_record(self::TABELA_PARECER, $registro);
    }
}
