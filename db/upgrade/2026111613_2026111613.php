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
 * Diário de rotina: tabelas próprias da modalidade `rotina`.
 *
 * `_rotina` liga o diário ao registro do fluxo (`_enquete`) e ao curso
 * acadêmico; `_rotina_registro` guarda cada registro (data, descrição,
 * legenda da modalidade "Registros de rotina", turma, subturmas e unidades
 * didáticas).
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026111613) {
    $tabela = new xmldb_table('local_gestaoacademica_rotina');
    if (!$dbman->table_exists($tabela)) {
        $tabela->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $tabela->add_field('enqueteid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabela->add_field('tipoid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabela->add_field('cursoid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabela->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabela->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabela->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabela->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $tabela->add_index('enqueteid', XMLDB_INDEX_UNIQUE, ['enqueteid']);
        $tabela->add_index('tipoid', XMLDB_INDEX_NOTUNIQUE, ['tipoid']);
        $tabela->add_index('cursoid', XMLDB_INDEX_NOTUNIQUE, ['cursoid']);
        $dbman->create_table($tabela);
    }

    $tabela = new xmldb_table('local_gestaoacademica_rotina_registro');
    if (!$dbman->table_exists($tabela)) {
        $tabela->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $tabela->add_field('rotinaid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabela->add_field('data', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabela->add_field('descricao', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $tabela->add_field('legendaid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabela->add_field('legendatitle', XMLDB_TYPE_CHAR, '80', null, XMLDB_NOTNULL, null, '');
        $tabela->add_field('legendasigla', XMLDB_TYPE_CHAR, '32', null, XMLDB_NOTNULL, null, '');
        $tabela->add_field('turmaid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabela->add_field('subturmaids', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $tabela->add_field('unidadeids', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $tabela->add_field('sortorder', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabela->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabela->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabela->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabela->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $tabela->add_index('rotinaid', XMLDB_INDEX_NOTUNIQUE, ['rotinaid']);
        $tabela->add_index('legendaid', XMLDB_INDEX_NOTUNIQUE, ['legendaid']);
        $tabela->add_index('turmaid', XMLDB_INDEX_NOTUNIQUE, ['turmaid']);
        $dbman->create_table($tabela);
    }
    mtrace('    Diário de rotina: 2 tabelas conferidas.');

    upgrade_plugin_savepoint(true, 2026111613, 'local', 'gestaoacademica');
}
