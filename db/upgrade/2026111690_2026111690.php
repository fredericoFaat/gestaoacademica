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
 * Ocupações (com os perfis por competências e as certificações herdados delas)
 * saem da unidade didática e passam para a unidade **no currículo** (o vínculo).
 *
 * 1. `_curriculo_vinculo` ganha `ocupacaoids`, `perfilids` e `certificacaoids`.
 * 2. Cada vínculo recebe as ocupações da sua unidade didática, e os herdados são
 *    recalculados a partir das ocupações.
 * 3. As três colunas da unidade são arquivadas (GA-07) e descartadas.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026111690) {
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

    $unidade = new xmldb_table('local_gestaoacademica_unidade_curricular');
    if ($dbman->field_exists($unidade, new xmldb_field('ocupacaoids'))) {
        $daunidade = [];
        foreach ($DB->get_records($unidade->getName(), null, '', 'id, ocupacaoids') as $registro) {
            $daunidade[(int) $registro->id] = $ids($registro->ocupacaoids);
        }
        $atualizados = 0;
        foreach ($DB->get_records($vinculo->getName(), null, 'id ASC', 'id, unidadecurricularid') as $registro) {
            $lista = $daunidade[(int) $registro->unidadecurricularid] ?? [];
            if (!$lista) {
                continue;
            }
            $DB->update_record($vinculo->getName(), (object) (['id' => $registro->id] + $herdados($lista)));
            $atualizados++;
        }
        mtrace('  Ocupações no currículo: ' . $atualizados . ' vínculo(s) preenchido(s) com as ocupações da unidade.');
    }

    $colunas = array_values(array_filter(['ocupacaoids', 'perfilids', 'certificacaoids'],
        static fn(string $c): bool => $dbman->field_exists($unidade, new xmldb_field($c))));
    if ($colunas) {
        $registros = array_values($DB->get_records($unidade->getName(), null, 'id ASC',
            'id, title, ' . implode(', ', $colunas)));
        \local_gestaoacademica\local\arquivo_migracao::arquivar_antes_de_descartar(
            [[
                'passo' => '2026111690',
                'tabela' => $unidade->getName(),
                'registros' => $registros,
                'meta' => ['motivo' => 'Ocupações e herdados movidos da unidade didática para o vínculo do currículo',
                    'colunas' => $colunas],
            ]],
            static function () use ($dbman, $unidade, $colunas): void {
                foreach ($colunas as $coluna) {
                    $dbman->drop_field($unidade, new xmldb_field($coluna));
                }
            }
        );
        mtrace('  Unidade didática: ' . count($registros) . ' registro(s) arquivado(s); colunas '
            . implode(', ', $colunas) . ' descartadas.');
    }
    upgrade_plugin_savepoint(true, 2026111690, 'local', 'gestaoacademica');
}
