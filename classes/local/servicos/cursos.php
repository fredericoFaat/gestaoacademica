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
 * Porta de escrita do curso acadêmico (AGENTS.md §16).
 *
 * O tipo de curso (TCSO) é cadastrado primeiro e o curso acadêmico (CRSO) o
 * referencia (`tipoid`). O curso guarda ainda os vínculos escolhidos no próprio
 * registro, em JSON: projetos pedagógicos (PPCS), turmas da gestão de serviços
 * e especialidades (ESPC).
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cursos {
    /** Tabela dos tipos de curso acadêmico. */
    public const TABELA_TIPO = 'local_gestaoacademica_curso_tipo';
    /** Tabela dos cursos acadêmicos. */
    public const TABELA_CURSO = 'local_gestaoacademica_curso';

    /** Prefixo do código automático do tipo de curso. */
    public const PREFIXO_TIPO = 'TCSO';
    /** Prefixo do código automático do curso acadêmico. */
    public const PREFIXO_CURSO = 'CRSO';

    /** Etapa do tipo de curso. */
    public const TIPO = 'curso_tipo';
    /** Etapa do curso acadêmico. */
    public const CURSO = 'curso';
    /** Etapa dos vínculos do curso acadêmico. */
    public const VINCULO = 'curso_vinculo';

    /**
     * Próximo código automático: prefixo + 4 dígitos crescentes.
     *
     * @param string $campo curso_tipo|curso
     * @return string
     */
    public static function proximo_codigo(string $campo): string {
        global $DB;
        $tabela = self::tabela($campo);
        $prefixo = self::prefixo($campo);
        $codigos = $DB->get_fieldset_select($tabela, 'code', $DB->sql_like('code', ':p'), ['p' => $prefixo . '%']);
        $maior = 0;
        foreach ($codigos as $codigo) {
            $maior = max($maior, (int) substr((string) $codigo, strlen($prefixo)));
        }
        return $prefixo . str_pad((string) ($maior + 1), 4, '0', STR_PAD_LEFT);
    }

    /**
     * Tipos, cursos e as opções dos três multiselects da etapa de vínculo.
     *
     * @return array
     */
    public static function listar(): array {
        global $DB;
        $tipos = [];
        foreach ($DB->get_records(self::TABELA_TIPO, null, 'name ASC, id ASC') as $registro) {
            $tipos[] = self::formatar($registro, self::TIPO);
        }
        $projetos = self::opcoes(projetos::TABELA);
        $turmas = self::opcoes('local_gestaoacademica_turma');
        $especialidades = self::opcoes(especialidades::TABELA_ESPECIALIDADE);
        $nomesTipos = $DB->get_records_menu(self::TABELA_TIPO, null, '', 'id, name');
        $saida = [];
        foreach ($DB->get_records(self::TABELA_CURSO, null, 'name ASC, id ASC') as $registro) {
            $item = self::formatar($registro, self::CURSO);
            $item['tiponome'] = (string) ($nomesTipos[$item['tipoid']] ?? '');
            $item['projetos'] = self::nomes($item['projetoids'], $projetos);
            $item['turmas'] = self::nomes($item['turmaids'], $turmas);
            $item['especialidades'] = self::nomes($item['especialidadeids'], $especialidades);
            $saida[] = $item;
        }
        return [
            'tipos' => $tipos,
            'cursos' => $saida,
            'projetos' => array_values($projetos),
            'turmas' => array_values($turmas),
            'especialidades' => array_values($especialidades),
        ];
    }

    /**
     * Tipo de curso ou curso acadêmico pelo id, para a edição e o detalhe.
     *
     * @param string $campo curso_tipo|curso
     * @param int $id
     * @return array
     */
    public static function detalhar(string $campo, int $id): array {
        global $DB;
        if ($id <= 0) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $registro = $DB->get_record(self::tabela($campo), ['id' => $id], '*', MUST_EXIST);
        $item = self::formatar($registro, $campo);
        if ($campo === self::CURSO) {
            $item['tiponome'] = (string) $DB->get_field(self::TABELA_TIPO, 'name', ['id' => $item['tipoid']]) ?: '';
            $item['projetos'] = self::nomes($item['projetoids'], self::opcoes(projetos::TABELA));
            $item['turmas'] = self::nomes($item['turmaids'], self::opcoes('local_gestaoacademica_turma'));
            $item['especialidades'] = self::nomes($item['especialidadeids'], self::opcoes(especialidades::TABELA_ESPECIALIDADE));
        }
        return $item;
    }

    /**
     * Valida e grava um tipo de curso acadêmico.
     *
     * @param array $dados name, description, id
     * @param int $userid
     * @return int
     */
    public static function salvar_tipo(array $dados, int $userid): int {
        return self::salvar_registro(self::TABELA_TIPO, $dados, self::TIPO, $userid);
    }

    /**
     * Valida e grava um curso acadêmico.
     *
     * Sem as chaves dos vínculos no payload os gravados são preservados: o
     * formulário do curso não mexe nas escolhas da etapa de vínculo (§16).
     * O tipo é opcional: sem escolha o curso fica com `tipoid` 0.
     *
     * @param array $dados name, description, tipoid, projetoids, turmaids, especialidadeids, id
     * @param int $userid
     * @return int
     */
    public static function salvar_curso(array $dados, int $userid): int {
        $id = (int) ($dados['id'] ?? 0);
        $referencias = [
            'projetoids' => [projetos::TABELA, 'erro_curso_projeto_invalido'],
            'turmaids' => ['local_gestaoacademica_turma', 'erro_curso_turma_invalida'],
            'especialidadeids' => [especialidades::TABELA_ESPECIALIDADE, 'erro_curso_especialidade_invalida'],
        ];
        $extras = [];
        foreach ($referencias as $campo => [$tabela, $erro]) {
            if (array_key_exists($campo, $dados) || $id <= 0) {
                $ids = self::ids_array($dados[$campo] ?? []);
                self::validar_ids($ids, $tabela, $erro);
                $extras[$campo] = json_encode($ids);
            }
        }
        if (array_key_exists('tipoid', $dados) || $id <= 0) {
            $tipoid = (int) ($dados['tipoid'] ?? 0);
            if ($tipoid > 0) {
                self::validar_ids([$tipoid], self::TABELA_TIPO, 'erro_curso_tipo_invalido');
            }
            $extras['tipoid'] = $tipoid;
        }
        return self::salvar_registro(self::TABELA_CURSO, $dados, self::CURSO, $userid, $extras);
    }

    /**
     * Grava os vínculos do curso: projeto pedagógico, turma e especialidade.
     *
     * @param int $cursoid
     * @param array $projetoids
     * @param array $turmaids
     * @param array $especialidadeids
     * @param int $userid
     * @return int id do curso
     */
    public static function salvar_vinculos(
        int $cursoid,
        array $projetoids,
        array $turmaids,
        array $especialidadeids,
        int $userid
    ): int {
        global $DB;
        if ($cursoid <= 0 || !$DB->record_exists(self::TABELA_CURSO, ['id' => $cursoid])) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $projetoids = self::ids_array($projetoids);
        if (!$projetoids) {
            throw new \moodle_exception('erro_curso_projeto_obrigatorio', 'local_gestaoacademica');
        }
        self::validar_ids($projetoids, projetos::TABELA, 'erro_curso_projeto_invalido');
        $turmaids = self::ids_array($turmaids);
        if (!$turmaids) {
            throw new \moodle_exception('erro_curso_turma_obrigatoria', 'local_gestaoacademica');
        }
        self::validar_ids($turmaids, 'local_gestaoacademica_turma', 'erro_curso_turma_invalida');
        $especialidadeids = self::ids_array($especialidadeids);
        if (!$especialidadeids) {
            throw new \moodle_exception('erro_curso_especialidade_obrigatoria', 'local_gestaoacademica');
        }
        self::validar_ids($especialidadeids, especialidades::TABELA_ESPECIALIDADE, 'erro_curso_especialidade_invalida');

        $DB->update_record(self::TABELA_CURSO, (object) [
            'id' => $cursoid,
            'projetoids' => json_encode($projetoids),
            'turmaids' => json_encode($turmaids),
            'especialidadeids' => json_encode($especialidadeids),
            'timemodified' => time(),
            'usermodified' => $userid,
        ]);
        return $cursoid;
    }

    /**
     * Exclui um tipo de curso ou um curso acadêmico.
     *
     * O tipo em uso por um curso é recusado, para não deixar o curso apontando
     * para um tipo inexistente.
     *
     * @param string $campo curso_tipo|curso
     * @param int $id
     * @param int $userid
     */
    public static function excluir(string $campo, int $id, int $userid): void {
        global $DB;
        $tabela = self::tabela($campo);
        if ($id <= 0 || !$DB->record_exists($tabela, ['id' => $id])) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        if ($campo === self::TIPO && $DB->record_exists(self::TABELA_CURSO, ['tipoid' => $id])) {
            throw new \moodle_exception('erro_curso_tipo_em_uso', 'local_gestaoacademica');
        }
        $DB->delete_records($tabela, ['id' => $id]);
    }

    /**
     * Remove um projeto pedagógico excluído da lista JSON dos cursos.
     *
     * Chamado por `projetos::excluir()`.
     *
     * @param int $projetoid
     * @param int $userid
     */
    public static function remover_projeto(int $projetoid, int $userid): void {
        self::remover_da_lista('projetoids', $projetoid, $userid);
    }

    /**
     * Remove uma turma excluída da lista JSON dos cursos.
     *
     * Chamado por `gestor::excluir()` na etapa Turma (AGENTS.md §16).
     *
     * @param int $turmaid
     * @param int $userid
     */
    public static function remover_turma(int $turmaid, int $userid = 0): void {
        self::remover_da_lista('turmaids', $turmaid, $userid);
    }

    /**
     * Remove uma especialidade excluída da lista JSON dos cursos.
     *
     * Chamado por `especialidades::excluir()`.
     *
     * @param int $especialidadeid
     * @param int $userid
     */
    public static function remover_especialidade(int $especialidadeid, int $userid): void {
        self::remover_da_lista('especialidadeids', $especialidadeid, $userid);
    }

    /**
     * Remove um id de uma das listas JSON dos cursos.
     *
     * @param string $campo projetoids|turmaids|especialidadeids
     * @param int $id
     * @param int $userid
     */
    private static function remover_da_lista(string $campo, int $id, int $userid): void {
        global $DB;
        if ($id <= 0) {
            return;
        }
        foreach ($DB->get_records(self::TABELA_CURSO, null, 'id', 'id, ' . $campo) as $curso) {
            $ids = self::ids_array($curso->{$campo});
            $novos = array_values(array_filter($ids, static fn(int $valor): bool => $valor !== $id));
            if (count($novos) === count($ids)) {
                continue;
            }
            $DB->update_record(self::TABELA_CURSO, (object) [
                'id' => (int) $curso->id,
                $campo => json_encode($novos),
                'timemodified' => time(),
                'usermodified' => $userid,
            ]);
        }
    }

    /**
     * Grava name/description validando nome e código.
     *
     * O código nunca vem do cliente: na criação é o próximo prefixo + 4 dígitos
     * e, na edição, o código já gravado é preservado (AGENTS.md §6).
     *
     * @param string $tabela
     * @param array $dados name, description, id
     * @param string $campo curso_tipo|curso
     * @param int $userid
     * @param array $extras campos adicionais
     * @return int
     */
    private static function salvar_registro(string $tabela, array $dados, string $campo, int $userid, array $extras = []): int {
        global $DB;
        $nome = trim((string) ($dados['name'] ?? ''));
        if ($nome === '') {
            throw new \moodle_exception('erro_nome_obrigatorio', 'local_gestaoacademica');
        }
        $id = (int) ($dados['id'] ?? 0);
        if ($id > 0 && !$DB->record_exists($tabela, ['id' => $id])) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $codigo = $id > 0
            ? (string) $DB->get_field($tabela, 'code', ['id' => $id], MUST_EXIST)
            : self::proximo_codigo($campo);
        $duplicado = $DB->get_record($tabela, ['code' => $codigo], 'id');
        if ($duplicado && (int) $duplicado->id !== $id) {
            throw new \moodle_exception('erro_codigo_duplicado', 'local_gestaoacademica');
        }

        $registro = (object) [
            'name' => \core_text::substr($nome, 0, 255),
            'code' => \core_text::substr($codigo, 0, 32),
            'description' => (string) ($dados['description'] ?? ''),
            'timemodified' => time(),
            'usermodified' => $userid,
        ];
        foreach ($extras as $chave => $valor) {
            $registro->{$chave} = $valor;
        }
        if ($id > 0) {
            $registro->id = $id;
            $DB->update_record($tabela, $registro);
            return $id;
        }
        $registro->timecreated = time();
        return (int) $DB->insert_record($tabela, $registro);
    }

    /**
     * Opções (id, name, code) de uma tabela de referência, na ordem do nome.
     *
     * @param string $tabela
     * @return array id => opção
     */
    private static function opcoes(string $tabela): array {
        global $DB;
        $saida = [];
        foreach ($DB->get_records($tabela, null, 'name ASC, id ASC', 'id, name, code') as $registro) {
            $saida[(int) $registro->id] = [
                'id' => (int) $registro->id,
                'name' => (string) $registro->name,
                'code' => (string) $registro->code,
            ];
        }
        return $saida;
    }

    /**
     * Formato público do tipo ou do curso acadêmico.
     *
     * @param \stdClass $registro
     * @param string $campo curso_tipo|curso
     * @return array
     */
    private static function formatar(\stdClass $registro, string $campo): array {
        $saida = [
            'id' => (int) $registro->id,
            'entidade' => $campo,
            'name' => (string) $registro->name,
            'code' => (string) $registro->code,
            'description' => (string) ($registro->description ?? ''),
            'timecreated' => (int) $registro->timecreated,
            'timemodified' => (int) $registro->timemodified,
        ];
        if ($campo === self::CURSO) {
            $saida['tipoid'] = (int) ($registro->tipoid ?? 0);
            $saida['tiponome'] = '';
            $saida['projetoids'] = self::ids_array($registro->projetoids);
            $saida['projetos'] = [];
            $saida['turmaids'] = self::ids_array($registro->turmaids);
            $saida['turmas'] = [];
            $saida['especialidadeids'] = self::ids_array($registro->especialidadeids);
            $saida['especialidades'] = [];
        }
        return $saida;
    }

    /**
     * Nomes na ordem dos ids gravados.
     *
     * @param int[] $ids
     * @param array $opcoes id => opção
     * @return string[]
     */
    private static function nomes(array $ids, array $opcoes): array {
        return array_values(array_filter(array_map(
            static fn(int $id): ?string => $opcoes[$id]['name'] ?? null,
            $ids
        )));
    }

    /**
     * Valida uma lista de ids contra uma tabela existente.
     *
     * @param int[] $ids
     * @param string $tabela
     * @param string $erro
     */
    private static function validar_ids(array $ids, string $tabela, string $erro): void {
        if (!$ids) {
            return;
        }
        global $DB;
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'ref');
        $validos = array_map('intval', $DB->get_fieldset_select($tabela, 'id', "id $insql", $params));
        if (count($validos) !== count(array_unique($ids))) {
            throw new \moodle_exception($erro, 'local_gestaoacademica');
        }
    }

    /**
     * Decodifica uma lista de ids vinda de JSON ou array.
     *
     * @param mixed $valor
     * @return int[]
     */
    private static function ids_array($valor): array {
        $ids = is_array($valor) ? $valor : (json_decode((string) $valor, true) ?: []);
        $ids = array_map('intval', is_array($ids) ? $ids : []);
        return array_values(array_unique(array_filter($ids, static fn(int $id): bool => $id > 0)));
    }

    /**
     * Tabela do campo informado.
     *
     * @param string $campo curso_tipo|curso
     * @return string
     */
    private static function tabela(string $campo): string {
        if ($campo === self::TIPO) {
            return self::TABELA_TIPO;
        }
        if ($campo === self::CURSO) {
            return self::TABELA_CURSO;
        }
        throw new \moodle_exception('erro_tipo_invalido', 'local_gestaoacademica');
    }

    /**
     * Prefixo do código automático do campo informado.
     *
     * @param string $campo curso_tipo|curso
     * @return string
     */
    private static function prefixo(string $campo): string {
        if ($campo === self::TIPO) {
            return self::PREFIXO_TIPO;
        }
        if ($campo === self::CURSO) {
            return self::PREFIXO_CURSO;
        }
        throw new \moodle_exception('erro_tipo_invalido', 'local_gestaoacademica');
    }
}
