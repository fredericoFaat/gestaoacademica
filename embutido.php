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
 * Novo diário de instrução / nova lista de presença / plano de aprendizagem
 * embutidos (layout `embedded`).
 *
 * Aberta em um iframe pelo formato de curso Moderno:
 * - no modal sobre a programação (`embutido.php?fluxo=diario|listapresenca&eventoid=N`):
 *   mostra só o card do serviço do bundle da Gestão, com o evento já escolhido na
 *   matriz, sem o menu de seções. As regras do evento (designação, subturma, prazo)
 *   continuam no próprio formulário;
 * - no botão "Editar plano de aprendizagem" da página do curso
 *   (`embutido.php?fluxo=plano&unidadeid=N`): o Plano de aprendizagem já na unidade
 *   didática do curso, no modo Edição (sem edição na unidade, vale a Visualização).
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
if (!in_array($fluxo, ['diario', 'listapresenca', 'plano'], true)) {
    throw new \moodle_exception('invalidparameter', 'debug');
}
$eventoid = optional_param('eventoid', 0, PARAM_INT);
$unidadeid = optional_param('unidadeid', 0, PARAM_INT);

$section = menu::SECTION_GESTAO;
page::set_up($section);
$PAGE->set_url(new \moodle_url('/local/gestaoacademica/embutido.php', ['fluxo' => $fluxo, 'eventoid' => $eventoid,
    'unidadeid' => $unidadeid]));
$PAGE->set_pagelayout('embedded');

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
