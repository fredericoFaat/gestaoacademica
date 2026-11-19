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
 * Diário de rotina pela matriz agenda × evento: o diário guarda os dias
 * marcados na matriz (`_rotina.dias`) e cada registro passa a ter várias
 * legendas (`_rotina_registro.legendaids` + o snapshot `legendas`). As colunas
 * antigas (`legendaid`, `legendatitle`, `legendasigla` e `data`) continuam com a
 * primeira legenda e o primeiro dia. Os registros existentes recebem a legenda
 * única como lista e o diário, os dias dos seus registros (nada é descartado).
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026111624) {
    $tabela = new xmldb_table('local_gestaoacademica_rotina');
    $campo = new xmldb_field('dias', XMLDB_TYPE_TEXT, null, null, null, null, null, 'cursoid');
    if (!$dbman->field_exists($tabela, $campo)) {
        $dbman->add_field($tabela, $campo);
    }
    $tabela = new xmldb_table('local_gestaoacademica_rotina_registro');
    $campo = new xmldb_field('legendaids', XMLDB_TYPE_TEXT, null, null, null, null, null, 'legendasigla');
    if (!$dbman->field_exists($tabela, $campo)) {
        $dbman->add_field($tabela, $campo);
    }
    $campo = new xmldb_field('legendas', XMLDB_TYPE_TEXT, null, null, null, null, null, 'legendaids');
    if (!$dbman->field_exists($tabela, $campo)) {
        $dbman->add_field($tabela, $campo);
    }

    // Backfill: a legenda única vira lista e o diário recebe os dias dos registros.
    $dias = [];
    $registros = $DB->get_recordset('local_gestaoacademica_rotina_registro', null, 'id ASC',
        'id, rotinaid, data, legendaid, legendatitle, legendasigla, legendaids');
    foreach ($registros as $registro) {
        if ((int) $registro->data > 0) {
            $dias[(int) $registro->rotinaid][date('Y-m-d', (int) $registro->data)] = true;
        }
        if ($registro->legendaids !== null && $registro->legendaids !== '') {
            continue;
        }
        $id = (int) $registro->legendaid;
        $DB->update_record('local_gestaoacademica_rotina_registro', (object) [
            'id' => (int) $registro->id,
            'legendaids' => json_encode($id > 0 ? [$id] : []),
            'legendas' => json_encode($id > 0
                ? [['id' => $id, 'title' => (string) $registro->legendatitle, 'sigla' => (string) $registro->legendasigla]]
                : [], JSON_UNESCAPED_UNICODE),
        ]);
    }
    $registros->close();
    foreach ($dias as $rotinaid => $mapa) {
        $lista = array_keys($mapa);
        sort($lista);
        $DB->set_field_select('local_gestaoacademica_rotina', 'dias', json_encode($lista),
            'id = :id AND (dias IS NULL OR dias = :vazio)', ['id' => $rotinaid, 'vazio' => '']);
    }
    upgrade_plugin_savepoint(true, 2026111624, 'local', 'gestaoacademica');
}
