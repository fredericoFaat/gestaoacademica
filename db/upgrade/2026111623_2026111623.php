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
 * Selo "Nova informação" do formulário na Caixa: `_enquete.alteradoem` guarda a
 * última alteração feita no modal Verificar (campos do acompanhante ou
 * check-list) e `_informe_reenvio_visto.vistoem` quando cada usuário viu o
 * formulário. Os registros existentes nascem com 0 (sem selo).
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026111623) {
    $tabela = new xmldb_table('local_gestaoacademica_enquete');
    $campo = new xmldb_field('alteradoem', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'acompanhanteid');
    if (!$dbman->field_exists($tabela, $campo)) {
        $dbman->add_field($tabela, $campo);
    }
    $tabela = new xmldb_table('local_gestaoacademica_informe_reenvio_visto');
    $campo = new xmldb_field('vistoem', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'ultimoreenvioid');
    if (!$dbman->field_exists($tabela, $campo)) {
        $dbman->add_field($tabela, $campo);
    }
    upgrade_plugin_savepoint(true, 2026111623, 'local', 'gestaoacademica');
}
