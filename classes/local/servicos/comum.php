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
 * Rotinas comuns dos serviços do plugin (AGENTS.md §16).
 *
 * Código automático, listas de ids em JSON e validação de referências eram
 * copiados em cada serviço. A implementação única fica aqui: os serviços
 * delegam e nenhuma regra (numeração, normalização, unicidade) é duplicada.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class comum {
    /**
     * Próximo código automático: prefixo + 4 dígitos crescentes.
     *
     * @param string $tabela tabela com a coluna `code`
     * @param string $prefixo prefixo do código (TCSO, CRSO, CCLO...)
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
     * Decodifica uma lista de ids vinda de JSON ou array.
     *
     * Remove valores inválidos (0, negativos, texto) e duplicatas, mantendo a
     * ordem escolhida na tela.
     *
     * @param mixed $valor
     * @return int[]
     */
    public static function ids_array($valor): array {
        $ids = is_array($valor) ? $valor : (json_decode((string) $valor, true) ?: []);
        $ids = array_map('intval', is_array($ids) ? $ids : []);
        return array_values(array_unique(array_filter($ids, static fn(int $id): bool => $id > 0)));
    }

    /**
     * Normaliza uma lista de ids para JSON, no mesmo critério de `ids_array()`.
     *
     * @param mixed $lista
     * @return string
     */
    public static function ids_json($lista): string {
        return (string) json_encode(self::ids_array($lista));
    }

    /**
     * Garante que o código não pertence a outro registro da tabela.
     *
     * @param string $tabela
     * @param string $codigo
     * @param int $id id do próprio registro (0 no cadastro novo)
     */
    public static function garantir_codigo_unico(string $tabela, string $codigo, int $id = 0): void {
        global $DB;
        $duplicado = $DB->get_record($tabela, ['code' => $codigo], 'id');
        if ($duplicado && (int) $duplicado->id !== $id) {
            throw new \moodle_exception('erro_codigo_duplicado', 'local_gestaoacademica');
        }
    }

    /**
     * Valida uma lista de ids contra uma tabela existente.
     *
     * @param int[] $ids
     * @param string $tabela
     * @param string $erro chave da string de erro para id inexistente
     */
    public static function validar_ids(array $ids, string $tabela, string $erro): void {
        $ids = self::ids_array($ids);
        if (!$ids) {
            return;
        }
        global $DB;
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'ref');
        $validos = array_map('intval', $DB->get_fieldset_select($tabela, 'id', "id $insql", $params));
        if (count($validos) !== count($ids)) {
            throw new \moodle_exception($erro, 'local_gestaoacademica');
        }
    }
}
