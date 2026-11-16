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

/**
 * Nível de complexidade das unidades didáticas de um curso acadêmico.
 *
 * O cadastro guarda o Título, o curso e a lista **ordenada** das unidades
 * didáticas do curso, cada uma com um nível de 1 a 5. As unidades oferecidas
 * são as dos currículos herdados pelo vínculo do curso (curso → vínculo do
 * curso → currículo → vínculo do currículo → unidade didática).
 *
 * Dentro de cada unidade vão, também ordenadas, as **ementas** dela
 * (`_ementa.unidadecurricularids`) e, dentro de cada ementa, os **conteúdos
 * curriculares** (`_elemento.ementaids`), cada um com nível de 1 a 5 ou 0
 * (ainda sem nível). Tudo no mesmo JSON `itens`:
 * `[{unidadeid, nivel, ementas: [{ementaid, nivel, conteudos: [{conteudoid, nivel}]}]}]`.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_gestaoacademica\local\servicos;

defined('MOODLE_INTERNAL') || die();

/**
 * Porta de leitura e escrita do nível de complexidade.
 */
class niveis_complexidade {
    /** Tabela do cadastro. */
    public const TABELA = 'local_gestaoacademica_nivel_complexidade';
    /** Prefixo do Título automático. */
    public const PREFIXO = 'Nível_de_complexidade_';
    /** Valores aceitos para o nível de cada unidade. */
    public const NIVEIS = [1, 2, 3, 4, 5];
    /** Ementa e conteúdo aceitam também 0: ainda sem nível. */
    public const NIVEIS_OPCIONAIS = [0, 1, 2, 3, 4, 5];

    /**
     * Próximo Título automático.
     *
     * @return string
     */
    public static function proximo_codigo(): string {
        return comum::proximo_codigo(self::TABELA, self::PREFIXO);
    }

    /**
     * Cursos acadêmicos para o seletor.
     *
     * @return array[] id, title, sigla
     */
    public static function cursos(): array {
        global $DB;
        $saida = [];
        foreach ($DB->get_records(cursos::TABELA_CURSO, null, 'title ASC, id ASC', 'id, title, sigla') as $curso) {
            $saida[] = [
                'id' => (int) $curso->id,
                'title' => (string) $curso->title,
                'sigla' => (string) ($curso->sigla ?? ''),
            ];
        }
        return $saida;
    }

    /**
     * Unidades didáticas do curso, por todos os currículos do vínculo dele.
     *
     * Uma consulta por tabela; a unidade que aparece em mais de um currículo
     * entra uma vez. Ordem natural do Título.
     *
     * @param int $cursoid
     * @return array[] id, title, sigla, ementas [{id, title, conteudos}]
     */
    public static function unidades_do_curso(int $cursoid): array {
        global $DB;
        if ($cursoid <= 0) {
            return [];
        }
        $curriculoids = [];
        foreach ($DB->get_records(cursos::TABELA_VINCULO, ['cursoid' => $cursoid], '', 'id, curriculoid') as $vinculo) {
            if ((int) $vinculo->curriculoid > 0) {
                $curriculoids[(int) $vinculo->curriculoid] = true;
            }
        }
        if (!$curriculoids) {
            return [];
        }
        $unidadeids = [];
        $vinculos = $DB->get_records_list(curriculos::TABELA_VINCULO, 'curriculoid', array_keys($curriculoids),
            '', 'id, unidadecurricularid');
        foreach ($vinculos as $vinculo) {
            if ((int) $vinculo->unidadecurricularid > 0) {
                $unidadeids[(int) $vinculo->unidadecurricularid] = true;
            }
        }
        if (!$unidadeids) {
            return [];
        }
        $saida = [];
        foreach ($DB->get_records_list(unidades::TABELA_UNIDADE, 'id', array_keys($unidadeids), '',
                'id, title, sigla') as $unidade) {
            $saida[] = [
                'id' => (int) $unidade->id,
                'title' => (string) $unidade->title,
                'sigla' => (string) ($unidade->sigla ?? ''),
            ];
        }
        usort($saida, static fn(array $a, array $b): int => strnatcasecmp($a['title'], $b['title']));
        // As ementas vêm junto: a tela conta o que está sem nível com a unidade fechada.
        $ementas = self::ementas_das_unidades(array_column($saida, 'id'));
        foreach ($saida as &$unidade) {
            $unidade['ementas'] = $ementas[$unidade['id']] ?? [];
        }
        unset($unidade);
        return $saida;
    }

