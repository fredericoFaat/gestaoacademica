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

/**
 * Alertas de unidade didática do card Alertas da Caixa (§11).
 *
 * Para cada unidade didática **em cada agenda** (cada agenda é uma turma ou
 * subturma com o seu próprio calendário), lê os eventos da programação:
 * - **perto do fim**: restam de 1 a 5 eventos que ainda não terminaram (o evento
 *   em andamento conta) — a unidade está no quinto, quarto, terceiro, segundo ou
 *   último evento. No dia do último encontro o alerta "Último evento" continua até
 *   o fim do dia, mesmo depois de o encontro terminar (`realizado`), para não haver
 *   intervalo sem alerta entre o último evento e o "encerrada" do dia seguinte;
 * - **encerrada**: nenhum evento restante e o dia atual já é depois do dia do
 *   último encontro. Entram as encerradas nos últimos `JANELA_ENCERRADAS` dias,
 *   para o card não acumular o histórico inteiro.
 * Somente leitura: nada é gravado nem auditado.
 *
 * Quem vê: o Gestor (Moodle), o Gestor acadêmico, o Pedagogo, o Psicopedagogo e
 * o Técnico acadêmico veem todas as unidades; o Docente só as unidades da sua
 * designação em vigor. Os demais perfis (discente) não recebem o alerta.
 *
 * @package    local_gestaoacademica
 * @copyright  2026 Gestão acadêmica
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_gestaoacademica\local\servicos;

defined('MOODLE_INTERNAL') || die();

/**
 * Unidades didáticas nos últimos eventos da programação ou já encerradas.
 */
class alertas_unidades {
    /** Quantos eventos restantes disparam o alerta (5 = quinto do fim). */
    public const LIMITE = 5;

    /** Dias, depois do último encontro, em que a unidade encerrada fica no card. */
    public const JANELA_ENCERRADAS = 30;

    /** Perfis que veem todas as unidades. */
    private const PERFIS_TODAS = [
        autorizacoes::PERFIL_GESTOR,
        autorizacoes::PERFIL_GESTOR_ACADEMICO,
        autorizacoes::PERFIL_PEDAGOGO,
        autorizacoes::PERFIL_PSICOPEDAGOGO,
        autorizacoes::PERFIL_TECNICO,
    ];

    /**
     * O usuário recebe o alerta? (algum dos perfis do alerta, inclusive o docente).
     *
     * @param int $userid
     * @return bool
     */
    public static function pode_ver(int $userid): bool {
        $perfis = autorizacoes::perfis_do_usuario($userid);
        return (bool) array_intersect($perfis, [...self::PERFIS_TODAS, autorizacoes::PERFIL_DOCENTE]);
    }

    /**
     * Unidades didáticas com 1 a 5 eventos restantes, recortadas pelo perfil.
     *
     * @param int $userid
     * @param int|null $agora instante de referência (testes); nulo usa o atual
     * @return array[]
     */
    public static function listar(int $userid, ?int $agora = null): array {
        return self::resumo($userid, $agora)['proximas'];
    }

