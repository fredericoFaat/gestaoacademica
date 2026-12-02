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
 * Situação acadêmica automática (AGENTS.md §16, Cronograma de aprendizagem).
 *
 * A situação do discente na unidade didática, nas ementas e nos conteúdos
 * curriculares **não é escolhida à mão**: ela é recalculada a partir do Diário
 * de aprendizagem, sobre os eventos do cronograma de aprendizagem da turma.
 *
 * - **Conteúdo**: os eventos do plano (`_plano_evento`, nos cursos acadêmicos em
 *   cuja turma o discente está e visíveis à subturma dele) que trabalham o
 *   conteúdo. Diário do discente (`_plano_discente_evento`) em todos eles =
 *   concluído; em alguns = em andamento; em nenhum (ou sem evento) = não concluído.
 * - **Ementa**: pelos conteúdos dela na unidade (todos concluídos = concluído,
 *   algum iniciado = em andamento); a ementa sem conteúdo usa os eventos dela.
 * - **Unidade**: pelos conteúdos de todas as ementas da unidade (e as ementas sem
 *   conteúdo), com a mesma regra.
 *
 * Duas exceções por evento:
 * - **Reprogramação** (lista de presença): o evento conta na **unidade
 *   reprogramada**, não na original ({@see diarios::reprogramadas()}).
 * - **Divergência**: quando o diário do discente no evento registra ementas ou
 *   conteúdos próprios, o evento conta para **o que foi registrado para ele**,
 *   não para o previsto no cronograma de aprendizagem da turma; registro sem ementa nem conteúdo usa o
 *   cronograma de aprendizagem da turma.
 *
 * "Não concluído" é o padrão: não fica linha gravada em `_historico_status`. A
 * gravação é derivada — quem grava o diário ou o plano chama {@see recalcular()};
 * não há tela nem API de edição.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class situacoes_academicas {

    /** Tipos com situação automática (o curso acadêmico não tem situação). */
    public const TIPOS = [
        historico_discente::TIPO_UNIDADE,
        historico_discente::TIPO_EMENTA,
        historico_discente::TIPO_CONTEUDO,
    ];

    /**
     * Recalcula a situação dos discentes nas unidades didáticas dos eventos.
     *
     * @param int[] $eventoids eventos da programação (as unidades vêm deles)
     * @param int[] $userids discentes
     * @param int $autor quem disparou a gravação
     * @return int referências gravadas ou removidas
     */
    public static function recalcular_eventos(array $eventoids, array $userids, int $autor): int {
        global $DB;
        $ids = comum::ids_array($eventoids);
        if (!$ids || !comum::ids_array($userids)) {
            return 0;
        }
        $unidades = [];
        foreach ($DB->get_records_list(programacao::TABELA_EVENTO, 'id', $ids, '', 'id, unidadeids') as $evento) {
            foreach (comum::ids_array(json_decode((string) $evento->unidadeids, true)) as $unidadeid) {
                $unidades[$unidadeid] = $unidadeid;
            }
        }
        // Reprogramação e o snapshot do diário também apontam a unidade do evento.
        foreach (diarios::reprogramadas($ids) as $doevento) {
            foreach ($doevento as $unidadeid) {
                $unidades[$unidadeid] = $unidadeid;
            }
        }
        [$inr, $pr] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'sar');
        foreach ($DB->get_fieldset_select(diarios::TABELA, 'unidadeids', "eventoid $inr", $pr) as $json) {
            foreach (comum::ids_array($json) as $unidadeid) {
                $unidades[$unidadeid] = $unidadeid;
            }
        }
        // O evento que saiu da programação ainda está no plano: a unidade vem dele.
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'sae');
        foreach ($DB->get_fieldset_select(planos_aprendizagem::TABELA_EVENTO, 'DISTINCT unidadeid',
                "eventoid $insql", $params) as $unidadeid) {
            $unidades[(int) $unidadeid] = (int) $unidadeid;
        }
        return self::recalcular($userids, array_values($unidades), $autor);
    }

    /**
     * Recalcula a situação de todos os discentes das turmas de um curso acadêmico
     * numa unidade (o cronograma de aprendizagem da turma mudou).
     *
     * @param int $cursoid curso acadêmico
     * @param int $unidadeid
     * @param int $autor
     * @return int
     */
    public static function recalcular_curso(int $cursoid, int $unidadeid, int $autor): int {
        $turmas = planos_aprendizagem::vinculos_do_curso($cursoid)['turmas'];
        return self::recalcular(gestor::participantes_das_turmas($turmas), [$unidadeid], $autor);
    }

    /**
     * Recalcula tudo: todos os discentes com diário ou situação gravada, em todas
     * as unidades com plano (upgrade e CLI).
     *
     * @param int $autor
     * @return int
     */
    public static function recalcular_tudo(int $autor): int {
        global $DB;
        $userids = array_map('intval', $DB->get_fieldset_select(diarios::TABELA, 'DISTINCT userid', '1 = 1'));
        $userids = array_merge($userids, array_map('intval',
            $DB->get_fieldset_select(historico_discente::TABELA, 'DISTINCT userid', '1 = 1')));
        $unidades = array_map('intval', $DB->get_fieldset_select(planos_aprendizagem::TABELA_EVENTO,
            'DISTINCT unidadeid', '1 = 1'));
        foreach ($DB->get_fieldset_select(diarios::TABELA, 'DISTINCT unidadeids', '1 = 1') as $json) {
            $unidades = array_merge($unidades, comum::ids_array($json));
        }
        // Situações gravadas de unidades que saíram do plano também são recalculadas.
        $unidades = array_merge($unidades, array_map('intval', $DB->get_fieldset_select(historico_discente::TABELA,
            'DISTINCT refid', 'tiporef = :t', ['t' => historico_discente::TIPO_UNIDADE])));
        return self::recalcular($userids, $unidades, $autor);
    }

    /**
     * Recalcula e grava a situação dos discentes nas unidades.
     *
     * @param int[] $userids
     * @param int[] $unidadeids
     * @param int $autor
     * @return int referências gravadas ou removidas
     */
    public static function recalcular(array $userids, array $unidadeids, int $autor): int {
        global $DB;
        $usuarios = comum::ids_array($userids);
        $unidades = comum::ids_array($unidadeids);
        if (!$usuarios || !$unidades) {
            return 0;
        }
        $estrutura = self::estrutura($unidades);
        $contexto = self::contexto($usuarios, $unidades);

        $alteradas = 0;
        $agora = time();
        $transacao = $DB->start_delegated_transaction();
        foreach ($usuarios as $userid) {
            foreach ($unidades as $unidadeid) {
                [$eventosconteudo, $eventosementa, $feitos] = self::eventos_que_valem($contexto, $userid, $unidadeid);
                $porevento = static function (array $eventos) use ($feitos): string {
                    $total = count($eventos);
                    $registrados = count(array_intersect_key($eventos, $feitos));
                    if ($total === 0 || $registrados === 0) {
                        return historico_discente::STATUS_NAO_CONCLUIDO;
                    }
                    return $registrados === $total ? historico_discente::STATUS_CONCLUIDO
                        : historico_discente::STATUS_EM_ANDAMENTO;
                };

                $desejado = [historico_discente::TIPO_UNIDADE => [], historico_discente::TIPO_EMENTA => [],
                    historico_discente::TIPO_CONTEUDO => []];
                $daunidade = [];
                foreach ($estrutura[$unidadeid] ?? [] as $ementaid => $conteudoids) {
                    if ($conteudoids) {
                        $situacoes = [];
                        foreach ($conteudoids as $conteudoid) {
                            $situacao = $porevento($eventosconteudo[$conteudoid] ?? []);
                            $desejado[historico_discente::TIPO_CONTEUDO][$conteudoid] = $situacao;
                            $situacoes[] = $situacao;
                        }
                        $desejado[historico_discente::TIPO_EMENTA][$ementaid] = self::agregar($situacoes);
                        $daunidade = array_merge($daunidade, $situacoes);
                    } else {
                        $situacao = $porevento($eventosementa[$ementaid] ?? []);
                        $desejado[historico_discente::TIPO_EMENTA][$ementaid] = $situacao;
                        $daunidade[] = $situacao;
                    }
                }
                $desejado[historico_discente::TIPO_UNIDADE][$unidadeid] = self::agregar($daunidade);
                $alteradas += self::sincronizar($userid, $desejado, $autor, $agora);
            }
        }
        $transacao->allow_commit();
        return $alteradas;
    }

    /**
     * Progresso do discente em cada conteúdo da unidade, pela **mesma** regra da
     * situação gravada: eventos que valem para ele (subturma, reprogramação e
     * divergência do diário) e quantos têm o diário dele registrado. É o que a barra
     * de cada conteúdo da Visualização do Plano mostra, para não divergir do anel.
     *
     * @param int $userid discente
     * @param int $unidadeid
     * @return array<int, array{feitos: int, total: int}> conteudoid → contagens
     */
    public static function progresso_conteudos(int $userid, int $unidadeid): array {
        if ($userid <= 0 || $unidadeid <= 0) {
            return [];
        }
        $contexto = self::contexto([$userid], [$unidadeid]);
        [$eventosconteudo, , $feitos] = self::eventos_que_valem($contexto, $userid, $unidadeid);
        $saida = [];
        foreach ($eventosconteudo as $conteudoid => $eventos) {
            $saida[(int) $conteudoid] = [
                'feitos' => count(array_intersect_key($eventos, $feitos)),
                'total' => count($eventos),
            ];
        }
        return $saida;
    }

    /**
     * Dados lidos uma vez para o cálculo: cronograma de aprendizagem da turma das unidades, participantes
     * das turmas, subturmas dos eventos e dos discentes, diários e reprogramações.
     *
     * @param int[] $usuarios
     * @param int[] $unidades
     * @return array
     */
    private static function contexto(array $usuarios, array $unidades): array {
        global $DB;
        $planos = self::planos($unidades);
        $turmaporcurso = [];
        foreach (array_unique(array_column($planos, 'cursoid')) as $cursoid) {
            $turmaporcurso[$cursoid] = array_flip(gestor::participantes_das_turmas(
                planos_aprendizagem::vinculos_do_curso((int) $cursoid)['turmas']));
        }
        $subturmasdoevento = self::subturmas_dos_eventos(array_unique(array_column($planos, 'eventoid')));
        $subturmas = [];
        foreach ($DB->get_records('local_gestaoacademica_subturma', null, '', 'id, userids') as $subturma) {
            foreach (comum::ids_array(json_decode((string) $subturma->userids, true)) as $userid) {
                $subturmas[$userid][(int) $subturma->id] = true;
            }
        }
        [$inu, $pu] = $DB->get_in_or_equal($usuarios, SQL_PARAMS_NAMED, 'sau');
        // Diário de cada discente por evento: a unidade do registro e as ementas e os
        // conteúdos registrados para ele (a divergência com o cronograma de aprendizagem da turma conta).
        $registros = [];
        $rs = $DB->get_recordset_select(diarios::TABELA, "userid $inu", $pu, '',
            'id, userid, eventoid, unidadeids, ementaids, conteudoids');
        foreach ($rs as $linha) {
            $registros[(int) $linha->userid][(int) $linha->eventoid] = [
                'unidadeids' => comum::ids_array($linha->unidadeids),
                'ementaids' => comum::ids_array($linha->ementaids),
                'conteudoids' => comum::ids_array($linha->conteudoids),
            ];
        }
        $rs->close();
        $reprogramadas = diarios::reprogramadas(array_unique(array_merge(
            array_column($planos, 'eventoid'),
            ...array_map(static fn(array $r): array => array_keys($r), array_values($registros ?: [[]]))
        )));
        return compact('planos', 'turmaporcurso', 'subturmasdoevento', 'subturmas', 'registros', 'reprogramadas');
    }

    /**
     * Eventos que valem para o discente na unidade: os do cronograma de aprendizagem da turma (sem os
     * reprogramados para outra unidade e só os da subturma dele) e os do diário dele
     * cuja unidade registrada é esta (o evento reprogramado para ela).
     *
     * @param array $contexto de {@see contexto()}
     * @param int $userid
     * @param int $unidadeid
     * @return array [conteudoid → eventoid → true, ementaid → eventoid → true, eventoid → registro do diário]
     */
    private static function eventos_que_valem(array $contexto, int $userid, int $unidadeid): array {
        $eventosconteudo = [];
        $eventosementa = [];
        $doaluno = $contexto['registros'][$userid] ?? [];
        $marcar = static function (int $eventoid, array $ementaids, array $conteudoids)
                use (&$eventosconteudo, &$eventosementa): void {
            foreach ($conteudoids as $id) {
                $eventosconteudo[$id][$eventoid] = true;
            }
            foreach ($ementaids as $id) {
                $eventosementa[$id][$eventoid] = true;
            }
        };
        $contados = [];
        foreach ($contexto['planos'] as $plano) {
            $eventoid = $plano['eventoid'];
            if ($plano['unidadeid'] !== $unidadeid || !isset($contexto['turmaporcurso'][$plano['cursoid']][$userid])) {
                continue;
            }
            $reprogramada = $contexto['reprogramadas'][$eventoid] ?? null;
            if ($reprogramada && !in_array($unidadeid, $reprogramada, true)) {
                continue;
            }
            $doevento = $contexto['subturmasdoevento'][$eventoid] ?? [];
            if ($doevento && !array_intersect_key(array_flip($doevento), $contexto['subturmas'][$userid] ?? [])) {
                continue;
            }
            $registro = $doaluno[$eventoid] ?? null;
            if ($registro && ($registro['ementaids'] || $registro['conteudoids'])) {
                // Divergência: conta o que o diário registrou para o discente.
                if (!isset($contados[$eventoid])) {
                    $marcar($eventoid, $registro['ementaids'], $registro['conteudoids']);
                }
            } else {
                $marcar($eventoid, $plano['ementaids'], $plano['conteudoids']);
            }
            $contados[$eventoid] = true;
        }
        foreach ($doaluno as $eventoid => $registro) {
            if (isset($contados[$eventoid]) || !in_array($unidadeid, $registro['unidadeids'], true)) {
                continue;
            }
            $marcar($eventoid, $registro['ementaids'], $registro['conteudoids']);
        }
        return [$eventosconteudo, $eventosementa, $doaluno];
    }

    /**
     * Situação agregada: todas concluídas = concluído; alguma iniciada = em andamento.
     *
     * @param string[] $situacoes
     * @return string
     */
    private static function agregar(array $situacoes): string {
        if (!$situacoes) {
            return historico_discente::STATUS_NAO_CONCLUIDO;
        }
        $concluidas = count(array_filter($situacoes,
            static fn(string $s): bool => $s === historico_discente::STATUS_CONCLUIDO));
        if ($concluidas === count($situacoes)) {
            return historico_discente::STATUS_CONCLUIDO;
        }
        foreach ($situacoes as $situacao) {
            if ($situacao !== historico_discente::STATUS_NAO_CONCLUIDO) {
                return historico_discente::STATUS_EM_ANDAMENTO;
            }
        }
        return historico_discente::STATUS_NAO_CONCLUIDO;
    }

    /**
     * Grava o desejado: "não concluído" apaga a linha (é o padrão); o resto é upsert.
     *
     * @param int $userid
     * @param array $desejado tiporef → refid → situação
     * @param int $autor
     * @param int $agora
     * @return int linhas alteradas
     */
    private static function sincronizar(int $userid, array $desejado, int $autor, int $agora): int {
        global $DB;
        $alteradas = 0;
        foreach ($desejado as $tiporef => $refs) {
            if (!$refs) {
                continue;
            }
            [$inr, $pr] = $DB->get_in_or_equal(array_keys($refs), SQL_PARAMS_NAMED, 'sar');
            $existentes = [];
            foreach ($DB->get_records_select(historico_discente::TABELA, "userid = :u AND tiporef = :t AND refid $inr",
                    $pr + ['u' => $userid, 't' => $tiporef], '', 'id, refid, status') as $linha) {
                $existentes[(int) $linha->refid] = $linha;
            }
            foreach ($refs as $refid => $status) {
                $atual = $existentes[$refid] ?? null;
                if ($status === historico_discente::STATUS_NAO_CONCLUIDO) {
                    if ($atual) {
                        $DB->delete_records(historico_discente::TABELA, ['id' => $atual->id]);
                        $alteradas++;
                    }
                    continue;
                }
                if ($atual && (string) $atual->status === $status) {
                    continue;
                }
                if ($atual) {
                    $DB->update_record(historico_discente::TABELA, (object) ['id' => $atual->id, 'status' => $status,
                        'usermodified' => $autor, 'timemodified' => $agora]);
                } else {
                    $DB->insert_record(historico_discente::TABELA, (object) ['userid' => $userid, 'tiporef' => $tiporef,
                        'refid' => (int) $refid, 'status' => $status, 'observacao' => null, 'usermodified' => $autor,
                        'timecreated' => $agora, 'timemodified' => $agora]);
                }
                $alteradas++;
            }
        }
        return $alteradas;
    }

    /**
     * Ementas e conteúdos de cada unidade: unidadeid → ementaid → conteudoid[].
     *
     * @param int[] $unidades
     * @return array
     */
    private static function estrutura(array $unidades): array {
        global $DB;
        $alvo = array_flip($unidades);
        $ementas = [];
        foreach ($DB->get_records(diarios::TABELA_EMENTA, null, '', 'id, unidadecurricularids') as $ementa) {
            foreach (comum::ids_array(json_decode((string) $ementa->unidadecurricularids, true)) as $unidadeid) {
                if (isset($alvo[$unidadeid])) {
                    $ementas[$unidadeid][(int) $ementa->id] = [];
                }
            }
        }
        $porementa = [];
        foreach ($DB->get_records(diarios::TABELA_ELEMENTO, null, '', 'id, ementaids') as $elemento) {
            foreach (comum::ids_array(json_decode((string) $elemento->ementaids, true)) as $ementaid) {
                $porementa[$ementaid][] = (int) $elemento->id;
            }
        }
        foreach ($ementas as $unidadeid => $lista) {
            foreach (array_keys($lista) as $ementaid) {
                $ementas[$unidadeid][$ementaid] = $porementa[$ementaid] ?? [];
            }
        }
        return $ementas;
    }

    /**
     * Linhas do cronograma de aprendizagem da turma (evento × tópico) das unidades.
     *
     * @param int[] $unidades
     * @return array[] cursoid, unidadeid, eventoid, ementaids, conteudoids
     */
    private static function planos(array $unidades): array {
        global $DB;
        [$in, $params] = $DB->get_in_or_equal($unidades, SQL_PARAMS_NAMED, 'sap');
        $saida = [];
        foreach ($DB->get_records_select(planos_aprendizagem::TABELA_EVENTO, "unidadeid $in", $params, '',
                'id, cursoid, unidadeid, eventoid, ementaids, conteudoids') as $linha) {
            $saida[] = [
                'cursoid' => (int) $linha->cursoid,
                'unidadeid' => (int) $linha->unidadeid,
                'eventoid' => (int) $linha->eventoid,
                'ementaids' => comum::ids_array(json_decode((string) $linha->ementaids, true)),
                'conteudoids' => comum::ids_array(json_decode((string) $linha->conteudoids, true)),
            ];
        }
        return $saida;
    }

    /**
     * Subturmas de cada evento (vazio = a turma inteira).
     *
     * @param int[] $eventoids
     * @return array<int, int[]>
     */
    private static function subturmas_dos_eventos(array $eventoids): array {
        global $DB;
        $ids = comum::ids_array($eventoids);
        if (!$ids) {
            return [];
        }
        $saida = [];
        foreach ($DB->get_records_list(programacao::TABELA_EVENTO, 'id', $ids, '', 'id, subturmaids') as $evento) {
            $saida[(int) $evento->id] = comum::ids_array(json_decode((string) $evento->subturmaids, true));
        }
        return $saida;
    }
}
