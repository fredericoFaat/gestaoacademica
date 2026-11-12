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
 * Livro de notas com quiz: cada campo de nota guarda o quiz de origem.
 *
 * A nota continua por unidade didática, avaliação e ementa; o campo novo
 * (`quizid`) diz de qual quiz do curso do Moodle a nota foi transferida
 * (0 = nota lançada à mão). As notas já lançadas ficam com 0.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026110803) {
    $tabelanota = new xmldb_table('local_gestaoacademica_avaliacao_nota');
    $campoquiz = new xmldb_field(
        'quizid',
        XMLDB_TYPE_INTEGER,
        '10',
        null,
        XMLDB_NOTNULL,
        null,
        '0',
        'nota'
    );
    if (!$dbman->field_exists($tabelanota, $campoquiz)) {
        $dbman->add_field($tabelanota, $campoquiz);
    }

    upgrade_plugin_savepoint(true, 2026110803, 'local', 'gestaoacademica');
}
