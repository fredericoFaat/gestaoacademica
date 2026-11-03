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

defined('MOODLE_INTERNAL') || die();

/**
 * Relatório de neuroaprendizagem por estudante.
 *
 * O relatório sai das tentativas finalizadas dos questionários do Moodle
 * cruzadas com as funções cognitivas que o Classificador de itens avaliativos
 * ligou a cada questão (`classificador::TABELA`). Não existe papel próprio nem
 * capability nova: a leitura usa `local/gestaoacademica:relatoriosdiscente` e o
 * parecer usa `local/gestaoacademica:manage`, como o restante do plugin.
 *
 * A leitura é organizada em **três camadas**, como o painel cognitivo integrado:
 *
 * - **desenvolvimento** (`funcoes`): o catálogo inteiro das funções cognitivas,
 *   com o acerto acumulado e a **tendência** por tentativa (inclinação e delta,
 *   sem projeção nem diagnóstico);
 * - **desempenho** (`tentativas`, `serie`, `evolucao`, `evolucaoFuncoes`): o
 *   que cada avaliação mostrou, incluindo as questões **ainda não classificadas
 *   por função cognitiva**, que ficam fora dos percentuais e são listadas à parte;
 * - **contexto** (`contexto`): os fatos observados e as metodologias registrados
 *   nos diários de instrução das ocasiões do estudante, com a contagem de
 *   ocasiões;
 * - **covariáveis contextuais** (`residuos`): o resíduo de cada resposta contra
 *   o que o Rasch previa para o θ da tentativa e o b do item, agregado por
 *   função e por marcador. É a leitura que separa o que é **dificuldade da
 *   função** do que é **efeito momentâneo da aula**: o contexto entra como
 *   covariável depois de controlar item e habilidade, sem recalibrar nada
 *   (o modelo continua 1PL — Rasch). O resíduo negativo = pior que o esperado
 *   para a própria habilidade do dia.
 *
 * Os filtros de **curso** e **questionário** valem para as três camadas: as
 * tentativas do estudante são recortadas antes de qualquer agregação.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class neuro {
    /** Parecer técnico do relatório de neuroaprendizagem de um estudante. */
    public const TABELA_PARECER = 'local_gestaoacademica_neuro_parecer';

    /** Entidade da trilha de auditoria do parecer. */
    public const ENTIDADE = 'neuro_parecer';

    /** Pontos mínimos para a inclinação da tendência valer como leitura. */
    public const TENDENCIA_MIN_PONTOS = 3;

    /** Inclinação (pontos percentuais por tentativa) que já vira alta/queda. */
    public const TENDENCIA_LIMIAR = 1.0;

    /**
     * Estudantes que estão em alguma turma e têm tentativa finalizada de questionário.
     *
     * O relatório é por estudante do plugin: quem não está no snapshot de nenhuma
     * turma (`_turma.userids`) fica fora da lista, mesmo tendo respondido.
     *
     * @param int $limite máximo de linhas
     * @return array
     */
    public static function usuarios(int $limite = tentativas::LIMITE_USUARIOS): array {
        return tentativas::usuarios($limite, gestor::usuarios_em_turmas());
    }

    /**
     * Relatório de um estudante: desenvolvimento por função, desempenho das
     * avaliações e condições contextuais das ocasiões.
     *
     * @param int $userid estudante consultado
     * @param int $cursoid curso do Moodle (0 = todos)
     * @param int $quizid questionário (0 = todos)
     * @return array
     */
    public static function relatorio(int $userid, int $cursoid = 0, int $quizid = 0): array {
        global $DB;

        $usuario = $DB->get_record('user', ['id' => $userid, 'deleted' => 0],
            'id, firstname, lastname, firstnamephonetic, lastnamephonetic, middlename, alternatename, username');
        if (!$usuario) {
            throw new \moodle_exception('erro_usuario_invalido', 'local_gestaoacademica');
        }

        // Catálogo de filtros: só o que o estudante realmente tem. Um filtro que
        // não está aqui é ignorado (a tela não inventa um recorte vazio).
        $todas = tentativas::lote([], [], [$userid]);
        $cursos = [];
        $questionarios = [];
        foreach ($todas as $tentativa) {
            $cursos[(int) $tentativa['courseid']] = [
                'id' => (int) $tentativa['courseid'],
                'nome' => (string) $tentativa['curso'],
            ];
            $questionarios[(int) $tentativa['quizid']] = [
                'id' => (int) $tentativa['quizid'],
                'nome' => (string) $tentativa['quiz'],
                'cursoid' => (int) $tentativa['courseid'],
            ];
        }
        $cursoid = isset($cursos[$cursoid]) ? $cursoid : 0;
        $quizid = isset($questionarios[$quizid]) ? $quizid : 0;
        // O questionário já implica o curso dele: não cruzar os dois filtros.
        if ($quizid > 0) {
            $cursoid = (int) $questionarios[$quizid]['cursoid'];
        }
        $tentativas = ($cursoid > 0 || $quizid > 0)
            ? tentativas::lote($quizid > 0 ? [$quizid] : [], $cursoid > 0 ? [$cursoid] : [], [$userid])
            : $todas;

        $questoes = tentativas::questoes(array_column($tentativas, 'uid'));
        // A relação item → função é a leitura única do Classificador (a mesma do
        // painel cognitivo), não uma segunda consulta deste relatório.
        $funcoes = classificador::funcoes_por_questao(array_column($questoes, 'questionid'));
        $conteudos = self::conteudos_por_questao(array_column($questoes, 'questionid'));
        // Área da atividade especializada de cada questionário: o relatório mostra
        // a área em que o questionário foi escolhido nas Atividades especializadas.
        $areas = neuro_atividades::areas_por_quiz();

        // Dificuldade calibrada dos itens (TRI, Rasch): é ela que permite tirar o
        // efeito da prova mais fácil/difícil da série longitudinal. O b do próprio
        // questionário tem prioridade sobre o do conjunto global; item sem b fica
        // fora do ajuste (e a função avisa em `itensajustados`).
        $dificuldades = self::dificuldades($tentativas);
        $calibrados = $dificuldades['global'];
        $porquiz = $dificuldades['porquiz'];
        $todosb = $dificuldades['todos'];
        $tentativasajustadas = 0;

        // O catálogo inteiro entra na saída: "sem dados" é uma resposta do
        // relatório, não uma linha que some.
        $porfuncao = [];
        foreach (classificador::funcoes() as $funcao) {
            $porfuncao[(int) $funcao['id']] = [
                'id' => (int) $funcao['id'],
                'nome' => (string) $funcao['title'],
                'codigo' => (string) $funcao['title'],
                'sigla' => (string) $funcao['sigla'],
                'ganhos' => 0.0,
                'maximo' => 0.0,
                'questoes' => 0,
                'medida' => false,
                'percentual' => 0,
                'serie' => [],
                'tendencia' => ['delta' => null, 'inclinacao' => null, 'pontos' => 0, 'valido' => false,
                    'rotulo' => 'sem-tendencia'],
            ];
        }

        $detalhes = [];
        $serie = [];
        $evolucao = [];
        $evolucaofuncoes = [];
        $dias = [];
        $naoclassificadas = 0;

        // Covariáveis contextuais (via residual): as condições de cada ocasião já
        // resolvidas pelo Diagnóstico, na mesma janela do painel cognitivo. A
        // tentativa sem diário fica fora da comparação — nunca vira "sem sono".
        $pordia = cognitivo::contexto_por_dia($userid);
        $residuosocasiao = [];
        // Insumo do modelo com o contexto dentro (β e θ ajustado).
        $ocasioesmodelo = [];

        foreach ($tentativas as $tentativa) {
            $funcoesdatentativa = [];
            $conteudosdatentativa = [];
            $resultados = [];
            $semfuncao = [];
            // Parâmetros da tentativa: b do questionário sobre o conjunto global.
            $parametros = ($porquiz[(int) $tentativa['quizid']] ?? []) + $calibrados;
            $respostas = [];
            $itensfunc = [];
            $residuosfuncao = [];
            foreach ($questoes as $questao) {
                if ((int) $questao['uid'] !== (int) $tentativa['uid']) {
                    continue;
                }
                $percentual = (float) $questao['maxmark'] > 0
                    ? round(((float) $questao['ganhos'] / (float) $questao['maxmark']) * 100)
                    : 0;

                // Resposta dicotomizada (mesmo corte da TRI) e dificuldade do item.
                // Só item com b calibrado entra em θ: sem dificuldade não há como
                // separar habilidade de prova fácil.
                $b = isset($parametros[(int) $questao['questionid']])
                    ? (float) $parametros[(int) $questao['questionid']]['b'] : null;
                $acerto = $b === null ? null : self::dicotomico($questao);
                if ($acerto !== null) {
                    $respostas[(int) $questao['questionid']] = $acerto;
                }

                // Os conteúdos entram mesmo quando a questão não tem função
                // cognitiva: o gráfico de evolução é por conteúdo curricular.
                $conteudosvinculados = $conteudos[(int) $questao['questionid']] ?? [];
                foreach ($conteudosvinculados as $conteudo) {
                    $idconteudo = (int) $conteudo['id'];
                    if (!isset($conteudosdatentativa[$idconteudo])) {
                        $conteudosdatentativa[$idconteudo] = [
                            'id' => $idconteudo,
                            'codigo' => (string) $conteudo['nome'],
                            'ganhos' => 0.0,
                            'maximo' => 0.0,
                            'questoes' => 0,
                        ];
                    }
                    $conteudosdatentativa[$idconteudo]['ganhos'] += (float) $questao['ganhos'];
                    $conteudosdatentativa[$idconteudo]['maximo'] += (float) $questao['maxmark'];
                    $conteudosdatentativa[$idconteudo]['questoes']++;
                }

                $vinculadas = $funcoes[(int) $questao['questionid']] ?? [];
                if (!$vinculadas) {
                    // Questão ainda não classificada: entra na lista própria e fica
                    // fora dos percentuais por função (não é erro nem acerto de nada).
                    $semfuncao[] = [
                        'questionid' => (int) $questao['questionid'],
                        'questionname' => (string) $questao['questionname'],
                        'maxmark' => (float) $questao['maxmark'],
                        'percentual' => $percentual,
                    ];
                    $naoclassificadas++;
                    continue;
                }
                $codigos = array_column($vinculadas, 'nome');
                $resultados[] = [
                    'questionid' => (int) $questao['questionid'],
                    'questionname' => (string) $questao['questionname'],
                    'curso' => (string) $tentativa['curso'],
                    'quiz' => (string) $tentativa['quiz'],
                    'funcoes' => implode(', ', $codigos),
                    'percentual' => $percentual,
                ];
                foreach ($vinculadas as $funcao) {
                    $idfuncao = (int) $funcao['id'];
                    if (!isset($porfuncao[$idfuncao])) {
                        continue;
                    }
                    if (!isset($funcoesdatentativa[$idfuncao])) {
                        $funcoesdatentativa[$idfuncao] = [
                            'id' => $idfuncao,
                            'codigo' => (string) $funcao['nome'],
                            'ganhos' => 0.0,
                            'maximo' => 0.0,
                            'questoes' => 0,
                        ];
                    }
                    $porfuncao[$idfuncao]['ganhos'] += (float) $questao['ganhos'];
                    $porfuncao[$idfuncao]['maximo'] += (float) $questao['maxmark'];
                    $porfuncao[$idfuncao]['questoes']++;
                    $funcoesdatentativa[$idfuncao]['ganhos'] += (float) $questao['ganhos'];
                    $funcoesdatentativa[$idfuncao]['maximo'] += (float) $questao['maxmark'];
                    $funcoesdatentativa[$idfuncao]['questoes']++;
                    if ($b !== null && $acerto !== null) {
                        // Guardo o item por função para o resíduo depois de θ.
                        $itensfunc[$idfuncao][] = ['b' => $b, 'x' => $acerto];
                    }
                }
            }

            // θ da tentativa com os b fixos: é a régua que remove o efeito da
            // dificuldade da prova. Sem itens calibrados ou com resultado extremo
            // não há θ identificável, e a função cai no percentual bruto.
            $theta = null;
            $varianciatheta = 0.0;
            if ($respostas) {
                $estimativa = tri::estimar_theta($respostas, $parametros);
                $theta = $estimativa['theta'];
                if ($theta !== null) {
                    $tentativasajustadas++;
                    $varianciatheta = (float) ($estimativa['erropadrao'] ?? 0.0) ** 2;
                }
            }
            foreach ($funcoesdatentativa as $idfuncao => $dados) {
                $dados['ajustado'] = null;
                $dados['erropadrao'] = null;
                $dados['itensajustados'] = 0;
                if ($theta !== null && !empty($itensfunc[$idfuncao])) {
                    // Resíduo médio em p.p.: acerto observado − acerto esperado para a
                    // habilidade do dia. Zero = dentro do esperado; negativo = abaixo
                    // do que a própria habilidade previa (dificuldade da função).
                    $soma = 0.0;
                    $variancia = 0.0;
                    foreach ($itensfunc[$idfuncao] as $item) {
                        $probabilidade = tri::prob($theta, $item['b']);
                        $soma += $item['x'] - $probabilidade;
                        $variancia += $probabilidade * (1 - $probabilidade);
                    }
                    $totalitens = count($itensfunc[$idfuncao]);
                    $dados['ajustado'] = round(100 * $soma / $totalitens, 1);
                    // EP do resíduo médio: variância dos próprios resíduos (P(1−P))
                    // mais a incerteza de θ, que desloca todos os esperados juntos
                    // (débil de θ = −(1/n)ΣP(1−P)). É a faixa que diz se dois pontos
                    // estão realmente separados.
                    $varianciaresiduo = ($variancia + ($variancia * $variancia) * $varianciatheta)
                        / ($totalitens * $totalitens);
                    $dados['erropadrao'] = round(100 * sqrt(max(0.0, $varianciaresiduo)), 1);
                    $dados['itensajustados'] = $totalitens;
                    // Guardado **sem arredondar**: a covariável soma estes valores entre
                    // tentativas, e o EP da diferença não pode herdar o arredondamento
                    // do ponto da série.
                    $residuosfuncao[$idfuncao] = [
                        'n' => $totalitens,
                        'somar' => $soma,
                        'variancia' => $variancia + ($variancia * $variancia) * $varianciatheta,
                    ];
                }
                $funcoesdatentativa[$idfuncao] = $dados;
            }

            $ocasiao = self::marcadores_da_ocasiao($pordia, (int) $tentativa['timeconcluida']);
            // Marcadores por tentativa: o modelo de estado-traço precisa do vetor de
            // contexto de cada ocasião, função por função.
            $marcadoresportentativa[(int) $tentativa['id']] = $ocasiao['marcadores'];
            $residuosocasiao[] = [
                'temcontexto' => $ocasiao['temcontexto'],
                'marcadores' => $ocasiao['marcadores'],
                'funcoes' => $residuosfuncao,
            ];
            $ocasioesmodelo[] = [
                'tentativa' => (int) $tentativa['id'],
                'temcontexto' => $ocasiao['temcontexto'],
                'marcadores' => $ocasiao['marcadores'],
                'respostas' => $respostas,
                'parametros' => $parametros,
                'time' => (int) $tentativa['timeconcluida'],
            ];

            $detalhes[] = [
                'id' => (int) $tentativa['id'],
                'quiz' => (string) $tentativa['quiz'],
                'quizid' => (int) $tentativa['quizid'],
                'area' => (string) ($areas[(int) $tentativa['quizid']]['areanome'] ?? ''),
                'curso' => (string) $tentativa['curso'],
                'cursoid' => (int) $tentativa['courseid'],
                'inicio' => (int) $tentativa['inicio'],
                'fim' => (int) $tentativa['timeconcluida'],
                'nota' => $tentativa['sumgrades'] === null ? null : (float) $tentativa['sumgrades'],
                'resultados' => $resultados,
                // Questões que ainda não têm função cognitiva no Classificador.
                'naoclassificadas' => $semfuncao,
            ];

            // Cada vínculo do dia soma as tentativas que caíram naquele dia.
            $dia = strtotime(date('Y-m-d', (int) $tentativa['timeconcluida']));
            foreach ($funcoesdatentativa as $dados) {
                $dias[$dia] = true;
                if (!isset($evolucaofuncoes[$dados['id']])) {
                    $evolucaofuncoes[$dados['id']] = [
                        'id' => (int) $dados['id'],
                        'nome' => (string) $dados['codigo'],
                        'dias' => [],
                    ];
                }
                if (!isset($evolucaofuncoes[$dados['id']]['dias'][$dia])) {
                    $evolucaofuncoes[$dados['id']]['dias'][$dia] = ['ganhos' => 0.0, 'maximo' => 0.0, 'questoes' => 0];
                }
                $evolucaofuncoes[$dados['id']]['dias'][$dia]['ganhos'] += $dados['ganhos'];
                $evolucaofuncoes[$dados['id']]['dias'][$dia]['maximo'] += $dados['maximo'];
                $evolucaofuncoes[$dados['id']]['dias'][$dia]['questoes'] += $dados['questoes'];

                // Histórico da função por **tentativa**: é sobre ele que a
                // tendência é lida (e não sobre a média do dia).
                $porfuncao[$dados['id']]['serie'][] = [
                    'tentativa' => (int) $tentativa['id'],
                    'quiz' => (string) $tentativa['quiz'],
                    'time' => (int) $tentativa['timeconcluida'],
                    'percentual' => $dados['maximo'] > 0
                        ? round(($dados['ganhos'] / $dados['maximo']) * 100) : 0,
                    // Resíduo Rasch em p.p. e o EP dele (null quando a tentativa
                    // não tem θ — sem item calibrado ou resultado extremo).
                    'ajustado' => $dados['ajustado'],
                    'erropadrao' => $dados['erropadrao'],
                    'itensajustados' => (int) $dados['itensajustados'],
                    'questoes' => (int) $dados['questoes'],
                ];
            }
            foreach ($conteudosdatentativa as $dados) {
                $dias[$dia] = true;
                if (!isset($evolucao[$dados['id']])) {
                    $evolucao[$dados['id']] = [
                        'id' => (int) $dados['id'],
                        'nome' => (string) $dados['codigo'],
                        'dias' => [],
                    ];
                }
                if (!isset($evolucao[$dados['id']]['dias'][$dia])) {
                    $evolucao[$dados['id']]['dias'][$dia] = ['ganhos' => 0.0, 'maximo' => 0.0, 'questoes' => 0];
                }
                $evolucao[$dados['id']]['dias'][$dia]['ganhos'] += $dados['ganhos'];
                $evolucao[$dados['id']]['dias'][$dia]['maximo'] += $dados['maximo'];
                $evolucao[$dados['id']]['dias'][$dia]['questoes'] += $dados['questoes'];
            }

            if ($funcoesdatentativa || $conteudosdatentativa) {
                $serie[] = [
                    'tentativa' => (int) $tentativa['id'],
                    'quiz' => (string) $tentativa['quiz'],
                    'area' => (string) ($areas[(int) $tentativa['quizid']]['areanome'] ?? ''),
                    'time' => (int) $tentativa['timeconcluida'],
                    'funcoes' => array_values(array_map(static function (array $dados): array {
                        return [
                            'id' => $dados['id'],
                            'codigo' => $dados['codigo'],
                            'percentual' => $dados['maximo'] > 0
                                ? round(($dados['ganhos'] / $dados['maximo']) * 100) : 0,
                            'questoes' => $dados['questoes'],
                        ];
                    }, $funcoesdatentativa)),
                    'conteudos' => array_values(array_map(static function (array $dados): array {
                        return [
                            'id' => $dados['id'],
                            'codigo' => $dados['codigo'],
                            'percentual' => $dados['maximo'] > 0
                                ? round(($dados['ganhos'] / $dados['maximo']) * 100) : 0,
                            'questoes' => $dados['questoes'],
                        ];
                    }, $conteudosdatentativa)),
                ];
            }
        }

        // Covariáveis: resíduo médio com e sem cada marcador, por função, e o
        // modelo com o contexto dentro (mesmo estimador do painel cognitivo).
        $residuos = self::residuos_por_marcador($residuosocasiao);
        $modelo = cognitivo::modelo_contextual($ocasioesmodelo);

        // Tendência por função: inclinação por tentativa, delta entre a primeira
        // e a última e um rótulo de leitura. É indício, não projeção.
        $estatisticas = [];
        foreach ($porfuncao as $dados) {
            $seriediafuncao = $dados['serie'];
            usort($seriediafuncao, static function (array $a, array $b): int {
                return $a['time'] <=> $b['time'] ?: $a['tentativa'] <=> $b['tentativa'];
            });
            $tendencia = cognitivo::tendencia($seriediafuncao);
            // A tendência é lida sobre a série **ajustada** quando há pelo menos
            // dois pontos com θ: é isso que evita ler como evolução o que só foi
            // uma sequência de provas mais fáceis.
            $ajustados = array_values(array_filter($seriediafuncao,
                static fn(array $ponto): bool => $ponto['ajustado'] !== null));
            $base = count($ajustados) >= 2 ? 'ajustado' : 'bruto';
            if ($base === 'ajustado') {
                $tendencia = cognitivo::tendencia(array_map(
                    static fn(array $ponto): array => ['percentual' => $ponto['ajustado']],
                    $ajustados));
            }
            $tendencia['rotulo'] = self::rotulo_tendencia($tendencia);
            $tendencia['base'] = $base;
            $tendencia['itensajustados'] = count($ajustados);
            $dados['serie'] = $seriediafuncao;
            $dados['percentual'] = $dados['maximo'] > 0
                ? round(($dados['ganhos'] / $dados['maximo']) * 100) : 0;
            $dados['medida'] = $dados['questoes'] > 0;
            $dados['tendencia'] = $tendencia;
            $dados['residuos'] = $residuos['porfuncao'][$dados['id']] ?? [];
            // Modelo formal de estado-traço: resíduo da função (p.p.) ~ τ + γ·t +
            // Σβ·marcador, ponderado pelo EP de cada ocasião. Só entram ocasiões com
            // resíduo ajustado **e** com diário (sem diário não é "sem condição").
            $pontostraco = [];
            foreach ($seriediafuncao as $ponto) {
                if ($ponto['ajustado'] === null || $ponto['erropadrao'] === null) {
                    continue;
                }
                $marcadoresdaponto = $marcadoresportentativa[$ponto['tentativa']] ?? null;
                if ($marcadoresdaponto === null) {
                    continue;
                }
                $pontostraco[] = [
                    'tentativa' => (int) $ponto['tentativa'],
                    'time' => (int) $ponto['time'],
                    'y' => (float) $ponto['ajustado'],
                    'ep' => (float) $ponto['erropadrao'],
                    'marcadores' => $marcadoresdaponto,
                ];
            }
            $dados['traco'] = cognitivo::modelo_estado_traco($pontostraco);
            $estatisticas[] = [
                'id' => $dados['id'],
                'nome' => $dados['nome'],
                'codigo' => $dados['codigo'],
                'sigla' => $dados['sigla'],
                'percentual' => $dados['percentual'],
                'questoes' => $dados['questoes'],
                'medida' => $dados['medida'],
                'ajustados' => count($ajustados),
                'tendencia' => $dados['tendencia'],
                'serie' => $dados['serie'],
                'residuos' => $dados['residuos'],
                'traco' => $dados['traco'],
            ];
        }
        // Medidas primeiro (é nelas que há leitura) e, dentro do grupo, por código.
        usort($estatisticas, static function (array $a, array $b): int {
            if ($a['medida'] !== $b['medida']) {
                return $a['medida'] ? -1 : 1;
            }
            return strcasecmp($a['codigo'], $b['codigo']);
        });

        $diasordenados = array_keys($dias);
        sort($diasordenados);

        $contexto = self::condicoes_do_periodo($userid, $tentativas);

        // Lista de covariáveis por marcador: cada marcador com as funções em que o
        // resíduo difere entre as ocasiões com e sem ele (o mesmo recorte que sai
        // em `funcoes[].residuos`, agrupado pelo outro eixo).
        $marcadoresresiduos = [];
        foreach ($residuos['marcadores'] as $marcador) {
            $marcadoresresiduos[$marcador['chave']] = $marcador + ['funcoes' => []];
        }
        foreach ($residuos['porfuncao'] as $fid => $comparacoes) {
            $funcao = $porfuncao[$fid] ?? null;
            foreach ($comparacoes as $comparacao) {
                if (!isset($marcadoresresiduos[$comparacao['chave']])) {
                    continue;
                }
                $marcadoresresiduos[$comparacao['chave']]['funcoes'][] = $comparacao + [
                    'id' => (int) $fid,
                    'nome' => (string) ($funcao['nome'] ?? ''),
                    'sigla' => (string) ($funcao['sigla'] ?? ''),
                ];
            }
        }
        foreach ($marcadoresresiduos as $chave => $marcador) {
            usort($marcadoresresiduos[$chave]['funcoes'],
                static fn(array $a, array $b): int => abs($b['delta'] ?? 0) <=> abs($a['delta'] ?? 0));
            $marcadoresresiduos[$chave]['funcoes'] = array_values($marcadoresresiduos[$chave]['funcoes']);
        }
        $marcadoresresiduos = array_values($marcadoresresiduos);
        usort($marcadoresresiduos, static function (array $a, array $b): int {
            if ($a['tipo'] !== $b['tipo']) {
                return strcmp($a['tipo'], $b['tipo']);
            }
            return $b['ocasioes'] <=> $a['ocasioes'] ?: strcasecmp($a['rotulo'], $b['rotulo']);
        });

        return [
            'usuario' => [
                'id' => (int) $usuario->id,
                'nome' => fullname($usuario),
                'username' => (string) $usuario->username,
            ],
            'resumo' => [
                'tentativas' => count($detalhes),
                'funcoes' => count($estatisticas),
                'funcoesmedidas' => count(array_filter($estatisticas,
                    static fn(array $funcao): bool => $funcao['medida'])),
                'questoesclassificadas' => array_sum(array_column($estatisticas, 'questoes')),
                'questoesnaoclassificadas' => $naoclassificadas,
                'dias' => count($diasordenados),
                'ocasioescomcontexto' => $contexto['ocasioescomcontexto'],
                'marcadores' => count($contexto['marcadores']),
                'tentativasajustadas' => $tentativasajustadas,
            ],
            // Ajuste da série longitudinal pela dificuldade dos itens (Rasch).
            'ajuste' => [
                'modelo' => tri::MODELO,
                'itenscalibrados' => count($todosb),
                'tentativasajustadas' => $tentativasajustadas,
                'corte' => tri::CORTE,
            ],
            // Camada 1: desenvolvimento cognitivo (catálogo + tendência).
            'funcoes' => $estatisticas,
            'tendencia' => [
                'minpontos' => self::TENDENCIA_MIN_PONTOS,
                'limiar' => self::TENDENCIA_LIMIAR,
            ],
            // Modelo formal de estado-traço por função (traço × estado).
            'traco' => [
                'modelo' => 'estado-traco-linear',
                'minocasioes' => cognitivo::ESTADO_TRACO_MIN_OCASIOES,
                'mincrescimento' => cognitivo::ESTADO_TRACO_MIN_CRESCIMENTO,
                'funcoes' => count(array_filter($estatisticas,
                    static fn(array $funcao): bool => !empty($funcao['traco']['valido']))),
            ],
            // Camada 2: desempenho nas avaliações.
            'tentativas' => $detalhes,
            'serie' => $serie,
            'evolucao' => [
                'dias' => $diasordenados,
                'series' => self::series_por_dia($evolucao),
            ],
            'evolucaoFuncoes' => [
                'dias' => $diasordenados,
                'series' => self::series_por_dia($evolucaofuncoes),
            ],
            // Camada 3: condições contextuais registradas nas ocasiões.
            'contexto' => $contexto,
            // Covariáveis contextuais na TRI (via residual, sem recalibrar).
            'residuos' => [
                'modelo' => 'rasch-residuo',
                'janela' => cognitivo::JANELA_DIAS,
                'minrespostas' => cognitivo::MIN_RESPOSTAS_LADO,
                'ocasioes' => count($residuosocasiao),
                'ocasioescomcontexto' => $residuos['ocasioescomcontexto'],
                'funcoes' => count($residuos['porfuncao']),
                'marcadores' => $marcadoresresiduos,
            ],
            // Modelo com o contexto dentro (β por marcador, com EP e banda).
            'modelo' => array_diff_key($modelo, ['thetas' => true]),
            'filtros' => [
                'cursos' => array_values($cursos),
                'questionarios' => array_values($questionarios),
                'cursoid' => $cursoid,
                'quizid' => $quizid,
            ],
            'pareceres' => self::pareceres($userid),
        ];
    }

    /**
     * Rótulo da tendência: alta, queda, estável ou sem tendência válida.
     *
     * O limiar é em pontos percentuais por tentativa e existe para o rótulo não
     * reagir a uma oscilação de 0,2 p.p.; a tela sempre mostra o número junto.
     *
     * @param array $tendencia retorno de `cognitivo::tendencia()`
     * @return string
     */
    private static function rotulo_tendencia(array $tendencia): string {
        if (empty($tendencia['valido']) || $tendencia['inclinacao'] === null) {
            return 'sem-tendencia';
        }
        if ($tendencia['inclinacao'] >= self::TENDENCIA_LIMIAR) {
            return 'alta';
        }
        if ($tendencia['inclinacao'] <= -self::TENDENCIA_LIMIAR) {
            return 'queda';
        }
        return 'estavel';
    }

    /**
     * Marcadores contextuais de uma ocasião, na mesma janela do painel cognitivo.
     *
     * A tentativa não guarda o evento: o elo é a data. O diário do próprio dia ou
     * do dia anterior dá contexto; sem diário a ocasião fica `temcontexto = false`
     * e nunca é contada como "sem o marcador" — ausência de registro não é
     * evidência de ausência de condição.
     *
     * @param array $pordia retorno de `cognitivo::contexto_por_dia()`
     * @param int $time data de conclusão da tentativa
     * @return array{temcontexto: bool, marcadores: array}
     */
    private static function marcadores_da_ocasiao(array $pordia, int $time): array {
        $dia = (int) strtotime(date('Y-m-d', $time));
        $alvos = [$dia];
        for ($passo = 1; $passo <= cognitivo::JANELA_DIAS; $passo++) {
            $alvos[] = (int) strtotime('-' . $passo . ' day', $dia);
        }
        $temcontexto = false;
        $marcadores = [];
        foreach ($alvos as $alvo) {
            if (!isset($pordia[$alvo])) {
                continue;
            }
            if ($pordia[$alvo]['diarios'] > 0) {
                $temcontexto = true;
            }
            foreach ($pordia[$alvo]['marcadores'] as $chave => $marcador) {
                $marcadores[$chave] = (string) $marcador['rotulo'];
            }
        }
        return ['temcontexto' => $temcontexto, 'marcadores' => $marcadores];
    }

    /**
     * Resíduo médio com e sem cada marcador, por função cognitiva.
     *
     * O resíduo já vem ajustado pelo item e pela habilidade da tentativa, então a
     * diferença entre os dois lados é o **efeito momentâneo** do contexto: se a
     * função cai com sonolência e não cai sem ela, a dificuldade não é da função
     * naquele aluno. O EP soma a variância dos dois lados (P(1−P) já corrigida
     * pela incerteza de θ) e a banda de 95% é o ruído da amostra.
     *
     * @param array $ocasioes lista de ['temcontexto','marcadores','funcoes']
     * @return array{porfuncao: array, marcadores: array, ocasioescomcontexto: int}
     */
    private static function residuos_por_marcador(array $ocasioes): array {
        $catalogo = [];
        $comcontexto = 0;
        foreach ($ocasioes as $ocasiao) {
            if (!$ocasiao['temcontexto']) {
                continue;
            }
            $comcontexto++;
            foreach ($ocasiao['marcadores'] as $chave => $rotulo) {
                $catalogo[$chave] ??= [
                    'chave' => (string) $chave,
                    'tipo' => str_starts_with((string) $chave, 'fato:') ? 'fato' : 'metodologia',
                    'rotulo' => (string) $rotulo,
                    'ocasioes' => 0,
                ];
                $catalogo[$chave]['ocasioes']++;
            }
        }

        $buckets = [];
        foreach ($ocasioes as $ocasiao) {
            if (!$ocasiao['temcontexto']) {
                continue;
            }
            foreach ($ocasiao['funcoes'] as $fid => $dados) {
                foreach ($catalogo as $chave => $ignorado) {
                    $lado = isset($ocasiao['marcadores'][$chave]) ? 'com' : 'sem';
                    $buckets[(int) $fid][$chave][$lado] ??= ['n' => 0, 'somar' => 0.0, 'variancia' => 0.0];
                    $buckets[(int) $fid][$chave][$lado]['n'] += (int) $dados['n'];
                    $buckets[(int) $fid][$chave][$lado]['somar'] += (float) $dados['somar'];
                    $buckets[(int) $fid][$chave][$lado]['variancia'] += (float) $dados['variancia'];
                }
            }
        }

        $porfuncao = [];
        foreach ($buckets as $fid => $pormarcador) {
            foreach ($pormarcador as $chave => $lados) {
                $com = self::resumo_residuo($lados['com'] ?? null);
                $sem = self::resumo_residuo($lados['sem'] ?? null);
                if ($com['n'] <= 0) {
                    continue;
                }
                // Δ positivo = resíduo pior COM o marcador (mesma convenção do painel).
                $delta = ($com['media'] !== null && $sem['media'] !== null)
                    ? round($sem['media'] - $com['media'], 1) : null;
                $variancia = ($com['variancia'] ?? 0.0) + ($sem['variancia'] ?? 0.0);
                $erropadrao = ($com['n'] > 0 && $sem['n'] > 0)
                    ? round(100 * sqrt(max(0.0, $variancia)), 2) : null;
                $banda = $erropadrao === null ? null : round(1.96 * $erropadrao, 1);
                $porfuncao[(int) $fid][] = [
                    'chave' => (string) $chave,
                    'rotulo' => (string) ($catalogo[$chave]['rotulo'] ?? $chave),
                    'tipo' => (string) ($catalogo[$chave]['tipo'] ?? 'fato'),
                    'com' => $com['media'],
                    'sem' => $sem['media'],
                    'ncom' => (int) $com['n'],
                    'nsem' => (int) $sem['n'],
                    'delta' => $delta,
                    'erropadrao' => $erropadrao,
                    'banda' => $banda,
                    'significativo' => $banda !== null && $delta !== null && abs($delta) >= $banda,
                    'valido' => $com['n'] >= cognitivo::MIN_RESPOSTAS_LADO
                        && $sem['n'] >= cognitivo::MIN_RESPOSTAS_LADO,
                ];
            }
            usort($porfuncao[(int) $fid],
                static fn(array $a, array $b): int => abs($b['delta'] ?? 0) <=> abs($a['delta'] ?? 0));
        }

        return [
            'porfuncao' => $porfuncao,
            'marcadores' => array_values($catalogo),
            'ocasioescomcontexto' => $comcontexto,
        ];
    }

    /**
     * Média e variância da média de um lado do resíduo, em p.p.
     *
     * @param array|null $bucket ['n','somar','variancia']
     * @return array{n: int, media: float|null, variancia: float|null}
     */
    private static function resumo_residuo(?array $bucket): array {
        if ($bucket === null || (int) $bucket['n'] <= 0) {
            return ['n' => 0, 'media' => null, 'variancia' => null];
        }
        $n = (int) $bucket['n'];
        return [
            'n' => $n,
            'media' => round(100 * (float) $bucket['somar'] / $n, 1),
            'variancia' => (float) $bucket['variancia'] / ($n * $n),
        ];
    }

    /**
     * Condições contextuais das ocasiões: fatos observados e metodologias.
     *
     * A janela é a mesma do painel cognitivo (`cognitivo::JANELA_DIAS`): a
     * tentativa conta com o diário do próprio dia ou do dia anterior. Sem diário
     * registrado, a ocasião fica **sem contexto** e assim é dita — ausência de
     * registro não é ausência de condição.
     *
     * @param int $userid estudante
     * @param array $tentativas tentativas já recortadas pelos filtros
     * @return array
     */
    private static function condicoes_do_periodo(int $userid, array $tentativas): array {
        $pordia = cognitivo::contexto_por_dia($userid);
        $marcadores = [];
        $comcontexto = 0;

        foreach ($tentativas as $tentativa) {
            $dia = (int) strtotime(date('Y-m-d', (int) $tentativa['timeconcluida']));
            $alvos = [$dia];
            for ($passo = 1; $passo <= cognitivo::JANELA_DIAS; $passo++) {
                $alvos[] = (int) strtotime('-' . $passo . ' day', $dia);
            }
            $temdiario = false;
            $vistos = [];
            foreach ($alvos as $alvo) {
                if (!isset($pordia[$alvo])) {
                    continue;
                }
                if ($pordia[$alvo]['diarios'] > 0) {
                    $temdiario = true;
                }
                foreach ($pordia[$alvo]['marcadores'] as $chave => $marcador) {
                    // Cada ocasião conta uma vez por marcador, mesmo que o diário
                    // do dia anterior repita o mesmo fato.
                    if (isset($vistos[$chave])) {
                        continue;
                    }
                    $vistos[$chave] = true;
                    $marcadores[$chave] ??= [
                        'chave' => (string) $chave,
                        'tipo' => (string) $marcador['tipo'],
                        'rotulo' => (string) $marcador['rotulo'],
                        'ocasioes' => 0,
                        'dias' => [],
                    ];
                    $marcadores[$chave]['ocasioes']++;
                    if (!in_array($dia, $marcadores[$chave]['dias'], true)) {
                        $marcadores[$chave]['dias'][] = $dia;
                    }
                }
            }
            if ($temdiario) {
                $comcontexto++;
            }
        }

        foreach ($marcadores as $chave => $marcador) {
            sort($marcadores[$chave]['dias']);
        }
        $lista = array_values($marcadores);
        usort($lista, static function (array $a, array $b): int {
            if ($a['tipo'] !== $b['tipo']) {
                return strcmp($a['tipo'], $b['tipo']);
            }
            return $b['ocasioes'] <=> $a['ocasioes'] ?: strcasecmp($a['rotulo'], $b['rotulo']);
        });

        return [
            'janela' => cognitivo::JANELA_DIAS,
            'ocasioes' => count($tentativas),
            'ocasioescomcontexto' => $comcontexto,
            'marcadores' => $lista,
        ];
    }

    /**
     * Séries de evolução: um ponto por dia para cada vínculo (conteúdo ou função).
     *
     * O percentual é ponderado pela nota máxima das questões do dia, a mesma
     * regra do total do relatório.
     *
     * @param array $evolucao id do vínculo => ['id', 'nome', 'dias' => [dia => ganhos/maximo/questoes]]
     * @return array lista de séries com os dias em ordem crescente
     */
    private static function series_por_dia(array $evolucao): array {
        $series = [];
        foreach ($evolucao as $dados) {
            ksort($dados['dias']);
            $pontos = [];
            foreach ($dados['dias'] as $dia => $valores) {
                $pontos[] = [
                    'data' => (int) $dia,
                    'percentual' => $valores['maximo'] > 0
                        ? round(($valores['ganhos'] / $valores['maximo']) * 100) : 0,
                    'questoes' => (int) $valores['questoes'],
                ];
            }
            $series[] = [
                'id' => (int) $dados['id'],
                'nome' => (string) $dados['nome'],
                'pontos' => $pontos,
            ];
        }
        usort($series, static fn(array $a, array $b): int => strcasecmp($a['nome'], $b['nome']));
        return $series;
    }

    /**
     * Conteúdos curriculares ligados a cada questão pelo Classificador.
     *
     * O rótulo do conteúdo é o Título (código `Conteúdo_curricular_`), com o
     * `name` como fallback de registro antigo (§6).
     *
     * @param int[] $questionids
     * @return array questionid => lista de conteúdos
     */
    private static function conteudos_por_questao(array $questionids): array {
        global $DB;

        $ids = comum::ids_array($questionids);
        if (!$ids) {
            return [];
        }

        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'qc');
        $params['tiporelacao'] = classificador::CONTEUDO;
        $sql = "SELECT r.questionid, e.id, e.title
                  FROM {" . classificador::TABELA . "} r
                  JOIN {" . classificador::TABELA_CONTEUDO . "} e ON e.id = r.relacaoid
                 WHERE r.tiporelacao = :tiporelacao
                   AND r.questionid $insql
              ORDER BY e.title ASC";
        $registros = $DB->get_records_sql($sql, $params);

        $saida = [];
        foreach ($registros as $registro) {
            $saida[(int) $registro->questionid][] = [
                'id' => (int) $registro->id,
                'nome' => (string) $registro->title,
            ];
        }
        return $saida;
    }

    /**
     * Dificuldades calibradas (Rasch) das tentativas do recorte.
     *
     * Devolve o conjunto global (quizid 0) e o de cada questionário: o b do
     * questionário tem prioridade, porque é a mesma prova. `todos` é a união,
     * usada só para contar quantos itens têm calibração.
     *
     * @param array $tentativas tentativas já filtradas
     * @return array{global: array, porquiz: array, todos: array}
     */
    private static function dificuldades(array $tentativas): array {
        $global = tri::parametros(0);
        $porquiz = [];
        foreach (array_values(array_unique(array_column($tentativas, 'quizid'))) as $quizid) {
            $porquiz[(int) $quizid] = tri::parametros((int) $quizid);
        }
        $todos = $global;
        foreach ($porquiz as $parametros) {
            $todos += $parametros;
        }
        return ['global' => $global, 'porquiz' => $porquiz, 'todos' => $todos];
    }

    /**
     * Resposta dicotomizada do item, no mesmo corte da TRI.
     *
     * @param array $questao linha de `tentativas::questoes()`
     * @return int 1 = acertou, 0 = errou
     */
    private static function dicotomico(array $questao): int {
        if ((float) $questao['maxmark'] <= 0) {
            return 0;
        }
        return (((float) $questao['ganhos'] / (float) $questao['maxmark']) >= tri::CORTE) ? 1 : 0;
    }

    /**
     * Drill-down de evidências de uma função cognitiva, item a item.
     *
     * É a leitura que sustenta o indício sem virar diagnóstico: devolve cada
     * resposta a um item que mobiliza a função, com a tentativa, o θ da tentativa
     * e o contexto da aula (marcadores e o diário de instrução do dia ou do dia
     * anterior). Inclui também os itens **das mesmas tentativas** que não são da
     * função (`nafuncao = false`), para a tela poder abrir a tentativa completa.
     *
     * `semmarcador` é a ocasião com diário registrado e **nenhum** marcador: é o
     * núcleo da leitura de persistência — erro ali não é explicado pela condição
     * da aula. Tentativa sem diário fica `temcontexto = false` e não entra como
     * “sem sono”: ausência de registro não é evidência de ausência de condição.
     *
     * @param int $userid estudante
     * @param int $funcaoid função cognitiva
     * @return array
     */
    public static function evidencias(int $userid, int $funcaoid): array {
        global $DB;

        $usuario = $DB->get_record('user', ['id' => $userid, 'deleted' => 0], 'id');
        if (!$usuario) {
            throw new \moodle_exception('erro_usuario_invalido', 'local_gestaoacademica');
        }
        $funcao = null;
        foreach (classificador::funcoes() as $candidata) {
            if ((int) $candidata['id'] === $funcaoid) {
                $funcao = $candidata;
                break;
            }
        }
        if (!$funcao) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }

        $tentativas = tentativas::lote([], [], [$userid]);
        $questoes = tentativas::questoes(array_column($tentativas, 'uid'));
        $porquestao = [];
        foreach ($questoes as $questao) {
            $porquestao[(int) $questao['uid']][] = $questao;
        }
        $mapafuncoes = classificador::funcoes_por_questao(array_column($questoes, 'questionid'));
        $dificuldades = self::dificuldades($tentativas);
        $diarios = cognitivo::diarios_por_dia($userid);

        $linhas = [];
        $tentativascomdado = [];
        $etiquetasvistas = [];
        $ganhos = 0.0;
        $maximo = 0.0;
        $respostasfuncao = 0;
        $errosfuncao = 0;
        $comdiario = 0;

        foreach ($tentativas as $tentativa) {
            $itens = $porquestao[(int) $tentativa['uid']] ?? [];
            if (!$itens) {
                continue;
            }
            $idsfuncoes = [];
            foreach ($itens as $item) {
                foreach ($mapafuncoes[(int) $item['questionid']] ?? [] as $vinculada) {
                    $idsfuncoes[(int) $vinculada['id']] = true;
                }
            }
            if (!isset($idsfuncoes[$funcaoid])) {
                continue;
            }

            $parametros = ($dificuldades['porquiz'][(int) $tentativa['quizid']] ?? []) + $dificuldades['global'];
            $respostas = [];
            foreach ($itens as $item) {
                if (isset($parametros[(int) $item['questionid']])) {
                    $respostas[(int) $item['questionid']] = self::dicotomico($item);
                }
            }
            $theta = $respostas ? tri::estimar_theta($respostas, $parametros)['theta'] : null;

            // Contexto da ocasião: o diário do próprio dia ou do dia anterior.
            $dia = (int) strtotime(date('Y-m-d', (int) $tentativa['timeconcluida']));
            $alvos = [$dia];
            for ($passo = 1; $passo <= cognitivo::JANELA_DIAS; $passo++) {
                $alvos[] = (int) strtotime('-' . $passo . ' day', $dia);
            }
            $etiquetas = [];
            $diariosdaocasiao = [];
            $viradiarios = [];
            foreach ($alvos as $alvo) {
                foreach ($diarios[$alvo] ?? [] as $diario) {
                    $id = (int) $diario['id'];
                    if (isset($viradiarios[$id])) {
                        continue;
                    }
                    $viradiarios[$id] = true;
                    $diariosdaocasiao[] = $diario;
                    foreach ($diario['fatos'] as $fato) {
                        $etiquetas['fato:' . $fato] = $fato;
                    }
                    foreach ($diario['metodologias'] as $metodologia) {
                        $etiquetas['metodologia:' . $metodologia] = $metodologia;
                    }
                }
            }
            $rotulos = array_values($etiquetas);
            sort($rotulos);
            $temcontexto = (bool) $diariosdaocasiao;
            if ($temcontexto) {
                $comdiario++;
            }
            $tentativascomdado[(int) $tentativa['id']] = true;
            foreach ($rotulos as $rotulo) {
                $etiquetasvistas[$rotulo] = true;
            }

            foreach ($itens as $item) {
                $funcoesitem = $mapafuncoes[(int) $item['questionid']] ?? [];
                $idsitem = array_map('intval', array_column($funcoesitem, 'id'));
                $nafuncao = in_array($funcaoid, $idsitem, true);
                $dicotomico = self::dicotomico($item);
                // Resíduo item a item: o que sobra depois de tirar o item (b) e a
                // habilidade da tentativa (θ). É a coluna que sustenta o indício no
                // drill-down, em vez do acerto bruto.
                $bdaitem = isset($parametros[(int) $item['questionid']])
                    ? (float) $parametros[(int) $item['questionid']]['b'] : null;
                $probabilidade = ($theta !== null && $bdaitem !== null)
                    ? tri::prob($theta, $bdaitem) : null;
                $acerto = (float) $item['maxmark'] > 0
                    ? round(((float) $item['ganhos'] / (float) $item['maxmark']) * 100)
                    : 0;
                if ($nafuncao) {
                    $respostasfuncao++;
                    if ($dicotomico === 0) {
                        $errosfuncao++;
                    }
                    $ganhos += (float) $item['ganhos'];
                    $maximo += (float) $item['maxmark'];
                }
                $linhas[] = [
                    'tentativa' => (int) $tentativa['id'],
                    'time' => (int) $tentativa['timeconcluida'],
                    'quiz' => (string) $tentativa['quiz'],
                    'quizid' => (int) $tentativa['quizid'],
                    'questionid' => (int) $item['questionid'],
                    'nome' => (string) $item['questionname'],
                    'funcoes' => array_map(static fn(array $vinculada): array => [
                        'id' => (int) $vinculada['id'],
                        'codigo' => (string) ($vinculada['sigla'] !== '' ? $vinculada['sigla'] : $vinculada['nome']),
                    ], $funcoesitem),
                    'nafuncao' => $nafuncao,
                    'acerto' => $acerto,
                    'dicotomico' => $dicotomico,
                    'maxmark' => (float) $item['maxmark'],
                    'ganhos' => (float) $item['ganhos'],
                    'theta' => $theta,
                    'dificuldade' => $bdaitem,
                    'esperado' => $probabilidade === null ? null : round(100 * $probabilidade, 1),
                    'residual' => $probabilidade === null
                        ? null : round(100 * ($dicotomico - $probabilidade), 1),
                    'temcontexto' => $temcontexto,
                    'semmarcador' => $temcontexto && !$rotulos,
                    'marcadores' => $rotulos,
                    'diario' => $diariosdaocasiao,
                ];
            }
        }

        // Mais recente primeiro; dentro da tentativa, pelo nome do item.
        usort($linhas, static function (array $a, array $b): int {
            return $b['time'] <=> $a['time'] ?: strcasecmp($a['nome'], $b['nome']);
        });
        $marcadores = array_keys($etiquetasvistas);
        sort($marcadores);

        return [
            'funcao' => [
                'id' => (int) $funcao['id'],
                'nome' => (string) $funcao['title'],
                'codigo' => (string) $funcao['title'],
                'sigla' => (string) $funcao['sigla'],
                'percentual' => $maximo > 0 ? round(($ganhos / $maximo) * 100) : 0,
                'questoes' => $respostasfuncao,
            ],
            'resumo' => [
                'tentativas' => count($tentativascomdado),
                'respostas' => $respostasfuncao,
                'erros' => $errosfuncao,
                'acertos' => $respostasfuncao - $errosfuncao,
                'ocasioescomdiario' => $comdiario,
                'marcadores' => $marcadores,
                'janela' => cognitivo::JANELA_DIAS,
            ],
            'evidencias' => $linhas,
        ];
    }

    /**
     * Pareceres registrados para o estudante, do mais recente para o mais antigo.
     *
     * @param int $userid estudante
     * @return array
     */
    public static function pareceres(int $userid): array {
        global $DB;

        $sql = "SELECT p.id, p.parecer, p.data, p.timecreated, p.usermodified,
                       u.firstname, u.lastname, u.firstnamephonetic, u.lastnamephonetic,
                       u.middlename, u.alternatename
                  FROM {" . self::TABELA_PARECER . "} p
             LEFT JOIN {user} u ON u.id = p.usermodified
                 WHERE p.userid = :userid
              ORDER BY p.id DESC";
        $registros = $DB->get_records_sql($sql, ['userid' => $userid]);
        $removido = get_string('usuario_removido', 'local_gestaoacademica');

        $saida = [];
        foreach ($registros as $registro) {
            $autor = $registro->firstname === null ? $removido : fullname($registro);
            $saida[] = [
                'id' => (int) $registro->id,
                'parecer' => (string) $registro->parecer,
                'data' => (int) $registro->data,
                'timecreated' => (int) $registro->timecreated,
                'autor' => $autor,
            ];
        }
        return $saida;
    }

    /**
     * Grava um parecer do usuário da sessão sobre o relatório do estudante.
     *
     * @param array $payload corpo da requisição (`userid`, `parecer`, `data`)
     * @param int $autorid usuário da sessão
     * @return int id do parecer
     */
    public static function salvar_parecer(array $payload, int $autorid): int {
        global $DB;

        $userid = (int) ($payload['userid'] ?? 0);
        if ($userid <= 0 || !$DB->record_exists('user', ['id' => $userid, 'deleted' => 0])) {
            throw new \moodle_exception('erro_usuario_invalido', 'local_gestaoacademica');
        }
        $parecer = trim((string) ($payload['parecer'] ?? ''));
        if ($parecer === '') {
            throw new \moodle_exception('erro_parecer_obrigatorio', 'local_gestaoacademica');
        }
        $data = (int) ($payload['data'] ?? 0);
        if ($data <= 0) {
            $data = time();
        }
        // A data do parecer é só o dia escolhido: normaliza para a meia-noite.
        $data = usergetmidnight($data);

        $agora = time();
        $registro = (object) [
            'userid' => $userid,
            'parecer' => $parecer,
            'data' => $data,
            'usermodified' => $autorid,
            'timecreated' => $agora,
            'timemodified' => $agora,
        ];
        return (int) $DB->insert_record(self::TABELA_PARECER, $registro);
    }
}