    /**
     * Os dois alertas de unidade didática, recortados pelo perfil.
     *
     * @param int $userid
     * @param int|null $agora instante de referência (testes); nulo usa o atual
     * @return array{proximas: array[], encerradas: array[]}
     *     proximas: [{unidadeid, unidade, sigla, agendaid, agenda, cursoid, curso, cursosigla,
     *         restantes, realizado, proximo: {eventoid, nome, data, starttime, endtime, agenda}, ultimo}]
     *     encerradas: [{unidadeid, unidade, sigla, agendaid, agenda, cursoid, curso, cursosigla,
     *         ultimo, ultimoevento: {eventoid, nome, data, starttime, endtime, agenda}}]
     */
    public static function resumo(int $userid, ?int $agora = null): array {
        global $DB;
        $vazio = ['proximas' => [], 'encerradas' => []];
        $agora = $agora ?? time();
        $perfis = autorizacoes::perfis_do_usuario($userid);
        $todas = (bool) array_intersect($perfis, self::PERFIS_TODAS);
        $dodocente = null;
        if (!$todas) {
            if (!in_array(autorizacoes::PERFIL_DOCENTE, $perfis, true)) {
                return $vazio;
            }
            $dodocente = array_flip(docencias::unidades_em_vigor($userid, $agora));
            if (!$dodocente) {
                return $vazio;
            }
        }

        $fuso = \core_date::get_server_timezone_object();
        // Meia-noite de hoje no fuso do site: "encerrada" é o último encontro num
        // dia anterior a este.
        $hoje = (new \DateTimeImmutable('@' . $agora))->setTimezone($fuso)->setTime(0, 0)->getTimestamp();
        $limiteencerradas = $hoje - self::JANELA_ENCERRADAS * DAYSECS;

        // Dias da janela das encerradas em diante (um dia a mais de folga para o
        // fuso): é o que basta para os dois alertas.
        $sql = "SELECT ev.id, ev.name, ev.starttime, ev.endtime, ev.unidadeids, ev.cursoid AS eventocurso,
                       d.data, a.id AS agendaid, a.cursoid AS agendacurso, a.title AS agenda
                  FROM {local_gestaoacademica_programacao_evento} ev
                  JOIN {local_gestaoacademica_programacao_dia} d ON d.id = ev.diaid
                  JOIN {local_gestaoacademica_programacao} p ON p.id = d.programacaoid
                  JOIN {local_gestaoacademica_agenda} a ON a.id = p.agendaid
                 WHERE d.data >= :desde AND a.arquivado = 0
              ORDER BY d.data ASC, ev.starttime ASC, ev.id ASC";
        $eventos = $DB->get_records_sql($sql, ['desde' => $limiteencerradas - DAYSECS]);
        if (!$eventos) {
            return $vazio;
        }

        // Reprogramação registrada na lista de presença: o evento conta para a
        // unidade reprogramada, não para a original (a mesma regra do diário).
        $reprogramacoes = listas_presenca::reprogramacoes_por_eventos(array_keys($eventos));

        // unidadeid:agendaid => {restantes, proximo, ultimo, ultimoevento}. Cada agenda
        // (turma/subturma) tem o seu calendário: somar as agendas do mesmo curso
        // escondia o fim da unidade numa delas enquanto a outra ainda tinha encontro.
        $grupos = [];
        foreach ($eventos as $evento) {
            $unidades = comum::ids_array(json_decode((string) ($evento->unidadeids ?? ''), true) ?: []);
            $reprogramadas = array_filter(array_map(
                static fn(array $r): int => (int) $r['unidadeid'],
                $reprogramacoes[(int) $evento->id] ?? []
            ));
            if ($reprogramadas) {
                $unidades = array_values(array_unique($reprogramadas));
            }
            $cursoid = (int) $evento->eventocurso > 0 ? (int) $evento->eventocurso : (int) $evento->agendacurso;
            $resumoevento = [
                'eventoid' => (int) $evento->id,
                'nome' => (string) $evento->name,
                'data' => (int) $evento->data,
                'starttime' => (string) $evento->starttime,
                'endtime' => (string) $evento->endtime,
                'agenda' => (string) $evento->agenda,
            ];
            $pendente = self::instante((int) $evento->data, (string) $evento->endtime, $fuso) > $agora;
            foreach ($unidades as $unidadeid) {
                if ($dodocente !== null && !isset($dodocente[$unidadeid])) {
                    continue;
                }
                $chave = $unidadeid . ':' . (int) $evento->agendaid;
                $grupos[$chave] ??= [
                    'unidadeid' => $unidadeid,
                    'agendaid' => (int) $evento->agendaid,
                    'agenda' => (string) $evento->agenda,
                    'cursoid' => $cursoid,
                    'restantes' => 0,
                    'proximo' => null,
                    'ultimo' => 0,
                    'ultimoevento' => null,
                ];
                // Eventos em ordem cronológica: o último lido é o último encontro.
                $grupos[$chave]['ultimo'] = (int) $evento->data;
                $grupos[$chave]['ultimoevento'] = $resumoevento;
                if ($pendente) {
                    $grupos[$chave]['restantes']++;
                    $grupos[$chave]['proximo'] ??= $resumoevento;
                }
            }
        }

        $proximas = [];
        $encerradas = [];
        foreach ($grupos as $grupo) {
            if ($grupo['restantes'] > 0) {
                if ($grupo['restantes'] <= self::LIMITE) {
                    $proximas[] = $grupo + ['realizado' => false];
                }
            } else if ($grupo['ultimo'] >= $hoje) {
                // Último encontro hoje e já terminado: segue como "Último evento"
                // até o fim do dia; amanhã a unidade aparece como encerrada.
                $proximas[] = array_merge($grupo, [
                    'restantes' => 1,
                    'realizado' => true,
                    'proximo' => $grupo['ultimoevento'],
                ]);
            } else if ($grupo['ultimo'] >= $limiteencerradas) {
                $encerradas[] = $grupo;
            }
        }
        if (!$proximas && !$encerradas) {
            return $vazio;
        }

        $todos = [...$proximas, ...$encerradas];
        $unidadeids = array_values(array_unique(array_column($todos, 'unidadeid')));
        $unidades = $DB->get_records_list('local_gestaoacademica_unidade_curricular', 'id', $unidadeids,
            '', 'id, title, sigla, arquivado');
        $cursoids = array_values(array_filter(array_unique(array_column($todos, 'cursoid'))));
        $cursos = $cursoids ? $DB->get_records_list('local_gestaoacademica_curso', 'id', $cursoids,
            '', 'id, title, sigla') : [];

        $completar = static function (array $lista, callable $formato) use ($unidades, $cursos): array {
            $saida = [];
            foreach ($lista as $grupo) {
                $unidade = $unidades[$grupo['unidadeid']] ?? null;
                if (!$unidade || !empty($unidade->arquivado)) {
                    continue;
                }
                $curso = $cursos[$grupo['cursoid']] ?? null;
                $saida[] = $formato($grupo) + [
                    'unidadeid' => $grupo['unidadeid'],
                    'agendaid' => $grupo['agendaid'],
                    'agenda' => $grupo['agenda'],
                    'cursoid' => $grupo['cursoid'],
                    'unidade' => (string) $unidade->title,
                    'sigla' => (string) ($unidade->sigla ?? ''),
                    'curso' => $curso ? (string) $curso->title : '',
                    'cursosigla' => $curso ? (string) ($curso->sigla ?? '') : '',
                ];
            }
            return $saida;
        };

        $proximas = $completar($proximas, static fn(array $g): array => [
            'restantes' => $g['restantes'],
            'realizado' => $g['realizado'],
            'proximo' => $g['proximo'],
            'ultimo' => $g['ultimo'],
        ]);
        // Mais urgente primeiro (último evento), depois pelo próximo evento.
        usort($proximas, static fn(array $a, array $b): int =>
            [$a['restantes'], $a['proximo']['data'], $a['proximo']['starttime'], $a['unidade'], $a['agenda']]
            <=> [$b['restantes'], $b['proximo']['data'], $b['proximo']['starttime'], $b['unidade'], $b['agenda']]);

        $encerradas = $completar($encerradas, static fn(array $g): array => [
            'ultimo' => $g['ultimo'],
            'ultimoevento' => $g['ultimoevento'],
        ]);
        // Encerradas mais recentes primeiro.
        usort($encerradas, static fn(array $a, array $b): int =>
            [$b['ultimo'], $a['unidade'], $a['agenda']] <=> [$a['ultimo'], $b['unidade'], $b['agenda']]);

        return ['proximas' => $proximas, 'encerradas' => $encerradas];
    }

    /**
     * Instante (timestamp) de um horário `HH:MM` no dia da programação, no fuso do site.
     *
     * @param int $dia meia-noite do dia (fuso do site)
     * @param string $horario `HH:MM`
     * @param \DateTimeZone $fuso
     * @return int
     */
    private static function instante(int $dia, string $horario, \DateTimeZone $fuso): int {
        $data = (new \DateTimeImmutable('@' . $dia))->setTimezone($fuso);
        [$hora, $minuto] = array_map('intval', explode(':', $horario . ':0'));
        return $data->setTime($hora, $minuto)->getTimestamp();
    }
}