    /**
     * Ementas da unidade didática, cada uma com os conteúdos curriculares dela.
     *
     * @param int $unidadeid
     * @return array[] id, title, conteudos [{id, title}]
     */
    public static function ementas_da_unidade(int $unidadeid): array {
        return self::ementas_das_unidades([$unidadeid])[$unidadeid] ?? [];
    }

    /**
     * Ementas de várias unidades de uma vez, cada uma com os conteúdos dela.
     *
     * As relações são JSON (`unidadecurricularids` e `ementaids`), então a
     * pertença é conferida em PHP: uma leitura de cada tabela, não uma por
     * unidade. Ordem natural do Título nos dois níveis.
     *
     * @param int[] $unidadeids
     * @return array unidadeid => [{id, title, conteudos: [{id, title}]}]
     */
    public static function ementas_das_unidades(array $unidadeids): array {
        global $DB;
        $alvo = array_fill_keys(array_filter(array_map('intval', $unidadeids), static fn(int $id): bool => $id > 0), true);
        if (!$alvo) {
            return [];
        }
        $ementas = [];
        $porunidade = [];
        foreach ($DB->get_records(unidades::TABELA_EMENTA, null, '', 'id, title, unidadecurricularids') as $ementa) {
            foreach (comum::ids_array($ementa->unidadecurricularids) as $unidadeid) {
                if (isset($alvo[$unidadeid])) {
                    $ementas[(int) $ementa->id] ??= ['id' => (int) $ementa->id, 'title' => (string) $ementa->title,
                        'conteudos' => []];
                    $porunidade[$unidadeid][] = (int) $ementa->id;
                }
            }
        }
        if (!$ementas) {
            return [];
        }
        foreach ($DB->get_records(unidades::TABELA_ELEMENTO, null, '', 'id, title, ementaids') as $elemento) {
            foreach (comum::ids_array($elemento->ementaids) as $ementaid) {
                if (isset($ementas[$ementaid])) {
                    $ementas[$ementaid]['conteudos'][] = ['id' => (int) $elemento->id,
                        'title' => (string) $elemento->title];
                }
            }
        }
        $portitulo = static fn(array $a, array $b): int => strnatcasecmp($a['title'], $b['title']);
        foreach ($ementas as &$ementa) {
            usort($ementa['conteudos'], $portitulo);
        }
        unset($ementa);
        $saida = [];
        foreach ($porunidade as $unidadeid => $ids) {
            $lista = array_map(static fn(int $id): array => $ementas[$id], array_unique($ids));
            usort($lista, $portitulo);
            $saida[$unidadeid] = $lista;
        }
        return $saida;
    }

    /**
     * Itens gravados (JSON), na ordem: [{unidadeid, nivel, ementas}].
     *
     * @param string|null $json
     * @return array[]
     */
    private static function decodificar(?string $json): array {
        $lista = json_decode((string) $json, true);
        if (!is_array($lista)) {
            return [];
        }
        $saida = [];
        foreach ($lista as $item) {
            if (!is_array($item)) {
                continue;
            }
            $unidadeid = (int) ($item['unidadeid'] ?? 0);
            $nivel = (int) ($item['nivel'] ?? 0);
            if ($unidadeid <= 0 || !in_array($nivel, self::NIVEIS, true)) {
                continue;
            }
            $ementas = [];
            foreach ((array) ($item['ementas'] ?? []) as $ementa) {
                $ementaid = (int) ($ementa['ementaid'] ?? 0);
                if ($ementaid <= 0) {
                    continue;
                }
                $conteudos = [];
                foreach ((array) ($ementa['conteudos'] ?? []) as $conteudo) {
                    $conteudoid = (int) ($conteudo['conteudoid'] ?? 0);
                    if ($conteudoid > 0) {
                        $conteudos[] = ['conteudoid' => $conteudoid, 'nivel' => self::nivel_opcional($conteudo)];
                    }
                }
                $ementas[] = ['ementaid' => $ementaid, 'nivel' => self::nivel_opcional($ementa),
                    'conteudos' => $conteudos];
            }
            $saida[] = ['unidadeid' => $unidadeid, 'nivel' => $nivel, 'ementas' => $ementas];
        }
        return $saida;
    }

