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
 * Apaga os eventos da programação de uma agenda.
 *
 * A agenda, a programação e os **dias** continuam gravados: o que sai são os
 * eventos (`_programacao_evento`). Assim a programação segue válida para edição
 * — o formulário exige ao menos um dia — e os dias voltam ao calendário sem
 * eventos, prontos para receber outros.
 *
 * Sem `--confirmar` o script só conta. Com `--confirmar` a exclusão não tem
 * volta: faça o dump do banco antes.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');

[$opcoes, $resto] = cli_get_params(
    ['ajuda' => false, 'confirmar' => false, 'agenda' => ''],
    ['h' => 'ajuda']
);

$alvo = trim((string) $opcoes['agenda']);
if ($opcoes['ajuda'] || $alvo === '') {
    echo <<<TEXTO
Apaga os eventos da programação de uma agenda (os dias ficam).

Uso:
    php local/gestaoacademica/cli/apagar_eventos_agenda.php --agenda=<id|título> [--confirmar]

A agenda é localizada pelo id ou pelo Título (exato; senão, parcial e precisa ser
única). Sem --confirmar o script apenas conta os eventos.

TEXTO;
    exit(0);
}

raise_memory_limit(MEMORY_EXTRA);
core_php_time_limit::raise();

/**
 * Localiza a agenda pelo id ou pelo Título.
 *
 * @param string $alvo id ou trecho do Título
 * @return \stdClass
 */
function gs_agenda(string $alvo): \stdClass {
    global $DB;
    if (ctype_digit($alvo)) {
        $agenda = $DB->get_record('local_gestaoacademica_agenda', ['id' => (int) $alvo]);
        if ($agenda) {
            return $agenda;
        }
    }
    $agenda = $DB->get_record('local_gestaoacademica_agenda', ['title' => $alvo]);
    if ($agenda) {
        return $agenda;
    }
    $agendas = $DB->get_records_select(
        'local_gestaoacademica_agenda',
        $DB->sql_like('title', ':termo', false),
        ['termo' => '%' . $alvo . '%'],
        'title ASC'
    );
    if (!$agendas) {
        cli_error('Agenda não encontrada: ' . $alvo);
    }
    if (count($agendas) > 1) {
        $nomes = array_map(static fn($agenda): string => '#' . $agenda->id . ' ' . $agenda->title, $agendas);
        cli_error('Mais de uma agenda corresponde a "' . $alvo . '": ' . implode(', ', $nomes)
            . '. Use o id.');
    }
    return reset($agendas);
}

$agenda = gs_agenda($alvo);
$programacao = $DB->get_record(
    'local_gestaoacademica_programacao',
    ['agendaid' => $agenda->id],
    'id'
);
if (!$programacao) {
    cli_error('A agenda "' . $agenda->title . '" não tem programação gravada.');
}

$dias = $DB->get_records(
    'local_gestaoacademica_programacao_dia',
    ['programacaoid' => $programacao->id],
    'data ASC',
    'id, data'
);
$diaids = array_map('intval', array_keys($dias));
$eventos = $diaids
    ? $DB->get_records_list(
        'local_gestaoacademica_programacao_evento',
        'diaid',
        $diaids,
        'id ASC',
        'id, diaid, name'
    )
    : [];
$eventids = array_map('intval', array_keys($eventos));

echo 'Agenda #' . $agenda->id . ' "' . $agenda->title . '"' . "\n";
echo '  programação #' . $programacao->id . ' · dias=' . count($dias)
    . ' · eventos=' . count($eventos) . "\n";

if (!$eventos) {
    echo 'Nada a apagar: a agenda não tem eventos.' . "\n";
    exit(0);
}

// Eventos citados por listas de presença (snapshot) e pelo Diário de plano de
// aprendizagem (plano de cada discente no evento): apagar o evento não apaga a
// lista, mas é bom saber antes de mexer. O antigo diário de instrução
// (`_diario_evento`) saiu do plugin (2026111740).
$referencias = [];
[$insql, $params] = $DB->get_in_or_equal($eventids, SQL_PARAMS_NAMED, 'ev');
foreach (
    [
    'listas de presença' => 'local_gestaoacademica_lista_presenca_evento',
    'diários de plano de aprendizagem' => 'local_gestaoacademica_plano_discente_evento',
    ] as $rotulo => $tabela
) {
    try {
        $referencias[$rotulo] = $DB->count_records_select($tabela, "eventoid {$insql}", $params);
    } catch (\Throwable $e) {
        // Instalação sem a coluna: não há referência a considerar.
        $referencias[$rotulo] = 0;
    }
}
$comreferencia = array_filter($referencias);
if ($comreferencia) {
    $partes = [];
    foreach ($comreferencia as $rotulo => $total) {
        $partes[] = $total . ' em ' . $rotulo;
    }
    cli_error('Os eventos são citados por registros existentes (' . implode(', ', $partes)
        . '). Apague ou ajuste esses registros antes.');
}

$confirmar = !empty($opcoes['confirmar']);
if (!$confirmar) {
    echo 'Nada foi apagado. Rode com --confirmar para excluir os eventos (sem volta).' . "\n";
    exit(0);
}

$transacao = $DB->start_delegated_transaction();
try {
    $DB->delete_records_list('local_gestaoacademica_programacao_evento', 'diaid', $diaids);
    // A programação guarda a versão do editor: subir o número invalida um
    // formulário aberto antes desta exclusão (409 ao salvar).
    $colunas = $DB->get_columns('local_gestaoacademica_programacao');
    if (array_key_exists('versao', $colunas)) {
        $DB->execute(
            'UPDATE {local_gestaoacademica_programacao} SET versao = versao + 1 WHERE id = ?',
            [$programacao->id]
        );
    }
    $transacao->allow_commit();
} catch (\Throwable $e) {
    $transacao->rollback($e);
    throw $e;
}

// `count_records_list()` não existe no DML: a contagem é por `IN (…)`.
$restantes = 0;
if ($diaids) {
    [$sqldias, $paramsdias] = $DB->get_in_or_equal($diaids, SQL_PARAMS_NAMED, 'dia');
    $restantes = $DB->count_records_select(
        'local_gestaoacademica_programacao_evento',
        "diaid {$sqldias}",
        $paramsdias
    );
}
echo 'Eventos apagados: ' . (count($eventos) - $restantes) . ' de ' . count($eventos) . '.' . "\n";
echo 'Dias preservados: ' . count($dias) . ' · eventos restantes na agenda: ' . $restantes . '.' . "\n";

exit($restantes === 0 ? 0 : 1);
