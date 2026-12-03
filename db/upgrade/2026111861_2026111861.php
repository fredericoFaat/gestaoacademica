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
 * O conteúdo curricular passa a se relacionar com contextos ocupacionais.
 *
 * A coluna nova `contextoids` (JSON) de `local_gestaoacademica_unidade_curricular_elemento`
 * é preenchida, para cada conteúdo, com os contextos ocupacionais que têm ao menos
 * uma das competências que o conteúdo relacionava (as competências passam a ser
 * herdadas desses contextos). Depois a coluna `competenciaids` é arquivada em
 * moodledata/migracao (GA-07) e descartada.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026111861) {
    $tabela = new xmldb_table('local_gestaoacademica_unidade_curricular_elemento');
    $campo = new xmldb_field('contextoids', XMLDB_TYPE_TEXT, null, null, null, null, null, 'ementaids');
    if (!$dbman->field_exists($tabela, $campo)) {
        $dbman->add_field($tabela, $campo);
    }
    $antigo = new xmldb_field('competenciaids');
    if ($dbman->field_exists($tabela, $antigo)) {
        // Contextos de cada competência (o contexto guarda as competências em JSON).
        $contextosporcompetencia = [];
        foreach ($DB->get_records('local_gestaoacademica_contexto_emprego', null, 'id ASC',
                'id, competenciaids') as $contexto) {
            foreach (json_decode((string) ($contexto->competenciaids ?? ''), true) ?: [] as $competenciaid) {
                $contextosporcompetencia[(int) $competenciaid][(int) $contexto->id] = (int) $contexto->id;
            }
        }
        $registros = array_values($DB->get_records($tabela->getName(), null, 'id ASC',
            'id, title, competenciaids'));
        $migrados = 0;
        \local_gestaoacademica\local\arquivo_migracao::arquivar_antes_de_descartar(
            [[
                'passo' => '2026111861',
                'tabela' => $tabela->getName(),
                'registros' => $registros,
                'meta' => ['motivo' => 'Conteúdo curricular passa a relacionar contextos ocupacionais',
                    'colunas' => ['competenciaids']],
            ]],
            static function () use ($DB, $dbman, $tabela, $antigo, $registros, $contextosporcompetencia,
                    &$migrados): void {
                foreach ($registros as $registro) {
                    $contextos = [];
                    foreach (json_decode((string) ($registro->competenciaids ?? ''), true) ?: [] as $competenciaid) {
                        $contextos += $contextosporcompetencia[(int) $competenciaid] ?? [];
                    }
                    ksort($contextos);
                    if ($contextos) {
                        $migrados++;
                    }
                    $DB->set_field($tabela->getName(), 'contextoids', json_encode(array_values($contextos)),
                        ['id' => $registro->id]);
                }
                $dbman->drop_field($tabela, $antigo);
            }
        );
        mtrace('  Conteúdo curricular: ' . count($registros) . ' registro(s) arquivado(s); ' . $migrados
            . ' com contexto ocupacional derivado das competências; coluna competenciaids descartada.');
    }
    upgrade_plugin_savepoint(true, 2026111861, 'local', 'gestaoacademica');
}
