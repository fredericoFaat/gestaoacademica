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
 * Perfil social (Perfil_social_): arquétipo formado por características sociais
 * com pesos (Líder, Articulador, Colaborador…), e a **sugestão** dos perfis mais
 * compatíveis com o discente.
 *
 * - **Cadastro**: Título (o código, editável), sigla, descrição, arquivado e as
 *   **características** (`caracteristicas`, JSON `[{caracteristicaid, peso}]`):
 *   ao menos `MIN_CARACTERISTICAS`, sem repetir, peso > 0 e ≤ `MAX_PESO` com até
 *   duas casas; característica arquivada só fica no perfil que já a tinha.
 *   Excluir a característica a retira dos perfis ({@see remover_caracteristica()}).
 * - **Sugestão** ({@see sugestao()}): as notas das características do discente
 *   vêm das avaliações por formulário (`avaliacoes_formulario`, autoavaliação) e
 *   entram no mesmo motor de **formato** da compatibilidade cognitiva
 *   (`correspondencia_perfis`): correlação entre as notas e os pesos do perfil,
 *   com intervalo por sorteios (margem de cada nota, sem covariância entre
 *   características — vêm de perguntas distintas) e predominância só com
 *   separação. O **nível** é a média ponderada das notas, secundário; a
 *   **cobertura** é a parte do peso com nota suficiente.
 *
 * Os perfis são hipóteses a validar e a sugestão é leitura para o professor:
 * nenhum perfil é atribuído ao discente. Funções cognitivas não entram no perfil
 * social: são medidas pela TRI, outra escala e outra fonte.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class perfis_sociais {
    /** Tabela do perfil social. */
    public const TABELA = 'local_gestaoacademica_perfil_social';
    /** Prefixo do código automático (Perfil_social_ + 4 números). */
    public const PREFIXO = 'Perfil_social_';
    /** Características mínimas de um perfil. */
    public const MIN_CARACTERISTICAS = 2;
    /** Peso máximo de uma característica no perfil. */
    public const MAX_PESO = 100.0;
    /** Parte mínima do peso do perfil com nota para haver sugestão. */
    public const COBERTURA_MIN = 0.5;
    /** Quantil normal do intervalo de 95%. */
    private const Z = 1.96;

    /**
     * Próximo código automático.
     *
     * @return string
     */
    public static function proximo_codigo(): string {
        return comum::proximo_codigo(self::TABELA, self::PREFIXO);
    }

    /**
     * Perfis cadastrados, na ordem do Título, com as características resolvidas.
     *
     * @return array
     */
    public static function listar(): array {
        global $DB;
        $catalogo = self::catalogo();
        return array_values(array_map(static fn(\stdClass $r): array => self::formatar($r, $catalogo),
            $DB->get_records(self::TABELA, null, 'title ASC, id ASC')));
    }

    /**
     * Detalhe somente leitura.
     *
     * @param int $id
     * @return array
     */
    public static function detalhar(int $id): array {
        global $DB;
        if ($id <= 0) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        return self::formatar($DB->get_record(self::TABELA, ['id' => $id], '*', MUST_EXIST), self::catalogo());
    }

    /**
     * Grava o perfil (cadastro novo ou edição). Sem a chave `caracteristicas` a
     * edição preserva as gravadas; Título em branco gera o próximo código no novo.
     *
     * @param array $dados id, title, sigla, description, caracteristicas, arquivado
     * @param int $userid
     * @return int
     */
    public static function salvar(array $dados, int $userid): int {
        global $DB;
        $id = (int) ($dados['id'] ?? 0);
        $codigo = trim((string) ($dados['title'] ?? ''));
        if ($codigo === '') {
            $codigo = $id > 0
                ? (string) $DB->get_field(self::TABELA, 'title', ['id' => $id], MUST_EXIST)
                : self::proximo_codigo();
        }
        $dados['title'] = $codigo;
        $extras = [];
        if (array_key_exists('description', $dados)) {
            $extras['description'] = trim((string) $dados['description']);
        }
        if (array_key_exists('caracteristicas', $dados) || $id === 0) {
            $anteriores = $id > 0 ? array_column(self::decodificar(
                (string) $DB->get_field(self::TABELA, 'caracteristicas', ['id' => $id], MUST_EXIST)), 'caracteristicaid') : [];
            $extras['caracteristicas'] = json_encode(self::normalizar($dados['caracteristicas'] ?? [], $anteriores));
        }
        return comum::salvar_cadastro(self::TABELA, $dados, $userid, '', [
            'sigla' => true,
            'nome_do_codigo' => true,
            'codigo_do_cliente_na_edicao' => true,
            'extras' => $extras,
        ]);
    }

    /**
     * Exclui o perfil. Nenhum outro cadastro o cita: sem cascata.
     *
     * @param int $id
     * @param int $userid
     */
    public static function excluir(int $id, int $userid): void {
        global $DB;
        if ($id <= 0 || !$DB->record_exists(self::TABELA, ['id' => $id])) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $DB->delete_records(self::TABELA, ['id' => $id]);
    }

    /**
     * Retira uma característica excluída de todos os perfis.
     *
     * @param int $caracteristicaid
     */
    public static function remover_caracteristica(int $caracteristicaid): void {
        global $DB;
        foreach ($DB->get_records(self::TABELA, null, '', 'id, caracteristicas') as $registro) {
            $lista = self::decodificar((string) $registro->caracteristicas);
            $restantes = array_values(array_filter($lista,
                static fn(array $c): bool => $c['caracteristicaid'] !== $caracteristicaid));
            if (count($restantes) !== count($lista)) {
                $DB->set_field(self::TABELA, 'caracteristicas', json_encode($restantes), ['id' => $registro->id]);
            }
        }
    }

    /**
     * Valida e normaliza as características com pesos (`[{caracteristicaid, peso}]`).
     *
     * @param mixed $lista
     * @param int[] $anteriores características já gravadas (a arquivada pode ficar)
     * @return array
     */
    public static function normalizar($lista, array $anteriores = []): array {
        global $DB;
        if (!is_array($lista)) {
            throw new \moodle_exception('erro_perfil_social_caracteristicas', 'local_gestaoacademica');
        }
        $saida = [];
        foreach ($lista as $item) {
            $item = (array) $item;
            $cid = (int) ($item['caracteristicaid'] ?? 0);
            $texto = str_replace(',', '.', trim((string) ($item['peso'] ?? '')));
            $peso = $texto === '' ? 1.0 : (is_numeric($texto) ? (float) $texto : -1.0);
            if ($cid <= 0) {
                throw new \moodle_exception('erro_perfil_social_caracteristica_invalida', 'local_gestaoacademica');
            }
            if ($peso <= 0 || $peso > self::MAX_PESO || abs(round($peso, 2) - $peso) > 1e-9) {
                throw new \moodle_exception('erro_perfil_social_peso', 'local_gestaoacademica');
            }
            if (isset($saida[$cid])) {
                throw new \moodle_exception('erro_perfil_social_caracteristica_repetida', 'local_gestaoacademica');
            }
            $saida[$cid] = ['caracteristicaid' => $cid, 'peso' => round($peso, 2)];
        }
        if (count($saida) < self::MIN_CARACTERISTICAS) {
            throw new \moodle_exception('erro_perfil_social_caracteristicas', 'local_gestaoacademica');
        }
        $existentes = $DB->get_records_list(caracteristicas_sociais::TABELA, 'id', array_keys($saida), '', 'id, arquivado');
        foreach (array_keys($saida) as $cid) {
            if (!isset($existentes[$cid])) {
                throw new \moodle_exception('erro_perfil_social_caracteristica_invalida', 'local_gestaoacademica');
            }
            if (!empty($existentes[$cid]->arquivado) && !in_array($cid, array_map('intval', $anteriores), true)) {
                throw new \moodle_exception('erro_perfil_social_caracteristica_arquivada', 'local_gestaoacademica');
            }
        }
        return array_values($saida);
    }

    /**
     * Lê o JSON gravado das características.
     *
     * @param string $json
     * @return array
     */
    public static function decodificar(string $json): array {
        $saida = [];
        foreach (json_decode($json, true) ?: [] as $item) {
            if (is_array($item) && (int) ($item['caracteristicaid'] ?? 0) > 0) {
                $saida[] = ['caracteristicaid' => (int) $item['caracteristicaid'], 'peso' => (float) ($item['peso'] ?? 1)];
            }
        }
        return $saida;
    }

    /**
     * Sugestão dos perfis sociais para o discente, no mesmo formato da
     * compatibilidade cognitiva (`perfil_cognitivo::compatibilidade()`), para a
     * tela usar o mesmo card. Em cada perfil, `funcoes` traz as características
     * (o nome do campo é o da compatibilidade; `funcaoid` = id da característica).
     *
     * @param int $userid discente (semente do sorteio)
     * @param array $avaliacoes saída de `avaliacoes_formulario::por_discente()`
     * @return array
     */
    public static function sugestao(int $userid, array $avaliacoes): array {
        // Notas suficientes das características (as preliminares não entram no formato).
        $notas = [];
        foreach ($avaliacoes['caracteristicas'] ?? [] as $item) {
            if (!empty($item['suficiente'])) {
                $notas[(int) $item['id']] = $item;
            }
        }
        $geral = null;
        if ($notas) {
            $media = array_sum(array_column($notas, 'valor')) / count($notas);
            $ep = sqrt(array_sum(array_map(static fn(array $n): float => $n['ep'] ** 2, $notas))) / count($notas);
            $geral = [
                'medida' => round($media, 1),
                'inferior' => round(max(0.0, $media - self::Z * $ep), 1),
                'superior' => round(min(100.0, $media + self::Z * $ep), 1),
            ];
        }
        $perfisformato = [];
        $configuracoes = [];
        foreach (self::listar() as $perfil) {
            if (!empty($perfil['arquivado'])) {
                continue;
            }
            $total = array_sum(array_column($perfil['caracteristicas'], 'peso'));
            $medidos = [];
            $itens = [];
            foreach ($perfil['caracteristicas'] as $c) {
                $cid = (int) $c['caracteristicaid'];
                $nota = $notas[$cid] ?? null;
                if ($nota) {
                    $medidos[$cid] = (float) $c['peso'];
                }
                $todas = null;
                foreach ($avaliacoes['caracteristicas'] ?? [] as $item) {
                    if ((int) $item['id'] === $cid) {
                        $todas = $item;
                    }
                }
                $itens[] = [
                    'funcaoid' => $cid,
                    'title' => $c['title'],
                    'sigla' => $c['sigla'],
                    'peso' => (float) $c['peso'],
                    'parte' => (float) $c['percentual'],
                    'medida' => $nota['valor'] ?? null,
                    'faixa' => $nota ? perfil_cognitivo::faixa((float) $nota['valor']) : null,
                    'respostas' => (int) ($todas['respostas'] ?? 0),
                ];
            }
            $somamedidos = array_sum($medidos);
            $cobertura = $total > 0 ? $somamedidos / $total : 0.0;
            $saida = [
                'id' => (int) $perfil['id'],
                'title' => $perfil['title'],
                'sigla' => $perfil['sigla'],
                'description' => $perfil['description'],
                'cobertura' => round($cobertura, 3),
                'funcoesmedidas' => count($medidos),
                'valida' => false,
                'motivo' => '',
                'medida' => null,
                'inferior' => null,
                'superior' => null,
                'ep' => null,
                'relativa' => null,
                'funcoes' => $itens,
            ];
            if (count($medidos) < self::MIN_CARACTERISTICAS || $cobertura < self::COBERTURA_MIN) {
                $saida['motivo'] = count($medidos) === 0 ? 'sem-medida' : 'cobertura';
                $configuracoes[] = $saida;
                continue;
            }
            // Nível: média ponderada das notas, com a margem de cada nota.
            $nivel = 0.0;
            $variancia = 0.0;
            foreach ($medidos as $cid => $peso) {
                $nivel += ($peso / $somamedidos) * (float) $notas[$cid]['valor'];
                $variancia += (($peso / $somamedidos) * (float) $notas[$cid]['ep']) ** 2;
            }
            $ep = sqrt($variancia);
            $saida['valida'] = true;
            $saida['medida'] = round($nivel, 1);
            $saida['ep'] = round($ep, 2);
            $saida['inferior'] = round(max(0.0, $nivel - self::Z * $ep), 1);
            $saida['superior'] = round(min(100.0, $nivel + self::Z * $ep), 1);
            $saida['relativa'] = $geral ? round($nivel - $geral['medida'], 1) : null;
            $perfisformato[$saida['id']] = [];
            foreach ($perfil['caracteristicas'] as $c) {
                $perfisformato[$saida['id']][(int) $c['caracteristicaid']] = (float) $c['peso'];
            }
            $configuracoes[] = $saida;
        }

        // Formato: correlação entre as notas e os pesos de cada perfil; as notas vêm
        // de perguntas distintas, então a covariância entre características é zero.
        $valores = [];
        $covariancia = [];
        foreach ($notas as $cid => $nota) {
            $valores[$cid] = (float) $nota['valor'];
            $covariancia[$cid][$cid] = ((float) $nota['ep']) ** 2;
        }
        $formato = correspondencia_perfis::formato($valores, $covariancia, $perfisformato, max(1, $userid));
        $predominante = $formato['predominante'];
        if (!$perfisformato) {
            $predominante['motivo'] = 'sem-configuracao-valida';
        }
        foreach ($configuracoes as $indice => $c) {
            $configuracoes[$indice]['formato'] = $formato['perfis'][$c['id']]
                ?? ['r' => null, 'inferior' => null, 'superior' => null, 'valido' => false, 'motivo' => $c['motivo']];
            $configuracoes[$indice]['predominante'] = in_array($c['id'], $predominante['ids'], true);
        }
        usort($configuracoes, static function (array $x, array $y): int {
            $rx = $x['formato']['valido'] ? $x['formato']['r'] : -INF;
            $ry = $y['formato']['valido'] ? $y['formato']['r'] : -INF;
            return ($ry <=> $rx) ?: (($y['medida'] ?? -1) <=> ($x['medida'] ?? -1)) ?: strcasecmp($x['title'], $y['title']);
        });
        return [
            'geral' => $geral,
            'z' => self::Z,
            'coberturamin' => self::COBERTURA_MIN,
            'minrespostas' => avaliacoes_formulario::MIN_RESPOSTAS,
            'confianca' => correspondencia_perfis::CONFIANCA,
            'sorteios' => correspondencia_perfis::SORTEIOS,
            'caracteristicas' => $formato['caracteristicas'],
            'predominante' => $predominante,
            'configuracoes' => $configuracoes,
        ];
    }

    /**
     * Características sociais por id (Título, sigla e arquivado).
     *
     * @return array<int, \stdClass>
     */
    private static function catalogo(): array {
        global $DB;
        return $DB->get_records(caracteristicas_sociais::TABELA, null, '', 'id, title, sigla, arquivado');
    }

    /**
     * Registro no formato que a tela consome, com a parte de cada peso no total.
     *
     * @param \stdClass $registro
     * @param array<int, \stdClass> $catalogo
     * @return array
     */
    private static function formatar(\stdClass $registro, array $catalogo): array {
        $lista = self::decodificar((string) ($registro->caracteristicas ?? ''));
        $total = array_sum(array_column($lista, 'peso'));
        return [
            'id' => (int) $registro->id,
            'name' => (string) $registro->title,
            'title' => (string) $registro->title,
            'sigla' => (string) ($registro->sigla ?? ''),
            'description' => (string) ($registro->description ?? ''),
            'caracteristicas' => array_map(static function (array $c) use ($catalogo, $total): array {
                $cadastro = $catalogo[$c['caracteristicaid']] ?? null;
                return [
                    'caracteristicaid' => $c['caracteristicaid'],
                    'peso' => $c['peso'],
                    'percentual' => $total > 0 ? round(100 * $c['peso'] / $total, 1) : 0.0,
                    'title' => $cadastro ? (string) $cadastro->title : '',
                    'sigla' => $cadastro ? (string) ($cadastro->sigla ?? '') : '',
                    'arquivado' => $cadastro ? !empty($cadastro->arquivado) : false,
                ];
            }, $lista),
            'timecreated' => (int) $registro->timecreated,
            'timemodified' => (int) $registro->timemodified,
            'arquivado' => !empty($registro->arquivado),
        ];
    }
}
