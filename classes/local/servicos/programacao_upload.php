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
 * Upload em massa da programação: relação de cada agenda e de cada unidade
 * didática citadas no arquivo com os cadastros.
 *
 * O arquivo cita a agenda pelo código e as unidades dos eventos pelo nome
 * (`"unidades": ["Cálculo 2 (CAL2)"]`). A importação só grava a linha quando não
 * há dúvida: a agenda precisa ser identificada (texto igual ao Título ou escolha
 * na prévia) e cada unidade precisa ser **uma das herdadas pela agenda** —
 * agenda → curso acadêmico → vínculo do curso → currículo → unidades —, por
 * correspondência única (Título, sigla, "Título (sigla)" ou `Título#id`) ou pela
 * escolha feita na prévia (`mapeamentos`). Sem isso, a linha vira erro.
 *
 * A análise coleta o **mapa** (agendas e unidades do arquivo, a resolução de cada
 * uma e o catálogo de agendas com as unidades herdadas), que a prévia devolve
 * para a tela montar os seletores.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class programacao_upload {
    /** Resolução automática: o texto do arquivo bate com um cadastro só. */
    public const AUTOMATICA = 'automatica';
    /** Escolha feita na prévia. */
    public const SELECIONADA = 'selecionada';
    /** Nenhum cadastro corresponde: precisa da escolha. */
    public const PENDENTE = 'pendente';
    /** Mais de um cadastro corresponde: precisa da escolha. */
    public const AMBIGUA = 'ambigua';
    /** A escolha feita não vale (agenda inexistente ou unidade não herdada). */
    public const INVALIDA = 'invalida';

    /** @var array escolhas da tela: ['agendas' => [token => id], 'unidades' => [agenda => [token => id]]] */
    private static array $mapeamentos = ['agendas' => [], 'unidades' => []];
    /** @var array agendas citadas no arquivo, por token */
    private static array $agendas = [];
    /** @var array unidades citadas no arquivo, por agenda + token */
    private static array $unidades = [];
    /** @var array unidades herdadas por agenda (cache da requisição) */
    private static array $herdadas = [];
    /** @var array eventos do arquivo, por agenda, com o encaixe na modalidade de horário */
    private static array $eventos = [];
    /** @var array tempos da modalidade de horário por agenda (cache da requisição) */
    private static array $tempos = [];

    /**
     * Começa uma análise: guarda as escolhas da tela e zera o mapa coletado.
     *
     * @param array $mapeamentos escolhas enviadas pela prévia/importação
     */
    public static function iniciar(array $mapeamentos): void {
        self::$mapeamentos = self::normalizar($mapeamentos);
        self::$agendas = [];
        self::$unidades = [];
        self::$eventos = [];
    }

    /**
     * Limpa as escolhas do cliente: só ids inteiros positivos e chaves de texto.
     *
     * @param array $mapeamentos
     * @return array
     */
    public static function normalizar(array $mapeamentos): array {
        $agendas = [];
        foreach ((array) ($mapeamentos['agendas'] ?? []) as $token => $id) {
            if ((int) $id > 0) {
                $agendas[(string) $token] = (int) $id;
            }
        }
        $unidades = [];
        foreach ((array) ($mapeamentos['unidades'] ?? []) as $agenda => $lista) {
            foreach ((array) $lista as $token => $id) {
                if ((int) $id > 0) {
                    $unidades[(string) $agenda][(string) $token] = (int) $id;
                }
            }
        }
        // Exigir que todos os eventos estejam na modalidade de horário da agenda:
        // com ela, o evento avulso vira erro (pedido de correção).
        return ['agendas' => $agendas, 'unidades' => $unidades,
            'exigirmodalidade' => !empty($mapeamentos['exigirmodalidade'])];
    }

    /**
     * Valida e converte uma linha da programação, resolvendo agenda e unidades.
     *
     * @param array $linha linha mapeada pelo cabeçalho (`agendacodigo`, `dias`)
     * @return array ['dados' => array, 'erros' => string[]]
     */
    public static function preparar(array $linha): array {
        $erros = [];
        $tokenagenda = trim((string) ($linha['agendacodigo'] ?? ''));
        [$agendaid, $origemagenda] = self::resolver_agenda($tokenagenda);
        $registro = self::$agendas[$tokenagenda] ?? [
            'token' => $tokenagenda,
            'agendaid' => $agendaid,
            'origem' => $origemagenda,
            'linhas' => 0,
        ];
        $registro['linhas']++;
        self::$agendas[$tokenagenda] = $registro;
        if ($agendaid <= 0) {
            $erros[] = $origemagenda === self::INVALIDA
                ? 'A agenda escolhida para "' . $tokenagenda . '" não existe. Selecione outra agenda na prévia.'
                : ($origemagenda === self::AMBIGUA
                    ? 'Mais de uma agenda corresponde a "' . $tokenagenda . '". Selecione a agenda na prévia.'
                    : 'Agenda não identificada: "' . ($tokenagenda ?: '(vazio)') . '". Selecione a agenda na prévia.');
        }

        $dias = json_decode((string) ($linha['dias'] ?? ''), true);
        if (!is_array($dias) || !array_is_list($dias)) {
            $erros[] = 'Dias inválidos: informe um JSON de lista com data e eventos.';
            return ['dados' => ['agendaid' => $agendaid, 'dias' => []], 'erros' => $erros];
        }
        foreach ($dias as $indice => $dia) {
            if (!is_array($dia) || !array_key_exists('data', $dia)) {
                // O caso comum: a coluna traz a linha inteira (`{"dias": [...]}`) em vez da lista de dias.
                $erros[] = 'Dias inválidos: o item ' . ($indice + 1) . ' da coluna dias não tem "data"'
                    . (is_array($dia) && array_key_exists('dias', $dia)
                        ? ' (a coluna traz a linha inteira; deixe só a lista que está em "dias").'
                        : '.');
                return ['dados' => ['agendaid' => $agendaid, 'dias' => []], 'erros' => $erros];
            }
        }

        $herdadas = $agendaid > 0 ? self::herdadas($agendaid) : [];
        $problemas = [];
        foreach ($dias as $d => $dia) {
            $eventos = is_array($dia['eventos'] ?? null) ? $dia['eventos'] : [];
            foreach ($eventos as $e => $evento) {
                if (!is_array($evento)) {
                    continue;
                }
                $nomes = array_values(array_filter(array_map(
                    static fn($nome): string => trim((string) $nome),
                    is_array($evento['unidades'] ?? null) ? $evento['unidades'] : []
                ), 'strlen'));
                if ($nomes) {
                    // Com o nome no arquivo, a unidade sai dele (os ids da exportação são
                    // só referência): é o que a pessoa lê e edita.
                    $ids = [];
                    foreach ($nomes as $nome) {
                        [$unidadeid, $origem] = self::resolver_unidade($tokenagenda, $nome, $herdadas, $agendaid);
                        $chave = $tokenagenda . "\x1f" . $nome;
                        $registrounidade = self::$unidades[$chave] ?? [
                            'agenda' => $tokenagenda,
                            'token' => $nome,
                            'unidadeid' => $unidadeid,
                            'origem' => $origem,
                            'eventos' => 0,
                        ];
                        $registrounidade['eventos']++;
                        self::$unidades[$chave] = $registrounidade;
                        if ($unidadeid > 0) {
                            $ids[$unidadeid] = $unidadeid;
                        } else if ($agendaid > 0) {
                            $problemas[$nome] = $origem;
                        }
                    }
                    $dias[$d]['eventos'][$e]['unidadeids'] = array_values($ids);
                } else if (!empty($evento['unidadeids']) && $agendaid > 0) {
                    // Só ids: cada um precisa ser herdado pela agenda.
                    foreach (comum::ids_array($evento['unidadeids']) as $unidadeid) {
                        if (!isset($herdadas[$unidadeid])) {
                            $problemas['#' . $unidadeid] = self::INVALIDA;
                        }
                    }
                }
                if ($agendaid > 0) {
                    $dias[$d]['eventos'][$e] = self::com_padroes($dias[$d]['eventos'][$e], $agendaid);
                    $encaixe = self::encaixe($evento, $agendaid);
                    self::$eventos[] = ['agenda' => $tokenagenda, 'data' => (string) ($dia['data'] ?? '')] + $encaixe;
                    if (!$encaixe['namodalidade'] && self::$mapeamentos['exigirmodalidade']) {
                        $erros[] = 'Evento avulso em ' . (string) ($dia['data'] ?? '') . ': "' . $encaixe['name'] . '" '
                            . $encaixe['starttime'] . '–' . $encaixe['endtime']
                            . ' não corresponde a nenhum evento da modalidade de horário da agenda.'
                            . ($encaixe['sugestao'] ? ' Corrija para "' . $encaixe['sugestao']['name'] . '" '
                                . $encaixe['sugestao']['starttime'] . '–' . $encaixe['sugestao']['endtime'] . '.' : '');
                    }
                }
            }
        }
        foreach ($problemas as $nome => $origem) {
            $erros[] = match ($origem) {
                self::AMBIGUA => 'Mais de uma unidade didática da agenda corresponde a "' . $nome
                    . '". Selecione a unidade na prévia.',
                self::INVALIDA => 'A unidade didática "' . $nome . '" não é herdada pela agenda "'
                    . $tokenagenda . '". Selecione uma das unidades da agenda na prévia.',
                default => 'Unidade didática não identificada: "' . $nome . '" (agenda "' . $tokenagenda
                    . '"). Selecione a unidade na prévia.',
            };
        }
        // `somenteinformados`: a importação troca só os dias do arquivo (os demais
        // dias da agenda continuam como estão).
        return ['dados' => ['agendaid' => $agendaid, 'dias' => $dias, 'somenteinformados' => true], 'erros' => $erros];
    }

    /**
     * Completa o evento carregado com o que vem da agenda, quando o arquivo não traz:
     * o curso acadêmico da agenda (o projeto é herdado dele), **todas** as subturmas
     * herdadas pela agenda e **todos** os docentes com designação em vigor nas
     * unidades didáticas do evento (a mesma lista do modal do evento). Nome, início,
     * término e unidade já vêm do arquivo; valor preenchido no arquivo é mantido
     * (o arquivo exportado reimporta igual). A gravação revalida tudo.
     *
     * @param array $evento evento do arquivo, já com `unidadeids` resolvidos
     * @param int $agendaid
     * @return array
     */
    private static function com_padroes(array $evento, int $agendaid): array {
        global $DB;
        static $agendas = [];
        static $docentes = [];
        $agendas[$agendaid] ??= $DB->get_record(
            programacao::TABELA_AGENDA,
            ['id' => $agendaid],
            'id, cursoid, subturmaids'
        ) ?: null;
        $agenda = $agendas[$agendaid];
        if (!$agenda) {
            return $evento;
        }
        // Curso: só quando o evento não tem nenhum (nem o curso do Moodle dos eventos antigos).
        if (
            (int) ($evento['cursoid'] ?? 0) <= 0 && (int) ($evento['courseid'] ?? 0) <= 0
                && (int) $agenda->cursoid > 0
        ) {
            $evento['cursoid'] = (int) $agenda->cursoid;
        }
        if (!comum::ids_array($evento['subturmaids'] ?? [])) {
            $evento['subturmaids'] = comum::ids_array($agenda->subturmaids ?? '[]');
        }
        $unidadeids = comum::ids_array($evento['unidadeids'] ?? []);
        if ($unidadeids && !comum::ids_array($evento['docenteids'] ?? [])) {
            sort($unidadeids);
            $chave = implode(',', $unidadeids);
            $docentes[$chave] ??= array_values(array_unique(array_map(
                'intval',
                array_column(listas_presenca::docentes_das_unidades($unidadeids), 'id')
            )));
            $evento['docenteids'] = $docentes[$chave];
        }
        return $evento;
    }

    /**
     * Encaixe do evento na modalidade de horário da agenda: entra nela quando o
     * nome, o início e o término são iguais aos de um tempo da modalidade (nome
     * sem diferença de maiúsculas e espaços); senão é **avulso** (a matriz o mostra
     * em "Fora da modalidade"). O avulso traz a sugestão do tempo mais próximo:
     * o de mesmo nome, ou o de início mais perto.
     *
     * @param array $evento
     * @param int $agendaid
     * @return array
     */
    private static function encaixe(array $evento, int $agendaid): array {
        global $DB;
        if (!isset(self::$tempos[$agendaid])) {
            $modalidadeid = (int) $DB->get_field(programacao::TABELA_AGENDA, 'modalidadeid', ['id' => $agendaid]);
            self::$tempos[$agendaid] = $modalidadeid > 0
                ? array_values($DB->get_records(
                    programacao::TABELA_MODALIDADE_EVENTO,
                    ['modalidadeid' => $modalidadeid],
                    'sortorder ASC, starttime ASC',
                    'id, name, starttime, endtime'
                ))
                : [];
        }
        $nome = trim((string) ($evento['name'] ?? ''));
        $inicio = trim((string) ($evento['starttime'] ?? ''));
        $fim = trim((string) ($evento['endtime'] ?? ''));
        $sugestao = null;
        $distancia = PHP_INT_MAX;
        foreach (self::$tempos[$agendaid] as $tempo) {
            $mesmonome = self::normalizar_texto((string) $tempo->name) === self::normalizar_texto($nome);
            if ($mesmonome && $tempo->starttime === $inicio && $tempo->endtime === $fim) {
                return ['name' => $nome, 'starttime' => $inicio, 'endtime' => $fim, 'namodalidade' => true, 'sugestao' => null];
            }
            // Mesmo nome vale mais que horário perto; entre iguais, o início mais próximo.
            $minutos = abs(self::minutos((string) $tempo->starttime) - self::minutos($inicio));
            $peso = ($mesmonome ? 0 : 100000) + $minutos;
            if ($peso < $distancia) {
                $distancia = $peso;
                $sugestao = ['name' => (string) $tempo->name, 'starttime' => (string) $tempo->starttime,
                    'endtime' => (string) $tempo->endtime];
            }
        }
        return ['name' => $nome, 'starttime' => $inicio, 'endtime' => $fim, 'namodalidade' => false, 'sugestao' => $sugestao];
    }

    /**
     * `HH:MM` em minutos do dia (0 quando inválido).
     *
     * @param string $hora
     * @return int
     */
    private static function minutos(string $hora): int {
        return preg_match('/^(\d{1,2}):(\d{2})$/', $hora, $m) ? (int) $m[1] * 60 + (int) $m[2] : 0;
    }

    /**
     * Mapa coletado na última análise, com o catálogo para os seletores da tela.
     *
     * @return array ['agendas' => array, 'unidades' => array, 'catalogo' => array]
     */
    public static function mapa(): array {
        global $DB;
        $catalogo = [];
        foreach ($DB->get_records(programacao::TABELA_AGENDA, null, 'title ASC', 'id, title') as $agenda) {
            $catalogo[] = [
                'id' => (int) $agenda->id,
                'title' => (string) $agenda->title,
                'unidades' => array_values(self::herdadas((int) $agenda->id)),
            ];
        }
        return [
            'agendas' => array_values(self::$agendas),
            'unidades' => array_values(self::$unidades),
            'eventos' => self::$eventos,
            'catalogo' => $catalogo,
        ];
    }

    /**
     * Agenda do arquivo: a escolha da prévia ou o Título igual (sem diferença de
     * maiúsculas e espaços), quando só uma agenda corresponde.
     *
     * @param string $token
     * @return array [agendaid, origem]
     */
    private static function resolver_agenda(string $token): array {
        global $DB;
        $escolhida = self::$mapeamentos['agendas'][$token] ?? 0;
        if ($escolhida > 0) {
            return $DB->record_exists(programacao::TABELA_AGENDA, ['id' => $escolhida])
                ? [$escolhida, self::SELECIONADA]
                : [0, self::INVALIDA];
        }
        if ($token === '') {
            return [0, self::PENDENTE];
        }
        $alvo = self::normalizar_texto($token);
        $encontradas = [];
        foreach ($DB->get_records(programacao::TABELA_AGENDA, null, 'id ASC', 'id, title') as $agenda) {
            if (
                self::normalizar_texto((string) $agenda->title) === $alvo
                    || self::normalizar_texto($agenda->title . '#' . $agenda->id) === $alvo
            ) {
                $encontradas[] = (int) $agenda->id;
            }
        }
        return match (count($encontradas)) {
            1 => [$encontradas[0], self::AUTOMATICA],
            0 => [0, self::PENDENTE],
            default => [0, self::AMBIGUA],
        };
    }

    /**
     * Unidade do evento: a escolha da prévia ou a correspondência única entre as
     * unidades herdadas pela agenda (Título, sigla, "Título (sigla)" ou `Título#id`).
     *
     * @param string $tokenagenda agenda como está no arquivo
     * @param string $nome unidade como está no arquivo
     * @param array $herdadas unidades herdadas pela agenda
     * @param int $agendaid
     * @return array [unidadeid, origem]
     */
    private static function resolver_unidade(string $tokenagenda, string $nome, array $herdadas, int $agendaid): array {
        if ($agendaid <= 0) {
            return [0, self::PENDENTE];
        }
        $escolhida = self::$mapeamentos['unidades'][$tokenagenda][$nome] ?? 0;
        if ($escolhida > 0) {
            return isset($herdadas[$escolhida]) ? [$escolhida, self::SELECIONADA] : [0, self::INVALIDA];
        }
        $alvo = self::normalizar_texto($nome);
        $encontradas = [];
        foreach ($herdadas as $unidade) {
            $formas = [$unidade['title'], $unidade['title'] . '#' . $unidade['id']];
            if ($unidade['sigla'] !== '') {
                $formas[] = $unidade['sigla'];
                $formas[] = $unidade['title'] . ' (' . $unidade['sigla'] . ')';
            }
            foreach ($formas as $forma) {
                if (self::normalizar_texto($forma) === $alvo) {
                    $encontradas[$unidade['id']] = $unidade['id'];
                }
            }
        }
        return match (count($encontradas)) {
            1 => [reset($encontradas), self::AUTOMATICA],
            0 => [0, self::PENDENTE],
            default => [0, self::AMBIGUA],
        };
    }

    /**
     * Unidades didáticas herdadas pela agenda: agenda → curso acadêmico →
     * vínculo do curso → currículo → unidades do vínculo do currículo.
     *
     * @param int $agendaid
     * @return array [unidadeid => ['id', 'title', 'sigla']], em ordem de Título
     */
    public static function herdadas(int $agendaid): array {
        global $DB;
        if (isset(self::$herdadas[$agendaid])) {
            return self::$herdadas[$agendaid];
        }
        $cursoid = (int) $DB->get_field(programacao::TABELA_AGENDA, 'cursoid', ['id' => $agendaid]);
        $unidades = [];
        if ($cursoid > 0) {
            $curriculoids = array_filter(array_map('intval', $DB->get_fieldset_select(
                cursos::TABELA_VINCULO,
                'curriculoid',
                'cursoid = ?',
                [$cursoid]
            )));
            if ($curriculoids) {
                [$insql, $params] = $DB->get_in_or_equal(array_values(array_unique($curriculoids)));
                $ids = array_filter(array_map('intval', $DB->get_fieldset_select(
                    'local_gestaoacademica_curriculo_vinculo',
                    'unidadecurricularid',
                    "curriculoid $insql",
                    $params
                )));
                if ($ids) {
                    foreach (
                        $DB->get_records_list(
                            unidades::TABELA_UNIDADE,
                            'id',
                            array_values(array_unique($ids)),
                            'title ASC',
                            'id, title, sigla'
                        ) as $unidade
                    ) {
                        $unidades[(int) $unidade->id] = [
                            'id' => (int) $unidade->id,
                            'title' => (string) $unidade->title,
                            'sigla' => (string) ($unidade->sigla ?? ''),
                        ];
                    }
                }
            }
        }
        return self::$herdadas[$agendaid] = $unidades;
    }

    /**
     * Texto para comparação: sem diferença de maiúsculas e de espaços repetidos.
     *
     * @param string $texto
     * @return string
     */
    private static function normalizar_texto(string $texto): string {
        return \core_text::strtolower(trim((string) preg_replace('/\s+/u', ' ', $texto)));
    }
}
