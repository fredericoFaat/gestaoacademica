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
use local_gestaoacademica\local\servicos\niveis_complexidade;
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
use local_gestaoacademica\local\servicos\livro_digital;
use local_gestaoacademica\local\servicos\unidades;
use local_gestaoacademica\local\servicos\usuarios;
use local_gestaoacademica\local\api\resposta;
use local_gestaoacademica\local\servicos\exclusao;

/**
 * Ações de API do domínio curriculo.
 *
 * A classe recebe o envelope já validado pelo roteador e só executa a ação.
 * Cada case encerra a resposta por `resposta::enviar()`; o `return true` final
 * documenta que a ação foi tratada.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class acoes_curriculo {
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
            case 'unidade_listar':
                // As quatro listas alimentam os dropdowns e a aba Cadastrados do currículo.
                resposta::enviar(['ok' => true,
                'tipos' => unidades::listar_tipos(),
                'tiposconteudo' => unidades::listar_tipos_conteudo(),
                'unidades' => unidades::listar_unidades(),
                'ementas' => unidades::listar_ementas(),
                'elementos' => unidades::listar_elementos()]);
                return true;

            case 'unidade_detalhar':
                // O detalhe da ementa abre o conteúdo curricular pelo id (AGENTS.md §16).
                $campodetalheunidade = (string) ($payload['entidade'] ?? '');
                if (
                    !in_array(
                        $campodetalheunidade,
                        [unidades::TIPO, unidades::UNIDADE, unidades::EMENTA, unidades::ELEMENTO],
                        true
                    )
                ) {
                    $campodetalheunidade = unidades::TIPO;
                }
                resposta::enviar(['ok' => true,
                'registro' => unidades::detalhar($campodetalheunidade, (int) ($payload['id'] ?? 0))]);
                return true;

            case 'unidade_proximo_codigo':
                resposta::enviar(['ok' => true, 'codigo' => unidades::proximo_codigo(
                    (string) ($payload['campo'] ?? unidades::TIPO)
                )]);
                return true;

            case 'unidade_salvar':
                $campounidade = (string) ($payload['entidade'] ?? '');
                if (
                    !in_array(
                        $campounidade,
                        [unidades::TIPO, unidades::UNIDADE, unidades::EMENTA, unidades::ELEMENTO],
                        true
                    )
                ) {
                    $campounidade = unidades::TIPO;
                }
                if ($campounidade === unidades::UNIDADE) {
                    $idunidade = unidades::salvar_unidade($payload, (int) $USER->id);
                } else if ($campounidade === unidades::EMENTA) {
                    $idunidade = unidades::salvar_ementa($payload, (int) $USER->id);
                } else if ($campounidade === unidades::ELEMENTO) {
                    $idunidade = unidades::salvar_elemento($payload, (int) $USER->id);
                } else {
                    $idunidade = unidades::salvar_tipo($payload, (int) $USER->id);
                }
                resposta::auditar(
                    'unidade_salvar',
                    $campounidade,
                    $idunidade,
                    ucfirst($campounidade) . ' salvo: ' . (string) ($payload['title'] ?? ''),
                    $payload
                );
                resposta::enviar(['ok' => true, 'id' => $idunidade]);
                return true;

            case 'unidade_arquivo_importar':
                // O documento foi guardado no rascunho pelo ajax/arquivo.php: a
                // importação relê o arquivo do rascunho, sem confiar na prévia (§9).
                // A trilha entra na transação da importação (GA-09): se a auditoria
                // falhar, a unidade não é gravada sem histórico.
                $mapeamentos = isset($payload['mapeamentos']) && is_array($payload['mapeamentos'])
                ? $payload['mapeamentos'] : [];
                $importado = unidade_arquivo::importar_rascunho(
                    (int) ($payload['draftitemid'] ?? 0),
                    (int) $USER->id,
                    static function (array $criados): void {
                        $primeiraunidade = (int) ($criados['unidades'][0]['id'] ?? 0);
                        // A trilha usa a mesma entidade da gravação manual ('unidade'),
                        // para o detalhe da unidade didática mostrar a importação junto
                        // do histórico.
                        resposta::auditar(
                            'unidade_arquivo_importar',
                            unidades::UNIDADE,
                            $primeiraunidade,
                            'Importação do plano de unidade didática ' . $criados['arquivo']
                            . ': ' . count($criados['unidades']) . ' unidade(s), '
                            . $criados['ementas'] . ' ementa(s), '
                            . $criados['conteudos'] . ' conteúdo(s).',
                            [
                                'arquivo' => $criados['arquivo'],
                                'unidades' => $criados['unidades'],
                                'ementas' => $criados['ementas'],
                                'conteudos' => $criados['conteudos'],
                                'ignorados' => $criados['ignorados'],
                            ]
                        );
                    },
                    $mapeamentos
                );
                resposta::enviar(['ok' => true] + $importado);
                return true;

            case 'livro_listar':
                resposta::enviar(['ok' => true, 'livros' => livro_digital::listar()]);
                return true;

            case 'livro_detalhar':
                $idlivro = (int) ($payload['id'] ?? 0);
                resposta::enviar(['ok' => true, 'livro' => livro_digital::detalhar($idlivro)]);
                return true;

            case 'livro_conteudos':
                resposta::enviar(['ok' => true] + livro_digital::relacoes_disponiveis());
                return true;

            case 'livro_importar':
                $draft = (int) ($payload['draftitemid'] ?? 0);
                $nome = (string) ($payload['nome'] ?? '');
                $descricao = (string) ($payload['descricao'] ?? '');
                $codigo = isset($payload['title']) ? (string) $payload['title'] : null;
                $criado = livro_digital::importar_rascunho($draft, (int) $USER->id, $nome, $descricao, $codigo);
                resposta::auditar(
                    'livro_importar',
                    'livro_digital',
                    (int) $criado['id'],
                    'Conteúdo importado: ' . $criado['nome'],
                    [
                    'filename' => $criado['filename'] ?? '',
                    'capitulos' => $criado['capitulos'] ?? 0,
                    ]
                );
                resposta::enviar(['ok' => true, 'livro' => $criado]);
                return true;

            case 'livro_salvar':
                $idsalvo = livro_digital::salvar_metadados($payload, (int) $USER->id);
                resposta::auditar(
                    'livro_salvar',
                    'livro_digital',
                    $idsalvo,
                    'Metadados do conteúdo atualizados',
                    [
                    'nome' => (string) ($payload['nome'] ?? ''),
                    ]
                );
                resposta::enviar(['ok' => true, 'id' => $idsalvo, 'livro' => livro_digital::detalhar($idsalvo)]);
                return true;

            case 'livro_relacoes_salvar':
                $capid = (int) ($payload['capituloid'] ?? 0);
                $relacoes = $payload['relacoes'] ?? [];
                if (!is_array($relacoes)) {
                    $relacoes = [];
                }
                $caps = livro_digital::salvar_relacoes($capid, $relacoes, (int) $USER->id);
                $salvo = null;
                foreach ($caps as $cap) {
                    if ((int) $cap['id'] === $capid) {
                        $salvo = $cap;
                        break;
                    }
                }
                resposta::auditar(
                    'livro_relacoes_salvar',
                    'livro_digital',
                    $capid,
                    'Relações de capítulo com itens curriculares atualizadas',
                    [
                    'conteudos' => count($salvo['conteudos'] ?? []),
                    'unidades' => count($salvo['unidades'] ?? []),
                    'ementas' => count($salvo['ementas'] ?? []),
                    'avaliacoes' => count($salvo['avaliacoes'] ?? []),
                    ]
                );
                resposta::enviar(['ok' => true, 'capitulos' => $caps]);
                return true;

            case 'livro_selecao_salvar':
                $salvaselecao = livro_digital::salvar_selecao($payload, (int) $USER->id);
                // A trilha não copia o título nem o trecho: são conteúdo do usuário
                // e podem carregar dado pessoal (§10).
                resposta::auditar(
                    'livro_selecao_salvar',
                    'livro_selecao',
                    (int) $salvaselecao['id'],
                    'Seleção de texto criada',
                    [
                    'livroid' => (int) ($payload['livroid'] ?? 0),
                    'inicio' => (int) ($payload['inicio'] ?? 0),
                    'fim' => (int) ($payload['fim'] ?? 0),
                    ]
                );
                resposta::enviar(['ok' => true] + $salvaselecao);
                return true;

            case 'livro_selecao_relacoes_salvar':
                $selecaorel = (int) ($payload['selecaoid'] ?? 0);
                $relacoesselecao = $payload['relacoes'] ?? [];
                if (!is_array($relacoesselecao)) {
                    $relacoesselecao = [];
                }
                $selecoesatualizadas = livro_digital::salvar_relacoes_selecao(
                    $selecaorel,
                    $relacoesselecao,
                    (int) $USER->id
                );
                $alvoselecao = null;
                foreach ($selecoesatualizadas as $selecao) {
                    if ((int) $selecao['id'] === $selecaorel) {
                        $alvoselecao = $selecao;
                        break;
                    }
                }
                resposta::auditar(
                    'livro_selecao_relacoes_salvar',
                    'livro_selecao',
                    $selecaorel,
                    'Relações da seleção de texto com itens curriculares atualizadas',
                    [
                    'conteudos' => count($alvoselecao['conteudos'] ?? []),
                    'unidades' => count($alvoselecao['unidades'] ?? []),
                    'ementas' => count($alvoselecao['ementas'] ?? []),
                    'avaliacoes' => count($alvoselecao['avaliacoes'] ?? []),
                    ]
                );
                resposta::enviar(['ok' => true, 'selecoes' => $selecoesatualizadas]);
                return true;

            case 'livro_selecao_excluir':
                $idselecao = (int) ($payload['id'] ?? 0);
                $livroselecao = livro_digital::excluir_selecao($idselecao, (int) $USER->id);
                resposta::auditar(
                    'livro_selecao_excluir',
                    'livro_selecao',
                    $idselecao,
                    'Seleção de texto excluída',
                    ['livroid' => $livroselecao]
                );
                resposta::enviar(['ok' => true, 'id' => $idselecao,
                    'selecoes' => livro_digital::selecoes_do_livro($livroselecao)]);
                return true;

            case 'livro_excluir':
                $idex = (int) ($payload['id'] ?? 0);
                livro_digital::excluir($idex, (int) $USER->id);
                resposta::auditar('livro_excluir', 'livro_digital', $idex, 'Conteúdo excluído', []);
                resposta::enviar(['ok' => true, 'id' => $idex]);
                return true;

            case 'unidade_excluir':
                $campounidadeexcluido = (string) ($payload['entidade'] ?? '');
                if (
                    !in_array(
                        $campounidadeexcluido,
                        [unidades::TIPO, unidades::UNIDADE, unidades::EMENTA, unidades::ELEMENTO],
                        true
                    )
                ) {
                    $campounidadeexcluido = unidades::TIPO;
                }
                $idunidadeexcluido = (int) ($payload['id'] ?? 0);
                unidades::excluir($campounidadeexcluido, $idunidadeexcluido, (int) $USER->id);
                resposta::auditar(
                    'unidade_excluir',
                    $campounidadeexcluido,
                    $idunidadeexcluido,
                    'Exclusão de ' . $campounidadeexcluido . ' #' . $idunidadeexcluido . '.'
                );
                resposta::enviar(['ok' => true]);
                return true;

            case 'unidade_excluir_elementos':
                // Exclusão em lote: a trilha guarda uma linha para o lote, com a
                // contagem, como na importação de CSV (§10). `ids` vazio exclui todos.
                $excluidoselementos = unidades::excluir_elementos(
                    (int) $USER->id,
                    is_array($payload['ids'] ?? null) ? $payload['ids'] : []
                );
                resposta::auditar(
                    'unidade_excluir_elementos',
                    unidades::ELEMENTO,
                    0,
                    'Exclusão em massa de ' . $excluidoselementos . ' conteúdo(s) curricular(es).',
                    ['excluidos' => $excluidoselementos]
                );
                resposta::enviar(['ok' => true, 'excluidos' => $excluidoselementos]);
                return true;

            case 'curriculo_listar':
                // Todas as listas do fluxo do currículo de uma vez: alimenta dropdowns e Cadastrados.
                resposta::enviar(['ok' => true] + curriculos::listar());
                return true;

            case 'curriculo_proximo_codigo':
                resposta::enviar(['ok' => true, 'codigo' => curriculos::proximo_codigo(
                    (string) ($payload['campo'] ?? curriculos::MODULO)
                )]);
                return true;

            case 'curriculo_quizzes':
                // Só os quizzes dos cursos vinculados às unidades didáticas escolhidas (§16).
                resposta::enviar(['ok' => true, 'quizzes' => curriculos::quizzes_das_unidades(
                    is_array($payload['unidadecurricularids'] ?? null) ? $payload['unidadecurricularids'] : []
                )]);
                return true;

            case 'curriculo_avaliacao_projetos':
                // Cascata da Nova avaliação: projeto → currículos herdados do vínculo do curso.
                resposta::enviar(['ok' => true, 'projetos' => curriculos::projetos_do_vinculo()]);
                return true;

            case 'curriculo_ementas_unidades':
                // Ementas das unidades escolhidas: contexto da avaliação (§16).
                resposta::enviar(['ok' => true, 'ementas' => curriculos::ementas_das_unidades(
                    is_array($payload['unidadecurricularids'] ?? null) ? $payload['unidadecurricularids'] : []
                )]);
                return true;

            case 'curriculo_salvar':
                $entidadecurriculo = (string) ($payload['entidade'] ?? '');
                if ($entidadecurriculo === curriculos::PERIODO) {
                    $idcurriculo = curriculos::salvar_periodo($payload, (int) $USER->id);
                } else if ($entidadecurriculo === curriculos::CAMPO_CURRICULAR) {
                    $idcurriculo = curriculos::salvar_campo_curricular($payload, (int) $USER->id);
                } else if ($entidadecurriculo === curriculos::CURRICULO) {
                    $idcurriculo = curriculos::salvar_curriculo($payload, (int) $USER->id);
                } else if ($entidadecurriculo === curriculos::AVALIACAO_TIPO) {
                    $idcurriculo = curriculos::salvar_avaliacao_tipo($payload, (int) $USER->id);
                } else if ($entidadecurriculo === curriculos::AVALIACAO) {
                    $idcurriculo = curriculos::salvar_avaliacao($payload, (int) $USER->id);
                } else {
                    $entidadecurriculo = curriculos::MODULO;
                    $idcurriculo = curriculos::salvar_modulo($payload, (int) $USER->id);
                }
                resposta::auditar(
                    'curriculo_salvar',
                    auditoria::entidade('curriculo', $entidadecurriculo),
                    $idcurriculo,
                    ucfirst($entidadecurriculo) . ' do currículo salvo: ' . (string) ($payload['title'] ?? ''),
                    $payload
                );
                resposta::enviar(['ok' => true, 'id' => $idcurriculo]);
                return true;

            case 'curriculo_excluir':
                $entidadecurriculoexcluida = (string) ($payload['entidade'] ?? '');
                $idcurriculoexcluido = (int) ($payload['id'] ?? 0);
                curriculos::excluir($entidadecurriculoexcluida, $idcurriculoexcluido, (int) $USER->id);
                resposta::auditar(
                    'curriculo_excluir',
                    auditoria::entidade('curriculo', $entidadecurriculoexcluida),
                    $idcurriculoexcluido,
                    'Exclusão de ' . $entidadecurriculoexcluida . ' do currículo #' . $idcurriculoexcluido . '.'
                );
                resposta::enviar(['ok' => true]);
                return true;

            case 'curriculo_vinculos_salvar':
                $idcurriculovinculo = (int) ($payload['curriculoid'] ?? 0);
                $totalvinculos = curriculos::salvar_vinculos(
                    $idcurriculovinculo,
                    is_array($payload['vinculos'] ?? null) ? $payload['vinculos'] : [],
                    (int) $USER->id
                );
                resposta::auditar(
                    'curriculo_vinculos_salvar',
                    'curriculo',
                    $idcurriculovinculo,
                    'Vínculos do currículo #' . $idcurriculovinculo . ' salvos: ' . $totalvinculos . ' unidade(s).',
                    [
                    'curriculoid' => $idcurriculovinculo,
                    'vinculos' => $totalvinculos,
                    ]
                );
                resposta::enviar(['ok' => true, 'vinculos' => $totalvinculos]);
                return true;

            case 'curriculo_prerequisitos_salvar':
                // O pré-requisito é da unidade didática vinculada ao currículo, não do currículo.
                $idvinculoprerequisito = (int) ($payload['vinculoid'] ?? 0);
                $prerequisitoids = is_array($payload['prerequisitoids'] ?? null) ? $payload['prerequisitoids'] : [];
                curriculos::salvar_prerequisitos($idvinculoprerequisito, $prerequisitoids, (int) $USER->id);
                resposta::auditar(
                    'curriculo_prerequisitos_salvar',
                    auditoria::entidade('curriculo', 'vinculo'),
                    $idvinculoprerequisito,
                    'Pré-requisitos da unidade didática do vínculo #' . $idvinculoprerequisito . ' salvos.',
                    [
                    'vinculoid' => $idvinculoprerequisito,
                    'prerequisitoids' => $prerequisitoids,
                    ]
                );
                resposta::enviar(['ok' => true]);
                return true;

            case 'projeto_listar':
                resposta::enviar(['ok' => true] + projetos::listar());
                return true;

            case 'projeto_proximo_codigo':
                resposta::enviar(['ok' => true, 'codigo' => projetos::proximo_codigo()]);
                return true;

            case 'projeto_salvar':
                $idprojeto = projetos::salvar_projeto($payload, (int) $USER->id);
                resposta::auditar(
                    'projeto_salvar',
                    projetos::PROJETO,
                    $idprojeto,
                    'Projeto pedagógico salvo: ' . (string) ($payload['title'] ?? ''),
                    $payload
                );
                resposta::enviar(['ok' => true, 'id' => $idprojeto]);
                return true;

            case 'projeto_excluir':
                $idprojetoexcluido = (int) ($payload['id'] ?? 0);
                projetos::excluir($idprojetoexcluido, (int) $USER->id);
                resposta::auditar(
                    'projeto_excluir',
                    projetos::PROJETO,
                    $idprojetoexcluido,
                    'Exclusão de projeto pedagógico #' . $idprojetoexcluido . '.'
                );
                resposta::enviar(['ok' => true]);
                return true;

            case 'curso_listar':
                resposta::enviar(['ok' => true] + cursos::listar());
                return true;

            case 'curso_grade':
                resposta::enviar(['ok' => true] + cursos::grade(
                    (int) ($payload['cursoid'] ?? 0),
                    (int) ($payload['projetoid'] ?? 0),
                    (int) ($payload['curriculoid'] ?? 0)
                ));
                return true;

            case 'nivel_complexidade_listar':
                // Os cursos alimentam o seletor; os registros, a lista embutida no Novo.
                resposta::enviar(['ok' => true,
                'cursos' => niveis_complexidade::cursos(),
                'registros' => niveis_complexidade::listar()]);
                return true;

            case 'nivel_complexidade_unidades':
                resposta::enviar(['ok' => true, 'unidades' => niveis_complexidade::unidades_do_curso(
                    (int) ($payload['cursoid'] ?? 0)
                )]);
                return true;

            case 'nivel_complexidade_ementas':
                // Ementas da unidade clicada, cada uma com os conteúdos curriculares.
                resposta::enviar(['ok' => true, 'ementas' => niveis_complexidade::ementas_da_unidade(
                    (int) ($payload['unidadeid'] ?? 0)
                )]);
                return true;

            case 'nivel_complexidade_detalhar':
                resposta::enviar(['ok' => true, 'registro' => niveis_complexidade::detalhar(
                    (int) ($payload['id'] ?? 0)
                )]);
                return true;

            case 'nivel_complexidade_proximo_codigo':
                resposta::enviar(['ok' => true, 'codigo' => niveis_complexidade::proximo_codigo()]);
                return true;

            case 'nivel_complexidade_salvar':
                $idnivel = niveis_complexidade::salvar($payload, (int) $USER->id);
                $registronivel = niveis_complexidade::detalhar($idnivel);
                // A trilha leva a ordem e os níveis (ids), não nomes.
                resposta::auditar(
                    'nivel_complexidade_salvar',
                    'nivel_complexidade',
                    $idnivel,
                    'Nível de complexidade salvo: ' . $registronivel['title'],
                    [
                    'title' => $registronivel['title'],
                    'cursoid' => $registronivel['cursoid'],
                    'itens' => array_map(static fn(array $item): array => [
                        'unidadeid' => $item['unidadeid'],
                        'nivel' => $item['nivel'],
                        'ementas' => array_map(static fn(array $ementa): array => [
                            'ementaid' => $ementa['ementaid'],
                            'nivel' => $ementa['nivel'],
                            'conteudos' => array_map(static fn(array $conteudo): array => [
                                'conteudoid' => $conteudo['conteudoid'],
                                'nivel' => $conteudo['nivel'],
                            ], $ementa['conteudos']),
                        ], $item['ementas']),
                    ], $registronivel['itens']),
                    ]
                );
                resposta::enviar(['ok' => true, 'id' => $idnivel, 'registro' => $registronivel]);
                return true;

            case 'nivel_complexidade_excluir':
                $idnivelexcluido = (int) ($payload['id'] ?? 0);
                niveis_complexidade::excluir($idnivelexcluido);
                resposta::auditar(
                    'nivel_complexidade_excluir',
                    'nivel_complexidade',
                    $idnivelexcluido,
                    'Exclusão do nível de complexidade #' . $idnivelexcluido . '.'
                );
                resposta::enviar(['ok' => true]);
                return true;

            case 'curso_proximo_codigo':
                $campoproximocodigocurso = (string) ($payload['campo'] ?? '');
                if (!in_array($campoproximocodigocurso, [cursos::TIPO, cursos::CURSO, cursos::VINCULO], true)) {
                    $campoproximocodigocurso = cursos::TIPO;
                }
                resposta::enviar(['ok' => true,
                'codigo' => cursos::proximo_codigo($campoproximocodigocurso)]);
                return true;

            case 'curso_salvar':
                $entidadecurso = ($payload['entidade'] ?? '') === cursos::CURSO ? cursos::CURSO : cursos::TIPO;
                $idcurso = $entidadecurso === cursos::CURSO
                ? cursos::salvar_curso($payload, (int) $USER->id)
                : cursos::salvar_tipo($payload, (int) $USER->id);
                resposta::auditar(
                    'curso_salvar',
                    $entidadecurso,
                    $idcurso,
                    ucfirst($entidadecurso) . ' salvo: ' . (string) ($payload['title'] ?? ''),
                    $payload
                );
                resposta::enviar(['ok' => true, 'id' => $idcurso]);
                return true;

            case 'curso_excluir':
                $entidadecursoexcluida = in_array($payload['entidade'] ?? '', [cursos::CURSO, cursos::VINCULO], true)
                ? (string) $payload['entidade'] : cursos::TIPO;
                $idcursoexcluido = (int) ($payload['id'] ?? 0);
                cursos::excluir($entidadecursoexcluida, $idcursoexcluido, (int) $USER->id);
                resposta::auditar(
                    'curso_excluir',
                    $entidadecursoexcluida,
                    $idcursoexcluido,
                    'Exclusão de ' . $entidadecursoexcluida . ' #' . $idcursoexcluido . '.'
                );
                resposta::enviar(['ok' => true]);
                return true;

            case 'curso_vinculo_salvar':
                $idcursovinculo = cursos::salvar_vinculo($payload, (int) $USER->id);
                resposta::auditar(
                    'curso_vinculo_salvar',
                    cursos::VINCULO,
                    $idcursovinculo,
                    'Vínculo do curso acadêmico salvo: curso #' . (int) ($payload['cursoid'] ?? 0)
                    . ', projeto #' . (int) ($payload['projetoid'] ?? 0) . '.',
                    [
                    'cursoid' => (int) ($payload['cursoid'] ?? 0),
                    'projetoid' => (int) ($payload['projetoid'] ?? 0),
                    'curriculoid' => (int) ($payload['curriculoid'] ?? 0),
                    'perfilid' => (int) ($payload['perfilid'] ?? 0),
                    ]
                );
                resposta::enviar(['ok' => true, 'id' => $idcursovinculo]);
                return true;

            case 'curso_vinculo_excluir':
                $idcursovinculoexcluido = (int) ($payload['id'] ?? 0);
                cursos::excluir(cursos::VINCULO, $idcursovinculoexcluido, (int) $USER->id);
                resposta::auditar(
                    'curso_vinculo_excluir',
                    cursos::VINCULO,
                    $idcursovinculoexcluido,
                    'Exclusão de vínculo do curso acadêmico #' . $idcursovinculoexcluido . '.'
                );
                resposta::enviar(['ok' => true]);
                return true;

            case 'avaliacao_aprendizagem_cursos':
                resposta::enviar(['ok' => true, 'cursos' => avaliacao_aprendizagem::cursos()]);
                return true;

            case 'avaliacao_aprendizagem_livros':
                resposta::enviar(['ok' => true, 'livros' => avaliacao_aprendizagem::listar_livros()]);
                return true;

            case 'avaliacao_aprendizagem_projetos':
                resposta::enviar(['ok' => true, 'projetos' => avaliacao_aprendizagem::projetos(
                    (int) ($payload['cursoid'] ?? 0)
                )]);
                return true;

            case 'avaliacao_aprendizagem_curriculos':
                resposta::enviar(['ok' => true, 'curriculos' => avaliacao_aprendizagem::curriculos(
                    (int) ($payload['cursoid'] ?? 0),
                    (int) ($payload['projetoid'] ?? 0)
                )]);
                return true;

            case 'avaliacao_aprendizagem_unidades':
                resposta::enviar(['ok' => true, 'unidades' => avaliacao_aprendizagem::unidades(
                    (int) ($payload['curriculoid'] ?? 0)
                )]);
                return true;

            case 'avaliacao_aprendizagem_ementas':
                resposta::enviar(['ok' => true, 'ementas' => avaliacao_aprendizagem::ementas(
                    (int) ($payload['unidadecurricularid'] ?? 0)
                )]);
                return true;

            case 'avaliacao_aprendizagem_cursos_moodle':
                resposta::enviar(['ok' => true, 'cursos' => avaliacao_aprendizagem::cursos_moodle(
                    (int) ($payload['curriculoid'] ?? 0),
                    (int) ($payload['unidadecurricularid'] ?? 0)
                )]);
                return true;

            case 'avaliacao_aprendizagem_estudantes':
                resposta::enviar(['ok' => true, 'estudantes' => avaliacao_aprendizagem::estudantes(
                    (int) ($payload['cursoid'] ?? 0),
                    (int) ($payload['projetoid'] ?? 0),
                    (int) ($payload['curriculoid'] ?? 0),
                    (int) ($payload['unidadecurricularid'] ?? 0),
                    (int) ($payload['courseid'] ?? 0)
                )]);
                return true;

            case 'avaliacao_aprendizagem_avaliacoes':
                resposta::enviar(['ok' => true, 'avaliacoes' => avaliacao_aprendizagem::avaliacoes(
                    (int) ($payload['unidadecurricularid'] ?? 0)
                )]);
                return true;

            case 'avaliacao_aprendizagem_avaliacoes_curso':
                // Herança do curso: as avaliações das unidades dos currículos do vínculo.
                resposta::enviar(['ok' => true, 'avaliacoes' => avaliacao_aprendizagem::avaliacoes_do_curso(
                    (int) ($payload['cursoid'] ?? 0)
                )]);
                return true;

            case 'avaliacao_aprendizagem_quizzes':
                resposta::enviar(['ok' => true, 'quizzes' => avaliacao_aprendizagem::quizzes(
                    (int) ($payload['courseid'] ?? 0)
                )]);
                return true;

            case 'avaliacao_aprendizagem_notas':
                $unidadenotas = (int) ($payload['unidadecurricularid'] ?? 0);
                $avaliacaonotas = (int) ($payload['avaliacaoid'] ?? 0);
                $ementaidsnotas = is_array($payload['ementaids'] ?? null) ? $payload['ementaids'] : [];
                resposta::enviar([
                'ok' => true,
                'notas' => (object) avaliacao_aprendizagem::notas($unidadenotas, $avaliacaonotas, $ementaidsnotas),
                'quizzes' => (object) avaliacao_aprendizagem::quizzes_das_colunas(
                    $unidadenotas,
                    $avaliacaonotas,
                    $ementaidsnotas
                ),
                ]);
                return true;

            case 'avaliacao_aprendizagem_campos_criar':
                $unidadecampos = (int) ($payload['unidadecurricularid'] ?? 0);
                $avaliacaocampos = (int) ($payload['avaliacaoid'] ?? 0);
                $ementaidscampos = is_array($payload['ementaids'] ?? null) ? $payload['ementaids'] : [];
                $estudantescampos = is_array($payload['userids'] ?? null) ? $payload['userids'] : [];
                $quizcampos = (int) ($payload['quizid'] ?? 0);
                $camposcriados = avaliacao_aprendizagem::criar_campos(
                    $unidadecampos,
                    $avaliacaocampos,
                    $ementaidscampos,
                    $estudantescampos,
                    (int) $USER->id,
                    $quizcampos
                );
                resposta::auditar(
                    'avaliacao_campos_criar',
                    avaliacao_aprendizagem::ENTIDADE,
                    $unidadecampos,
                    'Campos de nota criados para ' . $camposcriados['criados'] . ' estudante(s).',
                    [
                    'unidadecurricularid' => $unidadecampos,
                    'avaliacaoid' => $avaliacaocampos,
                    'ementaids' => $ementaidscampos,
                    'quizid' => $quizcampos,
                    'criados' => $camposcriados['criados'],
                    'estudantes' => count($estudantescampos),
                    ]
                );
                resposta::enviar([
                    'ok' => true,
                    'criados' => $camposcriados['criados'],
                    'notas' => (object) $camposcriados['notas'],
                    'quizzes' => (object) $camposcriados['quizzes'],
                ]);
                return true;

            case 'avaliacao_aprendizagem_nota_salvar':
                $unidadenotasalva = (int) ($payload['unidadecurricularid'] ?? 0);
                $avaliacaonotasalva = (int) ($payload['avaliacaoid'] ?? 0);
                $ementanotasalva = (int) ($payload['ementaid'] ?? 0);
                $estudantenota = (int) ($payload['userid'] ?? 0);
                $quiznotasalva = (int) ($payload['quizid'] ?? 0);
                $notasalva = avaliacao_aprendizagem::salvar_nota(
                    $unidadenotasalva,
                    $avaliacaonotasalva,
                    $ementanotasalva,
                    $estudantenota,
                    $payload['nota'] ?? '',
                    (int) $USER->id,
                    $quiznotasalva
                );
                resposta::auditar(
                    'avaliacao_nota_salvar',
                    avaliacao_aprendizagem::ENTIDADE,
                    $unidadenotasalva,
                    'Nota lançada para o estudante #' . $estudantenota . '.',
                    [
                    'unidadecurricularid' => $unidadenotasalva,
                    'avaliacaoid' => $avaliacaonotasalva,
                    'ementaid' => $ementanotasalva,
                    'userid' => $estudantenota,
                    'nota' => $notasalva['nota'],
                    'quizid' => $quiznotasalva,
                    ]
                );
                resposta::enviar(['ok' => true, 'id' => $notasalva['id'], 'nota' => $notasalva['nota']]);
                return true;

            case 'avaliacao_aprendizagem_replicar':
                $unidadereplica = (int) ($payload['unidadecurricularid'] ?? 0);
                $avaliacaoreplica = (int) ($payload['avaliacaoid'] ?? 0);
                $ementaidsreplica = is_array($payload['ementaids'] ?? null) ? $payload['ementaids'] : [];
                $quizreplica = (int) ($payload['quizid'] ?? 0);
                $replica = avaliacao_aprendizagem::replicar(
                    $unidadereplica,
                    $avaliacaoreplica,
                    $ementaidsreplica,
                    (int) ($payload['courseid'] ?? 0),
                    $quizreplica,
                    (int) $USER->id
                );
                resposta::auditar(
                    'avaliacao_replicar',
                    avaliacao_aprendizagem::ENTIDADE,
                    $unidadereplica,
                    'Notas replicadas do livro de notas: ' . $replica['atualizados'] . ' estudante(s).',
                    [
                    'unidadecurricularid' => $unidadereplica,
                    'avaliacaoid' => $avaliacaoreplica,
                    'ementaids' => $ementaidsreplica,
                    'quizid' => $quizreplica,
                    'atualizados' => $replica['atualizados'],
                    'semnota' => $replica['semnota'],
                    ]
                );
                resposta::enviar([
                    'ok' => true,
                    'atualizados' => $replica['atualizados'],
                    'semnota' => $replica['semnota'],
                    'notas' => (object) $replica['notas'],
                ]);
                return true;

            case 'avaliacao_aprendizagem_livro':
                resposta::enviar(['ok' => true] + avaliacao_aprendizagem::livro(
                    (int) ($payload['cursoid'] ?? 0),
                    (int) ($payload['projetoid'] ?? 0),
                    (int) ($payload['curriculoid'] ?? 0),
                    (int) ($payload['unidadecurricularid'] ?? 0)
                ));
                return true;

            case 'avaliacao_aprendizagem_livro_salvar':
                $unidadelivro = (int) ($payload['unidadecurricularid'] ?? 0);
                $linhaslivro = is_array($payload['linhas'] ?? null) ? $payload['linhas'] : [];
                $livrosalvo = avaliacao_aprendizagem::salvar_livro(
                    (int) ($payload['cursoid'] ?? 0),
                    (int) ($payload['projetoid'] ?? 0),
                    (int) ($payload['curriculoid'] ?? 0),
                    $unidadelivro,
                    $linhaslivro,
                    (int) $USER->id
                );
                resposta::auditar(
                    'avaliacao_livro_salvar',
                    avaliacao_aprendizagem::ENTIDADE,
                    $unidadelivro,
                    'Livro de notas da unidade #' . $unidadelivro . ': ' . $livrosalvo['gravadas'] . ' nota(s).',
                    [
                    'unidadecurricularid' => $unidadelivro,
                    'gravadas' => $livrosalvo['gravadas'],
                    'alunos' => $livrosalvo['alunos'],
                    'avaliacoes' => $livrosalvo['avaliacoes'],
                    ]
                );
                resposta::enviar(['ok' => true] + $livrosalvo);
                return true;

            case 'avaliacao_aprendizagem_livro_excluir':
                $unidadeslivroexcluir = is_array($payload['ids'] ?? null)
                ? $payload['ids'] : [(int) ($payload['unidadecurricularid'] ?? 0)];
                $livrosexcluidos = avaliacao_aprendizagem::excluir_livros($unidadeslivroexcluir);
                resposta::auditar(
                    'avaliacao_livro_excluir',
                    avaliacao_aprendizagem::ENTIDADE,
                    0,
                    'Livros de notas excluídos: ' . $livrosexcluidos['livros'] . ' livro(s), '
                    . $livrosexcluidos['notas'] . ' nota(s).',
                    [
                    'unidadeids' => array_values(array_map('intval', $unidadeslivroexcluir)),
                    'livros' => $livrosexcluidos['livros'],
                    'notas' => $livrosexcluidos['notas'],
                    ]
                );
                resposta::enviar(['ok' => true] + $livrosexcluidos);
                return true;

            case 'neuro_unidades':
                resposta::enviar(['ok' => true, 'unidades' => neuro_atividades::unidades()]);
                return true;

            case 'neuro_cursos':
                resposta::enviar(['ok' => true, 'cursos' => neuro_atividades::cursos(
                    (int) ($payload['unidadecurricularid'] ?? 0)
                )]);
                return true;

            case 'neuro_quizzes':
                resposta::enviar(['ok' => true, 'quizzes' => neuro_atividades::quizzes(
                    (int) ($payload['courseid'] ?? 0)
                )]);
                return true;

            case 'neuro_lessons':
                resposta::enviar(['ok' => true, 'lessons' => neuro_atividades::lessons(
                    (int) ($payload['courseid'] ?? 0)
                )]);
                return true;

            case 'neuro_atividade_listar':
                resposta::enviar(['ok' => true, 'atividades' => neuro_atividades::listar()]);
                return true;

            case 'neuro_atividade_salvar':
                $salvaneuro = neuro_atividades::salvar($payload, (int) $USER->id);
                resposta::auditar(
                    'neuro_atividade_salvar',
                    neuro_atividades::ENTIDADE,
                    $salvaneuro['id'],
                    'Atividades especializadas gravadas para a unidade #'
                    . (int) ($payload['unidadecurricularid'] ?? 0) . '.',
                    [
                        'unidadecurricularid' => (int) ($payload['unidadecurricularid'] ?? 0),
                        'courseid' => (int) ($payload['courseid'] ?? 0),
                        'quizzes' => count($salvaneuro['registro']['quizids']),
                        'lessons' => count($salvaneuro['registro']['lessonids']),
                    ]
                );
                resposta::enviar(['ok' => true, 'registro' => $salvaneuro['registro']]);
                return true;

            case 'neuro_atividade_excluir':
                $idneuroexcluido = (int) ($payload['id'] ?? 0);
                neuro_atividades::excluir($idneuroexcluido);
                resposta::auditar(
                    'neuro_atividade_excluir',
                    neuro_atividades::ENTIDADE,
                    $idneuroexcluido,
                    'Exclusão de atividades especializadas #' . $idneuroexcluido . '.'
                );
                resposta::enviar(['ok' => true]);
                return true;
        }

        return false;
    }
}
