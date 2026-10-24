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
 * Porta de escrita de funções operacionais e contextos de emprego (AGENTS.md §16).
 *
 * A função escolhe várias especialidades (FOOP + 4 dígitos) e o contexto
 * escolhe várias funções (CXEP + 4 dígitos). Os códigos são gerados pelo
 * servidor e chegam à tela como campo somente leitura (AGENTS.md §6).
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class funcoes {
    /** Tabela de funções operacionais. */
    public const TABELA_FUNCAO = 'local_gestaoacademica_funcao_operacional';
    /** Tabela de contextos de emprego. */
    public const TABELA_CONTEXTO = 'local_gestaoacademica_contexto_emprego';

    /** Prefixo do código automático da função operacional. */
    public const PREFIXO_FUNCAO = 'FOOP';
    /** Prefixo do código automático do contexto de emprego. */
    public const PREFIXO_CONTEXTO = 'CXEP';

    /** Etapa da função operacional. */
    public const FUNCAO = 'funcao';
    /** Etapa do contexto de emprego. */
    public const CONTEXTO = 'contexto';

    /**
     * Próximo código automático: prefixo + 4 dígitos crescentes.
     *
     * @param string $campo funcao|contexto
     * @return string
     */
    public static function proximo_codigo(string $campo): string {
        global $DB;
        $tabela = self::tabela($campo);
        $prefixo = self::prefixo($campo);
        $codigos = $DB->get_fieldset_select($tabela, 'code', $DB->sql_like('code', ':p'), ['p' => $prefixo . '%']);
        $maior = 0;
        foreach ($codigos as $codigo) {
            $maior = max($maior, (int) substr((string) $codigo, strlen($prefixo)));
        }
        return $prefixo . str_pad((string) ($maior + 1), 4, '0', STR_PAD_LEFT);
    }

    /**
     * Funções operacionais cadastradas, com os nomes das especialidades.
     *
     * @return array
     */
    public static function listar_funcoes(): array {
        global $DB;
        $especialidades = $DB->get_records_menu(especialidades::TABELA_ESPECIALIDADE, null, '', 'id, name');
        $saida = [];
        foreach ($DB->get_records(self::TABELA_FUNCAO, null, 'name ASC, id ASC') as $registro) {
            $item = self::formatar($registro, self::FUNCAO);
            $item['especialidades'] = self::nomes($item['especialidadeids'], $especialidades);
            $saida[] = $item;
        }
        return $saida;
    }

    /**
     * Contextos de emprego cadastrados, com os nomes das funções.
     *
     * @return array
     */
    public static function listar_contextos(): array {
        global $DB;
        $funcoes = $DB->get_records_menu(self::TABELA_FUNCAO, null, '', 'id, name');
        $saida = [];
        foreach ($DB->get_records(self::TABELA_CONTEXTO, null, 'name ASC, id ASC') as $registro) {
            $item = self::formatar($registro, self::CONTEXTO);
            $item['funcoes'] = self::nomes($item['funcaoids'], $funcoes);
            $saida[] = $item;
        }
        return $saida;
    }

    /**
     * Função operacional ou contexto de emprego pelo id, para o detalhe.
     *
     * @param string $campo funcao|contexto
     * @param int $id
     * @return array
     */
    public static function detalhar(string $campo, int $id): array {
        global $DB;
        if ($id <= 0) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $registro = $DB->get_record(self::tabela($campo), ['id' => $id], '*', MUST_EXIST);
        $saida = self::formatar($registro, $campo);
        if ($campo === self::FUNCAO) {
            $especialidades = $DB->get_records_menu(especialidades::TABELA_ESPECIALIDADE, null, '', 'id, name');
            $saida['especialidades'] = self::nomes($saida['especialidadeids'], $especialidades);
        }
        if ($campo === self::CONTEXTO) {
            $funcoes = $DB->get_records_menu(self::TABELA_FUNCAO, null, '', 'id, name');
            $saida['funcoes'] = self::nomes($saida['funcaoids'], $funcoes);
        }
        return $saida;
    }

    /**
     * Valida e grava uma função operacional, com as especialidades em JSON.
     *
     * @param array $dados name, code, description, especialidadeids, id
     * @param int $userid
     * @return int
     */
    public static function salvar_funcao(array $dados, int $userid): int {
        global $DB;
        $especialidadeids = self::ids_array($dados['especialidadeids'] ?? []);
        if (!$especialidadeids) {
            throw new \moodle_exception('erro_funcao_especialidade_obrigatoria', 'local_gestaoacademica');
        }
        // As especialidades precisam existir: ids de outro site/registro excluído não entram.
        [$insql, $params] = $DB->get_in_or_equal($especialidadeids, SQL_PARAMS_NAMED, 'esp');
        $validos = array_map('intval', $DB->get_fieldset_select(
            especialidades::TABELA_ESPECIALIDADE, 'id', "id $insql", $params
        ));
        if (count($validos) !== count($especialidadeids)) {
            throw new \moodle_exception('erro_funcao_especialidade_invalida', 'local_gestaoacademica');
        }
        return self::salvar_registro(self::TABELA_FUNCAO, $dados, $userid, [
            'especialidadeids' => json_encode($especialidadeids),
        ]);
    }

    /**
     * Valida e grava um contexto de emprego, com as funções em JSON.
     *
     * @param array $dados name, code, description, funcaoids, id
     * @param int $userid
     * @return int
     */
    public static function salvar_contexto(array $dados, int $userid): int {
        global $DB;
        $funcaoids = self::ids_array($dados['funcaoids'] ?? []);
        if (!$funcaoids) {
            throw new \moodle_exception('erro_contexto_funcao_obrigatoria', 'local_gestaoacademica');
        }
        // As funções precisam existir: ids de outro site/registro excluído não entram.
        [$insql, $params] = $DB->get_in_or_equal($funcaoids, SQL_PARAMS_NAMED, 'fnc');
        $validos = array_map('intval', $DB->get_fieldset_select(self::TABELA_FUNCAO, 'id', "id $insql", $params));
        if (count($validos) !== count($funcaoids)) {
            throw new \moodle_exception('erro_contexto_funcao_invalida', 'local_gestaoacademica');
        }
        return self::salvar_registro(self::TABELA_CONTEXTO, $dados, $userid, [
            'funcaoids' => json_encode($funcaoids),
        ]);
    }

    /**
     * Exclui uma função operacional ou um contexto de emprego.
     *
     * Excluir uma função a remove da lista JSON dos contextos que a usavam,
     * como competência nos perfis (AGENTS.md §16).
     *
     * @param string $campo funcao|contexto
     * @param int $id
     * @param int $userid quem excluiu
     */
    public static function excluir(string $campo, int $id, int $userid): void {
        global $DB;
        $tabela = self::tabela($campo);
        if ($id <= 0 || !$DB->record_exists($tabela, ['id' => $id])) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        if ($campo !== self::FUNCAO) {
            $DB->delete_records($tabela, ['id' => $id]);
            return;
        }
        // Moodle não tem $DB->transaction(): abre a transação delegada e fecha no fim.
        $transacao = $DB->start_delegated_transaction();
        try {
            self::remover_da_contexto($id, $userid);
            $DB->delete_records($tabela, ['id' => $id]);
            $transacao->allow_commit();
        } catch (\Throwable $e) {
            $transacao->rollback($e);
            throw $e;
        }
    }

    /**
     * Remove uma especialidade da lista JSON das funções que a usavam.
     *
     * Chamado por `especialidades::excluir()` para não deixar referência órfã.
     *
     * @param int $especialidadeid
     * @param int $userid
     */
    public static function remover_especialidade(int $especialidadeid, int $userid): void {
        global $DB;
        foreach ($DB->get_records(self::TABELA_FUNCAO, null, 'id', '*') as $funcao) {
            $ids = self::ids_array($funcao->especialidadeids);
            $novos = array_values(array_filter($ids, static fn(int $valor): bool => $valor !== $especialidadeid));
            if (count($novos) === count($ids)) {
                continue;
            }
            $DB->update_record(self::TABELA_FUNCAO, (object) [
                'id' => (int) $funcao->id,
                'especialidadeids' => json_encode($novos),
                'timemodified' => time(),
                'usermodified' => $userid,
            ]);
        }
    }

    /**
     * Grava name/description validando nome e referência.
     *
     * O código nunca vem do cliente: na criação é o próximo prefixo + 4
     * dígitos e, na edição, o código já gravado é preservado.
     *
     * @param string $tabela
     * @param array $dados name, description, id
     * @param int $userid
     * @param array $extras campos adicionais (especialidadeids/funcaoids)
     * @return int
     */
    private static function salvar_registro(string $tabela, array $dados, int $userid, array $extras = []): int {
        global $DB;
        $nome = trim((string) ($dados['name'] ?? ''));
        if ($nome === '') {
            throw new \moodle_exception('erro_nome_obrigatorio', 'local_gestaoacademica');
        }
        $id = (int) ($dados['id'] ?? 0);
        if ($id > 0 && !$DB->record_exists($tabela, ['id' => $id])) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $codigo = $id > 0
            ? (string) $DB->get_field($tabela, 'code', ['id' => $id], MUST_EXIST)
            : self::proximo_codigo(self::campo_da_tabela($tabela));
        $duplicado = $DB->get_record($tabela, ['code' => $codigo], 'id');
        if ($duplicado && (int) $duplicado->id !== $id) {
            throw new \moodle_exception('erro_codigo_duplicado', 'local_gestaoacademica');
        }

        $registro = (object) [
            'name' => \core_text::substr($nome, 0, 255),
            'code' => \core_text::substr($codigo, 0, 32),
            'description' => (string) ($dados['description'] ?? ''),
            'timemodified' => time(),
            'usermodified' => $userid,
        ];
        foreach ($extras as $campo => $valor) {
            $registro->{$campo} = $valor;
        }
        if ($id > 0) {
            $registro->id = $id;
            $DB->update_record($tabela, $registro);
            return $id;
        }
        $registro->timecreated = time();
        return (int) $DB->insert_record($tabela, $registro);
    }

    /**
     * Remove uma função da lista JSON dos contextos que a usavam.
     *
     * @param int $funcaoid
     * @param int $userid
     */
    private static function remover_da_contexto(int $funcaoid, int $userid): void {
        global $DB;
        foreach ($DB->get_records(self::TABELA_CONTEXTO, null, 'id', '*') as $contexto) {
            $ids = self::ids_array($contexto->funcaoids);
            $novos = array_values(array_filter($ids, static fn(int $valor): bool => $valor !== $funcaoid));
            if (count($novos) === count($ids)) {
                continue;
            }
            $DB->update_record(self::TABELA_CONTEXTO, (object) [
                'id' => (int) $contexto->id,
                'funcaoids' => json_encode($novos),
                'timemodified' => time(),
                'usermodified' => $userid,
            ]);
        }
    }

    /**
     * Formato público de uma função operacional ou de um contexto.
     *
     * @param \stdClass $registro
     * @param string $campo funcao|contexto
     * @return array
     */
    private static function formatar(\stdClass $registro, string $campo): array {
        $saida = [
            'id' => (int) $registro->id,
            'entidade' => $campo,
            'name' => (string) $registro->name,
            'code' => (string) $registro->code,
            'description' => (string) ($registro->description ?? ''),
            'timecreated' => (int) $registro->timecreated,
            'timemodified' => (int) $registro->timemodified,
        ];
        if ($campo === self::FUNCAO) {
            $saida['especialidadeids'] = self::ids_array($registro->especialidadeids);
            $saida['especialidades'] = [];
        }
        if ($campo === self::CONTEXTO) {
            $saida['funcaoids'] = self::ids_array($registro->funcaoids);
            $saida['funcoes'] = [];
        }
        return $saida;
    }

    /**
     * Nomes na ordem dos ids gravados.
     *
     * @param int[] $ids
     * @param array $nomes id => nome
     * @return string[]
     */
    private static function nomes(array $ids, array $nomes): array {
        return array_values(array_filter(array_map(
            static fn(int $id): ?string => $nomes[$id] ?? null,
            $ids
        )));
    }

    /**
     * Decodifica uma lista de ids vinda de JSON ou array.
     *
     * @param mixed $valor
     * @return int[]
     */
    private static function ids_array($valor): array {
        $ids = is_array($valor) ? $valor : (json_decode((string) $valor, true) ?: []);
        $ids = array_map('intval', is_array($ids) ? $ids : []);
        $ids = array_values(array_unique(array_filter($ids, static fn(int $id): bool => $id > 0)));
        return array_values(array_unique($ids));
    }

    /**
     * Tabela do campo informado.
     *
     * @param string $campo funcao|contexto
     * @return string
     */
    private static function tabela(string $campo): string {
        if ($campo === self::FUNCAO) {
            return self::TABELA_FUNCAO;
        }
        if ($campo === self::CONTEXTO) {
            return self::TABELA_CONTEXTO;
        }
        throw new \moodle_exception('erro_tipo_invalido', 'local_gestaoacademica');
    }

    /**
     * Campo (funcao|contexto) da tabela informada.
     *
     * @param string $tabela
     * @return string
     */
    private static function campo_da_tabela(string $tabela): string {
        return $tabela === self::TABELA_CONTEXTO ? self::CONTEXTO : self::FUNCAO;
    }

    /**
     * Prefixo do código automático do campo informado.
     *
     * @param string $campo funcao|contexto
     * @return string
     */
    private static function prefixo(string $campo): string {
        if ($campo === self::FUNCAO) {
            return self::PREFIXO_FUNCAO;
        }
        if ($campo === self::CONTEXTO) {
            return self::PREFIXO_CONTEXTO;
        }
        throw new \moodle_exception('erro_tipo_invalido', 'local_gestaoacademica');
    }
}
