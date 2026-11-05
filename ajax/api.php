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
use local_gestaoacademica\local\servicos\avaliacao_aprendizagem;
use local_gestaoacademica\local\servicos\caixas;
use local_gestaoacademica\local\servicos\classificador;
use local_gestaoacademica\local\servicos\cognitivo;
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
 * A tela manda o campo em `entidade`; valor desconhecido cai na competência, a
 * etapa inicial do fluxo.
 *
 * @param array $payload corpo da requisição
 * @return string uma das etapas de competencias::CAMPOS
 */
function gestaoacademica_api_campo_competencia(array $payload): string {
    $entidade = (string) ($payload['entidade'] ?? competencias::COMPETENCIA);
    return in_array($entidade, competencias::CAMPOS, true) ? $entidade : competencias::COMPETENCIA;
}

/**
 * Etapa do fluxo de especialidades a que a requisição se refere.
 *
 * A tela manda o campo em `entidade`; valor desconhecido cai no quadro, como
 * antes da etapa de certificação existir.
 *
 * @param array $payload corpo da requisição
 * @return string quadro, especialidade ou certificacao
 */
function gestaoacademica_api_campo_especialidade(array $payload): string {
    $entidade = (string) ($payload['entidade'] ?? 'quadro');
    return in_array($entidade, ['quadro', 'especialidade', 'certificacao'], true) ? $entidade : 'quadro';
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
    // Acesso: qualquer usuário logado pode preencher e enviar os cinco fluxos
    // pelo formulário alternativo da seção Acesso (§15). As leituras abaixo são
    // as listas que esses formulários precisam (tipos, modalidades, grupos, pessoas,
    // estrutura, unidades e programação); o `switch` reforça que, sem manage, só
    // o registro novo é gravado — cadastrar ou editar as etapas continua exigindo
    // a capability de escrita.
    'listar' => null,
    'detalhar' => capabilities::VIEW,
    'usuarios_buscar' => null,
    'coortes' => capabilities::VIEW,
    'proximo_codigo' => capabilities::VIEW,
    'usuarios_grupos' => capabilities::VIEW,
    'usuarios_turmas' => capabilities::VIEW,
    'usuarios_subturmas' => capabilities::VIEW,
    'salvar' => capabilities::MANAGE,
    'excluir' => capabilities::MANAGE,
    // Exclusão em lote da lista de Cadastrados (subturma): os ids marcados vão
    // na mesma transação, com uma linha de auditoria para o lote.
    'excluir_lote' => capabilities::MANAGE,
    'previa' => capabilities::MANAGE,
    'exportar' => capabilities::VIEW,
    'modalidade' => capabilities::MANAGE,
    'importar' => capabilities::MANAGE,
    'fluxo_tipo_listar' => null,
    'fluxo_tipo_salvar' => capabilities::MANAGE,
    'fluxo_tipo_excluir' => capabilities::MANAGE,
    'informe_modalidade_listar' => null,
    'informe_modalidade_salvar' => capabilities::MANAGE,
    'informe_modalidade_excluir' => capabilities::MANAGE,
    'informe_modalidade_texto_listar' => null,
    'informe_modalidade_texto_salvar' => capabilities::MANAGE,
    'informe_modalidade_texto_excluir' => capabilities::MANAGE,
    'informe_proximo_codigo' => null,
    'informe_listar' => capabilities::VIEW,
    'informe_detalhar' => capabilities::VIEW,
    'informe_salvar' => null,
    'informe_excluir' => capabilities::MANAGE,
    // Troca de informações do informe durante a análise: quem autoriza é a etapa
    // atual do fluxo e o criador do informe, checados no serviço (§11).
    'informe_reenvio_listar' => null,
    'informe_reenviar' => null,
    // Marcar a check-list não tem capability própria: quem autoriza é a etapa atual
    // do fluxo, como na Análise, no Arquivo e na Caixa (§15).
    // Check-list do informe e do aviso: a autorização é a etapa atual do
    // fluxo (responsável pela análise), checada no serviço.
    'checklist_atualizar' => null,
    // Classificador de itens avaliativos (Corpo docente): ler os bancos e as
    // questões com view, gravar as relações com manage.
    'classificador_categorias' => capabilities::VIEW,
    'classificador_questoes' => capabilities::VIEW,
    'classificador_questao' => capabilities::VIEW,
    'classificador_funcoes' => capabilities::VIEW,
    'classificador_relacoes' => capabilities::VIEW,
    'classificador_exportar' => capabilities::VIEW,
    'classificador_modelo' => capabilities::VIEW,
    'classificador_previa' => capabilities::MANAGE,
    'classificador_importar' => capabilities::MANAGE,
    'classificador_relacionar' => capabilities::MANAGE,
    // Catálogo público do envio (GA-08): só as modalidades de fluxo de enquete, as
    // modalidades e o tipo de cada pergunta — sem registros nem destinatários.
    'enquete_catalogo' => null,
    // Lista de Cadastrados de enquete: leitura do plugin, com o resultado
    // filtrado por usuário e sem os atributos internos (§14).
    'enquete_listar' => capabilities::VIEW,
    'enquete_detalhar' => capabilities::VIEW,
    'enquete_salvar' => null,
    'enquete_excluir' => capabilities::MANAGE,
    // Título sugerido do Acesso à enquete: leitura sem capability, como os
    // demais `*_proximo_codigo` dos formulários de Acesso (§12).
    'enquete_proximo_codigo' => null,
    // Painel executivo: lê os mesmos resumos do Relatório.
    'dashboard_resumo' => capabilities::VIEW,
    'relatorio_listar' => capabilities::VIEW,
    // Relatórios por estudante: leitura com view, parecer com manage.
    // Relatórios por estudante: a leitura abre também para quem tem designação em
    // vigor, que é o perfil do docente no Relatório (§15).
    'neuro_usuarios' => capabilities::RELATORIOS_DISCENTE,
    'neuro_relatorio' => capabilities::RELATORIOS_DISCENTE,
    'neuro_evidencias' => capabilities::RELATORIOS_DISCENTE,
    'neuro_item' => capabilities::RELATORIOS_DISCENTE,
    'neuro_parecer_salvar' => capabilities::MANAGE,
    // Parecer cognitivo orientado por evidência: leitura das evidências e da
    // lista com a mesma leitura do relatório; a gravação é de escrita (`manage`)
    // e o texto é sempre do professor (§9 e §10).
    'cognitivo_parecer_evidencias' => capabilities::RELATORIOS_DISCENTE,
    'cognitivo_parecer_listar' => capabilities::RELATORIOS_DISCENTE,
    'cognitivo_parecer_salvar' => capabilities::MANAGE,
    'cognitivo_parecer_status' => capabilities::MANAGE,
    'cognitivo_parecer_excluir' => capabilities::MANAGE,
    'questionarios_usuarios' => capabilities::RELATORIOS_DISCENTE,
    'questionarios_relatorio' => capabilities::RELATORIOS_DISCENTE,
    // O detalhe traz respostas e pareceres: exige a mesma leitura da lista.
    'relatorio_detalhar' => capabilities::VIEW,
    'relatorio_registro' => capabilities::VIEW,
    // Programação: detalhe somente leitura dos dias, eventos e unidades.
    'relatorio_programacao' => capabilities::VIEW,
    // Curso acadêmico: vínculo, PPC, currículo, unidades, avaliações e perfil.
    'relatorio_curso' => capabilities::VIEW,
    // Explorador de formação: só leitura do grafo curricular (§1).
    'explorador_iniciar' => capabilities::RELATORIOS_COMUM,
    'explorador_expandir' => capabilities::RELATORIOS_COMUM,
    'explorador_buscar' => capabilities::RELATORIOS_COMUM,
    // Respostas das enquetes selecionadas, para a exportação em CSV.
    'relatorio_respostas' => capabilities::VIEW,
    // Autorizações: matriz de visibilidade dos botões por perfil (§15).
    'autorizacao_listar' => capabilities::VIEW,
    'autorizacao_salvar' => capabilities::MANAGE,
    'estrutura_listar' => null,
    'estrutura_detalhar' => capabilities::VIEW,
    'estrutura_salvar' => capabilities::MANAGE,
    'estrutura_excluir' => capabilities::MANAGE,
    'estrutura_proximo_codigo' => capabilities::VIEW,
    'especialidade_listar' => capabilities::VIEW,
    'especialidade_detalhar' => capabilities::VIEW,
    'especialidade_proximo_codigo' => capabilities::VIEW,
    'especialidade_salvar' => capabilities::MANAGE,
    'especialidade_excluir' => capabilities::MANAGE,
    // Legenda é leitura do Acesso ao diário de instrução e à lista de presença
    // (fatos observados e motivos de ausência), aberto a qualquer usuário
    // logado como os demais formulários de Acesso (§12).
    'legenda_listar' => null,
    'legenda_proximo_codigo' => capabilities::VIEW,
    'legenda_salvar' => capabilities::MANAGE,
    'legenda_excluir' => capabilities::MANAGE,
    // Metodologia didática: cadastro simples com o passo a passo em HTML.
    'metodologia_listar' => capabilities::VIEW,
    'metodologia_detalhar' => capabilities::VIEW,
    'metodologia_proximo_codigo' => capabilities::VIEW,
    'metodologia_salvar' => capabilities::MANAGE,
    'metodologia_excluir' => capabilities::MANAGE,
    // Designação: usuário docente, unidades didáticas e período de vigência.
    'docencia_listar' => capabilities::VIEW,
    'docencia_detalhar' => capabilities::VIEW,
    'docencia_proximo_codigo' => capabilities::VIEW,
    'docencia_salvar' => capabilities::MANAGE,
    'docencia_excluir' => capabilities::MANAGE,
    'competencia_listar' => capabilities::VIEW,
    'competencia_detalhar' => capabilities::VIEW,
    'competencia_proximo_codigo' => capabilities::VIEW,
    'competencia_salvar' => capabilities::MANAGE,
    'competencia_excluir' => capabilities::MANAGE,
    'perfil_proximo_codigo' => capabilities::VIEW,
    'perfil_salvar' => capabilities::MANAGE,
    'perfil_excluir' => capabilities::MANAGE,
    'programacao_projetos' => capabilities::VIEW,
    // Docentes designados para as unidades do evento (leitura do modal da programação).
    'programacao_docentes' => capabilities::VIEW,
    'programacao_listar' => null,
    'programacao_detalhar' => capabilities::VIEW,
    'programacao_proximo_codigo' => capabilities::VIEW,
    'programacao_salvar' => null,
    'programacao_excluir' => capabilities::MANAGE,
    'publicacao_listar' => capabilities::VIEW,
    // Catálogo de formulário (modalidades de fluxo e modalidades de aviso): o
    // Acesso precisa dele sem view e não recebe nenhum post (GA-04, §15).
    'publicacao_catalogo' => null,
    'publicacao_detalhar' => capabilities::VIEW,
    // Leitura do Acesso: sugere o Título (Aviso_) e o código da modalidade sem view.
    'publicacao_proximo_codigo' => null,
    'publicacao_salvar' => null,
    'publicacao_excluir' => capabilities::MANAGE,
    'lista_presenca_listar' => null,
    'lista_presenca_detalhar' => capabilities::VIEW,
    'lista_presenca_proximo_codigo' => null,
    'lista_presenca_salvar' => null,
    'lista_presenca_excluir' => capabilities::MANAGE,
    'lista_presenca_eventos' => null,
    'lista_presenca_estudantes' => null,
    // Docentes com designação de docente em vigor nas unidades dos eventos: o
    // formulário da lista escolhe quem assina (sem manage: quem monta a lista).
    'lista_presenca_docentes' => null,
    // A 3.ª etapa carrega a programação da agenda escolhida.
    'programacao_por_agenda' => null,
    // Exportação do .ics da programação gravada da agenda: só leitura.
    'programacao_exportar_ics' => null,
    // Lista de presença na Caixa: a autorização é a linha da caixa/primeira etapa.
    'lista_presenca_obter' => null,
    'lista_presenca_motivos_salvar' => null,
    // Diário de instrução: o formulário consulta cursos e estudantes e envia o
    // registro novo; excluir é da gestão.
    'diario_cursos' => null,
    'diario_estudantes' => null,
    'diario_ementas' => null,
    'diario_conteudos' => null,
    'diario_metodologias' => null,
    'diario_proximo_codigo' => null,
    'diario_listar' => capabilities::VIEW,
    'diario_detalhar' => capabilities::VIEW,
    'diario_salvar' => null,
    'diario_excluir' => capabilities::MANAGE,
    'unidade_listar' => null,
    'unidade_detalhar' => capabilities::VIEW,
    'unidade_proximo_codigo' => capabilities::VIEW,
    'unidade_salvar' => capabilities::MANAGE,
    'unidade_excluir' => capabilities::MANAGE,
    // Exclusão em massa dos conteúdos curriculares (lista da etapa, com confirmação).
    'unidade_excluir_elementos' => capabilities::MANAGE,
    // Importação do documento de unidade didática (tela Arquivo da Gestão curricular).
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
    // Avaliação da aprendizagem (Gestão curricular): as seleções da tela são
    // leitura e o lançamento/replicação das notas é escrita.
    'avaliacao_aprendizagem_cursos' => capabilities::VIEW,
    'avaliacao_aprendizagem_unidades' => capabilities::VIEW,
    'avaliacao_aprendizagem_cursos_moodle' => capabilities::VIEW,
    'avaliacao_aprendizagem_estudantes' => capabilities::VIEW,
    'avaliacao_aprendizagem_avaliacoes' => capabilities::VIEW,
    'avaliacao_aprendizagem_atividades' => capabilities::VIEW,
    'avaliacao_aprendizagem_notas' => capabilities::VIEW,
    'avaliacao_aprendizagem_campos_criar' => capabilities::MANAGE,
    'avaliacao_aprendizagem_nota_salvar' => capabilities::MANAGE,
    'avaliacao_aprendizagem_replicar' => capabilities::MANAGE,
    'neuro_unidades' => capabilities::VIEW,
    'neuro_cursos' => capabilities::VIEW,
    'neuro_quizzes' => capabilities::VIEW,
    'neuro_lessons' => capabilities::VIEW,
    'neuro_atividade_listar' => capabilities::VIEW,
    'neuro_atividade_salvar' => capabilities::MANAGE,
    'neuro_atividade_excluir' => capabilities::MANAGE,
    // Teoria de Resposta ao Item: ler a matriz, os parâmetros e as habilidades com
    // view; calibrar (que grava) com manage. A calibração não tem capability de
    // análise/arquivo: é leitura psicométrica, não etapa de fluxo.
    'tri_questionarios' => capabilities::VIEW,
    'tri_matriz' => capabilities::VIEW,
    'tri_parametros' => capabilities::VIEW,
    'tri_medidas' => capabilities::VIEW,
    'tri_calibrar' => capabilities::MANAGE,
    // Histórico acadêmico discente: o relatório por estudante (membro de
    // subturma) é leitura; alterar a situação acadêmica é escrita da gestão.
    'historico_usuarios' => capabilities::RELATORIOS_COMUM,
    'historico_relatorio' => capabilities::RELATORIOS_COMUM,
    'historico_status_salvar' => capabilities::MANAGE,
    'historico_status_lote' => capabilities::MANAGE,
    // Histórico acadêmico docente: leitura do docente com designação (unidades,
    // eventos, participação nos fluxos e avisos em que é citado).
    'historico_docente_usuarios' => capabilities::RELATORIOS_COMUM,
    'historico_docente_relatorio' => capabilities::RELATORIOS_COMUM,
    // Diagnóstico discente: leitura do cruzamento por estudante (cursos,
    // projetos, unidades, eventos, presenças, diários e avaliações).
    'diagnostico_usuarios' => capabilities::RELATORIOS_DISCENTE,
    'diagnostico_relatorio' => capabilities::RELATORIOS_DISCENTE,
    // Painel cognitivo: leitura do cruzamento entre neuro, TRI e contexto do
    // estudante (sem gravação, sem tabela nova — AGENTS.md §16).
    'cognitivo_usuarios' => capabilities::RELATORIOS_DISCENTE,
    'cognitivo_painel' => capabilities::RELATORIOS_DISCENTE,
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
    // Avisos de avisos arquivados: leitura liberada como a Caixa, para qualquer usuário logado.
    'boletim_listar' => null,
    'boletim_exportar' => null,
    // Marca de aviso novo do Avisos: só o próprio usuário, sem capability (§11).
    'boletim_marcar_vistos' => null,
    'auditoria_listar' => capabilities::VIEW,
];

