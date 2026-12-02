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
 * Formulário fora do fluxo com informações pessoais: `pessoal` na modalidade de
 * formulário e `pessoal`/`pessoalperfis` (snapshot) no formulário enviado.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026111830) {
    $modalidade = new xmldb_table('local_gestaoacademica_informe_modalidade_texto');
    $campo = new xmldb_field('pessoal', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'perfis');
    if (!$dbman->field_exists($modalidade, $campo)) {
        $dbman->add_field($modalidade, $campo);
    }
    $enquete = new xmldb_table('local_gestaoacademica_enquete');
    $campo = new xmldb_field('pessoal', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'alteradoem');
    if (!$dbman->field_exists($enquete, $campo)) {
        $dbman->add_field($enquete, $campo);
    }
    $campo = new xmldb_field('pessoalperfis', XMLDB_TYPE_TEXT, null, null, null, null, null, 'pessoal');
    if (!$dbman->field_exists($enquete, $campo)) {
        $dbman->add_field($enquete, $campo);
    }
    upgrade_plugin_savepoint(true, 2026111830, 'local', 'gestaoacademica');
}
