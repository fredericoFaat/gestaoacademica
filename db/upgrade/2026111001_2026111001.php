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
 * Cor da unidade didática (matriz agenda × evento da programação).
 *
 * A coluna guarda a chave da paleta do tema (`azul`, `verde`…), nunca um hex:
 * o card da matriz aplica a variável `--gs-cor-*` de `styles/theme.css` (§6).
 * As unidades já cadastradas ficam com a coluna nula, que a tela lê como
 * "sem cor" — nenhum registro é reescrito.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026111001) {
    $tabela = new xmldb_table('local_gestaoacademica_unidade_curricular');

    $campo = new xmldb_field('cor', XMLDB_TYPE_CHAR, '20', null, null, null, null, 'sigla');
    if (!$dbman->field_exists($tabela, $campo)) {
        $dbman->add_field($tabela, $campo);
    }

    upgrade_plugin_savepoint(true, 2026111001, 'local', 'gestaoacademica');
}
