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
 * Serviço da programação de agendas (AGENTS.md §16).
 *
 * O fluxo tem três etapas: agenda ("Agenda"), modalidade de horário ("Modalidade de
 * horário") e a programação em si. O código de cada cadastro é gerado aqui,
 * no servidor, com prefixo e quatro números crescentes; o cliente nunca escolhe
 * nem altera o código. Cada agenda tem uma única programação, criada junto com
 * ela; a etapa de edição carrega os dias e eventos já gravados dessa agenda.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class programacao {
    /** Etapa Agenda do fluxo. */
    public const AGENDA = 'agenda';
    /** Etapa Modalidade de horário do fluxo. */
    public const MODALIDADE = 'modalidade';
    /** Etapa Edição de programação do fluxo. */
    public const PROGRAMACAO = 'programacao';

    /** Tabelas do fluxo. */
    public const TABELA_AGENDA = 'local_gestaoacademica_agenda';
    /** Teto do tempo limite da lista de presença cadastrado na agenda (minutos de um dia). */
    public const TEMPO_LIMITE_MAXIMO = 1440;
    /** Tabela local_gestaoacademica_horario_modalidade. */
    public const TABELA_MODALIDADE = 'local_gestaoacademica_horario_modalidade';
    /** Tabela local_gestaoacademica_horario_modalidade_evento. */
    public const TABELA_MODALIDADE_EVENTO = 'local_gestaoacademica_horario_modalidade_evento';
    /** Tabela local_gestaoacademica_programacao. */
    public const TABELA_PROGRAMACAO = 'local_gestaoacademica_programacao';
    /** Tabela local_gestaoacademica_programacao_dia. */
    public const TABELA_DIA = 'local_gestaoacademica_programacao_dia';
    /** Tabela local_gestaoacademica_programacao_evento. */
    public const TABELA_EVENTO = 'local_gestaoacademica_programacao_evento';

    /** Prefixos dos códigos automáticos. */
    /**
     * A agenda é identificada pelo próprio texto do código, sem sigla (como o
     * modalidade de fluxo): o rótulo na tela é "Agenda_0001".
     */
    public const PREFIXO_AGENDA = 'Agenda_';
    /** Prefixo do código automático da modalidade de horário. */
    public const PREFIXO_MODALIDADE = 'Modalidade_de_horário_';

    /** Tabela e prefixo de cada etapa; a programação não tem código (AGENTS.md §16). */
    private const MAPA = [
        self::AGENDA => [self::TABELA_AGENDA, self::PREFIXO_AGENDA],
        self::MODALIDADE => [self::TABELA_MODALIDADE, self::PREFIXO_MODALIDADE],
        self::PROGRAMACAO => [self::TABELA_PROGRAMACAO, null],
    ];

    /**
     * Próximo código da etapa, no formato PREFIXO + 4 números crescentes.
     *
     * @param string $campo agenda ou modalidade
     * @return string
     */
    /**
     * Projetos pedagógicos com as unidades didáticas herdadas deles.
     *
     * O evento escolhe a unidade didática a partir do projeto pedagógico: o
     * projeto chega ao currículo pelo vínculo do curso (`_curso_vinculo`) e o
     * currículo às unidades pelo vínculo do currículo. Projeto sem unidades
     * no currículo não entra na lista.
     *
     * @return array
     */
    public static function projetos_unidades(int $userid = 0): array {
        global $DB;

        if ($userid <= 0) {
            global $USER;
            $userid = (int) $USER->id;
        }
        $gerencia = \local_gestaoacademica\local\capabilities::can_for(
            \local_gestaoacademica\local\capabilities::MANAGE,
            $userid
        );
        $unidadesautorizadas = $gerencia ? [] : docencias::unidades_em_vigor($userid);
        if (!$gerencia && !$unidadesautorizadas) {
            return [];
        }

        $curriculosporprojeto = [];
        $turmasporprojetocurriculo = [];
        $vinculos = $DB->get_recordset(
            'local_gestaoacademica_curso_vinculo',
            null,
            'id ASC',
            'id, projetoid, curriculoid, turmaids'
        );
        foreach ($vinculos as $vinculo) {
            $projetoid = (int) $vinculo->projetoid;
            $curriculoid = (int) $vinculo->curriculoid;
            if ($projetoid > 0 && $curriculoid > 0) {
                $curriculosporprojeto[$projetoid][$curriculoid] = $curriculoid;
                foreach (comum::ids_array($vinculo->turmaids) as $turmaid) {
                    $turmasporprojetocurriculo[$projetoid][$curriculoid][$turmaid] = $turmaid;
                }
            }
        }
        $vinculos->close();
        if (!$curriculosporprojeto) {
            return [];
        }

        $curriculoids = array_values(array_unique(array_merge(...array_values($curriculosporprojeto))));
        [$insql, $params] = $DB->get_in_or_equal($curriculoids, SQL_PARAMS_NAMED, 'cur');
        $unidadesporcurriculo = [];
        $cursosporcurriculo = [];
        $unidadesvinculadas = $DB->get_recordset_select(
            'local_gestaoacademica_curriculo_vinculo',
            "curriculoid $insql",
            $params,
            'id ASC',
            'id, curriculoid, unidadecurricularid, courseids'
        );
        foreach ($unidadesvinculadas as $vinculo) {
            $curriculoid = (int) $vinculo->curriculoid;
            $unidadeid = (int) $vinculo->unidadecurricularid;
            if ($unidadeid > 0) {
                $unidadesporcurriculo[$curriculoid][$unidadeid] = $unidadeid;
            }
            // Os cursos do Moodle vivem no vínculo do currículo: são eles que
            // levam ao projeto pedagógico no dropdown do evento.
            foreach (comum::ids_array($vinculo->courseids ?? '') as $courseid) {
                $cursosporcurriculo[$curriculoid][$courseid] = $courseid;
            }
        }
        $unidadesvinculadas->close();

        $unidadeids = [];
        foreach ($curriculosporprojeto as $curriculos) {
            foreach ($curriculos as $curriculoid) {
                foreach ($unidadesporcurriculo[$curriculoid] ?? [] as $unidadeid) {
                    $unidadeids[$unidadeid] = $unidadeid;
                }
            }
        }
        if (!$unidadeids) {
            return [];
        }
        $titulos = $DB->get_records_list(
            'local_gestaoacademica_unidade_curricular',
            'id',
            array_values($unidadeids),
            '',
            'id, title'
        );

        // Cursos por projeto, para o evento escolher o curso e herdar o projeto.
        $courseids = [];
        foreach ($curriculosporprojeto as $curriculos) {
            foreach ($curriculos as $curriculoid) {
                foreach ($cursosporcurriculo[$curriculoid] ?? [] as $courseid) {
                    $courseids[$courseid] = $courseid;
                }
            }
        }
        $nomescursos = $courseids
            ? $DB->get_records_list('course', 'id', array_values($courseids), '', 'id, fullname')
            : [];

        $projetos = $DB->get_records_list(
            'local_gestaoacademica_projeto_pedagogico',
            'id',
            array_keys($curriculosporprojeto),
            'title ASC',
            'id, title'
        );

        // Cursos acadêmicos do plugin por projeto: o dropdown do evento escolhe
        // o curso da Gestão e herda o projeto pelo vínculo do curso.
        $cursospluginporprojeto = [];
        $vinculosplugin = $DB->get_recordset(
            'local_gestaoacademica_curso_vinculo',
            null,
            'id ASC',
            'id, cursoid, projetoid'
        );
        foreach ($vinculosplugin as $vinculo) {
            $projetoid = (int) $vinculo->projetoid;
            $cursoid = (int) $vinculo->cursoid;
            if ($projetoid > 0 && $cursoid > 0) {
                $cursospluginporprojeto[$projetoid][$cursoid] = $cursoid;
            }
        }
        $vinculosplugin->close();

        $cursoidsplugin = [];
        foreach ($cursospluginporprojeto as $ids) {
            foreach ($ids as $cursoid) {
                $cursoidsplugin[$cursoid] = $cursoid;
            }
        }
        $cursosplugin = $cursoidsplugin
            ? $DB->get_records_list(
                cursos::TABELA_CURSO,
                'id',
                array_values($cursoidsplugin),
                'title ASC',
                'id, title, sigla'
            )
            : [];

        // Turmas e subturmas herdadas: o evento escolhe o projeto, mostra a turma
        // (que vem do vínculo do curso) e decide quais subturmas dela continuam
        // valendo naquele encontro.
        $heranca = self::heranca_por_projeto();
        $turmaids = [];
        $subturmaids = [];
        foreach (array_keys($curriculosporprojeto) as $projetoid) {
            foreach ($heranca[$projetoid]['turmaids'] ?? [] as $turmaid) {
                $turmaids[$turmaid] = $turmaid;
            }
            foreach ($heranca[$projetoid]['subturmaids'] ?? [] as $subturmaid) {
                $subturmaids[$subturmaid] = $subturmaid;
            }
        }
        $turmas = $turmaids
            ? $DB->get_records_list('local_gestaoacademica_turma', 'id', array_values($turmaids), 'title ASC', 'id, title')
            : [];
        $subturmas = $subturmaids
            ? $DB->get_records_list('local_gestaoacademica_subturma', 'id', array_values($subturmaids), 'title ASC', 'id, title, turmaids')
            : [];

        $saida = [];
        foreach ($projetos as $projeto) {
            $projetoid = (int) $projeto->id;
            $curriculosvisiveis = [];
            foreach ($curriculosporprojeto[$projetoid] ?? [] as $curriculoid) {
                if ($gerencia || array_intersect($unidadesporcurriculo[$curriculoid] ?? [], $unidadesautorizadas)) {
                    $curriculosvisiveis[] = $curriculoid;
                }
            }
            $ids = [];
            $turmasdoprojeto = [];
            $cursosdoprojeto = [];
            foreach ($curriculosvisiveis as $curriculoid) {
                foreach ($unidadesporcurriculo[$curriculoid] ?? [] as $unidadeid) {
                    if (
                        isset($titulos[$unidadeid])
                            && ($gerencia || in_array($unidadeid, $unidadesautorizadas, true))
                    ) {
                        $ids[$unidadeid] = $unidadeid;
                    }
                }
                foreach ($turmasporprojetocurriculo[$projetoid][$curriculoid] ?? [] as $turmaid) {
                    $turmasdoprojeto[$turmaid] = $turmaid;
                }
                foreach ($cursosporcurriculo[$curriculoid] ?? [] as $courseid) {
                    $cursosdoprojeto[$courseid] = $courseid;
                }
            }
            $ids = array_values($ids);
            usort($ids, static fn(int $a, int $b): int => strnatcasecmp(
                (string) $titulos[$a]->title,
                (string) $titulos[$b]->title
            ));
            $turmasdoprojeto = $gerencia
                ? ($heranca[$projetoid]['turmaids'] ?? [])
                : array_values($turmasdoprojeto);
            if (!$ids) {
                continue;
            }
            $cursosdoprojeto = array_values($cursosdoprojeto);
            usort($cursosdoprojeto, static fn(int $a, int $b): int => strnatcasecmp(
                (string) ($nomescursos[$a]->fullname ?? ''),
                (string) ($nomescursos[$b]->fullname ?? '')
            ));
            $subturmasdoprojeto = [];
            foreach ($heranca[$projetoid]['subturmaids'] ?? [] as $subturmaid) {
                $subturma = $subturmas[$subturmaid] ?? null;
                if (
                    $gerencia || ($subturma && array_intersect(
                        comum::ids_array($subturma->turmaids ?? '[]'),
                        $turmasdoprojeto
                    ))
                ) {
                    $subturmasdoprojeto[] = (int) $subturmaid;
                }
            }
            $cursosplugindoprojeto = array_values($cursospluginporprojeto[$projetoid] ?? []);
            usort($cursosplugindoprojeto, static fn(int $a, int $b): int => strnatcasecmp(
                (string) ($cursosplugin[$a]->title ?? ''),
                (string) ($cursosplugin[$b]->title ?? '')
            ));
            $saida[] = [
                'id' => $projetoid,
                'name' => (string) $projeto->title,
                'title' => (string) $projeto->title,
                'unidadeids' => $ids,
                // Cursos do Moodle do projeto: o evento escolhe o curso e herda
                // o projeto, a turma e as subturmas dele.
                'courseids' => $cursosdoprojeto,
                'cursos' => array_map(
                    static fn(int $courseid): array => [
                        'id' => $courseid,
                        'nome' => (string) ($nomescursos[$courseid]->fullname ?? ('#' . $courseid)),
                    ],
                    $cursosdoprojeto
                ),
                // Cursos acadêmicos do plugin: o evento escolhe um deles e herda
                // o projeto, a turma e as subturmas pelo vínculo do curso.
                'cursoidsplugin' => $cursosplugindoprojeto,
                'cursosplugin' => array_map(
                    fn(int $cursoid): array => [
                        'id' => $cursoid,
                        'nome' => isset($cursosplugin[$cursoid])
                            ? self::rotulo_curso($cursosplugin[$cursoid])
                            : ('#' . $cursoid),
                    ],
                    $cursosplugindoprojeto
                ),
                'turmaids' => $turmasdoprojeto,
                'turmas' => array_map(
                    static fn(int $turmaid): string => (string) ($turmas[$turmaid]->title ?? ('#' . $turmaid)),
                    $turmasdoprojeto
                ),
                'subturmaids' => $subturmasdoprojeto,
                'subturmas' => array_map(
                    static fn(int $subturmaid): array => [
                        'id' => $subturmaid,
                        'title' => (string) ($subturmas[$subturmaid]->title ?? ('#' . $subturmaid)),
                    ],
                    $subturmasdoprojeto
                ),
            ];
        }
        return $saida;
    }

    /**
     * Resolve participantes somente de subturmas pertencentes a um projeto
     * visível ao usuário. O projeto é validado no servidor; ids do cliente não
     * autorizam a leitura por si só.
     *
     * @param int $projetoid projeto pedagógico do evento
     * @param array $subturmaids subturmas pedidas pelo cliente
     * @param int $userid usuário da sessão
     * @return array lista de usuários com id e nome, sem e-mail
     */
    public static function participantes_subturmas_projeto(int $projetoid, array $subturmaids, int $userid = 0): array {
        $subturmaids = comum::ids_array($subturmaids);
        if (!$subturmaids) {
            return [];
        }
        foreach (self::projetos_unidades($userid) as $projeto) {
            if ((int) $projeto['id'] !== $projetoid) {
                continue;
            }
            $permitidas = array_map(static fn(array $subturma): int => (int) $subturma['id'], $projeto['subturmas']);
            if (array_diff($subturmaids, $permitidas)) {
                throw new \moodle_exception('erro_programacao_sem_permissao', 'local_gestaoacademica');
            }
            return usuarios::por_ids(gestor::usuarios_de_subturmas($subturmaids));
        }
        throw new \moodle_exception('erro_programacao_sem_permissao', 'local_gestaoacademica');
    }

    /**
     * Turmas e subturmas herdadas de cada projeto pedagógico.
     *
     * A cadeia é projeto → vínculo do curso (`turmaids`) → turma → subturmas que
     * citam a turma em `_subturma.turmaids`. As duas pontas são JSON em coluna de
     * texto, então a interseção é feita em PHP, como no Relatório
     * discente — não existe FK de subturma para projeto.
     *
     * @return array projetoid => ['turmaids' => int[], 'subturmaids' => int[]]
     */
    private static function heranca_por_projeto(): array {
        global $DB;

        $turmasporprojeto = [];
        $vinculos = $DB->get_recordset(
            'local_gestaoacademica_curso_vinculo',
            null,
            'id ASC',
            'id, projetoid, turmaids'
        );
        foreach ($vinculos as $vinculo) {
            $projetoid = (int) $vinculo->projetoid;
            if ($projetoid <= 0) {
                continue;
            }
            foreach (comum::ids_array($vinculo->turmaids) as $turmaid) {
                $turmasporprojeto[$projetoid][$turmaid] = $turmaid;
            }
        }
        $vinculos->close();

        if (!$turmasporprojeto) {
            return [];
        }

        $saida = [];
        foreach ($turmasporprojeto as $projetoid => $turmaids) {
            $saida[$projetoid] = ['turmaids' => array_values($turmaids), 'subturmaids' => []];
        }

        $subturmas = $DB->get_recordset('local_gestaoacademica_subturma', null, 'title ASC', 'id, title, turmaids');
        foreach ($subturmas as $subturma) {
            $turmaids = comum::ids_array($subturma->turmaids);
            foreach ($turmasporprojeto as $projetoid => $turmas) {
                foreach ($turmaids as $turmaid) {
                    if (isset($turmas[$turmaid])) {
                        $saida[$projetoid]['subturmaids'][] = (int) $subturma->id;
                        break;
                    }
                }
            }
        }
        $subturmas->close();

        return $saida;
    }

    /**
     * Projeto pedagógico herdado de um curso do Moodle.
     *
     * O curso aparece no vínculo do currículo (`_curriculo_vinculo.courseids`) e
     * o currículo no vínculo do curso acadêmico (`_curso_vinculo`), que carrega
     * o projeto. As duas listas são JSON e a comparação é feita em PHP (§16). A
     * unidade didática do evento desempata quando o curso está em mais de um
     * currículo do projeto.
     *
     * @param int $courseid curso do Moodle
     * @param int $unidadeid unidade didática do evento (0 = qualquer)
     * @return int id do projeto pedagógico; 0 quando o curso não leva a nenhum
     */
    private static function projeto_do_curso(int $courseid, int $unidadeid = 0): int {
        global $DB;

        if ($courseid <= 0) {
            return 0;
        }
        $curriculoids = [];
        $vinculoscurriculo = $DB->get_records(
            'local_gestaoacademica_curriculo_vinculo',
            null,
            'id ASC',
            'id, curriculoid, unidadecurricularid, courseids'
        );
        foreach ($vinculoscurriculo as $vinculo) {
            if (!in_array($courseid, comum::ids_array($vinculo->courseids ?? ''), true)) {
                continue;
            }
            if ($unidadeid > 0 && (int) $vinculo->unidadecurricularid !== $unidadeid) {
                continue;
            }
            $curriculoids[(int) $vinculo->curriculoid] = (int) $vinculo->curriculoid;
        }
        if (!$curriculoids) {
            return 0;
        }
        [$insql, $params] = $DB->get_in_or_equal(array_values($curriculoids), SQL_PARAMS_NAMED, 'cur');
        $vinculos = $DB->get_records_select(
            'local_gestaoacademica_curso_vinculo',
            "curriculoid $insql AND projetoid > 0",
            $params,
            'id ASC',
            'id, projetoid',
            0,
            1
        );
        $vinculo = reset($vinculos);
        return $vinculo ? (int) $vinculo->projetoid : 0;
    }

    /**
     * Projeto pedagógico herdado de um curso acadêmico do plugin.
     *
     * O vínculo do curso (`_curso_vinculo`) liga o curso ao projeto e ao
     * currículo; a unidade didática do evento desempata quando o curso está em
     * mais de um currículo do projeto.
     *
     * @param int $cursoid curso acadêmico do plugin
     * @param int $unidadeid unidade didática do evento (0 = qualquer)
     * @return int id do projeto pedagógico; 0 quando o curso não leva a nenhum
     */
    private static function projeto_do_curso_plugin(int $cursoid, int $unidadeid = 0): int {
        global $DB;
        if ($cursoid <= 0) {
            return 0;
        }
        $vinculos = $DB->get_records(
            'local_gestaoacademica_curso_vinculo',
            ['cursoid' => $cursoid],
            'id ASC',
            'id, projetoid, curriculoid'
        );
        foreach ($vinculos as $vinculo) {
            $projetoid = (int) $vinculo->projetoid;
            if ($projetoid <= 0) {
                continue;
            }
            if (
                $unidadeid > 0 && !$DB->record_exists('local_gestaoacademica_curriculo_vinculo', [
                    'curriculoid' => (int) $vinculo->curriculoid,
                    'unidadecurricularid' => $unidadeid,
                ])
            ) {
                continue;
            }
            return $projetoid;
        }
        return 0;
    }

    /**
     * Subturmas herdadas de um projeto pedagógico.
     *
     * @param int $projetoid
     * @return int[] ids das subturmas das turmas do projeto
     */
    private static function subturmas_do_projeto(int $projetoid): array {
        if ($projetoid <= 0) {
            return [];
        }
        $heranca = self::heranca_por_projeto();
        return $heranca[$projetoid]['subturmaids'] ?? [];
    }

    /**
     * Próximo código automático do cadastro da etapa.
     *
     * @param string $campo etapa (agenda ou modalidade)
     * @return string
     */
    public static function proximo_codigo(string $campo): string {
        return comum::proximo_codigo(self::tabela($campo), self::prefixo($campo));
    }

    /**
     * Carrega as três listas do fluxo.
     *
     * @return array
     */
    public static function listar(): array {
        global $DB;

        $agendas = [];
        foreach ($DB->get_records(self::TABELA_AGENDA, null, 'title ASC, id ASC') as $registro) {
            $agendas[] = self::formatar($registro, self::AGENDA);
        }

        $eventospormodalidade = self::eventos_por_modalidade();
        $modalidades = [];
        foreach ($DB->get_records(self::TABELA_MODALIDADE, null, 'title ASC, id ASC') as $registro) {
            $modalidades[] = self::formatar($registro, self::MODALIDADE, $eventospormodalidade[(int) $registro->id] ?? []);
        }

        // O curso entra na lista para a agenda ser identificada pelo curso dela,
        // como nas opções do seletor de agendas.
        $agendasporid = $DB->get_records(self::TABELA_AGENDA, null, '', 'id, title, courseid, cursoid, modalidadeid');
        $modalidadesporid = $DB->get_records(self::TABELA_MODALIDADE, null, '', 'id, title');
        $totais = self::totais_por_programacao();
        $programacoes = [];
        foreach ($DB->get_records(self::TABELA_PROGRAMACAO, null, 'id DESC') as $registro) {
            $programacoes[] = self::formatar_programacao($registro, $agendasporid, $modalidadesporid, $totais);
        }

        return [
            'agendas' => $agendas,
            'modalidades' => $modalidades,
            'programacoes' => $programacoes,
        ];
    }

    /**
     * Detalha uma etapa do fluxo.
     *
     * @param string $campo agenda, modalidade ou programacao
     * @param int $id
     * @return array
     */
    public static function detalhar(string $campo, int $id): array {
        global $DB;

        if ($id <= 0) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }

        if ($campo === self::PROGRAMACAO) {
            $registro = $DB->get_record(self::TABELA_PROGRAMACAO, ['id' => $id], '*', MUST_EXIST);
            $agendasporid = $DB->get_records(self::TABELA_AGENDA, null, '', 'id, title, courseid, cursoid, modalidadeid');
            $modalidadesporid = $DB->get_records(self::TABELA_MODALIDADE, null, '', 'id, title');
            $detalhe = self::formatar_programacao($registro, $agendasporid, $modalidadesporid, []);
            $detalhe['dias'] = self::dias_da_programacao($id);
            return $detalhe;
        }

        $tabela = self::tabela($campo);
        $registro = $DB->get_record($tabela, ['id' => $id], '*', MUST_EXIST);
        $eventos = $campo === self::MODALIDADE
            ? self::eventos_da_modalidade($id)
            : [];
        return self::formatar($registro, $campo, $eventos);
    }

    /**
     * Salva uma agenda ("Agenda" + 4 números).
     *
     * O callback `$auditar` (quando informado) roda dentro da mesma transação,
     * logo antes do commit: a agenda (e a programação que nasce com ela) e o
     * registro da trilha ficam juntos — se a auditoria falhar, nada é confirmado
     * (GA-09).
     *
     * @param array $dados
     * @param int $userid
     * @param callable|null $auditar recebe o id da agenda gravada
     * @return int
     */
    public static function salvar_agenda(array $dados, int $userid, ?callable $auditar = null): int {
        global $DB;

        // A agenda escolhe o curso acadêmico do plugin (`cursoid`). O antigo
        // `courseid` do Moodle só é validado quando vier no payload (CSV ou
        // cliente antigo); sem a chave, o gravado é preservado na edição.
        if (array_key_exists('courseid', $dados)) {
            $dados['courseid'] = self::curso_valido($dados['courseid']);
        }
        if (array_key_exists('cursoid', $dados)) {
            $dados['cursoid'] = self::curso_plugin_valido($dados['cursoid']);
        }
        // Subturmas da agenda: só entram as herdadas do curso escolhido (as
        // subturmas das turmas do vínculo dele). Id de outra turma é recusado em
        // vez de virar uma relação que a tela não mostra.
        if (array_key_exists('subturmaids', $dados)) {
            $subturmaids = comum::ids_array($dados['subturmaids']);
            if ($subturmaids) {
                $cursoid = (int) ($dados['cursoid'] ?? 0);
                if ($cursoid <= 0) {
                    throw new \moodle_exception('erro_agenda_subturma_curso', 'local_gestaoacademica');
                }
                $permitidas = array_column(self::subturmas_do_curso($cursoid)['subturmas'], 'id');
                if (array_diff($subturmaids, $permitidas)) {
                    throw new \moodle_exception('erro_agenda_subturma_invalida', 'local_gestaoacademica');
                }
            }
            $dados['subturmaids'] = comum::ids_json($subturmaids);
        }
        // Tempo limite da lista de presença (minutos a partir do início do
        // evento): obrigatório e inteiro de 1 a 1440 (um dia). Sem a chave — CSV
        // ou cliente antigo — o gravado é preservado e a agenda nova recebe o
        // padrão de 20 minutos do schema.
        if (array_key_exists('tempolimite', $dados)) {
            $tempo = $dados['tempolimite'];
            if (!is_numeric($tempo) || (int) $tempo != $tempo || (int) $tempo < 1 || (int) $tempo > self::TEMPO_LIMITE_MAXIMO) {
                throw new \moodle_exception('erro_agenda_tempo_limite', 'local_gestaoacademica');
            }
            $dados['tempolimite'] = (int) $tempo;
        }
        // A modalidade de horário é escolhida na agenda: é dela que a edição da
        // programação herda os tempos usados para criar os eventos do dia
        // (AGENTS.md §16). Sem modalidade a agenda não monta a programação.
        $modalidadeid = (int) ($dados['modalidadeid'] ?? 0);
        if ($modalidadeid <= 0) {
            throw new \moodle_exception('erro_agenda_modalidade_obrigatoria', 'local_gestaoacademica');
        }
        if (!$DB->record_exists(self::TABELA_MODALIDADE, ['id' => $modalidadeid])) {
            throw new \moodle_exception('erro_agenda_modalidade_invalida', 'local_gestaoacademica');
        }

        $transacao = $DB->start_delegated_transaction();
        try {
            $id = self::salvar_registro(self::AGENDA, $dados, $userid);
            // Toda agenda nasce com a sua única programação; a etapa 4 apenas
            // edita essa linha. A agenda antiga também é completada aqui.
            self::garantir_programacao($id, $userid);
            // A trilha entra na mesma transação da gravação (AGENTS.md §10, GA-09).
            if ($auditar !== null) {
                $auditar($id);
            }
            $transacao->allow_commit();
        } catch (\Throwable $e) {
            $transacao->rollback($e);
            throw $e;
        }
        return $id;
    }

    /**
     * Salva uma modalidade de horário ("Modalidade de horário" + 4 números) com os eventos escolhidos.
     *
     * A modalidade e os eventos entram na mesma transação, e o callback
     * `$auditar` (quando informado) roda nela antes do commit: sem o registro na
     * trilha a alteração não é confirmada (GA-09).
     *
     * @param array $dados
     * @param int $userid
     * @param callable|null $auditar recebe o id da modalidade gravada
     * @return int
     */
    public static function salvar_modalidade(array $dados, int $userid, ?callable $auditar = null): int {
        global $DB;

        $eventos = self::normalizar_eventos($dados['eventos'] ?? []);
        $transacao = $DB->start_delegated_transaction();
        try {
            $id = self::salvar_registro(self::MODALIDADE, $dados, $userid);
            self::substituir_eventos_modalidade($id, $eventos);
            if ($auditar !== null) {
                $auditar($id);
            }
            $transacao->allow_commit();
        } catch (\Throwable $e) {
            $transacao->rollback($e);
            throw $e;
        }
        return $id;
    }

    /**
     * Salva a programação com os dias e eventos escolhidos.
     *
     * O callback `$auditar` (quando informado) roda dentro da mesma transação, logo
     * antes do commit: a alteração e o registro da trilha ficam juntos — se a
     * auditoria falhar, nada é confirmado (GA-09).
     *
     * @param array $dados
     * @param int $userid
     * @param callable|null $auditar recebe o id da programação gravada
     * @return int
     */
    public static function salvar_programacao(array $dados, int $userid, ?callable $auditar = null): int {
        global $DB;

        $agendaid = (int) ($dados['agendaid'] ?? 0);

        if ($agendaid <= 0) {
            throw new \moodle_exception('erro_programacao_agenda_obrigatoria', 'local_gestaoacademica');
        }
        $agenda = $DB->get_record(self::TABELA_AGENDA, ['id' => $agendaid], 'id, modalidadeid');
        if (!$agenda) {
            throw new \moodle_exception('erro_programacao_agenda_invalida', 'local_gestaoacademica');
        }
        // A modalidade de horário é herdada da agenda: a programação não escolhe
        // a sua e o valor que vier no payload é ignorado (AGENTS.md §16).
        $modalidadeid = (int) $agenda->modalidadeid;
        if ($modalidadeid <= 0) {
            throw new \moodle_exception('erro_agenda_sem_modalidade', 'local_gestaoacademica');
        }
        if (!$DB->record_exists(self::TABELA_MODALIDADE, ['id' => $modalidadeid])) {
            throw new \moodle_exception('erro_agenda_modalidade_invalida', 'local_gestaoacademica');
        }

        $dias = self::normalizar_dias($dados['dias'] ?? []);
        if (count($dias) === 0) {
            throw new \moodle_exception('erro_programacao_dias_obrigatorios', 'local_gestaoacademica');
        }

        // O direito sobre a agenda é conferido antes de qualquer gravação: o id
        // do cliente não autoriza nada (§14).
        if (!self::pode_editar($agendaid, $dias, $userid)) {
            throw new \moodle_exception('erro_programacao_sem_permissao', 'local_gestaoacademica');
        }

        $versao = (int) ($dados['versao'] ?? 0);
        $agora = time();
        // Duas edições da mesma agenda não podem se sobrescrever: a leitura da
        // versão e a substituição dos dias ficam no mesmo lock.
        $fabrica = \core\lock\lock_config::get_lock_factory('local_gestaoacademica');
        $lock = $fabrica->get_lock(self::LOCK_PREFIXO . $agendaid, self::LOCK_ESPERA);
        if (!$lock) {
            throw new \moodle_exception('erro_programacao_ocupada', 'local_gestaoacademica');
        }

        // Moodle não tem $DB->transaction(): abre a transação delegada e fecha no fim.
        $transacao = $DB->start_delegated_transaction();
        try {
            // A gravação é sempre na programação da agenda: o cliente não
            // escolhe nem cria uma segunda linha.
            $id = self::garantir_programacao($agendaid, $userid);
            // Reconfere dentro do lock: outra pessoa pode ter preenchido a
            // programação entre a primeira checagem e a espera pelo lock.
            if (!self::pode_editar($agendaid, $dias, $userid)) {
                throw new \moodle_exception('erro_programacao_sem_permissao', 'local_gestaoacademica');
            }
            $atual = (int) $DB->get_field(self::TABELA_PROGRAMACAO, 'timemodified', ['id' => $id]);
            // A tela envia a versão que carregou; versão diferente significa que
            // outra pessoa gravou no meio do caminho.
            if ($versao > 0 && $versao !== $atual) {
                throw new \moodle_exception('erro_programacao_desatualizada', 'local_gestaoacademica');
            }
            $registro = (object) [
                'id' => $id,
                'agendaid' => $agendaid,
                'timemodified' => $agora,
                'usermodified' => $userid,
            ];
            $DB->update_record(self::TABELA_PROGRAMACAO, $registro);
            // Os eventos são reconciliados, nunca recriados: o evento que continua
            // mantém o id, e com ele as listas de presença e os diários ligados.
            // Upload em massa (`somenteinformados`): só os eventos do arquivo mudam
            // e nada sai. Tela: sai só o que o usuário tirou do rascunho.
            self::reconciliar_dias($id, $dias, $agora, empty($dados['somenteinformados']));

            // A trilha entra na mesma transação da gravação: erro na auditoria
            // desfaz a programação em vez de deixar a alteração sem registro
            // (AGENTS.md §10).
            if ($auditar !== null) {
                $auditar($id);
            }

            $transacao->allow_commit();
        } catch (\Throwable $e) {
            $transacao->rollback($e);
            throw $e;
        } finally {
            $lock->release();
        }

        return $id;
    }

    /**
     * Salva **um** evento da programação, sem substituir os dias da agenda.
     *
     * É o caminho do card da matriz: o modal edita o evento que foi clicado e a
     * gravação toca só nele — e só na agenda dele (`agendaid` da linha), em vez
     * de regravar o rascunho inteiro nas agendas selecionadas, o que levaria
     * junto o que outra agenda tem no rascunho.
     *
     * @param array $dados `agendaid`, `data`, `versao` e `evento` (com `id` na edição)
     * @param int $userid
     * @param callable|null $auditar recebe o id da programação gravada
     * @return array{id: int, diaid: int, evento: array}
     */
    public static function salvar_evento(array $dados, int $userid, ?callable $auditar = null): array {
        global $DB;

        $agendaid = (int) ($dados['agendaid'] ?? 0);
        if ($agendaid <= 0) {
            throw new \moodle_exception('erro_programacao_agenda_obrigatoria', 'local_gestaoacademica');
        }
        $agenda = $DB->get_record(self::TABELA_AGENDA, ['id' => $agendaid], 'id, modalidadeid');
        if (!$agenda) {
            throw new \moodle_exception('erro_programacao_agenda_invalida', 'local_gestaoacademica');
        }
        if ((int) $agenda->modalidadeid <= 0) {
            throw new \moodle_exception('erro_agenda_sem_modalidade', 'local_gestaoacademica');
        }

        $valor = $dados['data'] ?? '';
        $data = is_numeric($valor) ? (int) $valor : self::data_para_timestamp((string) $valor);
        if ($data <= 0) {
            throw new \moodle_exception('erro_programacao_data_invalida', 'local_gestaoacademica');
        }

        $informado = is_array($dados['evento'] ?? null) ? $dados['evento'] : [];
        // As validaaões do evento são as mesmas do Salvar da programação: nome,
        // horário, unidades, curso/projeto herdado, subturmas e docentes.
        $eventos = self::normalizar_eventos_programacao([$informado]);
        if (!$eventos) {
            throw new \moodle_exception('erro_evento_nome_obrigatorio', 'local_gestaoacademica');
        }
        $evento = reset($eventos);

        // O direito sobre a agenda é conferido antes de qualquer gravação: o id
        // do cliente não autoriza nada (§14).
        $dias = [$data => [$evento]];
        if (!self::pode_editar($agendaid, $dias, $userid)) {
            throw new \moodle_exception('erro_programacao_sem_permissao', 'local_gestaoacademica');
        }

        $versao = (int) ($dados['versao'] ?? 0);
        $fabrica = \core\lock\lock_config::get_lock_factory('local_gestaoacademica');
        $lock = $fabrica->get_lock(self::LOCK_PREFIXO . $agendaid, self::LOCK_ESPERA);
        if (!$lock) {
            throw new \moodle_exception('erro_programacao_ocupada', 'local_gestaoacademica');
        }

        $transacao = $DB->start_delegated_transaction();
        try {
            $programacaoid = self::garantir_programacao($agendaid, $userid);
            // Reconfere dentro do lock: outra pessoa pode ter preenchido a
            // programação entre a primeira checagem e a espera pelo lock.
            if (!self::pode_editar($agendaid, $dias, $userid)) {
                throw new \moodle_exception('erro_programacao_sem_permissao', 'local_gestaoacademica');
            }
            $atual = (int) $DB->get_field(self::TABELA_PROGRAMACAO, 'timemodified', ['id' => $programacaoid]);
            if ($versao > 0 && $versao !== $atual) {
                throw new \moodle_exception('erro_programacao_desatualizada', 'local_gestaoacademica');
            }
            $agora = time();
            // A versão da agenda avança: a próxima leitura da matriz/tela vê a
            // alteração e o Salvar completo continua recusando edição alheia.
            $DB->update_record(self::TABELA_PROGRAMACAO, (object) [
                'id' => $programacaoid,
                'timemodified' => $agora,
                'usermodified' => $userid,
            ]);

            // O dia é uma data do calendário: os registros antigos podem ter o
            // timestamp da meia-noite do navegador, que cai em outro instante
            // quando o fuso difere do site. Casa pela data civil, não pelo
            // timestamp bruto, para o evento não criar um dia duplicado.
            $chave = date('Y-m-d', $data);
            $diaid = 0;
            $diasgravados = $DB->get_records(
                self::TABELA_DIA,
                ['programacaoid' => $programacaoid],
                'id ASC',
                'id, data'
            );
            foreach ($diasgravados as $registrodia) {
                if (date('Y-m-d', (int) $registrodia->data) === $chave) {
                    $diaid = (int) $registrodia->id;
                    break;
                }
            }
            if ($diaid <= 0) {
                // Dia novo: grava a data civil no fuso do site.
                $diaid = (int) $DB->insert_record(self::TABELA_DIA, (object) [
                    'programacaoid' => $programacaoid,
                    'data' => $data,
                    'timecreated' => $agora,
                    'timemodified' => $agora,
                ]);
            }

            $campos = (object) [
                'diaid' => $diaid,
                'name' => $evento->name,
                'starttime' => $evento->starttime,
                'endtime' => $evento->endtime,
                'unidadeids' => $evento->unidadeids,
                'courseid' => $evento->courseid,
                'cursoid' => $evento->cursoid,
                'projetoid' => $evento->projetoid,
                'subturmaids' => $evento->subturmaids,
                'docenteids' => $evento->docenteids,
                'timemodified' => $agora,
            ];
            $eventoid = (int) ($informado['id'] ?? 0);
            if ($eventoid > 0) {
                // O evento tem de ser desta agenda: o id do cliente não autoriza
                // editar (nem apagar) a programação de outra agenda.
                $existente = $DB->get_record(self::TABELA_EVENTO, ['id' => $eventoid], 'id, diaid');
                $doprogramacao = $existente
                    ? (int) $DB->get_field(self::TABELA_DIA, 'programacaoid', ['id' => (int) $existente->diaid])
                    : 0;
                if (!$existente || $doprogramacao !== $programacaoid) {
                    throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
                }
                $campos->id = $eventoid;
                $DB->update_record(self::TABELA_EVENTO, $campos);
            } else {
                // Evento novo entra no fim da lista do dia.
                $proxima = (int) $DB->get_field_sql(
                    'SELECT COALESCE(MAX(sortorder), -1) + 1 FROM {' . self::TABELA_EVENTO . '} WHERE diaid = :diaid',
                    ['diaid' => $diaid]
                );
                $campos->sortorder = $proxima;
                $campos->timecreated = $agora;
                $eventoid = (int) $DB->insert_record(self::TABELA_EVENTO, $campos);
            }

            // A trilha entra na mesma transação da gravação (GA-09).
            if ($auditar !== null) {
                $auditar($programacaoid);
            }

            $transacao->allow_commit();
        } catch (\Throwable $e) {
            $transacao->rollback($e);
            throw $e;
        } finally {
            $lock->release();
        }

        return [
            'id' => $eventoid,
            'diaid' => $diaid,
            'evento' => [
                'id' => $eventoid,
                'name' => $evento->name,
                'starttime' => $evento->starttime,
                'endtime' => $evento->endtime,
                'unidadeids' => comum::ids_array($evento->unidadeids),
                'cursoid' => (int) $evento->cursoid,
                'projetoid' => (int) $evento->projetoid,
                'subturmaids' => comum::ids_array($evento->subturmaids),
                'docenteids' => comum::ids_array($evento->docenteids),
            ],
        ];
    }

    /**
     * Exclui um evento da programação sem regravar os dias da agenda.
     *
     * A exclusão é pontual: o evento e a trilha de auditoria entram na mesma
     * transação, e o restante do rascunho da tela (outras edições ainda não
     * salvas) não é tocado. A guarda é a mesma do Salvar — a agenda precisa ser
     * editável pelo usuário e o evento tem de pertencer a ela.
     *
     * @param int $eventoid evento da programação
     * @param int $userid usuário da sessão
     * @param callable|null $auditar callback da trilha (id da programação, dados do evento)
     * @return array{id:int,agendaid:int,diaid:int,versao:int}
     */
    public static function excluir_evento(int $eventoid, int $userid, ?callable $auditar = null): array {
        global $DB;

        if ($eventoid <= 0) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $evento = $DB->get_record(self::TABELA_EVENTO, ['id' => $eventoid]);
        if (!$evento) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $dia = $DB->get_record(self::TABELA_DIA, ['id' => (int) $evento->diaid], 'id, programacaoid, data');
        if (!$dia) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $programacaoid = (int) $dia->programacaoid;
        $agendaid = (int) $DB->get_field(self::TABELA_PROGRAMACAO, 'agendaid', ['id' => $programacaoid]);
        if ($agendaid <= 0) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }

        // A unidade do evento é o escopo da designação: a exclusão usa a mesma
        // regra do Salvar, sem aceitar o id do cliente como autorização.
        $dias = [(int) $dia->data => [[
            'unidadeids' => comum::ids_array($evento->unidadeids),
        ]]];
        if (!self::pode_editar($agendaid, $dias, $userid)) {
            throw new \moodle_exception('erro_programacao_sem_permissao', 'local_gestaoacademica');
        }

        $fabrica = \core\lock\lock_config::get_lock_factory('local_gestaoacademica');
        $lock = $fabrica->get_lock(self::LOCK_PREFIXO . $agendaid, self::LOCK_ESPERA);
        if (!$lock) {
            throw new \moodle_exception('erro_programacao_ocupada', 'local_gestaoacademica');
        }

        $agora = time();
        $transacao = $DB->start_delegated_transaction();
        try {
            // Reconfere dentro do lock: o evento pode ter mudado de dia/agenda
            // entre a leitura inicial e a espera.
            $atual = $DB->get_record(self::TABELA_EVENTO, ['id' => $eventoid], 'id, diaid');
            $diaatual = $atual
                ? $DB->get_record(self::TABELA_DIA, ['id' => (int) $atual->diaid], 'id, programacaoid')
                : false;
            if (!$atual || !$diaatual || (int) $diaatual->programacaoid !== $programacaoid) {
                throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
            }
            // A versão avança: o Salvar completo seguinte não é recusado como
            // desatualizado e a matriz relê a alteração.
            $DB->update_record(self::TABELA_PROGRAMACAO, (object) [
                'id' => $programacaoid,
                'timemodified' => $agora,
                'usermodified' => $userid,
            ]);
            // O plano dos discentes no evento (Diário de plano de aprendizagem) sai junto.
            diarios::remover_eventos([(int) $eventoid]);
            $DB->delete_records(self::TABELA_EVENTO, ['id' => $eventoid]);
            if ($auditar !== null) {
                $auditar($programacaoid, [
                    'id' => $eventoid,
                    'name' => (string) $evento->name,
                    'starttime' => (string) $evento->starttime,
                    'endtime' => (string) $evento->endtime,
                    'agendaid' => $agendaid,
                    'data' => date('Y-m-d', (int) $dia->data),
                ]);
            }
            $transacao->allow_commit();
        } catch (\Throwable $e) {
            $transacao->rollback($e);
            throw $e;
        } finally {
            $lock->release();
        }

        return [
            'id' => $eventoid,
            'agendaid' => $agendaid,
            'diaid' => (int) $dia->id,
            'versao' => $agora,
        ];
    }

    /** Recurso do lock por agenda na edição da programação. */
    private const LOCK_PREFIXO = 'programacao_';

    /** Espera (em segundos) pelo lock da agenda. */
    private const LOCK_ESPERA = 10;

    /**
     * Gestão da programação: gestor (`manage`) ou técnico acadêmico com
     * designação em vigor. Edita qualquer agenda, vê as programações cadastradas
     * e usa o CSV (exportação e upload em massa) da programação (§15).
     *
     * @param int $userid 0 usa o usuário da sessão
     * @return bool
     */
    public static function pode_gerir(int $userid = 0): bool {
        global $USER;

        $userid = $userid ?: (int) $USER->id;
        if ($userid <= 0) {
            return false;
        }
        return \local_gestaoacademica\local\capabilities::can_for(
            \local_gestaoacademica\local\capabilities::MANAGE,
            $userid
        ) || docencias::tem_ocupacao($userid, docencias::OCUPACAO_TECNICO);
    }

    /**
     * Indica se o usuário pode gravar a programação da agenda.
     *
     * A escrita não pode depender de um `agendaid` do cliente (§14): a gestão
     * (`manage`) e o técnico acadêmico (`pode_gerir()`) editam qualquer agenda; quem não é gestão só preenche a
     * programação **ainda vazia** de uma agenda que criou, ou cujos eventos
     * caem todos em unidades didáticas da sua designação em vigor. Sobrescrever
     * uma programação existente é ato de gestão.
     *
     * @param int $agendaid agenda alvo
     * @param array $dias dias normalizados que serão gravados
     * @param int $userid usuário da sessão
     * @return bool
     */
    public static function pode_editar(int $agendaid, array $dias = [], int $userid = 0): bool {
        global $DB, $USER;

        $userid = $userid ?: (int) $USER->id;
        if ($agendaid <= 0 || $userid <= 0) {
            return false;
        }
        // A permissão é conferida para o usuário da gravação, não para a sessão:
        // o helper é usado também com outro usuário (matriz de autorizações) e
        // não pode responder pela capability de quem chamou. Gestor e técnico
        // acadêmico editam qualquer agenda.
        if (self::pode_gerir($userid)) {
            return true;
        }
        // Programação já preenchida só a gestão substitui: o Acesso cria, a
        // Gestão edita.
        if (self::tem_dias($agendaid)) {
            return false;
        }
        if ((int) $DB->get_field(self::TABELA_AGENDA, 'usermodified', ['id' => $agendaid]) === $userid) {
            return true;
        }
        $unidades = self::unidades_dos_dias($dias);
        if (!$unidades) {
            return false;
        }
        return !array_diff($unidades, docencias::unidades_em_vigor($userid));
    }

    /**
     * Agendas que o usuário pode preencher pela seção Acesso.
     *
     * Só as que ainda não têm dias: a lista do Acesso não oferece agenda que a
     * gravação recusaria depois.
     *
     * @param int $userid 0 usa o usuário da sessão
     * @return int[]
     */
    public static function agendas_editaveis(int $userid = 0): array {
        global $DB, $USER;

        $userid = $userid ?: (int) $USER->id;
        if ($userid <= 0) {
            return [];
        }
        $todas = $DB->get_records(self::TABELA_AGENDA, null, 'id ASC', 'id, usermodified');
        if (self::pode_gerir($userid)) {
            return array_map('intval', array_keys($todas));
        }
        $temdocencia = (bool) docencias::unidades_em_vigor($userid);
        $ids = [];
        foreach ($todas as $agenda) {
            if (self::tem_dias((int) $agenda->id)) {
                continue;
            }
            if ((int) $agenda->usermodified === $userid || $temdocencia) {
                $ids[] = (int) $agenda->id;
            }
        }
        return $ids;
    }

    /**
     * Agendas cuja programação o usuário pode ler na matriz agenda × evento.
     *
     * A matriz é leitura: `agendas_editaveis()` é a regra da escrita do Acesso
     * (só agendas ainda sem dias) e, usada aqui, escondia justamente a
     * programação já gravada — quem não tem `manage` via a matriz sempre vazia.
     * A gestão (`view`) lê todas; os demais leem a agenda que criaram e as cuja
     * programação está toda nas unidades didáticas da sua designação em vigor.
     * Agenda sem dias entra como no Acesso (sem unidade, não há o que restringir).
     *
     * @param int $userid 0 usa o usuário da sessão
     * @return int[]
     */
    public static function agendas_visiveis(int $userid = 0): array {
        global $DB, $USER;

        $userid = $userid ?: (int) $USER->id;
        if ($userid <= 0) {
            return [];
        }
        $agendas = $DB->get_records(self::TABELA_AGENDA, null, 'id ASC', 'id, usermodified');
        if (
            \local_gestaoacademica\local\capabilities::can_for(
                \local_gestaoacademica\local\capabilities::VIEW,
                $userid
            )
        ) {
            return array_map('intval', array_keys($agendas));
        }
        $unidades = docencias::unidades_em_vigor($userid);
        $ids = [];
        foreach ($agendas as $agenda) {
            $agendaid = (int) $agenda->id;
            if ((int) $agenda->usermodified === $userid) {
                $ids[] = $agendaid;
                continue;
            }
            // Agenda sem dias ou com a programação toda nas unidades da
            // designação em vigor: dá para ler o dia, como no Acesso.
            if (!array_diff(self::unidades_da_agenda($agendaid), $unidades)) {
                $ids[] = $agendaid;
            }
        }
        return $ids;
    }

    /**
     * Unidades didáticas dos eventos gravados na programação de uma agenda.
     *
     * @param int $agendaid
     * @return int[]
     */
    private static function unidades_da_agenda(int $agendaid): array {
        global $DB;

        $programacaoid = (int) $DB->get_field(self::TABELA_PROGRAMACAO, 'id', ['agendaid' => $agendaid]);
        if ($programacaoid <= 0) {
            return [];
        }
        $sql = "SELECT e.unidadeids
                  FROM {" . self::TABELA_EVENTO . "} e
                  JOIN {" . self::TABELA_DIA . "} d ON d.id = e.diaid
                 WHERE d.programacaoid = :programacaoid";
        $unidades = [];
        foreach ($DB->get_records_sql($sql, ['programacaoid' => $programacaoid]) as $registro) {
            foreach (comum::ids_array($registro->unidadeids) as $unidadeid) {
                $unidades[$unidadeid] = $unidadeid;
            }
        }
        return array_values($unidades);
    }

    /**
     * Indica se a programação da agenda já tem dias gravados.
     *
     * @param int $agendaid
     * @return bool
     */
    private static function tem_dias(int $agendaid): bool {
        global $DB;

        $id = (int) $DB->get_field(self::TABELA_PROGRAMACAO, 'id', ['agendaid' => $agendaid]);
        if ($id <= 0) {
            return false;
        }
        return $DB->record_exists(self::TABELA_DIA, ['programacaoid' => $id]);
    }

    /**
     * Unidades didáticas citadas pelos eventos que serão gravados.
     *
     * @param array $dias dias normalizados (data => eventos)
     * @return int[]
     */
    private static function unidades_dos_dias(array $dias): array {
        $ids = [];
        foreach ($dias as $eventos) {
            foreach ($eventos as $evento) {
                $ids = array_merge($ids, comum::ids_array(
                    json_decode((string) ($evento->unidadeids ?? '[]'), true)
                ));
            }
        }
        return array_values(array_unique($ids));
    }

    /**
     * Garante a linha única da programação da agenda, criando-a vazia se preciso.
     *
     * @param int $agendaid
     * @param int $userid
     * @return int
     */
    private static function garantir_programacao(int $agendaid, int $userid = 0): int {
        global $DB;

        $existente = $DB->get_record(self::TABELA_PROGRAMACAO, ['agendaid' => $agendaid], 'id', IGNORE_MISSING);
        if ($existente) {
            return (int) $existente->id;
        }

        $agora = time();
        try {
            return (int) $DB->insert_record(self::TABELA_PROGRAMACAO, (object) [
                'agendaid' => $agendaid,
                'timecreated' => $agora,
                'timemodified' => $agora,
                'usermodified' => $userid,
            ]);
        } catch (\dml_write_exception $e) {
            // Duas requisições podem criar a programação ao mesmo tempo; o
            // índice único por agenda deixa uma delas vencer.
            return (int) $DB->get_field(self::TABELA_PROGRAMACAO, 'id', ['agendaid' => $agendaid], MUST_EXIST);
        }
    }

    /**
     * Devolve a programação da agenda, se ela já existir.
     *
     * A agenda criada pelo fluxo já nasce com a programação, mas uma agenda
     * antiga (ou uma linha removida) pode não ter. Nesse caso a etapa mostra
     * o calendário vazio e a gravação cria a linha.
     *
     * @param int $agendaid
     * @return array|null
     */
    public static function por_agenda(int $agendaid): ?array {
        global $DB;

        if ($agendaid <= 0) {
            return null;
        }
        $id = (int) $DB->get_field(self::TABELA_PROGRAMACAO, 'id', ['agendaid' => $agendaid]);
        if ($id <= 0) {
            return null;
        }
        return self::detalhar(self::PROGRAMACAO, $id);
    }

    /**
     * Agenda e dia de calendário de um evento da programação.
     *
     * Usado pelo link direto da Gestão (`gestao.php?abrir=diario|listapresenca&eventoid=N`),
     * que abre um novo diário de instrução ou uma nova lista de presença com o evento já
     * escolhido na matriz: a tela precisa da agenda (linha da matriz) e do dia para ler o
     * evento com as regras de seleção do usuário (`lista_presenca_eventos`). Só leitura;
     * a permissão de usar o evento continua sendo validada pela leitura e pela gravação
     * (`diarios::salvar()` / `listas_presenca::salvar()`).
     *
     * @param int $eventoid
     * @return array|null eventoid, agendaid e data (`aaaa-mm-dd`); null se o evento não existe
     */
    public static function evento_da_programacao(int $eventoid): ?array {
        global $DB;

        if ($eventoid <= 0) {
            return null;
        }
        $registro = $DB->get_record_sql(
            'SELECT e.id, d.data, p.agendaid
               FROM {' . self::TABELA_EVENTO . '} e
               JOIN {' . self::TABELA_DIA . '} d ON d.id = e.diaid
               JOIN {' . self::TABELA_PROGRAMACAO . '} p ON p.id = d.programacaoid
              WHERE e.id = :id',
            ['id' => $eventoid]
        );
        if (!$registro) {
            return null;
        }
        return [
            'eventoid' => (int) $registro->id,
            'agendaid' => (int) $registro->agendaid,
            // A mesma chave de calendário de dias_da_programacao().
            'data' => date('Y-m-d', (int) $registro->data),
        ];
    }

    /**
     * Matriz agenda × evento de uma modalidade de horário.
     *
     * As colunas são os tempos cadastrados na modalidade (`_horario_modalidade_evento`)
     * e as linhas, as agendas que a escolheram (`_agenda.modalidadeid`), cuja
     * programação herda os tempos. A célula recebe os eventos daquele dia cujo horário coincide
     * com o tempo da coluna: o evento não guarda o id do tempo da modalidade, então o
     * casamento é por `starttime`/`endtime`. O evento avulso — horário digitado fora
     * dos tempos da modalidade — não tem coluna e vai na lista `avulsos` da linha,
     * que a tela desenha na coluna **Fora da modalidade**: nada fica só contado.
     *
     * Cada evento leva as **cores das unidades didáticas** do cadastro (uma por
     * unidade) e a **numeração do encontro** na agenda (`ordem`/`total` da
     * primeira unidade do evento), e a linha leva o `cursoid` da agenda: o card
     * abre a edição do evento no modal.
     *
     * Sem `view`, o usuário vê as agendas que pode ler (`agendas_visiveis()`): as
     * que criou e aquelas cuja programação está toda nas unidades da sua designação
     * em vigor — inclusive as já preenchidas, que `agendas_editaveis()` esconde por
     * ser a regra de escrita do Acesso. Só leitura: nada é gravado.
     *
     * @param int $modalidadeid modalidade de horário das colunas
     * @param string $data dia do calendário em `aaaa-mm-dd` (vazio ou inválido = hoje)
     * @param int $userid usuário da sessão
     * @param int[] $agendaids recorte opcional das linhas (vazio = todas as agendas
     *     da modalidade); a lista de presença lê só as agendas escolhidas e evita
     *     montar a programação inteira das demais
     * @return array
     */
    public static function matriz(
        int $modalidadeid,
        string $data = '',
        int $userid = 0,
        array $agendaids = []
    ): array {
        global $DB, $USER;

        $userid = $userid ?: (int) $USER->id;
        if (
            $modalidadeid <= 0
                || !$DB->record_exists(self::TABELA_MODALIDADE, ['id' => $modalidadeid])
        ) {
            throw new \moodle_exception('erro_programacao_modalidade_invalido', 'local_gestaoacademica');
        }

        // O dia é uma data do calendário, não um instante: a mesma conversão da
        // gravação é usada aqui para casar com o `datacalendario` dos dias.
        $chave = preg_match('/^\d{4}-\d{2}-\d{2}$/', $data) === 1 ? $data : date('Y-m-d');
        $timestamp = self::data_para_timestamp($chave);
        $slots = self::eventos_da_modalidade($modalidadeid);
        $modalidade = $DB->get_record(self::TABELA_MODALIDADE, ['id' => $modalidadeid], 'id, title');
        $visiveis = \local_gestaoacademica\local\capabilities::can_view()
            ? null
            : self::agendas_visiveis($userid);

        // Cor das unidades: uma consulta para a paleta inteira, usada pelos cards
        // da matriz (§16 — nada de uma consulta por evento).
        $cores = $DB->get_records_menu(unidades::TABELA_UNIDADE, null, '', 'id, cor');

        $linhas = [];
        // A modalidade é da agenda: as linhas são as agendas que a escolheram.
        $agendasmodalidade = $DB->get_records(
            self::TABELA_AGENDA,
            ['modalidadeid' => $modalidadeid],
            'id ASC',
            'id, title, cursoid'
        );
        $recorte = comum::ids_array($agendaids);
        $agendasmodalidade = array_filter($agendasmodalidade, static function ($agenda) use ($visiveis, $recorte): bool {
            $agendaid = (int) $agenda->id;
            return ($visiveis === null || in_array($agendaid, $visiveis, true))
                && ($recorte === [] || in_array($agendaid, $recorte, true));
        });
        // Cursos das agendas numa consulta só (antes, uma por linha da matriz).
        $cursoids = array_values(array_unique(array_filter(array_map(
            static fn($agenda): int => (int) ($agenda->cursoid ?? 0),
            $agendasmodalidade
        ))));
        $cursosporid = $cursoids
            ? $DB->get_records_list(cursos::TABELA_CURSO, 'id', $cursoids, '', 'id, title, sigla')
            : [];
        // Coluna de cada tempo pelo horário: o evento acha a célula numa consulta,
        // sem percorrer todos os tempos da modalidade.
        $colunadohorario = [];
        foreach ($slots as $indice => $slot) {
            $colunadohorario[$slot['starttime'] . '-' . $slot['endtime']] ??= $indice;
        }
        foreach ($agendasmodalidade as $agenda) {
            $agendaid = (int) $agenda->id;
            $curso = $cursosporid[(int) ($agenda->cursoid ?? 0)] ?? false;

            $celulas = [];
            foreach (array_keys($slots) as $indice) {
                $celulas[$indice] = ['slot' => (int) $slots[$indice]['id'], 'eventos' => []];
            }

            // A agenda nasce com a programação, mas uma linha removida não pode
            // esconder a agenda da matriz: sem programação o dia aparece vazio.
            $programacaoid = (int) $DB->get_field(self::TABELA_PROGRAMACAO, 'id', ['agendaid' => $agendaid]);
            $diasdaagenda = $programacaoid > 0 ? self::dias_da_programacao($programacaoid) : [];
            // Numeração do encontro por unidade didática **na agenda**: a ordem é a
            // data e o horário, e o total é o de eventos daquela unidade na agenda
            // inteira. O card mostra a posição do primeiro encontro da unidade.
            $sequencia = [];
            $numeracao = [];
            foreach ($diasdaagenda as $diasequencia) {
                foreach ($diasequencia['eventos'] as $eventosequencia) {
                    foreach (array_unique($eventosequencia['unidadeids']) as $unidadesequencia) {
                        $unidadesequencia = (int) $unidadesequencia;
                        $sequencia[$unidadesequencia] = ($sequencia[$unidadesequencia] ?? 0) + 1;
                        $numeracao[(int) $eventosequencia['id']][$unidadesequencia]
                            = $sequencia[$unidadesequencia];
                    }
                }
            }

            // Evento fora dos tempos da modalidade não tem coluna pela qual se
            // casar: ele vai na lista própria da linha, que a tela desenha na
            // coluna "Fora da modalidade", em vez de só ser contado.
            $avulsos = [];
            foreach ($diasdaagenda as $dia) {
                if ((string) $dia['datacalendario'] !== $chave) {
                    continue;
                }
                // Plano de aprendizagem: quais eventos do dia algum tópico do plano
                // cita e quais unidades têm alguma linha no plano (uma consulta por
                // dia, não uma por evento). O card da matriz avisa e oferece o atalho
                // quando a unidade do evento não tem plano nenhum.
                $eventosdodia = [];
                $unidadesdodia = [];
                foreach ($dia['eventos'] as $eventododia) {
                    $eventosdodia[(int) $eventododia['id']] = (int) $eventododia['id'];
                    foreach ($eventododia['unidadeids'] as $unidadedodia) {
                        $unidadesdodia[(int) $unidadedodia] = (int) $unidadedodia;
                    }
                }
                $planejadosporevento = $eventosdodia
                    ? planos_aprendizagem::eventos_planejados(array_values($eventosdodia))
                    : [];
                $unidadescomplano = $unidadesdodia
                    ? planos_aprendizagem::unidades_com_plano(array_values($unidadesdodia))
                    : [];
                foreach ($dia['eventos'] as $evento) {
                    $coluna = $colunadohorario[$evento['starttime'] . '-' . $evento['endtime']] ?? null;
                    // Cada unidade do evento leva a sua cor da paleta; o card
                    // desenha uma faixa por unidade com a fonte ajustada ao fundo.
                    $unidadesinfo = [];
                    foreach ($evento['unidadeids'] as $indiceunidade => $unidadeid) {
                        $unidadeid = (int) $unidadeid;
                        $unidadesinfo[] = [
                            'id' => $unidadeid,
                            'nome' => (string) ($evento['unidades'][$indiceunidade] ?? ''),
                            'cor' => self::cor_da_unidade($unidadeid, $cores),
                        ];
                    }
                    // A numeração do encontro continua sendo a da primeira unidade.
                    $primeira = (int) ($evento['unidadeids'][0] ?? 0);
                    $eventomatriz = self::evento_da_matriz(
                        $evento,
                        $unidadesinfo,
                        $primeira > 0 ? (int) ($numeracao[(int) $evento['id']][$primeira] ?? 0) : 0,
                        $primeira > 0 ? (int) ($sequencia[$primeira] ?? 0) : 0,
                    );
                    // Motivo do evento fora do plano: a unidade didática não tem plano
                    // nenhum ('unidade') ou o plano dela não cita o evento ('evento').
                    // Evento no plano ou sem unidade não mostra aviso ('').
                    $unidadesdoevento = array_values(array_unique(array_map('intval', $evento['unidadeids'])));
                    if (isset($planejadosporevento[(int) $evento['id']]) || $unidadesdoevento === []) {
                        $eventomatriz['planomotivo'] = '';
                    } else {
                        $eventomatriz['planomotivo'] = array_intersect(
                            $unidadesdoevento,
                            array_keys($unidadescomplano)
                        ) ? 'evento' : 'unidade';
                    }
                    if ($coluna === null) {
                        $avulsos[] = $eventomatriz;
                        continue;
                    }
                    $celulas[$coluna]['eventos'][] = $eventomatriz;
                }
            }

            $linhas[] = [
                'agendaid' => $agendaid,
                'agendanome' => (string) $agenda->title,
                'cursoid' => (int) ($agenda->cursoid ?? 0),
                'cursonome' => $curso ? self::rotulo_curso($curso) : '',
                'avulsos' => $avulsos,
                'celulas' => array_values($celulas),
            ];
        }

        return [
            'data' => $chave,
            'dataformatada' => userdate($timestamp, '%d/%m/%Y'),
            'modalidadeid' => $modalidadeid,
            'modalidadenome' => $modalidade ? (string) $modalidade->title : '',
            'slots' => array_values($slots),
            'linhas' => $linhas,
        ];
    }

    /**
     * Cor do card da unidade na matriz.
     *
     * A unidade guarda a **chave da paleta** (`--gs-cor-<chave>`); quando não há
     * escolha gravada — o caso dos cadastros anteriores ao campo —, o id dá um
     * índice estável na paleta. Sem isso o card de toda unidade antiga saía sem
     * cor, porque o payload só levava a coluna vazia.
     *
     * @param int $unidadeid
     * @param array<int,string> $cores id => chave escolhida no cadastro
     * @return string chave da paleta ('' sem unidade)
     */
    private static function cor_da_unidade(int $unidadeid, array $cores): string {
        if ($unidadeid <= 0) {
            return '';
        }
        $cor = trim((string) ($cores[$unidadeid] ?? ''));
        if ($cor !== '' && in_array($cor, unidades::CORES, true)) {
            return $cor;
        }
        $chaves = array_values(unidades::CORES);
        if ($chaves === []) {
            return '';
        }
        return (string) $chaves[$unidadeid % count($chaves)];
    }

    /**
     * Evento do dia no formato da matriz.
     *
     * @param array $evento evento devolvido por `dias_da_programacao()`
     * @param array $unidadesinfo unidades do evento com a cor de cada uma
     * @param int $ordem posição do encontro na unidade didática da agenda
     * @param int $total total de encontros da unidade didática na agenda
     * @return array
     */
    private static function evento_da_matriz(
        array $evento,
        array $unidadesinfo = [],
        int $ordem = 0,
        int $total = 0
    ): array {
        return [
            'id' => (int) $evento['id'],
            'name' => (string) $evento['name'],
            'starttime' => (string) $evento['starttime'],
            'endtime' => (string) $evento['endtime'],
            'unidades' => $evento['unidades'],
            'docentes' => $evento['docentes'],
            'subturmas' => $evento['subturmas'],
            'projetonome' => (string) ($evento['projetonome'] ?? ''),
            'unidadesinfo' => $unidadesinfo,
            'ordem' => $ordem,
            'total' => $total,
            'reprogramacoes' => $evento['reprogramacoes'] ?? [],
        ];
    }

    /**
     * Exclui uma etapa do fluxo, com as cascatas que ela exige.
     *
     * O callback `$auditar` (quando informado) roda dentro da transação da
     * exclusão, antes do commit: a exclusão e a trilha ficam atômicas (GA-09).
     *
     * @param string $campo agenda, modalidade ou programacao
     * @param int $id
     * @param int $userid
     * @param callable|null $auditar recebe o id excluído
     */
    public static function excluir(string $campo, int $id, int $userid, ?callable $auditar = null): void {
        global $DB;

        $tabela = self::tabela($campo);
        if ($id <= 0 || !$DB->record_exists($tabela, ['id' => $id])) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }

        if (
            $campo === self::MODALIDADE
            && $DB->record_exists(self::TABELA_AGENDA, ['modalidadeid' => $id])
        ) {
            throw new \moodle_exception('erro_modalidade_horario_em_uso', 'local_gestaoacademica');
        }

        $transacao = $DB->start_delegated_transaction();
        try {
            if ($campo === self::AGENDA) {
                // A agenda tem uma programação própria: excluir a agenda leva a
                // programação, os dias e os eventos dela junto.
                $programacoes = $DB->get_records(self::TABELA_PROGRAMACAO, ['agendaid' => $id]);
                foreach ($programacoes as $programacao) {
                    self::remover_dias((int) $programacao->id);
                    $DB->delete_records(self::TABELA_PROGRAMACAO, ['id' => $programacao->id]);
                }
            } else if ($campo === self::MODALIDADE) {
                $DB->delete_records(self::TABELA_MODALIDADE_EVENTO, ['modalidadeid' => $id]);
            } else {
                self::remover_dias($id);
            }
            $DB->delete_records($tabela, ['id' => $id]);
            if ($auditar !== null) {
                $auditar($id);
            }
            $transacao->allow_commit();
        } catch (\Throwable $e) {
            $transacao->rollback($e);
            throw $e;
        }
    }

    /**
     * Cursos acadêmicos cadastrados no plugin, oferecidos no dropdown da agenda.
     *
     * @return array lista de {id, title, sigla}
     */
    public static function cursos(): array {
        global $DB;

        // A agenda escolhe o curso e as subturmas herdadas por ele: a tela recebe
        // cursos + turmas + subturmas numa lista só, resolvida em três consultas.
        $heranca = self::heranca_por_curso();
        $turmas = $DB->get_records_menu('local_gestaoacademica_turma', null, '', 'id, title');
        $subturmas = $DB->get_records_menu('local_gestaoacademica_subturma', null, '', 'id, title');
        $saida = [];
        foreach ($DB->get_records(cursos::TABELA_CURSO, null, 'title ASC, id ASC', 'id, title, sigla') as $curso) {
            $cursoid = (int) $curso->id;
            $turmaids = $heranca[$cursoid]['turmaids'] ?? [];
            $subturmaids = $heranca[$cursoid]['subturmaids'] ?? [];
            $saida[] = [
                'id' => $cursoid,
                'title' => (string) $curso->title,
                'sigla' => (string) ($curso->sigla ?? ''),
                'turmas' => array_map(static fn(int $id): array => [
                    'id' => $id,
                    'title' => (string) ($turmas[$id] ?? ('#' . $id)),
                ], array_values($turmaids)),
                'subturmas' => array_map(static fn(int $id): array => [
                    'id' => $id,
                    'title' => (string) ($subturmas[$id] ?? ('#' . $id)),
                ], array_values($subturmaids)),
            ];
        }
        return $saida;
    }

    /**
     * Herança de turmas e subturmas por curso acadêmico.
     *
     * A cadeia é curso → vínculo do curso (`_curso_vinculo.turmaids`) → turma →
     * subturmas que citam a turma (`_subturma.turmaids`). As duas pontas são JSON
     * em coluna de texto, então a interseção é feita em PHP (não existe FK de
     * subturma para curso) — o mesmo caminho da herança do evento pelo projeto.
     *
     * @return array cursoid => ['turmaids' => int[], 'subturmaids' => int[]]
     */
    private static function heranca_por_curso(): array {
        global $DB;

        $saida = [];
        $vinculos = $DB->get_recordset(
            'local_gestaoacademica_curso_vinculo',
            null,
            'id ASC',
            'id, cursoid, turmaids'
        );
        foreach ($vinculos as $vinculo) {
            $cursoid = (int) $vinculo->cursoid;
            if ($cursoid <= 0) {
                continue;
            }
            foreach (comum::ids_array($vinculo->turmaids) as $turmaid) {
                $saida[$cursoid]['turmaids'][$turmaid] = $turmaid;
            }
        }
        $vinculos->close();
        if (!$saida) {
            return [];
        }

        $subturmas = $DB->get_recordset(
            'local_gestaoacademica_subturma',
            null,
            'title ASC, id ASC',
            'id, turmaids'
        );
        foreach ($subturmas as $subturma) {
            $turmaids = comum::ids_array($subturma->turmaids);
            if (!$turmaids) {
                continue;
            }
            foreach ($saida as $cursoid => $dados) {
                if (array_intersect($turmaids, $dados['turmaids'])) {
                    $saida[$cursoid]['subturmaids'][] = (int) $subturma->id;
                }
            }
        }
        $subturmas->close();

        return $saida;
    }

    /**
     * Turmas e subturmas herdadas de um curso acadêmico.
     *
     * @param int $cursoid
     * @return array{turmas: array<int,array{id:int,title:string}>, subturmas: array<int,array{id:int,title:string}>}
     */
    public static function subturmas_do_curso(int $cursoid): array {
        global $DB;

        $saida = ['turmas' => [], 'subturmas' => []];
        if ($cursoid <= 0) {
            return $saida;
        }
        $heranca = self::heranca_por_curso()[$cursoid] ?? [];
        $turmaids = array_values($heranca['turmaids'] ?? []);
        $subturmaids = array_values($heranca['subturmaids'] ?? []);
        if ($turmaids) {
            foreach (
                $DB->get_records_list(
                    'local_gestaoacademica_turma',
                    'id',
                    $turmaids,
                    'title ASC, id ASC',
                    'id, title'
                ) as $turma
            ) {
                $saida['turmas'][] = ['id' => (int) $turma->id, 'title' => (string) $turma->title];
            }
        }
        if ($subturmaids) {
            foreach (
                $DB->get_records_list(
                    'local_gestaoacademica_subturma',
                    'id',
                    $subturmaids,
                    'title ASC, id ASC',
                    'id, title'
                ) as $subturma
            ) {
                $saida['subturmas'][] = ['id' => (int) $subturma->id, 'title' => (string) $subturma->title];
            }
        }
        return $saida;
    }

    /**
     * Valida o curso da agenda: 0 vale como "sem curso" (CSV antigo).
     *
     * @param mixed $valor
     * @return int
     */
    private static function curso_valido($valor): int {
        global $DB;
        $courseid = (int) $valor;
        if ($courseid <= 0) {
            return 0;
        }
        if (!$DB->record_exists('course', ['id' => $courseid])) {
            throw new \moodle_exception('erro_agenda_curso_invalido', 'local_gestaoacademica');
        }
        return $courseid;
    }

    /**
     * Valida o curso acadêmico da agenda: 0 vale como "sem curso".
     *
     * @param mixed $valor
     * @return int
     */
    private static function curso_plugin_valido($valor): int {
        global $DB;
        $cursoid = (int) $valor;
        if ($cursoid <= 0) {
            return 0;
        }
        if (!$DB->record_exists(cursos::TABELA_CURSO, ['id' => $cursoid])) {
            throw new \moodle_exception('erro_agenda_curso_invalido', 'local_gestaoacademica');
        }
        return $cursoid;
    }

    /**
     * Salva os campos comuns de agenda e modalidade, gerando o código no servidor.
     *
     * A gravação é a mesma de `comum::salvar_cadastro()`; o código duplicado
     * (duas requisições simultâneas) vira mensagem de erro própria.
     *
     * @param string $campo agenda|modalidade
     * @param array $dados
     * @param int $userid
     * @return int
     */
    private static function salvar_registro(string $campo, array $dados, int $userid): int {
        $extras = [];
        if ($campo === self::AGENDA) {
            // O curso acadêmico do plugin é a relação da agenda; o `courseid` do
            // Moodle sobrevive nos registros antigos e só é regravado quando vier.
            foreach (['courseid', 'cursoid'] as $campocurso) {
                if (array_key_exists($campocurso, $dados)) {
                    $extras[$campocurso] = (int) $dados[$campocurso];
                }
            }
            // A modalidade de horário também é relação da agenda: sem entrar nos
            // `extras` ela era validada em `salvar_agenda()` e descartada pelo
            // `comum::salvar_cadastro()`, que só grava os campos do cadastro.
            if (array_key_exists('modalidadeid', $dados)) {
                $extras['modalidadeid'] = (int) $dados['modalidadeid'];
            }
            // As subturmas da agenda também são relação (JSON em coluna de texto),
            // não campo do cadastro: sem entrar nos extras, o salvar_cadastro()
            // gravava a agenda e descartava a seleção em silêncio.
            if (array_key_exists('subturmaids', $dados)) {
                $extras['subturmaids'] = (string) $dados['subturmaids'];
            }
            // Tempo limite da lista de presença: já validado em `salvar_agenda()`.
            if (array_key_exists('tempolimite', $dados)) {
                $extras['tempolimite'] = (int) $dados['tempolimite'];
            }
        }
        try {
            return comum::salvar_cadastro(self::tabela($campo), $dados, $userid, self::prefixo($campo), [
                // Agenda e modalidade de horário são identificados pelo código: a tela
                // não tem campo Nome.
                'nome_do_codigo' => true,
                'extras' => $extras,
            ]);
        } catch (\dml_write_exception $e) {
            // Duas requisições simultâneas podem disputar o mesmo código.
            throw new \moodle_exception('erro_codigo_duplicado', 'local_gestaoacademica');
        }
    }

    /**
     * Substitui os eventos de uma modalidade de horário.
     *
     * @param int $modalidadeid
     * @param array $eventos
     */
    private static function substituir_eventos_modalidade(int $modalidadeid, array $eventos): void {
        global $DB;

        $transacao = $DB->start_delegated_transaction();
        try {
            $DB->delete_records(self::TABELA_MODALIDADE_EVENTO, ['modalidadeid' => $modalidadeid]);
            $agora = time();
            $ordem = 0;
            foreach ($eventos as $evento) {
                $DB->insert_record(self::TABELA_MODALIDADE_EVENTO, (object) [
                    'modalidadeid' => $modalidadeid,
                    'name' => $evento->name,
                    'starttime' => $evento->starttime,
                    'endtime' => $evento->endtime,
                    'sortorder' => $ordem++,
                    'timecreated' => $agora,
                    'timemodified' => $agora,
                ]);
            }
            $transacao->allow_commit();
        } catch (\Throwable $e) {
            $transacao->rollback($e);
            throw $e;
        }
    }

    /**
     * Normaliza e valida os eventos de uma modalidade de horário.
     *
     * @param mixed $eventos
     * @return array
     */
    private static function normalizar_eventos($eventos): array {
        if (!is_array($eventos)) {
            return [];
        }
        $saida = [];
        foreach ($eventos as $evento) {
            if (!is_array($evento)) {
                continue;
            }
            $nome = trim((string) ($evento['name'] ?? ''));
            if ($nome === '') {
                throw new \moodle_exception('erro_evento_nome_obrigatorio', 'local_gestaoacademica');
            }
            [$inicio, $fim] = self::validar_horarios($evento);
            $saida[] = (object) [
                'name' => $nome,
                'starttime' => $inicio,
                'endtime' => $fim,
            ];
        }
        return $saida;
    }

    /**
     * Normaliza os dias da programação, indexados pela data.
     *
     * @param mixed $dias
     * @return array
     */
    private static function normalizar_dias($dias): array {
        global $DB;

        if (!is_array($dias)) {
            return [];
        }

        $saida = [];
        foreach ($dias as $dia) {
            if (!is_array($dia)) {
                continue;
            }
            $valor = $dia['data'] ?? $dia['timestamp'] ?? '';
            $data = is_numeric($valor)
                ? (int) $valor
                : self::data_para_timestamp((string) $valor);
            if ($data <= 0) {
                throw new \moodle_exception('erro_programacao_data_invalida', 'local_gestaoacademica');
            }
            $eventos = self::normalizar_eventos_programacao($dia['eventos'] ?? []);
            // Se a mesma data vier repetida, a última seleção prevalece.
            $saida[$data] = $eventos;
        }
        ksort($saida);
        return $saida;
    }

    /**
     * Normaliza os eventos de um dia, com as unidades didáticas validadas.
     *
     * @param mixed $eventos
     * @return array
     */
    private static function normalizar_eventos_programacao($eventos): array {
        global $DB;

        if (!is_array($eventos)) {
            return [];
        }

        $saida = [];
        foreach ($eventos as $evento) {
            if (!is_array($evento)) {
                continue;
            }
            $nome = trim((string) ($evento['name'] ?? ''));
            if ($nome === '') {
                throw new \moodle_exception('erro_evento_nome_obrigatorio', 'local_gestaoacademica');
            }
            [$inicio, $fim] = self::validar_horarios($evento);
            $unidadeids = comum::ids_array($evento['unidadeids'] ?? []);
            if (count($unidadeids) > 0) {
                comum::validar_ids(
                    $unidadeids,
                    unidades::TABELA_UNIDADE,
                    'erro_programacao_unidade_invalida'
                );
            }

            // Curso e projeto: o projeto pedagógico é herdado do curso acadêmico
            // do plugin, então o cliente não o escolhe. O `courseid` do Moodle
            // continua aceito para os eventos anteriores e para o CSV; o
            // `projetoid` do payload vale só para o evento antigo (sem curso).
            $cursoid = (int) ($evento['cursoid'] ?? 0);
            $courseid = (int) ($evento['courseid'] ?? 0);
            $projetoid = (int) ($evento['projetoid'] ?? 0);
            if ($cursoid > 0) {
                if (!$DB->record_exists(cursos::TABELA_CURSO, ['id' => $cursoid])) {
                    throw new \moodle_exception('erro_programacao_curso_invalido', 'local_gestaoacademica');
                }
                $projetoid = self::projeto_do_curso_plugin($cursoid, $unidadeids[0] ?? 0);
                if ($projetoid <= 0 && $unidadeids) {
                    // Arquivo com mais de uma unidade: a primeira pode não estar no
                    // currículo do curso, então a busca volta a valer para o curso.
                    $projetoid = self::projeto_do_curso_plugin($cursoid);
                }
                if ($projetoid <= 0) {
                    throw new \moodle_exception('erro_programacao_curso_invalido', 'local_gestaoacademica');
                }
            } else if ($courseid > 0) {
                if (!$DB->record_exists('course', ['id' => $courseid])) {
                    throw new \moodle_exception('erro_programacao_curso_invalido', 'local_gestaoacademica');
                }
                $projetoid = self::projeto_do_curso($courseid, $unidadeids[0] ?? 0);
                if ($projetoid <= 0 && $unidadeids) {
                    $projetoid = self::projeto_do_curso($courseid);
                }
                if ($projetoid <= 0) {
                    throw new \moodle_exception('erro_programacao_curso_invalido', 'local_gestaoacademica');
                }
            }
            // Projeto e subturmas: a subturma só vale se for herdada das turmas
            // do projeto escolhido. Sem isso, o evento carregaria uma subturma de
            // outra turma e a leitura de quem participa do encontro deixaria de
            // corresponder ao vínculo do curso.
            if (
                $projetoid > 0
                    && !$DB->record_exists('local_gestaoacademica_projeto_pedagogico', ['id' => $projetoid])
            ) {
                throw new \moodle_exception('erro_programacao_projeto_invalido', 'local_gestaoacademica');
            }
            $subturmaids = comum::ids_array($evento['subturmaids'] ?? []);
            if ($subturmaids) {
                if ($projetoid <= 0) {
                    throw new \moodle_exception('erro_programacao_projeto_invalido', 'local_gestaoacademica');
                }
                comum::validar_ids(
                    $subturmaids,
                    'local_gestaoacademica_subturma',
                    'erro_programacao_subturma_invalida'
                );
                $permitidas = self::subturmas_do_projeto($projetoid);
                foreach ($subturmaids as $subturmaid) {
                    if (!in_array($subturmaid, $permitidas, true)) {
                        throw new \moodle_exception('erro_programacao_subturma_invalida', 'local_gestaoacademica');
                    }
                }
            }

            // Docentes designados: o evento vincula um ou mais docentes da
            // unidade didática escolhida. A tela lista a designação em vigor,
            // mas a validação aceita qualquer designação da unidade — um evento
            // antigo continua editável depois do fim da vigência.
            $docenteids = comum::ids_array($evento['docenteids'] ?? []);
            if ($docenteids) {
                if (!$unidadeids) {
                    throw new \moodle_exception('erro_programacao_docente_invalido', 'local_gestaoacademica');
                }
                $permitidos = array_column(
                    listas_presenca::docentes_das_unidades($unidadeids, false),
                    'id'
                );
                foreach ($docenteids as $docenteid) {
                    if (!in_array($docenteid, $permitidos, true)) {
                        throw new \moodle_exception('erro_programacao_docente_invalido', 'local_gestaoacademica');
                    }
                }
            }

            $saida[] = (object) [
                'name' => $nome,
                'starttime' => $inicio,
                'endtime' => $fim,
                'unidadeids' => comum::ids_json($unidadeids),
                'cursoid' => $cursoid,
                'courseid' => $courseid,
                'projetoid' => $projetoid,
                'subturmaids' => comum::ids_json($subturmaids),
                'docenteids' => comum::ids_json($docenteids),
                // Ids do evento gravado (o da agenda e, no rascunho que junta
                // agendas, os de todas): a gravação reconcilia por eles.
                'ids' => comum::ids_array(array_merge(
                    [(int) ($evento['id'] ?? 0)],
                    is_array($evento['ids'] ?? null) ? $evento['ids'] : []
                )),
            ];
        }
        return $saida;
    }

    /**
     * Valida os horários de um evento e devolve o par normalizado.
     *
     * @param array $evento
     * @return array{0: string, 1: string}
     */
    private static function validar_horarios(array $evento): array {
        $inicio = self::normalizar_hora((string) ($evento['starttime'] ?? ''));
        $fim = self::normalizar_hora((string) ($evento['endtime'] ?? ''));
        if ($inicio === '' || $fim === '') {
            throw new \moodle_exception('erro_evento_horario_obrigatorio', 'local_gestaoacademica');
        }
        if (self::minutos($fim) <= self::minutos($inicio)) {
            throw new \moodle_exception('erro_evento_horario_ordem', 'local_gestaoacademica');
        }
        return [$inicio, $fim];
    }

    /**
     * Normaliza um horário HH:MM; string vazia quando o formato é inválido.
     *
     * @param string $hora
     * @return string
     */
    private static function normalizar_hora(string $hora): string {
        $hora = trim($hora);
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $hora)) {
            return '';
        }
        return $hora;
    }

    /**
     * Converte HH:MM em minutos desde a meia-noite.
     *
     * @param string $hora
     * @return int
     */
    private static function minutos(string $hora): int {
        [$h, $m] = array_map('intval', explode(':', $hora));
        return $h * 60 + $m;
    }

    /**
     * Converte a data do calendário no timestamp da meia-noite.
     *
     * Aceita `aaaa-mm-dd` e `dd/mm/aaaa`, pela conversão única de
     * `comum::data_timestamp_ou_nulo()` (§16).
     *
     * @param string $data
     * @return int zero quando a data é inválida
     */
    private static function data_para_timestamp(string $data): int {
        return comum::data_timestamp_ou_nulo($data) ?? 0;
    }

    /**
     * Grava os dias e eventos de uma programação **reconciliando** com o que já
     * existe, sem apagar e recriar: o id de cada evento que continua é mantido —
     * é a ele que as listas de presença e os diários de instrução apontam.
     *
     * Cada evento recebido casa, nesta ordem, com:
     *  1. o evento gravado cujo id veio no payload (`ids`, o id na agenda — o
     *     rascunho da tela junta agendas e manda os ids de todas; vale o desta
     *     programação). Casado pelo id, o evento pode mudar de dia ou de horário;
     *  2. o evento do mesmo dia com o mesmo nome, início e término.
     * O casado é atualizado no lugar; o que não casa é criado.
     *
     * Com `$removerausentes` (Salvar da tela, que envia o rascunho inteiro), sai o
     * evento gravado que não veio e o dia que ficou fora; sem ele (upload em
     * massa), **nada é removido** — só os eventos do arquivo são editados.
     *
     * @param int $programacaoid
     * @param array $dias data (timestamp) => eventos normalizados
     * @param int $agora
     * @param bool $removerausentes
     */
    private static function reconciliar_dias(int $programacaoid, array $dias, int $agora, bool $removerausentes): void {
        global $DB;

        $diasgravadospordata = $DB->get_records_menu(self::TABELA_DIA, ['programacaoid' => $programacaoid], '', 'data, id');
        $existentes = $diasgravadospordata
            ? $DB->get_records_list(
                self::TABELA_EVENTO,
                'diaid',
                array_values($diasgravadospordata),
                'sortorder ASC, id ASC',
                'id, diaid, name, starttime, endtime'
            )
            : [];
        $porchave = [];
        foreach ($existentes as $existente) {
            $porchave[(int) $existente->diaid][$existente->name . '|' . $existente->starttime . '|' . $existente->endtime][]
                = (int) $existente->id;
        }
        $usados = [];
        $diasdopayload = [];

        foreach ($dias as $data => $eventos) {
            $diaid = (int) ($diasgravadospordata[(int) $data] ?? 0);
            if ($diaid > 0) {
                $DB->set_field(self::TABELA_DIA, 'timemodified', $agora, ['id' => $diaid]);
            } else {
                $diaid = (int) $DB->insert_record(self::TABELA_DIA, (object) [
                    'programacaoid' => $programacaoid,
                    'data' => (int) $data,
                    'timecreated' => $agora,
                    'timemodified' => $agora,
                ]);
                $diasgravadospordata[(int) $data] = $diaid;
            }
            $diasdopayload[$diaid] = true;
            $ordem = 0;
            foreach ($eventos as $evento) {
                $campos = [
                    'diaid' => $diaid,
                    'name' => $evento->name,
                    'starttime' => $evento->starttime,
                    'endtime' => $evento->endtime,
                    'unidadeids' => $evento->unidadeids,
                    'courseid' => $evento->courseid,
                    'cursoid' => $evento->cursoid,
                    'projetoid' => $evento->projetoid,
                    'subturmaids' => $evento->subturmaids,
                    'docenteids' => $evento->docenteids,
                    'sortorder' => $ordem++,
                    'timemodified' => $agora,
                ];
                $alvo = 0;
                // 1) Pelo id: só um evento desta programação ainda não usado.
                foreach ((array) ($evento->ids ?? []) as $eventoid) {
                    if (isset($existentes[$eventoid]) && !isset($usados[$eventoid])) {
                        $alvo = (int) $eventoid;
                        break;
                    }
                }
                // 2) Pelo nome e horário, no mesmo dia.
                if ($alvo === 0) {
                    $chave = $evento->name . '|' . $evento->starttime . '|' . $evento->endtime;
                    foreach ($porchave[$diaid][$chave] ?? [] as $eventoid) {
                        if (!isset($usados[$eventoid])) {
                            $alvo = $eventoid;
                            break;
                        }
                    }
                }
                if ($alvo > 0) {
                    $usados[$alvo] = true;
                    $DB->update_record(self::TABELA_EVENTO, (object) (['id' => $alvo] + $campos));
                } else {
                    $novo = (int) $DB->insert_record(self::TABELA_EVENTO, (object) ($campos + ['timecreated' => $agora]));
                    $usados[$novo] = true;
                }
            }
        }

        if (!$removerausentes) {
            return;
        }
        // Tela: o rascunho é a programação inteira — sai o evento que não veio e o
        // dia que ficou fora do rascunho.
        $sobras = array_values(array_diff(array_keys($existentes), array_keys($usados)));
        if ($sobras) {
            diarios::remover_eventos($sobras);
            $DB->delete_records_list(self::TABELA_EVENTO, 'id', $sobras);
        }
        $diasfora = array_values(array_diff(array_map('intval', array_values($diasgravadospordata)), array_keys($diasdopayload)));
        if ($diasfora) {
            diarios::remover_eventos($DB->get_fieldset_select(self::TABELA_EVENTO, 'id',
                'diaid IN (' . implode(',', array_map('intval', $diasfora)) . ')'));
            $DB->delete_records_list(self::TABELA_EVENTO, 'diaid', $diasfora);
            $DB->delete_records_list(self::TABELA_DIA, 'id', $diasfora);
        }
    }
    /**
     * Remove os dias e os eventos de uma programação.
     *
     * @param int $programacaoid
     */
    private static function remover_dias(int $programacaoid): void {
        global $DB;

        $dias = $DB->get_fieldset_select(
            self::TABELA_DIA,
            'id',
            'programacaoid = :programacaoid',
            ['programacaoid' => $programacaoid]
        );
        if (count($dias) > 0) {
            diarios::remover_eventos($DB->get_fieldset_select(self::TABELA_EVENTO, 'id',
                'diaid IN (' . implode(',', array_map('intval', $dias)) . ')'));
            $DB->delete_records_list(self::TABELA_EVENTO, 'diaid', $dias);
        }
        $DB->delete_records(self::TABELA_DIA, ['programacaoid' => $programacaoid]);
    }

    /**
     * Eventos de todas as modalidades, agrupados por modalidade.
     *
     * @return array<int, array>
     */
    private static function eventos_por_modalidade(): array {
        global $DB;

        $saida = [];
        $registros = $DB->get_records(
            self::TABELA_MODALIDADE_EVENTO,
            null,
            'modalidadeid ASC, sortorder ASC, starttime ASC, id ASC'
        );
        foreach ($registros as $registro) {
            $saida[(int) $registro->modalidadeid][] = self::formatar_evento_modalidade($registro);
        }
        return $saida;
    }

    /**
     * Eventos de uma modalidade de horário.
     *
     * @param int $modalidadeid
     * @return array
     */
    private static function eventos_da_modalidade(int $modalidadeid): array {
        global $DB;

        $saida = [];
        $registros = $DB->get_records(
            self::TABELA_MODALIDADE_EVENTO,
            ['modalidadeid' => $modalidadeid],
            'sortorder ASC, starttime ASC, id ASC'
        );
        foreach ($registros as $registro) {
            $saida[] = self::formatar_evento_modalidade($registro);
        }
        return $saida;
    }

    /**
     * Formata um evento de modalidade de horário.
     *
     * @param \stdClass $registro
     * @return array
     */
    private static function formatar_evento_modalidade(\stdClass $registro): array {
        return [
            'id' => (int) $registro->id,
            'name' => (string) $registro->name,
            'starttime' => (string) $registro->starttime,
            'endtime' => (string) $registro->endtime,
            'sortorder' => (int) $registro->sortorder,
        ];
    }

    /**
     * Quantidade de dias de cada programação.
     *
     * @return array<int, int>
     */
    private static function totais_por_programacao(): array {
        global $DB;

        $sql = "SELECT programacaoid, COUNT(1) AS total
                  FROM {" . self::TABELA_DIA . "}
              GROUP BY programacaoid";
        $saida = [];
        foreach ($DB->get_records_sql($sql) as $registro) {
            $saida[(int) $registro->programacaoid] = (int) $registro->total;
        }
        return $saida;
    }

    /**
     * Dias de uma programação, com os eventos e as unidades didáticas resolvidas.
     *
     * @param int $programacaoid
     * @return array
     */
    private static function dias_da_programacao(int $programacaoid): array {
        global $DB;

        $dias = $DB->get_records(self::TABELA_DIA, ['programacaoid' => $programacaoid], 'data ASC, id ASC');
        if (count($dias) === 0) {
            return [];
        }

        $eventospordia = [];
        $unidadeids = [];
        $subturmaids = [];
        $projetoids = [];
        $todosdocentes = [];
        $eventos = $DB->get_records_list(self::TABELA_EVENTO, 'diaid', array_keys($dias), 'starttime ASC, sortorder ASC, id ASC');
        foreach ($eventos as $evento) {
            $ids = comum::ids_array($evento->unidadeids);
            $subtids = comum::ids_array($evento->subturmaids ?? []);
            $docids = comum::ids_array($evento->docenteids ?? []);
            $eventospordia[(int) $evento->diaid][] = [
                'id' => (int) $evento->id,
                'name' => (string) $evento->name,
                'starttime' => (string) $evento->starttime,
                'endtime' => (string) $evento->endtime,
                'unidadeids' => $ids,
                'unidades' => [],
                'courseid' => (int) ($evento->courseid ?? 0),
                'cursoid' => (int) ($evento->cursoid ?? 0),
                'projetoid' => (int) ($evento->projetoid ?? 0),
                'subturmaids' => $subtids,
                'subturmas' => [],
                'docenteids' => $docids,
                'docentes' => [],
                'sortorder' => (int) $evento->sortorder,
            ];
            foreach ($ids as $unidadeid) {
                $unidadeids[$unidadeid] = $unidadeid;
            }
            foreach ($subtids as $subturmaid) {
                $subturmaids[$subturmaid] = $subturmaid;
            }
            foreach ($docids as $docenteid) {
                $todosdocentes[$docenteid] = $docenteid;
            }
            if ((int) ($evento->projetoid ?? 0) > 0) {
                $projetoids[(int) $evento->projetoid] = (int) $evento->projetoid;
            }
        }

        $nomessubturmas = $subturmaids
            ? $DB->get_records_list('local_gestaoacademica_subturma', 'id', array_values($subturmaids), '', 'id, title')
            : [];
        $nomesprojetos = $projetoids
            ? $DB->get_records_list('local_gestaoacademica_projeto_pedagogico', 'id', array_values($projetoids), '', 'id, title')
            : [];
        $docentesporid = [];
        if ($todosdocentes) {
            foreach (usuarios::por_ids(array_values($todosdocentes)) as $docente) {
                $docentesporid[(int) $docente['id']] = (string) $docente['nome'];
            }
        }

        $nomes = [];
        if (count($unidadeids) > 0) {
            [$insql, $params] = $DB->get_in_or_equal(array_values($unidadeids), SQL_PARAMS_NAMED);
            $nomes = $DB->get_records_select_menu(
                unidades::TABELA_UNIDADE,
                "id $insql",
                $params,
                '',
                'id, title'
            );
        }
        $eventoids = array_map(static fn($evento): int => (int) $evento->id, $eventos);
        // Listas de presença vinculadas a eventos.
        $listasporevento = listas_presenca::por_eventos($eventoids);
        // Reprogramação registrada por lista de presença: a unidade didática
        // para a qual a presença do evento foi lançada.
        $reprogramacoesporevento = listas_presenca::reprogramacoes_por_eventos($eventoids);

        $saida = [];
        foreach ($dias as $dia) {
            $lista = $eventospordia[(int) $dia->id] ?? [];
            foreach ($lista as $indice => $evento) {
                foreach ($evento['unidadeids'] as $unidadeid) {
                    $lista[$indice]['unidades'][] = (string) ($nomes[$unidadeid] ?? ('#' . $unidadeid));
                }
                foreach ($evento['subturmaids'] as $subturmaid) {
                    $lista[$indice]['subturmas'][] = (string) ($nomessubturmas[$subturmaid]->title ?? ('#' . $subturmaid));
                }
                foreach ($evento['docenteids'] as $docenteid) {
                    $lista[$indice]['docentes'][] = $docentesporid[$docenteid] ?? ('#' . $docenteid);
                }
                $lista[$indice]['projetonome'] = $evento['projetoid'] > 0
                    ? (string) ($nomesprojetos[$evento['projetoid']]->title ?? '')
                    : '';
                $lista[$indice]['listas'] = $listasporevento[(int) $evento['id']] ?? [];
                $lista[$indice]['reprogramacoes'] = $reprogramacoesporevento[(int) $evento['id']] ?? [];
            }
            $saida[] = [
                'id' => (int) $dia->id,
                'data' => (int) $dia->data,
                // Data do calendário no fuso do site: o dia é uma data, não um
                // instante. A tela usa esta chave para casar o dia com a grade
                // (a meia-noite local do navegador pode cair em outro instante).
                'datacalendario' => date('Y-m-d', (int) $dia->data),
                'dataformatada' => userdate((int) $dia->data, '%d/%m/%Y'),
                'eventos' => $lista,
            ];
        }
        return $saida;
    }

    /**
     * Formata uma agenda ou uma modalidade de horário.
     *
     * @param \stdClass $registro
     * @param string $campo
     * @param array $eventos eventos da modalidade
     * @return array
     */
    private static function formatar(\stdClass $registro, string $campo, array $eventos = []): array {
        global $DB;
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
        if ($campo === self::MODALIDADE) {
            $saida['eventos'] = $eventos;
        }
        if ($campo === self::AGENDA) {
            // A agenda se relaciona com o curso acadêmico do plugin (o `courseid`
            // do Moodle fica nos registros anteriores, sem uso na tela).
            $courseid = (int) ($registro->courseid ?? 0);
            $cursoid = (int) ($registro->cursoid ?? 0);
            $curso = $cursoid > 0
                ? $DB->get_record(cursos::TABELA_CURSO, ['id' => $cursoid], 'id, title, sigla')
                : false;
            $saida['courseid'] = $courseid;
            $saida['cursoid'] = $cursoid;
            $saida['cursonome'] = $curso ? self::rotulo_curso($curso) : '';
            // Modalidade de horário da agenda: a programação herda dela os tempos
            // dos eventos do dia (§16).
            $modalidadeid = (int) ($registro->modalidadeid ?? 0);
            $modalidade = $modalidadeid > 0
                ? $DB->get_record(self::TABELA_MODALIDADE, ['id' => $modalidadeid], 'id, title')
                : false;
            $saida['modalidadeid'] = $modalidadeid;
            $saida['modalidadenome'] = $modalidade ? (string) $modalidade->title : '';
            $saida['modalidadecode'] = $modalidade ? (string) $modalidade->title : '';
            // Minutos para a lista de presença selecionar os eventos da agenda.
            $saida['tempolimite'] = (int) ($registro->tempolimite ?? listas_presenca::TEMPO_LIMITE);
            // Subturmas da agenda: as herdadas do curso que ficaram marcadas na
            // tela, com o Título resolvido para a lista e o detalhe.
            $subturmaids = comum::ids_array($registro->subturmaids ?? '');
            $saida['subturmaids'] = $subturmaids;
            $saida['subturmas'] = [];
            if ($subturmaids) {
                $nomes = $DB->get_records_list(
                    'local_gestaoacademica_subturma',
                    'id',
                    $subturmaids,
                    '',
                    'id, title'
                );
                foreach ($subturmaids as $subturmaid) {
                    $saida['subturmas'][] = (string) ($nomes[$subturmaid]->title ?? ('#' . $subturmaid));
                }
            }
        }
        return $saida;
    }

    /**
     * Formata a programação, com os nomes da agenda e da modalidade resolvidos.
     *
     * @param \stdClass $registro
     * @param array $agendasporid
     * @param array $modalidadesporid
     * @param array $totais
     * @return array
     */
    private static function formatar_programacao(
        \stdClass $registro,
        array $agendasporid,
        array $modalidadesporid,
        array $totais
    ): array {
        global $DB;

        $agenda = $agendasporid[(int) $registro->agendaid] ?? null;
        // A modalidade vem da agenda: é ela que a programação herda.
        $modalidadeid = (int) ($agenda->modalidadeid ?? 0);
        $modalidade = $modalidadesporid[$modalidadeid] ?? null;
        $agendanome = $agenda ? (string) $agenda->title : '';
        // Curso acadêmico da agenda (0 = sem curso), mostrado ao lado do Título
        // na lista de programações para desambiguar agendas homônimas. O
        // `courseid` do Moodle fica nos registros anteriores, sem uso na tela.
        $agendacourseid = (int) ($agenda->courseid ?? 0);
        $agendacursoid = (int) ($agenda->cursoid ?? 0);
        $curso = $agendacursoid > 0
            ? $DB->get_record(cursos::TABELA_CURSO, ['id' => $agendacursoid], 'id, title, sigla')
            : false;
        $agendacurso = $curso ? self::rotulo_curso($curso) : '';
        return [
            'id' => (int) $registro->id,
            'entidade' => self::PROGRAMACAO,
            'name' => $agendanome,
            'agendaid' => (int) $registro->agendaid,
            'agendanome' => $agendanome,
            'agendacode' => $agenda ? (string) $agenda->title : '',
            'agendacourseid' => $agendacourseid,
            'agendacursoid' => $agendacursoid,
            'agendacurso' => $agendacurso,
            'modalidadeid' => $modalidadeid,
            'modalidadenome' => $modalidade ? (string) $modalidade->title : '',
            'modalidadecode' => $modalidade ? (string) $modalidade->title : '',
            'totaldias' => (int) ($totais[(int) $registro->id] ?? 0),
            'timecreated' => (int) $registro->timecreated,
            'timemodified' => (int) $registro->timemodified,
        ];
    }

    /**
     * Rótulo do curso acadêmico: Título e, quando houver, a sigla.
     */
    private static function rotulo_curso(\stdClass $curso): string {
        $sigla = trim((string) ($curso->sigla ?? ''));
        return $sigla !== '' ? "{$curso->title} ({$sigla})" : (string) $curso->title;
    }

    /**
     * Tabela de uma etapa com código automático.
     *
     * @param string $campo
     * @return string
     */
    private static function tabela(string $campo): string {
        return comum::tabela_do_campo(self::MAPA, $campo);
    }

    /**
     * Prefixo do código automático de uma etapa.
     *
     * @param string $campo
     * @return string
     */
    private static function prefixo(string $campo): string {
        return comum::prefixo_do_campo(self::MAPA, $campo);
    }
}
