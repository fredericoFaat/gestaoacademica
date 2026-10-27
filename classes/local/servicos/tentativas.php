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
 * Leitura das tentativas de questionário do Moodle.
 *
 * Os relatórios de neuroaprendizagem e de questionários mostram os mesmos dados
 * de base (estudantes, tentativas finalizadas e questões efetivamente usadas);
 * esta classe é a implementação única dessas consultas, para as duas telas não
 * divergirem na regra de "tentativa concluída" nem na nota do último passo.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class tentativas {
    /** Teto de estudantes listados no seletor das telas. */
    public const LIMITE_USUARIOS = 500;

    /**
     * Estudantes com pelo menos uma tentativa finalizada de questionário.
     *
     * @param int $limite máximo de linhas
     * @return array
     */
    public static function usuarios(int $limite = self::LIMITE_USUARIOS): array {
        global $DB;

        $sql = "SELECT DISTINCT u.id, u.firstname, u.lastname, u.firstnamephonetic, u.lastnamephonetic,
                       u.middlename, u.alternatename, u.username
                  FROM {quiz_attempts} qa
                  JOIN {user} u ON u.id = qa.userid
                 WHERE qa.state = :estado
                   AND u.deleted = 0
              ORDER BY u.firstname ASC, u.lastname ASC";
        $registros = $DB->get_records_sql($sql, ['estado' => 'finished'], 0, max(1, $limite));

        $saida = [];
        foreach ($registros as $registro) {
            $saida[] = [
                'id' => (int) $registro->id,
                'nome' => fullname($registro),
                'username' => (string) $registro->username,
            ];
        }
        return $saida;
    }

    /**
     * Tentativas finalizadas do estudante, com o id da utilização de questões.
     *
     * @param int $userid
     * @return array indexado pelo id da tentativa
     */
    public static function do_usuario(int $userid): array {
        global $DB;

        $sql = "SELECT qa.id, qa.uniqueid, qa.attempt, qa.sumgrades, qa.timestart,
                       CASE WHEN qa.timefinish > 0 THEN qa.timefinish ELSE qa.timemodified END AS timeconcluida,
                       q.id AS quizid, q.name AS quizname, c.id AS courseid, c.fullname AS coursename
                  FROM {quiz_attempts} qa
                  JOIN {quiz} q ON q.id = qa.quiz
                  JOIN {course} c ON c.id = q.course
                 WHERE qa.userid = :userid
                   AND qa.state = :estado
              ORDER BY qa.timestart ASC, qa.id ASC";
        $registros = $DB->get_records_sql($sql, ['userid' => $userid, 'estado' => 'finished']);

        $saida = [];
        foreach ($registros as $registro) {
            $saida[(int) $registro->id] = [
                'id' => (int) $registro->id,
                'uid' => (int) $registro->uniqueid,
                'attempt' => (int) $registro->attempt,
                'quizid' => (int) $registro->quizid,
                'quiz' => (string) $registro->quizname,
                'courseid' => (int) $registro->courseid,
                'curso' => (string) $registro->coursename,
                'inicio' => (int) $registro->timestart,
                'timeconcluida' => (int) $registro->timeconcluida,
                'sumgrades' => $registro->sumgrades,
            ];
        }
        return $saida;
    }

    /**
     * Questões efetivamente usadas nas tentativas, com a nota do último passo.
     *
     * @param int[] $userids ids de utilização de questões (questionusageid)
     * @return array
     */
    public static function questoes(array $userids): array {
        global $DB;

        $uids = array_values(array_unique(array_filter(array_map('intval', $userids))));
        if (!$uids) {
            return [];
        }

        [$insql, $params] = $DB->get_in_or_equal($uids, SQL_PARAMS_NAMED, 'uid');
        $sql = "SELECT qat.id, qat.questionusageid AS uid, qat.questionid AS questionid,
                       q2.name AS questionname, qat.maxmark, ls.fraction
                  FROM {question_attempts} qat
                  JOIN {question} q2 ON q2.id = qat.questionid
             LEFT JOIN {question_attempt_steps} ls
                    ON ls.questionattemptid = qat.id
                   AND ls.sequencenumber = (SELECT MAX(st2.sequencenumber)
                                             FROM {question_attempt_steps} st2
                                            WHERE st2.questionattemptid = qat.id)
                 WHERE qat.questionusageid $insql
              ORDER BY q2.name ASC, qat.questionid ASC";
        $registros = $DB->get_records_sql($sql, $params);

        $saida = [];
        foreach ($registros as $registro) {
            $saida[] = [
                'uid' => (int) $registro->uid,
                'questionid' => (int) $registro->questionid,
                'questionname' => (string) $registro->questionname,
                'maxmark' => (float) $registro->maxmark,
                'ganhos' => (float) ($registro->fraction ?? 0) * (float) $registro->maxmark,
            ];
        }
        return $saida;
    }

    /**
     * Cursos em que o estudante tem matrícula ativa.
     *
     * @param int $userid
     * @return array id => nome
     */
    public static function cursos(int $userid): array {
        global $DB;

        $sql = "SELECT DISTINCT c.id, c.fullname
                  FROM {enrol} e
                  JOIN {user_enrolments} ue ON ue.enrolid = e.id
                  JOIN {course} c ON c.id = e.courseid
                 WHERE ue.userid = :userid
                   AND ue.status = 0
                   AND e.status = 0
                   AND c.id > :siteid
              ORDER BY c.fullname ASC";
        return $DB->get_records_sql_menu($sql, ['userid' => $userid, 'siteid' => SITEID]);
    }
}
