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
 * Única porta de escrita de grupos, turmas e subturmas (AGENTS.md §16).
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class gestor {
    /** Tipo grupo. */
    public const TIPO_GRUPO = 'grupo';
    /** Tipo turma. */
    public const TIPO_TURMA = 'turma';
    /** Tipo subturma. */
    public const TIPO_SUBTURMA = 'subturma';

    /** Prefixo do código automático por tipo. */
    private const PREFIXO = [
        self::TIPO_GRUPO => 'GRPO',
        self::TIPO_TURMA => 'TRMA',
        self::TIPO_SUBTURMA => 'STMA',
    ];

    /**
     * Próximo código automático: prefixo + 4 dígitos crescentes.
     *
     * @param string $tipo
     * @return string
     */
    public static function proximo_codigo(string $tipo): string {
        global $DB;
        self::validar_tipo($tipo);
        $prefixo = self::PREFIXO[$tipo];
        $tabela = 'local_gestaoacademica_' . $tipo;
        $codigos = $DB->get_fieldset_select($tabela, 'code', $DB->sql_like('code', ':p') , ['p' => $prefixo . '%']);
        $maior = 0;
        foreach ($codigos as $codigo) {
            $numero = (int) substr((string) $codigo, strlen($prefixo));
            $maior = max($maior, $numero);
        }
        return $prefixo . str_pad((string) ($maior + 1), 4, '0', STR_PAD_LEFT);
    }

    /**
     * Lista os registros de um tipo.
     *
     * @param string $tipo
     * @return array
     */
    public static function listar(string $tipo): array {
        global $DB;
        self::validar_tipo($tipo);
        return array_values($DB->get_records('local_gestaoacademica_' . $tipo, null, 'name', '*'));
    }

    /**
     * Cria ou atualiza um registro. Lança exceção de domínio se inválido.
     *
     * @param string $tipo
     * @param array $dados nome, codigo, descricao e as listas de vínculo
     * @param int $userid usuário que está gravando
     * @return int id do registro
     */
    public static function salvar(string $tipo, array $dados, int $userid): int {
        global $DB;
        self::validar_tipo($tipo);

        $nome = trim((string) ($dados['name'] ?? ''));
        $tabela = 'local_gestaoacademica_' . $tipo;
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

        $registro = (object) [
            'name' => \core_text::substr($nome, 0, 255),
            'code' => \core_text::substr($codigo, 0, 32),
            'description' => (string) ($dados['description'] ?? ''),
            'timemodified' => time(),
            'usermodified' => $userid,
        ];

        // Vínculos são snapshots em JSON (AGENTS.md §16). Cada tipo tem só os seus campos.
        $registro->userids = self::ids_json($dados['userids'] ?? []);
        if ($tipo === self::TIPO_GRUPO) {
            $registro->cohortids = self::ids_json($dados['cohortids'] ?? []);
        } elseif ($tipo === self::TIPO_TURMA) {
            $registro->groupids = self::ids_json($dados['groupids'] ?? []);
        } else {
            $registro->turmaids = self::ids_json($dados['turmaids'] ?? []);
        }

        $duplicado = $DB->get_record($tabela, ['code' => $codigo], 'id');
        if ($duplicado && (int) $duplicado->id !== $id) {
            throw new \moodle_exception('erro_codigo_duplicado', 'local_gestaoacademica');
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
     * Usuários (união) dos grupos informados, lidos do snapshot gravado em cada grupo.
     *
     * @param mixed $ids
     * @return int[]
     */
    public static function usuarios_de_grupos($ids): array {
        global $DB;
        return self::uniao_campo('local_gestaoacademica_grupo', 'userids', $ids, $DB);
    }

    /**
     * Usuários (união) das turmas informadas, lidos do snapshot gravado em cada turma.
     *
     * @param mixed $ids
     * @return int[]
     */
    public static function usuarios_de_turmas($ids): array {
        global $DB;
        return self::uniao_campo('local_gestaoacademica_turma', 'userids', $ids, $DB);
    }

    /**
     * Une o campo JSON de ids de varios registros, em uma consulta.
     *
     * @param string $tabela
     * @param string $campo
     * @param mixed $ids
     * @param \moodle_database $db
     * @return int[]
     */
    private static function uniao_campo(string $tabela, string $campo, $ids, \moodle_database $db): array {
        $ids = is_array($ids) ? array_values(array_unique(array_map('intval', $ids))) : [];
        $ids = array_filter($ids, static fn(int $id): bool => $id > 0);
        if (!$ids) {
            return [];
        }
        [$insql, $params] = $db->get_in_or_equal($ids, SQL_PARAMS_NAMED);
        $uniao = [];
        foreach ($db->get_records_select($tabela, "id $insql", $params, '', $campo) as $registro) {
            foreach (json_decode((string) $registro->{$campo}, true) ?: [] as $uid) {
                $uniao[(int) $uid] = true;
            }
        }
        return array_keys($uniao);
    }

    /**
     * Exclui um registro e limpa as referências a ele nos tipos superiores (AGENTS.md §16):
     * excluir grupo remove o id de groupids das turmas; excluir turma remove de turmaids das subturmas.
     *
     * @param string $tipo
     * @param int $id
     */
    public static function excluir(string $tipo, int $id): void {
        global $DB;
        self::validar_tipo($tipo);
        $transacao = $DB->start_delegated_transaction();
        $DB->delete_records('local_gestaoacademica_' . $tipo, ['id' => $id]);
        if ($tipo === self::TIPO_GRUPO) {
            self::remover_referencia('local_gestaoacademica_turma', 'groupids', $id);
        } elseif ($tipo === self::TIPO_TURMA) {
            self::remover_referencia('local_gestaoacademica_subturma', 'turmaids', $id);
            // O curso acadêmico guarda turmas em JSON: limpa a referência (§16).
            cursos::remover_turma($id);
        }
        $transacao->allow_commit();
    }

    /**
     * Coortes com nome, idnumber, total e membros, usando uma consulta única de membros.
     *
     * @param int[] $cohortids
     * @return array
     */
    private static function coortes_detalhadas(array $cohortids): array {
        global $DB;
        if (!$cohortids) {
            return [];
        }
        $coortes = $DB->get_records_list('cohort', 'id', $cohortids, 'name', 'id, name, idnumber');
        $membros = usuarios::membros_por_coortes($cohortids);
        $saida = [];
        foreach ($coortes as $c) {
            $lista = $membros[(int) $c->id] ?? [];
            $saida[] = [
                'id' => (int) $c->id,
                'nome' => (string) $c->name,
                'idnumber' => (string) $c->idnumber,
                'total' => count($lista),
                'usuarios' => $lista,
            ];
        }
        return $saida;
    }

    /**
     * Remove um id dos snapshots JSON de uma tabela.
     *
     * @param string $tabela
     * @param string $campo
     * @param int $id
     */
    private static function remover_referencia(string $tabela, string $campo, int $id): void {
        global $DB;
        foreach ($DB->get_records($tabela, null, '', 'id, ' . $campo) as $registro) {
            $ids = json_decode((string) $registro->{$campo}, true) ?: [];
            $novos = array_values(array_filter($ids, static fn($x): bool => (int) $x !== $id));
            if (count($novos) !== count($ids)) {
                $DB->set_field($tabela, $campo, json_encode($novos), ['id' => $registro->id]);
            }
        }
    }

    /**
     * Detalhe completo de um registro, com os vínculos decodificados, para edição.
     *
     * @param string $tipo
     * @param int $id
     * @return array
     */
    public static function detalhar(string $tipo, int $id): array {
        global $DB;
        self::validar_tipo($tipo);
        $registro = $DB->get_record('local_gestaoacademica_' . $tipo, ['id' => $id], '*', MUST_EXIST);
        $detalhe = [
            'id' => (int) $registro->id,
            'name' => (string) $registro->name,
            'code' => (string) $registro->code,
            'description' => (string) $registro->description,
        ];
        foreach (['userids', 'cohortids', 'groupids', 'turmaids'] as $campo) {
            if (property_exists($registro, $campo)) {
                $detalhe[$campo] = array_map('intval', json_decode((string) $registro->{$campo}, true) ?: []);
            }
        }
        // Nomes dos usuários do registro (§12), resolvidos numa única consulta.
        if (isset($detalhe['userids'])) {
            $detalhe['usuarios'] = usuarios::por_ids($detalhe['userids']);
        }
        // Coortes do grupo com nome e membros (§12): a seção só existe em grupo.
        if ($tipo === self::TIPO_GRUPO) {
            $detalhe['coortes'] = self::coortes_detalhadas($detalhe['cohortids']);
        }
        return $detalhe;
    }

    /**
     * Normaliza uma lista de ids para JSON sem duplicatas e sem valores inválidos.
     *
     * @param mixed $lista
     * @return string
     */
    private static function ids_json($lista): string {
        $ids = is_array($lista) ? array_map('intval', $lista) : [];
        $ids = array_values(array_unique(array_filter($ids, static fn(int $id): bool => $id > 0)));
        return json_encode($ids);
    }

    /**
     * Garante que o tipo é conhecido.
     *
     * @param string $tipo
     */
    private static function validar_tipo(string $tipo): void {
        if (!isset(self::PREFIXO[$tipo])) {
            throw new \moodle_exception('erro_tipo_invalido', 'local_gestaoacademica');
        }
    }
}
