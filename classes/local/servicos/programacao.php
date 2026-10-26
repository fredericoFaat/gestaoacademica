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
 * Serviço da programação de agendas (AGENTS.md §16).
 *
 * O fluxo tem quatro etapas: tipo de agenda (TAGD), agenda (AGDA), modelo de
 * horário (MHRO) e a programação em si. O código de cada cadastro é gerado aqui,
 * no servidor, com prefixo e quatro números crescentes; o cliente nunca escolhe
 * nem altera o código. Cada agenda tem uma única programação, criada junto com
 * ela; a etapa de edição carrega os dias e eventos já gravados dessa agenda.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class programacao {
    /** Etapas do fluxo. */
    public const TIPO = 'tipo';
    public const AGENDA = 'agenda';
    public const MODELO = 'modelo';
    public const PROGRAMACAO = 'programacao';

    /** Tabelas do fluxo. */
    public const TABELA_TIPO = 'local_gestaoacademica_agenda_tipo';
    public const TABELA_AGENDA = 'local_gestaoacademica_agenda';
    public const TABELA_MODELO = 'local_gestaoacademica_horario_modelo';
    public const TABELA_MODELO_EVENTO = 'local_gestaoacademica_horario_modelo_evento';
    public const TABELA_PROGRAMACAO = 'local_gestaoacademica_programacao';
    public const TABELA_DIA = 'local_gestaoacademica_programacao_dia';
    public const TABELA_EVENTO = 'local_gestaoacademica_programacao_evento';

    /** Prefixos dos códigos automáticos. */
    public const PREFIXO_TIPO = 'TAGD';
    public const PREFIXO_AGENDA = 'AGDA';
    public const PREFIXO_MODELO = 'MHRO';

    /**
     * Próximo código da etapa, no formato PREFIXO + 4 números crescentes.
     *
     * @param string $campo tipo, agenda ou modelo
     * @return string
     */
    public static function proximo_codigo(string $campo): string {
        return comum::proximo_codigo(self::tabela($campo), self::prefixo($campo));
    }

    /**
     * Carrega as quatro listas do fluxo.
     *
     * @return array
     */
    public static function listar(): array {
        global $DB;

        $tipos = [];
        $tiposPorId = [];
        foreach ($DB->get_records(self::TABELA_TIPO, null, 'name ASC, id ASC') as $registro) {
            $tipos[] = self::formatar($registro, self::TIPO);
            $tiposPorId[(int) $registro->id] = $registro;
        }

        $agendas = [];
        foreach ($DB->get_records(self::TABELA_AGENDA, null, 'name ASC, id ASC') as $registro) {
            $agendas[] = self::formatar($registro, self::AGENDA, [], $tiposPorId);
        }

        $eventosPorModelo = self::eventos_por_modelo();
        $modelos = [];
        foreach ($DB->get_records(self::TABELA_MODELO, null, 'name ASC, id ASC') as $registro) {
            $modelos[] = self::formatar($registro, self::MODELO, $eventosPorModelo[(int) $registro->id] ?? []);
        }

        $agendasPorId = $DB->get_records(self::TABELA_AGENDA, null, '', 'id, name, code');
        $modelosPorId = $DB->get_records(self::TABELA_MODELO, null, '', 'id, name, code');
        $totais = self::totais_por_programacao();
        $programacoes = [];
        foreach ($DB->get_records(self::TABELA_PROGRAMACAO, null, 'id DESC') as $registro) {
            $programacoes[] = self::formatar_programacao($registro, $agendasPorId, $modelosPorId, $totais);
        }

        return [
            'tipos' => $tipos,
            'agendas' => $agendas,
            'modelos' => $modelos,
            'programacoes' => $programacoes,
        ];
    }

    /**
     * Detalha uma etapa do fluxo.
     *
     * @param string $campo tipo, agenda, modelo ou programacao
     * @param int $id
     * @return array
     */
    public static function detalhar(string $campo, int $id): array {
        global $DB;

        if ($id <= 0) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }

        if ($campo === self::PROGRAMACAO) {
            $registro = $DB->get_record(self::TABELA_PROGRAMACAO, ['id' => $id], '*', MUST_EXIST);
            $agendasPorId = $DB->get_records(self::TABELA_AGENDA, null, '', 'id, name, code');
            $modelosPorId = $DB->get_records(self::TABELA_MODELO, null, '', 'id, name, code');
            $detalhe = self::formatar_programacao($registro, $agendasPorId, $modelosPorId, []);
            $detalhe['dias'] = self::dias_da_programacao($id);
            return $detalhe;
        }

        $tabela = self::tabela($campo);
        $registro = $DB->get_record($tabela, ['id' => $id], '*', MUST_EXIST);
        $eventos = $campo === self::MODELO
            ? self::eventos_do_modelo($id)
            : [];
        $tiposPorId = $campo === self::AGENDA
            ? $DB->get_records(self::TABELA_TIPO, null, '', 'id, name, code')
            : [];
        return self::formatar($registro, $campo, $eventos, $tiposPorId);
    }

    /**
     * Salva um tipo de agenda (TAGD).
     *
     * @param array $dados
     * @param int $userid
     * @return int
     */
    public static function salvar_tipo(array $dados, int $userid): int {
        return self::salvar_registro(self::TIPO, $dados, $userid);
    }

    /**
     * Salva uma agenda (AGDA).
     *
     * @param array $dados
     * @param int $userid
     * @return int
     */
    public static function salvar_agenda(array $dados, int $userid): int {
        global $DB;

        $transacao = $DB->start_delegated_transaction();
        try {
            $id = self::salvar_registro(self::AGENDA, $dados, $userid);
            // Toda agenda nasce com a sua única programação; a etapa 4 apenas
            // edita essa linha. A agenda antiga também é completada aqui.
            self::garantir_programacao($id, $userid);
            $transacao->allow_commit();
        } catch (\Throwable $e) {
            $transacao->rollback($e);
            throw $e;
        }
        return $id;
    }

    /**
     * Salva um modelo de horário (MHRO) com os eventos escolhidos.
     *
     * @param array $dados
     * @param int $userid
     * @return int
     */
    public static function salvar_modelo(array $dados, int $userid): int {
        $eventos = self::normalizar_eventos($dados['eventos'] ?? []);
        $id = self::salvar_registro(self::MODELO, $dados, $userid);
        self::substituir_eventos_modelo($id, $eventos);
        return $id;
    }

    /**
     * Salva a programação com os dias e eventos escolhidos.
     *
     * @param array $dados
     * @param int $userid
     * @return int
     */
    public static function salvar_programacao(array $dados, int $userid): int {
        global $DB;

        $agendaid = (int) ($dados['agendaid'] ?? 0);
        $modeloid = (int) ($dados['modeloid'] ?? 0);

        if ($agendaid <= 0) {
            throw new \moodle_exception('erro_programacao_agenda_obrigatoria', 'local_gestaoacademica');
        }
        if (!$DB->record_exists(self::TABELA_AGENDA, ['id' => $agendaid])) {
            throw new \moodle_exception('erro_programacao_agenda_invalida', 'local_gestaoacademica');
        }
        if ($modeloid <= 0) {
            throw new \moodle_exception('erro_programacao_modelo_obrigatorio', 'local_gestaoacademica');
        }
        if (!$DB->record_exists(self::TABELA_MODELO, ['id' => $modeloid])) {
            throw new \moodle_exception('erro_programacao_modelo_invalido', 'local_gestaoacademica');
        }

        $dias = self::normalizar_dias($dados['dias'] ?? []);
        if (count($dias) === 0) {
            throw new \moodle_exception('erro_programacao_dias_obrigatorios', 'local_gestaoacademica');
        }

        $agora = time();
        // Moodle não tem $DB->transaction(): abre a transação delegada e fecha no fim.
        $transacao = $DB->start_delegated_transaction();
        try {
            // A gravação é sempre na programação da agenda: o cliente não
            // escolhe nem cria uma segunda linha.
            $id = self::garantir_programacao($agendaid, $userid);
            $registro = (object) [
                'id' => $id,
                'agendaid' => $agendaid,
                'modeloid' => $modeloid,
                'timemodified' => $agora,
                'usermodified' => $userid,
            ];
            $DB->update_record(self::TABELA_PROGRAMACAO, $registro);
            self::remover_dias($id);

            foreach ($dias as $data => $eventos) {
                $diaid = (int) $DB->insert_record(self::TABELA_DIA, (object) [
                    'programacaoid' => $id,
                    'data' => (int) $data,
                    'timecreated' => $agora,
                    'timemodified' => $agora,
                ]);
                $ordem = 0;
                foreach ($eventos as $evento) {
                    $DB->insert_record(self::TABELA_EVENTO, (object) [
                        'diaid' => $diaid,
                        'name' => $evento->name,
                        'starttime' => $evento->starttime,
                        'endtime' => $evento->endtime,
                        'unidadeids' => $evento->unidadeids,
                        'sortorder' => $ordem++,
                        'timecreated' => $agora,
                        'timemodified' => $agora,
                    ]);
                }
            }

            $transacao->allow_commit();
        } catch (\Throwable $e) {
            $transacao->rollback($e);
            throw $e;
        }

        return $id;
    }

    /**
     * Garante a linha única da programação da agenda, criando-a vazia se preciso.
     *
     * @param int $agendaid
     * @param int $userid
     * @return int
     */
    private static function garantir_programacao(int $agendaid, int $userid = 0): int {
        global $DB;

        $existente = $DB->get_record(self::TABELA_PROGRAMACAO, ['agendaid' => $agendaid], 'id', IGNORE_MISSING);
        if ($existente) {
            return (int) $existente->id;
        }

        $agora = time();
        try {
            return (int) $DB->insert_record(self::TABELA_PROGRAMACAO, (object) [
                'agendaid' => $agendaid,
                'modeloid' => 0,
                'timecreated' => $agora,
                'timemodified' => $agora,
                'usermodified' => $userid,
            ]);
        } catch (\dml_write_exception $e) {
            // Duas requisições podem criar a programação ao mesmo tempo; o
            // índice único por agenda deixa uma delas vencer.
            return (int) $DB->get_field(self::TABELA_PROGRAMACAO, 'id', ['agendaid' => $agendaid], MUST_EXIST);
        }
    }

    /**
     * Devolve a programação da agenda, se ela já existir.
     *
     * A agenda criada pelo fluxo já nasce com a programação, mas uma agenda
     * antiga (ou uma linha removida) pode não ter. Nesse caso a etapa mostra
     * o calendário vazio e a gravação cria a linha.
     *
     * @param int $agendaid
     * @return array|null
     */
    public static function por_agenda(int $agendaid): ?array {
        global $DB;

        if ($agendaid <= 0) {
            return null;
        }
        $id = (int) $DB->get_field(self::TABELA_PROGRAMACAO, 'id', ['agendaid' => $agendaid]);
        if ($id <= 0) {
            return null;
        }
        return self::detalhar(self::PROGRAMACAO, $id);
    }

    /**
     * Exclui uma etapa do fluxo, com as cascatas que ela exige.
     *
     * @param string $campo tipo, agenda, modelo ou programacao
     * @param int $id
     * @param int $userid
     */
    public static function excluir(string $campo, int $id, int $userid): void {
        global $DB;

        $tabela = self::tabela($campo);
        if ($id <= 0 || !$DB->record_exists($tabela, ['id' => $id])) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }

        if ($campo === self::TIPO
            && $DB->record_exists(self::TABELA_AGENDA, ['tipoid' => $id])) {
            throw new \moodle_exception('erro_tipo_agenda_em_uso', 'local_gestaoacademica');
        }
        if ($campo === self::MODELO
            && $DB->record_exists(self::TABELA_PROGRAMACAO, ['modeloid' => $id])) {
            throw new \moodle_exception('erro_modelo_horario_em_uso', 'local_gestaoacademica');
        }

        if ($campo === self::TIPO) {
            $DB->delete_records($tabela, ['id' => $id]);
            return;
        }

        $transacao = $DB->start_delegated_transaction();
        try {
            if ($campo === self::AGENDA) {
                // A agenda tem uma programação própria: excluir a agenda leva a
                // programação, os dias e os eventos dela junto.
                $programacoes = $DB->get_records(self::TABELA_PROGRAMACAO, ['agendaid' => $id]);
                foreach ($programacoes as $programacao) {
                    self::remover_dias((int) $programacao->id);
                    $DB->delete_records(self::TABELA_PROGRAMACAO, ['id' => $programacao->id]);
                }
            } else if ($campo === self::MODELO) {
                $DB->delete_records(self::TABELA_MODELO_EVENTO, ['modeloid' => $id]);
            } else {
                self::remover_dias($id);
            }
            $DB->delete_records($tabela, ['id' => $id]);
            $transacao->allow_commit();
        } catch (\Throwable $e) {
            $transacao->rollback($e);
            throw $e;
        }
    }

    /**
     * Salva os campos comuns de tipo, agenda e modelo, gerando o código no servidor.
     *
     * @param string $campo
     * @param array $dados
     * @param int $userid
     * @return int
     */
    private static function salvar_registro(string $campo, array $dados, int $userid): int {
        global $DB;

        $nome = trim((string) ($dados['name'] ?? ''));
        if ($nome === '') {
            throw new \moodle_exception('erro_nome_obrigatorio', 'local_gestaoacademica');
        }

        $tabela = self::tabela($campo);
        $id = (int) ($dados['id'] ?? 0);
        if ($id > 0 && !$DB->record_exists($tabela, ['id' => $id])) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }

        // O código é sempre do servidor: gerado na criação e preservado na edição.
        $codigo = $id > 0
            ? (string) $DB->get_field($tabela, 'code', ['id' => $id], MUST_EXIST)
            : self::proximo_codigo($campo);
        comum::garantir_codigo_unico($tabela, $codigo, $id);

        $registro = (object) [
            'name' => \core_text::substr($nome, 0, 255),
            'code' => \core_text::substr($codigo, 0, 32),
            'description' => (string) ($dados['description'] ?? ''),
            'timemodified' => time(),
            'usermodified' => $userid,
        ];

        // A agenda pertence a um tipo de agenda: a escolha é obrigatória e precisa existir.
        if ($campo === self::AGENDA) {
            $tipoid = (int) ($dados['tipoid'] ?? 0);
            if ($tipoid <= 0) {
                throw new \moodle_exception('erro_agenda_tipo_obrigatorio', 'local_gestaoacademica');
            }
            if (!$DB->record_exists(self::TABELA_TIPO, ['id' => $tipoid])) {
                throw new \moodle_exception('erro_agenda_tipo_invalido', 'local_gestaoacademica');
            }
            $registro->tipoid = $tipoid;
        }

        try {
            if ($id > 0) {
                $registro->id = $id;
                $DB->update_record($tabela, $registro);
                return $id;
            }
            $registro->timecreated = time();
            return (int) $DB->insert_record($tabela, $registro);
        } catch (\dml_write_exception $e) {
            // Duas requisições simultâneas podem disputar o mesmo código.
            throw new \moodle_exception('erro_codigo_duplicado', 'local_gestaoacademica');
        }
    }

    /**
     * Substitui os eventos de um modelo de horário.
     *
     * @param int $modeloid
     * @param array $eventos
     */
    private static function substituir_eventos_modelo(int $modeloid, array $eventos): void {
        global $DB;

        $transacao = $DB->start_delegated_transaction();
        try {
            $DB->delete_records(self::TABELA_MODELO_EVENTO, ['modeloid' => $modeloid]);
            $agora = time();
            $ordem = 0;
            foreach ($eventos as $evento) {
                $DB->insert_record(self::TABELA_MODELO_EVENTO, (object) [
                    'modeloid' => $modeloid,
                    'name' => $evento->name,
                    'starttime' => $evento->starttime,
                    'endtime' => $evento->endtime,
                    'sortorder' => $ordem++,
                    'timecreated' => $agora,
                    'timemodified' => $agora,
                ]);
            }
            $transacao->allow_commit();
        } catch (\Throwable $e) {
            $transacao->rollback($e);
            throw $e;
        }
    }

    /**
     * Normaliza e valida os eventos de um modelo de horário.
     *
     * @param mixed $eventos
     * @return array
     */
    private static function normalizar_eventos($eventos): array {
        if (!is_array($eventos)) {
            return [];
        }
        $saida = [];
        foreach ($eventos as $evento) {
            if (!is_array($evento)) {
                continue;
            }
            $nome = trim((string) ($evento['name'] ?? ''));
            if ($nome === '') {
                throw new \moodle_exception('erro_evento_nome_obrigatorio', 'local_gestaoacademica');
            }
            [$inicio, $fim] = self::validar_horarios($evento);
            $saida[] = (object) [
                'name' => \core_text::substr($nome, 0, 255),
                'starttime' => $inicio,
                'endtime' => $fim,
            ];
        }
        return $saida;
    }

    /**
     * Normaliza os dias da programação, indexados pela data.
     *
     * @param mixed $dias
     * @return array
     */
    private static function normalizar_dias($dias): array {
        global $DB;

        if (!is_array($dias)) {
            return [];
        }

        $saida = [];
        foreach ($dias as $dia) {
            if (!is_array($dia)) {
                continue;
            }
            $valor = $dia['data'] ?? $dia['timestamp'] ?? '';
            $data = is_numeric($valor)
                ? (int) $valor
                : self::data_para_timestamp((string) $valor);
            if ($data <= 0) {
                throw new \moodle_exception('erro_programacao_data_invalida', 'local_gestaoacademica');
            }
            $eventos = self::normalizar_eventos_programacao($dia['eventos'] ?? []);
            // Se a mesma data vier repetida, a última seleção prevalece.
            $saida[$data] = $eventos;
        }
        ksort($saida);
        return $saida;
    }

    /**
     * Normaliza os eventos de um dia, com as unidades curriculares validadas.
     *
     * @param mixed $eventos
     * @return array
     */
    private static function normalizar_eventos_programacao($eventos): array {
        if (!is_array($eventos)) {
            return [];
        }

        $saida = [];
        foreach ($eventos as $evento) {
            if (!is_array($evento)) {
                continue;
            }
            $nome = trim((string) ($evento['name'] ?? ''));
            if ($nome === '') {
                throw new \moodle_exception('erro_evento_nome_obrigatorio', 'local_gestaoacademica');
            }
            [$inicio, $fim] = self::validar_horarios($evento);
            $unidadeids = comum::ids_array($evento['unidadeids'] ?? []);
            if (count($unidadeids) > 0) {
                comum::validar_ids(
                    $unidadeids,
                    unidades::TABELA_UNIDADE,
                    'erro_programacao_unidade_invalida'
                );
            }
            $saida[] = (object) [
                'name' => \core_text::substr($nome, 0, 255),
                'starttime' => $inicio,
                'endtime' => $fim,
                'unidadeids' => comum::ids_json($unidadeids),
            ];
        }
        return $saida;
    }

    /**
     * Valida os horários de um evento e devolve o par normalizado.
     *
     * @param array $evento
     * @return array{0: string, 1: string}
     */
    private static function validar_horarios(array $evento): array {
        $inicio = self::normalizar_hora((string) ($evento['starttime'] ?? ''));
        $fim = self::normalizar_hora((string) ($evento['endtime'] ?? ''));
        if ($inicio === '' || $fim === '') {
            throw new \moodle_exception('erro_evento_horario_obrigatorio', 'local_gestaoacademica');
        }
        if (self::minutos($fim) <= self::minutos($inicio)) {
            throw new \moodle_exception('erro_evento_horario_ordem', 'local_gestaoacademica');
        }
        return [$inicio, $fim];
    }

    /**
     * Normaliza um horário HH:MM; string vazia quando o formato é inválido.
     *
     * @param string $hora
     * @return string
     */
    private static function normalizar_hora(string $hora): string {
        $hora = trim($hora);
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $hora)) {
            return '';
        }
        return $hora;
    }

    /**
     * Converte HH:MM em minutos desde a meia-noite.
     *
     * @param string $hora
     * @return int
     */
    private static function minutos(string $hora): int {
        [$h, $m] = array_map('intval', explode(':', $hora));
        return $h * 60 + $m;
    }

    /**
     * Converte a data do calendário (AAAA-MM-DD) no timestamp da meia-noite.
     *
     * @param string $data
     * @return int zero quando a data é inválida
     */
    private static function data_para_timestamp(string $data): int {
        $data = trim($data);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $data)) {
            return 0;
        }
        $objeto = \DateTime::createFromFormat('!Y-m-d', $data);
        if ($objeto === false || $objeto->format('Y-m-d') !== $data) {
            return 0;
        }
        return $objeto->getTimestamp();
    }

    /**
     * Remove os dias e os eventos de uma programação.
     *
     * @param int $programacaoid
     */
    private static function remover_dias(int $programacaoid): void {
        global $DB;

        $dias = $DB->get_fieldset_select(
            self::TABELA_DIA,
            'id',
            'programacaoid = :programacaoid',
            ['programacaoid' => $programacaoid]
        );
        if (count($dias) > 0) {
            $DB->delete_records_list(self::TABELA_EVENTO, 'diaid', $dias);
        }
        $DB->delete_records(self::TABELA_DIA, ['programacaoid' => $programacaoid]);
    }

    /**
     * Eventos de todos os modelos, agrupados por modelo.
     *
     * @return array<int, array>
     */
    private static function eventos_por_modelo(): array {
        global $DB;

        $saida = [];
        $registros = $DB->get_records(
            self::TABELA_MODELO_EVENTO,
            null,
            'modeloid ASC, sortorder ASC, starttime ASC, id ASC'
        );
        foreach ($registros as $registro) {
            $saida[(int) $registro->modeloid][] = self::formatar_evento_modelo($registro);
        }
        return $saida;
    }

    /**
     * Eventos de um modelo de horário.
     *
     * @param int $modeloid
     * @return array
     */
    private static function eventos_do_modelo(int $modeloid): array {
        global $DB;

        $saida = [];
        $registros = $DB->get_records(
            self::TABELA_MODELO_EVENTO,
            ['modeloid' => $modeloid],
            'sortorder ASC, starttime ASC, id ASC'
        );
        foreach ($registros as $registro) {
            $saida[] = self::formatar_evento_modelo($registro);
        }
        return $saida;
    }

    /**
     * Formata um evento de modelo de horário.
     *
     * @param \stdClass $registro
     * @return array
     */
    private static function formatar_evento_modelo(\stdClass $registro): array {
        return [
            'id' => (int) $registro->id,
            'name' => (string) $registro->name,
            'starttime' => (string) $registro->starttime,
            'endtime' => (string) $registro->endtime,
            'sortorder' => (int) $registro->sortorder,
        ];
    }

    /**
     * Quantidade de dias de cada programação.
     *
     * @return array<int, int>
     */
    private static function totais_por_programacao(): array {
        global $DB;

        $sql = "SELECT programacaoid, COUNT(1) AS total
                  FROM {" . self::TABELA_DIA . "}
              GROUP BY programacaoid";
        $saida = [];
        foreach ($DB->get_records_sql($sql) as $registro) {
            $saida[(int) $registro->programacaoid] = (int) $registro->total;
        }
        return $saida;
    }

    /**
     * Dias de uma programação, com os eventos e as unidades curriculares resolvidas.
     *
     * @param int $programacaoid
     * @return array
     */
    private static function dias_da_programacao(int $programacaoid): array {
        global $DB;

        $dias = $DB->get_records(self::TABELA_DIA, ['programacaoid' => $programacaoid], 'data ASC, id ASC');
        if (count($dias) === 0) {
            return [];
        }

        $eventosPorDia = [];
        $unidadeids = [];
        $eventos = $DB->get_records_list(self::TABELA_EVENTO, 'diaid', array_keys($dias), 'starttime ASC, sortorder ASC, id ASC');
        foreach ($eventos as $evento) {
            $ids = comum::ids_array($evento->unidadeids);
            $eventosPorDia[(int) $evento->diaid][] = [
                'id' => (int) $evento->id,
                'name' => (string) $evento->name,
                'starttime' => (string) $evento->starttime,
                'endtime' => (string) $evento->endtime,
                'unidadeids' => $ids,
                'unidades' => [],
                'sortorder' => (int) $evento->sortorder,
            ];
            foreach ($ids as $unidadeid) {
                $unidadeids[$unidadeid] = $unidadeid;
            }
        }

        $nomes = [];
        if (count($unidadeids) > 0) {
            [$insql, $params] = $DB->get_in_or_equal(array_values($unidadeids), SQL_PARAMS_NAMED);
            $nomes = $DB->get_records_select_menu(
                unidades::TABELA_UNIDADE,
                "id $insql",
                $params,
                '',
                'id, name'
            );
        }
        $listasPorEvento = listas_presenca::por_eventos(array_map(static fn($evento): int => (int) $evento->id, $eventos));

        $saida = [];
        foreach ($dias as $dia) {
            $lista = $eventosPorDia[(int) $dia->id] ?? [];
            foreach ($lista as $indice => $evento) {
                foreach ($evento['unidadeids'] as $unidadeid) {
                    $lista[$indice]['unidades'][] = (string) ($nomes[$unidadeid] ?? ('#' . $unidadeid));
                }
                $lista[$indice]['listas'] = $listasPorEvento[(int) $evento['id']] ?? [];
            }
            $saida[] = [
                'id' => (int) $dia->id,
                'data' => (int) $dia->data,
                'dataformatada' => userdate((int) $dia->data, '%d/%m/%Y'),
                'eventos' => $lista,
            ];
        }
        return $saida;
    }

    /**
     * Formata um tipo, uma agenda ou um modelo de horário.
     *
     * @param \stdClass $registro
     * @param string $campo
     * @param array $eventos eventos do modelo
     * @param array $tiposPorId tipos de agenda indexados pelo id (para a agenda)
     * @return array
     */
    private static function formatar(\stdClass $registro, string $campo, array $eventos = [],
            array $tiposPorId = []): array {
        $saida = [
            'id' => (int) $registro->id,
            'entidade' => $campo,
            'name' => (string) $registro->name,
            'code' => (string) $registro->code,
            'description' => (string) ($registro->description ?? ''),
            'timecreated' => (int) $registro->timecreated,
            'timemodified' => (int) $registro->timemodified,
        ];
        if ($campo === self::MODELO) {
            $saida['eventos'] = $eventos;
        }
        if ($campo === self::AGENDA) {
            $tipoid = (int) ($registro->tipoid ?? 0);
            $tipo = $tiposPorId[$tipoid] ?? null;
            $saida['tipoid'] = $tipoid;
            $saida['tiponome'] = $tipo ? (string) $tipo->name : '';
            $saida['tipocode'] = $tipo ? (string) $tipo->code : '';
        }
        return $saida;
    }

    /**
     * Formata a programação, com os nomes da agenda e do modelo resolvidos.
     *
     * @param \stdClass $registro
     * @param array $agendasPorId
     * @param array $modelosPorId
     * @param array $totais
     * @return array
     */
    private static function formatar_programacao(
        \stdClass $registro,
        array $agendasPorId,
        array $modelosPorId,
        array $totais
    ): array {
        $agenda = $agendasPorId[(int) $registro->agendaid] ?? null;
        $modelo = $modelosPorId[(int) $registro->modeloid] ?? null;
        $agendanome = $agenda ? (string) $agenda->name : '';
        return [
            'id' => (int) $registro->id,
            'entidade' => self::PROGRAMACAO,
            'name' => $agendanome,
            'agendaid' => (int) $registro->agendaid,
            'agendanome' => $agendanome,
            'agendacode' => $agenda ? (string) $agenda->code : '',
            'modeloid' => (int) $registro->modeloid,
            'modelonome' => $modelo ? (string) $modelo->name : '',
            'modelocode' => $modelo ? (string) $modelo->code : '',
            'totaldias' => (int) ($totais[(int) $registro->id] ?? 0),
            'timecreated' => (int) $registro->timecreated,
            'timemodified' => (int) $registro->timemodified,
        ];
    }

    /**
     * Eventos do calendário do Moodle visíveis para o usuário no período.
     *
     * O calendário da programação é uma grade própria; esta consulta só
     * traz os eventos reais do Moodle (site, cursos, grupos e usuário) para
     * serem exibidos como referência, sem copiá-los para a programação.
     *
     * @param int $inicio timestamp inicial
     * @param int $fim timestamp final
     * @param int $userid
     * @return array
     */
    public static function eventos_moodle(int $inicio, int $fim, int $userid): array {
        global $CFG, $DB;

        require_once($CFG->dirroot . '/calendar/lib.php');
        require_once($CFG->libdir . '/enrollib.php');

        $cursos = array_keys(enrol_get_all_users_courses($userid, true, 'id'));
        $cursos[] = SITEID;
        $cursos = array_values(array_unique(array_map('intval', $cursos)));

        $grupos = [];
        foreach ($cursos as $cursoid) {
            foreach (groups_get_user_groups($cursoid, $userid) as $ids) {
                $grupos = array_merge($grupos, array_map('intval', $ids));
            }
        }
        $grupos = array_values(array_unique(array_filter($grupos)));

        $eventos = calendar_get_events($inicio, $fim, $userid, $grupos ?: false, $cursos, true, true);
        $nomescursos = $DB->get_records_menu('course', null, '', 'id, fullname');
        $saida = [];
        foreach ($eventos as $evento) {
            $courseid = (int) $evento->courseid;
            $saida[] = [
                'id' => (int) $evento->id,
                'name' => (string) $evento->name,
                'description' => trim(strip_tags((string) ($evento->description ?? ''))),
                'timestart' => (int) $evento->timestart,
                'duration' => (int) $evento->timeduration,
                'courseid' => $courseid,
                'coursename' => $courseid === SITEID
                    ? get_string('site')
                    : (string) ($nomescursos[$courseid] ?? ''),
                'eventtype' => (string) ($evento->eventtype ?? ''),
                'groupid' => (int) ($evento->groupid ?? 0),
            ];
        }
        usort($saida, static fn(array $a, array $b): int => $a['timestart'] <=> $b['timestart']);
        return array_slice($saida, 0, 500);
    }

    /**
     * Tabela de uma etapa com código automático.
     *
     * @param string $campo
     * @return string
     */
    private static function tabela(string $campo): string {
        return match ($campo) {
            self::TIPO => self::TABELA_TIPO,
            self::AGENDA => self::TABELA_AGENDA,
            self::MODELO => self::TABELA_MODELO,
            self::PROGRAMACAO => self::TABELA_PROGRAMACAO,
            default => throw new \moodle_exception('erro_tipo_invalido', 'local_gestaoacademica'),
        };
    }

    /**
     * Prefixo do código automático de uma etapa.
     *
     * @param string $campo
     * @return string
     */
    private static function prefixo(string $campo): string {
        return match ($campo) {
            self::TIPO => self::PREFIXO_TIPO,
            self::AGENDA => self::PREFIXO_AGENDA,
            self::MODELO => self::PREFIXO_MODELO,
            default => throw new \moodle_exception('erro_tipo_invalido', 'local_gestaoacademica'),
        };
    }
}
