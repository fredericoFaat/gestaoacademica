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
 * finalizadas de cada questionário, com as questões usadas, a nota e os
 * conteúdos curriculares ligados à questão pelo Classificador de itens
 * avaliativos (`classificador::TABELA`), além das competências de cada conteúdo.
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
    public static function usuarios(int $limite = tentativas::LIMITE_USUARIOS): array {
        return tentativas::usuarios($limite, gestor::usuarios_em_turmas());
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
        $conteudos = self::conteudos_por_questao(array_column($questoes, 'questionid'));

        // Agrupa as questões por utilização, para montar cada tentativa em uma passada.
        $poruid = [];
        foreach ($questoes as $questao) {
            $poruid[$questao['uid']][] = $questao;
        }

        // Acerto por conteúdo curricular no relatório inteiro: acumula os pontos
        // das tentativas de todos os cursos para o gráfico do topo. O percentual
        // é ponderado pela nota máxima das questões (não é a média dos percentuais).
        $geral = [];

        // Evolução do acerto por conteúdo ao longo do tempo: um ponto por dia
        // (data de conclusão da tentativa), somando as tentativas daquele dia no
        // mesmo conteúdo. O peso é a nota máxima, como no total do relatório.
        $evolucao = [];
        $dias = [];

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
            $agrupados = [];
            foreach ($poruid[$tentativa['uid']] ?? [] as $questao) {
                $vinculados = $conteudos[(int) $questao['questionid']] ?? [];
                $percentual = (float) $questao['maxmark'] > 0
                    ? round(((float) $questao['ganhos'] / (float) $questao['maxmark']) * 100)
                    : 0;
                $itens[] = [
                    'id' => (int) $questao['questionid'],
                    'nome' => (string) $questao['questionname'],
                    'percentual' => $percentual,
                    'nota' => round((float) $questao['ganhos'], 4),
                    'maximo' => round((float) $questao['maxmark'], 4),
                    'conteudos' => array_column($vinculados, 'nome'),
                ];
                foreach ($vinculados as $vinculo) {
                    $idconteudo = (int) $vinculo['id'];
                    if (!isset($agrupados[$idconteudo])) {
                        $agrupados[$idconteudo] = [
                            'id' => $idconteudo,
                            'nome' => (string) $vinculo['nome'],
                            'ganhos' => 0.0,
                            'maximo' => 0.0,
                            'questoes' => 0,
                            'competencias' => [],
                        ];
                    }
                    $agrupados[$idconteudo]['ganhos'] += (float) $questao['ganhos'];
                    $agrupados[$idconteudo]['maximo'] += (float) $questao['maxmark'];
                    $agrupados[$idconteudo]['questoes']++;
                    foreach ($vinculo['competencias'] as $competencia) {
                        $agrupados[$idconteudo]['competencias'][(int) $competencia['id']] = $competencia['nome'];
                    }
                }
            }

            $conteudosdatentativa = [];
            foreach ($agrupados as $dados) {
                $competencias = array_values($dados['competencias']);
                sort($competencias);
                $conteudosdatentativa[] = [
                    'id' => $dados['id'],
                    'nome' => $dados['nome'],
                    'percentual' => $dados['maximo'] > 0
                        ? round(($dados['ganhos'] / $dados['maximo']) * 100) : 0,
                    'questoes' => $dados['questoes'],
                    'competencias' => $competencias,
                ];

                $diaconteudo = strtotime(date('Y-m-d', (int) $tentativa['timeconcluida']));
                $dias[$diaconteudo] = true;
                if (!isset($evolucao[$dados['id']])) {
                    $evolucao[$dados['id']] = ['id' => $dados['id'], 'nome' => $dados['nome'], 'dias' => []];
                }
                if (!isset($evolucao[$dados['id']]['dias'][$diaconteudo])) {
                    $evolucao[$dados['id']]['dias'][$diaconteudo] = ['ganhos' => 0.0, 'maximo' => 0.0, 'questoes' => 0];
                }
                $evolucao[$dados['id']]['dias'][$diaconteudo]['ganhos'] += $dados['ganhos'];
                $evolucao[$dados['id']]['dias'][$diaconteudo]['maximo'] += $dados['maximo'];
                $evolucao[$dados['id']]['dias'][$diaconteudo]['questoes'] += $dados['questoes'];

                if (!isset($geral[$dados['id']])) {
                    $geral[$dados['id']] = [
                        'id' => $dados['id'],
                        'nome' => $dados['nome'],
                        'ganhos' => 0.0,
                        'maximo' => 0.0,
                        'questoes' => 0,
                        'competencias' => [],
                    ];
                }
                $geral[$dados['id']]['ganhos'] += $dados['ganhos'];
                $geral[$dados['id']]['maximo'] += $dados['maximo'];
                $geral[$dados['id']]['questoes'] += $dados['questoes'];
                foreach ($dados['competencias'] as $competenciaid => $competencia) {
                    $geral[$dados['id']]['competencias'][(int) $competenciaid] = $competencia;
                }
            }
            usort($conteudosdatentativa, static fn(array $a, array $b): int => strcasecmp($a['nome'], $b['nome']));

            $porcurso[$courseid][$quizid]['tentativas'][] = [
                'id' => (int) $tentativa['id'],
                'numero' => (int) ($tentativa['attempt'] ?? 0),
                'nota' => $tentativa['sumgrades'] === null ? null : (float) $tentativa['sumgrades'],
                'inicio' => (int) $tentativa['inicio'],
                'fim' => (int) $tentativa['timeconcluida'],
                'questoes' => $itens,
                'conteudos' => $conteudosdatentativa,
            ];
        }

        $conteudosgerais = [];
        foreach ($geral as $dados) {
            $competencias = array_values($dados['competencias']);
            sort($competencias);
            $conteudosgerais[] = [
                'id' => $dados['id'],
                'nome' => $dados['nome'],
                'percentual' => $dados['maximo'] > 0
                    ? round(($dados['ganhos'] / $dados['maximo']) * 100) : 0,
                'questoes' => $dados['questoes'],
                'competencias' => $competencias,
            ];
        }
        usort($conteudosgerais, static fn(array $a, array $b): int => strcasecmp($a['nome'], $b['nome']));

        // Série de cada conteúdo, com os dias em ordem crescente.
        $series = [];
        foreach ($evolucao as $dados) {
            ksort($dados['dias']);
            $pontos = [];
            foreach ($dados['dias'] as $dia => $valores) {
                $pontos[] = [
                    'data' => (int) $dia,
                    'percentual' => $valores['maximo'] > 0
                        ? round(($valores['ganhos'] / $valores['maximo']) * 100) : 0,
                    'questoes' => (int) $valores['questoes'],
                ];
            }
            $series[] = [
                'id' => (int) $dados['id'],
                'nome' => (string) $dados['nome'],
                'pontos' => $pontos,
            ];
        }
        usort($series, static fn(array $a, array $b): int => strcasecmp($a['nome'], $b['nome']));
        $diasordenados = array_keys($dias);
        sort($diasordenados);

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
            // Percentual de acerto por conteúdo curricular, para o gráfico do topo.
            'conteudos' => $conteudosgerais,
            // Evolução do acerto por conteúdo, com a data dos resultados.
            'evolucao' => [
                'dias' => array_map('intval', $diasordenados),
                'series' => $series,
            ],
        ];
    }

    /**
     * Conteúdos curriculares ligados a cada questão pelo Classificador.
     *
     * @param int[] $questionids
     * @return array questionid => lista de conteúdos com as competências
     */
    private static function conteudos_por_questao(array $questionids): array {
        global $DB;

        $ids = comum::ids_array($questionids);
        if (!$ids) {
            return [];
        }

        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'qi');
        $params['tiporelacao'] = classificador::CONTEUDO;
        $sql = "SELECT r.questionid, e.id, e.title, e.competenciaids
                  FROM {" . classificador::TABELA . "} r
                  JOIN {" . classificador::TABELA_CONTEUDO . "} e ON e.id = r.relacaoid
                 WHERE r.tiporelacao = :tiporelacao
                   AND r.questionid $insql
              ORDER BY e.title ASC";
        $registros = $DB->get_records_sql($sql, $params);

        // Competências de todos os conteúdos em uma consulta só.
        $competenciaids = [];
        foreach ($registros as $registro) {
            $lista = json_decode((string) $registro->competenciaids, true);
            foreach (is_array($lista) ? $lista : [] as $competenciaid) {
                $competenciaids[] = (int) $competenciaid;
            }
        }
        $nomes = [];
        $competenciaids = array_values(array_unique(array_filter($competenciaids)));
        if ($competenciaids) {
            $nomes = $DB->get_records_menu(competencias::TABELA_COMPETENCIA, null, '', 'id, title');
        }

        $saida = [];
        foreach ($registros as $registro) {
            $lista = json_decode((string) $registro->competenciaids, true);
            $competencias = [];
            foreach (is_array($lista) ? $lista : [] as $competenciaid) {
                $id = (int) $competenciaid;
                if (isset($nomes[$id])) {
                    $competencias[] = ['id' => $id, 'nome' => (string) $nomes[$id]];
                }
            }
            $saida[(int) $registro->questionid][] = [
                'id' => (int) $registro->id,
                'nome' => (string) $registro->title,
                'competencias' => $competencias,
            ];
        }
        return $saida;
    }
}
