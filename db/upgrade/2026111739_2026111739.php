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
 * Diário de instrução: cada discente ganha a própria seleção de metodologias
 * didáticas, ementas e conteúdos curriculares (`_diario_aluno.metodologiaids`,
 * `ementaids` e `conteudoids`, JSON), iniciada com o cronograma de aprendizagem do
 * evento. Os diários já gravados recebem a seleção do próprio diário em cada
 * discente, para a leitura por discente não sair vazia.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026111739) {
    $tabela = new xmldb_table('local_gestaoacademica_diario_aluno');
    $anterior = 'fatolegendaids';
    foreach (['metodologiaids', 'ementaids', 'conteudoids'] as $campo) {
        $campoxml = new xmldb_field($campo, XMLDB_TYPE_TEXT, null, null, null, null, null, $anterior);
        if (!$dbman->field_exists($tabela, $campoxml)) {
            $dbman->add_field($tabela, $campoxml);
        }
        $anterior = $campo;
    }

    // Backfill: a seleção do diário vale para cada discente dele.
    $diarios = $DB->get_recordset('local_gestaoacademica_diario', null, 'id ASC',
        'id, metodologiaids, ementaids, conteudoids');
    foreach ($diarios as $diario) {
        $DB->set_field_select('local_gestaoacademica_diario_aluno', 'metodologiaids',
            (string) ($diario->metodologiaids ?: '[]'), 'diarioid = :d AND metodologiaids IS NULL', ['d' => $diario->id]);
        $DB->set_field_select('local_gestaoacademica_diario_aluno', 'ementaids',
            (string) ($diario->ementaids ?: '[]'), 'diarioid = :d AND ementaids IS NULL', ['d' => $diario->id]);
        $DB->set_field_select('local_gestaoacademica_diario_aluno', 'conteudoids',
            (string) ($diario->conteudoids ?: '[]'), 'diarioid = :d AND conteudoids IS NULL', ['d' => $diario->id]);
    }
    $diarios->close();

    upgrade_plugin_savepoint(true, 2026111739, 'local', 'gestaoacademica');
}
