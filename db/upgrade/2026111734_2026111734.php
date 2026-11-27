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
 * O planejamento do projeto didático passa a ser uma lista de etapas e cada
 * etapa reúne as suas atividades: `_unidade_curricular.projetoatividades`
 * guarda `{titulo, recursos, atividades[{titulo, local}]}`. O cronograma antigo
 * (atividade → etapas) é arquivado em moodledata/migracao (GA-07) antes de o
 * campo ser reescrito no formato novo.
 *
 * Na conversão, cada atividade antiga vira uma etapa (mantendo o título e sem
 * recursos) e as etapas dela viram as atividades da nova etapa.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026111734) {
    $tabela = new xmldb_table('local_gestaoacademica_unidade_curricular');

    if ($dbman->field_exists($tabela, new xmldb_field('projetoatividades'))) {
        $registros = $DB->get_records_select(
            $tabela->getName(),
            $DB->sql_isnotempty($tabela->getName(), 'projetoatividades', true, true),
            null,
            'id ASC',
            'id, title, projetoatividades'
        );

        $arquivaveis = [];
        $novos = [];
        foreach ($registros as $registro) {
            $cronograma = json_decode((string) $registro->projetoatividades, true);
            if (!is_array($cronograma)) {
                continue;
            }
            $mudou = false;
            foreach ($cronograma as $indice => $atividade) {
                // Já no formato novo (etapa com atividades): nada a converter.
                if (!is_array($atividade) || !array_key_exists('etapas', $atividade)) {
                    continue;
                }
                $etapas = [];
                foreach ((array) $atividade['etapas'] as $etapa) {
                    if (!is_array($etapa)) {
                        continue;
                    }
                    $etapas[] = [
                        'titulo' => trim((string) ($etapa['titulo'] ?? '')),
                        'local' => trim((string) ($etapa['local'] ?? '')),
                    ];
                }
                $cronograma[$indice] = [
                    'titulo' => trim((string) ($atividade['titulo'] ?? '')),
                    'recursos' => '',
                    'atividades' => $etapas,
                ];
                $mudou = true;
            }
            if (!$mudou) {
                continue;
            }
            $arquivaveis[] = $registro;
            $novos[(int) $registro->id] = json_encode($cronograma, JSON_UNESCAPED_UNICODE);
        }

        if ($arquivaveis) {
            \local_gestaoacademica\local\arquivo_migracao::arquivar_antes_de_descartar(
                [[
                    'passo' => '2026111734',
                    'tabela' => $tabela->getName(),
                    'registros' => $arquivaveis,
                    'meta' => [
                        'motivo' => 'O planejamento do projeto didático passou a ser uma lista de etapas com atividades',
                        'campo' => 'projetoatividades',
                        'novoformato' => 'etapas[{titulo, recursos, atividades[{titulo, local}]}]',
                    ],
                ]],
                static function () use ($DB, $tabela, $novos): void {
                    foreach ($novos as $id => $json) {
                        $DB->update_record($tabela->getName(), (object) [
                            'id' => $id,
                            'projetoatividades' => $json,
                        ]);
                    }
                }
            );
            mtrace('  Projeto didático: ' . count($arquivaveis)
                . ' cronograma(s) arquivado(s) e convertido(s) em etapas com atividades.');
        } else {
            mtrace('  Projeto didático: nenhum cronograma no formato antigo.');
        }
    }

    upgrade_plugin_savepoint(true, 2026111734, 'local', 'gestaoacademica');
}
