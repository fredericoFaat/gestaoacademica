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
 * Ordem do currículo: a unidade didática ganha posição no currículo
 * (`_curriculo_vinculo.sortorder`) e a ordem das ementas dela e dos conteúdos de
 * cada ementa, neste currículo (`_curriculo_vinculo.ordemementas`, JSON
 * `[{ementaid, conteudoids}]`). A ordem é do vínculo, não da ementa: a ligação
 * ementa → unidade é global e a mesma unidade pode estar em outro currículo com
 * outra ordem. Os vínculos já gravados ficam na ordem em que eram listados
 * (`id`); sem `ordemementas`, ementas e conteúdos seguem a ordem por título.
 * Nada é descartado.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026111681) {
    $tabela = new xmldb_table('local_gestaoacademica_curriculo_vinculo');
    $campo = new xmldb_field('sortorder', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'prerequisitoids');
    if (!$dbman->field_exists($tabela, $campo)) {
        $dbman->add_field($tabela, $campo);
        // Posição inicial = a ordem em que os vínculos eram listados (id), por currículo.
        $posicoes = [];
        foreach ($DB->get_records('local_gestaoacademica_curriculo_vinculo', null, 'curriculoid ASC, id ASC',
                'id, curriculoid') as $vinculo) {
            $curriculoid = (int) $vinculo->curriculoid;
            $posicoes[$curriculoid] = ($posicoes[$curriculoid] ?? -1) + 1;
            $DB->set_field('local_gestaoacademica_curriculo_vinculo', 'sortorder', $posicoes[$curriculoid],
                ['id' => $vinculo->id]);
        }
    }
    $campo = new xmldb_field('ordemementas', XMLDB_TYPE_TEXT, null, null, null, null, null, 'sortorder');
    if (!$dbman->field_exists($tabela, $campo)) {
        $dbman->add_field($tabela, $campo);
    }
    upgrade_plugin_savepoint(true, 2026111681, 'local', 'gestaoacademica');
}
