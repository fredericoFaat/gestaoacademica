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
 * API AJAX do plugin gestaoacademica (AGENTS.md §14).
 *
 * Corpo esperado: {action, payload, sesskey}. Resposta: {ok: true, ...} ou
 * {ok: false, error: "..."} com o status HTTP correto.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('AJAX_SCRIPT', true);

require_once(__DIR__ . '/../../../config.php');
// Anexo do informe e importação do ODT usam a filelib (rascunhos e área de
// arquivos); o setup.php só a carrega em alguns requests.
require_once($CFG->libdir . '/filelib.php');

use local_gestaoacademica\local\auditoria;
use local_gestaoacademica\local\capabilities;
use local_gestaoacademica\local\servicos\caixas;
use local_gestaoacademica\local\servicos\classificador;
use local_gestaoacademica\local\servicos\competencias;
use local_gestaoacademica\local\servicos\cursos;
use local_gestaoacademica\local\servicos\dashboard;
use local_gestaoacademica\local\servicos\curriculos;
use local_gestaoacademica\local\servicos\enquetes;
use local_gestaoacademica\local\servicos\especialidades;
use local_gestaoacademica\local\servicos\estrutura;
use local_gestaoacademica\local\servicos\funcoes;
use local_gestaoacademica\local\servicos\gestor;
use local_gestaoacademica\local\servicos\informes;
use local_gestaoacademica\local\servicos\listas_presenca;
use local_gestaoacademica\local\servicos\programacao;
use local_gestaoacademica\local\servicos\projetos;
use local_gestaoacademica\local\servicos\publicacoes;
use local_gestaoacademica\local\servicos\relatorios;
use local_gestaoacademica\local\servicos\unidade_arquivo;
use local_gestaoacademica\local\servicos\unidades;
use local_gestaoacademica\local\servicos\usuarios;

// Sem login a API responde no envelope {ok:false}, não na página de erro do Moodle.
header('Content-Type: application/json; charset=utf-8');
if (!isloggedin() || isguestuser()) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Faça login para continuar.'], JSON_UNESCAPED_UNICODE);
    exit;
}
require_login();

/**
 * Envia a resposta JSON e encerra.
 *
 * @param array $dados
 * @param int $status código HTTP
 */