if (!array_key_exists($action, $operacoes)) {
    gestaoacademica_api_responder(['ok' => false, 'error' => 'Operação desconhecida.'], 400);
}

// As chaves RELATORIOS_DISCENTE e RELATORIOS_COMUM não são capabilities: o
// Histórico acadêmico discente e o Explorador de formação abrem para qualquer
// usuário logado, e os demais relatórios por estudante para quem tem a leitura
// do plugin ou designação em vigor (§15).
if ($operacoes[$action] === capabilities::RELATORIOS_DISCENTE) {
    if (!capabilities::can_view_relatorios_discente()
        && !autorizacoes::permite_operacao($action, (int) $USER->id)) {
        gestaoacademica_api_responder(['ok' => false, 'error' => 'Sem permissão para esta operação.'], 403);
    }
} else if ($operacoes[$action] === capabilities::RELATORIOS_COMUM) {
    if (!isloggedin() || isguestuser()) {
        gestaoacademica_api_responder(['ok' => false, 'error' => 'Sem permissão para esta operação.'], 403);
    }
} else if ($operacoes[$action] !== null && !capabilities::can($operacoes[$action])
    && !autorizacoes::permite_operacao($action, (int) $USER->id)) {
    gestaoacademica_api_responder(['ok' => false, 'error' => 'Sem permissão para esta operação.'], 403);
}

// O tipo vem do payload e é validado pelo gestor; nunca vem do cliente sem checagem.
$tipo = (string) ($payload['tipo'] ?? '');
// CSV: cada etapa tem a sua entidade (grupo, tipo, modalidade, enquete, ocupação, setor, vínculo...).
$entidadeCsv = (string) ($payload['entidade'] ?? '');

