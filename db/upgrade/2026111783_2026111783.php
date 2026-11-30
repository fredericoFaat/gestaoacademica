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
 * Formulário do tipo Enquete com avaliados: o envio escolhe uma turma e os
 * usuários avaliados (`_enquete.avaliadoturmaid`/`avaliadoids`), e cada resposta
 * guarda sobre quem ela é (`_resposta.avaliadoid`, 0 = sem avaliado). Colunas
 * novas com padrão: os registros existentes seguem como autoavaliação.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026111783) {
    $enquete = new xmldb_table('local_gestaoacademica_enquete');
    $campo = new xmldb_field('avaliadoturmaid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'alteradoem');
    if (!$dbman->field_exists($enquete, $campo)) {
        $dbman->add_field($enquete, $campo);
    }
    $campo = new xmldb_field('avaliadoids', XMLDB_TYPE_TEXT, null, null, null, null, null, 'avaliadoturmaid');
    if (!$dbman->field_exists($enquete, $campo)) {
        $dbman->add_field($enquete, $campo);
    }

    $resposta = new xmldb_table('local_gestaoacademica_resposta');
    $campo = new xmldb_field('avaliadoid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'userid');
    if (!$dbman->field_exists($resposta, $campo)) {
        $dbman->add_field($resposta, $campo);
    }
    $indice = new xmldb_index('avaliadoid', XMLDB_INDEX_NOTUNIQUE, ['avaliadoid']);
    if (!$dbman->index_exists($resposta, $indice)) {
        $dbman->add_index($resposta, $indice);
    }
    upgrade_plugin_savepoint(true, 2026111783, 'local', 'gestaoacademica');
}