    /**
     * Nível de ementa/conteúdo lido do JSON: fora de 0..5 vira 0 (sem nível).
     *
     * @param mixed $item
     * @return int
     */
    private static function nivel_opcional($item): int {
        $nivel = is_array($item) ? (int) ($item['nivel'] ?? 0) : 0;
        return in_array($nivel, self::NIVEIS_OPCIONAIS, true) ? $nivel : 0;
    }

    /**
     * Títulos das ementas e dos conteúdos citados nos registros (uma consulta por tabela).
     *
     * @param \stdClass[] $registros
     * @return array [ementas id => título, conteudos id => título]
     */
    private static function titulos_aninhados(array $registros): array {
        global $DB;
        $ementaids = [];
        $conteudoids = [];
        foreach ($registros as $registro) {
            foreach (self::decodificar($registro->itens) as $item) {
                foreach ($item['ementas'] as $ementa) {
                    $ementaids[$ementa['ementaid']] = true;
                    foreach ($ementa['conteudos'] as $conteudo) {
                        $conteudoids[$conteudo['conteudoid']] = true;
                    }
                }
            }
        }
        $ementas = $ementaids
            ? $DB->get_records_list(unidades::TABELA_EMENTA, 'id', array_keys($ementaids), '', 'id, title')
            : [];
        $conteudos = $conteudoids
            ? $DB->get_records_list(unidades::TABELA_ELEMENTO, 'id', array_keys($conteudoids), '', 'id, title')
            : [];
        return [
            array_map(static fn($r) => (string) $r->title, $ementas),
            array_map(static fn($r) => (string) $r->title, $conteudos),
        ];
    }

    /**
     * Registros cadastrados, com o curso e as unidades resolvidos.
     *
     * @return array[]
     */
    public static function listar(): array {
        global $DB;
        $registros = $DB->get_records(self::TABELA, null, 'title ASC, id ASC');
        if (!$registros) {
            return [];
        }
        $cursos = $DB->get_records_menu(cursos::TABELA_CURSO, null, '', 'id, title');
        $unidadeids = [];
        foreach ($registros as $registro) {
            foreach (self::decodificar($registro->itens) as $item) {
                $unidadeids[$item['unidadeid']] = true;
            }
        }
        $unidades = $unidadeids
            ? $DB->get_records_list(unidades::TABELA_UNIDADE, 'id', array_keys($unidadeids), '', 'id, title, sigla')
            : [];
        [$ementas, $conteudos] = self::titulos_aninhados($registros);
        $saida = [];
        foreach ($registros as $registro) {
            $saida[] = self::formatar($registro, $cursos, $unidades, $ementas, $conteudos);
        }
        return $saida;
    }

    /**
     * Um registro, para a edição e o detalhe.
     *
     * @param int $id
     * @return array
     */
    public static function detalhar(int $id): array {
        global $DB;
        $registro = $DB->get_record(self::TABELA, ['id' => $id], '*', IGNORE_MISSING);
        if (!$registro) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $cursos = $DB->get_records_menu(cursos::TABELA_CURSO, ['id' => (int) $registro->cursoid], '', 'id, title');
        $ids = array_column(self::decodificar($registro->itens), 'unidadeid');
        $unidades = $ids ? $DB->get_records_list(unidades::TABELA_UNIDADE, 'id', $ids, '', 'id, title, sigla') : [];
        [$ementas, $conteudos] = self::titulos_aninhados([$registro]);
        return self::formatar($registro, $cursos, $unidades, $ementas, $conteudos);
    }

