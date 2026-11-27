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
 * Projeto didático em duas etapas: a ficha perde a Identificação (período de
 * realização) e o Planejamento, e ganha o Cronograma de atividades
 * (`projetoatividades`, JSON com as atividades, as etapas, os conteúdos
 * curriculares de cada etapa e o local). A caracterização fica em
 * `projetocampos`: a justificativa antiga passa a ser a relevância da atividade e
 * a contextualização mantém a chave. As colunas `projetoinicio`/`projetofim` são
 * arquivadas em moodledata/migracao (GA-07) e só então descartadas.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026111732) {
    $tabela = new xmldb_table('local_gestaoacademica_unidade_curricular');

    // Cronograma de atividades do projeto (lista em JSON).
    $campoatividades = new xmldb_field('projetoatividades', XMLDB_TYPE_TEXT, null, null, null, null, null, 'projetocampos');
    if (!$dbman->field_exists($tabela, $campoatividades)) {
        $dbman->add_field($tabela, $campoatividades);
    }

    // O texto da justificativa continua vivo como relevância da atividade: a
    // etapa nova não lê a chave antiga e o registro ficaria sem o que já foi
    // escrito. A contextualização mantém a chave e não precisa de cópia.
    $migrados = 0;
    if ($dbman->field_exists($tabela, new xmldb_field('projetocampos'))) {
        $registros = $DB->get_records_select(
            $tabela->getName(),
            $DB->sql_isnotempty($tabela->getName(), 'projetocampos', true, true),
            null,
            'id ASC',
            'id, projetocampos'
        );
        foreach ($registros as $registro) {
            $campos = json_decode((string) $registro->projetocampos, true);
            if (!is_array($campos) || !array_key_exists('justificativa', $campos)) {
                continue;
            }
            if (trim((string) ($campos['relevancia'] ?? '')) === '') {
                $campos['relevancia'] = (string) $campos['justificativa'];
            }
            unset($campos['justificativa']);
            $DB->update_record($tabela->getName(), (object) [
                'id' => $registro->id,
                'projetocampos' => json_encode($campos, JSON_UNESCAPED_UNICODE),
            ]);
            $migrados++;
        }
    }
    mtrace('  Projeto didático: ' . $migrados . ' ficha(s) com a justificativa levada para a relevância.');

    $colunas = array_values(array_filter(
        ['projetoinicio', 'projetofim'],
        static fn(string $coluna): bool => $dbman->field_exists($tabela, new xmldb_field($coluna))
    ));
    if ($colunas) {
        $registros = array_values($DB->get_records(
            $tabela->getName(),
            null,
            'id ASC',
            'id, title, ' . implode(', ', $colunas)
        ));
        \local_gestaoacademica\local\arquivo_migracao::arquivar_antes_de_descartar(
            [[
                'passo' => '2026111732',
                'tabela' => $tabela->getName(),
                'registros' => $registros,
                'meta' => [
                    'motivo' => 'A ficha do projeto didático perdeu a Identificação (período de realização)',
                    'colunas' => $colunas,
                ],
            ]],
            static function () use ($dbman, $tabela, $colunas): void {
                // O término tem o início como campo anterior: sai primeiro.
                foreach (array_reverse($colunas) as $coluna) {
                    $dbman->drop_field($tabela, new xmldb_field($coluna));
                }
            }
        );
        mtrace('  Projeto didático: ' . count($registros) . ' registro(s) arquivado(s); colunas '
            . implode(', ', $colunas) . ' descartadas.');
    }

    upgrade_plugin_savepoint(true, 2026111732, 'local', 'gestaoacademica');
}
