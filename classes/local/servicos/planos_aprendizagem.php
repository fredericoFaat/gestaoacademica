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
 * Plano de aprendizagem do discente (serviço da Gestão, somente leitura).
 *
 * O plano **não é gravado**: é a leitura de cada vínculo de curso
 * (`_curso_vinculo.turmaids`) que cita uma turma do usuário — a mesma regra que
 * torna alguém discente ({@see gestor::em_turma_vinculada()}). Por isso todo
 * discente "recebe" o plano no momento em que a turma dele é vinculada ao curso,
 * um por curso acadêmico, e o plano some quando o vínculo sai. Uma tabela
 * própria seria uma segunda fonte de verdade a manter em sincronia com as
 * turmas e os vínculos.
 *
 * As unidades didáticas, as ementas e os conteúdos curriculares vêm da montagem
 * do Relatório discente ({@see historico_discente::cursos_das_turmas()}), com a
 * situação de `_historico_status`: o que a gestão muda no relatório aparece no
 * plano na próxima leitura.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class planos_aprendizagem {
    /**
     * Assinatura das situações do discente em `_historico_status`.
     *
     * É o que a tela consulta de tempos em tempos para o plano reagir às
     * mudanças feitas no Relatório discente sem montar o plano inteiro a cada
     * consulta: só quando a assinatura muda a tela relê os planos. Entra cada
     * linha (tipo, referência, situação e `timemodified`), então duas gravações
     * no mesmo segundo ou a volta à situação anterior também mudam o valor.
     *
     * @param int $userid discente
     * @return string
     */
    public static function assinatura(int $userid): string {
        global $DB;

        if ($userid <= 0) {
            return '';
        }
        $linhas = [];
        $registros = $DB->get_recordset(historico_discente::TABELA, ['userid' => $userid], 'id ASC',
            'id, tiporef, refid, status, timemodified');
        foreach ($registros as $registro) {
            $linhas[] = $registro->id . ':' . $registro->tiporef . ':' . $registro->refid . ':'
                . $registro->status . ':' . $registro->timemodified;
        }
        $registros->close();
        return sha1(implode('|', $linhas));
    }

    /**
     * Planos de aprendizagem do usuário, um por curso acadêmico.
     *
     * @param int $userid discente
     * @return array lista de planos (curso, perfis por competências, unidades e resumo)
     */
    public static function planos(int $userid): array {
        global $DB;

        if ($userid <= 0) {
            return [];
        }
        $turmas = gestor::turmas_do_usuario($userid);
        if (!$turmas) {
            return [];
        }
        $situacoes = historico_discente::situacoes_do_usuario($userid);
        $cursos = historico_discente::cursos_das_turmas($userid, $turmas, $situacoes);
        if (!$cursos) {
            return [];
        }

        // Perfis por competências: o do vínculo do curso (herdado do projeto
        // pedagógico). Um curso pode ter mais de um vínculo com as turmas do
        // discente, então os perfis são reunidos sem repetir.
        $perfisporcurso = [];
        $registros = $DB->get_recordset('local_gestaoacademica_curso_vinculo', null, 'id', 'id, cursoid, perfilid, turmaids');
        foreach ($registros as $vinculo) {
            if (!array_intersect(comum::ids_array($vinculo->turmaids), $turmas) || (int) $vinculo->perfilid <= 0) {
                continue;
            }
            $perfisporcurso[(int) $vinculo->cursoid][(int) $vinculo->perfilid] = (int) $vinculo->perfilid;
        }
        $registros->close();

        $perfilids = [];
        foreach ($perfisporcurso as $ids) {
            $perfilids += $ids;
        }
        $perfis = $perfilids
            ? $DB->get_records_list(competencias::TABELA_PERFIL, 'id', array_values($perfilids), 'title ASC',
                'id, title, sigla, description, competenciaids')
            : [];
        $competenciaids = [];
        foreach ($perfis as $perfil) {
            foreach (comum::ids_array($perfil->competenciaids) as $id) {
                $competenciaids[$id] = $id;
            }
        }
        $competencias = $competenciaids
            ? $DB->get_records_list(competencias::TABELA_COMPETENCIA, 'id', array_values($competenciaids), 'title ASC',
                'id, title, description')
            : [];

        // Competências de cada conteúdo curricular do plano (`_elemento.competenciaids`),
        // lidas numa consulta só. O plano mostra, em cada conteúdo, só as que
        // também estão no perfil por competências do curso.
        $conteudoids = [];
        foreach ($cursos as $curso) {
            foreach ($curso['unidades'] as $unidade) {
                foreach ($unidade['ementas'] as $ementa) {
                    foreach ($ementa['conteudos'] as $conteudo) {
                        $conteudoids[(int) $conteudo['id']] = (int) $conteudo['id'];
                    }
                }
            }
        }
        $competenciasdoconteudo = [];
        if ($conteudoids) {
            foreach (
                $DB->get_records_list('local_gestaoacademica_unidade_curricular_elemento', 'id',
                    array_values($conteudoids), '', 'id, competenciaids') as $elemento
            ) {
                $competenciasdoconteudo[(int) $elemento->id] = comum::ids_array($elemento->competenciaids);
            }
        }

        $saida = [];
        foreach ($cursos as $curso) {
            $cursoid = (int) $curso['id'];
            // Competências do(s) perfil(is) do curso: o recorte das competências
            // mostradas nos conteúdos.
            $doperfil = [];
            foreach ($perfisporcurso[$cursoid] ?? [] as $perfilid) {
                foreach (isset($perfis[$perfilid]) ? comum::ids_array($perfis[$perfilid]->competenciaids) : [] as $id) {
                    $doperfil[$id] = true;
                }
            }
            $competenciasdoplano = static function (int $conteudoid) use ($competenciasdoconteudo, $doperfil, $competencias): array {
                $itens = [];
                foreach ($competenciasdoconteudo[$conteudoid] ?? [] as $id) {
                    if (isset($doperfil[$id], $competencias[$id])) {
                        $itens[] = ['id' => (int) $id, 'titulo' => (string) $competencias[$id]->title];
                    }
                }
                usort($itens, static fn(array $a, array $b): int => strcmp($a['titulo'], $b['titulo']));
                return $itens;
            };
            // Progresso de cada competência: os conteúdos curriculares distintos do
            // plano que têm a competência, e quantos deles estão concluídos (a
            // situação do Relatório discente). O mesmo conteúdo em duas ementas
            // conta uma vez.
            $porcompetencia = [];
            $vistos = [];
            foreach ($curso['unidades'] as $unidade) {
                foreach ($unidade['ementas'] as $ementa) {
                    foreach ($ementa['conteudos'] as $conteudo) {
                        $conteudoid = (int) $conteudo['id'];
                        if (isset($vistos[$conteudoid])) {
                            continue;
                        }
                        $vistos[$conteudoid] = true;
                        $concluido = $conteudo['situacao'] === historico_discente::STATUS_CONCLUIDO;
                        foreach ($competenciasdoconteudo[$conteudoid] ?? [] as $id) {
                            $porcompetencia[$id]['total'] = ($porcompetencia[$id]['total'] ?? 0) + 1;
                            $porcompetencia[$id]['concluidos'] = ($porcompetencia[$id]['concluidos'] ?? 0)
                                + ($concluido ? 1 : 0);
                        }
                    }
                }
            }
            $listaperfis = [];
            foreach ($perfisporcurso[$cursoid] ?? [] as $perfilid) {
                if (!isset($perfis[$perfilid])) {
                    continue;
                }
                $perfil = $perfis[$perfilid];
                $itens = [];
                foreach (comum::ids_array($perfil->competenciaids) as $id) {
                    if (isset($competencias[$id])) {
                        $total = (int) ($porcompetencia[$id]['total'] ?? 0);
                        $concluidos = (int) ($porcompetencia[$id]['concluidos'] ?? 0);
                        $itens[] = [
                            'id' => (int) $id,
                            'titulo' => (string) $competencias[$id]->title,
                            'descricao' => (string) ($competencias[$id]->description ?? ''),
                            // Sem conteúdo no plano o percentual é nulo (não 0%):
                            // nada a concluir não é o mesmo que nada concluído.
                            'conteudos' => $total,
                            'concluidos' => $concluidos,
                            'percentual' => $total > 0 ? (int) round($concluidos * 100 / $total) : null,
                        ];
                    }
                }
                $listaperfis[] = [
                    'id' => (int) $perfil->id,
                    'titulo' => (string) $perfil->title,
                    'sigla' => (string) ($perfil->sigla ?? ''),
                    'descricao' => (string) ($perfil->description ?? ''),
                    'competencias' => $itens,
                ];
            }
            $saida[] = [
                'curso' => [
                    'id' => $cursoid,
                    'titulo' => (string) $curso['nome'],
                    'situacao' => (string) $curso['situacao'],
                ],
                'perfis' => $listaperfis,
                'unidades' => array_map(fn(array $unidade): array => [
                    'id' => (int) $unidade['id'],
                    'titulo' => (string) $unidade['nome'],
                    'sigla' => (string) $unidade['codigo'],
                    'descricao' => (string) $unidade['descricao'],
                    'tipo' => (string) $unidade['tipo'],
                    'modulo' => (string) $unidade['modulo'],
                    'periodo' => (string) $unidade['periodo'],
                    'cargahoraria' => (float) $unidade['cargahoraria'],
                    'situacao' => (string) $unidade['situacao'],
                    'ementas' => array_map(fn(array $ementa): array => [
                        'id' => (int) $ementa['id'],
                        'titulo' => (string) $ementa['nome'],
                        'descricao' => (string) $ementa['descricao'],
                        'situacao' => (string) $ementa['situacao'],
                        'conteudos' => array_map(fn(array $conteudo): array => [
                            'id' => (int) $conteudo['id'],
                            'titulo' => (string) $conteudo['nome'],
                            'descricao' => (string) $conteudo['descricao'],
                            'teoria' => (bool) $conteudo['teoria'],
                            'pratica' => (bool) $conteudo['pratica'],
                            'situacao' => (string) $conteudo['situacao'],
                            // Só as competências do conteúdo que estão no perfil do curso.
                            'competencias' => $competenciasdoplano((int) $conteudo['id']),
                        ], $ementa['conteudos']),
                    ], $unidade['ementas']),
                ], $curso['unidades']),
                'resumo' => self::resumo($curso['unidades']),
            ];
        }
        return $saida;
    }

    /**
     * Contagem por situação das unidades, ementas e conteúdos do plano.
     *
     * @param array $unidades unidades de {@see historico_discente::cursos_das_turmas()}
     * @return array<string, array<string, int>>
     */
    private static function resumo(array $unidades): array {
        $vazio = array_fill_keys(historico_discente::STATUS_VALIDOS, 0) + ['total' => 0];
        $resumo = ['unidades' => $vazio, 'ementas' => $vazio, 'conteudos' => $vazio];
        $conteudosvistos = [];
        foreach ($unidades as $unidade) {
            $resumo['unidades'][$unidade['situacao']] = ($resumo['unidades'][$unidade['situacao']] ?? 0) + 1;
            $resumo['unidades']['total']++;
            foreach ($unidade['ementas'] as $ementa) {
                $resumo['ementas'][$ementa['situacao']] = ($resumo['ementas'][$ementa['situacao']] ?? 0) + 1;
                $resumo['ementas']['total']++;
                foreach ($ementa['conteudos'] as $conteudo) {
                    // O mesmo conteúdo pode estar em duas ementas: conta uma vez.
                    if (isset($conteudosvistos[$conteudo['id']])) {
                        continue;
                    }
                    $conteudosvistos[$conteudo['id']] = true;
                    $resumo['conteudos'][$conteudo['situacao']] = ($resumo['conteudos'][$conteudo['situacao']] ?? 0) + 1;
                    $resumo['conteudos']['total']++;
                }
            }
        }
        return $resumo;
    }

    /** Tabela da relação tópico × evento do plano (metodologias, ementas e conteúdos por evento). */
    public const TABELA_EVENTO = 'local_gestaoacademica_plano_evento';

    /** Entidade da trilha de auditoria das gravações do plano. */
    public const ENTIDADE = 'plano_evento';

    /**
     * O usuário edita o plano da unidade e executa a situação dos discentes?
     *
     * Gestão (manage) em qualquer unidade; o docente só nas unidades didáticas da
     * sua designação em vigor ({@see docencias::unidades_em_vigor()}).
     *
     * @param int $unidadeid
     * @param int $userid
     * @return bool
     */
    public static function pode_editar_unidade(int $unidadeid, int $userid): bool {
        if ($unidadeid <= 0 || $userid <= 0) {
            return false;
        }
        if (\local_gestaoacademica\local\capabilities::can_manage()) {
            return true;
        }
        return in_array($unidadeid, docencias::unidades_em_vigor($userid), true);
    }

    /**
     * Vínculos do curso acadêmico: turmas e currículos de `_curso_vinculo`.
     *
     * @param int $cursoid
     * @return array{turmas: int[], curriculos: int[]}
     */
    private static function vinculos_do_curso(int $cursoid): array {
        global $DB;
        $turmas = [];
        $curriculos = [];
        foreach ($DB->get_records('local_gestaoacademica_curso_vinculo', ['cursoid' => $cursoid], 'id',
                'id, curriculoid, turmaids') as $vinculo) {
            foreach (comum::ids_array($vinculo->turmaids) as $id) {
                $turmas[$id] = $id;
            }
            if ((int) $vinculo->curriculoid > 0) {
                $curriculos[(int) $vinculo->curriculoid] = (int) $vinculo->curriculoid;
            }
        }
        return ['turmas' => array_values($turmas), 'curriculos' => array_values($curriculos)];
    }

    /**
     * Unidades didáticas do currículo do curso, na ordem do currículo.
     *
     * @param int $cursoid
     * @return array[] id, titulo, sigla, tipo, modulo, periodo
     */
    private static function unidades_do_curso(int $cursoid): array {
        $unidades = [];
        foreach (self::vinculos_do_curso($cursoid)['curriculos'] as $curriculoid) {
            foreach (historico_discente::unidades_do_curriculo($curriculoid) as $unidade) {
                $unidades[(int) $unidade['id']] ??= [
                    'id' => (int) $unidade['id'],
                    'titulo' => (string) $unidade['nome'],
                    'sigla' => (string) $unidade['codigo'],
                    'tipo' => (string) ($unidade['tipo'] ?? ''),
                    'modulo' => (string) ($unidade['modulo'] ?? ''),
                    'periodo' => (string) ($unidade['periodo'] ?? ''),
                ];
            }
        }
        return array_values($unidades);
    }

    /**
     * Cursos acadêmicos que o usuário abre no plano.
     *
     * A gestão vê todos os cursos com vínculo; o docente, os cursos cujo currículo
     * tem unidade da sua designação em vigor (edita só essas unidades); o discente,
     * os cursos da sua turma (só a visualização do próprio plano).
     *
     * @param int $userid
     * @return array[] id, titulo, sigla, editor (o usuário edita alguma unidade), discente
     */
    public static function cursos(int $userid): array {
        global $DB;
        $gestor = \local_gestaoacademica\local\capabilities::can_manage();
        $docencia = $gestor ? [] : docencias::unidades_em_vigor($userid);
        $turmasdousuario = gestor::turmas_do_usuario($userid);
        $ids = [];
        foreach ($DB->get_records('local_gestaoacademica_curso_vinculo', null, 'id', 'id, cursoid, turmaids') as $vinculo) {
            $cursoid = (int) $vinculo->cursoid;
            if ($cursoid <= 0) {
                continue;
            }
            $discente = (bool) array_intersect(comum::ids_array($vinculo->turmaids), $turmasdousuario);
            $ids[$cursoid] = [
                'editor' => ($ids[$cursoid]['editor'] ?? false) || $gestor,
                'discente' => ($ids[$cursoid]['discente'] ?? false) || $discente,
            ];
        }
        if (!$gestor && $docencia) {
            foreach (array_keys($ids) as $cursoid) {
                $unidadeids = array_column(self::unidades_do_curso($cursoid), 'id');
                if (array_intersect($unidadeids, $docencia)) {
                    $ids[$cursoid]['editor'] = true;
                }
            }
        }
        $ids = array_filter($ids, static fn(array $f): bool => $f['editor'] || $f['discente']);
        if (!$ids) {
            return [];
        }
        $saida = [];
        foreach ($DB->get_records_list('local_gestaoacademica_curso', 'id', array_keys($ids), 'title ASC',
                'id, title, sigla') as $curso) {
            $saida[] = [
                'id' => (int) $curso->id,
                'titulo' => (string) $curso->title,
                'sigla' => (string) ($curso->sigla ?? ''),
                'editor' => $ids[(int) $curso->id]['editor'],
                'discente' => $ids[(int) $curso->id]['discente'],
            ];
        }
        return $saida;
    }

    /**
     * Unidades didáticas do curso para o usuário, com o que ele pode fazer em cada uma.
     *
     * @param int $cursoid
     * @param int $userid
     * @return array[] id, titulo, sigla, tipo, modulo, periodo, podeeditar
     */
    public static function unidades(int $cursoid, int $userid): array {
        $curso = self::acesso_ao_curso($cursoid, $userid);
        $saida = [];
        foreach (self::unidades_do_curso($cursoid) as $unidade) {
            $unidade['podeeditar'] = self::pode_editar_unidade($unidade['id'], $userid);
            // O discente vê todas as unidades do próprio plano; o docente que não é
            // discente do curso vê só as unidades que edita.
            if ($unidade['podeeditar'] || $curso['discente']) {
                $saida[] = $unidade;
            }
        }
        return $saida;
    }

    /**
     * O usuário abre o curso no plano? Devolve o que ele é no curso.
     *
     * @param int $cursoid
     * @param int $userid
     * @return array editor e discente
     */
    private static function acesso_ao_curso(int $cursoid, int $userid): array {
        foreach (self::cursos($userid) as $curso) {
            if ($curso['id'] === $cursoid) {
                return $curso;
            }
        }
        throw new \moodle_exception('erro_plano_sem_acesso', 'local_gestaoacademica');
    }

    /**
     * Vínculos da unidade no currículo do curso (avaliações e cursos do Moodle).
     *
     * @param int $cursoid
     * @param int $unidadeid
     * @return \stdClass[] linhas de `_curriculo_vinculo`
     */
    private static function vinculos_da_unidade(int $cursoid, int $unidadeid): array {
        global $DB;
        $curriculos = self::vinculos_do_curso($cursoid)['curriculos'];
        if (!$curriculos) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($curriculos, SQL_PARAMS_NAMED, 'pcur');
        $params['unidade'] = $unidadeid;
        return $DB->get_records_select(curriculos::TABELA_VINCULO, "curriculoid $insql AND unidadecurricularid = :unidade",
            $params, 'sortorder ASC, id ASC', 'id, curriculoid, courseids, ordemementas');
    }

    /**
     * Tópicos dos cursos do Moodle vinculados à unidade no currículo do curso.
     *
     * @param int[] $courseids
     * @return array[] courseid, curso, sectionid, numero, nome
     */
    private static function topicos(array $courseids): array {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/lib.php');
        $saida = [];
        foreach ($courseids as $courseid) {
            $course = $DB->get_record('course', ['id' => $courseid], 'id, fullname, format');
            if (!$course) {
                continue;
            }
            $formato = course_get_format($course);
            foreach ($DB->get_records('course_sections', ['course' => $courseid], 'section ASC', 'id, section, name, course') as $secao) {
                $saida[] = [
                    'courseid' => (int) $courseid,
                    'curso' => format_string((string) $course->fullname),
                    'sectionid' => (int) $secao->id,
                    'numero' => (int) $secao->section,
                    'nome' => (string) $formato->get_section_name($secao),
                ];
            }
        }
        return $saida;
    }

    /**
     * Eventos da programação da unidade didática no curso acadêmico.
     *
     * Entra o evento que tem a unidade em `unidadeids` e cujo curso acadêmico (o do
     * evento, senão o da agenda) é o do plano — ou que não tem curso nenhum.
     *
     * @param int $cursoid
     * @param int $unidadeid
     * @return array[] id, nome, data, starttime, endtime, agenda
     */
    private static function eventos_da_unidade(int $cursoid, int $unidadeid): array {
        global $DB;
        $sql = "SELECT e.id, e.name, e.starttime, e.endtime, e.unidadeids, e.cursoid, d.data,
                       a.title AS agenda, a.cursoid AS agendacursoid
                  FROM {local_gestaoacademica_programacao_evento} e
                  JOIN {local_gestaoacademica_programacao_dia} d ON d.id = e.diaid
                  JOIN {local_gestaoacademica_programacao} p ON p.id = d.programacaoid
                  JOIN {local_gestaoacademica_agenda} a ON a.id = p.agendaid
                 WHERE a.arquivado = 0 AND " . $DB->sql_like('e.unidadeids', ':padrao') . "
              ORDER BY d.data ASC, e.starttime ASC, e.sortorder ASC, e.id ASC";
        $saida = [];
        foreach ($DB->get_records_sql($sql, ['padrao' => '%' . $unidadeid . '%']) as $evento) {
            if (!in_array($unidadeid, comum::ids_array($evento->unidadeids), true)) {
                continue;
            }
            $cursodoevento = (int) $evento->cursoid ?: (int) $evento->agendacursoid;
            if ($cursodoevento > 0 && $cursodoevento !== $cursoid) {
                continue;
            }
            $saida[] = [
                'id' => (int) $evento->id,
                'nome' => (string) $evento->name,
                'data' => (int) $evento->data,
                'starttime' => (string) $evento->starttime,
                'endtime' => (string) $evento->endtime,
                'agenda' => (string) $evento->agenda,
            ];
        }
        return $saida;
    }

    /**
     * Plano de aprendizagem de uma unidade didática do curso acadêmico.
     *
     * A estrutura (tópicos, eventos, metodologias, ementas e conteúdos) é do curso
     * e da unidade, a mesma para todos os discentes da turma; a situação é a do
     * discente escolhido (`_historico_status`, a do Relatório discente). O discente
     * só abre o próprio plano, sem as opções de edição.
     *
     * @param int $cursoid
     * @param int $unidadeid
     * @param int $discenteid discente da situação (0 = sem situação)
     * @param int $userid usuário da sessão
     * @return array
     */
    public static function plano(int $cursoid, int $unidadeid, int $discenteid, int $userid): array {
        global $DB;
        $curso = self::acesso_ao_curso($cursoid, $userid);
        $podeeditar = self::pode_editar_unidade($unidadeid, $userid);
        if (!$podeeditar) {
            // Sem edição, só o próprio plano do discente do curso.
            if (!$curso['discente']) {
                throw new \moodle_exception('erro_plano_sem_acesso', 'local_gestaoacademica');
            }
            $discenteid = $userid;
        }
        $vinculoscurso = self::vinculos_do_curso($cursoid);
        $discentes = gestor::participantes_das_turmas($vinculoscurso['turmas']);
        if ($discenteid > 0 && !in_array($discenteid, $discentes, true)) {
            throw new \moodle_exception('erro_plano_discente_invalido', 'local_gestaoacademica');
        }

        // Ementas e conteúdos da unidade (ordem do currículo), com a situação do
        // discente: a montagem única do Relatório discente.
        $situacoes = $discenteid > 0 ? historico_discente::situacoes_do_usuario($discenteid) : [];
        $unidade = null;
        foreach (historico_discente::cursos_das_turmas($discenteid, $vinculoscurso['turmas'], $situacoes) as $c) {
            if ((int) $c['id'] !== $cursoid) {
                continue;
            }
            foreach ($c['unidades'] as $u) {
                if ((int) $u['id'] === $unidadeid) {
                    $unidade = $u;
                }
            }
        }
        if ($unidade === null) {
            throw new \moodle_exception('erro_plano_unidade_invalida', 'local_gestaoacademica');
        }

        $vinculos = self::vinculos_da_unidade($cursoid, $unidadeid);
        $courseids = [];
        foreach ($vinculos as $vinculo) {
            foreach (comum::ids_array($vinculo->courseids) as $id) {
                $courseids[$id] = $id;
            }
        }
        $topicos = self::topicos(array_values($courseids));
        $eventos = self::eventos_da_unidade($cursoid, $unidadeid);
        $eventosvalidos = array_flip(array_column($eventos, 'id'));
        $secoesvalidas = array_flip(array_column($topicos, 'sectionid'));

        // Relações gravadas: só tópicos e eventos que ainda existem.
        $porsecao = [];
        $ementasnoplano = [];
        $conteudosnoplano = [];
        foreach ($DB->get_records(self::TABELA_EVENTO, ['cursoid' => $cursoid, 'unidadeid' => $unidadeid], 'id ASC') as $linha) {
            if (!isset($secoesvalidas[(int) $linha->sectionid], $eventosvalidos[(int) $linha->eventoid])) {
                continue;
            }
            $ementaids = comum::ids_array($linha->ementaids);
            $conteudoids = comum::ids_array($linha->conteudoids);
            $porsecao[(int) $linha->sectionid][] = [
                'eventoid' => (int) $linha->eventoid,
                'metodologiaids' => comum::ids_array($linha->metodologiaids),
                'ementaids' => $ementaids,
                'conteudoids' => $conteudoids,
            ];
            foreach ($ementaids as $id) {
                $ementasnoplano[$id] = true;
            }
            foreach ($conteudoids as $id) {
                $conteudosnoplano[$id] = true;
            }
        }
        foreach ($topicos as $i => $topico) {
            $topicos[$i]['eventos'] = $porsecao[$topico['sectionid']] ?? [];
        }

        // Competências de cada conteúdo curricular.
        $conteudoids = [];
        foreach ($unidade['ementas'] as $ementa) {
            foreach ($ementa['conteudos'] as $conteudo) {
                $conteudoids[(int) $conteudo['id']] = (int) $conteudo['id'];
            }
        }
        $competenciasdoconteudo = [];
        $competenciaids = [];
        if ($conteudoids) {
            foreach ($DB->get_records_list('local_gestaoacademica_unidade_curricular_elemento', 'id',
                    array_values($conteudoids), '', 'id, competenciaids') as $elemento) {
                $competenciasdoconteudo[(int) $elemento->id] = comum::ids_array($elemento->competenciaids);
                foreach ($competenciasdoconteudo[(int) $elemento->id] as $id) {
                    $competenciaids[$id] = $id;
                }
            }
        }
        $competencias = $competenciaids
            ? $DB->get_records_list(competencias::TABELA_COMPETENCIA, 'id', array_values($competenciaids), 'title ASC',
                'id, title, sigla, arquivado')
            : [];

        $ementas = [];
        foreach ($unidade['ementas'] as $ementa) {
            $ementas[] = [
                'id' => (int) $ementa['id'],
                'titulo' => (string) $ementa['nome'],
                'descricao' => (string) $ementa['descricao'],
                'situacao' => (string) $ementa['situacao'],
                'noplano' => isset($ementasnoplano[(int) $ementa['id']]),
                'conteudos' => array_map(static function (array $conteudo) use ($competenciasdoconteudo, $competencias,
                        $conteudosnoplano): array {
                    $itens = [];
                    foreach ($competenciasdoconteudo[(int) $conteudo['id']] ?? [] as $id) {
                        if (isset($competencias[$id]) && (int) $competencias[$id]->arquivado === 0) {
                            $itens[] = ['id' => (int) $id, 'titulo' => (string) $competencias[$id]->title,
                                'sigla' => (string) ($competencias[$id]->sigla ?? '')];
                        }
                    }
                    return [
                        'id' => (int) $conteudo['id'],
                        'titulo' => (string) $conteudo['nome'],
                        'descricao' => (string) $conteudo['descricao'],
                        'teoria' => (bool) $conteudo['teoria'],
                        'pratica' => (bool) $conteudo['pratica'],
                        'situacao' => (string) $conteudo['situacao'],
                        'noplano' => isset($conteudosnoplano[(int) $conteudo['id']]),
                        'competencias' => $itens,
                    ];
                }, $ementa['conteudos']),
            ];
        }

        $metodologias = [];
        foreach ($DB->get_records(metodologias::TABELA, ['arquivado' => 0], 'title ASC', 'id, title, sigla') as $m) {
            $metodologias[] = ['id' => (int) $m->id, 'titulo' => (string) $m->title, 'sigla' => (string) ($m->sigla ?? '')];
        }

        $nomes = $podeeditar ? usuarios::por_ids($discentes) : [];
        return [
            'curso' => ['id' => $cursoid, 'editor' => $curso['editor'], 'discente' => $curso['discente']],
            'unidade' => [
                'id' => $unidadeid,
                'titulo' => (string) $unidade['nome'],
                'sigla' => (string) $unidade['codigo'],
                'tipo' => (string) $unidade['tipo'],
                'modulo' => (string) $unidade['modulo'],
                'periodo' => (string) $unidade['periodo'],
                'cargahoraria' => (float) $unidade['cargahoraria'],
                'situacao' => (string) $unidade['situacao'],
            ],
            'discenteid' => $discenteid,
            'discentes' => array_map(static fn(array $u): array => ['id' => (int) $u['id'], 'nome' => (string) $u['nome']],
                $nomes),
            'topicos' => $topicos,
            'eventos' => $eventos,
            'metodologias' => $metodologias,
            'ementas' => $ementas,
            'avaliacoes' => curriculos::avaliacoes_dos_vinculos(array_map(static fn(\stdClass $v): int => (int) $v->id,
                array_values($vinculos))),
            'podeeditar' => $podeeditar,
        ];
    }

    /**
     * Grava os eventos de um tópico do plano (com as metodologias, ementas e
     * conteúdos de cada evento), substituindo os do tópico.
     *
     * @param int $cursoid
     * @param int $unidadeid
     * @param int $sectionid tópico do curso do Moodle do vínculo da unidade
     * @param array $eventos [{eventoid, metodologiaids, ementaids, conteudoids}]
     * @param int $userid
     * @return int quantos eventos ficaram no tópico
     */
    public static function salvar_topico(int $cursoid, int $unidadeid, int $sectionid, array $eventos, int $userid): int {
        global $DB;
        self::acesso_ao_curso($cursoid, $userid);
        if (!self::pode_editar_unidade($unidadeid, $userid)) {
            throw new \moodle_exception('erro_plano_sem_acesso', 'local_gestaoacademica');
        }
        $plano = self::plano($cursoid, $unidadeid, 0, $userid);
        $topico = null;
        foreach ($plano['topicos'] as $t) {
            if ($t['sectionid'] === $sectionid) {
                $topico = $t;
            }
        }
        if ($topico === null) {
            throw new \moodle_exception('erro_plano_topico_invalido', 'local_gestaoacademica');
        }
        $eventosvalidos = array_flip(array_column($plano['eventos'], 'id'));
        $metodologiasvalidas = array_flip(array_column($plano['metodologias'], 'id'));
        $conteudosdaementa = [];
        foreach ($plano['ementas'] as $ementa) {
            $conteudosdaementa[$ementa['id']] = array_column($ementa['conteudos'], 'id');
        }

        $linhas = [];
        foreach ($eventos as $evento) {
            $eventoid = (int) ($evento['eventoid'] ?? 0);
            if (!isset($eventosvalidos[$eventoid])) {
                throw new \moodle_exception('erro_plano_evento_invalido', 'local_gestaoacademica');
            }
            $metodologiaids = comum::ids_array($evento['metodologiaids'] ?? []);
            foreach ($metodologiaids as $id) {
                if (!isset($metodologiasvalidas[$id])) {
                    throw new \moodle_exception('erro_plano_metodologia_invalida', 'local_gestaoacademica');
                }
            }
            $ementaids = comum::ids_array($evento['ementaids'] ?? []);
            $permitidos = [];
            foreach ($ementaids as $id) {
                if (!isset($conteudosdaementa[$id])) {
                    throw new \moodle_exception('erro_plano_ementa_invalida', 'local_gestaoacademica');
                }
                $permitidos = array_merge($permitidos, $conteudosdaementa[$id]);
            }
            // Os conteúdos do evento são das ementas escolhidas nele (sem ementa, sem conteúdo).
            $conteudoids = comum::ids_array($evento['conteudoids'] ?? []);
            foreach ($conteudoids as $id) {
                if (!in_array($id, $permitidos, true)) {
                    throw new \moodle_exception('erro_plano_conteudo_invalido', 'local_gestaoacademica');
                }
            }
            $linhas[$eventoid] = [$metodologiaids, $ementaids, $conteudoids];
        }

        $agora = time();
        $transacao = $DB->start_delegated_transaction();
        $DB->delete_records(self::TABELA_EVENTO, ['cursoid' => $cursoid, 'unidadeid' => $unidadeid, 'sectionid' => $sectionid]);
        foreach ($linhas as $eventoid => [$metodologiaids, $ementaids, $conteudoids]) {
            $DB->insert_record(self::TABELA_EVENTO, (object) [
                'cursoid' => $cursoid,
                'unidadeid' => $unidadeid,
                'courseid' => (int) $topico['courseid'],
                'sectionid' => $sectionid,
                'eventoid' => $eventoid,
                'metodologiaids' => json_encode($metodologiaids),
                'ementaids' => json_encode($ementaids),
                'conteudoids' => json_encode($conteudoids),
                'timecreated' => $agora,
                'timemodified' => $agora,
                'usermodified' => $userid,
            ]);
        }
        $transacao->allow_commit();
        return count($linhas);
    }

    /**
     * Grava a situação de um discente na unidade, numa ementa ou num conteúdo dela
     * (Execução do plano de aprendizagem): a mesma situação do Relatório discente.
     *
     * @param int $cursoid
     * @param int $unidadeid
     * @param int $discenteid discente da turma do curso
     * @param string $tiporef unidade, ementa ou conteudo
     * @param int $refid
     * @param string $status
     * @param int $userid quem altera
     * @return int id da linha de situação
     */
    public static function salvar_situacao(int $cursoid, int $unidadeid, int $discenteid, string $tiporef, int $refid,
            string $status, int $userid): int {
        if (!self::pode_editar_unidade($unidadeid, $userid)) {
            throw new \moodle_exception('erro_plano_sem_acesso', 'local_gestaoacademica');
        }
        $plano = self::plano($cursoid, $unidadeid, $discenteid, $userid);
        $validos = [historico_discente::TIPO_UNIDADE => [$unidadeid]];
        foreach ($plano['ementas'] as $ementa) {
            $validos[historico_discente::TIPO_EMENTA][] = $ementa['id'];
            foreach ($ementa['conteudos'] as $conteudo) {
                $validos[historico_discente::TIPO_CONTEUDO][] = $conteudo['id'];
            }
        }
        if ($discenteid <= 0 || !in_array($refid, $validos[$tiporef] ?? [], true)) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        return historico_discente::salvar_status($discenteid, $tiporef, $refid, $status, '', $userid);
    }

    /**
     * Situações dos discentes escolhidos na unidade, nas ementas e nos conteúdos.
     *
     * A execução em lote da tela mostra a mesma referência para **vários**
     * discentes de uma vez; `plano()` traz a situação de um só.
     *
     * @param int $cursoid
     * @param int $unidadeid
     * @param int[] $discentes discentes da turma do curso
     * @param int $userid
     * @return array discenteid → {unidade, ementas, conteudos}
     */
    public static function situacoes(int $cursoid, int $unidadeid, array $discentes, int $userid): array {
        $plano = self::plano($cursoid, $unidadeid, 0, $userid);
        if (!$plano['podeeditar']) {
            throw new \moodle_exception('erro_plano_sem_acesso', 'local_gestaoacademica');
        }
        $turma = array_map(static fn(array $d): int => (int) $d['id'], $plano['discentes']);
        $saida = [];
        foreach (comum::ids_array($discentes) as $discenteid) {
            if (!in_array($discenteid, $turma, true)) {
                throw new \moodle_exception('erro_plano_discente_invalido', 'local_gestaoacademica');
            }
            $situacoes = historico_discente::situacoes_do_usuario($discenteid);
            $ementas = [];
            $conteudos = [];
            foreach ($plano['ementas'] as $ementa) {
                $ementas[$ementa['id']] = $situacoes[historico_discente::TIPO_EMENTA][$ementa['id']]
                    ?? historico_discente::STATUS_NAO_CONCLUIDO;
                foreach ($ementa['conteudos'] as $conteudo) {
                    $conteudos[$conteudo['id']] = $situacoes[historico_discente::TIPO_CONTEUDO][$conteudo['id']]
                        ?? historico_discente::STATUS_NAO_CONCLUIDO;
                }
            }
            $saida[$discenteid] = [
                'unidade' => $situacoes[historico_discente::TIPO_UNIDADE][$unidadeid]
                    ?? historico_discente::STATUS_NAO_CONCLUIDO,
                'ementas' => $ementas,
                'conteudos' => $conteudos,
            ];
        }
        return $saida;
    }

    /**
     * Grava, numa transação, as situações escolhidas para os discentes da turma
     * (Execução em lote do plano de aprendizagem).
     *
     * Cada linha é (discente, referência, situação): o discente precisa ser da
     * turma do curso e a referência, da unidade. A API audita **uma** linha com a
     * lista de alterações — a ação do usuário é uma só (§10).
     *
     * @param int $cursoid
     * @param int $unidadeid
     * @param array $situacoes [{discenteid, tiporef, refid, status}]
     * @param int $userid
     * @return int quantas situações foram gravadas
     */
    public static function salvar_situacoes(int $cursoid, int $unidadeid, array $situacoes, int $userid): int {
        global $DB;

        if (!self::pode_editar_unidade($unidadeid, $userid)) {
            throw new \moodle_exception('erro_plano_sem_acesso', 'local_gestaoacademica');
        }
        $plano = self::plano($cursoid, $unidadeid, 0, $userid);
        $turma = array_map(static fn(array $d): int => (int) $d['id'], $plano['discentes']);
        $validos = [historico_discente::TIPO_UNIDADE => [$unidadeid]];
        foreach ($plano['ementas'] as $ementa) {
            $validos[historico_discente::TIPO_EMENTA][] = $ementa['id'];
            foreach ($ementa['conteudos'] as $conteudo) {
                $validos[historico_discente::TIPO_CONTEUDO][] = $conteudo['id'];
            }
        }

        // A mesma referência do mesmo discente entra uma vez só, com a última
        // situação enviada (o cliente não manda a lista em duplicidade).
        $linhas = [];
        foreach ($situacoes as $linha) {
            if (!is_array($linha)) {
                throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
            }
            $discenteid = (int) ($linha['discenteid'] ?? 0);
            $tiporef = (string) ($linha['tiporef'] ?? '');
            $refid = (int) ($linha['refid'] ?? 0);
            $status = (string) ($linha['status'] ?? '');
            if (!in_array($discenteid, $turma, true)
                    || !in_array($refid, $validos[$tiporef] ?? [], true)
                    || !in_array($status, historico_discente::STATUS_VALIDOS, true)) {
                throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
            }
            $linhas[$discenteid . ':' . $tiporef . ':' . $refid] = [$discenteid, $tiporef, $refid, $status];
        }
        if (!$linhas) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }

        $transacao = $DB->start_delegated_transaction();
        foreach ($linhas as [$discenteid, $tiporef, $refid, $status]) {
            historico_discente::salvar_status($discenteid, $tiporef, $refid, $status, '', $userid);
        }
        $transacao->allow_commit();

        return count($linhas);
    }

    /**
     * Grava as avaliações de um vínculo da unidade no currículo do curso, pela
     * porta compartilhada do currículo ({@see curriculos::salvar_avaliacoes_de_vinculo()},
     * que valida, reconcilia e audita).
     *
     * @param int $cursoid
     * @param int $unidadeid
     * @param int $vinculoid vínculo da unidade no currículo do curso
     * @param array $avaliacoes id (0 = nova), sigla, avaliacaotipoid, ementaids, quizids
     * @param int $userid
     * @return int total de avaliações do vínculo
     */
    public static function salvar_avaliacoes(int $cursoid, int $unidadeid, int $vinculoid, array $avaliacoes,
            int $userid): int {
        self::acesso_ao_curso($cursoid, $userid);
        if (!self::pode_editar_unidade($unidadeid, $userid)) {
            throw new \moodle_exception('erro_plano_sem_acesso', 'local_gestaoacademica');
        }
        $vinculos = array_map(static fn(\stdClass $v): int => (int) $v->id,
            array_values(self::vinculos_da_unidade($cursoid, $unidadeid)));
        if (!in_array($vinculoid, $vinculos, true)) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        return curriculos::salvar_avaliacoes_de_vinculo($vinculoid, $avaliacoes, $userid, 'pelo Plano de aprendizagem');
    }

    /**
     * Cascata: um tópico excluído do curso do Moodle sai do plano.
     *
     * @param int $sectionid
     */
    public static function remover_topico(int $sectionid): void {
        global $DB;
        $DB->delete_records(self::TABELA_EVENTO, ['sectionid' => $sectionid]);
    }
}
