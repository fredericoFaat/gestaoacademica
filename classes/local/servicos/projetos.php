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
 * O projeto (PPCS + 4 dígitos) é só o cadastro: os vínculos com curso,
 * currículo, perfil de egresso, turmas e especialidades vivem na tabela de
 * vínculo do curso (`cursos::TABELA_VINCULO`), na etapa Vínculo do fluxo de
 * cursos e projetos pedagógicos.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class projetos {
    /** Tabela dos projetos pedagógicos. */
    public const TABELA = 'local_gestaoacademica_projeto_pedagogico';

    /** Prefixo do código automático do projeto pedagógico. */
    public const PREFIXO = 'PPCS';

    /** Etapa do projeto pedagógico. */
    public const PROJETO = 'projeto';

    /**
     * Próximo código automático: PPCS + 4 dígitos crescentes.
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
        foreach ($DB->get_records(self::TABELA, null, 'name ASC, id ASC') as $registro) {
            $saida[] = self::formatar($registro);
        }
        return ['projetos' => $saida];
    }

    /**
     * Valida e grava um projeto pedagógico.
     *
     * O código nunca vem do cliente: na criação é o próximo PPCS + 4 dígitos e,
     * na edição, o código gravado é preservado (AGENTS.md §6).
     *
     * @param array $dados name, description, id
     * @param int $userid
     * @return int
     */
    public static function salvar_projeto(array $dados, int $userid): int {
        global $DB;
        $nome = trim((string) ($dados['name'] ?? ''));
        if ($nome === '') {
            throw new \moodle_exception('erro_nome_obrigatorio', 'local_gestaoacademica');
        }
        $id = (int) ($dados['id'] ?? 0);
        if ($id > 0 && !$DB->record_exists(self::TABELA, ['id' => $id])) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }

        $registro = (object) [
            'name' => \core_text::substr($nome, 0, 255),
            'code' => self::codigo($id),
            'description' => (string) ($dados['description'] ?? ''),
            'timemodified' => time(),
            'usermodified' => $userid,
        ];
        if ($id > 0) {
            $registro->id = $id;
            $DB->update_record(self::TABELA, $registro);
            return $id;
        }
        $registro->timecreated = time();
        return (int) $DB->insert_record(self::TABELA, $registro);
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
     * Código do registro: o gravado na edição, o próximo na criação.
     *
     * @param int $id
     * @return string
     */
    private static function codigo(int $id): string {
        global $DB;
        return $id > 0
            ? (string) $DB->get_field(self::TABELA, 'code', ['id' => $id], MUST_EXIST)
            : self::proximo_codigo();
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
            'name' => (string) $registro->name,
            'code' => (string) $registro->code,
            'description' => (string) ($registro->description ?? ''),
            'timecreated' => (int) $registro->timecreated,
            'timemodified' => (int) $registro->timemodified,
        ];
    }
}
