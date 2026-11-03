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
 * Relatório de neuroaprendizagem por estudante.
 *
 * O relatório sai das tentativas finalizadas dos questionários do Moodle
 * cruzadas com as funções cognitivas que o Classificador de itens avaliativos
 * ligou a cada questão (`classificador::TABELA`). Não existe papel próprio nem
 * capability nova: a leitura usa `local/gestaoacademica:view` e o parecer usa
 * `local/gestaoacademica:manage`, como o restante do plugin.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class neuro {
    /** Parecer técnico do relatório de neuroaprendizagem de um estudante. */
    public const TABELA_PARECER = 'local_gestaoacademica_neuro_parecer';

    /** Entidade da trilha de auditoria do parecer. */
    public const ENTIDADE = 'neuro_parecer';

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
     * Relatório de um estudante: desempenho por função cognitiva, detalhe das
     * questões e série por tentativa.
     *
     * @param int $userid estudante consultado
     * @return array
     */
    public static function relatorio(int $userid): array {
        global $DB;

        $usuario = $DB->get_record('user', ['id' => $userid, 'deleted' => 0],
            'id, firstname, lastname, firstnamephonetic, lastnamephonetic, middlename, alternatename, username');
        if (!$usuario) {
            throw new \moodle_exception('erro_usuario_invalido', 'local_gestaoacademica');
        }

        $tentativas = tentativas::do_usuario($userid);
        $questoes = tentativas::questoes(array_column($tentativas, 'uid'));
        $funcoes = self::funcoes_por_questao(array_column($questoes, 'questionid'));
        $conteudos = self::conteudos_por_questao(array_column($questoes, 'questionid'));
        // Área da atividade especializada de cada questionário: o relatório mostra
        // a área em que o questionário foi escolhido nas Atividades especializadas.
        $areas = neuro_atividades::areas_por_quiz();

        $porfuncao = [];
        $detalhes = [];
        $serie = [];
        // Evolução do acerto por conteúdo curricular: um ponto por dia (data de
        // término da tentativa), somando as tentativas daquele dia no mesmo
        // conteúdo. O peso é a nota máxima, como no total do relatório.
        $evolucao = [];
        // Mesma evolução, agora por função cognitiva: o peso é a nota máxima de
        // cada questão ligada à função, na data de término da tentativa.
        $evolucaofuncoes = [];
        $dias = [];

        foreach ($tentativas as $tentativa) {
            $funcoesdatentativa = [];
            $conteudosdatentativa = [];
            $resultados = [];
            foreach ($questoes as $questao) {
                if ((int) $questao['uid'] !== (int) $tentativa['uid']) {
                    continue;
                }
                $percentual = (float) $questao['maxmark'] > 0
                    ? round(((float) $questao['ganhos'] / (float) $questao['maxmark']) * 100)
                    : 0;

                // Os conteúdos entram mesmo quando a questão não tem função
                // cognitiva: o gráfico de evolução é por conteúdo curricular.
                $conteudosvinculados = $conteudos[(int) $questao['questionid']] ?? [];
                foreach ($conteudosvinculados as $conteudo) {
                    $idconteudo = (int) $conteudo['id'];
                    if (!isset($conteudosdatentativa[$idconteudo])) {
                        $conteudosdatentativa[$idconteudo] = [
                            'id' => $idconteudo,
                            'codigo' => (string) $conteudo['nome'],
                            'ganhos' => 0.0,
                            'maximo' => 0.0,
                            'questoes' => 0,
                        ];
                    }
                    $conteudosdatentativa[$idconteudo]['ganhos'] += (float) $questao['ganhos'];
                    $conteudosdatentativa[$idconteudo]['maximo'] += (float) $questao['maxmark'];
                    $conteudosdatentativa[$idconteudo]['questoes']++;
                }

                $vinculadas = $funcoes[(int) $questao['questionid']] ?? [];
                if (!$vinculadas) {
                    continue;
                }
                $codigos = array_column($vinculadas, 'title');
                $resultados[] = [
                    'questionid' => (int) $questao['questionid'],
                    'questionname' => (string) $questao['questionname'],
                    'curso' => (string) $tentativa['curso'],
                    'quiz' => (string) $tentativa['quiz'],
                    'funcoes' => implode(', ', $codigos),
                    'percentual' => $percentual,
                ];
                foreach ($vinculadas as $funcao) {
                    $idfuncao = (int) $funcao['id'];
                    if (!isset($porfuncao[$idfuncao])) {
                        $porfuncao[$idfuncao] = [
                            'id' => $idfuncao,
                            'nome' => (string) $funcao['name'],
                            'codigo' => (string) $funcao['title'],
                            'ganhos' => 0.0,
                            'maximo' => 0.0,
                            'questoes' => 0,
                        ];
                    }
                    if (!isset($funcoesdatentativa[$idfuncao])) {
                        $funcoesdatentativa[$idfuncao] = [
                            'id' => $idfuncao,
                            'codigo' => (string) $funcao['title'],
                            'ganhos' => 0.0,
                            'maximo' => 0.0,
                            'questoes' => 0,
                        ];
                    }
                    $porfuncao[$idfuncao]['ganhos'] += (float) $questao['ganhos'];
                    $porfuncao[$idfuncao]['maximo'] += (float) $questao['maxmark'];
                    $porfuncao[$idfuncao]['questoes']++;
                    $funcoesdatentativa[$idfuncao]['ganhos'] += (float) $questao['ganhos'];
                    $funcoesdatentativa[$idfuncao]['maximo'] += (float) $questao['maxmark'];
                    $funcoesdatentativa[$idfuncao]['questoes']++;
                }
            }

            $detalhes[] = [
                'id' => (int) $tentativa['id'],
                'quiz' => (string) $tentativa['quiz'],
                'area' => (string) ($areas[(int) $tentativa['quizid']]['areanome'] ?? ''),
                'curso' => (string) $tentativa['curso'],
                'inicio' => (int) $tentativa['inicio'],
                'fim' => (int) $tentativa['timeconcluida'],
                'nota' => $tentativa['sumgrades'] === null ? null : (float) $tentativa['sumgrades'],
                'resultados' => $resultados,
            ];

            // Cada vínculo do dia soma as tentativas que caíram naquele dia.
            $dia = strtotime(date('Y-m-d', (int) $tentativa['timeconcluida']));
            foreach ($funcoesdatentativa as $dados) {
                $dias[$dia] = true;
                if (!isset($evolucaofuncoes[$dados['id']])) {
                    $evolucaofuncoes[$dados['id']] = [
                        'id' => (int) $dados['id'],
                        'nome' => (string) $dados['codigo'],
                        'dias' => [],
                    ];
                }
                if (!isset($evolucaofuncoes[$dados['id']]['dias'][$dia])) {
                    $evolucaofuncoes[$dados['id']]['dias'][$dia] = ['ganhos' => 0.0, 'maximo' => 0.0, 'questoes' => 0];
                }
                $evolucaofuncoes[$dados['id']]['dias'][$dia]['ganhos'] += $dados['ganhos'];
                $evolucaofuncoes[$dados['id']]['dias'][$dia]['maximo'] += $dados['maximo'];
                $evolucaofuncoes[$dados['id']]['dias'][$dia]['questoes'] += $dados['questoes'];
            }
            foreach ($conteudosdatentativa as $dados) {
                $dias[$dia] = true;
                if (!isset($evolucao[$dados['id']])) {
                    $evolucao[$dados['id']] = [
                        'id' => (int) $dados['id'],
                        'nome' => (string) $dados['codigo'],
                        'dias' => [],
                    ];
                }
                if (!isset($evolucao[$dados['id']]['dias'][$dia])) {
                    $evolucao[$dados['id']]['dias'][$dia] = ['ganhos' => 0.0, 'maximo' => 0.0, 'questoes' => 0];
                }
                $evolucao[$dados['id']]['dias'][$dia]['ganhos'] += $dados['ganhos'];
                $evolucao[$dados['id']]['dias'][$dia]['maximo'] += $dados['maximo'];
                $evolucao[$dados['id']]['dias'][$dia]['questoes'] += $dados['questoes'];
            }

            if ($funcoesdatentativa || $conteudosdatentativa) {
                $serie[] = [
                    'tentativa' => (int) $tentativa['id'],
                    'quiz' => (string) $tentativa['quiz'],
                    'area' => (string) ($areas[(int) $tentativa['quizid']]['areanome'] ?? ''),
                    'time' => (int) $tentativa['timeconcluida'],
                    'funcoes' => array_values(array_map(static function (array $dados): array {
                        return [
                            'id' => $dados['id'],
                            'codigo' => $dados['codigo'],
                            'percentual' => $dados['maximo'] > 0
                                ? round(($dados['ganhos'] / $dados['maximo']) * 100) : 0,
                            'questoes' => $dados['questoes'],
                        ];
                    }, $funcoesdatentativa)),
                    'conteudos' => array_values(array_map(static function (array $dados): array {
                        return [
                            'id' => $dados['id'],
                            'codigo' => $dados['codigo'],
                            'percentual' => $dados['maximo'] > 0
                                ? round(($dados['ganhos'] / $dados['maximo']) * 100) : 0,
                            'questoes' => $dados['questoes'],
                        ];
                    }, $conteudosdatentativa)),
                ];
            }
        }

        // Série de cada vínculo (conteúdo ou função), com os dias em ordem crescente.
        $series = self::series_por_dia($evolucao);
        $seriesfuncoes = self::series_por_dia($evolucaofuncoes);
        $diasordenados = array_keys($dias);
        sort($diasordenados);

        $estatisticas = [];
        foreach ($porfuncao as $dados) {
            $estatisticas[] = [
                'id' => $dados['id'],
                'nome' => $dados['nome'],
                'codigo' => $dados['codigo'],
                'percentual' => $dados['maximo'] > 0
                    ? round(($dados['ganhos'] / $dados['maximo']) * 100) : 0,
                'questoes' => $dados['questoes'],
            ];
        }
        usort($estatisticas, static fn(array $a, array $b): int => strcasecmp($a['codigo'], $b['codigo']));

        return [
            'usuario' => [
                'id' => (int) $usuario->id,
                'nome' => fullname($usuario),
                'username' => (string) $usuario->username,
            ],
            'funcoes' => $estatisticas,
            'tentativas' => $detalhes,
            'serie' => $serie,
            'evolucao' => [
                'dias' => $diasordenados,
                'series' => $series,
            ],
            'evolucaoFuncoes' => [
                'dias' => $diasordenados,
                'series' => $seriesfuncoes,
            ],
            'pareceres' => self::pareceres($userid),
        ];
    }

    /**
     * Séries de evolução: um ponto por dia para cada vínculo (conteúdo ou função).
     *
     * O percentual é ponderado pela nota máxima das questões do dia, a mesma
     * regra do total do relatório.
     *
     * @param array $evolucao id do vínculo => ['id', 'nome', 'dias' => [dia => ganhos/maximo/questoes]]
     * @return array lista de séries com os dias em ordem crescente
     */
    private static function series_por_dia(array $evolucao): array {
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
        return $series;
    }

    /**
     * Funções cognitivas ligadas a cada questão pelo Classificador.
     *
     * @param int[] $questionids
     * @return array questionid => lista de funções
     */
    private static function funcoes_por_questao(array $questionids): array {
        global $DB;

        $ids = comum::ids_array($questionids);
        if (!$ids) {
            return [];
        }

        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'qi');
        $params['tiporelacao'] = classificador::FUNCAO;
        // A função cognitiva é o cadastro do Título (`title`), com a `sigla`
        // opcional — não existe `name`/`code` nessa tabela (§16).
        $sql = "SELECT r.questionid, f.id, f.title, f.sigla
                  FROM {" . classificador::TABELA . "} r
                  JOIN {" . classificador::TABELA_FUNCAO . "} f ON f.id = r.relacaoid
                 WHERE r.tiporelacao = :tiporelacao
                   AND r.questionid $insql
              ORDER BY f.title ASC";
        $registros = $DB->get_records_sql($sql, $params);

        $saida = [];
        foreach ($registros as $registro) {
            $saida[(int) $registro->questionid][] = [
                'id' => (int) $registro->id,
                'name' => (string) $registro->title,
                'title' => (string) $registro->title,
            ];
        }
        return $saida;
    }

    /**
     * Conteúdos curriculares ligados a cada questão pelo Classificador.
     *
     * O rótulo do conteúdo é o Título (código `Conteúdo_curricular_`), com o
     * `name` como fallback de registro antigo (§6).
     *
     * @param int[] $questionids
     * @return array questionid => lista de conteúdos
     */
    private static function conteudos_por_questao(array $questionids): array {
        global $DB;

        $ids = comum::ids_array($questionids);
        if (!$ids) {
            return [];
        }

        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'qc');
        $params['tiporelacao'] = classificador::CONTEUDO;
        $sql = "SELECT r.questionid, e.id, e.title
                  FROM {" . classificador::TABELA . "} r
                  JOIN {" . classificador::TABELA_CONTEUDO . "} e ON e.id = r.relacaoid
                 WHERE r.tiporelacao = :tiporelacao
                   AND r.questionid $insql
              ORDER BY e.title ASC";
        $registros = $DB->get_records_sql($sql, $params);

        $saida = [];
        foreach ($registros as $registro) {
            $saida[(int) $registro->questionid][] = [
                'id' => (int) $registro->id,
                'nome' => (string) $registro->title,
            ];
        }
        return $saida;
    }

    /**
     * Pareceres registrados para o estudante, do mais recente para o mais antigo.
     *
     * @param int $userid estudante
     * @return array
     */
    public static function pareceres(int $userid): array {
        global $DB;

        $sql = "SELECT p.id, p.parecer, p.data, p.timecreated, p.usermodified,
                       u.firstname, u.lastname, u.firstnamephonetic, u.lastnamephonetic,
                       u.middlename, u.alternatename
                  FROM {" . self::TABELA_PARECER . "} p
             LEFT JOIN {user} u ON u.id = p.usermodified
                 WHERE p.userid = :userid
              ORDER BY p.id DESC";
        $registros = $DB->get_records_sql($sql, ['userid' => $userid]);
        $removido = get_string('usuario_removido', 'local_gestaoacademica');

        $saida = [];
        foreach ($registros as $registro) {
            $autor = $registro->firstname === null ? $removido : fullname($registro);
            $saida[] = [
                'id' => (int) $registro->id,
                'parecer' => (string) $registro->parecer,
                'data' => (int) $registro->data,
                'timecreated' => (int) $registro->timecreated,
                'autor' => $autor,
            ];
        }
        return $saida;
    }

    /**
     * Grava um parecer do usuário da sessão sobre o relatório do estudante.
     *
     * @param array $payload corpo da requisição (`userid`, `parecer`, `data`)
     * @param int $autorid usuário da sessão
     * @return int id do parecer
     */
    public static function salvar_parecer(array $payload, int $autorid): int {
        global $DB;

        $userid = (int) ($payload['userid'] ?? 0);
        if ($userid <= 0 || !$DB->record_exists('user', ['id' => $userid, 'deleted' => 0])) {
            throw new \moodle_exception('erro_usuario_invalido', 'local_gestaoacademica');
        }
        $parecer = trim((string) ($payload['parecer'] ?? ''));
        if ($parecer === '') {
            throw new \moodle_exception('erro_parecer_obrigatorio', 'local_gestaoacademica');
        }
        $data = (int) ($payload['data'] ?? 0);
        if ($data <= 0) {
            $data = time();
        }
        // A data do parecer é só o dia escolhido: normaliza para a meia-noite.
        $data = usergetmidnight($data);

        $agora = time();
        $registro = (object) [
            'userid' => $userid,
            'parecer' => $parecer,
            'data' => $data,
            'usermodified' => $autorid,
            'timecreated' => $agora,
            'timemodified' => $agora,
        ];
        return (int) $DB->insert_record(self::TABELA_PARECER, $registro);
    }
}
