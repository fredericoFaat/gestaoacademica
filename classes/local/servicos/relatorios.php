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

namespace local_gestaoacademica\local\servicos;

/**
 * Relatório consolidado das respostas de enquete.
 *
 * A resposta é gravada como lista posicional (o índice casa com a ordem das
 * perguntas da modalidade), então o relatório junta a enquete, o tipo, a modalidade e
 * o respondente em uma única consulta e monta os pares pergunta/resposta.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class relatorios {
    /** Limite de respostas devolvidas por consulta para a tela não travar. */
    public const LIMITE = 200;

    /** Teto de respostas da exportação em CSV (a matriz precisa das enquetes inteiras). */
    public const LIMITE_EXPORTACAO = 5000;

    /**
     * Lista as respostas registradas, da mais recente para a mais antiga.
     *
     * @param int $limite Quantidade máxima de respostas.
     * @param int|null $enqueteid Restringe a uma enquete; null lista todas.
     * @return array
     */
    public static function listar(int $limite = self::LIMITE, ?int $enqueteid = null): array {
        return self::respostas($limite, $enqueteid === null ? [] : [$enqueteid]);
    }

    /**
     * Respostas de um usuário a uma enquete (o respondente lendo as próprias, §11).
     * A anônima não guarda o usuário com a resposta, então não devolve nada.
     *
     * @param int $enqueteid
     * @param int $userid
     * @return array
     */
    public static function respostas_do_usuario(int $enqueteid, int $userid): array {
        return $userid > 0 ? self::respostas(self::LIMITE, [$enqueteid], $userid) : [];
    }

    /**
     * Respostas das enquetes escolhidas, para a exportação em CSV.
     *
     * A exportação não usa o limite da tela: o arquivo precisa de todas as
     * respostas das enquetes selecionadas (mesma modalidade), até um teto que evita
     * esgotar a memória do servidor.
     *
     * @param int[] $enqueteids
     * @return array
     */
    public static function listar_para_exportacao(array $enqueteids): array {
        $ids = comum::ids_array($enqueteids);
        if (!$ids) {
            return [];
        }
        return self::respostas(self::LIMITE_EXPORTACAO, $ids);
    }

    /**
     * Blocos do Relatório detalhado que a matriz libera para o usuário (GA-06).
     *
     * `relatorio_listar` é uma operação só, mas cada bloco tem a sua chave em
     * `autorizacoes::CHAVES_MODALIDADE`. A união em `autorizacoes::OPERACOES`
     * serve apenas para a guarda da operação; aqui o JSON é montado bloco a
     * bloco e a consulta de cada um fica **dentro** do seu `if` — quem tem
     * `rel_programacao` não recebe respostas de enquete, informes, avisos,
     * listas, diários nem cursos.
     *
     * @param int $userid usuário da sessão
     * @return array
     */
    public static function resumo_por_permissao(int $userid): array {
        $dados = [
            'respostas' => [],
            'enquetes' => [],
            'informes' => [],
            'listas' => [],
            // Cursos acadêmicos e unidades das listas (card "Relatório em PDF").
            'listascursos' => [],
            'diarios' => [],
            // Cursos acadêmicos e unidades dos diários (card "Relatório em PDF").
            'diarioscursos' => [],
            // Diários de rotina (modalidade `rotina`).
            'rotinas' => [],
            'publicacoes' => [],
            'programacoes' => [],
            'cursos' => [],
        ];

        if (autorizacoes::pode('rel_enquete', $userid)) {
            $pareceres = self::pareceres_por_enquete();
            $permitidas = array_flip(caixas::enquetes_com_parecer_permitido($userid));
            $resumo = self::resumo_enquetes();
            foreach ($resumo as $indice => $item) {
                // Pareceres por etapa: a tela lista todos, na ordem das etapas.
                $resumo[$indice]['pareceres'] = $pareceres[$item['id']] ?? [];
                $resumo[$indice]['podeparecer'] = isset($permitidas[$item['id']]);
            }
            $dados['respostas'] = self::listar();
            $dados['enquetes'] = $resumo;
        }
        if (autorizacoes::pode('rel_informe', $userid)) {
            $dados['informes'] = self::resumo_informes();
        }
        if (autorizacoes::pode('rel_publicacao', $userid)) {
            $dados['publicacoes'] = self::resumo_publicacoes();
        }
        if (autorizacoes::pode('rel_lista_presenca', $userid)) {
            $dados['listas'] = self::resumo_listas();
            $dados['listascursos'] = self::cursos_das_listas($dados['listas']);
        }
        if (autorizacoes::pode('rel_diario', $userid)) {
            $dados['diarios'] = self::resumo_diarios();
            // O catálogo é o mesmo da lista de presença: curso pelo projeto do evento.
            $dados['diarioscursos'] = self::cursos_das_listas($dados['diarios']);
        }
        if (autorizacoes::pode('rel_rotina', $userid)) {
            $dados['rotinas'] = self::resumo_rotinas();
        }
        if (autorizacoes::pode('rel_programacao', $userid)) {
            $dados['programacoes'] = self::resumo_programacao(autorizacoes::pode('rel_diario', $userid));
        }
        if (autorizacoes::pode('rel_curso', $userid)) {
            $dados['cursos'] = self::resumo_cursos();
        }
        return $dados;
    }

    /**
     * Cursos acadêmicos das listas de presença, com as unidades didáticas deles.
     *
     * Catálogo do card "Relatório em PDF" do relatório de listas: o curso vem do
     * vínculo do curso (`_curso_vinculo`) cujo projeto pedagógico é o da lista, e
     * as unidades são as do currículo desse vínculo (`_curriculo_vinculo`). Só
     * entram os cursos que têm ao menos uma lista visível.
     *
     * @param array $listas linhas de `resumo_listas()`
     * @return array [{id, nome, projetoids, unidades: [{id, nome}]}]
     */
    private static function cursos_das_listas(array $listas): array {
        global $DB;
        $projetoids = array_values(array_unique(array_filter(
            array_map(static fn(array $lista): int => (int) ($lista['projetoid'] ?? 0), $listas)
        )));
        if (!$projetoids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($projetoids, SQL_PARAMS_NAMED, 'prj');
        $vinculos = $DB->get_records_select(
            cursos::TABELA_VINCULO,
            "projetoid $insql",
            $params,
            'id',
            'id, cursoid, projetoid, curriculoid, turmaids'
        );
        // Turmas herdadas pelo curso (vínculo do curso): o "Nome da turma" da ficha.
        $turmaids = [];
        foreach ($vinculos as $vinculo) {
            foreach (comum::ids_array($vinculo->turmaids ?? '[]') as $turmaid) {
                $turmaids[$turmaid] = $turmaid;
            }
        }
        $nomesturmas = $turmaids
            ? $DB->get_records_list('local_gestaoacademica_turma', 'id', array_values($turmaids), '', 'id, title')
            : [];
        if (!$vinculos) {
            return [];
        }
        $cursoids = array_values(array_unique(array_map(static fn($v): int => (int) $v->cursoid, $vinculos)));
        $curriculoids = array_values(array_unique(array_filter(
            array_map(static fn($v): int => (int) $v->curriculoid, $vinculos)
        )));
        $cursos = $DB->get_records_list(cursos::TABELA_CURSO, 'id', $cursoids, '', 'id, title, sigla');
        $unidadesporcurriculo = [];
        $unidadeids = [];
        if ($curriculoids) {
            foreach (
                $DB->get_records_list(
                    curriculos::TABELA_VINCULO,
                    'curriculoid',
                    $curriculoids,
                    'id',
                    'id, curriculoid, unidadecurricularid'
                ) as $cv
            ) {
                $unidadesporcurriculo[(int) $cv->curriculoid][] = (int) $cv->unidadecurricularid;
                $unidadeids[(int) $cv->unidadecurricularid] = (int) $cv->unidadecurricularid;
            }
        }
        $nomes = $unidadeids
            ? $DB->get_records_list(unidades::TABELA_UNIDADE, 'id', array_values($unidadeids), '', 'id, title, sigla')
            : [];
        $saida = [];
        foreach ($vinculos as $vinculo) {
            $cursoid = (int) $vinculo->cursoid;
            if (!isset($cursos[$cursoid])) {
                continue;
            }
            $saida[$cursoid] ??= [
                'id' => $cursoid,
                'nome' => (string) $cursos[$cursoid]->title
                    . ($cursos[$cursoid]->sigla ? ' (' . $cursos[$cursoid]->sigla . ')' : ''),
                'projetoids' => [],
                'unidades' => [],
                'turmas' => [],
            ];
            $saida[$cursoid]['projetoids'][(int) $vinculo->projetoid] = (int) $vinculo->projetoid;
            foreach (comum::ids_array($vinculo->turmaids ?? '[]') as $turmaid) {
                if (isset($nomesturmas[$turmaid])) {
                    $saida[$cursoid]['turmas'][$turmaid] = (string) $nomesturmas[$turmaid]->title;
                }
            }
            foreach ($unidadesporcurriculo[(int) $vinculo->curriculoid] ?? [] as $unidadeid) {
                if (isset($nomes[$unidadeid])) {
                    $saida[$cursoid]['unidades'][$unidadeid] = [
                        'id' => $unidadeid,
                        'nome' => (string) $nomes[$unidadeid]->title
                            . ($nomes[$unidadeid]->sigla ? ' (' . $nomes[$unidadeid]->sigla . ')' : ''),
                        // A ficha de presença mostra a sigla da unidade do evento.
                        'sigla' => (string) ($nomes[$unidadeid]->sigla ?: $nomes[$unidadeid]->title),
                    ];
                }
            }
        }
        $saida = array_map(static fn(array $curso): array => [
            'id' => $curso['id'],
            'nome' => $curso['nome'],
            'projetoids' => array_values($curso['projetoids']),
            'unidades' => array_values($curso['unidades']),
            'turmas' => array_values($curso['turmas']),
        ], array_values($saida));
        usort($saida, static fn(array $a, array $b): int => strcmp($a['nome'], $b['nome']));
        return $saida;
    }

    /**
     * Respostas filtradas por enquete(s), no formato público da API.
     *
     * @param int $limite
     * @param int[] $enqueteids vazio lista todas as enquetes
     * @return array
     */
    private static function respostas(int $limite, array $enqueteids, int $userid = 0): array {
        global $DB;

        $params = [];
        $condicoes = [];
        if ($enqueteids) {
            [$insql, $params] = $DB->get_in_or_equal($enqueteids, SQL_PARAMS_NAMED, 'resp');
            $condicoes[] = "r.enqueteid $insql";
        }
        if ($userid > 0) {
            $condicoes[] = 'r.userid = :respuserid';
            $params['respuserid'] = $userid;
        }
        $filtro = $condicoes ? ' WHERE ' . implode(' AND ', $condicoes) : '';
        $sql = "SELECT r.id, r.enqueteid, r.userid, r.respostas, r.timecreated,
                       e.title AS enquetename, e.anonima,
                       t.title AS tiponame, m.title AS modalidadename, m.perguntas,
                       m.perfis AS modalidadeperfis
                  FROM {local_gestaoacademica_resposta} r
                  JOIN {local_gestaoacademica_enquete} e ON e.id = r.enqueteid
                  JOIN {local_gestaoacademica_fluxo_tipo} t ON t.id = e.tipoid
                  JOIN {local_gestaoacademica_enquete_modalidade} m ON m.id = e.modalidadeid"
                . $filtro . "
              ORDER BY r.timecreated DESC, r.id DESC";

        $registros = $DB->get_records_sql($sql, $params, 0, $limite);
        $nomes = usuarios::nomes_por_ids(array_map(static fn($registro) => (int) $registro->userid, $registros));
        $removido = get_string('usuario_removido', 'local_gestaoacademica');

        $saida = [];
        foreach ($registros as $registro) {
            $perguntas = json_decode((string) $registro->perguntas, true) ?: [];
            $respostas = json_decode((string) $registro->respostas, true) ?: [];

            $itens = [];
            foreach (array_values($perguntas) as $indice => $pergunta) {
                $tipo = (string) ($pergunta['tipo'] ?? '');
                // Rótulo é texto de apoio: não é respondido e não entra na lista de respostas.
                if ($tipo === 'rotulo') {
                    continue;
                }
                $resposta = self::texto_resposta($respostas[$indice] ?? '');
                $item = [
                    'ordem' => (int) ($pergunta['ordem'] ?? $indice + 1),
                    'tipo' => $tipo,
                    'enunciado' => (string) ($pergunta['enunciado'] ?? ''),
                    'resposta' => $resposta,
                ];
                // No Likert o peso do rótulo acompanha a resposta, como na exportação.
                if ($tipo === 'likert5' && $resposta !== '') {
                    $pesos = (array) ($pergunta['pesos'] ?? enquetes::PESOS_LIKERT) + enquetes::PESOS_LIKERT;
                    $item['peso'] = (int) ($pesos[$resposta] ?? 0);
                }
                $itens[] = $item;
            }

            $anonima = (bool) $registro->anonima;
            $saida[] = [
                'id' => (int) $registro->id,
                'enquete' => [
                    'id' => (int) $registro->enqueteid,
                    'name' => $registro->enquetename,
                    // GA-12: o select traz `e.title` como `enquetename`; não existe
                    // `enquetecode` na linha e a leitura devolvia null com aviso de
                    // propriedade indefinida. O Título **é** o código da enquete (§6).
                    'title' => $registro->enquetename,
                ],
                'tipo' => $registro->tiponame,
                'modalidade' => $registro->modalidadename,
                // Perfis que veem a modalidade na escolha (vazio = todos): o CSV
                // da matriz de respostas leva a coluna Perfis da modalidade.
                'modalidadeperfis' => comum::perfis_gravados($registro->modalidadeperfis ?? ''),
                'anonima' => $anonima,
                // A enquete anônima não guarda o usuário com a resposta (§10).
                'usuario' => $anonima ? '' : ($nomes[(int) $registro->userid] ?? $removido),
                'timecreated' => (int) $registro->timecreated,
                'itens' => $itens,
            ];
        }

        return $saida;
    }

    /**
     * Resumo por enquete: enviados, respondidos e pendentes.
     *
     * Enviados é o total da lista final de destinatários gravada no encaminhamento
     * (subturmas com as remoções e adições da tela). Respondidos conta as respostas gravadas,
     * o que também vale para a enquete anônima, que não guarda o usuário. Tudo sai em
     * três consultas, sem consulta por enquete — e o filtro opcional de ids mantém a
     * leitura restrita ao que a tela vai mostrar.
     *
     * O filtro por modalidade é obrigatória: aviso guarda em `modalidadeid` o id do
     * **modalidade de aviso**, que vive em outra tabela. Sem o filtro, quando esse id
     * coincidisse com o de uma modalidade de enquete o `JOIN` passaria e o aviso
     * apareceria no relatório de enquetes (e nos totais das telas de Análise).
     *
     * @param int[] $enqueteids restringe o resumo a estas enquetes (vazio = todas)
     * @return array
     */
    public static function resumo_enquetes(array $enqueteids = []): array {
        global $DB, $USER;

        // O relatório mostra o site inteiro; a tela de Análise passa só as enquetes
        // do analista, para não ler todas as enquetes e todas as respostas do site
        // só para exibir as colunas de meia dúzia de linhas.
        $ids = comum::ids_array($enqueteids);
        $params = ['modalidade' => 'enquete'];
        $filtro = '';
        if ($ids) {
            [$insql, $inparams] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'enq');
            $filtro = " AND e.id $insql";
            $params += $inparams;
        }

        $sql = "SELECT e.id, e.title, e.anonima, e.userids, e.datainicio, e.datafim, e.arquivadaem,
                       e.subturmaids, e.timecreated, e.modalidadeid,
                       t.title AS tiponame, m.title AS modalidadename, m.perguntas,
                       m.perfis AS modalidadeperfis
                  FROM {local_gestaoacademica_enquete} e
                  JOIN {local_gestaoacademica_fluxo_tipo} t ON t.id = e.tipoid
                  JOIN {local_gestaoacademica_enquete_modalidade} m ON m.id = e.modalidadeid
                 WHERE e.modalidade = :modalidade$filtro
              ORDER BY e.title, e.id";
        $enquetes = $DB->get_records_sql($sql, $params);
        if (!$enquetes) {
            return [];
        }

        // Subturmas de destino em uma consulta: a linha do relatório mostra para
        // quais subturmas a enquete foi encaminhada, como a etapa Enquete.
        $subturmaids = [];
        foreach ($enquetes as $enquete) {
            foreach (comum::ids_array($enquete->subturmaids ?? '') as $subturmaid) {
                $subturmaids[$subturmaid] = $subturmaid;
            }
        }
        $nomessubturmas = [];
        if ($subturmaids) {
            foreach (
                $DB->get_records_list(
                    'local_gestaoacademica_subturma',
                    'id',
                    array_values($subturmaids),
                    '',
                    'id, title'
                ) as $subturma
            ) {
                $nomessubturmas[(int) $subturma->id] = (string) $subturma->title;
            }
        }

        $sqlrespostas = 'SELECT enqueteid, COUNT(id) AS total FROM {local_gestaoacademica_resposta}';
        $paramsrespostas = [];
        if ($ids) {
            [$insqlrespostas, $inparamsrespostas] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'res');
            $sqlrespostas .= " WHERE enqueteid $insqlrespostas";
            $paramsrespostas = $inparamsrespostas;
        }
        $respondidos = $DB->get_records_sql_menu($sqlrespostas . ' GROUP BY enqueteid', $paramsrespostas);
        // O andamento do fluxo alimenta as colunas de progresso e tempo na etapa.
        $fluxos = tarefas::fluxo_por_enquetes(array_map(
            static fn($item): int => (int) $item->id,
            $enquetes
        ));

        $saida = [];
        foreach ($enquetes as $enquete) {
            $enviados = count(comum::ids_array($enquete->userids));
            $totalrespostas = (int) ($respondidos[(int) $enquete->id] ?? 0);
            $id = (int) $enquete->id;
            $etapas = $fluxos[$id]['etapas'] ?? [];
            $arquivadaem = (int) $enquete->arquivadaem;
            $conclusoes = array_values(array_filter(
                array_map(static fn(array $etapa): int => (int) $etapa['timeconcluida'], $etapas),
                static fn(int $tempo): bool => $tempo > 0
            ));
            $ultimaconclusao = $conclusoes ? max($conclusoes) : 0;
            $saida[] = [
                'id' => $id,
                'name' => $enquete->title,
                'title' => $enquete->title,
                'anonima' => (bool) $enquete->anonima,
                'tipo' => $enquete->tiponame,
                'modalidadeid' => (int) $enquete->modalidadeid,
                'modalidade' => $enquete->modalidadename,
                // Perfis que veem a modalidade na escolha (vazio = todos): o CSV do
                // relatório leva a mesma coluna `perfis` do CSV da etapa.
                'modalidadeperfis' => comum::perfis_gravados($enquete->modalidadeperfis ?? ''),
                // Perguntas respondíveis da modalidade (rótulo não conta) e as
                // subturmas de destino: o que a etapa Enquete pede, resumido.
                'perguntas' => count(array_filter(
                    json_decode((string) ($enquete->perguntas ?? ''), true) ?: [],
                    static fn($pergunta): bool => (string) ($pergunta['tipo'] ?? '') !== 'rotulo'
                )),
                'subturmas' => array_map(
                    static fn(int $subturmaid): string => $nomessubturmas[$subturmaid] ?? ('#' . $subturmaid),
                    comum::ids_array($enquete->subturmaids ?? '')
                ),
                'datainicio' => (int) $enquete->datainicio,
                'datafim' => (int) $enquete->datafim,
                // Datas usadas pelos filtros de período e pelos gráficos por mês.
                'timecreated' => (int) $enquete->timecreated,
                'arquivadaem' => $arquivadaem,
                'arquivada' => $arquivadaem > 0,
                'etapaemt' => $ultimaconclusao > 0 ? $ultimaconclusao : (int) $enquete->timecreated,
                'timeconcluido' => $arquivadaem > 0 ? $arquivadaem : $ultimaconclusao,
                'etapaatual' => $fluxos[$id]['atual'] ?? null,
                // Tarefa pendente do usuário logado: a lista destaca as linhas cuja
                // etapa atual é dele (análise ou arquivamento).
                'minhaetapa' => ($fluxos[$id]['atual'] ?? null) !== null
                    && (int) $fluxos[$id]['atual']['userid'] === (int) ($USER->id ?? 0)
                        ? (string) $fluxos[$id]['atual']['tipo']
                        : '',
                'etapastotal' => count($etapas),
                'etapasconcluidas' => count(array_filter(
                    $etapas,
                    static fn(array $etapa): bool => $etapa['situacao'] === tarefas::CONCLUIDA
                )),
                'enviados' => $enviados,
                'respondidos' => $totalrespostas,
                // Pode haver resposta de quem saiu do grupo depois: o pendente não fica negativo.
                'pendentes' => max(0, $enviados - $totalrespostas),
                'taxa' => $enviados ? (int) round($totalrespostas / $enviados * 100) : 0,
            ];
        }

        return $saida;
    }

    /**
     * Resumo dos informes existentes: tipo, situação e etapa atual do fluxo.
     *
     * Informe não tem perguntas, modalidade nem respostas: o relatório mostra a
     * fila de tarefas e os pareceres registrados nas análises, como as telas da
     * Caixa/Análise/Arquivo.
     *
     * @return array
     */
    public static function resumo_informes(): array {
        global $DB, $USER;

        $sql = "SELECT e.id, e.title, e.timecreated, e.arquivadaem,
                       e.informemodalidadetextoid, e.informemodalidadeid, e.campos,
                       e.userids, e.datainicio, e.datafim,
                       t.title AS tiponame, mt.perfis AS modalidadeperfis, mt.natureza
                  FROM {local_gestaoacademica_enquete} e
                  JOIN {local_gestaoacademica_fluxo_tipo} t ON t.id = e.tipoid
             LEFT JOIN {" . informes::TABELA_MODALIDADE_TEXTO . "} mt ON mt.id = e.informemodalidadetextoid
                 WHERE e.modalidade = :modalidade
              ORDER BY e.timecreated DESC, e.id DESC";
        $informes = $DB->get_records_sql($sql, ['modalidade' => informes::MODALIDADE]);
        if (!$informes) {
            return [];
        }

        $fluxos = tarefas::fluxo_por_enquetes(array_map(static fn($item): int => (int) $item->id, $informes));
        $pareceres = self::pareceres_por_enquete();
        // Informações acrescentadas durante a análise, em uma consulta para a lista.
        $informacoes = informes::contagens(array_map(static fn($item): int => (int) $item->id, $informes));
        // Modalidades escolhidas na etapa Informe: a de informe (campos) e a de
        // check-list, resolvidas em lote como na lista da Gestão.
        $modalidadestextos = informes::nomes_modalidades_texto(array_map(
            static fn($item): int => (int) ($item->informemodalidadetextoid ?? 0),
            $informes
        ));
        $modalidadeschecklist = [];
        foreach ($informes as $informe) {
            $modalidadeid = (int) ($informe->informemodalidadeid ?? 0);
            if ($modalidadeid > 0 && !isset($modalidadeschecklist[$modalidadeid])) {
                $modalidadeschecklist[$modalidadeid] = informes::nome_modalidade($modalidadeid);
            }
        }

        // Formulários do tipo Enquete: quantos destinatários já responderam, numa consulta.
        $idsenquete = array_keys(array_filter(
            $informes,
            static fn($item): bool => informes::natureza($item->natureza ?? '') === 'enquete'
        ));
        $respondidos = [];
        if ($idsenquete) {
            [$in, $params] = $DB->get_in_or_equal($idsenquete, SQL_PARAMS_NAMED, 'fe');
            $respondidos = $DB->get_records_sql_menu(
                "SELECT enqueteid, COUNT(1) FROM {" . enquetes::TABELA_RESPOSTA . "} WHERE enqueteid $in GROUP BY enqueteid",
                $params
            );
        }

        $saida = [];
        foreach ($informes as $informe) {
            $id = (int) $informe->id;
            $etapas = $fluxos[$id]['etapas'] ?? [];
            $ehenquete = informes::natureza($informe->natureza ?? '') === 'enquete';
            $arquivadaem = (int) $informe->arquivadaem;
            // Conclusões registradas no fluxo: a última marca o fim da etapa
            // corrente e alimenta o tempo total e o tempo na etapa atual.
            $conclusoes = array_values(array_filter(
                array_map(static fn(array $etapa): int => (int) $etapa['timeconcluida'], $etapas),
                static fn(int $tempo): bool => $tempo > 0
            ));
            $ultimaconclusao = $conclusoes ? max($conclusoes) : 0;
            $saida[] = [
                'id' => $id,
                'name' => (string) $informe->title,
                'title' => (string) $informe->title,
                'tipo' => (string) $informe->tiponame,
                // Modalidades escolhidas na etapa Informe e os campos preenchidos.
                'modalidade' => $modalidadestextos[(int) ($informe->informemodalidadetextoid ?? 0)] ?? '',
                // Perfis que veem a modalidade de informe na escolha (vazio = todos).
                'modalidadeperfis' => comum::perfis_gravados($informe->modalidadeperfis ?? ''),
                'checklistmodalidade' => $modalidadeschecklist[(int) ($informe->informemodalidadeid ?? 0)] ?? '',
                // A Enquete não tem campos preenchidos: as respostas são de cada destinatário.
                'campos' => $ehenquete ? [] : (json_decode((string) ($informe->campos ?? ''), true) ?: []),
                'natureza' => $ehenquete ? 'enquete' : 'formulario',
                'destinatarios' => $ehenquete ? count(comum::ids_array($informe->userids ?? '')) : 0,
                'respondidos' => $ehenquete ? (int) ($respondidos[$id] ?? 0) : 0,
                // Respostas de cada destinatário: o CSV do relatório leva uma linha por resposta.
                'respostas' => $ehenquete && !empty($respondidos[$id]) ? informes::respostas_do_informe($informe) : [],
                'datainicio' => (int) ($informe->datainicio ?? 0),
                'datafim' => (int) ($informe->datafim ?? 0),
                'timecreated' => (int) $informe->timecreated,
                'arquivada' => $arquivadaem > 0,
                'arquivadaem' => $arquivadaem,
                // Início da etapa atual: a última conclusão ou a criação.
                'etapaemt' => $ultimaconclusao > 0 ? $ultimaconclusao : (int) $informe->timecreated,
                'timeconcluido' => $arquivadaem > 0 ? $arquivadaem : $ultimaconclusao,
                'etapaatual' => $fluxos[$id]['atual'] ?? null,
                // Tarefa pendente do usuário logado: a lista destaca as linhas cuja
                // etapa atual é dele (análise ou arquivamento).
                'minhaetapa' => ($fluxos[$id]['atual'] ?? null) !== null
                    && (int) $fluxos[$id]['atual']['userid'] === (int) ($USER->id ?? 0)
                        ? (string) $fluxos[$id]['atual']['tipo']
                        : '',
                'etapastotal' => count($etapas),
                'etapasconcluidas' => count(array_filter(
                    $etapas,
                    static fn(array $etapa): bool => $etapa['situacao'] === tarefas::CONCLUIDA
                )),
                // Check-list do informe: o relatório mostra os itens com o estado
                // de cada um, como no detalhe (§11).
                'checklist' => tarefas::checklist($id),
                'informacoes' => (int) ($informacoes[$id] ?? 0),
                'pareceres' => $pareceres[$id] ?? [],
                'arquivo' => informes::arquivo_info($id),
            ];
        }

        return $saida;
    }

    /**
     * Resumo das listas de presença: tipo, quantidade de eventos, estudantes e
     * o andamento do fluxo (etapas concluídas, etapa atual e tempos) — a mesma
     * leitura da Caixa/Análise/Arquivo.
     *
     * Os tempos alimentam o progresso e o tempo na etapa das colunas da tabela:
     * `etapaemt` é o início da etapa atual (última conclusão ou criação) e
     * `timeconcluido` o fim do fluxo (arquivamento ou última conclusão).
     *
     * @return array
     */
    public static function resumo_listas(): array {
        global $DB, $USER;

        $sql = "SELECT e.id, e.title, e.timecreated, e.arquivadaem,
                       t.title AS tiponame, pr.title AS projetonome,
                       c.fullname AS cursodisplay, l.tempolimite, l.observacoes, l.projetoid
                  FROM {" . enquetes::TABELA_ENQUETE . "} e
                  JOIN {" . enquetes::TABELA_TIPO . "} t ON t.id = e.tipoid
             LEFT JOIN {" . listas_presenca::TABELA_LISTA . "} l ON l.enqueteid = e.id
             LEFT JOIN {local_gestaoacademica_projeto_pedagogico} pr ON pr.id = l.projetoid
             LEFT JOIN {course} c ON c.id = l.cursoid
                 WHERE e.modalidade = :modalidade
              ORDER BY e.timecreated DESC, e.id DESC";
        $listas = $DB->get_records_sql($sql, ['modalidade' => listas_presenca::MODALIDADE]);
        if (!$listas) {
            return [];
        }

        $ids = array_map(static fn($item): int => (int) $item->id, $listas);
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'lst');
        // Unidades didáticas da lista: as do snapshot dos eventos (que já traz a
        // unidade da reprogramação), para o card "Relatório em PDF" filtrar.
        $unidadesporlista = [];
        // Data e horário dos eventos da lista (snapshot), para o card mostrar e
        // filtrar pela data do evento — não pela data de criação da lista.
        $eventosporlista = [];
        $snapshots = $DB->get_recordset_sql(
            "SELECT ev.id, l.enqueteid, ev.unidadeids, ev.data, ev.starttime, ev.endtime,
                    a.id AS agendaid, a.title AS agendanome
               FROM {" . listas_presenca::TABELA_LISTA . "} l
               JOIN {" . listas_presenca::TABELA_EVENTO . "} ev ON ev.listaid = l.id
          LEFT JOIN {" . programacao::TABELA_EVENTO . "} pe ON pe.id = ev.eventoid
          LEFT JOIN {" . programacao::TABELA_DIA . "} pd ON pd.id = pe.diaid
          LEFT JOIN {" . programacao::TABELA_PROGRAMACAO . "} p ON p.id = pd.programacaoid
          LEFT JOIN {" . programacao::TABELA_AGENDA . "} a ON a.id = p.agendaid
              WHERE l.enqueteid $insql
           ORDER BY ev.data ASC, ev.starttime ASC, ev.id ASC",
            $params
        );
        foreach ($snapshots as $snapshot) {
            foreach (comum::ids_array($snapshot->unidadeids ?? '[]') as $unidadeid) {
                $unidadesporlista[(int) $snapshot->enqueteid][$unidadeid] = $unidadeid;
            }
            $eventosporlista[(int) $snapshot->enqueteid][] = [
                'data' => date('Y-m-d', (int) $snapshot->data),
                'starttime' => (string) $snapshot->starttime,
                'endtime' => (string) $snapshot->endtime,
                // Agenda do evento: a ficha de presença em PDF é uma por dia e agenda.
                'agendaid' => (int) ($snapshot->agendaid ?? 0),
                'agendanome' => (string) ($snapshot->agendanome ?? ''),
            ];
        }
        $snapshots->close();
        $eventos = $DB->get_records_sql_menu(
            "SELECT l.enqueteid, COUNT(ev.id) AS total
               FROM {" . listas_presenca::TABELA_LISTA . "} l
               JOIN {" . listas_presenca::TABELA_EVENTO . "} ev ON ev.listaid = l.id
              WHERE l.enqueteid $insql
           GROUP BY l.enqueteid",
            $params
        );
        $alunos = $DB->get_records_sql_menu(
            "SELECT l.enqueteid, COUNT(a.id) AS total
               FROM {" . listas_presenca::TABELA_LISTA . "} l
               JOIN {" . listas_presenca::TABELA_ALUNO . "} a ON a.listaid = l.id
              WHERE l.enqueteid $insql
           GROUP BY l.enqueteid",
            $params
        );
        $fluxos = tarefas::fluxo_por_enquetes($ids);
        $pareceres = self::pareceres_por_enquete();

        $saida = [];
        foreach ($listas as $lista) {
            $id = (int) $lista->id;
            $etapas = $fluxos[$id]['etapas'] ?? [];
            $arquivadaem = (int) $lista->arquivadaem;
            $conclusoes = array_values(array_filter(
                array_map(static fn(array $etapa): int => (int) $etapa['timeconcluida'], $etapas),
                static fn(int $tempo): bool => $tempo > 0
            ));
            $ultimaconclusao = $conclusoes ? max($conclusoes) : 0;
            $saida[] = [
                'id' => $id,
                'name' => (string) $lista->title,
                'title' => (string) $lista->title,
                'tipo' => (string) $lista->tiponame,
                'timecreated' => (int) $lista->timecreated,
                'arquivada' => $arquivadaem > 0,
                'arquivadaem' => $arquivadaem,
                'etapaemt' => $ultimaconclusao > 0 ? $ultimaconclusao : (int) $lista->timecreated,
                'timeconcluido' => $arquivadaem > 0 ? $arquivadaem : $ultimaconclusao,
                'eventos' => (int) ($eventos[$id] ?? 0),
                'estudantes' => (int) ($alunos[$id] ?? 0),
                // Campos da etapa Lista de presença: projeto, curso, prazo de
                // justificativa e quem informa os motivos (a primeira tarefa).
                'projeto' => (string) ($lista->projetonome ?? ''),
                'curso' => (string) ($lista->cursodisplay ?? ''),
                // Para o card "Relatório em PDF": projeto (liga ao curso acadêmico
                // pelo vínculo do curso) e as unidades didáticas dos eventos.
                'projetoid' => (int) ($lista->projetoid ?? 0),
                'unidadeids' => array_values($unidadesporlista[$id] ?? []),
                // Eventos da lista (data `aaaa-mm-dd` e horário), em ordem cronológica.
                'eventosdatas' => $eventosporlista[$id] ?? [],
                'tempo_limite' => (int) ($lista->tempolimite ?? 0),
                'observacoes' => (string) ($lista->observacoes ?? ''),
                'responsavel' => (static function (array $etapas): string {
                    foreach ($etapas as $etapa) {
                        if ((int) ($etapa['ordem'] ?? 0) === 1) {
                            return (string) ($etapa['usuario'] ?? '');
                        }
                    }
                    return '';
                })($etapas),
                'etapaatual' => $fluxos[$id]['atual'] ?? null,
                // Tarefa pendente do usuário logado: a lista destaca as linhas cuja
                // etapa atual é dele (análise ou arquivamento).
                'minhaetapa' => ($fluxos[$id]['atual'] ?? null) !== null
                    && (int) $fluxos[$id]['atual']['userid'] === (int) ($USER->id ?? 0)
                        ? (string) $fluxos[$id]['atual']['tipo']
                        : '',
                'etapastotal' => count($etapas),
                'etapasconcluidas' => count(array_filter(
                    $etapas,
                    static fn(array $etapa): bool => $etapa['situacao'] === tarefas::CONCLUIDA
                )),
                'pareceres' => $pareceres[$id] ?? [],
            ];
        }

        return $saida;
    }

    /**
     * Resumo dos diários de rotina: situação, fluxo, curso e registros.
     *
     * Cada linha traz os registros (data, legenda, turma e descrição) para a tela
     * filtrar e exportar sem outra chamada.
     *
     * @return array
     */
    public static function resumo_rotinas(): array {
        global $DB, $USER;

        $sql = "SELECT e.id, e.title, e.timecreated, e.arquivadaem, t.title AS tiponame,
                       c.title AS cursonome
                  FROM {" . enquetes::TABELA_ENQUETE . "} e
                  JOIN {" . enquetes::TABELA_TIPO . "} t ON t.id = e.tipoid
             LEFT JOIN {" . rotinas::TABELA . "} r ON r.enqueteid = e.id
             LEFT JOIN {" . cursos::TABELA_CURSO . "} c ON c.id = r.cursoid
                 WHERE e.modalidade = :modalidade
              ORDER BY e.timecreated DESC, e.id DESC";
        $linhas = $DB->get_records_sql($sql, ['modalidade' => rotinas::MODALIDADE]);
        if (!$linhas) {
            return [];
        }
        $ids = array_map(static fn($item): int => (int) $item->id, $linhas);
        $fluxos = tarefas::fluxo_por_enquetes($ids);
        $pareceres = self::pareceres_por_enquete();
        $saida = [];
        foreach ($linhas as $linha) {
            $id = (int) $linha->id;
            $etapas = $fluxos[$id]['etapas'] ?? [];
            $arquivadaem = (int) $linha->arquivadaem;
            $conteudo = rotinas::resultado($id)['rotina'] ?? [];
            $registros = $conteudo['registros'] ?? [];
            // Entrada na etapa atual e conclusão: alimentam os alertas de pendência,
            // os gargalos e o tempo do fluxo dos indicadores (como no diário de instrução).
            $conclusoes = array_values(array_filter(
                array_map(static fn(array $etapa): int => (int) $etapa['timeconcluida'], $etapas),
                static fn(int $tempo): bool => $tempo > 0
            ));
            $ultimaconclusao = $conclusoes ? max($conclusoes) : 0;
            $saida[] = [
                'id' => $id,
                'name' => (string) $linha->title,
                'title' => (string) $linha->title,
                'tipo' => (string) $linha->tiponame,
                'curso' => (string) ($linha->cursonome ?? ''),
                'timecreated' => (int) $linha->timecreated,
                'arquivada' => $arquivadaem > 0,
                'arquivadaem' => $arquivadaem,
                'etapaemt' => $ultimaconclusao > 0 ? $ultimaconclusao : (int) $linha->timecreated,
                'timeconcluido' => $arquivadaem > 0 ? $arquivadaem : $ultimaconclusao,
                'dias' => $conteudo['dias'] ?? [],
                'registros' => $registros,
                'totalregistros' => count($registros),
                'etapaatual' => $fluxos[$id]['atual'] ?? null,
                'minhaetapa' => ($fluxos[$id]['atual'] ?? null) !== null
                    && (int) $fluxos[$id]['atual']['userid'] === (int) ($USER->id ?? 0)
                        ? (string) $fluxos[$id]['atual']['tipo']
                        : '',
                'etapastotal' => count($etapas),
                'etapasconcluidas' => count(array_filter(
                    $etapas,
                    static fn(array $etapa): bool => $etapa['situacao'] === tarefas::CONCLUIDA
                )),
                'pareceres' => $pareceres[$id] ?? [],
            ];
        }
        return $saida;
    }

    /**
     * Resumo dos diários de instrução: situação, fluxo e estudantes observados.
     *
     * O diário tem modalidade e tabelas próprias: os eventos e os estudantes saem
     * de `_diario_evento`/`_diario_aluno`, não da lista de presença.
     *
     * @return array
     */
    public static function resumo_diarios(): array {
        global $DB, $USER;

        $sql = "SELECT e.id, e.title, e.timecreated, e.arquivadaem,
                       t.title AS tiponame, d.ementaids, d.metodologiaids,
                       c.fullname AS cursodisplay
                  FROM {" . enquetes::TABELA_ENQUETE . "} e
                  JOIN {" . enquetes::TABELA_TIPO . "} t ON t.id = e.tipoid
             LEFT JOIN {" . diarios::TABELA . "} d ON d.enqueteid = e.id
             LEFT JOIN {course} c ON c.id = d.cursoid
                 WHERE e.modalidade = :modalidade
              ORDER BY e.timecreated DESC, e.id DESC";
        $diarios = $DB->get_records_sql($sql, ['modalidade' => diarios::MODALIDADE]);
        if (!$diarios) {
            return [];
        }

        $ids = array_map(static fn($item): int => (int) $item->id, $diarios);
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'dir');
        $eventos = $DB->get_records_sql_menu(
            "SELECT d.enqueteid, COUNT(ev.id) AS total
               FROM {" . diarios::TABELA . "} d
               JOIN {" . diarios::TABELA_EVENTO . "} ev ON ev.diarioid = d.id
              WHERE d.enqueteid $insql
           GROUP BY d.enqueteid",
            $params
        );
        $alunos = $DB->get_records_sql_menu(
            "SELECT d.enqueteid, COUNT(a.id) AS total
               FROM {" . diarios::TABELA . "} d
               JOIN {" . diarios::TABELA_ALUNO . "} a ON a.diarioid = d.id
              WHERE d.enqueteid $insql
           GROUP BY d.enqueteid",
            $params
        );
        // Card "Relatório em PDF": unidades e data/horário dos eventos do diário
        // (snapshot) e o projeto pedagógico do evento da programação, que liga o
        // diário ao curso acadêmico pelo vínculo do curso.
        $unidadespordiario = [];
        $eventospordiario = [];
        $projetopordiario = [];
        $snapshots = $DB->get_recordset_sql(
            "SELECT ev.id, d.enqueteid, ev.unidadeids, ev.data, ev.starttime, ev.endtime,
                    pe.projetoid, a.id AS agendaid, a.title AS agendanome
               FROM {" . diarios::TABELA . "} d
               JOIN {" . diarios::TABELA_EVENTO . "} ev ON ev.diarioid = d.id
          LEFT JOIN {" . programacao::TABELA_EVENTO . "} pe ON pe.id = ev.eventoid
          LEFT JOIN {" . programacao::TABELA_DIA . "} pd ON pd.id = pe.diaid
          LEFT JOIN {" . programacao::TABELA_PROGRAMACAO . "} p ON p.id = pd.programacaoid
          LEFT JOIN {" . programacao::TABELA_AGENDA . "} a ON a.id = p.agendaid
              WHERE d.enqueteid $insql
           ORDER BY ev.data ASC, ev.starttime ASC, ev.id ASC",
            $params
        );
        foreach ($snapshots as $snapshot) {
            $enqueteid = (int) $snapshot->enqueteid;
            foreach (comum::ids_array($snapshot->unidadeids ?? '[]') as $unidadeid) {
                $unidadespordiario[$enqueteid][$unidadeid] = $unidadeid;
            }
            if ((int) ($snapshot->projetoid ?? 0) > 0 && empty($projetopordiario[$enqueteid])) {
                $projetopordiario[$enqueteid] = (int) $snapshot->projetoid;
            }
            $eventospordiario[$enqueteid][] = [
                'data' => date('Y-m-d', (int) $snapshot->data),
                'starttime' => (string) $snapshot->starttime,
                'endtime' => (string) $snapshot->endtime,
                'agendaid' => (int) ($snapshot->agendaid ?? 0),
                'agendanome' => (string) ($snapshot->agendanome ?? ''),
            ];
        }
        $snapshots->close();
        // Evento que saiu da programação (o snapshot ficou): o projeto vem das
        // unidades do diário — unidade → currículo → vínculo do curso —, quando só
        // um projeto corresponde a elas.
        $semprojeto = array_diff_key($unidadespordiario, $projetopordiario);
        if ($semprojeto) {
            $projetosporunidade = [];
            $curriculoprojetos = [];
            foreach ($DB->get_records(cursos::TABELA_VINCULO, null, '', 'id, projetoid, curriculoid') as $vinculo) {
                if ((int) $vinculo->projetoid > 0 && (int) $vinculo->curriculoid > 0) {
                    $curriculoprojetos[(int) $vinculo->curriculoid][(int) $vinculo->projetoid] = (int) $vinculo->projetoid;
                }
            }
            if ($curriculoprojetos) {
                foreach (
                    $DB->get_records_list(
                        curriculos::TABELA_VINCULO,
                        'curriculoid',
                        array_keys($curriculoprojetos),
                        '',
                        'id, curriculoid, unidadecurricularid'
                    ) as $cv
                ) {
                    foreach ($curriculoprojetos[(int) $cv->curriculoid] as $projetoid) {
                        $projetosporunidade[(int) $cv->unidadecurricularid][$projetoid] = $projetoid;
                    }
                }
            }
            foreach ($semprojeto as $enqueteid => $unidadeids) {
                $candidatos = [];
                foreach ($unidadeids as $unidadeid) {
                    $candidatos += $projetosporunidade[$unidadeid] ?? [];
                }
                if (count($candidatos) === 1) {
                    $projetopordiario[$enqueteid] = (int) reset($candidatos);
                }
            }
        }
        $fluxos = tarefas::fluxo_por_enquetes($ids);
        $pareceres = self::pareceres_por_enquete();

        $saida = [];
        foreach ($diarios as $diario) {
            $id = (int) $diario->id;
            $etapas = $fluxos[$id]['etapas'] ?? [];
            $arquivadaem = (int) $diario->arquivadaem;
            $conclusoes = array_values(array_filter(
                array_map(static fn(array $etapa): int => (int) $etapa['timeconcluida'], $etapas),
                static fn(int $tempo): bool => $tempo > 0
            ));
            $ultimaconclusao = $conclusoes ? max($conclusoes) : 0;
            $saida[] = [
                'id' => $id,
                'name' => (string) $diario->title,
                'title' => (string) $diario->title,
                'tipo' => (string) $diario->tiponame,
                'timecreated' => (int) $diario->timecreated,
                'arquivada' => $arquivadaem > 0,
                'arquivadaem' => $arquivadaem,
                'etapaemt' => $ultimaconclusao > 0 ? $ultimaconclusao : (int) $diario->timecreated,
                'timeconcluido' => $arquivadaem > 0 ? $arquivadaem : $ultimaconclusao,
                'eventos' => (int) ($eventos[$id] ?? 0),
                'estudantes' => (int) ($alunos[$id] ?? 0),
                // Campos da etapa Diário de instrução: o curso do Moodle, as
                // ementas e as metodologias didáticas escolhidas.
                'curso' => (string) ($diario->cursodisplay ?? ''),
                'ementas' => count(comum::ids_array($diario->ementaids ?? '')),
                'metodologias' => count(comum::ids_array($diario->metodologiaids ?? '')),
                // Para o card "Relatório em PDF" (mesma forma da lista de presença).
                'projetoid' => (int) ($projetopordiario[$id] ?? 0),
                'unidadeids' => array_values($unidadespordiario[$id] ?? []),
                'eventosdatas' => $eventospordiario[$id] ?? [],
                'etapaatual' => $fluxos[$id]['atual'] ?? null,
                // Tarefa pendente do usuário logado: a lista destaca as linhas cuja
                // etapa atual é dele (análise ou arquivamento).
                'minhaetapa' => ($fluxos[$id]['atual'] ?? null) !== null
                    && (int) $fluxos[$id]['atual']['userid'] === (int) ($USER->id ?? 0)
                        ? (string) $fluxos[$id]['atual']['tipo']
                        : '',
                'etapastotal' => count($etapas),
                'etapasconcluidas' => count(array_filter(
                    $etapas,
                    static fn(array $etapa): bool => $etapa['situacao'] === tarefas::CONCLUIDA
                )),
                'pareceres' => $pareceres[$id] ?? [],
            ];
        }

        return $saida;
    }

    /**
     * Resumo dos avisos: tipo, modalidade, texto renderizado, situação e o
     * andamento do fluxo (etapas concluídas, etapa atual e tempos).
     *
     * Os tempos alimentam o progresso e o tempo na etapa das colunas da tabela:
     * `etapaemt` é o início da etapa atual (última conclusão ou criação) e
     * `timeconcluido` o fim do fluxo (arquivamento ou última conclusão).
     *
     * @return array
     */
    public static function resumo_publicacoes(): array {
        global $DB;

        $sql = "SELECT e.id, e.title, e.timecreated, e.arquivadaem,
                       t.title AS tiponame, p.texto, p.perfis, m.title AS modalidadenome,
                       m.perfis AS modalidadeperfis
                  FROM {" . enquetes::TABELA_ENQUETE . "} e
                  JOIN {" . enquetes::TABELA_TIPO . "} t ON t.id = e.tipoid
             LEFT JOIN {" . publicacoes::TABELA_POST . "} p ON p.publicacaoid = e.id
             LEFT JOIN {" . publicacoes::TABELA_MODALIDADE . "} m ON m.id = p.modalidadeid
                 WHERE e.modalidade = :modalidade
              ORDER BY e.timecreated DESC, e.id DESC";
        $publicacoes = $DB->get_records_sql($sql, ['modalidade' => publicacoes::MODALIDADE]);
        if (!$publicacoes) {
            return [];
        }

        $ids = array_map(static fn($item): int => (int) $item->id, $publicacoes);
        $fluxos = tarefas::fluxo_por_enquetes($ids);
        $pareceres = self::pareceres_por_enquete();

        $saida = [];
        foreach ($publicacoes as $publicacao) {
            $id = (int) $publicacao->id;
            $etapas = $fluxos[$id]['etapas'] ?? [];
            $arquivadaem = (int) $publicacao->arquivadaem;
            $conclusoes = array_values(array_filter(
                array_map(static fn(array $etapa): int => (int) $etapa['timeconcluida'], $etapas),
                static fn(int $tempo): bool => $tempo > 0
            ));
            $ultimaconclusao = $conclusoes ? max($conclusoes) : 0;
            $saida[] = [
                'id' => $id,
                'name' => (string) $publicacao->title,
                'title' => (string) $publicacao->title,
                'tipo' => (string) $publicacao->tiponame,
                'texto' => (string) ($publicacao->texto ?? ''),
                // Modalidade de aviso e visibilidade no Avisos da Caixa.
                'modalidade' => (string) ($publicacao->modalidadenome ?? ''),
                // Perfis que veem a modalidade de aviso na escolha (vazio = todos),
                // distintos da visibilidade do post (`perfis`).
                'modalidadeperfis' => comum::perfis_gravados($publicacao->modalidadeperfis ?? ''),
                'perfis' => self::perfis_do_aviso($publicacao->perfis ?? null),
                'timecreated' => (int) $publicacao->timecreated,
                'arquivada' => $arquivadaem > 0,
                'arquivadaem' => $arquivadaem,
                'etapaemt' => $ultimaconclusao > 0 ? $ultimaconclusao : (int) $publicacao->timecreated,
                'timeconcluido' => $arquivadaem > 0 ? $arquivadaem : $ultimaconclusao,
                'etapaatual' => $fluxos[$id]['atual'] ?? null,
                // Tarefa pendente do usuário logado: a lista destaca as linhas cuja
                // etapa atual é dele (análise ou arquivamento).
                'minhaetapa' => ($fluxos[$id]['atual'] ?? null) !== null
                    && (int) $fluxos[$id]['atual']['userid'] === (int) ($USER->id ?? 0)
                        ? (string) $fluxos[$id]['atual']['tipo']
                        : '',
                'etapastotal' => count($etapas),
                'etapasconcluidas' => count(array_filter(
                    $etapas,
                    static fn(array $etapa): bool => $etapa['situacao'] === tarefas::CONCLUIDA
                )),
                // Check-list do aviso (modalidade do informe): o relatório mostra o
                // andamento dos itens, como no informe (§11).
                'checklist' => tarefas::checklist($id),
                'pareceres' => $pareceres[$id] ?? [],
            ];
        }

        return $saida;
    }

    /**
     * Detalhe somente leitura de uma lista de presença ou aviso para o
     * relatório: identificação, conteúdo, fluxo e pareceres.
     *
     * @param int $enqueteid
     * @return array
     */
    public static function detalhar_registro(int $enqueteid): array {
        global $DB;

        $sql = "SELECT e.id, e.title, e.modalidade, e.timecreated,
                       e.arquivadaem, e.arquivadapor, e.usermodified, t.title AS tiponame,
                       m.title AS modalidadenome, m.perfis AS modalidadeperfis, p.perfis
                  FROM {" . enquetes::TABELA_ENQUETE . "} e
                  JOIN {" . enquetes::TABELA_TIPO . "} t ON t.id = e.tipoid
             LEFT JOIN {" . publicacoes::TABELA_MODALIDADE . "} m
                    ON m.id = e.modalidadeid AND e.modalidade = :modalidadeaviso
             LEFT JOIN {" . publicacoes::TABELA_POST . "} p ON p.publicacaoid = e.id
                 WHERE e.id = :id";
        $registro = $DB->get_record_sql(
            $sql,
            ['id' => $enqueteid, 'modalidadeaviso' => publicacoes::MODALIDADE]
        );
        if (!$registro) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $modalidade = (string) $registro->modalidade;
        if (
            !in_array(
                $modalidade,
                [listas_presenca::MODALIDADE, diarios::MODALIDADE, rotinas::MODALIDADE, publicacoes::MODALIDADE],
                true
            )
        ) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $criador = usuarios::por_ids([(int) $registro->usermodified]);
        // Quem arquivou: o card "Arquivada por" do detalhe de fluxo compartilhado (§12).
        $nomearquivador = '';
        if ((int) $registro->arquivadapor > 0) {
            $nomesarquivadores = usuarios::nomes_por_ids([(int) $registro->arquivadapor]);
            $nomearquivador = $nomesarquivadores[(int) $registro->arquivadapor] ?? '';
        }

        // A lista de presença imprime as unidades didáticas dos eventos, e o
        // evento guarda só os ids (JSON): os nomes saem resolvidos daqui.
        $lista = null;
        $unidades = [];
        if ($modalidade === listas_presenca::MODALIDADE) {
            $lista = listas_presenca::resultado($enqueteid);
            $unidades = self::unidades_dos_eventos($lista['eventos'] ?? []);
        } else if ($modalidade === diarios::MODALIDADE) {
            $lista = diarios::resultado($enqueteid);
        }

        return [
            'enquete' => [
                'id' => (int) $registro->id,
                'name' => (string) $registro->title,
                'title' => (string) $registro->title,
                'modalidade' => $modalidade,
                'timecreated' => (int) $registro->timecreated,
                'arquivada' => (int) $registro->arquivadaem > 0,
                'arquivadaem' => (int) $registro->arquivadaem,
                'arquivadapor' => $nomearquivador,
                'criadopor' => $criador[0]['nome'] ?? '',
            ],
            'tipo' => (string) $registro->tiponame,
            // Modalidade de aviso e visibilidade (perfis) do post.
            'modalidadeaviso' => $modalidade === publicacoes::MODALIDADE
                ? (string) ($registro->modalidadenome ?? '')
                : '',
            // Perfis que veem a modalidade de aviso na escolha (vazio = todos),
            // distintos da visibilidade do post (`perfis`, logo abaixo).
            'modalidadeperfis' => $modalidade === publicacoes::MODALIDADE
                ? comum::perfis_gravados($registro->modalidadeperfis ?? '')
                : [],
            'perfis' => $modalidade === publicacoes::MODALIDADE
                ? self::perfis_do_aviso($registro->perfis ?? null)
                : [],
            'texto' => $modalidade === publicacoes::MODALIDADE ? publicacoes::texto($enqueteid) : '',
            'campos' => $modalidade === publicacoes::MODALIDADE ? publicacoes::campos($enqueteid) : [],
            'lista' => $lista,
            // Diário de rotina: curso e registros (somente leitura).
            'rotina' => $modalidade === rotinas::MODALIDADE ? rotinas::resultado($enqueteid)['rotina'] : null,
            // Unidades didáticas dos eventos, pelo nome (impressão da lista).
            'unidades' => $unidades,
            // Check-list do snapshot: somente leitura no relatório (§11).
            'checklist' => $modalidade === publicacoes::MODALIDADE ? tarefas::checklist($enqueteid) : [],
            'etapas' => tarefas::listar_etapas($enqueteid),
            'etapaatual' => tarefas::etapa_atual_detalhada($enqueteid),
            'pareceres' => self::pareceres_da_enquete($enqueteid),
        ];
    }

    /**
     * Perfis que veem o aviso no Avisos, decodificados e validados.
     *
     * Lista vazia significa todos os perfis, como na gravação (§16).
     *
     * @param mixed $valor JSON da coluna `perfis` do post
     * @return string[]
     */
    private static function perfis_do_aviso($valor): array {
        $lista = is_array($valor) ? $valor : (json_decode((string) $valor, true) ?: []);
        $saida = [];
        foreach ($lista as $perfil) {
            $perfil = (string) $perfil;
            if (in_array($perfil, publicacoes::PERFIS, true)) {
                $saida[] = $perfil;
            }
        }
        return $saida;
    }

    /**
     * Unidades didáticas dos eventos de uma lista, pelo nome.
     *
     * O evento guarda `unidadeids` em JSON e a impressão do relatório mostra a
     * unidade de cada evento; a resolução fica no servidor para a tela receber
     * só id e nome.
     *
     * @param array $eventos eventos de `listas_presenca::resultado()`
     * @return array<int, array{id: int, nome: string}>
     */
    private static function unidades_dos_eventos(array $eventos): array {
        global $DB;

        $ids = [];
        foreach ($eventos as $evento) {
            foreach ((array) ($evento['unidadeids'] ?? []) as $unidadeid) {
                $ids[(int) $unidadeid] = (int) $unidadeid;
            }
        }
        if (!$ids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal(array_values($ids), SQL_PARAMS_NAMED, 'uni');
        $registros = $DB->get_records_select(
            'local_gestaoacademica_unidade_curricular',
            "id $insql",
            $params,
            'title ASC',
            'id, title'
        );
        $saida = [];
        foreach ($registros as $registro) {
            $saida[] = ['id' => (int) $registro->id, 'nome' => (string) $registro->title];
        }
        return $saida;
    }

    /**
     * Resultado consolidado de uma enquete para o relatório: estatísticas,
     * distribuição por questão, respostas de texto e pareceres.
     *
     * A agregação é feita no servidor porque a lista de respostas da tela é
     * limitada e os gráficos precisam de todos os registros da enquete. Questões
     * fechadas seguem as alternativas da modalidade, inclusive as que ficaram com
     * zero respostas; a numérica é ordenada pelo valor.
     *
     * @param int $enqueteid
     * @return array
     */
    public static function detalhar(int $enqueteid): array {
        global $DB;

        $sql = "SELECT e.id, e.title, e.anonima, e.userids, e.datainicio, e.datafim, e.arquivadaem,
                       e.arquivadapor, e.timecreated, e.usermodified, t.title AS tiponame,
                       m.title AS modalidadename, m.perguntas,
                       m.perfis AS modalidadeperfis
                  FROM {local_gestaoacademica_enquete} e
                  JOIN {local_gestaoacademica_fluxo_tipo} t ON t.id = e.tipoid
                  JOIN {local_gestaoacademica_enquete_modalidade} m ON m.id = e.modalidadeid
                 WHERE e.id = :id";
        $enquete = $DB->get_record_sql($sql, ['id' => $enqueteid]);
        if (!$enquete) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }

        $perguntas = json_decode((string) $enquete->perguntas, true) ?: [];
        // Mesmo detalhe de fluxo da Análise, do Arquivo e da Caixa (§12): o
        // relatório também precisa do criador e das etapas do snapshot.
        $criador = usuarios::por_ids([(int) $enquete->usermodified]);
        // Quem arquivou entra no card "Arquivada por" do detalhe de fluxo, como na
        // Análise, no Arquivo e na Caixa (§12).
        $nomearquivador = '';
        if ((int) $enquete->arquivadapor > 0) {
            $nomesarquivadores = usuarios::nomes_por_ids([(int) $enquete->arquivadapor]);
            $nomearquivador = $nomesarquivadores[(int) $enquete->arquivadapor] ?? '';
        }
        $registros = $DB->get_records(
            'local_gestaoacademica_resposta',
            ['enqueteid' => $enqueteid],
            'timecreated ASC, id ASC'
        );
        $anonima = (bool) $enquete->anonima;
        $nomes = $anonima ? [] : usuarios::nomes_por_ids(array_map(
            static fn($registro) => (int) $registro->userid,
            $registros
        ));
        $removido = get_string('usuario_removido', 'local_gestaoacademica');

        // Acumula por índice da pergunta: texto para curta/longa, valores para os demais tipos.
        $acumulado = [];
        foreach ($registros as $registro) {
            $respostas = json_decode((string) $registro->respostas, true) ?: [];
            $respondente = $anonima ? '' : ($nomes[(int) $registro->userid] ?? $removido);
            foreach (array_values($perguntas) as $indice => $pergunta) {
                $valor = self::texto_resposta($respostas[$indice] ?? '');
                if ($valor === '') {
                    continue;
                }
                if (!isset($acumulado[$indice])) {
                    $acumulado[$indice] = ['valores' => [], 'textos' => []];
                }
                $tipo = (string) ($pergunta['tipo'] ?? '');
                if (in_array($tipo, ['curta', 'longa'], true)) {
                    $acumulado[$indice]['textos'][] = [
                        'resposta' => $valor,
                        'respondente' => $respondente,
                        'timecreated' => (int) $registro->timecreated,
                    ];
                } else {
                    $acumulado[$indice]['valores'][] = $valor;
                }
            }
        }

        $resultado = [];
        foreach (array_values($perguntas) as $indice => $pergunta) {
            $tipo = (string) ($pergunta['tipo'] ?? '');
            // Rótulo não pede resposta: fica fora das estatísticas e dos gráficos.
            if ($tipo === 'rotulo') {
                continue;
            }
            $alternativas = array_map('strval', $pergunta['alternativas'] ?? []);
            $valores = $acumulado[$indice]['valores'] ?? [];
            $textos = $acumulado[$indice]['textos'] ?? [];
            $contagem = array_count_values($valores);

            if (in_array($tipo, ['alternativas5', 'escala10', 'likert5'], true)) {
                $rotulos = $alternativas;
            } else {
                $rotulos = array_keys($contagem);
                sort($rotulos, SORT_NATURAL);
            }
            // O Likert leva o peso de cada rótulo: a exportação do resultado usa a nota
            // (5 para concordo totalmente, 1 para discordo totalmente).
            $pesos = $tipo === 'likert5'
                ? (array) ($pergunta['pesos'] ?? enquetes::PESOS_LIKERT) + enquetes::PESOS_LIKERT
                : [];
            $distribuicao = [];
            foreach ($rotulos as $rotulo) {
                $item = [
                    'rotulo' => (string) $rotulo,
                    'total' => (int) ($contagem[$rotulo] ?? 0),
                ];
                if ($pesos) {
                    $item['peso'] = (int) ($pesos[$rotulo] ?? 0);
                }
                $distribuicao[] = $item;
            }

            $media = null;
            if (in_array($tipo, ['numerica', 'escala10'], true)) {
                $numeros = array_values(array_filter(array_map(
                    static fn($valor) => is_numeric($valor) ? (float) $valor : null,
                    $valores
                ), static fn($valor) => $valor !== null));
                if ($numeros) {
                    $media = round(array_sum($numeros) / count($numeros), 1);
                }
            } else if ($tipo === 'likert5') {
                // Média ponderada pelo peso de cada rótulo (5 = discordo totalmente).
                $soma = 0;
                $quantidade = 0;
                foreach ($contagem as $rotulo => $total) {
                    $peso = (int) ($pesos[$rotulo] ?? 0);
                    if ($peso <= 0) {
                        continue;
                    }
                    $soma += $peso * (int) $total;
                    $quantidade += (int) $total;
                }
                $media = $quantidade ? round($soma / $quantidade, 1) : null;
            }

            $resultado[] = [
                'ordem' => (int) ($pergunta['ordem'] ?? $indice + 1),
                'tipo' => $tipo,
                'enunciado' => (string) ($pergunta['enunciado'] ?? ''),
                'alternativas' => $alternativas,
                'total' => count($valores) + count($textos),
                'distribuicao' => $distribuicao,
                'textos' => $textos,
                'media' => $media,
            ];
        }

        $enviados = count(comum::ids_array($enquete->userids));
        $respondidos = count($registros);

        return [
            'enquete' => [
                'id' => (int) $enquete->id,
                'name' => $enquete->title,
                'title' => $enquete->title,
                'anonima' => $anonima,
                'tipo' => $enquete->tiponame,
                'modalidade' => $enquete->modalidadename,
                // Perfis que veem a modalidade na escolha (vazio = todos): o CSV do
                // relatório leva a mesma coluna `perfis` do CSV da etapa.
                'modalidadeperfis' => comum::perfis_gravados($enquete->modalidadeperfis ?? ''),
                'datainicio' => (int) $enquete->datainicio,
                'datafim' => (int) $enquete->datafim,
                'timecreated' => (int) $enquete->timecreated,
                'arquivadaem' => (int) $enquete->arquivadaem,
                'arquivada' => (int) $enquete->arquivadaem > 0,
                'criadopor' => $criador[0]['nome'] ?? '',
            ],
            'estatisticas' => [
                'enviados' => $enviados,
                'respondidos' => $respondidos,
                'pendentes' => max(0, $enviados - $respondidos),
                'taxa' => $enviados ? (int) round($respondidos / $enviados * 100) : 0,
            ],
            'perguntas' => $resultado,
            // Respostas de cada respondente, no mesmo formato do detalhe de fluxo
            // (§12): a tela mostra as respostas por pergunta e a lista por
            // respondente. A anônima sai sem o usuário, como na exportação.
            'respostas' => self::respostas(self::LIMITE_EXPORTACAO, [$enqueteid]),
            'etapas' => tarefas::listar_etapas($enqueteid),
            'etapaatual' => tarefas::etapa_atual_detalhada($enqueteid),
            'pareceres' => self::pareceres_da_enquete($enqueteid),
            'arquivadapor' => $nomearquivador,
            // Trilha de movimentações do registro: o mesmo bloco que a Análise, o
            // Arquivo e a Caixa mostram no detalhe de fluxo (§12).
            'movimentos' => caixas::movimentos($enqueteid),
        ];
    }

    /** Limite de enquetes de um relatório agregado (card Relatórios). */
    public const MAX_AGREGADO = 200;

    /**
     * Resultado agregado das enquetes escolhidas, para o PDF do card Relatórios
     * do relatório de enquetes: as enquetes com a **mesma modalidade** (as mesmas
     * perguntas) são somadas num grupo só. Cada pergunta traz a distribuição em
     * valores inteiros e em porcentagem (sobre as respostas da pergunta), a média
     * das numéricas/escala/Likert recalculada sobre os valores brutos de todas as
     * enquetes do grupo e, nas abertas, os textos (sem o respondente).
     *
     * @param int[] $enqueteids
     * @return array{grupos: array<int, array>}
     */
    public static function agregar_enquetes(array $enqueteids): array {
        global $DB;
        $ids = array_slice(comum::ids_array($enqueteids), 0, self::MAX_AGREGADO);
        if (!$ids) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        [$in, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
        $params['modalidade'] = 'enquete';
        $enquetes = $DB->get_records_sql(
            "SELECT e.id, e.title, e.userids, e.datainicio, e.datafim, e.anonima, e.modalidadeid,
                    m.title AS modalidadename, m.perguntas
               FROM {local_gestaoacademica_enquete} e
               JOIN {local_gestaoacademica_enquete_modalidade} m ON m.id = e.modalidadeid
              WHERE e.id $in AND e.modalidade = :modalidade
           ORDER BY m.title ASC, e.datainicio ASC, e.id ASC", $params);
        if (!$enquetes) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        // Respostas de todas as enquetes numa consulta, agrupadas por enquete.
        [$inr, $paramsr] = $DB->get_in_or_equal(array_keys($enquetes), SQL_PARAMS_NAMED);
        $respostas = [];
        foreach ($DB->get_recordset_select('local_gestaoacademica_resposta', "enqueteid $inr", $paramsr,
                'timecreated ASC, id ASC', 'id, enqueteid, respostas') as $registro) {
            $respostas[(int) $registro->enqueteid][] = json_decode((string) $registro->respostas, true) ?: [];
        }

        $grupos = [];
        foreach ($enquetes as $enquete) {
            $modalidadeid = (int) $enquete->modalidadeid;
            if (!isset($grupos[$modalidadeid])) {
                $grupos[$modalidadeid] = [
                    'modalidadeid' => $modalidadeid,
                    'modalidade' => (string) $enquete->modalidadename,
                    'perguntas' => json_decode((string) $enquete->perguntas, true) ?: [],
                    'enquetes' => [],
                    'respostas' => [],
                    'enviados' => 0,
                ];
            }
            $enviados = count(comum::ids_array($enquete->userids));
            $lista = $respostas[(int) $enquete->id] ?? [];
            $grupos[$modalidadeid]['enquetes'][] = [
                'id' => (int) $enquete->id,
                'title' => (string) $enquete->title,
                'datainicio' => (int) $enquete->datainicio,
                'datafim' => (int) $enquete->datafim,
                'anonima' => (bool) $enquete->anonima,
                'enviados' => $enviados,
                'respondidos' => count($lista),
            ];
            $grupos[$modalidadeid]['enviados'] += $enviados;
            array_push($grupos[$modalidadeid]['respostas'], ...$lista);
        }

        $saida = [];
        foreach ($grupos as $grupo) {
            $respondidos = count($grupo['respostas']);
            $saida[] = [
                'modalidadeid' => $grupo['modalidadeid'],
                'modalidade' => $grupo['modalidade'],
                'enquetes' => $grupo['enquetes'],
                'estatisticas' => [
                    'enviados' => $grupo['enviados'],
                    'respondidos' => $respondidos,
                    'pendentes' => max(0, $grupo['enviados'] - $respondidos),
                    'taxa' => self::percentual($respondidos, $grupo['enviados']),
                ],
                'perguntas' => self::agregar_perguntas($grupo['perguntas'], $grupo['respostas']),
            ];
        }
        return ['grupos' => $saida];
    }

    /**
     * Distribuição de cada pergunta respondível sobre um conjunto de respostas
     * (a mesma regra do `detalhar()`: rótulo fica de fora, Likert com peso).
     *
     * @param array $perguntas perguntas da modalidade
     * @param array $respostas lista de respostas (cada uma, lista por índice da pergunta)
     * @return array
     */
    private static function agregar_perguntas(array $perguntas, array $respostas): array {
        $resultado = [];
        $numero = 0;
        foreach (array_values($perguntas) as $indice => $pergunta) {
            $tipo = (string) ($pergunta['tipo'] ?? '');
            if ($tipo === 'rotulo') {
                continue;
            }
            $numero++;
            $valores = [];
            foreach ($respostas as $resposta) {
                $valor = self::texto_resposta($resposta[$indice] ?? '');
                if ($valor !== '') {
                    $valores[] = $valor;
                }
            }
            $total = count($valores);
            $aberta = in_array($tipo, ['curta', 'longa'], true);
            $alternativas = array_map('strval', $pergunta['alternativas'] ?? []);
            $pesos = $tipo === 'likert5'
                ? (array) ($pergunta['pesos'] ?? enquetes::PESOS_LIKERT) + enquetes::PESOS_LIKERT
                : [];
            $distribuicao = [];
            $media = null;
            if (!$aberta) {
                $contagem = array_count_values($valores);
                if (in_array($tipo, ['alternativas5', 'escala10', 'likert5'], true) && $alternativas) {
                    $rotulos = $alternativas;
                    // Valor fora das alternativas (modalidade editada) ainda conta.
                    foreach (array_keys($contagem) as $rotulo) {
                        if (!in_array((string) $rotulo, $rotulos, true)) {
                            $rotulos[] = (string) $rotulo;
                        }
                    }
                } else {
                    $rotulos = array_map('strval', array_keys($contagem));
                    sort($rotulos, SORT_NATURAL);
                }
                foreach ($rotulos as $rotulo) {
                    $quantidade = (int) ($contagem[$rotulo] ?? 0);
                    $item = [
                        'rotulo' => (string) $rotulo,
                        'total' => $quantidade,
                        'percentual' => self::percentual($quantidade, $total, 1),
                    ];
                    if ($pesos) {
                        $item['peso'] = (int) ($pesos[$rotulo] ?? 0);
                    }
                    $distribuicao[] = $item;
                }
                if (in_array($tipo, ['numerica', 'escala10'], true)) {
                    $numeros = array_map('floatval', array_filter($valores, 'is_numeric'));
                    $media = $numeros ? round(array_sum($numeros) / count($numeros), 1) : null;
                } else if ($pesos) {
                    $soma = 0;
                    $quantidade = 0;
                    foreach ($contagem as $rotulo => $vezes) {
                        $peso = (int) ($pesos[$rotulo] ?? 0);
                        if ($peso > 0) {
                            $soma += $peso * (int) $vezes;
                            $quantidade += (int) $vezes;
                        }
                    }
                    $media = $quantidade ? round($soma / $quantidade, 1) : null;
                }
            }
            $resultado[] = [
                'numero' => $numero,
                'tipo' => $tipo,
                'enunciado' => (string) ($pergunta['enunciado'] ?? ''),
                'total' => $total,
                'distribuicao' => $distribuicao,
                'media' => $media,
                'textos' => $aberta ? $valores : [],
            ];
        }
        return $resultado;
    }

    /**
     * Porcentagem de `parte` em `todo` (0 sem total).
     *
     * @param int $parte
     * @param int $todo
     * @param int $casas casas decimais
     * @return float|int
     */
    private static function percentual(int $parte, int $todo, int $casas = 0) {
        if ($todo <= 0) {
            return 0;
        }
        $valor = round($parte / $todo * 100, $casas);
        return $casas === 0 ? (int) $valor : $valor;
    }

    /**
     * Pareceres de uma enquete, do mais antigo para o mais novo (um por etapa).
     *
     * @param int $enqueteid
     * @return array<int, array{usuario: string, parecer: string, timemodified: int}>
     */
    public static function pareceres_da_enquete(int $enqueteid): array {
        global $DB;
        $registros = $DB->get_records(
            'local_gestaoacademica_parecer',
            ['enqueteid' => $enqueteid],
            'timemodified ASC, id ASC'
        );
        $nomes = usuarios::nomes_por_ids(array_map(static fn($registro) => (int) $registro->userid, $registros));
        $saida = [];
        foreach ($registros as $registro) {
            $saida[] = [
                'usuario' => $nomes[(int) $registro->userid] ?? get_string('usuario_removido', 'local_gestaoacademica'),
                'parecer' => (string) $registro->parecer,
                'timemodified' => (int) $registro->timemodified,
            ];
        }
        return $saida;
    }

    /**
     * Pareceres gravados, agrupados por enquete e na ordem das etapas.
     *
     * Com o fluxo por tarefas cada etapa de análise tem o seu parecer: a mesma
     * enquete pode ter vários, um por responsável.
     *
     * @return array<int, array<int, array{usuario: string, parecer: string, timemodified: int}>>
     */
    public static function pareceres_por_enquete(): array {
        global $DB;
        $registros = $DB->get_records('local_gestaoacademica_parecer', null, 'timemodified ASC, id ASC');
        $nomes = usuarios::nomes_por_ids(array_map(static fn($registro) => (int) $registro->userid, $registros));
        $saida = [];
        foreach ($registros as $registro) {
            $saida[(int) $registro->enqueteid][] = [
                'usuario' => $nomes[(int) $registro->userid] ?? get_string('usuario_removido', 'local_gestaoacademica'),
                'parecer' => (string) $registro->parecer,
                'timemodified' => (int) $registro->timemodified,
            ];
        }
        return $saida;
    }

    /**
     * Converte o valor gravado em texto exibível.
     *
     * @param mixed $valor
     * @return string
     */
    private static function texto_resposta($valor): string {
        if (is_array($valor)) {
            return json_encode($valor, JSON_UNESCAPED_UNICODE) ?: '';
        }
        if ($valor === null) {
            return '';
        }
        return trim((string) $valor);
    }

    /**
     * Resumo das programações: a entidade final do fluxo, com a agenda, a modalidade
     * de horário, os dias, os eventos e as unidades didáticas.
     *
     * Dias, eventos e unidades saem em consultas por lote (sem consulta por
     * programação) e alimentam as colunas da tabela e os gráficos da tela.
     *
     * @return array
     */
    public static function resumo_programacao(bool $comintegracao = false): array {
        global $DB;

        // A modalidade de horário vem da agenda (a programação herda dela).
        $sql = "SELECT p.id, p.agendaid, a.modalidadeid, p.timecreated, p.timemodified,
                       a.title AS agendanome, a.title AS agendacode,
                       m.title AS modalidadenome, m.title AS modalidadecode
                  FROM {" . programacao::TABELA_PROGRAMACAO . "} p
                  JOIN {" . programacao::TABELA_AGENDA . "} a ON a.id = p.agendaid
                  JOIN {" . programacao::TABELA_MODALIDADE . "} m ON m.id = a.modalidadeid
              ORDER BY a.title ASC, p.id ASC";
        $programacoes = $DB->get_records_sql($sql);
        if (!$programacoes) {
            return [];
        }

        $programacaoids = array_map(static fn($item): int => (int) $item->id, $programacoes);
        $dados = self::dados_das_programacoes($programacaoids);
        // O cruzamento só entra quando o usuário também pode consultar diários.
        // É agregado: não expõe títulos, docentes ou dados de discentes.
        $integracao = $comintegracao ? self::integracao_diarios_programacao($programacaoids) : [];

        $saida = [];
        foreach ($programacoes as $programa) {
            $id = (int) $programa->id;
            $dias = $dados['dias'][$id] ?? [];
            $eventos = $dados['eventos'][$id] ?? [];
            // Nomes distintos das unidades usadas por esta programação.
            $unidades = [];
            foreach (array_keys($dados['unidades'][$id] ?? []) as $unidadeid) {
                $nome = $dados['nomes'][(int) $unidadeid] ?? '';
                if ($nome !== '') {
                    $unidades[$nome] = true;
                }
            }
            ksort($dias);
            $saida[] = [
                'id' => $id,
                'agendaid' => (int) $programa->agendaid,
                'agendanome' => (string) $programa->agendanome,
                'agendacode' => (string) $programa->agendacode,
                'modalidadeid' => (int) $programa->modalidadeid,
                'modalidadenome' => (string) $programa->modalidadenome,
                'modalidadecode' => (string) $programa->modalidadecode,
                'timecreated' => (int) $programa->timecreated,
                'timemodified' => (int) $programa->timemodified,
                'totaldias' => count($dias),
                'totaleventos' => count($eventos),
                'totalunidades' => count($unidades),
                'unidades' => array_keys($unidades),
                'primeirodia' => $dias ? (int) array_key_first($dias) : 0,
                'ultimodia' => $dias ? (int) array_key_last($dias) : 0,
                'dias' => array_map(
                    static fn(int $data, int $total): array => ['data' => $data, 'eventos' => $total],
                    array_keys($dias),
                    array_values($dias)
                ),
                'integracao' => $integracao[$id] ?? null,
            ];
        }

        return $saida;
    }

    /**
     * Indicadores agregados do vínculo entre eventos programados e diários.
     *
     * O evento é considerado vinculado quando existe relação em diario_evento
     * com um diário ainda existente. Isso não comprova execução da aula.
     *
     * @param int[] $programacaoids
     * @return array<int, array{eventostotais:int,eventosvinculados:int,eventossemvinculo:int,diariosvinculados:int,percentualvinculado:float}>
     */
    private static function integracao_diarios_programacao(array $programacaoids): array {
        global $DB;

        $programacaoids = comum::ids_array($programacaoids);
        if (!$programacaoids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($programacaoids, SQL_PARAMS_NAMED, 'intprg');
        // Agregação no banco: COUNT DISTINCT evita duplicar o evento quando
        // ele aparece em mais de um diário e evita listas grandes de eventoid.
        $registros = $DB->get_records_sql(
            "SELECT d.programacaoid,
                    COUNT(DISTINCT ev.id) AS eventostotais,
                    COUNT(DISTINCT CASE WHEN di.id IS NOT NULL THEN ev.id ELSE NULL END) AS eventosvinculados,
                    COUNT(DISTINCT di.id) AS diariosvinculados
               FROM {" . programacao::TABELA_EVENTO . "} ev
               JOIN {" . programacao::TABELA_DIA . "} d ON d.id = ev.diaid
          LEFT JOIN {" . diarios::TABELA_EVENTO . "} de ON de.eventoid = ev.id
          LEFT JOIN {" . diarios::TABELA . "} di ON di.id = de.diarioid
              WHERE d.programacaoid $insql
           GROUP BY d.programacaoid",
            $params
        );

        $saida = [];
        foreach ($programacaoids as $programacaoid) {
            $registro = $registros[$programacaoid] ?? null;
            $eventostotais = (int) ($registro->eventostotais ?? 0);
            $eventosvinculados = (int) ($registro->eventosvinculados ?? 0);
            $saida[$programacaoid] = [
                'eventostotais' => $eventostotais,
                'eventosvinculados' => $eventosvinculados,
                'eventossemvinculo' => max(0, $eventostotais - $eventosvinculados),
                'diariosvinculados' => (int) ($registro->diariosvinculados ?? 0),
                'percentualvinculado' => $eventostotais > 0
                    ? round(($eventosvinculados / $eventostotais) * 100, 1)
                    : 0.0,
            ];
        }
        return $saida;
    }

    /**
     * Detalhe somente leitura de uma programação: agenda, modalidade, dias com os
     * eventos e as unidades didáticas, além das métricas do período.
     *
     * @param int $programacaoid
     * @return array
     */
    public static function detalhar_programacao(int $programacaoid): array {
        global $DB;

        if ($programacaoid <= 0) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $sql = "SELECT p.id, p.agendaid, a.modalidadeid, p.timecreated, p.timemodified,
                       a.title AS agendanome, a.title AS agendacode,
                       m.title AS modalidadenome, m.title AS modalidadecode
                  FROM {" . programacao::TABELA_PROGRAMACAO . "} p
                  JOIN {" . programacao::TABELA_AGENDA . "} a ON a.id = p.agendaid
                  JOIN {" . programacao::TABELA_MODALIDADE . "} m ON m.id = a.modalidadeid
                 WHERE p.id = :id";
        $registro = $DB->get_record_sql($sql, ['id' => $programacaoid]);
        if (!$registro) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }

        $dados = self::dados_das_programacoes([$programacaoid]);
        $eventospordia = [];
        $minutos = 0;
        $totaleventos = 0;
        foreach ($dados['eventos'][$programacaoid] ?? [] as $evento) {
            $eventospordia[(int) $evento['data']][] = $evento;
            $minutos += max(0, self::minutos_do_horario($evento['endtime'])
                - self::minutos_do_horario($evento['starttime']));
            $totaleventos++;
        }

        $datas = array_keys($dados['dias'][$programacaoid] ?? []);
        sort($datas);
        $dias = [];
        foreach ($datas as $data) {
            $dias[] = [
                'data' => (int) $data,
                'eventos' => $eventospordia[(int) $data] ?? [],
            ];
        }

        $unidades = [];
        foreach (($dados['unidades'][$programacaoid] ?? []) as $unidadeid => $total) {
            $unidades[] = [
                'id' => (int) $unidadeid,
                'nome' => $dados['nomes'][(int) $unidadeid] ?? ('#' . (int) $unidadeid),
                'eventos' => (int) $total,
            ];
        }
        usort($unidades, static fn(array $a, array $b): int =>
            $b['eventos'] <=> $a['eventos'] ?: strcmp($a['nome'], $b['nome']));

        return [
            'id' => (int) $registro->id,
            'agenda' => [
                'id' => (int) $registro->agendaid,
                'name' => (string) $registro->agendanome,
                'title' => (string) $registro->agendacode,
            ],
            'modalidade' => [
                'id' => (int) $registro->modalidadeid,
                'name' => (string) $registro->modalidadenome,
                'title' => (string) $registro->modalidadecode,
            ],
            'timecreated' => (int) $registro->timecreated,
            'timemodified' => (int) $registro->timemodified,
            'dias' => $dias,
            'unidades' => $unidades,
            'metricas' => [
                'dias' => count($dias),
                'eventos' => $totaleventos,
                'unidades' => count($unidades),
                'cargahoras' => round($minutos / 60, 1),
                'mediaeventos' => $dias ? round($totaleventos / count($dias), 1) : 0,
            ],
        ];
    }

    /**
     * Dias, eventos e unidades de um conjunto de programações, em três consultas.
     *
     * @param int[] $ids
     * @return array{dias: array, eventos: array, unidades: array, nomes: array}
     */
    private static function dados_das_programacoes(array $ids): array {
        global $DB;

        $ids = comum::ids_array($ids);
        $saida = ['dias' => [], 'eventos' => [], 'unidades' => [], 'nomes' => []];
        if (!$ids) {
            return $saida;
        }

        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'prg');
        $dias = $DB->get_records_sql(
            "SELECT d.id, d.programacaoid, d.data
               FROM {" . programacao::TABELA_DIA . "} d
              WHERE d.programacaoid $insql
           ORDER BY d.data ASC",
            $params
        );
        $eventos = $DB->get_records_sql(
            "SELECT e.id, e.diaid, d.programacaoid, d.data, e.name, e.starttime, e.endtime,
                    e.unidadeids, e.sortorder
               FROM {" . programacao::TABELA_EVENTO . "} e
               JOIN {" . programacao::TABELA_DIA . "} d ON d.id = e.diaid
              WHERE d.programacaoid $insql
           ORDER BY d.data ASC, e.sortorder ASC, e.id ASC",
            $params
        );

        // Nomes das unidades citadas, numa consulta só; ids removidos ficam sem nome.
        $usadas = [];
        foreach ($eventos as $evento) {
            foreach (comum::ids_array($evento->unidadeids) as $unidadeid) {
                $usadas[$unidadeid] = true;
            }
        }
        if ($usadas) {
            foreach ($DB->get_records_list(unidades::TABELA_UNIDADE, 'id', array_keys($usadas), '', 'id, title') as $unidade) {
                $saida['nomes'][(int) $unidade->id] = (string) $unidade->title;
            }
        }

        foreach ($dias as $dia) {
            $saida['dias'][(int) $dia->programacaoid][(int) $dia->data] = 0;
        }
        $reprogramacoes = listas_presenca::reprogramacoes_por_eventos(array_map(
            static fn($evento): int => (int) $evento->id,
            array_values($eventos)
        ));
        foreach ($eventos as $evento) {
            $programacaoid = (int) $evento->programacaoid;
            $data = (int) $evento->data;
            $unidadeids = comum::ids_array($evento->unidadeids);
            $saida['dias'][$programacaoid][$data] = ($saida['dias'][$programacaoid][$data] ?? 0) + 1;
            foreach ($unidadeids as $unidadeid) {
                $saida['unidades'][$programacaoid][$unidadeid] = ($saida['unidades'][$programacaoid][$unidadeid] ?? 0) + 1;
            }
            $saida['eventos'][$programacaoid][] = [
                'id' => (int) $evento->id,
                'data' => $data,
                'name' => (string) $evento->name,
                'starttime' => (string) $evento->starttime,
                'endtime' => (string) $evento->endtime,
                'unidadeids' => $unidadeids,
                'unidades' => array_values(array_filter(array_map(
                    static fn(int $id): ?string => $saida['nomes'][$id] ?? null,
                    $unidadeids
                ))),
                'reprogramacoes' => $reprogramacoes[(int) $evento->id] ?? [],
            ];
        }

        return $saida;
    }

    /**
     * Converte um horário HH:MM em minutos desde a meia-noite.
     *
     * @param string $hora
     * @return int
     */
    private static function minutos_do_horario(string $hora): int {
        $partes = explode(':', $hora);
        return ((int) ($partes[0] ?? 0)) * 60 + ((int) ($partes[1] ?? 0));
    }

    /**
     * Resumo dos cursos acadêmicos, com o vínculo, o projeto pedagógico e o
     * currículo já resolvidos.
     *
     * Um curso pode ter mais de um vínculo: a lista usa o mais recente (maior
     * id) e informa a quantidade, para a tela não esconder o dado. Sem vínculo,
     * o curso continua na lista com a situação `sem`.
     *
     * @return array
     */
    public static function resumo_cursos(): array {
        global $DB;

        $registros = $DB->get_records(cursos::TABELA_CURSO, null, 'title ASC, id ASC');
        if (!$registros) {
            return [];
        }

        $tipos = $DB->get_records_menu(cursos::TABELA_TIPO, null, '', 'id, title');
        $vinculos = self::vinculos_dos_cursos();
        $totais = self::totais_dos_curriculos(array_map(
            static fn(array $item): int => $item['curriculoid'],
            array_filter($vinculos, static fn(array $item): bool => $item['curriculoid'] > 0)
        ));

        $saida = [];
        foreach ($registros as $registro) {
            $id = (int) $registro->id;
            $vinculo = $vinculos[$id] ?? null;
            $totaisdovinculo = $vinculo && $vinculo['curriculoid'] > 0
                ? ($totais[$vinculo['curriculoid']] ?? ['unidades' => 0, 'carga' => 0])
                : ['unidades' => 0, 'carga' => 0];
            $saida[] = [
                'id' => $id,
                'name' => (string) $registro->title,
                'title' => (string) $registro->title,
                'tipoid' => (int) ($registro->tipoid ?? 0),
                'tiponome' => (string) ($tipos[(int) ($registro->tipoid ?? 0)] ?? ''),
                // Sigla do curso: o campo que a etapa Curso pede (§16).
                'sigla' => (string) ($registro->sigla ?? ''),
                'timecreated' => (int) $registro->timecreated,
                'timemodified' => (int) $registro->timemodified,
                'vinculoid' => $vinculo['id'] ?? 0,
                'totalvinculos' => $vinculo['total'] ?? 0,
                'projetoid' => $vinculo['projetoid'] ?? 0,
                'projetonome' => $vinculo['projetonome'] ?? '',
                'curriculoid' => $vinculo['curriculoid'] ?? 0,
                'curriculonome' => $vinculo['curriculonome'] ?? '',
                'curriculodatainicio' => $vinculo['curriculodatainicio'] ?? 0,
                'perfilid' => $vinculo['perfilid'] ?? 0,
                'perfilnome' => $vinculo['perfilnome'] ?? '',
                'turmaids' => $vinculo['turmaids'] ?? [],
                'turmas' => $vinculo['turmas'] ?? [],
                'especialidadeids' => $vinculo['especialidadeids'] ?? [],
                'especialidades' => $vinculo['especialidades'] ?? [],
                'totalunidades' => $totaisdovinculo['unidades'],
                'cargahorariatotal' => $totaisdovinculo['carga'],
                'situacaovinculo' => $vinculo['situacao'] ?? 'sem',
            ];
        }

        return $saida;
    }

    /**
     * Detalhe somente leitura do curso acadêmico: vínculo, projeto pedagógico,
     * currículo com as unidades (ementas, conteúdos e competências), avaliações,
     * perfil por competências, turmas e especialidades.
     *
     * Tudo sai em consultas por lote — nenhuma consulta por unidade didática.
     *
     * @param int $cursoid
     * @return array
     */
    public static function detalhar_curso(int $cursoid): array {
        global $DB;

        if ($cursoid <= 0) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $registro = $DB->get_record(cursos::TABELA_CURSO, ['id' => $cursoid]);
        if (!$registro) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }

        $vinculos = self::vinculos_dos_cursos();
        $vinculo = $vinculos[$cursoid] ?? null;
        $projeto = null;
        $curriculo = null;
        $perfil = null;
        if ($vinculo && $vinculo['projetoid'] > 0) {
            $registroprojeto = $DB->get_record(projetos::TABELA, ['id' => $vinculo['projetoid']]);
            if ($registroprojeto) {
                // Projeto pedagógico com os campos atuais da etapa Projeto: sigla,
                // descrição, regra de frequência, currículo e perfil herdados e a
                // regra da nota da unidade (modalidades e pesos).
                $projeto = [
                    'id' => (int) $registroprojeto->id,
                    'name' => (string) $registroprojeto->title,
                    'title' => (string) $registroprojeto->title,
                    'description' => (string) ($registroprojeto->description ?? ''),
                    'sigla' => (string) ($registroprojeto->sigla ?? ''),
                    'frequencia' => (int) ($registroprojeto->frequencia ?? 0),
                    'regranota' => projetos::regra((int) $registroprojeto->id),
                    'curriculoid' => (int) ($registroprojeto->curriculoid ?? 0),
                    'curriculonome' => (string) ($vinculo['curriculonome'] ?? ''),
                    'perfilid' => (int) ($registroprojeto->perfilid ?? 0),
                    'perfilnome' => (string) ($vinculo['perfilnome'] ?? ''),
                    'timecreated' => (int) $registroprojeto->timecreated,
                    'timemodified' => (int) $registroprojeto->timemodified,
                ];
            }
        }
        if ($vinculo && $vinculo['curriculoid'] > 0) {
            $registrocurriculo = $DB->get_record(curriculos::TABELA_CURRICULO, ['id' => $vinculo['curriculoid']]);
            if ($registrocurriculo) {
                $curriculo = [
                    'id' => (int) $registrocurriculo->id,
                    'name' => (string) $registrocurriculo->title,
                    'title' => (string) $registrocurriculo->title,
                    'description' => (string) ($registrocurriculo->description ?? ''),
                    'datainicio' => (int) ($registrocurriculo->datainicio ?? 0),
                ];
            }
        }
        if ($vinculo && $vinculo['perfilid'] > 0) {
            $registroperfil = $DB->get_record(competencias::TABELA_PERFIL, ['id' => $vinculo['perfilid']]);
            if ($registroperfil) {
                // Competências do perfil, na ordem gravada: o relatório curricular
                // conta os conteúdos do currículo relacionados com cada uma.
                $idscompetencias = comum::ids_array($registroperfil->competenciaids ?? '');
                $registroscompetencias = $idscompetencias
                    ? $DB->get_records_list(competencias::TABELA_COMPETENCIA, 'id', $idscompetencias, '',
                        'id, title, description')
                    : [];
                $competenciasdoperfil = [];
                foreach ($idscompetencias as $idcompetencia) {
                    if (isset($registroscompetencias[$idcompetencia])) {
                        $competenciasdoperfil[] = [
                            'id' => $idcompetencia,
                            'title' => (string) $registroscompetencias[$idcompetencia]->title,
                            'description' => (string) ($registroscompetencias[$idcompetencia]->description ?? ''),
                        ];
                    }
                }
                $perfil = [
                    'id' => (int) $registroperfil->id,
                    'name' => (string) $registroperfil->title,
                    'title' => (string) $registroperfil->title,
                    'competencias' => $competenciasdoperfil,
                ];
            }
        }

        $vinculosuc = $curriculo ? self::unidades_do_curriculo($curriculo['id']) : [];
        $avaliacoes = $curriculo
            ? self::avaliacoes_do_curriculo($curriculo['id'], array_column($vinculosuc, 'unidadecurricularid'))
            : [];

        return [
            'id' => (int) $registro->id,
            'name' => (string) $registro->title,
            'title' => (string) $registro->title,
            'tiponome' => $vinculo['tiponome'] ?? (string) $DB->get_field(
                cursos::TABELA_TIPO,
                'title',
                ['id' => (int) ($registro->tipoid ?? 0)],
                IGNORE_MISSING
            ),
            'timecreated' => (int) $registro->timecreated,
            'timemodified' => (int) $registro->timemodified,
            'totalvinculos' => $vinculo['total'] ?? 0,
            'situacaovinculo' => $vinculo['situacao'] ?? 'sem',
            'projeto' => $projeto,
            'curriculo' => $curriculo,
            'perfil' => $perfil,
            'turmas' => $vinculo['turmas'] ?? [],
            'especialidades' => $vinculo['especialidades'] ?? [],
            'vinculosuc' => $vinculosuc,
            'avaliacoes' => $avaliacoes,
            'totalunidades' => count($vinculosuc),
            'cargahorariatotal' => array_sum(array_column($vinculosuc, 'cargahoraria')),
            'totalavaliacoes' => count($avaliacoes),
            // Percentuais dos conteúdos curriculares do currículo: natureza (Te/Pr)
            // e tipo (Conceitual/Procedimental/Atitudinal), sem repetir conteúdo
            // que aparece em mais de uma ementa.
            'percentuais' => self::percentuais_conteudos($vinculosuc),
        ];
    }

    /**
     * Detalhe de um conteúdo curricular: Te/Pr, tipos e competências.
     *
     * @param \stdClass $elemento
     * @param array $competencias id => título
     * @param array $tiposconteudo id => nome
     * @return array
     */
    private static function detalhe_conteudo(
        \stdClass $elemento,
        array $competencias,
        array $tiposconteudo
    ): array {
        $nomestipos = [];
        foreach (comum::ids_array($elemento->tipoconteudoids ?? '') as $tipoid) {
            if (isset($tiposconteudo[$tipoid])) {
                $nomestipos[] = (string) $tiposconteudo[$tipoid];
            }
        }
        $competenciasdoconteudo = [];
        foreach (comum::ids_array($elemento->competenciaids) as $competenciaid) {
            if (isset($competencias[$competenciaid])) {
                $competenciasdoconteudo[] = (string) $competencias[$competenciaid];
            }
        }
        return [
            'id' => (int) $elemento->id,
            'title' => (string) $elemento->title,
            'description' => (string) ($elemento->description ?? ''),
            'teoria' => !empty($elemento->teoria),
            'pratica' => !empty($elemento->pratica),
            'tiposconteudo' => $nomestipos,
            'competencias' => $competenciasdoconteudo,
            // Ementas do conteúdo: o relatório curricular desdobra a unidade ementa a ementa.
            'ementaids' => comum::ids_array($elemento->ementaids ?? ''),
            'competenciaids' => comum::ids_array($elemento->competenciaids ?? ''),
        ];
    }

    /**
     * Percentual dos conteúdos curriculares por natureza e por tipo.
     *
     * Cada conteúdo entra uma vez, mesmo citado por mais de uma ementa. A
     * natureza Te/Pr é a do cadastro e o tipo é a categoria fixa
     * (Conceitual/Procedimental/Atitudinal).
     *
     * @param array $unidades unidades do currículo, com `conteudosdetalhe`
     * @return array
     */
    private static function percentuais_conteudos(array $unidades): array {
        $conteudos = [];
        foreach ($unidades as $unidade) {
            foreach ($unidade['conteudosdetalhe'] ?? [] as $conteudo) {
                $conteudos[(int) $conteudo['id']] = $conteudo;
            }
        }
        $contagem = [
            'teoricos' => 0,
            'praticos' => 0,
            'teoricospraticos' => 0,
            'semnatureza' => 0,
            'conceituais' => 0,
            'procedimentais' => 0,
            'atitudinais' => 0,
            'semtipo' => 0,
        ];
        foreach ($conteudos as $conteudo) {
            $teoria = !empty($conteudo['teoria']);
            $pratica = !empty($conteudo['pratica']);
            if ($teoria && $pratica) {
                $contagem['teoricospraticos']++;
            } else if ($teoria) {
                $contagem['teoricos']++;
            } else if ($pratica) {
                $contagem['praticos']++;
            } else {
                $contagem['semnatureza']++;
            }
            $tipos = array_map(
                static fn($tipo): string => mb_strtolower(trim((string) $tipo)),
                $conteudo['tiposconteudo'] ?? []
            );
            if (in_array('conceitual', $tipos, true)) {
                $contagem['conceituais']++;
            }
            if (in_array('procedimental', $tipos, true)) {
                $contagem['procedimentais']++;
            }
            if (in_array('atitudinal', $tipos, true)) {
                $contagem['atitudinais']++;
            }
            if (!$tipos) {
                $contagem['semtipo']++;
            }
        }
        $total = count($conteudos);
        $saida = ['total' => $total] + $contagem;
        foreach (array_keys($contagem) as $chave) {
            $saida[$chave . 'percentual'] = $total > 0
                ? round($contagem[$chave] * 100 / $total, 1)
                : 0.0;
        }
        return $saida;
    }

    /**
     * Vínculo mais recente de cada curso, com os nomes das referências.
     *
     * @return array cursoid => vínculo
     */
    private static function vinculos_dos_cursos(): array {
        global $DB;

        $registros = $DB->get_records(cursos::TABELA_VINCULO, null, 'cursoid ASC, id DESC');
        if (!$registros) {
            return [];
        }
        $mapas = [
            'projetos' => $DB->get_records_menu(projetos::TABELA, null, '', 'id, title'),
            'curriculos' => $DB->get_records_menu(curriculos::TABELA_CURRICULO, null, '', 'id, title'),
            'perfis' => $DB->get_records_menu(competencias::TABELA_PERFIL, null, '', 'id, title'),
            'turmas' => $DB->get_records_menu('local_gestaoacademica_turma', null, '', 'id, title'),
            'especialidades' => $DB->get_records_menu(especialidades::TABELA_ESPECIALIDADE, null, '', 'id, title'),
        ];
        // get_records_menu só devolve duas colunas: a data do currículo vem à parte.
        $datas = $DB->get_records_menu(curriculos::TABELA_CURRICULO, null, '', 'id, datainicio');
        $tipos = $DB->get_records_menu(cursos::TABELA_TIPO, null, '', 'id, title');
        $tiposdoscursos = $DB->get_records_menu(cursos::TABELA_CURSO, null, '', 'id, tipoid');

        $saida = [];
        foreach ($registros as $registro) {
            $cursoid = (int) $registro->cursoid;
            $total = ($saida[$cursoid]['total'] ?? 0) + 1;
            if (isset($saida[$cursoid])) {
                $saida[$cursoid]['total'] = $total;
                continue;
            }
            $turmaids = comum::ids_array($registro->turmaids);
            $especialidadeids = comum::ids_array($registro->especialidadeids);
            $turmas = comum::nomes($turmaids, $mapas['turmas']);
            $especialidades = comum::nomes($especialidadeids, $mapas['especialidades']);
            $projetoid = (int) $registro->projetoid;
            $curriculoid = (int) $registro->curriculoid;
            $perfilid = (int) $registro->perfilid;
            $completo = $projetoid > 0 && $curriculoid > 0 && $perfilid > 0 && $turmas && $especialidades;
            $saida[$cursoid] = [
                'id' => (int) $registro->id,
                'total' => $total,
                'projetoid' => $projetoid,
                'projetonome' => (string) ($mapas['projetos'][$projetoid] ?? ''),
                'curriculoid' => $curriculoid,
                'curriculonome' => (string) ($mapas['curriculos'][$curriculoid] ?? ''),
                'curriculodatainicio' => (int) ($datas[$curriculoid] ?? 0),
                'perfilid' => $perfilid,
                'perfilnome' => (string) ($mapas['perfis'][$perfilid] ?? ''),
                'turmaids' => $turmaids,
                'turmas' => $turmas,
                'especialidadeids' => $especialidadeids,
                'especialidades' => $especialidades,
                'situacao' => $completo ? 'completo' : 'parcial',
                'tiponome' => (string) ($tipos[(int) ($tiposdoscursos[$cursoid] ?? 0)] ?? ''),
            ];
        }
        return $saida;
    }

    /**
     * Quantidade de unidades e carga horária somada de cada currículo.
     *
     * @param int[] $curriculoids
     * @return array curriculoid => ['unidades' => int, 'carga' => int]
     */
    private static function totais_dos_curriculos(array $curriculoids): array {
        global $DB;

        $curriculoids = comum::ids_array($curriculoids);
        if (!$curriculoids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($curriculoids, SQL_PARAMS_NAMED, 'cur');
        $sql = "SELECT v.curriculoid, COUNT(1) AS unidades, COALESCE(SUM(v.cargahoraria), 0) AS carga
                  FROM {" . curriculos::TABELA_VINCULO . "} v
                 WHERE v.curriculoid $insql
              GROUP BY v.curriculoid";
        $saida = [];
        foreach ($DB->get_records_sql($sql, $params) as $item) {
            $saida[(int) $item->curriculoid] = [
                'unidades' => (int) $item->unidades,
                'carga' => (int) $item->carga,
            ];
        }
        return $saida;
    }

    /**
     * Unidades didáticas do currículo com módulo, período, carga,
     * pré-requisitos, cursos do Moodle, ementas, conteúdos e competências.
     *
     * @param int $curriculoid
     * @return array
     */
    private static function unidades_do_curriculo(int $curriculoid): array {
        global $DB;

        $registros = $DB->get_records(
            curriculos::TABELA_VINCULO,
            ['curriculoid' => $curriculoid],
            'periodotipoid ASC, modulotipoid ASC, id ASC'
        );
        if (!$registros) {
            return [];
        }

        $unidades = $DB->get_records(
            unidades::TABELA_UNIDADE,
            null,
            '',
            'id, title, description, sigla, tipoid'
        );
        $tipos = $DB->get_records_menu(unidades::TABELA_TIPO, null, '', 'id, name');
        $modulos = $DB->get_records_menu(curriculos::TABELA_MODULO, null, '', 'id, title');
        $periodos = $DB->get_records_menu(curriculos::TABELA_PERIODO, null, '', 'id, title');
        $campos = $DB->get_records_menu(curriculos::TABELA_CAMPO, null, '', 'id, title');
        $cursosmoodle = $DB->get_records_menu('course', null, '', 'id, fullname');
        // Tipos fixos do conteúdo (Conceitual/Procedimental/Atitudinal): o conteúdo
        // guarda os ids e o relatório mostra o nome de cada categoria.
        $tiposconteudo = $DB->get_records_menu(unidades::TABELA_TIPO_CONTEUDO, null, '', 'id, name');
        // Ementas e conteúdos em lote: uma consulta por tabela para o curso inteiro.
        $ementas = $DB->get_records(
            unidades::TABELA_EMENTA,
            null,
            'title ASC, id ASC',
            'id, title, description, unidadecurricularids'
        );
        $ementasdaunidade = [];
        $ementasdetalhedaunidade = [];
        $ementaidsusados = [];
        foreach ($ementas as $ementa) {
            $detalhe = [
                'id' => (int) $ementa->id,
                'title' => (string) $ementa->title,
                'description' => (string) ($ementa->description ?? ''),
            ];
            foreach (comum::ids_array($ementa->unidadecurricularids) as $unidadeid) {
                $ementasdaunidade[$unidadeid][] = (string) $ementa->title;
                $ementasdetalhedaunidade[$unidadeid][] = $detalhe;
                $ementaidsusados[(int) $ementa->id] = true;
            }
        }
        $elementos = $DB->get_records(
            unidades::TABELA_ELEMENTO,
            null,
            'title ASC, id ASC',
            'id, title, description, ementaids, competenciaids, tipoconteudoids, teoria, pratica'
        );
        $competencias = $DB->get_records_menu(competencias::TABELA_COMPETENCIA, null, '', 'id, title');
        $conteudosdaementa = [];
        foreach ($elementos as $elemento) {
            $detalhe = self::detalhe_conteudo($elemento, $competencias, $tiposconteudo);
            foreach (comum::ids_array($elemento->ementaids) as $ementaid) {
                if (!isset($ementaidsusados[$ementaid])) {
                    continue;
                }
                $conteudosdaementa[$ementaid]['conteudos'][] = (string) $elemento->title;
                $conteudosdaementa[$ementaid]['detalhes'][(int) $elemento->id] = $detalhe;
                foreach (comum::ids_array($elemento->competenciaids) as $competenciaid) {
                    if (isset($competencias[$competenciaid])) {
                        $conteudosdaementa[$ementaid]['competencias'][(string) $competencias[$competenciaid]] = true;
                    }
                }
            }
        }

        $saida = [];
        foreach ($registros as $registro) {
            $unidadeid = (int) $registro->unidadecurricularid;
            $unidade = $unidades[$unidadeid] ?? null;
            $courseids = comum::ids_array($registro->courseids);
            $prerequisitoids = comum::ids_array($registro->prerequisitoids);
            $ementasdauc = $ementasdaunidade[$unidadeid] ?? [];
            $ementasdetalhe = $ementasdetalhedaunidade[$unidadeid] ?? [];
            $conteudos = [];
            $conteudosdetalhe = [];
            $competenciasdauc = [];
            foreach ($ementas as $ementa) {
                if (!in_array((string) $ementa->title, $ementasdauc, true)) {
                    continue;
                }
                $dadosdaementa = $conteudosdaementa[(int) $ementa->id] ?? [];
                $conteudos = array_merge($conteudos, $dadosdaementa['conteudos'] ?? []);
                $conteudosdetalhe += $dadosdaementa['detalhes'] ?? [];
                $competenciasdauc += $dadosdaementa['competencias'] ?? [];
            }
            $saida[] = [
                'id' => (int) $registro->id,
                'unidadecurricularid' => $unidadeid,
                'unidadecurricularnome' => (string) ($unidade->title ?? ''),
                'unidadecode' => (string) ($unidade->title ?? ''),
                'unidadesigla' => (string) ($unidade->sigla ?? ''),
                'unidadedescricao' => (string) ($unidade->description ?? ''),
                'campoid' => (int) ($registro->campoid ?? 0),
                'campo' => (string) ($campos[(int) ($registro->campoid ?? 0)] ?? ''),
                'tiponome' => (string) ($tipos[(int) ($unidade->tipoid ?? 0)] ?? ''),
                'cargahoraria' => (int) $registro->cargahoraria,
                'modulotipoid' => (int) $registro->modulotipoid,
                'modulonome' => (string) ($modulos[(int) $registro->modulotipoid] ?? ''),
                'periodotipoid' => (int) $registro->periodotipoid,
                'periodonome' => (string) ($periodos[(int) $registro->periodotipoid] ?? ''),
                'courseids' => $courseids,
                'cursos' => comum::nomes($courseids, $cursosmoodle),
                'prerequisitoids' => $prerequisitoids,
                'prerequisitos' => comum::nomes($prerequisitoids, array_map(
                    static fn(\stdClass $item): string => (string) $item->title,
                    $unidades
                )),
                'ementas' => array_values(array_unique($ementasdauc)),
                'ementasdetalhe' => $ementasdetalhe,
                'conteudos' => array_values(array_unique($conteudos)),
                'conteudosdetalhe' => array_values($conteudosdetalhe),
                'competencias' => array_keys($competenciasdauc),
            ];
        }
        return $saida;
    }

    /**
     * Avaliações ligadas às unidades didáticas do currículo.
     *
     * @param int $curriculoid
     * @param int[] $unidadeids unidades do currículo
     * @return array
     */
    private static function avaliacoes_do_curriculo(int $curriculoid, array $unidadeids): array {
        global $DB;

        $unidadeids = comum::ids_array($unidadeids);
        if (!$unidadeids) {
            return [];
        }
        $unidades = $DB->get_records_menu(unidades::TABELA_UNIDADE, null, '', 'id, title');
        $ementas = $DB->get_records_menu(unidades::TABELA_EMENTA, null, '', 'id, title');
        $tipos = $DB->get_records_menu(curriculos::TABELA_AVALIACAO_TIPO, null, '', 'id, title');
        $cursosporunidade = [];
        foreach (
            $DB->get_records(
                curriculos::TABELA_VINCULO,
                ['curriculoid' => $curriculoid],
                '',
                'id, unidadecurricularid, courseids'
            ) as $registro
        ) {
            $cursosporunidade[(int) $registro->unidadecurricularid] = comum::ids_array($registro->courseids);
        }

        $saida = [];
        foreach ($DB->get_records(curriculos::TABELA_AVALIACAO, null, 'title ASC, id ASC') as $registro) {
            $ids = comum::ids_array($registro->unidadecurricularids);
            if (!array_intersect($ids, $unidadeids)) {
                continue;
            }
            $courseids = [];
            foreach ($ids as $unidadeid) {
                foreach ($cursosporunidade[$unidadeid] ?? [] as $courseid) {
                    $courseids[$courseid] = $courseid;
                }
            }
            $saida[] = [
                'id' => (int) $registro->id,
                'name' => (string) $registro->title,
                'title' => (string) $registro->title,
                'sigla' => (string) ($registro->sigla ?? ''),
                'description' => (string) ($registro->description ?? ''),
                'tipos' => comum::nomes(comum::ids_array($registro->avaliacaotipoids), $tipos),
                'unidades' => comum::nomes($ids, $unidades),
                // Ids para o relatório curricular ligar a avaliação à unidade e às ementas.
                'unidadeids' => $ids,
                'ementaids' => comum::ids_array($registro->ementaids ?? ''),
                'ementas' => comum::nomes(comum::ids_array($registro->ementaids ?? ''), $ementas),
                'quizzes' => self::quizzes_dos_ids(comum::ids_array($registro->quizids)),
                'courseids' => array_values($courseids),
            ];
        }
        return $saida;
    }

    /**
     * Nomes dos quizzes escolhidos ("curso · quiz"), na ordem dos ids.
     *
     * @param int[] $ids
     * @return string[]
     */
    private static function quizzes_dos_ids(array $ids): array {
        global $DB;

        $ids = comum::ids_array($ids);
        if (!$ids || !$DB->get_manager()->table_exists('quiz')) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'qzcurs');
        $registros = $DB->get_records_sql(
            "SELECT q.id, q.name, c.fullname
               FROM {quiz} q
               JOIN {course} c ON c.id = q.course
              WHERE q.id $insql",
            $params
        );
        $saida = [];
        foreach ($ids as $id) {
            if (isset($registros[$id])) {
                $saida[] = $registros[$id]->fullname . ' · ' . $registros[$id]->name;
            }
        }
        return $saida;
    }

    /**
     * Discentes do curso acadêmico: os usuários das turmas herdadas pelo vínculo
     * do curso (`_curso_vinculo.turmaids` → `_turma_usuario`). Alimenta o seletor
     * do "Relatório por discente" do card Relatório em PDF das listas.
     *
     * @param int $cursoid curso acadêmico do plugin
     * @return array [{id, nome}]
     */
    public static function discentes_do_curso(int $cursoid): array {
        global $DB;
        $turmaids = [];
        foreach ($DB->get_records(cursos::TABELA_VINCULO, ['cursoid' => $cursoid], '', 'id, turmaids') as $vinculo) {
            foreach (comum::ids_array($vinculo->turmaids ?? '[]') as $turmaid) {
                $turmaids[$turmaid] = $turmaid;
            }
        }
        if (!$turmaids) {
            return [];
        }
        return usuarios::por_ids(gestor::participantes_das_turmas(array_values($turmaids)));
    }

    /**
     * Discentes do curso com as subturmas deles, para o filtro do "Relatório por
     * discente". As subturmas são as que citam uma das turmas herdadas pelo
     * vínculo do curso (`_subturma.turmaids`); a participação é o snapshot
     * `_subturma.userids`. As duas pontas são JSON, então o cruzamento é em PHP.
     *
     * @param int $cursoid curso acadêmico do plugin
     * @return array {discentes: [{id, nome, subturmaids}], subturmas: [{id, nome}]}
     */
    public static function discentes_e_subturmas_do_curso(int $cursoid): array {
        global $DB;
        $discentes = self::discentes_do_curso($cursoid);
        $turmaids = [];
        foreach ($DB->get_records(cursos::TABELA_VINCULO, ['cursoid' => $cursoid], '', 'id, turmaids') as $vinculo) {
            foreach (comum::ids_array($vinculo->turmaids ?? '[]') as $turmaid) {
                $turmaids[$turmaid] = true;
            }
        }
        $porusuario = [];
        $subturmas = [];
        foreach (
            $DB->get_records('local_gestaoacademica_subturma', null, 'title ASC', 'id, title, turmaids, userids')
                as $subturma
        ) {
            $dasturmas = array_filter(
                comum::ids_array($subturma->turmaids ?? '[]'),
                static fn(int $id): bool => isset($turmaids[$id])
            );
            if (!$dasturmas) {
                continue;
            }
            $subturmas[] = ['id' => (int) $subturma->id, 'nome' => (string) $subturma->title];
            foreach (comum::ids_array($subturma->userids ?? '[]') as $userid) {
                $porusuario[$userid][] = (int) $subturma->id;
            }
        }
        foreach ($discentes as $indice => $discente) {
            $discentes[$indice]['subturmaids'] = $porusuario[(int) $discente['id']] ?? [];
        }
        return ['discentes' => $discentes, 'subturmas' => $subturmas];
    }

    /**
     * Presença de um discente nas listas de presença do curso acadêmico.
     *
     * As listas são as dos projetos pedagógicos dos vínculos do curso (a mesma
     * cadeia do card Relatório em PDF) em que o discente foi registrado. Cada
     * linha traz a marcação, o motivo da ausência, a observação do discente e o
     * contexto da lista (eventos, unidades, docente, reprogramação, acesso
     * irregular, presença de turma, situação do fluxo). Somente leitura.
     *
     * @param int $cursoid curso acadêmico do plugin
     * @param int $userid discente
     * @return array {usuario, resumo, listas}
     */
    public static function presencas_do_discente(int $cursoid, int $userid): array {
        global $DB;
        $discentes = self::discentes_do_curso($cursoid);
        $usuario = null;
        foreach ($discentes as $discente) {
            if ((int) $discente['id'] === $userid) {
                $usuario = $discente;
            }
        }
        if (!$usuario) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $projetoids = array_values(array_unique(array_map(
            'intval',
            $DB->get_fieldset_select(cursos::TABELA_VINCULO, 'projetoid', 'cursoid = :c', ['c' => $cursoid])
        )));
        $vazio = ['unidades' => self::frequencia_por_unidade($cursoid, [], []),
            'projetos' => self::regras_frequencia_do_curso($cursoid),
            'usuario' => $usuario, 'resumo' => ['listas' => 0, 'presencas' => 0, 'ausencias' => 0,
            'percentual' => null], 'listas' => []];
        if (!$projetoids) {
            return $vazio;
        }
        [$insql, $params] = $DB->get_in_or_equal($projetoids, SQL_PARAMS_NAMED, 'prj');
        $params['userid'] = $userid;
        $enqueteids = $DB->get_fieldset_sql(
            "SELECT l.enqueteid
               FROM {" . listas_presenca::TABELA_LISTA . "} l
               JOIN {" . listas_presenca::TABELA_ALUNO . "} a ON a.listaid = l.id
              WHERE l.projetoid $insql AND a.userid = :userid",
            $params
        );
        $nomesunidades = [];
        foreach ($DB->get_records(unidades::TABELA_UNIDADE, null, '', 'id, title, sigla') as $unidade) {
            $nomesunidades[(int) $unidade->id] = (string) ($unidade->sigla ?: $unidade->title);
        }
        $linhas = [];
        $presencas = 0;
        $ausencias = 0;
        $unidadesdalista = [];
        $horasporlista = [];
        foreach ($enqueteids as $enqueteid) {
            $lista = listas_presenca::detalhar_lista((int) $enqueteid);
            $aluno = null;
            foreach ($lista['alunos'] as $item) {
                if ((int) $item['userid'] === $userid) {
                    $aluno = $item;
                }
            }
            if (!$aluno) {
                continue;
            }
            $aluno['presenca'] === 'P' ? $presencas++ : $ausencias++;
            $unidades = [];
            $eventos = [];
            $primeiro = 0;
            // Horas do encontro: a lista reúne eventos do mesmo horário (agendas
            // diferentes), então a duração conta uma vez, pela maior.
            $horaslista = 0.0;
            foreach ($lista['eventos'] as $evento) {
                $primeiro = $primeiro ?: (int) $evento['data'];
                $horaslista = max($horaslista, listas_presenca::duracao_horas((string) $evento['starttime'], (string) $evento['endtime']));
                foreach ($evento['unidadeids'] as $unidadeid) {
                    $unidadesdalista[(int) $lista['enqueteid']][$unidadeid] = $unidadeid;
                    if (isset($nomesunidades[$unidadeid])) {
                        $unidades[$unidadeid] = $nomesunidades[$unidadeid];
                    }
                }
                $eventos[] = [
                    'data' => (int) $evento['data'],
                    'nome' => (string) $evento['nome'],
                    'starttime' => (string) $evento['starttime'],
                    'endtime' => (string) $evento['endtime'],
                ];
            }
            $etapa = $lista['etapaatual'] ?? null;
            $horasporlista[(int) $lista['enqueteid']] = $horaslista;
            $linhas[] = [
                'enqueteid' => (int) $lista['enqueteid'],
                'title' => (string) $lista['title'],
                'data' => $primeiro,
                'eventos' => $eventos,
                'unidades' => array_values($unidades),
                'horas' => $horaslista,
                'presenca' => (string) $aluno['presenca'],
                'retificada' => !empty($aluno['retificada']),
                'presencaoriginal' => (string) ($aluno['presencaoriginal'] ?? ''),
                'motivo' => (string) $aluno['motivo'],
                'motivosigla' => (string) $aluno['motivosigla'],
                'observacao' => (string) $aluno['observacao'],
                'observacoes' => (string) $lista['observacoes'],
                'docente' => (string) $lista['docentenome'],
                'docenteausente' => (int) $lista['docenteausente'] === 1,
                'encaminhador' => (string) $lista['encaminhadornome'],
                'reprogramacao' => (int) $lista['reprogramacao'] === 1,
                'unidadereprogramada' => (string) $lista['unidadereprogramadanome'],
                'acessoirregular' => (int) $lista['acessoirregular'] === 1,
                'presencadeturma' => (int) $lista['presencadeturma'] === 1,
                'projeto' => (string) $lista['projetonome'],
                'tipo' => (string) $lista['tiponome'],
                'arquivado' => (bool) $lista['arquivado'],
                'etapa' => is_array($etapa) ? (string) ($etapa['tipo'] ?? '') : '',
                'timecreated' => (int) $lista['timecreated'],
            ];
        }
        usort($linhas, static fn(array $a, array $b): int => [$a['data'], $a['enqueteid']] <=> [$b['data'], $b['enqueteid']]);
        $total = $presencas + $ausencias;
        $unidadesfrequencia = self::frequencia_por_unidade($cursoid, $linhas, $unidadesdalista);
        // Frequência geral: a mesma regra das unidades, sobre a soma das cargas
        // das unidades que já têm lista ((Σ carga − Σ horas de ausência) ÷ Σ carga).
        $cargatotal = 0;
        $ausenciatotal = 0.0;
        foreach ($unidadesfrequencia as $unidade) {
            if ($unidade['listas'] > 0 && $unidade['cargahoraria'] > 0) {
                $cargatotal += $unidade['cargahoraria'];
                $ausenciatotal += $unidade['horasausentes'];
            }
        }
        $geral = listas_presenca::percentual_presenca($ausenciatotal, $cargatotal, $presencas, $total);
        return [
            'unidades' => $unidadesfrequencia,
            'projetos' => self::regras_frequencia_do_curso($cursoid),
            'usuario' => $usuario,
            'resumo' => [
                'listas' => $total,
                'presencas' => $presencas,
                'ausencias' => $ausencias,
                'percentual' => $total > 0 ? $geral['percentual'] : null,
                'base' => $geral['base'],
                'cargahoraria' => $cargatotal,
                'horasausentes' => round($ausenciatotal, 2),
            ],
            'listas' => $linhas,
        ];
    }

    /**
     * Listas de presença de uma unidade didática no curso acadêmico.
     *
     * Entram as listas dos projetos pedagógicos dos vínculos do curso cujo
     * snapshot de eventos (`_lista_presenca_evento.unidadeids`) cita a unidade —
     * a mesma regra do card Relatório em PDF, que já traz a unidade da
     * reprogramação. Cada linha leva os eventos, as contagens de presença e o
     * contexto da lista (docente, reprogramação, acesso irregular, presença de
     * turma, observações e situação). Somente leitura.
     *
     * @param int $cursoid curso acadêmico do plugin
     * @param int $unidadeid unidade didática
     * @return array {unidade, resumo, listas}
     */
    public static function listas_da_unidade(int $cursoid, int $unidadeid): array {
        global $DB;
        $curso = null;
        foreach (self::cursos_das_listas(self::resumo_listas()) as $item) {
            if ((int) $item['id'] === $cursoid) {
                $curso = $item;
            }
        }
        $unidade = null;
        foreach ($curso['unidades'] ?? [] as $item) {
            if ((int) $item['id'] === $unidadeid) {
                $unidade = $item;
            }
        }
        if (!$curso || !$unidade) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $projetoids = array_map('intval', $curso['projetoids']);
        [$insql, $params] = $DB->get_in_or_equal($projetoids, SQL_PARAMS_NAMED, 'prj');
        $enqueteids = [];
        foreach (
            $DB->get_records_sql(
                "SELECT ev.id, l.enqueteid, ev.unidadeids
                   FROM {" . listas_presenca::TABELA_LISTA . "} l
                   JOIN {" . listas_presenca::TABELA_EVENTO . "} ev ON ev.listaid = l.id
                  WHERE l.projetoid $insql",
                $params
            ) as $evento
        ) {
            if (in_array($unidadeid, comum::ids_array(json_decode((string) $evento->unidadeids, true)), true)) {
                $enqueteids[(int) $evento->enqueteid] = (int) $evento->enqueteid;
            }
        }
        return ['unidade' => $unidade] + self::relatorio_de_listas(array_values($enqueteids));
    }

    /**
     * Linhas e resumo de um conjunto de listas de presença (relatórios por unidade
     * didática e por docente designado): eventos, unidades, contagens, motivos e o
     * contexto de cada lista. A presença é a marcação efetiva (com retificações).
     *
     * @param int[] $enqueteids
     * @return array {resumo, listas}
     */
    private static function relatorio_de_listas(array $enqueteids): array {
        global $DB;
        $nomesunidades = [];
        foreach ($DB->get_records(unidades::TABELA_UNIDADE, null, '', 'id, title, sigla') as $registro) {
            $nomesunidades[(int) $registro->id] = (string) ($registro->sigla ?: $registro->title);
        }
        $linhas = [];
        $totalpresencas = 0;
        $totalausencias = 0;
        // Agregado por unidade didática (painel do relatório por docente):
        // horas dos encontros, discentes distintos e horas de ausência.
        $porunidade = [];
        foreach ($enqueteids as $enqueteid) {
            $lista = listas_presenca::detalhar_lista($enqueteid);
            $presentes = 0;
            $ausentes = 0;
            $motivos = [];
            foreach ($lista['alunos'] as $aluno) {
                if ($aluno['presenca'] === 'P') {
                    $presentes++;
                    continue;
                }
                $ausentes++;
                $rotulo = (string) ($aluno['motivosigla'] ?: $aluno['motivo']);
                if ($rotulo !== '') {
                    $motivos[$rotulo] = ($motivos[$rotulo] ?? 0) + 1;
                }
            }
            $totalpresencas += $presentes;
            $totalausencias += $ausentes;
            $eventos = [];
            $primeiro = 0;
            $unidadesdalista = [];
            $idsdalista = [];
            $horaslista = 0.0;
            foreach ($lista['eventos'] as $evento) {
                $primeiro = $primeiro ?: (int) $evento['data'];
                $horaslista = max($horaslista, listas_presenca::duracao_horas(
                    (string) $evento['starttime'],
                    (string) $evento['endtime']
                ));
                foreach ($evento['unidadeids'] as $unidadeidevento) {
                    $idsdalista[(int) $unidadeidevento] = (int) $unidadeidevento;
                }
                foreach ($evento['unidadeids'] as $unidadeidevento) {
                    if (isset($nomesunidades[$unidadeidevento])) {
                        $unidadesdalista[$unidadeidevento] = $nomesunidades[$unidadeidevento];
                    }
                }
                $eventos[] = [
                    'data' => (int) $evento['data'],
                    'nome' => (string) $evento['nome'],
                    'starttime' => (string) $evento['starttime'],
                    'endtime' => (string) $evento['endtime'],
                ];
            }
            foreach ($idsdalista as $unidadeidlista) {
                $porunidade[$unidadeidlista] ??= ['listas' => 0, 'horas' => 0.0, 'discentes' => [],
                    'horasausentes' => 0.0, 'presencas' => 0, 'ausencias' => 0];
                $porunidade[$unidadeidlista]['listas']++;
                $porunidade[$unidadeidlista]['horas'] += $horaslista;
                foreach ($lista['alunos'] as $aluno) {
                    $porunidade[$unidadeidlista]['discentes'][(int) $aluno['userid']] = true;
                    if ($aluno['presenca'] === 'P') {
                        $porunidade[$unidadeidlista]['presencas']++;
                    } else {
                        $porunidade[$unidadeidlista]['ausencias']++;
                        $porunidade[$unidadeidlista]['horasausentes'] += $horaslista;
                    }
                }
            }
            $etapa = $lista['etapaatual'] ?? null;
            $linhas[] = [
                'enqueteid' => (int) $lista['enqueteid'],
                'title' => (string) $lista['title'],
                'data' => $primeiro,
                'eventos' => $eventos,
                'unidades' => array_values($unidadesdalista),
                'discentes' => $presentes + $ausentes,
                'presentes' => $presentes,
                'ausentes' => $ausentes,
                'motivos' => array_map(
                    static fn(string $rotulo, int $quantidade): array => ['rotulo' => $rotulo, 'quantidade' => $quantidade],
                    array_keys($motivos),
                    array_values($motivos)
                ),
                'observacoes' => (string) $lista['observacoes'],
                'docente' => (string) $lista['docentenome'],
                'docenteausente' => (int) $lista['docenteausente'] === 1,
                'encaminhador' => (string) $lista['encaminhadornome'],
                'reprogramacao' => (int) $lista['reprogramacao'] === 1,
                'unidadereprogramada' => (string) $lista['unidadereprogramadanome'],
                'acessoirregular' => (int) $lista['acessoirregular'] === 1,
                'presencadeturma' => (int) $lista['presencadeturma'] === 1,
                'projeto' => (string) $lista['projetonome'],
                'tipo' => (string) $lista['tiponome'],
                'arquivado' => (bool) $lista['arquivado'],
                'etapa' => is_array($etapa) ? (string) ($etapa['tipo'] ?? '') : '',
            ];
        }
        usort($linhas, static fn(array $a, array $b): int => [$a['data'], $a['enqueteid']] <=> [$b['data'], $b['enqueteid']]);
        $total = $totalpresencas + $totalausencias;
        return [
            'unidades' => self::frequencia_da_turma_por_unidade($porunidade),
            'resumo' => [
                'listas' => count($linhas),
                'presencas' => $totalpresencas,
                'ausencias' => $totalausencias,
                'percentual' => $total > 0 ? round($totalpresencas * 100 / $total, 1) : null,
            ],
            'listas' => $linhas,
        ];
    }

    /**
     * Frequência da turma por unidade didática, em relação à carga horária.
     *
     * Para cada unidade das listas: presença = (carga × discentes − Σ horas de
     * ausência) ÷ (carga × discentes) — a regra única do plugin aplicada à turma
     * (`listas_presenca::percentual_presenca()`) — e a execução da carga, horas
     * dos encontros registrados ÷ carga horária. Sem carga, cai nas listas.
     *
     * @param array<int, array> $porunidade agregado de `relatorio_de_listas()`
     * @return array
     */
    private static function frequencia_da_turma_por_unidade(array $porunidade): array {
        global $DB;
        if (!$porunidade) {
            return [];
        }
        $cargas = listas_presenca::cargas_das_unidades(array_keys($porunidade));
        $nomes = $DB->get_records_list(unidades::TABELA_UNIDADE, 'id', array_keys($porunidade), '', 'id, title, sigla');
        $saida = [];
        foreach ($porunidade as $id => $dados) {
            $carga = (int) ($cargas[$id] ?? 0);
            $discentes = count($dados['discentes']);
            $calculo = listas_presenca::percentual_presenca(
                (float) $dados['horasausentes'],
                $carga * $discentes,
                (int) $dados['presencas'],
                (int) $dados['presencas'] + (int) $dados['ausencias']
            );
            $saida[] = [
                'id' => (int) $id,
                'nome' => isset($nomes[$id])
                    ? (string) $nomes[$id]->title . ($nomes[$id]->sigla ? ' (' . $nomes[$id]->sigla . ')' : '')
                    : (string) $id,
                'listas' => (int) $dados['listas'],
                'discentes' => $discentes,
                'presencas' => (int) $dados['presencas'],
                'ausencias' => (int) $dados['ausencias'],
                'horasregistradas' => round((float) $dados['horas'], 2),
                'horasausentes' => round((float) $dados['horasausentes'], 2),
                'cargahoraria' => $carga,
                'percentual' => $calculo['percentual'],
                'base' => $calculo['base'],
                'execucao' => $carga > 0 ? round((float) $dados['horas'] * 100 / $carga, 1) : null,
            ];
        }
        usort($saida, static fn(array $a, array $b): int => strcmp($a['nome'], $b['nome']));
        return $saida;
    }

    /**
     * Docentes com designação em alguma unidade didática do curso acadêmico.
     *
     * As unidades são as do currículo dos vínculos do curso (o mesmo catálogo do
     * card Relatório em PDF); a designação é `_docencia.unidadeids` (JSON), em
     * qualquer vigência — o relatório é histórico, não só o que vale hoje.
     *
     * @param int $cursoid curso acadêmico do plugin
     * @return array [{id, nome}]
     */
    public static function docentes_designados_do_curso(int $cursoid): array {
        global $DB;
        $curso = null;
        foreach (self::cursos_das_listas(self::resumo_listas()) as $item) {
            if ((int) $item['id'] === $cursoid) {
                $curso = $item;
            }
        }
        if (!$curso) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $unidadesdocurso = array_flip(array_map(static fn(array $u): int => (int) $u['id'], $curso['unidades']));
        $userids = [];
        foreach ($DB->get_records(docencias::TABELA, null, '', 'id, userid, unidadeids') as $docencia) {
            foreach (comum::ids_array(json_decode((string) $docencia->unidadeids, true)) as $unidadeid) {
                if (isset($unidadesdocurso[$unidadeid])) {
                    $userids[(int) $docencia->userid] = (int) $docencia->userid;
                }
            }
        }
        return usuarios::por_ids(array_values($userids));
    }

    /**
     * Listas de presença do curso acadêmico em que o docente é o **docente
     * designado** (`_lista_presenca.docenteid`).
     *
     * @param int $cursoid curso acadêmico do plugin
     * @param int $docenteid usuário com designação em unidade do curso
     * @return array {docente, resumo, listas}
     */
    public static function listas_do_docente(int $cursoid, int $docenteid): array {
        global $DB;
        $docente = null;
        foreach (self::docentes_designados_do_curso($cursoid) as $item) {
            if ((int) $item['id'] === $docenteid) {
                $docente = $item;
            }
        }
        if (!$docente) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $projetoids = array_values(array_unique(array_map('intval',
            $DB->get_fieldset_select(cursos::TABELA_VINCULO, 'projetoid', 'cursoid = :c', ['c' => $cursoid]))));
        $enqueteids = [];
        if ($projetoids) {
            [$insql, $params] = $DB->get_in_or_equal($projetoids, SQL_PARAMS_NAMED, 'prj');
            $params['docente'] = $docenteid;
            $enqueteids = array_map('intval', $DB->get_fieldset_select(
                listas_presenca::TABELA_LISTA,
                'enqueteid',
                "projetoid $insql AND docenteid = :docente",
                $params
            ));
        }
        return ['docente' => $docente] + self::relatorio_de_listas($enqueteids);
    }

    /** Margem acima da referência em que a frequência ainda acende o alerta (a do Dashboard). */
    private const MARGEM_FREQUENCIA_DISCENTE = 5;

    /**
     * Regra de frequência dos projetos pedagógicos do curso (`_projeto_pedagogico.frequencia`).
     *
     * @return array [{id, nome, frequencia}] (frequencia 0 = sem regra)
     */
    private static function regras_frequencia_do_curso(int $cursoid): array {
        global $DB;
        $ids = array_values(array_unique(array_map('intval',
            $DB->get_fieldset_select(cursos::TABELA_VINCULO, 'projetoid', 'cursoid = :c', ['c' => $cursoid]))));
        if (!$ids) {
            return [];
        }
        $saida = [];
        foreach ($DB->get_records_list('local_gestaoacademica_projeto_pedagogico', 'id', $ids, 'title ASC',
                'id, title, sigla, frequencia') as $projeto) {
            $saida[] = [
                'id' => (int) $projeto->id,
                'nome' => (string) $projeto->title . ($projeto->sigla ? ' (' . $projeto->sigla . ')' : ''),
                'frequencia' => (int) $projeto->frequencia,
            ];
        }
        return $saida;
    }

    /**
     * Percentual de presença do discente por unidade didática do currículo do curso.
     *
     * Para cada unidade dos currículos dos vínculos do curso: listas, presenças,
     * ausências e percentual (presenças ÷ listas da unidade), as horas presentes
     * e registradas (duração dos encontros) contra a carga horária do vínculo do
     * currículo, e a regra de frequência do projeto pedagógico do vínculo, com a
     * situação: `abaixo` (< referência), `alerta` (até referência + margem, a regra
     * do card Alertas) ou `regular`. Unidade sem lista fica com percentual nulo.
     *
     * @param array $linhas linhas de `presencas_do_discente()`
     * @param array<int, array<int, int>> $unidadesdalista enqueteid => unidades dos eventos
     * @return array
     */
    private static function frequencia_por_unidade(int $cursoid, array $linhas, array $unidadesdalista): array {
        global $DB;
        $vinculos = $DB->get_records(cursos::TABELA_VINCULO, ['cursoid' => $cursoid], '', 'id, projetoid, curriculoid');
        $frequencias = [];
        foreach (self::regras_frequencia_do_curso($cursoid) as $projeto) {
            $frequencias[$projeto['id']] = $projeto;
        }
        $unidades = [];
        foreach ($vinculos as $vinculo) {
            if (!(int) $vinculo->curriculoid) {
                continue;
            }
            foreach ($DB->get_records(curriculos::TABELA_VINCULO, ['curriculoid' => (int) $vinculo->curriculoid], '',
                    'id, unidadecurricularid, cargahoraria') as $cv) {
                $id = (int) $cv->unidadecurricularid;
                $unidades[$id] ??= ['id' => $id, 'cargahoraria' => 0, 'referencia' => 0, 'projeto' => ''];
                $unidades[$id]['cargahoraria'] = max($unidades[$id]['cargahoraria'], (int) $cv->cargahoraria);
                $projeto = $frequencias[(int) $vinculo->projetoid] ?? null;
                if ($projeto && $projeto['frequencia'] > $unidades[$id]['referencia']) {
                    // Mais de um projeto cobre a unidade: vale a regra mais exigente.
                    $unidades[$id]['referencia'] = $projeto['frequencia'];
                    $unidades[$id]['projeto'] = $projeto['nome'];
                }
            }
        }
        if (!$unidades) {
            return [];
        }
        $nomes = $DB->get_records_list(unidades::TABELA_UNIDADE, 'id', array_keys($unidades), '', 'id, title, sigla');
        $saida = [];
        foreach ($unidades as $id => $unidade) {
            $listas = 0;
            $presentes = 0;
            $horaspresentes = 0.0;
            $horasregistradas = 0.0;
            foreach ($linhas as $linha) {
                if (!isset($unidadesdalista[$linha['enqueteid']][$id])) {
                    continue;
                }
                $listas++;
                $horasregistradas += (float) $linha['horas'];
                if ($linha['presenca'] === 'P') {
                    $presentes++;
                    $horaspresentes += (float) $linha['horas'];
                }
            }
            // Presença em relação à carga horária da unidade (regra única do plugin).
            $calculo = $listas > 0
                ? listas_presenca::percentual_presenca($horasregistradas - $horaspresentes,
                    (int) $unidade['cargahoraria'], $presentes, $listas)
                : ['percentual' => null, 'base' => (int) $unidade['cargahoraria'] > 0 ? 'carga' : 'listas'];
            $percentual = $calculo['percentual'];
            $referencia = (int) $unidade['referencia'];
            $situacao = 'sem-dados';
            if ($percentual !== null) {
                $situacao = $referencia <= 0 ? 'sem-regra'
                    : ($percentual < $referencia ? 'abaixo'
                        : ($percentual <= $referencia + self::MARGEM_FREQUENCIA_DISCENTE ? 'alerta' : 'regular'));
            }
            $saida[] = [
                'id' => $id,
                'nome' => isset($nomes[$id])
                    ? (string) $nomes[$id]->title . ($nomes[$id]->sigla ? ' (' . $nomes[$id]->sigla . ')' : '')
                    : (string) $id,
                'listas' => $listas,
                'presencas' => $presentes,
                'ausencias' => $listas - $presentes,
                'percentual' => $percentual,
                'base' => $calculo['base'],
                'horasausentes' => round($horasregistradas - $horaspresentes, 2),
                'horaspresentes' => round($horaspresentes, 2),
                'horasregistradas' => round($horasregistradas, 2),
                'cargahoraria' => (int) $unidade['cargahoraria'],
                'percentualcarga' => (int) $unidade['cargahoraria'] > 0
                    ? round($horaspresentes * 100 / (int) $unidade['cargahoraria'], 1) : null,
                'referencia' => $referencia,
                'projeto' => (string) $unidade['projeto'],
                'margem' => self::MARGEM_FREQUENCIA_DISCENTE,
                'situacao' => $situacao,
            ];
        }
        usort($saida, static fn(array $a, array $b): int => strcmp($a['nome'], $b['nome']));
        return $saida;
    }
}
