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
     * @return array
     */
    public static function questoes(int $categoriaid): array {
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
                'name' => format_string($registro->name),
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
            // Função cognitiva aparece pela sigla (código só quando a sigla está vazia).
            $select = "SELECT r.questionid, CASE WHEN f.sigla = '' THEN f.code ELSE f.sigla END AS rotulo
                         FROM {" . self::TABELA . "} r
                         JOIN {" . self::TABELA_FUNCAO . "} f ON f.id = r.relacaoid
                        WHERE r.tiporelacao = :tiporelacao AND r.questionid {$sql}
                     ORDER BY f.name ASC";
        } else {
            $select = "SELECT r.questionid, e.name AS rotulo
                         FROM {" . self::TABELA . "} r
                         JOIN {" . self::TABELA_CONTEUDO . "} e ON e.id = r.relacaoid
                        WHERE r.tiporelacao = :tiporelacao AND r.questionid {$sql}
                     ORDER BY e.name ASC";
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
        foreach ($DB->get_records(self::TABELA_FUNCAO, null, 'name ASC, id ASC', 'id, name, code, sigla') as $registro) {
            $saida[] = [
                'id' => (int) $registro->id,
                'name' => format_string($registro->name),
                'code' => (string) $registro->code,
                'sigla' => (string) $registro->sigla,
            ];
        }
        return $saida;
    }

    /**
     * Catálogo de conteúdos curriculares para seleção.
     *
     * @return array
     */
    public static function conteudos(): array {
        global $DB;

        $saida = [];
        foreach ($DB->get_records(self::TABELA_CONTEUDO, null, 'name ASC, id ASC', 'id, name, code') as $registro) {
            $saida[] = [
                'id' => (int) $registro->id,
                'name' => format_string($registro->name),
                'code' => (string) $registro->code,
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
