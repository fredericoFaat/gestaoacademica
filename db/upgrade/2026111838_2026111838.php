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
 * Evento da programação com avaliação do currículo (`avaliacaoid`), usada
 * como data da avaliação no Cronograma de aprendizagem.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026111838) {
    $table = new xmldb_table('local_gestaoacademica_programacao_evento');
    $field = new xmldb_field('avaliacaoid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'docenteids');
    if (!$dbman->field_exists($table, $field)) {
        $dbman->add_field($table, $field);
    }
    $index = new xmldb_index('avaliacaoid', XMLDB_INDEX_NOTUNIQUE, ['avaliacaoid']);
    if (!$dbman->index_exists($table, $index)) {
        $dbman->add_index($table, $index);
    }
    upgrade_plugin_savepoint(true, 2026111838, 'local', 'gestaoacademica');
}
