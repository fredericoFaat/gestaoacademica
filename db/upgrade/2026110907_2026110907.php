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
 * Docentes designados vinculados ao evento da programação.
 *
 * O evento passa a guardar os docentes com designação na unidade didática
 * escolhida, em JSON, como as unidades e as subturmas. Os eventos anteriores
 * ficam com a coluna nula e seguem sem docentes vinculados.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026110907) {
    $tabela = new xmldb_table('local_gestaoacademica_programacao_evento');

    $campo = new xmldb_field(
        'docenteids',
        XMLDB_TYPE_TEXT,
        null,
        null,
        null,
        null,
        null,
        'subturmaids'
    );
    if (!$dbman->field_exists($tabela, $campo)) {
        $dbman->add_field($tabela, $campo);
    }

    upgrade_plugin_savepoint(true, 2026110907, 'local', 'gestaoacademica');
}
