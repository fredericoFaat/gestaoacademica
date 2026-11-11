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
use local_gestaoacademica\local\servicos\competencia_modalidades;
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
 * Ações de API do domínio cadastros.
 *
 * A classe recebe o envelope já validado pelo roteador e só executa a ação.
 * Cada case encerra a resposta por `resposta::enviar()`; o `return true` final
 * documenta que a ação foi tratada.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class acoes_cadastros {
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
        case 'listar':
            // Grupo e turma são cadastros da gestão: sem a leitura do plugin o
            // Acesso pede apenas as subturmas que vai oferecer como destino (§15).
            if (!capabilities::can_view() && $tipo !== gestor::TIPO_SUBTURMA) {
                resposta::enviar(['ok' => false, 'error' => 'Sem permissão para esta operação.'], 403);
            }
            // Sem `view` (Acesso), a lista de subturmas não resolve nomes de
            // participantes (GA-03); `usuarios_buscar` é que os nomeia, no escopo.
            resposta::enviar(['ok' => true, 'registros' => gestor::listar($tipo, capabilities::can_view())]);
            return true;

        case 'usuarios_buscar':
            // Busca escopada (GA-03): sem e-mail e, para quem não é gestão, só o
            // próprio escopo. `limite` 0 devolve todos (gestão); o escopo tem teto.
            resposta::enviar(['ok' => true, 'usuarios' => usuarios::buscar(
                (string) ($payload['termo'] ?? ''),
                (int) ($payload['limite'] ?? 0),
                (int) ($payload['pagina'] ?? 1),
                (int) $USER->id
            )]);
            return true;

        case 'coortes':
            resposta::enviar(['ok' => true, 'coortes' => usuarios::coortes()]);
            return true;

        case 'proximo_codigo':
            resposta::enviar(['ok' => true, 'codigo' => gestor::proximo_codigo($tipo)]);
            return true;

        case 'usuarios_grupos':
            // Usuários dos grupos escolhidos: vêm do snapshot gravado no grupo.
            resposta::enviar(['ok' => true, 'userids' => gestor::usuarios_de_grupos($payload['ids'] ?? [])]);
            return true;

        case 'usuarios_turmas':
            // Além dos ids usados na gravação dos vínculos, devolve os nomes dos
            // estudantes para a tela do curso listar quem está na turma escolhida.
            $turmaUserids = gestor::usuarios_de_turmas($payload['ids'] ?? []);
            resposta::enviar(['ok' => true, 'userids' => $turmaUserids,
                'usuarios' => usuarios::por_ids($turmaUserids)]);
            return true;

        case 'usuarios_subturmas':
            // O usuário só resolve participantes das subturmas de um projeto que
            // pode acessar; projeto e subturmas são revalidados no serviço.
            resposta::enviar(['ok' => true, 'usuarios' => programacao::participantes_subturmas_projeto(
                (int) ($payload['projetoid'] ?? 0),
                is_array($payload['ids'] ?? null) ? $payload['ids'] : [],
                (int) $USER->id
            )]);
            return true;

        case 'detalhar':
            resposta::enviar(['ok' => true, 'registro' => gestor::detalhar($tipo, (int) ($payload['id'] ?? 0))]);
            return true;

        case 'modalidade':
            resposta::enviar(['ok' => true, 'csv' => csv::modalidade($entidadeCsv, (int) $USER->id)]);
            return true;

        case 'exportar':
            // Exporta só a entidade pedida, no mesmo formato que a importação aceita (§16).
            // GA-08: o CSV da enquete leva destinatários e subturmas de **todas** as
            // enquetes, então acompanha a listagem completa — é da gestão.
            if ($entidadeCsv === 'enquete' && !capabilities::can_manage()) {
                resposta::enviar(['ok' => false,
                    'error' => 'Sem permissão para exportar enquetes.'], 403);
            }
            // O diário carrega observações e fatos dos estudantes: a exportação
            // acompanha a lista de cadastrados, que é da gestão.
            if ($entidadeCsv === 'diario' && !capabilities::can_manage()) {
                resposta::enviar(['ok' => false,
                    'error' => 'Sem permissão para exportar diários de instrução.'], 403);
            }
            resposta::enviar(['ok' => true, 'csv' => csv::exportar($entidadeCsv)]);
            return true;

        case 'previa':
            $csv = (string) ($payload['csv'] ?? '');
            $mapeamentos = is_array($payload['mapeamentos'] ?? null) ? $payload['mapeamentos'] : [];
            $analise = csv::analisar($csv, $entidadeCsv, $mapeamentos);
            $amostra = csv::amostra($csv, 5);
            resposta::enviar([
                'ok' => true,
                'validas' => count($analise['validas']),
                'erros' => $analise['erros'],
                'colunas' => $amostra['colunas'],
                'amostra' => $amostra['linhas'],
            ] + ($entidadeCsv === 'programacao'
                // Agendas e unidades do arquivo com a resolução e o catálogo: a tela
                // monta os seletores e só importa sem pendência.
                ? ['mapa' => \local_gestaoacademica\local\servicos\programacao_upload::mapa()]
                : []));
            return true;

        case 'importar':
            $resultado = csv::importar((string) ($payload['csv'] ?? ''), $entidadeCsv, (int) $USER->id,
                is_array($payload['mapeamentos'] ?? null) ? $payload['mapeamentos'] : []);
            // Um registro por importação: o detalhe linha a linha já fica na própria tabela da entidade.
            resposta::auditar('importar', $entidadeCsv, 0, 'Importação de ' . $entidadeCsv . ': ' . $resultado['importados'] . ' registro(s).', [
                'importados' => $resultado['importados'],
                'erros' => is_array($resultado['erros'] ?? null) ? count($resultado['erros']) : 0,
            ]);
            resposta::enviar(['ok' => true] + $resultado);
            return true;

        case 'excluir':
            $idExcluido = (int) ($payload['id'] ?? 0);
            gestor::excluir($tipo, $idExcluido);
            resposta::auditar('excluir', $tipo, $idExcluido, 'Exclusão de ' . $tipo . ' #' . $idExcluido . '.');
            resposta::enviar(['ok' => true]);
            return true;

        case 'excluir_lote':
            // Exclusão em lote: uma transação e **uma** linha de auditoria, com a
            // contagem, como a importação de CSV (§10).
            $idsLote = is_array($payload['ids'] ?? null) ? $payload['ids'] : [];
            $excluidosLote = exclusao::lote($tipo, $idsLote, (int) $USER->id);
            resposta::auditar('excluir_lote', $tipo, 0,
                'Exclusão em lote de ' . $excluidosLote . ' ' . $tipo . '(s).',
                ['excluidos' => $excluidosLote]);
            resposta::enviar(['ok' => true, 'excluidos' => $excluidosLote]);
            return true;

        case 'autorizacao_listar':
            // Matriz dos quatro perfis com o catálogo de botões: só leitura.
            resposta::enviar(['ok' => true] + autorizacoes::matriz());
            return true;

        case 'autorizacao_salvar':
            // Grava a matriz inteira e audita a contagem de botões por perfil.
            $selecaoAutorizacao = is_array($payload['selecao'] ?? null) ? $payload['selecao'] : [];
            autorizacoes::salvar($selecaoAutorizacao, (int) $USER->id);
            resposta::auditar('autorizacao_salvar', 'autorizacao', 0,
                'Atualização da matriz de autorizações por perfil.',
                ['perfis' => autorizacoes::contagem($selecaoAutorizacao)]);
            resposta::enviar(['ok' => true] + autorizacoes::matriz());
            return true;

        case 'estrutura_listar':
            // Setor, ocupação e ação alimentam as listas e as etapas; os perfis
            // ocupacionais e os contextos alimentam as suas próprias etapas.
            resposta::enviar(['ok' => true,
                'setores' => estrutura::listar(estrutura::TABELA_SETOR),
                'ocupacoes' => estrutura::listar_ocupacoes(),
                'acoes' => estrutura::listar(estrutura::TABELA_ACAO),
                'vinculos' => estrutura::listar_vinculos(),
                'contextos' => estrutura::listar_contextos()]);
            return true;

        case 'estrutura_detalhar':
            resposta::enviar(['ok' => true, 'registro' => estrutura::detalhar((string) ($payload['entidade'] ?? ''), (int) ($payload['id'] ?? 0))]);
            return true;

        case 'estrutura_excluir':
            $entidadeExcluida = (string) ($payload['entidade'] ?? '');
            $idExcluido = (int) ($payload['id'] ?? 0);
            estrutura::excluir($entidadeExcluida, $idExcluido, (int) $USER->id);
            resposta::auditar('estrutura_excluir', $entidadeExcluida, $idExcluido,
                'Exclusão de ' . $entidadeExcluida . ' #' . $idExcluido . '.');
            resposta::enviar(['ok' => true]);
            return true;

        case 'estrutura_proximo_codigo':
            // Cada etapa da estrutura usa o seu próprio código automático (prefixo + 4 números).
            resposta::enviar(['ok' => true, 'codigo' => estrutura::proximo_codigo(
                (string) ($payload['entidade'] ?? estrutura::SETOR)
            )]);
            return true;

        case 'estrutura_salvar':
            // Setor, ocupação e ação compartilham a mesma forma; o contexto ocupacional e
            // o contexto ocupacional têm campos próprios (ocupação, competências...).
            $tabelasEstrutura = [
                estrutura::SETOR => estrutura::TABELA_SETOR,
                estrutura::OCUPACAO => estrutura::TABELA_OCUPACAO,
                estrutura::ACAO => estrutura::TABELA_ACAO,
            ];
            $entidadeSalva = (string) ($payload['entidade'] ?? '');
            if (isset($tabelasEstrutura[$entidadeSalva])) {
                $id = estrutura::salvar_item($tabelasEstrutura[$entidadeSalva], $payload, (int) $USER->id);
            } else if ($entidadeSalva === estrutura::CONTEXTO) {
                $id = estrutura::salvar_contexto($payload, (int) $USER->id);
            } else {
                throw new \moodle_exception('erro_tipo_invalido', 'local_gestaoacademica');
            }
            // Rótulo com acento no histórico (a chave da entidade fica sem acento).
            $rotulosEstrutura = [
                estrutura::SETOR => 'Setor',
                estrutura::OCUPACAO => 'Ocupação',
                estrutura::ACAO => 'Ação',
                estrutura::CONTEXTO => 'Contexto ocupacional',
            ];
            resposta::auditar('estrutura_salvar', $entidadeSalva, $id,
                $rotulosEstrutura[$entidadeSalva] . ' salvo: ' . (string) ($payload['title'] ?? ''), $payload);
            resposta::enviar(['ok' => true, 'id' => $id]);
            return true;

        case 'especialidade_listar':
            // Quadros alimentam a multisseleção da especialidade; quadros,
            // especialidades e certificações alimentam as listas de Cadastrados.
            resposta::enviar(['ok' => true,
                'quadros' => especialidades::listar_quadros(),
                'especialidades' => especialidades::listar_especialidades(),
                'certificacoes' => especialidades::listar_certificacoes()]);
            return true;

        case 'especialidade_detalhar':
            resposta::enviar(['ok' => true, 'registro' => especialidades::detalhar(
                (string) ($payload['entidade'] ?? ''),
                (int) ($payload['id'] ?? 0)
            )]);
            return true;

        case 'especialidade_proximo_codigo':
            resposta::enviar(['ok' => true, 'codigo' => especialidades::proximo_codigo(
                (string) ($payload['campo'] ?? 'quadro')
            )]);
            return true;

        case 'especialidade_salvar':
            $campoEspecialidade = resposta::campo_especialidade($payload);
            $id = match ($campoEspecialidade) {
                'especialidade' => especialidades::salvar_especialidade($payload, (int) $USER->id),
                'certificacao' => especialidades::salvar_certificacao($payload, (int) $USER->id),
                default => especialidades::salvar_quadro($payload, (int) $USER->id),
            };
            resposta::auditar('especialidade_salvar', $campoEspecialidade, $id,
                ucfirst($campoEspecialidade) . ' salvo: ' . (string) ($payload['title'] ?? ''), $payload);
            resposta::enviar(['ok' => true, 'id' => $id]);
            return true;

        case 'especialidade_excluir':
            $campoExcluido = resposta::campo_especialidade($payload);
            $idExcluido = (int) ($payload['id'] ?? 0);
            especialidades::excluir($campoExcluido, $idExcluido, (int) $USER->id);
            resposta::auditar('especialidade_excluir', $campoExcluido, $idExcluido,
                'Exclusão de ' . $campoExcluido . ' #' . $idExcluido . '.');
            resposta::enviar(['ok' => true]);
            return true;

        case 'legenda_listar':
            // `uso` opcional filtra as legendas marcadas; valor desconhecido não
            // filtra nada em vez de acessar uma coluna inexistente.
            $usoLegenda = (string) ($payload['uso'] ?? '');
            if (!in_array($usoLegenda, [legendas::USO_MOTIVO, legendas::USO_FATO], true)) {
                $usoLegenda = '';
            }
            resposta::enviar(['ok' => true, 'registros' => legendas::listar(
                $usoLegenda === '' ? null : $usoLegenda
            )]);
            return true;

        case 'legenda_proximo_codigo':
            resposta::enviar(['ok' => true, 'codigo' => legendas::proximo_codigo()]);
            return true;

        case 'legenda_salvar':
            $idLegenda = legendas::salvar($payload, (int) $USER->id);
            resposta::auditar('legenda_salvar', 'legenda', $idLegenda,
                'Legenda salva: ' . (string) ($payload['title'] ?? ''), $payload);
            resposta::enviar(['ok' => true, 'id' => $idLegenda]);
            return true;

        case 'legenda_excluir':
            $idLegendaExcluido = (int) ($payload['id'] ?? 0);
            legendas::excluir($idLegendaExcluido, (int) $USER->id);
            resposta::auditar('legenda_excluir', 'legenda', $idLegendaExcluido,
                'Exclusão da legenda #' . $idLegendaExcluido . '.');
            resposta::enviar(['ok' => true]);
            return true;

        case 'metodologia_listar':
            resposta::enviar(['ok' => true, 'registros' => metodologias::listar()]);
            return true;

        case 'metodologia_detalhar':
            resposta::enviar(['ok' => true, 'registro' => metodologias::detalhar(
                (int) ($payload['id'] ?? 0)
            )]);
            return true;

        case 'metodologia_proximo_codigo':
            resposta::enviar(['ok' => true, 'codigo' => metodologias::proximo_codigo()]);
            return true;

        case 'metodologia_salvar':
            // A imagem do passo a passo vem no rascunho (`draftitemid`) e só é
            // movida para a área do plugin depois da conferência do serviço. A
            // trilha guarda a identificação do registro, não o rascunho.
            $idMetodologia = metodologias::salvar($payload, (int) $USER->id);
            $registroMetodologia = metodologias::detalhar($idMetodologia);
            resposta::auditar('metodologia_salvar', 'metodologia', $idMetodologia,
                'Metodologia didática salva: ' . $registroMetodologia['title'], [
                    'title' => $registroMetodologia['title'],
                    'sigla' => $registroMetodologia['sigla'],
                    'temimagem' => $registroMetodologia['temimagem'],
                ]);
            resposta::enviar(['ok' => true, 'id' => $idMetodologia, 'registro' => $registroMetodologia]);
            return true;

        case 'metodologia_excluir':
            $idMetodologiaExcluida = (int) ($payload['id'] ?? 0);
            metodologias::excluir($idMetodologiaExcluida, (int) $USER->id);
            resposta::auditar('metodologia_excluir', 'metodologia', $idMetodologiaExcluida,
                'Exclusão da metodologia didática #' . $idMetodologiaExcluida . '.');
            resposta::enviar(['ok' => true]);
            return true;

        case 'competencia_modalidade_listar':
            resposta::enviar(['ok' => true, 'registros' => competencia_modalidades::listar()]);
            return true;

        case 'competencia_modalidade_detalhar':
            resposta::enviar(['ok' => true, 'registro' => competencia_modalidades::detalhar(
                (int) ($payload['id'] ?? 0)
            )]);
            return true;

        case 'competencia_modalidade_proximo_codigo':
            resposta::enviar(['ok' => true, 'codigo' => competencia_modalidades::proximo_codigo()]);
            return true;

        case 'competencia_modalidade_salvar':
            $idCompetenciaModalidade = competencia_modalidades::salvar($payload, (int) $USER->id);
            resposta::auditar('competencia_modalidade_salvar', 'competencia_modalidade',
                $idCompetenciaModalidade,
                'Modalidade de competência salva: ' . (string) ($payload['title'] ?? ''), $payload);
            resposta::enviar(['ok' => true, 'id' => $idCompetenciaModalidade]);
            return true;

        case 'competencia_modalidade_excluir':
            $idCompetenciaModalidadeExcluida = (int) ($payload['id'] ?? 0);
            competencia_modalidades::excluir($idCompetenciaModalidadeExcluida, (int) $USER->id);
            resposta::auditar('competencia_modalidade_excluir', 'competencia_modalidade',
                $idCompetenciaModalidadeExcluida,
                'Exclusão da modalidade de competência #' . $idCompetenciaModalidadeExcluida . '.');
            resposta::enviar(['ok' => true]);
            return true;

        case 'docencia_listar':
            resposta::enviar(['ok' => true, 'registros' => docencias::listar()]);
            return true;

        case 'docencia_detalhar':
            resposta::enviar(['ok' => true, 'registro' => docencias::detalhar(
                (int) ($payload['id'] ?? 0)
            )]);
            return true;

        case 'docencia_proximo_codigo':
            resposta::enviar(['ok' => true, 'codigo' => docencias::proximo_codigo()]);
            return true;

        case 'docencia_salvar':
            $idDocencia = docencias::salvar($payload, (int) $USER->id);
            resposta::auditar('docencia_salvar', 'docencia', $idDocencia,
                'Designação salva: ' . (string) ($payload['title'] ?? ''), $payload);
            resposta::enviar(['ok' => true, 'id' => $idDocencia]);
            return true;

        case 'docencia_excluir':
            $idDocenciaExcluida = (int) ($payload['id'] ?? 0);
            docencias::excluir($idDocenciaExcluida);
            resposta::auditar('docencia_excluir', 'docencia', $idDocenciaExcluida,
                'Exclusão da designação #' . $idDocenciaExcluida . '.');
            resposta::enviar(['ok' => true]);
            return true;

        case 'competencia_listar':
            // Competências alimentam o multiselect do perfil; as demais listas
            // alimentam Cadastrados.
            resposta::enviar(['ok' => true,
                'competencias' => competencias::listar_competencias(),
                'perfis' => competencias::listar_perfis(),
                'funcoescognitivas' => competencias::listar_funcoes_cognitivas()]);
            return true;

        case 'competencia_detalhar':
            resposta::enviar(['ok' => true, 'registro' => competencias::detalhar(
                (string) ($payload['entidade'] ?? ''),
                (int) ($payload['id'] ?? 0)
            )]);
            return true;

        case 'competencia_proximo_codigo':
            resposta::enviar(['ok' => true, 'codigo' => competencias::proximo_codigo(
                (string) ($payload['campo'] ?? competencias::COMPETENCIA)
            )]);
            return true;

        case 'competencia_salvar':
            $campoCompetencia = resposta::campo_competencia($payload);
            $id = match ($campoCompetencia) {
                competencias::PERFIL => competencias::salvar_perfil($payload, (int) $USER->id),
                competencias::FUNCAO_COGNITIVA => competencias::salvar_funcao_cognitiva($payload, (int) $USER->id),
                default => competencias::salvar_competencia($payload, (int) $USER->id),
            };
            resposta::auditar('competencia_salvar',
                auditoria::entidade('competencia', $campoCompetencia), $id,
                ucfirst($campoCompetencia) . ' salvo: ' . (string) ($payload['title'] ?? ''), $payload);
            resposta::enviar(['ok' => true, 'id' => $id]);
            return true;

        case 'competencia_excluir':
            $campoCompetenciaExcluida = resposta::campo_competencia($payload);
            $idExcluido = (int) ($payload['id'] ?? 0);
            competencias::excluir($campoCompetenciaExcluida, $idExcluido, (int) $USER->id);
            resposta::auditar('competencia_excluir',
                auditoria::entidade('competencia', $campoCompetenciaExcluida), $idExcluido,
                'Exclusão de ' . $campoCompetenciaExcluida . ' #' . $idExcluido . '.');
            resposta::enviar(['ok' => true]);
            return true;

        case 'perfil_proximo_codigo':
            resposta::enviar(['ok' => true,
                'codigo' => competencias::proximo_codigo(competencias::PERFIL)]);
            return true;

        case 'perfil_salvar':
            $idPerfil = competencias::salvar_perfil($payload, (int) $USER->id);
            resposta::auditar('perfil_salvar', competencias::PERFIL, $idPerfil,
                'Perfil salvo: ' . (string) ($payload['title'] ?? ''), $payload);
            resposta::enviar(['ok' => true, 'id' => $idPerfil]);
            return true;

        case 'perfil_excluir':
            $idPerfilExcluido = (int) ($payload['id'] ?? 0);
            competencias::excluir(competencias::PERFIL, $idPerfilExcluido, (int) $USER->id);
            resposta::auditar('perfil_excluir', competencias::PERFIL, $idPerfilExcluido,
                'Exclusão de perfil #' . $idPerfilExcluido . '.');
            resposta::enviar(['ok' => true]);
            return true;

        case 'programacao_projetos':
            // Projetos filtrados por gestão ou pelas unidades da designação
            // vigente; não devolve o catálogo acadêmico global.
            resposta::enviar(['ok' => true, 'projetos' => programacao::projetos_unidades((int) $USER->id)]);
            return true;

        case 'programacao_docentes':
            // Docentes com designação em vigor nas unidades didáticas do evento: o
            // modal do evento só informa quem está habilitado no encontro (a
            // designação é cadastrada no atalho próprio da Gestão).
            resposta::enviar(['ok' => true,
                'docentes' => listas_presenca::docentes_das_unidades($payload['unidadeids'] ?? [])]);
            return true;

        case 'programacao_listar':
            // As três listas alimentam as etapas e a aba Cadastrados da programação;
            // `agendaseditaveis` é o que o Acesso pode abrir (a gestão vê todas).
            // `agendaseditaveis` e os dropdowns são a leitura do Acesso; as
            // programações gravadas (Cadastrados) exigem a leitura do plugin (§15).
            $dadosProgramacao = programacao::listar();
            if (!capabilities::can_view()) {
                $dadosProgramacao['programacoes'] = [];
            }
            resposta::enviar(['ok' => true, 'cursos' => programacao::cursos(),
                'agendaseditaveis' => programacao::agendas_editaveis((int) $USER->id)]
                + $dadosProgramacao);
            return true;

        case 'programacao_detalhar':
            $campoDetalheProgramacao = (string) ($payload['entidade'] ?? '');
            if (!in_array($campoDetalheProgramacao, [
                programacao::AGENDA,
                programacao::MODALIDADE,
                programacao::PROGRAMACAO,
            ], true)) {
                $campoDetalheProgramacao = programacao::AGENDA;
            }
            resposta::enviar(['ok' => true,
                'registro' => programacao::detalhar(
                    $campoDetalheProgramacao,
                    (int) ($payload['id'] ?? 0)
                )]);
            return true;

        case 'programacao_matriz':
            // Matriz agenda × evento: as colunas são os tempos da modalidade de
            // horário e as linhas, as agendas cuja programação a usa. O serviço
            // recorta as agendas que o usuário pode abrir quando não tem `view`
            // (§15); a leitura não grava nem audita.
            resposta::enviar(['ok' => true] + programacao::matriz(
                (int) ($payload['modalidadeid'] ?? 0),
                (string) ($payload['data'] ?? ''),
                (int) $USER->id,
                (array) ($payload['agendaids'] ?? [])
            ));
            return true;

        case 'programacao_por_agenda':
            // A 3.ª etapa é a edição da programação da agenda; devolve a linha
            // única com seus dias e eventos (ou null numa agenda antiga).
            // A agenda do Acesso é uma das editáveis do usuário. A programação
            // gravada de outra agenda é da gestão: o id sozinho não autoriza (§15).
            $idAgendaProgramacao = (int) ($payload['agendaid'] ?? 0);
            if (!capabilities::can_view()
                    && !in_array($idAgendaProgramacao, programacao::agendas_editaveis((int) $USER->id), true)) {
                resposta::enviar(['ok' => false, 'error' => 'Sem permissão para esta operação.'], 403);
            }
            resposta::enviar(['ok' => true,
                'registro' => programacao::por_agenda($idAgendaProgramacao)]);
            return true;

        case 'programacao_proximo_codigo':
            resposta::enviar(['ok' => true, 'codigo' => programacao::proximo_codigo(
                (string) ($payload['campo'] ?? programacao::AGENDA)
            )]);
            return true;

        case 'programacao_salvar':
            // Acesso: sem manage só a programação da agenda escolhida, nunca o
            // cadastro de tipo/agenda/modalidade.
            if (!capabilities::can_manage()
                    && (string) ($payload['entidade'] ?? '') !== programacao::PROGRAMACAO) {
                resposta::enviar(['ok' => false, 'error' => 'Sem permissão para esta operação.'], 403);
            }
            $campoProgramacao = (string) ($payload['entidade'] ?? '');
            if (!in_array($campoProgramacao, [
                programacao::AGENDA,
                programacao::MODALIDADE,
                programacao::PROGRAMACAO,
            ], true)) {
                $campoProgramacao = programacao::AGENDA;
            }
            $descricaoProgramacao = match ($campoProgramacao) {
                programacao::AGENDA => 'Agenda salva: ' . (string) ($payload['title'] ?? ''),
                programacao::MODALIDADE => 'Modalidade de horário salva: ' . (string) ($payload['title'] ?? ''),
                default => 'Programação salva para a agenda #' . (int) ($payload['agendaid'] ?? 0) . '.',
            };
            // Agenda, modalidade e programação gravam dentro da própria transação:
            // a trilha vai pelo callback e entra no mesmo commit da alteração. Se a
            // auditoria falhar, a gravação é desfeita em vez de o usuário receber
            // erro depois de a alteração ter sido confirmada (GA-09).
            $auditarProgramacao = static function (int $id) use (
                $descricaoProgramacao,
                $payload,
                $campoProgramacao
            ): void {
                resposta::auditar('programacao_salvar',
                    auditoria::entidade('programacao', $campoProgramacao), $id,
                    $descricaoProgramacao, $payload);
            };
            $idProgramacao = match ($campoProgramacao) {
                programacao::MODALIDADE => programacao::salvar_modalidade(
                    $payload,
                    (int) $USER->id,
                    $auditarProgramacao
                ),
                programacao::PROGRAMACAO => programacao::salvar_programacao(
                    $payload,
                    (int) $USER->id,
                    $auditarProgramacao
                ),
                default => programacao::salvar_agenda(
                    $payload,
                    (int) $USER->id,
                    $auditarProgramacao
                ),
            };
            resposta::enviar(['ok' => true, 'id' => $idProgramacao]);
            return true;

        case 'programacao_evento_salvar':
            // Card da matriz: grava **um** evento na agenda da linha, sem
            // substituir os dias da programação. A guarda é a do Salvar da
            // programação (agenda editável), conferida no serviço.
            $eventoProgramacao = is_array($payload['evento'] ?? null) ? $payload['evento'] : [];
            $auditarEventoProgramacao = static function (int $id) use ($payload, $eventoProgramacao): void {
                resposta::auditar('programacao_evento_salvar',
                    auditoria::entidade('programacao', programacao::PROGRAMACAO), $id,
                    'Evento salvo na programação da agenda #' . (int) ($payload['agendaid'] ?? 0)
                        . ': ' . (string) ($eventoProgramacao['name'] ?? ''),
                    [
                        'agendaid' => (int) ($payload['agendaid'] ?? 0),
                        'data' => (string) ($payload['data'] ?? ''),
                        'eventoid' => (int) ($eventoProgramacao['id'] ?? 0),
                        'unidades' => (array) ($eventoProgramacao['unidadeids'] ?? []),
                    ]);
            };
            resposta::enviar(['ok' => true] + programacao::salvar_evento(
                $payload,
                (int) $USER->id,
                $auditarEventoProgramacao
            ));
            return true;

        case 'programacao_evento_excluir':
            // Exclusão pontual pelo modal do dia: não regrava os dias da agenda
            // (o rascunho pode ter outras edições) e audita junto da remoção.
            $eventoidExcluido = (int) ($payload['eventoid'] ?? 0);
            $auditarExclusaoEvento = static function (int $id, array $evento): void {
                resposta::auditar('programacao_evento_excluir',
                    auditoria::entidade('programacao', programacao::PROGRAMACAO), $id,
                    'Evento excluído da programação da agenda #' . (int) $evento['agendaid']
                        . ': ' . (string) $evento['name'],
                    [
                        'agendaid' => (int) $evento['agendaid'],
                        'eventoid' => (int) $evento['id'],
                        'data' => (string) $evento['data'],
                        'nome' => (string) $evento['name'],
                    ]);
            };
            resposta::enviar(['ok' => true] + programacao::excluir_evento(
                $eventoidExcluido,
                (int) $USER->id,
                $auditarExclusaoEvento
            ));
            return true;

        case 'programacao_excluir':
            $campoProgramacaoExcluido = (string) ($payload['entidade'] ?? '');
            if (!in_array($campoProgramacaoExcluido, [
                programacao::AGENDA,
                programacao::MODALIDADE,
                programacao::PROGRAMACAO,
            ], true)) {
                $campoProgramacaoExcluido = programacao::AGENDA;
            }
            $idProgramacaoExcluido = (int) ($payload['id'] ?? 0);
            // A trilha entra na transação da exclusão: registro e auditoria ficam
            // juntos (GA-09).
            programacao::excluir(
                $campoProgramacaoExcluido,
                $idProgramacaoExcluido,
                (int) $USER->id,
                static function (int $id) use ($campoProgramacaoExcluido): void {
                    resposta::auditar('programacao_excluir',
                        auditoria::entidade('programacao', $campoProgramacaoExcluido), $id,
                        'Exclusão de ' . $campoProgramacaoExcluido . ' #' . $id . '.');
                }
            );
            resposta::enviar(['ok' => true]);
            return true;

        case 'salvar':
            $id = gestor::salvar($tipo, $payload, (int) $USER->id);
            resposta::auditar('salvar', $tipo, $id, ucfirst($tipo) . ' salvo: ' . (string) ($payload['title'] ?? ''), $payload);
            resposta::enviar(['ok' => true, 'id' => $id]);
            return true;

        }

        return false;
    }
}
