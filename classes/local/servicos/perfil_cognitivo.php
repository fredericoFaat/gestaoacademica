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

    /**
     * Faixas do **mapa das funções** sobre a escala 0–100 (piso de cada faixa).
     * Hipotéticas, como a proposta que as originou: não são níveis oficiais de
     * Feuerstein e precisam de validação antes de virar critério.
     */
    public const FAIXAS = ['inicial' => 0.0, 'desenvolvimento' => 40.0, 'consolidado' => 60.0, 'avancado' => 80.0];

    /**
     * Parte mínima do peso de uma configuração cognitiva que precisa ter medida
     * para a compatibilidade valer (fase 3).
     */
    public const COBERTURA_MIN = 0.5;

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

        // Medida de cada função na régua da TRI: a base do mapa e da compatibilidade.
        $medidas = self::medidas_funcoes($base);

        // Funções ativas, mais as arquivadas que ainda têm respostas (as questões
        // continuam ligadas a elas até a reclassificação): a arquivada sem dado não
        // é leitura nenhuma e só alongaria a lista.
        $funcoes = [];
        $mantidas = [];
        foreach ($catalogo as $funcao) {
            $leitura = self::ler_funcao($funcao, $base, $quedas);
            if (!empty($funcao['arquivado']) && $leitura['respostas'] === 0) {
                continue;
            }
            $leitura['arquivado'] = !empty($funcao['arquivado']);
            $funcoes[] = $leitura;
            $mantidas[] = $funcao;
        }
        $ordem = array_flip(self::CATEGORIAS);
        usort($funcoes, static function (array $a, array $b) use ($ordem): int {
            return ($ordem[$a['categoria']] <=> $ordem[$b['categoria']])
                ?: (($a['nivel']['valor'] ?? 99) <=> ($b['nivel']['valor'] ?? 99))
                ?: strcasecmp($a['nome'], $b['nome']);
        });

        $mapa = self::mapa($mantidas, $base, $geral, $funcoes, $medidas);
        $formularios = avaliacoes_formulario::por_discente($userid);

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
            'mapa' => $mapa,
            'compatibilidade' => self::compatibilidade($geral, $medidas, $userid),
            'orientacao' => self::orientacao($funcoes, $mapa),
            // Avaliações por formulário do tipo Enquete: características sociais,
            // funções cognitivas e legendas relacionadas às perguntas de escala.
            'formularios' => $formularios,
            // Perfis sociais sugeridos: as notas das características no mesmo motor
            // de formato da compatibilidade cognitiva.
            'perfissociais' => perfis_sociais::sugestao($userid, $formularios),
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
     * Contexto da ocasião: para **cada fonte** (Diário de plano de aprendizagem,
     * `instrucao`, e diário de rotina, `rotina`), os registros do dia **mais
     * próximo** com registro daquela fonte, do dia da tentativa até
     * `cognitivo::JANELA_DIAS` dias antes.
     *
     * A busca é por fonte porque o diário de rotina costuma ter registro quase todo
     * dia: com um "dia mais próximo" único, a rotina do dia da prova escondia o
     * plano de aprendizagem da aula de um ou dois dias antes. Juntar todos os dias
     * da janela, por outro lado, daria todos os marcadores a quase toda ocasião.
     *
     * @param int $time término da tentativa
     * @param array $diarios dia => diários (`cognitivo::diarios_por_dia`)
     * @return array ['registro','diadiario','marcadores','marcadoreschaves','diarios']
     */
    private static function contexto(int $time, array $diarios): array {
        $dia = (int) strtotime(date('Y-m-d', $time));
        // fonte => [dia, registros do dia daquela fonte]
        $porfonte = [];
        for ($passo = 0; $passo <= cognitivo::JANELA_DIAS; $passo++) {
            $alvo = $passo === 0 ? $dia : (int) strtotime('-' . $passo . ' day', $dia);
            foreach ($diarios[$alvo] ?? [] as $diario) {
                $fonte = (string) ($diario['fonte'] ?? 'instrucao');
                if (isset($porfonte[$fonte]) && $porfonte[$fonte]['dia'] !== $alvo) {
                    continue;
                }
                $porfonte[$fonte]['dia'] = $alvo;
                $porfonte[$fonte]['diarios'][] = $diario;
            }
        }
        if (!$porfonte) {
            return ['registro' => false, 'diadiario' => 0, 'marcadores' => [], 'marcadoreschaves' => [], 'diarios' => []];
        }
        $marcadores = [];
        $escolhidos = [];
        foreach ($porfonte as $grupo) {
            foreach ($grupo['diarios'] as $diario) {
                $escolhidos[] = $diario;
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
        }
        ksort($marcadores);
        return [
            'registro' => true,
            // O dia mais recente entre as fontes (o mais próximo da tentativa).
            'diadiario' => max(array_column($porfonte, 'dia')),
            'marcadores' => $marcadores,
            'marcadoreschaves' => array_keys($marcadores),
            'diarios' => $escolhidos,
        ];
    }

    /**
     * Mapa das funções cognitivas: a **habilidade do discente em cada função** na
     * régua da TRI, não o acerto bruto.
     *
     * - **Medida da função**: θ_f por máxima verossimilhança (b fixos, priori fraca)
     *   só com as respostas aos itens da função. O acerto bruto depende de quais
     *   itens caíram — uma função medida só por itens difíceis pareceria fraca —; θ
     *   não, porque o `b` de cada item já desconta a dificuldade.
     * - **Escala 0–100**: `100·P(θ, b = 0)`, a chance de acerto num item de
     *   dificuldade média do banco (a calibração centra os `b` em zero). O intervalo
     *   de 95% é a mesma conversão de θ ± 1,96·EP.
     * - **Faixa** (`FAIXAS`): a da medida, e o intervalo diz se a faixa é firme ou se
     *   a função fica "entre" duas faixas.
     * - **Em relação ao próprio discente**: θ_f contra θ₋f (a habilidade sem os itens
     *   da função, a mesma referência da leitura estado × traço). Itens disjuntos, EP
     *   da diferença = √(EP_f² + EP₋f²), com Bonferroni pelo número de funções
     *   comparadas: "mais desenvolvida", "a desenvolver" ou "na média do discente".
     * - **Evolução**: θ_f por semana (segunda a domingo), com o intervalo.
     *
     * Abaixo de `MIN_RESPOSTAS` respostas com `b` a medida aparece, mas sem faixa nem
     * comparação: o intervalo ainda é largo demais para classificar.
     *
     * @param array $catalogo funções do relatório (ativas e as arquivadas com respostas)
     * @param array $base ocasiões de `base()`
     * @param array $geral θ geral do discente (`estimar()`)
     * @param array $leituras saída de `ler_funcao()` (o acerto bruto de cada função)
     * @param array $medidas medida de cada função (`medidas_funcoes()`)
     * @return array
     */
    private static function mapa(array $catalogo, array $base, array $geral, array $leituras, array $medidas): array {
        $brutos = [];
        foreach ($leituras as $leitura) {
            $brutos[(int) $leitura['id']] = $leitura['bruto'];
        }
        $funcoes = [];
        foreach ($catalogo as $funcao) {
            $fid = (int) $funcao['id'];
            $respostas = $medidas[$fid]['respostas'] ?? [];
            $medida = $medidas[$fid]['medida'] ?? self::estimar([]);
            $referencia = self::estimar(self::respostas_com_b($base['ocasioes'], $fid));
            $suficiente = $medidas[$fid]['suficiente'] ?? false;
            $escala = self::escala($medida);
            $faixa = null;
            if ($suficiente && $escala) {
                $faixa = [
                    'valor' => self::faixa($escala['medida']),
                    'inferior' => self::faixa($escala['inferior']),
                    'superior' => self::faixa($escala['superior']),
                ];
                $faixa['firme'] = $faixa['inferior'] === $faixa['superior'];
            }
            $relativo = null;
            if ($suficiente && $referencia['theta'] !== null) {
                $diferenca = (float) $medida['theta'] - (float) $referencia['theta'];
                $ep = sqrt((float) $medida['ep'] ** 2 + (float) $referencia['ep'] ** 2);
                $relativo = [
                    'referencia' => self::escala($referencia),
                    'diferenca' => round(100 * (tri::prob((float) $medida['theta'], 0.0)
                        - tri::prob((float) $referencia['theta'], 0.0)), 1),
                    'z' => $ep > 0 ? $diferenca / $ep : 0.0,
                    'classe' => 'media',
                ];
            }
            $funcoes[] = [
                'id' => $fid,
                'nome' => (string) $funcao['title'],
                'sigla' => (string) $funcao['sigla'],
                'arquivado' => !empty($funcao['arquivado']),
                'respostas' => count($respostas),
                'suficiente' => $suficiente,
                'theta' => $medida['theta'] === null ? null : round((float) $medida['theta'], 2),
                'ep' => $medida['ep'] === null ? null : round((float) $medida['ep'], 2),
                'escala' => $escala,
                'faixa' => $faixa,
                'relativo' => $relativo,
                'bruto' => $brutos[$fid] ?? null,
                'evolucao' => self::evolucao($respostas),
            ];
        }

        // Bonferroni pelo número de funções comparadas: com 29 funções, um corte de
        // 1,96 acharia uma função "forte" ou "fraca" por acaso em quase todo discente.
        $comparadas = count(array_filter($funcoes, static fn(array $f): bool => $f['relativo'] !== null));
        $zcritico = self::quantil_normal(1 - 0.05 / (2 * max(1, $comparadas)));
        foreach ($funcoes as $indice => $funcao) {
            if ($funcao['relativo'] === null) {
                continue;
            }
            $z = (float) $funcao['relativo']['z'];
            $funcoes[$indice]['relativo']['classe'] = $z >= $zcritico ? 'forte' : ($z <= -$zcritico ? 'desenvolver' : 'media');
            $funcoes[$indice]['relativo']['z'] = round($z, 2);
        }
        usort($funcoes, static fn(array $a, array $b): int
            => (($b['escala']['medida'] ?? -1) <=> ($a['escala']['medida'] ?? -1)) ?: strcasecmp($a['nome'], $b['nome']));

        return [
            'faixas' => self::FAIXAS,
            'minrespostas' => self::MIN_RESPOSTAS,
            'zcritico' => round($zcritico, 2),
            'comparadas' => $comparadas,
            'geral' => self::escala($geral),
            'funcoes' => $funcoes,
        ];
    }

    /**
     * Medida de cada função na régua da TRI, com as respostas identificadas.
     *
     * A chave de cada resposta (`ocasião:item`) é o que permite achar as respostas
     * **compartilhadas** entre duas funções — um item classificado em várias
     * funções conta em todas —, base da covariância da compatibilidade.
     *
     * @param array $base ocasiões de `base()`
     * @return array funcaoid => ['respostas' => [chave => [b,x,time]], 'medida' => estimar(), 'suficiente' => bool]
     */
    private static function medidas_funcoes(array $base): array {
        $porfuncao = [];
        foreach ($base['ocasioes'] as $o => $ocasiao) {
            foreach ($ocasiao['itens'] as $i => $item) {
                if ($item['b'] === null) {
                    continue;
                }
                foreach ($item['funcoes'] as $fid) {
                    $porfuncao[(int) $fid][$o . ':' . $i] = [
                        'b' => (float) $item['b'],
                        'x' => (int) $item['x'],
                        'time' => (int) $ocasiao['time'],
                    ];
                }
            }
        }
        $saida = [];
        foreach ($porfuncao as $fid => $respostas) {
            $medida = self::estimar(array_values($respostas));
            $saida[$fid] = [
                'respostas' => $respostas,
                'medida' => $medida,
                'suficiente' => $medida['theta'] !== null && count($respostas) >= self::MIN_RESPOSTAS,
            ];
        }
        return $saida;
    }

    /**
     * Compatibilidade do discente com cada configuração cognitiva (fase 3).
     *
     * - **Pontuação** P_k: a média das medidas das funções da configuração (escala
     *   0–100 do mapa) ponderada pelos pesos, só com as funções de medida
     *   suficiente. A **cobertura** é a parte do peso que tem medida; abaixo de
     *   `COBERTURA_MIN` (ou com menos de duas funções medidas) a configuração fica
     *   sem pontuação.
     * - **Margem de erro**: as medidas das funções não são independentes — o item
     *   com várias funções conta em todas —, então a variância de P_k usa a
     *   covariância entre as medidas pelas respostas em comum
     *   (cov(θ̂_j, θ̂_l) ≈ Σ_comum p(1−p) / (I_j·I_l), método delta para a escala).
     *   Ignorá-la estreitaria o intervalo.
     * - **Em relação à habilidade geral**: P_k − medida geral. Um discente forte
     *   pontua alto em todas; a ordem entre as configurações não muda, mas a
     *   diferença diz se o arquétipo está acima ou abaixo do próprio discente.
     * - **Formato** (o critério principal, `correspondencia_perfis`): a correlação
     *   entre as medidas do discente e os pesos de cada configuração. A pontuação
     *   acima (o **nível**) é a média ponderada e não distingue perfis — um
     *   discente forte em tudo pontua alto em todos —; o formato diz se ele é
     *   relativamente mais forte onde a configuração pesa mais. Intervalo e
     *   separação vêm de sorteios das medidas com a covariância delas.
     * - **Predominante**: pelo formato — a primeira só predomina quando supera a
     *   segunda em ao menos `correspondencia_perfis::CONFIANCA` dos sorteios; senão
     *   a leitura é a **combinação** das que não se separam dela.
     *
     * Configuração arquivada não entra. Leitura para investigação: os arquétipos
     * são hipotéticos e o perfil não é atribuído ao discente.
     *
     * @param array $geral θ geral do discente (`estimar()`)
     * @param array $medidas medida de cada função (`medidas_funcoes()`)
     * @param int $userid discente (semente do sorteio do formato: resultado reprodutível)
     * @return array
     */
    private static function compatibilidade(array $geral, array $medidas, int $userid = 0): array {
        $escalageral = self::escala($geral);
        // Derivada da escala 0–100 e informação de cada função medida.
        $derivada = [];
        $informacao = [];
        $variancias = [];
        foreach ($medidas as $fid => $m) {
            if (!$m['suficiente']) {
                continue;
            }
            $theta = (float) $m['medida']['theta'];
            $p0 = tri::prob($theta, 0.0);
            $derivada[$fid] = 100 * $p0 * (1 - $p0);
            $variancias[$fid] = [];
            foreach ($m['respostas'] as $chave => $r) {
                $p = tri::prob($theta, $r['b']);
                $variancias[$fid][$chave] = $p * (1 - $p);
            }
            $informacao[$fid] = array_sum($variancias[$fid]) + 1 / (self::PRIORI_THETA ** 2);
        }
        $cov = static function (int $j, int $l) use ($medidas, $variancias, $informacao): float {
            if ($j === $l) {
                return (float) $medidas[$j]['medida']['ep'] ** 2;
            }
            $soma = 0.0;
            foreach (array_intersect_key($variancias[$j], $variancias[$l]) as $chave => $vj) {
                $soma += sqrt($vj * $variancias[$l][$chave]);
            }
            return $soma / ($informacao[$j] * $informacao[$l]);
        };

        $configuracoes = [];
        foreach (configuracoes_cognitivas::listar() as $configuracao) {
            if (!empty($configuracao['arquivado'])) {
                continue;
            }
            $total = array_sum(array_column($configuracao['funcoes'], 'peso'));
            $medidos = [];
            $funcoes = [];
            foreach ($configuracao['funcoes'] as $f) {
                $fid = (int) $f['funcaoid'];
                $suficiente = isset($derivada[$fid]);
                $escala = $suficiente ? self::escala($medidas[$fid]['medida']) : null;
                if ($suficiente) {
                    $medidos[$fid] = (float) $f['peso'];
                }
                $funcoes[] = [
                    'funcaoid' => $fid,
                    'title' => $f['title'],
                    'sigla' => $f['sigla'],
                    'peso' => (float) $f['peso'],
                    'parte' => (float) $f['percentual'],
                    'medida' => $escala['medida'] ?? null,
                    'faixa' => $escala ? self::faixa($escala['medida']) : null,
                    'respostas' => count($medidas[$fid]['respostas'] ?? []),
                ];
            }
            $somamedidos = array_sum($medidos);
            $cobertura = $total > 0 ? $somamedidos / $total : 0.0;
            $saida = [
                'id' => (int) $configuracao['id'],
                'title' => $configuracao['title'],
                'sigla' => $configuracao['sigla'],
                'description' => $configuracao['description'],
                'cobertura' => round($cobertura, 3),
                'funcoesmedidas' => count($medidos),
                'valida' => false,
                'motivo' => '',
                'medida' => null,
                'inferior' => null,
                'superior' => null,
                'ep' => null,
                'relativa' => null,
                'funcoes' => $funcoes,
            ];
            if (count($medidos) < configuracoes_cognitivas::MIN_FUNCOES || $cobertura < self::COBERTURA_MIN) {
                $saida['motivo'] = count($medidos) === 0 ? 'sem-medida' : 'cobertura';
                $configuracoes[] = $saida;
                continue;
            }
            // Coeficiente de cada função na pontuação: (peso / soma medida) · derivada da escala.
            $a = [];
            $pontuacao = 0.0;
            foreach ($medidos as $fid => $peso) {
                $a[$fid] = ($peso / $somamedidos) * $derivada[$fid];
                $pontuacao += ($peso / $somamedidos) * 100 * tri::prob((float) $medidas[$fid]['medida']['theta'], 0.0);
            }
            $variancia = 0.0;
            foreach ($a as $j => $aj) {
                foreach ($a as $l => $al) {
                    $variancia += $aj * $al * $cov($j, $l);
                }
            }
            $ep = sqrt(max(0.0, $variancia));
            $saida['valida'] = true;
            $saida['medida'] = round($pontuacao, 1);
            $saida['ep'] = round($ep, 2);
            $saida['inferior'] = round(max(0.0, $pontuacao - self::Z * $ep), 1);
            $saida['superior'] = round(min(100.0, $pontuacao + self::Z * $ep), 1);
            $saida['relativa'] = $escalageral ? round($pontuacao - $escalageral['medida'], 1) : null;
            $saida['_pontuacao'] = $pontuacao;
            $configuracoes[] = $saida;
        }

        // Formato (o principal): a correlação entre as medidas do discente e os pesos
        // de cada configuração, com a incerteza sorteada da covariância das medidas
        // (`correspondencia_perfis`). Só as configurações com cobertura entram.
        $valores = [];
        $covariancia = [];
        foreach (array_keys($derivada) as $j) {
            $valores[$j] = 100 * tri::prob((float) $medidas[$j]['medida']['theta'], 0.0);
            foreach (array_keys($derivada) as $l) {
                $covariancia[$j][$l] = $derivada[$j] * $derivada[$l] * $cov($j, $l);
            }
        }
        $perfis = [];
        foreach ($configuracoes as $c) {
            if ($c['valida']) {
                $perfis[$c['id']] = [];
                foreach ($c['funcoes'] as $f) {
                    $perfis[$c['id']][(int) $f['funcaoid']] = (float) $f['peso'];
                }
            }
        }
        $formato = correspondencia_perfis::formato($valores, $covariancia, $perfis, max(1, $userid));
        $predominante = $formato['predominante'];
        if (!$perfis) {
            $predominante['motivo'] = 'sem-configuracao-valida';
        }

        foreach ($configuracoes as $indice => $c) {
            unset($configuracoes[$indice]['_pontuacao']);
            $configuracoes[$indice]['formato'] = $formato['perfis'][$c['id']]
                ?? ['r' => null, 'inferior' => null, 'superior' => null, 'valido' => false, 'motivo' => $c['motivo']];
            $configuracoes[$indice]['predominante'] = in_array($c['id'], $predominante['ids'], true);
        }
        // Ordem: formato válido primeiro (maior r), depois o nível, depois o Título.
        usort($configuracoes, static function (array $x, array $y): int {
            $rx = $x['formato']['valido'] ? $x['formato']['r'] : -INF;
            $ry = $y['formato']['valido'] ? $y['formato']['r'] : -INF;
            return ($ry <=> $rx) ?: (($y['medida'] ?? -1) <=> ($x['medida'] ?? -1)) ?: strcasecmp($x['title'], $y['title']);
        });
        return [
            'geral' => $escalageral,
            'z' => self::Z,
            'coberturamin' => self::COBERTURA_MIN,
            'minrespostas' => self::MIN_RESPOSTAS,
            'confianca' => correspondencia_perfis::CONFIANCA,
            'sorteios' => correspondencia_perfis::SORTEIOS,
            'caracteristicas' => $formato['caracteristicas'],
            'predominante' => $predominante,
            'configuracoes' => $configuracoes,
        ];
    }

    /**
     * Orientação pedagógica (fase 4): as funções a priorizar e os pontos de apoio.
     *
     * Uma função é **prioridade** quando tem medida suficiente e ao menos um sinal:
     * fica abaixo da habilidade do próprio discente (mapa, com Bonferroni), o
     * intervalo inteiro está na faixa inicial, ou a leitura estado × traço aponta
     * dificuldade prolongada ou momentânea. Para cada uma vão os motivos, as
     * **metodologias indicadas** no cadastro da função e, das condições da aula,
     * as **favoráveis** (metodologia com efeito positivo significativo para este
     * discente) e as **desfavoráveis** (a rever). **Pontos de apoio** são as
     * funções mais desenvolvidas que o próprio discente ou com o intervalo inteiro
     * em consolidado/avançado. É sugestão para o professor, não prescrição.
     *
     * @param array $leituras saída de `ler_funcao()` (categoria e condições)
     * @param array $mapa saída de `mapa()`
     * @return array
     */
    private static function orientacao(array $leituras, array $mapa): array {
        global $DB;
        $porleitura = [];
        foreach ($leituras as $leitura) {
            $porleitura[(int) $leitura['id']] = $leitura;
        }
        $nomes = competencias::nomes_metodologias();
        $indicadas = [];
        foreach ($DB->get_records_select(competencias::TABELA_FUNCAO_COGNITIVA, 'metodologiaids IS NOT NULL', null, '',
                'id, metodologiaids') as $registro) {
            foreach (comum::ids_array($registro->metodologiaids) as $mid) {
                if (isset($nomes[$mid])) {
                    $indicadas[(int) $registro->id][] = ['id' => $mid, 'title' => $nomes[$mid]];
                }
            }
        }
        $prioridades = [];
        $apoios = [];
        foreach ($mapa['funcoes'] as $funcao) {
            if (!$funcao['suficiente'] || !$funcao['escala']) {
                continue;
            }
            $fid = (int) $funcao['id'];
            $leitura = $porleitura[$fid] ?? null;
            $motivos = [];
            if (($funcao['relativo']['classe'] ?? '') === 'desenvolver') {
                $motivos[] = 'abaixo-do-discente';
            }
            if (($funcao['faixa']['superior'] ?? '') === 'inicial') {
                $motivos[] = 'faixa-inicial';
            }
            if ($leitura && in_array($leitura['categoria'], ['prolongada', 'momentanea'], true)) {
                $motivos[] = $leitura['categoria'];
            }
            $base = [
                'funcaoid' => $fid,
                'nome' => $funcao['nome'],
                'sigla' => $funcao['sigla'],
                'medida' => $funcao['escala']['medida'],
                'faixa' => $funcao['faixa']['valor'] ?? null,
            ];
            if ($motivos) {
                $condicoes = $leitura['condicoes'] ?? [];
                $prioridades[] = $base + [
                    'motivos' => $motivos,
                    'metodologias' => $indicadas[$fid] ?? [],
                    'favoraveis' => array_values(array_map(static fn(array $c): array => [
                        'rotulo' => $c['rotulo'], 'efeito' => $c['efeito'],
                    ], array_filter($condicoes, static fn(array $c): bool => $c['favoravel'] && $c['tipo'] === 'metodologia'))),
                    'desfavoraveis' => array_values(array_map(static fn(array $c): array => [
                        'rotulo' => $c['rotulo'], 'tipo' => $c['tipo'], 'efeito' => $c['efeito'],
                    ], array_filter($condicoes, static fn(array $c): bool => $c['desfavoravel']))),
                ];
                continue;
            }
            $forte = ($funcao['relativo']['classe'] ?? '') === 'forte';
            $alta = in_array($funcao['faixa']['inferior'] ?? '', ['consolidado', 'avancado'], true);
            if ($forte || $alta) {
                $apoios[] = $base + ['motivos' => array_values(array_filter([
                    $forte ? 'acima-do-discente' : null,
                    $alta ? 'faixa-alta' : null,
                ]))];
            }
        }
        usort($prioridades, static fn(array $a, array $b): int
            => (count($b['motivos']) <=> count($a['motivos'])) ?: ($a['medida'] <=> $b['medida']));
        usort($apoios, static fn(array $a, array $b): int => $b['medida'] <=> $a['medida']);
        return [
            'prioridades' => $prioridades,
            'apoios' => $apoios,
            'semindicacao' => count(array_filter($prioridades, static fn(array $p): bool => !$p['metodologias'])),
        ];
    }

    /**
     * θ na escala 0–100: chance de acerto num item de dificuldade média (b = 0),
     * com o intervalo de 95%.
     *
     * @param array $medida ['theta','ep','n'] de `estimar()`
     * @return array|null ['medida','inferior','superior']
     */
    private static function escala(array $medida): ?array {
        if ($medida['theta'] === null) {
            return null;
        }
        $theta = (float) $medida['theta'];
        $banda = self::Z * (float) $medida['ep'];
        return [
            'medida' => round(100 * tri::prob($theta, 0.0), 1),
            'inferior' => round(100 * tri::prob($theta - $banda, 0.0), 1),
            'superior' => round(100 * tri::prob($theta + $banda, 0.0), 1),
        ];
    }

    /**
     * Faixa de um valor da escala 0–100 (`FAIXAS`).
     *
     * @param float $valor
     * @return string
     */
    public static function faixa(float $valor): string {
        $saida = array_key_first(self::FAIXAS);
        foreach (self::FAIXAS as $chave => $piso) {
            if ($valor >= $piso) {
                $saida = $chave;
            }
        }
        return (string) $saida;
    }

    /**
     * θ da função semana a semana (segunda a domingo, no fuso do site), só nas
     * semanas com ao menos três respostas.
     *
     * @param array $respostas lista de ['b','x','time']
     * @return array lista de ['data','medida','inferior','superior','respostas']
     */
    private static function evolucao(array $respostas): array {
        $porsemana = [];
        foreach ($respostas as $resposta) {
            $dia = (int) strtotime(date('Y-m-d', $resposta['time']));
            $segunda = (int) strtotime('-' . ((int) date('N', $dia) - 1) . ' day', $dia);
            $porsemana[$segunda][] = $resposta;
        }
        ksort($porsemana);
        $saida = [];
        foreach ($porsemana as $segunda => $lista) {
            $escala = self::escala(self::estimar($lista));
            if ($escala === null) {
                continue;
            }
            $saida[] = ['data' => $segunda, 'respostas' => count($lista)] + $escala;
        }
        return $saida;
    }

    /**
     * Quantil da normal padrão (busca binária sobre `normal()`).
     *
     * @param float $p probabilidade acumulada, entre 0 e 1
     * @return float
     */
    private static function quantil_normal(float $p): float {
        $baixo = -10.0;
        $alto = 10.0;
        for ($passo = 0; $passo < 80; $passo++) {
            $meio = ($baixo + $alto) / 2;
            if (self::normal($meio) < $p) {
                $baixo = $meio;
            } else {
                $alto = $meio;
            }
        }
        return ($baixo + $alto) / 2;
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
