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
 * Diário de instrução: modalidade própria, com tabelas próprias (AGENTS.md §11).
 *
 * O diário **não é uma lista de presença**: tem modalidade `diario` em
 * `_enquete.modalidade` e guarda o conteúdo em `_diario`, `_diario_evento`,
 * `_diario_aluno` e `_diario_fato` — sem presença P/A e sem o estudante
 * responsável pela primeira tarefa. O fluxo é o da modalidade de fluxo
 * escolhida (tipo), como nas demais modalidades.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class diarios {
    /** Modalidade do diário em `_enquete.modalidade` e em `_fluxo_tipo.modalidades`. */
    public const MODALIDADE = 'diario';

    /** Tabela do diário. */
    public const TABELA = 'local_gestaoacademica_diario';
    /** Tabela dos eventos escolhidos no calendário. */
    public const TABELA_EVENTO = 'local_gestaoacademica_diario_evento';
    /** Tabela dos estudantes, da observação e dos fatos marcados. */
    public const TABELA_ALUNO = 'local_gestaoacademica_diario_aluno';
    /** Tabela dos fatos observados do diário. */
    public const TABELA_FATO = 'local_gestaoacademica_diario_fato';

    /** Prefixo do código do diário. */
    public const PREFIXO = 'Diário_de_instrução_';

    /**
     * Cursos do Moodle que podem receber um diário.
     *
     * @return array [{id, fullname, shortname}]
     */
    public static function cursos(): array {
        global $DB;
        $saida = [];
        foreach ($DB->get_records_select('course', 'id > 1 AND visible = 1', null,
                'fullname ASC', 'id, fullname, shortname') as $curso) {
            $saida[] = [
                'id' => (int) $curso->id,
                'fullname' => (string) $curso->fullname,
                'shortname' => (string) $curso->shortname,
            ];
        }
        return $saida;
    }

    /**
     * Modalidades de fluxo oferecidas no formulário: só as marcadas para o diário.
     *
     * @return array
     */
    public static function tipos_fluxo(): array {
        return enquetes::listar_tipos(self::MODALIDADE);
    }

    /**
     * Estudantes do curso do Moodle (os mesmos da lista de presença).
     *
     * @param int $cursoid
     * @return array
     */
    public static function estudantes(int $cursoid): array {
        return listas_presenca::estudantes_do_curso($cursoid);
    }

    /**
     * Próximo código do diário (Diário_de_instrução_ + 4 números).
     *
     * @return string
     */
    public static function proximo_codigo(): string {
        return comum::proximo_codigo(enquetes::TABELA_ENQUETE, self::PREFIXO);
    }

    /**
     * Diários cadastrados, do mais recente para o mais antigo.
     *
     * @return array
     */
    public static function listar(): array {
        global $DB;
        $sql = "SELECT e.id, e.title, e.arquivadaem, e.timecreated, e.tipoid,
                       t.title AS tiponome, d.cursoid, c.fullname AS cursonome,
                       (SELECT COUNT(1) FROM {" . self::TABELA_ALUNO . "} a
                         WHERE a.diarioid = d.id) AS estudantes
                  FROM {" . enquetes::TABELA_ENQUETE . "} e
                  JOIN {" . self::TABELA . "} d ON d.enqueteid = e.id
             LEFT JOIN {" . enquetes::TABELA_TIPO . "} t ON t.id = e.tipoid
             LEFT JOIN {course} c ON c.id = d.cursoid
                 WHERE e.modalidade = :modalidade
              ORDER BY e.timecreated DESC, e.id DESC";
        $registros = $DB->get_records_sql($sql, ['modalidade' => self::MODALIDADE]);
        if (!$registros) {
            return [];
        }
        $ids = array_map(static fn($registro): int => (int) $registro->id, $registros);
        $fluxos = tarefas::fluxo_por_enquetes($ids);
        $saida = [];
        foreach ($registros as $registro) {
            $enqueteid = (int) $registro->id;
            $saida[] = [
                'id' => $enqueteid,
                'title' => (string) $registro->title,
                'name' => (string) $registro->title,
                'tipoid' => (int) $registro->tipoid,
                'tiponome' => (string) ($registro->tiponome ?? ''),
                'cursoid' => (int) $registro->cursoid,
                'cursonome' => (string) ($registro->cursonome ?? ''),
                'estudantes' => (int) $registro->estudantes,
                'arquivado' => (int) $registro->arquivadaem > 0,
                'timecreated' => (int) $registro->timecreated,
                'etapaatual' => $fluxos[$enqueteid]['atual'] ?? null,
            ];
        }
        return $saida;
    }

    /**
     * Detalhe do diário: fatos observados, eventos, estudantes e fluxo.
     *
     * @param int $enqueteid
     * @return array
     */
    public static function detalhar(int $enqueteid): array {
        global $DB;
        $diario = self::diario_do_registro($enqueteid);
        $enquete = $DB->get_record(enquetes::TABELA_ENQUETE, ['id' => $enqueteid], '*', MUST_EXIST);

        $fatos = [];
        foreach ($DB->get_records(self::TABELA_FATO, ['diarioid' => (int) $diario->id], 'id ASC') as $fato) {
            $fatos[] = [
                'id' => (int) $fato->id,
                'legendaid' => (int) $fato->legendaid,
                'name' => (string) $fato->name,
                'sigla' => (string) $fato->sigla,
                'title' => (string) $fato->title,
            ];
        }

        $alunos = [];
        $sql = "SELECT a.id, a.userid, a.observacao, a.fatolegendaids,
                       " . $DB->sql_fullname('u.firstname', 'u.lastname') . " AS nome, u.email
                  FROM {" . self::TABELA_ALUNO . "} a
                  JOIN {user} u ON u.id = a.userid
                 WHERE a.diarioid = :diarioid
              ORDER BY u.lastname ASC, u.firstname ASC";
        foreach ($DB->get_records_sql($sql, ['diarioid' => (int) $diario->id]) as $aluno) {
            $alunos[] = [
                'id' => (int) $aluno->id,
                'userid' => (int) $aluno->userid,
                'nome' => (string) $aluno->nome,
                'email' => (string) $aluno->email,
                'observacao' => (string) ($aluno->observacao ?? ''),
                'fatolegendaids' => comum::ids_array($aluno->fatolegendaids ?? '[]'),
            ];
        }

        $etapas = [];
        $etapaatual = null;
        foreach (tarefas::listar_etapas($enqueteid) as $etapa) {
            $etapas[] = $etapa;
            if ($etapaatual === null && $etapa['situacao'] === tarefas::PENDENTE) {
                $etapaatual = $etapa;
            }
        }

        return [
            'id' => $enqueteid,
            'title' => (string) $enquete->title,
            'tipoid' => (int) $diario->tipoid,
            'tiponome' => (string) ($DB->get_field(enquetes::TABELA_TIPO, 'title',
                ['id' => (int) $diario->tipoid]) ?: ''),
            'cursoid' => (int) $diario->cursoid,
            'cursonome' => (string) ($DB->get_field('course', 'fullname',
                ['id' => (int) $diario->cursoid]) ?: ''),
            'fatos' => $fatos,
            'eventos' => self::eventos_do_diario((int) $diario->id),
            'alunos' => $alunos,
            'etapas' => $etapas,
            'etapaatual' => $etapaatual,
            'arquivadaem' => (int) $enquete->arquivadaem,
            'timecreated' => (int) $enquete->timecreated,
        ];
    }

    /**
     * Grava o diário, os fatos, os eventos e as observações e entrega a primeira tarefa.
     *
     * @param array $dados tipoid, legendaids, cursoid, eventos e alunos
     * @param int $userid
     * @return int id em `_enquete`
     */
    public static function salvar(array $dados, int $userid): int {
        global $DB;
        $tipoid = (int) ($dados['tipoid'] ?? 0);
        if ($tipoid <= 0) {
            throw new \moodle_exception('erro_diario_tipo_fluxo_obrigatorio', 'local_gestaoacademica');
        }
        if (!enquetes::tipo_atende($tipoid, self::MODALIDADE)) {
            throw new \moodle_exception('erro_diario_tipo_fluxo_invalido', 'local_gestaoacademica');
        }

        $legendaids = comum::ids_array($dados['legendaids'] ?? []);
        if (!$legendaids) {
            throw new \moodle_exception('erro_diario_sem_fato', 'local_gestaoacademica');
        }
        // Só as legendas marcadas como fato observado viram fato do diário.
        [$insql, $params] = $DB->get_in_or_equal($legendaids, SQL_PARAMS_NAMED, 'leg');
        $legendas = $DB->get_records_select(legendas::TABELA_LEGENDA,
            "id $insql AND fatoobservado = 1", $params, 'title ASC, id ASC');
        if (count($legendas) !== count($legendaids)) {
            throw new \moodle_exception('erro_diario_fato_invalido', 'local_gestaoacademica');
        }

        $cursoid = (int) ($dados['cursoid'] ?? 0);
        if ($cursoid <= 0) {
            throw new \moodle_exception('erro_diario_curso_obrigatorio', 'local_gestaoacademica');
        }
        if (!$DB->record_exists('course', ['id' => $cursoid])) {
            throw new \moodle_exception('erro_diario_curso_invalido', 'local_gestaoacademica');
        }
        $eventoids = comum::ids_array($dados['eventos'] ?? []);
        if (!$eventoids) {
            throw new \moodle_exception('erro_diario_eventos', 'local_gestaoacademica');
        }
        $eventos = self::eventos_validos($eventoids, $cursoid);
        // Docência em vigor: o calendário é filtro de tela, não autorização.
        $unidadesdocente = publicacoes::unidades_em_vigor($userid);
        foreach ($eventos as $evento) {
            if (!array_intersect($evento['unidadeids'], $unidadesdocente)) {
                throw new \moodle_exception('erro_diario_sem_docencia', 'local_gestaoacademica');
            }
        }

        $estudantes = self::estudantes($cursoid);
        if (!$estudantes) {
            throw new \moodle_exception('erro_diario_sem_estudantes', 'local_gestaoacademica');
        }
        $porid = [];
        foreach ($estudantes as $estudante) {
            $porid[(int) $estudante['id']] = $estudante;
        }
        $recebidos = [];
        foreach ((array) ($dados['alunos'] ?? []) as $aluno) {
            $alunoid = (int) ($aluno['userid'] ?? 0);
            if (!isset($porid[$alunoid])) {
                throw new \moodle_exception('erro_diario_estudante_invalido', 'local_gestaoacademica');
            }
            $fatos = comum::ids_array($aluno['fatolegendaids'] ?? []);
            foreach ($fatos as $fato) {
                if (!in_array($fato, $legendaids, true)) {
                    throw new \moodle_exception('erro_diario_fato_invalido', 'local_gestaoacademica');
                }
            }
            // Observação e fatos são opcionais em cada estudante.
            $recebidos[$alunoid] = [
                'observacao' => trim((string) ($aluno['observacao'] ?? '')),
                'fatolegendaids' => $fatos,
            ];
        }
        foreach (array_keys($porid) as $alunoid) {
            if (!isset($recebidos[$alunoid])) {
                throw new \moodle_exception('erro_diario_estudante_incompleto', 'local_gestaoacademica');
            }
        }

        $agora = time();
        $transacao = $DB->start_delegated_transaction();
        try {
            $codigo = trim((string) ($dados['title'] ?? ''));
            if ($codigo === '') {
                $codigo = self::proximo_codigo();
            }
            comum::garantir_codigo_unico(enquetes::TABELA_ENQUETE, $codigo);
            $enqueteid = (int) $DB->insert_record(enquetes::TABELA_ENQUETE, (object) [
                'name' => $codigo,
                'title' => $codigo,
                'tipoid' => $tipoid,
                'modalidadeid' => 0,
                'groupids' => '[]',
                'datainicio' => 0,
                'datafim' => 0,
                'anonima' => 0,
                'modalidade' => self::MODALIDADE,
                'arquivadaem' => 0,
                'arquivadapor' => 0,
                'timecreated' => $agora,
                'timemodified' => $agora,
                'usermodified' => $userid,
            ]);

            $diarioid = (int) $DB->insert_record(self::TABELA, (object) [
                'enqueteid' => $enqueteid,
                'tipoid' => $tipoid,
                'cursoid' => $cursoid,
                'timecreated' => $agora,
                'timemodified' => $agora,
                'usermodified' => $userid,
            ]);

            foreach ($legendas as $legenda) {
                $DB->insert_record(self::TABELA_FATO, (object) [
                    'diarioid' => $diarioid,
                    'legendaid' => (int) $legenda->id,
                    'name' => \core_text::substr((string) $legenda->title, 0, 255),
                    'sigla' => \core_text::substr((string) ($legenda->sigla ?? ''), 0, 32),
                    'title' => \core_text::substr((string) $legenda->title, 0, 32),
                    'timecreated' => $agora,
                    'timemodified' => $agora,
                    'usermodified' => $userid,
                ]);
            }

            $ordem = 0;
            foreach ($eventos as $evento) {
                $DB->insert_record(self::TABELA_EVENTO, (object) [
                    'diarioid' => $diarioid,
                    'eventoid' => $evento['id'],
                    'data' => $evento['data'],
                    'name' => $evento['name'],
                    'starttime' => $evento['starttime'],
                    'endtime' => $evento['endtime'],
                    'unidadeids' => json_encode($evento['unidadeids']),
                    'courseids' => json_encode($evento['courseids']),
                    'sortorder' => $ordem++,
                    'timecreated' => $agora,
                    'timemodified' => $agora,
                ]);
            }

            foreach ($recebidos as $alunoid => $aluno) {
                $DB->insert_record(self::TABELA_ALUNO, (object) [
                    'diarioid' => $diarioid,
                    'userid' => $alunoid,
                    'observacao' => $aluno['observacao'],
                    'fatolegendaids' => json_encode($aluno['fatolegendaids']),
                    'timecreated' => $agora,
                    'timemodified' => $agora,
                    'usermodified' => $userid,
                ]);
            }

            tarefas::copiar_para_enquete($tipoid, $enqueteid, $userid);
            // A primeira tarefa continua com o responsável do tipo: o diário não
            // tem estudante responsável pelos motivos.
            caixas::entregar_etapa_inicial($enqueteid, $userid);
            $transacao->allow_commit();
        } catch (\Throwable $e) {
            $transacao->rollback($e);
            throw $e;
        }
        return $enqueteid;
    }

    /**
     * Exclui o diário, os fatos, os eventos, os estudantes e o fluxo.
     *
     * @param int $enqueteid
     */
    public static function excluir(int $enqueteid): void {
        global $DB;
        $diario = self::diario_do_registro($enqueteid);
        $transacao = $DB->start_delegated_transaction();
        try {
            $DB->delete_records(self::TABELA_FATO, ['diarioid' => (int) $diario->id]);
            $DB->delete_records(self::TABELA_EVENTO, ['diarioid' => (int) $diario->id]);
            $DB->delete_records(self::TABELA_ALUNO, ['diarioid' => (int) $diario->id]);
            $DB->delete_records(self::TABELA, ['id' => (int) $diario->id]);
            enquetes::excluir('enquete', $enqueteid);
            $transacao->allow_commit();
        } catch (\Throwable $e) {
            $transacao->rollback($e);
            throw $e;
        }
    }

    /**
     * Resultado do diário para Análise, Arquivo, Relatório e detalhe somente leitura.
     *
     * Mantém a forma da lista de presença (`lista`, `eventos`, `alunos`) para as
     * telas de fluxo mostrarem o diário sem presença P/A, com a observação e os
     * fatos observados de cada estudante.
     *
     * @param int $enqueteid
     * @return array
     */
    public static function resultado(int $enqueteid): array {
        global $DB;
        $diario = $DB->get_record(self::TABELA, ['enqueteid' => $enqueteid]);
        if (!$diario) {
            return ['lista' => null, 'eventos' => [], 'alunos' => [], 'diario' => true];
        }
        $detalhe = self::detalhar($enqueteid);
        $fatosporlegenda = [];
        foreach ($detalhe['fatos'] as $fato) {
            $fatosporlegenda[(int) $fato['legendaid']] = $fato;
        }
        $alunos = [];
        foreach ($detalhe['alunos'] as $aluno) {
            $nomes = [];
            $siglas = [];
            foreach ($aluno['fatolegendaids'] as $legendaid) {
                if (!isset($fatosporlegenda[$legendaid])) {
                    continue;
                }
                $nomes[] = (string) $fatosporlegenda[$legendaid]['name'];
                $siglas[] = (string) ($fatosporlegenda[$legendaid]['sigla'] ?? '');
            }
            $alunos[] = $aluno + [
                'presenca' => '',
                'motivo' => '',
                'motivosigla' => '',
                'fatos' => $nomes,
                'fatosiglas' => $siglas,
            ];
        }
        return [
            'lista' => [
                'tempo_limite' => 0,
                'projetonome' => '',
                'projetocode' => '',
                'cursonome' => $detalhe['cursonome'],
                'observacoes' => '',
                'diario' => true,
                'fatos' => $detalhe['fatos'],
            ],
            'eventos' => $detalhe['eventos'],
            'alunos' => $alunos,
        ];
    }

    /**
     * Eventos de um diário, com os dados que as telas mostram.
     *
     * @param int $diarioid
     * @return array
     */
    public static function eventos_do_diario(int $diarioid): array {
        global $DB;
        $saida = [];
        foreach ($DB->get_records(self::TABELA_EVENTO, ['diarioid' => $diarioid],
                'data ASC, starttime ASC, id ASC') as $evento) {
            $saida[] = [
                'id' => (int) $evento->id,
                'eventoid' => (int) $evento->eventoid,
                'data' => (int) $evento->data,
                'nome' => (string) $evento->name,
                'name' => (string) $evento->name,
                'starttime' => (string) $evento->starttime,
                'endtime' => (string) $evento->endtime,
                'unidadeids' => comum::ids_array(json_decode((string) $evento->unidadeids, true)),
                'courseids' => comum::ids_array(json_decode((string) $evento->courseids, true)),
            ];
        }
        return $saida;
    }

    /**
     * Diários vinculados a eventos, para sinalizar o vínculo na programação.
     *
     * @param int[] $eventoids
     * @return array eventoid => [{id, name, title}]
     */
    public static function por_eventos(array $eventoids): array {
        global $DB;
        $ids = comum::ids_array($eventoids);
        if (!$ids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'dev');
        $sql = "SELECT de.eventoid, d.enqueteid, e.title
                  FROM {" . self::TABELA_EVENTO . "} de
                  JOIN {" . self::TABELA . "} d ON d.id = de.diarioid
                  JOIN {" . enquetes::TABELA_ENQUETE . "} e ON e.id = d.enqueteid
                 WHERE de.eventoid $insql
              ORDER BY e.title ASC";
        $saida = [];
        $registros = $DB->get_recordset_sql($sql, $params);
        foreach ($registros as $registro) {
            $saida[(int) $registro->eventoid][] = [
                'id' => (int) $registro->enqueteid,
                'name' => (string) $registro->title,
                'title' => (string) $registro->title,
            ];
        }
        $registros->close();
        return $saida;
    }

    /**
     * Eventos da programação escolhidos para o diário, com o dia resolvido.
     *
     * @param int[] $eventoids
     * @param int $cursoid
     * @return array
     */
    private static function eventos_validos(array $eventoids, int $cursoid): array {
        global $DB;
        [$insql, $params] = $DB->get_in_or_equal($eventoids, SQL_PARAMS_NAMED, 'evt');
        $sql = "SELECT ev.id, ev.name, ev.starttime, ev.endtime, ev.unidadeids, d.data
                  FROM {" . programacao::TABELA_EVENTO . "} ev
                  JOIN {" . programacao::TABELA_DIA . "} d ON d.id = ev.diaid
                 WHERE ev.id $insql";
        $registros = $DB->get_records_sql($sql, $params);
        $saida = [];
        foreach ($eventoids as $eventoid) {
            if (!isset($registros[$eventoid])) {
                throw new \moodle_exception('erro_diario_evento_invalido', 'local_gestaoacademica');
            }
            $evento = $registros[$eventoid];
            $unidades = comum::ids_array(json_decode((string) $evento->unidadeids, true));
            $cursos = listas_presenca::cursos_das_unidades($unidades);
            if (!in_array($cursoid, $cursos, true)) {
                throw new \moodle_exception('erro_diario_evento_curso', 'local_gestaoacademica');
            }
            $saida[] = [
                'id' => (int) $evento->id,
                'data' => (int) $evento->data,
                'name' => (string) $evento->name,
                'starttime' => (string) $evento->starttime,
                'endtime' => (string) $evento->endtime,
                'unidadeids' => $unidades,
                'courseids' => $cursos,
            ];
        }
        usort($saida, static fn(array $a, array $b): int => [$a['data'], $a['starttime'], $a['id']]
            <=> [$b['data'], $b['starttime'], $b['id']]);
        return $saida;
    }

    /**
     * Linha do diário de uma enquete (recusa registro de outra modalidade).
     *
     * @param int $enqueteid
     * @return \stdClass
     */
    private static function diario_do_registro(int $enqueteid): \stdClass {
        global $DB;
        $diario = $DB->get_record(self::TABELA, ['enqueteid' => $enqueteid]);
        if (!$diario) {
            throw new \moodle_exception('erro_diario_invalido', 'local_gestaoacademica');
        }
        return $diario;
    }
}
