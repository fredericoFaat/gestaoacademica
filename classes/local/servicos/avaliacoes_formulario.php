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
 * Consolidação das avaliações por formulário do tipo Enquete.
 *
 * Cada pergunta de escala (Likert 5 ou pontuação de 1 a 10) pode se relacionar
 * com o item que avalia — característica social, função cognitiva ou legenda
 * (`enquetes::RELACOES_PERGUNTA`). A relação viaja no snapshot do formulário
 * enviado, então editar a modalidade depois não muda o que já foi respondido.
 *
 * - **Nota da resposta** (0–100): Likert pelo peso (1 → 0, 5 → 100); escala de 1
 *   a 10 por (v − 1) / 9.
 * - **Instrumento**: a modalidade de formulário. Dentro de um instrumento, a nota
 *   do item é a média das respostas; a margem usa o desvio-padrão delas (com um
 *   piso, `DP_MINIMO`, porque poucas respostas iguais não provam precisão).
 * - **Consolidação**: a média das médias dos instrumentos ponderada pelo **peso
 *   do instrumento** da modalidade (`_informe_modalidade_texto.pesoinstrumento`),
 *   com o erro-padrão combinado e o intervalo de 95%.
 *
 * **Quem é avaliado** (por pergunta): a pergunta Likert 5 pode trazer os usuários
 * avaliados como metadado (`avaliadoids`, escolhidos na modalidade e copiados no
 * snapshot). Com avaliados, a resposta de cada destinatário vale para cada um
 * deles — avaliação por pares, ou autoavaliação quando quem responde é um dos
 * avaliados; sem avaliados, vale para quem respondeu (autoavaliação). As duas
 * origens são **instrumentos separados** — a
 * autoavaliação e a avaliação por pares da mesma modalidade não se misturam numa
 * média só —, cada uma com o peso do instrumento. Formulário anônimo não guarda o
 * respondente e fica de fora. Só leitura: nada é gravado.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class avaliacoes_formulario {
    /** Piso do desvio-padrão das notas de um instrumento (escala 0–100). */
    public const DP_MINIMO = 15.0;
    /** Respostas mínimas no item para a nota ser considerada suficiente. */
    public const MIN_RESPOSTAS = 3;
    /** Quantil normal do intervalo de 95%. */
    private const Z = 1.96;

    /** Rótulos dos grupos, na ordem da tela. */
    public const GRUPOS = ['caracteristica' => 'caracteristicas', 'funcao' => 'funcoes', 'legenda' => 'legendas'];

    /**
     * Notas do discente em cada item avaliado pelos formulários que ele respondeu.
     *
     * @param int $userid discente (o respondente)
     * @return array ['caracteristicas' => [...], 'funcoes' => [...], 'legendas' => [...],
     *               'formularios' => int, 'minrespostas' => int]
     */
    public static function por_discente(int $userid): array {
        global $DB;
        $saida = ['caracteristicas' => [], 'funcoes' => [], 'legendas' => [],
            'formularios' => 0, 'minrespostas' => self::MIN_RESPOSTAS];
        if ($userid <= 0) {
            return $saida;
        }
        // As respostas dele (autoavaliação, ou sobre outros nas perguntas com
        // avaliados) e as dos outros nos formulários com avaliados por pergunta; a
        // pergunta a pergunta decide abaixo o que vale para ele.
        $likeavaliados = $DB->sql_like('e.campos', ':avaliadosjson');
        $sql = "SELECT r.id, r.userid, r.respostas, r.timecreated, e.id AS enqueteid, e.title, e.campos,
                       e.informemodalidadetextoid
                  FROM {" . enquetes::TABELA_RESPOSTA . "} r
                  JOIN {" . enquetes::TABELA_ENQUETE . "} e ON e.id = r.enqueteid
                 WHERE e.modalidade = :modalidade AND e.informemodalidadetextoid > 0
                       AND (r.userid = :userid OR $likeavaliados)";
        $respostas = $DB->get_records_sql($sql, [
            'userid' => $userid,
            'avaliadosjson' => '%"avaliadoids":[%',
            'modalidade' => informes::MODALIDADE,
        ]);
        if (!$respostas) {
            return $saida;
        }
        $modalidadeids = array_unique(array_map(static fn($r): int => (int) $r->informemodalidadetextoid, $respostas));
        $instrumentos = $DB->get_records_list(informes::TABELA_MODALIDADE_TEXTO, 'id', $modalidadeids, '',
            'id, title, pesoinstrumento');

        // Notas por item (tipo:id) e por instrumento.
        $notas = [];
        $formularios = [];
        foreach ($respostas as $registro) {
            $informe = (object) ['id' => (int) $registro->enqueteid, 'campos' => $registro->campos];
            $perguntas = informes::perguntas_do_informe($informe);
            $valores = json_decode((string) $registro->respostas, true) ?: [];
            foreach ($perguntas as $indice => $pergunta) {
                $relacao = $pergunta['relacao'] ?? null;
                if (!is_array($relacao)) {
                    continue;
                }
                $avaliadospergunta = comum::ids_array($pergunta['avaliadoids'] ?? []);
                $respondente = (int) $registro->userid;
                if ($avaliadospergunta) {
                    // Pergunta sobre usuários escolhidos: vale para ele só se ele é um deles.
                    if (!in_array($userid, $avaliadospergunta, true)) {
                        continue;
                    }
                    $origem = $respondente === $userid ? 'auto' : 'pares';
                } else {
                    // Sem avaliados, a pergunta é sobre quem respondeu.
                    if ($respondente !== $userid) {
                        continue;
                    }
                    $origem = 'auto';
                }
                $nota = self::nota((string) $pergunta['tipo'], $valores[$indice] ?? null);
                if ($nota === null) {
                    continue;
                }
                $chave = $relacao['tipo'] . ':' . (int) $relacao['id'];
                // Instrumento = modalidade + origem (autoavaliação ou pares).
                $notas[$chave][(int) $registro->informemodalidadetextoid . ':' . $origem][] = $nota;
                $formularios[(int) $registro->enqueteid] = true;
            }
        }
        $saida['formularios'] = count($formularios);
        if (!$notas) {
            return $saida;
        }

        $nomes = self::nomes(array_keys($notas));
        foreach ($notas as $chave => $porinstrumento) {
            [$tipo, $id] = explode(':', $chave);
            if (!isset($nomes[$chave])) {
                // Item excluído depois de respondido: sem rótulo, fica de fora.
                continue;
            }
            $somapesos = 0.0;
            $media = 0.0;
            $lista = [];
            foreach ($porinstrumento as $instrumento => $valores) {
                [$modalidadeid, $origem] = explode(':', (string) $instrumento);
                $modalidadeid = (int) $modalidadeid;
                $peso = max(0.01, (float) ($instrumentos[$modalidadeid]->pesoinstrumento ?? 1));
                $n = count($valores);
                $m = array_sum($valores) / $n;
                $dp = $n > 1
                    ? sqrt(array_sum(array_map(static fn(float $v): float => ($v - $m) ** 2, $valores)) / ($n - 1))
                    : 0.0;
                $lista[] = ['id' => $modalidadeid, 'title' => (string) ($instrumentos[$modalidadeid]->title ?? ''),
                    'origem' => $origem,
                    'peso' => $peso, 'media' => $m, 'respostas' => $n, 'ep' => max($dp, self::DP_MINIMO) / sqrt($n)];
                $somapesos += $peso;
            }
            $variancia = 0.0;
            foreach ($lista as $item) {
                $media += ($item['peso'] / $somapesos) * $item['media'];
                $variancia += (($item['peso'] / $somapesos) * $item['ep']) ** 2;
            }
            $ep = sqrt($variancia);
            $total = array_sum(array_column($lista, 'respostas'));
            $saida[self::GRUPOS[$tipo]][] = $nomes[$chave] + [
                'id' => (int) $id,
                'valor' => round($media, 1),
                'inferior' => round(max(0.0, $media - self::Z * $ep), 1),
                'superior' => round(min(100.0, $media + self::Z * $ep), 1),
                'ep' => round($ep, 2),
                'respostas' => $total,
                'suficiente' => $total >= self::MIN_RESPOSTAS,
                'instrumentos' => array_map(static fn(array $i): array => [
                    'id' => $i['id'], 'title' => $i['title'], 'origem' => $i['origem'], 'peso' => round($i['peso'], 2),
                    'media' => round($i['media'], 1), 'respostas' => $i['respostas'],
                ], $lista),
            ];
        }
        foreach (self::GRUPOS as $grupo) {
            usort($saida[$grupo], static fn(array $a, array $b): int => $b['valor'] <=> $a['valor']);
        }
        return $saida;
    }

    /**
     * Nota 0–100 de uma resposta de escala; null quando vazia ou fora da escala.
     *
     * @param string $tipo tipo da pergunta
     * @param mixed $resposta valor gravado
     * @return float|null
     */
    public static function nota(string $tipo, $resposta): ?float {
        if (!is_scalar($resposta)) {
            return null;
        }
        $texto = trim((string) $resposta);
        if ($texto === '') {
            return null;
        }
        if ($tipo === 'likert5') {
            $peso = enquetes::PESOS_LIKERT[$texto] ?? null;
            return $peso === null ? null : 100 * ($peso - 1) / 4;
        }
        if ($tipo === 'escala10' && in_array($texto, enquetes::ESCALA_10, true)) {
            return 100 * ((int) $texto - 1) / 9;
        }
        return null;
    }

    /**
     * Título, sigla e arquivado de cada item avaliado, uma consulta por tabela.
     *
     * @param string[] $chaves 'tipo:id'
     * @return array<string, array{title: string, sigla: string, arquivado: bool}>
     */
    private static function nomes(array $chaves): array {
        global $DB;
        $portipo = [];
        foreach ($chaves as $chave) {
            [$tipo, $id] = explode(':', $chave);
            $portipo[$tipo][] = (int) $id;
        }
        $saida = [];
        foreach ($portipo as $tipo => $ids) {
            $tabela = enquetes::RELACOES_PERGUNTA[$tipo] ?? null;
            if ($tabela === null) {
                continue;
            }
            foreach ($DB->get_records_list($tabela, 'id', array_unique($ids), '', 'id, title, sigla, arquivado') as $r) {
                $saida[$tipo . ':' . $r->id] = [
                    'title' => (string) $r->title,
                    'sigla' => (string) ($r->sigla ?? ''),
                    'arquivado' => !empty($r->arquivado),
                ];
            }
        }
        return $saida;
    }
}
