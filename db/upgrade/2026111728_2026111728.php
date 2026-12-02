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
 * Cronograma de aprendizagem editável: a tabela `local_gestaoacademica_plano_evento`
 * guarda, por curso acadêmico e unidade didática, cada tópico do curso do Moodle
 * com os eventos da programação e, por evento, as metodologias didáticas, as
 * ementas e os conteúdos curriculares. O docente edita o plano das unidades da
 * sua designação: a chave `plano` entra na linha já gravada do docente na matriz
 * de Autorizações (como o padrão novo).
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026111728) {
    $tabela = new xmldb_table('local_gestaoacademica_plano_evento');
    if (!$dbman->table_exists($tabela)) {
        $tabela->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        foreach (['cursoid', 'unidadeid', 'courseid', 'sectionid', 'eventoid'] as $campo) {
            $tabela->add_field($campo, XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        }
        foreach (['metodologiaids', 'ementaids', 'conteudoids'] as $campo) {
            $tabela->add_field($campo, XMLDB_TYPE_TEXT, null, null, null, null, null);
        }
        foreach (['timecreated', 'timemodified', 'usermodified'] as $campo) {
            $tabela->add_field($campo, XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        }
        $tabela->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $tabela->add_index('curso_unidade_topico_evento', XMLDB_INDEX_UNIQUE, ['cursoid', 'unidadeid', 'sectionid', 'eventoid']);
        $tabela->add_index('sectionid', XMLDB_INDEX_NOTUNIQUE, ['sectionid']);
        $tabela->add_index('eventoid', XMLDB_INDEX_NOTUNIQUE, ['eventoid']);
        $dbman->create_table($tabela);
    }

    // O docente passa a editar o plano das unidades da designação: a linha gravada
    // dele na matriz recebe a chave, como o padrão do perfil.
    $autorizacao = 'local_gestaoacademica_autorizacao';
    if ($dbman->table_exists(new xmldb_table($autorizacao))) {
        $registro = $DB->get_record($autorizacao, ['perfil' => 'docente'], 'id, botoes');
        if ($registro) {
            $botoes = json_decode((string) $registro->botoes, true);
            if (is_array($botoes) && !in_array('plano', $botoes, true)) {
                $botoes[] = 'plano';
                $DB->set_field($autorizacao, 'botoes', json_encode(array_values($botoes)), ['id' => $registro->id]);
            }
        }
    }

    upgrade_plugin_savepoint(true, 2026111728, 'local', 'gestaoacademica');
}
