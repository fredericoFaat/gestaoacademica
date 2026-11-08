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
 * Passo de upgrade do plugin gestaoacademica — versão 2026110635.
 *
 * Acrescenta "Início em" e "Término em" ao curso acadêmico. As duas colunas
 * nascem com 0 (sem data), porque os cursos já cadastrados não têm período
 * definido; o término é gravado no fim do dia e validado contra o início.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026110635) {
    $tabela = new \xmldb_table('local_gestaoacademica_curso');
    $campos = [
        new \xmldb_field('datainicio', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'tipoid'),
        new \xmldb_field('datafim', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'datainicio'),
    ];
    foreach ($campos as $campo) {
        if (!$dbman->field_exists($tabela, $campo)) {
            $dbman->add_field($tabela, $campo);
        }
    }
    upgrade_plugin_savepoint(true, 2026110635, 'local', 'gestaoacademica');
}
