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

use local_gestaoacademica\local\capabilities;
use local_gestaoacademica\local\menu;
use local_gestaoacademica\local\page;
use local_gestaoacademica\local\shell;

$section = menu::SECTION_RELATORIOS;
page::set_up($section);

// Três perfis de acesso no Relatório (§15): gestor (administrador ou gerente)
// vê tudo, docente com docência em vigor vê os relatórios por estudante e o
// usuário comum vê só o Histórico acadêmico discente e o Explorador de formação.
$gestor = capabilities::is_gestor();
$temdocencia = capabilities::has_docencia();

// O Dashboard aponta para o relatório de cada modalidade com ?modo=...: a
// lista abaixo é a única fonte aceita, para o parâmetro não abrir outra tela.
$modos = ['enquete', 'informe', 'lista_presenca', 'diario', 'publicacao', 'programacao', 'curso'];
$modoconfigurado = optional_param('modo', '', PARAM_ALPHAEXT);

// CSS e bundle precisam ser registrados antes de $OUTPUT->header().
$config = [
    'section' => $section,
    'sesskey' => sesskey(),
    'apiUrl' => (new \moodle_url('/local/gestaoacademica/ajax/api.php'))->out(false),
    'textoVazio' => get_string('empty_' . $section, 'local_gestaoacademica'),
    // Card do Dashboard: os atalhos dele abrem o relatório no próprio painel;
    // a URL fica como link direto para a página do Relatório.
    'relatoriosUrl' => menu::url($section)->out(false),
    // A página abre também para quem só tem tarefa de análise/arquivamento: os
    // relatórios de leitura (e o Dashboard) exigem view, e o grupo da tarefa
    // aparece sozinho para quem não a tem (§15).
    // Todo usuário logado vê ao menos dois relatórios (Histórico acadêmico
    // discente e Explorador de formação), então o painel sempre aparece (§15).
    'podeVer' => true,
    // Parecer do relatório de neuroaprendizagem: a escrita é a capability de
    // gestão do plugin, sem papel nem capability própria (§15).
    'podeGerir' => capabilities::can_manage(),
    'podeAnalisar' => capabilities::can_view() || capabilities::can_analyse(),
    'podeArquivar' => capabilities::can_view() || capabilities::can_archive(),
    // Docente com unidade didática em vigor: o Relatório abre só nos relatórios
    // por estudante (Histórico acadêmico discente, Diagnóstico discente,
    // Explorador de formação, Relatório de questionários e Relatório de
    // neuroaprendizagem), sem Dashboard, modalidades, TRI, Análise e Arquivo.
    // O manager (administrador ou gerente do Moodle) tem acesso a todo o plugin.
    'somenteDocente' => !$gestor && $temdocencia,
    // Usuário comum (sem gestão e sem docência em vigor): só o Histórico
    // acadêmico discente e o Explorador de formação.
    'somenteComum' => !$gestor && !$temdocencia,
];
// Sem o parâmetro a página abre no Dashboard; com ele, o app já entra no
// Relatório detalhado, na modalidade pedida. O docente ignora o parâmetro: a
// visão dele é sempre a dos relatórios por estudante.
if (!$config['somenteDocente'] && !$config['somenteComum'] && in_array($modoconfigurado, $modos, true)) {
    $config['modoInicial'] = $modoconfigurado;
}
if (shell::is_built('relatorios')) {
    shell::require_css('relatorios');
    shell::mount('relatorios', $config);
}

global $OUTPUT;
echo $OUTPUT->header();
echo page::heading($section);
echo page::section_menu($section);
echo shell::open_panel('svelte-app', ['data-section' => $section]);
echo $OUTPUT->footer();
