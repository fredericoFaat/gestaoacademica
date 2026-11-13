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

/**
 * Nível de complexidade das unidades didáticas de um curso acadêmico.
 *
 * O cadastro guarda o Título, o curso e a lista **ordenada** das unidades
 * didáticas do curso, cada uma com um nível de 1 a 5. As unidades oferecidas
 * são as dos currículos herdados pelo vínculo do curso (curso → vínculo do
 * curso → currículo → vínculo do currículo → unidade didática).
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_gestaoacademica\local\servicos;

defined('MOODLE_INTERNAL') || die();

/**
 * Porta de leitura e escrita do nível de complexidade.
 */
class niveis_complexidade {
    /** Tabela do cadastro. */
    public const TABELA = 'local_gestaoacademica_nivel_complexidade';
    /** Prefixo do Título automático. */
    public const PREFIXO = 'Nível_de_complexidade_';
    /** Valores aceitos para o nível de cada unidade. */
    public const NIVEIS = [1, 2, 3, 4, 5];

    /**
     * Próximo Título automático.
     *
     * @return string
     */
    public static function proximo_codigo(): string {
        return comum::proximo_codigo(self::TABELA, self::PREFIXO);
    }

    /**
     * Cursos acadêmicos para o seletor.
     *
     * @return array[] id, title, sigla
     */
    public static function cursos(): array {
        global $DB;
        $saida = [];
        foreach ($DB->get_records(cursos::TABELA_CURSO, null, 'title ASC, id ASC', 'id, title, sigla') as $curso) {
            $saida[] = [
                'id' => (int) $curso->id,
                'title' => (string) $curso->title,
                'sigla' => (string) ($curso->sigla ?? ''),
            ];
        }
        return $saida;
    }

    /**
     * Unidades didáticas do curso, por todos os currículos do vínculo dele.
     *
     * Uma consulta por tabela; a unidade que aparece em mais de um currículo
     * entra uma vez. Ordem natural do Título.
     *
     * @param int $cursoid
     * @return array[] id, title, sigla
     */
    public static function unidades_do_curso(int $cursoid): array {
        global $DB;
        if ($cursoid <= 0) {
            return [];
        }
        $curriculoids = [];
        foreach ($DB->get_records(cursos::TABELA_VINCULO, ['cursoid' => $cursoid], '', 'id, curriculoid') as $vinculo) {
            if ((int) $vinculo->curriculoid > 0) {
                $curriculoids[(int) $vinculo->curriculoid] = true;
            }
        }
        if (!$curriculoids) {
            return [];
        }
        $unidadeids = [];
        $vinculos = $DB->get_records_list(curriculos::TABELA_VINCULO, 'curriculoid', array_keys($curriculoids),
            '', 'id, unidadecurricularid');
        foreach ($vinculos as $vinculo) {
            if ((int) $vinculo->unidadecurricularid > 0) {
                $unidadeids[(int) $vinculo->unidadecurricularid] = true;
            }
        }
        if (!$unidadeids) {
            return [];
        }
        $saida = [];
        foreach ($DB->get_records_list(unidades::TABELA_UNIDADE, 'id', array_keys($unidadeids), '',
                'id, title, sigla') as $unidade) {
            $saida[] = [
                'id' => (int) $unidade->id,
                'title' => (string) $unidade->title,
                'sigla' => (string) ($unidade->sigla ?? ''),
            ];
        }
        usort($saida, static fn(array $a, array $b): int => strnatcasecmp($a['title'], $b['title']));
        return $saida;
    }

    /**
     * Itens gravados (JSON), na ordem: [{unidadeid, nivel}].
     *
     * @param string|null $json
     * @return array[]
     */
    private static function decodificar(?string $json): array {
        $lista = json_decode((string) $json, true);
        if (!is_array($lista)) {
            return [];
        }
        $saida = [];
        foreach ($lista as $item) {
            if (!is_array($item)) {
                continue;
            }
            $unidadeid = (int) ($item['unidadeid'] ?? 0);
            $nivel = (int) ($item['nivel'] ?? 0);
            if ($unidadeid > 0 && in_array($nivel, self::NIVEIS, true)) {
                $saida[] = ['unidadeid' => $unidadeid, 'nivel' => $nivel];
            }
        }
        return $saida;
    }

    /**
     * Registros cadastrados, com o curso e as unidades resolvidos.
     *
     * @return array[]
     */
    public static function listar(): array {
        global $DB;
        $registros = $DB->get_records(self::TABELA, null, 'title ASC, id ASC');
        if (!$registros) {
            return [];
        }
        $cursos = $DB->get_records_menu(cursos::TABELA_CURSO, null, '', 'id, title');
        $unidadeids = [];
        foreach ($registros as $registro) {
            foreach (self::decodificar($registro->itens) as $item) {
                $unidadeids[$item['unidadeid']] = true;
            }
        }
        $unidades = $unidadeids
            ? $DB->get_records_list(unidades::TABELA_UNIDADE, 'id', array_keys($unidadeids), '', 'id, title, sigla')
            : [];
        $saida = [];
        foreach ($registros as $registro) {
            $saida[] = self::formatar($registro, $cursos, $unidades);
        }
        return $saida;
    }

