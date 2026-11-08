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
 * Passos de upgrade do plugin gestaoacademica — versões 2026110413 a 2026110501.
 *
 * O arquivo é incluído dentro de `xmldb_local_gestaoacademica_upgrade()` e usa
 * `$oldversion`, `$DB` e `$dbman` do escopo da função. A ordem dos blocos é a
 * ordem cronológica do upgrade; não reordene nem remova passos antigos.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

    if ($oldversion < 2026110413) {
        // Modalidade de enquete: o dropdown de unidades didáticas grava a relação
        // em `unidadeids` (JSON), como as demais listas do plugin.
        $tabela = new xmldb_table('local_gestaoacademica_enquete_modalidade');
        if ($dbman->table_exists($tabela) && !$dbman->field_exists($tabela, 'unidadeids')) {
            $dbman->add_field($tabela, new xmldb_field('unidadeids', XMLDB_TYPE_TEXT, null,
                null, null, null, null, 'perguntas'));
        }
        upgrade_plugin_savepoint(true, 2026110413, 'local', 'gestaoacademica');
    }


    if ($oldversion < 2026110418) {
        // Enquete: a unidade didática sai da modalidade (onde era uma lista) e
        // passa para a enquete, como escolha única e opcional. A enquete leva
        // `unidadeid` (0 = sem unidade) e a coluna da modalidade é descartada
        // depois de copiar a primeira unidade gravada para as enquetes antigas.
        $enquete = new xmldb_table('local_gestaoacademica_enquete');
        $campo = new xmldb_field('unidadeid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'datafim');
        if ($dbman->table_exists($enquete) && !$dbman->field_exists($enquete, $campo)) {
            $dbman->add_field($enquete, $campo);
        }
        $modalidade = new xmldb_table('local_gestaoacademica_enquete_modalidade');
        $unidades = new xmldb_field('unidadeids', XMLDB_TYPE_TEXT, null, null, null, null, null, 'perguntas');
        if ($dbman->table_exists($modalidade) && $dbman->field_exists($modalidade, $unidades)) {
            $sql = "SELECT e.id, m.unidadeids
                      FROM {local_gestaoacademica_enquete} e
                      JOIN {local_gestaoacademica_enquete_modalidade} m ON m.id = e.modalidadeid
                     WHERE e.unidadeid = 0 AND m.unidadeids IS NOT NULL AND m.unidadeids <> ''";
            foreach ($DB->get_records_sql($sql) as $registro) {
                $ids = json_decode((string) $registro->unidadeids, true);
                $primeiro = is_array($ids) && $ids ? (int) reset($ids) : 0;
                if ($primeiro > 0) {
                    $DB->set_field('local_gestaoacademica_enquete', 'unidadeid', $primeiro, ['id' => $registro->id]);
                }
            }
            $dbman->drop_field($modalidade, $unidades);
        }
        upgrade_plugin_savepoint(true, 2026110418, 'local', 'gestaoacademica');
    }


    if ($oldversion < 2026110423) {
        // Projeto pedagógico: a regra de frequência em instruções (percentual de
        // referência das unidades didáticas) é o que dispara o alerta de
        // ausências por discente no card Alertas da Caixa. 0 = sem regra.
        $tabela = new xmldb_table('local_gestaoacademica_projeto_pedagogico');
        $campo = new xmldb_field('frequencia', XMLDB_TYPE_INTEGER, '3', null, XMLDB_NOTNULL, null, '0', 'sigla');
        if ($dbman->table_exists($tabela) && !$dbman->field_exists($tabela, $campo)) {
            $dbman->add_field($tabela, $campo);
        }
        upgrade_plugin_savepoint(true, 2026110423, 'local', 'gestaoacademica');
    }


    if ($oldversion < 2026110427) {
        // O classificador de itens avaliativos deixou de relacionar a questão com
        // conteúdos curriculares: a relação (tiporelacao = 'conteudo') sai da
        // tabela, que segue guardando só as funções cognitivas.
        $tabela = new xmldb_table('local_gestaoacademica_classificador_relacao');
        if ($dbman->table_exists($tabela)) {
            // GA-07: as linhas saem depois de arquivadas (§16). O classificador só
            // lê `funcao`, então uma falha no arquivo mantém as linhas sem afetar
            // as telas.
            $relacoesConteudo = array_values($DB->get_records('local_gestaoacademica_classificador_relacao',
                ['tiporelacao' => 'conteudo']));
            $arquivos = $relacoesConteudo ? [[
                'passo' => '2026110427',
                'tabela' => 'classificador_relacao_conteudo',
                'registros' => $relacoesConteudo,
                'meta' => [
                    'motivo' => 'Relações questão → conteúdo curricular retiradas do classificador.',
                ],
            ]] : [];
            try {
                $caminhos = \local_gestaoacademica\local\arquivo_migracao::arquivar_antes_de_descartar(
                    $arquivos,
                    static function () use ($DB): void {
                        $DB->delete_records('local_gestaoacademica_classificador_relacao', [
                            'tiporelacao' => 'conteudo',
                        ]);
                    }
                );
                if ($relacoesConteudo) {
                    mtrace('    Relações questão → conteúdo arquivadas: ' . count($relacoesConteudo)
                        . ' em ' . \local_gestaoacademica\local\arquivo_migracao::caminho_relativo($caminhos[0]));
                }
            } catch (\Throwable $e) {
                // A exceção impede o savepoint: corrigir moodledata e repetir a
                // atualização ainda encontra as relações originais na tabela.
                mtrace('    ERRO: arquivamento falhou; upgrade interrompido sem descartar relações. '
                    . 'Corrija o acesso a moodledata e execute o upgrade novamente. ' . $e->getMessage());
                throw $e;
            }
        }
        upgrade_plugin_savepoint(true, 2026110427, 'local', 'gestaoacademica');
    }


    if ($oldversion < 2026110445) {
        // GA-09: a trilha de auditoria ganha a coluna `versao`, que diz como o hash
        // de cada linha foi calculado. As linhas antigas ficam na versão 1 (a
        // descrição não entrava no hash e recalcular apagaria essa evidência); as
        // novas nascem na 2, com a descrição na cadeia, ou na 3, com HMAC quando o
        // site define `$CFG->local_gestaoacademica_auditoria_secret`.
        //
        // A `description` estava no install.xml desde o começo, mas não chegou ao
        // banco nas instalações antigas: o insert descartava a coluna inexistente e
        // a descrição nunca era gravada. Sem ela a cadeia não tem o que conferir.
        $tabelaAuditoria = new \xmldb_table('local_gestaoacademica_auditoria');
        if ($dbman->table_exists($tabelaAuditoria)) {
            $campoDescricao = new \xmldb_field('description', XMLDB_TYPE_TEXT, null, null,
                null, null, null, 'itemid');
            if (!$dbman->field_exists($tabelaAuditoria, $campoDescricao)) {
                $dbman->add_field($tabelaAuditoria, $campoDescricao);
                mtrace('    Trilha de auditoria: coluna description criada.');
            }
            $campoVersao = new \xmldb_field('versao', XMLDB_TYPE_INTEGER, '4', null,
                XMLDB_NOTNULL, null, '1', 'timecreated');
            if (!$dbman->field_exists($tabelaAuditoria, $campoVersao)) {
                $dbman->add_field($tabelaAuditoria, $campoVersao);
                mtrace('    Trilha de auditoria: coluna versao criada (linhas existentes na versão 1).');
            }
        }
        upgrade_plugin_savepoint(true, 2026110445, 'local', 'gestaoacademica');
    }


    if ($oldversion < 2026110501) {
        // GA-11: a participação do usuário na turma deixa de ser procurada dentro
        // do JSON `userids` de todas as turmas (custo linear no tamanho do
        // cadastro) e passa a ser uma linha indexada. A tabela é o **índice de
        // leitura**, mantido em sincronia por `gestor::salvar()`/`gestor::excluir()`;
        // o JSON continua sendo a fonte do snapshot. O backfill lê o que já está
        // gravado, então a atualização não perde participação existente.
        $tabelaParticipantes = new \xmldb_table('local_gestaoacademica_turma_usuario');
        $tabelaParticipantes->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $tabelaParticipantes->add_field('turmaid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $tabelaParticipantes->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $tabelaParticipantes->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabelaParticipantes->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $tabelaParticipantes->add_index('turma_usuario', XMLDB_INDEX_UNIQUE, ['turmaid', 'userid']);
        $tabelaParticipantes->add_index('userid', XMLDB_INDEX_NOTUNIQUE, ['userid']);
        if (!$dbman->table_exists($tabelaParticipantes)) {
            $dbman->create_table($tabelaParticipantes);
            $agoraParticipantes = time();
            $linhasParticipantes = [];
            foreach ($DB->get_records('local_gestaoacademica_turma', null, 'id', 'id, userids') as $turma) {
                foreach (\local_gestaoacademica\local\servicos\comum::ids_array($turma->userids) as $usuarioId) {
                    $linhasParticipantes[] = (object) [
                        'turmaid' => (int) $turma->id,
                        'userid' => (int) $usuarioId,
                        'timecreated' => $agoraParticipantes,
                    ];
                }
            }
            // Em lotes: uma turma grande não monta um INSERT único gigante.
            foreach (array_chunk($linhasParticipantes, 500) as $loteParticipantes) {
                $DB->insert_records('local_gestaoacademica_turma_usuario', $loteParticipantes);
            }
            mtrace('    Participantes de turma indexados: ' . count($linhasParticipantes));
        }
        upgrade_plugin_savepoint(true, 2026110501, 'local', 'gestaoacademica');
    }

