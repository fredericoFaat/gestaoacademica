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
 * Ações de API do domínio enquetes.
 *
 * A classe recebe o envelope já validado pelo roteador e só executa a ação.
 * Cada case encerra a resposta por `resposta::enviar()`; o `return true` final
 * documenta que a ação foi tratada.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class acoes_enquetes {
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
            case 'enquete_catalogo':
                // Catálogo público do envio (§14, GA-08): modalidades de fluxo de
                // enquete, modalidades e só o tipo de cada pergunta. Nenhum registro,
                // destinatário, enunciado ou alternativa.
                resposta::enviar(['ok' => true]
                    + enquetes::catalogo((bool) ($payload['escolha'] ?? false), (int) $USER->id));
                return true;

            case 'enquete_listar':
                // Listagem administrativa. O catálogo de envio tem operação própria; esta
                // resposta inclui cadastros completos e exige manage no mapa de operações.
                resposta::enviar(['ok' => true, 'tipos' => enquetes::listar_tipos('enquete'),
                // Sem `escolha` (lista de Cadastrados) a resposta traz todas as modalidades.
                'modalidades' => enquetes::listar_modalidades((bool) ($payload['escolha'] ?? false), (int) $USER->id),
                'enquetes' => enquetes::listar_enquetes_gerenciais()]);
                return true;

            case 'enquete_participante_listar':
                resposta::enviar(['ok' => true, 'enquetes' => enquetes::listar_enquetes_visiveis((int) $USER->id)]);
                return true;

            case 'enquete_detalhar':
                $entidadedetalhe = (string) ($payload['entidade'] ?? '');
                $iddetalhe = (int) ($payload['id'] ?? 0);
                if (!capabilities::can_manage()) {
                    if (
                        $entidadedetalhe !== 'enquete'
                        || !enquetes::usuario_participa_enquete($iddetalhe, (int) $USER->id)
                    ) {
                        resposta::enviar(['ok' => false, 'error' => get_string('api_erro_sem_permissao_registro', 'local_gestaoacademica')], 403);
                    }
                }
                resposta::enviar(['ok' => true, 'registro' => enquetes::detalhar(
                    $entidadedetalhe,
                    $iddetalhe
                )]);
                return true;

            case 'enquete_excluir':
                $entidadeexcluida = (string) ($payload['entidade'] ?? '');
                $idexcluido = (int) ($payload['id'] ?? 0);
                enquetes::excluir($entidadeexcluida, $idexcluido);
                resposta::auditar(
                    'enquete_excluir',
                    auditoria::entidade('enquete', $entidadeexcluida),
                    $idexcluido,
                    'Exclusão de ' . $entidadeexcluida . ' de enquete #' . $idexcluido . '.'
                );
                resposta::enviar(['ok' => true]);
                return true;

            case 'enquete_proximo_codigo':
                // A modalidade de enquete e a enquete mostram o próximo código na tela: os
                // dois são somente leitura e gerados no servidor (§6). O da enquete monta
                // `<data de abertura>_<título da subturma>_` + 4 números, então depende da
                // data e das subturmas que a tela está escolhendo neste momento.
                resposta::enviar(['ok' => true, 'codigo' => (string) ($payload['entidade'] ?? '') === 'enquete'
                ? enquetes::proximo_titulo((string) ($payload['datainicio'] ?? ''), $payload['subturmaids'] ?? [])
                : enquetes::proximo_codigo(enquetes::TABELA_MODALIDADE, enquetes::PREFIXO_MODALIDADE)]);
                return true;

            case 'enquete_salvar':
                // Acesso: sem manage só a enquete nova; modalidade e edição são da gestão.
                if (
                    !capabilities::can_manage()
                    && ((int) ($payload['id'] ?? 0) > 0 || (string) ($payload['entidade'] ?? '') !== 'enquete')
                ) {
                    resposta::enviar(['ok' => false, 'error' => get_string('api_erro_sem_permissao', 'local_gestaoacademica')], 403);
                }
                $tabela = (string) ($payload['entidade'] ?? '');
                // Editar e criar compartilham a ação; o histórico precisa distinguir os dois.
                $editando = (int) ($payload['id'] ?? 0) > 0;
                if ($tabela === 'modalidade') {
                    $id = enquetes::salvar_modalidade($payload, (int) $USER->id);
                    $descricaoauditoria = $editando ? 'Modalidade de enquete editado: ' : 'Modalidade de enquete salva: ';
                } else {
                    $id = enquetes::salvar_enquete($payload, (int) $USER->id);
                    // A edição mexe na lista de destinatários: a trilha registra quantos
                    // entraram e quantos saíram, não só o Título (§10).
                    $ajustedestinatarios = enquetes::ultimo_ajuste();
                    $descricaoauditoria = $editando
                    ? 'Enquete editada: ' . (string) ($payload['title'] ?? '')
                        . ' — destinatários acrescentados: ' . (int) $ajustedestinatarios['adicionados']
                        . ', retirados: ' . (int) $ajustedestinatarios['retirados']
                    : 'Enquete encaminhada: ';
                }
                resposta::auditar(
                    'enquete_salvar',
                    auditoria::entidade('enquete', $tabela),
                    $id,
                    $descricaoauditoria . (string) ($payload['title'] ?? ''),
                    $payload
                );
                resposta::enviar(['ok' => true, 'id' => $id]);
                return true;
        }

        return false;
    }
}
