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
 * Leitura do arquivo iCalendar (.ics) da programação.
 *
 * Este endpoint **só lê**: valida o arquivo e devolve os dias e eventos lidos
 * para a prévia da tela. Nada é gravado nas tabelas do plugin nem na trilha de
 * auditoria — a gravação é a da programação da agenda
 * (`programacao_salvar`, em `ajax/api.php`), depois da confirmação da tela e
 * depois de o usuário revisar o calendário (AGENTS.md §8, §9 e §10).
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('AJAX_SCRIPT', true);

require_once(__DIR__ . '/../../../config.php');

use local_gestaoacademica\local\servicos\ical;

/**
 * Responde JSON e encerra.
 *
 * @param array $dados
 * @param int $status código HTTP
 */
function gestaoacademica_ical_responder(array $dados, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($dados, JSON_UNESCAPED_UNICODE);
    exit;
}

require_login();
// O arquivo só alimenta o rascunho da programação da agenda, cuja gravação é a
// mesma do Acesso (qualquer usuário logado, §14): o envio também dispensa capability.

$sesskey = (string) optional_param('sesskey', '', PARAM_RAW);
if ($sesskey === '' || !hash_equals(sesskey(), $sesskey)) {
    gestaoacademica_ical_responder(['ok' => false,
        'error' => get_string('sessao_expirada', 'local_gestaoacademica')], 403);
}

if (empty($_FILES['arquivo']) || !is_array($_FILES['arquivo'])) {
    gestaoacademica_ical_responder(['ok' => false,
        'error' => get_string('ical_erro_arquivo', 'local_gestaoacademica')], 400);
}

$arquivo = $_FILES['arquivo'];
if (!empty($arquivo['error'])) {
    gestaoacademica_ical_responder(['ok' => false,
        'error' => get_string('erro_arquivo_envio', 'local_gestaoacademica')], 400);
}
if ((int) $arquivo['size'] > ical::MAXBYTES) {
    gestaoacademica_ical_responder(['ok' => false, 'error' => get_string(
        'erro_arquivo_tamanho',
        'local_gestaoacademica',
        (int) (ical::MAXBYTES / 1048576)
    )], 400);
}

$nome = clean_param((string) $arquivo['name'], PARAM_FILE);
$extensao = \core_text::strtolower(pathinfo($nome, PATHINFO_EXTENSION));
if ($nome === '' || !in_array($extensao, ical::EXTENSOES, true)) {
    gestaoacademica_ical_responder(['ok' => false, 'error' => get_string(
        'ical_erro_tipo',
        'local_gestaoacademica',
        implode(', ', ical::EXTENSOES)
    )], 400);
}

try {
    $conteudo = file_get_contents((string) $arquivo['tmp_name']);
    if ($conteudo === false || $conteudo === '') {
        gestaoacademica_ical_responder(['ok' => false,
            'error' => get_string('ical_erro_leitura', 'local_gestaoacademica')], 400);
    }

    $lido = ical::ler((string) $conteudo);

    gestaoacademica_ical_responder([
        'ok' => true,
        'arquivo' => $nome,
        'dias' => $lido['dias'],
        'avisos' => $lido['avisos'],
        'total' => $lido['total'],
    ]);
} catch (\moodle_exception $e) {
    // Arquivo sem calendário, sem eventos úteis ou com data inválida: a
    // mensagem é a da string do plugin.
    gestaoacademica_ical_responder(['ok' => false, 'error' => $e->getMessage()], 400);
} catch (\Throwable $e) {
    debugging('Falha ao ler o arquivo iCalendar da programação: ' . $e->getMessage(), DEBUG_DEVELOPER);
    gestaoacademica_ical_responder(['ok' => false,
        'error' => get_string('ical_erro_leitura', 'local_gestaoacademica')], 500);
}
