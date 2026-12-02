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
 * Metadados curriculares saíram da modalidade de formulário do tipo Enquete.
 *
 * O cadastro não escolhe mais cursos, unidades didáticas, ementas e conteúdos
 * curriculares: as opções do "Relacionar com" das perguntas passam a ser as do
 * cadastro inteiro. As colunas `cursoids`, `unidadeids`, `ementaids` e
 * `conteudoids` de `local_gestaoacademica_informe_modalidade_texto` são
 * arquivadas em moodledata/migracao (GA-07) e descartadas; as listas gravadas
 * nas perguntas (`curriculares`) continuam no JSON de cada pergunta.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026111803) {
    $tabela = new xmldb_table('local_gestaoacademica_informe_modalidade_texto');
    $colunas = array_values(array_filter(
        ['cursoids', 'unidadeids', 'ementaids', 'conteudoids'],
        static fn(string $coluna): bool => $dbman->field_exists($tabela, new xmldb_field($coluna))
    ));
    if ($colunas) {
        $registros = array_values($DB->get_records($tabela->getName(), null, 'id ASC',
            'id, title, ' . implode(', ', $colunas)));
        \local_gestaoacademica\local\arquivo_migracao::arquivar_antes_de_descartar(
            [[
                'passo' => '2026111803',
                'tabela' => $tabela->getName(),
                'registros' => $registros,
                'meta' => ['motivo' => 'Metadados curriculares removidos da modalidade de formulário',
                    'colunas' => $colunas],
            ]],
            static function () use ($dbman, $tabela, $colunas): void {
                foreach ($colunas as $coluna) {
                    $dbman->drop_field($tabela, new xmldb_field($coluna));
                }
            }
        );
        mtrace('  Modalidade de formulário: ' . count($registros) . ' registro(s) arquivado(s); colunas '
            . implode(', ', $colunas) . ' descartadas.');
    }
    upgrade_plugin_savepoint(true, 2026111803, 'local', 'gestaoacademica');
}
