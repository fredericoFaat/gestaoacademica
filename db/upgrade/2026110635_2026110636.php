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
 * Passo de upgrade do plugin gestaoacademica — versão 2026110636.
 *
 * A relação dos capítulos da gestão de conteúdo deixa de apontar só para o
 * conteúdo curricular e passa a aceitar unidade didática, ementa e avaliação.
 * A coluna `conteudoid` é preservada para compatibilidade e as linhas antigas
 * são migradas para `tiporelacao = 'conteudo'` + `relacaoid = conteudoid`.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026110636) {
    $table = new \xmldb_table('local_gestaoacademica_livro_capitulo_conteudo');
    if ($dbman->table_exists($table)) {
        $field = new \xmldb_field(
            'tiporelacao',
            XMLDB_TYPE_CHAR,
            '20',
            null,
            XMLDB_NOTNULL,
            null,
            'conteudo',
            'capituloid'
        );
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        $field = new \xmldb_field(
            'relacaoid',
            XMLDB_TYPE_INTEGER,
            '10',
            null,
            XMLDB_NOTNULL,
            null,
            '0',
            'tiporelacao'
        );
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // As linhas antigas eram todas de conteúdo curricular.
        $DB->execute(
            "UPDATE {local_gestaoacademica_livro_capitulo_conteudo}
                    SET relacaoid = conteudoid
                  WHERE relacaoid = 0"
        );

        // A chave única antiga não serve para os novos tipos: o mesmo capítulo
        // pode ter uma unidade, uma ementa e uma avaliação com o mesmo id.
        $index = new \xmldb_index('capitulo_conteudo', XMLDB_INDEX_UNIQUE, ['capituloid', 'conteudoid']);
        if ($dbman->index_exists($table, $index)) {
            $dbman->drop_index($table, $index);
        }

        $index = new \xmldb_index(
            'capitulo_relacao',
            XMLDB_INDEX_UNIQUE,
            ['capituloid', 'tiporelacao', 'relacaoid']
        );
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        $index = new \xmldb_index('relacaoid', XMLDB_INDEX_NOTUNIQUE, ['relacaoid']);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }
    }

    upgrade_plugin_savepoint(true, 2026110636, 'local', 'gestaoacademica');
}
