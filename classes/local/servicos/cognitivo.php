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
 * Painel cognitivo integrado do Relatório (AGENTS.md §16).
 *
 * Camada de leitura que junta, em um só lugar, o que já existe em três serviços:
 *
 * - `neuro`: desempenho por função cognitiva a partir das tentativas
 *   (`tentativas`), com as relações do `classificador` item → função;
 * - `tri`: a dificuldade calibrada dos itens (b) e, por tentativa, θ estimado
 *   com b fixo (`tri::estimar_theta()`);
 * - `diagnostico`: os eventos da unidade com os fatos observados (legendas do
 *   diário) e as metodologias didáticas — as condições contextuais da aula.
 *
 * A ideia do painel é separar duas camadas: o **desenvolvimento** da função
 * (o que persiste ao longo das tentativas) e a **mobilização momentânea** (o
 * que muda com a condição da aula). Por isso a comparação de acerto só entra
 * em ocasiões **com contexto registrado** (um diário de instrução no dia, ou nos
 * `JANELA_DIAS` dias anteriores): ausência de registro não é
 * evidência de ausência de sono. Tentativa sem diário fica fora das duas
 * pontas da comparação e continua contando só no total.
 *
 * Nada aqui é diagnóstico: as saídas são contagens, percentuais ponderados
 * pela nota máxima das questões e um rótulo de indício com os mínimos de
 * amostra explícitos. A regra dos mínimos mora nesta classe, para o painel não
 * inventar um segundo critério na tela.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cognitivo {
    /**
     * Janela de pareamento tentativa ↔ evento, em dias.
     *
     * A tentativa não guarda o evento: o único elo é a data. Uma tentativa
     * respondida no dia da aula ou até 10 dias depois conta com o contexto dos
     * encontros da janela (cada marcador uma vez por ocasião, mesmo repetido em
     * vários diários); sem diário na janela ela fica sem contexto — fora dos dois
     * lados da comparação e dita assim na tela —, em vez de ser tratada como
     * "sem a condição".
     */
    public const JANELA_DIAS = 10;

    /** Respostas item-ocasião mínimas para a função aparecer medida. */
    public const MIN_RESPOSTAS_FUNCAO = 5;

    /**
     * Respostas item-ocasião mínimas de **cada lado** da comparação contextual.
     *
     * O mínimo existe para a banda de 95% ter um tamanho utilizável: com 8 por
     * lado, no pior caso (p = 0,5 nas duas pontas) a banda passava de 49 p.p. e
     * qualquer diferença nominal virava "achado". Com 24 ela cai para ~28 p.p.
     * no mesmo pior caso, e menos que isso quando o acerto está longe de 0,5.
     * Subir o número é o único jeito honesto de estreitar a banda — a banda é
     * medida nos dados, não escolhida na tela.
     */
    public const MIN_RESPOSTAS_LADO = 24;

    /** Ocasiões mínimas sem marcador para o indício de persistência. */
    public const MIN_OCASIOES = 2;

    /** Itens respondidos mínimos para estimar θ de uma tentativa (o EP dispara abaixo disso). */
    public const MIN_ITENS_THETA = 5;

    /**
     * Diferença mínima, em pontos percentuais, para um indício.
     *
     * É o piso: o indício contextual exige também que a diferença passe da banda
     * de 95% (ver `significativo` em `comparacoes_da_funcao()`).
     */
    public const LIMIAR = 10.0;

    /** Teto de indícios devolvidos (a lista é de investigação, não um ranking). */
    public const LIMITE_INDICIOS = 12;

    /** Corte de dicotomização da tentativa, o mesmo de `tri::CORTE`. */
    public const CORTE = 0.5;

    /**
     * Estudantes que podem ser acompanhados: os membros de alguma subturma.
     *
     * Mesma população do Relatório discente e do Diagnóstico discente
     * — a leitura é a de `historico_discente`, não uma consulta nova.
     *
     * @param int $limite máximo de estudantes
     * @return array lista de ['id','nome','username']
     */
    public static function usuarios(int $limite = tentativas::LIMITE_USUARIOS, int $solicitante = 0): array {
        // Mesmo escopo do painel (GA-05).
        return historico_discente::usuarios($limite, $solicitante);
    }

    /**
     * Painel cognitivo de um estudante.
     *
     * @param int $userid estudante consultado
     * @return array
     */
    public static function painel(int $userid): array {
        global $DB;

        $campos = 'id, firstname, lastname, firstnamephonetic, lastnamephonetic, middlename, alternatename, username';
        $usuario = $DB->get_record('user', ['id' => $userid, 'deleted' => 0], $campos);
        if (!$usuario) {
            throw new \moodle_exception('erro_usuario_invalido', 'local_gestaoacademica');
        }

        $tentativas = tentativas::lote([], [], [$userid]);
        $catalogo = classificador::funcoes();

        // O catálogo inteiro entra na saída, inclusive as funções sem item
        // respondido: "sem dados" é uma resposta do painel, não uma linha que
        // some (a lista precisa ter as 23, ou o total que o cadastro tiver).
        $funcoes = [];
        foreach ($catalogo as $funcao) {
            $funcoes[(int) $funcao['id']] = self::funcao_vazia($funcao);
        }

        $registros = [];
        $itens = [];
        $marcadores = [];
        $comparacoes = [];
        $diasdocontexto = [];
        // Covariáveis contextuais (resíduo e modelo com θ ajustado).
        $residuosocasiao = [];
        $ocasioesmodelo = [];
        $globalganhos = 0.0;
        $globalmaximo = 0.0;
        $globalrespostas = 0;

        if ($tentativas) {
            $questoes = tentativas::questoes(array_column($tentativas, 'uid'));
            $poruid = [];
            $questionids = [];
            foreach ($questoes as $questao) {
                $poruid[(int) $questao['uid']][] = $questao;
                $questionids[(int) $questao['questionid']] = (int) $questao['questionid'];
                $qid = (int) $questao['questionid'];
                if (!isset($itens[$qid])) {
                    $itens[$qid] = [
                        'questionid' => $qid,
                        'nome' => (string) $questao['questionname'],
                        'b' => null,
                        'respostas' => 0,
                        'ocasioes' => 0,
                        'ganhos' => 0.0,
                        'maximo' => 0.0,
                        'percentual' => null,
                        'funcoes' => [],
                    ];
                }
            }
            $funcoesporquestao = classificador::funcoes_por_questao(array_values($questionids));
            foreach ($funcoesporquestao as $qid => $relacionadas) {
                if (isset($itens[(int) $qid])) {
                    $itens[(int) $qid]['funcoes'] = $relacionadas;
                }
            }

            // Parâmetros já calibrados: primeiro os do questionário da tentativa,
            // com o conjunto global como reserva — o painel não calibra nada.
            $bglobal = tri::parametros(0);
            $porquiz = [];
            foreach (array_unique(array_column($tentativas, 'quizid')) as $quizid) {
                $porquiz[(int) $quizid] = tri::parametros((int) $quizid);
            }
            $bporquestao = [];
            foreach ($porquiz as $parametros) {
                foreach ($parametros as $qid => $parametro) {
                    $bporquestao[(int) $qid] ??= $parametro;
                }
            }
            foreach ($bglobal as $qid => $parametro) {
                $bporquestao[(int) $qid] ??= $parametro;
            }
            foreach ($itens as $qid => $item) {
                if (!isset($bporquestao[$qid])) {
                    continue;
                }
                $itens[$qid]['b'] = (float) $bporquestao[$qid]['b'];
                $itens[$qid]['respostas'] = (int) $bporquestao[$qid]['respostas'];
            }

            // Condições da aula: só o que o Diagnóstico já resolve (eventos da
            // unidade, diário do estudante, fatos e metodologias).
            $diasdocontexto = self::contexto_por_dia($userid);

            // θ por tentativa gravado na calibração (`_tri_medida`): a série do
            // painel é a mesma medida da TRI, não uma estimativa paralela. A
            // tentativa posterior à calibração não tem linha e cai na
            // estimativa de leitura, abaixo.
            $medidas = [];
            foreach (tri::medidas($userid) as $medida) {
                $medidas[(int) $medida['attemptid']] = $medida;
            }

            foreach ($tentativas as $tentativa) {
                $registro = self::registro_da_tentativa(
                    $tentativa,
                    $poruid[(int) $tentativa['uid']] ?? [],
                    $funcoesporquestao,
                    $diasdocontexto,
                    $porquiz,
                    $bglobal,
                    $medidas
                );

                $residuosocasiao[] = [
                    'tentativa' => (int) $registro['tentativa'],
                    'temcontexto' => $registro['temcontexto'],
                    'marcadores' => $registro['marcadores'],
                    'funcoes' => $registro['residuos'],
                ];
                $ocasioesmodelo[] = [
                    'tentativa' => (int) $registro['tentativa'],
                    'temcontexto' => $registro['temcontexto'],
                    'marcadores' => $registro['marcadores'],
                    'respostas' => $registro['respostasdicotomicas'],
                    'parametros' => $registro['parametros'],
                    'time' => (int) $registro['time'],
                ];

                // O catálogo conta **ocasiões** (tentativas), não funções:
                // incrementar dentro do laço de funções multiplicaria o número
                // pelo tamanho da função.
                if ($registro['temcontexto']) {
                    foreach ($registro['marcadores'] as $chave => $rotulo) {
                        $marcadores[$chave] ??= [
                            'chave' => $chave,
                            'tipo' => self::tipo_marcador((string) $chave),
                            'rotulo' => $rotulo,
                            'ocasioes' => 0,
                        ];
                        $marcadores[$chave]['ocasioes']++;
                    }
                }

                foreach ($registro['funcoes'] as $fid => $dados) {
                    if ($dados['itens'] <= 0 || !$registro['temcontexto']) {
                        continue;
                    }
                    foreach ($registro['marcadores'] as $chave => $ignorado) {
                        $comparacoes[(int) $fid][$chave] ??= [
                            'com' => self::bucket(),
                            'sem' => self::bucket(),
                        ];
                    }
                }

                foreach ($registro['itens'] as $qid => $dados) {
                    if (!isset($itens[(int) $qid])) {
                        continue;
                    }
                    $itens[(int) $qid]['ganhos'] += $dados['ganhos'];
                    $itens[(int) $qid]['maximo'] += $dados['maximo'];
                    $itens[(int) $qid]['ocasioes']++;
                }

                $globalganhos += $registro['ganhos'];
                $globalmaximo += $registro['maximo'];
                $globalrespostas += $registro['respostas'];
                $registros[] = $registro;
            }
        }

        // Covariáveis contextuais: resíduo por marcador e o modelo com o contexto
        // dentro (θ ajustado). Os dois leem as mesmas ocasiões com diário.
        $residuos = self::residuos_por_marcador($residuosocasiao);
        $modelo = self::modelo_contextual($ocasioesmodelo);
        $residuogeral = [];
        foreach ($residuosocasiao as $ocasiao) {
            foreach ($ocasiao['funcoes'] as $fid => $dados) {
                $residuogeral[$fid] ??= ['n' => 0, 'somar' => 0.0, 'variancia' => 0.0];
                $residuogeral[$fid]['n'] += (int) $dados['n'];
                $residuogeral[$fid]['somar'] += (float) $dados['somar'];
                $residuogeral[$fid]['variancia'] += (float) $dados['variancia'];
            }
        }
        foreach ($residuogeral as $fid => $dados) {
            $resumo = self::resumo_residuo($dados);
            $residuogeral[$fid] = [
                'media' => $resumo['media'],
                'n' => (int) $resumo['n'],
                'erropadrao' => ($resumo['n'] > 0 && $resumo['variancia'] !== null)
                    ? round(100 * sqrt($resumo['variancia']), 1) : null,
            ];
        }

        // Acumula as funções por tentativa, nos dois recortes de contexto.
        foreach ($registros as $registro) {
            foreach ($registro['funcoes'] as $fid => $dados) {
                $fid = (int) $fid;
                if (!isset($funcoes[$fid])) {
                    continue;
                }
                $funcoes[$fid]['ganhos'] += $dados['ganhos'];
                $funcoes[$fid]['maximo'] += $dados['maximo'];
                $funcoes[$fid]['respostas'] += $dados['itens'];
                $funcoes[$fid]['ocasioes']++;
                $percentual = self::percentual($dados['ganhos'], $dados['maximo']);
                $funcoes[$fid]['serie'][] = [
                    'tentativa' => $registro['tentativa'],
                    'quiz' => $registro['quiz'],
                    'curso' => $registro['curso'],
                    'time' => $registro['time'],
                    'percentual' => $percentual,
                    'respostas' => $dados['itens'],
                    'theta' => $registro['theta'],
                    'comcontexto' => $registro['temcontexto'],
                    'marcadores' => array_values($registro['marcadores']),
                    // As chaves alimentam o modelo de estado-traço (o rótulo sozinho
                    // não reconstrói o vetor de contexto).
                    'marcadoreschaves' => array_keys($registro['marcadores']),
                    // Resíduo médio da função naquela ocasião (p.p.) e o EP dele.
                    'residuo' => isset($registro['residuos'][$fid])
                        ? round(100 * $registro['residuos'][$fid]['somar']
                            / max(1, $registro['residuos'][$fid]['n']), 1) : null,
                    'residuoep' => isset($registro['residuos'][$fid])
                        ? round(100 * sqrt(max(0.0, $registro['residuos'][$fid]['variancia']))
                            / max(1, $registro['residuos'][$fid]['n']), 1) : null,
                    // θ ajustado pelo contexto (covariável dentro do modelo).
                    'thetaajustado' => $modelo['thetas'][$registro['tentativa']]['thetaajustado'] ?? null,
                    'efeito' => $modelo['thetas'][$registro['tentativa']]['efeito'] ?? null,
                ];
                $funcoes[$fid]['ultima'] = ['percentual' => $percentual, 'time' => $registro['time']];

                if ($registro['temcontexto']) {
                    if (!$registro['marcadores']) {
                        self::acumular($funcoes[$fid]['semmarcador'], $dados);
                    } else {
                        self::acumular($funcoes[$fid]['commarcador'], $dados);
                    }
                    foreach ($registro['marcadores'] as $chave => $rotulo) {
                        self::acumular($comparacoes[$fid][$chave]['com'], $dados);
                    }
                }
            }
        }

        // O outro lado de cada marcador: as tentativas com contexto em que ele
        // **não** foi registrado. Só vale como "sem o marcador" porque a aula
        // daquele dia tem diário — é o que `temcontexto` já garantiu.
        foreach ($registros as $registro) {
            if (!$registro['temcontexto']) {
                continue;
            }
            foreach ($registro['funcoes'] as $fid => $dados) {
                foreach ($comparacoes[(int) $fid] ?? [] as $chave => $comparacao) {
                    if (isset($registro['marcadores'][$chave])) {
                        continue;
                    }
                    self::acumular($comparacoes[(int) $fid][$chave]['sem'], $dados);
                }
            }
        }

        $global = self::percentual($globalganhos, $globalmaximo);
        foreach ($funcoes as $fid => $funcao) {
            $funcoes[$fid]['percentual'] = self::percentual($funcao['ganhos'], $funcao['maximo']);
            $funcoes[$fid]['tendencia'] = self::tendencia($funcao['serie']);
            $funcoes[$fid]['marcadores'] = self::comparacoes_da_funcao(
                $comparacoes[$fid] ?? [],
                $marcadores
            );
            $funcoes[$fid]['indicio'] = self::classificar($funcoes[$fid], $global);
        }

        foreach ($funcoes as $fid => $funcao) {
            $funcoes[$fid]['residuos'] = $residuos['porfuncao'][$fid] ?? [];
            $funcoes[$fid]['residuo'] = $residuogeral[$fid]
                ?? ['media' => null, 'n' => 0, 'erropadrao' => null];
            // Traço × estado por função: o snapshot do parecer cognitivo precisa do
            // mesmo modelo que o perfil cognitivo exibe.
            $funcoes[$fid]['traco'] = self::traco_da_serie($funcao['serie'], $marcadores);
        }

        $indicios = self::indicios($funcoes, $global);
        $itens = self::itens_para_tela($itens);

        $contexto = [];
        foreach ($marcadores as $chave => $marcador) {
            $funcoesdomarcador = [];
            foreach ($funcoes as $fid => $funcao) {
                foreach ($funcao['marcadores'] as $comparacao) {
                    if ($comparacao['chave'] !== $chave) {
                        continue;
                    }
                    $funcoesdomarcador[] = [
                        'id' => (int) $fid,
                        'nome' => $funcao['nome'],
                        'sigla' => $funcao['sigla'],
                        'com' => $comparacao['com'],
                        'sem' => $comparacao['sem'],
                        'ncom' => $comparacao['ncom'],
                        'nsem' => $comparacao['nsem'],
                        'delta' => $comparacao['delta'],
                        'erropadrao' => $comparacao['erropadrao'],
                        'banda' => $comparacao['banda'],
                        'significativo' => $comparacao['significativo'],
                        'valido' => $comparacao['valido'],
                    ];
                }
            }
            usort($funcoesdomarcador, static function (array $a, array $b): int {
                return ($b['delta'] ?? -999) <=> ($a['delta'] ?? -999);
            });
            $contexto[] = [
                'chave' => $chave,
                'tipo' => $marcador['tipo'],
                'rotulo' => $marcador['rotulo'],
                'ocasioes' => (int) $marcador['ocasioes'],
                'funcoes' => $funcoesdomarcador,
            ];
        }
        usort($contexto, static function (array $a, array $b): int {
            if ($a['tipo'] !== $b['tipo']) {
                return strcmp($a['tipo'], $b['tipo']);
            }
            return $b['ocasioes'] <=> $a['ocasioes'];
        });

        $comcontexto = count(array_filter($registros, static fn(array $registro): bool => $registro['temcontexto']));

        return [
            'usuario' => [
                'id' => (int) $usuario->id,
                'nome' => fullname($usuario),
                'username' => (string) $usuario->username,
            ],
            'resumo' => [
                'tentativas' => count($registros),
                'tentativascomcontexto' => $comcontexto,
                'tentativassemcontexto' => count($registros) - $comcontexto,
                'respostas' => $globalrespostas,
                'percentual' => $global,
                'funcoes' => count($catalogo),
                'funcoesmedidas' => count(array_filter(
                    $funcoes,
                    static fn(array $funcao): bool => $funcao['respostas'] > 0
                )),
                'itens' => count($itens),
                'itenscalibrados' => count(array_filter(
                    $itens,
                    static fn(array $item): bool => $item['b'] !== null
                )),
                'indicios' => count($indicios),
                'janela' => self::JANELA_DIAS,
                'minrespostas' => self::MIN_RESPOSTAS_LADO,
                'minfuncao' => self::MIN_RESPOSTAS_FUNCAO,
                'minocasioes' => self::MIN_OCASIOES,
                'limiar' => self::LIMIAR,
            ],
            'funcoes' => array_values($funcoes),
            'itens' => $itens,
            'contexto' => [
                'janela' => self::JANELA_DIAS,
                'marcadores' => $contexto,
            ],
            'indicios' => $indicios,
            // Modelo com o contexto dentro (θ ajustado) e a covariável residual.
            'modelo' => array_diff_key($modelo, ['thetas' => true]),
            'residuos' => [
                'janela' => self::JANELA_DIAS,
                'minrespostas' => self::MIN_RESPOSTAS_LADO,
                'ocasioescomcontexto' => $residuos['ocasioescomcontexto'],
            ],
        ];
    }

    /**
     * Registro de uma tentativa: funções, itens, θ e marcadores do dia.
     *
     * @param array $tentativa linha de `tentativas::lote()`
     * @param array $questoes questões da tentativa (`tentativas::questoes()`)
     * @param array $funcoesporquestao questionid => funções do classificador
     * @param array $diasdocontexto dia => ['diarios','marcadores']
     * @param array $porquiz quizid => parâmetros já calibrados
     * @param array $bglobal parâmetros do conjunto global (reserva)
     * @param array $medidas medida gravada por tentativa (`_tri_medida`), por attemptid
     * @return array
     */
    private static function registro_da_tentativa(
        array $tentativa,
        array $questoes,
        array $funcoesporquestao,
        array $diasdocontexto,
        array $porquiz,
        array $bglobal,
        array $medidas = []
    ): array {
        $dia = (int) strtotime(date('Y-m-d', (int) $tentativa['timeconcluida']));
        $diasalvo = [$dia];
        for ($passo = 1; $passo <= self::JANELA_DIAS; $passo++) {
            $diasalvo[] = (int) strtotime('-' . $passo . ' day', $dia);
        }

        $marcadores = [];
        $temcontexto = false;
        foreach ($diasalvo as $alvo) {
            if (!isset($diasdocontexto[$alvo])) {
                continue;
            }
            if ($diasdocontexto[$alvo]['diarios'] > 0) {
                $temcontexto = true;
            }
            foreach ($diasdocontexto[$alvo]['marcadores'] as $chave => $marcador) {
                $marcadores[$chave] = $marcador['rotulo'];
            }
        }

        $porfuncao = [];
        $poritem = [];
        $dicot = [];
        $itensfunc = [];
        $ganhos = 0.0;
        $maximo = 0.0;
        $respostas = 0;

        // Parâmetros da tentativa: b do questionário sobre o conjunto global.
        // Calculados **antes** do laço: o b de cada item é o que permite o resíduo
        // (e θ depende deles).
        $parametros = $porquiz[(int) $tentativa['quizid']] ?? [];
        if (!$parametros) {
            $parametros = $bglobal;
        }

        foreach ($questoes as $questao) {
            $notamaxima = (float) $questao['maxmark'];
            if ($notamaxima <= 0) {
                // Sem pontuação não há acerto a medir: a mesma regra da TRI.
                continue;
            }
            $qid = (int) $questao['questionid'];
            $ganho = (float) $questao['ganhos'];
            $dicot[$qid] = ($ganho / $notamaxima) >= self::CORTE ? 1 : 0;
            // Dificuldade do item: o resíduo precisa dela por item, não só o θ.
            $b = isset($parametros[$qid]) ? (float) $parametros[$qid]['b'] : null;
            $ganhos += $ganho;
            $maximo += $notamaxima;
            $respostas++;

            $poritem[$qid] ??= ['ganhos' => 0.0, 'maximo' => 0.0];
            $poritem[$qid]['ganhos'] += $ganho;
            $poritem[$qid]['maximo'] += $notamaxima;

            foreach ($funcoesporquestao[$qid] ?? [] as $funcao) {
                $fid = (int) $funcao['id'];
                $porfuncao[$fid] ??= ['ganhos' => 0.0, 'maximo' => 0.0, 'itens' => 0];
                $porfuncao[$fid]['ganhos'] += $ganho;
                $porfuncao[$fid]['maximo'] += $notamaxima;
                $porfuncao[$fid]['itens']++;
                if ($b !== null) {
                    $itensfunc[$fid][] = ['b' => $b, 'x' => $dicot[$qid]];
                }
            }
        }

        // θ da ocasião com b fixo: só com itens suficientes, senão o número
        // parece preciso e não é. O parecer continua sendo do relatório de
        // neuroaprendizagem, não daqui. A medida gravada manda (é a mesma da
        // calibração); a estimativa de leitura só cobre a tentativa posterior a
        // ela — e nunca sobrescreve o que a TRI já registrou.
        $theta = null;
        $erropadrao = null;
        $persistida = $medidas[(int) $tentativa['id']] ?? null;
        if ($persistida !== null) {
            $theta = (float) $persistida['theta'];
            $erropadrao = $persistida['erropadrao'] === null ? null : (float) $persistida['erropadrao'];
        } else if (count($dicot) >= self::MIN_ITENS_THETA) {
            $estimado = tri::estimar_theta($dicot, $parametros);
            $theta = $estimado['theta'];
            $erropadrao = $estimado['erropadrao'];
        }

        // Resíduo por função: acerto observado − o que o Rasch previa para o θ da
        // tentativa e o b de cada item. A mesma conta do relatório de
        // neuroaprendizagem, aqui guardada por ocasião para a covariável.
        $residuos = [];
        if ($theta !== null) {
            $varianciatheta = ((float) ($erropadrao ?? 0.0)) ** 2;
            foreach ($itensfunc as $fid => $itens) {
                $soma = 0.0;
                $variancia = 0.0;
                foreach ($itens as $item) {
                    $probabilidade = tri::prob($theta, $item['b']);
                    $soma += $item['x'] - $probabilidade;
                    $variancia += $probabilidade * (1 - $probabilidade);
                }
                $residuos[(int) $fid] = [
                    'n' => count($itens),
                    'somar' => $soma,
                    'variancia' => $variancia + ($variancia * $variancia) * $varianciatheta,
                ];
            }
        }

        return [
            'tentativa' => (int) $tentativa['id'],
            'quiz' => (string) $tentativa['quiz'],
            'curso' => (string) $tentativa['curso'],
            'time' => (int) $tentativa['timeconcluida'],
            'theta' => $theta,
            'temcontexto' => $temcontexto,
            'marcadores' => $marcadores,
            'funcoes' => $porfuncao,
            'itens' => $poritem,
            'ganhos' => $ganhos,
            'maximo' => $maximo,
            'respostas' => $respostas,
            'residuos' => $residuos,
            'respostasdicotomicas' => $dicot,
            'parametros' => $parametros,
        ];
    }

    /**
     * Marcadores contextuais por dia, a partir do Diagnóstico discente.
     *
     * Reaproveita `diagnostico::relatorio()` de propósito: a cadeia
     * estudante → curso → unidade → evento e o snapshot do evento já moram lá.
     * Aqui só se achata o resultado para dia → fatos observados e metodologias.
     *
     * O que conta como contexto é o **diário de instrução** do dia — é nele que
     * ficam os fatos observados e a metodologia — e o **diário de rotina** que
     * alcança o estudante no dia (as legendas dos registros, `rotinas_por_dia()`). Uma lista de presença sem
     * diário não diz nada sobre sono, então não transforma "sem registro" em
     * "sem condição".
     *
     * Pública porque o perfil cognitivo mostra as mesmas
     * condições contextuais: o pareamento tentativa ↔ diário fica em um lugar só.
     *
     * @param int $userid estudante
     * @return array dia => ['diarios' => int, 'marcadores' => [chave => ['tipo','rotulo']]]
     */
    public static function contexto_por_dia(int $userid): array {
        $saida = [];
        foreach (self::diarios_por_dia($userid) as $dia => $diarios) {
            $saida[$dia] = ['diarios' => count($diarios), 'marcadores' => []];
            foreach ($diarios as $diario) {
                foreach ($diario['fatos'] as $fato) {
                    $saida[$dia]['marcadores']['fato:' . $fato] = ['tipo' => 'fato', 'rotulo' => $fato];
                }
                foreach ($diario['metodologias'] as $metodologia) {
                    $saida[$dia]['marcadores']['metodologia:' . $metodologia] = [
                        'tipo' => 'metodologia',
                        'rotulo' => $metodologia,
                    ];
                }
                // Diário de rotina: as legendas do registro do dia (§16).
                foreach ($diario['rotinas'] ?? [] as $legenda) {
                    $saida[$dia]['marcadores']['rotina:' . $legenda] = ['tipo' => 'rotina', 'rotulo' => $legenda];
                }
            }
        }
        return $saida;
    }

    /**
     * Diários de instrução do estudante agrupados pelo dia do evento.
     *
     * É a leitura única do pareamento tentativa ↔ aula: `contexto_por_dia()`
     * tira daqui os marcadores e o drill-down de evidências do relatório de
     * neuroaprendizagem tira o registro completo (fatos, metodologias e
     * observação) do dia ou dos `JANELA_DIAS` dias anteriores.
     *
     * @param int $userid estudante
     * @return array dia (meia-noite) => lista de ['id','titulo','observacao','fatos','metodologias']
     */
    public static function diarios_por_dia(int $userid): array {
        $saida = [];
        foreach (diagnostico::relatorio($userid)['unidades'] ?? [] as $unidade) {
            foreach ($unidade['eventos'] ?? [] as $evento) {
                $dia = (int) strtotime(date('Y-m-d', (int) $evento['data']));
                foreach ($evento['diarios'] ?? [] as $diario) {
                    $fatos = [];
                    foreach ($diario['fatos'] ?? [] as $fato) {
                        $fato = trim((string) $fato);
                        if ($fato !== '') {
                            $fatos[] = $fato;
                        }
                    }
                    $metodologias = [];
                    foreach ($diario['metodologias'] ?? [] as $metodologia) {
                        $metodologia = trim((string) $metodologia);
                        if ($metodologia !== '') {
                            $metodologias[] = $metodologia;
                        }
                    }
                    $saida[$dia][] = [
                        'id' => (int) ($diario['id'] ?? 0),
                        'fonte' => 'instrucao',
                        'titulo' => (string) ($diario['titulo'] ?? ''),
                        'observacao' => (string) ($diario['observacao'] ?? ''),
                        'fatos' => $fatos,
                        'metodologias' => $metodologias,
                        'rotinas' => [],
                    ];
                }
            }
        }
        // Diários de rotina do estudante: entram no mesmo dia, como mais uma fonte
        // das condições da aula (as legendas dos registros que o alcançam).
        foreach (self::rotinas_por_dia($userid) as $dia => $rotinas) {
            foreach ($rotinas as $rotina) {
                $saida[$dia][] = $rotina;
            }
        }
        return $saida;
    }

    /**
     * Tipo do marcador pela chave: `fato:`, `rotina:` ou metodologia.
     *
     * @param string $chave
     * @return string fato | rotina | metodologia
     */
    public static function tipo_marcador(string $chave): string {
        if (str_starts_with($chave, 'fato:')) {
            return 'fato';
        }
        return str_starts_with($chave, 'rotina:') ? 'rotina' : 'metodologia';
    }

    /**
     * Diários de rotina que alcançam o estudante, agrupados pelo dia do registro.
     *
     * Um registro alcança o estudante quando ele é de uma das **subturmas** do
     * registro; sem subturma, quando é da **turma** do registro; sem turma,
     * quando é de uma das turmas do **vínculo do curso** do diário (o registro
     * vale para o curso inteiro). Os registros do mesmo diário no mesmo dia viram
     * uma entrada só, com as legendas (os marcadores `rotina:`) e as descrições
     * (a observação do dia), na mesma forma das entradas do diário de instrução.
     *
     * @param int $userid estudante
     * @return array dia (meia-noite) => lista de ['id','fonte','titulo','observacao','fatos','metodologias','rotinas']
     */
    public static function rotinas_por_dia(int $userid): array {
        global $DB;
        if ($userid <= 0) {
            return [];
        }
        $turmas = gestor::turmas_do_usuario($userid);
        $subturmas = [];
        foreach ($DB->get_records_select(
            'local_gestaoacademica_subturma',
            $DB->sql_like('userids', ':termo'),
            ['termo' => '%' . $userid . '%'],
            '',
            'id, userids'
        ) as $subturma) {
            if (in_array($userid, comum::ids_array($subturma->userids), true)) {
                $subturmas[] = (int) $subturma->id;
            }
        }
        if (!$turmas && !$subturmas) {
            return [];
        }
        $sql = "SELECT g.id, g.data, g.descricao, g.legendatitle, g.legendas, g.turmaid, g.subturmaids,
                       r.cursoid, e.id AS enqueteid, e.title
                  FROM {" . rotinas::TABELA_REGISTRO . "} g
                  JOIN {" . rotinas::TABELA . "} r ON r.id = g.rotinaid
                  JOIN {" . enquetes::TABELA_ENQUETE . "} e ON e.id = r.enqueteid
                 WHERE e.modalidade = :modalidade
              ORDER BY g.data ASC, g.sortorder ASC, g.id ASC";
        $turmasporcurso = [];
        $saida = [];
        foreach ($DB->get_records_sql($sql, ['modalidade' => rotinas::MODALIDADE]) as $registro) {
            $dosubturma = comum::ids_array($registro->subturmaids ?? '');
            if ($dosubturma) {
                $alcanca = (bool) array_intersect($dosubturma, $subturmas);
            } else if ((int) $registro->turmaid > 0) {
                $alcanca = in_array((int) $registro->turmaid, $turmas, true);
            } else {
                $cursoid = (int) $registro->cursoid;
                if (!array_key_exists($cursoid, $turmasporcurso)) {
                    $turmasporcurso[$cursoid] = [];
                    foreach ($DB->get_fieldset_select(cursos::TABELA_VINCULO, 'turmaids', 'cursoid = ?', [$cursoid])
                            as $json) {
                        $turmasporcurso[$cursoid] = array_merge($turmasporcurso[$cursoid], comum::ids_array($json));
                    }
                }
                $alcanca = $cursoid > 0 && (bool) array_intersect($turmasporcurso[$cursoid], $turmas);
            }
            if (!$alcanca) {
                continue;
            }
            $legendas = [];
            $snapshot = json_decode((string) ($registro->legendas ?? ''), true);
            if (is_array($snapshot)) {
                foreach ($snapshot as $legenda) {
                    $titulo = trim((string) ($legenda['title'] ?? ''));
                    if ($titulo !== '') {
                        $legendas[] = $titulo;
                    }
                }
            }
            if (!$legendas && trim((string) $registro->legendatitle) !== '') {
                $legendas[] = trim((string) $registro->legendatitle);
            }
            $dia = (int) strtotime(date('Y-m-d', (int) $registro->data));
            $chave = (int) $registro->enqueteid;
            $entrada = $saida[$dia][$chave] ?? [
                'id' => $chave,
                'fonte' => 'rotina',
                'titulo' => (string) $registro->title,
                'observacao' => '',
                'fatos' => [],
                'metodologias' => [],
                'rotinas' => [],
            ];
            $entrada['rotinas'] = array_values(array_unique(array_merge($entrada['rotinas'], $legendas)));
            $descricao = trim((string) $registro->descricao);
            if ($descricao !== '') {
                $entrada['observacao'] = $entrada['observacao'] === ''
                    ? $descricao : $entrada['observacao'] . ' / ' . $descricao;
            }
            $saida[$dia][$chave] = $entrada;
        }
        return array_map('array_values', $saida);
    }

    /**
     * Função do catálogo ainda sem medida.
     *
     * @param array $funcao linha de `classificador::funcoes()`
     * @return array
     */
    private static function funcao_vazia(array $funcao): array {
        return [
            'id' => (int) $funcao['id'],
            'nome' => (string) $funcao['title'],
            'sigla' => (string) $funcao['sigla'],
            'ganhos' => 0.0,
            'maximo' => 0.0,
            'respostas' => 0,
            'ocasioes' => 0,
            'percentual' => null,
            'ultima' => null,
            'tendencia' => ['delta' => null, 'inclinacao' => null, 'pontos' => 0, 'valido' => false],
            'semmarcador' => self::bucket(),
            'commarcador' => self::bucket(),
            'marcadores' => [],
            'indicio' => 'sem-dados',
            'serie' => [],
            'residuos' => [],
            'residuo' => ['media' => null, 'n' => 0, 'erropadrao' => null],
        ];
    }

    /**
     * Acumulador de um recorte (com marcador, sem marcador, por marcador).
     *
     * @return array
     */
    private static function bucket(): array {
        return [
            'ganhos' => 0.0,
            'maximo' => 0.0,
            'respostas' => 0,
            'ocasioes' => 0,
            'percentual' => null,
        ];
    }

    /**
     * Soma os dados de uma função em um acumulador.
     *
     * @param array $bucket acumulador por referência
     * @param array $dados ['ganhos','maximo','itens']
     */
    private static function acumular(array &$bucket, array $dados): void {
        $bucket['ganhos'] += $dados['ganhos'];
        $bucket['maximo'] += $dados['maximo'];
        $bucket['respostas'] += (int) $dados['itens'];
        $bucket['ocasioes']++;
        $bucket['percentual'] = self::percentual($bucket['ganhos'], $bucket['maximo']);
    }

    /**
     * Comparações da função por marcador, com o lado "sem" já calculado.
     *
     * @param array $comparacoes chave => ['com','sem']
     * @param array $marcadores catálogo de marcadores (rótulo e tipo)
     * @return array
     */
    private static function comparacoes_da_funcao(array $comparacoes, array $marcadores): array {
        $saida = [];
        foreach ($comparacoes as $chave => $comparacao) {
            if ($comparacao['com']['respostas'] <= 0) {
                continue;
            }
            $com = $comparacao['com']['percentual'];
            $sem = $comparacao['sem']['percentual'];
            $delta = ($com !== null && $sem !== null) ? round($sem - $com, 1) : null;
            $ncom = (int) $comparacao['com']['respostas'];
            $nsem = (int) $comparacao['sem']['respostas'];
            $erropadrao = self::erro_padrao_diferenca($com, $sem, $ncom, $nsem);
            $banda = $erropadrao === null ? null : round(1.96 * $erropadrao, 1);
            $saida[] = [
                'chave' => (string) $chave,
                'rotulo' => (string) ($marcadores[$chave]['rotulo'] ?? $chave),
                'tipo' => (string) ($marcadores[$chave]['tipo'] ?? 'fato'),
                'com' => $com,
                'sem' => $sem,
                'ncom' => $ncom,
                'nsem' => $nsem,
                'delta' => $delta,
                'erropadrao' => $erropadrao,
                'banda' => $banda,
                // Fora da banda de 95%: a diferença não cabe no ruído da amostra.
                // É exigência do indício contextual — com 8 respostas por lado a
                // banda passa de 25 p.p., e sem ela um delta pequeno viraria
                // "achado" que é só flutuação amostral.
                'significativo' => $banda !== null && $delta !== null && abs($delta) >= $banda,
                // "Sem o marcador" só vale como comparação quando aquele lado
                // também tem amostra: comparar 40 respostas com 3 não é indício.
                'valido' => $comparacao['com']['respostas'] >= self::MIN_RESPOSTAS_LADO
                    && $comparacao['sem']['respostas'] >= self::MIN_RESPOSTAS_LADO,
            ];
        }
        usort($saida, static fn(array $a, array $b): int => ($b['delta'] ?? -999) <=> ($a['delta'] ?? -999));
        return $saida;
    }

    /**
     * Erro-padrão da diferença entre duas proporções, em pontos percentuais.
     *
     * É a conta que diz se o delta cabe no ruído da amostra: dois lados com 8
     * respostas têm erro de ~25 p.p., então uma diferença de 10 p.p. é
     * flutuação. A tela mostra o EP e a banda ao lado do delta justamente para
     * o leitor ver isso — o rótulo do indício continua saindo de `LIMIAR`.
     *
     * @param float|null $com percentual com o marcador (0–100)
     * @param float|null $sem percentual sem o marcador (0–100)
     * @param int $ncom respostas do lado "com"
     * @param int $nsem respostas do lado "sem"
     * @return float|null EP em pontos percentuais; null sem os dois lados
     */
    private static function erro_padrao_diferenca(?float $com, ?float $sem, int $ncom, int $nsem): ?float {
        if ($com === null || $sem === null || $ncom <= 0 || $nsem <= 0) {
            return null;
        }
        // Proporções em 0–1: a variância da diferença é a soma das variâncias
        // dos dois lados, tomados como amostras independentes.
        $pcom = $com / 100;
        $psem = $sem / 100;
        $variancia = ($pcom * (1 - $pcom) / $ncom) + ($psem * (1 - $psem) / $nsem);
        if ($variancia <= 1e-12) {
            return 0.0;
        }
        return round(sqrt($variancia) * 100, 2);
    }

    /**
     * Erro-padrão de uma proporção, em pontos percentuais.
     *
     * O indício **persistente** olha um lado só (o acerto da função no próprio
     * estudante), então o número que acompanha a leitura é o EP da proporção —
     * não o da diferença, que existe apenas quando há dois lados.
     *
     * @param float|null $percentual acerto da função (0–100)
     * @param int $respostas respostas que sustentam o percentual
     * @return float|null EP em pontos percentuais; null sem denominador
     */
    private static function erro_padrao_proporcao(?float $percentual, int $respostas): ?float {
        if ($percentual === null || $respostas <= 0) {
            return null;
        }
        $proporcao = $percentual / 100;
        $variancia = $proporcao * (1 - $proporcao) / $respostas;
        if ($variancia <= 1e-12) {
            return 0.0;
        }
        return round(sqrt($variancia) * 100, 2);
    }

    /**
     * Rótulo de indício de uma função.
     *
     * `situacional`: a queda aparece com um marcador específico e não sem ele,
     * com amostra dos dois lados e diferença **fora da banda de 95%** — delta
     * dentro do ruído não é indício, por maior que seja a diferença nominal.
     * `persistente`: a função vai pior que o
     * **conjunto** do estudante e nenhum marcador explica a diferença — o erro
     * não é da aula daquele dia.
     *
     * A referência do persistente é o percentual geral, e não as ocasiões "sem
     * nenhum marcador": toda aula tem metodologia registrada no diário, então
     * esse recorte fica vazio no uso real e a regra nunca dispararia (foi o que
     * as fixtures do `cli/fixtures_cognitivo.php` mostraram). Sem os mínimos, o
     * rótulo é `sem-dados`.
     *
     * @param array $funcao linha já acumulada
     * @param float|null $global percentual geral do estudante
     * @return string
     */
    private static function classificar(array $funcao, ?float $global): string {
        if ($funcao['respostas'] < self::MIN_RESPOSTAS_FUNCAO) {
            return 'sem-dados';
        }

        $situacional = false;
        foreach ($funcao['marcadores'] as $comparacao) {
            if (
                $comparacao['valido'] && $comparacao['delta'] !== null
                    && $comparacao['delta'] >= self::LIMIAR
                    && $comparacao['significativo']
            ) {
                $situacional = true;
                break;
            }
        }

        if (
            !$situacional
                && $funcao['respostas'] >= self::MIN_RESPOSTAS_LADO
                && $funcao['ocasioes'] >= self::MIN_OCASIOES
                && $funcao['percentual'] !== null
                && $global !== null
                && $funcao['percentual'] <= $global - self::LIMIAR
        ) {
            return 'persistente';
        }

        return $situacional ? 'situacional' : 'sem-indicio';
    }

    /**
     * Lista de indícios para a tela, do mais forte para o mais fraco.
     *
     * @param array $funcoes catálogo já classificado
     * @param float|null $global percentual geral do estudante
     * @return array
     */
    private static function indicios(array $funcoes, ?float $global): array {
        $saida = [];
        foreach ($funcoes as $funcao) {
            $residuais = [];
            foreach ($funcao['residuos'] ?? [] as $comparacao) {
                $residuais[$comparacao['chave']] = $comparacao;
            }
            if ($funcao['indicio'] === 'persistente') {
                $saida[] = [
                    'tipo' => 'persistente',
                    'funcaoid' => (int) $funcao['id'],
                    'nome' => $funcao['nome'],
                    'sigla' => $funcao['sigla'],
                    'marcador' => '',
                    'com' => null,
                    // O persistente é medido contra o conjunto do estudante, e
                    // não contra as ocasiões sem marcador (que podem não existir).
                    'sem' => $funcao['percentual'],
                    'ncom' => 0,
                    'nsem' => (int) $funcao['respostas'],
                    'delta' => null,
                    // Um lado só: o número é o EP da proporção da função.
                    'erropadrao' => self::erro_padrao_proporcao(
                        $funcao['percentual'],
                        (int) $funcao['respostas']
                    ),
                    'referencia' => $global,
                    // Resíduo da função sem condição favorável nem desfavorável: a
                    // face ajustada do indício persistente.
                    'residuofuncao' => $funcao['residuo'] ?? null,
                    'residual' => null,
                ];
            }
            foreach ($funcao['marcadores'] as $comparacao) {
                // A lista de indícios usa o mesmo critério do rótulo da função:
                // amostra dos dois lados, delta acima do LIMIAR e fora da banda
                // de 95%. Sem a banda, um delta pequeno entraria como indício
                // nos dois lugares com aparência de achado.
                if (
                    !$comparacao['valido'] || $comparacao['delta'] === null
                        || $comparacao['delta'] < self::LIMIAR
                        || !$comparacao['significativo']
                ) {
                    continue;
                }
                $saida[] = [
                    'tipo' => 'situacional',
                    'funcaoid' => (int) $funcao['id'],
                    'nome' => $funcao['nome'],
                    'sigla' => $funcao['sigla'],
                    'marcador' => $comparacao['rotulo'],
                    'com' => $comparacao['com'],
                    'sem' => $comparacao['sem'],
                    'ncom' => $comparacao['ncom'],
                    'nsem' => $comparacao['nsem'],
                    'delta' => $comparacao['delta'],
                    'erropadrao' => $comparacao['erropadrao'],
                    'referencia' => $global,
                    // Efeito da MESMA condição no resíduo (controle de item e θ).
                    'residual' => $residuais[$comparacao['chave']] ?? null,
                    'residuofuncao' => null,
                ];
            }
        }

        usort($saida, static function (array $a, array $b): int {
            if ($a['tipo'] !== $b['tipo']) {
                return $a['tipo'] === 'persistente' ? -1 : 1;
            }
            if ($a['tipo'] === 'persistente') {
                return ($a['sem'] ?? 999) <=> ($b['sem'] ?? 999);
            }
            return ($b['delta'] ?? -999) <=> ($a['delta'] ?? -999);
        });
        return array_slice($saida, 0, self::LIMITE_INDICIOS);
    }

    /**
     * Itens da tela, dos mais difíceis (b alto) para os mais fáceis.
     *
     * @param array $itens acumuladores por questão
     * @return array
     */
    private static function itens_para_tela(array $itens): array {
        $saida = [];
        foreach ($itens as $item) {
            $saida[] = [
                'questionid' => (int) $item['questionid'],
                'nome' => (string) $item['nome'],
                'b' => $item['b'] === null ? null : round((float) $item['b'], 3),
                'respostas' => (int) $item['respostas'],
                'ocasioes' => (int) $item['ocasioes'],
                'percentual' => self::percentual($item['ganhos'], $item['maximo']),
                'funcoes' => array_map(static fn(array $funcao): array => [
                    'id' => (int) $funcao['id'],
                    'nome' => (string) $funcao['nome'],
                    'sigla' => (string) $funcao['sigla'],
                ], $item['funcoes']),
            ];
        }
        usort($saida, static function (array $a, array $b): int {
            if ($a['b'] === null && $b['b'] === null) {
                return strcasecmp($a['nome'], $b['nome']);
            }
            if ($a['b'] === null) {
                return 1;
            }
            if ($b['b'] === null) {
                return -1;
            }
            return $b['b'] <=> $a['b'];
        });
        return $saida;
    }

    /**
     * Tendência do percentual por tentativa (indício, não projeção).
     *
     * A inclinação é por **tentativa**, não por dia: o número de tentativas é o
     * que o painel tem. Com menos de três pontos a inclinação não é exibida
     * como válida, mas o delta entre a primeira e a última continua saindo.
     *
     * Pública porque o perfil cognitivo lê a mesma tendência: a
     * conta da inclinação (mínimos quadrados) fica em um lugar só.
     *
     * @param array $serie pontos da função
     * @return array
     */
    public static function tendencia(array $serie): array {
        $pontos = [];
        foreach ($serie as $ponto) {
            if ($ponto['percentual'] === null) {
                continue;
            }
            $pontos[] = (float) $ponto['percentual'];
        }
        $total = count($pontos);
        if ($total < 2) {
            return ['delta' => null, 'inclinacao' => null, 'pontos' => $total, 'valido' => false];
        }

        $delta = round($pontos[$total - 1] - $pontos[0], 1);
        $sx = 0.0;
        $sy = 0.0;
        $sxx = 0.0;
        $sxy = 0.0;
        foreach ($pontos as $indice => $valor) {
            $sx += $indice;
            $sy += $valor;
            $sxx += $indice * $indice;
            $sxy += $indice * $valor;
        }
        $denominador = ($total * $sxx) - ($sx * $sx);
        $inclinacao = abs($denominador) < 1e-9
            ? null
            : round((($total * $sxy) - ($sx * $sy)) / $denominador, 2);

        return [
            'delta' => $delta,
            'inclinacao' => $inclinacao,
            'pontos' => $total,
            'valido' => $total >= 3,
        ];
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
     * Entram só ocasiões com diário registrado (`temcontexto`): sem marcador
     * registrado não é “sem a condição”.
     *
     * @param array $ocasioes lista de ['temcontexto','marcadores','funcoes']
     * @return array{porfuncao: array, marcadores: array, ocasioescomcontexto: int}
     */
    public static function residuos_por_marcador(array $ocasioes): array {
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
                    'tipo' => self::tipo_marcador((string) $chave),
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
                    'valido' => $com['n'] >= self::MIN_RESPOSTAS_LADO
                        && $sem['n'] >= self::MIN_RESPOSTAS_LADO,
                ];
            }
            usort(
                $porfuncao[(int) $fid],
                static fn(array $a, array $b): int => abs($b['delta'] ?? 0) <=> abs($a['delta'] ?? 0)
            );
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
    public static function resumo_residuo(?array $bucket): array {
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
     * Modelo Rasch com o contexto dentro: deslocamento por tentativa.
     *
     * `logito P = θ_t + Σ β_m·z_tm − b_i`: a tendência de acerto de cada item
     * continua sendo o Rasch (`b` fixo), e cada marcador contextual presente na
     * ocasião soma um deslocamento `β_m` em logits. θ_t deixa de ser a única
     * fonte da variação entre tentativas — é o que separa a **camada estável**
     * (θ, o mesmo aluno em qualquer aula) do **efeito momentâneo** (β do sono, da
     * metodologia...).
     *
     * Estimação por máxima verossimilhança alternada: com β fixo, θ_t sai da
     * própria `tri::estimar_theta()` deslocando o b de cada item; com θ fixo, β
     * recebe um passo de Newton por marcador. O nível geral fica com θ, então β
     * é centrado a cada ciclo — sem isso os dois dividem a mesma informação.
     *
     * **Identificação**: β só existe quando a composição de marcadores varia
     * entre as ocasiões; se todas têm exatamente os mesmos marcadores, β e θ são
     * colineares e o modelo é dito `identificavel = false` (a tela avisa em vez
     * de mostrar um número instável).
     *
     * @param array $ocasioes ['tentativa','temcontexto','marcadores','respostas','parametros']
     * @param int $maxciclos teto de ciclos alternados
     * @return array
     */
    /**
     * Modelo com o contexto dentro: Rasch + tendência do aluno + covariáveis.
     *
     * `logito P = τ + γ·t + Σ β_m·z_tm − b_i`: o `b` continua fixo (a mesma
     * calibração) e o contexto entra como **deslocamento** na probabilidade de
     * acerto. Sem a tendência e sem ligar as ocasiões, β não seria identificável:
     * com um θ livre por tentativa, o deslocamento do marcador seria absorvido
     * pelo próprio θ. A regressão logística com `−b` como offset liga as
     * tentativas pela mesma pessoa (τ), permite a evolução (γ) e deixa o efeito
     * momentâneo em β.
     *
     * - `τ` é o nível do aluno (a camada estável), `γ` a tendência por toda a
     *   série (posição normalizada em [−1, 1]) e `β` o efeito de cada marcador;
     * - `θ ajustado` da ocasião é `τ + γ·t` (o que o aluno rende naquela altura,
     *   **sem** o efeito da condição da aula) e `efeito` é `Σ β_m·z_tm` em
     *   logits — o que a condição daquela aula desloca;
     * - a estimação é Newton–Raphson (IRLS) sobre as respostas item a item, com
     *   ridge nos marcadores escolhido por validação cruzada agrupada por ocasião
     *   (5 dobras, log-loss), e não por um valor fixo — com poucas ocasiões a
     *   validação é recusada e o valor padrão (0,5) fica registrado como tal.
     *
     * **Identificação**: β só existe quando a composição de marcadores varia
     * entre as ocasiões; se todas têm exatamente os mesmos marcadores, o efeito
     * fica confundido com o nível e o modelo é dito `identificavel = false` (a
     * tela avisa em vez de mostrar um número instável).
     *
     * @param array $ocasioes ['tentativa','temcontexto','marcadores','respostas','parametros','time']
     * @param int $maxciclos teto de ciclos de Newton
     * @return array
     */
    public static function modelo_contextual(array $ocasioes, int $maxciclos = 25): array {
        $usaveis = [];
        $chaves = [];
        $padroes = [];
        foreach ($ocasioes as $indice => $ocasiao) {
            if (empty($ocasiao['temcontexto'])) {
                continue;
            }
            $calibrados = 0;
            foreach ($ocasiao['respostas'] as $qid => $x) {
                if (isset($ocasiao['parametros'][$qid]['b']) && $ocasiao['parametros'][$qid]['b'] !== null) {
                    $calibrados++;
                }
            }
            if ($calibrados < self::MIN_ITENS_THETA) {
                continue;
            }
            foreach ($ocasiao['marcadores'] as $chave => $rotulo) {
                $chaves[(string) $chave] = (string) $rotulo;
            }
            $padroes[implode('|', array_keys($ocasiao['marcadores']))] = true;
            $usaveis[] = $indice;
        }

        $identificavel = count($chaves) > 0 && count($padroes) > 1;

        // Posição da ocasião na linha do tempo, em [-1, 1].
        $tempos = [];
        foreach ($usaveis as $indice) {
            $tempos[$indice] = (int) ($ocasioes[$indice]['time'] ?? 0);
        }
        asort($tempos);
        $ordem = array_keys($tempos);
        $passo = max(1, count($ordem) - 1);
        $posicao = [];
        foreach ($ordem as $lugar => $indice) {
            $posicao[$indice] = count($ordem) > 1 ? -1 + (2 * $lugar / $passo) : 0.0;
        }

        $nomes = array_keys($chaves);
        // Ordem dos parâmetros: 0 = nível (τ), 1 = tendência (γ), 2+ = β.
        $k = 2 + count($nomes);
        $beta = array_fill(0, $k, 0.0);

        $linhas = [];
        // Linhas agrupadas por ocasião: é a unidade da validação cruzada (nunca
        // separar respostas da mesma tentativa entre treino e teste).
        $linhasporocasiao = [];
        foreach ($usaveis as $indice) {
            $ocasiao = $ocasioes[$indice];
            foreach ($ocasiao['respostas'] as $qid => $x) {
                $b = $ocasiao['parametros'][$qid]['b'] ?? null;
                if ($b === null) {
                    continue;
                }
                $features = [1.0, (float) $posicao[$indice]];
                foreach ($nomes as $chave) {
                    $features[] = isset($ocasiao['marcadores'][$chave]) ? 1.0 : 0.0;
                }
                $linha = [
                    'y' => (float) $x,
                    'features' => $features,
                    // O b entra como offset: P = expit(τ + γt + Σβz − b).
                    'offset' => -(float) $b,
                ];
                $linhas[] = $linha;
                $linhasporocasiao[$indice][] = $linha;
            }
        }

        // Ridge escolhido por validação cruzada **sobre as ocasiões**: o valor que
        // generaliza melhor para uma ocasião não vista, em vez de um número fixo.
        // O grupo é a ocasião (as respostas de uma tentativa ficam juntas), em 5
        // dobras; o critério é a log-loss das respostas seguradas.
        $validacao = ($identificavel && $linhas)
            ? self::escolher_ridge($linhasporocasiao, $k, $maxciclos)
            : ['ridge' => 0.5, 'dobras' => 0, 'candidatos' => [], 'perdas' => [],
                'perda' => null, 'noborda' => false, 'motivo' => 'sem-ocasioes'];

        $ridge = [];
        for ($i = 0; $i < $k; $i++) {
            // Nível e tendência são livres; o ridge só pune os marcadores.
            $ridge[$i] = $i < 2 ? 0.0 : (float) $validacao['ridge'];
        }

        $ciclos = 0;
        $convergiu = false;
        if ($identificavel && $linhas) {
            for ($ciclo = 1; $ciclo <= $maxciclos; $ciclo++) {
                $ciclos = $ciclo;
                $gradiente = array_fill(0, $k, 0.0);
                $informacao = array_fill(0, $k, array_fill(0, $k, 0.0));
                foreach ($linhas as $linha) {
                    $eta = $linha['offset'];
                    foreach ($linha['features'] as $i => $f) {
                        $eta += $beta[$i] * $f;
                    }
                    $probabilidade = 1 / (1 + exp(-$eta));
                    $peso = $probabilidade * (1 - $probabilidade);
                    $residuo = $linha['y'] - $probabilidade;
                    foreach ($linha['features'] as $i => $fi) {
                        if ($fi == 0.0) {
                            continue;
                        }
                        $gradiente[$i] += $residuo * $fi;
                        foreach ($linha['features'] as $j => $fj) {
                            if ($fj == 0.0) {
                                continue;
                            }
                            $informacao[$i][$j] += $peso * $fi * $fj;
                        }
                    }
                }
                // Ridge só nos marcadores: o nível e a tendência são livres. A
                // derivada da pena (λβ) precisa entrar no gradiente — sem ela o laço
                // converge para o MLE comum e a pena só desacelera as iterações.
                for ($i = 2; $i < $k; $i++) {
                    $pena = $ridge[$i] ?? 0.0;
                    $gradiente[$i] -= $pena * $beta[$i];
                    $informacao[$i][$i] += $pena;
                }
                $delta = self::resolver_sistema($informacao, $gradiente);
                if ($delta === null) {
                    break;
                }
                $maior = 0.0;
                foreach ($delta as $i => $valor) {
                    $beta[$i] += $valor;
                    $maior = max($maior, abs($valor));
                }
                if ($maior < 1e-4) {
                    $convergiu = true;
                    break;
                }
            }
        }

        // Erro-padrão dos β: diagonal da inversa da informação final (com a pena),
        // resolvendo um sistema por parâmetro. É o que separa efeito de ruído
        // amostral na leitura do marcador.
        $erros = [];
        if (isset($informacao) && is_array($informacao)) {
            for ($i = 2; $i < $k; $i++) {
                $unitario = array_fill(0, $k, 0.0);
                $unitario[$i] = 1.0;
                $coluna = self::resolver_sistema($informacao, $unitario);
                $erros[$i] = ($coluna === null) ? null : sqrt(max(0.0, (float) $coluna[$i]));
            }
        }

        $marcadores = [];
        foreach ($nomes as $posicaomarcador => $chave) {
            $valor = $beta[2 + $posicaomarcador];
            $erro = $erros[2 + $posicaomarcador] ?? null;
            $ocasioesmarcador = 0;
            foreach ($usaveis as $indice) {
                if (isset($ocasioes[$indice]['marcadores'][$chave])) {
                    $ocasioesmarcador++;
                }
            }
            // Efeito em p.p. para um item na altura da própria habilidade do
            // aluno (b = τ): a leitura honesta de um efeito em logits.
            $probabilidade = 1 / (1 + exp(-$valor));
            $marcadores[] = [
                'chave' => (string) $chave,
                'rotulo' => (string) $chaves[$chave],
                'tipo' => self::tipo_marcador((string) $chave),
                'beta' => round($valor, 3),
                'efeitopp' => round(100 * ($probabilidade - 0.5), 1),
                'erropadrao' => $erro === null ? null : round($erro, 3),
                'banda' => $erro === null ? null : round(1.96 * $erro, 3),
                'significativo' => $erro !== null && abs($valor) >= 1.96 * $erro,
                'ridge' => round($ridge[2 + $posicaomarcador] ?? 0.0, 2),
                'ocasioes' => $ocasioesmarcador,
            ];
        }
        usort($marcadores, static fn(array $a, array $b): int => abs($b['beta']) <=> abs($a['beta']));

        $saida = [];
        foreach ($usaveis as $indice) {
            $efeito = 0.0;
            foreach ($nomes as $posicaomarcador => $chave) {
                if (isset($ocasioes[$indice]['marcadores'][$chave])) {
                    $efeito += $beta[2 + $posicaomarcador];
                }
            }
            $estavel = $beta[0] + $beta[1] * $posicao[$indice];
            $saida[(int) $ocasioes[$indice]['tentativa']] = [
                'thetaajustado' => round($estavel, 3),
                'efeito' => round($efeito, 3),
            ];
        }

        return [
            'nome' => 'rasch-contexto',
            'estimacao' => 'logistica-offset',
            'identificavel' => $identificavel,
            'ciclos' => $ciclos,
            'convergiu' => $convergiu,
            'ocasioes' => count($usaveis),
            'ocasioescomtheta' => count($usaveis),
            'respostas' => count($linhas),
            'validacao' => $validacao,
            'nivel' => round($beta[0], 3),
            'tendencia' => round($beta[1], 3),
            'referencia' => round($beta[0], 3),
            'marcadores' => $marcadores,
            'thetas' => $saida,
        ];
    }

    /** Mínimo de ocasiões com resíduo para estimar traço e estado. */
    public const ESTADO_TRACO_MIN_OCASIOES = 5;
    /** Mínimo de ocasiões para incluir o termo de crescimento. */
    public const ESTADO_TRACO_MIN_CRESCIMENTO = 8;

    /**
     * Modelo de estado-traço da série de uma função do painel.
     *
     * Só entram ocasiões com diário (`comcontexto`) e com resíduo + EP: sem diário
     * a ocasião não diz nada sobre a condição da aula.
     *
     * @param array $serie pontos da função
     * @param array $catalogo marcadores do painel (chave => rótulo)
     * @return array
     */
    private static function traco_da_serie(array $serie, array $catalogo): array {
        $pontos = [];
        foreach ($serie as $ponto) {
            if (empty($ponto['comcontexto']) || $ponto['residuo'] === null || $ponto['residuoep'] === null) {
                continue;
            }
            $marcadores = [];
            foreach ($ponto['marcadoreschaves'] ?? [] as $chave) {
                $marcadores[(string) $chave] = (string) ($catalogo[$chave]['rotulo'] ?? $chave);
            }
            $pontos[] = [
                'tentativa' => (int) $ponto['tentativa'],
                'time' => (int) $ponto['time'],
                'y' => (float) $ponto['residuo'],
                'ep' => (float) $ponto['residuoep'],
                'marcadores' => $marcadores,
            ];
        }
        return self::modelo_estado_traco($pontos);
    }

    /**
     * Modelo formal de estado-traço/crescimento de **uma** função cognitiva.
     *
     * `Y = τ + γ·t + Σβ_m·z_tm + ε`, com Y = resíduo Rasch da função na ocasião
     * (em p.p.), `t` a posição da ocasião em [−1, 1] e `z` a presença de cada
     * marcador contextual. τ é a camada **estável** (o desenvolvimento que não é
     * contaminado por um dia ruim), γ a evolução por ocasião e β o deslocamento
     * **momentâneo** de cada condição da aula.
     *
     * Cada ocasião entra com peso `1/EP²` (o EP do próprio resíduo), então
     * ocasião com poucos itens — resíduo instável — puxa menos o traço. O ridge
     * dos marcadores é escolhido por validação cruzada **agrupada por ocasião**
     * (5 dobras, erro quadrático ponderado), na escala do próprio ajuste: o fator
     * multiplica o traço médio da diagonal, então o mesmo número significa a
     * mesma coisa em funções com EP diferente.
     *
     * Mínimos: 5 ocasiões com resíduo e EP para estimar; 8 para o termo de
     * crescimento. Abaixo disso o modelo responde `valido = false` — a tela mostra
     * a pendência de amostra em vez de um número instável. Nada aqui vira
     * diagnóstico: tudo sai com EP e banda de 95%.
     *
     * @param array $pontos ['tentativa','time','y','ep','marcadores' => chave => rótulo]
     * @return array
     */
    public static function modelo_estado_traco(array $pontos): array {
        $usaveis = [];
        foreach ($pontos as $ponto) {
            if ($ponto['y'] === null || $ponto['ep'] === null || (float) $ponto['ep'] <= 0) {
                continue;
            }
            $usaveis[] = $ponto;
        }
        usort($usaveis, static function (array $a, array $b): int {
            return ((int) $a['time']) <=> ((int) $b['time'])
                ?: ((int) $a['tentativa'] <=> (int) $b['tentativa']);
        });

        $crescimento = count($usaveis) >= self::ESTADO_TRACO_MIN_CRESCIMENTO;
        $saida = [
            'modelo' => 'estado-traco-linear',
            'estimacao' => 'mínimos quadrados ponderados (1/EP²)',
            'minocasioes' => self::ESTADO_TRACO_MIN_OCASIOES,
            'mincrescimento' => self::ESTADO_TRACO_MIN_CRESCIMENTO,
            'ocasioes' => count($usaveis),
            'crescimento' => $crescimento,
            'valido' => false,
            'motivo' => '',
            'ridge' => null,
            'ridgefator' => null,
            'dobras' => 0,
            'perdas' => [],
            'perda' => null,
            'noborda' => false,
            'tau' => null,
            'tau_ep' => null,
            'tau_banda' => null,
            'tendencia' => null,
            'tendencia_ep' => null,
            'tendencia_banda' => null,
            'r2' => null,
            'marcadores' => [],
            'ajustado' => [],
        ];
        if (count($usaveis) < self::ESTADO_TRACO_MIN_OCASIOES) {
            $saida['motivo'] = 'amostra-curta';
            return $saida;
        }

        // Posição na linha do tempo, em [-1, 1].
        $final = count($usaveis) - 1;
        $posicoes = [];
        foreach ($usaveis as $ordem => $ponto) {
            $posicoes[$ordem] = $final > 0 ? -1 + (2 * $ordem / $final) : 0.0;
        }

        // Marcadores só existem quando a composição varia entre as ocasiões: com
        // o mesmo conjunto em todas, o efeito fica confundido com o nível.
        $chaves = [];
        $padroes = [];
        foreach ($usaveis as $ponto) {
            foreach ($ponto['marcadores'] as $chave => $rotulo) {
                $chaves[(string) $chave] = (string) $rotulo;
            }
            $padroes[implode('|', array_keys($ponto['marcadores']))] = true;
        }
        $nomes = ($chaves && count($padroes) > 1) ? array_keys($chaves) : [];

        $linhas = [];
        foreach ($usaveis as $ordem => $ponto) {
            $x = [1.0];
            if ($crescimento) {
                $x[] = $posicoes[$ordem];
            }
            foreach ($nomes as $chave) {
                $x[] = isset($ponto['marcadores'][$chave]) ? 1.0 : 0.0;
            }
            $linhas[] = [
                'x' => $x,
                'y' => (float) $ponto['y'],
                'w' => 1 / max(1.0, (float) $ponto['ep']) ** 2,
                'tentativa' => (int) $ponto['tentativa'],
                'time' => (int) $ponto['time'],
            ];
        }
        $k = count($linhas[0]['x']);
        $inicio = $crescimento ? 2 : 1;

        $fatores = [0.01, 0.03, 0.1, 0.3, 1.0, 3.0];
        $fator = null;
        $pena = 0.0;
        if ($nomes) {
            $base = self::traco_diagonal($linhas, $k, $inicio);
            if (count($usaveis) >= 10) {
                $saida['dobras'] = min(5, count($usaveis));
                $melhorperda = null;
                foreach ($fatores as $candidato) {
                    $penacandidata = $candidato * $base;
                    $soma = 0.0;
                    $avaliadas = 0;
                    for ($dobra = 0; $dobra < $saida['dobras']; $dobra++) {
                        $treino = [];
                        $teste = [];
                        foreach ($linhas as $indice => $linha) {
                            if ($indice % $saida['dobras'] === $dobra) {
                                $teste[] = $linha;
                            } else {
                                $treino[] = $linha;
                            }
                        }
                        if (!$treino || !$teste) {
                            continue;
                        }
                        $ajuste = self::ajustar_ponderado($treino, $k, $penacandidata, $inicio);
                        if ($ajuste['beta'] === null) {
                            continue;
                        }
                        $soma += self::sse_ponderado($teste, $ajuste['beta']);
                        $avaliadas++;
                    }
                    if (!$avaliadas) {
                        continue;
                    }
                    $media = $soma / $avaliadas;
                    $saida['perdas'][(string) $candidato] = round($media, 3);
                    if ($melhorperda === null || $media < $melhorperda) {
                        $melhorperda = $media;
                        $fator = $candidato;
                    }
                }
                $saida['perda'] = $melhorperda === null ? null : round($melhorperda, 3);
                // Só o teto da grade preocupa: encostar no piso (0,01×) significa
                // que os dados dispensam pena, e não que o efeito está instável.
                $saida['noborda'] = $fator !== null
                    && $fator === $fatores[count($fatores) - 1];
                $pena = ($fator ?? 0.1) * $base;
                if ($fator === null) {
                    $fator = 0.1;
                }
            } else {
                // Menos de 10 ocasiões: a dobra seria ruído; fica o padrão 0,1.
                $fator = 0.1;
                $pena = $base * 0.1;
            }
        }

        $ajuste = self::ajustar_ponderado($linhas, $k, $pena, $inicio);
        $beta = $ajuste['beta'];
        if ($beta === null) {
            $saida['motivo'] = 'ajuste-singular';
            return $saida;
        }

        $sse = self::sse_ponderado($linhas, $beta);
        $sigma2 = max(1e-6, $sse / max(1, count($linhas) - $k));
        $ep = [];
        for ($i = 0; $i < $k; $i++) {
            $unitario = array_fill(0, $k, 0.0);
            $unitario[$i] = 1.0;
            $coluna = self::resolver_sistema($ajuste['a'], $unitario);
            $ep[$i] = $coluna === null
                ? null : sqrt(max(0.0, $sigma2 * (float) $coluna[$i]));
        }

        // R² ponderado: quanto do resíduo da função o modelo explica (traço +
        // crescimento + estado). Não é nota de qualidade do aluno.
        $pesos = 0.0;
        $mediay = 0.0;
        foreach ($linhas as $linha) {
            $pesos += $linha['w'];
            $mediay += $linha['w'] * $linha['y'];
        }
        $mediay = $pesos > 0 ? $mediay / $pesos : 0.0;
        $sst = 0.0;
        foreach ($linhas as $linha) {
            $sst += $linha['w'] * ($linha['y'] - $mediay) ** 2;
        }

        $marcadores = [];
        foreach ($nomes as $posicao => $chave) {
            $efeito = $beta[$inicio + $posicao];
            $erro = $ep[$inicio + $posicao] ?? null;
            $ocasioesmarcador = 0;
            foreach ($usaveis as $ponto) {
                if (isset($ponto['marcadores'][$chave])) {
                    $ocasioesmarcador++;
                }
            }
            $marcadores[] = [
                'chave' => (string) $chave,
                'rotulo' => (string) $chaves[$chave],
                'efeito' => round($efeito, 1),
                'ep' => $erro === null ? null : round($erro, 1),
                'banda' => $erro === null ? null : round(1.96 * $erro, 1),
                'significativo' => $erro !== null && abs($efeito) >= 1.96 * $erro,
                'ocasioes' => $ocasioesmarcador,
            ];
        }
        usort($marcadores, static fn(array $a, array $b): int => abs($b['efeito']) <=> abs($a['efeito']));

        $ajustado = [];
        foreach ($linhas as $linha) {
            $estavel = $beta[0] + ($crescimento ? $beta[1] * $linha['x'][1] : 0.0);
            $estado = 0.0;
            for ($i = $inicio; $i < $k; $i++) {
                $estado += $beta[$i] * $linha['x'][$i];
            }
            $ajustado[$linha['tentativa']] = [
                'time' => $linha['time'],
                'traco' => round($estavel, 1),
                'estado' => round($estado, 1),
                'observado' => round($linha['y'], 1),
            ];
        }

        $saida['valido'] = true;
        $saida['ridge'] = round($pena, 4);
        $saida['ridgefator'] = $fator;
        $saida['tau'] = round($beta[0], 1);
        $saida['tau_ep'] = $ep[0] === null ? null : round($ep[0], 1);
        $saida['tau_banda'] = $ep[0] === null ? null : round(1.96 * $ep[0], 1);
        if ($crescimento && $ep[1] !== null) {
            $saida['tendencia'] = round($beta[1], 1);
            $saida['tendencia_ep'] = round($ep[1], 1);
            $saida['tendencia_banda'] = round(1.96 * $ep[1], 1);
        }
        $saida['r2'] = $sst > 0 ? round(1 - $sse / $sst, 2) : null;
        $saida['marcadores'] = $marcadores;
        $saida['ajustado'] = $ajustado;
        return $saida;
    }

    /**
     * Traço médio da diagonal do bloco dos marcadores (escala do ridge).
     *
     * @param array $linhas linhas do ajuste
     * @param int $k número de parâmetros
     * @param int $inicio primeiro parâmetro penalizado
     * @return float
     */
    private static function traco_diagonal(array $linhas, int $k, int $inicio): float {
        $soma = 0.0;
        $total = 0;
        foreach ($linhas as $linha) {
            foreach ($linha['x'] as $i => $xi) {
                if ($i < $inicio) {
                    continue;
                }
                $soma += $linha['w'] * $xi * $xi;
                $total++;
            }
        }
        return $total > 0 ? max(1e-8, $soma / $total) : 1.0;
    }

    /**
     * Mínimos quadrados ponderados com pena nos marcadores.
     *
     * @param array $linhas linhas do ajuste
     * @param int $k número de parâmetros
     * @param float $pena valor da pena
     * @param int $inicio primeiro parâmetro penalizado
     * @return array{beta: float[]|null, a: array}
     */
    private static function ajustar_ponderado(array $linhas, int $k, float $pena, int $inicio): array {
        $a = array_fill(0, $k, array_fill(0, $k, 0.0));
        $g = array_fill(0, $k, 0.0);
        foreach ($linhas as $linha) {
            $peso = (float) $linha['w'];
            foreach ($linha['x'] as $i => $xi) {
                if ($xi == 0.0) {
                    continue;
                }
                $g[$i] += $peso * $xi * $linha['y'];
                foreach ($linha['x'] as $j => $xj) {
                    if ($xj == 0.0) {
                        continue;
                    }
                    $a[$i][$j] += $peso * $xi * $xj;
                }
            }
        }
        for ($i = $inicio; $i < $k; $i++) {
            $a[$i][$i] += $pena;
        }
        return ['beta' => self::resolver_sistema($a, $g), 'a' => $a];
    }

    /**
     * Erro quadrático ponderado das ocasiões de teste.
     *
     * @param array $linhas ocasiões seguradas
     * @param array $beta parâmetros ajustados no treino
     * @return float
     */
    private static function sse_ponderado(array $linhas, array $beta): float {
        $soma = 0.0;
        foreach ($linhas as $linha) {
            $esperado = 0.0;
            foreach ($linha['x'] as $i => $xi) {
                $esperado += $beta[$i] * $xi;
            }
            $soma += $linha['w'] * ($linha['y'] - $esperado) ** 2;
        }
        return $soma;
    }

    /**
     * Escolhe o ridge por validação cruzada agrupada por ocasião.
     *
     * Cinco dobras (ou uma por ocasião, quando há menos), treino com as
     * restantes e log-loss nas respostas seguras. O candidato vencedor é o que
     * generaliza melhor — é a diferença entre "pena escolhida na mão" e pena
     * medida nos próprios dados.
     *
     * @param array $linhasporocasiao índice da ocasião => linhas de resposta
     * @param int $k número de parâmetros do modelo
     * @param int $maxciclos teto de ciclos de Newton em cada dobra
     * @return array{ridge: float, dobras: int, candidatos: float[], perdas: array,
     *               perda: float|null, noborda: bool, motivo: string}
     */
    private static function escolher_ridge(array $linhasporocasiao, int $k, int $maxciclos): array {
        // A grade vai até 8: sem o topo, o vencedor encostava no limite (2) e a
        // escolha virava "o maior que testamos", não "o melhor".
        $candidatos = [0.05, 0.1, 0.25, 0.5, 1.0, 2.0, 4.0, 8.0];
        $ocasioes = array_keys($linhasporocasiao);
        $total = count($ocasioes);
        // Poucas ocasiões: a dobra vira ruído e a escolha seria aleatória.
        if ($total < 10) {
            return ['ridge' => 0.5, 'dobras' => 0, 'candidatos' => $candidatos,
                'perdas' => [], 'perda' => null, 'noborda' => false,
                'motivo' => 'amostra-curta'];
        }
        $dobras = min(5, $total);
        $melhor = null;
        $melhorperda = null;
        $perdas = [];
        foreach ($candidatos as $candidato) {
            $ridge = [];
            for ($i = 0; $i < $k; $i++) {
                $ridge[$i] = $i < 2 ? 0.0 : $candidato;
            }
            $perda = 0.0;
            $avaliadas = 0;
            for ($dobra = 0; $dobra < $dobras; $dobra++) {
                $treino = [];
                $teste = [];
                foreach ($ocasioes as $posicao => $indice) {
                    if ($posicao % $dobras === $dobra) {
                        $teste = array_merge($teste, $linhasporocasiao[$indice]);
                    } else {
                        $treino = array_merge($treino, $linhasporocasiao[$indice]);
                    }
                }
                if (!$treino || !$teste) {
                    continue;
                }
                $ajuste = self::ajustar_modelo($treino, $k, $ridge, $maxciclos);
                $perda += self::perda_logistica($teste, $ajuste['beta']);
                $avaliadas++;
            }
            if (!$avaliadas) {
                continue;
            }
            $mediado = $perda / $avaliadas;
            $perdas[(string) $candidato] = round($mediado, 4);
            if ($melhorperda === null || $mediado < $melhorperda) {
                $melhorperda = $mediado;
                $melhor = $candidato;
            }
        }
        return [
            'ridge' => $melhor ?? 0.5,
            'dobras' => $dobras,
            'candidatos' => $candidatos,
            // Vencedor na ponta da grade: a tela avisa que ele só indica a direção.
            'noborda' => $melhor !== null
                && ($melhor === $candidatos[0] || $melhor === $candidatos[count($candidatos) - 1]),
            'perdas' => $perdas,
            'perda' => $melhorperda === null ? null : round($melhorperda, 4),
            'motivo' => '',
        ];
    }

    /**
     * Ajusta o modelo para um conjunto de linhas e um ridge fixo.
     *
     * Usado pelas dobras da validação cruzada: o ajuste final é o mesmo laço, com
     * todas as ocasiões e o ridge vencedor.
     *
     * @param array $linhas linhas de resposta
     * @param int $k número de parâmetros
     * @param array $ridge pena por parâmetro (0 nos livres)
     * @param int $maxciclos teto de ciclos
     * @return array{beta: float[], ciclos: int, convergiu: bool, informacao: array|null}
     */
    private static function ajustar_modelo(array $linhas, int $k, array $ridge, int $maxciclos): array {
        $beta = array_fill(0, $k, 0.0);
        $informacao = null;
        $ciclos = 0;
        $convergiu = false;
        for ($ciclo = 1; $ciclo <= $maxciclos; $ciclo++) {
            $ciclos = $ciclo;
            [$gradiente, $informacao] = self::gradiente_e_informacao($linhas, $beta, $ridge, $k);
            $delta = self::resolver_sistema($informacao, $gradiente);
            if ($delta === null) {
                break;
            }
            $maior = 0.0;
            foreach ($delta as $i => $valor) {
                $beta[$i] += $valor;
                $maior = max($maior, abs($valor));
            }
            if ($maior < 1e-4) {
                $convergiu = true;
                break;
            }
        }
        return ['beta' => $beta, 'ciclos' => $ciclos, 'convergiu' => $convergiu,
            'informacao' => $informacao];
    }

    /**
     * Gradiente e informação (com a pena) do modelo logistico no ponto `beta`.
     *
     * @param array $linhas linhas de resposta
     * @param array $beta parâmetros atuais
     * @param array $ridge pena por parâmetro
     * @param int $k número de parâmetros
     * @return array{0: float[], 1: array}
     */
    private static function gradiente_e_informacao(array $linhas, array $beta, array $ridge, int $k): array {
        $gradiente = array_fill(0, $k, 0.0);
        $informacao = array_fill(0, $k, array_fill(0, $k, 0.0));
        foreach ($linhas as $linha) {
            $eta = $linha['offset'];
            foreach ($linha['features'] as $i => $f) {
                $eta += $beta[$i] * $f;
            }
            $probabilidade = 1 / (1 + exp(-$eta));
            $peso = $probabilidade * (1 - $probabilidade);
            $residuo = $linha['y'] - $probabilidade;
            foreach ($linha['features'] as $i => $fi) {
                if ($fi == 0.0) {
                    continue;
                }
                $gradiente[$i] += $residuo * $fi;
                foreach ($linha['features'] as $j => $fj) {
                    if ($fj == 0.0) {
                        continue;
                    }
                    $informacao[$i][$j] += $peso * $fi * $fj;
                }
            }
        }
        foreach ($ridge as $i => $pena) {
            // Mesmo motivo do ajuste principal: a pena tem de puxar o gradiente.
            $gradiente[$i] -= $pena * $beta[$i];
            $informacao[$i][$i] += $pena;
        }
        return [$gradiente, $informacao];
    }

    /**
     * Log-loss das respostas seguradas (quanto menor, melhor a generalização).
     *
     * @param array $linhas respostas do fold de teste
     * @param array $beta parâmetros ajustados no treino
     * @return float
     */
    private static function perda_logistica(array $linhas, array $beta): float {
        $perda = 0.0;
        foreach ($linhas as $linha) {
            $eta = $linha['offset'];
            foreach ($linha['features'] as $i => $f) {
                $eta += $beta[$i] * $f;
            }
            $probabilidade = 1 / (1 + exp(-$eta));
            $probabilidade = min(1 - 1e-9, max(1e-9, $probabilidade));
            $perda -= $linha['y'] * log($probabilidade)
                + (1 - $linha['y']) * log(1 - $probabilidade);
        }
        return $perda;
    }

    /**
     * Resolve `A·x = b` por eliminação de Gauss com pivô parcial.
     *
     * @param array $a matriz quadrada
     * @param array $b vetor
     * @return array|null null quando a matriz é singular
     */
    private static function resolver_sistema(array $a, array $b): ?array {
        $n = count($b);
        for ($coluna = 0; $coluna < $n; $coluna++) {
            $pivo = $coluna;
            for ($linha = $coluna + 1; $linha < $n; $linha++) {
                if (abs($a[$linha][$coluna]) > abs($a[$pivo][$coluna])) {
                    $pivo = $linha;
                }
            }
            if (abs($a[$pivo][$coluna]) < 1e-10) {
                return null;
            }
            if ($pivo !== $coluna) {
                [$a[$pivo], $a[$coluna]] = [$a[$coluna], $a[$pivo]];
                [$b[$pivo], $b[$coluna]] = [$b[$coluna], $b[$pivo]];
            }
            for ($linha = $coluna + 1; $linha < $n; $linha++) {
                $fator = $a[$linha][$coluna] / $a[$coluna][$coluna];
                for ($c = $coluna; $c < $n; $c++) {
                    $a[$linha][$c] -= $fator * $a[$coluna][$c];
                }
                $b[$linha] -= $fator * $b[$coluna];
            }
        }
        $x = array_fill(0, $n, 0.0);
        for ($linha = $n - 1; $linha >= 0; $linha--) {
            $soma = $b[$linha];
            for ($c = $linha + 1; $c < $n; $c++) {
                $soma -= $a[$linha][$c] * $x[$c];
            }
            $x[$linha] = $soma / $a[$linha][$linha];
        }
        return $x;
    }

    /**
     * Percentual ponderado pela nota máxima, com uma casa, ou `null` sem denominador.
     *
     * @param float $ganhos
     * @param float $maximo
     * @return float|null
     */
    private static function percentual(float $ganhos, float $maximo): ?float {
        if ($maximo <= 0) {
            return null;
        }
        return round(($ganhos / $maximo) * 100, 1);
    }
}
