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
 * Leitor de arquivos iCalendar (.ics) da programação (AGENTS.md §16).
 *
 * A programação trabalha com dias (timestamp da meia-noite) e eventos com
 * horário de início e término (HH:MM). O leitor converte o iCalendar nessa
 * forma: só o primeiro VEVENT de cada bloco entra (as recorrências não são
 * expandidas), os eventos de dia inteiro são ignorados — não têm horário — e
 * os horários são convertidos para o fuso do site, para o dia e a hora do
 * calendário baterem com o resto da programação.
 *
 * O leitor **não grava nada**: a tela mescla o resultado no rascunho da agenda
 * e a gravação continua sendo `programacao::salvar_programacao()` (com a
 * confirmação e a auditoria de sempre).
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ical {
    /** Extensões aceitas no envio do arquivo. */
    public const EXTENSOES = ['ics', 'ical'];

    /** Tamanho máximo do arquivo (5 MB). */
    public const MAXBYTES = 5 * 1024 * 1024;

    /** Limite de eventos por arquivo, para o rascunho não travar a tela. */
    public const MAX_EVENTOS = 2000;

    /** Término padrão quando o arquivo não traz DTEND nem DURATION. */
    private const DURACAO_PADRAO = 3600;

    /** 23:59 em segundos desde a meia-noite. */
    private const FIM_DO_DIA = 86340;

    /**
     * Lê o arquivo e devolve os dias e eventos da programação.
     *
     * @param string $conteudo conteúdo do arquivo .ics
     * @return array{dias: array, avisos: array, total: int}
     */
    public static function ler(string $conteudo): array {
        $servidor = \core_date::get_server_timezone_object();
        $linhas = self::desdobrar($conteudo);
        if (count($linhas) === 0 || !self::tem_calendario($linhas)) {
            throw new \moodle_exception('ical_erro_conteudo', 'local_gestaoacademica');
        }

        $porDia = [];
        $contagem = [
            'dia_inteiro' => 0,
            'recorrente' => 0,
            'cancelado' => 0,
            'sem_nome' => 0,
            'horario' => 0,
            'repetido' => 0,
        ];
        $total = 0;
        $evento = null;
        foreach ($linhas as $linha) {
            [$nome, $params, $valor] = self::propriedade($linha);
            if ($nome === 'BEGIN' && strtoupper(trim($valor)) === 'VEVENT') {
                $evento = [];
                continue;
            }
            if ($nome === 'END' && strtoupper(trim($valor)) === 'VEVENT') {
                if ($evento !== null) {
                    $lido = self::montar_evento($evento, $servidor, $contagem);
                    if ($lido !== null) {
                        $dia = (int) $lido['dia'];
                        unset($lido['dia']);
                        if (self::repetido($porDia[$dia] ?? [], $lido)) {
                            $contagem['repetido']++;
                        } else {
                            $porDia[$dia][] = $lido;
                            $total++;
                            if ($total > self::MAX_EVENTOS) {
                                throw new \moodle_exception('ical_erro_limite', 'local_gestaoacademica', '',
                                    self::MAX_EVENTOS);
                            }
                        }
                    }
                }
                $evento = null;
                continue;
            }
            // Só as propriedades do VEVENT interessam; o resto do arquivo é ignorado.
            if ($evento !== null && $nome !== '') {
                $evento[$nome] = ['params' => $params, 'valor' => $valor];
            }
        }

        if (count($porDia) === 0) {
            throw new \moodle_exception('ical_erro_vazio', 'local_gestaoacademica');
        }

        ksort($porDia);
        $dias = [];
        foreach ($porDia as $dia => $eventos) {
            usort($eventos, static fn(array $a, array $b): int =>
                [$a['starttime'], $a['name']] <=> [$b['starttime'], $b['name']]);
            $dias[] = [
                'data' => (int) $dia,
                'dataformatada' => userdate((int) $dia, '%d/%m/%Y'),
                'eventos' => $eventos,
            ];
        }

        return [
            'dias' => $dias,
            'avisos' => self::avisos($contagem),
            'total' => $total,
        ];
    }

    /**
     * Converte um VEVENT nos dados de um evento da programação.
     *
     * @param array $props propriedades do bloco, por nome
     * @param \DateTimeZone $servidor fuso do site
     * @param array $contagem contadores dos avisos (por referência)
     * @return array|null null quando o evento não entra na programação
     */
    private static function montar_evento(array $props, \DateTimeZone $servidor, array &$contagem): ?array {
        if (!isset($props['DTSTART'])) {
            // Sem início não há como posicionar o evento no dia.
            return null;
        }
        if (strtoupper(trim((string) ($props['STATUS']['valor'] ?? ''))) === 'CANCELLED') {
            $contagem['cancelado']++;
            return null;
        }

        [$inicio, $diaInteiro] = self::data_hora(
            (string) $props['DTSTART']['valor'],
            $props['DTSTART']['params'],
            $servidor
        );
        if ($diaInteiro) {
            // Dia inteiro não tem horário: a programação é feita de HH:MM.
            $contagem['dia_inteiro']++;
            return null;
        }
        if (isset($props['RRULE'])) {
            // Só a primeira ocorrência do bloco é importada.
            $contagem['recorrente']++;
        }

        $nome = self::texto((string) ($props['SUMMARY']['valor'] ?? ''));
        if ($nome === '') {
            $nome = get_string('ical_evento_sem_nome', 'local_gestaoacademica');
            $contagem['sem_nome']++;
        }

        $inicioSegundos = self::segundos($inicio->format('H'), $inicio->format('i'));
        $fimSegundos = null;
        if (isset($props['DTEND'])) {
            [$fim] = self::data_hora((string) $props['DTEND']['valor'], $props['DTEND']['params'], $servidor);
            if ($fim->format('Y-m-d') !== $inicio->format('Y-m-d')) {
                // Evento que atravessa a meia-noite não cabe num dia do calendário.
                $fimSegundos = self::FIM_DO_DIA;
            } else {
                $fimSegundos = self::segundos($fim->format('H'), $fim->format('i'));
            }
        } else if (isset($props['DURATION'])) {
            $fim = $inicio->add(self::duracao((string) $props['DURATION']['valor']));
            if ($fim->format('Y-m-d') !== $inicio->format('Y-m-d')) {
                $fimSegundos = self::FIM_DO_DIA;
            } else {
                $fimSegundos = self::segundos($fim->format('H'), $fim->format('i'));
            }
        }

        if ($fimSegundos === null || $fimSegundos <= $inicioSegundos) {
            // Sem término válido o término antes do início: uma hora de duração.
            $fimSegundos = min($inicioSegundos + self::DURACAO_PADRAO, self::FIM_DO_DIA);
            $contagem['horario']++;
        }

        $meiaNoite = new \DateTimeImmutable($inicio->format('Y-m-d') . ' 00:00:00', $servidor);
        return [
            'dia' => (int) $meiaNoite->getTimestamp(),
            'name' => $nome,
            'starttime' => self::hora($inicioSegundos),
            'endtime' => self::hora($fimSegundos),
        ];
    }

    /**
     * Lê a data/hora de um valor do iCalendar.
     *
     * @param string $valor valor da propriedade
     * @param array $params parâmetros da propriedade (VALUE, TZID)
     * @param \DateTimeZone $servidor fuso do site
     * @return array{0: \DateTimeImmutable, 1: bool} data/hora no fuso do site e se é dia inteiro
     */
    private static function data_hora(string $valor, array $params, \DateTimeZone $servidor): array {
        $valor = strtoupper(trim($valor));
        if (!preg_match('/^(\d{4})(\d{2})(\d{2})(?:T(\d{2})(\d{2})(\d{2})?)?(Z)?$/', $valor, $partes)) {
            throw new \moodle_exception('ical_erro_data', 'local_gestaoacademica');
        }

        $ano = (int) $partes[1];
        $mes = (int) $partes[2];
        $dia = (int) $partes[3];
        if (!checkdate($mes, $dia, $ano)) {
            throw new \moodle_exception('ical_erro_data', 'local_gestaoacademica');
        }

        // Data sem hora é evento de dia inteiro; ele não tem horário para a programação.
        $diaInteiro = empty($partes[4]);
        $hora = $diaInteiro ? 0 : (int) $partes[4];
        $minuto = (empty($partes[5]) ? 0 : (int) $partes[5]);
        if ($hora > 23 || $minuto > 59) {
            throw new \moodle_exception('ical_erro_data', 'local_gestaoacademica');
        }

        $fuso = $servidor;
        if (!empty($partes[7])) {
            $fuso = new \DateTimeZone('UTC');
        } else if (!empty($params['TZID'])) {
            try {
                $fuso = new \DateTimeZone($params['TZID']);
            } catch (\Exception $e) {
                // TZID desconhecido: vale o fuso do site, como num horário flutuante.
                $fuso = $servidor;
            }
        }

        $data = new \DateTimeImmutable(
            sprintf('%04d-%02d-%02d %02d:%02d:00', $ano, $mes, $dia, $hora, $minuto),
            $fuso
        );
        return [$data->setTimezone($servidor), $diaInteiro];
    }

    /**
     * Converte DURATION (RFC 5545) num intervalo; uma hora quando não reconhecida.
     *
     * @param string $valor duração do arquivo
     * @return \DateInterval
     */
    private static function duracao(string $valor): \DateInterval {
        $valor = strtoupper(trim($valor));
        if (preg_match('/^P(?:(\d+)W)?(?:(\d+)D)?(?:T(?:(\d+)H)?(?:(\d+)M)?(?:(\d+)S)?)?$/', $valor, $partes)) {
            $segundos = (((int) ($partes[1] ?? 0) * 7 + (int) ($partes[2] ?? 0)) * 24
                + (int) ($partes[3] ?? 0)) * 3600
                + (int) ($partes[4] ?? 0) * 60
                + (int) ($partes[5] ?? 0);
            if ($segundos > 0) {
                return new \DateInterval('PT' . $segundos . 'S');
            }
        }
        return new \DateInterval('PT' . self::DURACAO_PADRAO . 'S');
    }

    /**
     * Junta as continuações de linha do iCalendar (RFC 5545 §3.1).
     *
     * @param string $conteudo conteúdo do arquivo
     * @return array
     */
    private static function desdobrar(string $conteudo): array {
        $texto = str_replace(["\r\n", "\r"], "\n", $conteudo);
        $linhas = [];
        foreach (explode("\n", $texto) as $linha) {
            if ($linha !== '' && ($linha[0] === ' ' || $linha[0] === "\t") && count($linhas) > 0) {
                $linhas[count($linhas) - 1] .= substr($linha, 1);
                continue;
            }
            if (trim($linha) !== '') {
                $linhas[] = $linha;
            }
        }
        return $linhas;
    }

    /**
     * Separa nome, parâmetros e valor de uma propriedade.
     *
     * @param string $linha linha do arquivo
     * @return array{0: string, 1: array, 2: string}
     */
    private static function propriedade(string $linha): array {
        $posicao = strpos($linha, ':');
        if ($posicao === false) {
            return ['', [], ''];
        }
        $cabecalho = substr($linha, 0, $posicao);
        $valor = substr($linha, $posicao + 1);
        $partes = explode(';', $cabecalho);
        $nome = strtoupper(trim((string) array_shift($partes)));

        $params = [];
        foreach ($partes as $parte) {
            $igual = strpos($parte, '=');
            if ($igual === false) {
                continue;
            }
            $params[strtoupper(trim(substr($parte, 0, $igual)))] = trim(substr($parte, $igual + 1), " \"");
        }
        return [$nome, $params, $valor];
    }

    /**
     * Desfaz os escapes do texto do iCalendar (\, \; \n \\ ...).
     *
     * @param string $valor texto do arquivo
     * @return string
     */
    private static function texto(string $valor): string {
        $texto = preg_replace_callback('/\\\\(.)/s', static function (array $achado): string {
            return match ($achado[1]) {
                'n', 'N' => "\n",
                't' => "\t",
                default => $achado[1],
            };
        }, $valor);
        return trim((string) $texto);
    }

    /**
     * O arquivo tem o bloco do calendário?
     *
     * @param array $linhas linhas lidas
     * @return bool
     */
    private static function tem_calendario(array $linhas): bool {
        foreach ($linhas as $linha) {
            if (stripos($linha, 'BEGIN:VCALENDAR') === 0) {
                return true;
            }
        }
        return false;
    }

    /**
     * O evento já está no dia? (mesmo nome e mesmo horário)
     *
     * @param array $existentes eventos já lidos do dia
     * @param array $novo evento novo
     * @return bool
     */
    private static function repetido(array $existentes, array $novo): bool {
        foreach ($existentes as $evento) {
            if ($evento['name'] === $novo['name']
                && $evento['starttime'] === $novo['starttime']
                && $evento['endtime'] === $novo['endtime']) {
                return true;
            }
        }
        return false;
    }

    /**
     * Converte HH:MM em segundos desde a meia-noite.
     *
     * @param string $hora
     * @param string $minuto
     * @return int
     */
    private static function segundos(string $hora, string $minuto): int {
        return (int) $hora * 3600 + (int) $minuto * 60;
    }

    /**
     * Formata segundos desde a meia-noite em HH:MM.
     *
     * @param int $segundos
     * @return string
     */
    private static function hora(int $segundos): string {
        return sprintf('%02d:%02d', intdiv($segundos, 3600), intdiv($segundos % 3600, 60));
    }

    /**
     * Avisos da leitura, com a contagem de cada caso.
     *
     * @param array $contagem contadores
     * @return array
     */
    private static function avisos(array $contagem): array {
        $mapa = [
            'dia_inteiro' => 'ical_aviso_dia_inteiro',
            'recorrente' => 'ical_aviso_recorrente',
            'cancelado' => 'ical_aviso_cancelado',
            'sem_nome' => 'ical_aviso_sem_nome',
            'horario' => 'ical_aviso_horario',
            'repetido' => 'ical_aviso_repetido',
        ];
        $avisos = [];
        foreach ($mapa as $chave => $string) {
            $total = (int) ($contagem[$chave] ?? 0);
            if ($total > 0) {
                $avisos[] = get_string($string, 'local_gestaoacademica', $total);
            }
        }
        return $avisos;
    }

    /**
     * Monta o arquivo iCalendar da programação de uma agenda.
     *
     * Os dias já vêm da programação gravada (`programacao::detalhar()`), no fuso
     * do site: cada evento sai com `DTSTART`/`DTEND` nesse `TZID`, o que faz o
     * arquivo voltar pelo leitor com o mesmo dia e horário. As unidades
     * didáticas do evento vão na descrição.
     *
     * @param string $agendanome título da agenda (vira o nome do calendário)
     * @param array $dias dias da programação, com os eventos de cada um
     * @return string conteúdo do arquivo .ics
     */
    public static function exportar(string $agendanome, array $dias): string {
        global $CFG;

        $fuso = \core_date::get_server_timezone();
        $fusoobj = \core_date::get_server_timezone_object();
        $host = (string) (parse_url((string) $CFG->wwwroot, PHP_URL_HOST) ?: 'localhost');
        $stamp = gmdate('Ymd\THis\Z');

        $linhas = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Gestao academica//Programacao//PT-BR',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'X-WR-CALNAME:' . self::escapar($agendanome),
        ];
        foreach ($dias as $dia) {
            // A data do dia é a meia-noite no fuso do site: formatar no mesmo fuso
            // evita o evento cair no dia anterior num fuso a oeste de UTC.
            $data = (new \DateTimeImmutable('@' . (int) $dia['data']))->setTimezone($fusoobj);
            $ymd = $data->format('Ymd');
            foreach ($dia['eventos'] as $evento) {
                $linhas[] = 'BEGIN:VEVENT';
                $linhas[] = 'UID:evento-' . (int) $evento['id'] . '@' . $host;
                $linhas[] = 'DTSTAMP:' . $stamp;
                $linhas[] = 'DTSTART;TZID=' . $fuso . ':' . $ymd . 'T' . str_replace(':', '', (string) $evento['starttime']) . '00';
                $linhas[] = 'DTEND;TZID=' . $fuso . ':' . $ymd . 'T' . str_replace(':', '', (string) $evento['endtime']) . '00';
                $linhas[] = 'SUMMARY:' . self::escapar((string) $evento['name']);
                $unidades = array_filter(array_map('strval', $evento['unidades'] ?? []));
                if (count($unidades) > 0) {
                    $linhas[] = 'DESCRIPTION:' . self::escapar(
                        get_string('ical_exportar_unidades', 'local_gestaoacademica', implode(', ', $unidades))
                    );
                }
                $linhas[] = 'END:VEVENT';
            }
        }
        $linhas[] = 'END:VCALENDAR';

        $dobradas = [];
        foreach ($linhas as $linha) {
            foreach (self::dobrar($linha) as $parte) {
                $dobradas[] = $parte;
            }
        }
        return implode("\r\n", $dobradas) . "\r\n";
    }

    /**
     * Escapa o texto do iCalendar (RFC 5545 §3.3.11).
     *
     * @param string $texto
     * @return string
     */
    private static function escapar(string $texto): string {
        return str_replace(
            ["\\", ';', ',', "\r\n", "\n", "\r"],
            ['\\\\', '\\;', '\\,', '\\n', '\\n', '\\n'],
            $texto
        );
    }

    /**
     * Dobra uma linha no limite de 75 octetos, sem cortar caractere multibyte.
     *
     * @param string $linha
     * @return array
     */
    private static function dobrar(string $linha): array {
        $partes = [];
        $limite = 73;
        while (strlen($linha) > $limite) {
            $corte = $limite;
            while ($corte > 0 && (ord($linha[$corte]) & 0xC0) === 0x80) {
                $corte--;
            }
            if ($corte === 0) {
                $corte = $limite;
            }
            $partes[] = substr($linha, 0, $corte);
            $linha = ' ' . substr($linha, $corte);
        }
        $partes[] = $linha;
        return $partes;
    }
}
