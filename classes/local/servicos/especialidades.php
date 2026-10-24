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
 * Porta de escrita de quadros e especialidades (AGENTS.md §16).
 *
 * A especialidade guarda a lista de quadros como JSON (snapshot do vínculo),
 * no mesmo padrão de turma/subturma e vínculo da estrutura organizacional.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class especialidades {
    /** Tabela de quadros. */
    public const TABELA_QUADRO = 'local_gestaoacademica_quadro';
    /** Tabela de especialidades. */
    public const TABELA_ESPECIALIDADE = 'local_gestaoacademica_especialidade';

    /** Prefixo do código automático do quadro. */
    public const PREFIXO_QUADRO = 'QADR';
    /** Prefixo do código automático da especialidade. */
    public const PREFIXO_ESPECIALIDADE = 'ESPC';

    /**
     * Próximo código automático: prefixo + 4 dígitos crescentes.
     *
     * @param string $campo quadro|especialidade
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
     * Quadros cadastrados, na ordem do nome.
     *
     * @return array
     */
    public static function listar_quadros(): array {
        global $DB;
        $saida = [];
        foreach ($DB->get_records(self::TABELA_QUADRO, null, 'name ASC, id ASC') as $quadro) {
            $saida[] = [
                'id' => (int) $quadro->id,
                'name' => (string) $quadro->name,
                'code' => (string) $quadro->code,
                'description' => (string) ($quadro->description ?? ''),
                'timecreated' => (int) $quadro->timecreated,
                'timemodified' => (int) $quadro->timemodified,
            ];
        }
        return $saida;
    }

    /**
     * Especialidades cadastradas, com os nomes dos quadros escolhidos.
     *
     * @return array
     */
    public static function listar_especialidades(): array {
        global $DB;
        $quadros = $DB->get_records_menu(self::TABELA_QUADRO, null, '', 'id, name');
        $saida = [];
        foreach ($DB->get_records(self::TABELA_ESPECIALIDADE, null, 'name ASC, id ASC') as $especialidade) {
            $quadroids = self::ids_array($especialidade->quadroids);
            $saida[] = [
                'id' => (int) $especialidade->id,
                'name' => (string) $especialidade->name,
                'code' => (string) $especialidade->code,
                'description' => (string) ($especialidade->description ?? ''),
                'quadroids' => $quadroids,
                'quadros' => array_values(array_filter(array_map(
                    static fn(int $id): ?string => $quadros[$id] ?? null,
                    $quadroids
                ))),
                'timecreated' => (int) $especialidade->timecreated,
                'timemodified' => (int) $especialidade->timemodified,
            ];
        }
        return $saida;
    }

    /**
     * Lista quadros ou especialidades para os dropdowns e as listas.
     *
     * @param string $campo quadro|especialidade
     * @return array
     */
    public static function listar(string $campo): array {
        return $campo === 'quadro' ? self::listar_quadros() : self::listar_especialidades();
    }

    /**
     * Valida e grava um quadro.
     *
     * @param array $dados name, code, description, id
     * @param int $userid
     * @return int
     */
    public static function salvar_quadro(array $dados, int $userid): int {
        return self::salvar_registro(self::TABELA_QUADRO, $dados, $userid);
    }

    /**
     * Valida e grava uma especialidade, com os quadros escolhidos em JSON.
     *
     * @param array $dados name, code, description, quadroids, id
     * @param int $userid
     * @return int
     */
    public static function salvar_especialidade(array $dados, int $userid): int {
        global $DB;
        $quadroids = self::ids_array($dados['quadroids'] ?? []);
        if (!$quadroids) {
            throw new \moodle_exception('erro_quadro_obrigatorio', 'local_gestaoacademica');
        }
        // Os quadros precisam existir: ids de outro site/registro excluído não entram.
        [$insql, $params] = $DB->get_in_or_equal($quadroids, SQL_PARAMS_NAMED, 'qdr');
        $validos = array_map('intval', $DB->get_fieldset_select(self::TABELA_QUADRO, 'id', "id $insql", $params));
        if (count($validos) !== count($quadroids)) {
            throw new \moodle_exception('erro_quadro_invalido', 'local_gestaoacademica');
        }
        return self::salvar_registro(self::TABELA_ESPECIALIDADE, $dados, $userid, [
            'quadroids' => json_encode($quadroids),
        ]);
    }

    /**
     * Detalhe somente leitura de um quadro ou de uma especialidade (AGENTS.md §12).
     *
     * @param string $campo quadro|especialidade
     * @param int $id
     * @return array
     */
    public static function detalhar(string $campo, int $id): array {
        global $DB;
        if ($id <= 0) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $registro = $DB->get_record(self::tabela($campo), ['id' => $id], '*', MUST_EXIST);
        $saida = [
            'id' => (int) $registro->id,
            'entidade' => $campo,
            'name' => (string) $registro->name,
            'code' => (string) $registro->code,
            'description' => (string) ($registro->description ?? ''),
            'timecreated' => (int) $registro->timecreated,
            'timemodified' => (int) $registro->timemodified,
        ];
        if ($campo === 'especialidade') {
            $quadroids = self::ids_array($registro->quadroids);
            $quadros = $DB->get_records_menu(self::TABELA_QUADRO, null, '', 'id, name');
            $saida['quadroids'] = $quadroids;
            $saida['quadros'] = array_values(array_filter(array_map(
                static fn(int $quadroid): ?string => $quadros[$quadroid] ?? null,
                $quadroids
            )));
        }
        return $saida;
    }

    /**
     * Exclui um quadro ou uma especialidade.
     *
     * Excluir um quadro o remove da lista JSON das especialidades que o usavam;
     * excluir uma especialidade a remove das funções operacionais que a usavam
     * (AGENTS.md §16).
     *
     * @param string $campo quadro|especialidade
     * @param int $id
     * @param int $userid quem excluiu
     */
    public static function excluir(string $campo, int $id, int $userid): void {
        global $DB;
        $tabela = self::tabela($campo);
        if ($id <= 0 || !$DB->record_exists($tabela, ['id' => $id])) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        // Moodle não tem $DB->transaction(): abre a transação delegada e fecha no fim.
        $transacao = $DB->start_delegated_transaction();
        try {
            if ($campo === 'especialidade') {
                // A função operacional e o curso acadêmico guardam especialidades em JSON.
                funcoes::remover_especialidade($id, $userid);
                cursos::remover_especialidade($id, $userid);
            } else {
                self::remover_da_especialidade($id, $userid);
            }
            $DB->delete_records($tabela, ['id' => $id]);
            $transacao->allow_commit();
        } catch (\Throwable $e) {
            $transacao->rollback($e);
            throw $e;
        }
    }

    /**
     * Grava name/code/description validando nome e código únicos na tabela.
     *
     * @param string $tabela
     * @param array $dados
     * @param int $userid
     * @param array $extras campos adicionais (quadroids)
     * @return int
     */
    private static function salvar_registro(string $tabela, array $dados, int $userid, array $extras = []): int {
        global $DB;
        $nome = trim((string) ($dados['name'] ?? ''));
        $id = (int) ($dados['id'] ?? 0);
        if ($nome === '') {
            throw new \moodle_exception('erro_nome_obrigatorio', 'local_gestaoacademica');
        }
        if ($id > 0 && !$DB->record_exists($tabela, ['id' => $id])) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        // Edição: o código já gravado é preservado e a numeração não avança (§6).
        $codigo = $id > 0
            ? (string) $DB->get_field($tabela, 'code', ['id' => $id], MUST_EXIST)
            : trim((string) ($dados['code'] ?? ''));
        if ($codigo === '') {
            throw new \moodle_exception('erro_codigo_obrigatorio', 'local_gestaoacademica');
        }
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
     * Remove um quadro da lista JSON das especialidades que o usavam.
     *
     * @param int $quadroid
     * @param int $userid
     */
    private static function remover_da_especialidade(int $quadroid, int $userid): void {
        global $DB;
        foreach ($DB->get_records(self::TABELA_ESPECIALIDADE, null, 'id', '*') as $especialidade) {
            $ids = self::ids_array($especialidade->quadroids);
            $novos = array_values(array_filter($ids, static fn(int $valor): bool => $valor !== $quadroid));
            if (count($novos) === count($ids)) {
                continue;
            }
            $DB->update_record(self::TABELA_ESPECIALIDADE, (object) [
                'id' => (int) $especialidade->id,
                'quadroids' => json_encode($novos),
                'timemodified' => time(),
                'usermodified' => $userid,
            ]);
        }
    }

    /**
     * Tabela do campo informado.
     *
     * @param string $campo quadro|especialidade
     * @return string
     */
    private static function tabela(string $campo): string {
        if ($campo === 'quadro') {
            return self::TABELA_QUADRO;
        }
        if ($campo === 'especialidade') {
            return self::TABELA_ESPECIALIDADE;
        }
        throw new \moodle_exception('erro_tipo_invalido', 'local_gestaoacademica');
    }

    /**
     * Prefixo do código automático do campo informado.
     *
     * @param string $campo quadro|especialidade
     * @return string
     */
    private static function prefixo(string $campo): string {
        if ($campo === 'quadro') {
            return self::PREFIXO_QUADRO;
        }
        if ($campo === 'especialidade') {
            return self::PREFIXO_ESPECIALIDADE;
        }
        throw new \moodle_exception('erro_tipo_invalido', 'local_gestaoacademica');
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
}
