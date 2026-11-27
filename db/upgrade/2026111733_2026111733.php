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
 * As etapas do cronograma do projeto didático deixam de relacionar conteúdos
 * curriculares: `_unidade_curricular.projetoatividades` passa a guardar só o
 * título e o local de cada etapa. O cronograma antigo é arquivado em
 * moodledata/migracao (GA-07) antes de os `conteudoids` saírem do JSON.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026111733) {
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
            $atividades = json_decode((string) $registro->projetoatividades, true);
            if (!is_array($atividades)) {
                continue;
            }
            $mudou = false;
            foreach ($atividades as $indice => $atividade) {
                if (!is_array($atividade)) {
                    continue;
                }
                foreach ((array) ($atividade['etapas'] ?? []) as $indiceetapa => $etapa) {
                    if (is_array($etapa) && array_key_exists('conteudoids', $etapa)) {
                        unset($atividades[$indice]['etapas'][$indiceetapa]['conteudoids']);
                        $mudou = true;
                    }
                }
            }
            if (!$mudou) {
                continue;
            }
            $arquivaveis[] = $registro;
            $novos[(int) $registro->id] = json_encode($atividades, JSON_UNESCAPED_UNICODE);
        }

        if ($arquivaveis) {
            \local_gestaoacademica\local\arquivo_migracao::arquivar_antes_de_descartar(
                [[
                    'passo' => '2026111733',
                    'tabela' => $tabela->getName(),
                    'registros' => $arquivaveis,
                    'meta' => [
                        'motivo' => 'As etapas do cronograma do projeto didático deixaram de relacionar conteúdos curriculares',
                        'campo' => 'projetoatividades',
                        'removido' => 'conteudoids',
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
                . ' cronograma(s) arquivado(s); conteúdos curriculares das etapas removidos.');
        } else {
            mtrace('  Projeto didático: nenhum cronograma com conteúdos curriculares nas etapas.');
        }
    }

    upgrade_plugin_savepoint(true, 2026111733, 'local', 'gestaoacademica');
}
