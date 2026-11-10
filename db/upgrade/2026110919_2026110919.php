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
 * Evento da programação vinculado ao curso acadêmico do plugin.
 *
 * O modal do evento deixa de escolher o curso do Moodle e passa a escolher o
 * curso acadêmico cadastrado no plugin, de onde o projeto pedagógico é
 * herdado pelo vínculo do curso. A coluna nova nasce em 0 e o `courseid`
 * anterior é preservado, sem uso na tela, nos eventos antigos.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026110919) {
    $tabela = new xmldb_table('local_gestaoacademica_programacao_evento');
    $campo = new xmldb_field('cursoid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'courseid');
    if (!$dbman->field_exists($tabela, $campo)) {
        $dbman->add_field($tabela, $campo);
        mtrace('Programação: coluna cursoid (curso acadêmico do plugin) criada nos eventos.');
    }

    upgrade_plugin_savepoint(true, 2026110919, 'local', 'gestaoacademica');
}
