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
 * Confere a cadeia da trilha de auditoria do plugin (AGENTS.md §10).
 *
 * Uso:
 *   php local/gestaoacademica/cli/auditoria_validar.php
 *   php local/gestaoacademica/cli/auditoria_validar.php --json
 *
 * Sai com código 1 quando encontra quebra, para o monitoramento perceber.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');

use local_gestaoacademica\local\auditoria;

[$opcoes, $restantes] = cli_get_params(
    ['help' => false, 'json' => false],
    ['h' => 'help']
);

if ($opcoes['help']) {
    $ajuda = <<<TXT
Confere a cadeia da trilha de auditoria do plugin (hash e elo entre os registros).

Opções:
  -h, --help   Mostra esta ajuda.
  --json       Devolve o resultado em JSON.

O resultado é gravado em auditoria::CONFIG_VALIDACAO e a Gestão mostra o aviso
para quem tem manage, como na tarefa agendada (db/tasks.php).

A chave do HMAC (versões 3 e 4) vem de \$CFG->local_gestaoacademica_auditoria_secret
(config.php) ou da configuração persistente auditoria_secret, gerada na primeira
gravação quando o config.php não a define; sem ela, as linhas dessas versões são
apontadas como "semchave".

TXT;
    cli_writeln($ajuda);
    exit(0);
}

$resultado = auditoria::validar();
// O resultado também alimenta o aviso da Gestão, como a tarefa agendada faz.
auditoria::registrar_resultado($resultado, 'cli');

if ($opcoes['json']) {
    echo json_encode($resultado, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
    exit($resultado['ok'] ? 0 : 1);
}

cli_writeln('Registros na cadeia: ' . $resultado['total']);
if ($resultado['ok']) {
    cli_writeln('Cadeia íntegra: todos os hashes e elos conferem.');
    exit(0);
}

cli_writeln('Cadeia QUEBRADA em ' . count($resultado['quebras']) . ' registro(s):');
$motivos = [
    'hash' => 'hash não confere com o conteúdo gravado',
    'elo' => 'hash anterior não é o hash do registro precedente',
    'versao' => 'versao desconhecida',
    'semchave' => 'HMAC sem a chave no config.php',
];
foreach ($resultado['quebras'] as $quebra) {
    $rotulos = [];
    foreach ($quebra['motivos'] as $motivo) {
        $rotulos[] = $motivos[$motivo] ?? $motivo;
    }
    cli_writeln('  #' . $quebra['id'] . ' ' . $quebra['action'] . ' / ' . $quebra['entity']
        . ' (' . $quebra['itemid'] . ', versão ' . $quebra['versao'] . '): ' . implode('; ', $rotulos));
}
if ($resultado['truncado']) {
    cli_writeln('A lista foi truncada; há mais quebras do que as exibidas.');
}

exit(1);
