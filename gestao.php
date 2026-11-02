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
 * Seção Gestão da gestão acadêmica.
 *
 * Um único drawer reúne os serviços (enquete, informe, programação, aviso
 * e lista de presença), os cadastros, os itens avaliativos/neuroaprendizagem e
 * a gestão curricular (unidades, currículo e cursos) — AGENTS.md §1.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use local_gestaoacademica\local\capabilities;
use local_gestaoacademica\local\menu;
use local_gestaoacademica\local\page;
use local_gestaoacademica\local\servicos\docencias;
use local_gestaoacademica\local\shell;

$section = menu::SECTION_GESTAO;
page::set_up($section);

// Perfil de acesso da home: gestor (administrador ou gerente), docente (docência
// em vigor em alguma unidade didática) ou usuário comum. O mesmo cálculo define
// os atalhos liberados (§15).
$gestor = capabilities::is_gestor();
$temdocencia = (bool) docencias::unidades_em_vigor((int) $USER->id);

$config = [
    'section' => $section,
    'sesskey' => sesskey(),
    'apiUrl' => (new \moodle_url('/local/gestaoacademica/ajax/api.php'))->out(false),
    // Análise do documento da unidade didática (seção Arquivo): só lê o arquivo.
    'arquivoUrl' => (new \moodle_url('/local/gestaoacademica/ajax/arquivo.php'))->out(false),
    'textoVazio' => get_string('empty_' . $section, 'local_gestaoacademica'),
    // Itens avaliativos e neuroaprendizagem: sem manage a tela mostra a
    // classificação atual, sem editar as relações.
    'podeGerir' => capabilities::can_manage(),
    // Sem view a tela mostra só a seção Acesso dos seis fluxos de envio (§15).
    'podeVer' => capabilities::can_view(),
    // Gestão restrita (§15): sem manage a home mostra só os serviços do Acesso —
    // os três de quem tem docência em vigor em alguma unidade didática (informe,
    // lista de presença e diário de instrução) ou só o informe. Lista vazia =
    // gestão completa, para o manager.
    'acessosGestao' => $gestor ? [] : ($temdocencia
        ? ['informe', 'listapresenca', 'diario']
        : ['informe']),
    // Resumo exibido no topo da home da Gestão (§6).
    'perfilAcesso' => $gestor ? 'gestor' : ($temdocencia ? 'docente' : 'comum'),
];
if (shell::is_built('gestao')) {
    shell::require_css('gestao');
    shell::mount('gestao', $config);
}

global $OUTPUT;
echo $OUTPUT->header();
echo page::heading($section);
echo page::section_menu($section);
echo shell::open_panel('svelte-app', ['data-section' => $section]);
echo $OUTPUT->footer();
