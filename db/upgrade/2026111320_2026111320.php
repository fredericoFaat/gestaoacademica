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
 * Modalidade de fluxo "Fora do fluxo": coluna nova em `_fluxo_tipo`.
 *
 * A opção saiu do formulário do informe e passou a ser do cadastro da
 * modalidade de fluxo. As modalidades existentes nascem com 0 (fluxo normal);
 * os registros já encaminhados mantêm o `semfluxo`/`acompanhanteid` gravados
 * em `_enquete`, sem dado a migrar.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026111320) {
    $tabela = new xmldb_table('local_gestaoacademica_fluxo_tipo');
    $campo = new xmldb_field('forafluxo', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'modalidades');
    if (!$dbman->field_exists($tabela, $campo)) {
        $dbman->add_field($tabela, $campo);
    }

    upgrade_plugin_savepoint(true, 2026111320, 'local', 'gestaoacademica');
}
