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
// Análise/Arquivo para quem recebeu a tarefa correspondente.
$podever = \local_gestaoacademica\local\capabilities::can_view();
$podeanalisar = \local_gestaoacademica\local\capabilities::can_analyse();
$podearquivar = \local_gestaoacademica\local\capabilities::can_archive();

// A página principal é renderizada no PHP e usa as classes do kit (tema,
// cartões e atalhos), que vêm do CSS compilado: registra sempre, antes do
// header, mesmo quando o app de Análise não é montado.
if (shell::is_built('analises')) {
    shell::require_css('analises');
}
$analisesmontada = ($podever || $podeanalisar) && shell::is_built('analises');
if ($analisesmontada) {
    shell::mount('analises', [
        'section' => menu::SECTION_ANALISES,
        'sesskey' => sesskey(),
        'apiUrl' => (new \moodle_url('/local/gestaoacademica/ajax/api.php'))->out(false),
        'textoVazio' => get_string('empty_' . menu::SECTION_ANALISES, 'local_gestaoacademica'),
    ]);
}

global $OUTPUT;
echo $OUTPUT->header();
echo page::home_heading();

echo '<div class="sys-grade">';
foreach (menu::sections() as $section) {
    // Seção sem permissão não vira cartão: o menu principal já a esconde.
    $liberada = $section === menu::SECTION_CAIXAS
        || ($section === menu::SECTION_ANALISES && $podeanalisar)
        || ($section === menu::SECTION_ARQUIVO && $podearquivar);
    if (!$podever && !$liberada) {
        continue;
    }
    $rotulo = menu::label($section);
    echo '<section class="sys-card"><div class="sys-card-body">'
        . '<h2 class="sys-card-title">' . s($rotulo) . '</h2>'
        . '<p class="sys-card-texto">' . s(menu::description($section)) . '</p>';
    if ($section === menu::SECTION_ANALISES && $analisesmontada) {
        // Cartão de Análise: o tile do app abre o drawer, sem trocar de página.
        echo shell::open_panel('svelte-app', ['data-section' => $section]);
    } else {
        // Demais cartões: o mesmo tile quadrado com rótulo usado nas seções.
        echo page::home_shortcut($section);
    }
    echo '</div></section>';
}
echo '</div>';

echo $OUTPUT->footer();
