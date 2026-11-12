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
 * Avaliações dentro das unidades didáticas do currículo.
 *
 * A avaliação deixa de ser um cadastro independente: cada linha pertence a um
 * vínculo do currículo (`vinculoid`) e vive na unidade didática daquele vínculo.
 * As avaliações antigas ficam com 0 e continuam disponíveis no Livro de notas.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026110805) {
    $tabelaavaliacao = new xmldb_table('local_gestaoacademica_curriculo_avaliacao');
    $campovinculo = new xmldb_field(
        'vinculoid',
        XMLDB_TYPE_INTEGER,
        '10',
        null,
        XMLDB_NOTNULL,
        null,
        '0',
        'quizids'
    );
    if (!$dbman->field_exists($tabelaavaliacao, $campovinculo)) {
        $dbman->add_field($tabelaavaliacao, $campovinculo);
    }
    $indicevinculo = new xmldb_index('vinculoid', XMLDB_INDEX_NOTUNIQUE, ['vinculoid']);
    if (!$dbman->index_exists($tabelaavaliacao, $indicevinculo)) {
        $dbman->add_index($tabelaavaliacao, $indicevinculo);
    }

    upgrade_plugin_savepoint(true, 2026110805, 'local', 'gestaoacademica');
}
