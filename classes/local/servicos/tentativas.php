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
 * Os perfis cognitivos e de questionários mostram os mesmos dados
 * de base (estudantes, tentativas finalizadas e questões efetivamente usadas);
 * esta classe é a implementação única dessas consultas, para as duas telas não
 * divergirem na regra de "tentativa concluída" nem na nota do último passo.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class tentativas {
    /** Teto de estudantes listados no seletor das telas. */
    public const LIMITE_USUARIOS = 500;

    /**
     * Estudantes com pelo menos uma tentativa finalizada de questionário.
     *
     * @param int $limite máximo de linhas
     * @param int[] $userids recorte de estudantes; vazio = todos
     * @return array
     */
    public static function usuarios(int $limite = self::LIMITE_USUARIOS, array $userids = []): array {
        global $DB;

        // O recorte é aplicado na consulta (e não depois, na lista pronta): o teto
        // de linhas vale para os estudantes já filtrados, senão a tela perderia
        // gente que está em turma só porque o teto foi consumido por quem não está.
        $condicoes = ['qa.state = :estado', 'u.deleted = 0'];
        $params = ['estado' => 'finished'];
        $userids = comum::ids_array($userids);
        if ($userids) {
            [$insql, $inparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'usuario');
            $condicoes[] = "u.id $insql";
            $params += $inparams;
        }

        $sql = "SELECT DISTINCT u.id, u.firstname, u.lastname, u.firstnamephonetic, u.lastnamephonetic,
                       u.middlename, u.alternatename, u.username
                  FROM {quiz_attempts} qa
                  JOIN {user} u ON u.id = qa.userid
                 WHERE " . implode(' AND ', $condicoes) . "
              ORDER BY u.firstname ASC, u.lastname ASC";
        $registros = $DB->get_records_sql($sql, $params, 0, max(1, $limite));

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
        return self::consultar(['qa.userid = :userid'], ['userid' => $userid]);
    }

    /**
     * Tentativas finalizadas em lote, pela mesma regra de do_usuario().
     *
     * Existe para as leituras que precisam de mais de um estudante de uma vez
     * (a matriz de respostas da TRI, por exemplo): uma consulta por usuário não
     * escala e, pior, repetiria em outro serviço o critério de "tentativa
     * concluída" — que é implementação única desta classe. O lote monta apenas
     * os filtros e delega para a mesma consulta base de do_usuario(), então o
     * estado `finished`, a nota do último passo e o formato da linha não mudam.
     *
     * @param int[] $quizids questionários do Moodle; vazio = todos
     * @param int[] $courseids cursos do Moodle; vazio = todos
     * @param int[] $userids respondentes; vazio = todos
     * @param int $limite máximo de tentativas; 0 = sem teto
     * @return array indexado pelo id da tentativa
     */
    public static function lote(array $quizids = [], array $courseids = [], array $userids = [],
                                int $limite = 0): array {
        global $DB;

        $condicoes = [];
        $params = [];

        $quizids = comum::ids_array($quizids);
        if ($quizids) {
            [$insql, $inparams] = $DB->get_in_or_equal($quizids, SQL_PARAMS_NAMED, 'quiz');
            $condicoes[] = "qa.quiz $insql";
            $params += $inparams;
        }

        $courseids = comum::ids_array($courseids);
        if ($courseids) {
            // O curso filtra pela tabela do questionário, já juntada na consulta
            // base: a tentativa não guarda o curso diretamente.
            [$insql, $inparams] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED, 'curso');
            $condicoes[] = "q.course $insql";
            $params += $inparams;
        }

        $userids = comum::ids_array($userids);
        if ($userids) {
            [$insql, $inparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'usuario');
            $condicoes[] = "qa.userid $insql";
            $params += $inparams;
        }

        return self::consultar($condicoes, $params, $limite);
    }

    /**
     * Consulta base das tentativas finalizadas.
     *
     * A regra de "tentativa concluída" fica **aqui**, uma vez só: o estado
     * `finished` e a data de conclusão derivada de `timefinish` com reserva em
     * `timemodified`. do_usuario() e lote() chamam esta consulta, para as duas
     * não divergirem quando a regra mudar.
     *
     * @param string[] $condicoes condições extras já montadas (com os joins da base)
     * @param array $params parâmetros nomeados das condições extras
     * @param int $limite máximo de tentativas; 0 = sem teto
     * @return array indexado pelo id da tentativa
     */
    private static function consultar(array $condicoes, array $params, int $limite = 0): array {
        global $DB;

        $sql = "SELECT qa.id, qa.userid, qa.uniqueid, qa.attempt, qa.sumgrades, qa.timestart,
                       CASE WHEN qa.timefinish > 0 THEN qa.timefinish ELSE qa.timemodified END AS timeconcluida,
                       q.id AS quizid, q.name AS quizname, c.id AS courseid, c.fullname AS coursename
                  FROM {quiz_attempts} qa
                  JOIN {quiz} q ON q.id = qa.quiz
                  JOIN {course} c ON c.id = q.course
                 WHERE qa.state = :estado";
        if ($condicoes) {
            $sql .= ' AND ' . implode(' AND ', $condicoes);
        }
        $sql .= " ORDER BY qa.userid ASC, qa.timestart ASC, qa.id ASC";

        $params['estado'] = 'finished';
        $registros = $DB->get_records_sql($sql, $params, 0, max(0, $limite));

        $saida = [];
        foreach ($registros as $registro) {
            $saida[(int) $registro->id] = [
                'id' => (int) $registro->id,
                // O respondente é do lote: do_usuario() já devolvia a tentativa
                // sem ele, porque o usuário era o parâmetro.
                'userid' => (int) $registro->userid,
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

        $uids = comum::ids_array($userids);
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
     * Cursos em que um estudante respondeu a questão.
     *
     * A questão vem por id do cliente no drill-down do item; este é o vínculo
     * que prova que ela pertence ao relatório daquele estudante. Sem tentativa
     * finalizada com a questão, não há o que mostrar (§14).
     *
     * @param int $userid estudante do relatório
     * @param int $questionid questão do banco do Moodle
     * @return int[] ids dos cursos das tentativas finalizadas com a questão
     */
    public static function cursos_da_questao(int $userid, int $questionid): array {
        global $DB;

        if ($userid <= 0 || $questionid <= 0) {
            return [];
        }
        $sql = "SELECT DISTINCT q.course
                  FROM {question_attempts} qat
                  JOIN {quiz_attempts} qa ON qa.uniqueid = qat.questionusageid
                  JOIN {quiz} q ON q.id = qa.quiz
                 WHERE qat.questionid = :questionid
                   AND qa.userid = :userid
                   AND qa.state = :estado";
        $courseids = $DB->get_fieldset_sql($sql, [
            'questionid' => $questionid,
            'userid' => $userid,
            'estado' => 'finished',
        ]);
        return array_map('intval', $courseids);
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
