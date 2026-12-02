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
 * Novo diário de instrução / nova lista de presença / cronograma de aprendizagem
 * embutidos (layout `embedded`).
 *
 * Aberta em um iframe pelo formato de curso Moderno:
 * - no modal sobre a programação (`embutido.php?fluxo=diario|listapresenca&eventoid=N`):
 *   mostra só o card do serviço do bundle da Gestão, com o evento já escolhido na
 *   matriz, sem o menu de seções. As regras do evento (designação, subturma, prazo)
 *   continuam no próprio formulário;
 * - nos botões "Editar cronograma de aprendizagem" (quem edita o curso) e "Plano de
 *   aprendizagem" (discente) da página do curso (`embutido.php?fluxo=plano&unidadeid=N`):
 *   o Cronograma de aprendizagem já na unidade didática do curso, no modo Edição (sem edição
 *   na unidade, vale a Visualização; o discente sempre vê o próprio plano);
 * - no botão "Novo diário de rotina" do dia de instruções do Cronograma de aprendizagem
 *   (`embutido.php?fluxo=rotina&eventoid=N`): o diário de rotina já no curso
 *   acadêmico da agenda do evento e com o dia marcado na matriz;
 * - no botão "Perfil discente" da página do curso (`embutido.php?fluxo=perfil&courseid=N`):
 *   só a Visão geral do Perfil discente (bundle de relatórios), somente leitura — só
 *   para quem lê esse relatório, que escolhe entre os discentes matriculados no curso; o
 *   discente não vê o perfil discente (nem o próprio).
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use local_gestaoacademica\local\capabilities;
use local_gestaoacademica\local\menu;
use local_gestaoacademica\local\page;
use local_gestaoacademica\local\servicos\autorizacoes;
use local_gestaoacademica\local\servicos\programacao;
use local_gestaoacademica\local\shell;

$fluxo = required_param('fluxo', PARAM_ALPHA);
if (!in_array($fluxo, ['diario', 'listapresenca', 'plano', 'perfil', 'curriculo', 'rotina'], true)) {
    throw new \moodle_exception('invalidparameter', 'debug');
}
$eventoid = optional_param('eventoid', 0, PARAM_INT);
$unidadeid = optional_param('unidadeid', 0, PARAM_INT);
$courseid = optional_param('courseid', 0, PARAM_INT);

$section = menu::SECTION_GESTAO;
page::set_up($section);
$PAGE->set_url(new \moodle_url('/local/gestaoacademica/embutido.php', ['fluxo' => $fluxo, 'eventoid' => $eventoid,
    'unidadeid' => $unidadeid, 'courseid' => $courseid]));
$PAGE->set_pagelayout('embedded');

// Visão geral do perfil discente: bundle de relatórios, só a aba Visão geral.
if ($fluxo === 'perfil') {
    // Só quem lê o relatório Perfil discente; o discente não vê o perfil (nem o próprio).
    $lerelatorio = \local_gestaoacademica\local\api\roteador::le_perfil_discente();
    $config = [
        'section' => $section,
        'embutido' => 'perfil',
        'permitido' => $lerelatorio,
        // Quem lê o relatório escolhe entre os matriculados no curso.
        'courseid' => $lerelatorio ? $courseid : 0,
        'sesskey' => sesskey(),
        'apiUrl' => (new \moodle_url('/local/gestaoacademica/ajax/api.php'))->out(false),
    ];
    if (shell::is_built('relatorios')) {
        shell::require_css('relatorios');
        shell::mount('relatorios', $config);
    }
    echo $OUTPUT->header();
    echo shell::open_panel('svelte-app', ['data-section' => $section, 'data-embutido' => $fluxo]);
    echo $OUTPUT->footer();
    exit;
}

if ($fluxo === 'curriculo') {
    $contexto = $courseid > 0 ? \context_course::instance($courseid, IGNORE_MISSING) : null;
    // Só quem lê o relatório de curso (gestão ou `rel_curso`); o discente não vê as
    // informações do curso. Acesso ao curso: matrícula ativa ou moodle/course:view.
    $permitidocurriculo = $contexto && \local_gestaoacademica\local\api\roteador::le_relatorio_curso()
        && can_access_course(get_course($courseid), null, '', true);
    $config = [
        'section' => $section,
        'embutido' => 'curriculo',
        'permitido' => (bool) $permitidocurriculo,
        'courseid' => $courseid,
        'sesskey' => sesskey(),
        'apiUrl' => (new \moodle_url('/local/gestaoacademica/ajax/api.php'))->out(false),
    ];
    if (shell::is_built('relatorios')) {
        shell::require_css('relatorios');
        shell::mount('relatorios', $config);
    }
    echo $OUTPUT->header();
    echo shell::open_panel('svelte-app', ['data-section' => $section, 'data-embutido' => $fluxo]);
    echo $OUTPUT->footer();
    exit;
}

// O mesmo corte do atalho da Gestão: perfil no plugin e o botão liberado na
// matriz de Autorizações (§15).
$chavesautorizadas = autorizacoes::do_usuario();
$permitido = capabilities::tem_perfil() && in_array($fluxo, $chavesautorizadas, true);
// Detalhe da metodologia no diário: o mesmo `podeVer` de gestao.php.
$fluxosacesso = ['enquete', 'informe', 'publicacao', 'programacao', 'listapresenca', 'diario', 'rotina', 'plano'];
$somenteacesso = !array_filter($chavesautorizadas, static fn(string $chave): bool =>
    !in_array($chave, $fluxosacesso, true)
    && !str_starts_with($chave, 'rel_') && !str_starts_with($chave, 'cx_'));

$config = [
    'section' => $section,
    'embutido' => $fluxo,
    'permitido' => $permitido,
    'abrir' => !$permitido ? null : ($fluxo === 'plano'
        ? ['fluxo' => 'plano', 'unidadeid' => $unidadeid]
        : programacao::evento_da_programacao($eventoid)),
    'sesskey' => sesskey(),
    'apiUrl' => (new \moodle_url('/local/gestaoacademica/ajax/api.php'))->out(false),
    'podeVer' => capabilities::can_view() || !$somenteacesso,
    'perfilAcesso' => autorizacoes::perfil_do_usuario(),
    'perfisAcesso' => autorizacoes::perfis_do_usuario(),
    // Explorador de competências (Gestão curricular): o atalho e o botão "Abrir no
    // Explorador de competências" do Cronograma só para quem lê o Explorador (perfil que
    // não seja só discente + chave `rel_explorador`); vazio esconde os dois.
    'exploradorUrl' => capabilities::pode_relatorios() && autorizacoes::pode('rel_explorador')
        ? menu::url(menu::SECTION_GESTAO)->out(false) : '',
    'autorizacoes' => [
        'perfil' => autorizacoes::perfil_do_usuario(),
        'perfis' => autorizacoes::perfis_do_usuario(),
        'chaves' => $chavesautorizadas,
    ],
];
if (shell::is_built('gestao')) {
    shell::require_css('gestao');
    shell::mount('gestao', $config);
}

echo $OUTPUT->header();
echo shell::open_panel('svelte-app', ['data-section' => $section, 'data-embutido' => $fluxo]);
echo $OUTPUT->footer();
