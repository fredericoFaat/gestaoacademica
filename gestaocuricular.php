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
 * Seção Gestão curricular da gestão acadêmica.
 *
 * A chave interna continua `gestaopedagogica` (bundle, strings e configuração);
 * a página exposta na URL é esta, `gestaocuricular.php` (AGENTS.md §4).
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use local_gestaoacademica\local\menu;
use local_gestaoacademica\local\page;
use local_gestaoacademica\local\shell;

$section = menu::SECTION_GESTAOPEDAGOGICA;
page::set_up($section);

$config = [
    'section' => $section,
    'sesskey' => sesskey(),
    'apiUrl' => (new \moodle_url('/local/gestaoacademica/ajax/api.php'))->out(false),
    // Análise do documento da unidade curricular (tela Arquivo): só lê o arquivo.
    'arquivoUrl' => (new \moodle_url('/local/gestaoacademica/ajax/arquivo.php'))->out(false),
    'textoVazio' => get_string('empty_' . $section, 'local_gestaoacademica'),
];
if (shell::is_built('gestaopedagogica')) {
    shell::require_css('gestaopedagogica');
    shell::mount('gestaopedagogica', $config);
}

global $OUTPUT;
echo $OUTPUT->header();
echo page::heading($section);
echo shell::open_panel('svelte-app', ['data-section' => $section]);
echo $OUTPUT->footer();
