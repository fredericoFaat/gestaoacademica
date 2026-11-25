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
 * Modalidade de enquete com metadados curriculares opcionais: cursos acadêmicos,
 * unidades didáticas, ementas e conteúdos curriculares, cada um em uma lista JSON
 * de ids. Só acrescenta colunas; nada é descartado.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026111687) {
    $tabela = new xmldb_table('local_gestaoacademica_enquete_modalidade');
    $anterior = 'perguntas';
    foreach (['cursoids', 'unidadeids', 'ementaids', 'conteudoids'] as $coluna) {
        $campo = new xmldb_field($coluna, XMLDB_TYPE_TEXT, null, null, null, null, null, $anterior);
        if (!$dbman->field_exists($tabela, $campo)) {
            $dbman->add_field($tabela, $campo);
        }
        $anterior = $coluna;
    }
    upgrade_plugin_savepoint(true, 2026111687, 'local', 'gestaoacademica');
}
