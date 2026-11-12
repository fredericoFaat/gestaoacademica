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
 * Reprogramação na lista de presença.
 *
 * A lista passa a registrar que a presença foi lançada para outra unidade
 * didática do currículo do projeto pedagógico herdado (`reprogramacao`) e qual
 * foi a unidade escolhida (`unidadereprogramadaid`). As colunas nascem zeradas:
 * as listas existentes não tiveram reprogramação, então não há dado a migrar.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026111019) {
    $tabelalista = new xmldb_table('local_gestaoacademica_lista_presenca');

    // Ordem dos argumentos (§16): nome, tipo, precisão, unsigned, notnull,
    // sequence, default, previous.
    $camporeprogramacao = new xmldb_field(
        'reprogramacao',
        XMLDB_TYPE_INTEGER,
        '1',
        null,
        XMLDB_NOTNULL,
        null,
        '0',
        'acessoirregular'
    );
    if (!$dbman->field_exists($tabelalista, $camporeprogramacao)) {
        $dbman->add_field($tabelalista, $camporeprogramacao);
    }
    $campounidade = new xmldb_field(
        'unidadereprogramadaid',
        XMLDB_TYPE_INTEGER,
        '10',
        null,
        XMLDB_NOTNULL,
        null,
        '0',
        'reprogramacao'
    );
    if (!$dbman->field_exists($tabelalista, $campounidade)) {
        $dbman->add_field($tabelalista, $campounidade);
    }

    upgrade_plugin_savepoint(true, 2026111019, 'local', 'gestaoacademica');
}
