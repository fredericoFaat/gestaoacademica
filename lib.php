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
 * Callbacks do plugin gestaoacademica.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Serve o anexo de um informe.
 *
 * O contexto é o de sistema, como as tabelas do plugin. A autorização é a
 * mesma do informe: gestão, criador ou participante do fluxo.
 *
 * @param \stdClass $course
 * @param \stdClass|null $cm
 * @param \context $context
 * @param string $filearea
 * @param array $args
 * @param bool $forcedownload
 * @param array $options
 * @return bool
 */
function local_gestaoacademica_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, array $options = []) {
    global $USER;

    if ($context->contextlevel != CONTEXT_SYSTEM) {
        return false;
    }
    require_login();
    if (!\local_gestaoacademica\local\capabilities::tem_perfil()) {
        return false;
    }
    $itemid = (int) array_shift($args);

    if ($filearea === \local_gestaoacademica\local\servicos\informes::FILEAREA) {
        if (!\local_gestaoacademica\local\servicos\informes::pode_ver($itemid, (int) $USER->id)) {
            return false;
        }
    } else if ($filearea === \local_gestaoacademica\local\servicos\informes::FILEAREA_CAMPOS) {
        // Upload de um campo da modalidade de informe: a mesma autorização do
        // registro (gestão, criador, acompanhante ou participante do fluxo).
        if (!\local_gestaoacademica\local\servicos\informes::pode_ver($itemid, (int) $USER->id)) {
            return false;
        }
    } else if ($filearea === \local_gestaoacademica\local\servicos\metodologias::FILEAREA) {
        // Imagem do passo a passo da metodologia: é conteúdo de leitura da
        // gestão, como os demais cadastros (§15).
        if (!\local_gestaoacademica\local\capabilities::can_view()) {
            return false;
        }
    } else if ($filearea === \local_gestaoacademica\local\servicos\livro_digital::FILEAREA) {
        // Gestão de conteúdo: quem tem view da gestão pode baixar o ODT original.
        if (!\local_gestaoacademica\local\capabilities::can_view()) {
            return false;
        }
    } else {
        return false;
    }

    $filename = array_pop($args);
    $filepath = $args ? '/' . implode('/', $args) . '/' : '/';
    $file = get_file_storage()->get_file($context->id, 'local_gestaoacademica', $filearea, $itemid, $filepath, $filename);
    if (!$file || $file->is_directory()) {
        return false;
    }

    send_stored_file($file, 0, 0, $forcedownload, $options);
}
