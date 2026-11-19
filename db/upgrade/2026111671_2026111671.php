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
 * Modalidade de diário de instrução: cadastro com a modalidade de fluxo, a
 * modalidade de check-list e os perfis que veem a modalidade na escolha. O diário
 * de instrução escolhe a modalidade (`_enquete.modalidadeid`) e herda dela o fluxo
 * e a check-list, como o diário de rotina. Os diários existentes continuam com a
 * modalidade de fluxo gravada e sem modalidade (0): nada é migrado nem descartado.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026111671) {
    $tabela = new xmldb_table('local_gestaoacademica_diario_modalidade');
    if (!$dbman->table_exists($tabela)) {
        $tabela->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $tabela->add_field('title', XMLDB_TYPE_CHAR, '80', null, XMLDB_NOTNULL, null, null);
        $tabela->add_field('description', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $tabela->add_field('tipoid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabela->add_field('informemodalidadeid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabela->add_field('perfis', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $tabela->add_field('arquivado', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
        $tabela->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabela->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabela->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabela->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $tabela->add_index('title', XMLDB_INDEX_UNIQUE, ['title']);
        $tabela->add_index('tipoid', XMLDB_INDEX_NOTUNIQUE, ['tipoid']);
        $dbman->create_table($tabela);
    }
    upgrade_plugin_savepoint(true, 2026111671, 'local', 'gestaoacademica');
}
