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
 * Ocupações por unidade didática no currículo: em ambiente que rodou a versão
 * provisória do passo 2026111690 (ocupações no próprio currículo), as colunas
 * `_curriculo.ocupacaoids`/`perfilids`/`certificacaoids` são copiadas para os
 * vínculos do currículo que ainda não têm ocupação, arquivadas (GA-07) e
 * descartadas. Onde as colunas não existem, só garante as do vínculo.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026111691) {
    $ids = static function ($json): array {
        $lista = json_decode((string) $json, true);
        return is_array($lista) ? array_values(array_unique(array_filter(array_map('intval', $lista),
            static fn(int $id): bool => $id > 0))) : [];
    };
    // Perfis e certificações herdados de uma lista de ocupações (união, sem repetição).
    $herdados = static function (array $lista) use ($DB, $ids): array {
        $perfis = [];
        $certificacoes = [];
        $ocupacoes = $lista ? $DB->get_records_list('local_gestaoacademica_ocupacao', 'id', $lista, '',
            'id, perfilids, certificacaoids') : [];
        foreach ($lista as $ocupacaoid) {
            if (!isset($ocupacoes[$ocupacaoid])) {
                continue;
            }
            foreach ($ids($ocupacoes[$ocupacaoid]->perfilids) as $id) {
                $perfis[$id] = $id;
            }
            foreach ($ids($ocupacoes[$ocupacaoid]->certificacaoids) as $id) {
                $certificacoes[$id] = $id;
            }
        }
        return [
            'ocupacaoids' => json_encode(array_values(array_filter($lista,
                static fn(int $id): bool => isset($ocupacoes[$id])))),
            'perfilids' => json_encode(array_values($perfis)),
            'certificacaoids' => json_encode(array_values($certificacoes)),
        ];
    };
    $vinculo = new xmldb_table('local_gestaoacademica_curriculo_vinculo');
    $anterior = 'prerequisitoids';
    foreach (['ocupacaoids', 'perfilids', 'certificacaoids'] as $coluna) {
        $campo = new xmldb_field($coluna, XMLDB_TYPE_TEXT, null, null, null, null, null, $anterior);
        if (!$dbman->field_exists($vinculo, $campo)) {
            $dbman->add_field($vinculo, $campo);
        }
        $anterior = $coluna;
    }

    $curriculo = new xmldb_table('local_gestaoacademica_curriculo');
    $colunas = array_values(array_filter(['ocupacaoids', 'perfilids', 'certificacaoids'],
        static fn(string $c): bool => $dbman->field_exists($curriculo, new xmldb_field($c))));
    if (in_array('ocupacaoids', $colunas, true)) {
        $atualizados = 0;
        foreach ($DB->get_records($curriculo->getName(), null, 'id ASC', 'id, ocupacaoids') as $registro) {
            $lista = $ids($registro->ocupacaoids);
            if (!$lista) {
                continue;
            }
            foreach ($DB->get_records($vinculo->getName(), ['curriculoid' => $registro->id], 'id ASC',
                    'id, ocupacaoids') as $linha) {
                if ($ids($linha->ocupacaoids)) {
                    continue;
                }
                $DB->update_record($vinculo->getName(), (object) (['id' => $linha->id] + $herdados($lista)));
                $atualizados++;
            }
        }
        mtrace('  Ocupações do currículo copiadas para ' . $atualizados . ' vínculo(s).');
    }
    if ($colunas) {
        $registros = array_values($DB->get_records($curriculo->getName(), null, 'id ASC',
            'id, title, ' . implode(', ', $colunas)));
        \local_gestaoacademica\local\arquivo_migracao::arquivar_antes_de_descartar(
            [[
                'passo' => '2026111691',
                'tabela' => $curriculo->getName(),
                'registros' => $registros,
                'meta' => ['motivo' => 'Ocupações passam a ser por unidade didática no currículo',
                    'colunas' => $colunas],
            ]],
            static function () use ($dbman, $curriculo, $colunas): void {
                foreach ($colunas as $coluna) {
                    $dbman->drop_field($curriculo, new xmldb_field($coluna));
                }
            }
        );
        mtrace('  Currículo: ' . count($registros) . ' registro(s) arquivado(s); colunas '
            . implode(', ', $colunas) . ' descartadas.');
    }
    upgrade_plugin_savepoint(true, 2026111691, 'local', 'gestaoacademica');
}
