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
 * O Planejamento do projeto didático vira **Atividades**: sem etapas e sem
 * local. `_unidade_curricular.projetoatividades` passa a guardar só a lista
 * `[{titulo}]` e os recursos são um campo único da ficha
 * (`projetocampos.recursos`), que vale para todas as atividades.
 *
 * Na conversão, as atividades de todas as etapas entram na ordem (a etapa sem
 * atividade entra pelo próprio título) e os recursos das etapas são juntados
 * por "; " no campo único, sem repetir. O título das etapas e o local das
 * atividades saem: o formato antigo é arquivado em moodledata/migracao (GA-07)
 * antes da reescrita.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026111736) {
    $tabela = new xmldb_table('local_gestaoacademica_unidade_curricular');

    if (
        $dbman->field_exists($tabela, new xmldb_field('projetoatividades'))
            && $dbman->field_exists($tabela, new xmldb_field('projetocampos'))
    ) {
        $registros = $DB->get_records_select(
            $tabela->getName(),
            $DB->sql_isnotempty($tabela->getName(), 'projetoatividades', true, true),
            null,
            'id ASC',
            'id, title, projetocampos, projetoatividades'
        );

        $arquivaveis = [];
        $novos = [];
        foreach ($registros as $registro) {
            $etapas = json_decode((string) $registro->projetoatividades, true);
            if (!is_array($etapas)) {
                continue;
            }
            $antigo = false;
            $atividades = [];
            $recursos = [];
            foreach ($etapas as $etapa) {
                // Já no formato novo ({titulo} sem atividades aninhadas).
                if (!is_array($etapa) || (!array_key_exists('atividades', $etapa) && !array_key_exists('recursos', $etapa))) {
                    $titulo = is_array($etapa) ? trim((string) ($etapa['titulo'] ?? '')) : trim((string) $etapa);
                    if ($titulo !== '') {
                        $atividades[] = ['titulo' => $titulo];
                    }
                    continue;
                }
                $antigo = true;
                $daetapa = [];
                foreach ((array) ($etapa['atividades'] ?? []) as $atividade) {
                    $titulo = is_array($atividade) ? trim((string) ($atividade['titulo'] ?? '')) : '';
                    if ($titulo !== '') {
                        $daetapa[] = ['titulo' => $titulo];
                    }
                }
                $tituloetapa = trim((string) ($etapa['titulo'] ?? ''));
                if (!$daetapa && $tituloetapa !== '') {
                    $daetapa[] = ['titulo' => $tituloetapa];
                }
                array_push($atividades, ...$daetapa);
                $recurso = trim((string) ($etapa['recursos'] ?? ''));
                if ($recurso !== '' && !in_array($recurso, $recursos, true)) {
                    $recursos[] = $recurso;
                }
            }
            if (!$antigo) {
                continue;
            }
            $campos = json_decode((string) ($registro->projetocampos ?? ''), true);
            $campos = is_array($campos) ? $campos : [];
            $atual = trim((string) ($campos['recursos'] ?? ''));
            if ($atual === '' && $recursos) {
                $campos['recursos'] = implode('; ', $recursos);
            }
            $arquivaveis[] = $registro;
            $novos[(int) $registro->id] = [
                'projetoatividades' => json_encode($atividades, JSON_UNESCAPED_UNICODE),
                'projetocampos' => json_encode($campos, JSON_UNESCAPED_UNICODE),
            ];
        }

        if ($arquivaveis) {
            \local_gestaoacademica\local\arquivo_migracao::arquivar_antes_de_descartar(
                [[
                    'passo' => '2026111736',
                    'tabela' => $tabela->getName(),
                    'registros' => $arquivaveis,
                    'meta' => [
                        'motivo' => 'O Planejamento do projeto didático virou Atividades (sem etapas e sem local) '
                            . 'com um campo único de recursos',
                        'campo' => 'projetoatividades, projetocampos',
                        'novoformato' => 'atividades[{titulo}] e projetocampos.recursos',
                    ],
                ]],
                static function () use ($DB, $tabela, $novos): void {
                    foreach ($novos as $id => $valores) {
                        $DB->update_record($tabela->getName(), (object) (['id' => $id] + $valores));
                    }
                }
            );
            mtrace('  Projeto didático: ' . count($arquivaveis)
                . ' planejamento(s) em etapas arquivado(s) e convertido(s) em atividades com recursos únicos.');
        } else {
            mtrace('  Projeto didático: nenhum planejamento em etapas para converter.');
        }
    }

    upgrade_plugin_savepoint(true, 2026111736, 'local', 'gestaoacademica');
}
