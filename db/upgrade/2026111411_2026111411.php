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
 * Categoria de legenda e a relação obrigatória da legenda.
 *
 * Cria a tabela da categoria, acrescenta `categoriaid` à legenda, cria as
 * categorias de sistema (**Motivos de ausência** e **Fatos observados**) e
 * leva as legendas existentes para a categoria correspondente à marcação que
 * já tinham. Legenda usada só no informe/acompanhamento fica sem categoria (0)
 * até ser editada; ela continua funcionando nesses serviços.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026111411) {
    $tabelacategoria = new xmldb_table('local_gestaoacademica_legenda_categoria');

    if (!$dbman->table_exists($tabelacategoria)) {
        // `xmldb_table::addField()` recebe o objeto `xmldb_field` (a assinatura
        // curta com nome/tipo não existe neste Moodle); o mesmo vale para a
        // chave e o índice.
        $tabelacategoria->addField(new xmldb_field(
            'id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null
        ));
        $tabelacategoria->addField(new xmldb_field(
            'title', XMLDB_TYPE_CHAR, '80', null, XMLDB_NOTNULL, null, null
        ));
        $tabelacategoria->addField(new xmldb_field(
            'sigla', XMLDB_TYPE_CHAR, '8', null, XMLDB_NOTNULL, null, ''
        ));
        $tabelacategoria->addField(new xmldb_field(
            'description', XMLDB_TYPE_TEXT, null, null, null, null, null
        ));
        $tabelacategoria->addField(new xmldb_field(
            'tipo', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, ''
        ));
        $tabelacategoria->addField(new xmldb_field(
            'arquivado', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0'
        ));
        $tabelacategoria->addField(new xmldb_field(
            'timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0'
        ));
        $tabelacategoria->addField(new xmldb_field(
            'timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0'
        ));
        $tabelacategoria->addField(new xmldb_field(
            'usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0'
        ));
        $tabelacategoria->addKey(new xmldb_key('primary', XMLDB_KEY_PRIMARY, ['id']));
        $tabelacategoria->addIndex(new xmldb_index('title', XMLDB_INDEX_UNIQUE, ['title']));
        $dbman->create_table($tabelacategoria);
    }

    $tabelalegenda = new xmldb_table('local_gestaoacademica_legenda');
    $campo = new xmldb_field(
        'categoriaid',
        XMLDB_TYPE_INTEGER,
        '10',
        null,
        XMLDB_NOTNULL,
        null,
        '0',
        'title'
    );
    if (!$dbman->field_exists($tabelalegenda, $campo)) {
        $dbman->add_field($tabelalegenda, $campo);
    }

    \local_gestaoacademica\local\servicos\legendas::garantir_categorias_padrao();

    // Backfill: a marcação antiga escolhe a categoria; o serviço derivado passa a
    // ser exclusivo dela (a legenda não fica em duas categorias).
    $motivo = $DB->get_field(
        'local_gestaoacademica_legenda_categoria',
        'id',
        ['tipo' => \local_gestaoacademica\local\servicos\legendas::TIPO_MOTIVO_AUSENCIA]
    );
    $fato = $DB->get_field(
        'local_gestaoacademica_legenda_categoria',
        'id',
        ['tipo' => \local_gestaoacademica\local\servicos\legendas::TIPO_FATO_OBSERVADO]
    );
    if ($motivo) {
        $DB->execute(
            "UPDATE {local_gestaoacademica_legenda}
                SET categoriaid = :categoriaid, fatoobservado = 0
              WHERE categoriaid = 0 AND motivoausencia = 1",
            ['categoriaid' => (int) $motivo]
        );
    }
    if ($fato) {
        $DB->execute(
            "UPDATE {local_gestaoacademica_legenda}
                SET categoriaid = :categoriaid, motivoausencia = 0
              WHERE categoriaid = 0 AND fatoobservado = 1",
            ['categoriaid' => (int) $fato]
        );
    }

    upgrade_plugin_savepoint(true, 2026111411, 'local', 'gestaoacademica');
}
