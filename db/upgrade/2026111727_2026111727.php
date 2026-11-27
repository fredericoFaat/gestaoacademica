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
 * Serviço de enquete e modalidade de enquete removidos do plugin.
 *
 * Saem o atalho Enquete e o Modalidade de enquete da Gestão, o relatório de
 * enquetes, a Análise/Arquivo de enquete, as ações `enquete_*` (fica só
 * `enquete_detalhar`, o detalhe da modalidade de fluxo e do registro), as
 * entidades de CSV `modalidade`/`enquete` e as chaves `enquete`,
 * `enquetemodalidade` e `rel_enquete` da matriz de Autorizações. O núcleo do
 * fluxo continua (`_enquete`, `_resposta`, etapas e caixas): é dele que vive o
 * formulário, inclusive o do tipo Enquete.
 *
 * Antes do descarte (GA-07) são arquivados em
 * `moodledata/local_gestaoacademica/migracao/`: a tabela
 * `local_gestaoacademica_enquete_modalidade` e, quando houver, os registros da
 * modalidade `enquete` em `_enquete` com as linhas que dependem deles (caixas,
 * movimentos, respostas, pareceres e etapas). As linhas antigas da trilha de
 * auditoria ficam como estão: reescrevê-las quebraria a cadeia autenticada (§10).
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026111727) {
    $tabelamodalidade = 'local_gestaoacademica_enquete_modalidade';
    $tabelaenquete = 'local_gestaoacademica_enquete';
    // Linhas que apontam para o registro da enquete pelo `enqueteid`.
    $dependentes = [
        'local_gestaoacademica_caixa',
        'local_gestaoacademica_movimento',
        'local_gestaoacademica_resposta',
        'local_gestaoacademica_parecer',
        'local_gestaoacademica_enquete_etapa',
    ];

    $enqueteids = $DB->get_fieldset_select($tabelaenquete, 'id', 'modalidade = ?', ['enquete']);
    $arquivos = [];
    if ($dbman->table_exists(new xmldb_table($tabelamodalidade))) {
        $arquivos[] = [
            'passo' => '2026111727',
            'tabela' => $tabelamodalidade,
            'registros' => array_values($DB->get_records($tabelamodalidade, null, 'id ASC')),
            'meta' => ['motivo' => 'Modalidade de enquete removida do plugin'],
        ];
    }
    if ($enqueteids) {
        [$insql, $params] = $DB->get_in_or_equal($enqueteids);
        $arquivos[] = [
            'passo' => '2026111727',
            'tabela' => $tabelaenquete,
            'registros' => array_values($DB->get_records_select($tabelaenquete, "id $insql", $params, 'id ASC')),
            'meta' => ['motivo' => 'Serviço de enquete removido do plugin (modalidade = enquete)'],
        ];
        foreach ($dependentes as $tabela) {
            $arquivos[] = [
                'passo' => '2026111727',
                'tabela' => $tabela,
                'registros' => array_values($DB->get_records_select($tabela, "enqueteid $insql", $params, 'id ASC')),
                'meta' => ['motivo' => 'Linhas dos registros de enquete removidos', 'enqueteids' => $enqueteids],
            ];
        }
    }

    if ($arquivos) {
        \local_gestaoacademica\local\arquivo_migracao::arquivar_antes_de_descartar(
            $arquivos,
            static function () use ($DB, $dbman, $tabelamodalidade, $tabelaenquete, $dependentes, $enqueteids): void {
                if ($enqueteids) {
                    [$insql, $params] = $DB->get_in_or_equal($enqueteids);
                    foreach ($dependentes as $tabela) {
                        $DB->delete_records_select($tabela, "enqueteid $insql", $params);
                    }
                    $DB->delete_records_select($tabelaenquete, "id $insql", $params);
                }
                if ($dbman->table_exists(new xmldb_table($tabelamodalidade))) {
                    $dbman->drop_table(new xmldb_table($tabelamodalidade));
                }
            }
        );
    }
    mtrace('  Enquete: ' . count($enqueteids) . ' registro(s) de enquete arquivado(s) e removido(s); '
        . 'modalidade de enquete arquivada e a tabela descartada.');

    // A modalidade `enquete` sai das modalidades de fluxo: o tipo marcado só para ela
    // fica sem modalidade e continua cadastrado (a gestão o edita ou exclui).
    $tipos = 'local_gestaoacademica_fluxo_tipo';
    foreach ($DB->get_records($tipos, null, 'id', 'id, modalidades') as $registro) {
        $modalidades = json_decode((string) $registro->modalidades, true);
        if (!is_array($modalidades) || !in_array('enquete', $modalidades, true)) {
            continue;
        }
        $modalidades = array_values(array_filter($modalidades, static fn($valor): bool => $valor !== 'enquete'));
        $DB->set_field($tipos, 'modalidades', json_encode($modalidades), ['id' => $registro->id]);
    }

    // As chaves saíram do catálogo da matriz: as linhas gravadas deixam de citá-las.
    $autorizacao = 'local_gestaoacademica_autorizacao';
    $removidas = ['enquete', 'enquetemodalidade', 'rel_enquete'];
    if ($dbman->table_exists(new xmldb_table($autorizacao))) {
        foreach ($DB->get_records($autorizacao, null, 'id', 'id, botoes') as $registro) {
            $botoes = json_decode((string) $registro->botoes, true);
            if (!is_array($botoes) || !array_intersect($removidas, $botoes)) {
                continue;
            }
            $botoes = array_values(array_filter($botoes, static fn($chave): bool => !in_array($chave, $removidas, true)));
            $DB->set_field($autorizacao, 'botoes', json_encode($botoes), ['id' => $registro->id]);
        }
    }

    upgrade_plugin_savepoint(true, 2026111727, 'local', 'gestaoacademica');
}
