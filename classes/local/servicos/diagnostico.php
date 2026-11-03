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
 * Diagnóstico discente: o estudante cruzado com toda a cadeia acadêmica.
 *
 * Somente leitura. O caminho é o mesmo do Histórico acadêmico discente —
 * subturma → turma → vínculo do curso → currículo → unidades didáticas — e
 * dele saem os eventos da programação, as listas de presença, os diários de
 * instrução, as avaliações da unidade e os quizzes vinculados.
 *
 * Nada é recalculado de outra forma: as unidades vêm de
 * `historico_discente::unidades_do_curriculo()`, as tentativas de
 * `tentativas::lote()`/`tentativas::questoes()` (a regra única de "tentativa
 * concluída") e as relações item → função cognitiva/conteúdo do
 * classificador. As porcentagens são calculadas aqui porque são do
 * diagnóstico, não de uma tela existente.
 *
 * Os eventos da lista de presença e do diário guardam o snapshot de
 * `unidadeids` (AGENTS.md §16), então a unidade de cada presença/fato é a do
 * evento gravado, nunca recalculada da programação.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class diagnostico {
    /** Teto de estudantes listados no seletor, como nos demais relatórios. */
    public const LIMITE_USUARIOS = 500;

    /**
     * Estudantes que podem ser diagnosticados: os membros de alguma subturma.
     *
     * @param int $limite máximo de estudantes
     * @return array lista de ['id','nome','username']
     */
    public static function usuarios(int $limite = self::LIMITE_USUARIOS): array {
        return historico_discente::usuarios($limite);
    }

    /**
     * Diagnóstico do estudante.
     *
     * @param int $userid estudante
     * @param int $cursoid filtro por curso acadêmico (0 = todos)
     * @param int $projetoid filtro por projeto pedagógico (0 = todos)
     * @param int $unidadeid filtro por unidade didática (0 = todas)
     * @return array
     */
    public static function relatorio(int $userid, int $cursoid = 0, int $projetoid = 0,
                                     int $unidadeid = 0): array {
        global $DB;

        $campos = 'id, firstname, lastname, firstnamephonetic, lastnamephonetic, middlename, alternatename, username';
        $usuario = $DB->get_record('user', ['id' => $userid, 'deleted' => 0], $campos);
        if (!$usuario) {
            throw new \moodle_exception('erro_usuario_invalido', 'local_gestaoacademica');
        }

        // Os filtros são guardados antes do laço: `$cursoid`, `$projetoid` e
        // `$unidadeid` são reutilizados como chaves internas logo abaixo.
        $filtrocurso = $cursoid;
        $filtroprojeto = $projetoid;
        $filtrounidade = $unidadeid;
        $cursoid = 0;
        $projetoid = 0;
        $unidadeid = 0;

        // Cursos acadêmicos do estudante (subturma → turma → vínculo do curso) e,
        // por curso, o projeto pedagógico e os currículos do vínculo.
        $cursos = [];
        $projetos = [];
        $unidades = [];
        foreach (self::historico_dos_cursos($userid) as $curso) {
            $vinculos = $DB->get_records('local_gestaoacademica_curso_vinculo',
                ['cursoid' => (int) $curso['id']], 'id', 'id, projetoid, curriculoid');
            $projetoid = 0;
            $curriculos = [];
            foreach ($vinculos as $vinculo) {
                if ((int) $vinculo->projetoid > 0 && $projetoid === 0) {
                    $projetoid = (int) $vinculo->projetoid;
                }
                if ((int) $vinculo->curriculoid > 0) {
                    $curriculos[(int) $vinculo->curriculoid] = (int) $vinculo->curriculoid;
                }
            }
            // O vínculo pode ter mais de um currículo: as unidades de todos eles
            // entram no curso, sem repetir a mesma unidade.
            $listaunidades = [];
            foreach ($curso['unidades'] as $unidade) {
                $listaunidades[(int) $unidade['id']] = $unidade;
            }
            foreach ($curriculos as $curriculoid) {
                foreach (historico_discente::unidades_do_curriculo($curriculoid) as $unidade) {
                    $listaunidades[(int) $unidade['id']] ??= $unidade;
                }
            }

            $projetonome = '';
            $projetocodigo = '';
            if ($projetoid > 0) {
                $projeto = $DB->get_record('local_gestaoacademica_projeto_pedagogico',
                    ['id' => $projetoid], 'id, title', IGNORE_MISSING);
                if ($projeto) {
                    $projetonome = (string) $projeto->title;
                    $projetocodigo = (string) $projeto->title;
                    $projetos[$projetoid] = [
                        'id' => $projetoid,
                        'nome' => $projetonome,
                        'codigo' => $projetocodigo,
                    ];
                }
            }
            // O curso acadêmico não tem Nome próprio: o Título (código) é o rótulo
            // quando `name` está vazio (§16).
            $cursos[(int) $curso['id']] = [
                'id' => (int) $curso['id'],
                'nome' => $curso['nome'] !== '' ? (string) $curso['nome'] : (string) $curso['codigo'],
                'codigo' => (string) $curso['codigo'],
                'projetoid' => $projetoid,
                'projetonome' => $projetonome,
                'projetocodigo' => $projetocodigo,
            ];

            foreach ($listaunidades as $unidade) {
                $unidades[(int) $unidade['id']] = [
                    'id' => (int) $unidade['id'],
                    'nome' => (string) $unidade['nome'],
                    'codigo' => (string) $unidade['codigo'],
                    'cursoid' => (int) $curso['id'],
                    'cursonome' => $cursos[(int) $curso['id']]['nome'],
                    'projetoid' => $projetoid,
                    'projetonome' => $projetonome,
                ];
            }
        }

        // Filtros de tela: as opções saem do conjunto completo do estudante, para
        // o seletor não perder as alternativas depois de filtrar.
        // (A aplicação dos filtros fica depois das opções.)
        $filtros = [
            'cursos' => array_values(array_map(static fn(array $curso): array => [
                'id' => $curso['id'],
                'nome' => $curso['nome'],
                'codigo' => $curso['codigo'],
            ], $cursos)),
            'projetos' => array_values(array_map(static fn(array $projeto): array => [
                'id' => $projeto['id'],
                'nome' => $projeto['nome'],
            ], $projetos)),
            'unidades' => array_values(array_map(static fn(array $unidade): array => [
                'id' => $unidade['id'],
                'nome' => $unidade['nome'],
                'cursoid' => $unidade['cursoid'],
                'projetoid' => $unidade['projetoid'],
            ], $unidades)),
        ];

        if ($filtrocurso > 0) {
            $unidades = array_filter($unidades,
                static fn(array $unidade): bool => $unidade['cursoid'] === $filtrocurso);
        }
        if ($filtroprojeto > 0) {
            $unidades = array_filter($unidades,
                static fn(array $unidade): bool => $unidade['projetoid'] === $filtroprojeto);
        }
        if ($filtrounidade > 0) {
            $unidades = array_filter($unidades,
                static fn(array $unidade): bool => $unidade['id'] === $filtrounidade);
        }
        $idsunidades = array_keys($unidades);

        // Avaliações da unidade, com os quizzes do Moodle vinculados a cada uma.
        $avaliacoes = self::avaliacoes($idsunidades);
        $quizids = [];
        // `$avaliacoes` é unidade → lista de avaliações: o laço precisa dos dois
        // níveis, senão nenhum quiz entra no cálculo do acerto.
        foreach ($avaliacoes as $listaavaliacoes) {
            foreach ($listaavaliacoes as $avaliacao) {
                foreach ($avaliacao['quizids'] as $quizid) {
                    $quizids[$quizid] = $quizid;
                }
            }
        }

        // Eventos, presenças, diários e acerto por item: cada um entra na unidade
        // do snapshot do evento/a avaliação.
        $eventos = self::eventos($userid, $idsunidades);
        $presencas = self::presencas($userid, $idsunidades);
        $diarios = self::diarios($userid, $idsunidades);
        $desempenho = self::desempenho($userid, array_values($quizids));

        $saida = [];
        foreach ($unidades as $unidadeid => $unidade) {
            $unidadeid = (int) $unidadeid;
            $lista = self::unidade($unidade, $eventos[$unidadeid] ?? [], $presencas[$unidadeid] ?? null,
                $diarios[$unidadeid] ?? null, $avaliacoes[$unidadeid] ?? [], $desempenho['unidades'][$unidadeid] ?? []);
            $saida[] = $lista;
        }

        return [
            'usuario' => [
                'id' => (int) $usuario->id,
                'nome' => fullname($usuario),
                'username' => (string) $usuario->username,
            ],
            'filtros' => $filtros,
            'curso' => $filtrocurso > 0 ? ($cursos[$filtrocurso]['nome'] ?? '') : '',
            'projeto' => $filtroprojeto > 0 ? ($projetos[$filtroprojeto]['nome'] ?? '') : '',
            'unidade' => $filtrounidade > 0 ? (string) ($unidades[$filtrounidade]['nome'] ?? '') : '',
            'unidades' => $saida,
            'funcoes' => $desempenho['funcoes'],
            'conteudos' => $desempenho['conteudos'],
            'resumo' => self::resumo($saida, $desempenho),
        ];
    }

    /**
     * Cursos acadêmicos do estudante (a mesma leitura do histórico discente).
     *
     * @param int $userid
     * @return array
     */
    private static function historico_dos_cursos(int $userid): array {
        return historico_discente::cursos_academicos($userid);
    }

    /**
     * Eventos de cada unidade, com a presença e o diário do estudante no dia.
     *
     * O evento vem da programação (pelo `unidadeids` dele), mas a presença e a
     * observação saem do **snapshot** da lista e do diário (`eventoid`), que é o
     * que foi gravado — a programação pode ter mudado depois. Evento que saiu da
     * programação mas continua no snapshot entra pela unidade do próprio
     * snapshot, para a presença do dia não desaparecer do detalhe.
     *
     * @param int $userid estudante
     * @param int[] $unidadeids unidades do diagnóstico
     * @return array<int, array> unidadeid => eventos
     */
    private static function eventos(int $userid, array $unidadeids): array {
        global $DB;

        if (!$unidadeids) {
            return [];
        }

        $legendas = self::legendas();
        $nomesmetodologias = [];
        foreach (metodologias::listar() as $metodologia) {
            $nomesmetodologias[(int) $metodologia['id']] =
                (string) ($metodologia['title'] ?? $metodologia['name'] ?? '');
        }

        // Detalhe por evento: presenças, diários e o snapshot do evento.
        $detalhes = [];
        $sql = "SELECT ev.eventoid, ev.data, ev.name, ev.starttime, ev.endtime, ev.unidadeids,
                       a.presenca, a.motivolegendaid, a.listaid, q.title AS titulo, q.timecreated
                  FROM {local_gestaoacademica_lista_presenca_aluno} a
                  JOIN {local_gestaoacademica_lista_presenca_evento} ev ON ev.listaid = a.listaid
                  JOIN {local_gestaoacademica_lista_presenca} l ON l.id = a.listaid
                  JOIN {local_gestaoacademica_enquete} q ON q.id = l.enqueteid
                 WHERE a.userid = :userid
                   AND q.modalidade = :modalidade
              ORDER BY ev.data ASC, ev.starttime ASC, ev.id ASC";
        $registros = $DB->get_records_sql($sql, [
            'userid' => $userid,
            'modalidade' => listas_presenca::MODALIDADE,
        ]);
        foreach ($registros as $registro) {
            $eventoid = (int) $registro->eventoid;
            $legenda = $legendas[(int) $registro->motivolegendaid] ?? ['nome' => '', 'sigla' => ''];
            $detalhes[$eventoid]['listas'][] = [
                'listaid' => (int) $registro->listaid,
                'titulo' => (string) $registro->titulo,
                'timecreated' => (int) $registro->timecreated,
                'presenca' => (string) $registro->presenca,
                'motivo' => (string) $legenda['nome'],
                'motivosigla' => (string) $legenda['sigla'],
            ];
            $detalhes[$eventoid]['snapshot'] ??= self::snapshot($registro);
        }

        $sql = "SELECT ev.eventoid, ev.data, ev.name, ev.starttime, ev.endtime, ev.unidadeids,
                       d.id AS diarioid, d.metodologiaids, a.observacao, a.fatolegendaids,
                       q.title AS titulo
                  FROM {local_gestaoacademica_diario_aluno} a
                  JOIN {local_gestaoacademica_diario} d ON d.id = a.diarioid
                  JOIN {local_gestaoacademica_diario_evento} ev ON ev.diarioid = d.id
                  JOIN {local_gestaoacademica_enquete} q ON q.id = d.enqueteid
                 WHERE a.userid = :userid
                   AND q.modalidade = :modalidade
              ORDER BY ev.data ASC, ev.starttime ASC, ev.id ASC";
        $registros = $DB->get_records_sql($sql, [
            'userid' => $userid,
            'modalidade' => diarios::MODALIDADE,
        ]);
        foreach ($registros as $registro) {
            $eventoid = (int) $registro->eventoid;
            $metodologias = [];
            foreach (comum::ids_array($registro->metodologiaids) as $metodologiaid) {
                $metodologias[] = $nomesmetodologias[$metodologiaid] ?? ('#' . $metodologiaid);
            }
            $fatos = [];
            foreach (comum::ids_array($registro->fatolegendaids) as $legendaid) {
                $legenda = $legendas[$legendaid] ?? null;
                if (!$legenda) {
                    continue;
                }
                $fatos[] = $legenda['sigla'] !== '' ? $legenda['sigla'] : $legenda['nome'];
            }
            $detalhes[$eventoid]['diarios'][] = [
                'id' => (int) $registro->diarioid,
                'titulo' => (string) $registro->titulo,
                'observacao' => trim(strip_tags((string) $registro->observacao)),
                'metodologias' => $metodologias,
                'fatos' => $fatos,
            ];
            $detalhes[$eventoid]['snapshot'] ??= self::snapshot($registro);
        }

        $saida = [];
        $usados = [];
        $sql = "SELECT ev.id, ev.name, ev.starttime, ev.endtime, ev.unidadeids, d.data
                  FROM {local_gestaoacademica_programacao_evento} ev
                  JOIN {local_gestaoacademica_programacao_dia} d ON d.id = ev.diaid
              ORDER BY d.data ASC, ev.starttime ASC, ev.id ASC";
        foreach ($DB->get_records_sql($sql) as $evento) {
            $eventoid = (int) $evento->id;
            $unidades = array_intersect(comum::ids_array($evento->unidadeids), $unidadeids);
            if (!$unidades) {
                continue;
            }
            $usados[$eventoid] = true;
            $entrada = self::entrada_evento($eventoid, [
                'data' => (int) $evento->data,
                'nome' => (string) $evento->name,
                'starttime' => (string) $evento->starttime,
                'endtime' => (string) $evento->endtime,
            ], $detalhes[$eventoid] ?? []);
            foreach ($unidades as $unidadeid) {
                $saida[(int) $unidadeid][] = $entrada;
            }
        }

        // Evento que já saiu da programação mas está no snapshot da lista/diário.
        foreach ($detalhes as $eventoid => $detalhe) {
            if (isset($usados[$eventoid]) || empty($detalhe['snapshot'])) {
                continue;
            }
            $unidades = array_intersect($detalhe['snapshot']['unidadeids'], $unidadeids);
            $entrada = self::entrada_evento((int) $eventoid, $detalhe['snapshot'], $detalhe);
            foreach ($unidades as $unidadeid) {
                $saida[(int) $unidadeid][] = $entrada;
            }
        }

        foreach ($saida as $unidadeid => $eventos) {
            usort($eventos, static fn(array $a, array $b): int => [$a['data'], $a['starttime']] <=> [$b['data'], $b['starttime']]);
            $saida[$unidadeid] = $eventos;
        }
        return $saida;
    }

    /**
     * Snapshot comum do evento na lista de presença e no diário.
     *
     * @param \stdClass $registro linha com `eventoid`, data, nome e horários
     * @return array
     */
    private static function snapshot(\stdClass $registro): array {
        return [
            'data' => (int) $registro->data,
            'nome' => (string) $registro->name,
            'starttime' => (string) $registro->starttime,
            'endtime' => (string) $registro->endtime,
            'unidadeids' => comum::ids_array($registro->unidadeids ?? ''),
        ];
    }

    /**
     * Linha do evento no relatório, com a presença e o diário do dia.
     *
     * @param int $eventoid id do evento da programação
     * @param array $base data, nome e horários do evento
     * @param array $detalhe presenças, diários e snapshot do evento
     * @return array
     */
    private static function entrada_evento(int $eventoid, array $base, array $detalhe): array {
        return [
            'id' => $eventoid,
            'data' => (int) $base['data'],
            'nome' => (string) $base['nome'],
            'starttime' => (string) $base['starttime'],
            'endtime' => (string) $base['endtime'],
            'listas' => $detalhe['listas'] ?? [],
            'diarios' => $detalhe['diarios'] ?? [],
        ];
    }

    /**
     * Presenças do estudante por unidade, a partir dos eventos da lista.
     *
     * Cada lista de presença é uma linha por estudante (P/A), então a
     * porcentagem da unidade é a das listas cujos eventos incluem a unidade.
     *
     * @param int $userid
     * @param int[] $unidadeids
     * @return array<int, array>
     */
    private static function presencas(int $userid, array $unidadeids): array {
        global $DB;

        if (!$unidadeids) {
            return [];
        }

        $sql = "SELECT a.listaid, a.presenca, a.motivolegendaid,
                       e.data, e.name, e.starttime, e.endtime, e.unidadeids
                  FROM {local_gestaoacademica_lista_presenca_aluno} a
                  JOIN {local_gestaoacademica_lista_presenca_evento} e ON e.listaid = a.listaid
                  JOIN {local_gestaoacademica_lista_presenca} l ON l.id = a.listaid
                  JOIN {local_gestaoacademica_enquete} q ON q.id = l.enqueteid
                 WHERE a.userid = :userid
                   AND q.modalidade = :modalidade
              ORDER BY e.data ASC, e.starttime ASC, e.id ASC";
        $registros = $DB->get_records_sql($sql, [
            'userid' => $userid,
            'modalidade' => listas_presenca::MODALIDADE,
        ]);

        $saida = [];
        foreach ($registros as $registro) {
            foreach (array_intersect(comum::ids_array($registro->unidadeids), $unidadeids) as $unidadeid) {
                $unidadeid = (int) $unidadeid;
                if (!isset($saida[$unidadeid])) {
                    $saida[$unidadeid] = [
                        'listas' => 0,
                        'presentes' => 0,
                        'ausentes' => 0,
                        'com_motivo' => 0,
                    ];
                }
                // Uma lista tem várias linhas de evento: a presença conta uma vez
                // por lista (o estudante é o mesmo em todos os eventos dela).
                if (isset($saida[$unidadeid]['listas_ids'][(int) $registro->listaid])) {
                    continue;
                }
                $saida[$unidadeid]['listas_ids'][(int) $registro->listaid] = true;
                $saida[$unidadeid]['listas']++;
                if ((string) $registro->presenca === 'P') {
                    $saida[$unidadeid]['presentes']++;
                } else {
                    $saida[$unidadeid]['ausentes']++;
                    if ((int) $registro->motivolegendaid > 0) {
                        $saida[$unidadeid]['com_motivo']++;
                    }
                }
            }
        }

        foreach ($saida as $unidadeid => $dados) {
            unset($saida[$unidadeid]['listas_ids']);
            $saida[$unidadeid]['percentual'] = self::percentual($dados['presentes'], $dados['listas']);
        }
        return $saida;
    }

    /**
     * Diários de instrução do estudante por unidade: metodologias e fatos.
     *
     * A porcentagem de uma metodologia é a dos diários da unidade que a usaram;
     * a de um fato observado, a dos diários em que ele foi marcado no estudante.
     *
     * @param int $userid
     * @param int[] $unidadeids
     * @return array<int, array>
     */
    private static function diarios(int $userid, array $unidadeids): array {
        global $DB;

        if (!$unidadeids) {
            return [];
        }

        $sql = "SELECT d.id, d.metodologiaids, a.fatolegendaids,
                       e.data, e.name, e.starttime, e.endtime, e.unidadeids
                  FROM {local_gestaoacademica_diario_aluno} a
                  JOIN {local_gestaoacademica_diario} d ON d.id = a.diarioid
                  JOIN {local_gestaoacademica_diario_evento} e ON e.diarioid = d.id
                  JOIN {local_gestaoacademica_enquete} q ON q.id = d.enqueteid
                 WHERE a.userid = :userid
                   AND q.modalidade = :modalidade
              ORDER BY e.data ASC, e.starttime ASC, e.id ASC";
        $registros = $DB->get_records_sql($sql, [
            'userid' => $userid,
            'modalidade' => diarios::MODALIDADE,
        ]);

        $saida = [];
        foreach ($registros as $registro) {
            foreach (array_intersect(comum::ids_array($registro->unidadeids), $unidadeids) as $unidadeid) {
                $unidadeid = (int) $unidadeid;
                if (!isset($saida[$unidadeid])) {
                    $saida[$unidadeid] = ['diarios' => [], 'metodologias' => [], 'fatos' => []];
                }
                $diarioid = (int) $registro->id;
                if (isset($saida[$unidadeid]['diarios'][$diarioid])) {
                    continue;
                }
                $saida[$unidadeid]['diarios'][$diarioid] = true;
                foreach (comum::ids_array($registro->metodologiaids) as $metodologiaid) {
                    $saida[$unidadeid]['metodologias'][$metodologiaid] =
                        ($saida[$unidadeid]['metodologias'][$metodologiaid] ?? 0) + 1;
                }
                foreach (comum::ids_array($registro->fatolegendaids) as $legendaid) {
                    $saida[$unidadeid]['fatos'][$legendaid] =
                        ($saida[$unidadeid]['fatos'][$legendaid] ?? 0) + 1;
                }
            }
        }

        $nomesmetodologias = [];
        foreach (metodologias::listar() as $metodologia) {
            $nomesmetodologias[(int) $metodologia['id']] = (string) ($metodologia['title'] ?? $metodologia['name'] ?? '');
        }
        $legendas = self::legendas();

        $saidaFinal = [];
        foreach ($saida as $unidadeid => $dados) {
            $total = count($dados['diarios']);
            $listametodologias = [];
            foreach ($dados['metodologias'] as $metodologiaid => $ocorrencias) {
                $listametodologias[] = [
                    'id' => (int) $metodologiaid,
                    'nome' => $nomesmetodologias[(int) $metodologiaid] ?? ('#' . $metodologiaid),
                    'diarios' => (int) $ocorrencias,
                    'percentual' => self::percentual((int) $ocorrencias, $total),
                ];
            }
            usort($listametodologias, static fn(array $a, array $b): int => $b['diarios'] <=> $a['diarios']);
            $listafatos = [];
            foreach ($dados['fatos'] as $legendaid => $ocorrencias) {
                $legenda = $legendas[(int) $legendaid] ?? ['nome' => '#' . $legendaid, 'sigla' => ''];
                $listafatos[] = [
                    'id' => (int) $legendaid,
                    'nome' => $legenda['nome'],
                    'sigla' => $legenda['sigla'],
                    'ocorrencias' => (int) $ocorrencias,
                    'percentual' => self::percentual((int) $ocorrencias, $total),
                ];
            }
            usort($listafatos, static fn(array $a, array $b): int => $b['ocorrencias'] <=> $a['ocorrencias']);

            $saidaFinal[$unidadeid] = [
                'diarios' => $total,
                'metodologias' => $listametodologias,
                'fatos' => $listafatos,
            ];
        }
        return $saidaFinal;
    }

    /**
     * Avaliações de cada unidade, com os quizzes do Moodle vinculados.
     *
     * @param int[] $unidadeids
     * @return array<int, array> unidadeid => avaliações
     */
    private static function avaliacoes(array $unidadeids): array {
        global $DB;

        if (!$unidadeids) {
            return [];
        }
        $saida = [];
        $quiznomes = [];
        foreach ($DB->get_records('local_gestaoacademica_curriculo_avaliacao', null, 'title ASC, id ASC',
                'id, title, unidadecurricularids, avaliacaotipoids, quizids') as $avaliacao) {
            $comuns = array_intersect(comum::ids_array($avaliacao->unidadecurricularids), $unidadeids);
            if (!$comuns) {
                continue;
            }
            $tipos = [];
            foreach (comum::ids_array($avaliacao->avaliacaotipoids) as $tipoid) {
                $nome = $DB->get_field('local_gestaoacademica_curriculo_avaliacao_tipo', 'title', ['id' => $tipoid]);
                if ($nome) {
                    $tipos[] = (string) $nome;
                }
            }
            $lista = [
                'id' => (int) $avaliacao->id,
                'nome' => (string) $avaliacao->title,
                'tipos' => $tipos,
                'quizids' => comum::ids_array($avaliacao->quizids),
                'quizzes' => [],
            ];
            foreach ($lista['quizids'] as $quizid) {
                if (!isset($quiznomes[$quizid])) {
                    $quiznomes[$quizid] = (string) $DB->get_field('quiz', 'name', ['id' => $quizid], IGNORE_MISSING);
                }
                if ($quiznomes[$quizid] !== '') {
                    $lista['quizzes'][] = ['id' => $quizid, 'nome' => $quiznomes[$quizid]];
                }
            }
            foreach ($comuns as $unidadeid) {
                $saida[(int) $unidadeid][] = $lista;
            }
        }
        return $saida;
    }

    /**
     * Acerto por função cognitiva e por conteúdo curricular, por unidade.
     *
     * As tentativas seguem a regra única de `tentativas::lote()` (só as
     * finalizadas do estudante) e cada questão entra nas funções e nos
     * conteúdos do classificador; o percentual é a soma dos pontos ganhos sobre
     * a soma das notas máximas dos itens.
     *
     * @param int $userid
     * @param int[] $quizids quizzes das avaliações das unidades
     * @return array{unidades: array, funcoes: array, conteudos: array}
     */
    private static function desempenho(int $userid, array $quizids): array {
        global $DB;

        $vazio = ['unidades' => [], 'funcoes' => [], 'conteudos' => []];
        if (!$quizids) {
            return $vazio;
        }

        $tentativas = tentativas::lote($quizids, [], [$userid]);
        if (!$tentativas) {
            return $vazio;
        }
        $questoes = tentativas::questoes(array_column($tentativas, 'uid'));
        if (!$questoes) {
            return $vazio;
        }

        // Quiz → unidades: é a avaliação da unidade que diz em quais unidades o
        // quiz entra (o mesmo quiz pode servir a mais de uma unidade).
        $quizunidades = [];
        foreach ($DB->get_records('local_gestaoacademica_curriculo_avaliacao', null, 'id',
                'id, unidadecurricularids, quizids') as $avaliacao) {
            foreach (comum::ids_array($avaliacao->quizids) as $quizid) {
                foreach (comum::ids_array($avaliacao->unidadecurricularids) as $unidadeid) {
                    $quizunidades[$quizid][$unidadeid] = $unidadeid;
                }
            }
        }

        // A questão chega pelo id da utilização de questões: o mapa leva a
        // utilização ao quiz da tentativa.
        $quizdautilizacao = [];
        foreach ($tentativas as $tentativa) {
            $quizdautilizacao[(int) $tentativa['uid']] = (int) $tentativa['quizid'];
        }

        $relacoes = self::relacoes(array_values(array_unique(array_column($questoes, 'questionid'))));
        $nomesfuncoes = self::funcoes();
        $nomesconteudos = self::conteudos();

        // Acumuladores: pontos ganhos e notas máximas por item, por unidade.
        $acumulado = [];
        $globalfuncoes = [];
        $globalconteudos = [];
        foreach ($questoes as $questao) {
            $relacao = $relacoes[(int) $questao['questionid']] ?? ['funcao' => [], 'conteudo' => []];
            if (!$relacao['funcao'] && !$relacao['conteudo']) {
                continue;
            }
            $ganhos = (float) $questao['ganhos'];
            $maximo = (float) $questao['maxmark'];
            $quizid = $quizdautilizacao[(int) $questao['uid']] ?? 0;
            foreach ($quizunidades[$quizid] ?? [] as $unidadeid) {
                $acumulado[$unidadeid] ??= ['funcoes' => [], 'conteudos' => []];
                self::somar($acumulado[$unidadeid]['funcoes'], $relacao['funcao'], $ganhos, $maximo);
                self::somar($acumulado[$unidadeid]['conteudos'], $relacao['conteudo'], $ganhos, $maximo);
            }
            self::somar($globalfuncoes, $relacao['funcao'], $ganhos, $maximo);
            self::somar($globalconteudos, $relacao['conteudo'], $ganhos, $maximo);
        }

        $unidades = [];
        foreach ($acumulado as $unidadeid => $dados) {
            $unidades[$unidadeid] = [
                'funcoes' => self::formatar($dados['funcoes'], $nomesfuncoes),
                'conteudos' => self::formatar($dados['conteudos'], $nomesconteudos),
            ];
        }

        return [
            'unidades' => $unidades,
            'funcoes' => self::formatar($globalfuncoes, $nomesfuncoes),
            'conteudos' => self::formatar($globalconteudos, $nomesconteudos),
        ];
    }

    /**
     * Soma os pontos ganhos e a nota máxima de uma questão nas relações.
     *
     * @param array $acumulador referência do acumulador (id => [ganhos, máximo])
     * @param int[] $ids funções ou conteúdos da questão
     * @param float $ganhos
     * @param float $maximo
     */
    private static function somar(array &$acumulador, array $ids, float $ganhos, float $maximo): void {
        foreach ($ids as $id) {
            $acumulador[$id] ??= [0.0, 0.0];
            $acumulador[$id][0] += $ganhos;
            $acumulador[$id][1] += $maximo;
        }
    }

    /**
     * Converte os acumuladores na lista da tela, com os nomes do catálogo.
     *
     * @param array $acumulador id => [ganhos, máximo]
     * @param array<int, array> $nomes catálogo (id, título e sigla)
     * @return array
     */
    private static function formatar(array $acumulador, array $nomes): array {
        $saida = [];
        foreach ($acumulador as $id => $valores) {
            [$ganhos, $maximo] = $valores;
            $saida[] = [
                'id' => (int) $id,
                'nome' => $nomes[(int) $id]['nome'] ?? ('#' . $id),
                'sigla' => $nomes[(int) $id]['sigla'] ?? '',
                'ganhos' => round($ganhos, 2),
                'maximo' => round($maximo, 2),
                'percentual' => $maximo > 0 ? round($ganhos / $maximo * 100, 1) : null,
            ];
        }
        usort($saida, static fn(array $a, array $b): int => ($b['percentual'] ?? -1) <=> ($a['percentual'] ?? -1));
        return $saida;
    }

    /**
     * Relações de cada questão com funções cognitivas e conteúdos curriculares.
     *
     * @param int[] $questionids
     * @return array questionid => ['funcao' => int[], 'conteudo' => int[]]
     */
    private static function relacoes(array $questionids): array {
        global $DB;

        if (!$questionids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($questionids, SQL_PARAMS_NAMED, 'questao');
        $saida = [];
        $sql = "SELECT id, questionid, tiporelacao, relacaoid
                  FROM {local_gestaoacademica_classificador_relacao}
                 WHERE questionid $insql
              ORDER BY id ASC";
        foreach ($DB->get_records_sql($sql, $params) as $relacao) {
            $tipo = (string) $relacao->tiporelacao;
            if (!in_array($tipo, [classificador::FUNCAO, classificador::CONTEUDO], true)) {
                continue;
            }
            $questionid = (int) $relacao->questionid;
            // As duas listas existem sempre. A questão pode ter só função ou só
            // conteúdo (as competências do conteúdo e o próprio conteúdo são
            // opcionais), e quem consome soma as duas sem checar a chave — sem
            // esta inicialização, `$relacao['conteudo']` vinha null e
            // `somar()` estourava com TypeError.
            $saida[$questionid] ??= [classificador::FUNCAO => [], classificador::CONTEUDO => []];
            $saida[$questionid][$tipo][] = (int) $relacao->relacaoid;
        }
        return $saida;
    }

    /**
     * Catálogo de funções cognitivas com nome e sigla.
     *
     * @return array<int, array{nome: string, sigla: string}>
     */
    private static function funcoes(): array {
        $saida = [];
        foreach (classificador::funcoes() as $funcao) {
            $saida[(int) $funcao['id']] = [
                'nome' => (string) $funcao['title'],
                'sigla' => (string) $funcao['sigla'],
            ];
        }
        return $saida;
    }

    /**
     * Catálogo de conteúdos curriculares com o título.
     *
     * @return array<int, array{nome: string, sigla: string}>
     */
    private static function conteudos(): array {
        $saida = [];
        foreach (classificador::conteudos() as $conteudo) {
            $saida[(int) $conteudo['id']] = [
                'nome' => (string) $conteudo['title'],
                'sigla' => '',
            ];
        }
        return $saida;
    }

    /**
     * Legendas dos fatos observados, com nome e sigla.
     *
     * @return array<int, array{nome: string, sigla: string}>
     */
    private static function legendas(): array {
        global $DB;

        $saida = [];
        foreach ($DB->get_records('local_gestaoacademica_legenda', null, 'title ASC', 'id, title, sigla') as $legenda) {
            $saida[(int) $legenda->id] = [
                'nome' => (string) $legenda->title,
                'sigla' => (string) $legenda->sigla,
            ];
        }
        return $saida;
    }

    /**
     * Monta a linha de uma unidade didática no diagnóstico.
     *
     * @param array $unidade dados da unidade
     * @param array $eventos eventos da unidade
     * @param array|null $presenca presença agregada
     * @param array|null $diario diários agregados
     * @param array $avaliacoes avaliações da unidade
     * @param array $desempenho acerto por função e conteúdo
     * @return array
     */
    private static function unidade(array $unidade, array $eventos, ?array $presenca, ?array $diario,
                                    array $avaliacoes, array $desempenho): array {
        return [
            'id' => (int) $unidade['id'],
            'nome' => (string) $unidade['nome'],
            'codigo' => (string) $unidade['codigo'],
            'cursoid' => (int) $unidade['cursoid'],
            'cursonome' => (string) $unidade['cursonome'],
            'projetoid' => (int) $unidade['projetoid'],
            'projetonome' => (string) $unidade['projetonome'],
            'eventos' => $eventos,
            'presenca' => $presenca ?? ['listas' => 0, 'presentes' => 0, 'ausentes' => 0,
                'com_motivo' => 0, 'percentual' => null],
            'diarios' => (int) ($diario['diarios'] ?? 0),
            'metodologias' => $diario['metodologias'] ?? [],
            'fatos' => $diario['fatos'] ?? [],
            'avaliacoes' => $avaliacoes,
            'funcoes' => $desempenho['funcoes'] ?? [],
            'conteudos' => $desempenho['conteudos'] ?? [],
        ];
    }

    /**
     * Números do topo do diagnóstico.
     *
     * @param array $unidades linhas das unidades
     * @param array $desempenho acerto global por função e conteúdo
     * @return array
     */
    private static function resumo(array $unidades, array $desempenho): array {
        $resumo = [
            'unidades' => count($unidades),
            'eventos' => 0,
            'listas' => 0,
            'presentes' => 0,
            'ausentes' => 0,
            'diarios' => 0,
            'avaliacoes' => 0,
            'quizzes' => 0,
        ];
        $avaliacoes = [];
        foreach ($unidades as $unidade) {
            $resumo['eventos'] += count($unidade['eventos']);
            $resumo['listas'] += (int) $unidade['presenca']['listas'];
            $resumo['presentes'] += (int) $unidade['presenca']['presentes'];
            $resumo['ausentes'] += (int) $unidade['presenca']['ausentes'];
            $resumo['diarios'] += (int) $unidade['diarios'];
            foreach ($unidade['avaliacoes'] as $avaliacao) {
                if (isset($avaliacoes[(int) $avaliacao['id']])) {
                    continue;
                }
                $avaliacoes[(int) $avaliacao['id']] = true;
                $resumo['avaliacoes']++;
                $resumo['quizzes'] += count($avaliacao['quizzes']);
            }
        }
        $resumo['presenca'] = self::percentual($resumo['presentes'], $resumo['listas']);
        $resumo['funcoes'] = count($desempenho['funcoes']);
        $resumo['conteudos'] = count($desempenho['conteudos']);
        return $resumo;
    }

    /**
     * Percentual com uma casa, ou `null` quando não há denominador.
     *
     * @param int $parte
     * @param int $total
     * @return float|null
     */
    private static function percentual(int $parte, int $total): ?float {
        if ($total <= 0) {
            return null;
        }
        return round($parte / $total * 100, 1);
    }
}
