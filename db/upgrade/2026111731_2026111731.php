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
 * Ficha do projeto didático na unidade didática: o período de realização
 * (`projetoinicio`/`projetofim`) e os textos da ficha
 * (`projetocampos`, JSON com justificativa, contextualização, objetivos,
 * metodologia, desenvolvimento, recursos, cronograma, avaliação e referências).
 * A ficha só é gravada com a categoria "Projeto didático"; as unidades das
 * demais categorias ficam com o período zerado e a ficha vazia.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026111731) {
    $tabela = new xmldb_table('local_gestaoacademica_unidade_curricular');

    // XMLDB_NOTNULL vai na quinta posição (a quarta é `unsigned`): na ordem
    // errada a coluna nasce anulável e sem default (§21).
    $campos = [
        new xmldb_field('projetoinicio', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'cor'),
        new xmldb_field('projetofim', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'projetoinicio'),
        new xmldb_field('projetocampos', XMLDB_TYPE_TEXT, null, null, null, null, null, 'projetofim'),
    ];
    foreach ($campos as $campo) {
        if (!$dbman->field_exists($tabela, $campo)) {
            $dbman->add_field($tabela, $campo);
        }
    }

    upgrade_plugin_savepoint(true, 2026111731, 'local', 'gestaoacademica');
}
