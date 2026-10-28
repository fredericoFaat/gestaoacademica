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
 * Porta de escrita do tipo de legenda (TLEQ) e da legenda (LEGD) (AGENTS.md §11).
 *
 * O tipo de legenda é um cadastro simples (nome, código e descrição) — a sigla
 * saiu da etapa. A legenda pertence a um tipo de legenda — o mesmo desenho da
 * competência com o tipo de competência: guarda o `tipoid` e recusa id
 * inexistente — e mantém a sigla, que é o rótulo curto usado no diário.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class legendas {
    /** Tabela do tipo de legenda. */
    public const TABELA_TIPO = 'local_gestaoacademica_legenda_tipo';
    /** Tabela da legenda. */
    public const TABELA_LEGENDA = 'local_gestaoacademica_legenda';

    /** Prefixo do código do tipo de legenda. */
    public const PREFIXO_TIPO = 'TLEQ';
    /** Prefixo do código da legenda. */
    public const PREFIXO_LEGENDA = 'LEGD';

    /** Tabela e prefixo de cada etapa. */
    private const MAPA = [
        'tipo' => [self::TABELA_TIPO, self::PREFIXO_TIPO],
        'legenda' => [self::TABELA_LEGENDA, self::PREFIXO_LEGENDA],
    ];

    /**
     * Próximo código automático: prefixo + 4 dígitos crescentes.
     *
     * @param string $campo tipo|legenda
     * @return string
     */
    public static function proximo_codigo(string $campo): string {
        return comum::proximo_codigo(self::tabela($campo), self::prefixo($campo));
    }

    /**
     * Tipos de legenda ou legendas cadastradas, na ordem do nome.
     *
     * A legenda traz o tipo (`tipoid` e `tiponome`); o tipo é um cadastro simples.
     *
     * @param string $campo tipo|legenda
     * @return array
     */
    public static function listar(string $campo): array {
        global $DB;
        $tabela = self::tabela($campo);
        $tipos = $DB->get_records_menu(self::TABELA_TIPO, null, '', 'id, name');
        $saida = [];
        foreach ($DB->get_records($tabela, null, 'name ASC, id ASC') as $registro) {
            $item = [
                'id' => (int) $registro->id,
                'entidade' => $campo,
                'name' => (string) $registro->name,
                'code' => (string) $registro->code,
                'description' => (string) ($registro->description ?? ''),
                'timecreated' => (int) $registro->timecreated,
                'timemodified' => (int) $registro->timemodified,
            ];
            if ($campo === 'legenda') {
                // A sigla é da legenda: o tipo de legenda não tem mais o campo.
                $item['sigla'] = (string) ($registro->sigla ?? '');
                $tipoid = (int) ($registro->tipoid ?? 0);
                $item['tipoid'] = $tipoid;
                $item['tiponome'] = (string) ($tipos[$tipoid] ?? '');
            }
            $saida[] = $item;
        }
        return $saida;
    }

    /**
     * Grava o tipo de legenda ou a legenda (cadastro novo ou edição).
     *
     * O código é gerado no servidor como TLEQ/LEGD + 4 números e, na edição, o
     * código já gravado é preservado: a numeração não avança ao editar (§6).
     *
     * @param array $dados entidade (tipo|legenda), id, name, code, sigla, description, tipoid
     * @param int $userid
     * @return int
     */
    public static function salvar(array $dados, int $userid): int {
        $campo = self::campo($dados['entidade'] ?? '');
        // O código é gerado pelo servidor (a etapa não é importável por CSV): o
        // prefixo passado ao comum faz a numeração nascer no backend (§6).
        if ($campo === 'tipo') {
            // O tipo de legenda não tem sigla: a etapa ficou com nome, código e descrição.
            return comum::salvar_cadastro(self::TABELA_TIPO, $dados, $userid, self::PREFIXO_TIPO);
        }
        $tipoid = (int) ($dados['tipoid'] ?? 0);
        if ($tipoid <= 0) {
            throw new \moodle_exception('erro_legenda_tipo_obrigatorio', 'local_gestaoacademica');
        }
        // O tipo precisa existir: id de outro site ou de registro excluído não entra.
        comum::validar_ids([$tipoid], self::TABELA_TIPO, 'erro_legenda_tipo_invalido');
        return comum::salvar_cadastro(self::TABELA_LEGENDA, $dados, $userid, self::PREFIXO_LEGENDA, [
            'sigla' => true,
            'extras' => ['tipoid' => $tipoid],
        ]);
    }

    /**
     * Detalhe somente leitura do tipo de legenda ou da legenda (§12).
     *
     * @param string $campo tipo|legenda
     * @param int $id
     * @return array
     */
    public static function detalhar(string $campo, int $id): array {
        global $DB;
        if ($id <= 0) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $registro = $DB->get_record(self::tabela($campo), ['id' => $id], '*', MUST_EXIST);
        $saida = [
            'id' => (int) $registro->id,
            'entidade' => $campo,
            'name' => (string) $registro->name,
            'code' => (string) $registro->code,
            'description' => (string) ($registro->description ?? ''),
            'timecreated' => (int) $registro->timecreated,
            'timemodified' => (int) $registro->timemodified,
        ];
        if ($campo === 'legenda') {
            $saida['sigla'] = (string) ($registro->sigla ?? '');
            $saida['tipoid'] = (int) ($registro->tipoid ?? 0);
            $saida['tiponome'] = (string) ($DB->get_field(self::TABELA_TIPO, 'name',
                ['id' => (int) ($registro->tipoid ?? 0)]) ?: '');
        }
        return $saida;
    }

    /**
     * Exclui o tipo de legenda ou a legenda.
     *
     * Tipo em uso por qualquer legenda é recusado (`erro_tipo_legenda_em_uso`),
     * para não deixar legenda órfã. A legenda não é citada por outro cadastro.
     *
     * @param string $campo tipo|legenda
     * @param int $id
     * @param int $userid quem excluiu
     */
    public static function excluir(string $campo, int $id, int $userid): void {
        global $DB;
        $tabela = self::tabela($campo);
        if ($id <= 0 || !$DB->record_exists($tabela, ['id' => $id])) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        if ($campo === 'tipo' && $DB->record_exists(self::TABELA_LEGENDA, ['tipoid' => $id])) {
            throw new \moodle_exception('erro_tipo_legenda_em_uso', 'local_gestaoacademica');
        }
        $DB->delete_records($tabela, ['id' => $id]);
    }

    /**
     * Valida o nome da etapa e devolve o campo canônico.
     *
     * @param mixed $campo
     * @return string tipo|legenda
     */
    private static function campo($campo): string {
        $valor = (string) $campo;
        if (!isset(self::MAPA[$valor])) {
            throw new \moodle_exception('erro_tipo_invalido', 'local_gestaoacademica');
        }
        return $valor;
    }

    /**
     * Tabela do campo informado.
     *
     * @param string $campo tipo|legenda
     * @return string
     */
    private static function tabela(string $campo): string {
        return comum::tabela_do_campo(self::MAPA, self::campo($campo));
    }

    /**
     * Prefixo do código automático do campo informado.
     *
     * @param string $campo tipo|legenda
     * @return string
     */
    private static function prefixo(string $campo): string {
        return comum::prefixo_do_campo(self::MAPA, self::campo($campo));
    }
}
