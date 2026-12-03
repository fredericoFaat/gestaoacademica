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
 * Diário de aprendizagem (AGENTS.md §11): edita o cronograma de aprendizagem de
 * cada discente presente nos eventos escolhidos da programação.
 *
 * Não é registro com fluxo (sem modalidade, Caixa, Análise ou Arquivo): grava, por
 * discente e evento, a observação, os fatos observados (legendas da modalidade
 * Fatos observados), as metodologias, as ementas e os conteúdos curriculares em
 * `local_gestaoacademica_plano_discente_evento`. Escolhe os eventos com a regra do
 * antigo diário de instrução — designação em vigor e papel de docente no curso do
 * Moodle da unidade — e só abre com lista de presença nos eventos: os discentes são
 * os marcados presentes.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class diarios {
    /** Chave do serviço (Autorizações `diario`, link `abrir=diario`). */
    public const SERVICO = 'diario';

    /** Cronograma de aprendizagem do discente em cada evento. */
    public const TABELA = 'local_gestaoacademica_plano_discente_evento';

    /** Ementas (das unidades didáticas dos eventos). */
    public const TABELA_EMENTA = 'local_gestaoacademica_unidade_curricular_ementa';

    /** Conteúdos curriculares (das ementas). */
    public const TABELA_ELEMENTO = 'local_gestaoacademica_unidade_curricular_elemento';

    /** Unidades didáticas. */
    public const TABELA_UNIDADE = 'local_gestaoacademica_unidade_curricular';

    /** Vínculo da unidade didática no currículo (carga, módulo, período e cursos). */
    public const TABELA_CURRICULO_VINCULO = 'local_gestaoacademica_curriculo_vinculo';

    /** Vínculo do curso acadêmico (projeto, currículo, perfil, turmas e especialidades). */
    public const TABELA_CURSO_VINCULO = 'local_gestaoacademica_curso_vinculo';

    /** Curso acadêmico (o `curso` do seletor do diário). */
    public const TABELA_CURSO = 'local_gestaoacademica_curso';

    /**
     * Cursos acadêmicos que o usuário pode diariar. A **gestão** (`manage`) vê
     * **todos** os cursos cadastrados (ela monta o plano e o diário de qualquer
     * unidade, sem depender da própria designação); para os demais, só entram os
     * cursos cujo currículo (vínculo do curso) tem **alguma unidade didática em que
     * ele tem designação vigente** — é isso que autoriza o diário.
     *
     * @param int $userid usuário da sessão
     * @return array [{id, title, sigla}]
     */
    public static function cursos(int $userid): array {
        global $DB;
        if (\local_gestaoacademica\local\capabilities::can_manage()) {
            $cursos = $DB->get_records(self::TABELA_CURSO, ['arquivado' => 0],
                'title ASC, id ASC', 'id, title, sigla');
            return array_values(array_map(static fn(\stdClass $curso): array => [
                'id' => (int) $curso->id,
                'title' => (string) $curso->title,
                'sigla' => (string) ($curso->sigla ?? ''),
            ], $cursos));
        }
        $unidades = docencias::unidades_em_vigor($userid);
        if (!$unidades) {
            return [];
        }
        // Unidade → currículo (vínculo da unidade no currículo) → curso (vínculo
        // do curso), que é a cadeia do Relatório discente e do plano.
        [$insql, $params] = $DB->get_in_or_equal($unidades, SQL_PARAMS_NAMED, 'dun');
        $curriculoids = $DB->get_fieldset_select(self::TABELA_CURRICULO_VINCULO,
            'DISTINCT curriculoid', "unidadecurricularid $insql", $params);
        if (!$curriculoids) {
            return [];
        }
        [$incur, $pcur] = $DB->get_in_or_equal(array_map('intval', $curriculoids), SQL_PARAMS_NAMED, 'dcu');
        $cursoids = $DB->get_fieldset_select(self::TABELA_CURSO_VINCULO,
            'DISTINCT cursoid', "curriculoid $incur", $pcur);
        $cursoids = comum::ids_array($cursoids);
        if (!$cursoids) {
            return [];
        }
        $saida = [];
        foreach ($DB->get_records_list(self::TABELA_CURSO, 'id', $cursoids,
            'title ASC, id ASC', 'id, title, sigla, arquivado') as $curso) {
            if (!empty($curso->arquivado)) {
                continue;
            }
            $saida[] = [
                'id' => (int) $curso->id,
                'title' => (string) $curso->title,
                'sigla' => (string) ($curso->sigla ?? ''),
            ];
        }
        return $saida;
    }

    /**
     * O usuário é docente: tem o papel de docente (arquétipo `teacher` ou
     * `editingteacher`) em algum curso do Moodle. Só o docente vê a opção
     * "Sem designação vigente" do diário; a gravação confere o papel no curso da
     * unidade de cada evento ({@see validar_eventos()}).
     *
     * @param int $userid
     * @return bool
     */
    public static function e_docente(int $userid): bool {
        global $DB;
        if ($userid <= 0) {
            return false;
        }
        return $DB->record_exists_sql(
            "SELECT 1
               FROM {role_assignments} ra
               JOIN {role} r ON r.id = ra.roleid
               JOIN {context} ctx ON ctx.id = ra.contextid
              WHERE ra.userid = :userid
                AND ctx.contextlevel = :nivel
                AND r.archetype IN ('teacher', 'editingteacher')",
            ['userid' => $userid, 'nivel' => CONTEXT_COURSE]
        );
    }

    /**
     * Estudantes do curso do Moodle (os mesmos da lista de presença).
     *
     * @param int $cursoid
     * @return array
     */
    public static function estudantes(int $cursoid): array {
        return listas_presenca::estudantes_do_curso($cursoid);
    }

    /**
     * Discentes do diário: os do curso que a lista de presença dos eventos marca,
     * **presentes e ausentes**.
     *
     * O diário grava o cronograma de aprendizagem de todos eles; a lista diz quem faltou.
     * Cada discente leva `presenca`: `P` quando está presente em ao menos uma lista
     * dos eventos e `A` quando só aparece ausente (com o `motivo` da ausência, "SIGLA —
     * Título"). Quem a lista não marca (a outra subturma, que não estava prevista no
     * evento) fica de fora. Sem lista nos eventos, `comlista = false` e a lista sai com
     * todos os do curso, sem presença (a tela avisa e o serviço recusa a gravação).
     *
     * @param int $cursoid curso do Moodle dos eventos
     * @param int[] $eventoids eventos da programação escolhidos
     * @return array{estudantes: array[], comlista: bool, presentes: int, ausentes: int}
     */
    public static function estudantes_do_diario(int $cursoid, array $eventoids): array {
        global $DB;
        $todos = array_map(static fn(array $e): array => $e + ['presenca' => '', 'motivo' => ''],
            self::estudantes($cursoid));
        $ids = comum::ids_array($eventoids);
        $listaids = [];
        if ($ids) {
            [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'dle');
            $listaids = array_map('intval', $DB->get_fieldset_select(listas_presenca::TABELA_EVENTO,
                'DISTINCT listaid', "eventoid $insql", $params));
        }
        if (!$listaids) {
            return ['estudantes' => $todos, 'comlista' => false, 'presentes' => 0, 'ausentes' => 0];
        }
        [$inlista, $plista] = $DB->get_in_or_equal($listaids, SQL_PARAMS_NAMED, 'dll');
        $marcas = [];
        $motivos = [];
        foreach ($DB->get_records_select(listas_presenca::TABELA_ALUNO, "listaid $inlista", $plista, 'id ASC',
                'id, userid, presenca, motivolegendaid') as $linha) {
            $uid = (int) $linha->userid;
            if ($linha->presenca === 'P') {
                $marcas[$uid] = 'P';
            } else if (($marcas[$uid] ?? '') !== 'P') {
                $marcas[$uid] = 'A';
                if ((int) $linha->motivolegendaid > 0) {
                    $motivos[$uid] = (int) $linha->motivolegendaid;
                }
            }
        }
        $legendas = $motivos ? $DB->get_records_list('local_gestaoacademica_legenda', 'id',
            array_values(array_unique($motivos)), '', 'id, title, sigla') : [];
        $presentes = 0;
        $naLista = [];
        foreach ($todos as $estudante) {
            $uid = (int) $estudante['id'];
            if (!isset($marcas[$uid])) {
                continue;
            }
            $estudante['presenca'] = $marcas[$uid];
            if ($marcas[$uid] === 'P') {
                $presentes++;
            } else if (isset($motivos[$uid], $legendas[$motivos[$uid]])) {
                $legenda = $legendas[$motivos[$uid]];
                $estudante['motivo'] = ($legenda->sigla ? $legenda->sigla . ' — ' : '') . $legenda->title;
            }
            $naLista[] = $estudante;
        }
        return ['estudantes' => $naLista, 'comlista' => true, 'presentes' => $presentes,
            'ausentes' => count($naLista) - $presentes];
    }

    /**
     * Conteúdos curriculares das unidades didáticas dos eventos escolhidos.
     *
     * A unidade não aponta para o conteúdo: o conteúdo aponta para as ementas
     * (`ementaids`) e a ementa aponta para as unidades
     * (`unidadecurricularids`). A cadeia é resolvida em PHP, como no histórico
     * discente — não existe consulta por unidade no schema.
     *
     * Com `$userid`, só entram as unidades com aviso do usuário como
     * docente em vigor (o que o formulário oferece); sem ele, entram todas — é o
     * caso do CSV, cuja autorização é a gravação.
     *
     * @param int[] $eventoids eventos da programação escolhidos
     * @param int $userid 0 = sem filtro de designação
     * @param array $ementaids
     * @param bool $semdesignacao filtra pelo papel de docente no curso do Moodle, não pela designação
     * @return array [{id, nome, codigo, unidadeid, unidadenome}]
     */
    public static function conteudos(array $eventoids, int $userid = 0, array $ementaids = [],
            bool $semdesignacao = false): array {
        $unidadeids = self::unidades_dos_eventos($eventoids, $userid, $semdesignacao);
        if (!$unidadeids) {
            return [];
        }
        return self::conteudos_das_unidades(array_values($unidadeids), $ementaids);
    }

    /**
     * Ementas das unidades didáticas dos eventos escolhidos.
     *
     * A primeira escolha do diário: escolhidas as ementas, os conteúdos
     * curriculares oferecidos são só os delas.
     *
     * @param int[] $eventoids eventos da programação escolhidos
     * @param int $userid 0 = sem filtro de designação
     * @param bool $semdesignacao filtra pelo papel de docente no curso do Moodle, não pela designação
     * @return array [{id, nome, codigo}]
     */
    public static function ementas(array $eventoids, int $userid = 0, bool $semdesignacao = false): array {
        global $DB;

        $unidadeids = self::unidades_dos_eventos($eventoids, $userid, $semdesignacao);
        if (!$unidadeids) {
            return [];
        }
        $saida = [];
        foreach (
            $DB->get_records(
                self::TABELA_EMENTA,
                null,
                'title ASC, id ASC',
                'id, title, unidadecurricularids'
            ) as $ementa
        ) {
            $unidades = comum::ids_array($ementa->unidadecurricularids);
            if (!array_intersect($unidades, array_keys($unidadeids))) {
                continue;
            }
            $saida[] = [
                'id' => (int) $ementa->id,
                'nome' => (string) $ementa->title,
                'codigo' => (string) $ementa->title,
            ];
        }
        return $saida;
    }

    /**
     * Unidades didáticas dos eventos escolhidos (com designação, quando pedida).
     *
     * @param int[] $eventoids
     * @param int $userid 0 = sem filtro de designação
     * @param bool $semdesignacao "Sem designação vigente": filtra pelo papel de docente
     * @return array<int, int> id => id
     */
    private static function unidades_dos_eventos(array $eventoids, int $userid = 0, bool $semdesignacao = false): array {
        global $DB;

        $ids = comum::ids_array($eventoids);
        if (!$ids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'cev');
        $unidadeids = [];
        $reprogramadas = self::reprogramadas($ids);
        $sql = "SELECT id, unidadeids FROM {" . programacao::TABELA_EVENTO . "} WHERE id $insql";
        foreach ($DB->get_records_sql($sql, $params) as $evento) {
            // Evento reprogramado: as ementas e os conteúdos são da unidade reprogramada.
            $doevento = $reprogramadas[(int) $evento->id]
                ?? comum::ids_array(json_decode((string) $evento->unidadeids, true));
            foreach ($doevento as $unidadeid) {
                $unidadeids[$unidadeid] = $unidadeid;
            }
        }
        if ($userid > 0) {
            $docencia = array_flip($semdesignacao
                ? listas_presenca::unidades_com_papel_docente(array_values($unidadeids), $userid)
                : docencias::unidades_em_vigor($userid));
            $unidadeids = array_intersect_key($unidadeids, $docencia);
        }
        return $unidadeids;
    }

    /**
     * Conteúdos curriculares de um conjunto de unidades didáticas.
     *
     * Resolve a cadeia unidade ← ementa ← conteúdo em duas consultas, porque as
     * duas colunas são JSON de texto. Cada conteúdo entra uma vez, com a
     * primeira unidade da lista em que aparece.
     *
     * @param int[] $unidadeids
     * @param int[] $ementaids quando informado, só os conteúdos dessas ementas
     * @return array [{id, nome, codigo, unidadeid, unidadenome}]
     */
    private static function conteudos_das_unidades(array $unidadeids, array $ementaids = []): array {
        global $DB;

        $alvo = array_flip(comum::ids_array($unidadeids));
        if (!$alvo) {
            return [];
        }
        $alvoementas = array_flip(comum::ids_array($ementaids));

        $ementas = [];
        foreach ($DB->get_records(self::TABELA_EMENTA, null, 'id', 'id, unidadecurricularids') as $ementa) {
            $ementas[(int) $ementa->id] = comum::ids_array($ementa->unidadecurricularids);
        }

        $nomes = [];
        $saida = [];
        foreach (
            $DB->get_records(
                self::TABELA_ELEMENTO,
                null,
                'title ASC, id ASC',
                'id, title, ementaids'
            ) as $elemento
        ) {
            $elementoementas = comum::ids_array($elemento->ementaids);
            // Com ementas escolhidas, o conteúdo só entra se for de uma delas.
            if ($alvoementas && !array_intersect($elementoementas, array_keys($alvoementas))) {
                continue;
            }
            $unidadeid = 0;
            foreach ($elementoementas as $ementaid) {
                foreach ($ementas[$ementaid] ?? [] as $candidata) {
                    if (isset($alvo[$candidata])) {
                        $unidadeid = $candidata;
                        break 2;
                    }
                }
            }
            if (!$unidadeid) {
                continue;
            }
            if (!isset($nomes[$unidadeid])) {
                $nomes[$unidadeid] = (string) ($DB->get_field(
                    self::TABELA_UNIDADE,
                    'title',
                    ['id' => $unidadeid]
                ) ?: '');
            }
            $saida[] = [
                'id' => (int) $elemento->id,
                'nome' => (string) $elemento->title,
                'codigo' => (string) $elemento->title,
                'unidadeid' => $unidadeid,
                'unidadenome' => $nomes[$unidadeid],
                // Ementas do conteúdo: o formulário filtra, por discente, os conteúdos
                // das ementas escolhidas para ele.
                'ementaids' => $elementoementas,
            ];
        }
        return $saida;
    }

    /**
     * Unidade reprogramada de cada evento, pela lista de presença que registrou a
     * reprogramação (`listas_presenca::reprogramacoes_por_eventos()`, fonte única).
     *
     * Com reprogramação, o diário de aprendizagem do evento é da unidade
     * reprogramada (ementas, conteúdos, designação e snapshot) e a situação
     * acadêmica conta o evento nela, não na unidade original.
     *
     * @param int[] $eventoids
     * @return array<int, int[]> eventoid => unidades reprogramadas (só os eventos com reprogramação)
     */
    public static function reprogramadas(array $eventoids): array {
        $saida = [];
        foreach (listas_presenca::reprogramacoes_por_eventos($eventoids) as $eventoid => $lista) {
            $unidades = comum::ids_array(array_column($lista, 'unidadeid'));
            if ($unidades) {
                $saida[(int) $eventoid] = $unidades;
            }
        }
        return $saida;
    }

    /**
     * Eventos da programação escolhidos para o diário, com o dia resolvido.
     *
     * @param int[] $eventoids
     * @param int $cursoid
     * @return array
     */
    private static function eventos_validos(array $eventoids, int $cursoid): array {
        global $DB;
        $reprogramadas = self::reprogramadas($eventoids);
        [$insql, $params] = $DB->get_in_or_equal($eventoids, SQL_PARAMS_NAMED, 'evt');
        $sql = "SELECT ev.id, ev.name, ev.starttime, ev.endtime, ev.unidadeids, d.data
                  FROM {" . programacao::TABELA_EVENTO . "} ev
                  JOIN {" . programacao::TABELA_DIA . "} d ON d.id = ev.diaid
                 WHERE ev.id $insql";
        $registros = $DB->get_records_sql($sql, $params);
        $saida = [];
        foreach ($eventoids as $eventoid) {
            if (!isset($registros[$eventoid])) {
                throw new \moodle_exception('erro_diario_evento_invalido', 'local_gestaoacademica');
            }
            $evento = $registros[$eventoid];
            $originais = comum::ids_array(json_decode((string) $evento->unidadeids, true));
            // Reprogramação na lista de presença: o diário é da unidade reprogramada.
            $unidades = $reprogramadas[(int) $evento->id] ?? $originais;
            $cursos = listas_presenca::cursos_das_unidades(array_values(array_unique(array_merge($unidades, $originais))));
            if (!in_array($cursoid, $cursos, true)) {
                throw new \moodle_exception('erro_diario_evento_curso', 'local_gestaoacademica');
            }
            $saida[] = [
                'id' => (int) $evento->id,
                'data' => (int) $evento->data,
                'name' => (string) $evento->name,
                'starttime' => (string) $evento->starttime,
                'endtime' => (string) $evento->endtime,
                'unidadeids' => $unidades,
                'unidadesoriginais' => $originais,
                'courseids' => $cursos,
            ];
        }
        usort($saida, static fn(array $a, array $b): int => [$a['data'], $a['starttime'], $a['id']]
            <=> [$b['data'], $b['starttime'], $b['id']]);
        return $saida;
    }

    /**
     * Eventos escolhidos, validados pela regra do diário: existem, são do curso do
     * Moodle, formam um encontro (mesmo dia, início e término e unidade em comum) e
     * o usuário tem designação em vigor **e** papel de docente na unidade de cada um.
     *
     * Com `$semdesignacao` (opção "Sem designação vigente" do diário), a designação
     * não é exigida: basta o papel de docente no curso do Moodle da unidade — a
     * opção só existe para quem é docente.
     *
     * @param int[] $eventoids
     * @param int $cursoid curso do Moodle
     * @param int $userid
     * @param bool $semdesignacao dispensa a designação vigente (exige o papel de docente)
     * @return array eventos (com `unidadesdesignadas`)
     */
    public static function validar_eventos(array $eventoids, int $cursoid, int $userid,
            bool $semdesignacao = false): array {
        global $DB;
        if ($cursoid <= 0 || !$DB->record_exists('course', ['id' => $cursoid])) {
            throw new \moodle_exception('erro_diario_curso_invalido', 'local_gestaoacademica');
        }
        $ids = comum::ids_array($eventoids);
        if (!$ids) {
            throw new \moodle_exception('erro_diario_eventos', 'local_gestaoacademica');
        }
        $eventos = self::eventos_validos($ids, $cursoid);
        $encontro = null;
        $unidadescomuns = null;
        foreach ($eventos as $evento) {
            $chave = date('Y-m-d', (int) $evento['data']) . '|' . $evento['starttime'] . '|' . $evento['endtime'];
            $unidadescomuns = $unidadescomuns === null
                ? $evento['unidadeids']
                : array_values(array_intersect($unidadescomuns, $evento['unidadeids']));
            if (($encontro !== null && $encontro !== $chave) || !$unidadescomuns) {
                throw new \moodle_exception('erro_diario_eventos_incompativeis', 'local_gestaoacademica');
            }
            $encontro = $chave;
        }
        if ($semdesignacao) {
            foreach ($eventos as $indice => $evento) {
                $compapel = listas_presenca::unidades_com_papel_docente($evento['unidadeids'], $userid);
                if (!$compapel) {
                    throw new \moodle_exception('erro_diario_sem_papel_docente', 'local_gestaoacademica');
                }
                $eventos[$indice]['unidadesdesignadas'] = array_values($compapel);
            }
            return $eventos;
        }
        $unidadesdocente = docencias::unidades_em_vigor($userid);
        foreach ($eventos as $indice => $evento) {
            $designadas = array_values(array_intersect($evento['unidadeids'], $unidadesdocente));
            if (!$designadas) {
                throw new \moodle_exception('erro_diario_sem_docencia', 'local_gestaoacademica');
            }
            if (!listas_presenca::unidades_com_papel_docente($designadas, $userid)) {
                throw new \moodle_exception('erro_diario_sem_papel_docente', 'local_gestaoacademica');
            }
            $eventos[$indice]['unidadesdesignadas'] = $designadas;
        }
        return $eventos;
    }

    /**
     * Discentes presentes e o plano já gravado de cada um nos eventos (o do
     * primeiro evento, porque o encontro grava o mesmo em todos).
     *
     * @param int $cursoid curso do Moodle
     * @param int[] $eventoids
     * @param int $userid
     * @param bool $semdesignacao opção "Sem designação vigente"
     * @return array{estudantes: array[], registros: array, comlista: bool, ausentes: int}
     */
    public static function dados(int $cursoid, array $eventoids, int $userid, bool $semdesignacao = false): array {
        global $DB;
        $eventos = self::validar_eventos($eventoids, $cursoid, $userid, $semdesignacao);
        $presentes = self::estudantes_do_diario($cursoid, array_column($eventos, 'id'));
        $registros = [];
        if ($presentes['estudantes']) {
            $userids = array_map(static fn(array $e): int => (int) $e['id'], $presentes['estudantes']);
            [$inu, $pu] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'pdu');
            $primeiro = (int) $eventos[0]['id'];
            foreach ($DB->get_records_select(self::TABELA, "eventoid = :e AND userid $inu", $pu + ['e' => $primeiro]) as $linha) {
                $registros[(int) $linha->userid] = self::formatar($linha);
            }
        }
        return $presentes + ['registros' => (object) $registros];
    }

    /**
     * Grava o cronograma de aprendizagem dos discentes do curso nos eventos.
     *
     * Exige lista de presença nos eventos (`erro_diario_sem_lista`) e aceita os
     * discentes da lista, **presentes e ausentes** (a ausência vem da lista, não é
     * gravada aqui). Cada discente tem observação, fatos observados, metodologias,
     * ementas (das unidades designadas dos eventos) e conteúdos (de uma ementa
     * escolhida para ele); o mesmo vale para todos os eventos do encontro. Linha
     * existente (evento × discente) é atualizada.
     *
     * Com `semdesignacao` (opção "Sem designação vigente"), a linha grava a opção e o
     * nome do docente que registrou (`docentenome`).
     *
     * @param array $dados cursoid, eventos, semdesignacao, alunos [{userid, observacao, fatolegendaids, metodologiaids, ementaids, conteudoids}]
     * @param int $userid
     * @return int discentes gravados
     */
    public static function salvar(array $dados, int $userid): int {
        global $DB;
        $cursoid = (int) ($dados['cursoid'] ?? 0);
        $semdesignacao = !empty($dados['semdesignacao']);
        $eventos = self::validar_eventos(comum::ids_array($dados['eventos'] ?? []), $cursoid, $userid, $semdesignacao);
        // Nome do docente gravado na linha (fica mesmo se o usuário mudar de nome).
        $docentenome = $semdesignacao ? (string) (usuarios::nomes_por_ids([$userid])[$userid] ?? '') : '';
        $eventoids = array_column($eventos, 'id');
        // **Um diário de aprendizagem por evento**: o evento que já tem diário de outra
        // pessoa recusa a gravação; quem registrou pode regravar o seu (e a gestão,
        // qualquer um). A trava por evento fica até o fim da requisição.
        $ordenados = array_map('intval', $eventoids);
        sort($ordenados);
        foreach ($ordenados as $id) {
            self::travar('diario_evento_' . $id, 'erro_diario_evento_ocupado');
        }
        if (!\local_gestaoacademica\local\capabilities::can_manage() && self::autores_de_outros($ordenados, $userid)) {
            throw new \moodle_exception('erro_diario_evento_com_diario', 'local_gestaoacademica');
        }
        $presentes = self::estudantes_do_diario($cursoid, $eventoids);
        if (!$presentes['comlista']) {
            throw new \moodle_exception('erro_diario_sem_lista', 'local_gestaoacademica');
        }
        if (!$presentes['estudantes']) {
            throw new \moodle_exception('erro_diario_sem_presentes', 'local_gestaoacademica');
        }
        // Entram os discentes da lista, presentes e ausentes.
        $porid = [];
        foreach ($presentes['estudantes'] as $estudante) {
            $porid[(int) $estudante['id']] = true;
        }

        $fatosvalidos = array_flip(array_map('intval', array_column(legendas::listar(legendas::SERVICO_DIARIO), 'id')));
        $ementaspermitidas = [];
        foreach (self::ementas($eventoids, $userid, $semdesignacao) as $ementa) {
            $ementaspermitidas[(int) $ementa['id']] = true;
        }
        $conteudoementas = [];
        foreach (self::conteudos($eventoids, $userid, [], $semdesignacao) as $conteudo) {
            $conteudoementas[(int) $conteudo['id']] = $conteudo['ementaids'] ?? [];
        }
        $metodologias = array_flip(array_map('intval', $DB->get_fieldset_select(metodologias::TABELA, 'id', '1 = 1')));

        $linhas = [];
        foreach ((array) ($dados['alunos'] ?? []) as $aluno) {
            $aluno = (array) $aluno;
            $alunoid = (int) ($aluno['userid'] ?? 0);
            if (!isset($porid[$alunoid])) {
                throw new \moodle_exception('erro_diario_estudante_ausente', 'local_gestaoacademica');
            }
            $fatos = comum::ids_array($aluno['fatolegendaids'] ?? []);
            $ementas = comum::ids_array($aluno['ementaids'] ?? []);
            $conteudos = comum::ids_array($aluno['conteudoids'] ?? []);
            $metodos = comum::ids_array($aluno['metodologiaids'] ?? []);
            foreach ($fatos as $id) {
                if (!isset($fatosvalidos[$id])) {
                    throw new \moodle_exception('erro_diario_fato_invalido', 'local_gestaoacademica');
                }
            }
            foreach ($ementas as $id) {
                if (!isset($ementaspermitidas[$id])) {
                    throw new \moodle_exception('erro_diario_ementa_invalida', 'local_gestaoacademica');
                }
            }
            foreach ($conteudos as $id) {
                if (!isset($conteudoementas[$id]) || !array_intersect($conteudoementas[$id], $ementas)) {
                    throw new \moodle_exception('erro_diario_conteudo_invalido', 'local_gestaoacademica');
                }
            }
            foreach ($metodos as $id) {
                if (!isset($metodologias[$id])) {
                    throw new \moodle_exception('erro_diario_metodologia_invalida', 'local_gestaoacademica');
                }
            }
            $linhas[$alunoid] = [
                'observacao' => trim((string) ($aluno['observacao'] ?? '')),
                'fatolegendaids' => json_encode($fatos),
                'metodologiaids' => json_encode($metodos),
                'ementaids' => json_encode($ementas),
                'conteudoids' => json_encode($conteudos),
            ];
        }
        if (!$linhas) {
            throw new \moodle_exception('erro_diario_sem_presentes', 'local_gestaoacademica');
        }

        $agora = time();
        $transacao = $DB->start_delegated_transaction();
        foreach ($eventos as $evento) {
            [$inu, $pu] = $DB->get_in_or_equal(array_keys($linhas), SQL_PARAMS_NAMED, 'psu');
            $existentes = [];
            foreach ($DB->get_records_select(self::TABELA, "eventoid = :e AND userid $inu",
                    $pu + ['e' => (int) $evento['id']], '', 'id, userid') as $linha) {
                $existentes[(int) $linha->userid] = (int) $linha->id;
            }
            foreach ($linhas as $alunoid => $campos) {
                $registro = (object) ($campos + [
                    'eventoid' => (int) $evento['id'],
                    'userid' => $alunoid,
                    'courseid' => $cursoid,
                    'data' => (int) $evento['data'],
                    'starttime' => (string) $evento['starttime'],
                    'endtime' => (string) $evento['endtime'],
                    'unidadeids' => json_encode($evento['unidadesdesignadas']),
                    'semdesignacao' => $semdesignacao ? 1 : 0,
                    'docentenome' => $docentenome,
                    'timemodified' => $agora,
                    'usermodified' => $userid,
                ]);
                if (isset($existentes[$alunoid])) {
                    $registro->id = $existentes[$alunoid];
                    $DB->update_record(self::TABELA, $registro);
                } else {
                    $registro->timecreated = $agora;
                    $DB->insert_record(self::TABELA, $registro);
                }
            }
        }
        // Situação acadêmica automática dos discentes gravados (unidade, ementas, conteúdos).
        situacoes_academicas::recalcular_eventos($eventoids, array_keys($linhas), $userid);
        $transacao->allow_commit();
        return count($linhas);
    }

    /**
     * Uma linha gravada, com os ids decodificados.
     *
     * @param \stdClass $linha
     * @return array
     */
    public static function formatar(\stdClass $linha): array {
        return [
            'id' => (int) $linha->id,
            'eventoid' => (int) $linha->eventoid,
            'userid' => (int) $linha->userid,
            'courseid' => (int) $linha->courseid,
            'data' => (int) $linha->data,
            'datacalendario' => date('Y-m-d', (int) $linha->data),
            'starttime' => (string) $linha->starttime,
            'endtime' => (string) $linha->endtime,
            'unidadeids' => comum::ids_array(json_decode((string) $linha->unidadeids, true)),
            'observacao' => (string) ($linha->observacao ?? ''),
            'fatolegendaids' => comum::ids_array(json_decode((string) $linha->fatolegendaids, true)),
            'metodologiaids' => comum::ids_array(json_decode((string) $linha->metodologiaids, true)),
            'ementaids' => comum::ids_array(json_decode((string) $linha->ementaids, true)),
            'conteudoids' => comum::ids_array(json_decode((string) $linha->conteudoids, true)),
            'usermodified' => (int) $linha->usermodified,
            'timemodified' => (int) $linha->timemodified,
            // Registrado pela opção "Sem designação vigente", com o nome do docente.
            'semdesignacao' => (int) ($linha->semdesignacao ?? 0) === 1,
            'docentenome' => (string) ($linha->docentenome ?? ''),
        ];
    }

    /**
     * Trava um recurso do plugin até o fim da requisição (o commit vem depois).
     *
     * @param string $recurso
     * @param string $erro string de erro quando a trava não vem em 10s
     */
    private static function travar(string $recurso, string $erro): void {
        $trava = \core\lock\lock_config::get_lock_factory('local_gestaoacademica')->get_lock($recurso, 10);
        if (!$trava) {
            throw new \moodle_exception($erro, 'local_gestaoacademica');
        }
        \core_shutdown_manager::register_function(static function () use ($trava): void {
            $trava->release();
        });
    }

    /**
     * Algum dos eventos já tem diário registrado por outra pessoa (uma lista por evento).
     *
     * @param int[] $eventoids
     * @param int $userid
     * @return bool
     */
    private static function autores_de_outros(array $eventoids, int $userid): bool {
        global $DB;
        $ids = comum::ids_array($eventoids);
        if (!$ids) {
            return false;
        }
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'pao');
        $params['eu'] = $userid;
        return $DB->record_exists_select(self::TABELA, "eventoid $insql AND usermodified <> :eu", $params);
    }

    /**
     * Quem registrou o diário de cada evento (para a matriz bloquear o evento de outro autor).
     *
     * @param int[] $eventoids
     * @return array<int, int[]> eventoid => userids
     */
    public static function autores_por_eventos(array $eventoids): array {
        global $DB;
        $ids = comum::ids_array($eventoids);
        if (!$ids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'pap');
        $saida = [];
        foreach ($DB->get_recordset_sql("SELECT DISTINCT eventoid, usermodified FROM {" . self::TABELA . "}
                                          WHERE eventoid $insql", $params) as $linha) {
            $saida[(int) $linha->eventoid][] = (int) $linha->usermodified;
        }
        return $saida;
    }

    /**
     * Quantos discentes têm plano gravado em cada evento (selo da matriz e do
     * formato Moderno).
     *
     * @param int[] $eventoids
     * @return array<int, int> eventoid => discentes
     */
    public static function contagem_por_eventos(array $eventoids): array {
        global $DB;
        $ids = comum::ids_array($eventoids);
        if (!$ids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'pce');
        return array_map('intval', $DB->get_records_sql_menu(
            "SELECT eventoid, COUNT(1) FROM {" . self::TABELA . "} WHERE eventoid $insql GROUP BY eventoid", $params));
    }

    /**
     * Registros do plano por discente e evento, com os nomes resolvidos em lote.
     *
     * É a leitura única dos relatórios (discente, docente, diagnóstico, perfil
     * cognitivo, Dashboard e o relatório de diário de aprendizagem).
     *
     * @param array $filtro userid, usermodified, eventoids, desde (data mínima)
     * @return array[] linhas de {@see formatar()} + evento, agenda, fatos, metodologias, ementas, conteudos, nome, registradopor
     */
    public static function registros(array $filtro = []): array {
        global $DB;
        $where = ['1 = 1'];
        $params = [];
        if (!empty($filtro['userid'])) {
            $where[] = 'p.userid = :userid';
            $params['userid'] = (int) $filtro['userid'];
        }
        if (!empty($filtro['usermodified'])) {
            $where[] = 'p.usermodified = :usermodified';
            $params['usermodified'] = (int) $filtro['usermodified'];
        }
        if (!empty($filtro['eventoids'])) {
            [$ine, $pe] = $DB->get_in_or_equal(comum::ids_array($filtro['eventoids']), SQL_PARAMS_NAMED, 'pre');
            $where[] = "p.eventoid $ine";
            $params += $pe;
        }
        if (!empty($filtro['desde'])) {
            $where[] = 'p.data >= :desde';
            $params['desde'] = (int) $filtro['desde'];
        }
        $sql = "SELECT p.*, ev.name AS evento, a.id AS agendaid, a.title AS agenda,
                       " . $DB->sql_fullname('u.firstname', 'u.lastname') . " AS nome, u.email
                  FROM {" . self::TABELA . "} p
             LEFT JOIN {" . programacao::TABELA_EVENTO . "} ev ON ev.id = p.eventoid
             LEFT JOIN {" . programacao::TABELA_DIA . "} d ON d.id = ev.diaid
             LEFT JOIN {" . programacao::TABELA_PROGRAMACAO . "} pg ON pg.id = d.programacaoid
             LEFT JOIN {" . programacao::TABELA_AGENDA . "} a ON a.id = pg.agendaid
             LEFT JOIN {user} u ON u.id = p.userid
                 WHERE " . implode(' AND ', $where) . "
              ORDER BY p.data ASC, p.starttime ASC, p.eventoid ASC, u.lastname ASC, u.firstname ASC";
        $linhas = $DB->get_records_sql($sql, $params);
        if (!$linhas) {
            return [];
        }
        $todos = ['fatolegendaids' => [], 'metodologiaids' => [], 'ementaids' => [], 'conteudoids' => [],
            'unidadeids' => [], 'usuarios' => []];
        $formatadas = [];
        foreach ($linhas as $linha) {
            $f = self::formatar($linha);
            foreach (['fatolegendaids', 'metodologiaids', 'ementaids', 'conteudoids', 'unidadeids'] as $campo) {
                foreach ($f[$campo] as $id) {
                    $todos[$campo][$id] = $id;
                }
            }
            $todos['usuarios'][(int) $linha->usermodified] = (int) $linha->usermodified;
            $formatadas[] = [$f, $linha];
        }
        $buscar = static function (string $tabela, array $ids, string $campos) use ($DB): array {
            return $ids ? $DB->get_records_list($tabela, 'id', array_values($ids), '', $campos) : [];
        };
        $fatos = $buscar(legendas::TABELA_LEGENDA, $todos['fatolegendaids'], 'id, title, sigla');
        $metodos = $buscar(metodologias::TABELA, $todos['metodologiaids'], 'id, title, sigla');
        $ementas = $buscar(self::TABELA_EMENTA, $todos['ementaids'], 'id, title');
        $conteudos = $buscar(self::TABELA_ELEMENTO, $todos['conteudoids'], 'id, title');
        $unidades = $buscar(self::TABELA_UNIDADE, $todos['unidadeids'], 'id, title, sigla');
        $nomes = usuarios::nomes_por_ids(array_values($todos['usuarios']));
        $itens = static function (array $ids, array $registros): array {
            $saida = [];
            foreach ($ids as $id) {
                if (isset($registros[$id])) {
                    $saida[] = ['id' => (int) $id, 'title' => (string) $registros[$id]->title,
                        'sigla' => (string) ($registros[$id]->sigla ?? '')];
                }
            }
            return $saida;
        };
        $saida = [];
        foreach ($formatadas as [$f, $linha]) {
            $saida[] = $f + [
                'evento' => (string) ($linha->evento ?? ''),
                'agendaid' => (int) ($linha->agendaid ?? 0),
                'agenda' => (string) ($linha->agenda ?? ''),
                'nome' => (string) ($linha->nome ?? ''),
                'email' => (string) ($linha->email ?? ''),
                'registradopor' => (string) ($nomes[(int) $linha->usermodified] ?? ''),
                'fatos' => $itens($f['fatolegendaids'], $fatos),
                'metodologias' => $itens($f['metodologiaids'], $metodos),
                'ementas' => $itens($f['ementaids'], $ementas),
                'conteudos' => $itens($f['conteudoids'], $conteudos),
                'unidades' => $itens($f['unidadeids'], $unidades),
            ];
        }
        return $saida;
    }

    /**
     * Diários cadastrados: um por evento, com os discentes registrados nele.
     *
     * É a lista "Diários de aprendizagem cadastrados" do fim do
     * formulário (só a gestão). Lê pela {@see registros()} e agrupa por evento.
     *
     * @return array[] eventoid, data, datacalendario, starttime, endtime, evento, agenda,
     *                 unidades, registradopor, timemodified e discentes
     */
    public static function listar_diarios(): array {
        $grupos = [];
        foreach (self::registros() as $linha) {
            $id = (int) $linha['eventoid'];
            if (!isset($grupos[$id])) {
                $grupos[$id] = [
                    'eventoid' => $id,
                    'data' => $linha['data'],
                    'datacalendario' => $linha['datacalendario'],
                    'starttime' => $linha['starttime'],
                    'endtime' => $linha['endtime'],
                    'evento' => $linha['evento'],
                    'agenda' => $linha['agenda'],
                    'unidades' => [],
                    'registradopor' => [],
                    'timemodified' => 0,
                    'discentes' => [],
                ];
            }
            $g = &$grupos[$id];
            foreach ($linha['unidades'] as $unidade) {
                $g['unidades'][$unidade['id']] = $unidade;
            }
            if ($linha['registradopor'] !== '') {
                // Registro pela opção "Sem designação vigente": o nome do docente gravado e a opção.
                $quem = $linha['semdesignacao']
                    ? ($linha['docentenome'] !== '' ? $linha['docentenome'] : $linha['registradopor'])
                        . ' (sem designação vigente)'
                    : $linha['registradopor'];
                $g['registradopor'][$quem] = $quem;
            }
            $g['timemodified'] = max($g['timemodified'], (int) $linha['timemodified']);
            $g['discentes'][] = [
                'userid' => $linha['userid'],
                'nome' => $linha['nome'],
                'observacao' => $linha['observacao'],
                'fatos' => $linha['fatos'],
                'metodologias' => $linha['metodologias'],
                'ementas' => $linha['ementas'],
                'conteudos' => $linha['conteudos'],
            ];
            unset($g);
        }
        foreach ($grupos as &$g) {
            $g['unidades'] = array_values($g['unidades']);
            $g['registradopor'] = array_values($g['registradopor']);
        }
        unset($g);
        // Os mais recentes primeiro.
        $lista = array_values($grupos);
        usort($lista, static fn(array $a, array $b): int =>
            [$b['datacalendario'], $b['starttime']] <=> [$a['datacalendario'], $a['starttime']]);
        return $lista;
    }

    /**
     * Exclui o diário de um ou mais eventos (o plano de todos os discentes neles).
     *
     * @param int[] $eventoids
     * @return int linhas apagadas
     */
    public static function excluir_diarios(array $eventoids): int {
        global $DB;
        $ids = comum::ids_array($eventoids);
        if (!$ids) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        global $USER;
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'exd');
        $total = $DB->count_records_select(self::TABELA, "eventoid $insql", $params);
        $discentes = $DB->get_fieldset_select(self::TABELA, 'DISTINCT userid', "eventoid $insql", $params);
        $DB->delete_records_select(self::TABELA, "eventoid $insql", $params);
        // Sem o diário, a situação automática dos discentes desses eventos volta a ser recalculada.
        situacoes_academicas::recalcular_eventos($ids, $discentes, (int) $USER->id);
        return $total;
    }

    /**
     * Cascata: evento que sai da programação leva o plano gravado nele.
     *
     * @param int[] $eventoids
     */
    public static function remover_eventos(array $eventoids): void {
        global $DB;
        $ids = comum::ids_array($eventoids);
        if ($ids) {
            global $USER;
            [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'pre');
            $discentes = $DB->get_fieldset_select(self::TABELA, 'DISTINCT userid', "eventoid $insql", $params);
            $DB->delete_records_select(self::TABELA, "eventoid $insql", $params);
            situacoes_academicas::recalcular_eventos($ids, $discentes, (int) ($USER->id ?? 0));
        }
    }

}
