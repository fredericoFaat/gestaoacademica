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
 * Porta de escrita da estrutura organizacional: setor, cargo e vínculo (AGENTS.md §16).
 *
 * O cargo daqui é a origem do filtro por cargo dos tipos de enquete.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class estrutura {
    /** Tabela de setores. */
    public const TABELA_SETOR = 'local_gestaoacademica_setor';
    /** Tabela de cargos. */
    public const TABELA_CARGO = 'local_gestaoacademica_cargo';
    /** Tabela de vínculos usuário-cargo-setor. */
    public const TABELA_VINCULO = 'local_gestaoacademica_vinculo';

    /** Prefixo do código automático do setor. */
    public const PREFIXO_SETOR = 'STOR';
    /** Prefixo do código automático do cargo. */
    public const PREFIXO_CARGO = 'CRGO';

    /**
     * Próximo código automático: prefixo + 4 dígitos crescentes.
     *
     * @param string $tabela
     * @param string $prefixo
     * @return string
     */
    public static function proximo_codigo(string $tabela, string $prefixo): string {
        global $DB;
        $codigos = $DB->get_fieldset_select($tabela, 'code', $DB->sql_like('code', ':p'), ['p' => $prefixo . '%']);
        $maior = 0;
        foreach ($codigos as $codigo) {
            $maior = max($maior, (int) substr((string) $codigo, strlen($prefixo)));
        }
        return $prefixo . str_pad((string) ($maior + 1), 4, '0', STR_PAD_LEFT);
    }

    /**
     * Valida e grava um setor ou um cargo (mesma forma: nome, código, descrição).
     *
     * @param string $tabela TABELA_SETOR ou TABELA_CARGO
     * @param array $dados name, code, description, id
     * @param int $userid
     * @return int
     */
    public static function salvar_item(string $tabela, array $dados, int $userid): int {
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
        if ($id > 0) {
            $registro->id = $id;
            $DB->update_record($tabela, $registro);
            return $id;
        }
        $registro->timecreated = time();
        return (int) $DB->insert_record($tabela, $registro);
    }

    /**
     * Grava o vínculo de um usuário: cargos e setores como snapshot em JSON (um vínculo por usuário).
     *
     * @param array $dados userid, cargoids, setorids
     * @param int $userid usuário que está gravando
     * @return int
     */
    public static function salvar_vinculo(array $dados, int $userid): int {
        global $DB;
        $alvo = (int) ($dados['userid'] ?? 0);
        if ($alvo <= 0 || !$DB->record_exists('user', ['id' => $alvo, 'deleted' => 0])) {
            throw new \moodle_exception('erro_usuario_invalido', 'local_gestaoacademica');
        }
        $id = (int) ($dados['id'] ?? 0);
        $existente = null;
        if ($id > 0) {
            $existente = $DB->get_record(self::TABELA_VINCULO, ['id' => $id], '*', MUST_EXIST);
        }
        // Um usuário só pode ter um vínculo. Na edição, o próprio id não conta como duplicado;
        // no cadastro novo, o vínculo existente do usuário é atualizado (comportamento anterior).
        $outro = $DB->get_record(self::TABELA_VINCULO, ['userid' => $alvo], 'id');
        if ($id > 0 && $outro && (int) $outro->id !== (int) $existente->id) {
            throw new \moodle_exception('erro_vinculo_duplicado', 'local_gestaoacademica');
        }
        if (!$existente) {
            $existente = $outro;
        }

        $cargoids = self::ids_json($dados['cargoids'] ?? []);
        $setorids = self::ids_json($dados['setorids'] ?? []);
        $registro = (object) [
            'userid' => $alvo,
            'cargoids' => $cargoids,
            'setorids' => $setorids,
            'timemodified' => time(),
            'usermodified' => $userid,
        ];
        if ($existente) {
            $registro->id = (int) $existente->id;
            $DB->update_record(self::TABELA_VINCULO, $registro);
            return (int) $existente->id;
        }
        $registro->timecreated = time();
        return (int) $DB->insert_record(self::TABELA_VINCULO, $registro);
    }

    /**
     * Setores ou cargos, para listas e dropdowns.
     *
     * @param string $tabela
     * @return array
     */
    public static function listar(string $tabela): array {
        global $DB;
        return array_values($DB->get_records($tabela, null, 'name', '*'));
    }

    /**
     * Vínculos cadastrados com o nome do usuário, dos cargos e dos setores.
     *
     * @return array
     */
    public static function listar_vinculos(): array {
        global $DB;
        $cargos = $DB->get_records_menu(self::TABELA_CARGO, null, '', 'id, name');
        $setores = $DB->get_records_menu(self::TABELA_SETOR, null, '', 'id, name');
        $saida = [];
        foreach ($DB->get_records(self::TABELA_VINCULO, null, 'id', '*') as $v) {
            $cargoids = self::ids_array($v->cargoids);
            $setorids = self::ids_array($v->setorids);
            $usuario = $DB->get_record('user', ['id' => $v->userid], 'id, firstname, lastname, email');
            $saida[] = [
                'id' => (int) $v->id,
                'userid' => (int) $v->userid,
                'cargoids' => $cargoids,
                'setorids' => $setorids,
                'usuario' => $usuario ? fullname($usuario) : '',
                'email' => $usuario ? $usuario->email : '',
                'cargos' => array_values(array_filter(array_map(static fn($i) => $cargos[(int) $i] ?? null, $cargoids))),
                'setores' => array_values(array_filter(array_map(static fn($i) => $setores[(int) $i] ?? null, $setorids))),
            ];
        }
        return $saida;
    }

    /**
     * Detalhe somente leitura de um setor, cargo ou vínculo (AGENTS.md §12).
     *
     * @param string $entidade setor, cargo ou vinculo
     * @param int $id
     * @return array
     */
    public static function detalhar(string $entidade, int $id): array {
        global $DB;
        if ($id <= 0) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        if ($entidade === 'setor' || $entidade === 'cargo') {
            $registro = $DB->get_record(self::tabela_item($entidade), ['id' => $id], '*', MUST_EXIST);
            return [
                'id' => (int) $registro->id,
                'entidade' => $entidade,
                'name' => $registro->name,
                'code' => $registro->code,
                'description' => (string) $registro->description,
                'timecreated' => (int) $registro->timecreated,
                'timemodified' => (int) $registro->timemodified,
            ];
        }
        if ($entidade === 'vinculo') {
            $v = $DB->get_record(self::TABELA_VINCULO, ['id' => $id], '*', MUST_EXIST);
            $usuario = $DB->get_record('user', ['id' => $v->userid], 'id, firstname, lastname, email');
            $cargoids = self::ids_array($v->cargoids);
            $setorids = self::ids_array($v->setorids);
            $cargos = $DB->get_records_menu(self::TABELA_CARGO, null, '', 'id, name');
            $setores = $DB->get_records_menu(self::TABELA_SETOR, null, '', 'id, name');
            return [
                'id' => (int) $v->id,
                'entidade' => 'vinculo',
                'userid' => (int) $v->userid,
                'usuario' => $usuario ? fullname($usuario) : '',
                'email' => $usuario ? $usuario->email : '',
                'cargoids' => $cargoids,
                'setorids' => $setorids,
                'cargos' => array_values(array_filter(array_map(static fn($i) => $cargos[(int) $i] ?? null, $cargoids))),
                'setores' => array_values(array_filter(array_map(static fn($i) => $setores[(int) $i] ?? null, $setorids))),
                'timecreated' => (int) $v->timecreated,
                'timemodified' => (int) $v->timemodified,
            ];
        }
        throw new \moodle_exception('erro_tipo_invalido', 'local_gestaoacademica');
    }

    /**
     * Exclui um setor, cargo ou vínculo. Setor/cargo saem também dos vínculos ativos.
     *
     * @param string $entidade setor, cargo ou vinculo
     * @param int $id
     * @param int $userid quem excluiu
     */
    public static function excluir(string $entidade, int $id, int $userid): void {
        global $DB;
        if ($id <= 0) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        if ($entidade === 'vinculo') {
            $DB->delete_records(self::TABELA_VINCULO, ['id' => $id]);
            return;
        }
        if ($entidade !== 'setor' && $entidade !== 'cargo') {
            throw new \moodle_exception('erro_tipo_invalido', 'local_gestaoacademica');
        }
        $tabela = self::tabela_item($entidade);
        if (!$DB->record_exists($tabela, ['id' => $id])) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        // O fluxo não usa mais o cargo do tipo: a exclusão só precisa limpar os vínculos.
        $campo = $entidade === 'cargo' ? 'cargoids' : 'setorids';
        // Moodle não tem $DB->transaction(): abre a transação delegada e fecha no fim.
        $transacao = $DB->start_delegated_transaction();
        try {
            self::remover_dos_vinculos($campo, $id, $userid);
            $DB->delete_records($tabela, ['id' => $id]);
            $transacao->allow_commit();
        } catch (\Throwable $e) {
            $transacao->rollback($e);
            throw $e;
        }
    }

    /**
     * Retorna a tabela do item da estrutura.
     *
     * @param string $entidade setor ou cargo
     * @return string
     */
    private static function tabela_item(string $entidade): string {
        if ($entidade === 'setor') {
            return self::TABELA_SETOR;
        }
        if ($entidade === 'cargo') {
            return self::TABELA_CARGO;
        }
        throw new \moodle_exception('erro_tipo_invalido', 'local_gestaoacademica');
    }

    /**
     * Remove um id de um campo JSON dos vínculos ativos.
     *
     * @param string $campo cargoids ou setorids
     * @param int $id
     * @param int $userid
     */
    private static function remover_dos_vinculos(string $campo, int $id, int $userid): void {
        global $DB;
        foreach ($DB->get_records(self::TABELA_VINCULO, null, 'id', '*') as $v) {
            $ids = self::ids_array($v->{$campo});
            $novos = array_values(array_filter($ids, static fn(int $valor): bool => $valor !== $id));
            if (count($novos) === count($ids)) {
                continue;
            }
            $DB->update_record(self::TABELA_VINCULO, (object) [
                'id' => (int) $v->id,
                $campo => json_encode($novos),
                'timemodified' => time(),
                'usermodified' => $userid,
            ]);
        }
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
        return array_values(array_unique(array_filter($ids, static fn(int $id): bool => $id > 0)));
    }

    /**
     * Normaliza uma lista de ids para JSON sem duplicatas e sem valores inválidos.
     *
     * @param mixed $lista
     * @return string
     */
    private static function ids_json($lista): string {
        $ids = is_array($lista) ? array_map('intval', $lista) : [];
        return json_encode(array_values(array_unique(array_filter($ids, static fn(int $id): bool => $id > 0))));
    }
}
