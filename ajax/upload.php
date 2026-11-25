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
 * Upload do anexo do informe para a área de rascunho do usuário.
 *
 * O arquivo só passa para a área do plugin quando o informe é gravado, no
 * mesmo fluxo de confirmação/auditoria do formulário.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');
// Rascunho do anexo: a filelib não vem carregada pelo setup.php em todo request.
require_once($CFG->libdir . '/filelib.php');

use local_gestaoacademica\local\servicos\informes;
use local_gestaoacademica\local\servicos\metodologias;

/**
 * Responde JSON e encerra.
 *
 * @param array $dados
 * @param int $status
 */
function gestaoacademica_upload_responder(array $dados, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($dados, JSON_UNESCAPED_UNICODE);
    exit;
}

require_login();
if (!\local_gestaoacademica\local\capabilities::tem_perfil()) {
    gestaoacademica_upload_responder(['ok' => false, 'error' => get_string('erro_sem_perfil', 'local_gestaoacademica')], 403);
}
// O rascunho é do próprio usuário e só vira anexo quando o informe salva: o
// Acesso ao informe é de qualquer usuário logado (§15), então o envio também é.
// A gravação continua exigindo manage (ou o envio novo, pelo Acesso).

if (!confirm_sesskey()) {
    gestaoacademica_upload_responder(['ok' => false, 'error' => get_string('sessao_expirada', 'local_gestaoacademica')], 403);
}

if (empty($_FILES['arquivo']) || !is_array($_FILES['arquivo'])) {
    gestaoacademica_upload_responder(['ok' => false, 'error' => get_string('erro_arquivo_obrigatorio', 'local_gestaoacademica')], 400);
}

// A finalidade escolhe a área de rascunho e a validação: o anexo do informe
// segue a lista de PDF/DOC/ODT/imagem; a imagem do passo a passo da
// metodologia tem limite e dimensões próprios (a mesma conferência da gravação).
$finalidade = optional_param('finalidade', '', PARAM_ALPHA);
$imagem = $finalidade === 'metodologia';
$maxbytes = $imagem ? metodologias::MAXBYTES : informes::MAXBYTES;
$extensoes = $imagem ? metodologias::EXTENSOES : informes::EXTENSOES;

$arquivo = $_FILES['arquivo'];
if (!empty($arquivo['error'])) {
    gestaoacademica_upload_responder(['ok' => false, 'error' => get_string('erro_arquivo_envio', 'local_gestaoacademica')], 400);
}
if ((int) $arquivo['size'] > $maxbytes) {
    gestaoacademica_upload_responder(['ok' => false, 'error' => get_string(
        $imagem ? 'erro_metodologia_imagem_tamanho' : 'erro_arquivo_tamanho',
        'local_gestaoacademica',
        $maxbytes / 1048576
    )], 400);
}

$nome = clean_param((string) $arquivo['name'], PARAM_FILE);
$extensao = \core_text::strtolower(pathinfo($nome, PATHINFO_EXTENSION));
if ($nome === '' || !in_array($extensao, $extensoes, true)) {
    gestaoacademica_upload_responder(['ok' => false, 'error' => get_string(
        $imagem ? 'erro_metodologia_imagem_tipo' : 'erro_arquivo_tipo',
        'local_gestaoacademica',
        implode(', ', array_map('strtoupper', $extensoes))
    )], 400);
}

if ($imagem) {
    try {
        metodologias::validar_imagem($arquivo['tmp_name'], $nome);
    } catch (\moodle_exception $e) {
        gestaoacademica_upload_responder(['ok' => false, 'error' => $e->getMessage()], 400);
    }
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

gestaoacademica_upload_responder([
    'ok' => true,
    'draftitemid' => $draftitemid,
    'nome' => $nome,
]);
