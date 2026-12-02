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
use local_gestaoacademica\local\servicos\lista_modalidades;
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
use local_gestaoacademica\local\servicos\planos_aprendizagem;
use local_gestaoacademica\local\servicos\neuro;
use local_gestaoacademica\local\servicos\programacao;
use local_gestaoacademica\local\servicos\projetos;
use local_gestaoacademica\local\servicos\publicacoes;
use local_gestaoacademica\local\servicos\questionarios;
use local_gestaoacademica\local\servicos\relatorios;
use local_gestaoacademica\local\servicos\rotinas;
use local_gestaoacademica\local\servicos\tarefas;
use local_gestaoacademica\local\servicos\tri;
use local_gestaoacademica\local\servicos\autorizacoes;
use local_gestaoacademica\local\servicos\unidade_arquivo;
use local_gestaoacademica\local\servicos\unidades;
use local_gestaoacademica\local\servicos\usuarios;
use local_gestaoacademica\local\api\resposta;
use local_gestaoacademica\local\servicos\exclusao;

/**
 * Ações de API do domínio listas.
 *
 * A classe recebe o envelope já validado pelo roteador e só executa a ação.
 * Cada case encerra a resposta por `resposta::enviar()`; o `return true` final
 * documenta que a ação foi tratada.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class acoes_listas {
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
            case 'lista_presenca_listar':
                // Modalidades de fluxo, legendas de motivo de ausência e tempo limite
                // alimentam o formulário; as listas encaminhadas são Cadastrados e só
                // saem para a gestão (`manage`, §15).
                $dadoslistapresenca = listas_presenca::listar();
                // Modalidades de lista de presença que o perfil alcança: a lista escolhe
                // uma e herda dela a modalidade de fluxo e a check-list.
                $dadoslistapresenca['modalidades'] = lista_modalidades::listar_modalidades(true, (int) $USER->id);
                if (!capabilities::can_manage()) {
                    $dadoslistapresenca['listas'] = [];
                }
                resposta::enviar(['ok' => true] + $dadoslistapresenca);
                return true;

            case 'lista_presenca_detalhar':
                // A etapa Motivo de ausência não tem registro próprio para detalhar.
                resposta::enviar(['ok' => true,
                'registro' => listas_presenca::detalhar_lista((int) ($payload['id'] ?? 0))]);
                return true;

            case 'lista_presenca_proximo_codigo':
                // `codigo` (Lista_de_presença_) é interno; a tela mostra e edita o `titulo`,
                // que sai do projeto e do primeiro evento escolhidos (§16).
                resposta::enviar(['ok' => true,
                'codigo' => listas_presenca::proximo_codigo(),
                'titulo' => listas_presenca::proximo_titulo(
                    (int) ($payload['projetoid'] ?? 0),
                    is_array($payload['eventos'] ?? null) ? $payload['eventos'] : [],
                    (int) ($payload['unidadereprogramadaid'] ?? 0)
                )]);
                return true;

            case 'lista_presenca_salvar':
                // Acesso: sem manage só a lista nova; a edição é da gestão.
                if (
                    !capabilities::can_manage()
                    && ((int) ($payload['id'] ?? 0) > 0 || (string) ($payload['entidade'] ?? '') !== listas_presenca::LISTA)
                ) {
                    resposta::enviar(['ok' => false, 'error' => get_string('api_erro_sem_permissao', 'local_gestaoacademica')], 403);
                }
                $entidadelistasalva = (string) ($payload['entidade'] ?? '');
                if ($entidadelistasalva === listas_presenca::MOTIVO) {
                    // A etapa Motivo de ausência não grava: os motivos são as legendas
                    // marcadas como motivo de ausência (lidas do cadastro de legendas)
                    // e o tempo limite da lista é fixo em 20 minutos.
                    resposta::enviar(['ok' => true, 'id' => 0]);
                }
                $idlistasalva = listas_presenca::salvar_lista($payload, (int) $USER->id);
                // A lista carrega presenças individuais: a trilha guarda só o resumo.
                $dadosauditorialista = $entidadelistasalva === listas_presenca::LISTA
                ? [
                    // Edição pela gestão (snapshot regravado, fluxo preservado).
                    'edicao' => (int) ($payload['id'] ?? 0) > 0,
                    'tipoid' => (int) ($payload['tipoid'] ?? 0),
                    'projetoid' => (int) ($payload['projetoid'] ?? 0),
                    'eventos' => count(is_array($payload['eventos'] ?? null) ? $payload['eventos'] : []),
                    'alunos' => count(is_array($payload['alunos'] ?? null) ? $payload['alunos'] : []),
                    'acessoirregular' => (int) ($payload['acessoirregular'] ?? 0) ? 1 : 0,
                    'presencadeturma' => (int) ($payload['presencadeturma'] ?? 0) ? 1 : 0,
                    'reprogramacao' => (int) ($payload['reprogramacao'] ?? 0) ? 1 : 0,
                    'unidadereprogramadaid' => (int) ($payload['unidadereprogramadaid'] ?? 0),
                    // Fora do fluxo (§11): só o id do acompanhante.
                    'acompanhanteid' => tarefas::acompanhante_gravado($idlistasalva),
                ]
                : $payload;
                resposta::auditar(
                    'lista_presenca_salvar',
                    auditoria::entidade('lista_presenca', $entidadelistasalva),
                    $idlistasalva,
                    'Lista de presença: ' . $entidadelistasalva . ' salvo: ' . (string) ($payload['title'] ?? ''),
                    $dadosauditorialista
                );
                resposta::enviar(['ok' => true, 'id' => $idlistasalva]);
                return true;

            case 'lista_presenca_excluir':
                $entidadelistaexcluida = (string) ($payload['entidade'] ?? '');
                $idlistaexcluida = (int) ($payload['id'] ?? 0);
                listas_presenca::excluir_lista($idlistaexcluida);
                resposta::auditar(
                    'lista_presenca_excluir',
                    auditoria::entidade('lista_presenca', $entidadelistaexcluida),
                    $idlistaexcluida,
                    'Exclusão de ' . $entidadelistaexcluida . ' da lista de presença #' . $idlistaexcluida . '.'
                );
                resposta::enviar(['ok' => true]);
                return true;

            case 'lista_presenca_eventos':
                // Calendário da lista: eventos da programação nas unidades em que o
                // usuário tem designação em vigor. No diário de instrução (`diario`),
                // exige também o papel de docente no curso do Moodle da unidade.
                $iniciolista = (int) ($payload['inicio'] ?? 0);
                $fimlista = (int) ($payload['fim'] ?? 0);
                if ($iniciolista <= 0 || $fimlista <= $iniciolista) {
                    throw new \moodle_exception('erro_data_invalida', 'local_gestaoacademica');
                }
                // Uma ou mais agendas: o formulário da lista manda `agendaids`; o diário
                // e as chamadas antigas continuam mandando `agendaid`.
                $agendaslista = is_array($payload['agendaids'] ?? null)
                ? $payload['agendaids']
                : (int) ($payload['agendaid'] ?? 0);
                // O diário manda `diario: true`: a tela só libera o evento em que o
                // usuário é docente no curso do Moodle, não só designado na unidade.
                $exigedocentelista = (bool) ($payload['diario'] ?? false);
                // Datas ISO do mês local do navegador: o dia da programação é gravado
                // no fuso do site, e o timestamp bruto pode cair no mês anterior.
                $iniciodatalista = (string) ($payload['inicioData'] ?? '');
                $fimdatalista = (string) ($payload['fimData'] ?? '');
                resposta::enviar(['ok' => true, 'eventos' => listas_presenca::eventos_do_mes(
                    $agendaslista,
                    $iniciolista,
                    $fimlista,
                    (int) $USER->id,
                    $exigedocentelista,
                    $iniciodatalista,
                    $fimdatalista
                )]);
                return true;

            case 'lista_presenca_estudantes':
                // Discentes das **subturmas herdadas pelos eventos** e inscritos no curso
                // do Moodle da unidade didática; sem subturma, cai na turma do projeto.
                // Nome, e-mail e username dos inscritos: o id do curso sozinho não
                // autoriza (GA-03) — só pede quem participa do meio acadêmico.
                if (!listas_presenca::pode_ver_estudantes((int) $USER->id)) {
                    resposta::enviar(['ok' => false, 'error' => get_string('api_erro_sem_permissao', 'local_gestaoacademica')], 403);
                }
                $cursolista = (int) ($payload['cursoid'] ?? 0);
                $projetolista = (int) ($payload['projetoid'] ?? 0);
                $subturmaslista = is_array($payload['subturmaids'] ?? null) ? $payload['subturmaids'] : [];
                if ($subturmaslista) {
                    $estudanteslista = listas_presenca::estudantes_das_subturmas($cursolista, $subturmaslista);
                } else {
                    $estudanteslista = $projetolista > 0
                    ? listas_presenca::estudantes_do_projeto(
                        $cursolista,
                        $projetolista,
                        is_array($payload['unidadeids'] ?? null) ? $payload['unidadeids'] : []
                    )
                    : listas_presenca::estudantes_do_curso($cursolista);
                }
                resposta::enviar(['ok' => true, 'estudantes' => $estudanteslista]);
                return true;

            case 'lista_presenca_unidades_projeto':
                // Reprogramação: unidades didáticas do currículo do projeto herdado.
                // Só títulos de unidades (cadastro já aberto pelo `unidade_listar`).
                resposta::enviar(['ok' => true, 'unidades' => listas_presenca::unidades_do_projeto(
                    (int) ($payload['projetoid'] ?? 0)
                )]);
                return true;

            case 'lista_presenca_docentes':
                // Só docentes com designação em vigor e ocupação Docente na unidade.
                resposta::enviar(['ok' => true, 'docentes' => listas_presenca::docentes_das_unidades(
                    is_array($payload['unidadeids'] ?? null) ? $payload['unidadeids'] : []
                )]);
                return true;

            case 'lista_presenca_obter':
                // Caixa: a autorização é a linha da caixa e a primeira etapa do usuário.
                resposta::enviar(['ok' => true,
                'registro' => listas_presenca::obter_para_caixa(
                    (int) ($payload['enqueteid'] ?? 0),
                    (int) $USER->id
                )]);
                return true;

            case 'lista_presenca_motivos_salvar':
                // Etapa do **docente designado**: ele registra o parecer (opcional) e
                // encaminha. A marcação P/A e os motivos já vieram da criação e não são
                // alterados aqui. O nome do action é mantido para os bundles em cache.
                $enquetelistamotivos = (int) ($payload['enqueteid'] ?? 0);
                $parecerlista = trim((string) ($payload['parecer'] ?? ''));
                $resultadolista = listas_presenca::concluir_docente(
                    $enquetelistamotivos,
                    (int) $USER->id,
                    $parecerlista
                );
                resposta::auditar(
                    'lista_presenca_docente',
                    'lista_presenca',
                    $enquetelistamotivos,
                    'Docente encaminhou a lista de presença #' . $enquetelistamotivos
                    . ($parecerlista === '' ? ' sem parecer.' : ' com parecer.')
                );
                resposta::enviar(['ok' => true] + $resultadolista);
                return true;

            case 'diario_cursos':
                // Diário de aprendizagem: a gestão vê todos os cursos
                // acadêmicos; os demais, só os que têm unidade didática com designação
                // vigente (sem modalidade nem fluxo — o serviço edita o plano dos
                // presentes).
                // `docente`: só quem tem papel de docente vê a opção "Sem designação
                // vigente"; `docentenome` é o nome que a opção registra.
                resposta::enviar(['ok' => true, 'cursos' => diarios::cursos((int) $USER->id),
                    'docente' => diarios::e_docente((int) $USER->id), 'docentenome' => fullname($USER)]);
                return true;

            case 'diario_estudantes':
                // Mesma regra da lista de presença (GA-03): os inscritos do curso só
                // saem para quem participa do meio acadêmico.
                if (!listas_presenca::pode_ver_estudantes((int) $USER->id)) {
                    resposta::enviar(['ok' => false, 'error' => get_string('api_erro_sem_permissao', 'local_gestaoacademica')], 403);
                }
                // Com eventos: todos os discentes do curso, com a presença na lista deles.
                $dodiario = diarios::estudantes_do_diario(
                    (int) ($payload['cursoid'] ?? 0),
                    is_array($payload['eventos'] ?? null) ? $payload['eventos'] : []
                );
                resposta::enviar(['ok' => true, 'estudantes' => $dodiario['estudantes'],
                    'comlista' => $dodiario['comlista'], 'presentes' => $dodiario['presentes'],
                    'ausentes' => $dodiario['ausentes']]);
                return true;

            case 'diario_ementas':
                // Ementas das unidades didáticas dos eventos escolhidos: a primeira
                // escolha do diário, antes dos conteúdos curriculares.
                resposta::enviar(['ok' => true, 'ementas' => diarios::ementas(
                    is_array($payload['eventos'] ?? null) ? $payload['eventos'] : [],
                    (int) $USER->id,
                    !empty($payload['semdesignacao'])
                )]);
                return true;

            case 'diario_metodologias':
                // Metodologias didáticas do cadastro, para a multiseleção do diário.
                $metodologiasdiario = [];
                foreach (metodologias::listar() as $metodologia) {
                    $metodologiasdiario[] = [
                    'id' => (int) $metodologia['id'],
                    'nome' => (string) $metodologia['title'],
                    'sigla' => (string) ($metodologia['sigla'] ?? ''),
                    ];
                }
                resposta::enviar(['ok' => true, 'metodologias' => $metodologiasdiario]);
                return true;

            case 'diario_plano':
                // Tópicos, metodologias, ementas e conteúdos que o plano de
                // aprendizagem prevê para os eventos escolhidos no diário.
                resposta::enviar(['ok' => true, 'plano' => planos_aprendizagem::plano_dos_eventos(
                    is_array($payload['eventos'] ?? null) ? $payload['eventos'] : [],
                    (int) $USER->id
                )]);
                return true;

            case 'diario_plano_situacoes':
                // A situação é dado do discente: a mesma guarda dos inscritos do
                // curso (GA-03), e só saem os discentes do curso do diário.
                if (!listas_presenca::pode_ver_estudantes((int) $USER->id)) {
                    resposta::enviar(['ok' => false, 'error' => get_string('api_erro_sem_permissao', 'local_gestaoacademica')], 403);
                }
                $docurso = array_map(static fn(array $e): int => (int) $e['id'],
                    diarios::estudantes((int) ($payload['cursoid'] ?? 0)));
                $pedidos = array_values(array_intersect(
                    array_map('intval', is_array($payload['alunos'] ?? null) ? $payload['alunos'] : []),
                    $docurso
                ));
                resposta::enviar(['ok' => true, 'situacoes' => (object) planos_aprendizagem::situacoes_dos_discentes(
                    $pedidos,
                    [
                        'unidade' => is_array($payload['unidadeids'] ?? null) ? $payload['unidadeids'] : [],
                        'ementa' => is_array($payload['ementaids'] ?? null) ? $payload['ementaids'] : [],
                        'conteudo' => is_array($payload['conteudoids'] ?? null) ? $payload['conteudoids'] : [],
                    ],
                    is_array($payload['cursoids'] ?? null) ? $payload['cursoids'] : []
                )]);
                return true;

            case 'diario_conteudos':
                // Conteúdos das ementas escolhidas (só as unidades com aviso do
                // usuário como docente em vigor).
                resposta::enviar(['ok' => true, 'conteudos' => diarios::conteudos(
                    is_array($payload['eventos'] ?? null) ? $payload['eventos'] : [],
                    (int) $USER->id,
                    is_array($payload['ementaids'] ?? null) ? $payload['ementaids'] : [],
                    !empty($payload['semdesignacao'])
                )]);
                return true;

            case 'diario_dados':
                // Discentes presentes nos eventos e o plano já gravado de cada um. Os
                // inscritos do curso só saem para quem participa do meio acadêmico (GA-03).
                if (!listas_presenca::pode_ver_estudantes((int) $USER->id)) {
                    resposta::enviar(['ok' => false, 'error' => get_string('api_erro_sem_permissao', 'local_gestaoacademica')], 403);
                }
                resposta::enviar(['ok' => true] + diarios::dados(
                    (int) ($payload['cursoid'] ?? 0),
                    is_array($payload['eventos'] ?? null) ? $payload['eventos'] : [],
                    (int) $USER->id,
                    !empty($payload['semdesignacao'])
                ));
                return true;

            case 'diario_salvar':
                // Grava o cronograma de aprendizagem dos discentes presentes (a guarda é o
                // serviço: designação e papel de docente nos eventos, lista de presença).
                $totaldiario = diarios::salvar($payload, (int) $USER->id);
                $eventosdiario = is_array($payload['eventos'] ?? null) ? $payload['eventos'] : [];
                // Opção "Sem designação vigente": a trilha registra a opção e o docente.
                $semdesignacaodiario = !empty($payload['semdesignacao']);
                $docentediario = $semdesignacaodiario ? fullname($USER) : '';
                // A trilha guarda só o resumo (sem observações nem fatos de cada discente).
                resposta::auditar(
                    'diario_salvar',
                    'plano_discente_evento',
                    (int) ($eventosdiario[0] ?? 0),
                    'Diário de aprendizagem: plano de ' . $totaldiario . ' discente(s) em '
                        . count($eventosdiario) . ' evento(s)'
                        . ($semdesignacaodiario ? ' pela opção "Sem designação vigente" (docente: '
                            . $docentediario . ').' : '.'),
                    ['cursoid' => (int) ($payload['cursoid'] ?? 0),
                        'eventos' => array_map('intval', $eventosdiario), 'alunos' => $totaldiario,
                        'semdesignacao' => $semdesignacaodiario, 'docente' => $docentediario]
                );
                resposta::enviar(['ok' => true, 'total' => $totaldiario]);
                return true;

            case 'diario_listar':
                // Diários de aprendizagem cadastrados, um por evento (gestão).
                resposta::enviar(['ok' => true, 'diarios' => diarios::listar_diarios()]);
                return true;

            case 'diario_excluir':
                // Apaga o plano de todos os discentes nos eventos escolhidos.
                $eventosexcluidos = array_map('intval',
                    is_array($payload['eventoids'] ?? null) ? $payload['eventoids'] : []);
                $totalexcluido = diarios::excluir_diarios($eventosexcluidos);
                resposta::auditar(
                    'diario_excluir',
                    'plano_discente_evento',
                    (int) ($eventosexcluidos[0] ?? 0),
                    'Exclusão do diário de aprendizagem de ' . count($eventosexcluidos)
                        . ' evento(s) (' . $totalexcluido . ' registro(s) de discente).',
                    ['eventos' => $eventosexcluidos, 'registros' => $totalexcluido]
                );
                resposta::enviar(['ok' => true, 'total' => $totalexcluido]);
                return true;

            case 'rotina_dados':
                // O formulário recebe os cursos acadêmicos com as turmas que o
                // usuário enxerga (o discente, só as dele), as modalidades de fluxo
                // e as legendas da modalidade "Registros de rotina".
                $categoriarotina = rotinas::categoria();
                resposta::enviar(['ok' => true,
                'cursos' => rotinas::cursos((int) $USER->id),
                'tipos' => rotinas::tipos_fluxo(),
                // Modalidades de diário de rotina que o perfil alcança: o diário escolhe
                // uma e herda dela a modalidade de fluxo e a check-list.
                'modalidades' => rotinas::listar_modalidades(true, (int) $USER->id),
                'legendas' => rotinas::legendas(),
                // Dias já com diário de rotina, por curso acadêmico (um diário por dia).
                'diasocupados' => (object) array_map(static fn(array $curso): array =>
                    rotinas::dias_ocupados((int) $curso['id']), array_column(rotinas::cursos((int) $USER->id), null, 'id')),
                'categoria' => $categoriarotina ? (string) $categoriarotina['title'] : '',
                'restrito' => rotinas::restrito_as_proprias_turmas((int) $USER->id)]);
                return true;

            case 'rotina_opcoes_turma':
                // Subturmas da turma e unidades didáticas do currículo dela no curso:
                // a turma precisa ser uma das que o usuário enxerga no curso.
                $cursorotina = (int) ($payload['cursoid'] ?? 0);
                $turmarotina = (int) ($payload['turmaid'] ?? 0);
                $turmasvisiveis = [];
                foreach (rotinas::cursos((int) $USER->id) as $cursovisivel) {
                    if ((int) $cursovisivel['id'] === $cursorotina) {
                        $turmasvisiveis = array_column($cursovisivel['turmas'], 'id');
                    }
                }
                if (!in_array($turmarotina, $turmasvisiveis, true)) {
                    resposta::enviar(['ok' => false, 'error' => get_string('api_erro_sem_permissao', 'local_gestaoacademica')], 403);
                }
                resposta::enviar(['ok' => true] + rotinas::opcoes_da_turma($cursorotina, $turmarotina));
                return true;

            case 'lista_modalidade_listar':
                resposta::enviar(['ok' => true, 'modalidades' => lista_modalidades::listar_modalidades()]);
                return true;

            case 'lista_modalidade_detalhar':
                resposta::enviar(['ok' => true,
                    'registro' => lista_modalidades::detalhar_modalidade((int) ($payload['id'] ?? 0))]);
                return true;

            case 'lista_modalidade_proximo_codigo':
                resposta::enviar(['ok' => true, 'codigo' => lista_modalidades::proximo_codigo_modalidade()]);
                return true;

            case 'lista_modalidade_salvar':
                $idmodalidadelista = lista_modalidades::salvar_modalidade($payload, (int) $USER->id);
                resposta::auditar(
                    'lista_modalidade_salvar',
                    'lista_modalidade',
                    $idmodalidadelista,
                    ((int) ($payload['id'] ?? 0) > 0 ? 'Modalidade de lista de presença editada: '
                        : 'Modalidade de lista de presença salva: ')
                        . (string) $DB->get_field(lista_modalidades::TABELA_MODALIDADE, 'title',
                            ['id' => $idmodalidadelista]),
                    $payload
                );
                resposta::enviar(['ok' => true, 'id' => $idmodalidadelista]);
                return true;

            case 'lista_modalidade_excluir':
                $idmodalidadelistaexcluida = (int) ($payload['id'] ?? 0);
                lista_modalidades::excluir_modalidade($idmodalidadelistaexcluida);
                resposta::auditar(
                    'lista_modalidade_excluir',
                    'lista_modalidade',
                    $idmodalidadelistaexcluida,
                    'Exclusão da modalidade de lista de presença #' . $idmodalidadelistaexcluida . '.'
                );
                resposta::enviar(['ok' => true]);
                return true;

            case 'rotina_modalidade_listar':
                resposta::enviar(['ok' => true, 'modalidades' => rotinas::listar_modalidades()]);
                return true;

            case 'rotina_modalidade_detalhar':
                resposta::enviar(['ok' => true,
                    'registro' => rotinas::detalhar_modalidade((int) ($payload['id'] ?? 0))]);
                return true;

            case 'rotina_modalidade_proximo_codigo':
                resposta::enviar(['ok' => true, 'codigo' => rotinas::proximo_codigo_modalidade()]);
                return true;

            case 'rotina_modalidade_salvar':
                $idmodalidaderotina = rotinas::salvar_modalidade($payload, (int) $USER->id);
                resposta::auditar(
                    'rotina_modalidade_salvar',
                    'rotina_modalidade',
                    $idmodalidaderotina,
                    ((int) ($payload['id'] ?? 0) > 0 ? 'Modalidade de diário de rotina editada: '
                        : 'Modalidade de diário de rotina salva: ')
                        . (string) $DB->get_field(rotinas::TABELA_MODALIDADE, 'title', ['id' => $idmodalidaderotina]),
                    $payload
                );
                resposta::enviar(['ok' => true, 'id' => $idmodalidaderotina]);
                return true;

            case 'rotina_modalidade_excluir':
                $idmodalidaderotinaexcluida = (int) ($payload['id'] ?? 0);
                rotinas::excluir_modalidade($idmodalidaderotinaexcluida);
                resposta::auditar(
                    'rotina_modalidade_excluir',
                    'rotina_modalidade',
                    $idmodalidaderotinaexcluida,
                    'Exclusão da modalidade de diário de rotina #' . $idmodalidaderotinaexcluida . '.'
                );
                resposta::enviar(['ok' => true]);
                return true;

            case 'rotina_proximo_codigo':
                resposta::enviar(['ok' => true, 'codigo' => rotinas::proximo_codigo()]);
                return true;

            case 'rotina_listar':
                resposta::enviar(['ok' => true, 'registros' => rotinas::listar()]);
                return true;

            case 'rotina_detalhar':
                resposta::enviar(['ok' => true, 'registro' => rotinas::detalhar((int) ($payload['id'] ?? 0))]);
                return true;

            case 'rotina_salvar':
                // A edição é da gestão; sem manage só o registro novo é aceito.
                $editandorotina = (int) ($payload['id'] ?? 0) > 0;
                if (!capabilities::can_manage() && $editandorotina) {
                    resposta::enviar(['ok' => false, 'error' => get_string('api_erro_sem_permissao', 'local_gestaoacademica')], 403);
                }
                $idrotina = rotinas::salvar($payload, (int) $USER->id);
                // A trilha guarda só o resumo (contagem e ids), não as descrições.
                $registrosrotina = is_array($payload['registros'] ?? null) ? $payload['registros'] : [];
                resposta::auditar(
                    'rotina_salvar',
                    'rotina',
                    $idrotina,
                    ($editandorotina ? 'Diário de rotina atualizado: ' : 'Diário de rotina encaminhado: ')
                    . count($registrosrotina) . ' registro(s).',
                    ['tipoid' => (int) ($payload['tipoid'] ?? 0),
                    'cursoid' => (int) ($payload['cursoid'] ?? 0),
                    'acompanhanteid' => tarefas::acompanhante_gravado($idrotina),
                    'registros' => count($registrosrotina)]
                );
                resposta::enviar(['ok' => true, 'id' => $idrotina]);
                return true;

            case 'rotina_excluir':
                $idrotinaexcluida = (int) ($payload['id'] ?? 0);
                rotinas::excluir($idrotinaexcluida);
                resposta::auditar(
                    'rotina_excluir',
                    'rotina',
                    $idrotinaexcluida,
                    'Exclusão do diário de rotina #' . $idrotinaexcluida . '.'
                );
                resposta::enviar(['ok' => true]);
                return true;
        }

        return false;
    }
}
