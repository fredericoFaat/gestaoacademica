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
 * Diário de instrução: a lista de presença com fatos observados (AGENTS.md §11).
 *
 * Reaproveita as tabelas da lista de presença (`_lista_presenca`, aluno, etapas,
 * caixas) com `diario = 1`, para o registro seguir o mesmo fluxo do tipo de
 * fluxo escolhido. O que muda:
 *
 * - a etapa **Fato observado** mostra as legendas marcadas como **fato
 *   observado**; cada uma vira um fato (nome, sigla e código copiados, em
 *   `_diario_fato`);
 * - não há presença P/A: cada estudante do curso tem uma **observação**
 *   (textarea) e os **fatos observados** marcados;
 * - os **eventos da programação** do curso são escolhidos no calendário, como na
 *   lista de presença, e gravados em `_lista_presenca_evento` (o diário tem a
 *   própria linha de lista, com `diario = 1`);
 * - a primeira tarefa do fluxo continua com o responsável definido no tipo —
 *   não há estudante responsável.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class diarios {
    /** Tabela dos fatos observados do diário. */
    public const TABELA_FATO = 'local_gestaoacademica_diario_fato';

    /** Prefixo do código do diário. */
    public const PREFIXO = 'DINT';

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
     * Modalidades de fluxo oferecidos no formulário: o diário segue a fila do tipo.
     *
     * @return array
     */
    public static function tipos_fluxo(): array {
        // O diário tem modalidade própria: só os tipos marcados para ele aparecem.
        return enquetes::listar_tipos('diario');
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
     * Fatos observados cadastrados.
     *
     * O fato observado é a legenda marcada como fato observado. A etapa **Fato
     * observado** cadastra as legendas antes de montar o diário — o mesmo desenho
     * do motivo de ausência —, gravando-as em `_diario_fato` com `listaid = 0`
     * (linha de catálogo, sem diário). O diário continua gravando o snapshot com o
     * próprio `listaid`; as duas origens contam como cadastro, então uma legenda
     * já usada em um diário (inclusive o importado por CSV) aparece cadastrada.
     *
     * A linha de catálogo (`listaid = 0`) vem primeiro na ordenação: é ela que a
     * etapa mostra e que o Editar/Excluir identifica. As linhas de snapshot só
     * aparecem quando a legenda não tem catálogo (diário importado antes da etapa).
     *
     * @return array [{id, legendaid, name, sigla, code}]
     */
    public static function fatos(): array {
        global $DB;
        $saida = [];
        $vistos = [];
        $registros = $DB->get_records(self::TABELA_FATO, null, 'listaid ASC, name ASC, legendaid ASC',
            'id, legendaid, name, sigla, code');
        foreach ($registros as $registro) {
            $legendaid = (int) $registro->legendaid;
            if ($legendaid <= 0 || isset($vistos[$legendaid])) {
                continue;
            }
            $vistos[$legendaid] = true;
            $saida[] = [
                'id' => (int) $registro->id,
                'legendaid' => $legendaid,
                'name' => (string) $registro->name,
                'sigla' => (string) $registro->sigla,
                'code' => (string) $registro->code,
            ];
        }
        return $saida;
    }

    /**
     * Um fato observado cadastrado, para o detalhe somente leitura.
     *
     * @param int $id id da linha (catálogo ou snapshot)
     * @return array
     */
    public static function detalhar_fato(int $id): array {
        global $DB;
        $registro = $DB->get_record(self::TABELA_FATO, ['id' => $id], '*', MUST_EXIST);
        return [
            'id' => (int) $registro->id,
            'legendaid' => (int) $registro->legendaid,
            'listaid' => (int) $registro->listaid,
            'name' => (string) $registro->name,
            'sigla' => (string) $registro->sigla,
            'code' => (string) $registro->code,
            'timecreated' => (int) $registro->timecreated,
            'timemodified' => (int) $registro->timemodified,
        ];
    }

    /**
     * Altera o título e a sigla do fato observado.
     *
     * O código é o da legenda de origem e não muda. O fato é o mesmo registro no
     * catálogo da etapa e nos snapshots dos diários, então a alteração vale para
     * todas as linhas daquela legenda — do contrário o nome divergiria entre a
     * etapa e o histórico do diário.
     *
     * @param array $dados {id, name, sigla}
     * @param int $userid
     * @return int id da linha alterada
     */
    public static function salvar_fato(array $dados, int $userid): int {
        global $DB;
        $id = (int) ($dados['id'] ?? 0);
        $registro = $DB->get_record(self::TABELA_FATO, ['id' => $id], '*', MUST_EXIST);
        $nome = trim((string) ($dados['name'] ?? ''));
        if ($nome === '') {
            throw new \moodle_exception('erro_nome_obrigatorio', 'local_gestaoacademica');
        }
        $sigla = comum::sigla($dados['sigla'] ?? '');
        $DB->execute('UPDATE {' . self::TABELA_FATO . '} SET name = ?, sigla = ?, timemodified = ?,
            usermodified = ? WHERE legendaid = ?', [
            \core_text::substr($nome, 0, 255),
            \core_text::substr($sigla, 0, 32),
            time(),
            $userid,
            (int) $registro->legendaid,
        ]);
        return (int) $registro->id;
    }

    /**
     * Exclui o fato observado (catálogo e linhas da mesma legenda).
     *
     * Recusa quando um diário já usa o fato: o snapshot do diário e a marcação
     * `fatolegendaids` do estudante deixariam de ter origem.
     *
     * @param int $id
     */
    public static function excluir_fato(int $id): void {
        global $DB;
        $registro = $DB->get_record(self::TABELA_FATO, ['id' => $id], '*', MUST_EXIST);
        $legendaid = (int) $registro->legendaid;
        if (self::fato_em_uso($legendaid)) {
            throw new \moodle_exception('erro_diario_fato_em_uso', 'local_gestaoacademica');
        }
        $DB->delete_records(self::TABELA_FATO, ['legendaid' => $legendaid]);
    }

    /**
     * O fato já foi usado por um diário (snapshot) ou marcado em um estudante?
     *
     * @param int $legendaid
     * @return bool
     */
    private static function fato_em_uso(int $legendaid): bool {
        global $DB;
        if ($DB->record_exists_select(self::TABELA_FATO, 'legendaid = ? AND listaid > 0', [$legendaid])) {
            return true;
        }
        $registros = $DB->get_records('local_gestaoacademica_lista_presenca_aluno', null, '',
            'id, fatolegendaids');
        foreach ($registros as $registro) {
            $ids = json_decode((string) $registro->fatolegendaids, true);
            if (is_array($ids) && in_array($legendaid, array_map('intval', $ids), true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Cadastra um fato observado para cada legenda escolhida.
     *
     * Só as legendas marcadas como **fato observado** entram (`erro_diario_fato_invalido`
     * para as demais). A legenda que já é fato — em qualquer diário ou no catálogo —
     * não é duplicada: reimportar as mesmas legendas não cria outra linha.
     *
     * @param mixed $legendaids ids das legendas marcadas
     * @param int $userid
     * @return int quantos fatos foram criados
     */
    public static function sincronizar_fatos($legendaids, int $userid): int {
        global $DB;
        $ids = comum::ids_array($legendaids);
        if (!$ids) {
            throw new \moodle_exception('erro_diario_sem_fato', 'local_gestaoacademica');
        }
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'fat');
        $legendas = $DB->get_records_select(legendas::TABELA_LEGENDA,
            "id $insql AND fatoobservado = 1", $params, 'name ASC, id ASC');
        if (count($legendas) !== count($ids)) {
            throw new \moodle_exception('erro_diario_fato_invalido', 'local_gestaoacademica');
        }
        $existentes = array_map('intval', $DB->get_fieldset_select(self::TABELA_FATO, 'legendaid',
            'legendaid ' . $DB->get_in_or_equal($ids, SQL_PARAMS_QM)[0], $ids));
        $agora = time();
        $criados = 0;
        $transacao = $DB->start_delegated_transaction();
        try {
            foreach ($legendas as $legenda) {
                if (in_array((int) $legenda->id, $existentes, true)) {
                    continue;
                }
                $DB->insert_record(self::TABELA_FATO, (object) [
                    // 0 = catálogo da etapa Fato observado: o diário em si grava o
                    // snapshot com o listaid dele.
                    'listaid' => 0,
                    'legendaid' => (int) $legenda->id,
                    'name' => \core_text::substr((string) $legenda->name, 0, 255),
                    'sigla' => \core_text::substr((string) ($legenda->sigla ?? ''), 0, 32),
                    'code' => \core_text::substr((string) $legenda->code, 0, 80),
                    'timecreated' => $agora,
                    'timemodified' => $agora,
                    'usermodified' => $userid,
                ]);
                $criados++;
            }
            $transacao->allow_commit();
        } catch (\Throwable $e) {
            $transacao->rollback($e);
            throw $e;
        }
        return $criados;
    }

    /**
     * Próximo código do diário (DINT + 4 números).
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
        $sql = "SELECT e.id, e.code, e.name, e.description, e.arquivadaem, e.timecreated,
                       e.tipoid, t.name AS tiponome, l.cursoid, c.fullname AS cursonome,
                       (SELECT COUNT(1) FROM {" . listas_presenca::TABELA_ALUNO . "} a
                         WHERE a.listaid = l.id) AS estudantes
                  FROM {" . enquetes::TABELA_ENQUETE . "} e
                  JOIN {" . listas_presenca::TABELA_LISTA . "} l ON l.enqueteid = e.id
             LEFT JOIN {" . enquetes::TABELA_TIPO . "} t ON t.id = e.tipoid
             LEFT JOIN {course} c ON c.id = l.cursoid
                 WHERE l.diario = 1
              ORDER BY e.timecreated DESC, e.id DESC";
        $registros = $DB->get_records_sql($sql);
        if (!$registros) {
            return [];
        }
        // A etapa atual sai da rotina compartilhada do fluxo (mesmo nome completo
        // das outras telas), em uma consulta só para todos os diários.
        $ids = array_map(static fn($registro): int => (int) $registro->id, $registros);
        $fluxos = tarefas::fluxo_por_enquetes($ids);
        $saida = [];
        foreach ($registros as $registro) {
            $enqueteid = (int) $registro->id;
            $saida[] = [
                'id' => $enqueteid,
                'code' => (string) $registro->code,
                'name' => (string) $registro->name,
                'description' => (string) ($registro->description ?? ''),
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
     * Detalhe do diário: fatos observados, estudantes e fluxo.
     *
     * @param int $enqueteid
     * @return array
     */
    public static function detalhar(int $enqueteid): array {
        global $DB;
        $lista = self::lista_do_diario($enqueteid);
        $enquete = $DB->get_record(enquetes::TABELA_ENQUETE, ['id' => $enqueteid], '*', MUST_EXIST);

        $fatos = [];
        foreach ($DB->get_records(self::TABELA_FATO, ['listaid' => (int) $lista->id], 'id ASC') as $fato) {
            $fatos[] = [
                'id' => (int) $fato->id,
                'legendaid' => (int) $fato->legendaid,
                'name' => (string) $fato->name,
                'sigla' => (string) $fato->sigla,
                'code' => (string) $fato->code,
            ];
        }

        $alunos = [];
        $sql = "SELECT a.id, a.userid, a.observacao, a.fatolegendaids,
                       " . $DB->sql_fullname('u.firstname', 'u.lastname') . " AS nome, u.email
                  FROM {" . listas_presenca::TABELA_ALUNO . "} a
                  JOIN {user} u ON u.id = a.userid
                 WHERE a.listaid = :listaid
              ORDER BY u.lastname ASC, u.firstname ASC";
        foreach ($DB->get_records_sql($sql, ['listaid' => (int) $lista->id]) as $aluno) {
            $alunos[] = [
                'userid' => (int) $aluno->userid,
                'nome' => (string) $aluno->nome,
                'email' => (string) $aluno->email,
                'observacao' => (string) ($aluno->observacao ?? ''),
                'fatolegendaids' => comum::ids_array($aluno->fatolegendaids ?? '[]'),
            ];
        }

        $etapas = [];
        $etapaatual = null;
        $registrosEtapa = $DB->get_records(tarefas::TABELA_ETAPA, ['enqueteid' => $enqueteid],
            'ordem ASC, id ASC');
        $userids = array_values(array_unique(array_map(
            static fn($etapa): int => (int) $etapa->userid, array_values($registrosEtapa)
        )));
        $nomes = [];
        if ($userids) {
            foreach ($DB->get_records_list('user', 'id', $userids, '', 'id, firstname, lastname') as $usuario) {
                $nomes[(int) $usuario->id] = fullname($usuario);
            }
        }
        foreach ($registrosEtapa as $etapa) {
            $item = [
                'id' => (int) $etapa->id,
                'ordem' => (int) $etapa->ordem,
                'tipo' => (string) $etapa->tipo,
                'userid' => (int) $etapa->userid,
                'usuario' => (string) ($nomes[(int) $etapa->userid] ?? ''),
                'situacao' => (string) $etapa->situacao,
                'timeconcluida' => (int) $etapa->timeconcluida,
            ];
            $etapas[] = $item;
            if ($etapaatual === null && $item['situacao'] === 'pendente') {
                $etapaatual = $item;
            }
        }

        return [
            'id' => $enqueteid,
            'code' => (string) $enquete->code,
            'description' => (string) ($enquete->description ?? ''),
            'tipoid' => (int) $lista->tipoid,
            'tiponome' => (string) ($DB->get_field(enquetes::TABELA_TIPO, 'name',
                ['id' => (int) $lista->tipoid]) ?: ''),
            'cursoid' => (int) $lista->cursoid,
            'cursonome' => (string) ($DB->get_field('course', 'fullname',
                ['id' => (int) $lista->cursoid]) ?: ''),
            'fatos' => $fatos,
            'eventos' => listas_presenca::eventos_da_lista((int) $lista->id),
            'alunos' => $alunos,
            'etapas' => $etapas,
            'etapaatual' => $etapaatual,
            'arquivadaem' => (int) $enquete->arquivadaem,
            'timecreated' => (int) $enquete->timecreated,
        ];
    }

    /**
     * Grava o diário, os fatos e as observações e entrega a primeira tarefa.
     *
     * @param array $dados tipoid, legendaids, cursoid, description,
     *                    eventos (ids da programação) e alunos
     * @param int $userid
     * @return int id em `_enquete`
     */
    public static function salvar(array $dados, int $userid): int {
        global $DB;
        $tipoid = (int) ($dados['tipoid'] ?? 0);
        if ($tipoid <= 0) {
            throw new \moodle_exception('erro_diario_tipo_fluxo_obrigatorio', 'local_gestaoacademica');
        }
        if (!enquetes::tipo_atende($tipoid, 'diario')) {
            throw new \moodle_exception('erro_diario_tipo_fluxo_invalido', 'local_gestaoacademica');
        }

        $legendaids = comum::ids_array($dados['legendaids'] ?? []);
        if (!$legendaids) {
            throw new \moodle_exception('erro_diario_sem_fato', 'local_gestaoacademica');
        }
        // Só as legendas marcadas como fato observado viram fato do diário: o id de
        // uma legenda de motivo de ausência é recusado.
        [$insql, $params] = $DB->get_in_or_equal($legendaids, SQL_PARAMS_NAMED, 'leg');
        $legendas = $DB->get_records_select(legendas::TABELA_LEGENDA,
            "id $insql AND fatoobservado = 1", $params, 'name ASC, id ASC');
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
        // Eventos da programação escolhidos no calendário: o diário é de uma aula,
        // então a seleção é obrigatória e precisa ser do curso escolhido.
        $eventoids = comum::ids_array($dados['eventos'] ?? []);
        if (!$eventoids) {
            throw new \moodle_exception('erro_diario_eventos', 'local_gestaoacademica');
        }
        $eventos = self::eventos_validos($eventoids, $cursoid);
        // Docência em vigor: a lista de presença recusa lançar em aula de outro
        // docente e o calendário só mostra as aulas dele, então o diário segue a
        // mesma regra aqui — o calendário é filtro de tela, não autorização.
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
            $observacao = trim((string) ($aluno['observacao'] ?? ''));
            // O diário é o registro do que foi observado: estudante sem
            // observação e sem fato não registra nada, então a gravação recusa.
            if ($observacao === '' && !$fatos) {
                throw new \moodle_exception('erro_diario_estudante_vazio', 'local_gestaoacademica');
            }
            $recebidos[$alunoid] = [
                'observacao' => $observacao,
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
            $codigo = trim((string) ($dados['code'] ?? ''));
            if ($codigo === '') {
                $codigo = self::proximo_codigo();
            }
            comum::garantir_codigo_unico(enquetes::TABELA_ENQUETE, $codigo);
            $enqueteid = (int) $DB->insert_record(enquetes::TABELA_ENQUETE, (object) [
                'name' => $codigo,
                'code' => $codigo,
                'tipoid' => $tipoid,
                'modalidadeid' => 0,
                'description' => (string) ($dados['description'] ?? ''),
                'groupids' => '[]',
                'datainicio' => 0,
                'datafim' => 0,
                'anonima' => 0,
                'modalidade' => listas_presenca::MODALIDADE,
                'arquivadaem' => 0,
                'arquivadapor' => 0,
                'timecreated' => $agora,
                'timemodified' => $agora,
                'usermodified' => $userid,
            ]);

            $listaid = (int) $DB->insert_record(listas_presenca::TABELA_LISTA, (object) [
                'enqueteid' => $enqueteid,
                'tipoid' => $tipoid,
                'tempolimite' => 0,
                'projetoid' => 0,
                'cursoid' => $cursoid,
                'diario' => 1,
                'observacoes' => '',
                'timecreated' => $agora,
                'timemodified' => $agora,
                'usermodified' => $userid,
            ]);

            foreach ($legendas as $legenda) {
                $DB->insert_record(self::TABELA_FATO, (object) [
                    'listaid' => $listaid,
                    'legendaid' => (int) $legenda->id,
                    'name' => \core_text::substr((string) $legenda->name, 0, 255),
                    'sigla' => \core_text::substr((string) ($legenda->sigla ?? ''), 0, 32),
                    'code' => \core_text::substr((string) $legenda->code, 0, 32),
                    'timecreated' => $agora,
                    'timemodified' => $agora,
                    'usermodified' => $userid,
                ]);
            }

            // Os eventos ficam na tabela da lista de presença: o diário usa a mesma
            // linha de lista, e o detalhe e o CSV leem daqui.
            $ordem = 0;
            foreach ($eventos as $evento) {
                $DB->insert_record(listas_presenca::TABELA_EVENTO, (object) [
                    'listaid' => $listaid,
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
                $DB->insert_record(listas_presenca::TABELA_ALUNO, (object) [
                    'listaid' => $listaid,
                    'userid' => $alunoid,
                    'presenca' => listas_presenca::PRESENTE,
                    'motivoid' => 0,
                    'observacao' => $aluno['observacao'],
                    'fatolegendaids' => json_encode($aluno['fatolegendaids']),
                    'timecreated' => $agora,
                    'timemodified' => $agora,
                    'usermodified' => $userid,
                ]);
            }

            tarefas::copiar_para_enquete($tipoid, $enqueteid, $userid);
            // O diário não troca o responsável da primeira tarefa: quem responde
            // é o responsável definido na modalidade de fluxo.
            caixas::entregar_etapa_inicial($enqueteid, $userid);
            $transacao->allow_commit();
        } catch (\Throwable $e) {
            $transacao->rollback($e);
            throw $e;
        }
        return $enqueteid;
    }

    /**
     * Exclui o diário, os fatos e o fluxo (etapas, caixas e pareceres).
     *
     * @param int $enqueteid
     */
    public static function excluir(int $enqueteid): void {
        global $DB;
        $lista = self::lista_do_diario($enqueteid);
        $DB->delete_records(self::TABELA_FATO, ['listaid' => (int) $lista->id]);
        listas_presenca::excluir_lista($enqueteid);
    }

    /**
     * Eventos da programação escolhidos para o diário, com o dia resolvido.
     *
     * Cada evento precisa existir e pertencer ao curso escolhido: o curso vem das
     * unidades didáticas do evento (`cursos_das_unidades`), a mesma regra que a
     * lista de presença usa para aceitar os eventos.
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
        // Ordem cronológica, como o calendário mostra.
        usort($saida, static fn(array $a, array $b): int => [$a['data'], $a['starttime'], $a['id']]
            <=> [$b['data'], $b['starttime'], $b['id']]);
        return $saida;
    }

    /**
     * Linha da lista de presença que é um diário (recusa registro de lista).
     *
     * @param int $enqueteid
     * @return \stdClass
     */
    private static function lista_do_diario(int $enqueteid): \stdClass {
        global $DB;
        $lista = $DB->get_record(listas_presenca::TABELA_LISTA, ['enqueteid' => $enqueteid]);
        if (!$lista || (int) $lista->diario !== 1) {
            throw new \moodle_exception('erro_diario_invalido', 'local_gestaoacademica');
        }
        return $lista;
    }
}
