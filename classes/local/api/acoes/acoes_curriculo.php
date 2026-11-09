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
        $entidadeCsv = (string) ($payload['entidade'] ?? '');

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
            $campoDetalheUnidade = (string) ($payload['entidade'] ?? '');
            if (!in_array($campoDetalheUnidade,
                    [unidades::TIPO, unidades::UNIDADE, unidades::EMENTA, unidades::ELEMENTO], true)) {
                $campoDetalheUnidade = unidades::TIPO;
            }
            resposta::enviar(['ok' => true,
                'registro' => unidades::detalhar($campoDetalheUnidade, (int) ($payload['id'] ?? 0))]);
            return true;

        case 'unidade_proximo_codigo':
            resposta::enviar(['ok' => true, 'codigo' => unidades::proximo_codigo(
                (string) ($payload['campo'] ?? unidades::TIPO)
            )]);
            return true;

        case 'unidade_salvar':
            $campoUnidade = (string) ($payload['entidade'] ?? '');
            if (!in_array($campoUnidade,
                    [unidades::TIPO, unidades::UNIDADE, unidades::EMENTA, unidades::ELEMENTO], true)) {
                $campoUnidade = unidades::TIPO;
            }
            if ($campoUnidade === unidades::UNIDADE) {
                $idUnidade = unidades::salvar_unidade($payload, (int) $USER->id);
            } else if ($campoUnidade === unidades::EMENTA) {
                $idUnidade = unidades::salvar_ementa($payload, (int) $USER->id);
            } else if ($campoUnidade === unidades::ELEMENTO) {
                $idUnidade = unidades::salvar_elemento($payload, (int) $USER->id);
            } else {
                $idUnidade = unidades::salvar_tipo($payload, (int) $USER->id);
            }
            resposta::auditar('unidade_salvar', $campoUnidade, $idUnidade,
                ucfirst($campoUnidade) . ' salvo: ' . (string) ($payload['title'] ?? ''), $payload);
            resposta::enviar(['ok' => true, 'id' => $idUnidade]);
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
                    $primeiraUnidade = (int) ($criados['unidades'][0]['id'] ?? 0);
                    // A trilha usa a mesma entidade da gravação manual ('unidade'),
                    // para o detalhe da unidade didática mostrar a importação junto
                    // do histórico.
                    resposta::auditar('unidade_arquivo_importar', unidades::UNIDADE, $primeiraUnidade,
                        'Importação do plano de unidade didática ' . $criados['arquivo']
                            . ': ' . count($criados['unidades']) . ' unidade(s), '
                            . $criados['ementas'] . ' ementa(s), '
                            . $criados['conteudos'] . ' conteúdo(s).', [
                                'arquivo' => $criados['arquivo'],
                                'unidades' => $criados['unidades'],
                                'ementas' => $criados['ementas'],
                                'conteudos' => $criados['conteudos'],
                                'ignorados' => $criados['ignorados'],
                            ]);
                },
                $mapeamentos
            );
            resposta::enviar(['ok' => true] + $importado);
            return true;

        case 'livro_listar':
            resposta::enviar(['ok' => true, 'livros' => livro_digital::listar()]);
            return true;

        case 'livro_detalhar':
            $idLivro = (int) ($payload['id'] ?? 0);
            resposta::enviar(['ok' => true, 'livro' => livro_digital::detalhar($idLivro)]);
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
            resposta::auditar('livro_importar', 'livro_digital', (int) $criado['id'],
                'Conteúdo importado: ' . $criado['nome'], [
                    'filename' => $criado['filename'] ?? '',
                    'capitulos' => $criado['capitulos'] ?? 0,
                ]);
            resposta::enviar(['ok' => true, 'livro' => $criado]);
            return true;

        case 'livro_salvar':
            $idSalvo = livro_digital::salvar_metadados($payload, (int) $USER->id);
            resposta::auditar('livro_salvar', 'livro_digital', $idSalvo,
                'Metadados do conteúdo atualizados', [
                    'nome' => (string) ($payload['nome'] ?? ''),
                ]);
            resposta::enviar(['ok' => true, 'id' => $idSalvo, 'livro' => livro_digital::detalhar($idSalvo)]);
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
            resposta::auditar('livro_relacoes_salvar', 'livro_digital', $capid,
                'Relações de capítulo com itens curriculares atualizadas', [
                    'conteudos' => count($salvo['conteudos'] ?? []),
                    'unidades' => count($salvo['unidades'] ?? []),
                    'ementas' => count($salvo['ementas'] ?? []),
                    'avaliacoes' => count($salvo['avaliacoes'] ?? []),
                ]);
            resposta::enviar(['ok' => true, 'capitulos' => $caps]);
            return true;

        case 'livro_selecao_salvar':
            $salvaSelecao = livro_digital::salvar_selecao($payload, (int) $USER->id);
            // A trilha não copia o título nem o trecho: são conteúdo do usuário
            // e podem carregar dado pessoal (§10).
            resposta::auditar('livro_selecao_salvar', 'livro_selecao', (int) $salvaSelecao['id'],
                'Seleção de texto criada', [
                    'livroid' => (int) ($payload['livroid'] ?? 0),
                    'inicio' => (int) ($payload['inicio'] ?? 0),
                    'fim' => (int) ($payload['fim'] ?? 0),
                ]);
            resposta::enviar(['ok' => true] + $salvaSelecao);
            return true;

        case 'livro_selecao_relacoes_salvar':
            $selecaoRel = (int) ($payload['selecaoid'] ?? 0);
            $relacoesSelecao = $payload['relacoes'] ?? [];
            if (!is_array($relacoesSelecao)) {
                $relacoesSelecao = [];
            }
            $selecoesAtualizadas = livro_digital::salvar_relacoes_selecao($selecaoRel,
                $relacoesSelecao, (int) $USER->id);
            $alvoSelecao = null;
            foreach ($selecoesAtualizadas as $selecao) {
                if ((int) $selecao['id'] === $selecaoRel) {
                    $alvoSelecao = $selecao;
                    break;
                }
            }
            resposta::auditar('livro_selecao_relacoes_salvar', 'livro_selecao', $selecaoRel,
                'Relações da seleção de texto com itens curriculares atualizadas', [
                    'conteudos' => count($alvoSelecao['conteudos'] ?? []),
                    'unidades' => count($alvoSelecao['unidades'] ?? []),
                    'ementas' => count($alvoSelecao['ementas'] ?? []),
                    'avaliacoes' => count($alvoSelecao['avaliacoes'] ?? []),
                ]);
            resposta::enviar(['ok' => true, 'selecoes' => $selecoesAtualizadas]);
            return true;

        case 'livro_selecao_excluir':
            $idSelecao = (int) ($payload['id'] ?? 0);
            $livroSelecao = livro_digital::excluir_selecao($idSelecao, (int) $USER->id);
            resposta::auditar('livro_selecao_excluir', 'livro_selecao', $idSelecao,
                'Seleção de texto excluída', ['livroid' => $livroSelecao]);
            resposta::enviar(['ok' => true, 'id' => $idSelecao,
                'selecoes' => livro_digital::selecoes_do_livro($livroSelecao)]);
            return true;

        case 'livro_excluir':
            $idEx = (int) ($payload['id'] ?? 0);
            livro_digital::excluir($idEx, (int) $USER->id);
            resposta::auditar('livro_excluir', 'livro_digital', $idEx, 'Conteúdo excluído', []);
            resposta::enviar(['ok' => true, 'id' => $idEx]);
            return true;

        case 'unidade_excluir':
            $campoUnidadeExcluido = (string) ($payload['entidade'] ?? '');
            if (!in_array($campoUnidadeExcluido,
                    [unidades::TIPO, unidades::UNIDADE, unidades::EMENTA, unidades::ELEMENTO], true)) {
                $campoUnidadeExcluido = unidades::TIPO;
            }
            $idUnidadeExcluido = (int) ($payload['id'] ?? 0);
            unidades::excluir($campoUnidadeExcluido, $idUnidadeExcluido, (int) $USER->id);
            resposta::auditar('unidade_excluir', $campoUnidadeExcluido, $idUnidadeExcluido,
                'Exclusão de ' . $campoUnidadeExcluido . ' #' . $idUnidadeExcluido . '.');
            resposta::enviar(['ok' => true]);
            return true;

        case 'unidade_excluir_elementos':
            // Exclusão em lote: a trilha guarda uma linha para o lote, com a
            // contagem, como na importação de CSV (§10). `ids` vazio exclui todos.
            $excluidosElementos = unidades::excluir_elementos((int) $USER->id,
                is_array($payload['ids'] ?? null) ? $payload['ids'] : []);
            resposta::auditar('unidade_excluir_elementos', unidades::ELEMENTO, 0,
                'Exclusão em massa de ' . $excluidosElementos . ' conteúdo(s) curricular(es).',
                ['excluidos' => $excluidosElementos]);
            resposta::enviar(['ok' => true, 'excluidos' => $excluidosElementos]);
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
            $entidadeCurriculo = (string) ($payload['entidade'] ?? '');
            if ($entidadeCurriculo === curriculos::PERIODO) {
                $idCurriculo = curriculos::salvar_periodo($payload, (int) $USER->id);
            } else if ($entidadeCurriculo === curriculos::CAMPO_CURRICULAR) {
                $idCurriculo = curriculos::salvar_campo_curricular($payload, (int) $USER->id);
            } else if ($entidadeCurriculo === curriculos::CURRICULO) {
                $idCurriculo = curriculos::salvar_curriculo($payload, (int) $USER->id);
            } else if ($entidadeCurriculo === curriculos::AVALIACAO_TIPO) {
                $idCurriculo = curriculos::salvar_avaliacao_tipo($payload, (int) $USER->id);
            } else if ($entidadeCurriculo === curriculos::AVALIACAO) {
                $idCurriculo = curriculos::salvar_avaliacao($payload, (int) $USER->id);
            } else {
                $entidadeCurriculo = curriculos::MODULO;
                $idCurriculo = curriculos::salvar_modulo($payload, (int) $USER->id);
            }
            resposta::auditar('curriculo_salvar',
                auditoria::entidade('curriculo', $entidadeCurriculo), $idCurriculo,
                ucfirst($entidadeCurriculo) . ' do currículo salvo: ' . (string) ($payload['title'] ?? ''), $payload);
            resposta::enviar(['ok' => true, 'id' => $idCurriculo]);
            return true;

        case 'curriculo_excluir':
            $entidadeCurriculoExcluida = (string) ($payload['entidade'] ?? '');
            $idCurriculoExcluido = (int) ($payload['id'] ?? 0);
            curriculos::excluir($entidadeCurriculoExcluida, $idCurriculoExcluido, (int) $USER->id);
            resposta::auditar('curriculo_excluir',
                auditoria::entidade('curriculo', $entidadeCurriculoExcluida), $idCurriculoExcluido,
                'Exclusão de ' . $entidadeCurriculoExcluida . ' do currículo #' . $idCurriculoExcluido . '.');
            resposta::enviar(['ok' => true]);
            return true;

        case 'curriculo_vinculos_salvar':
            $idCurriculoVinculo = (int) ($payload['curriculoid'] ?? 0);
            $totalVinculos = curriculos::salvar_vinculos(
                $idCurriculoVinculo,
                is_array($payload['vinculos'] ?? null) ? $payload['vinculos'] : [],
                (int) $USER->id
            );
            resposta::auditar('curriculo_vinculos_salvar', 'curriculo', $idCurriculoVinculo,
                'Vínculos do currículo #' . $idCurriculoVinculo . ' salvos: ' . $totalVinculos . ' unidade(s).', [
                    'curriculoid' => $idCurriculoVinculo,
                    'vinculos' => $totalVinculos,
                ]);
            resposta::enviar(['ok' => true, 'vinculos' => $totalVinculos]);
            return true;

        case 'curriculo_prerequisitos_salvar':
            // O pré-requisito é da unidade didática vinculada ao currículo, não do currículo.
            $idVinculoPrerequisito = (int) ($payload['vinculoid'] ?? 0);
            $prerequisitoids = is_array($payload['prerequisitoids'] ?? null) ? $payload['prerequisitoids'] : [];
            curriculos::salvar_prerequisitos($idVinculoPrerequisito, $prerequisitoids, (int) $USER->id);
            resposta::auditar('curriculo_prerequisitos_salvar',
                auditoria::entidade('curriculo', 'vinculo'), $idVinculoPrerequisito,
                'Pré-requisitos da unidade didática do vínculo #' . $idVinculoPrerequisito . ' salvos.', [
                    'vinculoid' => $idVinculoPrerequisito,
                    'prerequisitoids' => $prerequisitoids,
                ]);
            resposta::enviar(['ok' => true]);
            return true;

        case 'projeto_listar':
            resposta::enviar(['ok' => true] + projetos::listar());
            return true;

        case 'projeto_proximo_codigo':
            resposta::enviar(['ok' => true, 'codigo' => projetos::proximo_codigo()]);
            return true;

        case 'projeto_salvar':
            $idProjeto = projetos::salvar_projeto($payload, (int) $USER->id);
            resposta::auditar('projeto_salvar', projetos::PROJETO, $idProjeto,
                'Projeto pedagógico salvo: ' . (string) ($payload['title'] ?? ''), $payload);
            resposta::enviar(['ok' => true, 'id' => $idProjeto]);
            return true;

        case 'projeto_excluir':
            $idProjetoExcluido = (int) ($payload['id'] ?? 0);
            projetos::excluir($idProjetoExcluido, (int) $USER->id);
            resposta::auditar('projeto_excluir', projetos::PROJETO, $idProjetoExcluido,
                'Exclusão de projeto pedagógico #' . $idProjetoExcluido . '.');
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

        case 'curso_proximo_codigo':
            $campoProximoCodigoCurso = (string) ($payload['campo'] ?? '');
            if (!in_array($campoProximoCodigoCurso, [cursos::TIPO, cursos::CURSO, cursos::VINCULO], true)) {
                $campoProximoCodigoCurso = cursos::TIPO;
            }
            resposta::enviar(['ok' => true,
                'codigo' => cursos::proximo_codigo($campoProximoCodigoCurso)]);
            return true;

        case 'curso_salvar':
            $entidadeCurso = ($payload['entidade'] ?? '') === cursos::CURSO ? cursos::CURSO : cursos::TIPO;
            $idCurso = $entidadeCurso === cursos::CURSO
                ? cursos::salvar_curso($payload, (int) $USER->id)
                : cursos::salvar_tipo($payload, (int) $USER->id);
            resposta::auditar('curso_salvar', $entidadeCurso, $idCurso,
                ucfirst($entidadeCurso) . ' salvo: ' . (string) ($payload['title'] ?? ''), $payload);
            resposta::enviar(['ok' => true, 'id' => $idCurso]);
            return true;

        case 'curso_excluir':
            $entidadeCursoExcluida = in_array($payload['entidade'] ?? '', [cursos::CURSO, cursos::VINCULO], true)
                ? (string) $payload['entidade'] : cursos::TIPO;
            $idCursoExcluido = (int) ($payload['id'] ?? 0);
            cursos::excluir($entidadeCursoExcluida, $idCursoExcluido, (int) $USER->id);
            resposta::auditar('curso_excluir', $entidadeCursoExcluida, $idCursoExcluido,
                'Exclusão de ' . $entidadeCursoExcluida . ' #' . $idCursoExcluido . '.');
            resposta::enviar(['ok' => true]);
            return true;

        case 'curso_vinculo_salvar':
            $idCursoVinculo = cursos::salvar_vinculo($payload, (int) $USER->id);
            resposta::auditar('curso_vinculo_salvar', cursos::VINCULO, $idCursoVinculo,
                'Vínculo do curso acadêmico salvo: curso #' . (int) ($payload['cursoid'] ?? 0)
                    . ', projeto #' . (int) ($payload['projetoid'] ?? 0) . '.', [
                    'cursoid' => (int) ($payload['cursoid'] ?? 0),
                    'projetoid' => (int) ($payload['projetoid'] ?? 0),
                    'curriculoid' => (int) ($payload['curriculoid'] ?? 0),
                    'perfilid' => (int) ($payload['perfilid'] ?? 0),
                ]);
            resposta::enviar(['ok' => true, 'id' => $idCursoVinculo]);
            return true;

        case 'curso_vinculo_excluir':
            $idCursoVinculoExcluido = (int) ($payload['id'] ?? 0);
            cursos::excluir(cursos::VINCULO, $idCursoVinculoExcluido, (int) $USER->id);
            resposta::auditar('curso_vinculo_excluir', cursos::VINCULO, $idCursoVinculoExcluido,
                'Exclusão de vínculo do curso acadêmico #' . $idCursoVinculoExcluido . '.');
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
            $unidadeNotas = (int) ($payload['unidadecurricularid'] ?? 0);
            $avaliacaoNotas = (int) ($payload['avaliacaoid'] ?? 0);
            $ementaidsNotas = is_array($payload['ementaids'] ?? null) ? $payload['ementaids'] : [];
            resposta::enviar([
                'ok' => true,
                'notas' => (object) avaliacao_aprendizagem::notas($unidadeNotas, $avaliacaoNotas, $ementaidsNotas),
                'quizzes' => (object) avaliacao_aprendizagem::quizzes_das_colunas(
                    $unidadeNotas, $avaliacaoNotas, $ementaidsNotas
                ),
            ]);
            return true;

        case 'avaliacao_aprendizagem_campos_criar':
            $unidadeCampos = (int) ($payload['unidadecurricularid'] ?? 0);
            $avaliacaoCampos = (int) ($payload['avaliacaoid'] ?? 0);
            $ementaidsCampos = is_array($payload['ementaids'] ?? null) ? $payload['ementaids'] : [];
            $estudantesCampos = is_array($payload['userids'] ?? null) ? $payload['userids'] : [];
            $quizCampos = (int) ($payload['quizid'] ?? 0);
            $camposCriados = avaliacao_aprendizagem::criar_campos($unidadeCampos, $avaliacaoCampos,
                $ementaidsCampos, $estudantesCampos, (int) $USER->id, $quizCampos);
            resposta::auditar('avaliacao_campos_criar', avaliacao_aprendizagem::ENTIDADE, $unidadeCampos,
                'Campos de nota criados para ' . $camposCriados['criados'] . ' estudante(s).', [
                    'unidadecurricularid' => $unidadeCampos,
                    'avaliacaoid' => $avaliacaoCampos,
                    'ementaids' => $ementaidsCampos,
                    'quizid' => $quizCampos,
                    'criados' => $camposCriados['criados'],
                    'estudantes' => count($estudantesCampos),
                ]);
            resposta::enviar([
                'ok' => true,
                'criados' => $camposCriados['criados'],
                'notas' => (object) $camposCriados['notas'],
                'quizzes' => (object) $camposCriados['quizzes'],
            ]);
            return true;

        case 'avaliacao_aprendizagem_nota_salvar':
            $unidadeNotaSalva = (int) ($payload['unidadecurricularid'] ?? 0);
            $avaliacaoNotaSalva = (int) ($payload['avaliacaoid'] ?? 0);
            $ementaNotaSalva = (int) ($payload['ementaid'] ?? 0);
            $estudanteNota = (int) ($payload['userid'] ?? 0);
            $quizNotaSalva = (int) ($payload['quizid'] ?? 0);
            $notaSalva = avaliacao_aprendizagem::salvar_nota($unidadeNotaSalva, $avaliacaoNotaSalva,
                $ementaNotaSalva, $estudanteNota, $payload['nota'] ?? '', (int) $USER->id, $quizNotaSalva);
            resposta::auditar('avaliacao_nota_salvar', avaliacao_aprendizagem::ENTIDADE, $unidadeNotaSalva,
                'Nota lançada para o estudante #' . $estudanteNota . '.', [
                    'unidadecurricularid' => $unidadeNotaSalva,
                    'avaliacaoid' => $avaliacaoNotaSalva,
                    'ementaid' => $ementaNotaSalva,
                    'userid' => $estudanteNota,
                    'nota' => $notaSalva['nota'],
                    'quizid' => $quizNotaSalva,
                ]);
            resposta::enviar(['ok' => true, 'id' => $notaSalva['id'], 'nota' => $notaSalva['nota']]);
            return true;

        case 'avaliacao_aprendizagem_replicar':
            $unidadeReplica = (int) ($payload['unidadecurricularid'] ?? 0);
            $avaliacaoReplica = (int) ($payload['avaliacaoid'] ?? 0);
            $ementaidsReplica = is_array($payload['ementaids'] ?? null) ? $payload['ementaids'] : [];
            $quizReplica = (int) ($payload['quizid'] ?? 0);
            $replica = avaliacao_aprendizagem::replicar($unidadeReplica, $avaliacaoReplica, $ementaidsReplica,
                (int) ($payload['courseid'] ?? 0), $quizReplica, (int) $USER->id);
            resposta::auditar('avaliacao_replicar', avaliacao_aprendizagem::ENTIDADE, $unidadeReplica,
                'Notas replicadas do livro de notas: ' . $replica['atualizados'] . ' estudante(s).', [
                    'unidadecurricularid' => $unidadeReplica,
                    'avaliacaoid' => $avaliacaoReplica,
                    'ementaids' => $ementaidsReplica,
                    'quizid' => $quizReplica,
                    'atualizados' => $replica['atualizados'],
                    'semnota' => $replica['semnota'],
                ]);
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
            $unidadeLivro = (int) ($payload['unidadecurricularid'] ?? 0);
            $linhasLivro = is_array($payload['linhas'] ?? null) ? $payload['linhas'] : [];
            $livroSalvo = avaliacao_aprendizagem::salvar_livro(
                (int) ($payload['cursoid'] ?? 0),
                (int) ($payload['projetoid'] ?? 0),
                (int) ($payload['curriculoid'] ?? 0),
                $unidadeLivro,
                $linhasLivro,
                (int) $USER->id
            );
            resposta::auditar('avaliacao_livro_salvar', avaliacao_aprendizagem::ENTIDADE, $unidadeLivro,
                'Livro de notas da unidade #' . $unidadeLivro . ': ' . $livroSalvo['gravadas'] . ' nota(s).', [
                    'unidadecurricularid' => $unidadeLivro,
                    'gravadas' => $livroSalvo['gravadas'],
                    'alunos' => $livroSalvo['alunos'],
                    'avaliacoes' => $livroSalvo['avaliacoes'],
                ]);
            resposta::enviar(['ok' => true] + $livroSalvo);
            return true;

        case 'avaliacao_aprendizagem_livro_excluir':
            $unidadesLivroExcluir = is_array($payload['ids'] ?? null)
                ? $payload['ids'] : [(int) ($payload['unidadecurricularid'] ?? 0)];
            $livrosExcluidos = avaliacao_aprendizagem::excluir_livros($unidadesLivroExcluir);
            resposta::auditar('avaliacao_livro_excluir', avaliacao_aprendizagem::ENTIDADE, 0,
                'Livros de notas excluídos: ' . $livrosExcluidos['livros'] . ' livro(s), '
                . $livrosExcluidos['notas'] . ' nota(s).', [
                    'unidadeids' => array_values(array_map('intval', $unidadesLivroExcluir)),
                    'livros' => $livrosExcluidos['livros'],
                    'notas' => $livrosExcluidos['notas'],
                ]);
            resposta::enviar(['ok' => true] + $livrosExcluidos);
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
            $salvaNeuro = neuro_atividades::salvar($payload, (int) $USER->id);
            resposta::auditar('neuro_atividade_salvar', neuro_atividades::ENTIDADE, $salvaNeuro['id'],
                'Atividades especializadas gravadas para a unidade #'
                    . (int) ($payload['unidadecurricularid'] ?? 0) . '.', [
                        'unidadecurricularid' => (int) ($payload['unidadecurricularid'] ?? 0),
                        'courseid' => (int) ($payload['courseid'] ?? 0),
                        'quizzes' => count($salvaNeuro['registro']['quizids']),
                        'lessons' => count($salvaNeuro['registro']['lessonids']),
                    ]);
            resposta::enviar(['ok' => true, 'registro' => $salvaNeuro['registro']]);
            return true;

        case 'neuro_atividade_excluir':
            $idNeuroExcluido = (int) ($payload['id'] ?? 0);
            neuro_atividades::excluir($idNeuroExcluido);
            resposta::auditar('neuro_atividade_excluir', neuro_atividades::ENTIDADE, $idNeuroExcluido,
                'Exclusão de atividades especializadas #' . $idNeuroExcluido . '.');
            resposta::enviar(['ok' => true]);
            return true;

        }

        return false;
    }
}
