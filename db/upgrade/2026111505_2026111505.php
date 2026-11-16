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
 * Perfis por competências na designação.
 *
 * A designação ganha a multisseleção opcional de perfis por competências
 * (`perfilids`, snapshot de ids), ao lado das ocupações, dos setores e das
 * certificações do docente.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026111505) {
    $tabela = new xmldb_table('local_gestaoacademica_docencia');
    $campo = new xmldb_field('perfilids', XMLDB_TYPE_TEXT, null, null, null, null, null, 'certificacaoids');
    if (!$dbman->field_exists($tabela, $campo)) {
        $dbman->add_field($tabela, $campo);
    }
    mtrace('    Perfis por competências na designação: 1 coluna conferida.');

    upgrade_plugin_savepoint(true, 2026111505, 'local', 'gestaoacademica');
}