try {
    switch ($action) {
        case 'listar':
            // Grupo e turma são cadastros da gestão: sem a leitura do plugin o
            // Acesso pede apenas as subturmas que vai oferecer como destino (§15).
            if (!capabilities::can_view() && $tipo !== gestor::TIPO_SUBTURMA) {
                gestaoacademica_api_responder(['ok' => false, 'error' => 'Sem permissão para esta operação.'], 403);
            }
            gestaoacademica_api_responder(['ok' => true, 'registros' => gestor::listar($tipo)]);
        case 'usuarios_buscar':
            // Busca escopada (GA-03): sem e-mail e, para quem não é gestão, só o
            // próprio escopo. `limite` 0 devolve todos (gestão); o escopo tem teto.
            gestaoacademica_api_responder(['ok' => true, 'usuarios' => usuarios::buscar(
                (string) ($payload['termo'] ?? ''),
                (int) ($payload['limite'] ?? 0),
                (int) ($payload['pagina'] ?? 1),
                (int) $USER->id
            )]);
        case 'coortes':
            gestaoacademica_api_responder(['ok' => true, 'coortes' => usuarios::coortes()]);
        case 'proximo_codigo':
            gestaoacademica_api_responder(['ok' => true, 'codigo' => gestor::proximo_codigo($tipo)]);
        case 'usuarios_grupos':
            // Usuários dos grupos escolhidos: vêm do snapshot gravado no grupo.
            gestaoacademica_api_responder(['ok' => true, 'userids' => gestor::usuarios_de_grupos($payload['ids'] ?? [])]);
        case 'usuarios_turmas':
            gestaoacademica_api_responder(['ok' => true, 'userids' => gestor::usuarios_de_turmas($payload['ids'] ?? [])]);
        case 'usuarios_subturmas':
            // Estudantes das subturmas escolhidas, com nome: o modal do evento da
            // programação mostra quem participa do encontro (§16).
            gestaoacademica_api_responder(['ok' => true, 'usuarios' => usuarios::por_ids(
                gestor::usuarios_de_subturmas($payload['ids'] ?? []))]);
        case 'detalhar':
            gestaoacademica_api_responder(['ok' => true, 'registro' => gestor::detalhar($tipo, (int) ($payload['id'] ?? 0))]);
        case 'modalidade':
            gestaoacademica_api_responder(['ok' => true, 'csv' => csv::modalidade($entidadeCsv, (int) $USER->id)]);
        case 'exportar':
            // Exporta só a entidade pedida, no mesmo formato que a importação aceita (§16).
            // GA-08: o CSV da enquete leva destinatários e subturmas de **todas** as
            // enquetes, então acompanha a listagem completa — é da gestão.
            if ($entidadeCsv === 'enquete' && !capabilities::can_manage()) {
                gestaoacademica_api_responder(['ok' => false,
                    'error' => 'Sem permissão para exportar enquetes.'], 403);
            }
            gestaoacademica_api_responder(['ok' => true, 'csv' => csv::exportar($entidadeCsv)]);
        case 'previa':
            $csv = (string) ($payload['csv'] ?? '');
            $analise = csv::analisar($csv, $entidadeCsv);
            $amostra = csv::amostra($csv, 5);
            gestaoacademica_api_responder([
                'ok' => true,
                'validas' => count($analise['validas']),
                'erros' => $analise['erros'],
                'colunas' => $amostra['colunas'],
                'amostra' => $amostra['linhas'],
            ]);
        case 'importar':
            $resultado = csv::importar((string) ($payload['csv'] ?? ''), $entidadeCsv, (int) $USER->id);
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
        case 'excluir_lote':
            // Exclusão em lote: uma transação e **uma** linha de auditoria, com a
            // contagem, como a importação de CSV (§10).
            $idsLote = is_array($payload['ids'] ?? null) ? $payload['ids'] : [];
            $excluidosLote = exclusao::lote($tipo, $idsLote, (int) $USER->id);
            gestaoacademica_api_auditar('excluir_lote', $tipo, 0,
                'Exclusão em lote de ' . $excluidosLote . ' ' . $tipo . '(s).',
                ['excluidos' => $excluidosLote]);
            gestaoacademica_api_responder(['ok' => true, 'excluidos' => $excluidosLote]);
        case 'fluxo_tipo_listar':
            // Sem `modalidade` a resposta é a lista de Cadastrados (todos os tipos);
            // com ela, só os tipos que aquele fluxo pode escolher.
            gestaoacademica_api_responder(['ok' => true,
                'tipos' => enquetes::listar_tipos((string) ($payload['modalidade'] ?? ''))]);
        case 'fluxo_tipo_salvar':
            $idTipoInforme = informes::salvar_tipo($payload, (int) $USER->id);
            gestaoacademica_api_auditar('fluxo_tipo_salvar', 'fluxo_tipo', $idTipoInforme,
                'Modalidade de fluxo salva: ' . (string) ($payload['title'] ?? ''), $payload);
            gestaoacademica_api_responder(['ok' => true, 'id' => $idTipoInforme]);
        case 'fluxo_tipo_excluir':
            informes::excluir_tipo((int) ($payload['id'] ?? 0));
            gestaoacademica_api_auditar('fluxo_tipo_excluir', 'fluxo_tipo', (int) ($payload['id'] ?? 0),
                'Modalidade de fluxo excluída.');
            gestaoacademica_api_responder(['ok' => true]);
        case 'informe_modalidade_listar':
            gestaoacademica_api_responder(['ok' => true, 'modalidades' => informes::listar_modalidades()]);
        case 'informe_modalidade_salvar':
            $idModalidadeInforme = informes::salvar_modalidade($payload, (int) $USER->id);
            gestaoacademica_api_auditar('informe_modalidade_salvar',
                auditoria::entidade('informe', 'modalidade'), $idModalidadeInforme,
                'Modalidade de check-list salva: ' . (string) ($payload['title'] ?? ''), [
                    'title' => (string) ($payload['title'] ?? ''),
                    'itens' => count(is_array($payload['itens'] ?? null) ? $payload['itens'] : []),
                ]);
            gestaoacademica_api_responder(['ok' => true, 'id' => $idModalidadeInforme]);
        case 'informe_modalidade_excluir':
            $idModalidadeInformeExcluido = (int) ($payload['id'] ?? 0);
            informes::excluir_modalidade($idModalidadeInformeExcluido);
            gestaoacademica_api_auditar('informe_modalidade_excluir',
                auditoria::entidade('informe', 'modalidade'), $idModalidadeInformeExcluido,
                'Modalidade de check-list excluída: #' . $idModalidadeInformeExcluido . '.');
            gestaoacademica_api_responder(['ok' => true]);
        case 'informe_modalidade_texto_listar':
            gestaoacademica_api_responder(['ok' => true, 'modalidades' => informes::listar_modalidades_texto()]);
        case 'informe_modalidade_texto_salvar':
            $idModalidadeTexto = informes::salvar_modalidade_texto($payload, (int) $USER->id);
            gestaoacademica_api_auditar('informe_modalidade_texto_salvar', 'informe_modalidade_texto', $idModalidadeTexto,
                'Modalidade de informe salva: ' . (string) ($payload['title'] ?? ''), [
                    'name' => (string) ($payload['title'] ?? ''),
                    'areas' => count(is_array($payload['areas'] ?? null) ? $payload['areas'] : []),
                ]);
            gestaoacademica_api_responder(['ok' => true, 'id' => $idModalidadeTexto]);
        case 'informe_modalidade_texto_excluir':
            $idModalidadeTextoExcluido = (int) ($payload['id'] ?? 0);
            informes::excluir_modalidade_texto($idModalidadeTextoExcluido);
            gestaoacademica_api_auditar('informe_modalidade_texto_excluir', 'informe_modalidade_texto',
                $idModalidadeTextoExcluido, 'Modalidade de informe excluída: #' . $idModalidadeTextoExcluido . '.');
            gestaoacademica_api_responder(['ok' => true]);
        case 'informe_proximo_codigo':
            gestaoacademica_api_responder(['ok' => true,
                'codigo' => informes::proximo_codigo((string) ($payload['campo'] ?? 'tipo'))]);
        case 'informe_listar':
            gestaoacademica_api_responder(['ok' => true, 'informes' => informes::listar()]);
        case 'informe_detalhar':
            $idDetalheInforme = (int) ($payload['id'] ?? 0);
            // O detalhe mostra as informações acrescentadas: abri-lo conta como leitura.
            informes::marcar_reenvios_vistos($idDetalheInforme, (int) $USER->id);
            gestaoacademica_api_responder(['ok' => true, 'informe' => informes::detalhar($idDetalheInforme)]);
        case 'informe_salvar':
            // Acesso: sem manage só o informe novo; editar um existente é da gestão.
            if (!capabilities::can_manage() && (int) ($payload['id'] ?? 0) > 0) {
                gestaoacademica_api_responder(['ok' => false, 'error' => 'Sem permissão para esta operação.'], 403);
            }
            $idInforme = informes::salvar($payload, (int) $USER->id);
            // Com id o registro já existia: a trilha diz que foi atualização.
            $editandoInforme = (int) ($payload['id'] ?? 0) > 0;
            gestaoacademica_api_auditar('informe_salvar', 'informe', $idInforme,
                ($editandoInforme ? 'Informe atualizado: ' : 'Informe encaminhado: ')
                    . (string) ($payload['title'] ?? ''), [
                    'title' => (string) ($payload['title'] ?? ''),
                    'tipoid' => (int) ($payload['tipoid'] ?? 0),
                    'informemodalidadeid' => (int) ($payload['informemodalidadeid'] ?? 0),
                    'informemodalidadetextoid' => (int) ($payload['informemodalidadetextoid'] ?? 0),
                    'areas' => count(is_array($payload['campos'] ?? null) ? $payload['campos'] : []),
                    'comanexo' => (int) ($payload['draftitemid'] ?? 0) > 0,
                ]);
            gestaoacademica_api_responder(['ok' => true, 'id' => $idInforme]);
        case 'informe_reenvio_listar':
            // Leitura das informações acrescentadas: a mesma autorização do anexo
            // (gestão, criador ou participante do fluxo).
            $idReenvioLista = (int) ($payload['id'] ?? 0);
            if (!informes::pode_ver($idReenvioLista, (int) $USER->id)) {
                gestaoacademica_api_responder(['ok' => false, 'error' => 'Sem permissão para esta operação.'], 403);
            }
            $destinatarioReenvio = informes::destinatario_reenvio($idReenvioLista, (int) $USER->id);
            $nomesDestinatario = $destinatarioReenvio > 0 ? usuarios::nomes_por_ids([$destinatarioReenvio]) : [];
            // Abrir o diálogo de nova informação marca as informações como lidas: o
            // selo "Nova informação" da Caixa some depois da leitura (§11).
            informes::marcar_reenvios_vistos($idReenvioLista, (int) $USER->id);
            gestaoacademica_api_responder(['ok' => true,
                'reenvios' => informes::reenvios($idReenvioLista),
                'podereenviar' => informes::pode_reenviar($idReenvioLista, (int) $USER->id),
                // Análise concluída: a tela explica por que não aceita nova informação.
                'analisada' => informes::analise_concluida($idReenvioLista),
                'destinatario' => $nomesDestinatario[$destinatarioReenvio] ?? '',
            ]);
        case 'informe_reenviar':
            $idInformeReenvio = (int) ($payload['id'] ?? 0);
            $reenvioFeito = informes::reenviar($idInformeReenvio, (int) $USER->id,
                (string) ($payload['title'] ?? ''), (string) ($payload['texto'] ?? ''));
            // A trilha guarda o destinatário e a contagem, nunca o texto da informação.
            gestaoacademica_api_auditar('informe_reenviar', 'informe', $idInformeReenvio,
                'Informe reenviado com uma nova informação.', [
                    'informeid' => $idInformeReenvio,
                    'destinatarioid' => (int) $reenvioFeito['destinatarioid'],
                    'total' => count($reenvioFeito['reenvios']),
                ]);
            gestaoacademica_api_responder(['ok' => true] + $reenvioFeito);
        case 'informe_excluir':
            $idInformeExcluido = (int) ($payload['id'] ?? 0);
            informes::excluir($idInformeExcluido);
            gestaoacademica_api_auditar('informe_excluir', 'informe', $idInformeExcluido,
                'Informe excluído: #' . $idInformeExcluido . '.');
            gestaoacademica_api_responder(['ok' => true]);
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
            gestaoacademica_api_auditar('checklist_atualizar', $entidadeChecklist, $idChecklist,
                'Check-list #' . $idChecklist . ': ' . $cumpridosChecklist
                    . ' de ' . count($checklistAtualizada) . ' item(ns) cumprido(s).', [
                    'cumpridos' => $cumpridosChecklist,
                    'total' => count($checklistAtualizada),
                ]);
            gestaoacademica_api_responder(['ok' => true, 'checklist' => $checklistAtualizada]);
        case 'classificador_categorias':
            gestaoacademica_api_responder(['ok' => true, 'categorias' => classificador::categorias(
                (int) $USER->id
            )]);
        case 'classificador_questoes':
            gestaoacademica_api_responder(['ok' => true, 'questoes' => classificador::questoes(
                (int) ($payload['categoriaid'] ?? 0),
                true,
                (int) $USER->id
            )]);
        case 'classificador_questao':
            gestaoacademica_api_responder(['ok' => true, 'questao' => classificador::questao(
                (int) ($payload['questionid'] ?? 0),
                (int) $USER->id
            )]);
        case 'classificador_funcoes':
            gestaoacademica_api_responder(['ok' => true, 'funcoes' => classificador::funcoes(),
                'max' => classificador::MAX_FUNCOES]);
        case 'classificador_relacoes':
            gestaoacademica_api_responder(['ok' => true] + classificador::relacoes(
                (int) ($payload['questionid'] ?? 0)
            ));
        case 'classificador_exportar':
            // Exportação de leitura: questões da categoria com as funções cognitivas
            // relacionadas. Não é entidade de `csv::ENTIDADES`.
            gestaoacademica_api_responder(['ok' => true, 'csv' => classificador::csv(
                (int) ($payload['categoriaid'] ?? 0),
                (int) $USER->id
            )]);
        case 'classificador_modelo':
            gestaoacademica_api_responder(['ok' => true, 'csv' => classificador::modelo_csv(
                (int) ($payload['categoriaid'] ?? 0),
                (int) $USER->id
            )]);
        case 'classificador_previa':
            gestaoacademica_api_responder(['ok' => true] + classificador::previa_csv(
                (int) ($payload['categoriaid'] ?? 0),
                (string) ($payload['csv'] ?? ''),
                (int) $USER->id
            ));
        case 'classificador_importar':
            $categoriaImportada = (int) ($payload['categoriaid'] ?? 0);
            $importacaoRelacoes = classificador::importar_csv(
                $categoriaImportada,
                (string) ($payload['csv'] ?? ''),
                (int) $USER->id
            );
            gestaoacademica_api_auditar('classificador_importar', 'classificador_relacao', $categoriaImportada,
                'Importação de relações da categoria #' . $categoriaImportada
                    . ': ' . $importacaoRelacoes['importados'] . ' questão(ões) classificada(s).', [
                    'categoriaid' => $categoriaImportada,
                    'importados' => $importacaoRelacoes['importados'],
                    'erros' => count($importacaoRelacoes['erros']),
                ]);
            gestaoacademica_api_responder(['ok' => true] + $importacaoRelacoes);
        case 'classificador_relacionar':
            $questaoClassificada = (int) ($payload['questionid'] ?? 0);
            $relacoesClassificadas = classificador::salvar_relacoes(
                $questaoClassificada,
                is_array($payload['funcaoids'] ?? null) ? $payload['funcaoids'] : [],
                (int) $USER->id
            );
            gestaoacademica_api_auditar('classificador_relacionar', 'classificador_relacao', $questaoClassificada,
                'Classificação da questão #' . $questaoClassificada . ' atualizada.', [
                    'questionid' => $questaoClassificada,
                    'funcaoids' => $relacoesClassificadas['funcaoids'],
                ]);
            gestaoacademica_api_responder(['ok' => true] + $relacoesClassificadas);
        case 'enquete_catalogo':
            // Catálogo público do envio (§14, GA-08): modalidades de fluxo de
            // enquete, modalidades e só o tipo de cada pergunta. Nenhum registro,
            // destinatário, enunciado ou alternativa.
            gestaoacademica_api_responder(['ok' => true] + enquetes::catalogo());
        case 'enquete_listar':
            // As **modalidades de fluxo** e as modalidades alimentam os dropdowns da
            // gestão (a modalidade escolhe a modalidade de fluxo); enquetes, a lista
            // de Cadastrados de enquete. Só os tipos marcados para **Enquete**.
            gestaoacademica_api_responder(['ok' => true, 'tipos' => enquetes::listar_tipos('enquete'),
                'modalidades' => enquetes::listar_modalidades(),
                // GA-08: a listagem completa é da gestão (`manage`); quem tem só a
                // leitura recebe as enquetes de que participa, na projeção da lista
                // (sem destinatários, modalidade ou etapa).
                'enquetes' => enquetes::listar_enquetes_visiveis((int) $USER->id,
                    capabilities::can_manage())]);
        case 'dashboard_resumo':
            // KPIs, séries e alertas das áreas: uma resposta só para a página abrir de uma vez.
            gestaoacademica_api_responder(['ok' => true] + dashboard::resumo((int) ($payload['dias'] ?? dashboard::DIAS_PADRAO)));
        case 'relatorio_listar':
            // Relatório: somente leitura, não entra na trilha de auditoria (§10).
            // Cada bloco exige a chave da **sua** modalidade na matriz (GA-06):
            // liberar um relatório não devolve os dados dos demais.
            $idRelatorio = (int) $USER->id;
            $dadosRelatorio = [
                'respostas' => [],
                'enquetes' => [],
                'informes' => [],
                'listas' => [],
                'diarios' => [],
                'publicacoes' => [],
                'programacoes' => [],
                'cursos' => [],
            ];
            if (autorizacoes::pode('rel_enquete', $idRelatorio)) {
                $pareceres = relatorios::pareceres_por_enquete();
                $permitidas = array_flip(caixas::enquetes_com_parecer_permitido($idRelatorio));
                $resumo = relatorios::resumo_enquetes();
                foreach ($resumo as $indice => $item) {
                    // Pareceres por etapa: a tela lista todos, na ordem das etapas.
                    $resumo[$indice]['pareceres'] = $pareceres[$item['id']] ?? [];
                    $resumo[$indice]['podeparecer'] = isset($permitidas[$item['id']]);
                }
                $dadosRelatorio['respostas'] = relatorios::listar();
                $dadosRelatorio['enquetes'] = $resumo;
            }
            if (autorizacoes::pode('rel_informe', $idRelatorio)) {
                $dadosRelatorio['informes'] = relatorios::resumo_informes();
            }
            if (autorizacoes::pode('rel_publicacao', $idRelatorio)) {
                $dadosRelatorio['publicacoes'] = relatorios::resumo_publicacoes();
            }
            if (autorizacoes::pode('rel_lista_presenca', $idRelatorio)) {
                $dadosRelatorio['listas'] = relatorios::resumo_listas();
            }
            // Diário de instrução tem modalidade e tabelas próprias: o
            // relatório detalhado tem a lista dele, como as demais (§1).
            if (autorizacoes::pode('rel_diario', $idRelatorio)) {
                $dadosRelatorio['diarios'] = relatorios::resumo_diarios();
            }
            if (autorizacoes::pode('rel_programacao', $idRelatorio)) {
                $dadosRelatorio['programacoes'] = relatorios::resumo_programacao();
            }
            if (autorizacoes::pode('rel_curso', $idRelatorio)) {
                $dadosRelatorio['cursos'] = relatorios::resumo_cursos();
            }
            gestaoacademica_api_responder(['ok' => true] + $dadosRelatorio);
        case 'relatorio_detalhar':
            // Resultado consolidado da enquete: a chave é a do relatório de
            // enquetes, não a união de todas as modalidades (GA-06).
            if (!autorizacoes::pode('rel_enquete', (int) $USER->id) && !capabilities::can_manage()) {
                gestaoacademica_api_responder(['ok' => false, 'error' => 'Sem permissão para esta operação.'], 403);
            }
            gestaoacademica_api_responder(['ok' => true, 'relatorio' => relatorios::detalhar(
                (int) ($payload['enqueteid'] ?? 0)
            )]);
        case 'relatorio_respostas':
            // Exportação das enquetes escolhidas (mesma modalidade): matriz de
            // perguntas e respostas, pela chave do relatório de enquetes (GA-06).
            if (!autorizacoes::pode('rel_enquete', (int) $USER->id) && !capabilities::can_manage()) {
                gestaoacademica_api_responder(['ok' => false, 'error' => 'Sem permissão para esta operação.'], 403);
            }
            gestaoacademica_api_responder(['ok' => true, 'respostas' => relatorios::listar_para_exportacao(
                (array) ($payload['enqueteids'] ?? [])
            )]);
        case 'relatorio_registro':
            // Relatório de lista de presença, aviso, informe e diário: o detalhe
            // exige a chave da modalidade do **registro**, não de qualquer
            // relatório (GA-06).
            $idRegistroRelatorio = (int) ($payload['enqueteid'] ?? 0);
            $modalidadeRegistro = (string) $DB->get_field('local_gestaoacademica_enquete', 'modalidade',
                ['id' => $idRegistroRelatorio]);
            if (!autorizacoes::pode(autorizacoes::chave_modalidade($modalidadeRegistro), (int) $USER->id)
                    && !capabilities::can_manage()) {
                gestaoacademica_api_responder(['ok' => false, 'error' => 'Sem permissão para esta operação.'], 403);
            }
            gestaoacademica_api_responder(['ok' => true, 'registro' => relatorios::detalhar_registro(
                $idRegistroRelatorio
            )]);
        case 'relatorio_programacao':
            // Programação: a chave é a do relatório de programação (GA-06).
            if (!autorizacoes::pode('rel_programacao', (int) $USER->id) && !capabilities::can_manage()) {
                gestaoacademica_api_responder(['ok' => false, 'error' => 'Sem permissão para esta operação.'], 403);
            }
            gestaoacademica_api_responder(['ok' => true, 'programacao' => relatorios::detalhar_programacao(
                (int) ($payload['programacaoid'] ?? 0)
            )]);
        case 'relatorio_curso':
            // Curso acadêmico: a chave é a do relatório de cursos (GA-06).
            if (!autorizacoes::pode('rel_curso', (int) $USER->id) && !capabilities::can_manage()) {
                gestaoacademica_api_responder(['ok' => false, 'error' => 'Sem permissão para esta operação.'], 403);
            }
            gestaoacademica_api_responder(['ok' => true, 'curso' => relatorios::detalhar_curso(
                (int) ($payload['cursoid'] ?? 0)
            )]);
        case 'explorador_iniciar':
            // Explorador de formação: os pontos de partida do grafo.
            gestaoacademica_api_responder(['ok' => true] + explorador::iniciar());
        case 'explorador_expandir':
            // Vizinhos do nó escolhido, na direção da formação.
            gestaoacademica_api_responder(['ok' => true] + explorador::expandir(
                (string) ($payload['tipo'] ?? ''),
                (int) ($payload['id'] ?? 0)
            ));
        case 'explorador_buscar':
            // Busca por nome nos cadastros que iniciam o grafo.
            gestaoacademica_api_responder(['ok' => true] + explorador::buscar(
                (string) ($payload['termo'] ?? '')
            ));
        case 'neuro_usuarios':
            // Seletor do perfil cognitivo: somente leitura.
            gestaoacademica_api_responder(['ok' => true, 'usuarios' => neuro::usuarios()]);
        case 'neuro_relatorio':
            // Desenvolvimento, desempenho e contexto do estudante (somente leitura).
            // Os filtros de curso e questionário recortam as tentativas do relatório.
            // O estudante está no escopo de quem consulta (GA-05).
            if (!historico_discente::pode_ver((int) ($payload['userid'] ?? 0), (int) $USER->id)) {
                gestaoacademica_api_responder(['ok' => false, 'error' => 'Sem permissão para esta operação.'], 403);
            }
            gestaoacademica_api_responder(['ok' => true, 'relatorio' => neuro::relatorio(
                (int) ($payload['userid'] ?? 0),
                (int) ($payload['cursoid'] ?? 0),
                (int) ($payload['quizid'] ?? 0)
            )]);
        case 'neuro_evidencias':
            // Drill-down item a item de uma função cognitiva (somente leitura).
            if (!historico_discente::pode_ver((int) ($payload['userid'] ?? 0), (int) $USER->id)) {
                gestaoacademica_api_responder(['ok' => false, 'error' => 'Sem permissão para esta operação.'], 403);
            }
            gestaoacademica_api_responder(['ok' => true, 'evidencias' => neuro::evidencias(
                (int) ($payload['userid'] ?? 0),
                (int) ($payload['funcaoid'] ?? 0)
            )]);
        case 'neuro_item':
            // Enunciado e alternativas do item, sob demanda no drill-down (leitura).
            // A questão é conferida contra as tentativas do estudante do relatório:
            // o id solto não abre item de outro curso (§14).
            $questionidItem = (int) ($payload['questionid'] ?? 0);
            if ($questionidItem <= 0) {
                throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
            }
            if (!historico_discente::pode_ver((int) ($payload['userid'] ?? 0), (int) $USER->id)) {
                gestaoacademica_api_responder(['ok' => false, 'error' => 'Sem permissão para esta operação.'], 403);
            }
            gestaoacademica_api_responder(['ok' => true, 'questao' => neuro::item(
                (int) ($payload['userid'] ?? 0),
                $questionidItem,
                (int) $USER->id
            )]);
        case 'neuro_parecer_salvar':
            $estudanteNeuro = (int) ($payload['userid'] ?? 0);
            $idParecerNeuro = neuro::salvar_parecer($payload, (int) $USER->id);
            gestaoacademica_api_auditar('neuro_parecer_salvar', neuro::ENTIDADE, $idParecerNeuro,
                'Parecer do perfil cognitivo registrado.', [
                    'userid' => $estudanteNeuro,
                ]);
            gestaoacademica_api_responder(['ok' => true, 'id' => $idParecerNeuro]);
        case 'cognitivo_parecer_evidencias':
            // Snapshot das evidências (nível 0/1) que sustenta o parecer do professor.
            gestaoacademica_api_responder(['ok' => true, 'evidencias' =>
                \local_gestaoacademica\local\servicos\cognitivo_parecer::evidencias(
                    (int) ($payload['userid'] ?? 0),
                    (int) ($payload['funcaoid'] ?? 0)
                )]);
        case 'cognitivo_parecer_listar':
            gestaoacademica_api_responder(['ok' => true, 'pareceres' =>
                \local_gestaoacademica\local\servicos\cognitivo_parecer::listar(
                    (int) ($payload['userid'] ?? 0),
                    !empty($payload['incluirarquivados'])
                )]);
        case 'cognitivo_parecer_salvar':
            $parecerCognitivo = (int) ($payload['userid'] ?? 0);
            $idCognitivo = \local_gestaoacademica\local\servicos\cognitivo_parecer::salvar(
                $payload, (int) $USER->id);
            gestaoacademica_api_auditar('cognitivo_parecer_salvar',
                \local_gestaoacademica\local\servicos\cognitivo_parecer::ENTIDADE, $idCognitivo,
                'Parecer cognitivo gravado pelo professor.', [
                    'userid' => $parecerCognitivo,
                    'funcaoid' => (int) ($payload['funcaoid'] ?? 0),
                    'status' => (string) ($payload['status'] ?? 'publicado'),
                ]);
            gestaoacademica_api_responder(['ok' => true, 'id' => $idCognitivo, 'pareceres' =>
                \local_gestaoacademica\local\servicos\cognitivo_parecer::listar($parecerCognitivo)]);
        case 'cognitivo_parecer_status':
            $idStatus = (int) ($payload['id'] ?? 0);
            $acaoStatus = (string) ($payload['acao'] ?? 'publicar');
            if ($idStatus <= 0 || !in_array($acaoStatus, ['publicar', 'arquivar'], true)) {
                throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
            }
            $parecerStatus = $DB->get_record('local_gestaoacademica_cognitivo_parecer',
                ['id' => $idStatus], '*', MUST_EXIST);
            if ($acaoStatus === 'publicar') {
                \local_gestaoacademica\local\servicos\cognitivo_parecer::publicar($idStatus, (int) $USER->id);
            } else {
                \local_gestaoacademica\local\servicos\cognitivo_parecer::arquivar($idStatus, (int) $USER->id);
            }
            gestaoacademica_api_auditar('cognitivo_parecer_' . $acaoStatus,
                \local_gestaoacademica\local\servicos\cognitivo_parecer::ENTIDADE, $idStatus,
                $acaoStatus === 'publicar' ? 'Parecer cognitivo publicado.' : 'Parecer cognitivo arquivado.', [
                    'userid' => (int) $parecerStatus->userid,
                    'funcaoid' => (int) $parecerStatus->funcaoid,
                ]);
            gestaoacademica_api_responder(['ok' => true, 'pareceres' =>
                \local_gestaoacademica\local\servicos\cognitivo_parecer::listar((int) $parecerStatus->userid)]);
        case 'cognitivo_parecer_excluir':
            $idExcluir = (int) ($payload['id'] ?? 0);
            if ($idExcluir <= 0) {
                throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
            }
            $parecerExcluir = $DB->get_record('local_gestaoacademica_cognitivo_parecer',
                ['id' => $idExcluir], '*', MUST_EXIST);
            \local_gestaoacademica\local\servicos\cognitivo_parecer::excluir($idExcluir);
            gestaoacademica_api_auditar('cognitivo_parecer_excluir',
                \local_gestaoacademica\local\servicos\cognitivo_parecer::ENTIDADE, $idExcluir,
                'Parecer cognitivo excluído.', [
                    'userid' => (int) $parecerExcluir->userid,
                    'funcaoid' => (int) $parecerExcluir->funcaoid,
                ]);
            gestaoacademica_api_responder(['ok' => true, 'pareceres' =>
                \local_gestaoacademica\local\servicos\cognitivo_parecer::listar((int) $parecerExcluir->userid)]);
        case 'questionarios_usuarios':
            // Seletor do relatório de questionários: somente leitura.
            gestaoacademica_api_responder(['ok' => true, 'usuarios' => questionarios::usuarios()]);
        case 'questionarios_relatorio':
            // Cursos, questionários e tentativas do estudante (somente leitura),
            // dentro do escopo de quem consulta (GA-05).
            if (!historico_discente::pode_ver((int) ($payload['userid'] ?? 0), (int) $USER->id)) {
                gestaoacademica_api_responder(['ok' => false, 'error' => 'Sem permissão para esta operação.'], 403);
            }
            gestaoacademica_api_responder(['ok' => true, 'relatorio' => questionarios::resultados(
                (int) ($payload['userid'] ?? 0)
            )]);
        case 'tri_questionarios':
            // Seletor da tela: questionários com tentativa finalizada.
            gestaoacademica_api_responder(['ok' => true, 'questionarios' => tri::questionarios()]);
        case 'tri_matriz':
            // Prévia do conjunto antes de calibrar: quantas pessoas, itens e
            // respostas a matriz tem. O corpo (matriz) não vai para a tela.
            $matrizTri = tri::matriz(
                array_map('intval', (array) ($payload['quizids'] ?? [])),
                array_map('intval', (array) ($payload['courseids'] ?? [])),
                array_map('intval', (array) ($payload['questionids'] ?? []))
            );
            gestaoacademica_api_responder(['ok' => true, 'matriz' => [
                'n_pessoas' => $matrizTri['n_pessoas'],
                'n_itens' => $matrizTri['n_itens'],
                'n_respostas' => $matrizTri['n_respostas'],
                'itens' => $matrizTri['itens'],
                'pessoas' => $matrizTri['pessoas'],
            ]]);
        case 'tri_parametros':
            // Parâmetros e habilidades já gravados, pelo questionário escolhido.
            $quizTri = (int) ($payload['quizid'] ?? 0);
            gestaoacademica_api_responder(['ok' => true,
                'itens' => array_values(tri::parametros($quizTri)),
                'pessoas' => tri::thetas($quizTri)]);
        case 'tri_medidas':
            // Medidas por tentativa já gravadas (θ de cada ocasião), na ordem
            // cronológica. Leitura do painel cognitivo: não estima nem grava.
            gestaoacademica_api_responder(['ok' => true, 'medidas' => tri::medidas(
                (int) ($payload['userid'] ?? 0),
                (int) ($payload['quizid'] ?? 0)
            )]);
        case 'tri_calibrar':
            // Calibra os itens e estima θ das tentativas mais recentes do
            // questionário escolhido (0 = conjunto global), grava e audita uma
            // única linha com o resumo (AGENTS.md §10).
            $quizTri = (int) ($payload['quizid'] ?? 0);
            $dadosTri = tri::matriz($quizTri > 0 ? [$quizTri] : [], [], [], 0);
            $resultadoTri = tri::calibrar($dadosTri);
            $gravadoTri = tri::salvar($resultadoTri, $quizTri, (int) $USER->id);
            // Medida repetida: cada tentativa concluída do âmbito ganha o seu θ
            // com o b recém-calibrado (AGENTS.md §16). É a série que o painel
            // cognitivo lê; sem item calibrado a tentativa fica fora.
            $medidasTri = tri::persistir_medidas($quizTri, 0, (int) $USER->id);
            gestaoacademica_api_auditar('tri_calibrar', tri::ENTIDADE, $quizTri,
                'Calibração de TRI do ' . ($quizTri > 0 ? 'questionário #' . $quizTri : 'conjunto global') . '.', [
                    'quizid' => $quizTri,
                    'modelo' => tri::MODELO,
                    'itens' => $gravadoTri['itens'],
                    'pessoas' => $gravadoTri['pessoas'],
                    'medidas' => $medidasTri['medidas'],
                    'tentativas' => $medidasTri['tentativas'],
                    'iteracoes' => $resultadoTri['iteracoes'],
                    'convergiu' => $resultadoTri['convergiu'],
                ]);
            gestaoacademica_api_responder(['ok' => true, 'gravado' => $gravadoTri,
                'medidas' => $medidasTri] + $resultadoTri);
        case 'diagnostico_usuarios':
            // Seletor do diagnóstico discente: os mesmos estudantes das subturmas.
            gestaoacademica_api_responder(['ok' => true, 'usuarios' => diagnostico::usuarios()]);
        case 'diagnostico_relatorio':
            // Presença, metodologias, fatos e acerto por função/conteúdo do estudante.
            // O estudante está no escopo de quem consulta (GA-05).
            if (!historico_discente::pode_ver((int) ($payload['userid'] ?? 0), (int) $USER->id)) {
                gestaoacademica_api_responder(['ok' => false, 'error' => 'Sem permissão para esta operação.'], 403);
            }
            gestaoacademica_api_responder(['ok' => true, 'relatorio' => diagnostico::relatorio(
                (int) ($payload['userid'] ?? 0),
                (int) ($payload['cursoid'] ?? 0),
                (int) ($payload['projetoid'] ?? 0),
                (int) ($payload['unidadeid'] ?? 0)
            )]);
        case 'cognitivo_usuarios':
            // Seletor do painel cognitivo: os mesmos estudantes das subturmas.
            gestaoacademica_api_responder(['ok' => true, 'usuarios' => cognitivo::usuarios()]);
        case 'cognitivo_painel':
            // Duas camadas (desenvolvimento e mobilização) em um payload de leitura,
            // dentro do escopo de quem consulta (GA-05).
            if (!historico_discente::pode_ver((int) ($payload['userid'] ?? 0), (int) $USER->id)) {
                gestaoacademica_api_responder(['ok' => false, 'error' => 'Sem permissão para esta operação.'], 403);
            }
            gestaoacademica_api_responder(['ok' => true, 'painel' => cognitivo::painel(
                (int) ($payload['userid'] ?? 0)
            )]);
        case 'historico_usuarios':
            // Seletor do histórico acadêmico discente: a lista é o **escopo** de
            // quem consulta (GA-05) — gestão vê todos, o docente vê os alunos das
            // suas unidades e o comum vê só o próprio.
            gestaoacademica_api_responder(['ok' => true,
                'usuarios' => historico_discente::usuarios(historico_discente::LIMITE_USUARIOS,
                    (int) $USER->id)]);
        case 'historico_relatorio':
            // Situação Moodle, cursos acadêmicos, unidades, conteúdos e notas do estudante.
            $estudanteHistoricoAlvo = (int) ($payload['userid'] ?? 0);
            // Autorização por aluno (GA-05): a designação em qualquer contexto não
            // abre o histórico de terceiros — só a gestão, o próprio estudante e o
            // docente das unidades didáticas em que ele estuda.
            if (!historico_discente::pode_ver($estudanteHistoricoAlvo, (int) $USER->id)) {
                gestaoacademica_api_responder([
                    'ok' => false,
                    'error' => 'Você só pode ver o histórico de estudantes das suas turmas.',
                ], 403);
            }
            gestaoacademica_api_responder(['ok' => true, 'relatorio' => historico_discente::relatorio(
                $estudanteHistoricoAlvo
            )]);
        case 'historico_status_salvar':
            // Situação acadêmica (manage): uma linha de auditoria por alteração, sem
            // linha do tempo própria (§10).
            $estudanteHistorico = (int) ($payload['userid'] ?? 0);
            $tipoHistorico = (string) ($payload['tiporef'] ?? '');
            $refHistorico = (int) ($payload['refid'] ?? 0);
            $statusHistorico = (string) ($payload['status'] ?? '');
            $idHistorico = historico_discente::salvar_status($estudanteHistorico, $tipoHistorico,
                $refHistorico, $statusHistorico, (string) ($payload['observacao'] ?? ''), (int) $USER->id);
            gestaoacademica_api_auditar('historico_status_salvar', historico_discente::ENTIDADE,
                $estudanteHistorico,
                'Situação acadêmica alterada: ' . $tipoHistorico . ' #' . $refHistorico . '.', [
                    'userid' => $estudanteHistorico,
                    'tiporef' => $tipoHistorico,
                    'refid' => $refHistorico,
                    'status' => $statusHistorico,
                ]);
            gestaoacademica_api_responder(['ok' => true, 'id' => $idHistorico]);
        case 'historico_status_lote':
            // Troca em lote (§16): os selecionados de uma ementa mudam de uma vez,
            // com **uma** linha de auditoria (a contagem), como a importação de CSV.
            $estudanteLote = (int) ($payload['userid'] ?? 0);
            $tipoLote = (string) ($payload['tiporef'] ?? '');
            $statusLote = (string) ($payload['status'] ?? '');
            $idsLote = array_values(array_filter(
                array_map('intval', (array) ($payload['ids'] ?? [])),
                static fn(int $id): bool => $id > 0
            ));
            $totalLote = historico_discente::salvar_status_lote($estudanteLote, $tipoLote, $idsLote,
                $statusLote, (string) ($payload['observacao'] ?? ''), (int) $USER->id);
            gestaoacademica_api_auditar('historico_status_lote', historico_discente::ENTIDADE,
                $estudanteLote,
                'Situação acadêmica alterada em lote: ' . $totalLote . ' ' . $tipoLote . '(s).', [
                    'userid' => $estudanteLote,
                    'tiporef' => $tipoLote,
                    'status' => $statusLote,
                    'total' => $totalLote,
                ]);
            gestaoacademica_api_responder(['ok' => true, 'total' => $totalLote]);
        case 'historico_docente_usuarios':
            // Seletor do histórico acadêmico docente: a lista é o escopo de quem
            // consulta (GA-05) — gestão vê todos, o docente vê a si e a quem
            // compartilha unidade didática em vigor.
            gestaoacademica_api_responder(['ok' => true,
                'usuarios' => historico_docente::usuarios(historico_docente::LIMITE_USUARIOS,
                    (int) $USER->id)]);
        case 'historico_docente_relatorio':
            // Unidades, eventos e participação nos fluxos do docente escolhido.
            // O id do cliente não autoriza docente sem vínculo acadêmico (GA-05).
            if (!historico_docente::pode_ver((int) ($payload['userid'] ?? 0), (int) $USER->id)) {
                gestaoacademica_api_responder([
                    'ok' => false,
                    'error' => 'Você só pode ver o histórico de docentes das suas unidades.',
                ], 403);
            }
            gestaoacademica_api_responder(['ok' => true, 'relatorio' => historico_docente::relatorio(
                (int) ($payload['userid'] ?? 0)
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
            // A modalidade de enquete e a enquete mostram o próximo código na tela: os
            // dois são somente leitura e gerados no servidor (§6). O da enquete monta
            // `<data de abertura>_<título da subturma>_` + 4 números, então depende da
            // data e das subturmas que a tela está escolhendo neste momento.
            gestaoacademica_api_responder(['ok' => true, 'codigo' => (string) ($payload['entidade'] ?? '') === 'enquete'
                ? enquetes::proximo_titulo((string) ($payload['datainicio'] ?? ''), $payload['subturmaids'] ?? [])
                : enquetes::proximo_codigo(enquetes::TABELA_MODALIDADE, enquetes::PREFIXO_MODALIDADE)]);
        case 'autorizacao_listar':
            // Matriz dos quatro perfis com o catálogo de botões: só leitura.
            gestaoacademica_api_responder(['ok' => true] + autorizacoes::matriz());
        case 'autorizacao_salvar':
            // Grava a matriz inteira e audita a contagem de botões por perfil.
            $selecaoAutorizacao = is_array($payload['selecao'] ?? null) ? $payload['selecao'] : [];
            autorizacoes::salvar($selecaoAutorizacao, (int) $USER->id);
            gestaoacademica_api_auditar('autorizacao_salvar', 'autorizacao', 0,
                'Atualização da matriz de autorizações por perfil.',
                ['perfis' => autorizacoes::contagem($selecaoAutorizacao)]);
            gestaoacademica_api_responder(['ok' => true] + autorizacoes::matriz());
        case 'estrutura_listar':
            // Setor, ocupação e ação alimentam as listas e as etapas; os perfis
            // ocupacionais e os contextos alimentam as suas próprias etapas.
            gestaoacademica_api_responder(['ok' => true,
                'setores' => estrutura::listar(estrutura::TABELA_SETOR),
                'ocupacoes' => estrutura::listar_ocupacoes(),
                'acoes' => estrutura::listar(estrutura::TABELA_ACAO),
                'vinculos' => estrutura::listar_vinculos(),
                'contextos' => estrutura::listar_contextos()]);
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
            // Cada etapa da estrutura usa o seu próprio código automático (prefixo + 4 números).
            gestaoacademica_api_responder(['ok' => true, 'codigo' => estrutura::proximo_codigo(
                (string) ($payload['entidade'] ?? estrutura::SETOR)
            )]);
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
            gestaoacademica_api_auditar('estrutura_salvar', $entidadeSalva, $id,
                $rotulosEstrutura[$entidadeSalva] . ' salvo: ' . (string) ($payload['title'] ?? ''), $payload);
            gestaoacademica_api_responder(['ok' => true, 'id' => $id]);
        case 'especialidade_listar':
            // Quadros alimentam a multisseleção da especialidade; quadros,
            // especialidades e certificações alimentam as listas de Cadastrados.
            gestaoacademica_api_responder(['ok' => true,
                'quadros' => especialidades::listar_quadros(),
                'especialidades' => especialidades::listar_especialidades(),
                'certificacoes' => especialidades::listar_certificacoes()]);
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
            $campoEspecialidade = gestaoacademica_api_campo_especialidade($payload);
            $id = match ($campoEspecialidade) {
                'especialidade' => especialidades::salvar_especialidade($payload, (int) $USER->id),
                'certificacao' => especialidades::salvar_certificacao($payload, (int) $USER->id),
                default => especialidades::salvar_quadro($payload, (int) $USER->id),
            };
            gestaoacademica_api_auditar('especialidade_salvar', $campoEspecialidade, $id,
                ucfirst($campoEspecialidade) . ' salvo: ' . (string) ($payload['title'] ?? ''), $payload);
            gestaoacademica_api_responder(['ok' => true, 'id' => $id]);
        case 'especialidade_excluir':
            $campoExcluido = gestaoacademica_api_campo_especialidade($payload);
            $idExcluido = (int) ($payload['id'] ?? 0);
            especialidades::excluir($campoExcluido, $idExcluido, (int) $USER->id);
            gestaoacademica_api_auditar('especialidade_excluir', $campoExcluido, $idExcluido,
                'Exclusão de ' . $campoExcluido . ' #' . $idExcluido . '.');
            gestaoacademica_api_responder(['ok' => true]);
        case 'legenda_listar':
            // `uso` opcional filtra as legendas marcadas; valor desconhecido não
            // filtra nada em vez de acessar uma coluna inexistente.
            $usoLegenda = (string) ($payload['uso'] ?? '');
            if (!in_array($usoLegenda, [legendas::USO_MOTIVO, legendas::USO_FATO], true)) {
                $usoLegenda = '';
            }
            gestaoacademica_api_responder(['ok' => true, 'registros' => legendas::listar(
                $usoLegenda === '' ? null : $usoLegenda
            )]);
        case 'legenda_proximo_codigo':
            gestaoacademica_api_responder(['ok' => true, 'codigo' => legendas::proximo_codigo()]);
        case 'legenda_salvar':
            $idLegenda = legendas::salvar($payload, (int) $USER->id);
            gestaoacademica_api_auditar('legenda_salvar', 'legenda', $idLegenda,
                'Legenda salva: ' . (string) ($payload['title'] ?? ''), $payload);
            gestaoacademica_api_responder(['ok' => true, 'id' => $idLegenda]);
        case 'legenda_excluir':
            $idLegendaExcluido = (int) ($payload['id'] ?? 0);
            legendas::excluir($idLegendaExcluido, (int) $USER->id);
            gestaoacademica_api_auditar('legenda_excluir', 'legenda', $idLegendaExcluido,
                'Exclusão da legenda #' . $idLegendaExcluido . '.');
            gestaoacademica_api_responder(['ok' => true]);
        case 'metodologia_listar':
            gestaoacademica_api_responder(['ok' => true, 'registros' => metodologias::listar()]);
        case 'metodologia_detalhar':
            gestaoacademica_api_responder(['ok' => true, 'registro' => metodologias::detalhar(
                (int) ($payload['id'] ?? 0)
            )]);
        case 'metodologia_proximo_codigo':
            gestaoacademica_api_responder(['ok' => true, 'codigo' => metodologias::proximo_codigo()]);
        case 'metodologia_salvar':
            // O passo a passo é gravado já filtrado pela allow-list do serviço: a
            // trilha e a resposta levam o mesmo conteúdo, para a tela mostrar o que
            // ficou no banco em vez do que foi digitado.
            $payload['passos'] = metodologias::sanitizar_passos((string) ($payload['passos'] ?? ''));
            $idMetodologia = metodologias::salvar($payload, (int) $USER->id);
            gestaoacademica_api_auditar('metodologia_salvar', 'metodologia', $idMetodologia,
                'Metodologia didática salva: ' . (string) ($payload['title'] ?? ''), $payload);
            gestaoacademica_api_responder(['ok' => true, 'id' => $idMetodologia,
                'passos' => $payload['passos']]);
        case 'metodologia_excluir':
            $idMetodologiaExcluida = (int) ($payload['id'] ?? 0);
            metodologias::excluir($idMetodologiaExcluida, (int) $USER->id);
            gestaoacademica_api_auditar('metodologia_excluir', 'metodologia', $idMetodologiaExcluida,
                'Exclusão da metodologia didática #' . $idMetodologiaExcluida . '.');
            gestaoacademica_api_responder(['ok' => true]);
        case 'docencia_listar':
            gestaoacademica_api_responder(['ok' => true, 'registros' => docencias::listar()]);
        case 'docencia_detalhar':
            gestaoacademica_api_responder(['ok' => true, 'registro' => docencias::detalhar(
                (int) ($payload['id'] ?? 0)
            )]);
        case 'docencia_proximo_codigo':
            gestaoacademica_api_responder(['ok' => true, 'codigo' => docencias::proximo_codigo()]);
        case 'docencia_salvar':
            $idDocencia = docencias::salvar($payload, (int) $USER->id);
            gestaoacademica_api_auditar('docencia_salvar', 'docencia', $idDocencia,
                'Designação salva: ' . (string) ($payload['title'] ?? ''), $payload);
            gestaoacademica_api_responder(['ok' => true, 'id' => $idDocencia]);
        case 'docencia_excluir':
            $idDocenciaExcluida = (int) ($payload['id'] ?? 0);
            docencias::excluir($idDocenciaExcluida);
            gestaoacademica_api_auditar('docencia_excluir', 'docencia', $idDocenciaExcluida,
                'Exclusão da designação #' . $idDocenciaExcluida . '.');
            gestaoacademica_api_responder(['ok' => true]);
        case 'competencia_listar':
            // Competências alimentam o multiselect do perfil; as demais listas
            // alimentam Cadastrados.
            gestaoacademica_api_responder(['ok' => true,
                'competencias' => competencias::listar_competencias(),
                'perfis' => competencias::listar_perfis(),
                'funcoescognitivas' => competencias::listar_funcoes_cognitivas()]);
        case 'competencia_detalhar':
            gestaoacademica_api_responder(['ok' => true, 'registro' => competencias::detalhar(
                (string) ($payload['entidade'] ?? ''),
                (int) ($payload['id'] ?? 0)
            )]);
        case 'competencia_proximo_codigo':
            gestaoacademica_api_responder(['ok' => true, 'codigo' => competencias::proximo_codigo(
                (string) ($payload['campo'] ?? competencias::COMPETENCIA)
            )]);
        case 'competencia_salvar':
            $campoCompetencia = gestaoacademica_api_campo_competencia($payload);
            $id = match ($campoCompetencia) {
                competencias::PERFIL => competencias::salvar_perfil($payload, (int) $USER->id),
                competencias::FUNCAO_COGNITIVA => competencias::salvar_funcao_cognitiva($payload, (int) $USER->id),
                default => competencias::salvar_competencia($payload, (int) $USER->id),
            };
            gestaoacademica_api_auditar('competencia_salvar',
                auditoria::entidade('competencia', $campoCompetencia), $id,
                ucfirst($campoCompetencia) . ' salvo: ' . (string) ($payload['title'] ?? ''), $payload);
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
                'Perfil salvo: ' . (string) ($payload['title'] ?? ''), $payload);
            gestaoacademica_api_responder(['ok' => true, 'id' => $idPerfil]);
        case 'perfil_excluir':
            $idPerfilExcluido = (int) ($payload['id'] ?? 0);
            competencias::excluir(competencias::PERFIL, $idPerfilExcluido, (int) $USER->id);
            gestaoacademica_api_auditar('perfil_excluir', competencias::PERFIL, $idPerfilExcluido,
                'Exclusão de perfil #' . $idPerfilExcluido . '.');
            gestaoacademica_api_responder(['ok' => true]);
        case 'programacao_projetos':
            // Projeto pedagógico do evento com as unidades didáticas herdadas do
            // currículo dele: a tela escolhe o projeto e depois a unidade (§16).
            gestaoacademica_api_responder(['ok' => true, 'projetos' => programacao::projetos_unidades()]);
        case 'programacao_docentes':
            // Docentes com designação em vigor nas unidades didáticas do evento: o
            // modal do evento só informa quem está habilitado no encontro (a
            // designação é cadastrada no atalho próprio da Gestão).
            gestaoacademica_api_responder(['ok' => true,
                'docentes' => listas_presenca::docentes_das_unidades($payload['unidadeids'] ?? [])]);
        case 'programacao_listar':
            // As três listas alimentam as etapas e a aba Cadastrados da programação;
            // `agendaseditaveis` é o que o Acesso pode abrir (a gestão vê todas).
            // `agendaseditaveis` e os dropdowns são a leitura do Acesso; as
            // programações gravadas (Cadastrados) exigem a leitura do plugin (§15).
            $dadosProgramacao = programacao::listar();
            if (!capabilities::can_view()) {
                $dadosProgramacao['programacoes'] = [];
            }
            gestaoacademica_api_responder(['ok' => true, 'cursos' => programacao::cursos(),
                'agendaseditaveis' => programacao::agendas_editaveis((int) $USER->id)]
                + $dadosProgramacao);
        case 'programacao_detalhar':
            $campoDetalheProgramacao = (string) ($payload['entidade'] ?? '');
            if (!in_array($campoDetalheProgramacao, [
                programacao::AGENDA,
                programacao::MODALIDADE,
                programacao::PROGRAMACAO,
            ], true)) {
                $campoDetalheProgramacao = programacao::AGENDA;
            }
            gestaoacademica_api_responder(['ok' => true,
                'registro' => programacao::detalhar(
                    $campoDetalheProgramacao,
                    (int) ($payload['id'] ?? 0)
                )]);
        case 'programacao_por_agenda':
            // A 3.ª etapa é a edição da programação da agenda; devolve a linha
            // única com seus dias e eventos (ou null numa agenda antiga).
            // A agenda do Acesso é uma das editáveis do usuário. A programação
            // gravada de outra agenda é da gestão: o id sozinho não autoriza (§15).
            $idAgendaProgramacao = (int) ($payload['agendaid'] ?? 0);
            if (!capabilities::can_view()
                    && !in_array($idAgendaProgramacao, programacao::agendas_editaveis((int) $USER->id), true)) {
                gestaoacademica_api_responder(['ok' => false, 'error' => 'Sem permissão para esta operação.'], 403);
            }
            gestaoacademica_api_responder(['ok' => true,
                'registro' => programacao::por_agenda($idAgendaProgramacao)]);
        case 'programacao_exportar_ics':
            // Exportação: devolve o conteúdo do .ics da programação gravada da
            // agenda, que a tela baixa como arquivo (nada é gravado).
            // Só a agenda que o usuário pode abrir: o .ics leva dias, eventos e
            // unidades didáticas do registro (§15).
            $idAgendaIcal = (int) ($payload['agendaid'] ?? 0);
            if (!capabilities::can_view()
                    && !in_array($idAgendaIcal, programacao::agendas_editaveis((int) $USER->id), true)) {
                gestaoacademica_api_responder(['ok' => false, 'error' => 'Sem permissão para esta operação.'], 403);
            }
            $exportacaoIcal = programacao::exportar_ics($idAgendaIcal);
            gestaoacademica_api_responder(['ok' => true] + $exportacaoIcal);
        case 'programacao_proximo_codigo':
            gestaoacademica_api_responder(['ok' => true, 'codigo' => programacao::proximo_codigo(
                (string) ($payload['campo'] ?? programacao::AGENDA)
            )]);
        case 'programacao_salvar':
            // Acesso: sem manage só a programação da agenda escolhida, nunca o
            // cadastro de tipo/agenda/modalidade.
            if (!capabilities::can_manage()
                    && (string) ($payload['entidade'] ?? '') !== programacao::PROGRAMACAO) {
                gestaoacademica_api_responder(['ok' => false, 'error' => 'Sem permissão para esta operação.'], 403);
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
            // A programação grava dentro da própria transação: a trilha vai pelo
            // callback e entra no mesmo commit (GA-09). As demais etapas auditam aqui.
            $auditarProgramacao = static function (int $id) use ($descricaoProgramacao, $payload): void {
                gestaoacademica_api_auditar('programacao_salvar',
                    auditoria::entidade('programacao', programacao::PROGRAMACAO), $id,
                    $descricaoProgramacao, $payload);
            };
            $idProgramacao = match ($campoProgramacao) {
                programacao::MODALIDADE => programacao::salvar_modalidade($payload, (int) $USER->id),
                programacao::PROGRAMACAO => programacao::salvar_programacao(
                    $payload,
                    (int) $USER->id,
                    $auditarProgramacao
                ),
                default => programacao::salvar_agenda($payload, (int) $USER->id),
            };
            if ($campoProgramacao !== programacao::PROGRAMACAO) {
                gestaoacademica_api_auditar('programacao_salvar',
                    auditoria::entidade('programacao', $campoProgramacao), $idProgramacao,
                    $descricaoProgramacao, $payload);
            }
            gestaoacademica_api_responder(['ok' => true, 'id' => $idProgramacao]);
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
            programacao::excluir($campoProgramacaoExcluido, $idProgramacaoExcluido, (int) $USER->id);
            gestaoacademica_api_auditar('programacao_excluir',
                auditoria::entidade('programacao', $campoProgramacaoExcluido), $idProgramacaoExcluido,
                'Exclusão de ' . $campoProgramacaoExcluido . ' #' . $idProgramacaoExcluido . '.');
            gestaoacademica_api_responder(['ok' => true]);
        case 'publicacao_catalogo':
            // Só o que os formulários precisam: nenhum aviso, texto ou perfil.
            gestaoacademica_api_responder(['ok' => true,
                'tipos' => publicacoes::listar_tipos(),
                'modalidades' => publicacoes::listar_modalidades()]);
        case 'publicacao_listar':
            // Lista de Cadastrados: exige view e o serviço filtra registro a
            // registro o que o usuário pode ver (GA-04).
            gestaoacademica_api_responder(['ok' => true,
                'tipos' => publicacoes::listar_tipos(),
                'modalidades' => publicacoes::listar_modalidades(),
                'publicacoes' => publicacoes::listar((int) $USER->id)]);
        case 'publicacao_detalhar':
            $campoDetalhePublicacao = (string) ($payload['entidade'] ?? '');
            if (!in_array($campoDetalhePublicacao, ['modalidade', 'publicacao'], true)) {
                $campoDetalhePublicacao = 'modalidade';
            }
            $idDetalhePublicacao = (int) ($payload['id'] ?? 0);
            // A capability de leitura não abre o aviso de outro perfil: o detalhe
            // passa pela mesma autorização da lista (GA-04).
            if ($campoDetalhePublicacao === 'publicacao'
                    && !publicacoes::pode_ver($idDetalhePublicacao, (int) $USER->id)) {
                gestaoacademica_api_responder(['ok' => false, 'error' => 'Sem permissão para este registro.'], 403);
            }
            gestaoacademica_api_responder(['ok' => true,
                'registro' => publicacoes::detalhar_entidade(
                    $campoDetalhePublicacao,
                    $idDetalhePublicacao
                )]);
        case 'publicacao_proximo_codigo':
            // O campo Título do aviso (Aviso_) é sugerido no envio e editável no
            // modal de confirmação; sem `campo` vale o código da modalidade.
            $campoProximoCodigoPublicacao = (string) ($payload['campo'] ?? 'modalidade');
            if (!in_array($campoProximoCodigoPublicacao, ['modalidade', 'publicacao'], true)) {
                $campoProximoCodigoPublicacao = 'modalidade';
            }
            gestaoacademica_api_responder(['ok' => true,
                'codigo' => publicacoes::proximo_codigo($campoProximoCodigoPublicacao)]);
        case 'publicacao_salvar':
            // Acesso: sem manage só o aviso novo; modalidade e edição são da gestão.
            if (!capabilities::can_manage()
                    && ((int) ($payload['id'] ?? 0) > 0 || (string) ($payload['entidade'] ?? '') !== 'publicacao')) {
                gestaoacademica_api_responder(['ok' => false, 'error' => 'Sem permissão para esta operação.'], 403);
            }
            // Editar e criar compartilham a ação; o histórico distingue os dois.
            $entidadePublicacao = (string) ($payload['entidade'] ?? '');
            if (!in_array($entidadePublicacao, ['modalidade', 'publicacao'], true)) {
                $entidadePublicacao = 'modalidade';
            }
            $editandoPublicacao = (int) ($payload['id'] ?? 0) > 0;
            if ($entidadePublicacao === 'modalidade') {
                $idPublicacao = publicacoes::salvar_modalidade($payload, (int) $USER->id);
            } else {
                $idPublicacao = publicacoes::salvar($payload, (int) $USER->id);
            }
            // A tela da modalidade não pede nome: a trilha identifica pelo rótulo
            // gravado (o código no cadastro novo, o nome antigo na edição).
            global $DB;
            $rotuloModalidadePublicacao = $entidadePublicacao === 'modalidade'
                ? (string) $DB->get_field(publicacoes::TABELA_MODALIDADE, 'title', ['id' => $idPublicacao])
                : '';
            $descricaoPublicacao = match ($entidadePublicacao) {
                'modalidade' => ($editandoPublicacao ? 'Modalidade de aviso editado: ' : 'Modalidade de aviso salva: ')
                    . $rotuloModalidadePublicacao,
                default => ($editandoPublicacao ? 'Aviso editado: ' : 'Aviso encaminhado com a modalidade #'
                    . (int) ($payload['modalidadeid'] ?? 0) . '. ') . (string) ($payload['title'] ?? ''),
            };
            gestaoacademica_api_auditar('publicacao_salvar',
                auditoria::entidade('publicacao', $entidadePublicacao), $idPublicacao,
                $descricaoPublicacao, $payload);
            gestaoacademica_api_responder(['ok' => true, 'id' => $idPublicacao]);
        case 'publicacao_excluir':
            $entidadePublicacaoExcluida = (string) ($payload['entidade'] ?? '');
            if (!in_array($entidadePublicacaoExcluida, ['modalidade', 'publicacao'], true)) {
                $entidadePublicacaoExcluida = 'modalidade';
            }
            $idPublicacaoExcluido = (int) ($payload['id'] ?? 0);
            if ($entidadePublicacaoExcluida === 'modalidade') {
                publicacoes::excluir_modalidade($idPublicacaoExcluido);
            } else {
                publicacoes::excluir($idPublicacaoExcluido);
            }
            gestaoacademica_api_auditar('publicacao_excluir',
                auditoria::entidade('publicacao', $entidadePublicacaoExcluida),
                $idPublicacaoExcluido,
                'Exclusão de ' . $entidadePublicacaoExcluida . ' de aviso #' . $idPublicacaoExcluido . '.');
            gestaoacademica_api_responder(['ok' => true]);
        case 'boletim_listar':
            // Avisos de Caixas: posts entregues na caixa do usuário depois do arquivamento.
            gestaoacademica_api_responder(['ok' => true,
                'publicacoes' => publicacoes::boletim((int) $USER->id, (int) ($payload['limite'] ?? 20))]);
        case 'boletim_marcar_vistos':
            // O Avisos já foi exibido: os avisos do usuário contam como vistos.
            gestaoacademica_api_responder(['ok' => true,
                'marcados' => publicacoes::marcar_avisos_vistos((int) $USER->id)]);
        case 'boletim_exportar':
            // Exportação do Avisos: todas os avisos arquivados do próprio usuário,
            // pela mesma autorização da lista (a linha da caixa dele). Não grava nada.
            gestaoacademica_api_responder(['ok' => true,
                'csv' => publicacoes::boletim_csv((int) $USER->id)]);
        case 'lista_presenca_listar':
            // Modalidades de fluxo, legendas de motivo de ausência e tempo limite
            // alimentam o formulário; as listas encaminhadas são Cadastrados e só
            // saem para quem tem a leitura do plugin (§15).
            $dadosListaPresenca = listas_presenca::listar();
            if (!capabilities::can_view()) {
                $dadosListaPresenca['listas'] = [];
            }
            gestaoacademica_api_responder(['ok' => true] + $dadosListaPresenca);
        case 'lista_presenca_detalhar':
            // A etapa Motivo de ausência não tem registro próprio para detalhar.
            gestaoacademica_api_responder(['ok' => true,
                'registro' => listas_presenca::detalhar_lista((int) ($payload['id'] ?? 0))]);
        case 'lista_presenca_proximo_codigo':
            // `codigo` (Lista_de_presença_) é interno; a tela mostra e edita o `titulo`,
            // que sai do projeto e do primeiro evento escolhidos (§16).
            gestaoacademica_api_responder(['ok' => true,
                'codigo' => listas_presenca::proximo_codigo(),
                'titulo' => listas_presenca::proximo_titulo(
                    (int) ($payload['projetoid'] ?? 0),
                    is_array($payload['eventos'] ?? null) ? $payload['eventos'] : []
                )]);
        case 'lista_presenca_salvar':
            // Acesso: sem manage só a lista nova; a edição é da gestão.
            if (!capabilities::can_manage()
                    && ((int) ($payload['id'] ?? 0) > 0 || (string) ($payload['entidade'] ?? '') !== listas_presenca::LISTA)) {
                gestaoacademica_api_responder(['ok' => false, 'error' => 'Sem permissão para esta operação.'], 403);
            }
            $entidadeListaSalva = (string) ($payload['entidade'] ?? '');
            if ($entidadeListaSalva === listas_presenca::MOTIVO) {
                // A etapa Motivo de ausência não grava: os motivos são as legendas
                // marcadas como motivo de ausência (lidas do cadastro de legendas)
                // e o tempo limite da lista é fixo em 20 minutos.
                gestaoacademica_api_responder(['ok' => true, 'id' => 0]);
            }
            $idListaSalva = listas_presenca::salvar_lista($payload, (int) $USER->id);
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
                'Lista de presença: ' . $entidadeListaSalva . ' salvo: ' . (string) ($payload['title'] ?? ''),
                $dadosAuditoriaLista);
            gestaoacademica_api_responder(['ok' => true, 'id' => $idListaSalva]);
        case 'lista_presenca_excluir':
            $entidadeListaExcluida = (string) ($payload['entidade'] ?? '');
            $idListaExcluida = (int) ($payload['id'] ?? 0);
            listas_presenca::excluir_lista($idListaExcluida);
            gestaoacademica_api_auditar('lista_presenca_excluir',
                auditoria::entidade('lista_presenca', $entidadeListaExcluida), $idListaExcluida,
                'Exclusão de ' . $entidadeListaExcluida . ' da lista de presença #' . $idListaExcluida . '.');
            gestaoacademica_api_responder(['ok' => true]);
        case 'lista_presenca_eventos':
            // Calendário da lista: eventos da programação nas unidades em que o
            // usuário tem designação em vigor.
            $inicioLista = (int) ($payload['inicio'] ?? 0);
            $fimLista = (int) ($payload['fim'] ?? 0);
            if ($inicioLista <= 0 || $fimLista <= $inicioLista) {
                throw new \moodle_exception('erro_data_invalida', 'local_gestaoacademica');
            }
            // Uma ou mais agendas: o formulário da lista manda `agendaids`; o diário
            // e as chamadas antigas continuam mandando `agendaid`.
            $agendasLista = is_array($payload['agendaids'] ?? null)
                ? $payload['agendaids']
                : (int) ($payload['agendaid'] ?? 0);
            gestaoacademica_api_responder(['ok' => true, 'eventos' => listas_presenca::eventos_do_mes(
                $agendasLista, $inicioLista, $fimLista, (int) $USER->id
            )]);
        case 'lista_presenca_estudantes':
            // Discentes das **subturmas herdadas pelos eventos** e inscritos no curso
            // do Moodle da unidade didática; sem subturma, cai na turma do projeto.
            // Nome, e-mail e username dos inscritos: o id do curso sozinho não
            // autoriza (GA-03) — só pede quem participa do meio acadêmico.
            if (!listas_presenca::pode_ver_estudantes((int) $USER->id)) {
                gestaoacademica_api_responder(['ok' => false, 'error' => 'Sem permissão para esta operação.'], 403);
            }
            $cursoLista = (int) ($payload['cursoid'] ?? 0);
            $projetoLista = (int) ($payload['projetoid'] ?? 0);
            $subturmasLista = is_array($payload['subturmaids'] ?? null) ? $payload['subturmaids'] : [];
            if ($subturmasLista) {
                $estudantesLista = listas_presenca::estudantes_das_subturmas($cursoLista, $subturmasLista);
            } else {
                $estudantesLista = $projetoLista > 0
                    ? listas_presenca::estudantes_do_projeto($cursoLista, $projetoLista,
                        is_array($payload['unidadeids'] ?? null) ? $payload['unidadeids'] : [])
                    : listas_presenca::estudantes_do_curso($cursoLista);
            }
            gestaoacademica_api_responder(['ok' => true, 'estudantes' => $estudantesLista]);
        case 'lista_presenca_docentes':
            // Só docentes com designação em vigor e ocupação Docente na unidade.
            gestaoacademica_api_responder(['ok' => true, 'docentes' => listas_presenca::docentes_das_unidades(
                is_array($payload['unidadeids'] ?? null) ? $payload['unidadeids'] : []
            )]);
        case 'lista_presenca_obter':
            // Caixa: a autorização é a linha da caixa e a primeira etapa do usuário.
            gestaoacademica_api_responder(['ok' => true,
                'registro' => listas_presenca::obter_para_caixa(
                    (int) ($payload['enqueteid'] ?? 0), (int) $USER->id
                )]);
        case 'lista_presenca_motivos_salvar':
            // Etapa do **docente designado**: ele registra o parecer (opcional) e
            // encaminha. A marcação P/A e os motivos já vieram da criação e não são
            // alterados aqui. O nome do action é mantido para os bundles em cache.
            $enqueteListaMotivos = (int) ($payload['enqueteid'] ?? 0);
            $parecerLista = trim((string) ($payload['parecer'] ?? ''));
            $resultadoLista = listas_presenca::concluir_docente(
                $enqueteListaMotivos, (int) $USER->id, $parecerLista
            );
            gestaoacademica_api_auditar('lista_presenca_docente', 'lista_presenca', $enqueteListaMotivos,
                'Docente encaminhou a lista de presença #' . $enqueteListaMotivos
                . ($parecerLista === '' ? ' sem parecer.' : ' com parecer.'));
            gestaoacademica_api_responder(['ok' => true] + $resultadoLista);
        case 'diario_cursos':
            // O formulário recebe os cursos do Moodle, as modalidades de fluxo da fila
            // (os fatos observados são as legendas marcadas como fato observado).
            gestaoacademica_api_responder(['ok' => true, 'cursos' => diarios::cursos(),
                'tipos' => diarios::tipos_fluxo()]);
        case 'diario_estudantes':
            // Mesma regra da lista de presença (GA-03): os inscritos do curso só
            // saem para quem participa do meio acadêmico.
            if (!listas_presenca::pode_ver_estudantes((int) $USER->id)) {
                gestaoacademica_api_responder(['ok' => false, 'error' => 'Sem permissão para esta operação.'], 403);
            }
            gestaoacademica_api_responder(['ok' => true, 'estudantes' => diarios::estudantes(
                (int) ($payload['cursoid'] ?? 0)
            )]);
        case 'diario_ementas':
            // Ementas das unidades didáticas dos eventos escolhidos: a primeira
            // escolha do diário, antes dos conteúdos curriculares.
            gestaoacademica_api_responder(['ok' => true, 'ementas' => diarios::ementas(
                is_array($payload['eventos'] ?? null) ? $payload['eventos'] : [],
                (int) $USER->id
            )]);
        case 'diario_metodologias':
            // Metodologias didáticas do cadastro, para a multiseleção do diário.
            $metodologiasDiario = [];
            foreach (metodologias::listar() as $metodologia) {
                $metodologiasDiario[] = [
                    'id' => (int) $metodologia['id'],
                    'nome' => (string) $metodologia['title'],
                    'sigla' => (string) ($metodologia['sigla'] ?? ''),
                ];
            }
            gestaoacademica_api_responder(['ok' => true, 'metodologias' => $metodologiasDiario]);
        case 'diario_conteudos':
            // Conteúdos das ementas escolhidas (só as unidades com aviso do
            // usuário como docente em vigor).
            gestaoacademica_api_responder(['ok' => true, 'conteudos' => diarios::conteudos(
                is_array($payload['eventos'] ?? null) ? $payload['eventos'] : [],
                (int) $USER->id,
                is_array($payload['ementaids'] ?? null) ? $payload['ementaids'] : []
            )]);
        case 'diario_proximo_codigo':
            // O Título usa o projeto do curso dos eventos: a tela manda o curso e
            // os eventos escolhidos, e sem eles a sugestão cai no prefixo interno.
            gestaoacademica_api_responder(['ok' => true, 'codigo' => diarios::proximo_titulo(
                (int) ($payload['cursoid'] ?? 0),
                $payload['eventos'] ?? []
            )]);
        case 'diario_listar':
            gestaoacademica_api_responder(['ok' => true, 'registros' => diarios::listar()]);
        case 'diario_detalhar':
            gestaoacademica_api_responder(['ok' => true, 'registro' => diarios::detalhar(
                (int) ($payload['id'] ?? 0)
            )]);
        case 'diario_salvar':
            // O diário não tem edição: sem manage só o registro novo é aceito.
            if (!capabilities::can_manage() && (int) ($payload['id'] ?? 0) > 0) {
                gestaoacademica_api_responder(['ok' => false, 'error' => 'Sem permissão para esta operação.'], 403);
            }
            $idDiarioSalvo = diarios::salvar($payload, (int) $USER->id);
            // O diário carrega observações individuais: a trilha guarda só o resumo.
            gestaoacademica_api_auditar('diario_salvar', 'diario', $idDiarioSalvo,
                'Diário de instrução montado: ' . count(is_array($payload['legendaids'] ?? null) ? $payload['legendaids'] : [])
                    . ' fato(s) observado(s) e ' . count(is_array($payload['alunos'] ?? null) ? $payload['alunos'] : [])
                    . ' estudante(s).',
                ['tipoid' => (int) ($payload['tipoid'] ?? 0),
                    'cursoid' => (int) ($payload['cursoid'] ?? 0),
                    'fatos' => count(is_array($payload['legendaids'] ?? null) ? $payload['legendaids'] : []),
                    'alunos' => count(is_array($payload['alunos'] ?? null) ? $payload['alunos'] : [])]);
            gestaoacademica_api_responder(['ok' => true, 'id' => $idDiarioSalvo]);
        case 'diario_excluir':
            $idDiarioExcluido = (int) ($payload['id'] ?? 0);
            diarios::excluir($idDiarioExcluido);
            gestaoacademica_api_auditar('diario_excluir', 'diario', $idDiarioExcluido,
                'Exclusão do diário de instrução #' . $idDiarioExcluido . '.');
            gestaoacademica_api_responder(['ok' => true]);
        case 'unidade_listar':
            // As quatro listas alimentam os dropdowns e a aba Cadastrados do currículo.
            gestaoacademica_api_responder(['ok' => true,
                'tipos' => unidades::listar_tipos(),
                'unidades' => unidades::listar_unidades(),
                'ementas' => unidades::listar_ementas(),
                'elementos' => unidades::listar_elementos()]);
        case 'unidade_detalhar':
            // O detalhe da ementa abre o conteúdo curricular pelo id (AGENTS.md §16).
            $campoDetalheUnidade = (string) ($payload['entidade'] ?? '');
            if (!in_array($campoDetalheUnidade,
                    [unidades::TIPO, unidades::UNIDADE, unidades::EMENTA, unidades::ELEMENTO], true)) {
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
            gestaoacademica_api_auditar('unidade_salvar', $campoUnidade, $idUnidade,
                ucfirst($campoUnidade) . ' salvo: ' . (string) ($payload['title'] ?? ''), $payload);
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
            // detalhe da unidade didática mostrar a importação junto do histórico.
            gestaoacademica_api_auditar('unidade_arquivo_importar', unidades::UNIDADE, $primeiraUnidade,
                'Importação do plano de unidade didática ' . $importado['arquivo']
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
                    [unidades::TIPO, unidades::UNIDADE, unidades::EMENTA, unidades::ELEMENTO], true)) {
                $campoUnidadeExcluido = unidades::TIPO;
            }
            $idUnidadeExcluido = (int) ($payload['id'] ?? 0);
            unidades::excluir($campoUnidadeExcluido, $idUnidadeExcluido, (int) $USER->id);
            gestaoacademica_api_auditar('unidade_excluir', $campoUnidadeExcluido, $idUnidadeExcluido,
                'Exclusão de ' . $campoUnidadeExcluido . ' #' . $idUnidadeExcluido . '.');
            gestaoacademica_api_responder(['ok' => true]);
        case 'unidade_excluir_elementos':
            // Exclusão em lote: a trilha guarda uma linha para o lote, com a
            // contagem, como na importação de CSV (§10). `ids` vazio exclui todos.
            $excluidosElementos = unidades::excluir_elementos((int) $USER->id,
                is_array($payload['ids'] ?? null) ? $payload['ids'] : []);
            gestaoacademica_api_auditar('unidade_excluir_elementos', unidades::ELEMENTO, 0,
                'Exclusão em massa de ' . $excluidosElementos . ' conteúdo(s) curricular(es).',
                ['excluidos' => $excluidosElementos]);
            gestaoacademica_api_responder(['ok' => true, 'excluidos' => $excluidosElementos]);
        case 'curriculo_listar':
            // Todas as listas do fluxo do currículo de uma vez: alimenta dropdowns e Cadastrados.
            gestaoacademica_api_responder(['ok' => true] + curriculos::listar());
        case 'curriculo_proximo_codigo':
            gestaoacademica_api_responder(['ok' => true, 'codigo' => curriculos::proximo_codigo(
                (string) ($payload['campo'] ?? curriculos::MODULO)
            )]);
        case 'curriculo_quizzes':
            // Só os quizzes dos cursos vinculados às unidades didáticas escolhidas (§16).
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
                ucfirst($entidadeCurriculo) . ' do currículo salvo: ' . (string) ($payload['title'] ?? ''), $payload);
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
            // O pré-requisito é da unidade didática vinculada ao currículo, não do currículo.
            $idVinculoPrerequisito = (int) ($payload['vinculoid'] ?? 0);
            $prerequisitoids = is_array($payload['prerequisitoids'] ?? null) ? $payload['prerequisitoids'] : [];
            curriculos::salvar_prerequisitos($idVinculoPrerequisito, $prerequisitoids, (int) $USER->id);
            gestaoacademica_api_auditar('curriculo_prerequisitos_salvar',
                auditoria::entidade('curriculo', 'vinculo'), $idVinculoPrerequisito,
                'Pré-requisitos da unidade didática do vínculo #' . $idVinculoPrerequisito . ' salvos.', [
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
                'Projeto pedagógico salvo: ' . (string) ($payload['title'] ?? ''), $payload);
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
            $campoProximoCodigoCurso = (string) ($payload['campo'] ?? '');
            if (!in_array($campoProximoCodigoCurso, [cursos::TIPO, cursos::CURSO, cursos::VINCULO], true)) {
                $campoProximoCodigoCurso = cursos::TIPO;
            }
            gestaoacademica_api_responder(['ok' => true,
                'codigo' => cursos::proximo_codigo($campoProximoCodigoCurso)]);
        case 'curso_salvar':
            $entidadeCurso = ($payload['entidade'] ?? '') === cursos::CURSO ? cursos::CURSO : cursos::TIPO;
            $idCurso = $entidadeCurso === cursos::CURSO
                ? cursos::salvar_curso($payload, (int) $USER->id)
                : cursos::salvar_tipo($payload, (int) $USER->id);
            gestaoacademica_api_auditar('curso_salvar', $entidadeCurso, $idCurso,
                ucfirst($entidadeCurso) . ' salvo: ' . (string) ($payload['title'] ?? ''), $payload);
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
        case 'avaliacao_aprendizagem_cursos':
            gestaoacademica_api_responder(['ok' => true, 'cursos' => avaliacao_aprendizagem::cursos()]);
        case 'avaliacao_aprendizagem_unidades':
            gestaoacademica_api_responder(['ok' => true, 'unidades' => avaliacao_aprendizagem::unidades(
                (int) ($payload['cursoid'] ?? 0)
            )]);
        case 'avaliacao_aprendizagem_cursos_moodle':
            gestaoacademica_api_responder(['ok' => true, 'cursos' => avaliacao_aprendizagem::cursos_moodle(
                (int) ($payload['cursoid'] ?? 0),
                (int) ($payload['unidadecurricularid'] ?? 0)
            )]);
        case 'avaliacao_aprendizagem_estudantes':
            gestaoacademica_api_responder(['ok' => true, 'estudantes' => avaliacao_aprendizagem::estudantes(
                (int) ($payload['cursoid'] ?? 0),
                (int) ($payload['unidadecurricularid'] ?? 0),
                (int) ($payload['courseid'] ?? 0)
            )]);
        case 'avaliacao_aprendizagem_avaliacoes':
            gestaoacademica_api_responder(['ok' => true, 'avaliacoes' => avaliacao_aprendizagem::avaliacoes(
                (int) ($payload['unidadecurricularid'] ?? 0)
            )]);
        case 'avaliacao_aprendizagem_atividades':
            gestaoacademica_api_responder(['ok' => true, 'atividades' => avaliacao_aprendizagem::atividades(
                (int) ($payload['courseid'] ?? 0)
            )]);
        case 'avaliacao_aprendizagem_notas':
            gestaoacademica_api_responder(['ok' => true, 'notas' => (object) avaliacao_aprendizagem::notas(
                (int) ($payload['unidadecurricularid'] ?? 0),
                (int) ($payload['avaliacaoid'] ?? 0)
            )]);
        case 'avaliacao_aprendizagem_campos_criar':
            $unidadeCampos = (int) ($payload['unidadecurricularid'] ?? 0);
            $avaliacaoCampos = (int) ($payload['avaliacaoid'] ?? 0);
            $estudantesCampos = is_array($payload['userids'] ?? null) ? $payload['userids'] : [];
            $camposCriados = avaliacao_aprendizagem::criar_campos($unidadeCampos, $avaliacaoCampos,
                $estudantesCampos, (int) $USER->id);
            gestaoacademica_api_auditar('avaliacao_campos_criar', avaliacao_aprendizagem::ENTIDADE, $unidadeCampos,
                'Campos de nota criados para ' . $camposCriados['criados'] . ' estudante(s).', [
                    'unidadecurricularid' => $unidadeCampos,
                    'avaliacaoid' => $avaliacaoCampos,
                    'criados' => $camposCriados['criados'],
                    'estudantes' => count($estudantesCampos),
                ]);
            gestaoacademica_api_responder([
                'ok' => true,
                'criados' => $camposCriados['criados'],
                'notas' => (object) $camposCriados['notas'],
            ]);
        case 'avaliacao_aprendizagem_nota_salvar':
            $unidadeNotaSalva = (int) ($payload['unidadecurricularid'] ?? 0);
            $avaliacaoNotaSalva = (int) ($payload['avaliacaoid'] ?? 0);
            $estudanteNota = (int) ($payload['userid'] ?? 0);
            $notaSalva = avaliacao_aprendizagem::salvar_nota($unidadeNotaSalva, $avaliacaoNotaSalva,
                $estudanteNota, $payload['nota'] ?? '', (int) $USER->id);
            gestaoacademica_api_auditar('avaliacao_nota_salvar', avaliacao_aprendizagem::ENTIDADE, $unidadeNotaSalva,
                'Nota lançada para o estudante #' . $estudanteNota . '.', [
                    'unidadecurricularid' => $unidadeNotaSalva,
                    'avaliacaoid' => $avaliacaoNotaSalva,
                    'userid' => $estudanteNota,
                    'nota' => $notaSalva['nota'],
                ]);
            gestaoacademica_api_responder(['ok' => true, 'id' => $notaSalva['id'], 'nota' => $notaSalva['nota']]);
        case 'avaliacao_aprendizagem_replicar':
            $unidadeReplica = (int) ($payload['unidadecurricularid'] ?? 0);
            $avaliacaoReplica = (int) ($payload['avaliacaoid'] ?? 0);
            $replica = avaliacao_aprendizagem::replicar($unidadeReplica, $avaliacaoReplica,
                (int) ($payload['courseid'] ?? 0), (int) ($payload['gradeitemid'] ?? 0), (int) $USER->id);
            gestaoacademica_api_auditar('avaliacao_replicar', avaliacao_aprendizagem::ENTIDADE, $unidadeReplica,
                'Notas replicadas do livro de notas: ' . $replica['atualizados'] . ' estudante(s).', [
                    'unidadecurricularid' => $unidadeReplica,
                    'avaliacaoid' => $avaliacaoReplica,
                    'gradeitemid' => (int) ($payload['gradeitemid'] ?? 0),
                    'atualizados' => $replica['atualizados'],
                    'semnota' => $replica['semnota'],
                ]);
            gestaoacademica_api_responder([
                'ok' => true,
                'atualizados' => $replica['atualizados'],
                'semnota' => $replica['semnota'],
                'notas' => (object) $replica['notas'],
            ]);
        case 'neuro_unidades':
            gestaoacademica_api_responder(['ok' => true, 'unidades' => neuro_atividades::unidades()]);
        case 'neuro_cursos':
            gestaoacademica_api_responder(['ok' => true, 'cursos' => neuro_atividades::cursos(
                (int) ($payload['unidadecurricularid'] ?? 0)
            )]);
        case 'neuro_quizzes':
            gestaoacademica_api_responder(['ok' => true, 'quizzes' => neuro_atividades::quizzes(
                (int) ($payload['courseid'] ?? 0)
            )]);
        case 'neuro_lessons':
            gestaoacademica_api_responder(['ok' => true, 'lessons' => neuro_atividades::lessons(
                (int) ($payload['courseid'] ?? 0)
            )]);
        case 'neuro_atividade_listar':
            gestaoacademica_api_responder(['ok' => true, 'atividades' => neuro_atividades::listar()]);
        case 'neuro_atividade_salvar':
            $salvaNeuro = neuro_atividades::salvar($payload, (int) $USER->id);
            gestaoacademica_api_auditar('neuro_atividade_salvar', neuro_atividades::ENTIDADE, $salvaNeuro['id'],
                'Atividades especializadas gravadas para a unidade #'
                    . (int) ($payload['unidadecurricularid'] ?? 0) . '.', [
                        'unidadecurricularid' => (int) ($payload['unidadecurricularid'] ?? 0),
                        'courseid' => (int) ($payload['courseid'] ?? 0),
                        'quizzes' => count($salvaNeuro['registro']['quizids']),
                        'lessons' => count($salvaNeuro['registro']['lessonids']),
                    ]);
            gestaoacademica_api_responder(['ok' => true, 'registro' => $salvaNeuro['registro']]);
        case 'neuro_atividade_excluir':
            $idNeuroExcluido = (int) ($payload['id'] ?? 0);
            neuro_atividades::excluir($idNeuroExcluido);
            gestaoacademica_api_auditar('neuro_atividade_excluir', neuro_atividades::ENTIDADE, $idNeuroExcluido,
                'Exclusão de atividades especializadas #' . $idNeuroExcluido . '.');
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
            // Com manage (gestão) o histórico de qualquer registro abre para
            // leitura (§15): o detalhe da Análise e do Arquivo não depende de o
            // registro ter passado pela caixa do usuário.
            gestaoacademica_api_responder(['ok' => true] + caixas::historico(
                (int) ($payload['enqueteid'] ?? 0),
                (int) $USER->id,
                capabilities::can_manage()
            ));
        case 'arquivo_listar':
            // Com manage (gestão) a lista traz o arquivo de todas as enquetes, não
            // só o das etapas do usuário (§15): a autorização fina da gravação
            // continua sendo a etapa atual dele.
            gestaoacademica_api_responder(['ok' => true,
                'enquetes' => caixas::arquivadas((int) $USER->id, capabilities::can_manage(),
                    isset($payload['diario']) ? (bool) $payload['diario'] : null)]);
        case 'analise_listar':
            gestaoacademica_api_responder(['ok' => true,
                'enquetes' => caixas::analise_listar((int) $USER->id, capabilities::can_manage(),
                    isset($payload['diario']) ? (bool) $payload['diario'] : null)]);
        case 'analise_resultado':
            gestaoacademica_api_responder(['ok' => true] + caixas::analise_resultado(
                (int) ($payload['enqueteid'] ?? 0),
                (int) $USER->id,
                capabilities::can_manage()
            ));
        case 'arquivo_resultado':
            gestaoacademica_api_responder(['ok' => true] + caixas::arquivo_resultado(
                (int) ($payload['enqueteid'] ?? 0),
                (int) $USER->id,
                capabilities::can_manage()
            ));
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
            // Acesso: sem manage só a enquete nova; modalidade e edição são da gestão.
            if (!capabilities::can_manage()
                    && ((int) ($payload['id'] ?? 0) > 0 || (string) ($payload['entidade'] ?? '') !== 'enquete')) {
                gestaoacademica_api_responder(['ok' => false, 'error' => 'Sem permissão para esta operação.'], 403);
            }
            $tabela = (string) ($payload['entidade'] ?? '');
            // Editar e criar compartilham a ação; o histórico precisa distinguir os dois.
            $editando = (int) ($payload['id'] ?? 0) > 0;
            if ($tabela === 'modalidade') {
                $id = enquetes::salvar_modalidade($payload, (int) $USER->id);
                $descricaoAuditoria = $editando ? 'Modalidade de enquete editado: ' : 'Modalidade de enquete salva: ';
            } else {
                $id = enquetes::salvar_enquete($payload, (int) $USER->id);
                // A edição mexe na lista de destinatários: a trilha registra quantos
                // entraram e quantos saíram, não só o Título (§10).
                $ajusteDestinatarios = enquetes::ultimo_ajuste();
                $descricaoAuditoria = $editando
                    ? 'Enquete editada: ' . (string) ($payload['title'] ?? '')
                        . ' — destinatários acrescentados: ' . (int) $ajusteDestinatarios['adicionados']
                        . ', retirados: ' . (int) $ajusteDestinatarios['retirados']
                    : 'Enquete encaminhada: ';
            }
            gestaoacademica_api_auditar('enquete_salvar',
                auditoria::entidade('enquete', $tabela), $id,
                $descricaoAuditoria . (string) ($payload['title'] ?? ''), $payload);
            gestaoacademica_api_responder(['ok' => true, 'id' => $id]);
        case 'salvar':
            $id = gestor::salvar($tipo, $payload, (int) $USER->id);
            gestaoacademica_api_auditar('salvar', $tipo, $id, ucfirst($tipo) . ' salvo: ' . (string) ($payload['title'] ?? ''), $payload);
            gestaoacademica_api_responder(['ok' => true, 'id' => $id]);
    }
} catch (\dml_missing_record_exception $e) {
    // Id que já não existe (registro excluído por outra pessoa, aba aberta há
    // muito tempo): a mensagem do dml é de depuração — em inglês e com nome de
    // tabela — e não vai para a tela (§14). O cliente recebe o erro de domínio.
    debugging($e->getMessage(), DEBUG_DEVELOPER);
    gestaoacademica_api_responder([
        'ok' => false,
        'error' => get_string('erro_referencia_invalida', 'local_gestaoacademica'),
    ], 400);
} catch (\dml_exception $e) {
    // Falha de escrita/leitura no banco que nenhum serviço traduziu: o texto do
    // SQL também não é mensagem para o usuário.
    debugging($e->getMessage(), DEBUG_DEVELOPER);
    gestaoacademica_api_responder(['ok' => false, 'error' => 'Erro interno. Tente novamente.'], 500);
} catch (\moodle_exception $e) {
    // Exceção de domínio: a mensagem é neutra e já vem traduzida. A recusa de
    // permissão sobre o registro e a versão desatualizada têm status próprios
    // (AGENTS.md §14).
    $statusExcecao = 400;
    if (in_array($e->errorcode, ['erro_programacao_sem_permissao', 'erro_questao_sem_permissao',
            'erro_questao_fora_do_relatorio'], true)) {
        $statusExcecao = 403;
    } else if ($e->errorcode === 'erro_programacao_desatualizada') {
        $statusExcecao = 409;
    }
    gestaoacademica_api_responder(['ok' => false, 'error' => $e->getMessage()], $statusExcecao);
} catch (\Throwable $e) {
    // Erro inesperado: registra no log e devolve mensagem genérica (AGENTS.md §14).
    debugging($e->getMessage(), DEBUG_DEVELOPER);
    gestaoacademica_api_responder(['ok' => false, 'error' => 'Erro interno. Tente novamente.'], 500);
}
