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

defined('MOODLE_INTERNAL') || die();

/**
 * Porta de leitura e escrita da tela Avaliação da aprendizagem (gestão curricular).
 *
 * A tela é uma única página do drawer: curso acadêmico, unidade curricular e o
 * curso do Moodle vinculado à unidade; daí saem os estudantes (inscritos no
 * curso e na turma do curso acadêmico), os campos de nota da unidade e da
 * avaliação da unidade, e a réplica da nota de uma atividade do livro de notas.
 *
 * As notas ficam em `local_gestaoacademica_avaliacao_nota`, uma linha por
 * estudante e por coluna: `avaliacaoid = 0` é a nota da própria unidade e um
 * `avaliacaoid` > 0 é a nota daquela avaliação (cada avaliação cobre uma ou mais
 * unidades curriculares, em `_curriculo_avaliacao.unidadecurricularids`). A nota
 * é anulável: o campo criado pelo botão existe antes de receber valor.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class avaliacao_aprendizagem {
    /** Tabela das notas lançadas. */
    public const TABELA = 'local_gestaoacademica_avaliacao_nota';

    /** Entidade da trilha de auditoria. */
    public const ENTIDADE = 'avaliacao_nota';

    /** Coluna da nota da própria unidade curricular (sem avaliação). */
    public const NOTA_UNIDADE = 0;

    /**
     * Cursos acadêmicos que têm currículo vinculado (os únicos com unidades).
     *
     * @return array id, name e code, em ordem de nome
     */
    public static function cursos(): array {
        global $DB;
        $sql = "SELECT DISTINCT c.id, c.name, c.code
                  FROM {local_gestaoacademica_curso} c
                  JOIN {local_gestaoacademica_curso_vinculo} v ON v.cursoid = c.id
                 WHERE v.curriculoid > 0
              ORDER BY c.name ASC, c.id ASC";
        $saida = [];
        foreach ($DB->get_records_sql($sql) as $registro) {
            $saida[] = [
                'id' => (int) $registro->id,
                'name' => (string) $registro->name,
                'code' => (string) $registro->code,
            ];
        }
        return $saida;
    }

    /**
     * Unidades curriculares dos currículos vinculados ao curso acadêmico.
     *
     * @param int $cursoid
     * @return array id, name e code
     */
    public static function unidades(int $cursoid): array {
        global $DB;
        $curriculos = self::curriculos_do_curso($cursoid);
        if (!$curriculos) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($curriculos, SQL_PARAMS_NAMED, 'cur');
        $sql = "SELECT DISTINCT u.id, u.name, u.code
                  FROM {local_gestaoacademica_unidade_curricular} u
                  JOIN {local_gestaoacademica_curriculo_vinculo} cv ON cv.unidadecurricularid = u.id
                 WHERE cv.curriculoid $insql
              ORDER BY u.name ASC, u.id ASC";
        $saida = [];
        foreach ($DB->get_records_sql($sql, $params) as $registro) {
            $saida[] = [
                'id' => (int) $registro->id,
                'name' => (string) $registro->name,
                'code' => (string) $registro->code,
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
     * @param int $cursoid curso acadêmico
     * @param int $unidadeid unidade curricular
     * @return array id, fullname e shortname
     */
    public static function cursos_moodle(int $cursoid, int $unidadeid): array {
        global $DB;
        $curriculos = self::curriculos_do_curso($cursoid);
        if (!$curriculos || $unidadeid <= 0) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($curriculos, SQL_PARAMS_NAMED, 'cur');
        $params['unidadeid'] = $unidadeid;
        $json = $DB->get_fieldset_select('local_gestaoacademica_curriculo_vinculo', 'courseids',
            "unidadecurricularid = :unidadeid AND curriculoid $insql", $params);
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
     * Estudantes inscritos no curso do Moodle que também estão na turma do curso.
     *
     * A turma vem do snapshot `turmaids` do vínculo do curso acadêmico e os
     * inscritos do curso do Moodle; o estudante precisa dos dois vínculos e do
     * papel de estudante no curso (§11).
     *
     * @param int $cursoid curso acadêmico
     * @param int $unidadeid unidade curricular
     * @param int $courseid curso do Moodle escolhido
     * @return array id, nome, email e username
     */
    public static function estudantes(int $cursoid, int $unidadeid, int $courseid): array {
        global $DB;
        $vinculados = array_column(self::cursos_moodle($cursoid, $unidadeid), 'id');
        if (!in_array($courseid, $vinculados, true)) {
            throw new \moodle_exception('erro_avaliacao_curso_moodle', 'local_gestaoacademica');
        }

        $curriculos = self::curriculos_do_curso($cursoid);
        [$insql, $params] = $DB->get_in_or_equal($curriculos, SQL_PARAMS_NAMED, 'cur');
        $params['cursoid'] = $cursoid;
        $turmaids = [];
        foreach ($DB->get_fieldset_select('local_gestaoacademica_curso_vinculo', 'turmaids',
                "cursoid = :cursoid AND curriculoid $insql", $params) as $lista) {
            $turmaids = array_merge($turmaids, comum::ids_array($lista));
        }
        $turmaids = array_values(array_unique($turmaids));
        if (!$turmaids) {
            return [];
        }
        $permitidos = [];
        foreach ($DB->get_records_list('local_gestaoacademica_turma', 'id', $turmaids, '', 'id, userids') as $turma) {
            foreach (comum::ids_array($turma->userids) as $userid) {
                $permitidos[$userid] = true;
            }
        }
        if (!$permitidos) {
            return [];
        }

        $contexto = \context_course::instance($courseid);
        $inscritos = \get_enrolled_users($contexto, '', 0,
            'u.id, u.firstname, u.lastname, u.email, u.username', 'u.lastname ASC, u.firstname ASC');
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
     * Avaliações da unidade curricular (lista do dropdown de avaliação).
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
        foreach ($DB->get_records('local_gestaoacademica_curriculo_avaliacao', null, 'name ASC, id ASC') as $registro) {
            $unidades = comum::ids_array($registro->unidadecurricularids);
            if (!in_array($unidadeid, $unidades, true)) {
                continue;
            }
            $saida[] = [
                'id' => (int) $registro->id,
                'name' => (string) $registro->name,
                'code' => (string) $registro->code,
            ];
        }
        return $saida;
    }

    /**
     * Atividades do livro de notas do curso do Moodle escolhido.
     *
     * Só entram itens de nota que o estudante recebe (atividade ou item manual),
     * sem os totais de curso e sem os itens ocultos.
     *
     * @param int $courseid
     * @return array id, name, modulo, grademax
     */
    public static function atividades(int $courseid): array {
        global $DB;
        if ($courseid <= 0) {
            return [];
        }
        $sql = "SELECT gi.id, gi.itemname, gi.itemmodule, gi.itemtype, gi.grademax
                  FROM {grade_items} gi
                 WHERE gi.courseid = :courseid
                   AND gi.itemtype IN ('mod', 'manual')
                   AND gi.itemnumber = 0
                   AND gi.itemname IS NOT NULL
                   AND (gi.hidden IS NULL OR gi.hidden = 0)
              ORDER BY gi.itemname ASC, gi.id ASC";
        $saida = [];
        foreach ($DB->get_records_sql($sql, ['courseid' => $courseid]) as $item) {
            $saida[] = [
                'id' => (int) $item->id,
                'name' => (string) $item->itemname,
                'modulo' => (string) ($item->itemmodule ?? ''),
                'grademax' => (float) $item->grademax,
            ];
        }
        return $saida;
    }

    /**
     * Notas lançadas de uma coluna, por estudante.
     *
     * @param int $unidadeid
     * @param int $avaliacaoid 0 para a nota da unidade
     * @return array userid => nota (null quando o campo está vazio)
     */
    public static function notas(int $unidadeid, int $avaliacaoid): array {
        global $DB;
        $registros = $DB->get_records(self::TABELA, [
            'unidadecurricularid' => $unidadeid,
            'avaliacaoid' => $avaliacaoid,
        ], '', 'id, userid, nota');
        $saida = [];
        foreach ($registros as $registro) {
            $saida[(int) $registro->userid] = self::nota_do_registro($registro->nota);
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
     * @param int[] $userids
     * @param int $autor
     * @return array criados e notas (userid => nota)
     */
    public static function criar_campos(int $unidadeid, int $avaliacaoid, array $userids, int $autor): array {
        global $DB;
        self::validar_coluna($unidadeid, $avaliacaoid);
        $userids = comum::ids_array($userids);
        if (!$userids) {
            throw new \moodle_exception('erro_avaliacao_sem_estudantes', 'local_gestaoacademica');
        }

        $agora = time();
        $criados = 0;
        $transacao = $DB->start_delegated_transaction();
        try {
            foreach ($userids as $userid) {
                $chave = [
                    'unidadecurricularid' => $unidadeid,
                    'avaliacaoid' => $avaliacaoid,
                    'userid' => $userid,
                ];
                if ($DB->record_exists(self::TABELA, $chave)) {
                    continue;
                }
                $DB->insert_record(self::TABELA, (object) ($chave + [
                    'nota' => null,
                    'usermodified' => $autor,
                    'timecreated' => $agora,
                    'timemodified' => $agora,
                ]));
                $criados++;
            }
            $transacao->allow_commit();
        } catch (\Throwable $e) {
            $transacao->rollback($e);
        }
        return [
            'criados' => $criados,
            'notas' => self::notas($unidadeid, $avaliacaoid),
        ];
    }

    /**
     * Grava (ou limpa) a nota de um estudante em uma coluna.
     *
     * @param int $unidadeid
     * @param int $avaliacaoid 0 para a nota da unidade
     * @param int $userid estudante
     * @param mixed $valor texto digitado (aceita vírgula ou ponto); vazio limpa o campo
     * @param int $autor
     * @return array{id: int, nota: float|null} linha da nota e o valor gravado
     */
    public static function salvar_nota(int $unidadeid, int $avaliacaoid, int $userid, $valor, int $autor): array {
        global $DB;
        self::validar_coluna($unidadeid, $avaliacaoid);
        if ($userid <= 0) {
            throw new \moodle_exception('erro_usuario_invalido', 'local_gestaoacademica');
        }
        $nota = self::normalizar_nota($valor);
        $chave = [
            'unidadecurricularid' => $unidadeid,
            'avaliacaoid' => $avaliacaoid,
            'userid' => $userid,
        ];
        $existente = $DB->get_record(self::TABELA, $chave, 'id');
        if ($existente) {
            $DB->update_record(self::TABELA, (object) [
                'id' => (int) $existente->id,
                'nota' => $nota,
                'usermodified' => $autor,
                'timemodified' => time(),
            ]);
            return ['id' => (int) $existente->id, 'nota' => $nota];
        }
        $agora = time();
        $id = (int) $DB->insert_record(self::TABELA, (object) ($chave + [
            'nota' => $nota,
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
     * @param int $courseid curso do Moodle da atividade
     * @param int $gradeitemid item do livro de notas
     * @param int $autor
     * @return array atualizados e semnota
     */
    public static function replicar(int $unidadeid, int $avaliacaoid, int $courseid, int $gradeitemid, int $autor): array {
        global $DB;
        self::validar_coluna($unidadeid, $avaliacaoid);
        if ($avaliacaoid <= 0) {
            throw new \moodle_exception('erro_avaliacao_obrigatoria', 'local_gestaoacademica');
        }
        $item = $DB->get_record('grade_items', ['id' => $gradeitemid, 'courseid' => $courseid], 'id, itemname');
        if (!$item) {
            throw new \moodle_exception('erro_avaliacao_atividade', 'local_gestaoacademica');
        }
        $linhas = $DB->get_records(self::TABELA, [
            'unidadecurricularid' => $unidadeid,
            'avaliacaoid' => $avaliacaoid,
        ], '', 'id, userid');
        if (!$linhas) {
            throw new \moodle_exception('erro_avaliacao_sem_campos', 'local_gestaoacademica');
        }

        $notas = [];
        foreach ($DB->get_records('grade_grades', ['itemid' => $gradeitemid], '', 'userid, finalgrade') as $nota) {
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
            'notas' => self::notas($unidadeid, $avaliacaoid),
        ];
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
     * Currículos vinculados ao curso acadêmico.
     *
     * @param int $cursoid
     * @return int[]
     */
    private static function curriculos_do_curso(int $cursoid): array {
        global $DB;
        if ($cursoid <= 0) {
            return [];
        }
        return array_values(array_unique(array_map('intval', $DB->get_fieldset_select(
            'local_gestaoacademica_curso_vinculo', 'curriculoid', 'cursoid = ? AND curriculoid > 0', [$cursoid]))));
    }

    /**
     * Confere a coluna: a unidade existe e a avaliação, quando informada, cobre
     * aquela unidade.
     *
     * @param int $unidadeid
     * @param int $avaliacaoid
     */
    private static function validar_coluna(int $unidadeid, int $avaliacaoid): void {
        global $DB;
        if ($unidadeid <= 0 || !$DB->record_exists('local_gestaoacademica_unidade_curricular', ['id' => $unidadeid])) {
            throw new \moodle_exception('erro_avaliacao_unidade', 'local_gestaoacademica');
        }
        if ($avaliacaoid <= 0) {
            return;
        }
        $avaliacao = $DB->get_record('local_gestaoacademica_curriculo_avaliacao', ['id' => $avaliacaoid],
            'id, unidadecurricularids');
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
