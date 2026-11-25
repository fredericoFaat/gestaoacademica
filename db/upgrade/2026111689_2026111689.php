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
 * Pré-requisitos saem da unidade didática e ficam só no currículo: a coluna
 * `_unidade_curricular.prerequisitoids` (criada apenas em ambiente de
 * desenvolvimento) é arquivada e descartada. Os pré-requisitos do currículo
 * continuam em `_curriculo_vinculo.prerequisitoids`, por unidade vinculada.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026111689) {
    $tabela = new xmldb_table('local_gestaoacademica_unidade_curricular');
    $campo = new xmldb_field('prerequisitoids');
    if ($dbman->field_exists($tabela, $campo)) {
        $registros = array_values($DB->get_records_select($tabela->getName(),
            "prerequisitoids IS NOT NULL", null, 'id ASC', 'id, title, prerequisitoids'));
        \local_gestaoacademica\local\arquivo_migracao::arquivar_antes_de_descartar(
            [[
                'passo' => '2026111689',
                'tabela' => $tabela->getName(),
                'registros' => $registros,
                'meta' => ['motivo' => 'Pré-requisitos movidos da unidade didática para o currículo'],
            ]],
            static function () use ($dbman, $tabela, $campo): void {
                $dbman->drop_field($tabela, $campo);
            }
        );
        mtrace('  Pré-requisitos da unidade: ' . count($registros) . ' registro(s) arquivado(s) e a coluna descartada.');
    }
    upgrade_plugin_savepoint(true, 2026111689, 'local', 'gestaoacademica');
}
