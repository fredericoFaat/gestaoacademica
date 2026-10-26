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
 * Porta de escrita do curso acadêmico e do seu vínculo (AGENTS.md §16).
 *
 * O tipo (TCSO) e o curso (CRSO) são cadastros simples. O vínculo é um
 * registro próprio — um curso, um projeto pedagógico, um currículo, um perfil
 * de egresso, turmas e especialidades — porque o mesmo curso pode ter mais de
 * um vínculo. Nome, código, descrição e referências são validados aqui e o
 * código automático nunca vem do cliente.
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
    /** Tabela dos vínculos do curso acadêmico. */
    public const TABELA_VINCULO = 'local_gestaoacademica_curso_vinculo';

    /** Prefixo do código automático do tipo de curso. */
    public const PREFIXO_TIPO = 'TCSO';
    /** Prefixo do código automático do curso acadêmico. */
    public const PREFIXO_CURSO = 'CRSO';

    /** Etapa do tipo de curso. */
    public const TIPO = 'curso_tipo';
    /** Etapa do curso acadêmico. */
    public const CURSO = 'curso';
    /** Etapa do vínculo do curso acadêmico. */
    public const VINCULO = 'curso_vinculo';

    /** Tabela das turmas, da Gestão de serviços. */
    private const TABELA_TURMA = 'local_gestaoacademica_turma';

    /**
     * Próximo código automático: prefixo + 4 dígitos crescentes.
     *
     * @param string $campo curso_tipo|curso
     * @return string
     */
    public static function proximo_codigo(string $campo): string {
        return comum::proximo_codigo(self::tabela($campo), self::prefixo($campo));
    }

    /**
     * Tipos, cursos, vínculos e as opções dos campos da etapa de vínculo.
     *
     * @return array
     */
    public static function listar(): array {
        global $DB;
        $mapas = self::mapas_de_opcoes();
        $tipos = [];
        foreach ($DB->get_records(self::TABELA_TIPO, null, 'name ASC, id ASC') as $registro) {
            $tipos[] = self::formatar($registro, self::TIPO);
        }
        $nomesTipos = $DB->get_records_menu(self::TABELA_TIPO, null, '', 'id, name');
        $cursos = [];
        foreach ($DB->get_records(self::TABELA_CURSO, null, 'name ASC, id ASC') as $registro) {
            $item = self::formatar($registro, self::CURSO);
            $item['tiponome'] = (string) ($nomesTipos[$item['tipoid']] ?? '');
            $cursos[] = $item;
        }
        return [
            'tipos' => $tipos,
            'cursos' => $cursos,
            'vinculos' => self::listar_vinculos($mapas),
            'projetos' => array_values($mapas['projetos']),
            'curriculos' => array_values($mapas['curriculos']),
            'perfis' => array_values($mapas['perfis']),
            'turmas' => array_values($mapas['turmas']),
            'especialidades' => array_values($mapas['especialidades']),
        ];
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
     * O tipo é opcional: sem escolha o curso fica com `tipoid` 0 (AGENTS.md §16).
     * Os vínculos não passam por aqui — eles têm etapa própria.
     *
     * @param array $dados name, description, tipoid, id
     * @param int $userid
     * @return int
     */
    public static function salvar_curso(array $dados, int $userid): int {
        $id = (int) ($dados['id'] ?? 0);
        $extras = [];
        if (array_key_exists('tipoid', $dados) || $id <= 0) {
            $tipoid = (int) ($dados['tipoid'] ?? 0);
            if ($tipoid > 0) {
                comum::validar_ids([$tipoid], self::TABELA_TIPO, 'erro_curso_tipo_invalido');
            }
            $extras['tipoid'] = $tipoid;
        }
        return self::salvar_registro(self::TABELA_CURSO, $dados, self::CURSO, $userid, $extras);
    }

    /**
     * Valida e grava o vínculo do curso com projeto, currículo, perfil, turmas e especialidades.
     *
     * O vínculo é único por curso + projeto + currículo + perfil; repetir a
     * combinação é recusado em vez de criar um registro duplicado.
     *
     * @param array $dados cursoid, projetoid, curriculoid, perfilid, turmaids, especialidadeids, id
     * @param int $userid
     * @return int
     */
    public static function salvar_vinculo(array $dados, int $userid): int {
        global $DB;
        $id = (int) ($dados['id'] ?? 0);
        $referencias = [
            'cursoid' => [self::TABELA_CURSO, 'erro_curso_vinculo_curso_obrigatorio', 'erro_curso_vinculo_curso_invalido'],
            'projetoid' => [projetos::TABELA, 'erro_curso_vinculo_projeto_obrigatorio', 'erro_curso_vinculo_projeto_invalido'],
            'curriculoid' => [curriculos::TABELA_CURRICULO, 'erro_curso_vinculo_curriculo_obrigatorio',
                'erro_curso_vinculo_curriculo_invalido'],
            'perfilid' => [competencias::TABELA_PERFIL, 'erro_curso_vinculo_perfil_obrigatorio',
                'erro_curso_vinculo_perfil_invalido'],
        ];
        $registro = [];
        foreach ($referencias as $campo => [$tabela, $erroObrigatorio, $erroInvalido]) {
            $valor = (int) ($dados[$campo] ?? 0);
            if ($valor <= 0) {
                throw new \moodle_exception($erroObrigatorio, 'local_gestaoacademica');
            }
            comum::validar_ids([$valor], $tabela, $erroInvalido);
            $registro[$campo] = $valor;
        }

        $turmaids = comum::ids_array($dados['turmaids'] ?? []);
        if (!$turmaids) {
            throw new \moodle_exception('erro_curso_vinculo_turma_obrigatoria', 'local_gestaoacademica');
        }
        comum::validar_ids($turmaids, self::TABELA_TURMA, 'erro_curso_vinculo_turma_invalida');

        $especialidadeids = comum::ids_array($dados['especialidadeids'] ?? []);
        if (!$especialidadeids) {
            throw new \moodle_exception('erro_curso_vinculo_especialidade_obrigatoria', 'local_gestaoacademica');
        }
        comum::validar_ids($especialidadeids, especialidades::TABELA_ESPECIALIDADE, 'erro_curso_vinculo_especialidade_invalida');
        $registro['turmaids'] = json_encode($turmaids);
        $registro['especialidadeids'] = json_encode($especialidadeids);

        $duplicado = $DB->get_records(self::TABELA_VINCULO, [
            'cursoid' => $registro['cursoid'],
            'projetoid' => $registro['projetoid'],
            'curriculoid' => $registro['curriculoid'],
            'perfilid' => $registro['perfilid'],
        ], '', 'id');
        if (array_diff(array_map('intval', array_keys($duplicado)), [$id])) {
            throw new \moodle_exception('erro_curso_vinculo_duplicado', 'local_gestaoacademica');
        }

        if ($id > 0) {
            if (!$DB->record_exists(self::TABELA_VINCULO, ['id' => $id])) {
                throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
            }
            $DB->update_record(self::TABELA_VINCULO, (object) ($registro + [
                'id' => $id,
                'timemodified' => time(),
                'usermodified' => $userid,
            ]));
            return $id;
        }
        $registro['timecreated'] = time();
        $registro['timemodified'] = time();
        $registro['usermodified'] = $userid;
        return (int) $DB->insert_record(self::TABELA_VINCULO, (object) $registro);
    }

    /**
     * Exclui um tipo, um curso acadêmico ou um vínculo.
     *
     * O tipo em uso por um curso é recusado; excluir o curso apaga os seus
     * vínculos, para não sobrar vínculo órfão.
     *
     * @param string $campo curso_tipo|curso|curso_vinculo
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
        if ($campo === self::CURSO) {
            $DB->delete_records(self::TABELA_VINCULO, ['cursoid' => $id]);
        }
        $DB->delete_records($tabela, ['id' => $id]);
    }

    /**
     * Remove os vínculos de um projeto pedagógico excluído.
     *
     * Chamado por `projetos::excluir()` para não deixar referência órfã.
     *
     * @param int $projetoid
     * @param int $userid
     */
    public static function remover_projeto(int $projetoid, int $userid): void {
        global $DB;
        if ($projetoid > 0) {
            $DB->delete_records(self::TABELA_VINCULO, ['projetoid' => $projetoid]);
        }
    }

    /**
     * Remove os vínculos de um currículo excluído.
     *
     * Chamado por `curriculos::excluir()`.
     *
     * @param int $curriculoid
     * @param int $userid
     */
    public static function remover_curriculo(int $curriculoid, int $userid): void {
        global $DB;
        if ($curriculoid > 0) {
            $DB->delete_records(self::TABELA_VINCULO, ['curriculoid' => $curriculoid]);
        }
    }

    /**
     * Remove os vínculos de um perfil de egresso excluído.
     *
     * Chamado por `competencias::excluir()`.
     *
     * @param int $perfilid
     * @param int $userid
     */
    public static function remover_perfil(int $perfilid, int $userid): void {
        global $DB;
        if ($perfilid > 0) {
            $DB->delete_records(self::TABELA_VINCULO, ['perfilid' => $perfilid]);
        }
    }

    /**
     * Remove uma turma excluída da lista JSON dos vínculos.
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
     * Remove uma especialidade excluída da lista JSON dos vínculos.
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
     * Remove um id de uma das listas JSON dos vínculos.
     *
     * @param string $campo turmaids|especialidadeids
     * @param int $id
     * @param int $userid
     */
    private static function remover_da_lista(string $campo, int $id, int $userid): void {
        comum::remover_id_json(self::TABELA_VINCULO, $campo, $id, $userid);
    }

    /**
     * Vínculos cadastrados com os nomes das referências resolvidos.
     *
     * @param array|null $mapas opções já carregadas (evita consultar duas vezes)
     * @return array
     */
    private static function listar_vinculos(?array $mapas = null): array {
        global $DB;
        $mapas = $mapas ?? self::mapas_de_opcoes();
        $saida = [];
        foreach ($DB->get_records(self::TABELA_VINCULO, null, 'id ASC') as $registro) {
            $saida[] = self::formatar_vinculo($registro, $mapas);
        }
        return $saida;
    }

    /**
     * Opções (id, name, code) das tabelas que aparecem na etapa de vínculo.
     *
     * @return array
     */
    private static function mapas_de_opcoes(): array {
        return [
            'cursos' => self::opcoes(self::TABELA_CURSO),
            'projetos' => self::opcoes(projetos::TABELA),
            'curriculos' => self::opcoes(curriculos::TABELA_CURRICULO),
            'perfis' => self::opcoes(competencias::TABELA_PERFIL),
            'turmas' => self::opcoes(self::TABELA_TURMA),
            'especialidades' => self::opcoes(especialidades::TABELA_ESPECIALIDADE),
        ];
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
        comum::garantir_codigo_unico($tabela, $codigo, $id);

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
        }
        return $saida;
    }

    /**
     * Formato público do vínculo do curso, com ids e nomes das referências.
     *
     * @param \stdClass $registro
     * @param array $mapas opções por tabela
     * @return array
     */
    private static function formatar_vinculo(\stdClass $registro, array $mapas): array {
        $turmaids = comum::ids_array($registro->turmaids);
        $especialidadeids = comum::ids_array($registro->especialidadeids);
        return [
            'id' => (int) $registro->id,
            'entidade' => self::VINCULO,
            'cursoid' => (int) $registro->cursoid,
            'cursonome' => self::nome($mapas['cursos'], (int) $registro->cursoid),
            'projetoid' => (int) $registro->projetoid,
            'projetonome' => self::nome($mapas['projetos'], (int) $registro->projetoid),
            'curriculoid' => (int) $registro->curriculoid,
            'curriculonome' => self::nome($mapas['curriculos'], (int) $registro->curriculoid),
            'perfilid' => (int) $registro->perfilid,
            'perfilnome' => self::nome($mapas['perfis'], (int) $registro->perfilid),
            'turmaids' => $turmaids,
            'turmas' => self::nomes($turmaids, $mapas['turmas']),
            'especialidadeids' => $especialidadeids,
            'especialidades' => self::nomes($especialidadeids, $mapas['especialidades']),
            'timecreated' => (int) $registro->timecreated,
            'timemodified' => (int) $registro->timemodified,
        ];
    }

    /**
     * Nome de uma opção, ou string vazia quando o registro não existe mais.
     *
     * @param array $opcoes id => opção
     * @param int $id
     * @return string
     */
    private static function nome(array $opcoes, int $id): string {
        return (string) ($opcoes[$id]['name'] ?? '');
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
     * Tabela do campo informado.
     *
     * @param string $campo curso_tipo|curso|curso_vinculo
     * @return string
     */
    private static function tabela(string $campo): string {
        if ($campo === self::TIPO) {
            return self::TABELA_TIPO;
        }
        if ($campo === self::CURSO) {
            return self::TABELA_CURSO;
        }
        if ($campo === self::VINCULO) {
            return self::TABELA_VINCULO;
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
