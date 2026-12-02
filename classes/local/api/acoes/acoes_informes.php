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

namespace local_gestaoacademica\local\api\acoes;

use local_gestaoacademica\local\auditoria;
use local_gestaoacademica\local\capabilities;
use local_gestaoacademica\local\servicos\avaliacao_aprendizagem;
use local_gestaoacademica\local\servicos\caixas;
use local_gestaoacademica\local\servicos\classificador;
use local_gestaoacademica\local\servicos\cognitivo;
use local_gestaoacademica\local\servicos\tentativas;
use local_gestaoacademica\local\servicos\competencias;
use local_gestaoacademica\local\servicos\csv;
use local_gestaoacademica\local\servicos\cursos;
use local_gestaoacademica\local\servicos\dashboard;
use local_gestaoacademica\local\servicos\diagnostico;
use local_gestaoacademica\local\servicos\curriculos;
use local_gestaoacademica\local\servicos\diarios;
use local_gestaoacademica\local\servicos\docencias;
use local_gestaoacademica\local\servicos\enquetes;
use local_gestaoacademica\local\servicos\especialidades;
use local_gestaoacademica\local\servicos\estrutura;
use local_gestaoacademica\local\servicos\explorador;
use local_gestaoacademica\local\servicos\gestor;
use local_gestaoacademica\local\servicos\historico_discente;
use local_gestaoacademica\local\servicos\historico_docente;
use local_gestaoacademica\local\servicos\informes;
use local_gestaoacademica\local\servicos\legendas;
use local_gestaoacademica\local\servicos\listas_presenca;
use local_gestaoacademica\local\servicos\metodologias;
use local_gestaoacademica\local\servicos\neuro;
use local_gestaoacademica\local\servicos\programacao;
use local_gestaoacademica\local\servicos\projetos;
use local_gestaoacademica\local\servicos\publicacoes;
use local_gestaoacademica\local\servicos\questionarios;
use local_gestaoacademica\local\servicos\relatorios;
use local_gestaoacademica\local\servicos\tarefas;
use local_gestaoacademica\local\servicos\tri;
use local_gestaoacademica\local\servicos\autorizacoes;
use local_gestaoacademica\local\servicos\unidade_arquivo;
use local_gestaoacademica\local\servicos\unidades;
use local_gestaoacademica\local\servicos\usuarios;
use local_gestaoacademica\local\api\resposta;
use local_gestaoacademica\local\servicos\exclusao;

