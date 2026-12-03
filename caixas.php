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
 * Seção Caixas da gestão acadêmica.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use local_gestaoacademica\local\capabilities;
use local_gestaoacademica\local\menu;
use local_gestaoacademica\local\page;
use local_gestaoacademica\local\servicos\alertas_unidades;
use local_gestaoacademica\local\servicos\autorizacoes;
use local_gestaoacademica\local\servicos\caixas_disposicao;
use local_gestaoacademica\local\shell;

$section = menu::SECTION_CAIXAS;
page::set_up($section);

// `embutido=1`: aberta em um iframe pelo formato de curso Gestão Acadêmica (modal das Caixas na
// página do curso): layout `embedded`, sem o menu de seções.
$embutido = optional_param('embutido', 0, PARAM_BOOL);
if ($embutido) {
    $PAGE->set_url(new \moodle_url('/local/gestaoacademica/caixas.php', ['embutido' => 1]));
    $PAGE->set_pagelayout('embedded');
}

// CSS e bundle precisam ser registrados antes de $OUTPUT->header().
// Analisar e Arquivar não navegam mais para as seções Análise e Arquivo: a
// própria Caixa monta o app da seção no registro da linha, então não há URL
// de destino na configuração.
$config = [
    'section' => $section,
    'sesskey' => sesskey(),
    'apiUrl' => (new \moodle_url('/local/gestaoacademica/ajax/api.php'))->out(false),
    'textoVazio' => get_string('empty_' . $section, 'local_gestaoacademica'),
    // Detalhes (histórico do fluxo) e o detalhe dos apps de Análise/Arquivo
    // montados aqui são da gestão (§12/§15): sem manage o botão não aparece.
    'podeGerir' => capabilities::can_manage(),
    // Disposição salva dos cards (quantidade de caixas e filtros): a primeira
    // renderização já sai nela; `null` quando o usuário nunca salvou.
    'disposicaoCaixas' => caixas_disposicao::ler((int) $USER->id),
    // Card do perfil de acesso (§15): mostra todos os perfis do usuário.
    'perfisAcesso' => autorizacoes::perfis_do_usuario(),
    // Card de Alertas (veio do Dashboard do Relatório): a leitura é a do
    // `dashboard_resumo`, então só aparece para quem essa operação libera.
    'podeAlertas' => capabilities::can_view() || autorizacoes::permite_operacao('dashboard_resumo'),
    // Alerta "unidade didática perto do fim" (5 últimos eventos): Gestor, Gestor
    // acadêmico, Pedagogo, Psicopedagogo, Técnico acadêmico e o Docente da unidade.
    'podeAlertasUnidades' => alertas_unidades::pode_ver((int) $USER->id),
    // Autorizações (§15): botões da linha liberados para o perfil do usuário.
    'autorizacoes' => [
        'perfil' => autorizacoes::perfil_do_usuario(),
        'perfis' => autorizacoes::perfis_do_usuario(),
        'chaves' => autorizacoes::do_usuario(),
    ],
];
if (shell::is_built('caixas')) {
    shell::require_css('caixas');
    shell::mount('caixas', $config);
}

global $OUTPUT;
echo $OUTPUT->header();
// Sem a faixa do título "Caixas": a página abre direto no menu de seções.
if (!$embutido) {
    echo page::section_menu($section);
}
echo shell::open_panel('svelte-app', ['data-section' => $section] + ($embutido ? ['data-embutido' => 'caixas'] : []));
echo $OUTPUT->footer();