    /**
     * Forma comum da lista e do detalhe.
     *
     * @param \stdClass $registro
     * @param array $cursos id => título
     * @param array $unidades id => registro da unidade
     * @param array $ementas id => título da ementa
     * @param array $conteudos id => título do conteúdo curricular
     * @return array
     */
    private static function formatar(\stdClass $registro, array $cursos, array $unidades,
            array $ementas = [], array $conteudos = []): array {
        $itens = [];
        foreach (self::decodificar($registro->itens) as $item) {
            $unidade = $unidades[$item['unidadeid']] ?? null;
            if (!$unidade) {
                continue;
            }
            // Ementa ou conteúdo excluído depois da gravação sai da leitura.
            $listaementas = [];
            foreach ($item['ementas'] as $ementa) {
                if (!isset($ementas[$ementa['ementaid']])) {
                    continue;
                }
                $listaconteudos = [];
                foreach ($ementa['conteudos'] as $conteudo) {
                    if (isset($conteudos[$conteudo['conteudoid']])) {
                        $listaconteudos[] = $conteudo + ['title' => $conteudos[$conteudo['conteudoid']]];
                    }
                }
                $listaementas[] = [
                    'ementaid' => $ementa['ementaid'],
                    'nivel' => $ementa['nivel'],
                    'title' => $ementas[$ementa['ementaid']],
                    'conteudos' => $listaconteudos,
                ];
            }
            $itens[] = [
                'unidadeid' => $item['unidadeid'],
                'nivel' => $item['nivel'],
                'title' => (string) $unidade->title,
                'sigla' => (string) ($unidade->sigla ?? ''),
                'ementas' => $listaementas,
            ];
        }
        return [
            'id' => (int) $registro->id,
            'title' => (string) $registro->title,
            'cursoid' => (int) $registro->cursoid,
            'curso' => (string) ($cursos[(int) $registro->cursoid] ?? ''),
            'itens' => $itens,
            'timecreated' => (int) $registro->timecreated,
            'timemodified' => (int) $registro->timemodified,
        ];
    }

    /**
     * Grava o cadastro: Título, curso e a lista ordenada de unidades + nível.
     *
     * Toda unidade enviada precisa ser do curso, aparecer uma vez só e ter nível
     * de 1 a 5. As ementas precisam ser da unidade e os conteúdos da ementa,
     * sem repetição, com nível de 0 (sem nível) a 5. A ordem do payload é a
     * ordem gravada nos três níveis.
     *
     * @param array $dados id, title, cursoid, itens [{unidadeid, nivel, ementas}]
     * @param int $userid
     * @return int id gravado
     */
    public static function salvar(array $dados, int $userid): int {
        global $DB;
        $cursoid = (int) ($dados['cursoid'] ?? 0);
        if ($cursoid <= 0 || !$DB->record_exists(cursos::TABELA_CURSO, ['id' => $cursoid])) {
            throw new \moodle_exception('erro_nivel_complexidade_curso', 'local_gestaoacademica');
        }
        $docurso = self::unidades_do_curso($cursoid);
        $permitidas = array_column($docurso, 'id');
        $ementasdocurso = array_column($docurso, 'ementas', 'id');
        $itens = [];
        $vistas = [];
        foreach ((array) ($dados['itens'] ?? []) as $item) {
            $unidadeid = (int) ($item['unidadeid'] ?? 0);
            $nivel = (int) ($item['nivel'] ?? 0);
            if (!in_array($unidadeid, $permitidas, true) || isset($vistas[$unidadeid])) {
                throw new \moodle_exception('erro_nivel_complexidade_unidade', 'local_gestaoacademica');
            }
            if (!in_array($nivel, self::NIVEIS, true)) {
                throw new \moodle_exception('erro_nivel_complexidade_valor', 'local_gestaoacademica');
            }
            $vistas[$unidadeid] = true;
            $itens[] = ['unidadeid' => $unidadeid, 'nivel' => $nivel,
                'ementas' => self::validar_ementas($ementasdocurso[$unidadeid] ?? [], (array) ($item['ementas'] ?? []))];
        }
        if (!$itens) {
            throw new \moodle_exception('erro_nivel_complexidade_unidades', 'local_gestaoacademica');
        }
        // `title`, unicidade e autoria pela regra única dos cadastros (§6).
        return comum::salvar_cadastro(self::TABELA, [
            'id' => (int) ($dados['id'] ?? 0),
            'title' => (string) ($dados['title'] ?? ''),
        ], $userid, self::PREFIXO, [
            'extras' => [
                'cursoid' => $cursoid,
                'itens' => json_encode($itens),
            ],
        ]);
    }

