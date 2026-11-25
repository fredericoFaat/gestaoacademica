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
 * Teoria de Resposta ao Item: montagem da matriz pessoa × item.
 *
 * A TRI é uma camada de leitura sobre o que o plugin já tem: as tentativas
 * finalizadas de questionário (`tentativas`) e a classificação dos itens
 * (`classificador`). Esta classe não fala com as tabelas do Moodle diretamente
 * — a regra de "tentativa concluída" continua sendo uma só, em `tentativas`,
 * e é de lá que saem as tentativas e as questões.
 *
 * O que é decidido aqui:
 *
 * - **uma tentativa por estudante e questionário**: a mais recente. Duas
 *   tentativas do mesmo questionário são medidas repetidas da mesma pessoa, e
 *   misturá-las na matriz quebraria a independência local (e a chave única de
 *   `_tri_pessoa`, que é `userid + quizid + modelo`);
 * - **dicotomização** no corte de 50% da fração da questão, para o modelo
 *   Rasch. Questão sem pontuação (`maxmark <= 0`) não entra;
 * - **resposta ausente é `null`, não `0`**: o estudante que não respondeu a
 *   questão não é tratado como quem errou — a calibração descarta a célula e
 *   não é enviesada por item que só parte da turma respondeu.
 *
 * A estimativa (calibração de `b` e de θ) é etapa seguinte: ela consome o
 * retorno desta matriz e grava em `_tri_item` / `_tri_pessoa`.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class tri {
    /** Tabela dos parâmetros do item, por questão/questionário/modelo. */
    public const TABELA_ITEM = 'local_gestaoacademica_tri_item';

    /** Tabela da habilidade estimada, por respondente/questionário/modelo. */
    public const TABELA_PESSOA = 'local_gestaoacademica_tri_pessoa';

    /**
     * Tabela da habilidade estimada **por tentativa** (a medida repetida).
     *
     * `_tri_pessoa` é a foto da calibração: uma linha por estudante e
     * questionário, sempre a tentativa mais recente. Esta tabela é o outro
     * recorte — cada tentativa concluída com o seu θ, estimado com o `b` já
     * calibrado. É dela que sai a trajetória do painel cognitivo.
     */
    public const TABELA_MEDIDA = 'local_gestaoacademica_tri_medida';

    /** Entidade da trilha de auditoria (AGENTS.md §10). */
    public const ENTIDADE = 'tri';

    /** Modelo desta etapa: Rasch (1PL), com a discriminação fixa em 1. */
    public const MODELO = 'rasch';

    /** Corte de dicotomização: fração >= 0,5 conta como acerto. */
    public const CORTE = 0.5;

    /** Teto de ciclos da calibração conjunta. */
    public const MAX_ITERACOES = 100;

    /** Critério de convergência (maior passo de b ou de θ no ciclo). */
    public const TOLERANCIA = 1e-4;

    /**
     * Respostas válidas mínimas por item.
     *
     * Item respondido por pouca gente recebe dificuldade instável; abaixo deste
     * número ele fica fora da calibração (e a tela avisa), em vez de entrar com b
     * praticamente arbitrário.
     */
    public const MIN_RESPOSTAS = 10;

    /** Itens válidos mínimos para a calibração identificar b e θ. */
    public const MIN_ITENS = 2;

    /** Respondentes válidos mínimos para a calibração identificar b e θ. */
    public const MIN_PESSOAS = 2;

    /**
     * Tentativas por bloco na gravação das medidas.
     *
     * As questões de cada bloco saem numa consulta só; carregar as tentativas
     * de um site inteiro de uma vez estouraria a lista de parâmetros do IN.
     */
    public const LOTE_MEDIDAS = 200;

    /**
     * Matriz pessoa × item das tentativas finalizadas.
     *
     * O teto de tentativas é aplicado **depois** da escolha da mais recente por
     * estudante e questionário: cortar na consulta pegaria as tentativas mais
     * antigas (a consulta ordena por data de início) e o estudante entraria na
     * matriz com a medida errada. Para calibrar, deixe `$limite = 0` e restrinja
     * o conjunto por questionário ou por curso.
     *
     * @param int[] $quizids questionários do Moodle; vazio = todos
     * @param int[] $courseids cursos do Moodle; vazio = todos
     * @param int[] $questionids questões a manter; vazio = todas as respondidas
     * @param int $limite máximo de estudantes/questionários na matriz; 0 = sem teto
     * @return array{
     *   pessoas: array<int, array{userid:int, nome:string, attemptid:int, quizid:int,
     *       quiz:string, courseid:int, curso:string, inicio:int, timeconcluida:int,
     *       respondidos:int}>,
     *   itens: array<int, array{questionid:int, nome:string, respostas:int}>,
     *   matriz: array<int, array<int, int|null>>,
     *   n_pessoas: int,
     *   n_itens: int,
     *   n_respostas: int
     * }
     */
    public static function matriz(
        array $quizids = [],
        array $courseids = [],
        array $questionids = [],
        int $limite = 0
    ): array {
        $tentativas = self::mais_recentes($quizids, $courseids);
        if ($limite > 0) {
            $tentativas = array_slice($tentativas, 0, $limite);
        }
        if (!$tentativas) {
            return self::vazia();
        }

        $questoes = tentativas::questoes(array_column($tentativas, 'uid'));
        $filtro = array_flip(comum::ids_array($questionids));

        // Colunas: as questões efetivamente respondidas nas tentativas
        // escolhidas, em ordem de id — a matriz sai igual a cada chamada, o que
        // permite comparar duas calibrações.
        $nomes = [];
        $poruid = [];
        foreach ($questoes as $questao) {
            $questionid = (int) $questao['questionid'];
            if ($filtro && !isset($filtro[$questionid])) {
                continue;
            }
            $nomes[$questionid] = (string) $questao['questionname'];
            $poruid[(int) $questao['uid']][] = $questao;
        }
        ksort($nomes);

        $itens = [];
        $colunas = [];
        foreach ($nomes as $questionid => $nome) {
            $colunas[(int) $questionid] = count($itens);
            $itens[] = [
                'questionid' => (int) $questionid,
                'nome' => $nome,
                'respostas' => 0,
            ];
        }
        if (!$itens) {
            return self::vazia();
        }

        $nomesusuarios = usuarios::nomes_por_ids(array_column($tentativas, 'userid'));

        $pessoas = [];
        $matriz = [];
        $respostas = 0;
        foreach (array_values($tentativas) as $indice => $tentativa) {
            $userid = (int) $tentativa['userid'];
            $pessoas[] = [
                'userid' => $userid,
                'nome' => (string) ($nomesusuarios[$userid] ?? ''),
                'attemptid' => (int) $tentativa['id'],
                'quizid' => (int) $tentativa['quizid'],
                'quiz' => (string) $tentativa['quiz'],
                'courseid' => (int) $tentativa['courseid'],
                'curso' => (string) $tentativa['curso'],
                'inicio' => (int) $tentativa['inicio'],
                'timeconcluida' => (int) $tentativa['timeconcluida'],
                // Preenchido no laço abaixo, junto com a linha da matriz.
                'respondidos' => 0,
            ];
            $matriz[$indice] = array_fill(0, count($itens), null);

            foreach ($poruid[(int) $tentativa['uid']] ?? [] as $questao) {
                $coluna = $colunas[(int) $questao['questionid']] ?? null;
                if ($coluna === null) {
                    continue;
                }
                $nota = self::dicotomizar((float) $questao['maxmark'], (float) $questao['ganhos']);
                if ($nota === null) {
                    // Item sem pontuação: não é resposta, é ausência de medida.
                    continue;
                }
                $matriz[$indice][$coluna] = $nota;
                $itens[$coluna]['respostas']++;
                $pessoas[$indice]['respondidos']++;
                $respostas++;
            }
        }

        return [
            'pessoas' => $pessoas,
            'itens' => $itens,
            'matriz' => $matriz,
            'n_pessoas' => count($pessoas),
            'n_itens' => count($itens),
            'n_respostas' => $respostas,
        ];
    }

    /**
     * Calibra a dificuldade dos itens (b) e a habilidade dos respondentes (θ).
     *
     * Rasch por estimação conjunta (JMLE) alternada: a cada ciclo as dificuldades
     * são atualizadas com os θ vigentes, `b` é centrado em zero e os θ são
     * atualizados com as dificuldades novas, até o maior passo ficar abaixo da
     * tolerância ou estourar o teto de ciclos.
     *
     * Saem da calibração — e voltam com `valido = false` — os itens com menos de
     * `MIN_RESPOSTAS` respostas válidas e aqueles com acerto (ou erro) de 100%:
     * esses itens levariam b a ±∞. O mesmo vale para o respondente que acertou
     * tudo ou errou tudo: o θ dele não é identificável.
     *
     * A célula `null` da matriz é ausência de resposta, não erro: ela fica fora
     * da soma de observados e da informação do item.
     *
     * @param array $dados retorno de matriz()
     * @param string $modelo modelo da calibração (só `rasch` nesta etapa)
     * @return array{itens: array, pessoas: array, convergiu: bool, iteracoes: int,
     *   n_itens: int, n_pessoas: int, modelo: string}
     */
    public static function calibrar(array $dados, string $modelo = self::MODELO): array {
        if ($modelo !== self::MODELO) {
            throw new \moodle_exception('erro_tri_modelo', 'local_gestaoacademica');
        }

        $matriz = $dados['matriz'] ?? [];
        $itens = $dados['itens'] ?? [];
        $pessoas = $dados['pessoas'] ?? [];
        $nitens = count($itens);
        $npessoas = count($pessoas);

        if ($npessoas < self::MIN_PESSOAS || $nitens < self::MIN_ITENS) {
            throw new \moodle_exception('erro_tri_amostra', 'local_gestaoacademica');
        }

        // Extremos (acertou ou errou tudo) não têm estimativa finita no Rasch e
        // saem da calibração. A exclusão é **repetida até estabilizar**: tirar o
        // respondente que acertou tudo pode deixar um item com todos os
        // respondentes restantes errando (ou acertando), e esse item vira
        // extremo — sem a segunda passada o b dele disparava (ex.: 19,7 com
        // erro-padrão 0), e tirar o item pode, por sua vez, tornar extremo outro
        // respondente. A amostra mínima do item continua contada sobre todas as
        // respostas: com uma resposta por discente e questionário, excluir um
        // respondente derrubaria o questionário inteiro abaixo do mínimo.
        $itemok = array_fill_keys(array_keys($itens), true);
        $pessoaok = array_fill_keys(array_keys($pessoas), true);
        do {
            $mudou = false;
            // Itens válidos: amostra mínima e, entre os respondentes válidos,
            // acertos entre 1 e n-1.
            foreach ($itens as $indice => $item) {
                if (!$itemok[$indice]) {
                    continue;
                }
                [, $todas] = self::soma_coluna($matriz, $indice, $npessoas);
                [$soma, $respostas] = self::soma_coluna($matriz, $indice, $npessoas, $pessoaok);
                $valido = $todas >= self::MIN_RESPOSTAS
                    && (int) $item['respostas'] >= self::MIN_RESPOSTAS
                    && $soma > 0
                    && $soma < $respostas;
                if (!$valido) {
                    $itemok[$indice] = false;
                    $mudou = true;
                }
            }
            // Respondentes válidos: acertos entre 1 e n-1 nos itens válidos.
            foreach ($pessoas as $indice => $pessoa) {
                if (!$pessoaok[$indice]) {
                    continue;
                }
                [$soma, $respostas] = self::soma_linha($matriz, $indice, $nitens, $itemok);
                if (!($respostas >= self::MIN_ITENS && $soma > 0 && $soma < $respostas)) {
                    $pessoaok[$indice] = false;
                    $mudou = true;
                }
            }
        } while ($mudou);

        if (
            count(array_filter($itemok)) < self::MIN_ITENS
                || count(array_filter($pessoaok)) < self::MIN_PESSOAS
        ) {
            throw new \moodle_exception('erro_tri_amostra', 'local_gestaoacademica');
        }

        // Inicialização: b = 0 e θ pelo logito da proporção de acertos.
        $b = array_fill(0, $nitens, 0.0);
        $theta = array_fill(0, $npessoas, 0.0);
        foreach ($pessoas as $indice => $pessoa) {
            if (!$pessoaok[$indice]) {
                continue;
            }
            [$soma, $respostas] = self::soma_linha($matriz, $indice, $nitens, $itemok);
            $theta[$indice] = self::logito($soma / $respostas);
        }

        $convergiu = false;
        $iteracoes = 0;
        for ($iteracoes = 1; $iteracoes <= self::MAX_ITERACOES; $iteracoes++) {
            $maiorpasso = 0.0;

            // b dado θ (Newton-Raphson): passo = (esperado - observado) / variância.
            foreach ($itens as $indice => $item) {
                if (!$itemok[$indice]) {
                    continue;
                }
                $observado = 0.0;
                $esperado = 0.0;
                $variancia = 0.0;
                foreach ($pessoas as $p => $ignorado) {
                    if (!$pessoaok[$p] || $matriz[$p][$indice] === null) {
                        continue;
                    }
                    $observado += $matriz[$p][$indice];
                    $probabilidade = self::prob($theta[$p], $b[$indice]);
                    $esperado += $probabilidade;
                    $variancia += $probabilidade * (1 - $probabilidade);
                }
                if ($variancia < 1e-8) {
                    continue;
                }
                $passo = ($esperado - $observado) / $variancia;
                $b[$indice] += $passo;
                $maiorpasso = max($maiorpasso, abs($passo));
            }

            // Centraliza b em zero: sem isso b e θ cresceriam juntos, sem limite.
            $soma = 0.0;
            $validos = 0;
            foreach ($itens as $indice => $item) {
                if ($itemok[$indice]) {
                    $soma += $b[$indice];
                    $validos++;
                }
            }
            if ($validos > 0) {
                $media = $soma / $validos;
                foreach ($itens as $indice => $item) {
                    if ($itemok[$indice]) {
                        $b[$indice] -= $media;
                    }
                }
            }

            // θ dado b: passo = (observado - esperado) / variância.
            foreach ($pessoas as $indice => $pessoa) {
                if (!$pessoaok[$indice]) {
                    continue;
                }
                $observado = 0.0;
                $esperado = 0.0;
                $variancia = 0.0;
                foreach ($itens as $i => $ignorado) {
                    if (!$itemok[$i] || $matriz[$indice][$i] === null) {
                        continue;
                    }
                    $observado += $matriz[$indice][$i];
                    $probabilidade = self::prob($theta[$indice], $b[$i]);
                    $esperado += $probabilidade;
                    $variancia += $probabilidade * (1 - $probabilidade);
                }
                if ($variancia < 1e-8) {
                    continue;
                }
                $passo = ($observado - $esperado) / $variancia;
                $theta[$indice] += $passo;
                $maiorpasso = max($maiorpasso, abs($passo));
            }

            if ($maiorpasso < self::TOLERANCIA) {
                $convergiu = true;
                break;
            }
        }

        // Erro-padrão aproximado: 1 / raiz da informação de Fisher.
        $erroitens = [];
        foreach ($itens as $indice => $item) {
            $erroitens[$indice] = null;
            if (!$itemok[$indice]) {
                continue;
            }
            $informacao = 0.0;
            foreach ($pessoas as $p => $ignorado) {
                if (!$pessoaok[$p] || $matriz[$p][$indice] === null) {
                    continue;
                }
                $probabilidade = self::prob($theta[$p], $b[$indice]);
                $informacao += $probabilidade * (1 - $probabilidade);
            }
            if ($informacao > 1e-8) {
                $erroitens[$indice] = 1.0 / sqrt($informacao);
            }
        }

        $erropessoas = [];
        foreach ($pessoas as $indice => $pessoa) {
            $erropessoas[$indice] = null;
            if (!$pessoaok[$indice]) {
                continue;
            }
            $informacao = 0.0;
            foreach ($itens as $i => $ignorado) {
                if (!$itemok[$i] || $matriz[$indice][$i] === null) {
                    continue;
                }
                $probabilidade = self::prob($theta[$indice], $b[$i]);
                $informacao += $probabilidade * (1 - $probabilidade);
            }
            if ($informacao > 1e-8) {
                $erropessoas[$indice] = 1.0 / sqrt($informacao);
            }
        }

        $saidaitens = [];
        foreach ($itens as $indice => $item) {
            [$soma, $respostas] = self::soma_coluna($matriz, $indice, $npessoas);
            $saidaitens[] = [
                'questionid' => (int) $item['questionid'],
                'nome' => (string) $item['nome'],
                'b' => $itemok[$indice] ? round($b[$indice], 4) : null,
                'erropadrao' => $erroitens[$indice] === null ? null : round($erroitens[$indice], 4),
                'respostas' => $respostas,
                'p' => $respostas > 0 ? round($soma / $respostas, 4) : null,
                'valido' => $itemok[$indice],
            ];
        }

        $saidapessoas = [];
        foreach ($pessoas as $indice => $pessoa) {
            [$soma, $respostas] = self::soma_linha($matriz, $indice, $nitens, $itemok);
            $saidapessoas[] = [
                'userid' => (int) $pessoa['userid'],
                'nome' => (string) $pessoa['nome'],
                'attemptid' => (int) ($pessoa['attemptid'] ?? 0),
                'quizid' => (int) ($pessoa['quizid'] ?? 0),
                'quiz' => (string) ($pessoa['quiz'] ?? ''),
                'theta' => $pessoaok[$indice] ? round($theta[$indice], 4) : null,
                'erropadrao' => $erropessoas[$indice] === null ? null : round($erropessoas[$indice], 4),
                'respondidos' => $respostas,
                'p' => $respostas > 0 ? round($soma / $respostas, 4) : null,
                'valido' => $pessoaok[$indice],
            ];
        }

        return [
            'itens' => $saidaitens,
            'pessoas' => $saidapessoas,
            'convergiu' => $convergiu,
            'iteracoes' => $iteracoes,
            'n_itens' => count(array_filter($itemok)),
            'n_pessoas' => count(array_filter($pessoaok)),
            'modelo' => $modelo,
        ];
    }

    /**
     * Estima θ de um respondente com os parâmetros já calibrados.
     *
     * É a mesma Newton-Raphson da calibração, com b fixo: serve para dar θ a
     * quem respondeu depois da calibração, sem recalibrar os itens.
     *
     * @param array<int, int> $respostas questionid => 1|0
     * @param array<int, array> $parametros retorno de parametros(), indexado por questionid
     * @return array{theta: float|null, erropadrao: float|null, itens: int, p: float|null}
     */
    public static function estimar_theta(array $respostas, array $parametros): array {
        $itens = [];
        $acertos = 0.0;
        foreach ($respostas as $questionid => $acerto) {
            $parametro = $parametros[(int) $questionid] ?? null;
            if ($parametro === null || $parametro['b'] === null) {
                continue;
            }
            $itens[] = (float) $parametro['b'];
            $acertos += (int) $acerto === 1 ? 1 : 0;
        }

        $total = count($itens);
        if ($total === 0 || $acertos <= 0 || $acertos >= $total) {
            // Sem itens calibrados ou resultado extremo: θ não é identificável.
            return ['theta' => null, 'erropadrao' => null, 'itens' => $total, 'p' => null];
        }

        $theta = self::logito($acertos / $total);
        for ($iteracao = 1; $iteracao <= self::MAX_ITERACOES; $iteracao++) {
            $esperado = 0.0;
            $variancia = 0.0;
            foreach ($itens as $b) {
                $probabilidade = self::prob($theta, $b);
                $esperado += $probabilidade;
                $variancia += $probabilidade * (1 - $probabilidade);
            }
            if ($variancia < 1e-8) {
                break;
            }
            $passo = ($acertos - $esperado) / $variancia;
            $theta += $passo;
            if (abs($passo) < self::TOLERANCIA) {
                break;
            }
        }

        $informacao = 0.0;
        foreach ($itens as $b) {
            $probabilidade = self::prob($theta, $b);
            $informacao += $probabilidade * (1 - $probabilidade);
        }

        return [
            'theta' => round($theta, 4),
            'erropadrao' => $informacao > 1e-8 ? round(1.0 / sqrt($informacao), 4) : null,
            'itens' => $total,
            'p' => round($acertos / $total, 4),
        ];
    }

    /**
     * Grava os parâmetros do item e as habilidades estimadas.
     *
     * A trilha de auditoria **não** é gravada aqui (AGENTS.md §10): quem audita é a
     * ação da API, uma linha por calibração, depois da gravação. Daqui saem só as
     * linhas de `_tri_item` e `_tri_pessoa`, na mesma transação.
     *
     * @param array $resultado retorno de calibrar()
     * @param int $quizid questionário da calibração; 0 = conjunto global
     * @param int $userid usuário que calibrou
     * @return array{itens: int, pessoas: int}
     */
    public static function salvar(array $resultado, int $quizid, int $userid): array {
        global $DB;

        $agora = time();
        $totalitens = 0;
        $totalpessoas = 0;

        $transacao = $DB->start_delegated_transaction();

        foreach ($resultado['itens'] ?? [] as $item) {
            if (empty($item['valido']) || $item['b'] === null) {
                // O item ficou fora desta calibração (extremo ou amostra pequena):
                // o parâmetro de uma calibração anterior no mesmo âmbito sai, senão
                // o perfil cognitivo continuaria lendo um b que já não vale.
                $DB->delete_records(self::TABELA_ITEM, [
                    'questionid' => (int) $item['questionid'],
                    'quizid' => $quizid,
                    'modelo' => self::MODELO,
                ]);
                continue;
            }
            $registro = (object) [
                'questionid' => (int) $item['questionid'],
                'quizid' => $quizid,
                'modelo' => self::MODELO,
                // Rasch: discriminação 1 e acerto casual 0 por definição.
                'a' => 1,
                'b' => $item['b'],
                'c' => 0,
                'respostas' => (int) $item['respostas'],
                'erropadrao' => $item['erropadrao'],
                'calibradoem' => $agora,
                'usermodified' => $userid,
                'timemodified' => $agora,
            ];
            $existente = $DB->get_record(self::TABELA_ITEM, [
                'questionid' => $registro->questionid,
                'quizid' => $quizid,
                'modelo' => self::MODELO,
            ], 'id');
            if ($existente) {
                $registro->id = $existente->id;
                $DB->update_record(self::TABELA_ITEM, $registro);
            } else {
                $registro->timecreated = $agora;
                $DB->insert_record(self::TABELA_ITEM, $registro);
            }
            $totalitens++;
        }

        foreach ($resultado['pessoas'] ?? [] as $pessoa) {
            if (empty($pessoa['valido']) || $pessoa['theta'] === null || (int) $pessoa['userid'] <= 0) {
                continue;
            }
            $registro = (object) [
                'userid' => (int) $pessoa['userid'],
                'quizid' => $quizid,
                'attemptid' => (int) ($pessoa['attemptid'] ?? 0),
                'modelo' => self::MODELO,
                'theta' => $pessoa['theta'],
                'erropadrao' => $pessoa['erropadrao'],
                'nitens' => (int) ($pessoa['respondidos'] ?? 0),
                'calibradoem' => $agora,
                'usermodified' => $userid,
                'timemodified' => $agora,
            ];
            $existente = $DB->get_record(self::TABELA_PESSOA, [
                'userid' => $registro->userid,
                'quizid' => $quizid,
                'modelo' => self::MODELO,
            ], 'id');
            if ($existente) {
                $registro->id = $existente->id;
                $DB->update_record(self::TABELA_PESSOA, $registro);
            } else {
                $registro->timecreated = $agora;
                $DB->insert_record(self::TABELA_PESSOA, $registro);
            }
            $totalpessoas++;
        }

        $transacao->allow_commit();

        return ['itens' => $totalitens, 'pessoas' => $totalpessoas];
    }

    /**
     * Parâmetros gravados dos itens, indexados por questionid.
     *
     * @param int $quizid questionário; 0 = conjunto global
     * @return array<int, array{questionid:int, nome:string, b:float, erropadrao:float|null,
     *   respostas:int, calibradoem:int}>
     */
    public static function parametros(int $quizid = 0): array {
        global $DB;

        $sql = "SELECT ti.id, ti.questionid, ti.b, ti.erropadrao, ti.respostas, ti.calibradoem,
                       q.name AS nome
                  FROM {" . self::TABELA_ITEM . "} ti
             LEFT JOIN {question} q ON q.id = ti.questionid
                 WHERE ti.quizid = :quizid AND ti.modelo = :modelo
              ORDER BY ti.b ASC, ti.questionid ASC";
        $registros = $DB->get_records_sql($sql, ['quizid' => $quizid, 'modelo' => self::MODELO]);

        $saida = [];
        foreach ($registros as $registro) {
            $saida[(int) $registro->questionid] = [
                'questionid' => (int) $registro->questionid,
                'nome' => (string) ($registro->nome ?? ''),
                'b' => (float) $registro->b,
                'erropadrao' => $registro->erropadrao === null ? null : (float) $registro->erropadrao,
                'respostas' => (int) $registro->respostas,
                'calibradoem' => (int) $registro->calibradoem,
            ];
        }
        return $saida;
    }

    /**
     * Habilidades gravadas, da maior para a menor.
     *
     * @param int $quizid questionário; 0 = conjunto global
     * @return array<int, array> lista de ['userid','nome','theta','erropadrao','nitens']
     */
    public static function thetas(int $quizid = 0): array {
        global $DB;

        $sql = "SELECT tp.id, tp.userid, tp.theta, tp.erropadrao, tp.nitens, tp.attemptid, tp.calibradoem,
                       u.firstname, u.lastname, u.firstnamephonetic, u.lastnamephonetic,
                       u.middlename, u.alternatename
                  FROM {" . self::TABELA_PESSOA . "} tp
             LEFT JOIN {user} u ON u.id = tp.userid
                 WHERE tp.quizid = :quizid AND tp.modelo = :modelo
              ORDER BY tp.theta DESC, tp.id ASC";
        $registros = $DB->get_records_sql($sql, ['quizid' => $quizid, 'modelo' => self::MODELO]);

        $saida = [];
        foreach ($registros as $registro) {
            $saida[] = [
                'userid' => (int) $registro->userid,
                'nome' => $registro->firstname === null
                    ? get_string('usuario_removido', 'local_gestaoacademica')
                    : fullname($registro),
                'theta' => (float) $registro->theta,
                'erropadrao' => $registro->erropadrao === null ? null : (float) $registro->erropadrao,
                'nitens' => (int) $registro->nitens,
                'calibradoem' => (int) $registro->calibradoem,
            ];
        }
        return $saida;
    }

    /**
     * Estima θ de **cada** tentativa e grava em `_tri_medida`.
     *
     * A estimativa usa o `b` já calibrado (`parametros()`), na mesma
     * `estimar_theta()` da leitura: não recalibra nada. O âmbito é o do parâmetro
     * que existe — primeiro o do questionário da tentativa, depois o do conjunto
     * global. Sem item calibrado, a tentativa não gera linha e entra em
     * `semtheta`: melhor uma ausência declarada do que um θ sem base.
     *
     * A gravação é idempotente pelo índice único `tentativa_modelo`
     * (`attemptid` + `modelo`): recalibrar atualiza a medida da mesma tentativa,
     * nunca duplica a ocasião.
     *
     * @param int $quizid questionário; 0 = todas as tentativas
     * @param int $userid estudante; 0 = todos
     * @param int $operador usuário que disparou a calibração (usermodified)
     * @return array{tentativas:int, medidas:int, semtheta:int}
     */
    public static function persistir_medidas(int $quizid = 0, int $userid = 0, int $operador = 0): array {
        global $DB;

        $tentativas = tentativas::lote($quizid > 0 ? [$quizid] : [], [], $userid > 0 ? [$userid] : [], 0);
        $saida = ['tentativas' => count($tentativas), 'medidas' => 0, 'semtheta' => 0];
        if (!$tentativas) {
            return $saida;
        }

        $global = self::parametros(0);
        $porquiz = [];
        foreach (array_unique(array_column($tentativas, 'quizid')) as $quiz) {
            $porquiz[(int) $quiz] = (int) $quiz === 0 ? [] : self::parametros((int) $quiz);
        }

        // Questões em blocos, uma consulta por bloco (ver LOTE_MEDIDAS).
        $poruid = [];
        foreach (array_chunk(array_values($tentativas), self::LOTE_MEDIDAS) as $bloco) {
            foreach (tentativas::questoes(array_column($bloco, 'uid')) as $questao) {
                $poruid[(int) $questao['uid']][] = $questao;
            }
        }

        $agora = time();
        $transacao = $DB->start_delegated_transaction();

        foreach ($tentativas as $tentativa) {
            $dicot = [];
            foreach ($poruid[(int) $tentativa['uid']] ?? [] as $questao) {
                $maxima = (float) $questao['maxmark'];
                if ($maxima <= 0) {
                    continue;
                }
                $dicot[(int) $questao['questionid']] =
                    ((float) $questao['ganhos'] / $maxima) >= self::CORTE ? 1 : 0;
            }

            $parametros = $porquiz[(int) $tentativa['quizid']] ?? [];
            if (!$parametros) {
                $parametros = $global;
            }
            $estimado = self::estimar_theta($dicot, $parametros);
            if ($estimado['theta'] === null) {
                $saida['semtheta']++;
                continue;
            }

            $registro = (object) [
                'userid' => (int) $tentativa['userid'],
                'quizid' => (int) $tentativa['quizid'],
                'attemptid' => (int) $tentativa['id'],
                'modelo' => self::MODELO,
                'theta' => $estimado['theta'],
                'erropadrao' => $estimado['erropadrao'],
                'nitens' => (int) $estimado['itens'],
                'acertos' => (int) round(((float) $estimado['p']) * (int) $estimado['itens']),
                'timeconcluida' => (int) $tentativa['timeconcluida'],
                'calibradoem' => $agora,
                'usermodified' => $operador,
                'timemodified' => $agora,
            ];
            $existente = $DB->get_record(self::TABELA_MEDIDA, [
                'attemptid' => $registro->attemptid,
                'modelo' => self::MODELO,
            ], 'id');
            if ($existente) {
                $registro->id = $existente->id;
                $DB->update_record(self::TABELA_MEDIDA, $registro);
            } else {
                $registro->timecreated = $agora;
                $DB->insert_record(self::TABELA_MEDIDA, $registro);
            }
            $saida['medidas']++;
        }

        $transacao->allow_commit();

        return $saida;
    }

    /**
     * Medidas gravadas, na ordem da ocasião (a mais antiga primeiro).
     *
     * A série é cronológica de propósito: é ela que mostra trajetória. Quem
     * quer o recorte de uma pessoa passa `$userid`; quem quer o de um
     * questionário passa `$quizid`.
     *
     * @param int $userid estudante; 0 = todos
     * @param int $quizid questionário; 0 = todos
     * @return array lista de ['attemptid','userid','nome','quizid','quiz','curso','theta',
     *   'erropadrao','nitens','acertos','timeconcluida','calibradoem']
     */
    public static function medidas(int $userid = 0, int $quizid = 0): array {
        global $DB;

        $condicoes = ['tm.modelo = :modelo'];
        $params = ['modelo' => self::MODELO];
        if ($userid > 0) {
            $condicoes[] = 'tm.userid = :userid';
            $params['userid'] = $userid;
        }
        if ($quizid > 0) {
            $condicoes[] = 'tm.quizid = :quizid';
            $params['quizid'] = $quizid;
        }

        $sql = "SELECT tm.id, tm.userid, tm.quizid, tm.attemptid, tm.theta, tm.erropadrao,
                       tm.nitens, tm.acertos, tm.timeconcluida, tm.calibradoem,
                       u.firstname, u.lastname, u.firstnamephonetic, u.lastnamephonetic,
                       u.middlename, u.alternatename,
                       q.name AS quiz, c.fullname AS curso
                  FROM {" . self::TABELA_MEDIDA . "} tm
             LEFT JOIN {user} u ON u.id = tm.userid
             LEFT JOIN {quiz} q ON q.id = tm.quizid
             LEFT JOIN {course} c ON c.id = q.course
                 WHERE " . implode(' AND ', $condicoes) . "
              ORDER BY tm.timeconcluida ASC, tm.id ASC";
        $registros = $DB->get_records_sql($sql, $params);

        $saida = [];
        foreach ($registros as $registro) {
            $saida[] = [
                'attemptid' => (int) $registro->attemptid,
                'userid' => (int) $registro->userid,
                'nome' => $registro->firstname === null
                    ? get_string('usuario_removido', 'local_gestaoacademica')
                    : fullname($registro),
                'quizid' => (int) $registro->quizid,
                'quiz' => (string) ($registro->quiz ?? ''),
                'curso' => (string) ($registro->curso ?? ''),
                'theta' => (float) $registro->theta,
                'erropadrao' => $registro->erropadrao === null ? null : (float) $registro->erropadrao,
                'nitens' => (int) $registro->nitens,
                'acertos' => (int) $registro->acertos,
                'timeconcluida' => (int) $registro->timeconcluida,
                'calibradoem' => (int) $registro->calibradoem,
            ];
        }
        return $saida;
    }

    /**
     * Questionários vinculados a alguma avaliação do currículo e com tentativa finalizada.
     *
     * É a lista do seletor da tela. O recorte vem da avaliação do currículo
     * (`_curriculo_avaliacao.quizids`): a TRI mede os itens que já estão numa
     * avaliação da aprendizagem, não qualquer questionário do Moodle com resposta.
     * Questionário sem vínculo não aparece, mesmo tendo tentativas.
     *
     * @return array lista de ['id','name','curso','tentativas']
     */
    public static function questionarios(): array {
        global $DB;

        $quizids = self::quizzes_avaliados();
        if (!$quizids) {
            return [];
        }

        [$insql, $params] = $DB->get_in_or_equal($quizids, SQL_PARAMS_NAMED, 'quiz');
        $params['estado'] = 'finished';
        $sql = "SELECT q.id, q.name, c.fullname AS curso, COUNT(qa.id) AS tentativas
                  FROM {quiz_attempts} qa
                  JOIN {quiz} q ON q.id = qa.quiz
                  JOIN {course} c ON c.id = q.course
                 WHERE qa.state = :estado
                   AND q.id $insql
              GROUP BY q.id, q.name, c.fullname
              ORDER BY q.name ASC";
        $registros = $DB->get_records_sql($sql, $params);

        $saida = [];
        foreach ($registros as $registro) {
            $saida[] = [
                'id' => (int) $registro->id,
                'name' => (string) $registro->name,
                'curso' => (string) $registro->curso,
                'tentativas' => (int) $registro->tentativas,
            ];
        }
        return $saida;
    }

    /**
     * Questionários citados pelas avaliações do currículo, em uma consulta.
     *
     * A lista `quizids` de cada avaliação é JSON em coluna de texto (§16), então
     * a união sai em PHP — não há tabela de vínculo por questão para juntar.
     *
     * @return int[]
     */
    private static function quizzes_avaliados(): array {
        global $DB;

        $quizids = [];
        $avaliacoes = $DB->get_records(curriculos::TABELA_AVALIACAO, null, '', 'id, quizids');
        foreach ($avaliacoes as $avaliacao) {
            foreach (comum::ids_array($avaliacao->quizids) as $quizid) {
                $quizids[$quizid] = $quizid;
            }
        }
        return array_values($quizids);
    }

    /**
     * Probabilidade de acerto no modelo Rasch.
     *
     * @param float $theta habilidade
     * @param float $b dificuldade do item
     * @return float
     */
    public static function prob(float $theta, float $b): float {
        $expoente = $theta - $b;
        // Evita estouro de exp() nas pontas da escala.
        if ($expoente > 20) {
            return 1.0;
        }
        if ($expoente < -20) {
            return 0.0;
        }
        return 1.0 / (1.0 + exp(-$expoente));
    }

    /**
     * Logito de uma proporção, presa ao intervalo (0,1).
     *
     * @param float $proporcao
     * @return float
     */
    private static function logito(float $proporcao): float {
        $proporcao = max(0.01, min(0.99, $proporcao));
        return log($proporcao / (1 - $proporcao));
    }

    /**
     * Soma e quantidade de respostas válidas de uma coluna (item).
     *
     * @param array $matriz
     * @param int $coluna índice do item
     * @param int $pessoas total de linhas
     * @param array|null $pessoaok índice => válido; com ele, conta só os respondentes válidos
     * @return array{0: float, 1: int}
     */
    private static function soma_coluna(array $matriz, int $coluna, int $pessoas, ?array $pessoaok = null): array {
        $soma = 0.0;
        $respostas = 0;
        for ($linha = 0; $linha < $pessoas; $linha++) {
            // Com o filtro, só os respondentes ainda válidos na calibração.
            if ($pessoaok !== null && empty($pessoaok[$linha])) {
                continue;
            }
            if (!isset($matriz[$linha][$coluna]) || $matriz[$linha][$coluna] === null) {
                continue;
            }
            $soma += $matriz[$linha][$coluna];
            $respostas++;
        }
        return [$soma, $respostas];
    }

    /**
     * Soma e quantidade de respostas válidas de uma linha (respondente).
     *
     * @param array $matriz
     * @param int $linha índice do respondente
     * @param int $itens total de colunas
     * @param bool[] $itemok itens válidos para a calibração
     * @return array{0: float, 1: int}
     */
    private static function soma_linha(array $matriz, int $linha, int $itens, array $itemok): array {
        $soma = 0.0;
        $respostas = 0;
        for ($coluna = 0; $coluna < $itens; $coluna++) {
            if (empty($itemok[$coluna])) {
                continue;
            }
            if (!isset($matriz[$linha][$coluna]) || $matriz[$linha][$coluna] === null) {
                continue;
            }
            $soma += $matriz[$linha][$coluna];
            $respostas++;
        }
        return [$soma, $respostas];
    }

    /**
     * Tentativas que entram na matriz: a mais recente por estudante e questionário.
     *
     * A seleção usa a data de conclusão da tentativa (a mesma de
     * `tentativas::lote()`), com a data de início e o id como desempate — duas
     * tentativas concluídas no mesmo segundo não ficam na ordem do banco.
     *
     * @param int[] $quizids questionários; vazio = todos
     * @param int[] $courseids cursos; vazio = todos
     * @return array lista ordenada por estudante e questionário
     */
    private static function mais_recentes(array $quizids, array $courseids): array {
        $tentativas = tentativas::lote($quizids, $courseids);

        $recentes = [];
        foreach ($tentativas as $tentativa) {
            $chave = (int) $tentativa['userid'] . ':' . (int) $tentativa['quizid'];
            if (!isset($recentes[$chave]) || self::posterior($tentativa, $recentes[$chave])) {
                $recentes[$chave] = $tentativa;
            }
        }

        // Ordem estável (estudante e depois questionário), sem depender da ordem
        // em que o banco devolveu as tentativas.
        uasort($recentes, static function (array $a, array $b): int {
            return [(int) $a['userid'], (int) $a['quizid']] <=> [(int) $b['userid'], (int) $b['quizid']];
        });
        return array_values($recentes);
    }

    /**
     * Indica se a tentativa candidata é posterior à que está na matriz.
     *
     * @param array $candidata linha de tentativas::lote()
     * @param array $atual linha de tentativas::lote()
     * @return bool
     */
    private static function posterior(array $candidata, array $atual): bool {
        if ((int) $candidata['timeconcluida'] !== (int) $atual['timeconcluida']) {
            return (int) $candidata['timeconcluida'] > (int) $atual['timeconcluida'];
        }
        if ((int) $candidata['inicio'] !== (int) $atual['inicio']) {
            return (int) $candidata['inicio'] > (int) $atual['inicio'];
        }
        return (int) $candidata['id'] > (int) $atual['id'];
    }

    /**
     * Converte a nota da questão em acerto (1) ou erro (0).
     *
     * `ganhos` já vem multiplicado pelo `maxmark` em `tentativas::questoes()`,
     * então a fração é a razão entre os dois. Questão sem pontuação devolve
     * `null`: não há acerto a medir.
     *
     * @param float $maxmark pontuação máxima da questão na tentativa
     * @param float $ganhos pontuação obtida
     * @return int|null 1, 0 ou null quando não há medida
     */
    private static function dicotomizar(float $maxmark, float $ganhos): ?int {
        if ($maxmark <= 0) {
            return null;
        }
        return ($ganhos / $maxmark) >= self::CORTE ? 1 : 0;
    }

    /**
     * Matriz vazia, no mesmo formato de matriz().
     *
     * @return array
     */
    private static function vazia(): array {
        return [
            'pessoas' => [],
            'itens' => [],
            'matriz' => [],
            'n_pessoas' => 0,
            'n_itens' => 0,
            'n_respostas' => 0,
        ];
    }
}
