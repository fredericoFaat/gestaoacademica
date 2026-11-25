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
 * Legenda com os usos de acompanhamento discente e acompanhamento docente.
 *
 * Os dois usos entram como colunas próprias da legenda, ao lado de motivo de
 * ausência e fato observado. A mudança é só aditiva: as legendas existentes
 * ficam com os usos novos desmarcados e continuam aparecendo onde já apareciam.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026111405) {
    $dbman = $DB->get_manager();
    $tabela = new xmldb_table('local_gestaoacademica_legenda');

    $campo = new xmldb_field('acompanhamentodiscente', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0',
        'fatoobservado');
    if (!$dbman->field_exists($tabela, $campo)) {
        $dbman->add_field($tabela, $campo);
    }

    $campo = new xmldb_field('acompanhamentodocente', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0',
        'acompanhamentodiscente');
    if (!$dbman->field_exists($tabela, $campo)) {
        $dbman->add_field($tabela, $campo);
    }

    upgrade_plugin_savepoint(true, 2026111405, 'local', 'gestaoacademica');
}
