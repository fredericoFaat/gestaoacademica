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
use local_gestaoacademica\local\servicos\caixas_disposicao;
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
 * Ações de API do domínio fluxo.
 *
 * A classe recebe o envelope já validado pelo roteador e só executa a ação.
 * Cada case encerra a resposta por `resposta::enviar()`; o `return true` final
 * documenta que a ação foi tratada.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class acoes_fluxo {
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
            case 'caixa_listar':
                // Cada usuário só vê a própria caixa: o id vem da sessão, nunca do payload.
                $caixa = (string) ($payload['caixa'] ?? caixas::ENTRADA);
                if ($caixa !== caixas::ENTRADA && $caixa !== caixas::SAIDA) {
                    resposta::enviar(['ok' => false, 'error' => get_string('api_erro_caixa_invalida', 'local_gestaoacademica')], 400);
                }
                resposta::enviar(['ok' => true, 'enquetes' => caixas::listar((int) $USER->id, $caixa)]);
                return true;

            case 'caixa_obter':
                // A caixa do usuário é a autorização: o id da enquete sozinho não dá acesso.
                resposta::enviar(['ok' => true] + caixas::obter((int) ($payload['enqueteid'] ?? 0), (int) $USER->id));
                return true;

            case 'caixa_disposicao_salvar':
                // Preferência de tela do próprio usuário (id da sessão): não é dado
                // de domínio, então não entra na trilha de auditoria (§10), como a
                // marca de aviso visto.
                resposta::enviar(['ok' => true,
                'disposicao' => caixas_disposicao::salvar((int) $USER->id, $payload)]);
                return true;

            case 'caixa_historico':
                // Com manage (gestão) o histórico de qualquer registro abre para
                // leitura (§15): o detalhe da Análise e do Arquivo não depende de o
                // registro ter passado pela caixa do usuário.
                resposta::enviar(['ok' => true] + caixas::historico(
                    (int) ($payload['enqueteid'] ?? 0),
                    (int) $USER->id,
                    capabilities::can_manage()
                ));
                return true;

            case 'arquivo_listar':
                // Com manage (gestão) a lista traz o arquivo de todas as enquetes, não
                // só o das etapas do usuário (§15): a autorização fina da gravação
                // continua sendo a etapa atual dele.
                resposta::enviar(['ok' => true,
                'enquetes' => caixas::arquivadas(
                    (int) $USER->id,
                    capabilities::can_manage(),
                    isset($payload['diario']) ? (bool) $payload['diario'] : null,
                    (string) ($payload['modalidade'] ?? '')
                )]);
                return true;

            case 'analise_listar':
                resposta::enviar(['ok' => true,
                'enquetes' => caixas::analise_listar(
                    (int) $USER->id,
                    capabilities::can_manage(),
                    isset($payload['diario']) ? (bool) $payload['diario'] : null,
                    (string) ($payload['modalidade'] ?? '')
                )]);
                return true;

            case 'analise_resultado':
                resposta::enviar(['ok' => true] + caixas::analise_resultado(
                    (int) ($payload['enqueteid'] ?? 0),
                    (int) $USER->id,
                    capabilities::can_manage()
                ));
                return true;

            case 'arquivo_resultado':
                resposta::enviar(['ok' => true] + caixas::arquivo_resultado(
                    (int) ($payload['enqueteid'] ?? 0),
                    (int) $USER->id,
                    capabilities::can_manage()
                ));
                return true;

            case 'etapa_concluir':
                $enqueteetapa = (int) ($payload['enqueteid'] ?? 0);
                $resultadoetapa = caixas::concluir_etapa(
                    $enqueteetapa,
                    (int) $USER->id,
                    isset($payload['parecer']) ? (string) $payload['parecer'] : null
                );
                $descricaoetapa = $resultadoetapa['arquivada']
                    ? 'Fluxo concluído e enquete arquivada.'
                    : 'Etapa de ' . $resultadoetapa['etapa'] . ' concluída.';
                resposta::auditar('etapa_concluir', 'enquete', $enqueteetapa, $descricaoetapa, [
                    'enqueteid' => $enqueteetapa,
                    'etapa' => $resultadoetapa['etapa'],
                    'ordem' => $resultadoetapa['ordem'],
                    'proxima' => $resultadoetapa['proxima'],
                ]);
                resposta::enviar(['ok' => true] + $resultadoetapa);
                return true;

            case 'caixa_responder':
                $enqueterespondida = (int) ($payload['enqueteid'] ?? 0);
                caixas::responder($enqueterespondida, (int) $USER->id, is_array($payload['respostas'] ?? null) ? $payload['respostas'] : []);
                // Só a quantidade de respostas: o conteúdo é dado pessoal e fica apenas na tabela de respostas.
                resposta::auditar('caixa_responder', 'enquete', $enqueterespondida, 'Enquete respondida.', [
                'enqueteid' => $enqueterespondida,
                'respostas' => is_array($payload['respostas'] ?? null) ? count($payload['respostas']) : 0,
                ]);
                resposta::enviar(['ok' => true]);
                return true;
        }

        return false;
    }
}
