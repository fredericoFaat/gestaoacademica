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
 * Um único drawer reúne os serviços (formulário, programação, aviso
 * e lista de presença), os cadastros, os itens avaliativos/neuroaprendizagem e
 * a gestão curricular (unidades, currículo e cursos) — AGENTS.md §1.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use local_gestaoacademica\local\auditoria;
use local_gestaoacademica\local\capabilities;
use local_gestaoacademica\local\menu;
use local_gestaoacademica\local\page;
use local_gestaoacademica\local\servicos\autorizacoes;
use local_gestaoacademica\local\shell;

$section = menu::SECTION_GESTAO;
page::set_up($section);

// Perfil de acesso da home: gestor (administrador ou gerente), docente (designação
// vigente com a ocupação Docente), técnico acadêmico (ocupação Técnico acadêmico)
// e discente (turma cadastrada e vinculada a um curso). O mesmo cálculo define os
// atalhos liberados (§15).
$gestor = capabilities::is_gestor();
$podevercapability = capabilities::can_view();
// A matriz de Autorizações é a decisão da gestão sobre o que cada perfil vê. Sem
// view o usuário entra na Gestão restrita, mas com os serviços que a matriz
// liberou — e, se ela liberar um cadastro/currículo, a home abre completa.
$chavesautorizadas = autorizacoes::do_usuario();
$fluxosacesso = ['informe', 'publicacao', 'programacao', 'listapresenca', 'diario', 'rotina', 'plano'];
$somenteacesso = !array_filter($chavesautorizadas, static fn(string $chave): bool =>
    !in_array($chave, $fluxosacesso, true)
    && !str_starts_with($chave, 'rel_') && !str_starts_with($chave, 'cx_'));

// Link direto para um novo diário de instrução ou uma nova lista de presença no
// evento da programação (`?abrir=diario|listapresenca&eventoid=N`, usado pelo
// formato de curso Moderno): a tela abre o atalho com o evento já escolhido na
// matriz, se o perfil alcançar o serviço.
$abrir = null;
$abrirfluxo = optional_param('abrir', '', PARAM_ALPHA);
$abrireventoid = optional_param('eventoid', 0, PARAM_INT);
if (in_array($abrirfluxo, ['diario', 'listapresenca'], true) && $abrireventoid > 0) {
    $abrir = \local_gestaoacademica\local\servicos\programacao::evento_da_programacao($abrireventoid);
    if ($abrir !== null) {
        $abrir['fluxo'] = $abrirfluxo;
    }
}
// Atalho do diário de aprendizagem para o serviço que monta o plano
// (`?abrir=plano&unidadeid=N`): abre o Cronograma de aprendizagem já na unidade. Com
// `eventoids=1,2` (atalho da Programação), a Edição abre no dia desses eventos,
// já marcados.
$abrirunidade = optional_param('unidadeid', 0, PARAM_INT);
if ($abrirfluxo === 'plano' && $abrirunidade > 0) {
    $abrireventos = array_values(array_filter(array_map('intval',
        explode(',', optional_param('eventoids', '', PARAM_SEQUENCE)))));
    $abrir = ['fluxo' => 'plano', 'unidadeid' => $abrirunidade, 'eventoids' => $abrireventos];
}

// Explorador de competências já filtrado (`?abrir=explorador&curso=N&curriculos=..&unidade=N
// &competencias=..`, botão do Cronograma de aprendizagem): os ids só pré-marcam os filtros
// da tela; a leitura do grafo continua com a guarda do Explorador (`rel_explorador`).
if ($abrirfluxo === 'explorador') {
    $ids = static fn(string $nome): array => array_values(array_filter(array_map('intval',
        explode(',', optional_param($nome, '', PARAM_SEQUENCE))), static fn(int $id): bool => $id > 0));
    $abrir = ['fluxo' => 'explorador', 'filtros' => [
        'curso' => $ids('curso'),
        'curriculo' => $ids('curriculos'),
        'unidade' => [$abrirunidade > 0 ? $abrirunidade : 0],
        'competencia' => $ids('competencias'),
    ]];
}

