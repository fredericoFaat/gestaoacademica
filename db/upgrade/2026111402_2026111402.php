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
 * Ficha de acompanhamento: modalidade de fluxo no cadastro e tabela da ficha.
 *
 * A modalidade de ficha passa a apontar para uma modalidade de fluxo (TIFM),
 * como a modalidade de informe: é ela que define a fila de tarefas. A ficha
 * encaminhada guarda os valores das colunas em tabela própria.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026111402) {
    $tabela = new xmldb_table('local_gestaoacademica_ficha_modalidade');
    // Atenção à ordem de xmldb_field: (nome, tipo, precisão, null, NOTNULL,
    // sequence, default, previous). O NOTNULL vai na quinta posição.
    $campo = new xmldb_field(
        'tipoid',
        XMLDB_TYPE_INTEGER,
        '10',
        null,
        XMLDB_NOTNULL,
        null,
        '0',
        'colunas'
    );
    if (!$dbman->field_exists($tabela, $campo)) {
        $dbman->add_field($tabela, $campo);
    }
    $indice = new xmldb_index('tipoid', XMLDB_INDEX_NOTUNIQUE, ['tipoid']);
    if (!$dbman->index_exists($tabela, $indice)) {
        $dbman->add_index($tabela, $indice);
    }

    $ficha = new xmldb_table('local_gestaoacademica_ficha');
    if (!$dbman->table_exists($ficha)) {
        $ficha->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $ficha->add_field('enqueteid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $ficha->add_field('fichamodalidadeid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $ficha->add_field('campos', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $ficha->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $ficha->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $ficha->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $ficha->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $ficha->add_index('enqueteid', XMLDB_INDEX_UNIQUE, ['enqueteid']);
        $ficha->add_index('fichamodalidadeid', XMLDB_INDEX_NOTUNIQUE, ['fichamodalidadeid']);
        $ficha->add_index('usermodified', XMLDB_INDEX_NOTUNIQUE, ['usermodified']);
        $dbman->create_table($ficha);
    }

    upgrade_plugin_savepoint(true, 2026111402, 'local', 'gestaoacademica');
}
