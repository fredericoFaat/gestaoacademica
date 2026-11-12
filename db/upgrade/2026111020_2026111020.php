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
 * Tempo limite da lista de presença na agenda.
 *
 * A janela para a lista de presença selecionar os eventos deixa de ser fixa
 * (20 minutos) e passa a ser cadastrada em cada agenda (`tempolimite`, em
 * minutos). As agendas existentes recebem 20, o valor que valia até aqui, para
 * nada mudar até a gestão editar a agenda.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026111020) {
    $tabelaagenda = new xmldb_table('local_gestaoacademica_agenda');

    // Ordem dos argumentos (§16): nome, tipo, precisão, unsigned, notnull,
    // sequence, default, previous. O default preenche as agendas existentes.
    $campotempo = new xmldb_field(
        'tempolimite',
        XMLDB_TYPE_INTEGER,
        '10',
        null,
        XMLDB_NOTNULL,
        null,
        '20',
        'subturmaids'
    );
    if (!$dbman->field_exists($tabelaagenda, $campotempo)) {
        $dbman->add_field($tabelaagenda, $campotempo);
    }

    upgrade_plugin_savepoint(true, 2026111020, 'local', 'gestaoacademica');
}
