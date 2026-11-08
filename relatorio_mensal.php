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

/**
 * Relatório mensal consolidado da Gestão Acadêmica (prévia HTML e PDF).
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use local_gestaoacademica\local\capabilities;
use local_gestaoacademica\local\servicos\dashboard;

require_login();
$context = context_system::instance();
capabilities::require_view();

$agora = usergetdate(time());
$mespadrao = $agora['mon'] - 1;
$anopadrao = $agora['year'];
if ($mespadrao < 1) {
    $mespadrao = 12;
    $anopadrao--;
}
$ano = optional_param('ano', $anopadrao, PARAM_INT);
$mes = optional_param('mes', $mespadrao, PARAM_INT);
$gerarpdf = optional_param('pdf', 0, PARAM_BOOL);

if ($ano < 2000 || $ano > (int) userdate(time(), '%Y') + 1 || $mes < 1 || $mes > 12) {
    throw new moodle_exception('invalidparameter');
}

$inicio = make_timestamp($ano, $mes, 1, 0, 0, 0);
if ($mes === 12) {
    $proximoinicio = make_timestamp($ano + 1, 1, 1, 0, 0, 0);
} else {
    $proximoinicio = make_timestamp($ano, $mes + 1, 1, 0, 0, 0);
}
$fim = $proximoinicio - 1;
$mesanterior = $mes - 1;
$anoanterior = $ano;
if ($mesanterior < 1) {
    $mesanterior = 12;
    $anoanterior--;
}
$inicioanterior = make_timestamp($anoanterior, $mesanterior, 1, 0, 0, 0);
$fimanterior = $inicio - 1;

$atual = dashboard::resumo(0, $inicio, $fim);
$anterior = dashboard::resumo(0, $inicioanterior, $fimanterior);

$rotulos = [
    'enquetes' => 'Enquetes criadas',
    'informes' => 'Informes criados',
    'avisos' => 'Avisos publicados/cadastrados',
    'listas' => 'Listas de presença',
    'diarios' => 'Diários de instrução',
    'programacoes' => 'Programações cadastradas',
];

$formatar = static function($valor): string {
    return number_format((float)$valor, 0, ',', '.');
};
$variacao = static function(int $atual, int $anterior): string {
    if ($anterior === 0) {
        return $atual === 0 ? '—' : 'Novo';
    }
    $percentual = (($atual - $anterior) / $anterior) * 100;
    $sinal = $percentual > 0 ? '+' : '';
    return $sinal . number_format($percentual, 1, ',', '.') . '%';
};
$nomeperiodo = userdate($inicio, get_string('strftimemonthyear'));
$nomeanterior = userdate($inicioanterior, get_string('strftimemonthyear'));
$geradoem = userdate(time(), get_string('strftimedatetime'));
$nomeusuario = fullname($USER);

$linhasvolume = '';
foreach ($rotulos as $chave => $rotulo) {
    $permitido = !empty($atual['areasDisponiveis'][$chave]);
    $valoratual = (int)($atual['volumePeriodo'][$chave] ?? 0);
    $valoranterior = (int)($anterior['volumePeriodo'][$chave] ?? 0);
    $linhasvolume .= '<tr><td>' . s($rotulo) . '</td><td align="right">'
        . ($permitido ? $formatar($valoratual) : 'Sem acesso') . '</td><td align="right">'
        . ($permitido ? $formatar($valoranterior) : 'Sem acesso') . '</td><td align="right">'
        . ($permitido ? s($variacao($valoratual, $valoranterior)) : '—') . '</td></tr>';
}

$integracao = $atual['integracaoProgramacaoDiario'];
$integracaoanterior = $anterior['integracaoProgramacaoDiario'];
$integracaohtml = '';
if ($integracao !== null) {
    $integracaohtml = '<table cellpadding="5" border="1"><tr><th>Indicador</th><th>Mês selecionado</th><th>Mês anterior</th></tr>'
        . '<tr><td>Eventos programados</td><td align="right">' . $formatar($integracao['eventostotais'])
        . '</td><td align="right">' . $formatar($integracaoanterior['eventostotais'] ?? 0) . '</td></tr>'
        . '<tr><td>Eventos com vínculo em diário</td><td align="right">' . $formatar($integracao['eventosvinculados'])
        . '</td><td align="right">' . $formatar($integracaoanterior['eventosvinculados'] ?? 0) . '</td></tr>'
        . '<tr><td>Eventos sem vínculo localizado</td><td align="right">' . $formatar($integracao['eventossemvinculo'])
        . '</td><td align="right">' . $formatar($integracaoanterior['eventossemvinculo'] ?? 0) . '</td></tr>'
        . '<tr><td>Diários distintos associados</td><td align="right">' . $formatar($integracao['diariosvinculados'])
        . '</td><td align="right">' . $formatar($integracaoanterior['diariosvinculados'] ?? 0) . '</td></tr>'
        . '<tr><td><strong>Cobertura de vínculo</strong></td><td align="right"><strong>'
        . number_format((float)$integracao['percentualvinculado'], 1, ',', '.') . '%</strong></td><td align="right"><strong>'
        . number_format((float)($integracaoanterior['percentualvinculado'] ?? 0), 1, ',', '.') . '%</strong></td></tr></table>';
} else {
    $integracaohtml = '<p>Indicador não disponível: o usuário precisa ter autorização simultânea para consultar Programação e Diário.</p>';
}

$presenca = $atual['presenca'];
$presencaanterior = $anterior['presenca'];
$temacessopresenca = !empty($atual['areasDisponiveis']['listas']);
$taxaatual = (int)$presenca['total'] > 0 ? ($presenca['presentes'] / $presenca['total']) * 100 : null;
$taxaanterior = (int)$presencaanterior['total'] > 0
    ? ($presencaanterior['presentes'] / $presencaanterior['total']) * 100 : null;

$linhasgargalo = '';
foreach (array_slice($atual['gargalos'], 0, 6) as $gargalo) {
    $linhasgargalo .= '<tr><td>' . s($gargalo['modalidade']) . '</td><td>'
        . s((string)$gargalo['tipo']) . '</td><td align="right">' . $formatar($gargalo['quantidade'])
        . '</td><td align="right">' . $formatar($gargalo['idadeMediaDias'])
        . '</td><td align="right">' . $formatar($gargalo['maisAntigoDias']) . '</td></tr>';
}
if ($linhasgargalo === '') {
    $linhasgargalo = '<tr><td colspan="5">Nenhum gargalo identificado no momento da emissão.</td></tr>';
}

$alertashtml = '';
foreach ($atual['alertas'] as $alerta) {
    $nivel = $alerta['nivel'] === 'alto' ? 'Crítico' : ($alerta['nivel'] === 'medio' ? 'Atenção' : 'Informativo');
    $descricoes = [
        'enquete_taxa' => 'Enquetes abertas com taxa de resposta baixa',
        'fluxo_parado' => 'Fluxos sem movimentação na etapa atual por período prolongado',
        'lista_ausencias' => 'Listas com índice elevado de ausências',
        'curso_vinculo' => 'Cursos com vínculos curriculares incompletos',
        'programacao_vazia' => 'Programações sem eventos no mês corrente',
    ];
    $descricao = $descricoes[$alerta['chave']] ?? 'Regra gerencial acionada';
    $alertashtml .= '<tr><td>' . s($nivel) . '</td><td>' . s($descricao) . '</td><td align="right">'
        . $formatar($alerta['valor']) . '</td></tr>';
}
if ($alertashtml === '') {
    $alertashtml = '<tr><td colspan="3">Nenhuma regra de alerta foi acionada na data de emissão.</td></tr>';
}

$recomendacoes = [];
if ((int)$atual['pendenciasCriticas'] > 0) {
    $recomendacoes[] = 'Priorizar a análise dos fluxos que permanecem há 14 dias ou mais na mesma etapa.';
}
if ((int)$atual['pendenciasAtencao'] > 0) {
    $recomendacoes[] = 'Acompanhar os fluxos entre 7 e 13 dias para evitar que evoluam para pendências críticas.';
}
if ($integracao !== null && (int)$integracao['eventossemvinculo'] > 0) {
    $recomendacoes[] = 'Verificar os eventos programados sem vínculo localizado em diário, observando se o registro é obrigatório para cada atividade.';
}
if ($taxaatual !== null && $taxaatual < 75) {
    $recomendacoes[] = 'Analisar a frequência registrada no período e verificar as situações que demandam providências acadêmicas.';
}
if (!$recomendacoes) {
    $recomendacoes[] = 'Manter o acompanhamento periódico dos indicadores e a atualização tempestiva dos registros.';
}
$recomendacoestexto = '<ul>';
foreach ($recomendacoes as $recomendacao) {
    $recomendacoestexto .= '<li>' . s($recomendacao) . '</li>';
}
$recomendacoestexto .= '</ul>';

$html = '
<h1 style="font-size:20px;">Relatório Mensal de Gestão Acadêmica</h1>
<p><strong>Período:</strong> ' . s($nomeperiodo) . ' &nbsp; | &nbsp; <strong>Comparação:</strong> ' . s($nomeanterior) . '</p>
<p><strong>Emitido em:</strong> ' . s($geradoem) . ' &nbsp; | &nbsp; <strong>Responsável pela emissão:</strong> ' . s($nomeusuario) . '</p>
<h2>1. Síntese executiva</h2>
<p>Este documento consolida indicadores das sete áreas da Gestão Acadêmica. Os volumes são atribuídos ao mês de criação/cadastro dos respectivos registros; indicadores de situação atual são identificados separadamente.</p>
<table cellpadding="5" border="1">
<tr><th>Área / indicador</th><th>Mês selecionado</th><th>Mês anterior</th><th>Variação</th></tr>
' . $linhasvolume . '
<tr><td>Cursos cadastrados (posição atual)</td><td align="right">' . (!empty($atual['areasDisponiveis']['cursos']) ? $formatar($atual['kpis']['cursosTotal']) : 'Sem acesso')
. '</td><td align="right">—</td><td align="right">Não comparável</td></tr>
<tr><td>Cursos com vínculo curricular completo</td><td align="right">' . (!empty($atual['areasDisponiveis']['cursos']) ? $formatar($atual['kpis']['cursosVinculados']) : 'Sem acesso')
. '</td><td align="right">—</td><td align="right">Não comparável</td></tr>
</table>
<h2>2. Fluxos, pendências e gargalos</h2>
<table cellpadding="5" border="1">
<tr><th>Indicador de situação atual</th><th>Quantidade</th></tr>
<tr><td>Fluxos em aberto</td><td align="right">' . $formatar($atual['kpis']['fluxosPendentes']) . '</td></tr>
<tr><td>Pendências críticas (14 dias ou mais)</td><td align="right">' . $formatar($atual['pendenciasCriticas']) . '</td></tr>
<tr><td>Pendências em atenção (7 a 13 dias)</td><td align="right">' . $formatar($atual['pendenciasAtencao']) . '</td></tr>
</table>
<h3>Etapas com maior concentração de pendências</h3>
<table cellpadding="5" border="1">
<tr><th>Modalidade</th><th>Etapa</th><th>Quantidade</th><th>Idade média (dias)</th><th>Mais antiga (dias)</th></tr>
' . $linhasgargalo . '
</table>
<h2>3. Execução das atividades de instrução</h2>
<h3>Programação × Diário</h3>
' . $integracaohtml . '
<p><em>Um vínculo entre evento e diário não comprova, isoladamente, que a atividade foi ministrada, que houve presença ou que o diário foi concluído.</em></p>
<h3>Frequência registrada no mês</h3>
<table cellpadding="5" border="1">
<tr><th>Indicador</th><th>Mês selecionado</th><th>Mês anterior</th></tr>
<tr><td>Presenças</td><td align="right">' . ($temacessopresenca ? $formatar($presenca['presentes']) : 'Sem acesso') . '</td><td align="right">' . ($temacessopresenca ? $formatar($presencaanterior['presentes']) : 'Sem acesso') . '</td></tr>
<tr><td>Ausências</td><td align="right">' . ($temacessopresenca ? $formatar($presenca['ausentes']) : 'Sem acesso') . '</td><td align="right">' . ($temacessopresenca ? $formatar($presencaanterior['ausentes']) : 'Sem acesso') . '</td></tr>
<tr><td>Total de registros</td><td align="right">' . ($temacessopresenca ? $formatar($presenca['total']) : 'Sem acesso') . '</td><td align="right">' . ($temacessopresenca ? $formatar($presencaanterior['total']) : 'Sem acesso') . '</td></tr>
<tr><td>Taxa de presença</td><td align="right">' . (!$temacessopresenca ? 'Sem acesso' : ($taxaatual === null ? 'Sem dados' : number_format($taxaatual, 1, ',', '.') . '%'))
. '</td><td align="right">' . (!$temacessopresenca ? 'Sem acesso' : ($taxaanterior === null ? 'Sem dados' : number_format($taxaanterior, 1, ',', '.') . '%')) . '</td></tr>
</table>
<h2>4. Alertas gerenciais na data de emissão</h2>
<table cellpadding="5" border="1"><tr><th>Nível</th><th>Ocorrência</th><th>Quantidade</th></tr>' . $alertashtml . '</table>
<h2>5. Recomendações para acompanhamento</h2>
' . $recomendacoestexto . '
<h2>6. Critérios e observações</h2>
<ul>
<li>Comparações de volume consideram o mês selecionado e o mês imediatamente anterior, com limites de calendário local.</li>
<li>Indicadores de cursos cadastrados e cursos com vínculo completo representam a posição atual e não são comparados como produção mensal.</li>
<li>Pendências, alertas e gargalos representam a situação na data de emissão, não uma fotografia histórica do último dia do mês selecionado.</li>
<li>Áreas sem autorização de consulta não são apresentadas como zero.</li>
<li>Os dados são agregados; este relatório não expõe nomes de discentes nem respostas individuais de enquetes.</li>
</ul>
<p><strong>Responsável pela validação:</strong> ____________________________________________</p>
<p><strong>Data:</strong> ____/____/________</p>
';

if ($gerarpdf) {
    require_once($CFG->libdir . '/pdflib.php');
    if (!class_exists('pdf')) {
        throw new moodle_exception('PDF library is not available.');
    }
    $pdf = new pdf();
    $pdf->SetCreator('Moodle - Gestão Acadêmica');
    $pdf->SetAuthor($nomeusuario);
    $pdf->SetTitle('Relatório Mensal de Gestão Acadêmica - ' . $nomeperiodo);
    $pdf->SetSubject('Indicadores consolidados da Gestão Acadêmica');
    $pdf->SetMargins(15, 16, 15);
    $pdf->SetHeaderMargin(7);
    $pdf->SetFooterMargin(10);
    $pdf->SetAutoPageBreak(true, 15);
    $pdf->setPrintHeader(false);
    $pdf->setPrintFooter(true);
    $pdf->SetFont('freesans', '', 9);
    $pdf->AddPage();
    $pdf->writeHTML($html, true, false, true, false, '');
    $arquivo = 'relatorio-gestao-academica-' . $ano . '-' . sprintf('%02d', $mes) . '.pdf';
    $pdf->Output($arquivo, 'D');
    exit;
}

$PAGE->set_url(new moodle_url('/local/gestaoacademica/relatorio_mensal.php', ['ano' => $ano, 'mes' => $mes]));
$PAGE->set_context($context);
$PAGE->set_title('Relatório Mensal de Gestão Acadêmica');
$PAGE->set_heading('Relatório Mensal de Gestão Acadêmica');
$PAGE->set_pagelayout('report');

echo $OUTPUT->header();
// A prévia é um documento de impressão: o CSS é só de layout, sem cor fixa,
// para o PDF e o tema do site decidirem o contraste.
echo html_writer::tag('style', '
    .ga-relatorio-mensal-conteudo { padding: 1.5rem; border: 1px solid currentColor; border-radius: .5rem; }
    .ga-relatorio-mensal-conteudo h1 { font-size: 1.6rem; margin: 0 0 .5rem; }
    .ga-relatorio-mensal-conteudo h2 { font-size: 1.15rem; margin: 1.5rem 0 .5rem; padding-bottom: .3rem; border-bottom: 1px solid currentColor; }
    .ga-relatorio-mensal-conteudo h3 { font-size: 1rem; margin: 1rem 0 .4rem; }
    .ga-relatorio-mensal-conteudo table { width: 100%; border-collapse: collapse; margin: .5rem 0 1rem; }
    .ga-relatorio-mensal-conteudo td, .ga-relatorio-mensal-conteudo th { padding: .45rem; border: 1px solid currentColor; }
    @media print { .ga-relatorio-mensal-conteudo { border: 0; padding: 0; } }
');
echo html_writer::start_div('container-fluid');
echo html_writer::tag('h2', 'Relatório Mensal de Gestão Acadêmica');
echo html_writer::start_tag('form', [
    'method' => 'get',
    'action' => (new moodle_url('/local/gestaoacademica/relatorio_mensal.php'))->out(false),
    'class' => 'form-inline mb-3',
]);
echo html_writer::tag('label', 'Ano', ['for' => 'ano', 'class' => 'mr-2']);
echo html_writer::empty_tag('input', ['type' => 'number', 'name' => 'ano', 'id' => 'ano',
    'min' => 2000, 'max' => (int)userdate(time(), '%Y') + 1, 'value' => $ano, 'class' => 'form-control mr-3']);
echo html_writer::tag('label', 'Mês', ['for' => 'mes', 'class' => 'mr-2']);
$opcoesmes = [];
for ($i = 1; $i <= 12; $i++) {
    $opcoesmes[$i] = userdate(make_timestamp(2020, $i, 1), '%B');
}
echo html_writer::select($opcoesmes, 'mes', $mes, false, ['id' => 'mes', 'class' => 'custom-select mr-3']);
echo html_writer::tag('button', 'Visualizar período', ['type' => 'submit', 'class' => 'btn btn-secondary mr-2']);
$urlpdf = new moodle_url('/local/gestaoacademica/relatorio_mensal.php', [
    'ano' => $ano, 'mes' => $mes, 'pdf' => 1,
]);
echo html_writer::link($urlpdf, 'Gerar PDF', ['class' => 'btn btn-primary', 'target' => '_blank']);
echo html_writer::end_tag('form');
echo html_writer::div($html, 'ga-relatorio-mensal-conteudo');
echo html_writer::end_div();
echo $OUTPUT->footer();
