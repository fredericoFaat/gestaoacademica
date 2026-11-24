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

/**
 * Nível de complexidade removido do plugin: o atalho do grupo Curricular, o
 * serviço, a API, a entidade de CSV e a chave `nivel_complexidade` da matriz de
 * Autorizações saíram. A tabela `local_gestaoacademica_nivel_complexidade` é
 * arquivada em `moodledata/local_gestaoacademica/migracao/` (GA-07) antes do
 * descarte, mesmo vazia. As linhas antigas da trilha de auditoria com a
 * entidade `nivel_complexidade` ficam como estão: reescrevê-las quebraria a
 * cadeia autenticada (§10).
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026111682) {
    $tabela = 'local_gestaoacademica_nivel_complexidade';
    if ($dbman->table_exists(new xmldb_table($tabela))) {
        $registros = array_values($DB->get_records($tabela, null, 'id ASC'));
        \local_gestaoacademica\local\arquivo_migracao::arquivar_antes_de_descartar(
            [[
                'passo' => '2026111682',
                'tabela' => $tabela,
                'registros' => $registros,
                'meta' => ['motivo' => 'Nível de complexidade removido do plugin'],
            ]],
            static function () use ($dbman, $tabela): void {
                $dbman->drop_table(new xmldb_table($tabela));
            }
        );
        mtrace('  Nível de complexidade: ' . count($registros) . ' registro(s) arquivado(s) e a tabela descartada.');
    }

    // A chave saiu do catálogo da matriz: as linhas gravadas deixam de citá-la.
    $autorizacao = 'local_gestaoacademica_autorizacao';
    if ($dbman->table_exists(new xmldb_table($autorizacao))) {
        foreach ($DB->get_records($autorizacao, null, 'id', 'id, botoes') as $registro) {
            $botoes = json_decode((string) $registro->botoes, true);
            if (!is_array($botoes) || !in_array('nivel_complexidade', $botoes, true)) {
                continue;
            }
            $botoes = array_values(array_filter($botoes, static fn($chave): bool => $chave !== 'nivel_complexidade'));
            $DB->set_field($autorizacao, 'botoes', json_encode($botoes), ['id' => $registro->id]);
        }
    }

    upgrade_plugin_savepoint(true, 2026111682, 'local', 'gestaoacademica');
}
