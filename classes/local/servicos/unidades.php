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
 * Porta de escrita do currículo (AGENTS.md §16).
 *
 * O tipo (Tipo_de_unidade_) é cadastrado primeiro; a unidade didática (Unidade_didática_) escolhe um
 * tipo; a ementa (Ementa_) escolhe várias unidades; o tipo de conteúdo de
 * aprendizagem (Tipo_de_conteúdo_) classifica o nível seguinte; e o conteúdo curricular
 * (Conteúdo_curricular_) escolhe várias ementas, competências e tipos de conteúdo. Os códigos
 * são gerados pelo servidor e chegam à tela como campo somente leitura
 * (AGENTS.md §6).
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class unidades {
    /** Tabela de tipos de unidade didática. */
    public const TABELA_TIPO = 'local_gestaoacademica_unidade_curricular_tipo';
    /** Tabela de unidades didáticas. */
    public const TABELA_UNIDADE = 'local_gestaoacademica_unidade_curricular';
    /** Tabela de ementas. */
    public const TABELA_EMENTA = 'local_gestaoacademica_unidade_curricular_ementa';
    /** Tabela de conteúdos curriculares. */
    public const TABELA_ELEMENTO = 'local_gestaoacademica_unidade_curricular_elemento';
    /** Tabela de tipos de conteúdo curricular. */
    public const TABELA_TIPO_CONTEUDO = 'local_gestaoacademica_conteudo_aprendizagem_tipo';
    /** Tabela dos perfis por competências (Perfil_de_egresso_), escolhidos pela unidade. */
    public const TABELA_PERFIL = 'local_gestaoacademica_perfil';
    /** Tabela das certificações, escolhidas pela unidade didática. */
    public const TABELA_CERTIFICACAO = 'local_gestaoacademica_certificacao';

    /** Prefixo do código automático do tipo. */
    public const PREFIXO_TIPO = 'Tipo_de_unidade_';

    /**
     * Tipos fixos da unidade didática (espelhados em `UnidadesForm.svelte`).
     *
     * A etapa Unidade didática escolhe entre estas quatro categorias: o cadastro
     * de tipos deixou de ser um dropdown de cadastrados. O tipo é criado na
     * primeira gravação que o usa, com o próximo Tipo_de_unidade_, e continua na tabela para
     * o CSV e para as unidades antigas.
     */
    public const TIPOS_UNIDADE = [
        'Disciplina',
        'Estágio supervisionado',
        'Atividade complementar',
        'Projeto didático',
    ];
    /**
     * Tipos fixos do conteúdo curricular (espelhados em `UnidadesForm.svelte`).
     *
     * A etapa Conteúdo curricular escolhe entre estas três categorias: o
     * cadastro de tipos deixou de ser multiselect. O tipo é criado na primeira
     * gravação que o usa, com o próximo Tipo_de_conteúdo_, e continua na tabela
     * para o CSV e para os conteúdos antigos.
     */
    public const TIPOS_CONTEUDO = [
        'Conceitual',
        'Procedimental',
        'Atitudinal',
    ];
    /**
     * Categoria fixa da unidade didática que abre a ficha do projeto didático.
     */
    public const TIPO_PROJETO_DIDATICO = 'Projeto didático';
    /**
     * Campos de texto da ficha do projeto didático (espelhados em `UnidadesForm.svelte`).
     *
     * O projeto didático não é um cadastro à parte: a ficha vive na própria
     * unidade didática (`projetocampos`, JSON) e só aparece com esta categoria.
     * Os três primeiros são a etapa **Caracterização** da tela; `recursos` é o
     * campo único de recursos da etapa **Atividades**, que vale para todas as
     * atividades. A lista de atividades (só o título) fica em
     * `projetoatividades`, porque é uma lista e não texto.
     */
    public const PROJETO_CAMPOS = [
        'contextualizacao',
        'relevancia',
        'problema',
        'recursos',
    ];
    /**
     * Categoria fixa da unidade didática que abre a ficha da atividade complementar.
     */
    public const TIPO_ATIVIDADE_COMPLEMENTAR = 'Atividade complementar';
    /**
     * Campos de texto da ficha da atividade complementar (espelhados em `UnidadesForm.svelte`).
     *
     * A mesma ficha do projeto didático, gravada nas mesmas colunas
     * (`projetocampos`/`projetoatividades`), sem Relevância nem Problema
     * identificado e com a **modalidade** da atividade, que vem antes da
     * Contextualização na etapa Caracterização.
     */
    public const ATIVIDADE_CAMPOS = [
        'modalidade',
        'contextualizacao',
        'recursos',
    ];
    /**
     * Categoria fixa da unidade didática que abre a ficha do estágio supervisionado.
     */
    public const TIPO_ESTAGIO_SUPERVISIONADO = 'Estágio supervisionado';
    /**
     * Campos de texto da ficha do estágio supervisionado (espelhados em `UnidadesForm.svelte`).
     *
     * A ficha do projeto didático, nas mesmas colunas, sem Relevância nem
     * Problema identificado, com o **Nome da organização concedente** antes da
     * Contextualização e **sem Recursos** na etapa Atividades (só a lista).
     */
    public const ESTAGIO_CAMPOS = [
        'organizacao',
        'contextualizacao',
    ];
    /**
     * Modalidades da atividade complementar (chave gravada → rótulo da tela).
     */
    public const MODALIDADES_ATIVIDADE = [
        'curso' => 'Curso',
        'palestra' => 'Palestra',
        'oficina' => 'Oficina',
        'evento' => 'Evento',
        'visita_tecnica' => 'Visita técnica',
        'outros' => 'Outros',
    ];
    /**
     * Cores da unidade didática na matriz da programação.
     *
     * A coluna guarda a **chave da paleta**, nunca um hex: o card aplica
     * `--gs-cor-<chave>` de `styles/theme.css` (§6). A lista é espelhada em
     * `UnidadesForm.svelte`; vazio significa "sem cor".
     */
    public const CORES = [
        'azul',
        'verde',
        'ambar',
        'vermelho',
        'roxo',
        'turquesa',
        'rosa',
        'cinza',
    ];
    /** Prefixo do código automático da unidade didática. */
    public const PREFIXO_UNIDADE = 'Unidade_didática_';
    /** Prefixo do código automático da ementa. */
    public const PREFIXO_EMENTA = 'Ementa_';
    /** Prefixo do código automático do conteúdo curricular. */
    public const PREFIXO_ELEMENTO = 'Conteúdo_curricular_';
    /** Prefixo do código automático do tipo de conteúdo curricular. */
    public const PREFIXO_TIPO_CONTEUDO = 'Tipo_de_conteúdo_';

    /** Etapa do tipo de unidade didática. */
    public const TIPO = 'tipo_uc';
    /** Etapa da unidade didática. */
    public const UNIDADE = 'unidade';
    /** Etapa da ementa. */
    public const EMENTA = 'ementa';
    /** Etapa do conteúdo curricular. */
    public const ELEMENTO = 'elemento';
    /** Etapa do tipo de conteúdo curricular. */
    public const TIPO_CONTEUDO = 'tipo_conteudo';

    /** Tabela e prefixo de cada etapa (AGENTS.md §16). */
    private const MAPA = [
        self::TIPO => [self::TABELA_TIPO, self::PREFIXO_TIPO],
        self::UNIDADE => [self::TABELA_UNIDADE, self::PREFIXO_UNIDADE],
        self::EMENTA => [self::TABELA_EMENTA, self::PREFIXO_EMENTA],
        self::ELEMENTO => [self::TABELA_ELEMENTO, self::PREFIXO_ELEMENTO],
        self::TIPO_CONTEUDO => [self::TABELA_TIPO_CONTEUDO, self::PREFIXO_TIPO_CONTEUDO],
    ];

    /**
     * Próximo código automático: prefixo + 4 dígitos crescentes.
     *
     * @param string $campo tipo_uc|unidade|ementa|elemento|tipo_conteudo
     * @return string
     */
    public static function proximo_codigo(string $campo): string {
        return comum::proximo_codigo(self::tabela($campo), self::prefixo($campo));
    }

    /**
     * Tipos de unidade didática cadastrados, na ordem do nome.
     *
     * @return array
     */
    /**
     * Id do tipo fixo pedido, criando o cadastro na primeira utilização.
     *
     * @param string $nome um dos `TIPOS_UNIDADE`
     * @param int $userid
     * @return int
     */
    public static function tipo_por_nome(string $nome, int $userid): int {
        global $DB;
        $nome = trim($nome);
        $existente = $DB->get_field(self::TABELA_TIPO, 'id', ['name' => $nome], IGNORE_MULTIPLE);
        if ($existente) {
            return (int) $existente;
        }
        // Só as quatro categorias fixas criam tipo novo: nome legado precisa existir.
        if (!in_array($nome, self::TIPOS_UNIDADE, true)) {
            throw new \moodle_exception('erro_uc_tipo_invalido', 'local_gestaoacademica');
        }
        $agora = time();
        $codigo = self::proximo_codigo(self::TIPO);
        comum::garantir_codigo_unico(self::TABELA_TIPO, $codigo);
        return (int) $DB->insert_record(self::TABELA_TIPO, (object) [
            'name' => $nome,
            'title' => $codigo,
            'timecreated' => $agora,
            'timemodified' => $agora,
            'usermodified' => $userid,
        ]);
    }

    /**
     * Lista os tipos de unidade didática.
     *
     * @return array
     */
    public static function listar_tipos(): array {
        global $DB;
        $saida = [];
        foreach ($DB->get_records(self::TABELA_TIPO, null, 'name ASC, id ASC') as $registro) {
            $saida[] = self::formatar($registro, self::TIPO);
        }
        return $saida;
    }

    /**
     * Tipos de conteúdo curricular cadastrados.
     *
     * Alimenta o seletor de referências não identificadas do Arquivo da unidade
     * didática. As três categorias fixas podem ainda não ter registro; a lista
     * devolve só o que já existe, como os demais dropdowns do plugin.
     *
     * @return array
     */
    public static function listar_tipos_conteudo(): array {
        global $DB;
        $saida = [];
        foreach ($DB->get_records(self::TABELA_TIPO_CONTEUDO, null, 'name ASC, id ASC') as $registro) {
            $saida[] = [
                'id' => (int) $registro->id,
                'name' => (string) $registro->name,
                'title' => (string) $registro->title,
            ];
        }
        return $saida;
    }

    /**
     * Id do tipo de conteúdo pedido, criando o cadastro na primeira utilização.
     *
     * As três categorias fixas criam o tipo novo; um nome legado já cadastrado é
     * reaproveitado, para a edição não renomear o registro antigo.
     *
     * @param string $nome um dos `TIPOS_CONTEUDO` (ou um nome já cadastrado)
     * @param int $userid
     * @return int
     */
    public static function tipo_conteudo_por_nome(string $nome, int $userid): int {
        global $DB;
        $nome = trim($nome);
        if ($nome === '') {
            throw new \moodle_exception('erro_elemento_tipo_conteudo_obrigatorio', 'local_gestaoacademica');
        }
        $existente = $DB->get_field(self::TABELA_TIPO_CONTEUDO, 'id', ['name' => $nome], IGNORE_MULTIPLE);
        if ($existente) {
            return (int) $existente;
        }
        if (!in_array($nome, self::TIPOS_CONTEUDO, true)) {
            throw new \moodle_exception('erro_elemento_tipo_conteudo_invalido', 'local_gestaoacademica');
        }
        $agora = time();
        $codigo = self::proximo_codigo(self::TIPO_CONTEUDO);
        comum::garantir_codigo_unico(self::TABELA_TIPO_CONTEUDO, $codigo);
        return (int) $DB->insert_record(self::TABELA_TIPO_CONTEUDO, (object) [
            'name' => $nome,
            'title' => $codigo,
            'timecreated' => $agora,
            'timemodified' => $agora,
            'usermodified' => $userid,
        ]);
    }

    /**
     * Unidades didáticas cadastradas, com o nome do tipo escolhido.
     *
     * @return array
     */
    public static function listar_unidades(): array {
        global $DB;
        $tipos = $DB->get_records_menu(self::TABELA_TIPO, null, '', 'id, name');
        $saida = [];
        foreach ($DB->get_records(self::TABELA_UNIDADE, null, 'title ASC, id ASC') as $registro) {
            $item = self::formatar($registro, self::UNIDADE);
            $item['tiponome'] = (string) ($tipos[(int) $registro->tipoid] ?? '');
            $saida[] = $item;
        }
        return $saida;
    }

    /**
     * Ementas cadastradas, com as unidades didáticas e os elementos que as usam.
     *
     * @return array
     */
    public static function listar_ementas(): array {
        global $DB;
        $unidades = $DB->get_records_menu(self::TABELA_UNIDADE, null, '', 'id, title');
        $elementos = self::elementos_por_ementa();
        $saida = [];
        foreach ($DB->get_records(self::TABELA_EMENTA, null, 'title ASC, id ASC') as $registro) {
            $item = self::formatar($registro, self::EMENTA);
            $item['unidades'] = comum::nomes($item['unidadecurricularids'], $unidades);
            $vinculos = $elementos[(int) $registro->id] ?? [];
            $item['elementosids'] = array_column($vinculos, 'id');
            $item['elementos'] = array_column($vinculos, 'name');
            $saida[] = $item;
        }
        return $saida;
    }

    /**
     * Conteúdos curriculares cadastrados, com ementas, unidades, contextos
     * ocupacionais (e as competências herdadas deles) e tipos de conteúdo.
     *
     * @return array
     */
    public static function listar_elementos(): array {
        global $DB;
        $ementas = $DB->get_records_menu(self::TABELA_EMENTA, null, '', 'id, title');
        $unidades = $DB->get_records_menu(self::TABELA_UNIDADE, null, '', 'id, title');
        $competencias = $DB->get_records_menu(competencias::TABELA_COMPETENCIA, null, '', 'id, title');
        $contextos = $DB->get_records_menu(estrutura::TABELA_CONTEXTO, null, '', 'id, title');
        $porcontexto = self::competencias_por_contexto();
        $tiposconteudo = $DB->get_records_menu(self::TABELA_TIPO_CONTEUDO, null, '', 'id, name');
        $unidadesdaementa = self::unidades_por_ementa();
        $saida = [];
        foreach ($DB->get_records(self::TABELA_ELEMENTO, null, 'title ASC, id ASC') as $registro) {
            $item = self::formatar($registro, self::ELEMENTO);
            $item['ementas'] = comum::nomes($item['ementaids'], $ementas);
            $item['unidadecurricularids'] = self::ids_das_ementas($item['ementaids'], $unidadesdaementa);
            $item['unidades'] = comum::nomes($item['unidadecurricularids'], $unidades);
            $item['contextos'] = comum::nomes($item['contextoids'], $contextos);
            $item['competenciaids'] = self::competencias_dos_contextos($item['contextoids'], $porcontexto);
            $item['competencias'] = comum::nomes($item['competenciaids'], $competencias);
            $item['tiposconteudo'] = comum::nomes($item['tipoconteudoids'], $tiposconteudo);
            $saida[] = $item;
        }
        return $saida;
    }

    /**
     * Tipo, unidade, ementa, tipo de conteúdo ou elemento pelo id, para o detalhe.
     *
     * @param string $campo tipo_uc|unidade|ementa|elemento|tipo_conteudo
     * @param int $id
     * @return array
     */
    public static function detalhar(string $campo, int $id): array {
        global $DB;
        if ($id <= 0) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $registro = $DB->get_record(self::tabela($campo), ['id' => $id], '*', MUST_EXIST);
        $saida = self::formatar($registro, $campo);
        if ($campo === self::UNIDADE) {
            $saida['tiponome'] = (string) $DB->get_field(self::TABELA_TIPO, 'name', ['id' => $registro->tipoid], IGNORE_MISSING);
        }
        if ($campo === self::EMENTA) {
            $unidades = $DB->get_records_menu(self::TABELA_UNIDADE, null, '', 'id, title');
            $saida['unidades'] = comum::nomes($saida['unidadecurricularids'], $unidades);
            $vinculos = self::elementos_por_ementa()[$id] ?? [];
            $saida['elementosids'] = array_column($vinculos, 'id');
            $saida['elementos'] = array_column($vinculos, 'name');
        }
        if ($campo === self::ELEMENTO) {
            $ementas = $DB->get_records_menu(self::TABELA_EMENTA, null, '', 'id, title');
            $unidades = $DB->get_records_menu(self::TABELA_UNIDADE, null, '', 'id, title');
            $competencias = $DB->get_records_menu(competencias::TABELA_COMPETENCIA, null, '', 'id, title');
            $contextos = $DB->get_records_menu(estrutura::TABELA_CONTEXTO, null, '', 'id, title');
            $tiposconteudo = $DB->get_records_menu(self::TABELA_TIPO_CONTEUDO, null, '', 'id, name');
            $saida['ementas'] = comum::nomes($saida['ementaids'], $ementas);
            $saida['unidadecurricularids'] = self::ids_das_ementas($saida['ementaids'], self::unidades_por_ementa());
            $saida['unidades'] = comum::nomes($saida['unidadecurricularids'], $unidades);
            $saida['contextos'] = comum::nomes($saida['contextoids'], $contextos);
            $saida['competenciaids'] = self::competencias_dos_contextos($saida['contextoids'],
                self::competencias_por_contexto());
            $saida['competencias'] = comum::nomes($saida['competenciaids'], $competencias);
            $saida['tiposconteudo'] = comum::nomes($saida['tipoconteudoids'], $tiposconteudo);
        }
        return $saida;
    }

    /**
     * Valida e grava um tipo de unidade didática.
     *
     * @param array $dados name, title, id
     * @param int $userid
     * @return int
     */
    public static function salvar_tipo(array $dados, int $userid): int {
        // O tipo de unidade não tem campo Nome na tela: o código é o rótulo (§16).
        return comum::salvar_cadastro(self::TABELA_TIPO, $dados, $userid, self::PREFIXO_TIPO, [
            'nome_do_codigo' => true,
        ]);
    }

    /**
     * Valida e grava uma unidade didática ligada a um tipo existente.
     *
     * @param array $dados name, title, tipoid, id
     * @param int $userid
     * @return int
     */
    public static function salvar_unidade(array $dados, int $userid): int {
        global $DB;
        // O formulário manda o tipo pelo nome (as quatro categorias fixas); o CSV
        // continua mandando `tipoid` já resolvido pelo código.
        $tiponome = trim((string) ($dados['tiponome'] ?? ''));
        if ($tiponome !== '') {
            $tipoid = self::tipo_por_nome($tiponome, $userid);
            $dados['tipoid'] = $tipoid;
        } else {
            $tipoid = (int) ($dados['tipoid'] ?? 0);
            if ($tipoid <= 0) {
                throw new \moodle_exception('erro_uc_tipo_obrigatorio', 'local_gestaoacademica');
            }
            if (!$DB->record_exists(self::TABELA_TIPO, ['id' => $tipoid])) {
                throw new \moodle_exception('erro_uc_tipo_invalido', 'local_gestaoacademica');
            }
        }
        // A unidade não pede Nome na tela: o Título (código) é o rótulo (§6) e o
        // CSV não tem coluna `nome`. Com o código já definido, o nome nasce dele —
        // sem código no cadastro novo, `validar_cadastro()` gera o próximo e o
        // nome é derivado em seguida por `comum::registro_cadastro()`.
        $codigo = trim((string) ($dados['title'] ?? ''));
        if ($codigo === '' && (int) ($dados['id'] ?? 0) <= 0) {
            $codigo = self::proximo_codigo(self::UNIDADE);
        }
        if ($codigo !== '') {
            $dados['title'] = $codigo;
            if (trim((string) ($dados['name'] ?? '')) === '') {
                $dados['name'] = $codigo;
            }
        }
        // A sigla da unidade é opcional (até 8 caracteres), como nos demais
        // cadastros: `comum::salvar_cadastro()` normaliza o valor do payload.
        // A cor é a chave da paleta usada no card da matriz; o valor fora da
        // paleta é recusado em vez de virar uma cor qualquer em silêncio.
        $cor = trim((string) ($dados['cor'] ?? ''));
        if ($cor !== '' && !in_array($cor, self::CORES, true)) {
            throw new \moodle_exception('erro_unidade_cor', 'local_gestaoacademica');
        }
        unset($dados['cor']);
        // Ocupações (e os perfis e certificações herdados delas) são do currículo,
        // não da unidade: o que vier no payload é descartado.
        unset($dados['ocupacaoids'], $dados['perfilids'], $dados['certificacaoids']);
        $extras = [
            'tipoid' => $tipoid,
            'cor' => $cor,
        ];
        // Ficha do projeto didático e da atividade complementar: os textos
        // (caracterização e recursos) e as atividades, com os campos da categoria
        // (`campos_da_ficha()`). A tela manda as duas chaves; o CSV (sem elas) e a
        // unidade de outra categoria preservam o que está gravado.
        if (array_key_exists('projetocampos', $dados) || array_key_exists('projetoatividades', $dados)) {
            $nometipo = (string) $DB->get_field(self::TABELA_TIPO, 'name', ['id' => $tipoid], IGNORE_MISSING);
            $camposdaficha = self::campos_da_ficha($nometipo);
            if ($camposdaficha !== null) {
                $informados = $dados['projetocampos'] ?? [];
                if (is_string($informados)) {
                    $decodificados = json_decode($informados, true);
                    $informados = is_array($decodificados) ? $decodificados : [];
                }
                $camposprojeto = [];
                foreach ($camposdaficha as $campoprojeto) {
                    $camposprojeto[$campoprojeto] = trim((string) (
                        is_array($informados) ? ($informados[$campoprojeto] ?? '') : ''
                    ));
                }
                // A modalidade da atividade complementar é uma das opções fixas
                // (vazia = não escolhida): o seletor da tela não protege o payload.
                if (
                    isset($camposprojeto['modalidade']) && $camposprojeto['modalidade'] !== ''
                        && !array_key_exists($camposprojeto['modalidade'], self::MODALIDADES_ATIVIDADE)
                ) {
                    throw new \moodle_exception('erro_atividade_modalidade_invalida', 'local_gestaoacademica');
                }
                // As atividades não se relacionam com conteúdos curriculares nem
                // têm etapa ou local: o JSON guarda só o título de cada uma.
                $atividades = self::normalizar_atividades($dados['projetoatividades'] ?? []);
                $extras['projetocampos'] = json_encode($camposprojeto, JSON_UNESCAPED_UNICODE);
                $extras['projetoatividades'] = json_encode($atividades, JSON_UNESCAPED_UNICODE);
            }
        }
        unset($dados['projetocampos'], $dados['projetoatividades']);
        return comum::salvar_cadastro(self::TABELA_UNIDADE, $dados, $userid, self::PREFIXO_UNIDADE, [
            'sigla' => true,
            'extras' => $extras,
        ]);
    }

    /**
     * Valida e grava uma ementa, com as unidades didáticas em JSON.
     *
     * @param array $dados name, title, unidadecurricularids, id
     * @param int $userid
     * @return int
     */
    public static function salvar_ementa(array $dados, int $userid): int {
        global $DB;
        $ids = comum::ids_array($dados['unidadecurricularids'] ?? []);
        if (!$ids) {
            throw new \moodle_exception('erro_ementa_unidade_obrigatoria', 'local_gestaoacademica');
        }
        comum::validar_ids($ids, self::TABELA_UNIDADE, 'erro_ementa_unidade_invalida');
        // A ementa não pede Nome: o Título (código) é o rótulo e a descrição é opcional.
        return comum::salvar_cadastro(self::TABELA_EMENTA, $dados, $userid, self::PREFIXO_EMENTA, [
            'nome_do_codigo' => true,
            'extras' => ['unidadecurricularids' => json_encode($ids)],
        ]);
    }

    /**
     * Valida e grava um conteúdo curricular, com ementas, competências e
     * tipos de conteúdo em JSON.
     *
     * A ementa é obrigatória; os **contextos ocupacionais**, o **tipo de conteúdo**
     * e a **natureza** (Te/Pr) são opcionais. O conteúdo não se relaciona mais com
     * competências: elas são herdadas dos contextos ocupacionais escolhidos.
     *
     * @param array $dados name, title, ementaids, contextoids, tipoconteudonome,
     *                    tipoconteudoids (CSV/legado), teoria, pratica, id
     * @param int $userid
     * @return int
     */
    public static function salvar_elemento(array $dados, int $userid): int {
        $ementaids = comum::ids_array($dados['ementaids'] ?? []);
        $contextoids = comum::ids_array($dados['contextoids'] ?? []);
        // O formulário manda a categoria fixa pelo nome (Conceitual, Procedimental ou
        // Atitudinal); o CSV e o legado continuam mandando os ids já resolvidos.
        $tipoconteudonome = trim((string) ($dados['tipoconteudonome'] ?? ''));
        $tipoconteudoids = $tipoconteudonome !== ''
            ? [self::tipo_conteudo_por_nome($tipoconteudonome, $userid)]
            : comum::ids_array($dados['tipoconteudoids'] ?? []);
        // Te e Pr são independentes, mas ao menos um precisa estar marcado: o
        // conteúdo que não é teórico nem prático não tem lugar no plano.
        $teoria = !empty($dados['teoria']) ? 1 : 0;
        $pratica = !empty($dados['pratica']) ? 1 : 0;
        if (!$ementaids) {
            throw new \moodle_exception('erro_elemento_ementa_obrigatoria', 'local_gestaoacademica');
        }
        comum::validar_ids($ementaids, self::TABELA_EMENTA, 'erro_elemento_ementa_invalida');
        comum::validar_ids($contextoids, estrutura::TABELA_CONTEXTO, 'erro_elemento_contexto_invalido');
        comum::validar_ids($tipoconteudoids, self::TABELA_TIPO_CONTEUDO, 'erro_elemento_tipo_conteudo_invalido');
        $dados['tipoconteudoids'] = $tipoconteudoids;
        // Sem campo Nome na tela: o Título é o rótulo. Na edição o nome gravado é
        // preservado (e o CSV pode importar sem `nome`).
        return comum::salvar_cadastro(self::TABELA_ELEMENTO, $dados, $userid, self::PREFIXO_ELEMENTO, [
            'nome_do_codigo' => true,
            'extras' => [
                'ementaids' => json_encode($ementaids),
                'contextoids' => json_encode($contextoids),
                'tipoconteudoids' => json_encode($tipoconteudoids),
                'teoria' => $teoria,
                'pratica' => $pratica,
            ],
        ]);
    }

    /**
     * Exclui um item do currículo, limpando as referências em cascata.
     *
     * @param string $campo tipo_uc|unidade|ementa|elemento
     * @param int $id
     * @param int $userid quem excluiu
     */
    public static function excluir(string $campo, int $id, int $userid): void {
        global $DB;
        $tabela = self::tabela($campo);
        if ($id <= 0 || !$DB->record_exists($tabela, ['id' => $id])) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        if ($campo === self::TIPO) {
            if ($DB->record_exists(self::TABELA_UNIDADE, ['tipoid' => $id])) {
                throw new \moodle_exception('erro_uc_tipo_em_uso', 'local_gestaoacademica');
            }
            $DB->delete_records($tabela, ['id' => $id]);
            return;
        }
        if ($campo === self::ELEMENTO) {
            // A gestão de conteúdo relaciona capítulos a conteúdos curriculares; sem
            // esta limpeza a relação ficaria apontando para um id inexistente.
            livro_digital::remover_conteudo($id);
            // A questão do banco deixa de citar o conteúdo excluído.
            classificador::remover_relacao_conteudo($id);
            // Relacionamento da pergunta da modalidade de formulário do tipo Enquete.
            enquetes::remover_metadado('conteudoids', $id);
            $DB->delete_records($tabela, ['id' => $id]);
            return;
        }
        // Moodle não tem $DB->transaction(): abre a transação delegada e fecha no fim.
        $transacao = $DB->start_delegated_transaction();
        try {
            if ($campo === self::UNIDADE) {
                self::remover_da_ementa($id, $userid);
                // O currículo da gestão curricular aponta para a mesma unidade:
                // sem esta limpeza sobram vínculos e pré-requisitos órfãos (§16).
                curriculos::remover_unidade($id, $userid);
                // A gestão de conteúdo relaciona capítulos à unidade didática.
                livro_digital::remover_unidade($id);
                // A escolha de unidade saiu da modalidade de enquete (o upgrade
                // 2026110418 descartou a coluna `unidadeids`): limpar a coluna
                // inexistente quebrava a exclusão. A unidade hoje é escolha única
                // da enquete, em `unidadeid`.
                $DB->set_field_select(enquetes::TABELA_ENQUETE, 'unidadeid', 0, 'unidadeid = ?', [$id]);
                // Relacionamento da pergunta da modalidade de formulário do tipo Enquete.
                enquetes::remover_metadado('unidadeids', $id);
            } else {
                // A ementa também pode estar relacionada a um capítulo.
                livro_digital::remover_ementa($id);
                enquetes::remover_metadado('ementaids', $id);
                self::remover_da_elemento($id, $userid);
            }
            $DB->delete_records($tabela, ['id' => $id]);
            $transacao->allow_commit();
        } catch (\Throwable $e) {
            $transacao->rollback($e);
            throw $e;
        }
    }

    /**
     * Exclui a unidade didática com as ementas e os conteúdos curriculares dela.
     *
     * Só sai o que é **só** desta unidade: a ementa que também cita outra unidade
     * fica (perde só a ligação com esta) e o conteúdo curricular que também está
     * numa ementa mantida fica (perde só as ementas excluídas). Cada registro passa
     * pelo `excluir()` da sua etapa — com as limpezas de currículo, gestão de
     * conteúdo e itens avaliativos — numa transação só: ou sai tudo, ou nada.
     *
     * @param int $id unidade didática
     * @param int $userid quem excluiu
     * @return array{ementas: int, conteudos: int, ementasmantidas: int, conteudosmantidos: int}
     */
    public static function excluir_com_conteudo(int $id, int $userid): array {
        global $DB;
        if ($id <= 0 || !$DB->record_exists(self::TABELA_UNIDADE, ['id' => $id])) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $plano = self::plano_exclusao_com_conteudo($id);
        $transacao = $DB->start_delegated_transaction();
        try {
            foreach ($plano['conteudos'] as $conteudoid) {
                self::excluir(self::ELEMENTO, $conteudoid, $userid);
            }
            foreach ($plano['ementas'] as $ementaid) {
                self::excluir(self::EMENTA, $ementaid, $userid);
            }
            self::excluir(self::UNIDADE, $id, $userid);
            $transacao->allow_commit();
        } catch (\Throwable $e) {
            $transacao->rollback($e);
            throw $e;
        }
        return [
            'ementas' => count($plano['ementas']),
            'conteudos' => count($plano['conteudos']),
            'ementasmantidas' => $plano['ementasmantidas'],
            'conteudosmantidos' => $plano['conteudosmantidos'],
        ];
    }

    /**
     * O que a exclusão em cascata da unidade alcança (a mesma regra da tela).
     *
     * @param int $id unidade didática
     * @return array{ementas: int[], conteudos: int[], ementasmantidas: int, conteudosmantidos: int}
     */
    private static function plano_exclusao_com_conteudo(int $id): array {
        global $DB;
        $ementas = [];
        $mantidas = 0;
        foreach ($DB->get_records(self::TABELA_EMENTA, null, 'id ASC', 'id, unidadecurricularids') as $ementa) {
            $unidadesdaementa = comum::ids_array($ementa->unidadecurricularids ?? '[]');
            if (!in_array($id, $unidadesdaementa, true)) {
                continue;
            }
            if (count($unidadesdaementa) === 1) {
                $ementas[] = (int) $ementa->id;
            } else {
                $mantidas++;
            }
        }
        $conteudos = [];
        $conteudosmantidos = 0;
        if ($ementas) {
            foreach ($DB->get_records(self::TABELA_ELEMENTO, null, 'id ASC', 'id, ementaids') as $elemento) {
                $ementasdoconteudo = comum::ids_array($elemento->ementaids ?? '[]');
                if (!array_intersect($ementasdoconteudo, $ementas)) {
                    continue;
                }
                if (!array_diff($ementasdoconteudo, $ementas)) {
                    $conteudos[] = (int) $elemento->id;
                } else {
                    $conteudosmantidos++;
                }
            }
        }
        return ['ementas' => $ementas, 'conteudos' => $conteudos,
            'ementasmantidas' => $mantidas, 'conteudosmantidos' => $conteudosmantidos];
    }

    /**
     * Exclui conteúdos curriculares em lote: todos ou só os selecionados.
     *
     * Chamado pela ação `unidade_excluir_elementos` (§16). Cada linha passa por
     * `excluir()` e o lote inteiro roda em uma transação: ou some tudo, ou nada.
     *
     * @param int $userid
     * @param int[] $ids ids marcados na lista; vazio exclui todos os conteúdos curriculares
     * @return int quantos conteúdos curriculares foram excluídos
     */
    public static function excluir_elementos(int $userid, array $ids = []): int {
        global $DB;
        $ids = comum::ids_array($ids);
        if (!$ids) {
            // get_records com o campo id devolve as chaves prontas: sem SQL específico de
            // banco e sem depender da ordem de exclusão.
            $ids = array_keys($DB->get_records(self::TABELA_ELEMENTO, null, '', 'id'));
        }
        if (!$ids) {
            return 0;
        }
        $excluidos = 0;
        $transacao = $DB->start_delegated_transaction();
        try {
            foreach ($ids as $id) {
                // A seleção pode estar desatualizada: id que já não existe é ignorado.
                if (!$DB->record_exists(self::TABELA_ELEMENTO, ['id' => $id])) {
                    continue;
                }
                self::excluir(self::ELEMENTO, (int) $id, $userid);
                $excluidos++;
            }
            $transacao->allow_commit();
        } catch (\Throwable $e) {
            $transacao->rollback($e);
            throw $e;
        }
        return $excluidos;
    }

    /**
     * Remove um contexto ocupacional da lista JSON dos conteúdos curriculares.
     *
     * Chamado por `estrutura::excluir()` para não deixar referência órfã.
     *
     * @param int $contextoid
     * @param int $userid
     */
    public static function remover_contexto(int $contextoid, int $userid): void {
        comum::remover_id_json(self::TABELA_ELEMENTO, 'contextoids', $contextoid, $userid);
    }

    /**
     * Competências de cada contexto ocupacional (uma consulta).
     *
     * @return array contextoid => int[] competenciaids
     */
    public static function competencias_por_contexto(): array {
        global $DB;
        $saida = [];
        foreach ($DB->get_records(estrutura::TABELA_CONTEXTO, null, '', 'id, competenciaids') as $contexto) {
            $saida[(int) $contexto->id] = comum::ids_array($contexto->competenciaids ?? '[]');
        }
        return $saida;
    }

    /**
     * Competências herdadas por um conteúdo: a união das dos contextos dele.
     *
     * @param int[] $contextoids
     * @param array $porcontexto saída de {@see competencias_por_contexto()}
     * @return int[]
     */
    public static function competencias_dos_contextos(array $contextoids, array $porcontexto): array {
        $ids = [];
        foreach ($contextoids as $contextoid) {
            foreach ($porcontexto[(int) $contextoid] ?? [] as $competenciaid) {
                $ids[$competenciaid] = $competenciaid;
            }
        }
        return array_values($ids);
    }

    /**
     * Competências herdadas de cada conteúdo curricular, pelos contextos ocupacionais.
     *
     * O conteúdo curricular se relaciona com **contextos ocupacionais**; as
     * competências que os relatórios e o cronograma contam são as desses contextos.
     *
     * @param \stdClass[] $elementos registros com `id` e `contextoids`
     * @return array elementoid => int[] competenciaids
     */
    public static function competencias_dos_conteudos(array $elementos): array {
        $porcontexto = self::competencias_por_contexto();
        $saida = [];
        foreach ($elementos as $elemento) {
            $saida[(int) $elemento->id] = self::competencias_dos_contextos(
                comum::ids_array($elemento->contextoids ?? '[]'), $porcontexto);
        }
        return $saida;
    }

    /**
     * Ids das unidades didáticas de cada ementa.
     *
     * @return array<int, int[]> id da ementa => ids das unidades
     */
    private static function unidades_por_ementa(): array {
        global $DB;
        $mapa = [];
        foreach ($DB->get_records(self::TABELA_EMENTA, null, 'id ASC', 'id, unidadecurricularids') as $ementa) {
            $mapa[(int) $ementa->id] = comum::ids_array($ementa->unidadecurricularids);
        }
        return $mapa;
    }

    /**
     * Unidades didáticas das ementas de um elemento, sem repetição e na ordem.
     *
     * @param int[] $ementaids
     * @param array<int, int[]> $mapa id da ementa => ids das unidades
     * @return int[]
     */
    private static function ids_das_ementas(array $ementaids, array $mapa): array {
        $ids = [];
        foreach ($ementaids as $ementaid) {
            foreach ($mapa[$ementaid] ?? [] as $unidadeid) {
                $ids[$unidadeid] = $unidadeid;
            }
        }
        return array_values($ids);
    }

    /**
     * Conteúdos curriculares agrupados pelo id da ementa escolhida.
     *
     * O vínculo fica no JSON do elemento; percorrer a tabela é o que mostra, no
     * detalhe da ementa, quem a utiliza e permite abrir cada elemento
     * (AGENTS.md §16).
     *
     * @return array<int, array<int, array{id: int, name: string}>> id da ementa => elementos
     */
    private static function elementos_por_ementa(): array {
        global $DB;
        $mapa = [];
        foreach ($DB->get_records(self::TABELA_ELEMENTO, null, 'title ASC, id ASC') as $elemento) {
            foreach (comum::ids_array($elemento->ementaids) as $ementaid) {
                $mapa[$ementaid][] = ['id' => (int) $elemento->id, 'name' => (string) $elemento->title];
            }
        }
        return $mapa;
    }

    /**
     * Remove uma unidade didática da lista JSON das ementas que a usavam.
     *
     * @param int $unidadeid
     * @param int $userid
     */
    private static function remover_da_ementa(int $unidadeid, int $userid): void {
        comum::remover_id_json(self::TABELA_EMENTA, 'unidadecurricularids', $unidadeid, $userid);
    }

    /**
     * Remove uma ementa da lista JSON dos conteúdos curriculares que a usavam.
     *
     * @param int $ementaid
     * @param int $userid
     */
    private static function remover_da_elemento(int $ementaid, int $userid): void {
        comum::remover_id_json(self::TABELA_ELEMENTO, 'ementaids', $ementaid, $userid);
    }

    /**
     * Formato público de um item do currículo.
     *
     * @param \stdClass $registro
     * @param string $campo tipo_uc|unidade|ementa|elemento
     * @return array
     */
    private static function formatar(\stdClass $registro, string $campo): array {
        $saida = [
            'id' => (int) $registro->id,
            'entidade' => $campo,
            'name' => (string) $registro->title,
            'title' => (string) $registro->title,
            'description' => (string) ($registro->description ?? ''),
            'timecreated' => (int) $registro->timecreated,
            'timemodified' => (int) $registro->timemodified,
            'arquivado' => !empty($registro->arquivado),
        ];
        if ($campo === self::UNIDADE) {
            $saida['tipoid'] = (int) $registro->tipoid;
            $saida['tiponome'] = '';
            // Sigla opcional da unidade didática (registro anterior a ela sai vazio).
            $saida['sigla'] = (string) ($registro->sigla ?? '');
            // Cor da unidade na matriz da programação (registro anterior sai sem cor).
            $saida['cor'] = (string) ($registro->cor ?? '');
            // Ficha do projeto didático/atividade complementar: os textos e as
            // atividades. A unidade sem ficha gravada sai com as chaves vazias,
            // para a tela não reaproveitar dados de outro registro.
            $camposprojeto = json_decode((string) ($registro->projetocampos ?? ''), true);
            $camposprojeto = is_array($camposprojeto) ? $camposprojeto : [];
            $saida['projetocampos'] = [];
            // Todas as chaves das fichas: a tela lê as da categoria escolhida.
            $todoscampos = array_unique(array_merge(self::PROJETO_CAMPOS, self::ATIVIDADE_CAMPOS, self::ESTAGIO_CAMPOS));
            foreach ($todoscampos as $campoprojeto) {
                $saida['projetocampos'][$campoprojeto] = trim((string) ($camposprojeto[$campoprojeto] ?? ''));
            }
            $saida['projetoatividades'] = self::normalizar_atividades($registro->projetoatividades ?? '');
        }
        if ($campo === self::EMENTA) {
            $saida['unidadecurricularids'] = comum::ids_array($registro->unidadecurricularids);
            $saida['unidades'] = [];
            $saida['elementosids'] = [];
            $saida['elementos'] = [];
        }
        if ($campo === self::ELEMENTO) {
            $saida['ementaids'] = comum::ids_array($registro->ementaids);
            $saida['ementas'] = [];
            $saida['unidadecurricularids'] = [];
            $saida['unidades'] = [];
            $saida['contextoids'] = comum::ids_array($registro->contextoids ?? '[]');
            $saida['contextos'] = [];
            // Competências herdadas dos contextos (só leitura; quem formata preenche).
            $saida['competenciaids'] = [];
            $saida['competencias'] = [];
            // Conteúdos anteriores a esta coluna não têm tipo gravado.
            $saida['tipoconteudoids'] = comum::ids_array($registro->tipoconteudoids ?? '[]');
            $saida['tiposconteudo'] = [];
            // Te/Pr: o que a lista e o formulário mostram; 0/0 só em registro antigo.
            $saida['teoria'] = !empty($registro->teoria);
            $saida['pratica'] = !empty($registro->pratica);
        }
        return $saida;
    }


    /**
     * Campos de texto da ficha da categoria da unidade.
     *
     * O Projeto didático, a Atividade complementar e o Estágio supervisionado
     * têm ficha (caracterização e atividades) gravada nas mesmas colunas; a
     * Disciplina não tem e devolve null.
     *
     * @param string $nometipo nome da categoria da unidade
     * @return string[]|null
     */
    public static function campos_da_ficha(string $nometipo): ?array {
        if ($nometipo === self::TIPO_PROJETO_DIDATICO) {
            return self::PROJETO_CAMPOS;
        }
        if ($nometipo === self::TIPO_ATIVIDADE_COMPLEMENTAR) {
            return self::ATIVIDADE_CAMPOS;
        }
        if ($nometipo === self::TIPO_ESTAGIO_SUPERVISIONADO) {
            return self::ESTAGIO_CAMPOS;
        }
        return null;
    }

    /**
     * Regrava só a ficha de um projeto didático já cadastrado.
     *
     * Usado pela importação do documento do projeto (Arquivo) quando ele é
     * relacionado com uma unidade existente: Título, tipo, sigla e demais
     * campos ficam como estão. Unidade de outra categoria é recusada, para a
     * ficha não ir parar numa disciplina.
     *
     * @param int $id unidade didática
     * @param array $campos textos da ficha (chaves de `PROJETO_CAMPOS`)
     * @param array $atividades lista de atividades
     * @param int $userid
     * @return void
     */
    public static function salvar_ficha_projeto(int $id, array $campos, array $atividades, int $userid): void {
        global $DB;
        $registro = $DB->get_record(self::TABELA_UNIDADE, ['id' => $id], 'id, tipoid', MUST_EXIST);
        $nometipo = (string) $DB->get_field(self::TABELA_TIPO, 'name', ['id' => (int) $registro->tipoid]);
        if ($nometipo !== self::TIPO_PROJETO_DIDATICO) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $camposprojeto = [];
        foreach (self::PROJETO_CAMPOS as $campoprojeto) {
            $camposprojeto[$campoprojeto] = trim((string) ($campos[$campoprojeto] ?? ''));
        }
        $DB->update_record(self::TABELA_UNIDADE, (object) [
            'id' => $id,
            'projetocampos' => json_encode($camposprojeto, JSON_UNESCAPED_UNICODE),
            'projetoatividades' => json_encode(self::normalizar_atividades($atividades), JSON_UNESCAPED_UNICODE),
            'timemodified' => time(),
            'usermodified' => $userid,
        ]);
    }

    /**
     * Normaliza as atividades do projeto didático.
     *
     * A tela manda a lista de atividades e o serviço a regrava inteira; o JSON
     * gravado é sempre uma lista de `{titulo}` — não há etapa nem local, e os
     * recursos são um campo só da ficha (`projetocampos.recursos`). Atividade
     * sem título é linha vazia da tela: não é gravada. O item pode vir como
     * texto (`"Plantio"`) ou objeto (`{"titulo": "Plantio"}`).
     *
     * @param mixed $valor lista de atividades (array ou JSON)
     * @return array
     */
    private static function normalizar_atividades($valor): array {
        if (is_string($valor)) {
            $decodificado = json_decode($valor, true);
            $valor = is_array($decodificado) ? $decodificado : [];
        }
        if (!is_array($valor)) {
            return [];
        }
        $saida = [];
        foreach ($valor as $atividade) {
            $titulo = is_array($atividade)
                ? trim((string) ($atividade['titulo'] ?? ''))
                : (is_scalar($atividade) ? trim((string) $atividade) : '');
            if ($titulo === '') {
                continue;
            }
            $saida[] = ['titulo' => \core_text::substr($titulo, 0, 255)];
        }
        return $saida;
    }

    /**
     * Tabela do campo informado.
     *
     * @param string $campo tipo_uc|unidade|ementa|elemento|tipo_conteudo
     * @return string
     */
    private static function tabela(string $campo): string {
        return comum::tabela_do_campo(self::MAPA, $campo);
    }

    /**
     * Prefixo do código automático do campo informado.
     *
     * @param string $campo tipo_uc|unidade|ementa|elemento|tipo_conteudo
     * @return string
     */
    private static function prefixo(string $campo): string {
        return comum::prefixo_do_campo(self::MAPA, $campo);
    }
}
