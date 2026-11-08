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
 * Porta de escrita do projeto pedagógico de curso (AGENTS.md §16).
 *
 * O projeto (Projeto_ + 4 dígitos) é só o cadastro: os vínculos com curso,
 * currículo, perfil por competências, turmas e especialidades vivem na tabela de
 * vínculo do curso (`cursos::TABELA_VINCULO`), na etapa Vínculo do fluxo de
 * cursos e projetos pedagógicos.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class projetos {
    /** Tabela dos projetos pedagógicos. */
    public const TABELA = 'local_gestaoacademica_projeto_pedagogico';

    /** Prefixo do código automático do projeto pedagógico. */
    public const PREFIXO = 'Projeto_';

    /** Etapa do projeto pedagógico. */
    public const PROJETO = 'projeto';

    /**
     * Próximo código automático: Projeto_ + 4 dígitos crescentes.
     *
     * @return string
     */
    public static function proximo_codigo(): string {
        return comum::proximo_codigo(self::TABELA, self::PREFIXO);
    }

    /**
     * Projetos pedagógicos cadastrados.
     *
     * @return array
     */
    public static function listar(): array {
        global $DB;
        $saida = [];
        foreach ($DB->get_records(self::TABELA, null, 'title ASC, id ASC') as $registro) {
            $saida[] = self::formatar($registro);
        }
        return ['projetos' => $saida];
    }

    /**
     * Valida e grava um projeto pedagógico.
     *
     * O código nunca vem do cliente: na criação é o próximo Projeto_ + 4 dígitos e,
     * na edição, o código gravado é preservado (AGENTS.md §6).
     *
     * @param array $dados title, sigla, id
     * @param int $userid
     * @return int
     */
    public static function salvar_projeto(array $dados, int $userid): int {
        global $DB;

        // A tela não pede Nome: o Título (editável) é o rótulo e vai para `name`
        // no cadastro novo; a descrição é opcional e a já gravada é preservada na
        // edição quando o payload não a traz (§6).
        // O código é sempre do servidor; a rotina comum preserva o gravado na
        // edição e gera o próximo Projeto_ no cadastro novo (§6).
        return comum::salvar_cadastro(self::TABELA, $dados, $userid, self::PREFIXO, [
            'validar_codigo' => false,
            'nome_do_codigo' => true,
            'sigla' => true,
            'extras' => ['frequencia' => self::normalizar_frequencia($dados['frequencia'] ?? 0)],
        ]);
    }

    /**
     * Regra de frequência em instruções: percentual de referência (0 = sem regra).
     *
     * O campo recebe somente números: inteiro entre 0 e 100, sem sinal e sem
     * casas decimais. Vazio grava 0, que desliga o alerta de ausências.
     *
     * @param mixed $valor
     * @return int
     */
    public static function normalizar_frequencia($valor): int {
        $texto = trim((string) $valor);
        if ($texto === '') {
            return 0;
        }
        if (!ctype_digit($texto) || (int) $texto > 100) {
            throw new \moodle_exception('erro_frequencia', 'local_gestaoacademica');
        }
        return (int) $texto;
    }

    /**
     * Exclui um projeto pedagógico, apagando os vínculos dos cursos que o usam.
     *
     * @param int $id
     * @param int $userid
     */
    public static function excluir(int $id, int $userid): void {
        global $DB;
        if ($id <= 0 || !$DB->record_exists(self::TABELA, ['id' => $id])) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        // Moodle não tem $DB->transaction(): abre a transação delegada e fecha no fim.
        $transacao = $DB->start_delegated_transaction();
        try {
            cursos::remover_projeto($id, $userid);
            $DB->delete_records(self::TABELA, ['id' => $id]);
            $transacao->allow_commit();
        } catch (\Throwable $e) {
            $transacao->rollback($e);
            throw $e;
        }
    }

    /**
     * Formato público do projeto pedagógico.
     *
     * @param \stdClass $registro
     * @return array
     */
    private static function formatar(\stdClass $registro): array {
        return [
            'id' => (int) $registro->id,
            'entidade' => self::PROJETO,
            'name' => (string) $registro->title,
            'title' => (string) $registro->title,
            'description' => (string) ($registro->description ?? ''),
            'sigla' => (string) ($registro->sigla ?? ''),
            'frequencia' => (int) ($registro->frequencia ?? 0),
            'timecreated' => (int) $registro->timecreated,
            'timemodified' => (int) $registro->timemodified,
        ];
    }
}
