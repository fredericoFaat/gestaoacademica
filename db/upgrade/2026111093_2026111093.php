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
 * Retificação da presença do discente na lista de presença.
 *
 * `retificada` (0/1) marca a inversão feita no Relatório por discente e
 * `presencaoriginal` guarda a marcação de origem (P/A). A coluna `presenca`
 * passa a ter a marcação **efetiva**, então toda contagem do plugin a segue;
 * desmarcar a opção devolve o valor original. Padrão 0 e vazio: nenhum dado a
 * migrar.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026111093) {
    $tabelaretificacao = new xmldb_table('local_gestaoacademica_lista_presenca_aluno');
    // Ordem dos argumentos (§16): nome, tipo, precisão, unsigned, notnull,
    // sequence, default, previous.
    $camporetificada = new xmldb_field('retificada', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0',
        'fatolegendaids');
    if (!$dbman->field_exists($tabelaretificacao, $camporetificada)) {
        $dbman->add_field($tabelaretificacao, $camporetificada);
    }
    $campooriginal = new xmldb_field('presencaoriginal', XMLDB_TYPE_CHAR, '1', null, null, null, null,
        'retificada');
    if (!$dbman->field_exists($tabelaretificacao, $campooriginal)) {
        $dbman->add_field($tabelaretificacao, $campooriginal);
    }

    upgrade_plugin_savepoint(true, 2026111093, 'local', 'gestaoacademica');
}
