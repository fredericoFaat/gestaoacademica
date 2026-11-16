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
 * Perfis por competências na certificação e perfis/certificações na unidade didática.
 *
 * Três colunas JSON novas, todas opcionais (vazio = sem relação): a certificação
 * escolhe os perfis por competências (Perfil_de_egresso_) e a unidade didática
 * escolhe os perfis e as certificações. As colunas são só snapshot de ids, como
 * as demais relações do plugin (§16).
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026111503) {
    $campos = [
        [
            new xmldb_table('local_gestaoacademica_certificacao'),
            new xmldb_field('perfilids', XMLDB_TYPE_TEXT, null, null, null, null, null, 'sigla'),
        ],
        [
            new xmldb_table('local_gestaoacademica_unidade_curricular'),
            new xmldb_field('perfilids', XMLDB_TYPE_TEXT, null, null, null, null, null, 'cor'),
        ],
        [
            new xmldb_table('local_gestaoacademica_unidade_curricular'),
            new xmldb_field('certificacaoids', XMLDB_TYPE_TEXT, null, null, null, null, null, 'perfilids'),
        ],
    ];
    foreach ($campos as [$tabela, $campo]) {
        if (!$dbman->field_exists($tabela, $campo)) {
            $dbman->add_field($tabela, $campo);
        }
    }
    mtrace('    Perfis por competências na certificação e perfis/certificações na unidade didática: '
        . count($campos) . ' coluna(s) conferida(s).');

    upgrade_plugin_savepoint(true, 2026111503, 'local', 'gestaoacademica');
}
