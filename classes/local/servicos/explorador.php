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
 * Explorador de competências: leitura do grafo curricular do plugin (AGENTS.md §1).
 *
 * O grafo é montado sob demanda, nó a nó. O backend devolve **vizinhos** de um
 * nó já existente (`expandir`) ou os pontos de partida (`iniciar`) e o resultado
 * da busca (`buscar`); quem guarda posições e o desenho é o Svelte Flow, como no
 * Design de unidade didática (§12).
 *
 * Cadeia de formação:
 * curso acadêmico → currículo → unidade didática → ementa → conteúdo
 * curricular → contexto ocupacional → competência (e ocupação); a competência se
 * liga aos perfis por competências, que voltam para os cursos. O conteúdo
 * curricular não se liga mais direto à competência: ela vem dos contextos.
 *
 * Nada é gravado aqui: o explorador só lê. As permissões são as da página de
 * Relatório (`view`), reforçadas no mapa de operações da API (§14).
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class explorador {
    /** Rótulo de cada tipo de nó (o mesmo no grafo, na lista e no painel). */
    public const ROTULOS = [
        'curso' => 'Curso',
        'curriculo' => 'Currículo',
        'unidade' => 'Unidade didática',
        'ementa' => 'Ementa',
        'conteudo' => 'Conteúdo curricular',
        'competencia' => 'Competência',
        'perfil' => 'Perfil por competências',
        'contexto' => 'Contexto ocupacional',
        'ocupacao' => 'Ocupação',
        'certificacao' => 'Certificação',
    ];

    /** Quantos nós a busca devolve, no total. */
    private const LIMITE_BUSCA = 12;

    /** Teto de nós da expansão completa (o resto fica para o Expandir manual). */
    private const LIMITE_TUDO = 800;

    /**
     * Pontos de partida do grafo: os cursos cadastrados.
     *
     * @return array ['nos' => array, 'arestas' => array]
     */
    public static function iniciar(): array {
        global $DB;
        $nos = [];
        $registros = $DB->get_records(cursos::TABELA_CURSO, null, 'title ASC, id ASC');
        foreach ($registros as $curso) {
            $nos[] = self::no('curso', $curso, self::rotulo_curso($curso), [], true);
        }
        return ['nos' => $nos, 'arestas' => []];
    }

    /**
     * Vizinhos de um nó, na direção da formação.
     *
     * @param string $tipo curso|curriculo|unidade|ementa|conteudo|competencia|perfil|contexto|ocupacao|certificacao
     * @param int $id
     * @return array ['nos' => array, 'arestas' => array]
     * @throws \moodle_exception tipo desconhecido ou registro inexistente
     */
    public static function expandir(string $tipo, int $id): array {
        global $DB;
        if (!isset(self::ROTULOS[$tipo])) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        if ($id <= 0) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }

        $nos = [];
        $arestas = [];
        $origem = $tipo . ':' . $id;

        switch ($tipo) {
            case 'curso':
                $vinculos = $DB->get_records(cursos::TABELA_VINCULO, ['cursoid' => $id]);
                $vistos = ['curriculo' => [], 'perfil' => []];
                foreach ($vinculos as $vinculo) {
                    $curriculoid = (int) $vinculo->curriculoid;
                    if (
                        $curriculoid > 0 && empty($vistos['curriculo'][$curriculoid])
                            && ($curriculo = $DB->get_record(
                                curriculos::TABELA_CURRICULO,
                                ['id' => $curriculoid],
                                'id, title, datainicio',
                                IGNORE_MISSING
                            ))
                    ) {
                        $vistos['curriculo'][$curriculoid] = true;
                        $nos[] = self::no('curriculo', $curriculo, 'Currículo', [], true);
                        $arestas[] = self::aresta($origem, 'curriculo:' . $curriculoid, 'currículo');
                    }
                    $perfilid = (int) $vinculo->perfilid;
                    if (
                        $perfilid > 0 && empty($vistos['perfil'][$perfilid])
                            && ($perfil = $DB->get_record(
                                competencias::TABELA_PERFIL,
                                ['id' => $perfilid],
                                'id, title',
                                IGNORE_MISSING
                            ))
                    ) {
                        $vistos['perfil'][$perfilid] = true;
                        $nos[] = self::no('perfil', $perfil, 'Perfil por competências', [], true);
                        $arestas[] = self::aresta($origem, 'perfil:' . $perfilid, 'perfil por competências');
                    }
                }
                break;

            case 'curriculo':
                $modulos = $DB->get_records_menu(curriculos::TABELA_MODULO, null, '', 'id, title');
                $periodos = $DB->get_records_menu(curriculos::TABELA_PERIODO, null, '', 'id, title');
                $vinculos = $DB->get_records(
                    curriculos::TABELA_VINCULO,
                    ['curriculoid' => $id],
                    'id ASC'
                );
                foreach ($vinculos as $vinculo) {
                    $unidade = $DB->get_record(
                        unidades::TABELA_UNIDADE,
                        ['id' => (int) $vinculo->unidadecurricularid],
                        'id, title',
                        IGNORE_MISSING
                    );
                    if (!$unidade) {
                        continue;
                    }
                    $selos = [];
                    $horas = (int) $vinculo->cargahoraria;
                    if ($horas > 0) {
                        $selos[] = $horas . 'h';
                    }
                    $modulo = (string) ($modulos[(int) $vinculo->modulotipoid] ?? '');
                    $periodo = (string) ($periodos[(int) $vinculo->periodotipoid] ?? '');
                    $meta = trim(implode(' · ', array_filter([$modulo, $periodo], 'strlen')));
                    $nos[] = self::no('unidade', $unidade, $meta, $selos, true);
                    $arestas[] = self::aresta($origem, 'unidade:' . (int) $unidade->id, 'unidade didática');
                }
                break;

            case 'unidade':
                foreach ($DB->get_records(unidades::TABELA_EMENTA, null, 'title ASC, id ASC') as $ementa) {
                    if (!in_array($id, comum::ids_array($ementa->unidadecurricularids), true)) {
                        continue;
                    }
                    $nos[] = self::no('ementa', $ementa, 'Ementa', [], true);
                    $arestas[] = self::aresta($origem, 'ementa:' . (int) $ementa->id, 'ementa');
                }
                break;

            case 'ementa':
                foreach ($DB->get_records(unidades::TABELA_ELEMENTO, null, 'title ASC, id ASC') as $elemento) {
                    if (!in_array($id, comum::ids_array($elemento->ementaids), true)) {
                        continue;
                    }
                    $selos = [];
                    if (!empty($elemento->teoria) && !empty($elemento->pratica)) {
                        $selos[] = 'Te/Pr';
                    } else if (!empty($elemento->teoria)) {
                        $selos[] = 'Te';
                    } else if (!empty($elemento->pratica)) {
                        $selos[] = 'Pr';
                    }
                    $nos[] = self::no('conteudo', $elemento, 'Conteúdo curricular', $selos, true);
                    $arestas[] = self::aresta($origem, 'conteudo:' . (int) $elemento->id, 'conteúdo');
                }
                break;

            case 'conteudo':
                // O conteúdo curricular se relaciona com contextos ocupacionais.
                $conteudo = $DB->get_record(
                    unidades::TABELA_ELEMENTO,
                    ['id' => $id],
                    'id, contextoids',
                    MUST_EXIST
                );
                foreach (comum::ids_array($conteudo->contextoids ?? '[]') as $contextoid) {
                    $contexto = $DB->get_record(
                        estrutura::TABELA_CONTEXTO,
                        ['id' => $contextoid],
                        'id, title',
                        IGNORE_MISSING
                    );
                    if (!$contexto) {
                        continue;
                    }
                    $nos[] = self::no('contexto', $contexto, 'Contexto ocupacional', [], true);
                    $arestas[] = self::aresta($origem, 'contexto:' . $contextoid, 'aplicado no contexto');
                }
                break;

            case 'competencia':
                // A competência mostra onde ela é formada (perfil) e aplicada
                // (contexto); os conteúdos chegam a ela pelos contextos.
                foreach ($DB->get_records(competencias::TABELA_PERFIL, null, 'title ASC, id ASC') as $perfil) {
                    if (!in_array($id, comum::ids_array($perfil->competenciaids), true)) {
                        continue;
                    }
                    $nos[] = self::no('perfil', $perfil, 'Perfil por competências', [], true);
                    $arestas[] = self::aresta($origem, 'perfil:' . (int) $perfil->id, 'compõe o perfil');
                }
                foreach ($DB->get_records(estrutura::TABELA_CONTEXTO, null, 'title ASC, id ASC') as $contexto) {
                    if (!in_array($id, comum::ids_array($contexto->competenciaids), true)) {
                        continue;
                    }
                    $nos[] = self::no('contexto', $contexto, 'Contexto ocupacional', [], true);
                    $arestas[] = self::aresta($origem, 'contexto:' . (int) $contexto->id, 'aplicada no contexto');
                }
                break;

            case 'perfil':
                $perfil = $DB->get_record(
                    competencias::TABELA_PERFIL,
                    ['id' => $id],
                    'id, competenciaids',
                    MUST_EXIST
                );
                foreach (comum::ids_array($perfil->competenciaids) as $competenciaid) {
                    $competencia = $DB->get_record(
                        competencias::TABELA_COMPETENCIA,
                        ['id' => $competenciaid],
                        'id, title',
                        IGNORE_MISSING
                    );
                    if (!$competencia) {
                        continue;
                    }
                    $nos[] = self::no('competencia', $competencia, 'Competência', [], true);
                    $arestas[] = self::aresta($origem, 'competencia:' . $competenciaid, 'competência');
                }
                foreach ($DB->get_records(cursos::TABELA_VINCULO, ['perfilid' => $id]) as $vinculo) {
                    $curso = $DB->get_record(
                        cursos::TABELA_CURSO,
                        ['id' => (int) $vinculo->cursoid],
                        'id, title',
                        IGNORE_MISSING
                    );
                    if (!$curso) {
                        continue;
                    }
                    $nos[] = self::no('curso', $curso, self::rotulo_curso($curso), [], true);
                    $arestas[] = self::aresta($origem, 'curso:' . (int) $curso->id, 'perfil do curso');
                }
                break;

            case 'contexto':
                $contexto = $DB->get_record(
                    estrutura::TABELA_CONTEXTO,
                    ['id' => $id],
                    'id, competenciaids, ocupacaoids',
                    MUST_EXIST
                );
                foreach (comum::ids_array($contexto->competenciaids) as $competenciaid) {
                    $competencia = $DB->get_record(
                        competencias::TABELA_COMPETENCIA,
                        ['id' => $competenciaid],
                        'id, title',
                        IGNORE_MISSING
                    );
                    if (!$competencia) {
                        continue;
                    }
                    $nos[] = self::no('competencia', $competencia, 'Competência', [], true);
                    $arestas[] = self::aresta($origem, 'competencia:' . $competenciaid, 'competência');
                }
                // Conteúdos curriculares aplicados neste contexto.
                foreach ($DB->get_records(unidades::TABELA_ELEMENTO, null, 'title ASC, id ASC') as $elemento) {
                    if (!in_array($id, comum::ids_array($elemento->contextoids ?? '[]'), true)) {
                        continue;
                    }
                    $nos[] = self::no('conteudo', $elemento, 'Conteúdo curricular', [], true);
                    $arestas[] = self::aresta($origem, 'conteudo:' . (int) $elemento->id, 'conteúdo do contexto');
                }
                foreach (comum::ids_array($contexto->ocupacaoids) as $ocupacaoid) {
                    $ocupacao = $DB->get_record(
                        estrutura::TABELA_OCUPACAO,
                        ['id' => $ocupacaoid],
                        'id, title',
                        IGNORE_MISSING
                    );
                    if (!$ocupacao) {
                        continue;
                    }
                    $nos[] = self::no('ocupacao', $ocupacao, 'Ocupação', [], true);
                    $arestas[] = self::aresta($origem, 'ocupacao:' . $ocupacaoid, 'ocupação');
                }
                break;

            case 'ocupacao':
                foreach ($DB->get_records(estrutura::TABELA_CONTEXTO, null, 'title ASC, id ASC') as $contexto) {
                    if (!in_array($id, comum::ids_array($contexto->ocupacaoids), true)) {
                        continue;
                    }
                    $nos[] = self::no('contexto', $contexto, 'Contexto ocupacional', [], true);
                    $arestas[] = self::aresta($origem, 'contexto:' . (int) $contexto->id, 'contexto ocupacional');
                }
                break;

            case 'certificacao':
                // A certificação é folha: não é citada por outro cadastro do grafo.
                break;
        }

        return ['nos' => $nos, 'arestas' => $arestas];
    }

    /**
     * Grafo inteiro já expandido: os cursos e tudo o que se alcança a partir
     * deles, como se cada nó tivesse recebido o Expandir.
     *
     * A expansão é a mesma de `expandir()`, em largura, num pedido só (o
     * Explorador abre expandido por padrão; centenas de chamadas pelo cliente
     * travariam a tela). As arestas saem na ordem da expansão — a origem de cada
     * uma é o nó que a expandiu —, para o frontend posicionar os filhos à
     * direita do pai. Acima de `LIMITE_TUDO` nós a expansão para e os nós ainda
     * não expandidos voltam com `expansivel` para o Expandir manual.
     *
     * @return array ['nos' => array, 'arestas' => array, 'raizes' => string[],
     *               'expandidos' => string[], 'truncado' => bool]
     */
    public static function expandir_tudo(): array {
        $nos = [];
        $raizes = [];
        foreach (self::iniciar()['nos'] as $no) {
            $nos[$no['chave']] = $no;
            $raizes[] = $no['chave'];
        }
        $fila = $raizes;
        $expandidos = [];
        $arestas = [];
        $vistas = [];
        $truncado = false;
        while ($fila) {
            $chave = array_shift($fila);
            $no = $nos[$chave];
            if (empty($no['expansivel']) || isset($expandidos[$chave])) {
                continue;
            }
            if (count($nos) >= self::LIMITE_TUDO) {
                $truncado = true;
                break;
            }
            $expandidos[$chave] = true;
            $vizinhos = self::expandir($no['tipo'], (int) $no['id']);
            foreach ($vizinhos['nos'] as $vizinho) {
                if (!isset($nos[$vizinho['chave']])) {
                    $nos[$vizinho['chave']] = $vizinho;
                    $fila[] = $vizinho['chave'];
                }
            }
            foreach ($vizinhos['arestas'] as $aresta) {
                $id = $aresta['de'] . '>' . $aresta['para'];
                if (!isset($vistas[$id])) {
                    $vistas[$id] = true;
                    $arestas[] = $aresta;
                }
            }
        }
        return [
            'nos' => array_values($nos),
            'arestas' => $arestas,
            'raizes' => $raizes,
            'expandidos' => array_keys($expandidos),
            'truncado' => $truncado,
        ];
    }

    /**
     * Busca por nome nos cadastros que podem iniciar o grafo.
     *
     * @param string $termo
     * @return array ['nos' => array]
     */
    public static function buscar(string $termo): array {
        global $DB;
        $termo = trim($termo);
        if (\core_text::strlen($termo) < 2) {
            return ['nos' => []];
        }
        $param = ['termo' => '%' . $termo . '%'];
        $mapa = [
            'curso' => cursos::TABELA_CURSO,
            'curriculo' => curriculos::TABELA_CURRICULO,
            'unidade' => unidades::TABELA_UNIDADE,
            'conteudo' => unidades::TABELA_ELEMENTO,
            'competencia' => competencias::TABELA_COMPETENCIA,
            'perfil' => competencias::TABELA_PERFIL,
            'contexto' => estrutura::TABELA_CONTEXTO,
            'ocupacao' => estrutura::TABELA_OCUPACAO,
        ];
        $nos = [];
        foreach ($mapa as $tipo => $tabela) {
            if (count($nos) >= self::LIMITE_BUSCA) {
                break;
            }
            $registros = $DB->get_records_select(
                $tabela,
                $DB->sql_like('title', ':termo'),
                $param,
                'title ASC, id ASC',
                'id, title',
                0,
                self::LIMITE_BUSCA
            );
            foreach ($registros as $registro) {
                $nos[] = self::no($tipo, $registro, self::ROTULOS[$tipo], [], $tipo !== 'certificacao');
                if (count($nos) >= self::LIMITE_BUSCA) {
                    break;
                }
            }
        }
        return ['nos' => $nos];
    }

    /**
     * Nó do grafo no formato que o Svelte Flow consome.
     *
     * A chave é `tipo:id`: o mesmo registro pode aparecer por caminhos diferentes
     * (uma competência em dois currículos) e o grafo precisa de um id único.
     *
     * @param string $tipo
     * @param \stdClass $registro
     * @param string $meta linha curta abaixo do nome
     * @param string[] $selos
     * @param bool $expansivel
     * @return array
     */
    private static function no(
        string $tipo,
        \stdClass $registro,
        string $meta,
        array $selos,
        bool $expansivel
    ): array {
        return [
            'chave' => $tipo . ':' . (int) $registro->id,
            'tipo' => $tipo,
            'rotulo' => self::ROTULOS[$tipo],
            'id' => (int) $registro->id,
            'nome' => (string) $registro->title,
            'codigo' => (string) ($registro->title ?? ''),
            'meta' => $meta,
            'selos' => array_values($selos),
            'expansivel' => $expansivel,
        ];
    }

    /**
     * Aresta do grafo.
     *
     * @param string $de
     * @param string $para
     * @param string $rotulo
     * @return array
     */
    private static function aresta(string $de, string $para, string $rotulo): array {
        return [
            'de' => $de,
            'para' => $para,
            'rotulo' => $rotulo,
        ];
    }

    /**
     * Linha curta do curso: o nome do tipo, quando houver.
     *
     * @param \stdClass $curso
     * @return string
     */
    private static function rotulo_curso(\stdClass $curso): string {
        global $DB;
        $tipoid = (int) ($curso->tipoid ?? 0);
        if ($tipoid <= 0) {
            return 'Curso';
        }
        $tipo = $DB->get_field(cursos::TABELA_TIPO, 'title', ['id' => $tipoid]);
        return $tipo ? (string) $tipo : 'Curso';
    }
}
