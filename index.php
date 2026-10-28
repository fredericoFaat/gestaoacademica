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
 * Página principal da gestão acadêmica: grade de cartões das seções.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use local_gestaoacademica\local\menu;
use local_gestaoacademica\local\page;
use local_gestaoacademica\local\shell;

page::set_up_home();

// Mesma regra do menu principal: view para as seções, Caixa para todos e
// Relatório para quem recebeu uma tarefa de análise/arquivamento.
$podever = \local_gestaoacademica\local\capabilities::can_view();
$podetarefa = \local_gestaoacademica\local\capabilities::can_analyse()
    || \local_gestaoacademica\local\capabilities::can_archive();

// A página principal é renderizada no PHP e usa as classes do kit (tema,
// cartões e atalhos), que vêm do CSS compilado: registra sempre, antes do
// header, a partir do bundle que carrega o tema.
if (shell::is_built('relatorios')) {
    shell::require_css('relatorios');
}

global $OUTPUT;
echo $OUTPUT->header();
echo page::home_heading();

echo '<div class="sys-grade">';
foreach (menu::sections() as $section) {
    // Seção sem permissão não vira cartão: o menu principal já a esconde.
    $liberada = $section === menu::SECTION_CAIXAS
        || $section === menu::SECTION_GESTAO
        || ($section === menu::SECTION_RELATORIOS && $podetarefa);
    if (!$podever && !$liberada) {
        continue;
    }
    $rotulo = menu::label($section);
    echo '<section class="sys-card"><div class="sys-card-body">'
        . '<h2 class="sys-card-title">' . s($rotulo) . '</h2>'
        . '<p class="sys-card-texto">' . s(menu::description($section)) . '</p>'
        // O mesmo tile quadrado com rótulo usado nas seções.
        . page::home_shortcut($section)
        . '</div></section>';
}
echo '</div>';

echo $OUTPUT->footer();