    /**
     * Valida e normaliza as ementas (e os conteúdos) enviadas para uma unidade.
     *
     * @param array $cadastradas ementas da unidade, de `ementas_das_unidades()`
     * @param array $ementas [{ementaid, nivel, conteudos: [{conteudoid, nivel}]}]
     * @return array[]
     */
    private static function validar_ementas(array $cadastradas, array $ementas): array {
        if (!$ementas) {
            return [];
        }
        $daunidade = [];
        foreach ($cadastradas as $ementa) {
            $daunidade[$ementa['id']] = array_column($ementa['conteudos'], 'id');
        }
        $saida = [];
        $vistas = [];
        foreach ($ementas as $ementa) {
            $ementaid = (int) ($ementa['ementaid'] ?? 0);
            $nivel = (int) ($ementa['nivel'] ?? 0);
            if (!isset($daunidade[$ementaid]) || isset($vistas[$ementaid])) {
                throw new \moodle_exception('erro_nivel_complexidade_ementa', 'local_gestaoacademica');
            }
            if (!in_array($nivel, self::NIVEIS_OPCIONAIS, true)) {
                throw new \moodle_exception('erro_nivel_complexidade_valor', 'local_gestaoacademica');
            }
            $vistas[$ementaid] = true;
            $conteudos = [];
            $vistosconteudos = [];
            foreach ((array) ($ementa['conteudos'] ?? []) as $conteudo) {
                $conteudoid = (int) ($conteudo['conteudoid'] ?? 0);
                $nivelconteudo = (int) ($conteudo['nivel'] ?? 0);
                if (!in_array($conteudoid, $daunidade[$ementaid], true) || isset($vistosconteudos[$conteudoid])) {
                    throw new \moodle_exception('erro_nivel_complexidade_conteudo', 'local_gestaoacademica');
                }
                if (!in_array($nivelconteudo, self::NIVEIS_OPCIONAIS, true)) {
                    throw new \moodle_exception('erro_nivel_complexidade_valor', 'local_gestaoacademica');
                }
                $vistosconteudos[$conteudoid] = true;
                $conteudos[] = ['conteudoid' => $conteudoid, 'nivel' => $nivelconteudo];
            }
            $saida[] = ['ementaid' => $ementaid, 'nivel' => $nivel, 'conteudos' => $conteudos];
        }
        return $saida;
    }

    /** Títulos já gravados nesta importação: o primeiro encontro zera a lista. */
    private static array $importados = [];

    /**
     * Linhas de exportação (formato longo): uma linha por unidade, por ementa e
     * por conteúdo, na ordem gravada. A linha da ementa deixa `conteudo` vazio e
     * a da unidade deixa `ementa` e `conteudo` vazios. O mesmo arquivo reimporta.
     *
     * @return array[] tipo, id, codigo, curso, unidade, ementa, conteudo, nivel
     */
    public static function linhas_csv(): array {
        $linhas = [];
        foreach (self::listar() as $registro) {
            $base = ['nivel_complexidade', (string) $registro['id'], $registro['title'], $registro['curso']];
            foreach ($registro['itens'] as $item) {
                $linhas[] = array_merge($base, [$item['title'], '', '', (string) $item['nivel']]);
                foreach ($item['ementas'] as $ementa) {
                    $linhas[] = array_merge($base, [$item['title'], $ementa['title'], '',
                        self::nivel_csv($ementa['nivel'])]);
                    foreach ($ementa['conteudos'] as $conteudo) {
                        $linhas[] = array_merge($base, [$item['title'], $ementa['title'], $conteudo['title'],
                            self::nivel_csv($conteudo['nivel'])]);
                    }
                }
            }
        }
        return $linhas;
    }

    /**
     * Nível no arquivo: 0 (sem nível) sai vazio.
     *
     * @param int $nivel
     * @return string
     */
    private static function nivel_csv(int $nivel): string {
        return $nivel > 0 ? (string) $nivel : '';
    }

    /**
     * Linhas de exemplo: a primeira unidade de curso que tenha ementa com
     * conteúdo, com uma linha de cada nível.
     *
     * @return array[] colunas a partir de `codigo`
     */
    public static function exemplo_csv(): array {
        $codigo = self::proximo_codigo();
        foreach (self::cursos() as $curso) {
            foreach (self::unidades_do_curso($curso['id']) as $unidade) {
                $ementa = $unidade['ementas'][0] ?? null;
                $linhas = [[$codigo, $curso['title'], $unidade['title'], '', '', '3']];
                if ($ementa) {
                    $linhas[] = [$codigo, $curso['title'], $unidade['title'], $ementa['title'], '', '2'];
                    if ($ementa['conteudos']) {
                        $linhas[] = [$codigo, $curso['title'], $unidade['title'], $ementa['title'],
                            $ementa['conteudos'][0]['title'], '1'];
                    }
                }
                return $linhas;
            }
        }
        return [[$codigo, 'Curso_9001', 'Unidade_didática_9001', '', '', '3']];
    }

