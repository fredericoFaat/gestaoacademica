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
 * Seção Relatório da gestão acadêmica.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use local_gestaoacademica\local\menu;
use local_gestaoacademica\local\page;
use local_gestaoacademica\local\shell;

$section = menu::SECTION_RELATORIOS;
page::set_up($section);

// O Dashboard aponta para o relatório de cada modalidade com ?modo=...: a
// lista abaixo é a única fonte aceita, para o parâmetro não abrir outra tela.
$modos = ['enquete', 'informe', 'lista_presenca', 'publicacao', 'programacao', 'curso'];
$modoconfigurado = optional_param('modo', '', PARAM_ALPHAEXT);

// CSS e bundle precisam ser registrados antes de $OUTPUT->header().
$config = [
    'section' => $section,
    'sesskey' => sesskey(),
    'apiUrl' => (new \moodle_url('/local/gestaoacademica/ajax/api.php'))->out(false),
    'textoVazio' => get_string('empty_' . $section, 'local_gestaoacademica'),
    // Card do Dashboard: a página é a mesma, então os atalhos dele voltam para
    // cá com ?modo=... e o Relatório abre a modalidade pedida.
    'relatoriosUrl' => menu::url($section)->out(false),
];
// Sem o parâmetro a página segue abrindo na grade de cartões; com ele, o app
// já entra na modalidade pedida.
if (in_array($modoconfigurado, $modos, true)) {
    $config['modoInicial'] = $modoconfigurado;
}
if (shell::is_built('relatorios')) {
    shell::require_css('relatorios');
    shell::mount('relatorios', $config);
}

global $OUTPUT;
echo $OUTPUT->header();
echo page::heading($section);
echo shell::open_panel('svelte-app', ['data-section' => $section]);
echo $OUTPUT->footer();
