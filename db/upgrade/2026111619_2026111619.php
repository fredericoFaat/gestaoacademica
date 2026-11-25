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
 * Modalidade de check-list na modalidade de formulário: a coluna
 * `informemodalidadeid` guarda a check-list que o formulário herda ao escolher
 * a modalidade (0 = sem check-list). As modalidades existentes ficam sem
 * check-list; os formulários já encaminhados mantêm o snapshot deles.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026111619) {
    $tabela = new xmldb_table('local_gestaoacademica_informe_modalidade_texto');
    $campo = new xmldb_field('informemodalidadeid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'tipoid');
    if (!$dbman->field_exists($tabela, $campo)) {
        $dbman->add_field($tabela, $campo);
    }
    upgrade_plugin_savepoint(true, 2026111619, 'local', 'gestaoacademica');
}
