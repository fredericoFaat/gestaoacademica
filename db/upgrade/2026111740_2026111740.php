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
 * O Diário de instrução vira **Diário de plano de aprendizagem**: deixa de ser um
 * registro com fluxo e passa a editar o plano de aprendizagem de cada discente
 * presente nos eventos (`local_gestaoacademica_plano_discente_evento`: observação,
 * fatos observados, metodologias, ementas e conteúdos por discente e evento).
 *
 * Os diários de instrução gravados eram dados de teste e saem: as linhas das
 * tabelas do diário, a modalidade de diário de instrução e o fluxo dos registros
 * (`_enquete` da modalidade `diario` e as etapas, caixas, movimentos, respostas e
 * pareceres) são arquivados em moodledata/migracao (GA-07) e descartados. A
 * modalidade `diario` sai das modalidades de fluxo e a chave `diariomodalidade`,
 * da matriz de Autorizações. A trilha de auditoria não é tocada (cadeia HMAC).
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026111740) {
    // 1) Tabela nova do plano por discente e evento.
    $tabela = new xmldb_table('local_gestaoacademica_plano_discente_evento');
    if (!$dbman->table_exists($tabela)) {
        $tabela->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        foreach (['eventoid', 'userid', 'courseid', 'data'] as $campo) {
            $tabela->add_field($campo, XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        }
        $tabela->add_field('starttime', XMLDB_TYPE_CHAR, '5', null, XMLDB_NOTNULL, null, '');
        $tabela->add_field('endtime', XMLDB_TYPE_CHAR, '5', null, XMLDB_NOTNULL, null, '');
        foreach (['unidadeids', 'observacao', 'fatolegendaids', 'metodologiaids', 'ementaids', 'conteudoids'] as $campo) {
            $tabela->add_field($campo, XMLDB_TYPE_TEXT, null, null, null, null, null);
        }
        foreach (['timecreated', 'timemodified', 'usermodified'] as $campo) {
            $tabela->add_field($campo, XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        }
        $tabela->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $tabela->add_index('evento_usuario', XMLDB_INDEX_UNIQUE, ['eventoid', 'userid']);
        $tabela->add_index('userid', XMLDB_INDEX_NOTUNIQUE, ['userid']);
        $tabela->add_index('data', XMLDB_INDEX_NOTUNIQUE, ['data']);
        $tabela->add_index('usermodified', XMLDB_INDEX_NOTUNIQUE, ['usermodified']);
        $dbman->create_table($tabela);
    }

    // 2) Diários de instrução (dados de teste): arquivados e descartados.
    $enqueteids = array_map('intval', $DB->get_fieldset_select('local_gestaoacademica_enquete', 'id',
        'modalidade = :m', ['m' => 'diario']));
    $arquivos = [];
    $porenquete = [
        'local_gestaoacademica_enquete_etapa', 'local_gestaoacademica_caixa', 'local_gestaoacademica_movimento',
        'local_gestaoacademica_resposta', 'local_gestaoacademica_parecer',
    ];
    if ($enqueteids) {
        [$insql, $params] = $DB->get_in_or_equal($enqueteids, SQL_PARAMS_NAMED, 'den');
        foreach ($porenquete as $nome) {
            $arquivos[] = ['passo' => '2026111740', 'tabela' => $nome,
                'registros' => array_values($DB->get_records_select($nome, "enqueteid $insql", $params)),
                'meta' => ['motivo' => 'Diário de instrução removido (dados de teste)']];
        }
        $arquivos[] = ['passo' => '2026111740', 'tabela' => 'local_gestaoacademica_enquete',
            'registros' => array_values($DB->get_records_select('local_gestaoacademica_enquete', "id $insql", $params)),
            'meta' => ['motivo' => 'Diário de instrução removido (dados de teste)']];
    }
    $tabelasdiario = [
        'local_gestaoacademica_diario_aluno', 'local_gestaoacademica_diario_fato', 'local_gestaoacademica_diario_evento',
        'local_gestaoacademica_diario', 'local_gestaoacademica_diario_modalidade',
    ];
    foreach ($tabelasdiario as $nome) {
        if ($dbman->table_exists(new xmldb_table($nome))) {
            $arquivos[] = ['passo' => '2026111740', 'tabela' => $nome,
                'registros' => array_values($DB->get_records($nome, null, 'id ASC')),
                'meta' => ['motivo' => 'Diário de instrução substituído pelo Diário de plano de aprendizagem']];
        }
    }
    \local_gestaoacademica\local\arquivo_migracao::arquivar_antes_de_descartar(
        $arquivos,
        static function () use ($DB, $dbman, $enqueteids, $porenquete, $tabelasdiario): void {
            if ($enqueteids) {
                [$insql, $params] = $DB->get_in_or_equal($enqueteids, SQL_PARAMS_NAMED, 'dex');
                foreach ($porenquete as $nome) {
                    $DB->delete_records_select($nome, "enqueteid $insql", $params);
                }
                $DB->delete_records_select('local_gestaoacademica_enquete', "id $insql", $params);
            }
            foreach ($tabelasdiario as $nome) {
                $xml = new xmldb_table($nome);
                if ($dbman->table_exists($xml)) {
                    $dbman->drop_table($xml);
                }
            }
        }
    );
    mtrace('  Diário de instrução: ' . count($enqueteids) . ' registro(s) arquivado(s) e descartado(s); tabelas do diário removidas.');

    // 3) A modalidade `diario` sai das modalidades de fluxo.
    foreach ($DB->get_records('local_gestaoacademica_fluxo_tipo', null, 'id', 'id, modalidades') as $tipo) {
        $lista = json_decode((string) $tipo->modalidades, true);
        if (is_array($lista) && in_array('diario', $lista, true)) {
            $lista = array_values(array_filter($lista, static fn($m): bool => $m !== 'diario'));
            $DB->set_field('local_gestaoacademica_fluxo_tipo', 'modalidades', json_encode($lista), ['id' => $tipo->id]);
        }
    }

    // 4) A chave da Modalidade de diário de instrução sai da matriz de Autorizações.
    foreach ($DB->get_records('local_gestaoacademica_autorizacao', null, 'id', 'id, botoes') as $registro) {
        $botoes = json_decode((string) $registro->botoes, true);
        if (is_array($botoes) && in_array('diariomodalidade', $botoes, true)) {
            $botoes = array_values(array_filter($botoes, static fn($c): bool => $c !== 'diariomodalidade'));
            $DB->set_field('local_gestaoacademica_autorizacao', 'botoes', json_encode($botoes), ['id' => $registro->id]);
        }
    }

    upgrade_plugin_savepoint(true, 2026111740, 'local', 'gestaoacademica');
}
