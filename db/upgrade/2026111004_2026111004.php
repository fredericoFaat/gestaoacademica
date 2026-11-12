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
 * Subturmas herdadas do curso da agenda.
 *
 * A agenda passa a guardar as subturmas do curso acadêmico dela (as subturmas
 * das turmas herdadas pelo vínculo do curso). A coluna nasce vazia: a seleção
 * é feita na tela da agenda, então não há dado legado para migrar.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026111004) {
    $tabelaagenda = new xmldb_table('local_gestaoacademica_agenda');

    // Subturmas escolhidas na agenda, em JSON na ordem da tela (o curso define
    // quais são as herdadas; a agenda guarda só o que foi marcado).
    $camposubturmas = new xmldb_field(
        'subturmaids',
        XMLDB_TYPE_TEXT,
        null,
        null,
        null,
        null,
        null,
        'modalidadeid'
    );
    if (!$dbman->field_exists($tabelaagenda, $camposubturmas)) {
        $dbman->add_field($tabelaagenda, $camposubturmas);
    }

    upgrade_plugin_savepoint(true, 2026111004, 'local', 'gestaoacademica');
}
