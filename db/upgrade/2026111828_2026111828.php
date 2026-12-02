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
 * Cronograma de aprendizagem: bloqueio da Edição pelo docente por curso acadêmico e
 * unidade didática (`local_gestaoacademica_plano_bloqueio`).
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026111828) {
    $tabela = new xmldb_table('local_gestaoacademica_plano_bloqueio');
    if (!$dbman->table_exists($tabela)) {
        $tabela->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $tabela->add_field('cursoid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabela->add_field('unidadeid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabela->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabela->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabela->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $tabela->add_index('curso_unidade', XMLDB_INDEX_UNIQUE, ['cursoid', 'unidadeid']);
        $dbman->create_table($tabela);
    }
    upgrade_plugin_savepoint(true, 2026111828, 'local', 'gestaoacademica');
}
