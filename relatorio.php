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
use local_gestaoacademica\local\servicos\autorizacoes;
use local_gestaoacademica\local\page;
use local_gestaoacademica\local\shell;

$section = menu::SECTION_RELATORIOS;
page::set_up($section);

// A sidebar do Relatório é montada pela matriz de Autorizações (§15): cada
// perfil do usuário libera as suas chaves, e quem acumula perfis vê a soma delas.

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
    'relatorioMensalUrl' => (new \moodle_url('/local/gestaoacademica/relatorio_mensal.php'))->out(false),
    // A página abre também para quem só tem tarefa de análise/arquivamento: os
    // relatórios de leitura (e o Dashboard) exigem view, e o grupo da tarefa
    // aparece sozinho para quem não a tem (§15).
    // Todo usuário logado vê ao menos dois relatórios (Histórico acadêmico
    // discente e Explorador de formação), então o painel sempre aparece (§15).
    'podeVer' => true,
    // Parecer do perfil cognitivo e calibração da TRI: a escrita é
    // a gestão do plugin, sem papel nem capability própria. O gestor inclui o
    // administrador do site (§15), que tem acesso a todo o plugin.
    'podeGerir' => capabilities::is_gestor(),
    // Card do perfil de acesso (§15): mostra todos os perfis do usuário.
    'perfisAcesso' => autorizacoes::perfis_do_usuario(),
    'podeAnalisar' => capabilities::can_view() || capabilities::can_analyse(),
    'podeArquivar' => capabilities::can_view() || capabilities::can_archive(),
    // Autorizações (§15): itens da sidebar liberados para o perfil do usuário.
    'autorizacoes' => [
        'perfil' => autorizacoes::perfil_do_usuario(),
        'perfis' => autorizacoes::perfis_do_usuario(),
        'chaves' => autorizacoes::do_usuario(),
    ],
];
// Sem o parâmetro a página abre no Dashboard; com ele, o app já entra no
// Relatório detalhado, na modalidade pedida. Se o item não estiver liberado
// para os perfis do usuário, o app cai no primeiro item permitido (§15).
if (in_array($modoconfigurado, $modos, true)) {
    $config['modoInicial'] = $modoconfigurado;
}
if (shell::is_built('relatorios')) {
    shell::require_css('relatorios');
    shell::mount('relatorios', $config);
}

global $OUTPUT;
echo $OUTPUT->header();
// Sem a faixa do título "Relatório": a página abre direto no menu de seções.
echo page::section_menu($section);
echo shell::open_panel('svelte-app', ['data-section' => $section]);
echo $OUTPUT->footer();
