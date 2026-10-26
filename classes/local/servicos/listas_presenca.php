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
 * Listas de presença (AGENTS.md §16).
 *
 * O fluxo tem três cadastros: tipo (TLPR, com tempo limite e fila de tarefas),
 * motivo de ausência (MTLP) e a lista (LTPR). A lista reusa as tabelas de
 * enquete, etapas, caixas e pareceres com `modalidade = lista_presenca`, como
 * informes e publicações: o fluxo não é duplicado.
 *
 * Os eventos vêm da programação; a lista só aceita eventos de unidades em que
 * o usuário tem publicação docente em vigor (publicações com slot de unidades
 * e data de término). As presenças são gravadas no ato do cadastro e o primeiro
 * responsável, um estudante escolhido na lista, registra o motivo dos ausentes.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class listas_presenca {
    /** Modalidade gravada em `_enquete_tipo` e `_enquete`. */
    public const MODALIDADE = 'lista_presenca';

    /** Prefixos dos códigos automáticos. */
    public const PREFIXO_TIPO = 'TLPR';
    public const PREFIXO_MOTIVO = 'MTLP';
    public const PREFIXO_LISTA = 'LTPR';

    /** Etapas do fluxo. */
    public const TIPO = 'tipo';
    public const MOTIVO = 'motivo';
    public const LISTA = 'lista';

    /** Tabelas próprias. */
    public const TABELA_TIPO = 'local_gestaoacademica_lista_presenca_tipo';
    public const TABELA_MOTIVO = 'local_gestaoacademica_lista_presenca_motivo';
    public const TABELA_LISTA = 'local_gestaoacademica_lista_presenca';
    public const TABELA_EVENTO = 'local_gestaoacademica_lista_presenca_evento';
    public const TABELA_ALUNO = 'local_gestaoacademica_lista_presenca_aluno';

    /** Presença. */
    public const PRESENTE = 'P';
    public const AUSENTE = 'A';

    /** Limite de minutos aceito no tipo. */
    private const TEMPO_MAXIMO = 1440;

    /**
     * Próximo código da etapa.
     *
     * @param string $campo tipo, motivo ou lista
     * @return string
     */
    public static function proximo_codigo(string $campo): string {
        return match ($campo) {
            self::MOTIVO => comum::proximo_codigo(self::TABELA_MOTIVO, self::PREFIXO_MOTIVO),
            self::LISTA => comum::proximo_codigo(enquetes::TABELA_ENQUETE, self::PREFIXO_LISTA),
            default => comum::proximo_codigo(enquetes::TABELA_TIPO, self::PREFIXO_TIPO),
        };
    }

    /**
     * Lista tudo o que as telas de gestão precisam.
     *
     * @return array
     */
    public static function listar(): array {
        global $DB;
        $tipos = self::listar_tipos();
        $motivos = self::listar_motivos();
        $listas = self::listar_listas();
        return ['tipos' => $tipos, 'motivos' => $motivos, 'listas' => $listas];
    }

    /**
     * Tipos de lista de presença, com a fila e o tempo limite.
     *
     * @return array
     */
    public static function listar_tipos(): array {
        global $DB;
        $tempos = $DB->get_records_menu(self::TABELA_TIPO, null, '', 'tipoid, tempolimite');
        $saida = [];
        foreach (enquetes::listar_tipos(self::MODALIDADE) as $tipo) {
            $saida[] = self::formatar_tipo($tipo, $tempos);
        }
        return $saida;
    }

    /**
     * Detalhe do tipo.
     *
     * @param int $id
     * @return array
     */
    public static function detalhar_tipo(int $id): array {
        global $DB;
        $tipo = $DB->get_record(enquetes::TABELA_TIPO, ['id' => $id, 'modalidade' => self::MODALIDADE], '*', MUST_EXIST);
        $tempo = (int) $DB->get_field(self::TABELA_TIPO, 'tempolimite', ['tipoid' => $id]);
        return self::formatar_tipo($tipo, [$id => $tempo]);
    }

    /**
     * Converte o tipo no formato da API.
     *
     * @param \stdClass $tipo
     * @param array $tempos tipoid => minutos
     * @return array
     */
    private static function formatar_tipo(\stdClass $tipo, array $tempos): array {
        return [
            'id' => (int) $tipo->id,
            'entidade' => self::TIPO,
            'name' => (string) $tipo->name,
            'code' => (string) $tipo->code,
            'description' => (string) ($tipo->description ?? ''),
            'tempolimite' => (int) ($tempos[(int) $tipo->id] ?? 0),
            'tarefas' => tarefas::listar_tarefas((int) $tipo->id),
            'timecreated' => (int) $tipo->timecreated,
            'timemodified' => (int) $tipo->timemodified,
        ];
    }

    /**
     * Salva o tipo e o tempo limite.
     *
     * O tipo (TLPR) fica em `_enquete_tipo`, como os demais tipos do fluxo, e o
     * tempo limite numa tabela satélite por `tipoid`. As duas gravações vão na
     * mesma transação externa: `enquetes::salvar_tipo()` abre uma transação
     * delegada aninhada, que só efetiva o commit no nível mais externo — sem
     * isso, uma falha na satélite deixava o tipo gravado sem o tempo limite.
     *
     * @param array $dados name, code, description, tempolimite, tarefas, id
     * @param int $userid
     * @return int
     */
    public static function salvar_tipo(array $dados, int $userid): int {
        global $DB;
        $tempolimite = (int) ($dados['tempolimite'] ?? 0);
        if ($tempolimite <= 0 || $tempolimite > self::TEMPO_MAXIMO) {
            throw new \moodle_exception('erro_lista_presenca_tempo', 'local_gestaoacademica');
        }
        if (trim((string) ($dados['code'] ?? '')) === '') {
            $dados['code'] = self::proximo_codigo(self::TIPO);
        }

        $transacao = $DB->start_delegated_transaction();
        try {
            $id = enquetes::salvar_tipo($dados, $userid, self::MODALIDADE);
            $agora = time();
            $atual = $DB->get_record(self::TABELA_TIPO, ['tipoid' => $id]);
            $registro = (object) [
                'tipoid' => $id,
                'tempolimite' => $tempolimite,
                'timemodified' => $agora,
                'usermodified' => $userid,
            ];
            if ($atual) {
                $registro->id = (int) $atual->id;
                $DB->update_record(self::TABELA_TIPO, $registro);
            } else {
                $registro->timecreated = $agora;
                $DB->insert_record(self::TABELA_TIPO, $registro);
            }
            $transacao->allow_commit();
        } catch (\Throwable $e) {
            $transacao->rollback($e);
            throw $e;
        }
        return $id;
    }

    /**
     * Exclui um tipo ainda não usado por lista.
     *
     * A satélite e o tipo saem na mesma transação externa, pela mesma razão de
     * `salvar_tipo()`: `enquetes::excluir()` abre transação delegada aninhada e
     * só o commit externo efetiva as duas exclusões.
     *
     * @param int $id
     */
    public static function excluir_tipo(int $id): void {
        global $DB;
        if ($DB->get_field(enquetes::TABELA_TIPO, 'modalidade', ['id' => $id]) !== self::MODALIDADE) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        if ($DB->record_exists(enquetes::TABELA_ENQUETE, ['tipoid' => $id, 'modalidade' => self::MODALIDADE])) {
            throw new \moodle_exception('erro_tipo_lista_presenca_em_uso', 'local_gestaoacademica');
        }

        $transacao = $DB->start_delegated_transaction();
        try {
            $DB->delete_records(self::TABELA_TIPO, ['tipoid' => $id]);
            enquetes::excluir('tipo', $id);
            $transacao->allow_commit();
        } catch (\Throwable $e) {
            $transacao->rollback($e);
            throw $e;
        }
    }

    /**
     * Motivos de ausência.
     *
     * @return array
     */
    public static function listar_motivos(): array {
        global $DB;
        $saida = [];
        foreach ($DB->get_records(self::TABELA_MOTIVO, null, 'name ASC, id ASC') as $registro) {
            $saida[] = self::formatar_motivo($registro);
        }
        return $saida;
    }

    /**
     * Detalhe do motivo.
     *
     * @param int $id
     * @return array
     */
    public static function detalhar_motivo(int $id): array {
        global $DB;
        return self::formatar_motivo($DB->get_record(self::TABELA_MOTIVO, ['id' => $id], '*', MUST_EXIST));
    }

    /**
     * Converte o motivo no formato da API.
     *
     * @param \stdClass $registro
     * @return array
     */
    private static function formatar_motivo(\stdClass $registro): array {
        return [
            'id' => (int) $registro->id,
            'entidade' => self::MOTIVO,
            'name' => (string) $registro->name,
            'sigla' => (string) $registro->sigla,
            'code' => (string) $registro->code,
            'description' => (string) ($registro->description ?? ''),
            'timecreated' => (int) $registro->timecreated,
            'timemodified' => (int) $registro->timemodified,
        ];
    }

    /**
     * Salva um motivo.
     *
     * @param array $dados name, sigla, code, description, id
     * @param int $userid
     * @return int
     */
    public static function salvar_motivo(array $dados, int $userid): int {
        global $DB;
        $id = (int) ($dados['id'] ?? 0);
        $nome = trim((string) ($dados['name'] ?? ''));
        $sigla = trim((string) ($dados['sigla'] ?? ''));
        if ($nome === '') {
            throw new \moodle_exception('erro_nome_obrigatorio', 'local_gestaoacademica');
        }
        if ($sigla === '') {
            throw new \moodle_exception('erro_lista_presenca_sigla', 'local_gestaoacademica');
        }
        if ($id > 0 && !$DB->record_exists(self::TABELA_MOTIVO, ['id' => $id])) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $codigo = $id > 0
            ? (string) $DB->get_field(self::TABELA_MOTIVO, 'code', ['id' => $id], MUST_EXIST)
            : trim((string) ($dados['code'] ?? ''));
        if ($codigo === '') {
            $codigo = self::proximo_codigo(self::MOTIVO);
        }
        comum::garantir_codigo_unico(self::TABELA_MOTIVO, $codigo, $id);
        $agora = time();
        $registro = (object) [
            'name' => \core_text::substr($nome, 0, 255),
            'sigla' => \core_text::substr($sigla, 0, 32),
            'code' => \core_text::substr($codigo, 0, 32),
            'description' => (string) ($dados['description'] ?? ''),
            'timemodified' => $agora,
            'usermodified' => $userid,
        ];
        if ($id > 0) {
            $registro->id = $id;
            $DB->update_record(self::TABELA_MOTIVO, $registro);
            return $id;
        }
        $registro->timecreated = $agora;
        return (int) $DB->insert_record(self::TABELA_MOTIVO, $registro);
    }

    /**
     * Exclui um motivo que não esteja em uso.
     *
     * @param int $id
     */
    public static function excluir_motivo(int $id): void {
        global $DB;
        if ($DB->record_exists(self::TABELA_ALUNO, ['motivoid' => $id])) {
            throw new \moodle_exception('erro_motivo_lista_presenca_em_uso', 'local_gestaoacademica');
        }
        $DB->delete_records(self::TABELA_MOTIVO, ['id' => $id]);
    }

    /**
     * Listas já encaminhadas.
     *
     * @return array
     */
    public static function listar_listas(): array {
        global $DB;
        $registros = $DB->get_records(enquetes::TABELA_ENQUETE, ['modalidade' => self::MODALIDADE],
            'timecreated DESC, id DESC');
        if (!$registros) {
            return [];
        }
        $ids = array_map(static fn($registro): int => (int) $registro->id, $registros);
        $listas = [];
        foreach ($DB->get_records_list(self::TABELA_LISTA, 'enqueteid', $ids, '', '*') as $lista) {
            $listas[(int) $lista->enqueteid] = $lista;
        }
        $projetos = $DB->get_records_menu('local_gestaoacademica_projeto_pedagogico', null, '', 'id, name');
        $cursos = $DB->get_records_menu('course', null, '', 'id, fullname');
        $contagens = [];
        foreach ($DB->get_records_list(self::TABELA_ALUNO, 'listaid', array_keys($listas), '', 'id, listaid') as $aluno) {
            $contagens[(int) $aluno->listaid] = ($contagens[(int) $aluno->listaid] ?? 0) + 1;
        }
        $fluxos = tarefas::fluxo_por_enquetes($ids);
        $saida = [];
        foreach ($registros as $registro) {
            $id = (int) $registro->id;
            $lista = $listas[$id] ?? null;
            $saida[] = [
                'id' => $id,
                'enqueteid' => $id,
                'entidade' => self::LISTA,
                'name' => (string) $registro->name,
                'code' => (string) $registro->code,
                'description' => (string) ($registro->description ?? ''),
                'tipoid' => (int) $registro->tipoid,
                'projetoid' => (int) ($lista->projetoid ?? 0),
                'projetonome' => (string) ($projetos[(int) ($lista->projetoid ?? 0)] ?? ''),
                'cursoid' => (int) ($lista->cursoid ?? 0),
                'cursonome' => (string) ($cursos[(int) ($lista->cursoid ?? 0)] ?? ''),
                'estudantes' => (int) ($contagens[(int) ($lista->id ?? 0)] ?? 0),
                'observacoes' => (string) ($lista->observacoes ?? ''),
                'arquivado' => (int) $registro->arquivadaem > 0,
                'timecreated' => (int) $registro->timecreated,
                'etapaatual' => $fluxos[$id]['atual'] ?? null,
            ];
        }
        return $saida;
    }

    /**
     * Lista completa para as telas de consulta e de caixa.
     *
     * @param int $enqueteid
     * @return array
     */
    public static function detalhar_lista(int $enqueteid): array {
        global $DB;
        $enquete = $DB->get_record(enquetes::TABELA_ENQUETE,
            ['id' => $enqueteid, 'modalidade' => self::MODALIDADE], '*', MUST_EXIST);
        $lista = $DB->get_record(self::TABELA_LISTA, ['enqueteid' => $enqueteid]);
        if (!$lista) {
            throw new \moodle_exception('erro_lista_presenca_invalida', 'local_gestaoacademica');
        }
        $projeto = $DB->get_record('local_gestaoacademica_projeto_pedagogico',
            ['id' => (int) $lista->projetoid], 'id, name, code');
        $curso = $DB->get_record('course', ['id' => (int) $lista->cursoid], 'id, fullname, shortname');
        $tipo = self::detalhar_tipo((int) $lista->tipoid);
        $motivos = self::mapa_motivos();
        $alunos = [];
        foreach ($DB->get_records(self::TABELA_ALUNO, ['listaid' => (int) $lista->id], 'id ASC') as $aluno) {
            $usuario = $DB->get_record('user', ['id' => (int) $aluno->userid],
                'id, firstname, lastname, email, username');
            $alunos[] = [
                'id' => (int) $aluno->id,
                'userid' => (int) $aluno->userid,
                // Mesmo marcador dos demais serviços (não é texto fixo em pt).
                'nome' => $usuario ? fullname($usuario) : get_string('usuario_removido', 'local_gestaoacademica'),
                'email' => $usuario ? (string) $usuario->email : '',
                'presenca' => (string) $aluno->presenca,
                'motivoid' => (int) $aluno->motivoid,
                'motivo' => (string) ($motivos[(int) $aluno->motivoid] ?? ''),
            ];
        }
        return [
            'id' => (int) $lista->id,
            'enqueteid' => (int) $enquete->id,
            'entidade' => self::LISTA,
            'name' => (string) $enquete->name,
            'code' => (string) $enquete->code,
            'description' => (string) ($enquete->description ?? ''),
            'arquivado' => (int) $enquete->arquivadaem > 0,
            'arquivadaem' => (int) $enquete->arquivadaem,
            'tipoid' => (int) $lista->tipoid,
            'tiponome' => $tipo['name'],
            'tempolimite' => (int) $lista->tempolimite,
            'projetoid' => (int) $lista->projetoid,
            'projetonome' => $projeto ? $projeto->name : '',
            'projetocode' => $projeto ? $projeto->code : '',
            'cursoid' => (int) $lista->cursoid,
            'cursonome' => $curso ? $curso->fullname : '',
            'observacoes' => (string) ($lista->observacoes ?? ''),
            'timecreated' => (int) $enquete->timecreated,
            'eventos' => self::eventos_da_lista((int) $lista->id),
            'alunos' => $alunos,
            'etapas' => tarefas::listar_etapas($enqueteid),
            'etapaatual' => tarefas::etapa_atual_detalhada($enqueteid),
        ];
    }

    /**
     * Motivos indexados por id.
     *
     * @return array
     */
    private static function mapa_motivos(): array {
        global $DB;
        $mapa = [];
        foreach (self::listar_motivos() as $motivo) {
            $mapa[$motivo['id']] = $motivo['name'] . ' (' . $motivo['sigla'] . ')';
        }
        return $mapa;
    }

    /**
     * Eventos de uma lista, com os dados que a tela mostra.
     *
     * @param int $listaid
     * @return array
     */
    private static function eventos_da_lista(int $listaid): array {
        global $DB;
        $saida = [];
        foreach ($DB->get_records(self::TABELA_EVENTO, ['listaid' => $listaid], 'data ASC, starttime ASC, id ASC') as $evento) {
            $saida[] = self::formatar_evento_lista($evento);
        }
        return $saida;
    }

    /**
     * Formata o evento gravado na lista.
     *
     * @param \stdClass $evento
     * @return array
     */
    private static function formatar_evento_lista(\stdClass $evento): array {
        return [
            'id' => (int) $evento->id,
            'eventoid' => (int) $evento->eventoid,
            'data' => (int) $evento->data,
            'nome' => (string) $evento->name,
            'starttime' => (string) $evento->starttime,
            'endtime' => (string) $evento->endtime,
            'unidadeids' => comum::ids_array(json_decode((string) $evento->unidadeids, true)),
            'courseids' => comum::ids_array(json_decode((string) $evento->courseids, true)),
        ];
    }

    /**
     * Eventos da programação no mês, filtrados pela docência em vigor.
     *
     * @param int $agendaid 0 para todas as agendas
     * @param int $inicio timestamp do primeiro dia do mês
     * @param int $fim timestamp do último dia do mês
     * @param int $userid
     * @return array
     */
    public static function eventos_do_mes(int $agendaid, int $inicio, int $fim, int $userid): array {
        global $DB;
        $unidadesdocente = publicacoes::unidades_em_vigor($userid);
        if (!$unidadesdocente) {
            return [];
        }
        $params = ['inicio' => $inicio, 'fim' => $fim];
        $filtroagenda = '';
        if ($agendaid > 0) {
            $filtroagenda = ' AND p.agendaid = :agendaid';
            $params['agendaid'] = $agendaid;
        }
        $sql = "SELECT ev.id, ev.name, ev.starttime, ev.endtime, ev.unidadeids,
                       d.data, p.agendaid, a.name AS agendanome
                  FROM {" . programacao::TABELA_EVENTO . "} ev
                  JOIN {" . programacao::TABELA_DIA . "} d ON d.id = ev.diaid
                  JOIN {" . programacao::TABELA_PROGRAMACAO . "} p ON p.id = d.programacaoid
                  JOIN {" . programacao::TABELA_AGENDA . "} a ON a.id = p.agendaid
                 WHERE d.data BETWEEN :inicio AND :fim$filtroagenda
              ORDER BY d.data ASC, ev.starttime ASC, ev.id ASC";
        $nomescursos = $DB->get_records_menu('course', null, '', 'id, fullname');
        // A tela mostra a unidade curricular da docência, não o curso do Moodle.
        $nomesunidades = $DB->get_records_menu('local_gestaoacademica_unidade_curricular', null, '', 'id, name');
        $saida = [];
        foreach ($DB->get_records_sql($sql, $params) as $evento) {
            $unidades = comum::ids_array(json_decode((string) $evento->unidadeids, true));
            $permitidas = array_values(array_intersect($unidades, $unidadesdocente));
            if (!$permitidas) {
                continue;
            }
            $cursos = self::cursos_das_unidades($permitidas);
            $saida[] = [
                'id' => (int) $evento->id,
                'name' => (string) $evento->name,
                'data' => (int) $evento->data,
                'starttime' => (string) $evento->starttime,
                'endtime' => (string) $evento->endtime,
                'agendaid' => (int) $evento->agendaid,
                'agendanome' => (string) $evento->agendanome,
                'unidadeids' => $unidades,
                'unidadesdocente' => $permitidas,
                'unidades' => array_values(array_map(
                    static fn(int $id): string => (string) ($nomesunidades[$id] ?? ('#' . $id)),
                    $permitidas
                )),
                'courseids' => $cursos,
                'cursos' => array_values(array_map(
                    static fn(int $id): string => (string) ($nomescursos[$id] ?? ('#' . $id)),
                    $cursos
                )),
            ];
        }
        return $saida;
    }

    /**
     * Cursos do Moodle vinculados às unidades curriculares.
     *
     * @param int[] $unidadeids
     * @return int[]
     */
    public static function cursos_das_unidades(array $unidadeids): array {
        global $DB;
        $ids = comum::ids_array($unidadeids);
        if (!$ids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'uni');
        $cursos = [];
        foreach ($DB->get_fieldset_select('local_gestaoacademica_curriculo_vinculo', 'courseids',
                "unidadecurricularid $insql", $params) as $json) {
            $cursos = array_merge($cursos, comum::ids_array(json_decode((string) $json, true)));
        }
        return array_values(array_unique($cursos));
    }

    /**
     * Projetos pedagógicos relacionados às unidades.
     *
     * @param int[] $unidadeids
     * @return array
     */
    public static function projetos_das_unidades(array $unidadeids): array {
        global $DB;
        $ids = comum::ids_array($unidadeids);
        if (!$ids) {
            return [];
        }
        $curriculos = self::curriculos_das_unidades($ids);
        if (!$curriculos) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($curriculos, SQL_PARAMS_NAMED, 'cur');
        $projetoids = array_map('intval', $DB->get_fieldset_select('local_gestaoacademica_curso_vinculo',
            'projetoid', "curriculoid $insql", $params));
        $projetoids = array_values(array_unique(array_filter($projetoids)));
        if (!$projetoids) {
            return [];
        }
        $projetos = $DB->get_records_list('local_gestaoacademica_projeto_pedagogico', 'id', $projetoids, 'name ASC', 'id, name, code');
        return array_values(array_map(static fn($projeto): array => [
            'id' => (int) $projeto->id,
            'name' => (string) $projeto->name,
            'code' => (string) $projeto->code,
        ], $projetos));
    }

    /**
     * Currículos em que as unidades aparecem.
     *
     * @param int[] $unidadeids
     * @return int[]
     */
    private static function curriculos_das_unidades(array $unidadeids): array {
        global $DB;
        if (!$unidadeids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($unidadeids, SQL_PARAMS_NAMED, 'uni');
        return array_values(array_unique(array_map('intval', $DB->get_fieldset_select(
            'local_gestaoacademica_curriculo_vinculo', 'curriculoid', "unidadecurricularid $insql", $params))));
    }

    /**
     * Estudantes inscritos no curso e na turma do projeto selecionado.
     *
     * @param int $cursoid curso do Moodle
     * @param int $projetoid
     * @param int[] $unidadeids
     * @return array
     */
    public static function estudantes_do_projeto(int $cursoid, int $projetoid, array $unidadeids): array {
        global $DB;
        $curso = $DB->get_record('course', ['id' => $cursoid], 'id', MUST_EXIST);
        $curriculos = self::curriculos_das_unidades(comum::ids_array($unidadeids));
        if (!$curriculos) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($curriculos, SQL_PARAMS_NAMED, 'cur');
        $params['projetoid'] = $projetoid;
        $turmaids = [];
        foreach ($DB->get_fieldset_select('local_gestaoacademica_curso_vinculo', 'turmaids',
                "projetoid = :projetoid AND curriculoid $insql", $params) as $json) {
            $turmaids = array_merge($turmaids, comum::ids_array(json_decode((string) $json, true)));
        }
        $turmaids = array_values(array_unique($turmaids));
        if (!$turmaids) {
            return [];
        }
        $porTurma = [];
        foreach ($DB->get_records_list('local_gestaoacademica_turma', 'id', $turmaids, '', 'id, userids') as $turma) {
            $porTurma = array_merge($porTurma, comum::ids_array(json_decode((string) $turma->userids, true)));
        }
        $permitidos = array_flip(array_values(array_unique($porTurma)));
        $contexto = \context_course::instance((int) $curso->id);
        $inscritos = \get_enrolled_users($contexto, '', 0,
            'u.id, u.firstname, u.lastname, u.email, u.username', 'u.lastname ASC, u.firstname ASC');
        $saida = [];
        foreach ($inscritos as $usuario) {
            if (!isset($permitidos[(int) $usuario->id]) || !self::eh_estudante((int) $usuario->id, $contexto)) {
                continue;
            }
            $saida[] = [
                'id' => (int) $usuario->id,
                'nome' => fullname($usuario),
                'email' => (string) $usuario->email,
                'username' => (string) $usuario->username,
            ];
        }
        return $saida;
    }

    /**
     * Estudantes inscritos no curso (para escolher o primeiro responsável).
     *
     * @param int $cursoid
     * @return array
     */
    public static function estudantes_do_curso(int $cursoid): array {
        global $DB;
        $curso = $DB->get_record('course', ['id' => $cursoid], 'id', MUST_EXIST);
        $contexto = \context_course::instance((int) $curso->id);
        $inscritos = \get_enrolled_users($contexto, '', 0,
            'u.id, u.firstname, u.lastname, u.email, u.username', 'u.lastname ASC, u.firstname ASC');
        $saida = [];
        foreach ($inscritos as $usuario) {
            if (!self::eh_estudante((int) $usuario->id, $contexto)) {
                continue;
            }
            $saida[] = [
                'id' => (int) $usuario->id,
                'nome' => fullname($usuario),
                'email' => (string) $usuario->email,
                'username' => (string) $usuario->username,
            ];
        }
        return $saida;
    }

    /**
     * Confere se o usuário tem o papel de estudante no curso.
     *
     * @param int $userid
     * @param \context_course $contexto
     * @return bool
     */
    private static function eh_estudante(int $userid, \context_course $contexto): bool {
        global $DB;
        $roleid = (int) $DB->get_field('role', 'id', ['shortname' => 'student']);
        return $roleid > 0 && user_has_role_assignment($userid, $roleid, $contexto->id);
    }

    /**
     * Salva a lista, as presenças, os eventos e encaminha o fluxo.
     *
     * @param array $dados name, code, description, tipoid, projetoid, responsavelid,
     *                     observacoes, eventos (ids), alunos ({userid, presenca})
     * @param int $userid docente que está criando
     * @return int id do registro em `_enquete`
     */
    public static function salvar_lista(array $dados, int $userid): int {
        global $DB;
        $tipoid = (int) ($dados['tipoid'] ?? 0);
        $tipo = self::detalhar_tipo($tipoid);
        $tempolimite = (int) $tipo['tempolimite'];
        if ($tempolimite <= 0) {
            throw new \moodle_exception('erro_lista_presenca_tempo', 'local_gestaoacademica');
        }
        $nome = trim((string) ($dados['name'] ?? ''));
        if ($nome === '') {
            throw new \moodle_exception('erro_nome_obrigatorio', 'local_gestaoacademica');
        }
        $eventoids = comum::ids_array($dados['eventos'] ?? []);
        if (!$eventoids) {
            throw new \moodle_exception('erro_lista_presenca_eventos', 'local_gestaoacademica');
        }
        $eventos = self::carregar_eventos($eventoids);
        if (count($eventos) !== count($eventoids)) {
            throw new \moodle_exception('erro_lista_presenca_evento_invalido', 'local_gestaoacademica');
        }
        $unidadesdocente = publicacoes::unidades_em_vigor($userid);
        $unidades = [];
        $cursoscomuns = null;
        $primeiro = null;
        foreach ($eventos as $evento) {
            $unidadesevento = comum::ids_array(json_decode((string) $evento->unidadeids, true));
            $permitidas = array_values(array_intersect($unidadesevento, $unidadesdocente));
            if (!$permitidas) {
                throw new \moodle_exception('erro_lista_presenca_sem_docencia', 'local_gestaoacademica');
            }
            $unidades = array_merge($unidades, $permitidas);
            $cursos = self::cursos_das_unidades($permitidas);
            if (!$cursos) {
                throw new \moodle_exception('erro_lista_presenca_sem_curso', 'local_gestaoacademica');
            }
            $cursoscomuns = $cursoscomuns === null ? $cursos : array_values(array_intersect($cursoscomuns, $cursos));
            $inicio = (int) $evento->data + self::segundos_do_horario((string) $evento->starttime);
            if ($primeiro === null || $inicio < $primeiro) {
                $primeiro = $inicio;
            }
        }
        $unidades = array_values(array_unique($unidades));
        if (!$cursoscomuns) {
            throw new \moodle_exception('erro_lista_presenca_cursos_diferentes', 'local_gestaoacademica');
        }
        // A regra do tempo limite usa o primeiro evento em ordem cronológica.
        if ($primeiro === null || time() >= $primeiro + ($tempolimite * MINSECS)) {
            throw new \moodle_exception('erro_lista_presenca_fora_do_prazo', 'local_gestaoacademica');
        }
        $cursoid = (int) reset($cursoscomuns);
        $projetoid = (int) ($dados['projetoid'] ?? 0);
        $projetos = array_column(self::projetos_das_unidades($unidades), 'id');
        if ($projetoid <= 0 || !in_array($projetoid, $projetos, true)) {
            throw new \moodle_exception('erro_lista_presenca_projeto_invalido', 'local_gestaoacademica');
        }
        $estudantes = self::estudantes_do_projeto($cursoid, $projetoid, $unidades);
        if (!$estudantes) {
            throw new \moodle_exception('erro_lista_presenca_sem_estudantes', 'local_gestaoacademica');
        }
        $porid = [];
        foreach ($estudantes as $estudante) {
            $porid[$estudante['id']] = $estudante;
        }
        $alunos = is_array($dados['alunos'] ?? null) ? $dados['alunos'] : [];
        $presencas = [];
        foreach ($alunos as $aluno) {
            $alunoid = (int) ($aluno['userid'] ?? 0);
            $presenca = strtoupper((string) ($aluno['presenca'] ?? ''));
            if (!isset($porid[$alunoid]) || !in_array($presenca, [self::PRESENTE, self::AUSENTE], true)) {
                throw new \moodle_exception('erro_lista_presenca_presenca_invalida', 'local_gestaoacademica');
            }
            $presencas[$alunoid] = $presenca;
        }
        foreach (array_keys($porid) as $alunoid) {
            if (!isset($presencas[$alunoid])) {
                throw new \moodle_exception('erro_lista_presenca_presenca_incompleta', 'local_gestaoacademica');
            }
        }
        $responsavelid = (int) ($dados['responsavelid'] ?? 0);
        $inscritos = self::estudantes_do_curso($cursoid);
        $idsinscritos = array_column($inscritos, 'id');
        if (!in_array($responsavelid, $idsinscritos, true)) {
            throw new \moodle_exception('erro_lista_presenca_responsavel', 'local_gestaoacademica');
        }

        $agora = time();
        $transacao = $DB->start_delegated_transaction();
        try {
            $enquete = (object) [
                'name' => \core_text::substr($nome, 0, 255),
                'code' => self::proximo_codigo(self::LISTA),
                'tipoid' => $tipoid,
                'modeloid' => 0,
                'description' => (string) ($dados['description'] ?? ''),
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
            ];
            comum::garantir_codigo_unico(enquetes::TABELA_ENQUETE, $enquete->code);
            $enqueteid = (int) $DB->insert_record(enquetes::TABELA_ENQUETE, $enquete);

            $listaid = (int) $DB->insert_record(self::TABELA_LISTA, (object) [
                'enqueteid' => $enqueteid,
                'tipoid' => $tipoid,
                'tempolimite' => $tempolimite,
                'projetoid' => $projetoid,
                'cursoid' => $cursoid,
                'observacoes' => (string) ($dados['observacoes'] ?? ''),
                'timecreated' => $agora,
                'timemodified' => $agora,
                'usermodified' => $userid,
            ]);

            $ordem = 0;
            foreach ($eventos as $evento) {
                $unidadesevento = comum::ids_array(json_decode((string) $evento->unidadeids, true));
                $permitidas = array_values(array_intersect($unidadesevento, $unidadesdocente));
                $DB->insert_record(self::TABELA_EVENTO, (object) [
                    'listaid' => $listaid,
                    'eventoid' => (int) $evento->id,
                    'data' => (int) $evento->data,
                    'name' => (string) $evento->name,
                    'starttime' => (string) $evento->starttime,
                    'endtime' => (string) $evento->endtime,
                    'unidadeids' => json_encode($permitidas),
                    'courseids' => json_encode(self::cursos_das_unidades($permitidas)),
                    'sortorder' => $ordem++,
                    'timecreated' => $agora,
                    'timemodified' => $agora,
                ]);
            }
            foreach ($presencas as $alunoid => $presenca) {
                $DB->insert_record(self::TABELA_ALUNO, (object) [
                    'listaid' => $listaid,
                    'userid' => $alunoid,
                    'presenca' => $presenca,
                    'motivoid' => 0,
                    'timecreated' => $agora,
                    'timemodified' => $agora,
                    'usermodified' => $userid,
                ]);
            }

            tarefas::copiar_para_enquete($tipoid, $enqueteid, $userid);
            // O estudante escolhido substitui o responsável da primeira tarefa.
            $primeira = $DB->get_record(tarefas::TABELA_ETAPA,
                ['enqueteid' => $enqueteid, 'ordem' => 1], '*', MUST_EXIST);
            $DB->update_record(tarefas::TABELA_ETAPA, (object) [
                'id' => (int) $primeira->id,
                'userid' => $responsavelid,
                'timemodified' => $agora,
                'usermodified' => $userid,
            ]);
            caixas::entregar_etapa_inicial($enqueteid, $userid);
            $transacao->allow_commit();
        } catch (\Throwable $e) {
            $transacao->rollback($e);
            throw $e;
        }
        return $enqueteid;
    }

    /**
     * Carrega os eventos da programação pelos ids, com o dia e a agenda.
     *
     * @param int[] $eventoids
     * @return array
     */
    private static function carregar_eventos(array $eventoids): array {
        global $DB;
        if (!$eventoids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($eventoids, SQL_PARAMS_NAMED, 'ev');
        $sql = "SELECT ev.id, ev.name, ev.starttime, ev.endtime, ev.unidadeids, d.data, p.agendaid
                  FROM {" . programacao::TABELA_EVENTO . "} ev
                  JOIN {" . programacao::TABELA_DIA . "} d ON d.id = ev.diaid
                  JOIN {" . programacao::TABELA_PROGRAMACAO . "} p ON p.id = d.programacaoid
                 WHERE ev.id $insql";
        return array_values($DB->get_records_sql($sql, $params));
    }

    /**
     * Segundos de um horário HH:MM.
     *
     * @param string $horario
     * @return int
     */
    private static function segundos_do_horario(string $horario): int {
        $partes = explode(':', $horario);
        return (int) ($partes[0] ?? 0) * HOURSECS + (int) ($partes[1] ?? 0) * MINSECS;
    }

    /**
     * Dados da lista para o responsável pela primeira tarefa.
     *
     * @param int $enqueteid
     * @param int $userid
     * @return array
     */
    public static function obter_para_caixa(int $enqueteid, int $userid): array {
        global $DB;
        $lista = self::detalhar_lista($enqueteid);
        if (!$DB->record_exists(caixas::TABELA_CAIXA, ['enqueteid' => $enqueteid, 'userid' => $userid])) {
            throw new \moodle_exception('erro_enquete_nao_disponivel', 'local_gestaoacademica');
        }
        $primeira = $DB->get_record(tarefas::TABELA_ETAPA,
            ['enqueteid' => $enqueteid, 'ordem' => 1], '*', MUST_EXIST);
        $atual = tarefas::etapa_atual($enqueteid);
        $pode = (int) $primeira->userid === $userid
            && $atual && (int) $atual->ordem === 1
            && (string) $primeira->situacao === tarefas::PENDENTE;
        $lista['pode_motivos'] = $pode;
        $lista['primeiro_responsavel'] = (int) $primeira->userid;
        // Os motivos seguem no próprio detalhe autorizado pela linha da caixa: o
        // estudante responsável não tem `view` para chamar lista_presenca_listar.
        $lista['motivos'] = self::listar_motivos();
        return $lista;
    }

    /**
     * Grava os motivos dos ausentes e conclui a primeira tarefa.
     *
     * @param int $enqueteid
     * @param int $userid
     * @param array $motivos userid => motivoid
     * @return array resultado de caixas::concluir_etapa
     */
    public static function salvar_motivos(int $enqueteid, int $userid, array $motivos): array {
        global $DB;
        $lista = $DB->get_record(self::TABELA_LISTA, ['enqueteid' => $enqueteid]);
        if (!$lista) {
            throw new \moodle_exception('erro_lista_presenca_invalida', 'local_gestaoacademica');
        }
        $primeira = $DB->get_record(tarefas::TABELA_ETAPA,
            ['enqueteid' => $enqueteid, 'ordem' => 1], '*', MUST_EXIST);
        $atual = tarefas::etapa_atual($enqueteid);
        if ((int) $primeira->userid !== $userid || !$atual || (int) $atual->ordem !== 1
                || (string) $primeira->situacao !== tarefas::PENDENTE) {
            throw new \moodle_exception('erro_lista_presenca_motivos_etapa', 'local_gestaoacademica');
        }
        $validos = array_column(self::listar_motivos(), 'id');
        $ausentes = $DB->get_records(self::TABELA_ALUNO, ['listaid' => (int) $lista->id, 'presenca' => self::AUSENTE]);
        $transacao = $DB->start_delegated_transaction();
        try {
            foreach ($ausentes as $aluno) {
                $motivoid = (int) ($motivos[(int) $aluno->userid] ?? 0);
                if ($motivoid <= 0 || !in_array($motivoid, $validos, true)) {
                    throw new \moodle_exception('erro_lista_presenca_motivo_obrigatorio', 'local_gestaoacademica');
                }
                $DB->update_record(self::TABELA_ALUNO, (object) [
                    'id' => (int) $aluno->id,
                    'motivoid' => $motivoid,
                    'timemodified' => time(),
                    'usermodified' => $userid,
                ]);
            }
            $resultado = caixas::concluir_etapa($enqueteid, $userid);
            $transacao->allow_commit();
        } catch (\Throwable $e) {
            $transacao->rollback($e);
            throw $e;
        }
        return $resultado;
    }

    /**
     * Resultado da lista para Análise, Arquivo e detalhe somente leitura.
     *
     * @param int $enqueteid
     * @return array
     */
    public static function resultado(int $enqueteid): array {
        global $DB;
        $lista = $DB->get_record(self::TABELA_LISTA, ['enqueteid' => $enqueteid]);
        if (!$lista) {
            return ['lista' => null, 'eventos' => [], 'alunos' => []];
        }
        $detalhe = self::detalhar_lista($enqueteid);
        return [
            'lista' => [
                'tempo_limite' => (int) $detalhe['tempolimite'],
                'projetonome' => $detalhe['projetonome'],
                'projetocode' => $detalhe['projetocode'],
                'cursonome' => $detalhe['cursonome'],
                'observacoes' => $detalhe['observacoes'],
            ],
            'eventos' => $detalhe['eventos'],
            'alunos' => $detalhe['alunos'],
        ];
    }

    /**
     * Exclui a lista com eventos, alunos e o rastro do fluxo.
     *
     * @param int $enqueteid
     */
    public static function excluir_lista(int $enqueteid): void {
        global $DB;
        $lista = $DB->get_record(self::TABELA_LISTA, ['enqueteid' => $enqueteid]);
        if (!$lista) {
            throw new \moodle_exception('erro_lista_presenca_invalida', 'local_gestaoacademica');
        }
        $transacao = $DB->start_delegated_transaction();
        try {
            $DB->delete_records(self::TABELA_ALUNO, ['listaid' => (int) $lista->id]);
            $DB->delete_records(self::TABELA_EVENTO, ['listaid' => (int) $lista->id]);
            $DB->delete_records(self::TABELA_LISTA, ['id' => (int) $lista->id]);
            enquetes::excluir('enquete', $enqueteid);
            $transacao->allow_commit();
        } catch (\Throwable $e) {
            $transacao->rollback($e);
            throw $e;
        }
    }

    /**
     * Listas vinculadas a eventos, para sinalizar o vínculo na programação.
     *
     * @param int[] $eventoids
     * @return array eventoid => [{id, code, name}]
     */
    public static function por_eventos(array $eventoids): array {
        global $DB;
        $ids = comum::ids_array($eventoids);
        if (!$ids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'ev');
        $sql = "SELECT le.eventoid, l.enqueteid, e.name, e.code
                  FROM {" . self::TABELA_EVENTO . "} le
                  JOIN {" . self::TABELA_LISTA . "} l ON l.id = le.listaid
                  JOIN {" . enquetes::TABELA_ENQUETE . "} e ON e.id = l.enqueteid
                 WHERE le.eventoid $insql
              ORDER BY e.name ASC";
        $saida = [];
        $registros = $DB->get_recordset_sql($sql, $params);
        foreach ($registros as $registro) {
            $saida[(int) $registro->eventoid][] = [
                'id' => (int) $registro->enqueteid,
                'name' => (string) $registro->name,
                'code' => (string) $registro->code,
            ];
        }
        $registros->close();
        return $saida;
    }
}
