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
 * Informe "Fora do fluxo": colunas novas em `_enquete`, sem dado a migrar.
 *
 * `semfluxo` marca o informe encaminhado sem análise nem arquivamento e
 * `acompanhanteid` guarda quem o acompanha (e o recebe na caixa de saída). Os
 * registros existentes nascem com 0 nas duas colunas e seguem o fluxo normal.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026111310) {
    $tabela = new xmldb_table('local_gestaoacademica_enquete');
    $campo = new xmldb_field('semfluxo', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'arquivadapor');
    if (!$dbman->field_exists($tabela, $campo)) {
        $dbman->add_field($tabela, $campo);
    }
    $campo = new xmldb_field('acompanhanteid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'semfluxo');
    if (!$dbman->field_exists($tabela, $campo)) {
        $dbman->add_field($tabela, $campo);
    }
    $indice = new xmldb_index('acompanhanteid', XMLDB_INDEX_NOTUNIQUE, ['acompanhanteid']);
    if (!$dbman->index_exists($tabela, $indice)) {
        $dbman->add_index($tabela, $indice);
    }

    upgrade_plugin_savepoint(true, 2026111310, 'local', 'gestaoacademica');
}
