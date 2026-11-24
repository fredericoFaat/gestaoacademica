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
 * Unidade didática escolhe ocupações (`_unidade_curricular.ocupacaoids`, JSON); os
 * perfis por competências e as certificações passam a ser herdados delas e ficam
 * gravados nas colunas que já existiam, como derivados. Nada é descartado: as
 * unidades já gravadas mantêm os perfis e as certificações até serem salvas de
 * novo com as ocupações.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026111684) {
    $tabela = new xmldb_table('local_gestaoacademica_unidade_curricular');
    $campo = new xmldb_field('ocupacaoids', XMLDB_TYPE_TEXT, null, null, null, null, null, 'certificacaoids');
    if (!$dbman->field_exists($tabela, $campo)) {
        $dbman->add_field($tabela, $campo);
    }
    upgrade_plugin_savepoint(true, 2026111684, 'local', 'gestaoacademica');
}
