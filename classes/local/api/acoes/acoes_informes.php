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

defined('MOODLE_INTERNAL') || die();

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
use local_gestaoacademica\local\servicos\neuro_atividades;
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
        $entidadeCsv = (string) ($payload['entidade'] ?? '');

        switch ($action) {
        case 'fluxo_tipo_listar':
            // Sem `modalidade` a resposta é a lista de Cadastrados (todos os tipos);
            // com ela, só os tipos que aquele fluxo pode escolher.
            resposta::enviar(['ok' => true,
                'tipos' => enquetes::listar_tipos((string) ($payload['modalidade'] ?? ''))]);
            return true;

        case 'fluxo_tipo_salvar':
            $idTipoInforme = informes::salvar_tipo($payload, (int) $USER->id);
            resposta::auditar('fluxo_tipo_salvar', 'fluxo_tipo', $idTipoInforme,
                'Modalidade de fluxo salva: ' . (string) ($payload['title'] ?? ''), $payload);
            resposta::enviar(['ok' => true, 'id' => $idTipoInforme]);
            return true;

        case 'fluxo_tipo_excluir':
            informes::excluir_tipo((int) ($payload['id'] ?? 0));
            resposta::auditar('fluxo_tipo_excluir', 'fluxo_tipo', (int) ($payload['id'] ?? 0),
                'Modalidade de fluxo excluída.');
            resposta::enviar(['ok' => true]);
            return true;

        case 'informe_modalidade_listar':
            resposta::enviar(['ok' => true, 'modalidades' => informes::listar_modalidades()]);
            return true;

        case 'informe_modalidade_salvar':
            $idModalidadeInforme = informes::salvar_modalidade($payload, (int) $USER->id);
            resposta::auditar('informe_modalidade_salvar',
                auditoria::entidade('informe', 'modalidade'), $idModalidadeInforme,
                'Modalidade de check-list salva: ' . (string) ($payload['title'] ?? ''), [
                    'title' => (string) ($payload['title'] ?? ''),
                    'itens' => count(is_array($payload['itens'] ?? null) ? $payload['itens'] : []),
                ]);
            resposta::enviar(['ok' => true, 'id' => $idModalidadeInforme]);
            return true;

        case 'informe_modalidade_excluir':
            $idModalidadeInformeExcluido = (int) ($payload['id'] ?? 0);
            informes::excluir_modalidade($idModalidadeInformeExcluido);
            resposta::auditar('informe_modalidade_excluir',
                auditoria::entidade('informe', 'modalidade'), $idModalidadeInformeExcluido,
                'Modalidade de check-list excluída: #' . $idModalidadeInformeExcluido . '.');
            resposta::enviar(['ok' => true]);
            return true;

        case 'informe_modalidade_texto_listar':
            resposta::enviar(['ok' => true, 'modalidades' => informes::listar_modalidades_texto()]);
            return true;

        case 'informe_modalidade_texto_salvar':
            $idModalidadeTexto = informes::salvar_modalidade_texto($payload, (int) $USER->id);
            resposta::auditar('informe_modalidade_texto_salvar', 'informe_modalidade_texto', $idModalidadeTexto,
                'Modalidade de informe salva: ' . (string) ($payload['title'] ?? ''), [
                    'name' => (string) ($payload['title'] ?? ''),
                    'areas' => count(is_array($payload['areas'] ?? null) ? $payload['areas'] : []),
                ]);
            resposta::enviar(['ok' => true, 'id' => $idModalidadeTexto]);
            return true;

        case 'informe_modalidade_texto_excluir':
            $idModalidadeTextoExcluido = (int) ($payload['id'] ?? 0);
            informes::excluir_modalidade_texto($idModalidadeTextoExcluido);
            resposta::auditar('informe_modalidade_texto_excluir', 'informe_modalidade_texto',
                $idModalidadeTextoExcluido, 'Modalidade de informe excluída: #' . $idModalidadeTextoExcluido . '.');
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
            $idDetalheInforme = (int) ($payload['id'] ?? 0);
            // O detalhe mostra as informações acrescentadas: abri-lo conta como leitura.
            informes::marcar_reenvios_vistos($idDetalheInforme, (int) $USER->id);
            resposta::enviar(['ok' => true, 'informe' => informes::detalhar($idDetalheInforme, (int) $USER->id)]);
            return true;

        case 'informe_salvar':
            // Acesso: sem manage só o informe novo; editar um existente é da gestão.
            if (!capabilities::can_manage() && (int) ($payload['id'] ?? 0) > 0) {
                resposta::enviar(['ok' => false, 'error' => 'Sem permissão para esta operação.'], 403);
            }
            $idInforme = informes::salvar($payload, (int) $USER->id);
            // Com id o registro já existia: a trilha diz que foi atualização.
            $editandoInforme = (int) ($payload['id'] ?? 0) > 0;
            resposta::auditar('informe_salvar', 'informe', $idInforme,
                ($editandoInforme ? 'Informe atualizado: ' : 'Informe encaminhado: ')
                    . (string) ($payload['title'] ?? ''), [
                    'title' => (string) ($payload['title'] ?? ''),
                    'tipoid' => (int) ($payload['tipoid'] ?? 0),
                    'informemodalidadeid' => (int) ($payload['informemodalidadeid'] ?? 0),
                    'informemodalidadetextoid' => (int) ($payload['informemodalidadetextoid'] ?? 0),
                    'areas' => count(is_array($payload['campos'] ?? null) ? $payload['campos'] : []),
                    'comanexo' => (int) ($payload['draftitemid'] ?? 0) > 0,
                ]);
            resposta::enviar(['ok' => true, 'id' => $idInforme]);
            return true;

        case 'informe_reenvio_listar':
            // Leitura das informações acrescentadas: a mesma autorização do anexo
            // (gestão, criador ou participante do fluxo).
            $idReenvioLista = (int) ($payload['id'] ?? 0);
            if (!informes::pode_ver($idReenvioLista, (int) $USER->id)) {
                resposta::enviar(['ok' => false, 'error' => 'Sem permissão para esta operação.'], 403);
            }
            $destinatarioReenvio = informes::destinatario_reenvio($idReenvioLista, (int) $USER->id);
            $nomesDestinatario = $destinatarioReenvio > 0 ? usuarios::nomes_por_ids([$destinatarioReenvio]) : [];
            // Abrir o diálogo de nova informação marca as informações como lidas: o
            // selo "Nova informação" da Caixa some depois da leitura (§11).
            informes::marcar_reenvios_vistos($idReenvioLista, (int) $USER->id);
            resposta::enviar(['ok' => true,
                'reenvios' => informes::reenvios($idReenvioLista),
                'podereenviar' => informes::pode_reenviar($idReenvioLista, (int) $USER->id),
                // Análise concluída: a tela explica por que não aceita nova informação.
                'analisada' => informes::analise_concluida($idReenvioLista),
                'destinatario' => $nomesDestinatario[$destinatarioReenvio] ?? '',
            ]);
            return true;

        case 'informe_reenviar':
            $idInformeReenvio = (int) ($payload['id'] ?? 0);
            $reenvioFeito = informes::reenviar($idInformeReenvio, (int) $USER->id,
                (string) ($payload['title'] ?? ''), (string) ($payload['texto'] ?? ''));
            // A trilha guarda o destinatário e a contagem, nunca o texto da informação.
            resposta::auditar('informe_reenviar', 'informe', $idInformeReenvio,
                'Informe reenviado com uma nova informação.', [
                    'informeid' => $idInformeReenvio,
                    'destinatarioid' => (int) $reenvioFeito['destinatarioid'],
                    'total' => count($reenvioFeito['reenvios']),
                ]);
            resposta::enviar(['ok' => true] + $reenvioFeito);
            return true;

        case 'informe_excluir':
            $idInformeExcluido = (int) ($payload['id'] ?? 0);
            informes::excluir($idInformeExcluido);
            resposta::auditar('informe_excluir', 'informe', $idInformeExcluido,
                'Informe excluído: #' . $idInformeExcluido . '.');
            resposta::enviar(['ok' => true]);
            return true;

        case 'checklist_atualizar':
            $idChecklist = (int) ($payload['id'] ?? 0);
            // A entidade da trilha é a tabela lógica do registro (§10): a mesma
            // ação serve ao informe e ao aviso.
            $entidadeChecklist = tarefas::modalidade($idChecklist);
            $checklistAtualizada = tarefas::checklist_atualizar($idChecklist,
                is_array($payload['itens'] ?? null) ? $payload['itens'] : [], (int) $USER->id);
            // A trilha guarda a contagem, não o texto dos itens (§10).
            $cumpridosChecklist = count(array_filter($checklistAtualizada,
                static fn(array $item): bool => $item['cumprido']));
            resposta::auditar('checklist_atualizar', $entidadeChecklist, $idChecklist,
                'Check-list #' . $idChecklist . ': ' . $cumpridosChecklist
                    . ' de ' . count($checklistAtualizada) . ' item(ns) cumprido(s).', [
                    'cumpridos' => $cumpridosChecklist,
                    'total' => count($checklistAtualizada),
                ]);
            resposta::enviar(['ok' => true, 'checklist' => $checklistAtualizada]);
            return true;

        }

        return false;
    }
}
