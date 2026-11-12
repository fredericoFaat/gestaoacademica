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
 * Avaliação com ementas: a nota passa a ser por unidade didática e por ementa.
 *
 * A avaliação do currículo ganha as ementas escolhidas (multiseleção, JSON) e a
 * nota ganha `ementaid` na chave única. As notas já lançadas ficam com
 * `ementaid = 0` (sem recorte de ementa), como foram gravadas.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026110802) {
    $tabelaavaliacao = new xmldb_table('local_gestaoacademica_curriculo_avaliacao');
    $campoementaids = new xmldb_field(
        'ementaids',
        XMLDB_TYPE_TEXT,
        null,
        null,
        null,
        null,
        null,
        'unidadecurricularids'
    );
    if (!$dbman->field_exists($tabelaavaliacao, $campoementaids)) {
        $dbman->add_field($tabelaavaliacao, $campoementaids);
    }

    $tabelanota = new xmldb_table('local_gestaoacademica_avaliacao_nota');
    $campoementaid = new xmldb_field(
        'ementaid',
        XMLDB_TYPE_INTEGER,
        '10',
        null,
        XMLDB_NOTNULL,
        null,
        '0',
        'unidadecurricularid'
    );
    if (!$dbman->field_exists($tabelanota, $campoementaid)) {
        $dbman->add_field($tabelanota, $campoementaid);
    }

    // O índice antigo não conhecia a ementa: duas notas da mesma unidade e
    // avaliação em ementas diferentes colidiriam. Dropar antes de recriar evita
    // o ddldependencyerror (§21).
    $indiceantigo = new xmldb_index(
        'unidade_avaliacao_usuario',
        XMLDB_INDEX_UNIQUE,
        ['unidadecurricularid', 'avaliacaoid', 'userid']
    );
    if ($dbman->index_exists($tabelanota, $indiceantigo)) {
        $dbman->drop_index($tabelanota, $indiceantigo);
    }
    $indicenovo = new xmldb_index(
        'unidade_ementa_avaliacao_usuario',
        XMLDB_INDEX_UNIQUE,
        ['unidadecurricularid', 'ementaid', 'avaliacaoid', 'userid']
    );
    if (!$dbman->index_exists($tabelanota, $indicenovo)) {
        $dbman->add_index($tabelanota, $indicenovo);
    }

    upgrade_plugin_savepoint(true, 2026110802, 'local', 'gestaoacademica');
}
