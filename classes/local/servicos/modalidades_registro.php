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
 * Cadastro de modalidade de um registro de fluxo (diário de instrução, lista de
 * presença...): a **modalidade de fluxo** (da modalidade do registro), a
 * **modalidade de check-list** (opcional) e os **perfis** que veem a modalidade na
 * escolha (vazio = todos). O registro escolhe a modalidade e herda dela o fluxo e
 * a check-list, como o diário de rotina (`rotinas::salvar_modalidade()`).
 *
 * Cada cadastro é uma subclasse com a tabela, o prefixo do Título, a modalidade de
 * fluxo e os códigos de erro (`static::`).
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class modalidades_registro {
    /** Tabela do cadastro. */
    public const TABELA_MODALIDADE = '';
    /** Prefixo do Título (+ 4 números). */
    public const PREFIXO_MODALIDADE = '';
    /** Modalidade em `_enquete.modalidade` e em `_fluxo_tipo.modalidades`. */
    public const MODALIDADE_FLUXO = '';
    /** Erros: modalidade de fluxo ausente, fora da modalidade e cadastro em uso. */
    public const ERRO_TIPO_OBRIGATORIO = '';
    public const ERRO_TIPO_INVALIDO = '';
    public const ERRO_EM_USO = '';

    /**
     * Próximo código da modalidade do registro.
     *
     * @return string
     */
    public static function proximo_codigo_modalidade(): string {
        return comum::proximo_codigo(static::TABELA_MODALIDADE, static::PREFIXO_MODALIDADE);
    }

    /**
     * Modalidades do registro, com a modalidade de fluxo e a check-list.
     *
     * Como a modalidade de aviso (`publicacoes::listar_modalidades()`): com
     * `$paraescolha`, só as ativas que o perfil do usuário alcança (o gestor vê
     * todas) — é a lista do formulário do diário; sem ele, todas (Cadastrados).
     *
     * @param bool $paraescolha
     * @param int $userid
     * @return array
     */
    public static function listar_modalidades(bool $paraescolha = false, int $userid = 0): array {
        global $DB;
        $registros = $DB->get_records(static::TABELA_MODALIDADE, null, 'title ASC, id ASC');
        $tipos = $DB->get_records_menu(enquetes::TABELA_TIPO, null, '', 'id, title');
        $checklists = static::checklists_das_modalidades($registros);
        $tarefas = [];
        foreach (enquetes::listar_tipos(static::MODALIDADE_FLUXO) as $tipo) {
            $tarefas[(int) $tipo->id] = array_values((array) ($tipo->tarefas ?? []));
        }
        $saida = [];
        foreach ($registros as $registro) {
            $saida[] = static::formatar_modalidade($registro, $tipos, $checklists, $tarefas);
        }
        if (!$paraescolha) {
            return $saida;
        }
        return array_values(array_filter(
            $saida,
            static fn(array $modalidade): bool => !$modalidade['arquivado']
                && comum::perfil_alcanca($modalidade['perfis'], $userid)
        ));
    }

    /**
     * Uma modalidade do registro.
     *
     * @param int $id
     * @return array
     */
    public static function detalhar_modalidade(int $id): array {
        global $DB;
        $registro = $DB->get_record(static::TABELA_MODALIDADE, ['id' => $id], '*', MUST_EXIST);
        $tipos = $DB->get_records_menu(enquetes::TABELA_TIPO, null, '', 'id, title');
        $tarefas = [];
        foreach (enquetes::listar_tipos(static::MODALIDADE_FLUXO) as $tipo) {
            $tarefas[(int) $tipo->id] = array_values((array) ($tipo->tarefas ?? []));
        }
        return static::formatar_modalidade($registro, $tipos, static::checklists_das_modalidades([$registro]), $tarefas);
    }

    /**
     * Grava a modalidade do registro.
     *
     * A modalidade escolhe a **modalidade de fluxo** (da modalidade do registro), a
     * **modalidade de check-list** (opcional) e os **perfis** que a veem na escolha
     * do diário (vazio = todos), como a modalidade de aviso.
     *
     * @param array $dados id, title, description, tipoid, informemodalidadeid, perfis, arquivado
     * @param int $userid
     * @return int
     */
    public static function salvar_modalidade(array $dados, int $userid): int {
        global $DB;
        $id = (int) ($dados['id'] ?? 0);
        $tipoid = (int) ($dados['tipoid'] ?? 0);
        if ($tipoid <= 0) {
            throw new \moodle_exception(static::ERRO_TIPO_OBRIGATORIO, 'local_gestaoacademica');
        }
        if (!enquetes::tipo_atende($tipoid, static::MODALIDADE_FLUXO)) {
            throw new \moodle_exception(static::ERRO_TIPO_INVALIDO, 'local_gestaoacademica');
        }
        $checklistid = (int) ($dados['informemodalidadeid'] ?? 0);
        if ($checklistid > 0 && !$DB->record_exists(informes::TABELA_MODALIDADE, ['id' => $checklistid])) {
            throw new \moodle_exception('erro_modalidade_checklist_invalido', 'local_gestaoacademica');
        }

        $agora = time();
        $registro = (object) [
            'tipoid' => $tipoid,
            'description' => trim((string) ($dados['description'] ?? '')),
            'timemodified' => $agora,
            'usermodified' => $userid,
        ];
        comum::aplicar_arquivado($registro, $dados);
        if ($id === 0 || array_key_exists('informemodalidadeid', $dados)) {
            $registro->informemodalidadeid = $checklistid;
        }
        comum::exigir_perfis($dados, $id);
        if ($id === 0 || array_key_exists('perfis', $dados)) {
            $registro->perfis = json_encode(comum::normalizar_perfis($dados['perfis'] ?? []), JSON_UNESCAPED_UNICODE);
        }
        $codigo = trim((string) ($dados['title'] ?? ''));
        if ($id > 0) {
            $atual = $DB->get_record(static::TABELA_MODALIDADE, ['id' => $id], '*', MUST_EXIST);
            $registro->id = $id;
            // O Título é editável (§6): o digitado vale; vazio preserva o gravado.
            $registro->title = $codigo !== '' ? \core_text::substr($codigo, 0, 80) : (string) $atual->title;
            comum::garantir_codigo_unico(static::TABELA_MODALIDADE, $registro->title, $id);
            $DB->update_record(static::TABELA_MODALIDADE, $registro);
            return $id;
        }
        $registro->title = $codigo !== '' ? \core_text::substr($codigo, 0, 80) : static::proximo_codigo_modalidade();
        comum::garantir_codigo_unico(static::TABELA_MODALIDADE, $registro->title);
        $registro->timecreated = $agora;
        return (int) $DB->insert_record(static::TABELA_MODALIDADE, $registro);
    }

    /**
     * Exclui a modalidade que ainda não foi usada por nenhum registro.
     *
     * @param int $id
     */
    public static function excluir_modalidade(int $id): void {
        global $DB;
        if ($DB->record_exists(enquetes::TABELA_ENQUETE, ['modalidade' => static::MODALIDADE_FLUXO, 'modalidadeid' => $id])) {
            throw new \moodle_exception(static::ERRO_EM_USO, 'local_gestaoacademica');
        }
        $DB->delete_records(static::TABELA_MODALIDADE, ['id' => $id]);
    }

    /**
     * Modalidade de check-list herdada pela modalidade do registro (0 = sem).
     *
     * @param int $modalidadeid
     * @return int
     */
    public static function checklist_da_modalidade(int $modalidadeid): int {
        global $DB;
        if ($modalidadeid <= 0) {
            return 0;
        }
        $checklistid = (int) $DB->get_field(static::TABELA_MODALIDADE, 'informemodalidadeid', ['id' => $modalidadeid]);
        return $checklistid > 0 && $DB->record_exists(informes::TABELA_MODALIDADE, ['id' => $checklistid])
            ? $checklistid : 0;
    }

    /**
     * Check-lists citadas pelas modalidades, em uma consulta.
     *
     * @param \stdClass[] $registros
     * @return array id => [nome, itens]
     */
    protected static function checklists_das_modalidades(array $registros): array {
        global $DB;
        $ids = array_values(array_unique(array_filter(array_map(
            static fn($registro): int => (int) ($registro->informemodalidadeid ?? 0),
            $registros
        ))));
        if (!$ids) {
            return [];
        }
        $saida = [];
        foreach ($DB->get_records_list(informes::TABELA_MODALIDADE, 'id', $ids, '', 'id, title, itens') as $item) {
            $saida[(int) $item->id] = [
                'nome' => (string) $item->title,
                'itens' => tarefas::normalizar_checklist(json_decode((string) ($item->itens ?? ''), true) ?: []),
            ];
        }
        return $saida;
    }

    /**
     * Modalidade no formato da API.
     *
     * @param \stdClass $registro
     * @param array $tipos id => nome das modalidades de fluxo
     * @param array $checklists id => [nome, itens]
     * @param array $tarefas tipoid => fila de tarefas (prévia do fluxo herdado)
     * @return array
     */
    protected static function formatar_modalidade(\stdClass $registro, array $tipos, array $checklists, array $tarefas): array {
        $checklist = $checklists[(int) ($registro->informemodalidadeid ?? 0)] ?? null;
        return [
            'id' => (int) $registro->id,
            'name' => (string) $registro->title,
            'title' => (string) $registro->title,
            'description' => (string) ($registro->description ?? ''),
            'tipoid' => (int) $registro->tipoid,
            'tiponome' => (string) ($tipos[(int) $registro->tipoid] ?? ''),
            'tarefas' => $tarefas[(int) $registro->tipoid] ?? [],
            'informemodalidadeid' => $checklist ? (int) $registro->informemodalidadeid : 0,
            'checklistnome' => (string) ($checklist['nome'] ?? ''),
            'checklistitens' => $checklist['itens'] ?? [],
            'perfis' => comum::perfis_gravados($registro->perfis ?? ''),
            'timecreated' => (int) $registro->timecreated,
            'timemodified' => (int) $registro->timemodified,
            'arquivado' => !empty($registro->arquivado),
        ];
    }
}
