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
 * Relatório de questionários por estudante.
 *
 * Mostra os cursos com matrícula ativa e, dentro deles, as tentativas
 * finalizadas de cada questionário, com as questões usadas, a nota e o acerto
 * de cada item.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class questionarios {
    /**
     * Estudantes que estão em alguma turma e têm tentativa finalizada de questionário.
     *
     * O relatório é por estudante do plugin: quem não está no snapshot de nenhuma
     * turma (`_turma.userids`) fica fora da lista, mesmo tendo respondido.
     *
     * @param int $limite máximo de linhas
     * @return array
     */
    public static function usuarios(int $limite = tentativas::LIMITE_USUARIOS, int $solicitante = 0): array {
        // O escopo é aplicado **antes** do teto e na consulta (GA-05): filtrar
        // a lista já cortada esconderia estudantes permitidos por causa do
        // limite, e carregar todos os respondentes para depois descartar a
        // maioria pesaria sem necessidade.
        $turmaids = gestor::usuarios_em_turmas();
        if ($solicitante > 0) {
            $turmaids = array_values(array_filter($turmaids,
                static fn(int $userid): bool => historico_discente::pode_ver($userid, $solicitante)));
            if (!$turmaids) {
                return [];
            }
        }
        return tentativas::usuarios($limite, $turmaids);
    }

    /**
     * Tentativas do estudante agrupadas por curso e questionário.
     *
     * @param int $userid estudante consultado
     * @return array
     */
    public static function resultados(int $userid): array {
        global $DB;

        $usuario = $DB->get_record('user', ['id' => $userid, 'deleted' => 0],
            'id, firstname, lastname, firstnamephonetic, lastnamephonetic, middlename, alternatename, username');
        if (!$usuario) {
            throw new \moodle_exception('erro_usuario_invalido', 'local_gestaoacademica');
        }

        $cursos = tentativas::cursos($userid);
        $tentativas = tentativas::do_usuario($userid);
        $questoes = tentativas::questoes(array_column($tentativas, 'uid'));

        // Agrupa as questões por utilização, para montar cada tentativa em uma passada.
        $poruid = [];
        foreach ($questoes as $questao) {
            $poruid[$questao['uid']][] = $questao;
        }

        $porcurso = [];
        foreach ($tentativas as $tentativa) {
            $courseid = (int) $tentativa['courseid'];
            $quizid = (int) $tentativa['quizid'];
            if (!isset($porcurso[$courseid][$quizid])) {
                $porcurso[$courseid][$quizid] = [
                    'id' => $quizid,
                    'nome' => (string) $tentativa['quiz'],
                    'tentativas' => [],
                ];
            }

            $itens = [];
            foreach ($poruid[$tentativa['uid']] ?? [] as $questao) {
                $percentual = (float) $questao['maxmark'] > 0
                    ? round(((float) $questao['ganhos'] / (float) $questao['maxmark']) * 100)
                    : 0;
                $itens[] = [
                    'id' => (int) $questao['questionid'],
                    'nome' => (string) $questao['questionname'],
                    'percentual' => $percentual,
                    'nota' => round((float) $questao['ganhos'], 4),
                    'maximo' => round((float) $questao['maxmark'], 4),
                ];
            }

            $porcurso[$courseid][$quizid]['tentativas'][] = [
                'id' => (int) $tentativa['id'],
                'numero' => (int) ($tentativa['attempt'] ?? 0),
                'nota' => $tentativa['sumgrades'] === null ? null : (float) $tentativa['sumgrades'],
                'inicio' => (int) $tentativa['inicio'],
                'fim' => (int) $tentativa['timeconcluida'],
                'questoes' => $itens,
            ];
        }

        $saida = [];
        foreach ($cursos as $courseid => $nome) {
            $quizzes = array_values($porcurso[(int) $courseid] ?? []);
            $saida[] = [
                'id' => (int) $courseid,
                'nome' => (string) $nome,
                'quizzes' => $quizzes,
                'concluidos' => count($quizzes),
            ];
        }

        return [
            'usuario' => [
                'id' => (int) $usuario->id,
                'nome' => fullname($usuario),
                'username' => (string) $usuario->username,
            ],
            'cursos' => $saida,
        ];
    }
}
