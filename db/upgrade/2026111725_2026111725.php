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
 * Modalidade de formulário do tipo Formulário ou Enquete: as colunas
 * `_informe_modalidade_texto.natureza` (padrão "formulario", o tipo das
 * modalidades existentes) e `perguntas` (JSON das páginas e perguntas da enquete).
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026111725) {
    $tabela = new xmldb_table('local_gestaoacademica_informe_modalidade_texto');
    $campo = new xmldb_field('natureza', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'formulario', 'colunas');
    if (!$dbman->field_exists($tabela, $campo)) {
        $dbman->add_field($tabela, $campo);
    }
    $campo = new xmldb_field('perguntas', XMLDB_TYPE_TEXT, null, null, null, null, null, 'natureza');
    if (!$dbman->field_exists($tabela, $campo)) {
        $dbman->add_field($tabela, $campo);
    }
    upgrade_plugin_savepoint(true, 2026111725, 'local', 'gestaoacademica');
}