/**
 * Ações de API do domínio informes.
 *
 * A classe recebe o envelope já validado pelo roteador e só executa a ação.
 * Cada case encerra a resposta por `resposta::enviar()`; o `return true` final
 * documenta que a ação foi tratada.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class acoes_informes {
    /**
     * Executa uma ação do domínio.
     *
     * @param string $action ação da API
     * @param array $payload payload já validado
     * @return bool verdadeiro quando a ação pertence a este domínio
     */
    public static function executar(string $action, array $payload): bool {
        global $DB, $USER, $CFG;
        $tipo = (string) ($payload['tipo'] ?? '');
        $entidadecsv = (string) ($payload['entidade'] ?? '');

        switch ($action) {
            case 'fluxo_tipo_listar':
                // Sem `modalidade` a resposta é a lista de Cadastrados (todos os tipos);
                // com ela, só os tipos que aquele fluxo pode escolher.
                resposta::enviar(['ok' => true,
                'tipos' => enquetes::listar_tipos((string) ($payload['modalidade'] ?? ''))]);
                return true;

            case 'fluxo_tipo_salvar':
                $idtipoinforme = informes::salvar_tipo($payload, (int) $USER->id);
                resposta::auditar(
                    'fluxo_tipo_salvar',
                    'fluxo_tipo',
                    $idtipoinforme,
                    'Modalidade de fluxo salva: ' . (string) ($payload['title'] ?? ''),
                    $payload
                );
                resposta::enviar(['ok' => true, 'id' => $idtipoinforme]);
                return true;

            case 'fluxo_tipo_excluir':
                informes::excluir_tipo((int) ($payload['id'] ?? 0));
                resposta::auditar(
                    'fluxo_tipo_excluir',
                    'fluxo_tipo',
                    (int) ($payload['id'] ?? 0),
                    'Modalidade de fluxo excluída.'
                );
                resposta::enviar(['ok' => true]);
                return true;

            case 'informe_modalidade_listar':
                resposta::enviar(['ok' => true, 'modalidades' => informes::listar_modalidades()]);
                return true;

            case 'informe_modalidade_salvar':
                $idmodalidadeinforme = informes::salvar_modalidade($payload, (int) $USER->id);
                resposta::auditar(
                    'informe_modalidade_salvar',
                    auditoria::entidade('informe', 'modalidade'),
                    $idmodalidadeinforme,
                    'Modalidade de check-list salva: ' . (string) ($payload['title'] ?? ''),
                    [
                    'title' => (string) ($payload['title'] ?? ''),
                    'itens' => count(is_array($payload['itens'] ?? null) ? $payload['itens'] : []),
                    ]
                );
                resposta::enviar(['ok' => true, 'id' => $idmodalidadeinforme]);
                return true;

            case 'informe_modalidade_excluir':
                $idmodalidadeinformeexcluido = (int) ($payload['id'] ?? 0);
                informes::excluir_modalidade($idmodalidadeinformeexcluido);
                resposta::auditar(
                    'informe_modalidade_excluir',
                    auditoria::entidade('informe', 'modalidade'),
                    $idmodalidadeinformeexcluido,
                    'Modalidade de check-list excluída: #' . $idmodalidadeinformeexcluido . '.'
                );
                resposta::enviar(['ok' => true]);
                return true;

            case 'informe_modalidade_texto_detalhar':
                resposta::enviar(['ok' => true,
                'registro' => informes::detalhar_modalidade_texto((int) ($payload['id'] ?? 0))]);
                return true;

            case 'informe_avaliados_turmas':
                // Turmas e membros para escolher os avaliados do formulário do tipo
                // Enquete: com `view` todas; sem ela, só as turmas do próprio usuário.
                resposta::enviar(['ok' => true, 'turmas' => informes::turmas_para_avaliacao((int) $USER->id)]);
                return true;

            case 'informe_modalidade_texto_listar':
                // A escolha do informe (e do Acesso) manda `escolha`: a lista fica
                // restrita aos perfis marcados na modalidade. Cadastrados, detalhe e
                // CSV seguem com todas as modalidades.
                resposta::enviar(['ok' => true,
                'modalidades' => informes::listar_modalidades_texto(
                    !empty($payload['escolha']),
                    (int) $USER->id
                )]);
                return true;

            case 'informe_modalidade_texto_salvar':
                $idmodalidadetexto = informes::salvar_modalidade_texto($payload, (int) $USER->id);
                resposta::auditar(
                    'informe_modalidade_texto_salvar',
                    'informe_modalidade_texto',
                    $idmodalidadetexto,
                    'Modalidade de formulário salva: ' . (string) ($payload['title'] ?? ''),
                    [
                    'name' => (string) ($payload['title'] ?? ''),
                    'areas' => count(is_array($payload['areas'] ?? null) ? $payload['areas'] : []),
                    'perfis' => count(is_array($payload['perfis'] ?? null) ? $payload['perfis'] : []),
                    'informemodalidadeid' => (int) ($payload['informemodalidadeid'] ?? 0),
                    'pessoal' => !empty($payload['pessoal']),
                    ]
                );
                resposta::enviar(['ok' => true, 'id' => $idmodalidadetexto]);
                return true;

            case 'informe_modalidade_texto_excluir':
                $idmodalidadetextoexcluido = (int) ($payload['id'] ?? 0);
                informes::excluir_modalidade_texto($idmodalidadetextoexcluido);
                resposta::auditar(
                    'informe_modalidade_texto_excluir',
                    'informe_modalidade_texto',
                    $idmodalidadetextoexcluido,
                    'Modalidade de formulário excluída: #' . $idmodalidadetextoexcluido . '.'
                );
                resposta::enviar(['ok' => true]);
                return true;

            case 'informe_proximo_codigo':
                resposta::enviar(['ok' => true,
                'codigo' => informes::proximo_codigo((string) ($payload['campo'] ?? 'tipo'))]);
                return true;

            case 'informe_listar':
                // O usuário entra na leitura: a lista mostra o que foi recebido por reenvio.
                resposta::enviar(['ok' => true, 'informes' => informes::listar((int) $USER->id)]);
                return true;

            case 'informe_detalhar':
                $iddetalheinforme = (int) ($payload['id'] ?? 0);
                // O detalhe mostra as informações acrescentadas: abri-lo conta como leitura.
                informes::marcar_reenvios_vistos($iddetalheinforme, (int) $USER->id);
                resposta::enviar(['ok' => true, 'informe' => informes::detalhar($iddetalheinforme, (int) $USER->id)]);
                return true;

            case 'informe_salvar':
                // Acesso: sem manage só o informe novo; editar um existente é da gestão.
                if (!capabilities::can_manage() && (int) ($payload['id'] ?? 0) > 0) {
                    resposta::enviar(['ok' => false, 'error' => get_string('api_erro_sem_permissao', 'local_gestaoacademica')], 403);
                }
                $idinforme = informes::salvar($payload, (int) $USER->id);
                // Com id o registro já existia: a trilha diz que foi atualização.
                $editandoinforme = (int) ($payload['id'] ?? 0) > 0;
                // Fora do fluxo (§11, pela modalidade de fluxo): a trilha registra a
                // origem (quem encaminhou, o usuário da linha) e o acompanhante, só
                // por id (§10).
                $acompanhanteinforme = $editandoinforme ? 0 : tarefas::acompanhante_gravado($idinforme);
                $semfluxoinforme = $acompanhanteinforme > 0;
                resposta::auditar(
                    'informe_salvar',
                    'informe',
                    $idinforme,
                    ($editandoinforme ? 'Formulário atualizado: ' : 'Formulário encaminhado: ')
                    . (string) ($payload['title'] ?? '')
                    . ($semfluxoinforme
                        ? ' (fora do fluxo; origem #' . (int) $USER->id
                            . ', acompanhado por #' . $acompanhanteinforme . ')'
                        : ''),
                    [
                    'semfluxo' => $semfluxoinforme,
                    'acompanhanteid' => $acompanhanteinforme,
                    'title' => (string) ($payload['title'] ?? ''),
                    'tipoid' => (int) ($payload['tipoid'] ?? 0),
                    // A check-list é herdada da modalidade: a trilha grava a efetiva.
                    'informemodalidadeid' => (int) $DB->get_field(
                        enquetes::TABELA_ENQUETE,
                        'informemodalidadeid',
                        ['id' => $idinforme]
                    ),
                    'informemodalidadetextoid' => (int) ($payload['informemodalidadetextoid'] ?? 0),
                    'areas' => count(is_array($payload['campos'] ?? null) ? $payload['campos'] : []),
                    'comanexo' => (int) ($payload['draftitemid'] ?? 0) > 0,
                    ]
                );
                resposta::enviar(['ok' => true, 'id' => $idinforme]);
                return true;

            case 'informe_salvar_lote':
                // Um informe por usuário da subturma (fora do fluxo, §11): só cria,
                // como o envio de quem não tem manage. A transação da API cobre o
                // lote e as linhas de auditoria — uma por informe, para o histórico
                // de cada registro mostrar o encaminhamento.
                $loteinformes = informes::salvar_lote($payload, (int) $USER->id);
                foreach ($loteinformes as $informelote) {
                    resposta::auditar(
                        'informe_salvar',
                        'informe',
                        (int) $informelote['id'],
                        'Formulário encaminhado por subturma: ' . $informelote['title']
                            . ' (fora do fluxo; origem #' . (int) $USER->id
                            . ', acompanhado por #' . (int) $informelote['acompanhanteid'] . ')',
                        [
                        'lote' => true,
                        'semfluxo' => true,
                        'acompanhanteid' => (int) $informelote['acompanhanteid'],
                        'title' => $informelote['title'],
                        'subturmaids' => is_array($payload['subturmaids'] ?? null) ? array_map('intval', $payload['subturmaids']) : [],
                        'informemodalidadeid' => informes::checklist_da_modalidade_texto(
                            (int) ($payload['informemodalidadetextoid'] ?? 0)
                        ),
                        'informemodalidadetextoid' => (int) ($payload['informemodalidadetextoid'] ?? 0),
                        'areas' => count(is_array($payload['campos'] ?? null) ? $payload['campos'] : []),
                        ]
                    );
                }
                resposta::enviar(['ok' => true, 'total' => count($loteinformes),
                    'ids' => array_column($loteinformes, 'id')]);
                return true;

            case 'informe_reenvio_listar':
                // Leitura das informações acrescentadas: a mesma autorização do anexo
                // (gestão, criador ou participante do fluxo).
                $idreenviolista = (int) ($payload['id'] ?? 0);
                if (!informes::pode_ver($idreenviolista, (int) $USER->id)) {
                    resposta::enviar(['ok' => false, 'error' => get_string('api_erro_sem_permissao', 'local_gestaoacademica')], 403);
                }
                $destinatarioreenvio = informes::destinatario_reenvio($idreenviolista, (int) $USER->id);
                $nomesdestinatario = $destinatarioreenvio > 0 ? usuarios::nomes_por_ids([$destinatarioreenvio]) : [];
                // Abrir o diálogo de nova informação marca as informações como lidas: o
                // selo "Nova informação" da Caixa some depois da leitura (§11).
                informes::marcar_reenvios_vistos($idreenviolista, (int) $USER->id);
                resposta::enviar(['ok' => true,
                'reenvios' => informes::reenvios($idreenviolista),
                'podereenviar' => informes::pode_reenviar($idreenviolista, (int) $USER->id),
                // Análise concluída: a tela explica por que não aceita nova informação.
                'analisada' => informes::analise_concluida($idreenviolista),
                'destinatario' => $nomesdestinatario[$destinatarioreenvio] ?? '',
                ]);
                return true;

            case 'informe_reenviar':
                $idinformereenvio = (int) ($payload['id'] ?? 0);
                $reenviofeito = informes::reenviar(
                    $idinformereenvio,
                    (int) $USER->id,
                    (string) ($payload['title'] ?? ''),
                    (string) ($payload['texto'] ?? '')
                );
                // A trilha guarda o destinatário e a contagem, nunca o texto da informação.
                resposta::auditar(
                    'informe_reenviar',
                    'informe',
                    $idinformereenvio,
                    'Formulário reenviado com uma nova informação.',
                    [
                    'informeid' => $idinformereenvio,
                    'destinatarioid' => (int) $reenviofeito['destinatarioid'],
                    'total' => count($reenviofeito['reenvios']),
                    ]
                );
                resposta::enviar(['ok' => true] + $reenviofeito);
                return true;

            case 'informe_campos_acompanhante':
                // Campos que o acompanhante do fluxo preenche: a autorização é o
                // registro (acompanhante do informe "Fora do fluxo", §11).
                $idcamposacompanhante = (int) ($payload['id'] ?? 0);
                if (!informes::pode_preencher_campos($idcamposacompanhante, (int) $USER->id)) {
                    resposta::enviar(['ok' => false, 'error' => get_string('api_erro_sem_permissao', 'local_gestaoacademica')], 403);
                }
                resposta::enviar(['ok' => true,
                'campos' => informes::campos_do_acompanhante($idcamposacompanhante, (int) $USER->id),
                ]);
                return true;

            case 'informe_campos_acompanhante_salvar':
                $idcampossalvos = (int) ($payload['id'] ?? 0);
                if (!informes::pode_ver_conteudo_id($idcampossalvos, (int) $USER->id)) {
                    resposta::enviar(['ok' => false,
                        'error' => get_string('api_erro_sem_permissao', 'local_gestaoacademica')], 403);
                }
                $resumocampos = informes::salvar_campos_acompanhante($idcampossalvos, $payload, (int) $USER->id);
                // A trilha guarda a contagem, nunca o conteúdo preenchido.
                resposta::auditar(
                    'informe_campos_acompanhante_salvar',
                    'informe',
                    $idcampossalvos,
                    'Campos do formulário preenchidos pelo acompanhante.',
                    $resumocampos
                );
                resposta::enviar(['ok' => true] + $resumocampos);
                return true;

            case 'informe_excluir':
                $idinformeexcluido = (int) ($payload['id'] ?? 0);
                informes::excluir($idinformeexcluido);
                resposta::auditar(
                    'informe_excluir',
                    'informe',
                    $idinformeexcluido,
                    'Formulário excluído: #' . $idinformeexcluido . '.'
                );
                resposta::enviar(['ok' => true]);
                return true;

            case 'checklist_obter':
                $idchecklistobter = (int) ($payload['id'] ?? 0);
                if (!informes::pode_ver($idchecklistobter, (int) $USER->id)) {
                    resposta::enviar(['ok' => false,
                        'error' => get_string('api_erro_sem_permissao', 'local_gestaoacademica')], 403);
                }
                resposta::enviar([
                    'ok' => true,
                    'checklist' => tarefas::checklist($idchecklistobter),
                    'podemarcar' => tarefas::pode_marcar_checklist($idchecklistobter, (int) $USER->id)
                        || tarefas::pode_marcar_checklist_criador($idchecklistobter, (int) $USER->id),
                    // Pareceres das análises, para o modal Verificar/Ver formulário da
                    // Caixa (logo após a check-list). Mesma guarda do formulário
                    // (`informes::pode_ver`: gestão, criador, acompanhante ou participante).
                    'pareceres' => relatorios::pareceres_da_enquete($idchecklistobter),
                ]);
                return true;

            case 'checklist_atualizar':
                $idchecklist = (int) ($payload['id'] ?? 0);
                // A entidade da trilha é a tabela lógica do registro (§10): a mesma
                // ação serve ao informe e ao aviso.
                $entidadechecklist = tarefas::modalidade($idchecklist);
                // Formulário pessoal: a check-list é conteúdo e só quem o lê a marca (§11).
                if (!informes::pode_ver_conteudo_id($idchecklist, (int) $USER->id)) {
                    resposta::enviar(['ok' => false,
                        'error' => get_string('api_erro_sem_permissao', 'local_gestaoacademica')], 403);
                }
                $checklistatualizada = tarefas::checklist_atualizar(
                    $idchecklist,
                    is_array($payload['itens'] ?? null) ? $payload['itens'] : [],
                    (int) $USER->id
                );
                // A trilha guarda a contagem, não o texto dos itens (§10).
                $cumpridoschecklist = count(array_filter(
                    $checklistatualizada,
                    static fn(array $item): bool => $item['cumprido']
                ));
                resposta::auditar(
                    'checklist_atualizar',
                    $entidadechecklist,
                    $idchecklist,
                    'Check-list #' . $idchecklist . ': ' . $cumpridoschecklist
                    . ' de ' . count($checklistatualizada) . ' item(ns) cumprido(s).',
                    [
                    'cumpridos' => $cumpridoschecklist,
                    'total' => count($checklistatualizada),
                    ]
                );
                resposta::enviar(['ok' => true, 'checklist' => $checklistatualizada]);
                return true;
        }

        return false;
    }
}