    /**
     * Valida uma linha do CSV (sem gravar): curso, unidade do curso, ementa da
     * unidade, conteúdo da ementa e nível (1–5 na unidade; vazio ou 0–5 na
     * ementa e no conteúdo).
     *
     * @param array $linha colunas codigo, curso, unidade, ementa, conteudo e nivel
     * @return array ['dados' => array, 'erros' => string[]]
     */
    public static function preparar_csv(array $linha): array {
        static $cache = [];
        $erros = [];
        $texto = static fn(string $campo): string => trim((string) ($linha[$campo] ?? ''));
        $curso = csv::resolver_ids($texto('curso'), cursos::TABELA_CURSO, 'title');
        $cursoid = (int) ($curso['ids'][0] ?? 0);
        if ($texto('curso') === '') {
            $erros[] = 'Informe o curso acadêmico.';
        } else if ($cursoid <= 0) {
            $erros[] = 'Curso acadêmico não encontrado: ' . implode(', ', $curso['nao_encontrados']);
        }
        $unidadeid = 0;
        $ementaid = 0;
        $conteudoid = 0;
        if ($cursoid > 0) {
            $cache[$cursoid] ??= array_column(self::unidades_do_curso($cursoid), null, 'id');
            $unidadeid = self::id_na_lista($texto('unidade'), $cache[$cursoid]);
            if ($texto('unidade') === '') {
                $erros[] = 'Informe a unidade didática.';
            } else if ($unidadeid <= 0) {
                $erros[] = 'Unidade didática fora do curso ou não encontrada: ' . $texto('unidade');
            }
        }
        if ($unidadeid > 0 && $texto('ementa') !== '') {
            $ementas = array_column($cache[$cursoid][$unidadeid]['ementas'], null, 'id');
            $ementaid = self::id_na_lista($texto('ementa'), $ementas);
            if ($ementaid <= 0) {
                $erros[] = 'Ementa fora da unidade didática ou não encontrada: ' . $texto('ementa');
            } else if ($texto('conteudo') !== '') {
                $conteudoid = self::id_na_lista($texto('conteudo'),
                    array_column($ementas[$ementaid]['conteudos'], null, 'id'));
                if ($conteudoid <= 0) {
                    $erros[] = 'Conteúdo curricular fora da ementa ou não encontrado: ' . $texto('conteudo');
                }
            }
        } else if ($texto('ementa') === '' && $texto('conteudo') !== '') {
            $erros[] = 'Informe a ementa do conteúdo curricular.';
        }
        $nivel = $texto('nivel');
        $unidadelinha = $texto('ementa') === '';
        if (!preg_match('/^[0-5]?$/', $nivel) || ($unidadelinha && !in_array((int) $nivel, self::NIVEIS, true))) {
            $erros[] = $unidadelinha
                ? 'O nível da unidade didática deve ser 1, 2, 3, 4 ou 5.'
                : 'O nível da ementa ou do conteúdo deve ser vazio, 1, 2, 3, 4 ou 5.';
        }
        return ['dados' => [
            'title' => $texto('codigo'),
            'cursoid' => $cursoid,
            'unidadeid' => $unidadeid,
            'ementaid' => $ementaid,
            'conteudoid' => $conteudoid,
            'nivel' => (int) $nivel,
        ], 'erros' => $erros];
    }

    /**
     * Id de um item da lista pelo token do arquivo: id, `Título#id` ou Título único.
     *
     * @param string $token
     * @param array $lista id => ['title' => ...]
     * @return int 0 quando não encontra ou é ambíguo
     */
    private static function id_na_lista(string $token, array $lista): int {
        if ($token === '') {
            return 0;
        }
        if (ctype_digit($token)) {
            return isset($lista[(int) $token]) ? (int) $token : 0;
        }
        if (preg_match('/^(.+)#(\d+)$/', $token, $partes)) {
            $id = (int) $partes[2];
            return isset($lista[$id]) && $lista[$id]['title'] === $partes[1] ? $id : 0;
        }
        $achados = array_keys(array_filter($lista, static fn(array $item): bool => $item['title'] === $token));
        return count($achados) === 1 ? (int) $achados[0] : 0;
    }

    /** Começo de uma importação: nenhum Título reiniciado ainda. */
    public static function iniciar_importacao(): void {
        self::$importados = [];
    }

