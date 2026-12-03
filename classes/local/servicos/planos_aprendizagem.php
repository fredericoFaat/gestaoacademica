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
 * Cronograma de aprendizagem do discente (serviço da Gestão, somente leitura).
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
     * Versão do plano de uma unidade no curso: a consulta leve que deixa a tela reativa.
     *
     * Muda quando o cronograma de aprendizagem da turma (`_plano_evento`), os registros do Diário de
     * aprendizagem nos eventos do plano (`_plano_discente_evento`) ou as situações
     * dos discentes (`_historico_status`, gravadas também pelo diário) mudam: entram a
     * contagem, o maior `timemodified` e o maior id de cada tabela, então criar,
     * alterar e apagar mudam o valor. O discente (quem não edita a unidade) só pesa os
     * próprios registros, como no `plano()`. A tela só relê o plano quando ela muda.
     *
     * @param int $cursoid
     * @param int $unidadeid
     * @param int $userid usuário da sessão
     * @return string
     */
    public static function versao(int $cursoid, int $unidadeid, int $userid): string {
        global $DB;
        $curso = self::acesso_ao_curso($cursoid, $userid);
        $podeeditar = self::pode_editar_unidade($unidadeid, $userid);
        if (!$podeeditar && !$curso['discente']) {
            throw new \moodle_exception('erro_plano_sem_acesso', 'local_gestaoacademica');
        }
        $partes = [];
        $plano = $DB->get_record_sql('SELECT COUNT(1) AS n, MAX(timemodified) AS t, MAX(id) AS i
            FROM {' . self::TABELA_EVENTO . '} WHERE cursoid = :c AND unidadeid = :u',
            ['c' => $cursoid, 'u' => $unidadeid]);
        $partes[] = $plano->n . ':' . (int) $plano->t . ':' . (int) $plano->i;

        $eventoids = array_map('intval', $DB->get_fieldset_select(self::TABELA_EVENTO, 'DISTINCT eventoid',
            'cursoid = :c AND unidadeid = :u', ['c' => $cursoid, 'u' => $unidadeid]));
        if ($eventoids) {
            [$ine, $pe] = $DB->get_in_or_equal($eventoids, SQL_PARAMS_NAMED, 'pve');
            $filtro = '';
            if (!$podeeditar) {
                $filtro = ' AND userid = :uid';
                $pe['uid'] = $userid;
            }
            $diario = $DB->get_record_sql('SELECT COUNT(1) AS n, MAX(timemodified) AS t, MAX(id) AS i
                FROM {' . diarios::TABELA . "} WHERE eventoid $ine" . $filtro, $pe);
            $partes[] = $diario->n . ':' . (int) $diario->t . ':' . (int) $diario->i;
        }

        $discentes = $podeeditar
            ? gestor::participantes_das_turmas(self::vinculos_do_curso($cursoid)['turmas'])
            : [$userid];
        if ($discentes) {
            [$inu, $pu] = $DB->get_in_or_equal($discentes, SQL_PARAMS_NAMED, 'pvu');
            $situacoes = $DB->get_record_sql('SELECT COUNT(1) AS n, MAX(timemodified) AS t, MAX(id) AS i
                FROM {' . historico_discente::TABELA . "} WHERE userid $inu", $pu);
            $partes[] = $situacoes->n . ':' . (int) $situacoes->t . ':' . (int) $situacoes->i;
        }

        // Eventos da programação que carregam avaliações da unidade no plano: alterar
        // a data/horário do evento na programação muda a marca no calendário.
        $avev = $DB->get_record_sql('SELECT COUNT(1) AS n, MAX(e.timemodified) AS t, MAX(e.id) AS i
            FROM {' . programacao::TABELA_EVENTO . '} e
            JOIN {' . self::TABELA_EVENTO . '} pe ON pe.eventoid = e.id
            WHERE pe.cursoid = :c AND pe.unidadeid = :u AND pe.avaliacaoid > 0',
            ['c' => $cursoid, 'u' => $unidadeid]);
        $partes[] = $avev->n . ':' . (int) $avev->t . ':' . (int) $avev->i;
        return sha1(implode('|', $partes));
    }

    /**
     * Cronogramas de aprendizagem do usuário, um por curso acadêmico.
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

        // Competências de cada conteúdo curricular do plano — as herdadas dos
        // contextos ocupacionais do conteúdo (`_elemento.contextoids`), lidas numa consulta só. O plano mostra, em cada conteúdo, só as que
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
            $competenciasdoconteudo = unidades::competencias_dos_conteudos(
                $DB->get_records_list('local_gestaoacademica_unidade_curricular_elemento', 'id',
                    array_values($conteudoids), '', 'id, contextoids'));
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
    /** Tabela do bloqueio da Edição do cronograma pelo docente (curso × unidade). */
    public const TABELA_BLOQUEIO = 'local_gestaoacademica_plano_bloqueio';

    /**
     * A Edição do cronograma do curso × unidade está bloqueada para o docente.
     *
     * @param int $cursoid
     * @param int $unidadeid
     * @return bool
     */
    public static function edicao_bloqueada(int $cursoid, int $unidadeid): bool {
        global $DB;
        return $DB->record_exists(self::TABELA_BLOQUEIO, ['cursoid' => $cursoid, 'unidadeid' => $unidadeid]);
    }

    /**
     * Quem edita o **cronograma** (tópicos e avaliações da Edição): quem edita a unidade e,
     * com o bloqueio ligado, só a gestão. As observações e fatos do discente (na
     * Visualização) continuam com {@see pode_editar_unidade()}.
     *
     * @param int $cursoid
     * @param int $unidadeid
     * @param int $userid
     * @return bool
     */
    public static function pode_editar_cronograma(int $cursoid, int $unidadeid, int $userid): bool {
        if (!self::pode_editar_unidade($unidadeid, $userid)) {
            return false;
        }
        return \local_gestaoacademica\local\capabilities::can_manage() || !self::edicao_bloqueada($cursoid, $unidadeid);
    }

    /**
     * Liga ou desliga o bloqueio da Edição pelo docente (só a gestão; conferido na API).
     *
     * @param int $cursoid
     * @param int $unidadeid
     * @param bool $bloquear
     * @param int $userid
     * @return bool o estado gravado
     */
    public static function bloquear_edicao(int $cursoid, int $unidadeid, bool $bloquear, int $userid): bool {
        global $DB;
        self::acesso_ao_curso($cursoid, $userid);
        if ($cursoid <= 0 || $unidadeid <= 0
                || !$DB->record_exists('local_gestaoacademica_unidade_curricular', ['id' => $unidadeid])) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $chave = ['cursoid' => $cursoid, 'unidadeid' => $unidadeid];
        if (!$bloquear) {
            $DB->delete_records(self::TABELA_BLOQUEIO, $chave);
            return false;
        }
        if (!$DB->record_exists(self::TABELA_BLOQUEIO, $chave)) {
            $DB->insert_record(self::TABELA_BLOQUEIO, (object) ($chave + ['timecreated' => time(),
                'usermodified' => $userid]));
        }
        return true;
    }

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
    public static function vinculos_do_curso(int $cursoid): array {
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
    private static function eventos_da_unidade(int $cursoid, int $unidadeid, array $extras = []): array {
        global $DB;
        // Os eventos da unidade e, em `$extras`, os reprogramados para ela por uma
        // lista de presença (a unidade original deles é outra).
        $extras = comum::ids_array($extras);
        $params = ['padrao' => '%' . $unidadeid . '%'];
        $comextras = '';
        if ($extras) {
            [$inx, $px] = $DB->get_in_or_equal($extras, SQL_PARAMS_NAMED, 'eux');
            $comextras = " OR e.id $inx";
            $params += $px;
        }
        $sql = "SELECT e.id, e.name, e.starttime, e.endtime, e.unidadeids, e.subturmaids, e.cursoid, d.data,
                       a.title AS agenda, a.cursoid AS agendacursoid
                  FROM {local_gestaoacademica_programacao_evento} e
                  JOIN {local_gestaoacademica_programacao_dia} d ON d.id = e.diaid
                  JOIN {local_gestaoacademica_programacao} p ON p.id = d.programacaoid
                  JOIN {local_gestaoacademica_agenda} a ON a.id = p.agendaid
                 WHERE a.arquivado = 0 AND (" . $DB->sql_like('e.unidadeids', ':padrao') . $comextras . ")
              ORDER BY d.data ASC, e.starttime ASC, e.sortorder ASC, e.id ASC";
        $saida = [];
        foreach ($DB->get_records_sql($sql, $params) as $evento) {
            if (!in_array((int) $evento->id, $extras, true)
                    && !in_array($unidadeid, comum::ids_array($evento->unidadeids), true)) {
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
                // Data do calendário no fuso do site: o dia é a meia-noite do site, e
                // o navegador em outro fuso (UTC−3) o leria como o dia anterior.
                'datacalendario' => date('Y-m-d', (int) $evento->data),
                'starttime' => (string) $evento->starttime,
                'endtime' => (string) $evento->endtime,
                'agenda' => (string) $evento->agenda,
                'subturmaids' => comum::ids_array(json_decode((string) ($evento->subturmaids ?? ''), true)),
                'unidadeids' => comum::ids_array($evento->unidadeids),
            ];
        }
        return $saida;
    }

    /**
     * Eventos reprogramados **para** a unidade pela lista de presença
     * (`_lista_presenca.reprogramacao` + `unidadereprogramadaid`).
     *
     * @param int $unidadeid
     * @return int[] eventoids
     */
    private static function eventos_reprogramados_para(int $unidadeid): array {
        global $DB;
        return array_map('intval', $DB->get_fieldset_sql(
            "SELECT DISTINCT le.eventoid
               FROM {" . listas_presenca::TABELA_EVENTO . "} le
               JOIN {" . listas_presenca::TABELA_LISTA . "} l ON l.id = le.listaid
              WHERE l.reprogramacao = 1 AND l.unidadereprogramadaid = :u",
            ['u' => $unidadeid]
        ));
    }

    /**
     * Cronograma de aprendizagem de uma unidade didática do curso acadêmico.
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
            // Sem edição, só o próprio cronograma de aprendizagem do discente do curso.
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
        $unidadesdocurso = [];
        foreach (historico_discente::cursos_das_turmas($discenteid, $vinculoscurso['turmas'], $situacoes) as $c) {
            if ((int) $c['id'] !== $cursoid) {
                continue;
            }
            foreach ($c['unidades'] as $u) {
                // Todas as unidades do curso: a conclusão das competências do perfil.
                $unidadesdocurso[] = $u;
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
        // Reprogramação (lista de presença): o evento reprogramado **para** esta
        // unidade entra no plano dela; o reprogramado desta unidade para outra fica,
        // marcado com a unidade de destino (`reprogramadopara`).
        $reprogramadosaqui = self::eventos_reprogramados_para($unidadeid);
        $eventos = self::eventos_da_unidade($cursoid, $unidadeid, $reprogramadosaqui);
        $destinos = diarios::reprogramadas(array_column($eventos, 'id'));
        $nomesunidade = [];
        $unidadesnomes = array_merge(array_merge([], ...array_values($destinos ?: [[]])),
            ...array_map(static fn(array $e): array => $e['unidadeids'], $eventos ?: [['unidadeids' => []]]));
        if ($unidadesnomes) {
            foreach ($DB->get_records_list('local_gestaoacademica_unidade_curricular', 'id',
                    array_values(array_unique($unidadesnomes)), '', 'id, title, sigla') as $u) {
                $nomesunidade[(int) $u->id] = $u->sigla ? $u->sigla . ' — ' . $u->title : (string) $u->title;
            }
        }
        $nomes = static fn(array $ids): array => array_values(array_filter(array_map(
            static fn(int $id): string => $nomesunidade[$id] ?? '', $ids)));
        // Listas de presença de cada evento (Instruções do dia). A coluna
        // `_lista_presenca.diario` saiu do schema com o diário de instrução: não filtrar por ela.
        $listasporevento = [];
        if ($eventos) {
            [$insql, $inparams] = $DB->get_in_or_equal(array_column($eventos, 'id'), SQL_PARAMS_NAMED);
            $listasporevento = $DB->get_records_sql_menu(
                "SELECT le.eventoid, COUNT(DISTINCT le.listaid)
                   FROM {" . listas_presenca::TABELA_EVENTO . "} le
                   JOIN {" . listas_presenca::TABELA_LISTA . "} l ON l.id = le.listaid
                  WHERE le.eventoid $insql
               GROUP BY le.eventoid", $inparams);
        }
        foreach ($eventos as $i => $evento) {
            $eventos[$i]['listaspresenca'] = (int) ($listasporevento[$evento['id']] ?? 0);
            $para = $destinos[$evento['id']] ?? [];
            $eventos[$i]['reprogramadopara'] = ($para && !in_array($unidadeid, $para, true)) ? $nomes($para) : [];
            $eventos[$i]['reprogramadode'] = (in_array($evento['id'], $reprogramadosaqui, true)
                && !in_array($unidadeid, $evento['unidadeids'], true)) ? $nomes($evento['unidadeids']) : [];
        }
        if (!$podeeditar) {
            // O discente só vê os eventos da **sua subturma**: o evento cujas
            // subturmas incluem uma das dele. O evento sem subturma é da turma
            // inteira do curso (a mesma regra dos discentes da lista de presença)
            // e continua visível. O recorte é aqui, no servidor: os tópicos, o
            // cronograma de aprendizagem do discente e as marcas "no plano" saem dos eventos filtrados.
            $minhas = listas_presenca::subturmas_do_usuario($userid);
            $eventos = array_values(array_filter($eventos, static fn(array $evento): bool =>
                !$evento['subturmaids'] || array_intersect($evento['subturmaids'], $minhas)));
        }
        $eventosvalidos = array_flip(array_column($eventos, 'id'));
        $secoesvalidas = array_flip(array_column($topicos, 'sectionid'));
        // Reprogramados para esta unidade ficam fora dos tópicos dela (fora da Edição).
        $foradostopicos = array_flip(array_column(array_filter($eventos,
            static fn(array $e): bool => !empty($e['reprogramadode'])), 'id'));

        // Relações gravadas: só tópicos e eventos que ainda existem.
        $porsecao = [];
        $ementasnoplano = [];
        $conteudosnoplano = [];
        foreach ($DB->get_records(self::TABELA_EVENTO, ['cursoid' => $cursoid, 'unidadeid' => $unidadeid], 'id ASC') as $linha) {
            if (!isset($secoesvalidas[(int) $linha->sectionid], $eventosvalidos[(int) $linha->eventoid])
                    || isset($foradostopicos[(int) $linha->eventoid])) {
                continue;
            }
            $ementaids = comum::ids_array($linha->ementaids);
            $conteudoids = comum::ids_array($linha->conteudoids);
            $porsecao[(int) $linha->sectionid][] = [
                'eventoid' => (int) $linha->eventoid,
                'metodologiaids' => comum::ids_array($linha->metodologiaids),
                'ementaids' => $ementaids,
                'conteudoids' => $conteudoids,
                'avaliacaoid' => (int) ($linha->avaliacaoid ?? 0),
            ];
            // Eventos distintos que trabalham cada ementa (como nos conteúdos).
            foreach ($ementaids as $id) {
                $ementasnoplano[$id][(int) $linha->eventoid] = true;
            }
            // Eventos distintos que trabalham cada conteúdo (o mesmo evento em dois
            // tópicos conta uma vez): a contagem de relacionamentos da tela.
            foreach ($conteudoids as $id) {
                $conteudosnoplano[$id][(int) $linha->eventoid] = true;
            }
        }
        // Cronograma de aprendizagem do discente em cada evento (Diário de aprendizagem):
        // observações, fatos observados, metodologias, ementas e conteúdos.
        $dodiscente = [];
        if ($discenteid > 0 && $eventosvalidos) {
            foreach (diarios::registros(['userid' => $discenteid, 'eventoids' => array_keys($eventosvalidos)]) as $registro) {
                $dodiscente[(int) $registro['eventoid']] = [
                    'observacao' => $registro['observacao'],
                    'fatolegendaids' => $registro['fatolegendaids'],
                    'fatos' => $registro['fatos'],
                    'metodologias' => $registro['metodologias'],
                    'ementas' => $registro['ementas'],
                    'conteudos' => $registro['conteudos'],
                    'registradopor' => $registro['registradopor'],
                    'timemodified' => (int) $registro['timemodified'],
                ];
            }
        }
        // Presença do discente escolhido (ou do próprio discente) em cada evento, pela
        // lista de presença: a tela informa quando ele estava ausente.
        $presencaem = ($discenteid > 0 && $eventosvalidos)
            ? self::presenca_nos_eventos(array_keys($eventosvalidos), $discenteid) : [];
        // Quantos discentes já têm o diário registrado em cada evento (visão de quem
        // edita, sem discente escolhido: o status "Diário de aprendizagem" da linha).
        $registrosporevento = ($podeeditar && $eventosvalidos)
            ? diarios::contagem_por_eventos(array_keys($eventosvalidos)) : [];
        foreach ($topicos as $i => $topico) {
            $topicos[$i]['eventos'] = array_map(static fn(array $evento): array => $evento + [
                'discente' => $dodiscente[$evento['eventoid']] ?? null,
                'presente' => ($presencaem[$evento['eventoid']] ?? '') === 'P',
                // 'P' presente, 'A' ausente, '' sem lista que o marque.
                'presenca' => $presencaem[$evento['eventoid']] ?? '',
                'registros' => (int) ($registrosporevento[$evento['eventoid']] ?? 0),
            ], $porsecao[$topico['sectionid']] ?? []);
        }
        // Eventos reprogramados para esta unidade que nenhum tópico dela trabalha: a
        // Visualização os mostra à parte (o cronograma de aprendizagem da turma deles é o da unidade original;
        // o que vale para o discente é o diário dele).
        $notopico = [];
        foreach ($porsecao as $linhas) {
            foreach ($linhas as $linha) {
                $notopico[$linha['eventoid']] = true;
            }
        }
        $reprogramados = [];
        foreach ($eventos as $evento) {
            if (!$evento['reprogramadode'] || isset($notopico[$evento['id']])) {
                continue;
            }
            $reprogramados[] = [
                'eventoid' => (int) $evento['id'],
                'metodologiaids' => [],
                'ementaids' => [],
                'conteudoids' => [],
                'discente' => $dodiscente[$evento['id']] ?? null,
                'presente' => ($presencaem[$evento['id']] ?? '') === 'P',
                'presenca' => $presencaem[$evento['id']] ?? '',
                'registros' => (int) ($registrosporevento[$evento['id']] ?? 0),
            ];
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
                    array_values($conteudoids), '', 'id, contextoids') as $elemento) {
                // Competências herdadas dos contextos ocupacionais do conteúdo.
                $competenciasdoconteudo[(int) $elemento->id] = unidades::competencias_dos_contextos(
                    comum::ids_array($elemento->contextoids ?? '[]'), $porcontexto ??= unidades::competencias_por_contexto());
                foreach ($competenciasdoconteudo[(int) $elemento->id] as $id) {
                    $competenciaids[$id] = $id;
                }
            }
        }
        $competencias = $competenciaids
            ? $DB->get_records_list(competencias::TABELA_COMPETENCIA, 'id', array_values($competenciaids), 'title ASC',
                'id, title, sigla, arquivado')
            : [];

        // Progresso do discente em cada conteúdo, pela mesma regra da situação
        // gravada (subturma, reprogramação e divergência do diário): a barra do
        // conteúdo na Visualização não diverge do anel da unidade.
        $progresso = $discenteid > 0 ? situacoes_academicas::progresso_conteudos($discenteid, $unidadeid) : [];

        // Nível de complexidade = posição no currículo (§16): as ementas e os conteúdos
        // de cada ementa já chegam na ordem do vínculo (`ordemementas`), então o nível é
        // a posição na lista, contada dentro da unidade (ementas) e da ementa (conteúdos).
        $ementas = [];
        foreach (array_values($unidade['ementas']) as $posicaoementa => $ementa) {
            $ementas[] = [
                'id' => (int) $ementa['id'],
                'nivel' => $posicaoementa + 1,
                'titulo' => (string) $ementa['nome'],
                'descricao' => (string) $ementa['descricao'],
                'situacao' => (string) $ementa['situacao'],
                'noplano' => isset($ementasnoplano[(int) $ementa['id']]),
                'eventos' => count($ementasnoplano[(int) $ementa['id']] ?? []),
                'conteudos' => array_map(static function (array $conteudo, int $posicao) use ($competenciasdoconteudo,
                        $competencias, $conteudosnoplano, $progresso, $discenteid): array {
                    $itens = [];
                    foreach ($competenciasdoconteudo[(int) $conteudo['id']] ?? [] as $id) {
                        if (isset($competencias[$id]) && (int) $competencias[$id]->arquivado === 0) {
                            $itens[] = ['id' => (int) $id, 'titulo' => (string) $competencias[$id]->title,
                                'sigla' => (string) ($competencias[$id]->sigla ?? '')];
                        }
                    }
                    return [
                        'id' => (int) $conteudo['id'],
                        'nivel' => $posicao + 1,
                        'titulo' => (string) $conteudo['nome'],
                        'descricao' => (string) $conteudo['descricao'],
                        'teoria' => (bool) $conteudo['teoria'],
                        'pratica' => (bool) $conteudo['pratica'],
                        'situacao' => (string) $conteudo['situacao'],
                        'noplano' => isset($conteudosnoplano[(int) $conteudo['id']]),
                        'eventos' => count($conteudosnoplano[(int) $conteudo['id']] ?? []),
                        // Só com discente: eventos que valem para ele e os com diário dele.
                        'progresso' => $discenteid > 0
                            ? ($progresso[(int) $conteudo['id']] ?? ['feitos' => 0, 'total' => 0]) : null,
                        'competencias' => $itens,
                    ];
                }, array_values($ementa['conteudos']), array_keys(array_values($ementa['conteudos']))),
            ];
        }

        $metodologias = [];
        foreach ($DB->get_records(metodologias::TABELA, ['arquivado' => 0], 'title ASC', 'id, title, sigla') as $m) {
            $metodologias[] = ['id' => (int) $m->id, 'titulo' => (string) $m->title, 'sigla' => (string) ($m->sigla ?? '')];
        }

        $avaliacoes = curriculos::avaliacoes_dos_vinculos(array_map(static fn(\stdClass $v): int => (int) $v->id,
            array_values($vinculos)));
        // Eventos do cronograma que contêm as avaliações da unidade (marca e data
        // das avaliações no calendário do plano).
        $avaliacaoids = [];
        foreach ($avaliacoes['vinculos'] as $vinculo) {
            foreach ($vinculo['avaliacoes'] as $avaliacao) {
                $avaliacaoids[(int) $avaliacao['id']] = (int) $avaliacao['id'];
            }
        }
        $avaliacaoeventos = [];
        if ($avaliacaoids) {
            [$inav, $avparams] = $DB->get_in_or_equal(array_values($avaliacaoids), SQL_PARAMS_NAMED, 'avev');
            $avparams['cursoid'] = $cursoid;
            $avparams['unidadeid'] = $unidadeid;
            $sqlav = "SELECT pe.id, pe.avaliacaoid, e.id AS eventoid, e.name, e.starttime, e.endtime,
                             e.subturmaids, e.cursoid, d.data, a.title AS agenda, a.cursoid AS agendacursoid
                        FROM {" . self::TABELA_EVENTO . "} pe
                        JOIN {course_sections} s ON s.id = pe.sectionid AND s.course = pe.courseid
                        JOIN {" . programacao::TABELA_EVENTO . "} e ON e.id = pe.eventoid
                        JOIN {" . programacao::TABELA_DIA . "} d ON d.id = e.diaid
                        JOIN {" . programacao::TABELA_PROGRAMACAO . "} p ON p.id = d.programacaoid
                        JOIN {" . programacao::TABELA_AGENDA . "} a ON a.id = p.agendaid
                       WHERE pe.cursoid = :cursoid AND pe.unidadeid = :unidadeid
                         AND pe.avaliacaoid $inav AND a.arquivado = 0
                    ORDER BY d.data ASC, e.starttime ASC, e.sortorder ASC, e.id ASC";
            $minhassubturmas = !$podeeditar ? listas_presenca::subturmas_do_usuario($userid) : [];
            $vistosav = [];
            foreach ($DB->get_records_sql($sqlav, $avparams) as $ev) {
                $cursodoevento = (int) $ev->cursoid ?: (int) $ev->agendacursoid;
                if ($cursodoevento > 0 && $cursodoevento !== $cursoid) {
                    continue;
                }
                $subturmaids = comum::ids_array(json_decode((string) ($ev->subturmaids ?? ''), true));
                if (!$podeeditar && $subturmaids && !array_intersect($subturmaids, $minhassubturmas)) {
                    continue;
                }
                $chaveav = (int) $ev->avaliacaoid . ':' . (int) $ev->eventoid;
                if (isset($vistosav[$chaveav])) {
                    continue;
                }
                $vistosav[$chaveav] = true;
                $avaliacaoeventos[(int) $ev->avaliacaoid][] = [
                    'eventoid' => (int) $ev->eventoid,
                    'nome' => (string) $ev->name,
                    'data' => (int) $ev->data,
                    'datacalendario' => date('Y-m-d', (int) $ev->data),
                    'starttime' => (string) $ev->starttime,
                    'endtime' => (string) $ev->endtime,
                    'agenda' => (string) $ev->agenda,
                ];
            }
        }

        $nomes = $podeeditar ? usuarios::por_ids($discentes) : [];
        return [
            'curso' => ['id' => $cursoid, 'editor' => $curso['editor'], 'discente' => $curso['discente']],
            'unidade' => [
                'id' => $unidadeid,
                'titulo' => (string) $unidade['nome'],
                'sigla' => (string) $unidade['codigo'],
                'tipo' => (string) $unidade['tipo'],
                'modalidade' => (string) ($unidade['tiponome'] ?? ''),
                'modulo' => (string) $unidade['modulo'],
                'periodo' => (string) $unidade['periodo'],
                'cargahoraria' => (float) $unidade['cargahoraria'],
                'situacao' => (string) $unidade['situacao'],
                // Currículos do curso que trazem a unidade (abrir o Explorador de competências).
                'curriculoids' => array_values(array_unique(array_map(static fn($v): int => (int) $v->curriculoid,
                    array_values($vinculos)))),
            ],
            'discenteid' => $discenteid,
            'discentes' => array_map(static fn(array $u): array => ['id' => (int) $u['id'], 'nome' => (string) $u['nome']],
                $nomes),
            'topicos' => $topicos,
            'reprogramados' => $reprogramados,
            'eventos' => $eventos,
            'metodologias' => $metodologias,
            'ementas' => $ementas,
            'avaliacoes' => $avaliacoes,
            'avaliacaoeventos' => (object) $avaliacaoeventos,
            'podeeditar' => $podeeditar,
            // Edição do cronograma (tópicos e avaliações): com o bloqueio, só a gestão.
            'podeeditarcronograma' => $podeeditar
                && (\local_gestaoacademica\local\capabilities::can_manage() || !self::edicao_bloqueada($cursoid, $unidadeid)),
            'edicaobloqueada' => self::edicao_bloqueada($cursoid, $unidadeid),
            // Competências do perfil por competências do curso, com a conclusão.
            'perfis' => self::competencias_do_perfil($cursoid, $unidadesdocurso, $unidadeid, $discenteid, $discentes),
            // Catálogo dos fatos observados, só para quem edita as observações.
            'fatos' => $podeeditar ? array_values(array_map(static fn($legenda): array => [
                'id' => (int) ((array) $legenda)['id'],
                'titulo' => (string) (((array) $legenda)['title'] ?? ((array) $legenda)['name'] ?? ''),
                'sigla' => (string) (((array) $legenda)['sigla'] ?? ''),
            ], legendas::listar(legendas::SERVICO_DIARIO))) : [],
        ];
    }

    /**
     * Competências do(s) perfil(is) por competências do curso acadêmico, com a
     * porcentagem de conclusão de cada uma.
     *
     * O perfil é o do vínculo do curso (herdado do projeto pedagógico). A conclusão de
     * uma competência é a parte dos conteúdos curriculares do currículo do curso que a
     * desenvolvem (herdadas dos contextos ocupacionais, `_elemento.contextoids`) já concluídos — a situação acadêmica
     * automática (`_historico_status`), a mesma do Relatório discente. O mesmo
     * conteúdo em duas ementas ou unidades conta uma vez.
     *
     * - Com discente: conteúdos concluídos por ele ÷ conteúdos da competência.
     * - Sem discente (quem edita): a média da turma — pares discente × conteúdo
     *   concluídos ÷ (conteúdos × discentes).
     *
     * Devolve também o recorte desta unidade didática (`unidade`). Sem conteúdo com a
     * competência o percentual é nulo: nada a concluir não é o mesmo que 0%.
     *
     * @param int $cursoid
     * @param array $unidades unidades do curso de {@see historico_discente::cursos_das_turmas()}
     * @param int $unidadeid unidade do plano aberto
     * @param int $discenteid discente escolhido (0 = turma)
     * @param int[] $discentes discentes da turma do curso
     * @return array[] perfis: id, titulo, sigla, descricao, competencias[]
     */
    private static function competencias_do_perfil(int $cursoid, array $unidades, int $unidadeid,
            int $discenteid, array $discentes): array {
        global $DB;

        $perfilids = [];
        foreach ($DB->get_records('local_gestaoacademica_curso_vinculo', ['cursoid' => $cursoid], 'id',
                'id, perfilid') as $vinculo) {
            if ((int) $vinculo->perfilid > 0) {
                $perfilids[(int) $vinculo->perfilid] = (int) $vinculo->perfilid;
            }
        }
        if (!$perfilids) {
            return [];
        }
        $perfis = $DB->get_records_list(competencias::TABELA_PERFIL, 'id', array_values($perfilids), 'title ASC',
            'id, title, sigla, description, competenciaids');
        $competenciaids = [];
        foreach ($perfis as $perfil) {
            foreach (comum::ids_array($perfil->competenciaids) as $id) {
                $competenciaids[$id] = $id;
            }
        }
        $competencias = $competenciaids
            ? $DB->get_records_list(competencias::TABELA_COMPETENCIA, 'id', array_values($competenciaids), '',
                'id, title, sigla, description, arquivado')
            : [];

        // Conteúdos do currículo do curso (distintos), com a situação, e os desta unidade.
        $conteudos = [];
        $daunidade = [];
        foreach ($unidades as $u) {
            foreach ($u['ementas'] as $ementa) {
                foreach ($ementa['conteudos'] as $conteudo) {
                    $id = (int) $conteudo['id'];
                    $conteudos[$id] = (string) $conteudo['situacao'];
                    if ((int) $u['id'] === $unidadeid) {
                        $daunidade[$id] = true;
                    }
                }
            }
        }
        $competenciasdoconteudo = [];
        if ($conteudos) {
            foreach ($DB->get_records_list('local_gestaoacademica_unidade_curricular_elemento', 'id',
                    array_keys($conteudos), '', 'id, contextoids') as $elemento) {
                // Competências herdadas dos contextos ocupacionais do conteúdo.
                $competenciasdoconteudo[(int) $elemento->id] = unidades::competencias_dos_contextos(
                    comum::ids_array($elemento->contextoids ?? '[]'), $porcontexto ??= unidades::competencias_por_contexto());
            }
        }

        // Concluídos por conteúdo: 0/1 com discente; nº de discentes da turma sem ele.
        $base = $discenteid > 0 ? 1 : count($discentes);
        $concluidospor = [];
        if ($discenteid > 0) {
            foreach ($conteudos as $id => $situacao) {
                $concluidospor[$id] = $situacao === historico_discente::STATUS_CONCLUIDO ? 1 : 0;
            }
        } else if ($conteudos && $discentes) {
            [$inconteudo, $p1] = $DB->get_in_or_equal(array_keys($conteudos), SQL_PARAMS_NAMED, 'pc');
            [$inusuario, $p2] = $DB->get_in_or_equal(array_values($discentes), SQL_PARAMS_NAMED, 'pu');
            $sql = "SELECT refid, COUNT(1) AS total
                      FROM {" . historico_discente::TABELA . "}
                     WHERE tiporef = :tiporef AND status = :status AND refid $inconteudo AND userid $inusuario
                  GROUP BY refid";
            foreach ($DB->get_records_sql($sql, ['tiporef' => historico_discente::TIPO_CONTEUDO,
                    'status' => historico_discente::STATUS_CONCLUIDO] + $p1 + $p2) as $linha) {
                $concluidospor[(int) $linha->refid] = (int) $linha->total;
            }
        }

        $soma = [];
        foreach ($competenciasdoconteudo as $conteudoid => $ids) {
            $feitos = (int) ($concluidospor[$conteudoid] ?? 0);
            $escopos = isset($daunidade[$conteudoid]) ? ['curso', 'unidade'] : ['curso'];
            foreach ($ids as $id) {
                foreach ($escopos as $escopo) {
                    $soma[$id][$escopo]['conteudos'] = ($soma[$id][$escopo]['conteudos'] ?? 0) + 1;
                    $soma[$id][$escopo]['feitos'] = ($soma[$id][$escopo]['feitos'] ?? 0) + $feitos;
                }
            }
        }
        $medida = static function (array $s) use ($base, $discenteid): array {
            $total = (int) ($s['conteudos'] ?? 0);
            $feitos = (int) ($s['feitos'] ?? 0);
            return [
                'conteudos' => $total,
                // Com discente, conteúdos concluídos; sem ele, só o percentual da turma.
                'concluidos' => $discenteid > 0 ? $feitos : null,
                'percentual' => ($total > 0 && $base > 0) ? (int) round($feitos * 100 / ($total * $base)) : null,
            ];
        };

        $saida = [];
        foreach ($perfis as $perfil) {
            $itens = [];
            foreach (comum::ids_array($perfil->competenciaids) as $id) {
                if (!isset($competencias[$id]) || (int) $competencias[$id]->arquivado !== 0) {
                    continue;
                }
                $itens[] = [
                    'id' => (int) $id,
                    'titulo' => (string) $competencias[$id]->title,
                    'sigla' => (string) ($competencias[$id]->sigla ?? ''),
                    'descricao' => (string) ($competencias[$id]->description ?? ''),
                    'curso' => $medida($soma[$id]['curso'] ?? []),
                    'unidade' => $medida($soma[$id]['unidade'] ?? []),
                ];
            }
            $saida[] = [
                'id' => (int) $perfil->id,
                'titulo' => (string) $perfil->title,
                'sigla' => (string) ($perfil->sigla ?? ''),
                'descricao' => (string) ($perfil->description ?? ''),
                'competencias' => $itens,
            ];
        }
        return $saida;
    }

    /**
     * Presença do discente em cada evento pela lista de presença: `P` quando alguma
     * lista do evento o marca presente, `A` quando só o marca ausente; o evento sem
     * marcação dele fica de fora.
     *
     * @param int[] $eventoids
     * @param int $userid discente
     * @return array<int, string> eventoid => 'P'|'A'
     */
    private static function presenca_nos_eventos(array $eventoids, int $userid): array {
        global $DB;
        $ids = comum::ids_array($eventoids);
        if (!$ids || $userid <= 0) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'pep');
        $sql = "SELECT la.id, le.eventoid, la.presenca
                  FROM {" . listas_presenca::TABELA_EVENTO . "} le
                  JOIN {" . listas_presenca::TABELA_ALUNO . "} la ON la.listaid = le.listaid
                 WHERE le.eventoid $insql AND la.userid = :uid";
        $saida = [];
        foreach ($DB->get_records_sql($sql, $params + ['uid' => $userid]) as $linha) {
            $evento = (int) $linha->eventoid;
            if ($linha->presenca === 'P' || !isset($saida[$evento])) {
                $saida[$evento] = $linha->presenca === 'P' ? 'P' : 'A';
            }
        }
        return $saida;
    }

    /**
     * Grava as observações e os fatos observados de um discente num evento do plano.
     *
     * É a edição pela tela do Cronograma de aprendizagem: muda **só** esses dois campos
     * do registro do Diário de aprendizagem (`_plano_discente_evento`),
     * sem tocar nas metodologias, ementas e conteúdos do discente. Sem registro, ele
     * nasce aqui para o discente que a lista de presença do evento marca, presente ou
     * ausente (a mesma regra do diário). Quem grava é a gestão ou
     * o docente designado na unidade.
     *
     * @param int $cursoid curso acadêmico
     * @param int $unidadeid unidade didática
     * @param int $discenteid
     * @param int $eventoid evento da programação que o plano da unidade trabalha
     * @param string $observacao
     * @param int[] $fatoids legendas da modalidade Fatos observados
     * @param int $userid usuário da sessão
     * @return int id do registro
     */
    public static function salvar_observacao(int $cursoid, int $unidadeid, int $discenteid, int $eventoid,
            string $observacao, array $fatoids, int $userid): int {
        global $DB;
        self::acesso_ao_curso($cursoid, $userid);
        if (!self::pode_editar_unidade($unidadeid, $userid)) {
            throw new \moodle_exception('erro_plano_sem_acesso', 'local_gestaoacademica');
        }
        $vinculoscurso = self::vinculos_do_curso($cursoid);
        if ($discenteid <= 0 || !in_array($discenteid, gestor::participantes_das_turmas($vinculoscurso['turmas']), true)) {
            throw new \moodle_exception('erro_plano_discente_invalido', 'local_gestaoacademica');
        }
        $evento = null;
        foreach (self::eventos_da_unidade($cursoid, $unidadeid, self::eventos_reprogramados_para($unidadeid)) as $item) {
            if ((int) $item['id'] === $eventoid) {
                $evento = $item;
            }
        }
        if ($evento === null) {
            throw new \moodle_exception('erro_plano_evento_invalido', 'local_gestaoacademica');
        }
        $fatos = comum::ids_array($fatoids);
        $validos = array_flip(array_map(static fn($l): int => (int) ((array) $l)['id'],
            legendas::listar(legendas::SERVICO_DIARIO)));
        foreach ($fatos as $id) {
            if (!isset($validos[$id])) {
                throw new \moodle_exception('erro_diario_fato_invalido', 'local_gestaoacademica');
            }
        }

        $agora = time();
        $campos = [
            'observacao' => trim($observacao),
            'fatolegendaids' => json_encode($fatos),
            'timemodified' => $agora,
            'usermodified' => $userid,
        ];
        $existente = $DB->get_record(diarios::TABELA, ['eventoid' => $eventoid, 'userid' => $discenteid], 'id');
        if ($existente) {
            $DB->update_record(diarios::TABELA, (object) (['id' => (int) $existente->id] + $campos));
            return (int) $existente->id;
        }
        if (!self::presenca_nos_eventos([$eventoid], $discenteid)) {
            // Sem marcação na lista do evento: não estava previsto nele (outra subturma).
            throw new \moodle_exception('erro_diario_estudante_ausente', 'local_gestaoacademica');
        }
        // O curso do Moodle do registro é o do tópico do plano que trabalha o evento.
        $courseid = (int) $DB->get_field_select(self::TABELA_EVENTO, 'MIN(courseid)',
            'cursoid = :c AND unidadeid = :u AND eventoid = :e',
            ['c' => $cursoid, 'u' => $unidadeid, 'e' => $eventoid]);
        $id = (int) $DB->insert_record(diarios::TABELA, (object) ($campos + [
            'eventoid' => $eventoid,
            'userid' => $discenteid,
            'courseid' => $courseid,
            'data' => (int) $evento['data'],
            'starttime' => (string) $evento['starttime'],
            'endtime' => (string) $evento['endtime'],
            'unidadeids' => json_encode([$unidadeid]),
            'metodologiaids' => '[]',
            'ementaids' => '[]',
            'conteudoids' => '[]',
            'timecreated' => $agora,
        ]));
        // Registro novo do discente no evento: a situação automática dele muda.
        situacoes_academicas::recalcular_eventos([$eventoid], [$discenteid], $userid);
        return $id;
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
        if (!self::pode_editar_cronograma($cursoid, $unidadeid, $userid)) {
            throw new \moodle_exception('erro_plano_edicao_bloqueada', 'local_gestaoacademica');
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
        // O evento reprogramado para a unidade (lista de presença) não entra no cronograma de aprendizagem da
        // turma dela: fica de fora da Edição (o plano dele é o da unidade original).
        $eventosvalidos = array_flip(array_column(array_filter($plano['eventos'],
            static fn(array $e): bool => empty($e['reprogramadode'])), 'id'));
        $metodologiasvalidas = array_flip(array_column($plano['metodologias'], 'id'));
        $conteudosdaementa = [];
        foreach ($plano['ementas'] as $ementa) {
            $conteudosdaementa[$ementa['id']] = array_column($ementa['conteudos'], 'id');
        }
        $avaliacoesvalidas = [];
        foreach ($plano['avaliacoes']['vinculos'] as $vinculo) {
            foreach ($vinculo['avaliacoes'] as $av) {
                $avaliacoesvalidas[(int) $av['id']] = true;
            }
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
            $avaliacaoid = (int) ($evento['avaliacaoid'] ?? 0);
            if ($avaliacaoid > 0 && !isset($avaliacoesvalidas[$avaliacaoid])) {
                throw new \moodle_exception('erro_plano_avaliacao_invalida', 'local_gestaoacademica');
            }
            $linhas[$eventoid] = [$metodologiaids, $ementaids, $conteudoids, $avaliacaoid];
        }

        $agora = time();
        $transacao = $DB->start_delegated_transaction();
        $DB->delete_records(self::TABELA_EVENTO, ['cursoid' => $cursoid, 'unidadeid' => $unidadeid, 'sectionid' => $sectionid]);
        foreach ($linhas as $eventoid => [$metodologiaids, $ementaids, $conteudoids, $avaliacaoid]) {
            $DB->insert_record(self::TABELA_EVENTO, (object) [
                'cursoid' => $cursoid,
                'unidadeid' => $unidadeid,
                'courseid' => (int) $topico['courseid'],
                'sectionid' => $sectionid,
                'eventoid' => $eventoid,
                'metodologiaids' => json_encode($metodologiaids),
                'ementaids' => json_encode($ementaids),
                'conteudoids' => json_encode($conteudoids),
                'avaliacaoid' => $avaliacaoid,
                'timecreated' => $agora,
                'timemodified' => $agora,
                'usermodified' => $userid,
            ]);
        }
        // O cronograma de aprendizagem da turma mudou: a situação automática dos discentes na unidade também.
        situacoes_academicas::recalcular_curso($cursoid, $unidadeid, $userid);
        $transacao->allow_commit();
        return count($linhas);
    }

    /**
     * Limpa a referência à avaliação excluída nos eventos do cronograma.
     *
     * @param int $avaliacaoid
     */
    public static function remover_avaliacao(int $avaliacaoid): void {
        global $DB;
        if ($avaliacaoid > 0) {
            $DB->set_field(self::TABELA_EVENTO, 'avaliacaoid', 0, ['avaliacaoid' => $avaliacaoid]);
        }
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
        if (!self::pode_editar_cronograma($cursoid, $unidadeid, $userid)) {
            throw new \moodle_exception('erro_plano_edicao_bloqueada', 'local_gestaoacademica');
        }
        $vinculos = array_map(static fn(\stdClass $v): int => (int) $v->id,
            array_values(self::vinculos_da_unidade($cursoid, $unidadeid)));
        if (!in_array($vinculoid, $vinculos, true)) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        return curriculos::salvar_avaliacoes_de_vinculo($vinculoid, $avaliacoes, $userid, 'pelo Cronograma de aprendizagem');
    }

    /**
     * Quais eventos têm cronograma de aprendizagem montado (ao menos um tópico do plano
     * cita o evento em `TABELA_EVENTO`). É a checagem do diário de
     * aprendizagem: o diário só abre para eventos planejados. Lido em lote — uma
     * consulta por lista de eventos, não uma por evento.
     *
     * @param int[] $eventoids
     * @return array<int, bool> eventoid => true
     */
    public static function eventos_planejados(array $eventoids): array {
        global $DB;
        $ids = comum::ids_array($eventoids);
        if (!$ids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'pev');
        // Tópico que saiu do curso do Moodle não conta: é a mesma regra da leitura
        // do plano (`plano_dos_eventos()`), que o diário mostra.
        $sql = "SELECT DISTINCT pe.eventoid
                  FROM {" . self::TABELA_EVENTO . "} pe
                  JOIN {course_sections} s ON s.id = pe.sectionid AND s.course = pe.courseid
                 WHERE pe.eventoid $insql";
        $eventoids = $DB->get_fieldset_sql($sql, $params);
        return array_fill_keys(array_map('intval', $eventoids), true);
    }

    /**
     * Quais das unidades didáticas têm **alguma** linha no cronograma de aprendizagem
     * (qualquer evento, qualquer tópico — inclusive os que saíram do curso do
     * Moodle). Serve para o diário explicar o motivo da falta de plano: unidade sem
     * plano nenhum é diferente de unidade com plano que não cita o evento.
     *
     * @param int[] $unidadeids
     * @return array<int, bool> unidadeid => true
     */
    public static function unidades_com_plano(array $unidadeids): array {
        global $DB;
        $ids = comum::ids_array($unidadeids);
        if (!$ids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'pun');
        $unidades = $DB->get_fieldset_select(self::TABELA_EVENTO, 'DISTINCT unidadeid', "unidadeid $insql", $params);
        return array_fill_keys(array_map('intval', $unidades), true);
    }

    /**
     * O que o cronograma de aprendizagem prevê para os eventos da programação.
     *
     * Leitura do diário de instrução: para cada evento escolhido, as linhas do
     * plano (curso acadêmico × unidade didática × tópico do curso do Moodle) com
     * as metodologias, ementas e conteúdos curriculares planejados. Tópico que
     * saiu do curso do Moodle não entra, como na leitura do próprio plano.
     *
     * @param int[] $eventoids
     * @param int $userid usuário da sessão: diz se ele edita a situação dos discentes na unidade
     * @return array[] eventoid, cursoid, curso, unidadeid, unidade, podeeditar, topico, metodologias, ementas, conteudos
     */
    public static function plano_dos_eventos(array $eventoids, int $userid = 0): array {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/lib.php');
        $ids = comum::ids_array($eventoids);
        if (!$ids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'pev');
        $linhas = $DB->get_records_select(self::TABELA_EVENTO, "eventoid $insql", $params, 'eventoid ASC, id ASC');
        if (!$linhas) {
            return [];
        }
        // Os nomes saem em lote: uma consulta por tabela, não por linha.
        $coletar = static function (string $campo) use ($linhas): array {
            $todos = [];
            foreach ($linhas as $linha) {
                foreach (comum::ids_array(json_decode((string) $linha->{$campo}, true)) as $id) {
                    $todos[$id] = $id;
                }
            }
            return array_values($todos);
        };
        $nomes = static function (string $tabela, array $ids, string $campos = 'id, title') use ($DB): array {
            return $ids ? $DB->get_records_list($tabela, 'id', $ids, '', $campos) : [];
        };
        $metodologias = $nomes(metodologias::TABELA, $coletar('metodologiaids'), 'id, title, sigla');
        $ementas = $nomes(diarios::TABELA_EMENTA, $coletar('ementaids'));
        $conteudos = $nomes(diarios::TABELA_ELEMENTO, $coletar('conteudoids'));
        $unidades = $nomes(diarios::TABELA_UNIDADE, array_map(fn($l) => (int) $l->unidadeid, array_values($linhas)),
            'id, title, sigla');
        $cursos = $nomes(cursos::TABELA_CURSO, array_map(fn($l) => (int) $l->cursoid, array_values($linhas)));

        $topicos = [];
        foreach ($linhas as $linha) {
            $topicos[(int) $linha->courseid] = true;
        }
        $nomestopicos = [];
        foreach (array_keys($topicos) as $courseid) {
            $course = $DB->get_record('course', ['id' => $courseid], 'id, fullname, format');
            if (!$course) {
                continue;
            }
            $formato = course_get_format($course);
            foreach ($DB->get_records('course_sections', ['course' => $courseid], 'section ASC', 'id, section, name, course') as $secao) {
                $nomestopicos[(int) $secao->id] = [
                    'curso' => format_string((string) $course->fullname),
                    'numero' => (int) $secao->section,
                    'nome' => (string) $formato->get_section_name($secao),
                ];
            }
        }

        $lista = static function (array $ids, array $registros, bool $comsigla = false): array {
            $saida = [];
            foreach ($ids as $id) {
                if (!isset($registros[$id])) {
                    continue;
                }
                $item = ['id' => (int) $id, 'nome' => (string) $registros[$id]->title];
                if ($comsigla) {
                    $item['sigla'] = (string) ($registros[$id]->sigla ?? '');
                }
                $saida[] = $item;
            }
            return $saida;
        };
        $editaveis = [];
        $saida = [];
        foreach ($linhas as $linha) {
            $topico = $nomestopicos[(int) $linha->sectionid] ?? null;
            if (!$topico) {
                continue;
            }
            $unidade = $unidades[(int) $linha->unidadeid] ?? null;
            $saida[] = [
                'eventoid' => (int) $linha->eventoid,
                'curso' => isset($cursos[(int) $linha->cursoid]) ? (string) $cursos[(int) $linha->cursoid]->title : '',
                'cursoid' => (int) $linha->cursoid,
                'unidadeid' => (int) $linha->unidadeid,
                // Quem edita a unidade no plano (gestão ou docente designado) muda a
                // situação dos discentes pelo diário; a gravação revalida.
                'podeeditar' => $editaveis[(int) $linha->unidadeid]
                    ??= self::pode_editar_unidade((int) $linha->unidadeid, $userid),
                'unidade' => $unidade ? (string) $unidade->title : '',
                'unidadesigla' => $unidade ? (string) ($unidade->sigla ?? '') : '',
                'topico' => $topico,
                'metodologias' => $lista(comum::ids_array(json_decode((string) $linha->metodologiaids, true)),
                    $metodologias, true),
                'ementas' => $lista(comum::ids_array(json_decode((string) $linha->ementaids, true)), $ementas),
                'conteudos' => $lista(comum::ids_array(json_decode((string) $linha->conteudoids, true)), $conteudos),
            ];
        }
        return $saida;
    }

    /**
     * Situação de cada discente nas unidades, ementas e conteúdos do plano.
     *
     * Leitura do diário de instrução: o plano é o mesmo para a turma, o que é de
     * cada discente é a situação (`_historico_status`, a do Relatório discente).
     * Lê em lote, uma consulta só; referência sem linha gravada vale "não
     * concluído", como no plano.
     *
     * `cursos` diz em quais cursos acadêmicos (dos pedidos) o discente está na
     * turma do vínculo (a situação é automática, {@see situacoes_academicas}).
     *
     * @param int[] $userids discentes (já conferidos pelo chamador)
     * @param array $refs ['unidade' => int[], 'ementa' => int[], 'conteudo' => int[]]
     * @param int[] $cursoids cursos acadêmicos das linhas do plano
     * @return array<int, array> userid => ['unidade' => [id => status], 'ementa' => [...], 'conteudo' => [...], 'cursos' => int[]]
     */
    public static function situacoes_dos_discentes(array $userids, array $refs, array $cursoids = []): array {
        global $DB;
        $usuarios = comum::ids_array($userids);
        $tipos = [
            historico_discente::TIPO_UNIDADE => comum::ids_array($refs['unidade'] ?? []),
            historico_discente::TIPO_EMENTA => comum::ids_array($refs['ementa'] ?? []),
            historico_discente::TIPO_CONTEUDO => comum::ids_array($refs['conteudo'] ?? []),
        ];
        $turmapor = [];
        foreach (comum::ids_array($cursoids) as $cursoid) {
            $turmapor[$cursoid] = array_flip(gestor::participantes_das_turmas(self::vinculos_do_curso($cursoid)['turmas']));
        }
        $saida = [];
        foreach ($usuarios as $userid) {
            $saida[$userid]['cursos'] = array_values(array_keys(array_filter(
                $turmapor, static fn(array $turma): bool => isset($turma[$userid]))));
            foreach ($tipos as $tipo => $ids) {
                foreach ($ids as $id) {
                    $saida[$userid][$tipo][$id] = historico_discente::STATUS_NAO_CONCLUIDO;
                }
            }
        }
        $todas = array_merge(...array_values($tipos));
        if (!$usuarios || !$todas) {
            return $saida;
        }
        [$inu, $pu] = $DB->get_in_or_equal($usuarios, SQL_PARAMS_NAMED, 'sdu');
        [$inr, $pr] = $DB->get_in_or_equal(array_values(array_unique($todas)), SQL_PARAMS_NAMED, 'sdr');
        $registros = $DB->get_recordset_select(historico_discente::TABELA, "userid $inu AND refid $inr",
            $pu + $pr, '', 'id, userid, tiporef, refid, status');
        foreach ($registros as $registro) {
            $tipo = (string) $registro->tiporef;
            if (isset($saida[(int) $registro->userid][$tipo][(int) $registro->refid])) {
                $saida[(int) $registro->userid][$tipo][(int) $registro->refid] = (string) $registro->status;
            }
        }
        $registros->close();
        return $saida;
    }

}
