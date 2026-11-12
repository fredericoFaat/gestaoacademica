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
 * Regra da nota da unidade didática no projeto pedagógico.
 *
 * O projeto passa a escolher as modalidades de avaliação e os pesos que geram
 * a nota da unidade didática pela média ponderada das avaliações daquela
 * modalidade. A coluna guarda a lista em JSON, como as demais relações; os
 * projetos anteriores ficam sem regra (nota da unidade lançada à mão).
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026110906) {
    $tabela = new xmldb_table('local_gestaoacademica_projeto_pedagogico');

    $campo = new xmldb_field(
        'regranota',
        XMLDB_TYPE_TEXT,
        null,
        null,
        null,
        null,
        null,
        'frequencia'
    );
    if (!$dbman->field_exists($tabela, $campo)) {
        $dbman->add_field($tabela, $campo);
    }

    upgrade_plugin_savepoint(true, 2026110906, 'local', 'gestaoacademica');
}
