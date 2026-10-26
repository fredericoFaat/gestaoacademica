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
 * Porta de escrita da estrutura organizacional: setor, cargo, ação e vínculo (AGENTS.md §16).
 *
 * O cargo daqui é a origem do filtro por cargo dos tipos de enquete. A ação é um
 * cadastro próprio (nome, sigla, código editável e descrição), mostrado no lugar do
 * vínculo na Gestão de serviços; o vínculo continua existindo para os dados antigos.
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
    /** Tabela de ações da estrutura. */
    public const TABELA_ACAO = 'local_gestaoacademica_acao';
    /** Tabela de vínculos usuário-cargo-setor. */
    public const TABELA_VINCULO = 'local_gestaoacademica_vinculo';

    /** Prefixo do código automático do setor. */
    public const PREFIXO_SETOR = 'STOR';
    /** Prefixo do código automático do cargo. */
    public const PREFIXO_CARGO = 'CRGO';
    /** Prefixo do código automático da ação. */
    public const PREFIXO_ACAO = 'ACAO';

    /**
     * Próximo código automático: prefixo + 4 dígitos crescentes.
     *
     * @param string $tabela
     * @param string $prefixo
     * @return string
     */
    public static function proximo_codigo(string $tabela, string $prefixo): string {
        return comum::proximo_codigo($tabela, $prefixo);
    }

    /**
     * Valida e grava um setor, cargo ou ação (mesma forma: nome, código, sigla e
     * descrição). Na ação o código é automático na criação, mas pode ser editado
     * depois; nos demais ele é preservado na edição.
     *
     * @param string $tabela TABELA_SETOR, TABELA_CARGO ou TABELA_ACAO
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
        // A ação é a exceção: o código nasce automático, mas a tela permite editá-lo.
        $codigo = $id > 0 && $tabela !== self::TABELA_ACAO
            ? (string) $DB->get_field($tabela, 'code', ['id' => $id], MUST_EXIST)
            : trim((string) ($dados['code'] ?? ''));
        if ($codigo === '') {
            throw new \moodle_exception('erro_codigo_obrigatorio', 'local_gestaoacademica');
        }
        comum::garantir_codigo_unico($tabela, $codigo, $id);

        $registro = (object) [
            'name' => \core_text::substr($nome, 0, 255),
            'code' => \core_text::substr($codigo, 0, 32),
            'sigla' => comum::sigla($dados['sigla'] ?? ''),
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

        $cargoids = comum::ids_json($dados['cargoids'] ?? []);
        $setorids = comum::ids_json($dados['setorids'] ?? []);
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
            $cargoids = comum::ids_array($v->cargoids);
            $setorids = comum::ids_array($v->setorids);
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
     * Detalhe somente leitura de um setor, cargo, ação ou vínculo (AGENTS.md §12).
     *
     * @param string $entidade setor, cargo, acao ou vinculo
     * @param int $id
     * @return array
     */
    public static function detalhar(string $entidade, int $id): array {
        global $DB;
        if ($id <= 0) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        if ($entidade === 'setor' || $entidade === 'cargo' || $entidade === 'acao') {
            $registro = $DB->get_record(self::tabela_item($entidade), ['id' => $id], '*', MUST_EXIST);
            return [
                'id' => (int) $registro->id,
                'entidade' => $entidade,
                'name' => $registro->name,
                'code' => $registro->code,
                'sigla' => (string) ($registro->sigla ?? ''),
                'description' => (string) $registro->description,
                'timecreated' => (int) $registro->timecreated,
                'timemodified' => (int) $registro->timemodified,
            ];
        }
        if ($entidade === 'vinculo') {
            $v = $DB->get_record(self::TABELA_VINCULO, ['id' => $id], '*', MUST_EXIST);
            $usuario = $DB->get_record('user', ['id' => $v->userid], 'id, firstname, lastname, email');
            $cargoids = comum::ids_array($v->cargoids);
            $setorids = comum::ids_array($v->setorids);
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
     * Exclui um setor, cargo, ação ou vínculo. Setor/cargo saem também dos vínculos ativos.
     *
     * @param string $entidade setor, cargo, acao ou vinculo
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
        if ($entidade === 'acao') {
            // Ação não é citada em outros cadastros: basta apagar o registro.
            $DB->delete_records(self::TABELA_ACAO, ['id' => $id]);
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
     * @param string $entidade setor, cargo ou acao
     * @return string
     */
    private static function tabela_item(string $entidade): string {
        if ($entidade === 'setor') {
            return self::TABELA_SETOR;
        }
        if ($entidade === 'cargo') {
            return self::TABELA_CARGO;
        }
        if ($entidade === 'acao') {
            return self::TABELA_ACAO;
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
        comum::remover_id_json(self::TABELA_VINCULO, $campo, $id, $userid);
    }
}