function gestaoacademica_api_responder(array $dados, int $status = 200): void {
    http_response_code($status);
    echo json_encode($dados, JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Registra a ação na trilha de auditoria (AGENTS.md §10).
 *
 * Centralizar aqui garante que toda gravação vinda das telas passe pelo mesmo
 * formato de registro, com o usuário da sessão e o payload efetivamente aceito.
 *
 * @param string $action ação executada
 * @param string $entity tipo do registro afetado
 * @param int $itemid id do registro afetado
 * @param string $description descrição legível
 * @param array $dados payload gravado
 */
function gestaoacademica_api_auditar(
    string $action,
    string $entity,
    int $itemid,
    string $description,
    array $dados = []
): void {
    global $USER;
    auditoria::registrar($action, $entity, $itemid, $description, $dados, (int) $USER->id);
}

/**
 * Etapa do fluxo de competências, perfis e funções cognitivas enviada na requisição.
 *
 * A tela manda o campo em `entidade`; valor desconhecido cai no tipo de
 * competência, como antes das etapas novas.
 *
 * @param array $payload corpo da requisição
 * @return string uma das etapas de competencias::CAMPOS
 */
function gestaoacademica_api_campo_competencia(array $payload): string {
    $entidade = (string) ($payload['entidade'] ?? competencias::TIPO);
    return in_array($entidade, competencias::CAMPOS, true) ? $entidade : competencias::TIPO;
}

$corpo = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($corpo)) {
    gestaoacademica_api_responder(['ok' => false, 'error' => 'Requisição inválida.'], 400);
}

// A sesskey é validada antes de qualquer operação (AGENTS.md §14, item 3).
$sesskey = (string) ($corpo['sesskey'] ?? '');
if ($sesskey === '' || !hash_equals(sesskey(), $sesskey)) {
    gestaoacademica_api_responder(['ok' => false, 'error' => 'Sessão expirada.'], 403);
}

$action = (string) ($corpo['action'] ?? '');
$payload = $corpo['payload'] ?? [];
if (!is_array($payload)) {
    gestaoacademica_api_responder(['ok' => false, 'error' => 'Dados inválidos.'], 400);
}

// Capability por operação: leitura exige view; gravação exige manage (AGENTS.md §14 e §15).
$operacoes = [
    'listar' => capabilities::VIEW,
    'detalhar' => capabilities::VIEW,
    'usuarios' => capabilities::VIEW,
    'coortes' => capabilities::VIEW,
    'proximo_codigo' => capabilities::VIEW,
    'usuarios_grupos' => capabilities::VIEW,
    'usuarios_turmas' => capabilities::VIEW,
    'salvar' => capabilities::MANAGE,
    'excluir' => capabilities::MANAGE,
    'previa' => capabilities::MANAGE,
    'exportar' => capabilities::VIEW,
    'modelo' => capabilities::MANAGE,
    'importar' => capabilities::MANAGE,
    'informe_tipo_listar' => capabilities::VIEW,
    'informe_tipo_salvar' => capabilities::MANAGE,
    'informe_tipo_excluir' => capabilities::MANAGE,
    'informe_proximo_codigo' => capabilities::VIEW,
    'informe_listar' => capabilities::VIEW,
    'informe_detalhar' => capabilities::VIEW,
    'informe_salvar' => capabilities::MANAGE,
    'informe_excluir' => capabilities::MANAGE,
    // Classificador de itens avaliativos (Corpo docente): ler os bancos e as
    // questões com view, gravar as relações com manage.
    'classificador_categorias' => capabilities::VIEW,
    'classificador_questoes' => capabilities::VIEW,
    'classificador_questao' => capabilities::VIEW,
    'classificador_funcoes' => capabilities::VIEW,
    'classificador_conteudos' => capabilities::VIEW,
    'classificador_relacoes' => capabilities::VIEW,
    'classificador_relacionar' => capabilities::MANAGE,
    'enquete_listar' => capabilities::VIEW,
    'enquete_detalhar' => capabilities::VIEW,
    'enquete_salvar' => capabilities::MANAGE,
    'enquete_excluir' => capabilities::MANAGE,
    'enquete_proximo_codigo' => capabilities::VIEW,
    // Painel executivo: lê os mesmos resumos do Relatório.
    'dashboard_resumo' => capabilities::VIEW,
    'relatorio_listar' => capabilities::VIEW,
    // O detalhe traz respostas e pareceres: exige a mesma leitura da lista.
    'relatorio_detalhar' => capabilities::VIEW,
    'relatorio_registro' => capabilities::VIEW,
    // Programação: detalhe somente leitura dos dias, eventos e unidades.
    'relatorio_programacao' => capabilities::VIEW,
    // Curso acadêmico: vínculo, PPC, currículo, unidades, avaliações e perfil.
    'relatorio_curso' => capabilities::VIEW,
    // Respostas das enquetes selecionadas, para a exportação em CSV.
    'relatorio_respostas' => capabilities::VIEW,
    'estrutura_listar' => capabilities::VIEW,
    'estrutura_detalhar' => capabilities::VIEW,
    'estrutura_salvar' => capabilities::MANAGE,
    'estrutura_excluir' => capabilities::MANAGE,
    'estrutura_proximo_codigo' => capabilities::VIEW,
    'estrutura_vinculo' => capabilities::MANAGE,
    'especialidade_listar' => capabilities::VIEW,
    'especialidade_detalhar' => capabilities::VIEW,
    'especialidade_proximo_codigo' => capabilities::VIEW,
    'especialidade_salvar' => capabilities::MANAGE,
    'especialidade_excluir' => capabilities::MANAGE,
    'competencia_listar' => capabilities::VIEW,
    'competencia_detalhar' => capabilities::VIEW,
    'competencia_proximo_codigo' => capabilities::VIEW,
    'competencia_salvar' => capabilities::MANAGE,
    'competencia_excluir' => capabilities::MANAGE,
    'perfil_proximo_codigo' => capabilities::VIEW,
    'perfil_salvar' => capabilities::MANAGE,
    'perfil_excluir' => capabilities::MANAGE,
    'funcao_listar' => capabilities::VIEW,
    'funcao_detalhar' => capabilities::VIEW,
    'funcao_proximo_codigo' => capabilities::VIEW,
    'funcao_salvar' => capabilities::MANAGE,
    'funcao_excluir' => capabilities::MANAGE,
    'programacao_listar' => capabilities::VIEW,
    'programacao_detalhar' => capabilities::VIEW,
    'programacao_proximo_codigo' => capabilities::VIEW,
    'programacao_salvar' => capabilities::MANAGE,
    'programacao_excluir' => capabilities::MANAGE,
    'publicacao_listar' => capabilities::VIEW,
    'publicacao_detalhar' => capabilities::VIEW,
    'publicacao_proximo_codigo' => capabilities::VIEW,
    'publicacao_salvar' => capabilities::MANAGE,
    'publicacao_excluir' => capabilities::MANAGE,
    'lista_presenca_listar' => capabilities::VIEW,
    'lista_presenca_detalhar' => capabilities::VIEW,
    'lista_presenca_proximo_codigo' => capabilities::VIEW,
    'lista_presenca_salvar' => capabilities::MANAGE,
    'lista_presenca_excluir' => capabilities::MANAGE,
    'lista_presenca_eventos' => capabilities::VIEW,
    'lista_presenca_projetos' => capabilities::VIEW,
    'lista_presenca_estudantes' => capabilities::VIEW,
    // O calendário da programação mostra os eventos do Moodle (leitura).
    'programacao_eventos_moodle' => capabilities::VIEW,
    // A 4.ª etapa carrega a programação da agenda escolhida.
    'programacao_por_agenda' => capabilities::VIEW,
    // Lista de presença na Caixa: a autorização é a linha da caixa/primeira etapa.
    'lista_presenca_obter' => null,
    'lista_presenca_motivos_salvar' => null,
    'unidade_listar' => capabilities::VIEW,
    'unidade_detalhar' => capabilities::VIEW,
    'unidade_proximo_codigo' => capabilities::VIEW,
    'unidade_salvar' => capabilities::MANAGE,
    'unidade_excluir' => capabilities::MANAGE,
    // Importação do documento de unidade curricular (tela Arquivo da Gestão curricular).
    'unidade_arquivo_importar' => capabilities::MANAGE,
    'curriculo_listar' => capabilities::VIEW,
    'curriculo_proximo_codigo' => capabilities::VIEW,
    'curriculo_quizzes' => capabilities::VIEW,
    'curriculo_salvar' => capabilities::MANAGE,
    'curriculo_excluir' => capabilities::MANAGE,
    'curriculo_vinculos_salvar' => capabilities::MANAGE,
    'curriculo_prerequisitos_salvar' => capabilities::MANAGE,
    'projeto_listar' => capabilities::VIEW,
    'projeto_proximo_codigo' => capabilities::VIEW,
    'projeto_salvar' => capabilities::MANAGE,
    'projeto_excluir' => capabilities::MANAGE,
    'curso_listar' => capabilities::VIEW,
    'curso_proximo_codigo' => capabilities::VIEW,
    'curso_salvar' => capabilities::MANAGE,
    'curso_excluir' => capabilities::MANAGE,
    'curso_vinculo_salvar' => capabilities::MANAGE,
    'curso_vinculo_excluir' => capabilities::MANAGE,
    // Caixa: qualquer usuário logado; o login já é exigido acima e cada operação usa só a própria caixa.
    'caixa_listar' => null,
    'caixa_obter' => null,
    'caixa_responder' => null,
    'caixa_historico' => null,
    // Conclui a etapa atual (análise ou arquivamento): o fluxo é definido pelas tarefas do tipo.
    'etapa_concluir' => null,
    'arquivo_listar' => null,
    'arquivo_resultado' => null,
    'analise_listar' => null,
    'analise_resultado' => null,
    'parecer_salvar' => null,
    // Boletim de publicações arquivadas: leitura liberada como a Caixa, para qualquer usuário logado.
    'boletim_listar' => null,
    'auditoria_listar' => capabilities::VIEW,
];

if (!array_key_exists($action, $operacoes)) {
    gestaoacademica_api_responder(['ok' => false, 'error' => 'Operação desconhecida.'], 400);
}

if ($operacoes[$action] !== null && !capabilities::can($operacoes[$action])) {
    gestaoacademica_api_responder(['ok' => false, 'error' => 'Sem permissão para esta operação.'], 403);
}

// O tipo vem do payload e é validado pelo gestor; nunca vem do cliente sem checagem.
$tipo = (string) ($payload['tipo'] ?? '');
// CSV: cada etapa tem a sua entidade (grupo, tipo, modelo, enquete, cargo, setor, vínculo...).
$entidadeCsv = (string) ($payload['entidade'] ?? '');

try {
    switch ($action) {
        case 'listar':
            gestaoacademica_api_responder(['ok' => true, 'registros' => gestor::listar($tipo)]);
        case 'usuarios':
            gestaoacademica_api_responder(['ok' => true, 'usuarios' => usuarios::listar()]);
        case 'coortes':
            gestaoacademica_api_responder(['ok' => true, 'coortes' => usuarios::coortes()]);
        case 'proximo_codigo':
            gestaoacademica_api_responder(['ok' => true, 'codigo' => gestor::proximo_codigo($tipo)]);
        case 'usuarios_grupos':
            // Usuários dos grupos escolhidos: vêm do snapshot gravado no grupo.
            gestaoacademica_api_responder(['ok' => true, 'userids' => gestor::usuarios_de_grupos($payload['ids'] ?? [])]);
        case 'usuarios_turmas':
            gestaoacademica_api_responder(['ok' => true, 'userids' => gestor::usuarios_de_turmas($payload['ids'] ?? [])]);
        case 'detalhar':
            gestaoacademica_api_responder(['ok' => true, 'registro' => gestor::detalhar($tipo, (int) ($payload['id'] ?? 0))]);
        case 'modelo':
            gestaoacademica_api_responder(['ok' => true, 'csv' => \local_gestaoacademica\local\servicos\csv::modelo($entidadeCsv, (int) $USER->id)]);
        case 'exportar':
            // Exporta só a entidade pedida, no mesmo formato que a importação aceita (§16).
            gestaoacademica_api_responder(['ok' => true, 'csv' => \local_gestaoacademica\local\servicos\csv::exportar($entidadeCsv)]);
        case 'previa':
            $csv = (string) ($payload['csv'] ?? '');
            $analise = \local_gestaoacademica\local\servicos\csv::analisar($csv, $entidadeCsv);
            $amostra = \local_gestaoacademica\local\servicos\csv::amostra($csv, 5);
            gestaoacademica_api_responder([
                'ok' => true,
                'validas' => count($analise['validas']),
                'erros' => $analise['erros'],
                'colunas' => $amostra['colunas'],
                'amostra' => $amostra['linhas'],
            ]);
        case 'importar':
            $resultado = \local_gestaoacademica\local\servicos\csv::importar((string) ($payload['csv'] ?? ''), $entidadeCsv, (int) $USER->id);
            // Um registro por importação: o detalhe linha a linha já fica na própria tabela da entidade.
            gestaoacademica_api_auditar('importar', $entidadeCsv, 0, 'Importação de ' . $entidadeCsv . ': ' . $resultado['importados'] . ' registro(s).', [
                'importados' => $resultado['importados'],
                'erros' => is_array($resultado['erros'] ?? null) ? count($resultado['erros']) : 0,
            ]);
            gestaoacademica_api_responder(['ok' => true] + $resultado);
        case 'excluir':
            $idExcluido = (int) ($payload['id'] ?? 0);
            gestor::excluir($tipo, $idExcluido);
            gestaoacademica_api_auditar('excluir', $tipo, $idExcluido, 'Exclusão de ' . $tipo . ' #' . $idExcluido . '.');
            gestaoacademica_api_responder(['ok' => true]);
        case 'informe_tipo_listar':
            gestaoacademica_api_responder(['ok' => true, 'tipos' => informes::listar_tipos()]);
        case 'informe_tipo_salvar':
            $idTipoInforme = informes::salvar_tipo($payload, (int) $USER->id);
            gestaoacademica_api_auditar('informe_tipo_salvar', 'informe_tipo', $idTipoInforme,
                'Tipo de informe salvo: ' . (string) ($payload['name'] ?? ''), $payload);
            gestaoacademica_api_responder(['ok' => true, 'id' => $idTipoInforme]);
        case 'informe_tipo_excluir':
            informes::excluir_tipo((int) ($payload['id'] ?? 0));
            gestaoacademica_api_auditar('informe_tipo_excluir', 'informe_tipo', (int) ($payload['id'] ?? 0),
                'Tipo de informe excluído.');
            gestaoacademica_api_responder(['ok' => true]);
        case 'informe_proximo_codigo':
            gestaoacademica_api_responder(['ok' => true,
                'codigo' => informes::proximo_codigo((string) ($payload['campo'] ?? 'tipo'))]);
        case 'informe_listar':
            gestaoacademica_api_responder(['ok' => true, 'informes' => informes::listar()]);
        case 'informe_detalhar':
            gestaoacademica_api_responder(['ok' => true, 'informe' => informes::detalhar((int) ($payload['id'] ?? 0))]);
        case 'informe_salvar':
            $idInforme = informes::salvar($payload, (int) $USER->id);
            // Com id o registro já existia: a trilha diz que foi atualização.
            $editandoInforme = (int) ($payload['id'] ?? 0) > 0;
            gestaoacademica_api_auditar('informe_salvar', 'informe', $idInforme,
                ($editandoInforme ? 'Informe atualizado: ' : 'Informe encaminhado: ')
                    . (string) ($payload['code'] ?? ''), [
                    'code' => (string) ($payload['code'] ?? ''),
                    'tipoid' => (int) ($payload['tipoid'] ?? 0),
                    'comanexo' => (int) ($payload['draftitemid'] ?? 0) > 0,
                ]);
            gestaoacademica_api_responder(['ok' => true, 'id' => $idInforme]);
        case 'informe_excluir':
            $idInformeExcluido = (int) ($payload['id'] ?? 0);
            informes::excluir($idInformeExcluido);
            gestaoacademica_api_auditar('informe_excluir', 'informe', $idInformeExcluido,
                'Informe excluído: #' . $idInformeExcluido . '.');
            gestaoacademica_api_responder(['ok' => true]);
        case 'classificador_categorias':
            gestaoacademica_api_responder(['ok' => true, 'categorias' => classificador::categorias()]);
        case 'classificador_questoes':
            gestaoacademica_api_responder(['ok' => true, 'questoes' => classificador::questoes(
                (int) ($payload['categoriaid'] ?? 0)
            )]);
        case 'classificador_questao':
            gestaoacademica_api_responder(['ok' => true, 'questao' => classificador::questao(
                (int) ($payload['questionid'] ?? 0)
            )]);
        case 'classificador_funcoes':
            gestaoacademica_api_responder(['ok' => true, 'funcoes' => classificador::funcoes(),
                'max' => classificador::MAX_FUNCOES]);
        case 'classificador_conteudos':
            gestaoacademica_api_responder(['ok' => true, 'conteudos' => classificador::conteudos(),
                'max' => classificador::MAX_CONTEUDOS]);
        case 'classificador_relacoes':
            gestaoacademica_api_responder(['ok' => true] + classificador::relacoes(
                (int) ($payload['questionid'] ?? 0)
            ));
        case 'classificador_relacionar':
            $questaoClassificada = (int) ($payload['questionid'] ?? 0);
            $relacoesClassificadas = classificador::salvar_relacoes(
                $questaoClassificada,
                is_array($payload['funcaoids'] ?? null) ? $payload['funcaoids'] : [],
                is_array($payload['conteudoids'] ?? null) ? $payload['conteudoids'] : [],
                (int) $USER->id
            );
            gestaoacademica_api_auditar('classificador_relacionar', 'classificador_relacao', $questaoClassificada,
                'Classificação da questão #' . $questaoClassificada . ' atualizada.', [
                    'questionid' => $questaoClassificada,
                    'funcaoids' => $relacoesClassificadas['funcaoids'],
                    'conteudoids' => $relacoesClassificadas['conteudoids'],
                ]);
            gestaoacademica_api_responder(['ok' => true] + $relacoesClassificadas);
        case 'enquete_listar':
            // Tipos e modelos alimentam os dropdowns; enquetes, a lista de Cadastrados de enquete.
            gestaoacademica_api_responder(['ok' => true, 'tipos' => enquetes::listar_tipos(), 'modelos' => enquetes::listar_modelos(), 'enquetes' => enquetes::listar_enquetes()]);
        case 'dashboard_resumo':
            // KPIs, séries e alertas das áreas: uma resposta só para a página abrir de uma vez.
            gestaoacademica_api_responder(['ok' => true] + dashboard::resumo((int) ($payload['dias'] ?? dashboard::DIAS_PADRAO)));
        case 'relatorio_listar':
            // Relatório: somente leitura, não entra na trilha de auditoria (§10).
            $pareceres = relatorios::pareceres_por_enquete();
            $permitidas = array_flip(caixas::enquetes_com_parecer_permitido((int) $USER->id));
            $resumo = relatorios::resumo_enquetes();
            foreach ($resumo as $indice => $item) {
                // Pareceres por etapa: a tela lista todos, na ordem das etapas.
                $resumo[$indice]['pareceres'] = $pareceres[$item['id']] ?? [];
                $resumo[$indice]['podeparecer'] = isset($permitidas[$item['id']]);
            }
            gestaoacademica_api_responder(['ok' => true, 'respostas' => relatorios::listar(), 'enquetes' => $resumo,
                'informes' => relatorios::resumo_informes(),
                'listas' => relatorios::resumo_listas(),
                'publicacoes' => relatorios::resumo_publicacoes(),
                'programacoes' => relatorios::resumo_programacao(),
                'cursos' => relatorios::resumo_cursos()]);
        case 'relatorio_detalhar':
            // Resultado consolidado da enquete: estatísticas, gráficos e pareceres (somente leitura).
            gestaoacademica_api_responder(['ok' => true, 'relatorio' => relatorios::detalhar(
                (int) ($payload['enqueteid'] ?? 0)
            )]);
        case 'relatorio_respostas':
            // Exportação das enquetes escolhidas (mesmo modelo): matriz de perguntas e respostas.
            gestaoacademica_api_responder(['ok' => true, 'respostas' => relatorios::listar_para_exportacao(
                (array) ($payload['enqueteids'] ?? [])
            )]);
        case 'relatorio_registro':
            // Relatório de lista de presença e de publicação: detalhe somente leitura.
            gestaoacademica_api_responder(['ok' => true, 'registro' => relatorios::detalhar_registro(
                (int) ($payload['enqueteid'] ?? 0)
            )]);
        case 'relatorio_programacao':
            // Programação: dias, eventos e unidades curriculares, somente leitura.
            gestaoacademica_api_responder(['ok' => true, 'programacao' => relatorios::detalhar_programacao(
                (int) ($payload['programacaoid'] ?? 0)
            )]);
        case 'relatorio_curso':
            // Curso acadêmico: vínculo, PPC, currículo, unidades e avaliações, somente leitura.
            gestaoacademica_api_responder(['ok' => true, 'curso' => relatorios::detalhar_curso(
                (int) ($payload['cursoid'] ?? 0)
            )]);
        case 'parecer_salvar':
            $enqueteParecer = (int) ($payload['enqueteid'] ?? 0);
            caixas::salvar_parecer($enqueteParecer, (int) $USER->id, (string) ($payload['parecer'] ?? ''));
            gestaoacademica_api_auditar('parecer_salvar', 'enquete', $enqueteParecer, 'Parecer registrado.', [
                'enqueteid' => $enqueteParecer,
            ]);
            gestaoacademica_api_responder(['ok' => true]);
        case 'enquete_detalhar':
            gestaoacademica_api_responder(['ok' => true, 'registro' => enquetes::detalhar(
                (string) ($payload['entidade'] ?? ''),
                (int) ($payload['id'] ?? 0)
            )]);
        case 'enquete_excluir':
            $entidadeExcluida = (string) ($payload['entidade'] ?? '');
            $idExcluido = (int) ($payload['id'] ?? 0);
            enquetes::excluir($entidadeExcluida, $idExcluido);
            gestaoacademica_api_auditar('enquete_excluir',
                auditoria::entidade('enquete', $entidadeExcluida), $idExcluido,
                'Exclusão de ' . $entidadeExcluida . ' de enquete #' . $idExcluido . '.');
            gestaoacademica_api_responder(['ok' => true]);
        case 'enquete_proximo_codigo':
            $modelo = ($payload['entidade'] ?? '') === 'modelo';
            gestaoacademica_api_responder(['ok' => true, 'codigo' => enquetes::proximo_codigo(
                $modelo ? enquetes::TABELA_MODELO : enquetes::TABELA_TIPO,
                $modelo ? enquetes::PREFIXO_MODELO : enquetes::PREFIXO_TIPO
            )]);
        case 'estrutura_listar':
            gestaoacademica_api_responder(['ok' => true, 'setores' => estrutura::listar(estrutura::TABELA_SETOR), 'cargos' => estrutura::listar(estrutura::TABELA_CARGO), 'acoes' => estrutura::listar(estrutura::TABELA_ACAO), 'vinculos' => estrutura::listar_vinculos()]);
        case 'estrutura_detalhar':
            gestaoacademica_api_responder(['ok' => true, 'registro' => estrutura::detalhar((string) ($payload['entidade'] ?? ''), (int) ($payload['id'] ?? 0))]);
        case 'estrutura_excluir':
            $entidadeExcluida = (string) ($payload['entidade'] ?? '');
            $idExcluido = (int) ($payload['id'] ?? 0);
            estrutura::excluir($entidadeExcluida, $idExcluido, (int) $USER->id);
            gestaoacademica_api_auditar('estrutura_excluir', $entidadeExcluida, $idExcluido,
                'Exclusão de ' . $entidadeExcluida . ' #' . $idExcluido . '.');
            gestaoacademica_api_responder(['ok' => true]);
        case 'estrutura_proximo_codigo':
            // Setor, cargo e ação usam o mesmo código automático (prefixo + 4 números).
            $codigos = [
                'cargo' => [estrutura::TABELA_CARGO, estrutura::PREFIXO_CARGO],
                'acao' => [estrutura::TABELA_ACAO, estrutura::PREFIXO_ACAO],
            ];
            [$tabelaCodigo, $prefixoCodigo] = $codigos[(string) ($payload['entidade'] ?? '')]
                ?? [estrutura::TABELA_SETOR, estrutura::PREFIXO_SETOR];
            gestaoacademica_api_responder(['ok' => true, 'codigo' => estrutura::proximo_codigo(
                $tabelaCodigo, $prefixoCodigo
            )]);
        case 'estrutura_salvar':
            $tabelasEstrutura = [
                'setor' => estrutura::TABELA_SETOR,
                'cargo' => estrutura::TABELA_CARGO,
                'acao' => estrutura::TABELA_ACAO,
            ];
            $entidadeSalva = (string) ($payload['entidade'] ?? '');
            if (!isset($tabelasEstrutura[$entidadeSalva])) {
                throw new \moodle_exception('erro_tipo_invalido', 'local_gestaoacademica');
            }
            $id = estrutura::salvar_item($tabelasEstrutura[$entidadeSalva], $payload, (int) $USER->id);
            // Rótulo com acento no histórico (a chave da entidade fica sem acento).
            $rotulosEstrutura = ['setor' => 'Setor', 'cargo' => 'Cargo', 'acao' => 'Ação'];
            gestaoacademica_api_auditar('estrutura_salvar', $entidadeSalva, $id,
                $rotulosEstrutura[$entidadeSalva] . ' salvo: ' . (string) ($payload['name'] ?? ''), $payload);
            gestaoacademica_api_responder(['ok' => true, 'id' => $id]);
        case 'estrutura_vinculo':
            $id = estrutura::salvar_vinculo($payload, (int) $USER->id);
            // Sem nome de usuário no histórico: o id já identifica o vínculo (§16).
            gestaoacademica_api_auditar('estrutura_vinculo',
                auditoria::entidade('estrutura', 'vinculo'), $id,
                'Vínculo salvo para o usuário #' . (int) ($payload['userid'] ?? 0) . '.', [
                'userid' => (int) ($payload['userid'] ?? 0),
                'cargoids' => $payload['cargoids'] ?? [],
                'setorids' => $payload['setorids'] ?? [],
            ]);
            gestaoacademica_api_responder(['ok' => true, 'id' => $id]);
        case 'especialidade_listar':
            // Quadros alimentam a multisseleção da especialidade; especialidades, a lista de Cadastrados.
            gestaoacademica_api_responder(['ok' => true,
                'quadros' => especialidades::listar_quadros(),
                'especialidades' => especialidades::listar_especialidades()]);
        case 'especialidade_detalhar':
            gestaoacademica_api_responder(['ok' => true, 'registro' => especialidades::detalhar(
                (string) ($payload['entidade'] ?? ''),
                (int) ($payload['id'] ?? 0)
            )]);
        case 'especialidade_proximo_codigo':
            gestaoacademica_api_responder(['ok' => true, 'codigo' => especialidades::proximo_codigo(
                (string) ($payload['campo'] ?? 'quadro')
            )]);
        case 'especialidade_salvar':
            $campoEspecialidade = ($payload['entidade'] ?? '') === 'especialidade' ? 'especialidade' : 'quadro';
            $id = $campoEspecialidade === 'especialidade'
                ? especialidades::salvar_especialidade($payload, (int) $USER->id)
                : especialidades::salvar_quadro($payload, (int) $USER->id);
            gestaoacademica_api_auditar('especialidade_salvar', $campoEspecialidade, $id,
                ucfirst($campoEspecialidade) . ' salvo: ' . (string) ($payload['name'] ?? ''), $payload);
            gestaoacademica_api_responder(['ok' => true, 'id' => $id]);
        case 'especialidade_excluir':
            $campoExcluido = ($payload['entidade'] ?? '') === 'especialidade' ? 'especialidade' : 'quadro';
            $idExcluido = (int) ($payload['id'] ?? 0);
            especialidades::excluir($campoExcluido, $idExcluido, (int) $USER->id);
            gestaoacademica_api_auditar('especialidade_excluir', $campoExcluido, $idExcluido,
                'Exclusão de ' . $campoExcluido . ' #' . $idExcluido . '.');
            gestaoacademica_api_responder(['ok' => true]);
        case 'competencia_listar':
            // Tipos, competências e tipos de função alimentam os seletores; as listas
            // restantes alimentam Cadastrados.
            gestaoacademica_api_responder(['ok' => true,
                'tipos' => competencias::listar_tipos(),
                'competencias' => competencias::listar_competencias(),
                'perfis' => competencias::listar_perfis(),
                'funcaotipos' => competencias::listar_funcao_tipos(),
                'funcoescognitivas' => competencias::listar_funcoes_cognitivas()]);
        case 'competencia_detalhar':
            gestaoacademica_api_responder(['ok' => true, 'registro' => competencias::detalhar(
                (string) ($payload['entidade'] ?? ''),
                (int) ($payload['id'] ?? 0)
            )]);
        case 'competencia_proximo_codigo':
            gestaoacademica_api_responder(['ok' => true, 'codigo' => competencias::proximo_codigo(
                (string) ($payload['campo'] ?? competencias::TIPO)
            )]);
        case 'competencia_salvar':
            $campoCompetencia = gestaoacademica_api_campo_competencia($payload);
            $id = match ($campoCompetencia) {
                competencias::COMPETENCIA => competencias::salvar_competencia($payload, (int) $USER->id),
                competencias::FUNCAO_TIPO => competencias::salvar_funcao_tipo($payload, (int) $USER->id),
                competencias::FUNCAO_COGNITIVA => competencias::salvar_funcao_cognitiva($payload, (int) $USER->id),
                default => competencias::salvar_tipo($payload, (int) $USER->id),
            };
            gestaoacademica_api_auditar('competencia_salvar',
                auditoria::entidade('competencia', $campoCompetencia), $id,
                ucfirst($campoCompetencia) . ' salvo: ' . (string) ($payload['name'] ?? ''), $payload);
            gestaoacademica_api_responder(['ok' => true, 'id' => $id]);
        case 'competencia_excluir':
            $campoCompetenciaExcluida = gestaoacademica_api_campo_competencia($payload);
            $idExcluido = (int) ($payload['id'] ?? 0);
            competencias::excluir($campoCompetenciaExcluida, $idExcluido, (int) $USER->id);
            gestaoacademica_api_auditar('competencia_excluir',
                auditoria::entidade('competencia', $campoCompetenciaExcluida), $idExcluido,
                'Exclusão de ' . $campoCompetenciaExcluida . ' #' . $idExcluido . '.');
            gestaoacademica_api_responder(['ok' => true]);
        case 'perfil_proximo_codigo':
            gestaoacademica_api_responder(['ok' => true,
                'codigo' => competencias::proximo_codigo(competencias::PERFIL)]);
        case 'perfil_salvar':
            $idPerfil = competencias::salvar_perfil($payload, (int) $USER->id);
            gestaoacademica_api_auditar('perfil_salvar', competencias::PERFIL, $idPerfil,
                'Perfil salvo: ' . (string) ($payload['name'] ?? ''), $payload);
            gestaoacademica_api_responder(['ok' => true, 'id' => $idPerfil]);
        case 'perfil_excluir':
            $idPerfilExcluido = (int) ($payload['id'] ?? 0);
            competencias::excluir(competencias::PERFIL, $idPerfilExcluido, (int) $USER->id);
            gestaoacademica_api_auditar('perfil_excluir', competencias::PERFIL, $idPerfilExcluido,
                'Exclusão de perfil #' . $idPerfilExcluido . '.');
            gestaoacademica_api_responder(['ok' => true]);
        case 'funcao_listar':
            // Funções alimentam o multiselect do contexto; contextos, a lista de Cadastrados.
            gestaoacademica_api_responder(['ok' => true,
                'funcoes' => funcoes::listar_funcoes(),
                'contextos' => funcoes::listar_contextos()]);
        case 'funcao_detalhar':
            gestaoacademica_api_responder(['ok' => true, 'registro' => funcoes::detalhar(
                (string) ($payload['entidade'] ?? funcoes::FUNCAO),
                (int) ($payload['id'] ?? 0)
            )]);
        case 'funcao_proximo_codigo':
            gestaoacademica_api_responder(['ok' => true, 'codigo' => funcoes::proximo_codigo(
                (string) ($payload['campo'] ?? funcoes::FUNCAO)
            )]);
        case 'funcao_salvar':
            $campoFuncao = ($payload['entidade'] ?? '') === funcoes::CONTEXTO
                ? funcoes::CONTEXTO
                : funcoes::FUNCAO;
            $idFuncao = $campoFuncao === funcoes::CONTEXTO
                ? funcoes::salvar_contexto($payload, (int) $USER->id)
                : funcoes::salvar_funcao($payload, (int) $USER->id);
            gestaoacademica_api_auditar('funcao_salvar', $campoFuncao, $idFuncao,
                ucfirst($campoFuncao) . ' salvo: ' . (string) ($payload['name'] ?? ''), $payload);
            gestaoacademica_api_responder(['ok' => true, 'id' => $idFuncao]);
        case 'funcao_excluir':
            $campoFuncaoExcluido = ($payload['entidade'] ?? '') === funcoes::CONTEXTO
                ? funcoes::CONTEXTO
                : funcoes::FUNCAO;
            $idFuncaoExcluido = (int) ($payload['id'] ?? 0);
            funcoes::excluir($campoFuncaoExcluido, $idFuncaoExcluido, (int) $USER->id);
            gestaoacademica_api_auditar('funcao_excluir', $campoFuncaoExcluido, $idFuncaoExcluido,
                'Exclusão de ' . $campoFuncaoExcluido . ' #' . $idFuncaoExcluido . '.');
            gestaoacademica_api_responder(['ok' => true]);
        case 'programacao_listar':
            // As quatro listas alimentam as etapas e a aba Cadastrados da programação.
            gestaoacademica_api_responder(['ok' => true] + programacao::listar());
        case 'programacao_detalhar':
            $campoDetalheProgramacao = (string) ($payload['entidade'] ?? '');
            if (!in_array($campoDetalheProgramacao, [
                programacao::TIPO,
                programacao::AGENDA,
                programacao::MODELO,
                programacao::PROGRAMACAO,
            ], true)) {
                $campoDetalheProgramacao = programacao::TIPO;
            }
            gestaoacademica_api_responder(['ok' => true,
                'registro' => programacao::detalhar(
                    $campoDetalheProgramacao,
                    (int) ($payload['id'] ?? 0)
                )]);
        case 'programacao_eventos_moodle':
            // Referência de leitura: os eventos reais do Moodle no mês visível,
            // sem copiá-los para a programação.
            $inicioMoodle = (int) ($payload['inicio'] ?? 0);
            $fimMoodle = (int) ($payload['fim'] ?? 0);
            if ($inicioMoodle <= 0 || $fimMoodle <= $inicioMoodle) {
                throw new \moodle_exception('erro_data_invalida', 'local_gestaoacademica');
            }
            gestaoacademica_api_responder(['ok' => true,
                'eventos' => programacao::eventos_moodle($inicioMoodle, $fimMoodle, (int) $USER->id)]);
        case 'programacao_por_agenda':
            // A 4.ª etapa é a edição da programação da agenda; devolve a linha
            // única com seus dias e eventos (ou null numa agenda antiga).
            gestaoacademica_api_responder(['ok' => true,
                'registro' => programacao::por_agenda((int) ($payload['agendaid'] ?? 0))]);
        case 'programacao_proximo_codigo':
            gestaoacademica_api_responder(['ok' => true, 'codigo' => programacao::proximo_codigo(
                (string) ($payload['campo'] ?? programacao::TIPO)
            )]);
        case 'programacao_salvar':
            $campoProgramacao = (string) ($payload['entidade'] ?? '');
            if (!in_array($campoProgramacao, [
                programacao::TIPO,
                programacao::AGENDA,
                programacao::MODELO,
                programacao::PROGRAMACAO,
            ], true)) {
                $campoProgramacao = programacao::TIPO;
            }
            $idProgramacao = match ($campoProgramacao) {
                programacao::AGENDA => programacao::salvar_agenda($payload, (int) $USER->id),
                programacao::MODELO => programacao::salvar_modelo($payload, (int) $USER->id),
                programacao::PROGRAMACAO => programacao::salvar_programacao($payload, (int) $USER->id),
                default => programacao::salvar_tipo($payload, (int) $USER->id),
            };
            $descricaoProgramacao = match ($campoProgramacao) {
                programacao::TIPO => 'Tipo de agenda salvo: ' . (string) ($payload['name'] ?? ''),
                programacao::AGENDA => 'Agenda salva: ' . (string) ($payload['name'] ?? ''),
                programacao::MODELO => 'Modelo de horário salvo: ' . (string) ($payload['name'] ?? ''),
                default => 'Programação salva para a agenda #' . (int) ($payload['agendaid'] ?? 0) . '.',
            };
            gestaoacademica_api_auditar('programacao_salvar',
                auditoria::entidade('programacao', $campoProgramacao), $idProgramacao,
                $descricaoProgramacao, $payload);
            gestaoacademica_api_responder(['ok' => true, 'id' => $idProgramacao]);
        case 'programacao_excluir':
            $campoProgramacaoExcluido = (string) ($payload['entidade'] ?? '');
            if (!in_array($campoProgramacaoExcluido, [
                programacao::TIPO,
                programacao::AGENDA,
                programacao::MODELO,
                programacao::PROGRAMACAO,
            ], true)) {
                $campoProgramacaoExcluido = programacao::TIPO;
            }
            $idProgramacaoExcluido = (int) ($payload['id'] ?? 0);
            programacao::excluir($campoProgramacaoExcluido, $idProgramacaoExcluido, (int) $USER->id);
            gestaoacademica_api_auditar('programacao_excluir',
                auditoria::entidade('programacao', $campoProgramacaoExcluido), $idProgramacaoExcluido,
                'Exclusão de ' . $campoProgramacaoExcluido . ' #' . $idProgramacaoExcluido . '.');
            gestaoacademica_api_responder(['ok' => true]);
        case 'publicacao_listar':
            // Tipos e modelos alimentam os dropdowns; publicações, a lista de Cadastrados.
            gestaoacademica_api_responder(['ok' => true,
                'tipos' => publicacoes::listar_tipos(),
                'modelos' => publicacoes::listar_modelos(),
                'publicacoes' => publicacoes::listar()]);
        case 'publicacao_detalhar':
            $campoDetalhePublicacao = (string) ($payload['entidade'] ?? '');
            if (!in_array($campoDetalhePublicacao, ['tipo', 'modelo', 'publicacao'], true)) {
                $campoDetalhePublicacao = 'tipo';
            }
            gestaoacademica_api_responder(['ok' => true,
                'registro' => publicacoes::detalhar_entidade(
                    $campoDetalhePublicacao,
                    (int) ($payload['id'] ?? 0)
                )]);
        case 'publicacao_proximo_codigo':
            // Só o tipo (TPBL) e o modelo (MPBL) têm código na tela; o da publicação
            // é gerado na gravação e o formulário não o exibe.
            $campoCodigoPublicacao = (string) ($payload['campo'] ?? 'tipo');
            if ($campoCodigoPublicacao !== 'modelo') {
                $campoCodigoPublicacao = 'tipo';
            }
            gestaoacademica_api_responder(['ok' => true,
                'codigo' => publicacoes::proximo_codigo($campoCodigoPublicacao)]);
        case 'publicacao_salvar':
            // Editar e criar compartilham a ação; o histórico distingue os dois.
            $entidadePublicacao = (string) ($payload['entidade'] ?? '');
            if (!in_array($entidadePublicacao, ['tipo', 'modelo', 'publicacao'], true)) {
                $entidadePublicacao = 'tipo';
            }
            $editandoPublicacao = (int) ($payload['id'] ?? 0) > 0;
            if ($entidadePublicacao === 'modelo') {
                $idPublicacao = publicacoes::salvar_modelo($payload, (int) $USER->id);
            } else if ($entidadePublicacao === 'publicacao') {
                $idPublicacao = publicacoes::salvar($payload, (int) $USER->id);
            } else {
                $idPublicacao = publicacoes::salvar_tipo($payload, (int) $USER->id);
            }
            $descricaoPublicacao = match ($entidadePublicacao) {
                'tipo' => ($editandoPublicacao ? 'Tipo de publicação editado: ' : 'Tipo de publicação salvo: ')
                    . (string) ($payload['name'] ?? ''),
                'modelo' => ($editandoPublicacao ? 'Modelo de publicação editado: ' : 'Modelo de publicação salvo: ')
                    . (string) ($payload['name'] ?? ''),
                default => 'Publicação encaminhada com o modelo #' . (int) ($payload['modeloid'] ?? 0) . '.',
            };
            gestaoacademica_api_auditar('publicacao_salvar',
                auditoria::entidade('publicacao', $entidadePublicacao), $idPublicacao,
                $descricaoPublicacao, $payload);
            gestaoacademica_api_responder(['ok' => true, 'id' => $idPublicacao]);
        case 'publicacao_excluir':
            $entidadePublicacaoExcluida = (string) ($payload['entidade'] ?? '');
            if (!in_array($entidadePublicacaoExcluida, ['tipo', 'modelo', 'publicacao'], true)) {
                $entidadePublicacaoExcluida = 'tipo';
            }
            $idPublicacaoExcluido = (int) ($payload['id'] ?? 0);
            if ($entidadePublicacaoExcluida === 'modelo') {
                publicacoes::excluir_modelo($idPublicacaoExcluido);
            } else if ($entidadePublicacaoExcluida === 'publicacao') {
                publicacoes::excluir($idPublicacaoExcluido);
            } else {
                publicacoes::excluir_tipo($idPublicacaoExcluido);
            }
            gestaoacademica_api_auditar('publicacao_excluir',
                auditoria::entidade('publicacao', $entidadePublicacaoExcluida),
                $idPublicacaoExcluido,
                'Exclusão de ' . $entidadePublicacaoExcluida . ' de publicação #' . $idPublicacaoExcluido . '.');
            gestaoacademica_api_responder(['ok' => true]);
        case 'boletim_listar':
            // Boletim de Caixas: posts entregues na caixa do usuário depois do arquivamento.
            gestaoacademica_api_responder(['ok' => true,
                'publicacoes' => publicacoes::boletim((int) $USER->id, (int) ($payload['limite'] ?? 20))]);
        case 'lista_presenca_listar':
            // Tipos e motivos alimentam os dropdowns; as listas, Cadastrados.
            gestaoacademica_api_responder(['ok' => true] + listas_presenca::listar());
        case 'lista_presenca_detalhar':
            $entidadeLista = (string) ($payload['entidade'] ?? '');
            $idLista = (int) ($payload['id'] ?? 0);
            $registroLista = match ($entidadeLista) {
                listas_presenca::MOTIVO => listas_presenca::detalhar_motivo($idLista),
                listas_presenca::LISTA => listas_presenca::detalhar_lista($idLista),
                default => listas_presenca::detalhar_tipo($idLista),
            };
            gestaoacademica_api_responder(['ok' => true, 'registro' => $registroLista]);
        case 'lista_presenca_proximo_codigo':
            gestaoacademica_api_responder(['ok' => true, 'codigo' => listas_presenca::proximo_codigo(
                (string) ($payload['campo'] ?? listas_presenca::TIPO)
            )]);
        case 'lista_presenca_salvar':
            $entidadeListaSalva = (string) ($payload['entidade'] ?? '');
            $idListaSalva = match ($entidadeListaSalva) {
                listas_presenca::MOTIVO => listas_presenca::salvar_motivo($payload, (int) $USER->id),
                listas_presenca::LISTA => listas_presenca::salvar_lista($payload, (int) $USER->id),
                default => listas_presenca::salvar_tipo($payload, (int) $USER->id),
            };
            // A lista carrega presenças individuais: a trilha guarda só o resumo.
            $dadosAuditoriaLista = $entidadeListaSalva === listas_presenca::LISTA
                ? [
                    'tipoid' => (int) ($payload['tipoid'] ?? 0),
                    'projetoid' => (int) ($payload['projetoid'] ?? 0),
                    'eventos' => count(is_array($payload['eventos'] ?? null) ? $payload['eventos'] : []),
                    'alunos' => count(is_array($payload['alunos'] ?? null) ? $payload['alunos'] : []),
                ]
                : $payload;
            gestaoacademica_api_auditar('lista_presenca_salvar',
                auditoria::entidade('lista_presenca', $entidadeListaSalva), $idListaSalva,
                'Lista de presença: ' . $entidadeListaSalva . ' salvo: ' . (string) ($payload['name'] ?? ''),
                $dadosAuditoriaLista);
            gestaoacademica_api_responder(['ok' => true, 'id' => $idListaSalva]);
        case 'lista_presenca_excluir':
            $entidadeListaExcluida = (string) ($payload['entidade'] ?? '');
            $idListaExcluida = (int) ($payload['id'] ?? 0);
            if ($entidadeListaExcluida === listas_presenca::MOTIVO) {
                listas_presenca::excluir_motivo($idListaExcluida);
            } else if ($entidadeListaExcluida === listas_presenca::LISTA) {
                listas_presenca::excluir_lista($idListaExcluida);
            } else {
                listas_presenca::excluir_tipo($idListaExcluida);
            }
            gestaoacademica_api_auditar('lista_presenca_excluir',
                auditoria::entidade('lista_presenca', $entidadeListaExcluida), $idListaExcluida,
                'Exclusão de ' . $entidadeListaExcluida . ' da lista de presença #' . $idListaExcluida . '.');
            gestaoacademica_api_responder(['ok' => true]);
        case 'lista_presenca_eventos':
            // Calendário da lista: eventos da programação nas unidades em que o
            // usuário é docente por publicação em vigor.
            $inicioLista = (int) ($payload['inicio'] ?? 0);
            $fimLista = (int) ($payload['fim'] ?? 0);
            if ($inicioLista <= 0 || $fimLista <= $inicioLista) {
                throw new \moodle_exception('erro_data_invalida', 'local_gestaoacademica');
            }
            gestaoacademica_api_responder(['ok' => true, 'eventos' => listas_presenca::eventos_do_mes(
                (int) ($payload['agendaid'] ?? 0), $inicioLista, $fimLista, (int) $USER->id
            )]);
        case 'lista_presenca_projetos':
            gestaoacademica_api_responder(['ok' => true, 'projetos' => listas_presenca::projetos_das_unidades(
                is_array($payload['unidadeids'] ?? null) ? $payload['unidadeids'] : []
            )]);
        case 'lista_presenca_estudantes':
            $cursoLista = (int) ($payload['cursoid'] ?? 0);
            $projetoLista = (int) ($payload['projetoid'] ?? 0);
            $estudantesLista = $projetoLista > 0
                ? listas_presenca::estudantes_do_projeto($cursoLista, $projetoLista,
                    is_array($payload['unidadeids'] ?? null) ? $payload['unidadeids'] : [])
                : listas_presenca::estudantes_do_curso($cursoLista);
            gestaoacademica_api_responder(['ok' => true, 'estudantes' => $estudantesLista]);
        case 'lista_presenca_obter':
            // Caixa: a autorização é a linha da caixa e a primeira etapa do usuário.
            gestaoacademica_api_responder(['ok' => true,
                'registro' => listas_presenca::obter_para_caixa(
                    (int) ($payload['enqueteid'] ?? 0), (int) $USER->id
                )]);
        case 'lista_presenca_motivos_salvar':
            $enqueteListaMotivos = (int) ($payload['enqueteid'] ?? 0);
            $motivosLista = is_array($payload['motivos'] ?? null) ? $payload['motivos'] : [];
            $resultadoLista = listas_presenca::salvar_motivos($enqueteListaMotivos, (int) $USER->id, $motivosLista);
            gestaoacademica_api_auditar('lista_presenca_motivos', 'lista_presenca', $enqueteListaMotivos,
                'Motivos dos ausentes informados na lista de presença #' . $enqueteListaMotivos
                . ': ' . count($motivosLista) . ' estudante(s).');
            gestaoacademica_api_responder(['ok' => true] + $resultadoLista);
        case 'unidade_listar':
            // As quatro listas alimentam os dropdowns e a aba Cadastrados do currículo.
            gestaoacademica_api_responder(['ok' => true,
                'tipos' => unidades::listar_tipos(),
                'unidades' => unidades::listar_unidades(),
                'ementas' => unidades::listar_ementas(),
                'tiposconteudo' => unidades::listar_tipos_conteudo(),
                'elementos' => unidades::listar_elementos()]);
        case 'unidade_detalhar':
            // O detalhe da ementa abre o conteúdo de aprendizagem pelo id (AGENTS.md §16).
            $campoDetalheUnidade = (string) ($payload['entidade'] ?? '');
            if (!in_array($campoDetalheUnidade,
                    [unidades::TIPO, unidades::UNIDADE, unidades::EMENTA, unidades::TIPO_CONTEUDO, unidades::ELEMENTO], true)) {
                $campoDetalheUnidade = unidades::TIPO;
            }
            gestaoacademica_api_responder(['ok' => true,
                'registro' => unidades::detalhar($campoDetalheUnidade, (int) ($payload['id'] ?? 0))]);
        case 'unidade_proximo_codigo':
            gestaoacademica_api_responder(['ok' => true, 'codigo' => unidades::proximo_codigo(
                (string) ($payload['campo'] ?? unidades::TIPO)
            )]);
        case 'unidade_salvar':
            $campoUnidade = (string) ($payload['entidade'] ?? '');
            if (!in_array($campoUnidade,
                    [unidades::TIPO, unidades::UNIDADE, unidades::EMENTA, unidades::TIPO_CONTEUDO, unidades::ELEMENTO], true)) {
                $campoUnidade = unidades::TIPO;
            }
            if ($campoUnidade === unidades::UNIDADE) {
                $idUnidade = unidades::salvar_unidade($payload, (int) $USER->id);
            } else if ($campoUnidade === unidades::EMENTA) {
                $idUnidade = unidades::salvar_ementa($payload, (int) $USER->id);
            } else if ($campoUnidade === unidades::TIPO_CONTEUDO) {
                $idUnidade = unidades::salvar_tipo_conteudo($payload, (int) $USER->id);
            } else if ($campoUnidade === unidades::ELEMENTO) {
                $idUnidade = unidades::salvar_elemento($payload, (int) $USER->id);
            } else {
                $idUnidade = unidades::salvar_tipo($payload, (int) $USER->id);
            }
            gestaoacademica_api_auditar('unidade_salvar', $campoUnidade, $idUnidade,
                ucfirst($campoUnidade) . ' salvo: ' . (string) ($payload['name'] ?? ''), $payload);
            gestaoacademica_api_responder(['ok' => true, 'id' => $idUnidade]);
        case 'unidade_arquivo_importar':
            // O documento foi guardado no rascunho pelo ajax/arquivo.php: a
            // importação relê o arquivo do rascunho, sem confiar na prévia (§9).
            $importado = unidade_arquivo::importar_rascunho(
                (int) ($payload['draftitemid'] ?? 0),
                (int) $USER->id
            );
            $primeiraUnidade = (int) ($importado['unidades'][0]['id'] ?? 0);
            // A trilha usa a mesma entidade da gravação manual ('unidade'), para o
            // detalhe da unidade curricular mostrar a importação junto do histórico.
            gestaoacademica_api_auditar('unidade_arquivo_importar', unidades::UNIDADE, $primeiraUnidade,
                'Importação do plano de unidade curricular ' . $importado['arquivo']
                    . ': ' . count($importado['unidades']) . ' unidade(s), '
                    . $importado['ementas'] . ' ementa(s), '
                    . $importado['conteudos'] . ' conteúdo(s).', [
                        'arquivo' => $importado['arquivo'],
                        'unidades' => $importado['unidades'],
                        'ementas' => $importado['ementas'],
                        'conteudos' => $importado['conteudos'],
                        'ignorados' => $importado['ignorados'],
                    ]);
            gestaoacademica_api_responder(['ok' => true] + $importado);
        case 'unidade_excluir':
            $campoUnidadeExcluido = (string) ($payload['entidade'] ?? '');
            if (!in_array($campoUnidadeExcluido,
                    [unidades::TIPO, unidades::UNIDADE, unidades::EMENTA, unidades::TIPO_CONTEUDO, unidades::ELEMENTO], true)) {
                $campoUnidadeExcluido = unidades::TIPO;
            }
            $idUnidadeExcluido = (int) ($payload['id'] ?? 0);
            unidades::excluir($campoUnidadeExcluido, $idUnidadeExcluido, (int) $USER->id);
            gestaoacademica_api_auditar('unidade_excluir', $campoUnidadeExcluido, $idUnidadeExcluido,
                'Exclusão de ' . $campoUnidadeExcluido . ' #' . $idUnidadeExcluido . '.');
            gestaoacademica_api_responder(['ok' => true]);
        case 'curriculo_listar':
            // Todas as listas do fluxo do currículo de uma vez: alimenta dropdowns e Cadastrados.
            gestaoacademica_api_responder(['ok' => true] + curriculos::listar());
        case 'curriculo_proximo_codigo':
            gestaoacademica_api_responder(['ok' => true, 'codigo' => curriculos::proximo_codigo(
                (string) ($payload['campo'] ?? curriculos::MODULO)
            )]);
        case 'curriculo_quizzes':
            // Só os quizzes dos cursos vinculados às unidades curriculares escolhidas (§16).
            gestaoacademica_api_responder(['ok' => true, 'quizzes' => curriculos::quizzes_das_unidades(
                is_array($payload['unidadecurricularids'] ?? null) ? $payload['unidadecurricularids'] : []
            )]);
        case 'curriculo_salvar':
            $entidadeCurriculo = (string) ($payload['entidade'] ?? '');
            if ($entidadeCurriculo === curriculos::PERIODO) {
                $idCurriculo = curriculos::salvar_periodo($payload, (int) $USER->id);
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
            gestaoacademica_api_auditar('curriculo_salvar',
                auditoria::entidade('curriculo', $entidadeCurriculo), $idCurriculo,
                ucfirst($entidadeCurriculo) . ' do currículo salvo: ' . (string) ($payload['name'] ?? ''), $payload);
            gestaoacademica_api_responder(['ok' => true, 'id' => $idCurriculo]);
        case 'curriculo_excluir':
            $entidadeCurriculoExcluida = (string) ($payload['entidade'] ?? '');
            $idCurriculoExcluido = (int) ($payload['id'] ?? 0);
            curriculos::excluir($entidadeCurriculoExcluida, $idCurriculoExcluido, (int) $USER->id);
            gestaoacademica_api_auditar('curriculo_excluir',
                auditoria::entidade('curriculo', $entidadeCurriculoExcluida), $idCurriculoExcluido,
                'Exclusão de ' . $entidadeCurriculoExcluida . ' do currículo #' . $idCurriculoExcluido . '.');
            gestaoacademica_api_responder(['ok' => true]);
        case 'curriculo_vinculos_salvar':
            $idCurriculoVinculo = (int) ($payload['curriculoid'] ?? 0);
            $totalVinculos = curriculos::salvar_vinculos(
                $idCurriculoVinculo,
                is_array($payload['vinculos'] ?? null) ? $payload['vinculos'] : [],
                (int) $USER->id
            );
            gestaoacademica_api_auditar('curriculo_vinculos_salvar', 'curriculo', $idCurriculoVinculo,
                'Vínculos do currículo #' . $idCurriculoVinculo . ' salvos: ' . $totalVinculos . ' unidade(s).', [
                    'curriculoid' => $idCurriculoVinculo,
                    'vinculos' => $totalVinculos,
                ]);
            gestaoacademica_api_responder(['ok' => true, 'vinculos' => $totalVinculos]);
        case 'curriculo_prerequisitos_salvar':
            // O pré-requisito é da unidade curricular vinculada ao currículo, não do currículo.
            $idVinculoPrerequisito = (int) ($payload['vinculoid'] ?? 0);
            $prerequisitoids = is_array($payload['prerequisitoids'] ?? null) ? $payload['prerequisitoids'] : [];
            curriculos::salvar_prerequisitos($idVinculoPrerequisito, $prerequisitoids, (int) $USER->id);
            gestaoacademica_api_auditar('curriculo_prerequisitos_salvar',
                auditoria::entidade('curriculo', 'vinculo'), $idVinculoPrerequisito,
                'Pré-requisitos da unidade curricular do vínculo #' . $idVinculoPrerequisito . ' salvos.', [
                    'vinculoid' => $idVinculoPrerequisito,
                    'prerequisitoids' => $prerequisitoids,
                ]);
            gestaoacademica_api_responder(['ok' => true]);
        case 'projeto_listar':
            gestaoacademica_api_responder(['ok' => true] + projetos::listar());
        case 'projeto_proximo_codigo':
            gestaoacademica_api_responder(['ok' => true, 'codigo' => projetos::proximo_codigo()]);
        case 'projeto_salvar':
            $idProjeto = projetos::salvar_projeto($payload, (int) $USER->id);
            gestaoacademica_api_auditar('projeto_salvar', projetos::PROJETO, $idProjeto,
                'Projeto pedagógico salvo: ' . (string) ($payload['name'] ?? ''), $payload);
            gestaoacademica_api_responder(['ok' => true, 'id' => $idProjeto]);
        case 'projeto_excluir':
            $idProjetoExcluido = (int) ($payload['id'] ?? 0);
            projetos::excluir($idProjetoExcluido, (int) $USER->id);
            gestaoacademica_api_auditar('projeto_excluir', projetos::PROJETO, $idProjetoExcluido,
                'Exclusão de projeto pedagógico #' . $idProjetoExcluido . '.');
            gestaoacademica_api_responder(['ok' => true]);
        case 'curso_listar':
            gestaoacademica_api_responder(['ok' => true] + cursos::listar());
        case 'curso_proximo_codigo':
            gestaoacademica_api_responder(['ok' => true, 'codigo' => cursos::proximo_codigo(
                ($payload['campo'] ?? '') === cursos::CURSO ? cursos::CURSO : cursos::TIPO
            )]);
        case 'curso_salvar':
            $entidadeCurso = ($payload['entidade'] ?? '') === cursos::CURSO ? cursos::CURSO : cursos::TIPO;
            $idCurso = $entidadeCurso === cursos::CURSO
                ? cursos::salvar_curso($payload, (int) $USER->id)
                : cursos::salvar_tipo($payload, (int) $USER->id);
            gestaoacademica_api_auditar('curso_salvar', $entidadeCurso, $idCurso,
                ucfirst($entidadeCurso) . ' salvo: ' . (string) ($payload['name'] ?? ''), $payload);
            gestaoacademica_api_responder(['ok' => true, 'id' => $idCurso]);
        case 'curso_excluir':
            $entidadeCursoExcluida = in_array($payload['entidade'] ?? '', [cursos::CURSO, cursos::VINCULO], true)
                ? (string) $payload['entidade'] : cursos::TIPO;
            $idCursoExcluido = (int) ($payload['id'] ?? 0);
            cursos::excluir($entidadeCursoExcluida, $idCursoExcluido, (int) $USER->id);
            gestaoacademica_api_auditar('curso_excluir', $entidadeCursoExcluida, $idCursoExcluido,
                'Exclusão de ' . $entidadeCursoExcluida . ' #' . $idCursoExcluido . '.');
            gestaoacademica_api_responder(['ok' => true]);
        case 'curso_vinculo_salvar':
            $idCursoVinculo = cursos::salvar_vinculo($payload, (int) $USER->id);
            gestaoacademica_api_auditar('curso_vinculo_salvar', cursos::VINCULO, $idCursoVinculo,
                'Vínculo do curso acadêmico salvo: curso #' . (int) ($payload['cursoid'] ?? 0)
                    . ', projeto #' . (int) ($payload['projetoid'] ?? 0) . '.', [
                    'cursoid' => (int) ($payload['cursoid'] ?? 0),
                    'projetoid' => (int) ($payload['projetoid'] ?? 0),
                    'curriculoid' => (int) ($payload['curriculoid'] ?? 0),
                    'perfilid' => (int) ($payload['perfilid'] ?? 0),
                ]);
            gestaoacademica_api_responder(['ok' => true, 'id' => $idCursoVinculo]);
        case 'curso_vinculo_excluir':
            $idCursoVinculoExcluido = (int) ($payload['id'] ?? 0);
            cursos::excluir(cursos::VINCULO, $idCursoVinculoExcluido, (int) $USER->id);
            gestaoacademica_api_auditar('curso_vinculo_excluir', cursos::VINCULO, $idCursoVinculoExcluido,
                'Exclusão de vínculo do curso acadêmico #' . $idCursoVinculoExcluido . '.');
            gestaoacademica_api_responder(['ok' => true]);
        case 'caixa_listar':
            // Cada usuário só vê a própria caixa: o id vem da sessão, nunca do payload.
            $caixa = (string) ($payload['caixa'] ?? caixas::ENTRADA);
            if ($caixa !== caixas::ENTRADA && $caixa !== caixas::SAIDA) {
                gestaoacademica_api_responder(['ok' => false, 'error' => 'Caixa inválida.'], 400);
            }
            gestaoacademica_api_responder(['ok' => true, 'enquetes' => caixas::listar((int) $USER->id, $caixa)]);
        case 'caixa_obter':
            // A caixa do usuário é a autorização: o id da enquete sozinho não dá acesso.
            gestaoacademica_api_responder(['ok' => true] + caixas::obter((int) ($payload['enqueteid'] ?? 0), (int) $USER->id));
        case 'caixa_historico':
            gestaoacademica_api_responder(['ok' => true] + caixas::historico((int) ($payload['enqueteid'] ?? 0), (int) $USER->id));
        case 'arquivo_listar':
            gestaoacademica_api_responder(['ok' => true, 'enquetes' => caixas::arquivadas((int) $USER->id)]);
        case 'analise_listar':
            gestaoacademica_api_responder(['ok' => true, 'enquetes' => caixas::analise_listar((int) $USER->id)]);
        case 'analise_resultado':
            gestaoacademica_api_responder(['ok' => true] + caixas::analise_resultado((int) ($payload['enqueteid'] ?? 0), (int) $USER->id));
        case 'arquivo_resultado':
            gestaoacademica_api_responder(['ok' => true] + caixas::arquivo_resultado((int) ($payload['enqueteid'] ?? 0), (int) $USER->id));
        case 'etapa_concluir':
            $enqueteEtapa = (int) ($payload['enqueteid'] ?? 0);
            $resultadoEtapa = caixas::concluir_etapa(
                $enqueteEtapa,
                (int) $USER->id,
                isset($payload['parecer']) ? (string) $payload['parecer'] : null
            );
            $descricaoEtapa = $resultadoEtapa['arquivada']
                ? 'Fluxo concluído e enquete arquivada.'
                : 'Etapa de ' . $resultadoEtapa['etapa'] . ' concluída.';
            gestaoacademica_api_auditar('etapa_concluir', 'enquete', $enqueteEtapa, $descricaoEtapa, [
                'enqueteid' => $enqueteEtapa,
                'etapa' => $resultadoEtapa['etapa'],
                'ordem' => $resultadoEtapa['ordem'],
                'proxima' => $resultadoEtapa['proxima'],
            ]);
            gestaoacademica_api_responder(['ok' => true] + $resultadoEtapa);
        case 'caixa_responder':
            $enqueteRespondida = (int) ($payload['enqueteid'] ?? 0);
            caixas::responder($enqueteRespondida, (int) $USER->id, is_array($payload['respostas'] ?? null) ? $payload['respostas'] : []);
            // Só a quantidade de respostas: o conteúdo é dado pessoal e fica apenas na tabela de respostas.
            gestaoacademica_api_auditar('caixa_responder', 'enquete', $enqueteRespondida, 'Enquete respondida.', [
                'enqueteid' => $enqueteRespondida,
                'respostas' => is_array($payload['respostas'] ?? null) ? count($payload['respostas']) : 0,
            ]);
            gestaoacademica_api_responder(['ok' => true]);
        case 'auditoria_listar':
            // Histórico do registro para o drawer de detalhe (somente leitura).
            gestaoacademica_api_responder(['ok' => true, 'registros' => auditoria::listar(
                (string) ($payload['entidade'] ?? ''),
                (int) ($payload['itemid'] ?? 0)
            )]);
        case 'enquete_salvar':
            $tabela = (string) ($payload['entidade'] ?? '');
            // Editar e criar compartilham a ação; o histórico precisa distinguir os dois.
            $editando = (int) ($payload['id'] ?? 0) > 0;
            if ($tabela === 'tipo') {
                $id = enquetes::salvar_tipo($payload, (int) $USER->id);
                $descricaoAuditoria = $editando ? 'Tipo de enquete editado: ' : 'Tipo de enquete salvo: ';
            } else if ($tabela === 'modelo') {
                $id = enquetes::salvar_modelo($payload, (int) $USER->id);
                $descricaoAuditoria = $editando ? 'Modelo de enquete editado: ' : 'Modelo de enquete salvo: ';
            } else {
                $id = enquetes::salvar_enquete($payload, (int) $USER->id);
                $descricaoAuditoria = $editando ? 'Enquete editada: ' : 'Enquete encaminhada: ';
            }
            gestaoacademica_api_auditar('enquete_salvar',
                auditoria::entidade('enquete', $tabela), $id,
                $descricaoAuditoria . (string) ($payload['name'] ?? ''), $payload);
            gestaoacademica_api_responder(['ok' => true, 'id' => $id]);
        case 'salvar':
            $id = gestor::salvar($tipo, $payload, (int) $USER->id);
            gestaoacademica_api_auditar('salvar', $tipo, $id, ucfirst($tipo) . ' salvo: ' . (string) ($payload['name'] ?? ''), $payload);
            gestaoacademica_api_responder(['ok' => true, 'id' => $id]);
    }
} catch (\moodle_exception $e) {
    // Exceção de domínio: a mensagem é neutra e já vem traduzida.
    gestaoacademica_api_responder(['ok' => false, 'error' => $e->getMessage()], 400);
} catch (\Throwable $e) {
    // Erro inesperado: registra no log e devolve mensagem genérica (AGENTS.md §14).
    debugging($e->getMessage(), DEBUG_DEVELOPER);
    gestaoacademica_api_responder(['ok' => false, 'error' => 'Erro interno. Tente novamente.'], 500);
}