$config = [
    'section' => $section,
    'userid' => (int) $USER->id,
    'abrir' => $abrir,
    'sesskey' => sesskey(),
    'apiUrl' => (new \moodle_url('/local/gestaoacademica/ajax/api.php'))->out(false),
    // Análise do documento da unidade didática (seção Arquivo): só lê o arquivo.
    'arquivoUrl' => (new \moodle_url('/local/gestaoacademica/ajax/arquivo.php'))->out(false),
    'livroUrl' => (new \moodle_url('/local/gestaoacademica/ajax/livro.php'))->out(false),
    'textoVazio' => get_string('empty_' . $section, 'local_gestaoacademica'),
    // Itens avaliativos e neuroaprendizagem: sem manage a tela mostra a
    // classificação atual, sem editar as relações.
    'podeGerir' => capabilities::can_manage(),
    // Programação: gestor ou técnico acadêmico com designação em vigor veem as
    // programações cadastradas e o upload em massa (§15).
    'podeGerirProgramacao' => \local_gestaoacademica\local\servicos\programacao::pode_gerir(),
    // Enquete e aviso: gestor ou técnico acadêmico com o botão liberado na matriz
    // veem os cadastrados e o upload em massa (editar e excluir seguem com manage).
    'podeGerirPublicacao' => autorizacoes::gere_servico('publicacao'),
    'podeGerirInforme' => autorizacoes::gere_servico('informe'),
    // GA-09: o aviso de cadeia quebrada sai do último resultado gravado pela tarefa
    // agendada (ou pelo CLI). Validar aqui varreria a trilha a cada carga da página.
    'auditoria' => capabilities::can_manage() ? auditoria::ultima_validacao() : null,
    // Sem view a tela mostra só a seção Acesso — nos fluxos que a matriz liberou.
    // Com um cadastro/currículo liberado na matriz, a home abre completa e cada
    // atalho continua filtrado por `podeFluxo()` (§15).
    'podeVer' => $podevercapability || !$somenteacesso,
    // Gestão restrita (§15): sem manage a home mostra só os serviços do Acesso —
    // os três de quem tem designação em vigor em alguma unidade didática (informe,
    // lista de presença e diário de instrução) ou só o informe. Lista vazia =
    // gestão completa, para o manager.
    'acessosGestao' => ($gestor || $podevercapability || !$somenteacesso)
        ? []
        : array_values(array_intersect($fluxosacesso, $chavesautorizadas)),
    // Resumo exibido no topo da home da Gestão (§6).
    // Perfis do usuário: um mesmo usuário pode acumular perfis (docente e
    // técnico acadêmico, por exemplo) e a home mostra todos (§15).
    'perfilAcesso' => autorizacoes::perfil_do_usuario(),
    'perfisAcesso' => autorizacoes::perfis_do_usuario(),
    // Autorizações: matriz de visibilidade dos botões por perfil. A home esconde o
    // atalho que o perfil do usuário não tem liberado (o App lê `chaves`).
    // Explorador de competências (Gestão curricular): o atalho e o botão "Abrir no
    // Explorador de competências" do Cronograma só para quem lê o Explorador (perfil que
    // não seja só discente + chave `rel_explorador`); vazio esconde os dois.
    // Relatório de curso (Gestão curricular, abaixo de Curso): gestão ou `rel_curso`.
    'podeRelatorioCurso' => \local_gestaoacademica\local\api\roteador::le_relatorio_curso(),
    // Perfil discente (Gestão curricular, abaixo do Explorador): quem lê o relatório (`rel_neuro`).
    'podePerfilDiscente' => \local_gestaoacademica\local\api\roteador::le_perfil_discente(),
    'exploradorUrl' => capabilities::pode_relatorios() && autorizacoes::pode('rel_explorador')
        ? menu::url(menu::SECTION_GESTAO)->out(false) : '',
    'autorizacoes' => [
        'perfil' => autorizacoes::perfil_do_usuario(),
        'perfis' => autorizacoes::perfis_do_usuario(),
        'chaves' => autorizacoes::do_usuario(),
    ],
];
if (shell::is_built('gestao')) {
    shell::require_css('gestao');
    shell::mount('gestao', $config);
}

global $OUTPUT;
echo $OUTPUT->header();
// Sem a faixa do título "Gestão": a página abre direto no menu de seções.
echo page::section_menu($section);
echo shell::open_panel('svelte-app', ['data-section' => $section]);
echo $OUTPUT->footer();
