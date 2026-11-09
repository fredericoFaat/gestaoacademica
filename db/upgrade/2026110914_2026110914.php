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
 * Campo curricular como cadastro próprio.
 *
 * O campo do vínculo deixa de ser uma lista fixa (profissional, militar ou
 * geral) e passa a ser um cadastro com Título e Descrição, escolhido no
 * dropdown do vínculo. O backfill cria um campo para cada valor legado em uso,
 * para os vínculos existentes continuarem com o valor que tinham.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026110914) {
    global $DB;

    $tabela = new xmldb_table('local_gestaoacademica_curriculo_campo');
    if (!$dbman->table_exists($tabela)) {
        $tabela->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $tabela->add_field('title', XMLDB_TYPE_CHAR, '80', null, XMLDB_NOTNULL, null, null);
        $tabela->add_field('description', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $tabela->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabela->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabela->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabela->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $tabela->add_index('title', XMLDB_INDEX_UNIQUE, ['title']);
        $dbman->create_table($tabela);
    }

    $vinculo = new xmldb_table('local_gestaoacademica_curriculo_vinculo');
    $campo = new xmldb_field('campoid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'campo');
    if (!$dbman->field_exists($vinculo, $campo)) {
        $dbman->add_field($vinculo, $campo);
    }

    // Cada valor legado em uso vira um campo curricular, preservando o rótulo.
    $legados = [
        'profissional' => 'Campo profissional',
        'militar' => 'Campo militar',
        'geral' => 'Campo geral',
    ];
    foreach ($legados as $chave => $rotulo) {
        $condicao = ['campo' => $chave, 'campoid' => 0];
        if (!$DB->record_exists('local_gestaoacademica_curriculo_vinculo', $condicao)) {
            continue;
        }
        $campoid = $DB->get_field('local_gestaoacademica_curriculo_campo', 'id', ['title' => $rotulo]);
        if (!$campoid) {
            // O código é o rótulo do campo, como nos demais cadastros sem Nome.
            $codigo = \local_gestaoacademica\local\servicos\comum::proximo_codigo(
                'local_gestaoacademica_curriculo_campo',
                \local_gestaoacademica\local\servicos\curriculos::PREFIXO_CAMPO
            );
            $campoid = $DB->insert_record('local_gestaoacademica_curriculo_campo', (object) [
                'title' => $rotulo,
                'description' => '',
                'timecreated' => time(),
                'timemodified' => time(),
                'usermodified' => 0,
            ]);
        }
        $DB->set_field('local_gestaoacademica_curriculo_vinculo', 'campoid', (int) $campoid, $condicao);
        mtrace("Campo curricular \"{$rotulo}\" criado e relacionado aos vínculos antigos.");
    }

    upgrade_plugin_savepoint(true, 2026110914, 'local', 'gestaoacademica');
}
