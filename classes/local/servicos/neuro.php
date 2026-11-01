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

defined('MOODLE_INTERNAL') || die();

/**
 * Relatório de neuroaprendizagem por estudante.
 *
 * O relatório sai das tentativas finalizadas dos questionários do Moodle
 * cruzadas com as funções cognitivas que o Classificador de itens avaliativos
 * ligou a cada questão (`classificador::TABELA`). Não existe papel próprio nem
 * capability nova: a leitura usa `local/gestaoacademica:view` e o parecer usa
 * `local/gestaoacademica:manage`, como o restante do plugin.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class neuro {
    /** Parecer técnico do relatório de neuroaprendizagem de um estudante. */
    public const TABELA_PARECER = 'local_gestaoacademica_neuro_parecer';

    /** Entidade da trilha de auditoria do parecer. */
    public const ENTIDADE = 'neuro_parecer';

    /**
     * Estudantes com pelo menos uma tentativa finalizada de questionário.
     *
     * @param int $limite máximo de linhas
     * @return array
     */
    public static function usuarios(int $limite = tentativas::LIMITE_USUARIOS): array {
        return tentativas::usuarios($limite);
    }

    /**
     * Relatório de um estudante: desempenho por função cognitiva, detalhe das
     * questões e série por tentativa.
     *
     * @param int $userid estudante consultado
     * @return array
     */
    public static function relatorio(int $userid): array {
        global $DB;

        $usuario = $DB->get_record('user', ['id' => $userid, 'deleted' => 0],
            'id, firstname, lastname, firstnamephonetic, lastnamephonetic, middlename, alternatename, username');
        if (!$usuario) {
            throw new \moodle_exception('erro_usuario_invalido', 'local_gestaoacademica');
        }

        $tentativas = tentativas::do_usuario($userid);
        $questoes = tentativas::questoes(array_column($tentativas, 'uid'));
        $funcoes = self::funcoes_por_questao(array_column($questoes, 'questionid'));

        $porfuncao = [];
        $detalhes = [];
        $serie = [];

        foreach ($tentativas as $tentativa) {
            $funcoesdatentativa = [];
            $resultados = [];
            foreach ($questoes as $questao) {
                if ((int) $questao['uid'] !== (int) $tentativa['uid']) {
                    continue;
                }
                $vinculadas = $funcoes[(int) $questao['questionid']] ?? [];
                if (!$vinculadas) {
                    continue;
                }
                $percentual = (float) $questao['maxmark'] > 0
                    ? round(((float) $questao['ganhos'] / (float) $questao['maxmark']) * 100)
                    : 0;
                $codigos = array_column($vinculadas, 'title');
                $resultados[] = [
                    'questionid' => (int) $questao['questionid'],
                    'questionname' => (string) $questao['questionname'],
                    'curso' => (string) $tentativa['curso'],
                    'quiz' => (string) $tentativa['quiz'],
                    'funcoes' => implode(', ', $codigos),
                    'percentual' => $percentual,
                ];
                foreach ($vinculadas as $funcao) {
                    $idfuncao = (int) $funcao['id'];
                    if (!isset($porfuncao[$idfuncao])) {
                        $porfuncao[$idfuncao] = [
                            'id' => $idfuncao,
                            'nome' => (string) $funcao['name'],
                            'codigo' => (string) $funcao['title'],
                            'ganhos' => 0.0,
                            'maximo' => 0.0,
                            'questoes' => 0,
                        ];
                    }
                    if (!isset($funcoesdatentativa[$idfuncao])) {
                        $funcoesdatentativa[$idfuncao] = [
                            'id' => $idfuncao,
                            'codigo' => (string) $funcao['title'],
                            'ganhos' => 0.0,
                            'maximo' => 0.0,
                            'questoes' => 0,
                        ];
                    }
                    $porfuncao[$idfuncao]['ganhos'] += (float) $questao['ganhos'];
                    $porfuncao[$idfuncao]['maximo'] += (float) $questao['maxmark'];
                    $porfuncao[$idfuncao]['questoes']++;
                    $funcoesdatentativa[$idfuncao]['ganhos'] += (float) $questao['ganhos'];
                    $funcoesdatentativa[$idfuncao]['maximo'] += (float) $questao['maxmark'];
                    $funcoesdatentativa[$idfuncao]['questoes']++;
                }
            }

            $detalhes[] = [
                'id' => (int) $tentativa['id'],
                'quiz' => (string) $tentativa['quiz'],
                'curso' => (string) $tentativa['curso'],
                'inicio' => (int) $tentativa['inicio'],
                'fim' => (int) $tentativa['timeconcluida'],
                'nota' => $tentativa['sumgrades'] === null ? null : (float) $tentativa['sumgrades'],
                'resultados' => $resultados,
            ];

            if ($funcoesdatentativa) {
                $serie[] = [
                    'tentativa' => (int) $tentativa['id'],
                    'quiz' => (string) $tentativa['quiz'],
                    'time' => (int) $tentativa['timeconcluida'],
                    'funcoes' => array_values(array_map(static function (array $dados): array {
                        return [
                            'id' => $dados['id'],
                            'codigo' => $dados['codigo'],
                            'percentual' => $dados['maximo'] > 0
                                ? round(($dados['ganhos'] / $dados['maximo']) * 100) : 0,
                            'questoes' => $dados['questoes'],
                        ];
                    }, $funcoesdatentativa)),
                ];
            }
        }

        $estatisticas = [];
        foreach ($porfuncao as $dados) {
            $estatisticas[] = [
                'id' => $dados['id'],
                'nome' => $dados['nome'],
                'codigo' => $dados['codigo'],
                'percentual' => $dados['maximo'] > 0
                    ? round(($dados['ganhos'] / $dados['maximo']) * 100) : 0,
                'questoes' => $dados['questoes'],
            ];
        }
        usort($estatisticas, static fn(array $a, array $b): int => strcasecmp($a['codigo'], $b['codigo']));

        return [
            'usuario' => [
                'id' => (int) $usuario->id,
                'nome' => fullname($usuario),
                'username' => (string) $usuario->username,
            ],
            'funcoes' => $estatisticas,
            'tentativas' => $detalhes,
            'serie' => $serie,
            'pareceres' => self::pareceres($userid),
        ];
    }

    /**
     * Funções cognitivas ligadas a cada questão pelo Classificador.
     *
     * @param int[] $questionids
     * @return array questionid => lista de funções
     */
    private static function funcoes_por_questao(array $questionids): array {
        global $DB;

        $ids = comum::ids_array($questionids);
        if (!$ids) {
            return [];
        }

        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'qi');
        $params['tiporelacao'] = classificador::FUNCAO;
        // A função cognitiva é o cadastro do Título (`title`), com a `sigla`
        // opcional — não existe `name`/`code` nessa tabela (§16).
        $sql = "SELECT r.questionid, f.id, f.title, f.sigla
                  FROM {" . classificador::TABELA . "} r
                  JOIN {" . classificador::TABELA_FUNCAO . "} f ON f.id = r.relacaoid
                 WHERE r.tiporelacao = :tiporelacao
                   AND r.questionid $insql
              ORDER BY f.title ASC";
        $registros = $DB->get_records_sql($sql, $params);

        $saida = [];
        foreach ($registros as $registro) {
            $saida[(int) $registro->questionid][] = [
                'id' => (int) $registro->id,
                'name' => (string) $registro->title,
                'title' => (string) $registro->title,
            ];
        }
        return $saida;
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
