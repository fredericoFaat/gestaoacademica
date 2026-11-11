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
 * Porta de escrita da modalidade de competência (Modalidade_de_competência_).
 *
 * Cadastro de apoio das competências, no grupo **Cadastros** da Gestão
 * (AGENTS.md §6/§16): Título (o código, editável no modal de confirmação),
 * **sigla** opcional de até 8 caracteres e **descrição** opcional. Não pede
 * Nome — o Título é o rótulo e o nome nasce com o código.
 *
 * A modalidade ainda não é citada por outro cadastro: excluir não tem cascata,
 * como a certificação e a metodologia didática.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class competencia_modalidades {
    /** Tabela da modalidade de competência. */
    public const TABELA = 'local_gestaoacademica_competencia_modalidade';
    /** Prefixo do código automático (Modalidade_de_competência_ + 4 números). */
    public const PREFIXO = 'Modalidade_de_competência_';

    /**
     * Próximo código automático: Modalidade_de_competência_ + 4 dígitos crescentes.
     *
     * @return string
     */
    public static function proximo_codigo(): string {
        return comum::proximo_codigo(self::TABELA, self::PREFIXO);
    }

    /**
     * Modalidades cadastradas, na ordem do Título.
     *
     * @return array
     */
    public static function listar(): array {
        global $DB;
        $saida = [];
        foreach ($DB->get_records(self::TABELA, null, 'title ASC, id ASC') as $registro) {
            $saida[] = self::formatar($registro);
        }
        return $saida;
    }

    /**
     * Detalhe somente leitura da modalidade.
     *
     * @param int $id
     * @return array
     */
    public static function detalhar(int $id): array {
        global $DB;
        if ($id <= 0) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        return self::formatar($DB->get_record(self::TABELA, ['id' => $id], '*', MUST_EXIST));
    }

    /**
     * Grava a modalidade (cadastro novo ou edição).
     *
     * O código nasce com `Modalidade_de_competência_` + 4 números e é **editável**
     * (§6): o valor informado é o gravado, inclusive na edição. Código em branco
     * no cadastro novo cai no próximo número e, na edição, mantém o já gravado.
     *
     * @param array $dados id, title, sigla, description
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
        $opcoes = [
            'sigla' => true,
            // O Título é o rótulo (§6): o nome gravado acompanha o código.
            'nome_do_codigo' => true,
            'codigo_do_cliente_na_edicao' => true,
        ];
        // A descrição é opcional: sem o campo no envio (caso do CSV), o texto
        // gravado é preservado em vez de ser apagado.
        if (array_key_exists('description', $dados)) {
            $opcoes['extras'] = ['description' => trim((string) $dados['description'])];
        }
        return comum::salvar_cadastro(self::TABELA, $dados, $userid, '', $opcoes);
    }

    /**
     * Exclui a modalidade.
     *
     * Nenhum outro cadastro cita a modalidade de competência: excluir não tem
     * cascata.
     *
     * @param int $id
     * @param int $userid quem excluiu
     */
    public static function excluir(int $id, int $userid): void {
        global $DB;
        if ($id <= 0 || !$DB->record_exists(self::TABELA, ['id' => $id])) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $DB->delete_records(self::TABELA, ['id' => $id]);
    }

    /**
     * Registro no formato que a tela consome.
     *
     * @param \stdClass $registro
     * @return array
     */
    private static function formatar(\stdClass $registro): array {
        return [
            'id' => (int) $registro->id,
            'name' => (string) $registro->title,
            'title' => (string) $registro->title,
            'sigla' => (string) ($registro->sigla ?? ''),
            'description' => (string) ($registro->description ?? ''),
            'timecreated' => (int) $registro->timecreated,
            'timemodified' => (int) $registro->timemodified,
            'arquivado' => !empty($registro->arquivado),
        ];
    }
}
