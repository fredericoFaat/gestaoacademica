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
 * Porta de leitura e escrita da tela Avaliação da aprendizagem (gestão curricular).
 *
 * A tela é uma única página do drawer, com a cascata herdada do vínculo do
 * curso: curso acadêmico → projeto pedagógico → currículo → unidade didática →
 * ementa, e depois o curso do Moodle vinculado à unidade. Os projetos saem de
 * `_curso_vinculo` (o do curso), os currículos do mesmo vínculo do projeto, as
 * unidades do `_curriculo_vinculo` do currículo e as ementas das que citam a
 * unidade em `_unidade_curricular_ementa.unidadecurricularids`. Daí saem os
 * estudantes (inscritos no curso e na turma do vínculo), os campos de nota da
 * unidade e da avaliação da unidade, e a réplica da nota de uma atividade do
 * livro de notas. A nota é por unidade didática **e por ementa**: a ementa
 * escolhida na tela (multiseleção) vira mais uma coluna de nota.
 *
 * As notas ficam em `local_gestaoacademica_avaliacao_nota`, uma linha por
 * estudante e por coluna: `avaliacaoid = 0` é a nota da própria unidade e um
 * `avaliacaoid` > 0 é a nota daquela avaliação (cada avaliação cobre uma ou mais
 * unidades didáticas, em `_curriculo_avaliacao.unidadecurricularids`).
 * `ementaid = 0` é a nota sem recorte de ementa; com um id, é a nota daquela
 * ementa da unidade. A nota é anulável: o campo criado pelo botão existe antes
 * de receber valor.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class avaliacao_aprendizagem {
    /** Tabela das notas lançadas. */
    public const TABELA = 'local_gestaoacademica_avaliacao_nota';

    /** Entidade da trilha de auditoria. */
    public const ENTIDADE = 'avaliacao_nota';

    /**
     * Cursos acadêmicos que têm currículo vinculado (os únicos com unidades).
     *
     * @return array id, name e code, em ordem de nome
     */
    public static function cursos(): array {
        global $DB;
        $sql = "SELECT DISTINCT c.id, c.title
                  FROM {local_gestaoacademica_curso} c
                  JOIN {local_gestaoacademica_curso_vinculo} v ON v.cursoid = c.id
                 WHERE v.curriculoid > 0
              ORDER BY c.title ASC, c.id ASC";
        $saida = [];
        foreach ($DB->get_records_sql($sql) as $registro) {
            $saida[] = [
                'id' => (int) $registro->id,
                'name' => (string) $registro->title,
                'title' => (string) $registro->title,
            ];
        }
        return $saida;
    }

    /**
     * Projetos pedagógicos herdados pelo vínculo do curso acadêmico.
     *
     * O projeto vem de `_curso_vinculo`, então a tela nunca oferece um projeto
     * que não esteja ligado ao curso escolhido.
     *
     * @param int $cursoid
     * @return array id, name e title
     */
    public static function projetos(int $cursoid): array {
        global $DB;
        if ($cursoid <= 0) {
            return [];
        }
        $sql = "SELECT DISTINCT p.id, p.title
                  FROM {local_gestaoacademica_curso_vinculo} v
                  JOIN {local_gestaoacademica_projeto_pedagogico} p ON p.id = v.projetoid
                 WHERE v.cursoid = :cursoid
                   AND v.projetoid > 0
              ORDER BY p.title ASC, p.id ASC";
        return self::opcoes($DB->get_records_sql($sql, ['cursoid' => $cursoid]));
    }

    /**
     * Currículos herdados pelos projetos pedagógicos do curso acadêmico.
     *
     * Só entram os pares do vínculo do curso: trocar o projeto troca a lista de
     * currículos, e um currículo de outro projeto não aparece.
     *
     * @param int $cursoid
     * @param int $projetoid
     * @return array id, name e title
     */
    public static function curriculos(int $cursoid, int $projetoid): array {
        global $DB;
        if ($cursoid <= 0 || $projetoid <= 0) {
            return [];
        }
        $sql = "SELECT DISTINCT c.id, c.title
                  FROM {local_gestaoacademica_curso_vinculo} v
                  JOIN {local_gestaoacademica_curriculo} c ON c.id = v.curriculoid
                 WHERE v.cursoid = :cursoid
                   AND v.projetoid = :projetoid
                   AND v.curriculoid > 0
              ORDER BY c.title ASC, c.id ASC";
        return self::opcoes($DB->get_records_sql($sql, [
            'cursoid' => $cursoid,
            'projetoid' => $projetoid,
        ]));
    }

    /**
     * Unidades didáticas herdadas pelo currículo escolhido.
     *
     * @param int $curriculoid
     * @return array id, name e title
     */
    public static function unidades(int $curriculoid): array {
        global $DB;
        if ($curriculoid <= 0) {
            return [];
        }
        $sql = "SELECT DISTINCT u.id, u.title
                  FROM {local_gestaoacademica_unidade_curricular} u
                  JOIN {local_gestaoacademica_curriculo_vinculo} cv ON cv.unidadecurricularid = u.id
                 WHERE cv.curriculoid = :curriculoid
              ORDER BY u.title ASC, u.id ASC";
        return self::opcoes($DB->get_records_sql($sql, ['curriculoid' => $curriculoid]));
    }

    /**
     * Ementas herdadas pela unidade didática escolhida.
     *
     * A ementa guarda as unidades em `unidadecurricularids` (JSON), então a
     * lista reúne as que citam a unidade. `get_records_list()` não serve: a
     * relação é JSON e a interseção é feita em PHP, como no histórico.
     *
     * @param int $unidadeid
     * @return array id, name e title
     */
    public static function ementas(int $unidadeid): array {
        global $DB;
        if ($unidadeid <= 0) {
            return [];
        }
        $saida = [];
        foreach (
            $DB->get_records(
                'local_gestaoacademica_unidade_curricular_ementa',
                null,
                'title ASC, id ASC',
                'id, title, unidadecurricularids'
            ) as $registro
        ) {
            if (!in_array($unidadeid, comum::ids_array($registro->unidadecurricularids), true)) {
                continue;
            }
            $saida[] = [
                'id' => (int) $registro->id,
                'name' => (string) $registro->title,
                'title' => (string) $registro->title,
            ];
        }
        return $saida;
    }

    /**
     * Cursos do Moodle vinculados à unidade no currículo do curso acadêmico.
     *
     * É a lista do terceiro dropdown: o livro de notas e os estudantes saem do
     * curso do Moodle escolhido, porque o vínculo aceita mais de um.
     *
     * @param int $curriculoid currículo herdado pelo projeto
     * @param int $unidadeid unidade didática
     * @return array id, fullname e shortname
     */
    public static function cursos_moodle(int $curriculoid, int $unidadeid): array {
        global $DB;
        if ($curriculoid <= 0 || $unidadeid <= 0) {
            return [];
        }
        $json = $DB->get_fieldset_select(
            'local_gestaoacademica_curriculo_vinculo',
            'courseids',
            'unidadecurricularid = :unidadeid AND curriculoid = :curriculoid',
            [
                'unidadeid' => $unidadeid,
                'curriculoid' => $curriculoid,
            ]
        );
        $courseids = [];
        foreach ($json as $lista) {
            $courseids = array_merge($courseids, comum::ids_array($lista));
        }
        $courseids = array_values(array_unique($courseids));
        if (!$courseids) {
            return [];
        }
        $saida = [];
        foreach ($DB->get_records_list('course', 'id', $courseids, 'fullname ASC', 'id, fullname, shortname') as $curso) {
            if ((int) $curso->id === SITEID) {
                continue;
            }
            $saida[] = [
                'id' => (int) $curso->id,
                'fullname' => (string) $curso->fullname,
                'shortname' => (string) $curso->shortname,
            ];
        }
        return $saida;
    }

    /**
     * Cursos do Moodle vinculados à unidade didática, em qualquer currículo.
     *
     * É a herança usada pela tela: a unidade herda os cursos do vínculo do
     * currículo, e os quizzes saem deles.
     *
     * @param int $unidadeid
     * @return int[]
     */
    public static function cursos_da_unidade(int $unidadeid): array {
        global $DB;
        if ($unidadeid <= 0) {
            return [];
        }
        $courseids = [];
        foreach (
            $DB->get_fieldset_select(
                'local_gestaoacademica_curriculo_vinculo',
                'courseids',
                'unidadecurricularid = :unidadeid',
                ['unidadeid' => $unidadeid]
            ) as $lista
        ) {
            $courseids = array_merge($courseids, comum::ids_array($lista));
        }
        return array_values(array_unique($courseids));
    }

    /**
     * Avaliações da aprendizagem herdadas pelo curso acadêmico.
     *
     * Reúne as avaliações cujas unidades didáticas pertencem a algum currículo
     * do vínculo do curso: ao escolher o curso, a tela já oferece as avaliações
     * dele, sem depender de escolher a unidade primeiro.
     *
     * @param int $cursoid
     * @return array id, name e title
     */
    public static function avaliacoes_do_curso(int $cursoid): array {
        global $DB;
        if ($cursoid <= 0) {
            return [];
        }
        $curriculoids = array_map('intval', $DB->get_fieldset_select(
            'local_gestaoacademica_curso_vinculo',
            'curriculoid',
            'cursoid = :cursoid AND curriculoid > 0',
            ['cursoid' => $cursoid]
        ));
        if (!$curriculoids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($curriculoids, SQL_PARAMS_NAMED, 'cur');
        $unidadeids = array_map('intval', $DB->get_fieldset_select(
            'local_gestaoacademica_curriculo_vinculo',
            'unidadecurricularid',
            "curriculoid $insql",
            $params
        ));
        if (!$unidadeids) {
            return [];
        }
        $saida = [];
        foreach ($DB->get_records('local_gestaoacademica_curriculo_avaliacao', null, 'title ASC, id ASC') as $registro) {
            if (!array_intersect($unidadeids, comum::ids_array($registro->unidadecurricularids))) {
                continue;
            }
            $saida[] = [
                'id' => (int) $registro->id,
                'name' => (string) $registro->title,
                'title' => (string) $registro->title,
            ];
        }
        return $saida;
    }

    /**
     * Quizzes do livro de notas do curso do Moodle escolhido.
     *
     * É a herança do curso: só entram os itens de nota de quiz visíveis, sem os
     * totais de curso e sem os itens ocultos.
     *
     * @param int $courseid
     * @return array id (quiz), quizid, gradeitemid, name e grademax
     */
    public static function quizzes(int $courseid): array {
        global $DB;
        if ($courseid <= 0) {
            return [];
        }
        if (!$DB->get_manager()->table_exists('quiz')) {
            return [];
        }
        $sql = "SELECT gi.id AS gradeitemid, gi.iteminstance AS quizid, gi.itemname, gi.grademax
                  FROM {grade_items} gi
                 WHERE gi.courseid = :courseid
                   AND gi.itemtype = 'mod'
                   AND gi.itemmodule = 'quiz'
                   AND gi.itemnumber = 0
                   AND (gi.hidden IS NULL OR gi.hidden = 0)
              ORDER BY gi.itemname ASC, gi.id ASC";
        $saida = [];
        foreach ($DB->get_records_sql($sql, ['courseid' => $courseid]) as $item) {
            $saida[] = [
                'id' => (int) $item->quizid,
                'quizid' => (int) $item->quizid,
                'gradeitemid' => (int) $item->gradeitemid,
                'name' => (string) $item->itemname,
                'grademax' => (float) $item->grademax,
            ];
        }
        return $saida;
    }

    /**
     * Quiz de cada coluna de nota (ementaid => quizid persistido).
     *
     * A coluna sem quiz caí em 0; a tela usa o mapa para mostrar qual quiz
     * originou a nota daquele campo.
     *
     * @param int $unidadeid
     * @param int $avaliacaoid
     * @param int[] $ementaids ementas da coluna; vazio é a coluna sem recorte
     * @return array<int, int>
     */
    public static function quizzes_das_colunas(int $unidadeid, int $avaliacaoid, array $ementaids = []): array {
        global $DB;
        if ($unidadeid <= 0) {
            return [];
        }
        $ementaids = $ementaids ? comum::ids_array($ementaids) : [0];
        [$insql, $params] = $DB->get_in_or_equal($ementaids, SQL_PARAMS_NAMED, 'emt');
        $params['unidadeid'] = $unidadeid;
        $params['avaliacaoid'] = $avaliacaoid;
        $saida = [];
        $registros = $DB->get_recordset_select(
            self::TABELA,
            "unidadecurricularid = :unidadeid AND avaliacaoid = :avaliacaoid AND ementaid $insql",
            $params,
            '',
            'ementaid, quizid'
        );
        foreach ($registros as $registro) {
            $ementaid = (int) $registro->ementaid;
            if (!isset($saida[$ementaid]) || (int) $registro->quizid > 0) {
                $saida[$ementaid] = (int) $registro->quizid;
            }
        }
        $registros->close();
        return $saida;
    }

    /**
     * Estudantes inscritos no curso do Moodle que também estão na turma do curso.
     *
     * A turma vem do snapshot `turmaids` do vínculo do curso acadêmico e os
     * inscritos do curso do Moodle; o estudante precisa dos dois vínculos e do
     * papel de estudante no curso (§11).
     *
     * @param int $cursoid curso acadêmico
     * @param int $projetoid projeto pedagógico herdado
     * @param int $curriculoid currículo herdado pelo projeto
     * @param int $unidadeid unidade didática
     * @param int $courseid curso do Moodle escolhido
     * @return array id, nome, email e username
     */
    public static function estudantes(
        int $cursoid,
        int $projetoid,
        int $curriculoid,
        int $unidadeid,
        int $courseid
    ): array {
        global $DB;
        $vinculados = array_column(self::cursos_moodle($curriculoid, $unidadeid), 'id');
        if (!in_array($courseid, $vinculados, true)) {
            throw new \moodle_exception('erro_avaliacao_curso_moodle', 'local_gestaoacademica');
        }

        // A turma vem do vínculo do curso escolhido (curso + projeto + currículo),
        // não do curso inteiro: o mesmo curso acadêmico pode ter vínculos com
        // projetos e turmas diferentes.
        $turmaids = [];
        foreach (
            $DB->get_fieldset_select(
                'local_gestaoacademica_curso_vinculo',
                'turmaids',
                'cursoid = :cursoid AND projetoid = :projetoid AND curriculoid = :curriculoid',
                [
                    'cursoid' => $cursoid,
                    'projetoid' => $projetoid,
                    'curriculoid' => $curriculoid,
                ]
            ) as $lista
        ) {
            $turmaids = array_merge($turmaids, comum::ids_array($lista));
        }
        $turmaids = array_values(array_unique($turmaids));
        if (!$turmaids) {
            return [];
        }
        // Índice de participação (GA-11): os estudantes das turmas do vínculo
        // saem de uma consulta indexada, sem decodificar o JSON de cada turma.
        $permitidos = array_fill_keys(
            \local_gestaoacademica\local\servicos\gestor::participantes_das_turmas($turmaids),
            true
        );
        if (!$permitidos) {
            return [];
        }

        $contexto = \context_course::instance($courseid);
        $inscritos = \get_enrolled_users(
            $contexto,
            '',
            0,
            'u.id, u.firstname, u.lastname, u.email, u.username',
            'u.lastname ASC, u.firstname ASC'
        );
        $saida = [];
        foreach ($inscritos as $usuario) {
            $userid = (int) $usuario->id;
            if (!isset($permitidos[$userid]) || !self::eh_estudante($userid, $contexto)) {
                continue;
            }
            $saida[] = [
                'id' => $userid,
                'nome' => fullname($usuario),
                'email' => (string) $usuario->email,
                'username' => (string) $usuario->username,
            ];
        }
        return $saida;
    }

    /**
     * Avaliações da unidade didática (lista do dropdown de avaliação).
     *
     * A avaliação não pertence a um currículo: ela cita as unidades em JSON, então
     * a lista reúne as que incluem a unidade escolhida.
     *
     * @param int $unidadeid
     * @return array id, name e code
     */
    public static function avaliacoes(int $unidadeid): array {
        global $DB;
        if ($unidadeid <= 0) {
            return [];
        }
        $saida = [];
        foreach ($DB->get_records('local_gestaoacademica_curriculo_avaliacao', null, 'title ASC, id ASC') as $registro) {
            $unidades = comum::ids_array($registro->unidadecurricularids);
            if (!in_array($unidadeid, $unidades, true)) {
                continue;
            }
            $saida[] = [
                'id' => (int) $registro->id,
                'name' => (string) $registro->title,
                'title' => (string) $registro->title,
            ];
        }
        return $saida;
    }

    /**
     * Notas lançadas de uma coluna, por estudante.
     *
     * @param int $unidadeid
     * @param int $avaliacaoid 0 para a nota da unidade
     * @param int[] $ementaids ementas da coluna; vazio é a nota sem recorte
     * @return array ementaid => [userid => nota] (null quando o campo está vazio)
     */
    public static function notas(int $unidadeid, int $avaliacaoid, array $ementaids = []): array {
        global $DB;
        $ementaids = $ementaids ? comum::ids_array($ementaids) : [0];
        [$insql, $params] = $DB->get_in_or_equal($ementaids, SQL_PARAMS_NAMED, 'emt');
        $params['unidadeid'] = $unidadeid;
        $params['avaliacaoid'] = $avaliacaoid;
        $registros = $DB->get_records_select(
            self::TABELA,
            "unidadecurricularid = :unidadeid AND avaliacaoid = :avaliacaoid AND ementaid $insql",
            $params,
            '',
            'id, ementaid, userid, nota'
        );
        $saida = [];
        foreach ($registros as $registro) {
            $saida[(int) $registro->ementaid][(int) $registro->userid] = self::nota_do_registro($registro->nota);
        }
        return $saida;
    }

    /**
     * Cria o campo de nota para cada estudante (a linha existe mesmo vazia).
     *
     * O botão da tela chama esta ação: a partir daí cada estudante tem o seu
     * campo numérico, e reabrir a tela devolve os mesmos campos. Repetir a
     * criação não duplica linhas nem apaga as notas já lançadas.
     *
     * @param int $unidadeid
     * @param int $avaliacaoid 0 para a nota da unidade
     * @param int[] $ementaids ementas da coluna; vazio cria a coluna sem recorte
     * @param int[] $userids
     * @param int $autor
     * @return array criados e notas (ementaid => [userid => nota])
     */
    public static function criar_campos(
        int $unidadeid,
        int $avaliacaoid,
        array $ementaids,
        array $userids,
        int $autor,
        int $quizid = 0
    ): array {
        global $DB;
        self::validar_coluna($unidadeid, $avaliacaoid);
        if ($quizid > 0) {
            self::validar_quiz_da_unidade($quizid, $unidadeid);
        }
        $ementaids = $ementaids ? comum::ids_array($ementaids) : [0];
        foreach ($ementaids as $ementaid) {
            self::validar_coluna($unidadeid, $avaliacaoid, $ementaid);
        }
        $userids = comum::ids_array($userids);
        if (!$userids) {
            throw new \moodle_exception('erro_avaliacao_sem_estudantes', 'local_gestaoacademica');
        }

        $agora = time();
        $criados = 0;
        $transacao = $DB->start_delegated_transaction();
        try {
            foreach ($ementaids as $ementaid) {
                foreach ($userids as $userid) {
                    $chave = [
                        'unidadecurricularid' => $unidadeid,
                        'ementaid' => $ementaid,
                        'avaliacaoid' => $avaliacaoid,
                        'userid' => $userid,
                    ];
                    if ($DB->record_exists(self::TABELA, $chave)) {
                        if ($quizid > 0) {
                            $DB->set_field(self::TABELA, 'quizid', $quizid, $chave);
                        }
                        continue;
                    }
                    $DB->insert_record(self::TABELA, (object) ($chave + [
                        'nota' => null,
                        'quizid' => $quizid,
                        'usermodified' => $autor,
                        'timecreated' => $agora,
                        'timemodified' => $agora,
                    ]));
                    $criados++;
                }
            }
            $transacao->allow_commit();
        } catch (\Throwable $e) {
            $transacao->rollback($e);
        }
        return [
            'criados' => $criados,
            'notas' => self::notas($unidadeid, $avaliacaoid, $ementaids),
            'quizzes' => self::quizzes_das_colunas($unidadeid, $avaliacaoid, $ementaids),
        ];
    }

    /**
     * Grava (ou limpa) a nota de um estudante em uma coluna.
     *
     * @param int $unidadeid
     * @param int $avaliacaoid 0 para a nota da unidade
     * @param int $ementaid ementa da coluna (0 = sem recorte de ementa)
     * @param int $userid estudante
     * @param mixed $valor texto digitado (aceita vírgula ou ponto); vazio limpa o campo
     * @param int $autor
     * @return array{id: int, nota: float|null} linha da nota e o valor gravado
     */
    public static function salvar_nota(
        int $unidadeid,
        int $avaliacaoid,
        int $ementaid,
        int $userid,
        $valor,
        int $autor,
        int $quizid = 0
    ): array {
        global $DB;
        self::validar_coluna($unidadeid, $avaliacaoid, $ementaid);
        if ($quizid > 0) {
            self::validar_quiz_da_unidade($quizid, $unidadeid);
        }
        if ($userid <= 0) {
            throw new \moodle_exception('erro_usuario_invalido', 'local_gestaoacademica');
        }
        $nota = self::normalizar_nota($valor);
        $chave = [
            'unidadecurricularid' => $unidadeid,
            'ementaid' => $ementaid,
            'avaliacaoid' => $avaliacaoid,
            'userid' => $userid,
        ];
        $existente = $DB->get_record(self::TABELA, $chave, 'id, quizid');
        if ($existente) {
            $DB->update_record(self::TABELA, (object) [
                'id' => (int) $existente->id,
                'nota' => $nota,
                'quizid' => $quizid > 0 ? $quizid : (int) $existente->quizid,
                'usermodified' => $autor,
                'timemodified' => time(),
            ]);
            return ['id' => (int) $existente->id, 'nota' => $nota];
        }
        $agora = time();
        $id = (int) $DB->insert_record(self::TABELA, (object) ($chave + [
            'nota' => $nota,
            'quizid' => $quizid,
            'usermodified' => $autor,
            'timecreated' => $agora,
            'timemodified' => $agora,
        ]));
        return ['id' => $id, 'nota' => $nota];
    }

    /**
     * Replica a nota de uma atividade do livro de notas nos campos da avaliação.
     *
     * Só entram os estudantes que já têm o campo criado; quem não tem nota na
     * atividade é contado em `semnota` e fica como está. A réplica sobrescreve o
     * valor lançado (§ tela: confirmação antes de gravar).
     *
     * @param int $unidadeid
     * @param int $avaliacaoid avaliação da unidade (> 0)
     * @param int[] $ementaids colunas de ementa; vazio replica a coluna sem recorte
     * @param int $courseid curso do Moodle da atividade
     * @param int $gradeitemid item do livro de notas
     * @param int $autor
     * @return array atualizados e semnota
     */
    public static function replicar(
        int $unidadeid,
        int $avaliacaoid,
        array $ementaids,
        int $courseid,
        int $quizid,
        int $autor
    ): array {
        global $DB;
        self::validar_coluna($unidadeid, $avaliacaoid);
        if ($avaliacaoid <= 0) {
            throw new \moodle_exception('erro_avaliacao_obrigatoria', 'local_gestaoacademica');
        }
        $ementaids = $ementaids ? comum::ids_array($ementaids) : [0];
        foreach ($ementaids as $ementaid) {
            self::validar_coluna($unidadeid, $avaliacaoid, $ementaid);
        }
        $item = self::quiz_do_curso($quizid, $courseid, $unidadeid);
        $linhas = [];
        foreach (
            $DB->get_records(self::TABELA, [
                'unidadecurricularid' => $unidadeid,
                'avaliacaoid' => $avaliacaoid,
            ], '', 'id, ementaid, userid') as $linha
        ) {
            if (in_array((int) $linha->ementaid, $ementaids, true)) {
                $linhas[] = $linha;
            }
        }
        if (!$linhas) {
            throw new \moodle_exception('erro_avaliacao_sem_campos', 'local_gestaoacademica');
        }

        $notas = [];
        foreach ($DB->get_records('grade_grades', ['itemid' => $item->id], '', 'userid, finalgrade') as $nota) {
            if ($nota->finalgrade !== null) {
                $notas[(int) $nota->userid] = round((float) $nota->finalgrade, 2);
            }
        }

        $agora = time();
        $atualizados = 0;
        $semnota = 0;
        $transacao = $DB->start_delegated_transaction();
        try {
            foreach ($linhas as $linha) {
                $userid = (int) $linha->userid;
                if (!isset($notas[$userid])) {
                    $semnota++;
                    continue;
                }
                $DB->update_record(self::TABELA, (object) [
                    'id' => (int) $linha->id,
                    'nota' => $notas[$userid],
                    'quizid' => $quizid,
                    'usermodified' => $autor,
                    'timemodified' => $agora,
                ]);
                $atualizados++;
            }
            $transacao->allow_commit();
        } catch (\Throwable $e) {
            $transacao->rollback($e);
        }
        return [
            'atualizados' => $atualizados,
            'semnota' => $semnota,
            'notas' => self::notas($unidadeid, $avaliacaoid, $ementaids),
        ];
    }

    /**
     * Livro de notas da unidade didática: discentes da turma × avaliações.
     *
     * A cascata é curso acadêmico → projeto pedagógico → currículo → unidade
     * didática. Os discentes vêm da turma do vínculo do curso e as colunas são
     * as avaliações da unidade (as novas, presas ao vínculo, e as antigas que
     * citam a unidade). Cada célula traz a nota já gravada e, quando não há,
     * a soma das notas finais dos quizzes relacionados com a avaliação.
     *
     * @param int $cursoid curso acadêmico
     * @param int $projetoid projeto pedagógico do vínculo
     * @param int $curriculoid currículo do vínculo
     * @param int $unidadeid unidade didática vinculada
     * @return array alunos, avaliações, notas e sugeridas
     */
    public static function livro(int $cursoid, int $projetoid, int $curriculoid, int $unidadeid): array {
        global $DB;
        $vinculo = self::vinculo_do_livro($cursoid, $projetoid, $curriculoid, $unidadeid);

        $tipos = [];
        foreach (
            $DB->get_records(
                'local_gestaoacademica_curriculo_avaliacao_tipo',
                null,
                'title ASC, id ASC',
                'id, title'
            ) as $tipo
        ) {
            $tipos[(int) $tipo->id] = (string) $tipo->title;
        }

        $avaliacoes = [];
        foreach (
            $DB->get_records(
                'local_gestaoacademica_curriculo_avaliacao',
                null,
                'title ASC, id ASC'
            ) as $registro
        ) {
            $dovinculo = (int) $registro->vinculoid === (int) $vinculo->id;
            $legada = (int) $registro->vinculoid === 0
                && in_array($unidadeid, comum::ids_array($registro->unidadecurricularids), true);
            if (!$dovinculo && !$legada) {
                continue;
            }
            $tipoids = comum::ids_array($registro->avaliacaotipoids);
            $quizids = comum::ids_array($registro->quizids);
            $avaliacoes[] = [
                'id' => (int) $registro->id,
                'title' => (string) $registro->title,
                'sigla' => (string) ($registro->sigla ?? ''),
                'avaliacaotipoid' => (int) ($tipoids[0] ?? 0),
                'modalidade' => $tipos[(int) ($tipoids[0] ?? 0)] ?? '',
                'quizids' => $quizids,
                'quizzes' => self::nomes_quizzes($quizids),
                'ementaids' => comum::ids_array($registro->ementaids ?? ''),
            ];
        }
        $avaliacoes = self::com_conteudos($avaliacoes, $vinculo);

        $alunos = self::alunos_do_vinculo($cursoid, $projetoid, $curriculoid);
        $avaliacaoids = array_column($avaliacoes, 'id');
        // Regra da nota da unidade do projeto: com regra, a coluna fixa passa a
        // ser a média ponderada das avaliações de cada modalidade escolhida.
        $regra = projetos::regra($projetoid);
        $notas = self::notas_do_livro($unidadeid, $avaliacaoids);
        $notaunidade = self::notas_da_unidade($unidadeid, $alunos);
        if ($regra) {
            $notaunidade = self::calcular_nota_unidade(
                $regra,
                $avaliacoes,
                $notas,
                array_column($alunos, 'id')
            );
        }

        return [
            'vinculo' => [
                'id' => (int) $vinculo->id,
                'turmaids' => comum::ids_array($vinculo->turmaids),
                'courseids' => comum::ids_array($vinculo->courseids),
            ],
            'alunos' => $alunos,
            'avaliacoes' => $avaliacoes,
            'notas' => (object) $notas,
            'notaunidade' => (object) $notaunidade,
            'notagerada' => (bool) $regra,
            'regranota' => $regra,
            'sugeridas' => (object) self::sugeridas_do_livro($avaliacoes, $alunos),
        ];
    }

    /**
     * Grava o livro de notas da unidade em uma única transação.
     *
     * Cada linha traz a avaliação, o discente e a nota digitada (texto vazio
     * limpa o campo). Só entram avaliações da unidade e discentes da turma do
     * vínculo; o livro da unidade é substituído pelos valores enviados.
     *
     * @param int $cursoid
     * @param int $projetoid
     * @param int $curriculoid
     * @param int $unidadeid
     * @param array $linhas [['avaliacaoid' => int, 'userid' => int, 'nota' => mixed], ...]
     * @param int $autor
     * @return array gravadas, alunos e avaliacoes
     */
    public static function salvar_livro(
        int $cursoid,
        int $projetoid,
        int $curriculoid,
        int $unidadeid,
        array $linhas,
        int $autor
    ): array {
        global $DB;
        $vinculo = self::vinculo_do_livro($cursoid, $projetoid, $curriculoid, $unidadeid);
        $alunos = array_fill_keys(array_column(
            self::alunos_do_vinculo($cursoid, $projetoid, $curriculoid),
            'id'
        ), true);

        // `avaliacaoid = 0` é a nota da própria unidade: a coluna existe sempre,
        // mesmo quando a unidade ainda não tem avaliações cadastradas.
        $permitidas = [0 => []];
        foreach ($DB->get_records('local_gestaoacademica_curriculo_avaliacao', null, '', 'id, vinculoid, quizids, unidadecurricularids') as $registro) {
            $dovinculo = (int) $registro->vinculoid === (int) $vinculo->id;
            $legada = (int) $registro->vinculoid === 0
                && in_array($unidadeid, comum::ids_array($registro->unidadecurricularids), true);
            if ($dovinculo || $legada) {
                $permitidas[(int) $registro->id] = comum::ids_array($registro->quizids);
            }
        }
        if (!$alunos) {
            throw new \moodle_exception('erro_avaliacao_sem_estudantes', 'local_gestaoacademica');
        }

        $agora = time();
        $gravadas = 0;
        $transacao = $DB->start_delegated_transaction();
        try {
            foreach ($linhas as $linha) {
                $avaliacaoid = (int) ($linha['avaliacaoid'] ?? 0);
                $userid = (int) ($linha['userid'] ?? 0);
                if (!isset($permitidas[$avaliacaoid])) {
                    throw new \moodle_exception('erro_avaliacao_avaliacao', 'local_gestaoacademica');
                }
                if (!isset($alunos[$userid])) {
                    throw new \moodle_exception('erro_usuario_invalido', 'local_gestaoacademica');
                }
                $nota = self::normalizar_nota($linha['nota'] ?? '');
                $quizids = $permitidas[$avaliacaoid];
                $quizid = count($quizids) === 1 ? (int) $quizids[0] : 0;
                $chave = [
                    'unidadecurricularid' => $unidadeid,
                    'ementaid' => 0,
                    'avaliacaoid' => $avaliacaoid,
                    'userid' => $userid,
                ];
                $existente = $DB->get_record(self::TABELA, $chave, 'id');
                if ($existente) {
                    $DB->update_record(self::TABELA, (object) [
                        'id' => (int) $existente->id,
                        'nota' => $nota,
                        'quizid' => $quizid,
                        'usermodified' => $autor,
                        'timemodified' => $agora,
                    ]);
                } else {
                    $DB->insert_record(self::TABELA, (object) ($chave + [
                        'nota' => $nota,
                        'quizid' => $quizid,
                        'usermodified' => $autor,
                        'timecreated' => $agora,
                        'timemodified' => $agora,
                    ]));
                }
                $gravadas++;
            }
            $transacao->allow_commit();
        } catch (\Throwable $e) {
            $transacao->rollback($e);
        }

        return [
            'gravadas' => $gravadas,
            'notasgeradas' => self::gerar_nota_unidade(
                $cursoid,
                $projetoid,
                $curriculoid,
                $unidadeid,
                array_keys($alunos),
                $autor
            ),
            'alunos' => count($alunos),
            // A chave 0 é a nota da unidade, não uma avaliação da lista.
            'avaliacoes' => max(0, count($permitidas) - 1),
        ];
    }

    /**
     * Livros de notas já criados (unidades com campos de nota no banco).
     *
     * O livro é a unidade didática do vínculo: não existe tabela própria de
     * livro, a existência dos campos em `_avaliacao_nota` é o que o cadastra.
     * A lista serve ao item **Novo livro de notas** da sidebar, com o contexto
     * herdado do vínculo do curso para abrir a matriz na tela.
     *
     * @return array
     */
    public static function listar_livros(): array {
        global $DB;
        $sql = "SELECT n.unidadecurricularid AS unidadeid,
                       COUNT(*) AS campos,
                       COUNT(n.nota) AS notas,
                       COUNT(DISTINCT n.userid) AS discentes,
                       COUNT(DISTINCT CASE WHEN n.avaliacaoid > 0 THEN n.avaliacaoid END) AS avaliacoes,
                       MAX(n.timemodified) AS timemodified
                  FROM {local_gestaoacademica_avaliacao_nota} n
              GROUP BY n.unidadecurricularid
              ORDER BY MAX(n.timemodified) DESC, n.unidadecurricularid ASC";
        $saida = [];
        foreach ($DB->get_records_sql($sql) as $registro) {
            $unidadeid = (int) $registro->unidadeid;
            $unidade = $DB->get_record(
                'local_gestaoacademica_unidade_curricular',
                ['id' => $unidadeid],
                'id, title, sigla',
                IGNORE_MISSING
            );
            if (!$unidade) {
                continue;
            }
            // O mesmo livro pode aparecer em mais de um vínculo; a nota é da
            // unidade, então a lista mostra um contexto (o primeiro) e não
            // duplica o mesmo livro por curso.
            $contexto = self::contexto_da_unidade($unidadeid);
            $saida[] = [
                'id' => $unidadeid,
                'unidadeid' => $unidadeid,
                'unidadenome' => (string) $unidade->title,
                'unidadesigla' => (string) ($unidade->sigla ?? ''),
                'cursoid' => $contexto ? (int) $contexto->cursoid : 0,
                'cursonome' => $contexto ? (string) $contexto->cursonome : '',
                'projetoid' => $contexto ? (int) $contexto->projetoid : 0,
                'projetonome' => $contexto ? (string) $contexto->projetonome : '',
                'curriculoid' => $contexto ? (int) $contexto->curriculoid : 0,
                'curriculonome' => $contexto ? (string) $contexto->curriculonome : '',
                'discentes' => (int) $registro->discentes,
                'notas' => (int) $registro->notas,
                'campos' => (int) $registro->campos,
                'avaliacoes' => (int) $registro->avaliacoes,
                'timemodified' => (int) $registro->timemodified,
                'vinculado' => (bool) $contexto,
            ];
        }
        return $saida;
    }

    /**
     * Exclui livros de notas (as notas lançadas na unidade didática).
     *
     * Não existe tabela própria de livro: excluir o livro é apagar as linhas de
     * `_avaliacao_nota` da unidade, na mesma transação. A trilha de auditoria é
     * gravada pela API, uma linha por operação (§10).
     *
     * @param int[] $unidadeids unidades didáticas dos livros escolhidos
     * @return array livros e notas excluídas
     */
    public static function excluir_livros(array $unidadeids): array {
        global $DB;
        $unidadeids = comum::ids_array($unidadeids);
        if (!$unidadeids) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $notas = (int) $DB->count_records_list(self::TABELA, 'unidadecurricularid', $unidadeids);
        $transacao = $DB->start_delegated_transaction();
        try {
            $DB->delete_records_list(self::TABELA, 'unidadecurricularid', $unidadeids);
            $transacao->allow_commit();
        } catch (\Throwable $e) {
            $transacao->rollback($e);
        }
        return ['livros' => count($unidadeids), 'notas' => $notas];
    }

    /**
     * Linhas do CSV do livro de notas, no formato longo (uma nota por linha).
     *
     * A matriz da tela tem uma coluna por avaliação, mas o CSV precisa de um
     * cabeçalho fixo: cada linha identifica o contexto, o discente, a avaliação
     * (vazia para a nota da unidade) e a nota. A importação usa o mesmo arquivo.
     *
     * @return array
     */
    public static function linhas_csv(): array {
        global $DB;
        $saida = [];
        $contextos = [];
        $tokensunidade = [];
        $usuarios = [];
        $avaliacoes = [];
        $registros = $DB->get_records(
            self::TABELA,
            null,
            'unidadecurricularid ASC, avaliacaoid ASC, userid ASC, id ASC',
            'id, unidadecurricularid, avaliacaoid, userid, nota'
        );
        foreach ($registros as $registro) {
            $unidadeid = (int) $registro->unidadecurricularid;
            if (!array_key_exists($unidadeid, $contextos)) {
                $contextos[$unidadeid] = self::contexto_da_unidade($unidadeid);
            }
            $contexto = $contextos[$unidadeid];
            if (!$contexto) {
                continue;
            }
            // O contexto é o mesmo para todas as notas da unidade: resolve os
            // tokens uma vez, não uma vez por linha da matriz.
            if (!isset($tokensunidade[$unidadeid])) {
                $tokensunidade[$unidadeid] = [
                    self::token_registro('local_gestaoacademica_curso', (int) $contexto->cursoid),
                    self::token_registro('local_gestaoacademica_projeto_pedagogico', (int) $contexto->projetoid),
                    self::token_registro('local_gestaoacademica_curriculo', (int) $contexto->curriculoid),
                    self::token_registro('local_gestaoacademica_unidade_curricular', $unidadeid),
                ];
            }
            $userid = (int) $registro->userid;
            if (!isset($usuarios[$userid])) {
                $usuarios[$userid] = (string) $DB->get_field('user', 'username', ['id' => $userid]);
            }
            if ($usuarios[$userid] === '') {
                continue;
            }
            $avaliacaoid = (int) $registro->avaliacaoid;
            $avaliacao = '';
            if ($avaliacaoid > 0) {
                if (!isset($avaliacoes[$avaliacaoid])) {
                    $avaliacoes[$avaliacaoid] = self::token_registro(
                        'local_gestaoacademica_curriculo_avaliacao',
                        $avaliacaoid
                    );
                }
                $avaliacao = $avaliacoes[$avaliacaoid];
                if ($avaliacao === '') {
                    continue;
                }
            }
            $tokens = $tokensunidade[$unidadeid];
            $saida[] = [
                'livro_notas',
                (int) $registro->id,
                $tokens[0],
                $tokens[1],
                $tokens[2],
                $tokens[3],
                $usuarios[$userid],
                $avaliacao,
                self::formatar_nota($registro->nota),
            ];
        }
        return $saida;
    }

    /**
     * Grava uma linha do CSV do livro de notas.
     *
     * Os tokens aceitam Título, `Título#id` ou id, como nas demais etapas. O
     * discente entra pelo username; a nota vazia limpa o campo. A gravação usa
     * a mesma porta do formulário, que valida o vínculo e a turma.
     *
     * @param array $linha
     * @param int $autor
     * @return array
     */
    public static function salvar_linha_csv(array $linha, int $autor): array {
        $cursoid = self::id_por_token(
            (string) ($linha['curso'] ?? ''),
            'local_gestaoacademica_curso'
        );
        $projetoid = self::id_por_token(
            (string) ($linha['projeto'] ?? ''),
            'local_gestaoacademica_projeto_pedagogico'
        );
        $curriculoid = self::id_por_token(
            (string) ($linha['curriculo'] ?? ''),
            'local_gestaoacademica_curriculo'
        );
        $unidadeid = self::id_por_token(
            (string) ($linha['unidade'] ?? ''),
            'local_gestaoacademica_unidade_curricular'
        );
        if ($cursoid <= 0 || $projetoid <= 0 || $curriculoid <= 0 || $unidadeid <= 0) {
            throw new \moodle_exception('erro_avaliacao_csv_contexto', 'local_gestaoacademica');
        }
        $avaliacaotoken = trim((string) ($linha['avaliacao'] ?? ''));
        $avaliacaoid = 0;
        if ($avaliacaotoken !== '') {
            $avaliacaoid = self::id_por_token(
                $avaliacaotoken,
                'local_gestaoacademica_curriculo_avaliacao'
            );
            if ($avaliacaoid <= 0) {
                throw new \moodle_exception('erro_avaliacao_avaliacao', 'local_gestaoacademica');
            }
        }
        $userid = self::id_por_token((string) ($linha['discente'] ?? ''), 'user', 'username');
        if ($userid <= 0) {
            throw new \moodle_exception('erro_usuario_invalido', 'local_gestaoacademica');
        }
        return self::salvar_livro(
            $cursoid,
            $projetoid,
            $curriculoid,
            $unidadeid,
            [[
                'avaliacaoid' => $avaliacaoid,
                'userid' => $userid,
                'nota' => $linha['nota'] ?? '',
            ]],
            $autor
        );
    }

    /**
     * Linha de exemplo do CSV: primeiro vínculo e primeiro discente da turma.
     *
     * @return array colunas curso, projeto, currículo, unidade, discente, avaliação e nota
     */
    public static function exemplo_csv(): array {
        global $DB;
        $sql = "SELECT cv.unidadecurricularid, v.cursoid, v.projetoid, v.curriculoid
                  FROM {local_gestaoacademica_curriculo_vinculo} cv
                  JOIN {local_gestaoacademica_curso_vinculo} v ON v.curriculoid = cv.curriculoid
              ORDER BY cv.id ASC";
        $registro = $DB->get_record_sql($sql, null, IGNORE_MULTIPLE);
        if (!$registro) {
            return ['', '', '', '', '', '', ''];
        }
        $alunos = self::alunos_do_vinculo(
            (int) $registro->cursoid,
            (int) $registro->projetoid,
            (int) $registro->curriculoid
        );
        $aluno = $alunos ? reset($alunos) : null;
        $username = $aluno
            ? (string) $DB->get_field('user', 'username', ['id' => (int) $aluno['id']])
            : '';
        return [
            self::token_registro('local_gestaoacademica_curso', (int) $registro->cursoid),
            self::token_registro('local_gestaoacademica_projeto_pedagogico', (int) $registro->projetoid),
            self::token_registro('local_gestaoacademica_curriculo', (int) $registro->curriculoid),
            self::token_registro(
                'local_gestaoacademica_unidade_curricular',
                (int) $registro->unidadecurricularid
            ),
            $username,
            '',
            '',
        ];
    }

    /**
     * Primeiro vínculo do curso/projeto/currículo da unidade didática.
     *
     * @param int $unidadeid
     * @return \stdClass|false
     */
    private static function contexto_da_unidade(int $unidadeid): \stdClass|false {
        global $DB;
        $sql = "SELECT v.cursoid, c.title AS cursonome,
                       v.projetoid, p.title AS projetonome,
                       v.curriculoid, cu.title AS curriculonome
                  FROM {local_gestaoacademica_curriculo_vinculo} cv
                  JOIN {local_gestaoacademica_curso_vinculo} v ON v.curriculoid = cv.curriculoid
                  JOIN {local_gestaoacademica_curso} c ON c.id = v.cursoid
                  JOIN {local_gestaoacademica_projeto_pedagogico} p ON p.id = v.projetoid
                  JOIN {local_gestaoacademica_curriculo} cu ON cu.id = v.curriculoid
                 WHERE cv.unidadecurricularid = :unidadeid
              ORDER BY v.id ASC, cv.id ASC";
        return $DB->get_record_sql($sql, ['unidadeid' => $unidadeid], IGNORE_MULTIPLE);
    }

    /**
     * Id de um registro por Título, `Título#id` ou id.
     *
     * @param string $token
     * @param string $tabela
     * @param string $campo
     * @return int 0 quando não existe ou o nome é ambíguo
     */
    private static function id_por_token(string $token, string $tabela, string $campo = 'title'): int {
        $resolucao = csv::resolver_ids(trim($token), $tabela, $campo);
        return (int) ($resolucao['ids'][0] ?? 0);
    }

    /**
     * Token de um registro: Título#id quando o Título se repete.
     *
     * @param string $tabela
     * @param int $id
     * @return string
     */
    private static function token_registro(string $tabela, int $id): string {
        global $DB;
        $registro = $DB->get_record($tabela, ['id' => $id], 'id, title', IGNORE_MISSING);
        if (!$registro) {
            return '';
        }
        $repetido = $DB->count_records($tabela, ['title' => $registro->title]) > 1;
        return $repetido ? $registro->title . '#' . $registro->id : (string) $registro->title;
    }

    /**
     * Nota no CSV: vírgula decimal e sem zeros inúteis; vazia quando nula.
     *
     * @param mixed $valor
     * @return string
     */
    private static function formatar_nota($valor): string {
        if ($valor === null || $valor === '') {
            return '';
        }
        return rtrim(rtrim(number_format((float) $valor, 2, ',', ''), '0'), ',');
    }

    /**
     * Discentes da turma do vínculo do curso (curso + projeto + currículo).
     *
     * A turma é o snapshot `turmaids` do vínculo, como no Relatório
     * discente; não depende de um curso do Moodle escolhido na tela.
     *
     * @param int $cursoid
     * @param int $projetoid
     * @param int $curriculoid
     * @return array id, nome e email
     */
    private static function alunos_do_vinculo(int $cursoid, int $projetoid, int $curriculoid): array {
        global $DB;
        $turmaids = [];
        foreach (
            $DB->get_fieldset_select(
                'local_gestaoacademica_curso_vinculo',
                'turmaids',
                'cursoid = :cursoid AND projetoid = :projetoid AND curriculoid = :curriculoid',
                [
                    'cursoid' => $cursoid,
                    'projetoid' => $projetoid,
                    'curriculoid' => $curriculoid,
                ]
            ) as $lista
        ) {
            $turmaids = array_merge($turmaids, comum::ids_array($lista));
        }
        $turmaids = array_values(array_unique($turmaids));
        if (!$turmaids) {
            return [];
        }
        $userids = gestor::participantes_das_turmas($turmaids);
        if (!$userids) {
            return [];
        }
        $saida = [];
        foreach (
            $DB->get_records_list(
                'user',
                'id',
                $userids,
                'lastname ASC, firstname ASC',
                'id, firstname, lastname, email, deleted, username'
            ) as $usuario
        ) {
            if ((int) $usuario->deleted !== 0 || $usuario->username === 'guest') {
                continue;
            }
            $saida[] = [
                'id' => (int) $usuario->id,
                'nome' => fullname($usuario),
                'email' => (string) $usuario->email,
            ];
        }
        return $saida;
    }

    /**
     * Notas já gravadas no livro da unidade, por avaliação e discente.
     *
     * A célula do livro usa `ementaid = 0`; as linhas antigas com ementa também
     * são lidas para não esconder nota já lançada.
     *
     * @param int $unidadeid
     * @param int[] $avaliacaoids
     * @return array avaliacaoid => [userid => nota]
     */
    private static function notas_do_livro(int $unidadeid, array $avaliacaoids): array {
        global $DB;
        if (!$avaliacaoids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($avaliacaoids, SQL_PARAMS_NAMED, 'avl');
        $params['unidadeid'] = $unidadeid;
        $saida = [];
        // O `id` vai primeiro: get_records_select() indexa pela primeira coluna,
        // e com `avaliacaoid` ali sobrava uma nota por avaliação (a do último
        // discente) — a nota da unidade gerada pela regra saía só para ele.
        foreach (
            $DB->get_records_select(
                self::TABELA,
                "unidadecurricularid = :unidadeid AND avaliacaoid $insql",
                $params,
                'avaliacaoid ASC, ementaid ASC, id ASC',
                'id, avaliacaoid, ementaid, userid, nota'
            ) as $registro
        ) {
            $avaliacaoid = (int) $registro->avaliacaoid;
            $userid = (int) $registro->userid;
            if (!isset($saida[$avaliacaoid][$userid])) {
                $saida[$avaliacaoid][$userid] = self::nota_do_registro($registro->nota);
            }
        }
        return $saida;
    }

    /**
     * Nota da própria unidade didática, por discente.
     *
     * É a coluna "Nota da unidade" da matriz (`avaliacaoid = 0`). As linhas
     * antigas com ementa também são lidas para não esconder nota já lançada.
     *
     * @param int $unidadeid
     * @param array $alunos
     * @return array userid => nota
     */
    private static function notas_da_unidade(int $unidadeid, array $alunos): array {
        global $DB;
        if (!$alunos) {
            return [];
        }
        $userids = array_column($alunos, 'id');
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'und');
        $params['unidadeid'] = $unidadeid;
        $saida = [];
        foreach (
            $DB->get_records_select(
                self::TABELA,
                "unidadecurricularid = :unidadeid AND avaliacaoid = 0 AND userid $insql",
                $params,
                'ementaid ASC, id ASC',
                'id, userid, ementaid, nota'
            ) as $registro
        ) {
            $userid = (int) $registro->userid;
            if (!isset($saida[$userid])) {
                $saida[$userid] = self::nota_do_registro($registro->nota);
            }
        }
        return $saida;
    }

    /**
     * Nota da unidade gerada pela regra do projeto (média ponderada).
     *
     * Cada modalidade da regra tem um peso: a média das notas do estudante nas
     * avaliações daquela modalidade entra multiplicada pelo peso, e o total é
     * dividido pela soma dos pesos das modalidades em que ele tem nota. Sem
     * nota em nenhuma modalidade da regra, a nota gerada é nula (não é zero).
     *
     * @param array $regra lista de {tipoid, peso}
     * @param array $avaliacoes avaliações da unidade com id e avaliacaotipoid
     * @param array $notas avaliacaoid => [userid => nota]
     * @param int[] $alunos discentes do vínculo (entram mesmo sem nota, com null)
     * @return array userid => nota gerada (null quando não há nota)
     */
    public static function calcular_nota_unidade(
        array $regra,
        array $avaliacoes,
        array $notas,
        array $alunos = []
    ): array {
        $portipo = [];
        foreach ($avaliacoes as $avaliacao) {
            $tipoid = (int) ($avaliacao['avaliacaotipoid'] ?? 0);
            if ($tipoid > 0) {
                $portipo[$tipoid][] = (int) $avaliacao['id'];
            }
        }
        $userids = array_fill_keys(comum::ids_array($alunos), true);
        foreach ($notas as $porusuario) {
            foreach (array_keys($porusuario) as $userid) {
                $userids[(int) $userid] = true;
            }
        }
        $saida = [];
        foreach (array_keys($userids) as $userid) {
            $soma = 0.0;
            $pesos = 0.0;
            foreach ($regra as $item) {
                $medias = [];
                foreach ($portipo[(int) $item['tipoid']] ?? [] as $avaliacaoid) {
                    $nota = $notas[$avaliacaoid][$userid] ?? null;
                    if ($nota !== null) {
                        $medias[] = (float) $nota;
                    }
                }
                if (!$medias) {
                    continue;
                }
                $peso = (float) $item['peso'];
                $soma += (array_sum($medias) / count($medias)) * $peso;
                $pesos += $peso;
            }
            $saida[$userid] = $pesos > 0 ? round($soma / $pesos, 2) : null;
        }
        return $saida;
    }

    /**
     * Grava a nota da unidade gerada pela regra do projeto.
     *
     * Chamada ao salvar o livro, depois que as notas das avaliações estão
     * gravadas: a nota gerada é a que o Relatório discente, os
     * relatórios e a própria matriz passam a ler. Sem regra, nada é gravado e a
     * coluna continua manual.
     *
     * @param int $cursoid
     * @param int $projetoid
     * @param int $curriculoid
     * @param int $unidadeid
     * @param int[] $userids discentes da turma do vínculo
     * @param int $autor
     * @return int quantas notas foram geradas
     */
    public static function gerar_nota_unidade(
        int $cursoid,
        int $projetoid,
        int $curriculoid,
        int $unidadeid,
        array $userids,
        int $autor
    ): int {
        global $DB;
        $livro = self::livro($cursoid, $projetoid, $curriculoid, $unidadeid);
        if (empty($livro['notagerada'])) {
            return 0;
        }
        $permitidos = array_fill_keys(comum::ids_array($userids), true);
        $agora = time();
        $geradas = 0;
        $transacao = $DB->start_delegated_transaction();
        try {
            foreach ($livro['notaunidade'] as $userid => $nota) {
                $userid = (int) $userid;
                if (!isset($permitidos[$userid])) {
                    continue;
                }
                $chave = [
                    'unidadecurricularid' => $unidadeid,
                    'ementaid' => 0,
                    'avaliacaoid' => 0,
                    'userid' => $userid,
                ];
                $existente = $DB->get_record(self::TABELA, $chave, 'id');
                if ($existente) {
                    $DB->update_record(self::TABELA, (object) [
                        'id' => (int) $existente->id,
                        'nota' => $nota,
                        'usermodified' => $autor,
                        'timemodified' => $agora,
                    ]);
                } else {
                    $DB->insert_record(self::TABELA, (object) ($chave + [
                        'nota' => $nota,
                        'quizid' => 0,
                        'usermodified' => $autor,
                        'timecreated' => $agora,
                        'timemodified' => $agora,
                    ]));
                }
                $geradas++;
            }
            $transacao->allow_commit();
        } catch (\Throwable $e) {
            $transacao->rollback($e);
            throw $e;
        }
        return $geradas;
    }

    /**
     * Notas sugeridas pelos quizzes de cada avaliação, por discente.
     *
     * A avaliação pode ter mais de um quiz; a nota da célula é a soma das notas
     * finais deles (o que o conjunto de quizzes vale na avaliação). Sem nota em
     * nenhum quiz, a sugestão fica nula.
     *
     * @param array $avaliacoes avaliações com id e quizids
     * @param array $alunos discentes da turma
     * @return array avaliacaoid => [userid => nota]
     */
    private static function sugeridas_do_livro(array $avaliacoes, array $alunos): array {
        global $DB;
        $quizids = [];
        foreach ($avaliacoes as $avaliacao) {
            $quizids = array_merge($quizids, $avaliacao['quizids']);
        }
        $quizids = array_values(array_unique(array_map('intval', $quizids)));
        if (!$quizids || !$alunos) {
            return [];
        }
        if (!$DB->get_manager()->table_exists('grade_items')) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($quizids, SQL_PARAMS_NAMED, 'qzz');
        $sql = "SELECT gg.userid, gi.iteminstance AS quizid, gg.finalgrade
                  FROM {grade_grades} gg
                  JOIN {grade_items} gi ON gi.id = gg.itemid
                 WHERE gi.itemtype = 'mod'
                   AND gi.itemmodule = 'quiz'
                   AND gi.itemnumber = 0
                   AND gi.iteminstance $insql
                   AND gg.finalgrade IS NOT NULL";
        // `get_records_sql()` usa a primeira coluna como chave do array: com
        // `gg.userid` na frente, as notas do mesmo estudante em quizzes
        // diferentes colapsavam em uma só e só a última avaliação recebia
        // sugestão. O recordset preserva uma linha por estudante e quiz.
        $porquiz = [];
        $registros = $DB->get_recordset_sql($sql, $params);
        foreach ($registros as $nota) {
            $porquiz[(int) $nota->quizid][(int) $nota->userid] = (float) $nota->finalgrade;
        }
        $registros->close();
        $permitidos = array_fill_keys(array_column($alunos, 'id'), true);
        $saida = [];
        foreach ($avaliacoes as $avaliacao) {
            foreach ($permitidos as $userid => $ignorado) {
                $soma = 0.0;
                $achou = false;
                foreach ($avaliacao['quizids'] as $quizid) {
                    if (isset($porquiz[(int) $quizid][$userid])) {
                        $soma += $porquiz[(int) $quizid][$userid];
                        $achou = true;
                    }
                }
                if ($achou) {
                    $saida[(int) $avaliacao['id']][(int) $userid] = round($soma, 2);
                }
            }
        }
        return $saida;
    }

    /**
     * Conteúdos curriculares de cada avaliação do livro, por duas fontes.
     *
     * - **ementa**: os conteúdos das ementas escolhidas na avaliação, na ordem do
     *   currículo (`_curriculo_vinculo.ordemementas`) e, no resto, por Título;
     * - **quiz**: os conteúdos que o classificador relaciona às questões dos
     *   quizzes da avaliação (`_classificador_relacao`, `tiporelacao =
     *   conteudo`), por qualquer versão da questão no quiz.
     *
     * O conteúdo que vem pelas duas fontes aparece uma vez, com `origem = ambos`.
     * Somente leitura: nada aqui é gravado.
     *
     * @param array $avaliacoes avaliações do livro (com `ementaids` e `quizids`)
     * @param \stdClass $vinculo vínculo do currículo da unidade
     * @return array as avaliações com `conteudos` [{id, title, teoria, pratica, origem}]
     */
    private static function com_conteudos(array $avaliacoes, \stdClass $vinculo): array {
        global $DB;
        if (!$avaliacoes) {
            return [];
        }
        $elementos = [];
        foreach ($DB->get_records(unidades::TABELA_ELEMENTO, null, 'title ASC, id ASC',
                'id, title, ementaids, teoria, pratica') as $registro) {
            $elementos[(int) $registro->id] = $registro;
        }
        // Conteúdos de cada ementa, na ordem do currículo e depois por Título.
        $ordem = [];
        foreach (curriculos::ordem_ementas_gravada($vinculo->ordemementas ?? null) as $item) {
            $ordem[(int) $item['ementaid']] = array_flip($item['conteudoids']);
        }
        $porementa = [];
        foreach ($elementos as $id => $registro) {
            foreach (comum::ids_array($registro->ementaids) as $ementaid) {
                $porementa[$ementaid][] = $id;
            }
        }
        // Desempate por Título com o collator do Moodle: a collation do banco (e
        // o strcmp) compara bytes e põe "Cálculo" depois de "Continuidade".
        $titulos = array_map(static fn(\stdClass $registro): string => (string) $registro->title, $elementos);
        \core_collator::asort($titulos, \core_collator::SORT_NATURAL);
        $alfabetica = array_flip(array_keys($titulos));
        foreach ($porementa as $ementaid => $ids) {
            $posicao = $ordem[$ementaid] ?? [];
            usort($ids, static fn(int $a, int $b): int =>
                (($posicao[$a] ?? PHP_INT_MAX) <=> ($posicao[$b] ?? PHP_INT_MAX))
                ?: ($alfabetica[$a] <=> $alfabetica[$b]));
            $porementa[$ementaid] = $ids;
        }
        $porquiz = self::conteudos_dos_quizzes(array_merge(...array_column($avaliacoes, 'quizids')));

        foreach ($avaliacoes as $indice => $avaliacao) {
            $origens = [];
            // Ementas na ordem do currículo, quando a avaliação as escolheu.
            $posicaoementa = array_flip(array_map(static fn(array $item): int => (int) $item['ementaid'],
                curriculos::ordem_ementas_gravada($vinculo->ordemementas ?? null)));
            $ementas = $avaliacao['ementaids'];
            usort($ementas, static fn(int $a, int $b): int =>
                ($posicaoementa[$a] ?? PHP_INT_MAX) <=> ($posicaoementa[$b] ?? PHP_INT_MAX) ?: $a <=> $b);
            foreach ($ementas as $ementaid) {
                foreach ($porementa[$ementaid] ?? [] as $id) {
                    $origens[$id] ??= 'ementa';
                }
            }
            foreach ($avaliacao['quizids'] as $quizid) {
                foreach ($porquiz[$quizid] ?? [] as $id) {
                    if (!isset($elementos[$id])) {
                        continue;
                    }
                    $origens[$id] = isset($origens[$id]) && $origens[$id] !== 'quiz' ? 'ambos' : 'quiz';
                }
            }
            $conteudos = [];
            foreach ($origens as $id => $origem) {
                $registro = $elementos[$id];
                $conteudos[] = [
                    'id' => (int) $id,
                    'title' => (string) $registro->title,
                    'teoria' => !empty($registro->teoria),
                    'pratica' => !empty($registro->pratica),
                    'origem' => $origem,
                ];
            }
            $avaliacoes[$indice]['conteudos'] = $conteudos;
        }
        return $avaliacoes;
    }

    /**
     * Conteúdos curriculares relacionados às questões de cada quiz.
     *
     * Quiz → slots → `question_references` → todas as versões da entrada do
     * banco → relação do classificador. Questão aleatória (sem referência fixa)
     * fica de fora: não há uma questão para classificar.
     *
     * @param int[] $quizids
     * @return array<int, int[]> quizid => ids dos conteúdos, sem repetição
     */
    private static function conteudos_dos_quizzes(array $quizids): array {
        global $DB;
        $quizids = comum::ids_array($quizids);
        if (!$quizids || !$DB->get_manager()->table_exists('quiz_slots')) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($quizids, SQL_PARAMS_NAMED, 'qzc');
        $params['componente'] = 'mod_quiz';
        $params['area'] = 'slot';
        $params['tiporelacao'] = classificador::CONTEUDO;
        $sql = "SELECT DISTINCT qs.quizid, r.relacaoid
                  FROM {quiz_slots} qs
                  JOIN {question_references} qr ON qr.itemid = qs.id
                       AND qr.component = :componente AND qr.questionarea = :area
                  JOIN {question_versions} qv ON qv.questionbankentryid = qr.questionbankentryid
                  JOIN {" . classificador::TABELA . "} r ON r.questionid = qv.questionid
                       AND r.tiporelacao = :tiporelacao
                 WHERE qs.quizid $insql";
        $saida = [];
        // Recordset: o par (quiz, conteúdo) repete o quiz, e get_records_sql
        // indexaria pela primeira coluna.
        $registros = $DB->get_recordset_sql($sql, $params);
        foreach ($registros as $registro) {
            $saida[(int) $registro->quizid][(int) $registro->relacaoid] = (int) $registro->relacaoid;
        }
        $registros->close();
        return array_map('array_values', $saida);
    }

    /**
     * Nomes dos quizzes relacionados com uma avaliação.
     *
     * @param int[] $quizids
     * @return string[]
     */
    private static function nomes_quizzes(array $quizids): array {
        global $DB;
        if (!$quizids || !$DB->get_manager()->table_exists('quiz')) {
            return [];
        }
        $nomes = [];
        foreach ($DB->get_records_list('quiz', 'id', $quizids, 'name ASC', 'id, name') as $quiz) {
            $nomes[] = (string) $quiz->name;
        }
        return $nomes;
    }

    /**
     * Resolve e confere o vínculo do livro (curso + projeto + currículo + unidade).
     *
     * @param int $cursoid
     * @param int $projetoid
     * @param int $curriculoid
     * @param int $unidadeid
     * @return \stdClass linha de `_curriculo_vinculo`
     */
    private static function vinculo_do_livro(
        int $cursoid,
        int $projetoid,
        int $curriculoid,
        int $unidadeid
    ): \stdClass {
        global $DB;
        if ($unidadeid <= 0 || !$DB->record_exists('local_gestaoacademica_unidade_curricular', ['id' => $unidadeid])) {
            throw new \moodle_exception('erro_avaliacao_unidade', 'local_gestaoacademica');
        }
        if (
            !$DB->record_exists('local_gestaoacademica_curso_vinculo', [
                'cursoid' => $cursoid,
                'projetoid' => $projetoid,
                'curriculoid' => $curriculoid,
            ])
        ) {
            throw new \moodle_exception('erro_avaliacao_curso_moodle', 'local_gestaoacademica');
        }
        $vinculo = $DB->get_record('local_gestaoacademica_curriculo_vinculo', [
            'curriculoid' => $curriculoid,
            'unidadecurricularid' => $unidadeid,
        ]);
        if (!$vinculo) {
            throw new \moodle_exception('erro_avaliacao_unidade', 'local_gestaoacademica');
        }
        return $vinculo;
    }

    /**
     * Normaliza o valor digitado no campo de nota.
     *
     * A escala é livre (§ decisão da tela): número inteiro ou decimal, com
     * vírgula ou ponto e até duas casas — o banco guarda decimal(10,2). Vazio
     * limpa o campo (null); texto que não é número é recusado.
     *
     * @param mixed $valor
     * @return float|null
     */
    public static function normalizar_nota($valor): ?float {
        $texto = trim((string) $valor);
        if ($texto === '') {
            return null;
        }
        $texto = str_replace(',', '.', $texto);
        if (!preg_match('/^\d+(\.\d{1,2})?$/', $texto)) {
            throw new \moodle_exception('erro_avaliacao_nota', 'local_gestaoacademica');
        }
        return round((float) $texto, 2);
    }

    /**
     * Converte registros com `id`/`title` nas opções dos seletores da tela.
     *
     * O SeletorUnico mostra `nome`; as ações leem `name`/`title`, como nos
     * demais serviços.
     *
     * @param array $registros
     * @return array id, name e title
     */
    private static function opcoes(array $registros): array {
        $saida = [];
        foreach ($registros as $registro) {
            $saida[] = [
                'id' => (int) $registro->id,
                'name' => (string) $registro->title,
                'title' => (string) $registro->title,
            ];
        }
        return $saida;
    }

    /**
     * Confere a coluna: a unidade existe e a avaliação, quando informada, cobre
     * aquela unidade.
     *
     * @param int $unidadeid
     * @param int $avaliacaoid
     * @param int $ementaid ementa da coluna (0 = sem recorte de ementa)
     */
    private static function validar_quiz_da_unidade(int $quizid, int $unidadeid): void {
        global $DB;
        $courseids = self::cursos_da_unidade($unidadeid);
        if ($quizid <= 0 || !$courseids) {
            throw new \moodle_exception('erro_avaliacao_quiz', 'local_gestaoacademica');
        }
        [$insql, $params] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED, 'crs');
        $params['quizid'] = $quizid;
        if (
            !$DB->record_exists_select(
                'grade_items',
                "itemmodule = 'quiz' AND itemtype = 'mod' AND itemnumber = 0" .
                " AND iteminstance = :quizid AND courseid $insql",
                $params
            )
        ) {
            throw new \moodle_exception('erro_avaliacao_quiz', 'local_gestaoacademica');
        }
    }

    /**
     * Item de nota de um quiz do curso do Moodle vinculado à unidade.
     *
     * @param int $quizid
     * @param int $courseid
     * @param int $unidadeid
     * @return \stdClass id, itemname e grademax
     */
    private static function quiz_do_curso(int $quizid, int $courseid, int $unidadeid): \stdClass {
        global $DB;
        $item = $DB->get_record('grade_items', [
            'courseid' => $courseid,
            'itemtype' => 'mod',
            'itemmodule' => 'quiz',
            'itemnumber' => 0,
            'iteminstance' => $quizid,
        ], 'id, itemname, grademax');
        if (!$item || !in_array($courseid, self::cursos_da_unidade($unidadeid), true)) {
            throw new \moodle_exception('erro_avaliacao_quiz', 'local_gestaoacademica');
        }
        return $item;
    }

    /**
     * Confere se a unidade, a avaliação e a ementa de uma coluna do livro existem.
     *
     * @param int $unidadeid unidade didática
     * @param int $avaliacaoid avaliação (0 = nota da unidade)
     * @param int $ementaid ementa (0 = nenhuma)
     * @return void
     */
    private static function validar_coluna(int $unidadeid, int $avaliacaoid, int $ementaid = 0): void {
        global $DB;
        if ($unidadeid <= 0 || !$DB->record_exists('local_gestaoacademica_unidade_curricular', ['id' => $unidadeid])) {
            throw new \moodle_exception('erro_avaliacao_unidade', 'local_gestaoacademica');
        }
        if ($ementaid > 0) {
            $ementa = $DB->get_record(unidades::TABELA_EMENTA, ['id' => $ementaid], 'id, unidadecurricularids');
            if (!$ementa || !in_array($unidadeid, comum::ids_array($ementa->unidadecurricularids), true)) {
                throw new \moodle_exception('erro_avaliacao_ementa_invalida', 'local_gestaoacademica');
            }
        }
        if ($avaliacaoid <= 0) {
            return;
        }
        $avaliacao = $DB->get_record(
            'local_gestaoacademica_curriculo_avaliacao',
            ['id' => $avaliacaoid],
            'id, unidadecurricularids'
        );
        if (!$avaliacao || !in_array($unidadeid, comum::ids_array($avaliacao->unidadecurricularids), true)) {
            throw new \moodle_exception('erro_avaliacao_avaliacao', 'local_gestaoacademica');
        }
    }

    /**
     * Nota do registro: null quando o campo foi criado e ainda está vazio.
     *
     * @param mixed $valor
     * @return float|null
     */
    private static function nota_do_registro($valor): ?float {
        return $valor === null || $valor === '' ? null : (float) $valor;
    }

    /**
     * Confere se o usuário tem o papel de estudante no curso.
     *
     * @param int $userid
     * @param \context_course $contexto
     * @return bool
     */
    private static function eh_estudante(int $userid, \context_course $contexto): bool {
        global $DB;
        $roleid = (int) $DB->get_field('role', 'id', ['shortname' => 'student']);
        return $roleid > 0 && user_has_role_assignment($userid, $roleid, $contexto->id);
    }
}
