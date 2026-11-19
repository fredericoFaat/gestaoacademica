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
 * Perfil cognitivo: leitura por função cognitiva em **estado × traço**.
 *
 * A pergunta do relatório é uma só, por função: o discente tem dificuldade
 * **prolongada** (estável, no traço), **momentânea** (episódica, no estado) ou
 * nenhuma dificuldade detectável? A resposta segue a decomposição da teoria de
 * estado-traço latente (LST) sobre a régua da TRI:
 *
 * 1. **Régua (Rasch)**: cada item tem o `b` calibrado pela TRI (`tri::parametros`,
 *    o do questionário com o conjunto global como reserva) e cada resposta é
 *    dicotomizada no corte da TRI (`tri::CORTE`).
 * 2. **Referência da função**: a habilidade geral do discente **sem** os itens da
 *    própria função (θ₋f, máxima verossimilhança penalizada sobre todas as
 *    tentativas do recorte). O esperado de cada item é `P(θ₋f, b)`: o resíduo
 *    diz quanto a função fica abaixo (ou acima) do que a habilidade geral do
 *    próprio discente previa — comparação intraindividual, não com a turma. Tirar
 *    os itens da função da referência evita que a própria dificuldade abaixe a
 *    régua e se esconda.
 * 3. **Série da função**: um ponto por ocasião (tentativa), com o resíduo médio em
 *    p.p. e o erro-padrão binomial do Rasch (mais a incerteza de θ₋f).
 * 4. **Traço** (`cognitivo::modelo_estado_traco`, sem marcadores, em todas as
 *    ocasiões): nível τ ± banda de 95%, tendência γ e o **nível atual** (fim da
 *    série). É a camada prolongada.
 * 5. **Estado**: o desvio de cada ocasião em relação ao traço, em unidades do EP.
 *    O teste de heterogeneidade (Q de Cochran, χ² com n − k graus de liberdade)
 *    diz se as ocasiões variam além do ruído de medida; uma ocasião com desvio
 *    abaixo de −1,96 EP e de −`LIMIAR` p.p. é um **episódio**.
 * 6. **Condições da aula** (`cognitivo::modelo_estado_traco` com marcadores, só nas
 *    ocasiões com diário): β por fato observado e metodologia didática, com ridge
 *    por validação cruzada e EP. Ocasião sem diário fica fora — ausência de
 *    registro não é ausência da condição.
 *
 * **Regra da leitura** (os critérios voltam na saída, um a um):
 *
 * - **prolongada**: τ ≤ −`LIMIAR`, banda de τ inteira abaixo de zero, a função
 *   abaixo do esperado em pelo menos `PERSISTENCIA` das ocasiões e o nível atual
 *   ainda abaixo de zero (com banda) — senão, “em recuperação”;
 * - **momentânea**: não é prolongada, mas há episódio ou um marcador com efeito
 *   ≤ −`LIMIAR` fora da banda de 95%, com ocasiões dos dois lados;
 * - **sem dificuldade**: nenhum dos casos acima e a banda de τ inteira acima de
 *   −`LIMIAR` — a dificuldade relevante fica **descartada** (margem de
 *   equivalência), não só “não encontrada”;
 * - **inconclusiva**: nenhum dos casos acima, mas a banda de τ ainda alcança
 *   −`LIMIAR`: a amostra não basta para afirmar nem descartar;
 * - **dados insuficientes**: menos de `MIN_OCASIOES` ocasiões ou `MIN_RESPOSTAS`
 *   respostas com `b` calibrado na função, ou itens sem calibração.
 *
 * O contexto de cada ocasião é o diário de instrução **mais próximo** dentro da
 * janela (`cognitivo::JANELA_DIAS`: o dia da tentativa ou os anteriores). Juntar
 * todos os diários da janela daria a quase toda ocasião todos os marcadores e
 * apagaria o contraste com/sem.
 *
 * Nada aqui é diagnóstico clínico: é leitura para investigação pedagógica, com N,
 * EP e banda de cada número. Nada é gravado: a calibração é da TRI
 * (`tri_calibrar`) e o parecer, de `neuro`/`cognitivo_parecer`.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class perfil_cognitivo {
    /** Diferença que já importa pedagogicamente, em pontos percentuais. */
    public const LIMIAR = 10.0;

    /** Ocasiões mínimas com resíduo na função para a leitura valer. */
    public const MIN_OCASIOES = 5;

    /**
     * Respostas mínimas (itens com b) na função para estimar. A decisão não
     * depende só dele: a banda de 95% carrega a incerteza, e amostra pequena
     * cai em “inconclusiva” em vez de “sem dificuldade”.
     */
    public const MIN_RESPOSTAS = 15;

    /** Ocasiões com diário mínimas de cada lado (com e sem o marcador). */
    public const MIN_OCASIOES_LADO = 2;

    /** Fração mínima das ocasiões com a função abaixo do esperado (prolongada). */
    public const PERSISTENCIA = 0.6;

    /** Quantil normal da banda de 95%. */
    public const Z = 1.96;

    /** Desvio-padrão da priori de θ (escala logit): só segura resultados extremos. */
    private const PRIORI_THETA = 2.0;

    /** Categorias da leitura, na ordem de gravidade. */
    public const CATEGORIAS = ['prolongada', 'momentanea', 'inconclusiva', 'sem-dificuldade', 'insuficiente'];

    /** Tipo de indício do parecer cognitivo para cada categoria. */
    public const TIPO_PARECER = [
        'prolongada' => 'persistente',
        'momentanea' => 'situacional',
        'inconclusiva' => 'sem-dados',
        'sem-dificuldade' => 'sem-indicio',
        'insuficiente' => 'sem-dados',
    ];

    /**
     * Relatório do discente: a leitura de cada função e as ocasiões.
     *
     * @param int $userid discente
     * @param int $cursoid curso do Moodle (0 = todos)
     * @param int $quizid questionário (0 = todos)
     * @return array
     */
    public static function relatorio(int $userid, int $cursoid = 0, int $quizid = 0): array {
        global $DB;

        $usuario = $DB->get_record(
            'user',
            ['id' => $userid, 'deleted' => 0],
            'id, firstname, lastname, firstnamephonetic, lastnamephonetic, middlename, alternatename, username'
        );
        if (!$usuario) {
            throw new \moodle_exception('erro_usuario_invalido', 'local_gestaoacademica');
        }

        $base = self::base($userid, $cursoid, $quizid);
        $catalogo = classificador::funcoes();

        // θ geral (todas as respostas com b) para a leitura da ocasião inteira.
        $geral = self::estimar(self::respostas_com_b($base['ocasioes'], 0));

        $ocasioes = [];
        foreach ($base['ocasioes'] as $ocasiao) {
            $residuo = $geral['theta'] === null
                ? null : self::residuo($ocasiao['itens'], (float) $geral['theta'], (float) $geral['ep']);
            $queda = $residuo !== null && $residuo['ep'] > 0
                && $residuo['valor'] <= -self::LIMIAR && $residuo['valor'] / $residuo['ep'] <= -self::Z;
            $ocasioes[] = [
                'tentativa' => $ocasiao['tentativa'],
                'time' => $ocasiao['time'],
                'quiz' => $ocasiao['quiz'],
                'curso' => $ocasiao['curso'],
                'bruto' => $ocasiao['bruto'],
                'itens' => count($ocasiao['itens']),
                'itenscomb' => count(array_filter($ocasiao['itens'], static fn(array $i): bool => $i['b'] !== null)),
                'theta' => $base['medidas'][$ocasiao['tentativa']]['theta'] ?? null,
                'geral' => $residuo === null ? null : [
                    'residuo' => round($residuo['valor'], 1),
                    'ep' => round($residuo['ep'], 1),
                    'n' => $residuo['n'],
                ],
                'quedageral' => $queda,
                'registro' => $ocasiao['registro'],
                'diadiario' => $ocasiao['diadiario'],
                'marcadores' => array_values($ocasiao['marcadores']),
            ];
        }
        $quedas = [];
        foreach ($ocasioes as $ocasiao) {
            $quedas[$ocasiao['tentativa']] = $ocasiao['quedageral'];
        }

        $funcoes = [];
        foreach ($catalogo as $funcao) {
            $funcoes[] = self::ler_funcao($funcao, $base, $quedas);
        }
        $ordem = array_flip(self::CATEGORIAS);
        usort($funcoes, static function (array $a, array $b) use ($ordem): int {
            return ($ordem[$a['categoria']] <=> $ordem[$b['categoria']])
                ?: (($a['nivel']['valor'] ?? 99) <=> ($b['nivel']['valor'] ?? 99))
                ?: strcasecmp($a['nome'], $b['nome']);
        });

        $contagem = array_fill_keys(self::CATEGORIAS, 0);
        foreach ($funcoes as $funcao) {
            $contagem[$funcao['categoria']]++;
        }

        return [
            'usuario' => [
                'id' => (int) $usuario->id,
                'nome' => fullname($usuario),
                'username' => (string) $usuario->username,
            ],
            'filtros' => $base['filtros'],
            'resumo' => [
                'tentativas' => count($base['ocasioes']),
                'respostas' => $base['respostas'],
                'respostascomb' => $base['respostascomb'],
                'itenscalibrados' => $base['itenscalibrados'],
                'naoclassificadas' => $base['naoclassificadas'],
                'ocasioescomregistro' => count(array_filter(
                    $base['ocasioes'],
                    static fn(array $o): bool => $o['registro']
                )),
                'theta' => $geral['theta'] === null ? null : round((float) $geral['theta'], 2),
                'thetaep' => $geral['ep'] === null ? null : round((float) $geral['ep'], 2),
                'categorias' => $contagem,
                'janela' => cognitivo::JANELA_DIAS,
            ],
            'criterios' => [
                'limiar' => self::LIMIAR,
                'minocasioes' => self::MIN_OCASIOES,
                'minrespostas' => self::MIN_RESPOSTAS,
                'minocasioeslado' => self::MIN_OCASIOES_LADO,
                'persistencia' => self::PERSISTENCIA,
                'z' => self::Z,
                'corte' => tri::CORTE,
            ],
            'funcoes' => $funcoes,
            'ocasioes' => $ocasioes,
            'pareceres' => neuro::pareceres($userid),
        ];
    }

    /**
     * Drill-down de uma função: resposta a resposta, com o esperado da régua.
     *
     * Traz os itens da função e os das mesmas tentativas que não são dela
     * (`nafuncao = false`), para abrir a tentativa inteira. O esperado e o resíduo
     * usam a mesma referência da leitura (θ₋f), então a tabela soma exatamente o
     * que a série mostra.
     *
     * @param int $userid discente
     * @param int $funcaoid função cognitiva
     * @return array
     */
    public static function evidencias(int $userid, int $funcaoid): array {
        global $DB;

        if (!$DB->record_exists('user', ['id' => $userid, 'deleted' => 0])) {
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

        $base = self::base($userid, 0, 0);
        $referencia = self::estimar(self::respostas_com_b($base['ocasioes'], $funcaoid));
        $linhas = [];
        $marcadores = [];
        $ocasioesfuncao = 0;
        $comregistro = 0;
        $ganhos = 0.0;
        $maximo = 0.0;
        $respostas = 0;
        foreach ($base['ocasioes'] as $ocasiao) {
            $temfuncao = false;
            foreach ($ocasiao['itens'] as $item) {
                if (in_array($funcaoid, $item['funcoes'], true)) {
                    $temfuncao = true;
                    break;
                }
            }
            if (!$temfuncao) {
                continue;
            }
            $ocasioesfuncao++;
            if ($ocasiao['registro']) {
                $comregistro++;
            }
            foreach ($ocasiao['marcadores'] as $rotulo) {
                $marcadores[$rotulo] = $rotulo;
            }
            foreach ($ocasiao['itens'] as $item) {
                $nafuncao = in_array($funcaoid, $item['funcoes'], true);
                $esperado = ($referencia['theta'] !== null && $item['b'] !== null)
                    ? tri::prob((float) $referencia['theta'], (float) $item['b']) : null;
                if ($nafuncao) {
                    $ganhos += $item['ganhos'];
                    $maximo += $item['maxmark'];
                    $respostas++;
                }
                $linhas[] = [
                    'tentativa' => $ocasiao['tentativa'],
                    'time' => $ocasiao['time'],
                    'quiz' => $ocasiao['quiz'],
                    'quizid' => $ocasiao['quizid'],
                    'questionid' => $item['questionid'],
                    'nome' => $item['nome'],
                    'funcoes' => $item['rotulos'],
                    'nafuncao' => $nafuncao,
                    'acerto' => $item['maxmark'] > 0 ? (int) round(100 * $item['ganhos'] / $item['maxmark']) : 0,
                    'dicotomico' => $item['x'],
                    'maxmark' => $item['maxmark'],
                    'ganhos' => $item['ganhos'],
                    'theta' => $referencia['theta'] === null ? null : round((float) $referencia['theta'], 2),
                    'dificuldade' => $item['b'] === null ? null : round((float) $item['b'], 2),
                    'esperado' => $esperado === null ? null : (int) round(100 * $esperado),
                    'residual' => $esperado === null ? null : round(100 * ($item['x'] - $esperado), 1),
                    'temcontexto' => $ocasiao['registro'],
                    'semmarcador' => $ocasiao['registro'] && !$ocasiao['marcadores'],
                    'marcadores' => array_values($ocasiao['marcadores']),
                    'diario' => $ocasiao['diarios'],
                ];
            }
        }
        usort($linhas, static function (array $a, array $b): int {
            return ($a['time'] <=> $b['time']) ?: ($a['tentativa'] <=> $b['tentativa'])
                ?: ((int) $b['nafuncao'] <=> (int) $a['nafuncao']) ?: strcasecmp($a['nome'], $b['nome']);
        });
        $erros = count(array_filter($linhas, static fn(array $l): bool => $l['nafuncao'] && $l['dicotomico'] === 0));
        sort($marcadores);

        return [
            'funcao' => [
                'id' => (int) $funcao['id'],
                'nome' => (string) $funcao['title'],
                'codigo' => (string) $funcao['title'],
                'sigla' => (string) $funcao['sigla'],
                'percentual' => $maximo > 0 ? (int) round(100 * $ganhos / $maximo) : 0,
                'questoes' => $respostas,
            ],
            'resumo' => [
                'tentativas' => $ocasioesfuncao,
                'respostas' => $respostas,
                'erros' => $erros,
                'acertos' => $respostas - $erros,
                'ocasioescomdiario' => $comregistro,
                'marcadores' => array_values($marcadores),
                'janela' => cognitivo::JANELA_DIAS,
                'theta' => $referencia['theta'] === null ? null : round((float) $referencia['theta'], 2),
            ],
            'evidencias' => $linhas,
        ];
    }

    /**
     * Leitura de uma função: série, traço, estado, condições e a categoria.
     *
     * @param array $funcao linha de `classificador::funcoes()`
     * @param array $base ocasiões do recorte (ver `base()`)
     * @param array $quedas tentativa => ocasião com queda geral
     * @return array
     */
    private static function ler_funcao(array $funcao, array $base, array $quedas): array {
        $fid = (int) $funcao['id'];
        $referencia = self::estimar(self::respostas_com_b($base['ocasioes'], $fid));

        $serie = [];
        $ganhos = 0.0;
        $maximo = 0.0;
        $respostas = 0;
        $respostascomb = 0;
        foreach ($base['ocasioes'] as $ocasiao) {
            $itens = array_values(array_filter(
                $ocasiao['itens'],
                static fn(array $item): bool => in_array($fid, $item['funcoes'], true)
            ));
            if (!$itens) {
                continue;
            }
            $g = array_sum(array_column($itens, 'ganhos'));
            $m = array_sum(array_column($itens, 'maxmark'));
            $ganhos += $g;
            $maximo += $m;
            $respostas += count($itens);
            $residuo = $referencia['theta'] === null
                ? null : self::residuo($itens, (float) $referencia['theta'], (float) $referencia['ep']);
            if ($residuo !== null) {
                $respostascomb += $residuo['n'];
            }
            $serie[] = [
                'tentativa' => $ocasiao['tentativa'],
                'time' => $ocasiao['time'],
                'quiz' => $ocasiao['quiz'],
                'bruto' => $m > 0 ? round(100 * $g / $m, 1) : null,
                'itens' => count($itens),
                'residuo' => $residuo === null ? null : round($residuo['valor'], 1),
                'ep' => $residuo === null ? null : round($residuo['ep'], 1),
                'n' => $residuo['n'] ?? 0,
                'registro' => $ocasiao['registro'],
                'marcadores' => $ocasiao['marcadoreschaves'],
                'rotulos' => array_values($ocasiao['marcadores']),
                'quedageral' => $quedas[$ocasiao['tentativa']] ?? false,
                'traco' => null,
                'estado' => null,
                'z' => null,
                'p' => null,
                'episodio' => false,
                '_itens' => $referencia['theta'] === null ? [] : array_values(array_map(
                    static fn(array $item): array => [
                        'p' => tri::prob((float) $referencia['theta'], (float) $item['b']),
                        'x' => (int) $item['x'],
                    ],
                    array_filter($itens, static fn(array $item): bool => $item['b'] !== null)
                )),
            ];
        }

        $saida = [
            'id' => $fid,
            'nome' => (string) $funcao['title'],
            'sigla' => (string) $funcao['sigla'],
            'categoria' => 'insuficiente',
            'recuperacao' => false,
            'motivo' => '',
            'respostas' => $respostas,
            'respostascomb' => $respostascomb,
            'ocasioes' => count($serie),
            'bruto' => $maximo > 0 ? round(100 * $ganhos / $maximo, 1) : null,
            'referencia' => $referencia['theta'] === null ? null : [
                'theta' => round((float) $referencia['theta'], 2),
                'ep' => round((float) $referencia['ep'], 2),
                'itens' => $referencia['n'],
            ],
            'nivel' => null,
            'atual' => null,
            'tendencia' => null,
            'persistencia' => null,
            'heterogeneidade' => null,
            'episodios' => [],
            'condicoes' => [],
            'condicoesvalidas' => false,
            'condicoesmotivo' => '',
            'condicoesalfa' => null,
            'episodiosalfa' => null,
            'criterios' => [],
            'serie' => $serie,
        ];

        $pontos = array_values(array_filter($serie, static fn(array $p): bool => $p['residuo'] !== null && $p['ep'] > 0));
        if ($respostas === 0) {
            $saida['motivo'] = 'sem-itens';
            return $saida;
        }
        if ($referencia['theta'] === null || !$pontos) {
            $saida['motivo'] = 'sem-calibracao';
            return $saida;
        }
        if (count($pontos) < self::MIN_OCASIOES || $respostascomb < self::MIN_RESPOSTAS) {
            $saida['motivo'] = 'amostra-curta';
            return $saida;
        }

        // Traço: todas as ocasiões, sem marcadores (a camada estável da função).
        $traco = cognitivo::modelo_estado_traco(array_map(static fn(array $p): array => [
            'tentativa' => $p['tentativa'],
            'time' => $p['time'],
            'y' => (float) $p['residuo'],
            'ep' => (float) $p['ep'],
            'marcadores' => [],
        ], $pontos));
        if (!$traco['valido'] || $traco['tau'] === null) {
            $saida['motivo'] = 'ajuste-singular';
            return $saida;
        }

        $tau = (float) $traco['tau'];
        $tauep = (float) ($traco['tau_ep'] ?? 0.0);
        $gamma = $traco['tendencia'] === null ? 0.0 : (float) $traco['tendencia'];
        $gammaep = $traco['tendencia_ep'] === null ? 0.0 : (float) $traco['tendencia_ep'];
        // Nível no fim da série (t = 1): τ + γ. O EP soma os dois sem a covariância
        // (posição centrada, então ela é pequena) — leitura conservadora.
        $atual = $tau + $gamma;
        $atualep = sqrt($tauep ** 2 + $gammaep ** 2);

        // Estado: o desvio de cada ocasião em relação ao traço. O episódio usa o
        // teste **exato** (Poisson-binomial) do número de acertos contra o esperado
        // do traço naquela ocasião, com Bonferroni pelo número de ocasiões: com um
        // ou dois itens por ocasião a aproximação normal transformava um erro num
        // item fácil em "z = −4" e cada série de dez ocasiões ganhava um falso
        // episódio.
        $q = 0.0;
        $abaixo = 0;
        $alfaepisodio = 0.05 / max(1, count($pontos));
        foreach ($saida['serie'] as $indice => $ponto) {
            $ajuste = $traco['ajustado'][$ponto['tentativa']] ?? null;
            if ($ajuste === null || $ponto['ep'] === null || $ponto['ep'] <= 0) {
                continue;
            }
            $estado = (float) $ponto['residuo'] - (float) $ajuste['traco'];
            $z = $estado / (float) $ponto['ep'];
            $q += $z * $z;
            if ((float) $ponto['residuo'] < 0) {
                $abaixo++;
            }
            $deslocamento = (float) $ajuste['traco'] / 100;
            $esperados = array_map(
                static fn(array $item): float => max(0.001, min(0.999, $item['p'] + $deslocamento)),
                $ponto['_itens']
            );
            $acertos = array_sum(array_column($ponto['_itens'], 'x'));
            $pexato = self::cauda_inferior($esperados, (int) $acertos);
            $episodio = $estado <= -self::LIMIAR && $pexato !== null && $pexato < $alfaepisodio;
            $saida['serie'][$indice]['traco'] = round((float) $ajuste['traco'], 1);
            $saida['serie'][$indice]['estado'] = round($estado, 1);
            $saida['serie'][$indice]['z'] = round($z, 2);
            $saida['serie'][$indice]['p'] = $pexato === null ? null : round($pexato, 4);
            $saida['serie'][$indice]['episodio'] = $episodio;
            if ($episodio) {
                $saida['episodios'][] = [
                    'tentativa' => $ponto['tentativa'],
                    'time' => $ponto['time'],
                    'quiz' => $ponto['quiz'],
                    'residuo' => $ponto['residuo'],
                    'estado' => round($estado, 1),
                    'ep' => $ponto['ep'],
                    'p' => round($pexato, 4),
                    'registro' => $ponto['registro'],
                    'rotulos' => $ponto['rotulos'],
                    'quedageral' => $ponto['quedageral'],
                ];
            }
        }
        foreach ($saida['serie'] as $indice => $ponto) {
            unset($saida['serie'][$indice]['_itens']);
        }
        $gl = max(1, count($pontos) - ($traco['crescimento'] ? 2 : 1));
        $p = self::p_quiquadrado($q, $gl);
        $persistencia = count($pontos) > 0 ? $abaixo / count($pontos) : 0.0;

        $saida['nivel'] = [
            'valor' => round($tau, 1),
            'ep' => round($tauep, 1),
            'banda' => round(self::Z * $tauep, 1),
            'superior' => round($tau + self::Z * $tauep, 1),
            'inferior' => round($tau - self::Z * $tauep, 1),
        ];
        $saida['atual'] = [
            'valor' => round($atual, 1),
            'ep' => round($atualep, 1),
            'superior' => round($atual + self::Z * $atualep, 1),
        ];
        $tendenciasignificativa = $traco['tendencia'] !== null && $gammaep > 0
            && abs($gamma) >= self::Z * $gammaep;
        $saida['tendencia'] = $traco['tendencia'] === null ? null : [
            'valor' => round($gamma, 1),
            'banda' => round(self::Z * $gammaep, 1),
            'significativa' => $tendenciasignificativa,
        ];
        $saida['persistencia'] = round($persistencia, 2);
        $saida['heterogeneidade'] = [
            'q' => round($q, 2),
            'gl' => $gl,
            'p' => $p === null ? null : round($p, 3),
            'alemdoruido' => $p !== null && $p < 0.05,
        ];

        // Condições da aula: contraste do **estado** (o desvio em relação ao traço)
        // entre as ocasiões com diário que têm o marcador e as que não têm, com
        // pesos 1/EP² e Bonferroni pelo número de marcadores comparáveis. Ocasião
        // sem diário fica fora dos dois lados. Um modelo conjunto com todos os
        // marcadores, quase colineares nas aulas diárias, dava bandas de ±200 p.p.
        $comregistro = array_values(array_filter(
            $saida['serie'],
            static fn(array $p): bool => $p['registro'] && $p['estado'] !== null
        ));
        $condicoes = [];
        if (count($comregistro) >= 2 * self::MIN_OCASIOES_LADO) {
            $rotulos = [];
            foreach ($comregistro as $ponto) {
                foreach ($ponto['marcadores'] as $posicao => $chave) {
                    $rotulos[$chave] = $ponto['rotulos'][$posicao] ?? $chave;
                }
            }
            foreach ($rotulos as $chave => $rotulo) {
                $lados = ['com' => [0.0, 0.0, 0], 'sem' => [0.0, 0.0, 0]];
                foreach ($comregistro as $ponto) {
                    $lado = in_array($chave, $ponto['marcadores'], true) ? 'com' : 'sem';
                    $peso = 1 / max(1.0, (float) $ponto['ep']) ** 2;
                    $lados[$lado][0] += $peso * (float) $ponto['estado'];
                    $lados[$lado][1] += $peso;
                    $lados[$lado][2]++;
                }
                $valido = $lados['com'][2] >= self::MIN_OCASIOES_LADO && $lados['sem'][2] >= self::MIN_OCASIOES_LADO;
                $efeito = null;
                $ep = null;
                if ($lados['com'][1] > 0 && $lados['sem'][1] > 0) {
                    $efeito = $lados['com'][0] / $lados['com'][1] - $lados['sem'][0] / $lados['sem'][1];
                    $ep = sqrt(1 / $lados['com'][1] + 1 / $lados['sem'][1]);
                }
                $condicoes[] = [
                    'chave' => (string) $chave,
                    'rotulo' => (string) $rotulo,
                    'tipo' => cognitivo::tipo_marcador((string) $chave),
                    'efeito' => $efeito === null ? null : round($efeito, 1),
                    'ep' => $ep === null ? null : round($ep, 1),
                    'banda' => $ep === null ? null : round(self::Z * $ep, 1),
                    'p' => ($efeito === null || !$ep) ? null : 2 * (1 - self::normal(abs($efeito) / $ep)),
                    'com' => $lados['com'][2],
                    'sem' => $lados['sem'][2],
                    'valido' => $valido,
                    'significativo' => false,
                    'desfavoravel' => false,
                    'favoravel' => false,
                ];
            }
            $comparaveis = count(array_filter($condicoes, static fn(array $c): bool => $c['valido'] && $c['p'] !== null));
            $alfa = 0.05 / max(1, $comparaveis);
            foreach ($condicoes as $indice => $condicao) {
                $significativo = $condicao['valido'] && $condicao['p'] !== null && $condicao['p'] < $alfa;
                $condicoes[$indice]['p'] = $condicao['p'] === null ? null : round($condicao['p'], 4);
                $condicoes[$indice]['significativo'] = $significativo;
                $condicoes[$indice]['desfavoravel'] = $significativo && $condicao['efeito'] <= -self::LIMIAR;
                $condicoes[$indice]['favoravel'] = $significativo && $condicao['efeito'] >= self::LIMIAR;
            }
            usort($condicoes, static function (array $a, array $b): int {
                return ((int) $b['valido'] <=> (int) $a['valido'])
                    ?: (($a['efeito'] ?? 999) <=> ($b['efeito'] ?? 999));
            });
            $saida['condicoesvalidas'] = $comparaveis > 0;
            $saida['condicoesmotivo'] = $comparaveis > 0 ? '' : 'sem-contraste';
            $saida['condicoesalfa'] = round($alfa, 4);
        } else {
            $saida['condicoesmotivo'] = 'poucas-ocasioes-com-diario';
        }
        $saida['condicoes'] = $condicoes;
        $desfavoraveis = array_values(array_filter($condicoes, static fn(array $c): bool => $c['desfavoravel']));
        $saida['episodiosalfa'] = round($alfaepisodio, 4);

        // Critérios, na ordem da regra — a tela mostra cada um com o valor.
        $nivelbaixo = $tau <= -self::LIMIAR;
        $nivelseguro = $tau + self::Z * $tauep < 0;
        $persistente = $persistencia >= self::PERSISTENCIA;
        $descartada = $tau - self::Z * $tauep > -self::LIMIAR;
        // Em recuperação: a série sobe de forma significativa e o nível no fim já
        // não passa do limiar — banda larga sozinha não é recuperação.
        $recuperando = $tendenciasignificativa && $gamma > 0 && $atual > -self::LIMIAR;
        $saida['criterios'] = [
            ['chave' => 'nivel', 'atendido' => $nivelbaixo, 'valor' => round($tau, 1)],
            ['chave' => 'banda', 'atendido' => $nivelseguro, 'valor' => round($tau + self::Z * $tauep, 1)],
            ['chave' => 'persistencia', 'atendido' => $persistente, 'valor' => round(100 * $persistencia)],
            ['chave' => 'episodios', 'atendido' => count($saida['episodios']) > 0, 'valor' => count($saida['episodios'])],
            ['chave' => 'condicoes', 'atendido' => count($desfavoraveis) > 0, 'valor' => count($desfavoraveis)],
            ['chave' => 'descartada', 'atendido' => $descartada, 'valor' => round($tau - self::Z * $tauep, 1)],
        ];

        if ($nivelbaixo && $nivelseguro && $persistente) {
            $saida['categoria'] = 'prolongada';
            $saida['recuperacao'] = $recuperando;
        } else if ($saida['episodios'] || $desfavoraveis) {
            $saida['categoria'] = 'momentanea';
        } else {
            $saida['categoria'] = $descartada ? 'sem-dificuldade' : 'inconclusiva';
        }
        return $saida;
    }

    /**
     * Ocasiões do recorte, já com itens, b, funções e o contexto da aula.
     *
     * @param int $userid discente
     * @param int $cursoid curso (0 = todos)
     * @param int $quizid questionário (0 = todos)
     * @return array
     */
    private static function base(int $userid, int $cursoid, int $quizid): array {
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
        if ($quizid > 0) {
            $cursoid = (int) $questionarios[$quizid]['cursoid'];
        }
        $tentativas = array_filter($todas, static function (array $tentativa) use ($cursoid, $quizid): bool {
            return ($cursoid === 0 || (int) $tentativa['courseid'] === $cursoid)
                && ($quizid === 0 || (int) $tentativa['quizid'] === $quizid);
        });
        usort($tentativas, static fn(array $a, array $b): int
            => ((int) $a['timeconcluida'] <=> (int) $b['timeconcluida']) ?: ((int) $a['id'] <=> (int) $b['id']));

        $questoes = tentativas::questoes(array_column($tentativas, 'uid'));
        $porquestao = [];
        foreach ($questoes as $questao) {
            $porquestao[(int) $questao['uid']][] = $questao;
        }
        $mapa = classificador::funcoes_por_questao(array_column($questoes, 'questionid'));
        $global = tri::parametros(0);
        $porquiz = [];
        foreach (array_unique(array_column($tentativas, 'quizid')) as $id) {
            $porquiz[(int) $id] = tri::parametros((int) $id);
        }
        $medidas = [];
        foreach (tri::medidas($userid) as $medida) {
            $medidas[(int) $medida['attemptid']] = $medida;
        }
        $diarios = cognitivo::diarios_por_dia($userid);

        $ocasioes = [];
        $calibrados = [];
        $respostas = 0;
        $respostascomb = 0;
        $naoclassificadas = [];
        foreach ($tentativas as $tentativa) {
            $parametros = ($porquiz[(int) $tentativa['quizid']] ?? []) + $global;
            $itens = [];
            $ganhos = 0.0;
            $maximo = 0.0;
            foreach ($porquestao[(int) $tentativa['uid']] ?? [] as $questao) {
                $qid = (int) $questao['questionid'];
                $vinculadas = $mapa[$qid] ?? [];
                if (!$vinculadas) {
                    $naoclassificadas[$qid] = true;
                    continue;
                }
                $maxmark = (float) $questao['maxmark'];
                $ganho = (float) $questao['ganhos'];
                $b = isset($parametros[$qid]) ? (float) $parametros[$qid]['b'] : null;
                if ($b !== null) {
                    $calibrados[$qid] = true;
                    $respostascomb++;
                }
                $respostas++;
                $ganhos += $ganho;
                $maximo += $maxmark;
                $itens[] = [
                    'questionid' => $qid,
                    'nome' => (string) $questao['questionname'],
                    'ganhos' => $ganho,
                    'maxmark' => $maxmark,
                    'x' => ($maxmark > 0 && $ganho / $maxmark >= tri::CORTE) ? 1 : 0,
                    'b' => $b,
                    'funcoes' => array_map(static fn(array $f): int => (int) $f['id'], $vinculadas),
                    'rotulos' => array_map(static fn(array $f): array => [
                        'id' => (int) $f['id'],
                        'codigo' => (string) ($f['sigla'] ?: $f['nome']),
                    ], $vinculadas),
                ];
            }
            if (!$itens) {
                continue;
            }
            $contexto = self::contexto((int) $tentativa['timeconcluida'], $diarios);
            $ocasioes[] = [
                'tentativa' => (int) $tentativa['id'],
                'time' => (int) $tentativa['timeconcluida'],
                'quiz' => (string) $tentativa['quiz'],
                'quizid' => (int) $tentativa['quizid'],
                'curso' => (string) $tentativa['curso'],
                'bruto' => $maximo > 0 ? round(100 * $ganhos / $maximo, 1) : null,
                'itens' => $itens,
            ] + $contexto;
        }

        return [
            'ocasioes' => $ocasioes,
            'medidas' => $medidas,
            'respostas' => $respostas,
            'respostascomb' => $respostascomb,
            'itenscalibrados' => count($calibrados),
            'naoclassificadas' => count($naoclassificadas),
            'filtros' => [
                'cursos' => array_values($cursos),
                'questionarios' => array_values($questionarios),
                'cursoid' => $cursoid,
                'quizid' => $quizid,
            ],
        ];
    }

    /**
     * Contexto da ocasião: os diários do dia **mais próximo** com registro, do dia
     * da tentativa até `cognitivo::JANELA_DIAS` dias antes.
     *
     * @param int $time término da tentativa
     * @param array $diarios dia => diários (`cognitivo::diarios_por_dia`)
     * @return array ['registro','diadiario','marcadores','marcadoreschaves','diarios']
     */
    private static function contexto(int $time, array $diarios): array {
        $dia = (int) strtotime(date('Y-m-d', $time));
        for ($passo = 0; $passo <= cognitivo::JANELA_DIAS; $passo++) {
            $alvo = $passo === 0 ? $dia : (int) strtotime('-' . $passo . ' day', $dia);
            if (empty($diarios[$alvo])) {
                continue;
            }
            $marcadores = [];
            foreach ($diarios[$alvo] as $diario) {
                foreach ($diario['fatos'] as $fato) {
                    $marcadores['fato:' . $fato] = $fato;
                }
                foreach ($diario['metodologias'] as $metodologia) {
                    $marcadores['metodologia:' . $metodologia] = $metodologia;
                }
                // Diário de rotina: as legendas dos registros que alcançam o estudante.
                foreach ($diario['rotinas'] ?? [] as $legenda) {
                    $marcadores['rotina:' . $legenda] = $legenda;
                }
            }
            ksort($marcadores);
            return [
                'registro' => true,
                'diadiario' => $alvo,
                'marcadores' => $marcadores,
                'marcadoreschaves' => array_keys($marcadores),
                'diarios' => array_values($diarios[$alvo]),
            ];
        }
        return ['registro' => false, 'diadiario' => 0, 'marcadores' => [], 'marcadoreschaves' => [], 'diarios' => []];
    }

    /**
     * Respostas com b de todas as ocasiões, sem os itens da função (0 = todas).
     *
     * @param array $ocasioes ocasiões de `base()`
     * @param int $semfuncao função cujos itens ficam fora
     * @return array lista de ['b','x']
     */
    private static function respostas_com_b(array $ocasioes, int $semfuncao): array {
        $saida = [];
        foreach ($ocasioes as $ocasiao) {
            foreach ($ocasiao['itens'] as $item) {
                if ($item['b'] === null || ($semfuncao > 0 && in_array($semfuncao, $item['funcoes'], true))) {
                    continue;
                }
                $saida[] = ['b' => (float) $item['b'], 'x' => (int) $item['x']];
            }
        }
        return $saida;
    }

    /**
     * θ por máxima verossimilhança penalizada (priori N(0, 2²)), com o EP.
     *
     * A priori fraca só existe para o resultado extremo (tudo certo ou tudo
     * errado) ter estimativa finita; com respostas suficientes ela quase não
     * pesa. Os itens podem repetir (o mesmo item em tentativas diferentes): cada
     * resposta conta.
     *
     * @param array $itens lista de ['b','x']
     * @return array ['theta','ep','n']
     */
    private static function estimar(array $itens): array {
        $n = count($itens);
        if ($n < 3) {
            return ['theta' => null, 'ep' => null, 'n' => $n];
        }
        $priori = 1 / (self::PRIORI_THETA ** 2);
        $theta = 0.0;
        $informacao = $priori;
        for ($ciclo = 0; $ciclo < 50; $ciclo++) {
            $gradiente = -$theta * $priori;
            $informacao = $priori;
            foreach ($itens as $item) {
                $p = tri::prob($theta, $item['b']);
                $gradiente += $item['x'] - $p;
                $informacao += $p * (1 - $p);
            }
            $passo = $gradiente / $informacao;
            $passo = max(-1.0, min(1.0, $passo));
            $theta += $passo;
            if (abs($passo) < 1e-6) {
                break;
            }
        }
        return ['theta' => $theta, 'ep' => sqrt(1 / $informacao), 'n' => $n];
    }

    /**
     * Resíduo médio dos itens contra `P(θ, b)`, em p.p., com o EP.
     *
     * O EP soma a variância binomial do Rasch, ΣP(1−P), e a incerteza da
     * referência, que desloca todos os esperados juntos: (ΣP(1−P))²·EP(θ)².
     *
     * @param array $itens itens da ocasião (com b ou não)
     * @param float $theta referência
     * @param float $thetaep EP da referência
     * @return array|null ['valor','ep','n'] (null sem item com b)
     */
    private static function residuo(array $itens, float $theta, float $thetaep): ?array {
        $soma = 0.0;
        $variancia = 0.0;
        $n = 0;
        foreach ($itens as $item) {
            if ($item['b'] === null) {
                continue;
            }
            $p = tri::prob($theta, (float) $item['b']);
            $soma += $item['x'] - $p;
            $variancia += $p * (1 - $p);
            $n++;
        }
        if ($n === 0) {
            return null;
        }
        $total = ($variancia + ($variancia * $variancia) * ($thetaep ** 2)) / ($n * $n);
        return ['valor' => 100 * $soma / $n, 'ep' => 100 * sqrt(max(0.0, $total)), 'n' => $n];
    }

    /**
     * P(S ≤ k) da soma de Bernoullis independentes (Poisson-binomial), exata.
     *
     * @param float[] $probabilidades P de acerto de cada item
     * @param int $acertos acertos observados
     * @return float|null null sem item
     */
    private static function cauda_inferior(array $probabilidades, int $acertos): ?float {
        if (!$probabilidades) {
            return null;
        }
        $distribuicao = [1.0];
        foreach ($probabilidades as $p) {
            $nova = array_fill(0, count($distribuicao) + 1, 0.0);
            foreach ($distribuicao as $k => $massa) {
                $nova[$k] += $massa * (1 - $p);
                $nova[$k + 1] += $massa * $p;
            }
            $distribuicao = $nova;
        }
        return min(1.0, array_sum(array_slice($distribuicao, 0, $acertos + 1)));
    }

    /**
     * p-valor da cauda superior do χ² (aproximação de Wilson–Hilferty).
     *
     * @param float $q estatística
     * @param int $gl graus de liberdade
     * @return float|null
     */
    private static function p_quiquadrado(float $q, int $gl): ?float {
        if ($gl <= 0) {
            return null;
        }
        $k = 2 / (9 * $gl);
        $z = ((($q / $gl) ** (1 / 3)) - (1 - $k)) / sqrt($k);
        return 1 - self::normal($z);
    }

    /**
     * Função de distribuição da normal padrão (Abramowitz–Stegun 26.2.17).
     *
     * @param float $z
     * @return float
     */
    private static function normal(float $z): float {
        $t = 1 / (1 + 0.2316419 * abs($z));
        $d = 0.3989422804014327 * exp(-$z * $z / 2);
        $cauda = $d * $t * (0.319381530 + $t * (-0.356563782 + $t * (1.781477937
            + $t * (-1.821255978 + $t * 1.330274429))));
        return $z >= 0 ? 1 - $cauda : $cauda;
    }
}
