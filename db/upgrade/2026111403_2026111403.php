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
 * Modalidade de informe com colunas e campos rotulados.
 *
 * A modalidade passa a guardar as colunas da tela (título + campos) em `colunas`.
 * A coluna `areas` continua sendo gravada, agora derivada das colunas, porque as
 * telas e o CSV já existentes a consomem. As modalidades anteriores ficam com
 * `colunas` vazio e a lista plana vale como uma coluna única.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026111403) {
    $tabela = new xmldb_table('local_gestaoacademica_informe_modalidade_texto');
    // Ordem dos argumentos de xmldb_field: (nome, tipo, precisão, null, NOTNULL,
    // sequence, default, previous). A coluna nova é anulável, porque a modalidade
    // anterior a este passo não tem colunas.
    $campo = new xmldb_field(
        'colunas',
        XMLDB_TYPE_TEXT,
        null,
        null,
        null,
        null,
        null,
        'areas'
    );
    if (!$dbman->field_exists($tabela, $campo)) {
        $dbman->add_field($tabela, $campo);
    }

    upgrade_plugin_savepoint(true, 2026111403, 'local', 'gestaoacademica');
}
