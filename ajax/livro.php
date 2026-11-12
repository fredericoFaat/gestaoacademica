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
 * Upload do ODT do conteúdo para a área de rascunho do usuário.
 *
 * Só grava o rascunho. A importação (conversão, capítulos e vínculo) ocorre
 * em ajax/api.php (`livro_importar`) após a confirmação na tela.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('AJAX_SCRIPT', true);

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/filelib.php');

use local_gestaoacademica\local\capabilities;
use local_gestaoacademica\local\servicos\livro_digital;

/**
 * Responde em JSON e encerra a requisição.
 *
 * @param array $dados corpo da resposta
 * @param int $status código HTTP
 */
function gestaoacademica_livro_responder(array $dados, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($dados, JSON_UNESCAPED_UNICODE);
    exit;
}

require_login();
if (!capabilities::can_manage()) {
    gestaoacademica_livro_responder(['ok' => false, 'error' => get_string('api_erro_sem_permissao_importar_conteudo', 'local_gestaoacademica')], 403);
}

if (!confirm_sesskey()) {
    gestaoacademica_livro_responder(['ok' => false, 'error' => get_string('sessao_expirada', 'local_gestaoacademica')], 403);
}

if (
    empty($_FILES['arquivo']) || !is_array($_FILES['arquivo'])
        || empty($_FILES['arquivo']['tmp_name']) || !is_uploaded_file($_FILES['arquivo']['tmp_name'])
) {
    gestaoacademica_livro_responder(['ok' => false, 'error' => get_string('arquivo_erro_arquivo', 'local_gestaoacademica')], 400);
}

$arquivo = $_FILES['arquivo'];
if (!empty($arquivo['error'])) {
    gestaoacademica_livro_responder(['ok' => false, 'error' => get_string('erro_arquivo_envio', 'local_gestaoacademica')], 400);
}
if ((int) $arquivo['size'] > livro_digital::MAXBYTES) {
    gestaoacademica_livro_responder(['ok' => false, 'error' => get_string(
        'erro_arquivo_tamanho',
        'local_gestaoacademica',
        (int) (livro_digital::MAXBYTES / 1048576)
    )], 400);
}

$nome = clean_param((string) $arquivo['name'], PARAM_FILE);
$extensao = \core_text::strtolower(pathinfo($nome, PATHINFO_EXTENSION));
if ($nome === '' || !in_array($extensao, livro_digital::EXTENSOES, true)) {
    gestaoacademica_livro_responder(['ok' => false, 'error' => get_string(
        'erro_livro_extensao',
        'local_gestaoacademica'
    )], 400);
}

$draftitemid = file_get_unused_draft_itemid();
$context = \context_user::instance($USER->id);
$fs = get_file_storage();
$fs->create_file_from_pathname([
    'contextid' => $context->id,
    'component' => 'user',
    'filearea' => 'draft',
    'itemid' => $draftitemid,
    'filepath' => '/',
    'filename' => $nome,
], $arquivo['tmp_name']);

gestaoacademica_livro_responder([
    'ok' => true,
    'draftitemid' => $draftitemid,
    'filename' => $nome,
    'filesize' => (int) $arquivo['size'],
]);
