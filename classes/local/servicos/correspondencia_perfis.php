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
 * Correspondência de **formato** entre um discente e perfis ponderados.
 *
 * Motor puro, sem banco e independente da fonte das características: recebe o
 * valor de cada característica do discente (escala 0–100), a covariância entre
 * esses valores e, para cada perfil, os pesos das características. Hoje as
 * características são as funções cognitivas medidas pela TRI
 * (`perfil_cognitivo::compatibilidade()`); o mesmo motor serve a características
 * sociais vindas de outro instrumento (por exemplo, um formulário do tipo Enquete
 * com perguntas Likert por característica), bastando entregar valor e covariância.
 *
 * - **Formato**: correlação de Pearson entre os valores do discente e o vetor de
 *   pesos do perfil (peso 0 nas características fora dele), sobre as
 *   características com valor. Mede se o discente é *relativamente* mais forte
 *   onde o perfil pesa mais — independente do nível geral. A média ponderada (o
 *   "nível") não distingue perfis: um discente forte em tudo pontua alto em todos.
 * - **Incerteza**: `SORTEIOS` cenários dos valores pela normal multivariada com a
 *   covariância informada (Cholesky); o intervalo de 95% são os percentis 2,5 e
 *   97,5 da correlação. Semente fixa: o mesmo discente recebe o mesmo resultado.
 * - **Predominante**: o perfil de maior formato só predomina quando supera o
 *   segundo em ao menos `CONFIANCA` dos cenários; senão a leitura é **combinada**
 *   (os que não se separam do primeiro).
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class correspondencia_perfis {
    /** Cenários sorteados para o intervalo e a separação. */
    public const SORTEIOS = 2000;
    /** Proporção de cenários em que o primeiro precisa superar o segundo. */
    public const CONFIANCA = 0.975;
    /** Características com valor mínimas para haver formato. */
    public const MIN_CARACTERISTICAS = 3;

    /**
     * Formato de cada perfil e o predominante.
     *
     * @param array<int, float> $valores característica => valor do discente (0–100)
     * @param array<int, array<int, float>> $covariancia característica => característica => covariância
     * @param array<int, array<int, float>> $perfis perfil => característica => peso (> 0)
     * @param int $semente semente do sorteio (reprodutível)
     * @return array ['perfis' => [perfil => [r, inferior, superior, valido, motivo]],
     *               'predominante' => [tipo, ids, probabilidade, motivo], 'caracteristicas' => int]
     */
    public static function formato(array $valores, array $covariancia, array $perfis, int $semente = 1): array {
        $ids = array_keys($valores);
        $n = count($ids);
        $saida = ['perfis' => [], 'caracteristicas' => $n,
            'predominante' => ['tipo' => 'nenhuma', 'ids' => [], 'probabilidade' => null, 'motivo' => '']];

        // Vetores de peso sobre as características com valor (0 fora do perfil).
        $pesos = [];
        foreach ($perfis as $pid => $mapa) {
            $vetor = array_map(static fn(int $c): float => (float) ($mapa[$c] ?? 0.0), $ids);
            $saida['perfis'][$pid] = ['r' => null, 'inferior' => null, 'superior' => null, 'valido' => false, 'motivo' => ''];
            if ($n < self::MIN_CARACTERISTICAS) {
                $saida['perfis'][$pid]['motivo'] = 'poucas-caracteristicas';
                continue;
            }
            if (self::variancia($vetor) <= 1e-12) {
                // Todas as características medidas com o mesmo peso: não há formato a comparar.
                $saida['perfis'][$pid]['motivo'] = 'sem-contraste';
                continue;
            }
            $pesos[$pid] = $vetor;
        }
        if (!$pesos) {
            $saida['predominante']['motivo'] = 'sem-formato';
            return $saida;
        }

        $base = array_map(static fn(int $c): float => (float) $valores[$c], $ids);
        $pontos = [];
        foreach ($pesos as $pid => $vetor) {
            $pontos[$pid] = self::pearson($base, $vetor);
        }

        // Sorteios dos valores pela normal multivariada (Cholesky com reforço da diagonal).
        $matriz = [];
        foreach ($ids as $i => $ci) {
            foreach ($ids as $j => $cj) {
                $matriz[$i][$j] = (float) ($covariancia[$ci][$cj] ?? 0.0);
            }
        }
        $l = self::cholesky($matriz);
        $estado = $semente ?: 1;
        $amostras = array_fill_keys(array_keys($pesos), []);
        for ($s = 0; $s < self::SORTEIOS; $s++) {
            $z = [];
            for ($i = 0; $i < $n; $i++) {
                $z[$i] = self::normal($estado);
            }
            $sorteio = [];
            for ($i = 0; $i < $n; $i++) {
                $soma = 0.0;
                for ($j = 0; $j <= $i; $j++) {
                    $soma += $l[$i][$j] * $z[$j];
                }
                $sorteio[$i] = $base[$i] + $soma;
            }
            foreach ($pesos as $pid => $vetor) {
                $amostras[$pid][$s] = self::pearson($sorteio, $vetor);
            }
        }
        foreach ($pesos as $pid => $vetor) {
            $ordenadas = $amostras[$pid];
            sort($ordenadas);
            $saida['perfis'][$pid] = [
                'r' => round($pontos[$pid], 3),
                'inferior' => round($ordenadas[(int) floor(0.025 * (self::SORTEIOS - 1))], 3),
                'superior' => round($ordenadas[(int) ceil(0.975 * (self::SORTEIOS - 1))], 3),
                'valido' => true,
                'motivo' => '',
            ];
        }

        // Predominante: o primeiro precisa superar cada outro em CONFIANCA dos cenários.
        $ordem = array_keys($pontos);
        usort($ordem, static fn($a, $b): int => $pontos[$b] <=> $pontos[$a]);
        if (count($ordem) === 1) {
            $saida['predominante'] = ['tipo' => 'nenhuma', 'ids' => [], 'probabilidade' => null,
                'motivo' => 'um-perfil'];
            return $saida;
        }
        $primeiro = $ordem[0];
        $grupo = [$primeiro];
        $psegundo = null;
        foreach (array_slice($ordem, 1) as $indice => $outro) {
            $vitorias = 0;
            for ($s = 0; $s < self::SORTEIOS; $s++) {
                if ($amostras[$primeiro][$s] > $amostras[$outro][$s]) {
                    $vitorias++;
                }
            }
            $p = $vitorias / self::SORTEIOS;
            if ($indice === 0) {
                $psegundo = round($p, 3);
            }
            if ($p < self::CONFIANCA) {
                $grupo[] = $outro;
            }
        }
        $saida['predominante'] = [
            'tipo' => count($grupo) === 1 ? 'unica' : 'combinada',
            'ids' => $grupo,
            'probabilidade' => $psegundo,
            'motivo' => '',
        ];
        return $saida;
    }

    /**
     * Correlação de Pearson entre dois vetores (0 quando um deles é constante).
     *
     * @param float[] $x
     * @param float[] $y
     * @return float
     */
    public static function pearson(array $x, array $y): float {
        $n = count($x);
        $mx = array_sum($x) / $n;
        $my = array_sum($y) / $n;
        $sxy = 0.0;
        $sxx = 0.0;
        $syy = 0.0;
        for ($i = 0; $i < $n; $i++) {
            $dx = $x[$i] - $mx;
            $dy = $y[$i] - $my;
            $sxy += $dx * $dy;
            $sxx += $dx * $dx;
            $syy += $dy * $dy;
        }
        return ($sxx <= 0 || $syy <= 0) ? 0.0 : $sxy / sqrt($sxx * $syy);
    }

    /**
     * Variância populacional.
     *
     * @param float[] $x
     * @return float
     */
    private static function variancia(array $x): float {
        $m = array_sum($x) / count($x);
        return array_sum(array_map(static fn(float $v): float => ($v - $m) ** 2, $x)) / count($x);
    }

    /**
     * Decomposição de Cholesky (triangular inferior). A diagonal recebe um reforço
     * mínimo quando a matriz não é estritamente positiva (covariâncias estimadas).
     *
     * @param array<int, array<int, float>> $a
     * @return array<int, array<int, float>>
     */
    private static function cholesky(array $a): array {
        $n = count($a);
        $l = array_fill(0, $n, array_fill(0, $n, 0.0));
        for ($i = 0; $i < $n; $i++) {
            for ($j = 0; $j <= $i; $j++) {
                $soma = $a[$i][$j];
                for ($k = 0; $k < $j; $k++) {
                    $soma -= $l[$i][$k] * $l[$j][$k];
                }
                if ($i === $j) {
                    $l[$i][$j] = sqrt(max($soma, 1e-9));
                } else {
                    $l[$i][$j] = $l[$j][$j] > 0 ? $soma / $l[$j][$j] : 0.0;
                }
            }
        }
        return $l;
    }

    /**
     * Normal padrão (Box-Muller) sobre um gerador próprio (xorshift), para não
     * mexer no estado global do `mt_rand`.
     *
     * @param int $estado estado do gerador (atualizado)
     * @return float
     */
    private static function normal(int &$estado): float {
        $u1 = max(1e-12, self::uniforme($estado));
        $u2 = self::uniforme($estado);
        return sqrt(-2 * log($u1)) * cos(2 * M_PI * $u2);
    }

    /**
     * Uniforme em (0, 1) por xorshift de 32 bits.
     *
     * @param int $estado
     * @return float
     */
    private static function uniforme(int &$estado): float {
        $x = $estado & 0xFFFFFFFF;
        $x ^= ($x << 13) & 0xFFFFFFFF;
        $x ^= ($x >> 17);
        $x ^= ($x << 5) & 0xFFFFFFFF;
        $estado = $x & 0xFFFFFFFF ?: 1;
        return $estado / 4294967296.0;
    }
}
