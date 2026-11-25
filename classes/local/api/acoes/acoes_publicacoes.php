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
 * Ações de API do domínio publicacoes.
 *
 * A classe recebe o envelope já validado pelo roteador e só executa a ação.
 * Cada case encerra a resposta por `resposta::enviar()`; o `return true` final
 * documenta que a ação foi tratada.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class acoes_publicacoes {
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
            case 'publicacao_catalogo':
                // Só o que os formulários precisam: nenhum aviso, texto ou perfil.
                resposta::enviar(['ok' => true,
                'tipos' => publicacoes::listar_tipos(),
                // `escolha` filtra as modalidades pelo perfil de quem envia o aviso;
                // a lista de Cadastrados (sem a chave) continua com todas.
                'modalidades' => publicacoes::listar_modalidades((bool) ($payload['escolha'] ?? false), (int) $USER->id)]);
                return true;

            case 'publicacao_listar':
                // Lista de Cadastrados: exige view e o serviço filtra registro a
                // registro o que o usuário pode ver (GA-04).
                resposta::enviar(['ok' => true,
                'tipos' => publicacoes::listar_tipos(),
                'modalidades' => publicacoes::listar_modalidades(),
                'publicacoes' => publicacoes::listar((int) $USER->id)]);
                return true;

            case 'publicacao_detalhar':
                $campodetalhepublicacao = (string) ($payload['entidade'] ?? '');
                if (!in_array($campodetalhepublicacao, ['modalidade', 'publicacao'], true)) {
                    $campodetalhepublicacao = 'modalidade';
                }
                $iddetalhepublicacao = (int) ($payload['id'] ?? 0);
                // A capability de leitura não abre o aviso de outro perfil: o detalhe
                // passa pela mesma autorização da lista (GA-04).
                if (
                    $campodetalhepublicacao === 'publicacao'
                    && !publicacoes::pode_ver($iddetalhepublicacao, (int) $USER->id)
                ) {
                    resposta::enviar(['ok' => false, 'error' => get_string('api_erro_sem_permissao_registro', 'local_gestaoacademica')], 403);
                }
                resposta::enviar(['ok' => true,
                'registro' => publicacoes::detalhar_entidade(
                    $campodetalhepublicacao,
                    $iddetalhepublicacao
                )]);
                return true;

            case 'publicacao_proximo_codigo':
                // O campo Título do aviso (Aviso_) é sugerido no envio e editável no
                // modal de confirmação; sem `campo` vale o código da modalidade.
                $campoproximocodigopublicacao = (string) ($payload['campo'] ?? 'modalidade');
                if (!in_array($campoproximocodigopublicacao, ['modalidade', 'publicacao'], true)) {
                    $campoproximocodigopublicacao = 'modalidade';
                }
                resposta::enviar(['ok' => true,
                'codigo' => publicacoes::proximo_codigo($campoproximocodigopublicacao)]);
                return true;

            case 'publicacao_salvar':
                // Acesso: sem manage só o aviso novo; modalidade e edição são da gestão.
                if (
                    !capabilities::can_manage()
                    && ((int) ($payload['id'] ?? 0) > 0 || (string) ($payload['entidade'] ?? '') !== 'publicacao')
                ) {
                    resposta::enviar(['ok' => false, 'error' => get_string('api_erro_sem_permissao', 'local_gestaoacademica')], 403);
                }
                // Editar e criar compartilham a ação; o histórico distingue os dois.
                $entidadepublicacao = (string) ($payload['entidade'] ?? '');
                if (!in_array($entidadepublicacao, ['modalidade', 'publicacao'], true)) {
                    $entidadepublicacao = 'modalidade';
                }
                $editandopublicacao = (int) ($payload['id'] ?? 0) > 0;
                if ($entidadepublicacao === 'modalidade') {
                    $idpublicacao = publicacoes::salvar_modalidade($payload, (int) $USER->id);
                } else {
                    $idpublicacao = publicacoes::salvar($payload, (int) $USER->id);
                }
                // A tela da modalidade não pede nome: a trilha identifica pelo rótulo
                // gravado (o código no cadastro novo, o nome antigo na edição).
                global $DB;
                $rotulomodalidadepublicacao = $entidadepublicacao === 'modalidade'
                ? (string) $DB->get_field(publicacoes::TABELA_MODALIDADE, 'title', ['id' => $idpublicacao])
                : '';
                $descricaopublicacao = match ($entidadepublicacao) {
                    'modalidade' => ($editandopublicacao ? 'Modalidade de aviso editado: ' : 'Modalidade de aviso salva: ')
                    . $rotulomodalidadepublicacao,
                    default => ($editandopublicacao ? 'Aviso editado: ' : 'Aviso encaminhado com a modalidade #'
                    . (int) ($payload['modalidadeid'] ?? 0) . '. ') . (string) ($payload['title'] ?? ''),
                };
                resposta::auditar(
                    'publicacao_salvar',
                    auditoria::entidade('publicacao', $entidadepublicacao),
                    $idpublicacao,
                    $descricaopublicacao,
                    $payload
                );
                resposta::enviar(['ok' => true, 'id' => $idpublicacao]);
                return true;

            case 'publicacao_excluir':
                $entidadepublicacaoexcluida = (string) ($payload['entidade'] ?? '');
                if (!in_array($entidadepublicacaoexcluida, ['modalidade', 'publicacao'], true)) {
                    $entidadepublicacaoexcluida = 'modalidade';
                }
                $idpublicacaoexcluido = (int) ($payload['id'] ?? 0);
                if ($entidadepublicacaoexcluida === 'modalidade') {
                    publicacoes::excluir_modalidade($idpublicacaoexcluido);
                } else {
                    publicacoes::excluir($idpublicacaoexcluido);
                }
                resposta::auditar(
                    'publicacao_excluir',
                    auditoria::entidade('publicacao', $entidadepublicacaoexcluida),
                    $idpublicacaoexcluido,
                    'Exclusão de ' . $entidadepublicacaoexcluida . ' de aviso #' . $idpublicacaoexcluido . '.'
                );
                resposta::enviar(['ok' => true]);
                return true;

            case 'boletim_listar':
                // Avisos de Caixas: posts entregues na caixa do usuário depois do arquivamento.
                resposta::enviar(['ok' => true,
                'publicacoes' => publicacoes::boletim((int) $USER->id, (int) ($payload['limite'] ?? 20))]);
                return true;

            case 'boletim_marcar_vistos':
                // O Avisos já foi exibido: os avisos do usuário contam como vistos.
                resposta::enviar(['ok' => true,
                'marcados' => publicacoes::marcar_avisos_vistos((int) $USER->id)]);
                return true;

            case 'boletim_exportar':
                // Exportação do Avisos: todas os avisos arquivados do próprio usuário,
                // pela mesma autorização da lista (a linha da caixa dele). Não grava nada.
                resposta::enviar(['ok' => true,
                'csv' => publicacoes::boletim_csv((int) $USER->id)]);
                return true;
        }

        return false;
    }
}
