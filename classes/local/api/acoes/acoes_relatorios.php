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
use local_gestaoacademica\local\servicos\perfil_cognitivo;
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
 * Ações de API do domínio relatorios.
 *
 * A classe recebe o envelope já validado pelo roteador e só executa a ação.
 * Cada case encerra a resposta por `resposta::enviar()`; o `return true` final
 * documenta que a ação foi tratada.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class acoes_relatorios {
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
            case 'dashboard_resumo':
                // KPIs, séries e alertas das áreas: uma resposta só para a página abrir de uma vez.
                resposta::enviar(['ok' => true] + dashboard::resumo((int) ($payload['dias'] ?? dashboard::DIAS_PADRAO)));
                return true;

            case 'alertas_frequencia_listar':
                // Alertas de frequência por discente e unidade didática, com os dados
                // pessoais (nome, curso, turma, subturma): ação própria, separada do
                // resumo do Dashboard, que só leva a contagem. Mesma chave da contagem
                // (`rel_lista_presenca`) ou gestão. Leitura, sem auditoria (§10).
                if (!autorizacoes::pode('rel_lista_presenca', (int) $USER->id) && !capabilities::can_manage()) {
                    resposta::enviar(['ok' => true, 'alertas' => []]);
                }
                resposta::enviar(['ok' => true, 'alertas' => dashboard::alertas_frequencia(true)]);
                return true;

            case 'relatorio_listar':
                // Relatório: somente leitura, não entra na trilha de auditoria (§10).
                // Cada bloco exige a chave da **sua** modalidade na matriz (GA-06);
                // o serviço monta o JSON filtrado, uma consulta por bloco liberado.
                resposta::enviar(['ok' => true] + relatorios::resumo_por_permissao(
                    (int) $USER->id
                ));
                return true;

            case 'relatorio_registro':
                // Relatório de lista de presença, aviso, informe e diário: o detalhe
                // exige a chave da modalidade do **registro**, não de qualquer
                // relatório (GA-06).
                $idregistrorelatorio = (int) ($payload['enqueteid'] ?? 0);
                $modalidaderegistro = (string) $DB->get_field(
                    'local_gestaoacademica_enquete',
                    'modalidade',
                    ['id' => $idregistrorelatorio]
                );
                if (
                    !autorizacoes::pode(autorizacoes::chave_modalidade($modalidaderegistro), (int) $USER->id)
                    && !capabilities::can_manage()
                ) {
                    resposta::enviar(['ok' => false, 'error' => get_string('api_erro_sem_permissao', 'local_gestaoacademica')], 403);
                }
                resposta::enviar(['ok' => true, 'registro' => relatorios::detalhar_registro(
                    $idregistrorelatorio
                )]);
                return true;

            case 'relatorio_lista_discentes':
            case 'relatorio_lista_discente':
            case 'relatorio_lista_unidade':
            case 'relatorio_lista_docentes':
            case 'relatorio_lista_docente':
                // Relatório por discente das listas de presença: a chave é a do
                // relatório de listas (GA-06). Leitura, sem auditoria (§10).
                if (!autorizacoes::pode('rel_lista_presenca', (int) $USER->id) && !capabilities::can_manage()) {
                    resposta::enviar(['ok' => false, 'error' => get_string('api_erro_sem_permissao', 'local_gestaoacademica')], 403);
                }
                $cursodiscente = (int) ($payload['cursoid'] ?? 0);
                if ($action === 'relatorio_lista_docentes') {
                    resposta::enviar(['ok' => true, 'docentes' => relatorios::docentes_designados_do_curso(
                        $cursodiscente
                    )]);
                }
                if ($action === 'relatorio_lista_docente') {
                    resposta::enviar(['ok' => true, 'relatorio' => relatorios::listas_do_docente(
                        $cursodiscente,
                        (int) ($payload['docenteid'] ?? 0)
                    )]);
                }
                if ($action === 'relatorio_lista_unidade') {
                    resposta::enviar(['ok' => true, 'relatorio' => relatorios::listas_da_unidade(
                        $cursodiscente,
                        (int) ($payload['unidadeid'] ?? 0)
                    )]);
                }
                if ($action === 'relatorio_lista_discentes') {
                    resposta::enviar(['ok' => true] + relatorios::discentes_e_subturmas_do_curso($cursodiscente));
                }
                resposta::enviar(['ok' => true, 'relatorio' => relatorios::presencas_do_discente(
                    $cursodiscente,
                    (int) ($payload['userid'] ?? 0)
                )]);
                return true;

            case 'lista_presenca_retificar':
                // Inverte (ou desfaz) a presença do discente na lista: `manage`, uma
                // linha de auditoria na entidade da lista (§10), sem dado pessoal.
                $listaretificada = (int) ($payload['enqueteid'] ?? 0);
                $discenteretificado = (int) ($payload['userid'] ?? 0);
                $retificar = !empty($payload['retificar']);
                $resultadoretificacao = listas_presenca::retificar_presenca(
                    $listaretificada,
                    $discenteretificado,
                    $retificar,
                    (int) $USER->id,
                    (string) ($payload['justificativa'] ?? ''),
                    (int) ($payload['motivolegendaid'] ?? 0)
                );
                resposta::auditar(
                    'lista_presenca_retificar',
                    'lista_presenca',
                    $listaretificada,
                    $retificar
                        ? 'Presença retificada para ' . ($resultadoretificacao['presenca'] === 'P' ? 'presente' : 'ausente') . '.'
                        : 'Retificação de presença desfeita.',
                    [
                        'userid' => $discenteretificado,
                        'retificada' => $retificar ? 1 : 0,
                        'presenca' => $resultadoretificacao['presenca'],
                        'motivolegendaid' => $resultadoretificacao['motivolegendaid'],
                        // Só a indicação: o texto da justificativa fica na observação.
                        'justificada' => trim((string) ($payload['justificativa'] ?? '')) !== '' ? 1 : 0,
                    ]
                );
                resposta::enviar(['ok' => true, 'retificacao' => $resultadoretificacao]);
                return true;

            case 'relatorio_programacao':
                // Programação: a chave é a do relatório de programação (GA-06).
                if (!autorizacoes::pode('rel_programacao', (int) $USER->id) && !capabilities::can_manage()) {
                    resposta::enviar(['ok' => false, 'error' => get_string('api_erro_sem_permissao', 'local_gestaoacademica')], 403);
                }
                resposta::enviar(['ok' => true, 'programacao' => relatorios::detalhar_programacao(
                    (int) ($payload['programacaoid'] ?? 0)
                )]);
                return true;

            case 'relatorio_curso':
                // Curso acadêmico: a chave é a do relatório de cursos (GA-06).
                if (!autorizacoes::pode('rel_curso', (int) $USER->id) && !capabilities::can_manage()) {
                    resposta::enviar(['ok' => false, 'error' => get_string('api_erro_sem_permissao', 'local_gestaoacademica')], 403);
                }
                resposta::enviar(['ok' => true, 'curso' => relatorios::detalhar_curso(
                    (int) ($payload['cursoid'] ?? 0)
                )]);
                return true;

            case 'explorador_iniciar':
                // Explorador de formação: os pontos de partida do grafo.
                resposta::enviar(['ok' => true] + explorador::iniciar());
                return true;

            case 'explorador_expandir':
                // Vizinhos do nó escolhido, na direção da formação.
                resposta::enviar(['ok' => true] + explorador::expandir(
                    (string) ($payload['tipo'] ?? ''),
                    (int) ($payload['id'] ?? 0)
                ));
                return true;

            case 'explorador_buscar':
                // Busca por nome nos cadastros que iniciam o grafo.
                resposta::enviar(['ok' => true] + explorador::buscar(
                    (string) ($payload['termo'] ?? '')
                ));
                return true;

            case 'explorador_tudo':
                // Explorador de formação: o grafo inteiro já expandido.
                resposta::enviar(['ok' => true] + explorador::expandir_tudo());
                return true;

            case 'neuro_usuarios':
                // Seletor do perfil cognitivo: somente leitura, no escopo de quem
                // consulta (GA-05).
                resposta::enviar(['ok' => true, 'usuarios' => neuro::usuarios(
                    tentativas::LIMITE_USUARIOS,
                    (int) $USER->id
                )]);
                return true;

            case 'neuro_relatorio':
                // Perfil cognitivo: a leitura estado × traço de cada função
                // (prolongada, momentânea, inconclusiva ou sem dificuldade), somente
                // leitura. Os filtros de curso e questionário recortam as tentativas.
                // O estudante está no escopo de quem consulta (GA-05).
                if (!historico_discente::pode_ver((int) ($payload['userid'] ?? 0), (int) $USER->id)) {
                    resposta::enviar(['ok' => false, 'error' => get_string('api_erro_sem_permissao', 'local_gestaoacademica')], 403);
                }
                resposta::enviar(['ok' => true, 'relatorio' => perfil_cognitivo::relatorio(
                    (int) ($payload['userid'] ?? 0),
                    (int) ($payload['cursoid'] ?? 0),
                    (int) ($payload['quizid'] ?? 0)
                )]);
                return true;

            case 'neuro_evidencias':
                // Drill-down item a item de uma função cognitiva (somente leitura).
                if (!historico_discente::pode_ver((int) ($payload['userid'] ?? 0), (int) $USER->id)) {
                    resposta::enviar(['ok' => false, 'error' => get_string('api_erro_sem_permissao', 'local_gestaoacademica')], 403);
                }
                resposta::enviar(['ok' => true, 'evidencias' => perfil_cognitivo::evidencias(
                    (int) ($payload['userid'] ?? 0),
                    (int) ($payload['funcaoid'] ?? 0)
                )]);
                return true;

            case 'neuro_item':
                // Enunciado e alternativas do item, sob demanda no drill-down (leitura).
                // A questão é conferida contra as tentativas do estudante do relatório:
                // o id solto não abre item de outro curso (§14).
                $questioniditem = (int) ($payload['questionid'] ?? 0);
                if ($questioniditem <= 0) {
                    throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
                }
                if (!historico_discente::pode_ver((int) ($payload['userid'] ?? 0), (int) $USER->id)) {
                    resposta::enviar(['ok' => false, 'error' => get_string('api_erro_sem_permissao', 'local_gestaoacademica')], 403);
                }
                resposta::enviar(['ok' => true, 'questao' => neuro::item(
                    (int) ($payload['userid'] ?? 0),
                    $questioniditem,
                    (int) $USER->id
                )]);
                return true;

            case 'neuro_parecer_salvar':
                $estudanteneuro = (int) ($payload['userid'] ?? 0);
                $idparecerneuro = neuro::salvar_parecer($payload, (int) $USER->id);
                resposta::auditar(
                    'neuro_parecer_salvar',
                    neuro::ENTIDADE,
                    $idparecerneuro,
                    'Parecer do perfil cognitivo registrado.',
                    [
                    'userid' => $estudanteneuro,
                    ]
                );
                resposta::enviar(['ok' => true, 'id' => $idparecerneuro]);
                return true;

            case 'cognitivo_parecer_evidencias':
                // Snapshot das evidências (nível 0/1) que sustenta o parecer do professor.
                resposta::enviar(['ok' => true, 'evidencias' =>
                \local_gestaoacademica\local\servicos\cognitivo_parecer::evidencias(
                    (int) ($payload['userid'] ?? 0),
                    (int) ($payload['funcaoid'] ?? 0)
                )]);
                return true;

            case 'cognitivo_parecer_listar':
                resposta::enviar(['ok' => true, 'pareceres' =>
                \local_gestaoacademica\local\servicos\cognitivo_parecer::listar(
                    (int) ($payload['userid'] ?? 0),
                    !empty($payload['incluirarquivados'])
                )]);
                return true;

            case 'cognitivo_parecer_salvar':
                $parecercognitivo = (int) ($payload['userid'] ?? 0);
                $idcognitivo = \local_gestaoacademica\local\servicos\cognitivo_parecer::salvar(
                    $payload,
                    (int) $USER->id
                );
                resposta::auditar(
                    'cognitivo_parecer_salvar',
                    \local_gestaoacademica\local\servicos\cognitivo_parecer::ENTIDADE,
                    $idcognitivo,
                    'Parecer cognitivo gravado pelo professor.',
                    [
                    'userid' => $parecercognitivo,
                    'funcaoid' => (int) ($payload['funcaoid'] ?? 0),
                    'status' => (string) ($payload['status'] ?? 'publicado'),
                    ]
                );
                resposta::enviar(['ok' => true, 'id' => $idcognitivo, 'pareceres' =>
                    \local_gestaoacademica\local\servicos\cognitivo_parecer::listar($parecercognitivo)]);
                return true;

            case 'cognitivo_parecer_status':
                $idstatus = (int) ($payload['id'] ?? 0);
                $acaostatus = (string) ($payload['acao'] ?? 'publicar');
                if ($idstatus <= 0 || !in_array($acaostatus, ['publicar', 'arquivar'], true)) {
                    throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
                }
                $parecerstatus = $DB->get_record(
                    'local_gestaoacademica_cognitivo_parecer',
                    ['id' => $idstatus],
                    '*',
                    MUST_EXIST
                );
                if ($acaostatus === 'publicar') {
                    \local_gestaoacademica\local\servicos\cognitivo_parecer::publicar($idstatus, (int) $USER->id);
                } else {
                    \local_gestaoacademica\local\servicos\cognitivo_parecer::arquivar($idstatus, (int) $USER->id);
                }
                resposta::auditar(
                    'cognitivo_parecer_' . $acaostatus,
                    \local_gestaoacademica\local\servicos\cognitivo_parecer::ENTIDADE,
                    $idstatus,
                    $acaostatus === 'publicar' ? 'Parecer cognitivo publicado.' : 'Parecer cognitivo arquivado.',
                    [
                    'userid' => (int) $parecerstatus->userid,
                    'funcaoid' => (int) $parecerstatus->funcaoid,
                    ]
                );
                resposta::enviar(['ok' => true, 'pareceres' =>
                    \local_gestaoacademica\local\servicos\cognitivo_parecer::listar((int) $parecerstatus->userid)]);
                return true;

            case 'cognitivo_parecer_excluir':
                $idexcluir = (int) ($payload['id'] ?? 0);
                if ($idexcluir <= 0) {
                    throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
                }
                $parecerexcluir = $DB->get_record(
                    'local_gestaoacademica_cognitivo_parecer',
                    ['id' => $idexcluir],
                    '*',
                    MUST_EXIST
                );
                \local_gestaoacademica\local\servicos\cognitivo_parecer::excluir($idexcluir);
                resposta::auditar(
                    'cognitivo_parecer_excluir',
                    \local_gestaoacademica\local\servicos\cognitivo_parecer::ENTIDADE,
                    $idexcluir,
                    'Parecer cognitivo excluído.',
                    [
                    'userid' => (int) $parecerexcluir->userid,
                    'funcaoid' => (int) $parecerexcluir->funcaoid,
                    ]
                );
                resposta::enviar(['ok' => true, 'pareceres' =>
                    \local_gestaoacademica\local\servicos\cognitivo_parecer::listar((int) $parecerexcluir->userid)]);
                return true;

            case 'questionarios_relatorio':
                // Cursos, questionários e tentativas do estudante (somente leitura),
                // dentro do escopo de quem consulta (GA-05).
                if (!historico_discente::pode_ver((int) ($payload['userid'] ?? 0), (int) $USER->id)) {
                    resposta::enviar(['ok' => false, 'error' => get_string('api_erro_sem_permissao', 'local_gestaoacademica')], 403);
                }
                resposta::enviar(['ok' => true, 'relatorio' => questionarios::resultados(
                    (int) ($payload['userid'] ?? 0)
                )]);
                return true;

            case 'tri_questionarios':
                // Seletor da tela: questionários com tentativa finalizada.
                resposta::enviar(['ok' => true, 'questionarios' => tri::questionarios()]);
                return true;

            case 'tri_matriz':
                // Prévia do conjunto antes de calibrar: quantas pessoas, itens e
                // respostas a matriz tem. O corpo (matriz) não vai para a tela.
                $matriztri = tri::matriz(
                    array_map('intval', (array) ($payload['quizids'] ?? [])),
                    array_map('intval', (array) ($payload['courseids'] ?? [])),
                    array_map('intval', (array) ($payload['questionids'] ?? []))
                );
                resposta::enviar(['ok' => true, 'matriz' => [
                    'n_pessoas' => $matriztri['n_pessoas'],
                    'n_itens' => $matriztri['n_itens'],
                    'n_respostas' => $matriztri['n_respostas'],
                    'itens' => $matriztri['itens'],
                    'pessoas' => $matriztri['pessoas'],
                ]]);
                return true;

            case 'tri_parametros':
                // Parâmetros e habilidades já gravados, pelo questionário escolhido.
                $quiztri = (int) ($payload['quizid'] ?? 0);
                resposta::enviar(['ok' => true,
                'itens' => array_values(tri::parametros($quiztri)),
                'pessoas' => tri::thetas($quiztri)]);
                return true;

            case 'tri_medidas':
                // Medidas por tentativa já gravadas (θ de cada ocasião), na ordem
                // cronológica. Leitura do painel cognitivo: não estima nem grava.
                resposta::enviar(['ok' => true, 'medidas' => tri::medidas(
                    (int) ($payload['userid'] ?? 0),
                    (int) ($payload['quizid'] ?? 0)
                )]);
                return true;

            case 'tri_calibrar':
                // Calibra os itens e estima θ das tentativas mais recentes do
                // questionário escolhido (0 = conjunto global), grava e audita uma
                // única linha com o resumo (AGENTS.md §10).
                $quiztri = (int) ($payload['quizid'] ?? 0);
                $dadostri = tri::matriz($quiztri > 0 ? [$quiztri] : [], [], [], 0);
                $resultadotri = tri::calibrar($dadostri);
                $gravadotri = tri::salvar($resultadotri, $quiztri, (int) $USER->id);
                // Medida repetida: cada tentativa concluída do âmbito ganha o seu θ
                // com o b recém-calibrado (AGENTS.md §16). É a série que o painel
                // cognitivo lê; sem item calibrado a tentativa fica fora.
                $medidastri = tri::persistir_medidas($quiztri, 0, (int) $USER->id);
                resposta::auditar(
                    'tri_calibrar',
                    tri::ENTIDADE,
                    $quiztri,
                    'Calibração de TRI do ' . ($quiztri > 0 ? 'questionário #' . $quiztri : 'conjunto global') . '.',
                    [
                    'quizid' => $quiztri,
                    'modelo' => tri::MODELO,
                    'itens' => $gravadotri['itens'],
                    'pessoas' => $gravadotri['pessoas'],
                    'medidas' => $medidastri['medidas'],
                    'tentativas' => $medidastri['tentativas'],
                    'iteracoes' => $resultadotri['iteracoes'],
                    'convergiu' => $resultadotri['convergiu'],
                    ]
                );
                resposta::enviar(['ok' => true, 'gravado' => $gravadotri,
                    'medidas' => $medidastri] + $resultadotri);
                return true;

            case 'diagnostico_usuarios':
                // Seletor do diagnóstico discente: os mesmos estudantes das subturmas,
                // no escopo de quem consulta (GA-05).
                resposta::enviar(['ok' => true, 'usuarios' => diagnostico::usuarios(
                    diagnostico::LIMITE_USUARIOS,
                    (int) $USER->id
                )]);
                return true;

            case 'diagnostico_relatorio':
                // Presença, metodologias, fatos e acerto por função/conteúdo do estudante.
                // O estudante está no escopo de quem consulta (GA-05).
                if (!historico_discente::pode_ver((int) ($payload['userid'] ?? 0), (int) $USER->id)) {
                    resposta::enviar(['ok' => false, 'error' => get_string('api_erro_sem_permissao', 'local_gestaoacademica')], 403);
                }
                resposta::enviar(['ok' => true, 'relatorio' => diagnostico::relatorio(
                    (int) ($payload['userid'] ?? 0),
                    (int) ($payload['cursoid'] ?? 0),
                    (int) ($payload['projetoid'] ?? 0),
                    (int) ($payload['unidadeid'] ?? 0)
                )]);
                return true;

            case 'cognitivo_usuarios':
                // Seletor do painel cognitivo: os mesmos estudantes das subturmas, no
                // escopo de quem consulta (GA-05).
                resposta::enviar(['ok' => true, 'usuarios' => cognitivo::usuarios(
                    tentativas::LIMITE_USUARIOS,
                    (int) $USER->id
                )]);
                return true;

            case 'cognitivo_painel':
                // Duas camadas (desenvolvimento e mobilização) em um payload de leitura,
                // dentro do escopo de quem consulta (GA-05).
                if (!historico_discente::pode_ver((int) ($payload['userid'] ?? 0), (int) $USER->id)) {
                    resposta::enviar(['ok' => false, 'error' => get_string('api_erro_sem_permissao', 'local_gestaoacademica')], 403);
                }
                resposta::enviar(['ok' => true, 'painel' => cognitivo::painel(
                    (int) ($payload['userid'] ?? 0)
                )]);
                return true;

            case 'historico_usuarios':
                // Seletor do relatório discente: a lista é o **escopo** de
                // quem consulta (GA-05) — gestão vê todos, o docente vê os alunos das
                // suas unidades e o comum vê só o próprio.
                resposta::enviar(['ok' => true,
                'usuarios' => historico_discente::usuarios(
                    historico_discente::LIMITE_USUARIOS,
                    (int) $USER->id
                )]);
                return true;

            case 'historico_relatorio':
                // Situação Moodle, cursos acadêmicos, unidades, conteúdos e notas do estudante.
                $estudantehistoricoalvo = (int) ($payload['userid'] ?? 0);
                // Autorização por aluno (GA-05): a designação em qualquer contexto não
                // abre o histórico de terceiros — só a gestão, o próprio estudante e o
                // docente das unidades didáticas em que ele estuda.
                if (!historico_discente::pode_ver($estudantehistoricoalvo, (int) $USER->id)) {
                    resposta::enviar([
                    'ok' => false,
                    'error' => get_string('api_erro_historico_discente_escopo', 'local_gestaoacademica'),
                    ], 403);
                }
                resposta::enviar(['ok' => true, 'relatorio' => historico_discente::relatorio(
                    $estudantehistoricoalvo
                )]);
                return true;

            case 'plano_aprendizagem_listar':
                // O payload não escolhe o discente: o plano é sempre o do usuário
                // da sessão, então não há guarda por aluno a fazer.
                resposta::enviar(['ok' => true,
                    'planos' => \local_gestaoacademica\local\servicos\planos_aprendizagem::planos((int) $USER->id),
                    'assinatura' => \local_gestaoacademica\local\servicos\planos_aprendizagem::assinatura((int) $USER->id)]);
                return true;

            case 'plano_aprendizagem_assinatura':
                // Consulta leve da tela do plano: muda quando o Relatório discente
                // grava uma situação do usuário da sessão.
                resposta::enviar(['ok' => true,
                    'assinatura' => \local_gestaoacademica\local\servicos\planos_aprendizagem::assinatura((int) $USER->id)]);
                return true;

            case 'plano_aprendizagem_cursos':
                // Cursos acadêmicos que o usuário abre no plano (gestão, docente das
                // unidades da designação e o discente do próprio curso).
                resposta::enviar(['ok' => true,
                    'cursos' => \local_gestaoacademica\local\servicos\planos_aprendizagem::cursos((int) $USER->id)]);
                return true;

            case 'plano_aprendizagem_unidades':
                resposta::enviar(['ok' => true,
                    'unidades' => \local_gestaoacademica\local\servicos\planos_aprendizagem::unidades(
                        (int) ($payload['cursoid'] ?? 0), (int) $USER->id)]);
                return true;

            case 'plano_aprendizagem_plano':
                // A guarda é do serviço: quem não edita a unidade só lê o próprio plano.
                resposta::enviar(['ok' => true,
                    'plano' => \local_gestaoacademica\local\servicos\planos_aprendizagem::plano(
                        (int) ($payload['cursoid'] ?? 0),
                        (int) ($payload['unidadeid'] ?? 0),
                        (int) ($payload['discenteid'] ?? 0),
                        (int) $USER->id
                    )]);
                return true;

            case 'plano_aprendizagem_topico_salvar':
                $cursoplano = (int) ($payload['cursoid'] ?? 0);
                $unidadeplano = (int) ($payload['unidadeid'] ?? 0);
                $secaoplano = (int) ($payload['sectionid'] ?? 0);
                $totalplano = \local_gestaoacademica\local\servicos\planos_aprendizagem::salvar_topico(
                    $cursoplano, $unidadeplano, $secaoplano, (array) ($payload['eventos'] ?? []), (int) $USER->id);
                resposta::auditar(
                    'plano_aprendizagem_topico_salvar',
                    \local_gestaoacademica\local\servicos\planos_aprendizagem::ENTIDADE,
                    $secaoplano,
                    'Plano de aprendizagem: tópico #' . $secaoplano . ' da unidade #' . $unidadeplano
                        . ' do curso #' . $cursoplano . ' com ' . $totalplano . ' evento(s).',
                    ['cursoid' => $cursoplano, 'unidadeid' => $unidadeplano, 'sectionid' => $secaoplano,
                        'eventos' => $totalplano]
                );
                resposta::enviar(['ok' => true, 'eventos' => $totalplano]);
                return true;

            case 'plano_aprendizagem_situacao_salvar':
                // Execução do plano: a situação do discente na unidade, ementa ou
                // conteúdo, a mesma do Relatório discente (uma linha de auditoria).
                $discenteplano = (int) ($payload['discenteid'] ?? 0);
                $tipoplano = (string) ($payload['tiporef'] ?? '');
                $refplano = (int) ($payload['refid'] ?? 0);
                $statusplano = (string) ($payload['status'] ?? '');
                $idplano = \local_gestaoacademica\local\servicos\planos_aprendizagem::salvar_situacao(
                    (int) ($payload['cursoid'] ?? 0), (int) ($payload['unidadeid'] ?? 0), $discenteplano,
                    $tipoplano, $refplano, $statusplano, (int) $USER->id);
                resposta::auditar(
                    'plano_aprendizagem_situacao_salvar',
                    historico_discente::ENTIDADE,
                    $discenteplano,
                    'Situação acadêmica alterada pelo Plano de aprendizagem: ' . $tipoplano . ' #' . $refplano . '.',
                    ['userid' => $discenteplano, 'tiporef' => $tipoplano, 'refid' => $refplano, 'status' => $statusplano]
                );
                resposta::enviar(['ok' => true, 'id' => $idplano]);
                return true;

            case 'plano_aprendizagem_situacoes':
                // Execução em lote: a situação dos discentes escolhidos na unidade,
                // nas ementas e nos conteúdos dela (leitura; a guarda é do serviço).
                resposta::enviar(['ok' => true,
                    'situacoes' => \local_gestaoacademica\local\servicos\planos_aprendizagem::situacoes(
                        (int) ($payload['cursoid'] ?? 0),
                        (int) ($payload['unidadeid'] ?? 0),
                        (array) ($payload['discentes'] ?? []),
                        (int) $USER->id
                    )]);
                return true;

            case 'plano_aprendizagem_situacoes_salvar':
                // Execução em lote: várias referências para vários discentes numa
                // transação; a trilha leva a lista de alterações numa linha só,
                // porque a ação do usuário é uma (AGENTS.md §10).
                $cursolote = (int) ($payload['cursoid'] ?? 0);
                $unidadelote = (int) ($payload['unidadeid'] ?? 0);
                $lotesituacoes = (array) ($payload['situacoes'] ?? []);
                $totallote = \local_gestaoacademica\local\servicos\planos_aprendizagem::salvar_situacoes(
                    $cursolote, $unidadelote, $lotesituacoes, (int) $USER->id);
                resposta::auditar(
                    'plano_aprendizagem_situacoes_salvar',
                    historico_discente::ENTIDADE,
                    $unidadelote,
                    'Situações acadêmicas alteradas pelo Plano de aprendizagem: ' . $totallote
                        . ' alteração(ões) em '
                        . count(array_unique(array_map(static fn($linha): int => (int) ($linha['discenteid'] ?? 0),
                            $lotesituacoes))) . ' discente(s).',
                    ['cursoid' => $cursolote, 'unidadeid' => $unidadelote, 'total' => $totallote,
                        'alteracoes' => array_map(static fn($linha): array => [
                            'userid' => (int) ($linha['discenteid'] ?? 0),
                            'tiporef' => (string) ($linha['tiporef'] ?? ''),
                            'refid' => (int) ($linha['refid'] ?? 0),
                            'status' => (string) ($linha['status'] ?? ''),
                        ], $lotesituacoes)]
                );
                resposta::enviar(['ok' => true, 'total' => $totallote]);
                return true;

            case 'plano_aprendizagem_avaliacoes_salvar':
                // Avaliações compartilhadas com o currículo: a porta do currículo
                // valida, reconcilia e grava a própria linha de auditoria.
                resposta::enviar(['ok' => true,
                    'total' => \local_gestaoacademica\local\servicos\planos_aprendizagem::salvar_avaliacoes(
                        (int) ($payload['cursoid'] ?? 0),
                        (int) ($payload['unidadeid'] ?? 0),
                        (int) ($payload['vinculoid'] ?? 0),
                        (array) ($payload['avaliacoes'] ?? []),
                        (int) $USER->id
                    )]);
                return true;

            case 'historico_informes':
                // Acompanhamento do discente: informes em que ele é criador,
                // acompanhante, responsável por etapa ou participante da troca de
                // informações. A guarda por aluno é a mesma do histórico (GA-05).
                $estudanteinformesalvo = (int) ($payload['userid'] ?? 0);
                if (!historico_discente::pode_ver($estudanteinformesalvo, (int) $USER->id)) {
                    resposta::enviar([
                    'ok' => false,
                    'error' => get_string('api_erro_historico_discente_escopo', 'local_gestaoacademica'),
                    ], 403);
                }
                resposta::enviar(['ok' => true, 'informes' => historico_discente::informes(
                    $estudanteinformesalvo
                )]);
                return true;

            case 'historico_status_salvar':
                // Situação acadêmica (manage): uma linha de auditoria por alteração, sem
                // linha do tempo própria (§10).
                $estudantehistorico = (int) ($payload['userid'] ?? 0);
                $tipohistorico = (string) ($payload['tiporef'] ?? '');
                $refhistorico = (int) ($payload['refid'] ?? 0);
                $statushistorico = (string) ($payload['status'] ?? '');
                $idhistorico = historico_discente::salvar_status(
                    $estudantehistorico,
                    $tipohistorico,
                    $refhistorico,
                    $statushistorico,
                    (string) ($payload['observacao'] ?? ''),
                    (int) $USER->id
                );
                resposta::auditar(
                    'historico_status_salvar',
                    historico_discente::ENTIDADE,
                    $estudantehistorico,
                    'Situação acadêmica alterada: ' . $tipohistorico . ' #' . $refhistorico . '.',
                    [
                    'userid' => $estudantehistorico,
                    'tiporef' => $tipohistorico,
                    'refid' => $refhistorico,
                    'status' => $statushistorico,
                    ]
                );
                resposta::enviar(['ok' => true, 'id' => $idhistorico]);
                return true;

            case 'historico_status_lote':
                // Troca em lote (§16): os selecionados de uma ementa mudam de uma vez,
                // com **uma** linha de auditoria (a contagem), como a importação de CSV.
                $estudantelote = (int) ($payload['userid'] ?? 0);
                $tipolote = (string) ($payload['tiporef'] ?? '');
                $statuslote = (string) ($payload['status'] ?? '');
                $idslote = array_values(array_filter(
                    array_map('intval', (array) ($payload['ids'] ?? [])),
                    static fn(int $id): bool => $id > 0
                ));
                $totallote = historico_discente::salvar_status_lote(
                    $estudantelote,
                    $tipolote,
                    $idslote,
                    $statuslote,
                    (string) ($payload['observacao'] ?? ''),
                    (int) $USER->id
                );
                resposta::auditar(
                    'historico_status_lote',
                    historico_discente::ENTIDADE,
                    $estudantelote,
                    'Situação acadêmica alterada em lote: ' . $totallote . ' ' . $tipolote . '(s).',
                    [
                    'userid' => $estudantelote,
                    'tiporef' => $tipolote,
                    'status' => $statuslote,
                    'total' => $totallote,
                    ]
                );
                resposta::enviar(['ok' => true, 'total' => $totallote]);
                return true;

            case 'historico_docente_usuarios':
                // Seletor do relatório docente: a lista é o escopo de quem
                // consulta (GA-05) — gestão vê todos, o docente vê a si e a quem
                // compartilha unidade didática em vigor.
                resposta::enviar(['ok' => true,
                'usuarios' => historico_docente::usuarios(
                    historico_docente::LIMITE_USUARIOS,
                    (int) $USER->id
                )]);
                return true;

            case 'historico_docente_relatorio':
                // Unidades, eventos e participação nos fluxos do docente escolhido.
                // O id do cliente não autoriza docente sem vínculo acadêmico (GA-05).
                if (!historico_docente::pode_ver((int) ($payload['userid'] ?? 0), (int) $USER->id)) {
                    resposta::enviar([
                    'ok' => false,
                    'error' => get_string('api_erro_historico_docente_escopo', 'local_gestaoacademica'),
                    ], 403);
                }
                resposta::enviar(['ok' => true, 'relatorio' => historico_docente::relatorio(
                    (int) ($payload['userid'] ?? 0)
                )]);
                return true;

            case 'historico_docente_informes':
                // Acompanhamento do docente: os mesmos informes ligados à pessoa
                // (criador, acompanhante, etapa ou troca de informações), com a
                // guarda por docente do histórico (GA-05).
                if (!historico_docente::pode_ver((int) ($payload['userid'] ?? 0), (int) $USER->id)) {
                    resposta::enviar([
                    'ok' => false,
                    'error' => get_string('api_erro_historico_docente_escopo', 'local_gestaoacademica'),
                    ], 403);
                }
                resposta::enviar(['ok' => true, 'informes' => historico_docente::informes(
                    (int) ($payload['userid'] ?? 0)
                )]);
                return true;

            case 'historico_docente_indicacao':
                // Indicação do docente: certificações das designações e as
                // unidades didáticas que se relacionam com elas. A guarda é a
                // mesma leitura por docente do histórico (GA-05).
                if (!historico_docente::pode_ver((int) ($payload['userid'] ?? 0), (int) $USER->id)) {
                    resposta::enviar([
                    'ok' => false,
                    'error' => get_string('api_erro_historico_docente_escopo', 'local_gestaoacademica'),
                    ], 403);
                }
                resposta::enviar(['ok' => true, 'indicacao' => historico_docente::indicacao(
                    (int) ($payload['userid'] ?? 0)
                )]);
                return true;

            case 'parecer_salvar':
                $enqueteparecer = (int) ($payload['enqueteid'] ?? 0);
                caixas::salvar_parecer($enqueteparecer, (int) $USER->id, (string) ($payload['parecer'] ?? ''));
                resposta::auditar('parecer_salvar', 'enquete', $enqueteparecer, 'Parecer registrado.', [
                'enqueteid' => $enqueteparecer,
                ]);
                resposta::enviar(['ok' => true]);
                return true;

            case 'auditoria_listar':
                // Histórico do registro para o drawer de detalhe (somente leitura).
                resposta::enviar(['ok' => true, 'registros' => auditoria::listar(
                    (string) ($payload['entidade'] ?? ''),
                    (int) ($payload['itemid'] ?? 0)
                )]);
                return true;
        }

        return false;
    }
}
