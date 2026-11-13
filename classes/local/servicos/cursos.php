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
 * A modalidade (Modalidade_de_curso_) e o curso (Curso_) são cadastros simples. O vínculo é um
 * registro próprio — um curso, um projeto pedagógico, um currículo, um perfil
 * por competências, turmas e especialidades — porque o mesmo curso pode ter mais de
 * um vínculo. Nome, código, descrição e referências são validados aqui e o
 * código automático nunca vem do cliente.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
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
    public const PREFIXO_TIPO = 'Modalidade_de_curso_';
    /** Prefixo do código automático do curso acadêmico. */
    public const PREFIXO_CURSO = 'Curso_';
    /** Prefixo do Título automático do vínculo do curso. */
    public const PREFIXO_VINCULO = 'Vínculo_de_curso_';

    /** Etapa do tipo de curso. */
    public const TIPO = 'curso_tipo';
    /** Etapa do curso acadêmico. */
    public const CURSO = 'curso';
    /** Etapa do vínculo do curso acadêmico. */
    public const VINCULO = 'curso_vinculo';

    /** Tabela das turmas, da Gestão de serviços. */
    private const TABELA_TURMA = 'local_gestaoacademica_turma';

    /** Tabela e prefixo de cada etapa; o vínculo também tem Título (AGENTS.md §16). */
    private const MAPA = [
        self::TIPO => [self::TABELA_TIPO, self::PREFIXO_TIPO],
        self::CURSO => [self::TABELA_CURSO, self::PREFIXO_CURSO],
        self::VINCULO => [self::TABELA_VINCULO, self::PREFIXO_VINCULO],
    ];

    /**
     * Próximo código automático: prefixo + 4 dígitos crescentes.
     *
     * @param string $campo curso_tipo|curso|curso_vinculo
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
        foreach ($DB->get_records(self::TABELA_TIPO, null, 'title ASC, id ASC') as $registro) {
            $tipos[] = self::formatar($registro, self::TIPO);
        }
        $nomestipos = $DB->get_records_menu(self::TABELA_TIPO, null, '', 'id, title');
        $cursos = [];
        foreach ($DB->get_records(self::TABELA_CURSO, null, 'title ASC, id ASC') as $registro) {
            $item = self::formatar($registro, self::CURSO);
            $item['tiponome'] = (string) ($nomestipos[$item['tipoid']] ?? '');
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
     * @param array $dados name, title, id
     * @param int $userid
     * @return int
     */
    public static function salvar_tipo(array $dados, int $userid): int {
        // A modalidade de curso não tem campo Nome: o código Modalidade_de_curso_ é o rótulo.
        return comum::salvar_cadastro(self::TABELA_TIPO, $dados, $userid, self::PREFIXO_TIPO, [
            'nome_do_codigo' => true,
        ]);
    }

    /**
     * Valida e grava um curso acadêmico.
     *
     * O tipo é opcional: sem escolha o curso fica com `tipoid` 0 (AGENTS.md §16).
     * Os vínculos não passam por aqui — eles têm etapa própria.
     *
     * @param array $dados name, title, tipoid, id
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
        // Início e término do curso são opcionais (0 = sem data). O término é
        // inclusivo até o fim do dia; no payload de edição sem as chaves, o
        // valor gravado é preservado.
        if (array_key_exists('datainicio', $dados) || array_key_exists('datafim', $dados) || $id <= 0) {
            $datainicio = self::timestamp_data($dados['datainicio'] ?? '');
            $datafim = self::timestamp_data($dados['datafim'] ?? '', true);
            if ($datainicio === null || $datafim === null) {
                throw new \moodle_exception('erro_curso_data', 'local_gestaoacademica');
            }
            if ($datainicio > 0 && $datafim > 0 && $datafim < $datainicio) {
                throw new \moodle_exception('erro_curso_data_ordem', 'local_gestaoacademica');
            }
            $extras['datainicio'] = $datainicio;
            $extras['datafim'] = $datafim;
        }
        return comum::salvar_cadastro(self::TABELA_CURSO, $dados, $userid, self::PREFIXO_CURSO, [
            // Sem campo Nome: o Título (Curso_) é o rótulo; a sigla é opcional.
            'nome_do_codigo' => true,
            'sigla' => true,
            'extras' => $extras,
        ]);
    }

    /**
     * Valida e grava o vínculo do curso com projeto, currículo, perfil, turmas e especialidades.
     *
     * O vínculo é único por curso + projeto + currículo + perfil; repetir a
     * combinação é recusado em vez de criar um registro duplicado.
     *
     * @param array $dados title, cursoid, projetoid, turmaids, especialidadeids, id
     *                      (currículo e perfil são herdados do projeto)
     * @param int $userid
     * @return int
     */
    public static function salvar_vinculo(array $dados, int $userid): int {
        global $DB;
        $id = (int) ($dados['id'] ?? 0);
        $referencias = [
            'cursoid' => [self::TABELA_CURSO, 'erro_curso_vinculo_curso_obrigatorio', 'erro_curso_vinculo_curso_invalido'],
            'projetoid' => [projetos::TABELA, 'erro_curso_vinculo_projeto_obrigatorio', 'erro_curso_vinculo_projeto_invalido'],
        ];
        $registro = [];
        foreach ($referencias as $campo => [$tabela, $erroobrigatorio, $erroinvalido]) {
            $valor = (int) ($dados[$campo] ?? 0);
            if ($valor <= 0) {
                throw new \moodle_exception($erroobrigatorio, 'local_gestaoacademica');
            }
            comum::validar_ids([$valor], $tabela, $erroinvalido);
            $registro[$campo] = $valor;
        }

        // Currículo e perfil por competências vêm do projeto pedagógico: a tela
        // do curso não os escolhe mais e o payload do cliente é ignorado.
        $projeto = $DB->get_record(
            projetos::TABELA,
            ['id' => $registro['projetoid']],
            'id, curriculoid, perfilid',
            IGNORE_MISSING
        );
        if (!$projeto) {
            throw new \moodle_exception('erro_curso_vinculo_projeto_invalido', 'local_gestaoacademica');
        }
        $registro['curriculoid'] = (int) $projeto->curriculoid;
        $registro['perfilid'] = (int) $projeto->perfilid;
        if ($registro['curriculoid'] <= 0) {
            throw new \moodle_exception('erro_curso_vinculo_projeto_sem_curriculo', 'local_gestaoacademica');
        }
        if ($registro['perfilid'] <= 0) {
            throw new \moodle_exception('erro_curso_vinculo_projeto_sem_perfil', 'local_gestaoacademica');
        }
        comum::validar_ids(
            [$registro['curriculoid']],
            curriculos::TABELA_CURRICULO,
            'erro_curso_vinculo_curriculo_invalido'
        );
        comum::validar_ids(
            [$registro['perfilid']],
            competencias::TABELA_PERFIL,
            'erro_curso_vinculo_perfil_invalido'
        );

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

        // Título do vínculo (Vínculo_de_curso_ + 4 números): o campo é editável no
        // modal de confirmação e a numeração não avança na edição (§6).
        $codigo = trim((string) ($dados['title'] ?? ''));
        if ($codigo === '') {
            $codigo = comum::proximo_codigo(self::TABELA_VINCULO, self::PREFIXO_VINCULO);
        }
        $codigo = \core_text::substr($codigo, 0, 80);
        comum::garantir_codigo_unico(self::TABELA_VINCULO, $codigo, $id);
        $registro['title'] = $codigo;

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
            // O nível de complexidade é do curso: sem ele, o cadastro fica órfão.
            niveis_complexidade::remover_curso($id);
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
            projetos::limpar_curriculo($curriculoid);
            $DB->delete_records(self::TABELA_VINCULO, ['curriculoid' => $curriculoid]);
        }
    }

    /**
     * Remove os vínculos de um perfil por competências excluído.
     *
     * Chamado por `competencias::excluir()`.
     *
     * @param int $perfilid
     * @param int $userid
     */
    public static function remover_perfil(int $perfilid, int $userid): void {
        global $DB;
        if ($perfilid > 0) {
            projetos::limpar_perfil($perfilid);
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
     * Opções (id, name, title) das tabelas que aparecem na etapa de vínculo.
     *
     * @return array
     */
    private static function mapas_de_opcoes(): array {
        $curriculos = self::opcoes(curriculos::TABELA_CURRICULO);
        $perfis = self::opcoes(competencias::TABELA_PERFIL);
        return [
            'cursos' => self::opcoes(self::TABELA_CURSO),
            'projetos' => self::opcoes_projetos($curriculos, $perfis),
            'curriculos' => $curriculos,
            'perfis' => $perfis,
            'turmas' => self::opcoes(self::TABELA_TURMA),
            'especialidades' => self::opcoes(especialidades::TABELA_ESPECIALIDADE),
        ];
    }

    /**
     * Opções de projeto com o currículo/perfil herdados pelos vínculos do curso.
     *
     * @param array $curriculos id => opção
     * @param array $perfis id => opção
     * @return array
     */
    private static function opcoes_projetos(array $curriculos, array $perfis): array {
        global $DB;
        $saida = [];
        foreach (
            $DB->get_records(
                projetos::TABELA,
                null,
                'title ASC, id ASC',
                'id, title, curriculoid, perfilid'
            ) as $registro
        ) {
            $curriculoid = (int) ($registro->curriculoid ?? 0);
            $perfilid = (int) ($registro->perfilid ?? 0);
            $saida[(int) $registro->id] = [
                'id' => (int) $registro->id,
                'name' => (string) $registro->title,
                'title' => (string) $registro->title,
                'curriculoid' => $curriculoid,
                'curriculonome' => (string) ($curriculos[$curriculoid]['name'] ?? ''),
                'perfilid' => $perfilid,
                'perfilnome' => (string) ($perfis[$perfilid]['name'] ?? ''),
            ];
        }
        return $saida;
    }

    /**
     * Opções (id, name, title) de uma tabela de referência, na ordem do nome.
     *
     * @param string $tabela
     * @return array id => opção
     */
    private static function opcoes(string $tabela): array {
        global $DB;
        $saida = [];
        foreach ($DB->get_records($tabela, null, 'title ASC, id ASC', 'id, title') as $registro) {
            $saida[(int) $registro->id] = [
                'id' => (int) $registro->id,
                'name' => (string) $registro->title,
                'title' => (string) $registro->title,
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
            'name' => (string) $registro->title,
            'title' => (string) $registro->title,
            'description' => (string) ($registro->description ?? ''),
            'timecreated' => (int) $registro->timecreated,
            'timemodified' => (int) $registro->timemodified,
            'arquivado' => !empty($registro->arquivado),
        ];
        if ($campo === self::CURSO) {
            $saida['sigla'] = (string) ($registro->sigla ?? '');
            $saida['tipoid'] = (int) ($registro->tipoid ?? 0);
            $saida['tiponome'] = '';
            $saida['datainicio'] = (int) ($registro->datainicio ?? 0);
            $saida['datafim'] = (int) ($registro->datafim ?? 0);
            $saida['arquivado'] = !empty($registro->arquivado);
            // Datas já no formato do input type=date, sem depender do fuso do navegador.
            $saida['datainicioiso'] = $saida['datainicio'] > 0 ? date('Y-m-d', $saida['datainicio']) : '';
            $saida['datafimiso'] = $saida['datafim'] > 0 ? date('Y-m-d', $saida['datafim']) : '';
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
            'title' => (string) ($registro->title ?? ''),
            'cursoid' => (int) $registro->cursoid,
            'cursonome' => self::nome($mapas['cursos'], (int) $registro->cursoid),
            'projetoid' => (int) $registro->projetoid,
            'projetonome' => self::nome($mapas['projetos'], (int) $registro->projetoid),
            'curriculoid' => (int) $registro->curriculoid,
            'curriculonome' => self::nome($mapas['curriculos'], (int) $registro->curriculoid),
            'perfilid' => (int) $registro->perfilid,
            'perfilnome' => self::nome($mapas['perfis'], (int) $registro->perfilid),
            'turmaids' => $turmaids,
            'turmas' => comum::nomes($turmaids, $mapas['turmas'], 'name'),
            'especialidadeids' => $especialidadeids,
            'especialidades' => comum::nomes($especialidadeids, $mapas['especialidades'], 'name'),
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
     * Grade curricular de um curso acadêmico.
     *
     * O projeto e o currículo são herdados do vínculo do próprio curso: o
     * seletor nunca aceita um projeto ou currículo que não esteja ligado a ele.
     * Sem uma escolha válida, a leitura assume a primeira opção herdada; curso
     * sem vínculo devolve as listas vazias, para a tela explicar o que falta.
     *
     * A resposta é plana: os períodos, módulos e campos usados no currículo e as
     * unidades com carga horária e pré-requisitos. A tela agrupa por módulo e
     * campo e usa os períodos como colunas (§16).
     *
     * @param int $cursoid
     * @param int $projetoid
     * @param int $curriculoid
     * @return array
     */
    public static function grade(int $cursoid = 0, int $projetoid = 0, int $curriculoid = 0): array {
        global $DB;
        $resposta = [
            'cursos' => [],
            'curso' => null,
            'projetos' => [],
            'projeto' => null,
            'curriculos' => [],
            'curriculo' => null,
            'periodos' => [],
            'modulos' => [],
            'campos' => [],
            'unidades' => [],
        ];

        foreach ($DB->get_records(self::TABELA_CURSO, null, 'title ASC, id ASC', 'id, title, sigla') as $registro) {
            $resposta['cursos'][] = self::opcao_grade($registro, true);
        }
        if ($cursoid <= 0) {
            return $resposta;
        }

        $curso = $DB->get_record(self::TABELA_CURSO, ['id' => $cursoid], 'id, title, sigla', IGNORE_MISSING);
        if (!$curso) {
            return $resposta;
        }
        $resposta['curso'] = self::opcao_grade($curso, true);

        $vinculos = $DB->get_records(
            self::TABELA_VINCULO,
            ['cursoid' => $cursoid],
            'id ASC',
            'id, projetoid, curriculoid'
        );
        if (!$vinculos) {
            return $resposta;
        }

        // Só os pares projeto + currículo que existem de verdade entram nos
        // seletores. O vínculo pode apontar para um cadastro já excluído.
        $pares = [];
        $projetoids = [];
        $curriculoids = [];
        foreach ($vinculos as $vinculo) {
            $projetoidvinculo = (int) $vinculo->projetoid;
            $curriculoidvinculo = (int) $vinculo->curriculoid;
            if ($projetoidvinculo <= 0 || $curriculoidvinculo <= 0) {
                continue;
            }
            $pares[$projetoidvinculo][$curriculoidvinculo] = true;
            $projetoids[$projetoidvinculo] = true;
            $curriculoids[$curriculoidvinculo] = true;
        }
        if (!$pares) {
            return $resposta;
        }

        $registrosprojetos = $DB->get_records_list(
            projetos::TABELA,
            'id',
            array_keys($projetoids),
            '',
            'id, title'
        );
        $registroscurriculos = $DB->get_records_list(
            curriculos::TABELA_CURRICULO,
            'id',
            array_keys($curriculoids),
            '',
            'id, title'
        );

        $paresvalidos = [];
        foreach ($pares as $projetoidpar => $curriculoidspar) {
            if (!isset($registrosprojetos[$projetoidpar])) {
                continue;
            }
            $validos = [];
            foreach (array_keys($curriculoidspar) as $curriculoidpar) {
                if (isset($registroscurriculos[$curriculoidpar])) {
                    $validos[] = (int) $curriculoidpar;
                }
            }
            if ($validos) {
                $paresvalidos[$projetoidpar] = $validos;
                $resposta['projetos'][] = self::opcao_grade($registrosprojetos[$projetoidpar]);
            }
        }
        if (!$paresvalidos) {
            return $resposta;
        }
        usort($resposta['projetos'], static fn(array $a, array $b): int =>
            strnatcasecmp((string) $a['title'], (string) $b['title']));

        if (!isset($paresvalidos[$projetoid])) {
            $projetoid = (int) array_key_first($paresvalidos);
        }
        $resposta['projeto'] = self::opcao_grade($registrosprojetos[$projetoid]);

        foreach ($paresvalidos[$projetoid] as $curriculoidpar) {
            $resposta['curriculos'][] = self::opcao_grade($registroscurriculos[$curriculoidpar]);
        }
        usort($resposta['curriculos'], static fn(array $a, array $b): int =>
            strnatcasecmp((string) $a['title'], (string) $b['title']));
        if (!in_array($curriculoid, $paresvalidos[$projetoid], true)) {
            $curriculoid = (int) $resposta['curriculos'][0]['id'];
        }
        $resposta['curriculo'] = self::opcao_grade($registroscurriculos[$curriculoid]);

        $registros = $DB->get_records(
            curriculos::TABELA_VINCULO,
            ['curriculoid' => $curriculoid],
            'id ASC'
        );
        if (!$registros) {
            return $resposta;
        }

        // Uma consulta para todas as unidades e outra para os módulos/períodos:
        // a listagem não pode consultar por linha.
        $unidadeids = [];
        $prerequisitoids = [];
        foreach ($registros as $registro) {
            $unidadeids[(int) $registro->unidadecurricularid] = true;
            foreach (comum::ids_array($registro->prerequisitoids ?? null) as $prerequisitoid) {
                $prerequisitoids[$prerequisitoid] = true;
            }
        }
        $todosids = array_keys($unidadeids + $prerequisitoids);
        if (!$todosids) {
            return $resposta;
        }
        $unidades = $DB->get_records_list(
            unidades::TABELA_UNIDADE,
            'id',
            $todosids,
            '',
            'id, title, sigla'
        );
        $modulos = $DB->get_records_menu(curriculos::TABELA_MODULO, null, '', 'id, title');
        $periodos = $DB->get_records_menu(curriculos::TABELA_PERIODO, null, '', 'id, title');

        $periodosusados = [];
        $modulosusados = [];
        $camposusados = [];
        foreach ($registros as $registro) {
            $unidade = $unidades[(int) $registro->unidadecurricularid] ?? null;
            if (!$unidade) {
                continue;
            }
            $campo = (string) ($registro->campo ?? 'geral');
            if (!isset(curriculos::CAMPOS[$campo])) {
                $campo = 'geral';
            }
            $moduloid = (int) $registro->modulotipoid;
            $periodoid = (int) $registro->periodotipoid;
            $modulonome = (string) ($modulos[$moduloid] ?? 'Sem módulo');
            $periodonome = (string) ($periodos[$periodoid] ?? 'Sem período');
            $periodosusados[$periodoid] = $periodonome;
            $modulosusados[$moduloid] = $modulonome;
            $camposusados[$campo] = curriculos::CAMPOS[$campo];

            $prerequisitos = [];
            foreach (comum::ids_array($registro->prerequisitoids ?? null) as $prerequisitoid) {
                $prerequisito = $unidades[$prerequisitoid] ?? null;
                if ($prerequisito) {
                    $prerequisitos[] = [
                        'id' => (int) $prerequisito->id,
                        'nome' => (string) $prerequisito->title,
                        'sigla' => (string) ($prerequisito->sigla ?? ''),
                    ];
                }
            }

            $resposta['unidades'][] = [
                'id' => (int) $registro->id,
                'vinculoid' => (int) $registro->id,
                'unidadeid' => (int) $registro->unidadecurricularid,
                'nome' => (string) $unidade->title,
                'sigla' => (string) ($unidade->sigla ?? ''),
                'carga' => (int) $registro->cargahoraria,
                'campo' => $campo,
                'camponome' => curriculos::CAMPOS[$campo],
                'moduloid' => $moduloid,
                'modulonome' => $modulonome,
                'periodoid' => $periodoid,
                'periodonome' => $periodonome,
                'prerequisitos' => $prerequisitos,
            ];
        }
        if (!$resposta['unidades']) {
            return $resposta;
        }

        uasort($periodosusados, 'strnatcasecmp');
        $resposta['periodos'] = self::opcoes_grade($periodosusados);
        uasort($modulosusados, 'strnatcasecmp');
        $resposta['modulos'] = self::opcoes_grade($modulosusados);

        $ordemcampos = array_flip(array_keys(curriculos::CAMPOS));
        uksort($camposusados, static fn(string $a, string $b): int =>
            ($ordemcampos[$a] ?? 99) <=> ($ordemcampos[$b] ?? 99));
        $resposta['campos'] = [];
        foreach ($camposusados as $valor => $rotulo) {
            $resposta['campos'][] = ['valor' => (string) $valor, 'rotulo' => (string) $rotulo];
        }

        usort($resposta['unidades'], static function (array $a, array $b): int {
            foreach (['periodonome', 'modulonome', 'camponome', 'nome'] as $campo) {
                $comparacao = strnatcasecmp((string) $a[$campo], (string) $b[$campo]);
                if ($comparacao !== 0) {
                    return $comparacao;
                }
            }
            return (int) $a['id'] <=> (int) $b['id'];
        });

        return $resposta;
    }

    /**
     * Opção de seletor da grade (curso, projeto ou currículo).
     *
     * @param \stdClass $registro
     * @param bool $comsigla inclui a sigla do curso
     * @return array
     */
    private static function opcao_grade(\stdClass $registro, bool $comsigla = false): array {
        $opcao = [
            'id' => (int) $registro->id,
            'title' => (string) $registro->title,
        ];
        if ($comsigla) {
            $opcao['sigla'] = (string) ($registro->sigla ?? '');
        }
        return $opcao;
    }

    /**
     * Converte um mapa id => título nos itens dos seletores da grade.
     *
     * @param array $mapa
     * @return array
     */
    private static function opcoes_grade(array $mapa): array {
        $saida = [];
        foreach ($mapa as $id => $titulo) {
            $saida[] = [
                'id' => (int) $id,
                'title' => (string) $titulo,
            ];
        }
        return $saida;
    }

    /**
     * Tabela do campo informado.
     *
     * @param string $campo curso_tipo|curso|curso_vinculo
     * @return string
     */
    private static function tabela(string $campo): string {
        return comum::tabela_do_campo(self::MAPA, $campo);
    }

    /**
     * Prefixo do código automático do campo informado.
     *
     * @param string $campo curso_tipo|curso|curso_vinculo
     * @return string
     */
    private static function prefixo(string $campo): string {
        return comum::prefixo_do_campo(self::MAPA, $campo);
    }

    /**
     * Converte a data do payload (`aaaa-mm-dd` ou `dd/mm/aaaa`) em timestamp.
     *
     * Vazio é "sem data" (0). O término vale até o fim do dia, como na
     * designação docente, para o período incluir o último dia.
     *
     * @param mixed $valor
     * @param bool $fimdodia
     * @return int|null null quando a data informada é inválida
     */
    private static function timestamp_data($valor, bool $fimdodia = false): ?int {
        $texto = trim((string) $valor);
        if ($texto === '') {
            return 0;
        }
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $texto, $partes)) {
            [$ano, $mes, $dia] = [(int) $partes[1], (int) $partes[2], (int) $partes[3]];
        } else if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $texto, $partes)) {
            [$ano, $mes, $dia] = [(int) $partes[3], (int) $partes[2], (int) $partes[1]];
        } else {
            return null;
        }
        if (!checkdate($mes, $dia, $ano)) {
            return null;
        }
        return $fimdodia
            ? make_timestamp($ano, $mes, $dia, 23, 59, 59)
            : make_timestamp($ano, $mes, $dia, 0, 0, 0);
    }
}