    /**
     * Grava uma linha já preparada. As linhas do mesmo Título formam um cadastro:
     * o primeiro encontro na importação zera a lista (o arquivo é a fonte da
     * ordem) e as seguintes acrescentam — ou atualizam o nível de — unidade,
     * ementa ou conteúdo, na ordem do arquivo. A ementa precisa vir depois da
     * linha da unidade e o conteúdo depois da linha da ementa.
     *
     * @param array $linha dados de `preparar_csv()`
     * @param int $userid
     * @return int id gravado
     */
    public static function salvar_linha_csv(array $linha, int $userid): int {
        global $DB;
        $title = trim((string) $linha['title']);
        $cursoid = (int) $linha['cursoid'];
        $registro = $DB->get_record(self::TABELA, ['title' => $title], 'id, cursoid, itens', IGNORE_MISSING);
        $chave = \core_text::strtolower($title);
        if (!isset(self::$importados[$chave])) {
            $itens = [];
        } else {
            if ($registro && (int) $registro->cursoid !== $cursoid) {
                throw new \moodle_exception('erro_nivel_complexidade_csv_curso', 'local_gestaoacademica');
            }
            $itens = $registro ? self::decodificar($registro->itens) : [];
        }
        $unidadeid = (int) $linha['unidadeid'];
        $ementaid = (int) $linha['ementaid'];
        $conteudoid = (int) $linha['conteudoid'];
        $nivel = (int) $linha['nivel'];
        $iu = array_search($unidadeid, array_column($itens, 'unidadeid'), true);
        if ($ementaid <= 0) {
            if ($iu === false) {
                $itens[] = ['unidadeid' => $unidadeid, 'nivel' => $nivel, 'ementas' => []];
            } else {
                $itens[$iu]['nivel'] = $nivel;
            }
        } else {
            if ($iu === false) {
                throw new \moodle_exception('erro_nivel_complexidade_csv_ordem', 'local_gestaoacademica');
            }
            $ie = array_search($ementaid, array_column($itens[$iu]['ementas'], 'ementaid'), true);
            if ($conteudoid <= 0) {
                if ($ie === false) {
                    $itens[$iu]['ementas'][] = ['ementaid' => $ementaid, 'nivel' => $nivel, 'conteudos' => []];
                } else {
                    $itens[$iu]['ementas'][$ie]['nivel'] = $nivel;
                }
            } else {
                if ($ie === false) {
                    throw new \moodle_exception('erro_nivel_complexidade_csv_ordem', 'local_gestaoacademica');
                }
                $conteudos = &$itens[$iu]['ementas'][$ie]['conteudos'];
                $ic = array_search($conteudoid, array_column($conteudos, 'conteudoid'), true);
                if ($ic === false) {
                    $conteudos[] = ['conteudoid' => $conteudoid, 'nivel' => $nivel];
                } else {
                    $conteudos[$ic]['nivel'] = $nivel;
                }
                unset($conteudos);
            }
        }
        $id = self::salvar([
            'id' => $registro ? (int) $registro->id : 0,
            'title' => $title,
            'cursoid' => $cursoid,
            'itens' => $itens,
        ], $userid);
        self::$importados[$chave] = true;
        return $id;
    }

    /**
     * Exclui um cadastro.
     *
     * @param int $id
     */
    public static function excluir(int $id): void {
        global $DB;
        if ($id <= 0 || !$DB->record_exists(self::TABELA, ['id' => $id])) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $DB->delete_records(self::TABELA, ['id' => $id]);
    }

    /**
     * Cascata da exclusão do curso: os níveis dele saem junto.
     *
     * @param int $cursoid
     */
    public static function remover_curso(int $cursoid): void {
        global $DB;
        $DB->delete_records(self::TABELA, ['cursoid' => $cursoid]);
    }

    /**
     * Cascata da exclusão da unidade didática: ela sai da lista de cada nível.
     *
     * @param int $unidadeid
     * @param int $userid
     */
    public static function remover_unidade(int $unidadeid, int $userid): void {
        global $DB;
        $like = $DB->sql_like('itens', ':padrao');
        $registros = $DB->get_records_select(self::TABELA, $like,
            ['padrao' => '%"unidadeid":' . $unidadeid . ',%'], '', 'id, itens');
        foreach ($registros as $registro) {
            $itens = array_values(array_filter(self::decodificar($registro->itens),
                static fn(array $item): bool => $item['unidadeid'] !== $unidadeid));
            $DB->update_record(self::TABELA, (object) [
                'id' => $registro->id,
                'itens' => json_encode($itens),
                'timemodified' => time(),
                'usermodified' => $userid,
            ]);
        }
    }
}
