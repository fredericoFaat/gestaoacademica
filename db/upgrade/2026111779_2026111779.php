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
 * Avaliação por formulário do tipo Enquete: o cadastro de **características
 * sociais** (`local_gestaoacademica_caracteristica_social`) e o **peso do
 * instrumento** da modalidade de formulário (`pesoinstrumento`, padrão 1), que
 * pesa as notas dela na consolidação. Tabela e coluna novas, sem dado a migrar.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026111779) {
    $tabela = new xmldb_table('local_gestaoacademica_caracteristica_social');
    if (!$dbman->table_exists($tabela)) {
        $tabela->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $tabela->add_field('title', XMLDB_TYPE_CHAR, '80', null, XMLDB_NOTNULL, null, null);
        $tabela->add_field('sigla', XMLDB_TYPE_CHAR, '8', null, null, null, null);
        $tabela->add_field('description', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $tabela->add_field('arquivado', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
        foreach (['timecreated', 'timemodified', 'usermodified'] as $campo) {
            $tabela->add_field($campo, XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        }
        $tabela->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $tabela->add_index('title', XMLDB_INDEX_UNIQUE, ['title']);
        $tabela->add_index('usermodified', XMLDB_INDEX_NOTUNIQUE, ['usermodified']);
        $dbman->create_table($tabela);
    }
    $modalidade = new xmldb_table('local_gestaoacademica_informe_modalidade_texto');
    $campo = new xmldb_field('pesoinstrumento', XMLDB_TYPE_NUMBER, '10, 2', null, XMLDB_NOTNULL, null, '1', 'informemodalidadeid');
    if (!$dbman->field_exists($modalidade, $campo)) {
        $dbman->add_field($modalidade, $campo);
    }
    upgrade_plugin_savepoint(true, 2026111779, 'local', 'gestaoacademica');
}
