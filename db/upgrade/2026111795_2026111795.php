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
 * Diário de aprendizagem pela opção "Sem designação vigente": o cronograma de
 * aprendizagem do discente no evento grava a opção (`semdesignacao`) e o nome do docente que
 * registrou (`docentenome`).
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026111795) {
    $tabela = new xmldb_table('local_gestaoacademica_plano_discente_evento');
    $campos = [
        new xmldb_field('semdesignacao', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'usermodified'),
        new xmldb_field('docentenome', XMLDB_TYPE_CHAR, '255', null, null, null, null, 'semdesignacao'),
    ];
    foreach ($campos as $campo) {
        if (!$dbman->field_exists($tabela, $campo)) {
            $dbman->add_field($tabela, $campo);
        }
    }
    upgrade_plugin_savepoint(true, 2026111795, 'local', 'gestaoacademica');
}
