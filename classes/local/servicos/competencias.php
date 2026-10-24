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
 * Porta de escrita de tipos de competência, competências e perfis (AGENTS.md §16).
 *
 * O tipo é cadastrado primeiro (TCMP + 4 dígitos), a competência escolhe um
 * único tipo (COMP + 4 dígitos) e o perfil escolhe várias competências
 * (PEFL + 4 dígitos). Os códigos são gerados pelo servidor e chegam à tela como
 * campo somente leitura (AGENTS.md §6).
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class competencias {
    /** Tabela de tipos de competência. */
    public const TABELA_TIPO = 'local_gestaoacademica_competencia_tipo';
    /** Tabela de competências. */
    public const TABELA_COMPETENCIA = 'local_gestaoacademica_competencia';
    /** Tabela de perfis. */
    public const TABELA_PERFIL = 'local_gestaoacademica_perfil';

    /** Prefixo do código automático do tipo. */
    public const PREFIXO_TIPO = 'TCMP';
    /** Prefixo do código automático da competência. */
    public const PREFIXO_COMPETENCIA = 'COMP';
    /** Prefixo do código automático do perfil. */
    public const PREFIXO_PERFIL = 'PEFL';

    /** Etapa do tipo de competência. */
    public const TIPO = 'tipo';
    /** Etapa da competência. */
    public const COMPETENCIA = 'competencia';
    /** Etapa do perfil. */
    public const PERFIL = 'perfil';

    /**
     * Próximo código automático: prefixo + 4 dígitos crescentes.
     *
     * @param string $campo tipo|competencia|perfil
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
     * Tipos de competência cadastrados, na ordem do nome.
     *
     * @return array
     */
    public static function listar_tipos(): array {
        global $DB;
        $saida = [];
        foreach ($DB->get_records(self::TABELA_TIPO, null, 'name ASC, id ASC') as $registro) {
            $saida[] = self::formatar($registro, self::TIPO);
        }
        return $saida;
    }

    /**
     * Competências cadastradas, com o nome do tipo escolhido.
     *
     * @return array
     */
    public static function listar_competencias(): array {
        global $DB;
        $tipos = $DB->get_records_menu(self::TABELA_TIPO, null, '', 'id, name');
        $saida = [];
        foreach ($DB->get_records(self::TABELA_COMPETENCIA, null, 'name ASC, id ASC') as $registro) {
            $item = self::formatar($registro, self::COMPETENCIA);
            $item['tiponome'] = (string) ($tipos[(int) $registro->tipoid] ?? '');
            $saida[] = $item;
        }
        return $saida;
    }

    /**
     * Perfis cadastrados, com os nomes das competências escolhidas.
     *
     * @return array
     */
    public static function listar_perfis(): array {
        global $DB;
        $competencias = $DB->get_records_menu(self::TABELA_COMPETENCIA, null, '', 'id, name');
        $saida = [];
        foreach ($DB->get_records(self::TABELA_PERFIL, null, 'name ASC, id ASC') as $registro) {
            $item = self::formatar($registro, self::PERFIL);
            $item['competencias'] = self::nomes_competencias($item['competenciaids'], $competencias);
            $saida[] = $item;
        }
        return $saida;
    }

    /**
     * Tipo, competência ou perfil pelo id, para o detalhe somente leitura.
     *
     * @param string $campo tipo|competencia|perfil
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
        if ($campo === self::COMPETENCIA) {
            $saida['tiponome'] = (string) $DB->get_field(self::TABELA_TIPO, 'name', ['id' => $registro->tipoid], IGNORE_MISSING);
        }
        if ($campo === self::PERFIL) {
            $competencias = $DB->get_records_menu(self::TABELA_COMPETENCIA, null, '', 'id, name');
            $saida['competencias'] = self::nomes_competencias($saida['competenciaids'], $competencias);
        }
        return $saida;
    }

    /**
     * Valida e grava um tipo de competência.
     *
     * @param array $dados name, description, id
     * @param int $userid
     * @return int
     */
    public static function salvar_tipo(array $dados, int $userid): int {
        return self::salvar_registro(self::TABELA_TIPO, $dados, $userid);
    }

    /**
     * Valida e grava uma competência, obrigatoriamente ligada a um tipo existente.
     *
     * @param array $dados name, description, tipoid, id
     * @param int $userid
     * @return int
     */
    public static function salvar_competencia(array $dados, int $userid): int {
        global $DB;
        $tipoid = (int) ($dados['tipoid'] ?? 0);
        if ($tipoid <= 0) {
            throw new \moodle_exception('erro_competencia_tipo_obrigatorio', 'local_gestaoacademica');
        }
        if (!$DB->record_exists(self::TABELA_TIPO, ['id' => $tipoid])) {
            throw new \moodle_exception('erro_competencia_tipo_invalido', 'local_gestaoacademica');
        }
        return self::salvar_registro(self::TABELA_COMPETENCIA, $dados, $userid, ['tipoid' => $tipoid]);
    }

    /**
     * Valida e grava um perfil, com as competências escolhidas em JSON.
     *
     * @param array $dados name, code, description, competenciaids, id
     * @param int $userid
     * @return int
     */
    public static function salvar_perfil(array $dados, int $userid): int {
        global $DB;
        $competenciaids = self::ids_array($dados['competenciaids'] ?? []);
        if (!$competenciaids) {
            throw new \moodle_exception('erro_perfil_competencia_obrigatoria', 'local_gestaoacademica');
        }
        // As competências precisam existir: ids de outro site/registro excluído não entram.
        [$insql, $params] = $DB->get_in_or_equal($competenciaids, SQL_PARAMS_NAMED, 'cmp');
        $validos = array_map('intval', $DB->get_fieldset_select(self::TABELA_COMPETENCIA, 'id', "id $insql", $params));
        if (count($validos) !== count($competenciaids)) {
            throw new \moodle_exception('erro_perfil_competencia_invalida', 'local_gestaoacademica');
        }
        return self::salvar_registro(self::TABELA_PERFIL, $dados, $userid, [
            'competenciaids' => json_encode($competenciaids),
        ]);
    }

    /**
     * Exclui um tipo, uma competência ou um perfil.
     *
     * O tipo é protegido enquanto houver competências ligadas a ele: excluir
     * deixaria competências sem tipo, e a escolha do vínculo é do usuário.
     * Excluir uma competência a remove da lista JSON dos perfis que a usavam,
     * como quadro/especialidade na Gestão de serviços (§16).
     *
     * @param string $campo tipo|competencia|perfil
     * @param int $id
     * @param int $userid quem excluiu
     */
    public static function excluir(string $campo, int $id, int $userid): void {
        global $DB;
        $tabela = self::tabela($campo);
        if ($id <= 0 || !$DB->record_exists($tabela, ['id' => $id])) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        if ($campo === self::TIPO && $DB->record_exists(self::TABELA_COMPETENCIA, ['tipoid' => $id])) {
            throw new \moodle_exception('erro_competencia_tipo_em_uso', 'local_gestaoacademica');
        }
        if ($campo === self::PERFIL) {
            // O projeto pedagógico guarda perfis de egresso em JSON: limpa a referência.
            $transacao = $DB->start_delegated_transaction();
            try {
                projetos::remover_perfil($id, $userid);
                $DB->delete_records($tabela, ['id' => $id]);
                $transacao->allow_commit();
            } catch (\Throwable $e) {
                $transacao->rollback($e);
                throw $e;
            }
            return;
        }
        if ($campo !== self::COMPETENCIA) {
            $DB->delete_records($tabela, ['id' => $id]);
            return;
        }
        // Moodle não tem $DB->transaction(): abre a transação delegada e fecha no fim.
        $transacao = $DB->start_delegated_transaction();
        try {
            self::remover_da_perfil($id, $userid);
            // O elemento curricular também guarda competências em JSON.
            unidades::remover_competencia($id, $userid);
            $DB->delete_records($tabela, ['id' => $id]);
            $transacao->allow_commit();
        } catch (\Throwable $e) {
            $transacao->rollback($e);
            throw $e;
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
     * @param array $extras campos adicionais (tipoid)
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
     * Formato público de um tipo, de uma competência ou de um perfil.
     *
     * @param \stdClass $registro
     * @param string $campo tipo|competencia|perfil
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
        if ($campo === self::COMPETENCIA) {
            $saida['tipoid'] = (int) $registro->tipoid;
            $saida['tiponome'] = '';
        }
        if ($campo === self::PERFIL) {
            $saida['competenciaids'] = self::ids_array($registro->competenciaids);
            $saida['competencias'] = [];
        }
        return $saida;
    }

    /**
     * Nomes das competências na ordem dos ids gravados.
     *
     * @param int[] $ids
     * @param array $nomes id => nome
     * @return string[]
     */
    private static function nomes_competencias(array $ids, array $nomes): array {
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
     * Remove uma competência da lista JSON dos perfis que a usavam.
     *
     * @param int $competenciaid
     * @param int $userid
     */
    private static function remover_da_perfil(int $competenciaid, int $userid): void {
        global $DB;
        foreach ($DB->get_records(self::TABELA_PERFIL, null, 'id', '*') as $perfil) {
            $ids = self::ids_array($perfil->competenciaids);
            $novos = array_values(array_filter($ids, static fn(int $valor): bool => $valor !== $competenciaid));
            if (count($novos) === count($ids)) {
                continue;
            }
            $DB->update_record(self::TABELA_PERFIL, (object) [
                'id' => (int) $perfil->id,
                'competenciaids' => json_encode($novos),
                'timemodified' => time(),
                'usermodified' => $userid,
            ]);
        }
    }

    /**
     * Tabela do campo informado.
     *
     * @param string $campo tipo|competencia|perfil
     * @return string
     */
    private static function tabela(string $campo): string {
        if ($campo === self::TIPO) {
            return self::TABELA_TIPO;
        }
        if ($campo === self::COMPETENCIA) {
            return self::TABELA_COMPETENCIA;
        }
        if ($campo === self::PERFIL) {
            return self::TABELA_PERFIL;
        }
        throw new \moodle_exception('erro_tipo_invalido', 'local_gestaoacademica');
    }

    /**
     * Campo (tipo|competencia|perfil) da tabela informada.
     *
     * @param string $tabela
     * @return string
     */
    private static function campo_da_tabela(string $tabela): string {
        if ($tabela === self::TABELA_TIPO) {
            return self::TIPO;
        }
        return $tabela === self::TABELA_PERFIL ? self::PERFIL : self::COMPETENCIA;
    }

    /**
     * Prefixo do código automático do campo informado.
     *
     * @param string $campo tipo|competencia|perfil
     * @return string
     */
    private static function prefixo(string $campo): string {
        if ($campo === self::TIPO) {
            return self::PREFIXO_TIPO;
        }
        if ($campo === self::COMPETENCIA) {
            return self::PREFIXO_COMPETENCIA;
        }
        if ($campo === self::PERFIL) {
            return self::PREFIXO_PERFIL;
        }
        throw new \moodle_exception('erro_tipo_invalido', 'local_gestaoacademica');
    }
}
