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
 * Classificador de itens avaliativos (seção Corpo docente).
 *
 * Relaciona uma questão do banco do Moodle com as funções cognitivas da gestão
 * acadêmica. É a porta de escrita dessa relação: a tela nunca grava direto na
 * tabela.
 *
 * A tabela guarda `tiporelacao`: a questão se relaciona com até quatro
 * **funções cognitivas** (`funcao`) e com até quatro **conteúdos curriculares**
 * (`conteudo`, os elementos da unidade didática). As duas listas são gravadas
 * juntas pela mesma porta, cada uma com o seu limite.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class classificador {
    /** Tabela da relação questão x entidade classificada. */
    public const TABELA = 'local_gestaoacademica_classificador_relacao';
    /** Tabela das funções cognitivas. */
    public const TABELA_FUNCAO = 'local_gestaoacademica_funcao_cognitiva';

    /** Tipo de relação com a função cognitiva. */
    public const FUNCAO = 'funcao';

    /** Limite de funções cognitivas por questão. */
    public const MAX_FUNCOES = 4;

    /** Tipo de relação com o conteúdo curricular (elemento da unidade didática). */
    public const CONTEUDO = 'conteudo';

    /** Limite de conteúdos curriculares por questão. */
    public const MAX_CONTEUDOS = 4;

    /** Capability do Moodle para ler o banco de questões do contexto inteiro. */
    public const CAP_VER_BANCO = 'moodle/question:viewall';

    /** Capability do Moodle para ler apenas as próprias questões do banco. */
    public const CAP_VER_PROPRIAS = 'moodle/question:viewmine';

    /**
     * Categorias de questões de todos os bancos, com a quantidade de questões.
     *
     * @return array
     */
    public static function categorias(int $userid = 0): array {
        global $DB;

        $sql = "SELECT qc.id, qc.name, qc.contextid, ctx.contextlevel,
                       c.fullname AS coursename, cc.name AS categoryname,
                       (SELECT COUNT(DISTINCT qbe.id)
                          FROM {question_bank_entries} qbe
                          JOIN {question_versions} qv ON qv.questionbankentryid = qbe.id
                         WHERE qbe.questioncategoryid = qc.id) AS questioncount
                  FROM {question_categories} qc
                  JOIN {context} ctx ON ctx.id = qc.contextid
             LEFT JOIN {course} c ON c.id = ctx.instanceid AND ctx.contextlevel = :courselevel
             LEFT JOIN {course_categories} cc ON cc.id = ctx.instanceid AND ctx.contextlevel = :categorylevel
              ORDER BY qc.sortorder ASC, qc.name ASC";
        $registros = $DB->get_records_sql($sql, [
            'courselevel' => CONTEXT_COURSE,
            'categorylevel' => CONTEXT_COURSECAT,
        ]);

        $categorias = [];
        foreach ($registros as $registro) {
            // Só os bancos que o usuário pode ver (§14): a lista de categorias não
            // pode revelar o banco privado de outro curso.
            $contexto = \context::instance_by_id((int) $registro->contextid, IGNORE_MISSING);
            if (!$contexto || !self::pode_ver_contexto($contexto, $userid)) {
                continue;
            }
            $categorias[] = [
                'id' => (int) $registro->id,
                // A categoria do banco de questões tem `name` (não `title`): ler a
                // coluna errada deixava o nome em branco na lista.
                'name' => format_string($registro->name),
                'bank' => self::nome_banco($registro),
                'questioncount' => (int) $registro->questioncount,
            ];
        }
        return $categorias;
    }

    /**
     * Nome legível do banco de questões ao qual a categoria pertence.
     *
     * @param \stdClass $categoria registro da consulta de categorias
     * @return string
     */
    private static function nome_banco(\stdClass $categoria): string {
        switch ((int) $categoria->contextlevel) {
            case CONTEXT_SYSTEM:
                return get_string('coresystem');
            case CONTEXT_COURSECAT:
                return format_string((string) $categoria->categoryname);
            case CONTEXT_COURSE:
                return format_string((string) $categoria->coursename);
            default:
                return get_string('pluginname', 'local_gestaoacademica');
        }
    }

    /**
     * Questões (versão atual) de uma categoria, com as relações já gravadas.
     *
     * `pendente` é verdadeiro quando a questão ainda não tem nenhuma função
     * cognitiva relacionada.
     *
     * @param int $categoriaid categoria do banco de questões
     * @param bool $formatar falso devolve o nome cru (exportação CSV)
     * @return array
     */
    public static function questoes(int $categoriaid, bool $formatar = true, int $userid = 0): array {
        global $DB, $USER;

        // A categoria também é um id do cliente: sem o direito de ler o banco dela
        // a lista não sai (§14).
        $contexto = self::verificar_categoria($categoriaid, $userid);

        // A capability `viewmine` abre o banco, mas só as questões do próprio autor (GA-02): a
        // lista e o CSV (enunciado e alternativas) não podem mostrar as questões
        // de outra pessoa a quem não tem `viewall`, a mesma regra de
        // `acesso_questao()` para a questão avulsa.
        $leitor = $userid ?: (int) $USER->id;
        $somenteproprias = !has_capability(self::CAP_VER_BANCO, $contexto, $leitor);
        $params = ['categoryid' => $categoriaid];
        $filtroautor = '';
        if ($somenteproprias) {
            $filtroautor = ' AND q.createdby = :autor';
            $params['autor'] = $leitor;
        }

        $sql = "SELECT q.id, q.name, q.qtype, qv.status
                  FROM {question_bank_entries} qbe
                  JOIN {question_versions} qv ON qv.questionbankentryid = qbe.id
                  JOIN {question} q ON q.id = qv.questionid
                 WHERE qbe.questioncategoryid = :categoryid{$filtroautor}
                   AND qv.version = (SELECT MAX(qv2.version) FROM {question_versions} qv2
                                      WHERE qv2.questionbankentryid = qbe.id)
              ORDER BY q.name ASC, q.id ASC";
        $registros = $DB->get_records_sql($sql, $params);
        if (!$registros) {
            return [];
        }

        $ids = array_map('intval', array_keys($registros));
        $funcoes = self::relacoes_das_questoes($ids);
        $conteudos = self::conteudos_das_questoes($ids);

        $questoes = [];
        foreach ($registros as $registro) {
            $questao = [
                'id' => (int) $registro->id,
                // O nome da questão é `question.name`; usar `title` deixava a lista
                // mostrando só o tipo da questão.
                'name' => $formatar ? format_string($registro->name) : (string) $registro->name,
                'qtypename' => self::nome_qtype((string) $registro->qtype),
                'status' => (string) $registro->status,
                'funcoes' => $funcoes[(int) $registro->id] ?? [],
                'conteudos' => $conteudos[(int) $registro->id] ?? [],
            ];
            // "Pendente" continua sendo sem função cognitiva: é a classificação que
            // o perfil cognitivo usa; o conteúdo é relação a mais.
            $questao['pendente'] = $questao['funcoes'] === [];
            $questoes[] = $questao;
        }
        return $questoes;
    }

    /**
     * CSV das questões da categoria com as relações já gravadas.
     *
     * São questões e relações do banco do Moodle, então o arquivo não é entidade
     * de `csv::ENTIDADES`: é só de **leitura** (não há upload em massa), no mesmo
     * formato das demais exportações (§16), para a gestão conferir o que está
     * classificado. Além das colunas da importação, o arquivo leva o **enunciado**
     * e as **alternativas** da questão — o conteúdo que a tela mostra ao escolher
     * a categoria. O gabarito **não** entra no CSV.
     *
     * @param int $categoriaid categoria do banco de questões
     * @return string CSV com BOM
     */
    public static function csv(int $categoriaid, int $userid = 0): string {
        global $DB;

        $questoes = self::questoes($categoriaid, false, $userid);
        if (!$questoes) {
            return csv::montar(self::CSV_EXPORTACAO, []);
        }

        // Enunciado e alternativas em duas consultas para a categoria inteira: a
        // exportação é leitura e não passa pelo detalhe da questão, que confere
        // permissão item a item e recalcula o gabarito.
        $ids = array_map(static fn(array $questao): int => (int) $questao['id'], $questoes);
        [$sqlquestoes, $paramsquestoes] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'gexpq');
        $textos = $DB->get_records_select(
            'question',
            "id {$sqlquestoes}",
            $paramsquestoes,
            '',
            'id, questiontext'
        );
        [$sqlrespostas, $paramsrespostas] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'gresp');
        $respostas = $DB->get_records_select(
            'question_answers',
            "question {$sqlrespostas}",
            $paramsrespostas,
            'question ASC, id ASC',
            'id, question, answer'
        );

        $alternativas = [];
        foreach ($respostas as $resposta) {
            $alternativas[(int) $resposta->question][] = self::texto_do_csv((string) $resposta->answer);
        }

        $linhas = [];
        foreach ($questoes as $questao) {
            $questionid = (int) $questao['id'];
            $linhas[] = [
                (string) $questao['id'],
                $questao['name'],
                self::texto_do_csv((string) ($textos[$questionid]->questiontext ?? '')),
                implode('|', $alternativas[$questionid] ?? []),
                $questao['qtypename'],
                $questao['status'],
                implode('|', $questao['funcoes']),
                implode('|', $questao['conteudos']),
            ];
        }
        return csv::montar(self::CSV_EXPORTACAO, $linhas);
    }

    /**
     * Texto do banco de questões em uma linha, para o CSV.
     *
     * Enunciado e alternativas são HTML (com as fórmulas em TeX): no arquivo sai
     * o texto puro, sem marcação, para a planilha ficar legível. As quebras de
     * linha viram espaço para manter uma linha por questão.
     *
     * @param string $html
     * @return string
     */
    private static function texto_do_csv(string $html): string {
        $texto = preg_replace('/\s+/u', ' ', html_to_text($html, 0));
        return trim((string) $texto);
    }

    /** Colunas do arquivo de importação das relações. */
    public const CSV_CABECALHO = ['questao', 'pergunta', 'tipo', 'situacao', 'funcoes'];
    /** Cabeçalho do arquivo de exemplo: o da importação mais os conteúdos. */
    public const CSV_MODELO = ['questao', 'pergunta', 'tipo', 'situacao', 'funcoes', 'conteudos'];

    /**
     * Colunas da exportação: as da importação mais o conteúdo da questão.
     *
     * O arquivo exportado continua reimportável — a importação aceita as duas
     * versões e ignora `enunciado`/`alternativas`, que vêm do banco do Moodle.
     */
    public const CSV_EXPORTACAO = ['questao', 'pergunta', 'enunciado', 'alternativas',
        'tipo', 'situacao', 'funcoes', 'conteudos'];

    /**
     * Coluna opcional da importação: os conteúdos curriculares. Arquivo sem ela
     * (o formato anterior) importa só as funções e preserva os conteúdos gravados.
     */
    public const CSV_OPCIONAIS = ['conteudos'];

    /**
     * Arquivo de exemplo da importação: cabeçalho e a primeira questão da
     * categoria com as relações que ela já tem.
     *
     * O exemplo é reimportável: a linha aponta uma questão real da categoria e
     * repete as relações gravadas, então importar o modelo não muda nada.
     *
     * @param int $categoriaid categoria do banco de questões
     * @return string CSV com BOM
     */
    public static function modelo_csv(int $categoriaid, int $userid = 0): string {
        $questoes = self::questoes($categoriaid, false, $userid);
        $primeira = $questoes[0] ?? null;
        $linha = [
            $primeira ? (string) $primeira['id'] : '0',
            $primeira ? $primeira['name'] : 'Questão de exemplo',
            $primeira ? $primeira['qtypename'] : 'Múltipla escolha',
            $primeira ? $primeira['status'] : 'ready',
            $primeira ? implode('|', $primeira['funcoes']) : '',
            $primeira ? implode('|', $primeira['conteudos']) : '',
        ];
        return csv::montar(self::CSV_MODELO, [$linha]);
    }

    /**
     * Prévia da importação: linhas válidas, erros por linha e as primeiras linhas.
     *
     * Nada é gravado aqui; a importação relê o arquivo e repete a validação, para
     * não confiar no que a tela devolveu.
     *
     * @param int $categoriaid categoria do banco de questões
     * @param string $conteudo CSV enviado
     * @return array{validas: int, erros: array, colunas: string[], amostra: array}
     */
    public static function previa_csv(int $categoriaid, string $conteudo, int $userid = 0): array {
        self::verificar_categoria($categoriaid, $userid);
        $leitura = self::ler_csv($conteudo, $categoriaid);
        return [
            'validas' => count($leitura['validas']),
            'erros' => $leitura['erros'],
            'colunas' => $leitura['colunas'],
            'amostra' => $leitura['amostra'],
        ];
    }

    /**
     * Importa as relações do arquivo, substituindo as listas de cada questão.
     *
     * Cada linha é uma questão da categoria com as funções cognitivas; a
     * gravação usa `salvar_relacoes()`, então a linha vale como a tela: a lista
     * é substituída por inteiro (lista vazia limpa as relações da questão).
     *
     * @param int $categoriaid categoria do banco de questões
     * @param string $conteudo CSV enviado
     * @param int $userid
     * @return array{importados: int, erros: array}
     */
    public static function importar_csv(int $categoriaid, string $conteudo, int $userid): array {
        self::verificar_categoria($categoriaid, $userid);
        $leitura = self::ler_csv($conteudo, $categoriaid);
        $importados = 0;
        $erros = $leitura['erros'];
        foreach ($leitura['validas'] as $linha) {
            try {
                self::salvar_relacoes($linha['questionid'], $linha['funcaoids'], $userid, $linha['conteudoids']);
                $importados++;
            } catch (\moodle_exception $e) {
                $erros[] = ['linha' => $linha['linha'], 'erro' => $e->getMessage()];
            }
        }
        return ['importados' => $importados, 'erros' => $erros];
    }

    /**
     * Lê e valida o arquivo das relações.
     *
     * O cabeçalho é lido por nome (qualquer ordem) e precisa ter exatamente as
     * colunas exportadas; a questão é localizada pelo **id** ou pelo nome e cada
     * relação pelo rótulo que a tela mostra (sigla/código/nome da função).
     *
     * @param string $conteudo CSV enviado
     * @param int $categoriaid categoria do banco de questões
     * @return array{validas: array, erros: array, colunas: string[], amostra: array}
     */
    private static function ler_csv(string $conteudo, int $categoriaid): array {
        $conteudo = preg_replace('/^\xEF\xBB\xBF/', '', $conteudo) ?? $conteudo;
        $linhas = preg_split('/\r\n|\n|\r/', $conteudo) ?: [];

        $colunas = [];
        $dados = [];
        foreach ($linhas as $indice => $texto) {
            if (trim($texto) === '') {
                continue;
            }
            $campos = str_getcsv($texto, self::delimitador($texto));
            if (!$colunas) {
                $colunas = array_map(static fn($campo): string => self::rotulo((string) $campo), $campos);
                continue;
            }
            $dados[] = ['linha' => $indice + 1, 'campos' => $campos];
        }

        if (!$colunas) {
            return ['validas' => [], 'erros' => [['linha' => 0, 'erro' => 'O arquivo está vazio.']],
                'colunas' => self::CSV_CABECALHO, 'amostra' => []];
        }
        // O arquivo da exportação traz o conteúdo da questão (enunciado e
        // alternativas) além das colunas da importação: as duas versões são
        // aceitas e coluna fora da lista continua recusada.
        $esperadas = array_map(static fn($campo): string => self::rotulo($campo), self::CSV_CABECALHO);
        $permitidas = array_map(static fn($campo): string => self::rotulo($campo),
            array_merge(self::CSV_EXPORTACAO, self::CSV_OPCIONAIS));
        $faltando = array_diff($esperadas, $colunas);
        $extras = array_diff($colunas, $permitidas);
        if ($faltando || $extras) {
            return [
                'validas' => [],
                'erros' => [['linha' => 1, 'erro' => 'Cabeçalho inválido: use ' . implode(';', self::CSV_CABECALHO) . '.']],
                'colunas' => $colunas,
                'amostra' => [],
            ];
        }

        $questoes = [];
        foreach (self::questoes($categoriaid, false) as $questao) {
            $questoes[(int) $questao['id']] = (int) $questao['id'];
            $questoes['nome:' . self::chave((string) $questao['name'])] = (int) $questao['id'];
        }
        $funcoes = self::catalogo();
        $temconteudos = in_array(self::rotulo('conteudos'), $colunas, true);
        $conteudoscatalogo = $temconteudos ? self::catalogo_conteudos() : [];

        $validas = [];
        $erros = [];
        $amostra = [];
        foreach ($dados as $registro) {
            $valores = [];
            foreach ($colunas as $posicao => $coluna) {
                $valores[$coluna] = (string) ($registro['campos'][$posicao] ?? '');
            }
            if (count($amostra) < 5) {
                $amostra[] = array_map(static fn($campo): string => (string) $campo, $registro['campos']);
            }
            $numero = (int) $registro['linha'];
            $referencia = trim($valores['questao'] ?? '');
            $questionid = ctype_digit($referencia)
                ? (int) $referencia
                : (int) ($questoes['nome:' . self::chave($referencia)] ?? 0);
            if ($questionid <= 0 || !isset($questoes[$questionid])) {
                $erros[] = ['linha' => $numero, 'erro' => 'Questão "' . $referencia . '" não existe nesta categoria.'];
                continue;
            }
            $funcaoids = [];
            $invalida = false;
            foreach (self::tokens((string) ($valores['funcoes'] ?? '')) as $token) {
                $id = (int) ($funcoes[self::chave($token)] ?? 0);
                if ($id <= 0) {
                    $erros[] = ['linha' => $numero, 'erro' => 'Função cognitiva não encontrada: ' . $token . '.'];
                    $invalida = true;
                    continue;
                }
                $funcaoids[] = $id;
            }
            if ($invalida) {
                continue;
            }
            $funcaoids = array_values(array_unique($funcaoids));
            if (count($funcaoids) > self::MAX_FUNCOES) {
                $erros[] = ['linha' => $numero, 'erro' => 'A questão aceita no máximo '
                    . self::MAX_FUNCOES . ' funções cognitivas.'];
                continue;
            }
            // Conteúdos curriculares: só quando o arquivo traz a coluna (null preserva).
            $conteudoids = null;
            if ($temconteudos) {
                $conteudoids = [];
                foreach (self::tokens((string) ($valores['conteudos'] ?? '')) as $token) {
                    $id = (int) ($conteudoscatalogo[self::chave($token)] ?? 0);
                    if ($id <= 0) {
                        $erros[] = ['linha' => $numero, 'erro' => 'Conteúdo curricular não encontrado: ' . $token . '.'];
                        $invalida = true;
                        continue;
                    }
                    $conteudoids[] = $id;
                }
                if ($invalida) {
                    continue;
                }
                $conteudoids = array_values(array_unique($conteudoids));
                if (count($conteudoids) > self::MAX_CONTEUDOS) {
                    $erros[] = ['linha' => $numero, 'erro' => 'A questão aceita no máximo '
                        . self::MAX_CONTEUDOS . ' conteúdos curriculares.'];
                    continue;
                }
            }
            $validas[] = [
                'linha' => $numero,
                'questionid' => $questionid,
                'funcaoids' => $funcaoids,
                'conteudoids' => $conteudoids,
            ];
        }
        return ['validas' => $validas, 'erros' => $erros, 'colunas' => $colunas, 'amostra' => $amostra];
    }

    /**
     * Delimitador da linha: ponto e vírgula, com a leitura aceitando vírgula.
     *
     * @param string $linha
     * @return string
     */
    private static function delimitador(string $linha): string {
        return str_contains($linha, ';') ? ';' : ',';
    }

    /**
     * Catálogo de funções cognitivas indexado pelo rótulo normalizado.
     *
     * A função entra pela sigla (o que a tela mostra), pelo código e pelo nome;
     * `Nome#id` também resolve.
     *
     * @return array<string, int> rótulo normalizado => id
     */
    private static function catalogo(): array {
        $saida = [];
        // Ativas primeiro: quando uma sigla ou um nome se repete entre uma função
        // ativa e uma arquivada (PLAN do modelo novo e do antigo), o rótulo
        // resolve para a ativa. A arquivada só resolve por rótulo exclusivo dela, e
        // a gravação recusa relacioná-la de novo (`salvar_relacoes()`).
        $funcoes = self::funcoes();
        usort($funcoes, static fn(array $a, array $b): int => (int) $a['arquivado'] <=> (int) $b['arquivado']);
        foreach ($funcoes as $funcao) {
            foreach ([$funcao['sigla'], $funcao['title'], $funcao['name']] as $rotulo) {
                $chave = self::chave((string) $rotulo);
                if ($chave !== '') {
                    $saida[$chave] ??= (int) $funcao['id'];
                }
            }
            // `Nome#id` e a coluna que traz só o id também resolvem.
            $saida[(string) $funcao['id']] ??= (int) $funcao['id'];
        }
        return $saida;
    }

    /**
     * Catálogo de conteúdos curriculares pelo Título normalizado (e pelo id).
     *
     * @return array<string, int> rótulo normalizado => id
     */
    private static function catalogo_conteudos(): array {
        global $DB;
        $saida = [];
        foreach ($DB->get_records(unidades::TABELA_ELEMENTO, null, 'title ASC, id ASC', 'id, title') as $registro) {
            $chave = self::chave((string) $registro->title);
            if ($chave !== '') {
                $saida[$chave] ??= (int) $registro->id;
            }
            $saida[(string) $registro->id] ??= (int) $registro->id;
        }
        return $saida;
    }

    /**
     * Conteúdos curriculares para a seleção do classificador, com a unidade e a
     * ementa (o Título do conteúdo se repete entre unidades: o contexto
     * desambigua na tela).
     *
     * Os ids de unidade, ementa e **curso acadêmico** alimentam o filtro em
     * cascata da tela (curso → unidade didática → ementa). O curso sai da cadeia
     * curso → vínculo do curso (`curriculoid`) → currículo → unidade.
     *
     * @return array lista de ['id','title','unidades','ementas','unidadeids','ementaids','cursoids','teoria','pratica']
     */
    public static function conteudos(): array {
        $cursosdaunidade = self::cursos_por_unidade();
        $saida = [];
        foreach (unidades::listar_elementos() as $elemento) {
            if (!empty($elemento['arquivado'])) {
                continue;
            }
            $unidadeids = comum::ids_array($elemento['unidadecurricularids'] ?? []);
            $cursoids = [];
            foreach ($unidadeids as $unidadeid) {
                foreach ($cursosdaunidade[$unidadeid] ?? [] as $cursoid) {
                    $cursoids[$cursoid] = $cursoid;
                }
            }
            $saida[] = [
                'id' => (int) $elemento['id'],
                'title' => (string) $elemento['title'],
                'unidades' => array_values($elemento['unidades'] ?? []),
                'ementas' => array_values($elemento['ementas'] ?? []),
                'unidadeids' => $unidadeids,
                'ementaids' => comum::ids_array($elemento['ementaids'] ?? []),
                'cursoids' => array_values($cursoids),
                'teoria' => !empty($elemento['teoria']),
                'pratica' => !empty($elemento['pratica']),
            ];
        }
        return $saida;
    }

    /**
     * Catálogos do filtro dos conteúdos: cursos acadêmicos, unidades didáticas
     * (com os cursos delas) e ementas (com as unidades), só os que têm conteúdo.
     *
     * @param array $conteudos saída de `conteudos()`
     * @return array{cursos: array, unidades: array, ementas: array}
     */
    public static function filtros_conteudos(array $conteudos): array {
        global $DB;
        $cursoids = [];
        $unidadeids = [];
        $ementaids = [];
        foreach ($conteudos as $conteudo) {
            foreach ($conteudo['cursoids'] as $id) {
                $cursoids[$id] = $id;
            }
            foreach ($conteudo['unidadeids'] as $id) {
                $unidadeids[$id] = $id;
            }
            foreach ($conteudo['ementaids'] as $id) {
                $ementaids[$id] = $id;
            }
        }
        $cursosdaunidade = self::cursos_por_unidade();
        $cursos = [];
        if ($cursoids) {
            foreach ($DB->get_records_list('local_gestaoacademica_curso', 'id', array_values($cursoids),
                    'title ASC, id ASC', 'id, title') as $curso) {
                $cursos[] = ['id' => (int) $curso->id, 'title' => (string) $curso->title];
            }
        }
        $unidades = [];
        if ($unidadeids) {
            foreach ($DB->get_records_list(unidades::TABELA_UNIDADE, 'id', array_values($unidadeids),
                    'title ASC, id ASC', 'id, title, sigla') as $unidade) {
                $unidades[] = [
                    'id' => (int) $unidade->id,
                    'title' => (string) $unidade->title,
                    'sigla' => (string) ($unidade->sigla ?? ''),
                    'cursoids' => array_values($cursosdaunidade[(int) $unidade->id] ?? []),
                ];
            }
        }
        $ementas = [];
        if ($ementaids) {
            foreach ($DB->get_records_list(unidades::TABELA_EMENTA, 'id', array_values($ementaids),
                    'title ASC, id ASC', 'id, title, unidadecurricularids') as $ementa) {
                $ementas[] = [
                    'id' => (int) $ementa->id,
                    'title' => (string) $ementa->title,
                    'unidadeids' => comum::ids_array($ementa->unidadecurricularids),
                ];
            }
        }
        return ['cursos' => $cursos, 'unidades' => $unidades, 'ementas' => $ementas];
    }

    /**
     * Cursos acadêmicos de cada unidade didática: curso → vínculo do curso →
     * currículo → vínculo do currículo → unidade.
     *
     * @return array<int, array<int, int>> unidadeid => [cursoid => cursoid]
     */
    private static function cursos_por_unidade(): array {
        global $DB;
        $cursospor = [];
        foreach ($DB->get_records('local_gestaoacademica_curso_vinculo', null, '', 'id, cursoid, curriculoid') as $vinculo) {
            if ((int) $vinculo->cursoid > 0 && (int) $vinculo->curriculoid > 0) {
                $cursospor[(int) $vinculo->curriculoid][(int) $vinculo->cursoid] = (int) $vinculo->cursoid;
            }
        }
        $saida = [];
        if (!$cursospor) {
            return $saida;
        }
        foreach ($DB->get_records('local_gestaoacademica_curriculo_vinculo', null, '',
                'id, curriculoid, unidadecurricularid') as $vinculo) {
            foreach ($cursospor[(int) $vinculo->curriculoid] ?? [] as $cursoid) {
                $saida[(int) $vinculo->unidadecurricularid][$cursoid] = $cursoid;
            }
        }
        return $saida;
    }

    /**
     * Títulos dos conteúdos curriculares relacionados, por questão.
     *
     * @param int[] $questoes ids das questões
     * @return array questionid => lista de títulos
     */
    private static function conteudos_das_questoes(array $questoes): array {
        global $DB;

        if (!$questoes) {
            return [];
        }
        [$sql, $params] = $DB->get_in_or_equal($questoes, SQL_PARAMS_NAMED, 'qcont');
        $params['tiporelacao'] = self::CONTEUDO;
        $select = "SELECT r.id, r.questionid, c.title
                     FROM {" . self::TABELA . "} r
                     JOIN {" . unidades::TABELA_ELEMENTO . "} c ON c.id = r.relacaoid
                    WHERE r.tiporelacao = :tiporelacao AND r.questionid {$sql}
                 ORDER BY c.title ASC";
        $saida = [];
        $recordset = $DB->get_recordset_sql($select, $params);
        foreach ($recordset as $registro) {
            $saida[(int) $registro->questionid][] = (string) $registro->title;
        }
        $recordset->close();
        return $saida;
    }

    /**
     * Rótulo normalizado de coluna: sem acento, minúsculo e sem pontuação.
     *
     * @param string $texto
     * @return string
     */
    private static function rotulo(string $texto): string {
        return preg_replace('/[^a-z0-9]+/', '', self::chave($texto)) ?? '';
    }

    /**
     * Chave de comparação: sem acento, minúsculo e sem espaços nas pontas.
     *
     * @param string $texto
     * @return string
     */
    private static function chave(string $texto): string {
        return strtr(trim(\core_text::strtolower($texto)), [
            'á' => 'a', 'à' => 'a', 'ã' => 'a', 'â' => 'a', 'ä' => 'a',
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
            'ó' => 'o', 'ò' => 'o', 'õ' => 'o', 'ô' => 'o', 'ö' => 'o',
            'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c',
        ]);
    }

    /**
     * Tokens de uma lista separada por `|` (também aceita `;`, vírgula).
     *
     * @param string $texto
     * @return string[]
     */
    private static function tokens(string $texto): array {
        $partes = preg_split('/[|,;]+/u', $texto) ?: [];
        $saida = [];
        foreach ($partes as $parte) {
            $token = trim($parte);
            if ($token === '') {
                continue;
            }
            // `Nome#id` desambigua nomes repetidos: vale o id.
            if (preg_match('/#(\d+)$/', $token, $achado)) {
                $id = (int) $achado[1];
                $saida[] = (string) $id;
                continue;
            }
            $saida[] = $token;
        }
        return $saida;
    }

    /**
     * Siglas das funções cognitivas relacionadas, por questão.
     *
     * @param int[] $questoes ids das questões
     * @return array questionid => lista de rótulos
     */
    private static function relacoes_das_questoes(array $questoes): array {
        global $DB;

        if (!$questoes) {
            return [];
        }
        [$sql, $params] = $DB->get_in_or_equal($questoes, SQL_PARAMS_NAMED);
        $params['tiporelacao'] = self::FUNCAO;

        // Função cognitiva aparece pela sigla; sem sigla, o próprio Título (a tabela
        // não tem `name`/`code`, §16).
        $select = "SELECT r.questionid, CASE WHEN f.sigla = '' OR f.sigla IS NULL THEN f.title ELSE f.sigla END AS rotulo
                     FROM {" . self::TABELA . "} r
                     JOIN {" . self::TABELA_FUNCAO . "} f ON f.id = r.relacaoid
                    WHERE r.tiporelacao = :tiporelacao AND r.questionid {$sql}
                 ORDER BY f.title ASC";

        $saida = [];
        $recordset = $DB->get_recordset_sql($select, $params);
        foreach ($recordset as $registro) {
            $saida[(int) $registro->questionid][] = (string) $registro->rotulo;
        }
        $recordset->close();
        return $saida;
    }

    /**
     * Catálogo de funções cognitivas, com as arquivadas marcadas (`arquivado`).
     *
     * Devolve todas: a função arquivada some da **escolha** (tela do classificador
     * e upload de relações), mas continua nas relações já gravadas e nos
     * relatórios enquanto tiver respostas — quem lê decide o recorte.
     *
     * @return array
     */
    public static function funcoes(): array {
        global $DB;

        $saida = [];
        foreach ($DB->get_records(self::TABELA_FUNCAO, null, 'title ASC, id ASC', 'id, title, sigla, arquivado') as $registro) {
            $saida[] = [
                'id' => (int) $registro->id,
                'name' => format_string($registro->title),
                'title' => (string) $registro->title,
                'sigla' => (string) $registro->sigla,
                'arquivado' => !empty($registro->arquivado),
            ];
        }
        return $saida;
    }

    /**
     * Funções cognitivas ligadas a cada questão, com o rótulo do cadastro.
     *
     * É a leitura única das relações item → função para os relatórios por
     * estudante: o painel cognitivo mostra a mesma lista do relatório de
     * neuroaprendizagem, sem cada tela montar a sua consulta.
     *
     * @param int[] $questionids
     * @return array questionid => lista de ['id','nome','sigla']
     */
    public static function funcoes_por_questao(array $questionids): array {
        global $DB;

        $ids = comum::ids_array($questionids);
        if (!$ids) {
            return [];
        }

        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'qfuncao');
        $params['tiporelacao'] = self::FUNCAO;
        $sql = "SELECT r.questionid, f.id, f.title, f.sigla
                  FROM {" . self::TABELA . "} r
                  JOIN {" . self::TABELA_FUNCAO . "} f ON f.id = r.relacaoid
                 WHERE r.tiporelacao = :tiporelacao
                   AND r.questionid $insql
              ORDER BY f.title ASC, f.id ASC";

        // Recordset, não get_records_sql: o get_records_sql indexa pelo primeiro
        // campo (questionid) e uma questão com quatro funções ficava só com a
        // última — o painel cognitivo e o relatório mostravam 1 de 4.
        $saida = [];
        $registros = $DB->get_recordset_sql($sql, $params);
        foreach ($registros as $registro) {
            $saida[(int) $registro->questionid][] = [
                'id' => (int) $registro->id,
                'nome' => (string) $registro->title,
                'sigla' => (string) $registro->sigla,
            ];
        }
        $registros->close();
        return $saida;
    }

    /**
     * Funções cognitivas já relacionadas a uma questão.
     *
     * @param int $questao id da questão
     * @return array{funcaoids: int[]}
     */
    public static function relacoes(int $questao, int $userid = 0): array {
        global $DB;

        // A rota da API recebe o id solto: as relações também são dado do banco
        // da questão e não podem ser lidas fora do contexto dele (§14). As
        // chamadas internas, depois de `acesso_questao()`, não repetem a
        // checagem e passam `userid = 0`.
        if ($userid > 0) {
            self::verificar_leitura_questao($questao, $userid);
        }

        // O primeiro campo é a chave do array em get_records(): sem o id, duas
        // funções da mesma questão colapsariam em uma linha só.
        $registros = $DB->get_records(self::TABELA, ['questionid' => $questao], 'id ASC', 'id, tiporelacao, relacaoid');
        $ids = [];
        $conteudoids = [];
        foreach ($registros as $registro) {
            if ((string) $registro->tiporelacao === self::FUNCAO) {
                $ids[] = (int) $registro->relacaoid;
            } else if ((string) $registro->tiporelacao === self::CONTEUDO) {
                $conteudoids[] = (int) $registro->relacaoid;
            }
        }
        // Só devolve o que ainda existe no catálogo: a exclusão já limpa a tabela
        // (§16), mas registros antigos não podem virar id fantasma na tela.
        return [
            'funcaoids' => self::ids_existentes(self::TABELA_FUNCAO, $ids),
            'conteudoids' => self::ids_existentes(unidades::TABELA_ELEMENTO, $conteudoids),
        ];
    }

    /**
     * Filtra ids que ainda existem na tabela do catálogo.
     *
     * @param string $tabela tabela do catálogo
     * @param int[] $ids ids a conferir
     * @return int[]
     */
    private static function ids_existentes(string $tabela, array $ids): array {
        global $DB;

        if (!$ids) {
            return [];
        }
        [$sql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
        $existentes = array_map('intval', $DB->get_fieldset_select($tabela, 'id', "id {$sql}", $params));
        return array_values(array_intersect($ids, $existentes));
    }

    /**
     * Detalhe de uma questão: enunciado e alternativas com o percentual de acerto.
     *
     * @param int $questao id da questão
     * @return array
     */
    public static function questao(int $questao, int $userid = 0): array {
        global $DB;

        // O id da questão é global: a autorização é a do banco dela (§14).
        [$registro, $categoria, $contexto, $gabarito] = self::acesso_questao($questao, $userid);

        $respostas = array_values($DB->get_records('question_answers', ['question' => $questao], 'id ASC'));
        $percentuais = $gabarito ? self::percentuais(
            (string) $registro->qtype,
            array_map(static fn($resposta): float => (float) $resposta->fraction, $respostas)
        ) : [];
        $alternativas = [];
        foreach ($respostas as $indice => $resposta) {
            $alternativas[] = [
                'id' => (int) $resposta->id,
                'text' => self::texto_formatado(
                    (string) $resposta->answer,
                    (int) $resposta->answerformat,
                    $contexto,
                    'answer',
                    (int) $resposta->id
                ),
                // A fração da alternativa é o gabarito: só acompanha quem lê o
                // banco inteiro (`viewall`).
                'percent' => $gabarito ? $percentuais[$indice] : null,
                'correct' => $gabarito ? $percentuais[$indice] > 0 : null,
            ];
        }

        $unica = null;
        if ($registro->qtype === 'multichoice') {
            $opcoes = $DB->get_record('qtype_multichoice_options', ['questionid' => $questao]);
            $unica = $opcoes ? (bool) $opcoes->single : null;
        }

        return [
            'id' => (int) $registro->id,
            'name' => format_string($registro->name),
            'qtype' => (string) $registro->qtype,
            'qtypename' => self::nome_qtype((string) $registro->qtype),
            'categoryname' => $categoria ? format_string($categoria->name) : '',
            'questiontext' => self::texto_formatado(
                (string) $registro->questiontext,
                (int) $registro->questiontextformat,
                $contexto,
                'questiontext',
                (int) $registro->id
            ),
            'single' => $unica,
            'answers' => $alternativas,
        ];
    }

    /**
     * Substitui as relações de uma questão, em uma transação.
     *
     * @param int $questao id da questão
     * @param array $funcaoids funções cognitivas escolhidas
     * @param int $userid usuário que gravou
     * @param array|null $conteudoids conteúdos curriculares escolhidos; null
     *     preserva os gravados (CSV no formato antigo, sem a coluna)
     * @return array{funcaoids: int[], conteudoids: int[]}
     */
    public static function salvar_relacoes(int $questao, array $funcaoids, int $userid, ?array $conteudoids = null): array {
        global $DB;

        // Classificar é ato sobre a questão de um banco: o id sozinho não autoriza.
        self::acesso_questao($questao, $userid);
        $funcoes = self::limpar($funcaoids, self::MAX_FUNCOES, 'erro_classificador_limite_funcoes');
        self::validar_ids(self::TABELA_FUNCAO, $funcoes, 'erro_classificador_funcao_invalida');
        // Função arquivada não entra em relação nova: só fica a que a questão já
        // tinha (desmarcar e salvar a retira de vez).
        if ($funcoes) {
            [$infca, $pfca] = $DB->get_in_or_equal($funcoes, SQL_PARAMS_NAMED, 'fca');
            $arquivadas = $DB->get_fieldset_select(self::TABELA_FUNCAO, 'id', "arquivado = 1 AND id $infca", $pfca);
            if ($arquivadas) {
                $gravadas = array_map('intval', $DB->get_fieldset_select(self::TABELA, 'relacaoid',
                    'questionid = :q AND tiporelacao = :t', ['q' => $questao, 't' => self::FUNCAO]));
                if (array_diff(array_map('intval', $arquivadas), $gravadas)) {
                    throw new \moodle_exception('erro_classificador_funcao_arquivada', 'local_gestaoacademica');
                }
            }
        }
        $conteudos = null;
        if ($conteudoids !== null) {
            $conteudos = self::limpar($conteudoids, self::MAX_CONTEUDOS, 'erro_classificador_limite_conteudos');
            self::validar_ids(unidades::TABELA_ELEMENTO, $conteudos, 'erro_classificador_conteudo_invalido');
        }

        $transacao = $DB->start_delegated_transaction();
        // Cada lista substitui só as relações do seu tipo.
        $DB->delete_records(self::TABELA, ['questionid' => $questao, 'tiporelacao' => self::FUNCAO]);
        if ($conteudos !== null) {
            $DB->delete_records(self::TABELA, ['questionid' => $questao, 'tiporelacao' => self::CONTEUDO]);
        }
        $agora = time();
        $novas = array_map(static fn(int $id): array => [self::FUNCAO, $id], $funcoes);
        foreach ($conteudos ?? [] as $id) {
            $novas[] = [self::CONTEUDO, $id];
        }
        foreach ($novas as [$tipo, $relacaoid]) {
            $DB->insert_record(self::TABELA, (object) [
                'questionid' => $questao,
                'tiporelacao' => $tipo,
                'relacaoid' => $relacaoid,
                'usermodified' => $userid,
                'timecreated' => $agora,
                'timemodified' => $agora,
            ]);
        }
        $transacao->allow_commit();

        return self::relacoes($questao);
    }

    /**
     * Remove as relações de uma função cognitiva excluída.
     *
     * Chamado pela exclusão de `competencias` (§16), para a questão não
     * continuar apontando para um id que não existe mais. A tela só mostraria as
     * relações que ainda resolvem no catálogo, mas a gravação seguinte recusaria
     * o id órfão.
     *
     * @param int $funcaoid id da função cognitiva excluída
     */
    public static function remover_relacao(int $funcaoid): void {
        global $DB;

        if ($funcaoid <= 0) {
            return;
        }
        $DB->delete_records(self::TABELA, ['tiporelacao' => self::FUNCAO, 'relacaoid' => $funcaoid]);
    }

    /**
     * Remove as relações de um conteúdo curricular excluído.
     *
     * Chamado por `unidades::excluir()` (inclusive na exclusão em lote dos
     * conteúdos), pelo mesmo motivo de `remover_relacao()`.
     *
     * @param int $conteudoid id do conteúdo curricular excluído
     */
    public static function remover_relacao_conteudo(int $conteudoid): void {
        global $DB;

        if ($conteudoid <= 0) {
            return;
        }
        $DB->delete_records(self::TABELA, ['tiporelacao' => self::CONTEUDO, 'relacaoid' => $conteudoid]);
    }

    /**
     * Contexto do banco de questões de uma categoria.
     *
     * A categoria é o único caminho do banco do Moodle para o contexto: é nele
     * que a capability de questão é concedida (curso, categoria ou sistema).
     *
     * @param int $categoriaid
     * @return \context|null
     */
    public static function contexto_categoria(int $categoriaid): ?\context {
        global $DB;

        if ($categoriaid <= 0) {
            return null;
        }
        $contextid = (int) $DB->get_field('question_categories', 'contextid', ['id' => $categoriaid]);
        if ($contextid <= 0) {
            return null;
        }
        return \context::instance_by_id($contextid, IGNORE_MISSING);
    }

    /**
     * Indica se o usuário pode ler o banco de questões do contexto.
     *
     * `viewmine` vale como leitura do banco, mas só alcança as questões que o
     * próprio usuário criou — quem filtra por questão é `acesso_questao()`.
     *
     * @param \context $contexto banco da questão
     * @param int $userid 0 usa o usuário da sessão
     * @return bool
     */
    private static function pode_ver_contexto(\context $contexto, int $userid = 0): bool {
        global $USER;

        $userid = $userid ?: (int) $USER->id;
        if ($userid <= 0) {
            return false;
        }
        return has_capability(self::CAP_VER_BANCO, $contexto, $userid)
            || has_capability(self::CAP_VER_PROPRIAS, $contexto, $userid);
    }

    /**
     * Contexto da categoria, recusando quem não pode ler o banco dela.
     *
     * @param int $categoriaid
     * @param int $userid
     * @return \context
     */
    private static function verificar_categoria(int $categoriaid, int $userid = 0): \context {
        $contexto = self::contexto_categoria($categoriaid);
        if (!$contexto) {
            throw new \moodle_exception('erro_classificador_categoria_invalida', 'local_gestaoacademica');
        }
        if (!self::pode_ver_contexto($contexto, $userid)) {
            throw new \moodle_exception('erro_questao_sem_permissao', 'local_gestaoacademica');
        }
        return $contexto;
    }

    /**
     * Resolve a questão no banco do Moodle e confere o direito de leitura.
     *
     * A questão é lida pelo id **global**, então a autorização depende do banco
     * (contexto da categoria): `moodle/question:viewall` lê o banco inteiro;
     * `moodle/question:viewmine` só alcança a questão que o próprio usuário
     * criou. O gabarito (fração das alternativas) acompanha apenas o `viewall`.
     * Questão fora da versão publicada (`ready`) não é servida pela API.
     *
     * @param int $questao id da questão
     * @param int $userid 0 usa o usuário da sessão
     * @return array{0: \stdClass, 1: \stdClass, 2: \context, 3: bool} registro, categoria, contexto, pode ver o gabarito
     */
    private static function verificar_leitura_questao(int $questao, int $userid): void {
        global $DB;

        // A leitura das relações acompanha a lista da categoria, que mostra
        // rascunhos: por isso aqui não se exige a versão publicada (`ready`),
        // ao contrário de `acesso_questao()`, que serve enunciado e gabarito.
        $registro = $questao > 0
            ? $DB->get_record('question', ['id' => $questao], 'id, createdby')
            : false;
        if (!$registro) {
            throw new \moodle_exception('erro_classificador_questao_invalida', 'local_gestaoacademica');
        }
        $categoria = $DB->get_record_sql(
            "SELECT qc.contextid
               FROM {question_versions} qv
               JOIN {question_bank_entries} qbe ON qbe.id = qv.questionbankentryid
               JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
              WHERE qv.questionid = :questionid",
            ['questionid' => $questao]
        );
        $contexto = $categoria ? \context::instance_by_id((int) $categoria->contextid, IGNORE_MISSING) : null;
        if (!$contexto) {
            throw new \moodle_exception('erro_classificador_questao_invalida', 'local_gestaoacademica');
        }
        if (has_capability(self::CAP_VER_BANCO, $contexto, $userid)) {
            return;
        }
        if (
            (int) $registro->createdby === $userid
                && has_capability(self::CAP_VER_PROPRIAS, $contexto, $userid)
        ) {
            return;
        }
        throw new \moodle_exception('erro_questao_sem_permissao', 'local_gestaoacademica');
    }

    /**
     * Resolve a questão no banco do Moodle e confere o direito de leitura.
     *
     * A questão é lida pelo id **global**, então a autorização depende do banco
     * (contexto da categoria): `moodle/question:viewall` lê o banco inteiro;
     * `moodle/question:viewmine` só alcança a questão que o próprio usuário
     * criou. O gabarito (fração das alternativas) acompanha apenas o `viewall`.
     * Questão fora da versão publicada (`ready`) não é servida pela API.
     *
     * @param int $questao id da questão
     * @param int $userid 0 usa o usuário da sessão
     * @return array{0: \stdClass, 1: \stdClass, 2: \context, 3: bool} registro, categoria, contexto, pode ver o gabarito
     */
    private static function acesso_questao(int $questao, int $userid = 0): array {
        global $DB, $USER;

        $userid = $userid ?: (int) $USER->id;
        $registro = $questao > 0 ? $DB->get_record('question', ['id' => $questao]) : false;
        if (!$registro) {
            throw new \moodle_exception('erro_classificador_questao_invalida', 'local_gestaoacademica');
        }

        $categoria = $DB->get_record_sql(
            "SELECT qc.id, qc.name, qc.contextid, qv.status
               FROM {question_versions} qv
               JOIN {question_bank_entries} qbe ON qbe.id = qv.questionbankentryid
               JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
              WHERE qv.questionid = :questionid",
            ['questionid' => $questao]
        );
        if (!$categoria || (string) $categoria->status !== 'ready') {
            throw new \moodle_exception('erro_classificador_questao_invalida', 'local_gestaoacademica');
        }
        $contexto = \context::instance_by_id((int) $categoria->contextid, IGNORE_MISSING);
        if (!$contexto) {
            throw new \moodle_exception('erro_classificador_questao_invalida', 'local_gestaoacademica');
        }

        if (has_capability(self::CAP_VER_BANCO, $contexto, $userid)) {
            return [$registro, $categoria, $contexto, true];
        }
        if (
            (int) $registro->createdby === $userid
                && has_capability(self::CAP_VER_PROPRIAS, $contexto, $userid)
        ) {
            return [$registro, $categoria, $contexto, false];
        }
        throw new \moodle_exception('erro_questao_sem_permissao', 'local_gestaoacademica');
    }

    /**
     * Normaliza uma lista de ids: inteiros positivos, sem repetição e no limite.
     *
     * @param array $ids ids enviados
     * @param int $limite máximo de escolhas
     * @param string $erro string de erro do limite
     * @return int[]
     */
    private static function limpar(array $ids, int $limite, string $erro): array {
        $limpos = array_values(array_unique(array_filter(
            array_map('intval', $ids),
            static fn(int $id): bool => $id > 0
        )));
        if (count($limpos) > $limite) {
            throw new \moodle_exception($erro, 'local_gestaoacademica', '', $limite);
        }
        return $limpos;
    }

    /**
     * Recusa ids que não existem mais na tabela de destino.
     *
     * @param string $tabela tabela de destino
     * @param int[] $ids ids escolhidos
     * @param string $erro string de erro
     */
    private static function validar_ids(string $tabela, array $ids, string $erro): void {
        global $DB;

        foreach ($ids as $id) {
            if (!$DB->record_exists($tabela, ['id' => $id])) {
                throw new \moodle_exception($erro, 'local_gestaoacademica');
            }
        }
    }

    /**
     * Percentual de acerto de cada alternativa, na ordem recebida.
     *
     * No verdadeiro/falso o gabarito vale sempre 100% e a outra alternativa 0%
     * (a alternativa de maior fração é tratada como gabarito).
     *
     * @param string $qtype tipo da questão
     * @param float[] $fracoes frações das alternativas, na ordem
     * @return float[] percentuais na mesma ordem
     */
    private static function percentuais(string $qtype, array $fracoes): array {
        $fracoes = array_values(array_map('floatval', $fracoes));
        if ($qtype === 'truefalse' && $fracoes) {
            $melhor = 0;
            foreach ($fracoes as $indice => $fracao) {
                if ($fracao > $fracoes[$melhor]) {
                    $melhor = $indice;
                }
            }
            foreach ($fracoes as $indice => $fracao) {
                $fracoes[$indice] = $indice === $melhor ? 1.0 : 0.0;
            }
        }
        return array_map(static fn($fracao): float => round($fracao * 100, 2), $fracoes);
    }

    /**
     * Prepara o HTML de um texto de questão/alternativa, resolvendo os arquivos
     * embutidos no contexto da questão.
     *
     * @param string $texto texto armazenado
     * @param int $formato formato do texto
     * @param \context $contexto contexto da questão
     * @param string $filearea área de arquivos
     * @param int $itemid item da área
     * @return string
     */
    private static function texto_formatado(
        string $texto,
        int $formato,
        \context $contexto,
        string $filearea,
        int $itemid
    ): string {
        global $CFG;
        // A filelib só é carregada pelo setup.php em alguns requests.
        require_once($CFG->libdir . '/filelib.php');
        $texto = \file_rewrite_pluginfile_urls($texto, 'pluginfile.php', $contexto->id, 'question', $filearea, $itemid);
        return \format_text($texto, $formato, ['context' => $contexto, 'para' => false, 'filter' => true]);
    }

    /**
     * Nome legível do tipo de questão (ex.: multichoice -> "Múltipla escolha").
     *
     * @param string $qtype tipo da questão
     * @return string
     */
    private static function nome_qtype(string $qtype): string {
        $componente = 'qtype_' . $qtype;
        if (get_string_manager()->string_exists('pluginname', $componente)) {
            return get_string('pluginname', $componente);
        }
        return $qtype;
    }
}