    /**
     * Um registro, para a edição e o detalhe.
     *
     * @param int $id
     * @return array
     */
    public static function detalhar(int $id): array {
        global $DB;
        $registro = $DB->get_record(self::TABELA, ['id' => $id], '*', IGNORE_MISSING);
        if (!$registro) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $cursos = $DB->get_records_menu(cursos::TABELA_CURSO, ['id' => (int) $registro->cursoid], '', 'id, title');
        $ids = array_column(self::decodificar($registro->itens), 'unidadeid');
        $unidades = $ids ? $DB->get_records_list(unidades::TABELA_UNIDADE, 'id', $ids, '', 'id, title, sigla') : [];
        return self::formatar($registro, $cursos, $unidades);
    }

    /**
     * Forma comum da lista e do detalhe.
     *
     * @param \stdClass $registro
     * @param array $cursos id => título
     * @param array $unidades id => registro da unidade
     * @return array
     */
    private static function formatar(\stdClass $registro, array $cursos, array $unidades): array {
        $itens = [];
        foreach (self::decodificar($registro->itens) as $item) {
            $unidade = $unidades[$item['unidadeid']] ?? null;
            if (!$unidade) {
                continue;
            }
            $itens[] = [
                'unidadeid' => $item['unidadeid'],
                'nivel' => $item['nivel'],
                'title' => (string) $unidade->title,
                'sigla' => (string) ($unidade->sigla ?? ''),
            ];
        }
        return [
            'id' => (int) $registro->id,
            'title' => (string) $registro->title,
            'cursoid' => (int) $registro->cursoid,
            'curso' => (string) ($cursos[(int) $registro->cursoid] ?? ''),
            'itens' => $itens,
            'timecreated' => (int) $registro->timecreated,
            'timemodified' => (int) $registro->timemodified,
        ];
    }

    /**
     * Grava o cadastro: Título, curso e a lista ordenada de unidades + nível.
     *
     * Toda unidade enviada precisa ser do curso, aparecer uma vez só e ter nível
     * de 1 a 5. A ordem do payload é a ordem gravada.
     *
     * @param array $dados id, title, cursoid, itens [{unidadeid, nivel}]
     * @param int $userid
     * @return int id gravado
     */
    public static function salvar(array $dados, int $userid): int {
        global $DB;
        $cursoid = (int) ($dados['cursoid'] ?? 0);
        if ($cursoid <= 0 || !$DB->record_exists(cursos::TABELA_CURSO, ['id' => $cursoid])) {
            throw new \moodle_exception('erro_nivel_complexidade_curso', 'local_gestaoacademica');
        }
        $permitidas = array_column(self::unidades_do_curso($cursoid), 'id');
        $itens = [];
        $vistas = [];
        foreach ((array) ($dados['itens'] ?? []) as $item) {
            $unidadeid = (int) ($item['unidadeid'] ?? 0);
            $nivel = (int) ($item['nivel'] ?? 0);
            if (!in_array($unidadeid, $permitidas, true) || isset($vistas[$unidadeid])) {
                throw new \moodle_exception('erro_nivel_complexidade_unidade', 'local_gestaoacademica');
            }
            if (!in_array($nivel, self::NIVEIS, true)) {
                throw new \moodle_exception('erro_nivel_complexidade_valor', 'local_gestaoacademica');
            }
            $vistas[$unidadeid] = true;
            $itens[] = ['unidadeid' => $unidadeid, 'nivel' => $nivel];
        }
        if (!$itens) {
            throw new \moodle_exception('erro_nivel_complexidade_unidades', 'local_gestaoacademica');
        }
        // `title`, unicidade e autoria pela regra única dos cadastros (§6).
        return comum::salvar_cadastro(self::TABELA, [
            'id' => (int) ($dados['id'] ?? 0),
            'title' => (string) ($dados['title'] ?? ''),
        ], $userid, self::PREFIXO, [
            'extras' => [
                'cursoid' => $cursoid,
                'itens' => json_encode($itens),
            ],
        ]);
    }

    /**
     * Exclui um cadastro.
     *
     * @param int $id
     */
    public static function excluir(int $id): void {
        global $DB;
        if ($id <= 0 || !$DB->record_exists(self::TABELA, ['id' => $id])) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $DB->delete_records(self::TABELA, ['id' => $id]);
    }

    /**
     * Cascata da exclusão do curso: os níveis dele saem junto.
     *
     * @param int $cursoid
     */
    public static function remover_curso(int $cursoid): void {
        global $DB;
        $DB->delete_records(self::TABELA, ['cursoid' => $cursoid]);
    }

    /**
     * Cascata da exclusão da unidade didática: ela sai da lista de cada nível.
     *
     * @param int $unidadeid
     * @param int $userid
     */
    public static function remover_unidade(int $unidadeid, int $userid): void {
        global $DB;
        $like = $DB->sql_like('itens', ':padrao');
        $registros = $DB->get_records_select(self::TABELA, $like,
            ['padrao' => '%"unidadeid":' . $unidadeid . ',%'], '', 'id, itens');
        foreach ($registros as $registro) {
            $itens = array_values(array_filter(self::decodificar($registro->itens),
                static fn(array $item): bool => $item['unidadeid'] !== $unidadeid));
            $DB->update_record(self::TABELA, (object) [
                'id' => $registro->id,
                'itens' => json_encode($itens),
                'timemodified' => time(),
                'usermodified' => $userid,
            ]);
        }
    }
}
