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
 * Porta de escrita da legenda (Legenda_) (AGENTS.md §11).
 *
 * A legenda não tem mais tipo: ela é o cadastro que vira **fato observado** no
 * diário de instrução e/ou **motivo de ausência** na lista de presença, e as
 * duas marcações são checkboxes do próprio formulário. A sigla é o rótulo curto
 * usado no diário e o código Legenda_ identifica o registro.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class legendas {
    /** Tabela da legenda. */
    public const TABELA_LEGENDA = 'local_gestaoacademica_legenda';

    /** Prefixo do código da legenda. */
    public const PREFIXO_LEGENDA = 'Legenda_';

    /** Uso da legenda: motivo de ausência da lista de presença. */
    public const USO_MOTIVO = 'motivoausencia';

    /** Uso da legenda: fato observado do diário de instrução. */
    public const USO_FATO = 'fatoobservado';

    /**
     * Próximo código automático: Legenda_ + 4 dígitos crescentes.
     *
     * @return string
     */
    public static function proximo_codigo(): string {
        return comum::proximo_codigo(self::TABELA_LEGENDA, self::PREFIXO_LEGENDA);
    }

    /**
     * Legendas cadastradas, na ordem do nome.
     *
     * @param string|null $uso quando informado, devolve só as legendas marcadas
     *                         como `motivoausencia` ou `fatoobservado`
     * @return array
     */
    public static function listar(?string $uso = null): array {
        global $DB;
        $saida = [];
        foreach ($DB->get_records(self::TABELA_LEGENDA, null, 'name ASC, id ASC') as $registro) {
            $item = self::formatar($registro);
            if ($uso !== null && empty($item[$uso])) {
                continue;
            }
            $saida[] = $item;
        }
        return $saida;
    }

    /**
     * Grava a legenda (cadastro novo ou edição).
     *
     * O código é gerado no servidor como Legenda_ + 4 números e, na edição, o código
     * já gravado é preservado: a numeração não avança ao editar (§6). A legenda
     * precisa ter ao menos um uso marcado, senão não aparece em nenhuma tela.
     *
     * @param array $dados id, code, sigla, description, motivoausencia, fatoobservado
     * @param int $userid
     * @return int
     */
    public static function salvar(array $dados, int $userid): int {
        global $DB;

        $motivo = !empty($dados[self::USO_MOTIVO]);
        $fato = !empty($dados[self::USO_FATO]);
        if (!$motivo && !$fato) {
            throw new \moodle_exception('erro_legenda_uso_obrigatorio', 'local_gestaoacademica');
        }
        // A tela não pede Descrição: editando, a descrição já gravada (importada
        // pelo CSV) é preservada em vez de ser apagada pela gravação.
        $id = (int) ($dados['id'] ?? 0);
        if ($id > 0 && !array_key_exists('description', $dados)) {
            $dados['description'] = (string) $DB->get_field(self::TABELA_LEGENDA, 'description', ['id' => $id]);
        }
        // A legenda não pede Nome na tela: o código Legenda_ é o rótulo e o nome já
        // gravado é preservado na edição (§6).
        return comum::salvar_cadastro(self::TABELA_LEGENDA, $dados, $userid, self::PREFIXO_LEGENDA, [
            'sigla' => true,
            'nome_do_codigo' => true,
            'extras' => [
                self::USO_MOTIVO => $motivo ? 1 : 0,
                self::USO_FATO => $fato ? 1 : 0,
            ],
        ]);
    }

    /**
     * Exclui a legenda.
     *
     * A legenda não é citada por outro cadastro: os fatos do diário e os motivos
     * de ausência guardam cópia do nome, da sigla e do código, então excluir não
     * deixa referência órfã.
     *
     * @param int $id
     * @param int $userid quem excluiu
     */
    public static function excluir(int $id, int $userid): void {
        global $DB;
        if ($id <= 0 || !$DB->record_exists(self::TABELA_LEGENDA, ['id' => $id])) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $DB->delete_records(self::TABELA_LEGENDA, ['id' => $id]);
    }

    /**
     * Formato público da legenda.
     *
     * @param \stdClass $registro
     * @return array
     */
    private static function formatar(\stdClass $registro): array {
        return [
            'id' => (int) $registro->id,
            'entidade' => 'legenda',
            'name' => (string) $registro->name,
            'code' => (string) $registro->code,
            'sigla' => (string) ($registro->sigla ?? ''),
            'description' => (string) ($registro->description ?? ''),
            'motivoausencia' => (bool) ($registro->motivoausencia ?? false),
            'fatoobservado' => (bool) ($registro->fatoobservado ?? false),
            'timecreated' => (int) $registro->timecreated,
            'timemodified' => (int) $registro->timemodified,
        ];
    }
}
