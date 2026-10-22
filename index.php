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

page::set_up_home();

global $OUTPUT;
echo $OUTPUT->header();
echo page::home_heading();

echo '<div class="sys-grade">';
foreach (menu::sections() as $section) {
    $url = menu::url($section)->out(false);
    $rotulo = menu::label($section);
    echo '<section class="sys-card"><div class="sys-card-body">'
        . '<h2 class="sys-card-title">' . s($rotulo) . '</h2>'
        . '<p class="sys-card-texto">' . s(menu::description($section)) . '</p>'
        . '<div class="sys-card-atalho"><a class="sys-btn sys-btn-quadrado" href="' . s($url)
        . '" aria-label="' . s(get_string('abrir_secao', 'local_gestaoacademica', $rotulo)) . '">'
        . '<span aria-hidden="true">&rarr;</span></a></div>'
        . '</div></section>';
}
echo '</div>';

echo $OUTPUT->footer();
