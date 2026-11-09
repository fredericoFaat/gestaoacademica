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
 * Análise do documento de unidade didática (.odt) para a prévia da tela Arquivo.
 *
 * Este endpoint **só lê**: valida o arquivo, guarda o documento na área de
 * rascunho do usuário (para a importação poder reler o mesmo arquivo) e devolve
 * o plano resolvido com as pendências. Nada é gravado nas tabelas do plugin nem
 * na trilha de auditoria: a gravação acontece em `ajax/api.php`
 * (`unidade_arquivo_importar`), depois da confirmação da tela (AGENTS.md §8, §9
 * e §10).
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('AJAX_SCRIPT', true);

require_once(__DIR__ . '/../../../config.php');
// O setup.php não carrega a filelib em todo request: sem ela
// file_get_unused_draft_itemid() não existe e o documento cai no erro genérico.
require_once($CFG->libdir . '/filelib.php');

use local_gestaoacademica\local\capabilities;
use local_gestaoacademica\local\servicos\unidade_arquivo;

/**
 * Responde JSON e encerra.
 *
 * @param array $dados
 * @param int $status código HTTP
 */
function gestaoacademica_arquivo_responder(array $dados, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($dados, JSON_UNESCAPED_UNICODE);
    exit;
}

require_login();
if (!capabilities::can_view()) {
    gestaoacademica_arquivo_responder(['ok' => false, 'error' => 'Sem permissão para analisar o arquivo.'], 403);
}

$sesskey = (string) optional_param('sesskey', '', PARAM_RAW);
if ($sesskey === '' || !hash_equals(sesskey(), $sesskey)) {
    gestaoacademica_arquivo_responder(['ok' => false, 'error' => get_string('sessao_expirada', 'local_gestaoacademica')], 403);
}

// Download do ODT modelo da unidade didática: é só leitura e usa o mesmo
// endpoint da análise para aproveitar a sessão e a capability.
if (optional_param('exemplo', 0, PARAM_BOOL)) {
    $caminho = __DIR__ . '/../files/unidade_didatica_exemplo.odt';
    if (!is_readable($caminho)) {
        gestaoacademica_arquivo_responder(['ok' => false,
            'error' => get_string('arquivo_erro_leitura', 'local_gestaoacademica')], 404);
    }
    send_file($caminho, 'unidade_didatica_exemplo.odt', 0, 0, false, true,
        'application/vnd.oasis.opendocument.text');
    exit;
}

if (empty($_FILES['arquivo']) || !is_array($_FILES['arquivo'])) {
    gestaoacademica_arquivo_responder(['ok' => false,
        'error' => get_string('arquivo_erro_arquivo', 'local_gestaoacademica')], 400);
}

$arquivo = $_FILES['arquivo'];
if (!empty($arquivo['error'])) {
    gestaoacademica_arquivo_responder(['ok' => false,
        'error' => get_string('erro_arquivo_envio', 'local_gestaoacademica')], 400);
}
if ((int) $arquivo['size'] > unidade_arquivo::MAXBYTES) {
    gestaoacademica_arquivo_responder(['ok' => false, 'error' => get_string(
        'erro_arquivo_tamanho',
        'local_gestaoacademica',
        (int) (unidade_arquivo::MAXBYTES / 1048576)
    )], 400);
}

$nome = clean_param((string) $arquivo['name'], PARAM_FILE);
$extensao = \core_text::strtolower(pathinfo($nome, PATHINFO_EXTENSION));
if ($nome === '' || !in_array($extensao, unidade_arquivo::EXTENSOES, true)) {
    gestaoacademica_arquivo_responder(['ok' => false, 'error' => get_string(
        'erro_arquivo_tipo',
        'local_gestaoacademica',
        implode(', ', unidade_arquivo::EXTENSOES)
    )], 400);
}

try {
    // O documento fica no rascunho do usuário: a importação relê o arquivo de
    // lá, sem depender do que a tela devolveu na prévia.
    $contexto = \context_user::instance($USER->id);
    $draftitemid = file_get_unused_draft_itemid();
    $fs = get_file_storage();
    $fs->create_file_from_pathname([
        'contextid' => $contexto->id,
        'component' => 'user',
        'filearea' => 'draft',
        'itemid' => $draftitemid,
        'filepath' => '/',
        'filename' => $nome,
    ], $arquivo['tmp_name']);

    $rascunho = $fs->get_file($contexto->id, 'user', 'draft', $draftitemid, '/', $nome);
    if (!$rascunho) {
        gestaoacademica_arquivo_responder(['ok' => false,
            'error' => get_string('arquivo_erro_leitura', 'local_gestaoacademica')], 500);
    }
    $temporario = make_request_directory() . '/' . $nome;
    $rascunho->copy_content_to($temporario);

    $lido = unidade_arquivo::ler($temporario);
    $resolvido = unidade_arquivo::resolver($lido['planos']);

    gestaoacademica_arquivo_responder([
        'ok' => true,
        'draftitemid' => $draftitemid,
        'arquivo' => $nome,
        'planos' => $resolvido['planos'],
        'pendencias' => $resolvido['pendencias'],
        'bloqueado' => $resolvido['bloqueado'],
        // Sem isto a tela não distingue o erro de referência (que a seleção
        // resolve) do erro do próprio documento (que bloqueia a gravação).
        'estrutural' => $resolvido['estrutural'],
    ]);
} catch (\moodle_exception $e) {
    // Erro de leitura/estrutura do documento: a mensagem é a da string do plugin.
    gestaoacademica_arquivo_responder(['ok' => false, 'error' => $e->getMessage()], 400);
} catch (\Throwable $e) {
    debugging('Falha ao analisar o documento de unidade didática: ' . $e->getMessage(), DEBUG_DEVELOPER);
    gestaoacademica_arquivo_responder(['ok' => false,
        'error' => get_string('arquivo_erro_leitura', 'local_gestaoacademica')], 500);
}
