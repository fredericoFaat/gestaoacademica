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
 * Relaciona uma questão do banco do Moodle com as funções cognitivas e os
 * conteúdos curriculares da gestão acadêmica. É a porta de escrita dessa
 * relação: a tela nunca grava direto na tabela.
 *
 * A relação usa uma tabela única com `tiporelacao`, em vez de uma tabela por
 * entidade: as duas listas têm o mesmo limite, a mesma validação e a mesma
 * gravação transacional (substitui as relações da questão), então uma tabela só
 * evita duplicar a rotina. O padrão de tela é o mesmo das funções cognitivas:
 * lista de caixas de seleção com até quatro escolhas por questão.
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
    /** Tabela dos conteúdos curriculares. */
    public const TABELA_CONTEUDO = 'local_gestaoacademica_unidade_curricular_elemento';

    /** Tipo de relação com a função cognitiva. */
    public const FUNCAO = 'funcao';
    /** Tipo de relação com o conteúdo curricular. */
    public const CONTEUDO = 'conteudo';

    /** Limite de funções cognitivas por questão. */
    public const MAX_FUNCOES = 4;
    /** Limite de conteúdos curriculares por questão. */
    public const MAX_CONTEUDOS = 4;

    /**
     * Categorias de questões de todos os bancos, com a quantidade de questões.
     *
     * @return array
     */
    public static function categorias(): array {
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
     * `pendente` é verdadeiro quando falta alguma das duas classificações: a
     * questão só está classificada com função cognitiva e conteúdo escolhidos.
     *
     * @param int $categoriaid categoria do banco de questões
     * @param bool $formatar falso devolve o nome cru (exportação CSV)
     * @return array
     */
    public static function questoes(int $categoriaid, bool $formatar = true): array {
        global $DB;

        if (!$DB->record_exists('question_categories', ['id' => $categoriaid])) {
            throw new \moodle_exception('erro_classificador_categoria_invalida', 'local_gestaoacademica');
        }

        $sql = "SELECT q.id, q.name, q.qtype, qv.status
                  FROM {question_bank_entries} qbe
                  JOIN {question_versions} qv ON qv.questionbankentryid = qbe.id
                  JOIN {question} q ON q.id = qv.questionid
                 WHERE qbe.questioncategoryid = :categoryid
                   AND qv.version = (SELECT MAX(qv2.version) FROM {question_versions} qv2
                                      WHERE qv2.questionbankentryid = qbe.id)
              ORDER BY q.name ASC, q.id ASC";
        $registros = $DB->get_records_sql($sql, ['categoryid' => $categoriaid]);
        if (!$registros) {
            return [];
        }

        $ids = array_map('intval', array_keys($registros));
        $funcoes = self::relacoes_das_questoes($ids, self::FUNCAO);
        $conteudos = self::relacoes_das_questoes($ids, self::CONTEUDO);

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
            $questao['pendente'] = $questao['funcoes'] === [] || $questao['conteudos'] === [];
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
     * classificado.
     *
     * @param int $categoriaid categoria do banco de questões
     * @return string CSV com BOM
     */
    public static function csv(int $categoriaid): string {
        $linhas = [];
        foreach (self::questoes($categoriaid, false) as $questao) {
            $linhas[] = [
                (string) $questao['id'],
                $questao['name'],
                $questao['qtypename'],
                $questao['status'],
                implode('|', $questao['funcoes']),
                implode('|', $questao['conteudos']),
            ];
        }
        return csv::montar(
            ['questao', 'pergunta', 'tipo', 'situacao', 'funcoes', 'conteudos'],
            $linhas
        );
    }

    /** Colunas do arquivo de importação das relações (mesmas da exportação). */
    public const CSV_CABECALHO = ['questao', 'pergunta', 'tipo', 'situacao', 'funcoes', 'conteudos'];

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
    public static function modelo_csv(int $categoriaid): string {
        $questoes = self::questoes($categoriaid, false);
        $primeira = $questoes[0] ?? null;
        $linha = [
            $primeira ? (string) $primeira['id'] : '0',
            $primeira ? $primeira['name'] : 'Questão de exemplo',
            $primeira ? $primeira['qtypename'] : 'Múltipla escolha',
            $primeira ? $primeira['status'] : 'ready',
            $primeira ? implode('|', $primeira['funcoes']) : '',
            $primeira ? implode('|', $primeira['conteudos']) : '',
        ];
        return csv::montar(self::CSV_CABECALHO, [$linha]);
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
    public static function previa_csv(int $categoriaid, string $conteudo): array {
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
     * Cada linha é uma questão da categoria com as funções cognitivas e os
     * conteúdos curriculares; a gravação usa `salvar_relacoes()`, então a linha
     * vale como a tela: as duas listas são substituídas por inteiro (lista vazia
     * limpa as relações da questão).
     *
     * @param int $categoriaid categoria do banco de questões
     * @param string $conteudo CSV enviado
     * @param int $userid
     * @return array{importados: int, erros: array}
     */
    public static function importar_csv(int $categoriaid, string $conteudo, int $userid): array {
        $leitura = self::ler_csv($conteudo, $categoriaid);
        $importados = 0;
        $erros = $leitura['erros'];
        foreach ($leitura['validas'] as $linha) {
            try {
                self::salvar_relacoes($linha['questionid'], $linha['funcaoids'], $linha['conteudoids'], $userid);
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
     * relação pelo rótulo que a tela mostra (sigla/código/nome da função, nome ou
     * código do conteúdo, com `Nome#id` para desambiguar).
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
        $esperadas = array_map(static fn($campo): string => self::rotulo($campo), self::CSV_CABECALHO);
        $recebidas = $colunas;
        sort($esperadas);
        sort($recebidas);
        if ($esperadas !== $recebidas) {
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
        $funcoes = self::catalogo(self::FUNCAO);
        $conteudos = self::catalogo(self::CONTEUDO);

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
            $conteudoids = [];
            foreach (self::tokens((string) ($valores['conteudos'] ?? '')) as $token) {
                $id = (int) ($conteudos[self::chave($token)] ?? 0);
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
            $funcaoids = array_values(array_unique($funcaoids));
            $conteudoids = array_values(array_unique($conteudoids));
            if (count($funcaoids) > self::MAX_FUNCOES || count($conteudoids) > self::MAX_CONTEUDOS) {
                $erros[] = ['linha' => $numero, 'erro' => 'A questão aceita no máximo '
                    . self::MAX_FUNCOES . ' funções cognitivas e ' . self::MAX_CONTEUDOS . ' conteúdos curriculares.'];
                continue;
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
     * Catálogo de funções ou de conteúdos indexado pelo rótulo normalizado.
     *
     * A função entra pela sigla (o que a tela mostra), pelo código e pelo nome;
     * o conteúdo, pelo nome e pelo código. `Nome#id` também resolve.
     *
     * @param string $tiporelacao classificador::FUNCAO ou classificador::CONTEUDO
     * @return array<string, int> rótulo normalizado => id
     */
    private static function catalogo(string $tiporelacao): array {
        $saida = [];
        if ($tiporelacao === self::FUNCAO) {
            foreach (self::funcoes() as $funcao) {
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
        foreach (self::conteudos() as $conteudo) {
            foreach ([$conteudo['name'], $conteudo['title']] as $rotulo) {
                $chave = self::chave((string) $rotulo);
                if ($chave !== '') {
                    $saida[$chave] ??= (int) $conteudo['id'];
                }
            }
            $saida[(string) $conteudo['id']] ??= (int) $conteudo['id'];
        }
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
     * Códigos das funções ou nomes dos conteúdos relacionados, por questão.
     *
     * Uma consulta por tipo (em vez de um JOIN com as duas tabelas na lista de
     * questões) evita multiplicar as linhas por causa das duas relações.
     *
     * @param int[] $questoes ids das questões
     * @param string $tiporelacao classificador::FUNCAO ou classificador::CONTEUDO
     * @return array questionid => lista de rótulos
     */
    private static function relacoes_das_questoes(array $questoes, string $tiporelacao): array {
        global $DB;

        if (!$questoes) {
            return [];
        }
        [$sql, $params] = $DB->get_in_or_equal($questoes, SQL_PARAMS_NAMED);
        $params['tiporelacao'] = $tiporelacao;

        if ($tiporelacao === self::FUNCAO) {
            // Função cognitiva aparece pela sigla; sem sigla, o próprio Título (a tabela
            // não tem `name`/`code`, §16).
            $select = "SELECT r.questionid, CASE WHEN f.sigla = '' OR f.sigla IS NULL THEN f.title ELSE f.sigla END AS rotulo
                         FROM {" . self::TABELA . "} r
                         JOIN {" . self::TABELA_FUNCAO . "} f ON f.id = r.relacaoid
                        WHERE r.tiporelacao = :tiporelacao AND r.questionid {$sql}
                     ORDER BY f.title ASC";
        } else {
            $select = "SELECT r.questionid, e.title AS rotulo
                         FROM {" . self::TABELA . "} r
                         JOIN {" . self::TABELA_CONTEUDO . "} e ON e.id = r.relacaoid
                        WHERE r.tiporelacao = :tiporelacao AND r.questionid {$sql}
                     ORDER BY e.title ASC";
        }

        $saida = [];
        $recordset = $DB->get_recordset_sql($select, $params);
        foreach ($recordset as $registro) {
            $saida[(int) $registro->questionid][] = (string) $registro->rotulo;
        }
        $recordset->close();
        return $saida;
    }

    /**
     * Catálogo de funções cognitivas para seleção.
     *
     * @return array
     */
    public static function funcoes(): array {
        global $DB;

        $saida = [];
        foreach ($DB->get_records(self::TABELA_FUNCAO, null, 'title ASC, id ASC', 'id, title, sigla') as $registro) {
            $saida[] = [
                'id' => (int) $registro->id,
                'name' => format_string($registro->title),
                'title' => (string) $registro->title,
                'sigla' => (string) $registro->sigla,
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

        $saida = [];
        foreach ($DB->get_records_sql($sql, $params) as $registro) {
            $saida[(int) $registro->questionid][] = [
                'id' => (int) $registro->id,
                'nome' => (string) $registro->title,
                'sigla' => (string) $registro->sigla,
            ];
        }
        return $saida;
    }

    /**
     * Unidades didáticas do catálogo, para o filtro dos conteúdos.
     *
     * @return array
     */
    public static function unidades_filtro(): array {
        $saida = [];
        foreach (unidades::listar_unidades() as $unidade) {
            $saida[] = [
                'id' => (int) $unidade['id'],
                'name' => (string) $unidade['name'],
                'title' => (string) $unidade['title'],
            ];
        }
        return $saida;
    }

    /**
     * Ementas do catálogo, opcionalmente só as da unidade escolhida.
     *
     * @param int $unidadeid 0 = todas as ementas
     * @return array
     */
    public static function ementas_filtro(int $unidadeid = 0): array {
        $saida = [];
        foreach (unidades::listar_ementas() as $ementa) {
            if ($unidadeid > 0 && !in_array($unidadeid, $ementa['unidadecurricularids'], true)) {
                continue;
            }
            $saida[] = [
                'id' => (int) $ementa['id'],
                'name' => (string) $ementa['name'],
                'title' => (string) $ementa['title'],
            ];
        }
        return $saida;
    }

    /**
     * Catálogo de conteúdos curriculares para seleção.
     *
     * O conteúdo aponta para a **ementa** e é a ementa que aponta para a unidade
     * didática (§16), então o filtro por unidade passa pelas ementas dela. Com os
     * dois filtros, a ementa manda (ela pertence a uma unidade só no filtro).
     *
     * @param int $unidadeid 0 = todas as unidades
     * @param int $ementaid 0 = todas as ementas
     * @return array
     */
    public static function conteudos(int $unidadeid = 0, int $ementaid = 0): array {
        global $DB;

        $ementas = [];
        if ($ementaid > 0) {
            $ementas = [$ementaid];
        } else if ($unidadeid > 0) {
            foreach (unidades::listar_ementas() as $ementa) {
                if (in_array($unidadeid, $ementa['unidadecurricularids'], true)) {
                    $ementas[] = (int) $ementa['id'];
                }
            }
        }

        $saida = [];
        $registros = $DB->get_records(self::TABELA_CONTEUDO, null, 'title ASC, id ASC',
            'id, title, ementaids');
        foreach ($registros as $registro) {
            if ($ementas && !array_intersect($ementas, comum::ids_array($registro->ementaids))) {
                continue;
            }
            $saida[] = [
                'id' => (int) $registro->id,
                'name' => format_string($registro->title),
                'title' => (string) $registro->title,
            ];
        }
        return $saida;
    }

    /**
     * Relações já gravadas de uma questão.
     *
     * @param int $questao id da questão
     * @return array{funcaoids: int[], conteudoids: int[]}
     */
    public static function relacoes(int $questao): array {
        global $DB;

        $relacoes = [
            self::FUNCAO => [],
            self::CONTEUDO => [],
        ];
        // O primeiro campo é a chave do array em get_records(): sem o id, as duas
        // funções da mesma questão colapsariam em uma linha só.
        $registros = $DB->get_records(self::TABELA, ['questionid' => $questao], 'id ASC', 'id, tiporelacao, relacaoid');
        foreach ($registros as $registro) {
            $tipo = (string) $registro->tiporelacao;
            if (isset($relacoes[$tipo])) {
                $relacoes[$tipo][] = (int) $registro->relacaoid;
            }
        }
        // Só devolve o que ainda existe no catálogo: a exclusão já limpa a tabela
        // (§16), mas registros antigos não podem virar id fantasma na tela.
        foreach ($relacoes as $tipo => $ids) {
            $tabela = $tipo === self::FUNCAO ? self::TABELA_FUNCAO : self::TABELA_CONTEUDO;
            $relacoes[$tipo] = self::ids_existentes($tabela, $ids);
        }
        return [
            'funcaoids' => $relacoes[self::FUNCAO],
            'conteudoids' => $relacoes[self::CONTEUDO],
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
    public static function questao(int $questao): array {
        global $DB;

        $registro = $DB->get_record('question', ['id' => $questao]);
        if (!$registro) {
            throw new \moodle_exception('erro_classificador_questao_invalida', 'local_gestaoacademica');
        }

        $categoria = $DB->get_record_sql(
            "SELECT qc.id, qc.name, qc.contextid
               FROM {question_versions} qv
               JOIN {question_bank_entries} qbe ON qbe.id = qv.questionbankentryid
               JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
              WHERE qv.questionid = :questionid",
            ['questionid' => $questao]
        );
        $contexto = $categoria
            ? \context::instance_by_id((int) $categoria->contextid, IGNORE_MISSING)
            : \context_system::instance();

        $respostas = array_values($DB->get_records('question_answers', ['question' => $questao], 'id ASC'));
        $percentuais = self::percentuais(
            (string) $registro->qtype,
            array_map(static fn($resposta): float => (float) $resposta->fraction, $respostas)
        );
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
                'percent' => $percentuais[$indice],
                'correct' => $percentuais[$indice] > 0,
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
     * @param array $conteudoids conteúdos curriculares escolhidos
     * @param int $userid usuário que gravou
     * @return array{funcaoids: int[], conteudoids: int[]}
     */
    public static function salvar_relacoes(int $questao, array $funcaoids, array $conteudoids, int $userid): array {
        global $DB;

        if (!$DB->record_exists('question', ['id' => $questao])) {
            throw new \moodle_exception('erro_classificador_questao_invalida', 'local_gestaoacademica');
        }
        $funcoes = self::limpar($funcaoids, self::MAX_FUNCOES, 'erro_classificador_limite_funcoes');
        $conteudos = self::limpar($conteudoids, self::MAX_CONTEUDOS, 'erro_classificador_limite_conteudos');
        self::validar_ids(self::TABELA_FUNCAO, $funcoes, 'erro_classificador_funcao_invalida');
        self::validar_ids(self::TABELA_CONTEUDO, $conteudos, 'erro_classificador_conteudo_invalido');

        $transacao = $DB->start_delegated_transaction();
        $DB->delete_records(self::TABELA, ['questionid' => $questao]);
        $agora = time();
        foreach ([self::FUNCAO => $funcoes, self::CONTEUDO => $conteudos] as $tiporelacao => $ids) {
            foreach ($ids as $relacaoid) {
                $DB->insert_record(self::TABELA, (object) [
                    'questionid' => $questao,
                    'tiporelacao' => $tiporelacao,
                    'relacaoid' => $relacaoid,
                    'usermodified' => $userid,
                    'timecreated' => $agora,
                    'timemodified' => $agora,
                ]);
            }
        }
        $transacao->allow_commit();

        return self::relacoes($questao);
    }

    /**
     * Remove as relações de uma função cognitiva ou de um conteúdo excluído.
     *
     * Chamado pelas exclusões de `competencias` e `unidades` (§16), para a
     * questão não continuar apontando para um id que não existe mais. A tela só
     * mostraria as relações que ainda resolvem no catálogo, mas a gravação
     * seguinte recusaria o id órfão.
     *
     * @param string $tiporelacao classificador::FUNCAO ou classificador::CONTEUDO
     * @param int $relacaoid id da função ou do conteúdo excluído
     */
    public static function remover_relacao(string $tiporelacao, int $relacaoid): void {
        global $DB;

        if ($relacaoid <= 0 || !in_array($tiporelacao, [self::FUNCAO, self::CONTEUDO], true)) {
            return;
        }
        $DB->delete_records(self::TABELA, ['tiporelacao' => $tiporelacao, 'relacaoid' => $relacaoid]);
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
