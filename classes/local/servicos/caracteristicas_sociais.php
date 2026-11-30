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
 * Porta de escrita da característica social (Característica_social_).
 *
 * Catálogo de características sociais (liderança, comunicação, cooperação…)
 * avaliadas por **formulários do tipo Enquete**: a pergunta Likert ou de
 * pontuação de 1 a 10 se relaciona com uma característica, e as respostas viram a
 * nota da característica do discente (`avaliacoes_formulario`). Cadastro simples:
 * Título (o código, editável), sigla e descrição opcionais e arquivado.
 *
 * A característica citada por uma pergunta de modalidade de formulário não é
 * excluída (`erro_caracteristica_social_em_uso`): a relação ficaria órfã e as
 * respostas já dadas perderiam o rótulo.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class caracteristicas_sociais {
    /** Tabela da característica social. */
    public const TABELA = 'local_gestaoacademica_caracteristica_social';
    /** Prefixo do código automático (Característica_social_ + 4 números). */
    public const PREFIXO = 'Característica_social_';

    /**
     * Próximo código automático: Característica_social_ + 4 dígitos crescentes.
     *
     * @return string
     */
    public static function proximo_codigo(): string {
        return comum::proximo_codigo(self::TABELA, self::PREFIXO);
    }

    /**
     * Características cadastradas, na ordem do Título.
     *
     * @return array
     */
    public static function listar(): array {
        global $DB;
        $usos = self::usos();
        return array_values(array_map(static fn(\stdClass $r): array => self::formatar($r) + [
            'perguntas' => $usos[(int) $r->id] ?? 0,
        ], $DB->get_records(self::TABELA, null, 'title ASC, id ASC')));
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
        return self::formatar($DB->get_record(self::TABELA, ['id' => $id], '*', MUST_EXIST))
            + ['perguntas' => self::usos()[$id] ?? 0];
    }

    /**
     * Grava a característica (cadastro novo ou edição). Título em branco: o
     * cadastro novo recebe o próximo código e a edição mantém o gravado.
     *
     * @param array $dados id, title, sigla, description, arquivado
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
        $opcoes = ['sigla' => true, 'nome_do_codigo' => true, 'codigo_do_cliente_na_edicao' => true];
        // Sem o campo no envio (CSV antigo), a descrição gravada é preservada.
        if (array_key_exists('description', $dados)) {
            $opcoes['extras'] = ['description' => trim((string) $dados['description'])];
        }
        return comum::salvar_cadastro(self::TABELA, $dados, $userid, '', $opcoes);
    }

    /**
     * Exclui a característica, recusando a que uma pergunta ainda usa.
     *
     * @param int $id
     * @param int $userid
     */
    public static function excluir(int $id, int $userid): void {
        global $DB;
        if ($id <= 0 || !$DB->record_exists(self::TABELA, ['id' => $id])) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        if (!empty(self::usos()[$id])) {
            throw new \moodle_exception('erro_caracteristica_social_em_uso', 'local_gestaoacademica');
        }
        // O perfil social pesa a característica: sem a limpeza guardaria um id órfão.
        $transacao = $DB->start_delegated_transaction();
        perfis_sociais::remover_caracteristica($id);
        $DB->delete_records(self::TABELA, ['id' => $id]);
        $transacao->allow_commit();
    }

    /**
     * Quantas perguntas das modalidades de formulário citam cada característica.
     *
     * @return array<int, int>
     */
    public static function usos(): array {
        global $DB;
        $saida = [];
        $registros = $DB->get_records_select(informes::TABELA_MODALIDADE_TEXTO,
            "natureza = 'enquete' AND perguntas IS NOT NULL", null, '', 'id, perguntas');
        foreach ($registros as $registro) {
            foreach (json_decode((string) $registro->perguntas, true) ?: [] as $pergunta) {
                $relacao = $pergunta['relacao'] ?? null;
                if (is_array($relacao) && ($relacao['tipo'] ?? '') === 'caracteristica') {
                    $cid = (int) ($relacao['id'] ?? 0);
                    $saida[$cid] = ($saida[$cid] ?? 0) + 1;
                }
            }
        }
        return $saida;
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
