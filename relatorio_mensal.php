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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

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

$componente = 'local_gestaoacademica';
$semacesso = get_string('relmensal_sem_acesso', $componente);
$semdados = get_string('relmensal_sem_dados', $componente);

$formatar = static function ($valor): string {
    return number_format((float) $valor, 0, ',', '.');
};
$percentual = static function ($valor): string {
    return number_format((float) $valor, 1, ',', '.') . '%';
};
$variacao = static function (int $atual, int $anterior) use ($componente): string {
    if ($anterior === 0) {
        return $atual === 0 ? '—' : get_string('relmensal_novo', $componente);
    }
    $taxa = (($atual - $anterior) / $anterior) * 100;
    return ($taxa > 0 ? '+' : '') . number_format($taxa, 1, ',', '.') . '%';
};

$nomeperiodo = userdate($inicio, get_string('strftimemonthyear'));
$nomeanterior = userdate($inicioanterior, get_string('strftimemonthyear'));
$nomeusuario = fullname($USER);

// 1. Volume do mês por área: só as áreas que o usuário pode ler entram com número.
$volume = [];
foreach (['enquetes', 'informes', 'avisos', 'listas', 'diarios', 'programacoes'] as $chave) {
    $permitido = !empty($atual['areasDisponiveis'][$chave]);
    $valoratual = (int) ($atual['volumePeriodo'][$chave] ?? 0);
    $valoranterior = (int) ($anterior['volumePeriodo'][$chave] ?? 0);
    $volume[] = [
        'rotulo' => get_string('relmensal_vol_' . $chave, $componente),
        'atual' => $permitido ? $formatar($valoratual) : $semacesso,
        'anterior' => $permitido ? $formatar($valoranterior) : $semacesso,
        'variacao' => $permitido ? $variacao($valoratual, $valoranterior) : '—',
    ];
}
$temcursos = !empty($atual['areasDisponiveis']['cursos']);

// 2. Gargalos: as seis etapas com mais pendências.
$gargalos = [];
foreach (array_slice($atual['gargalos'], 0, 6) as $gargalo) {
    $gargalos[] = [
        'modalidade' => (string) $gargalo['modalidade'],
        'etapa' => (string) $gargalo['tipo'],
        'quantidade' => $formatar($gargalo['quantidade']),
        'idademedia' => $formatar($gargalo['idadeMediaDias']),
        'maisantigo' => $formatar($gargalo['maisAntigoDias']),
    ];
}

// 3. Programação × Diário (só com acesso simultâneo às duas áreas).
$integracao = $atual['integracaoProgramacaoDiario'];
$integracaoanterior = $anterior['integracaoProgramacaoDiario'] ?? [];
$linhasintegracao = [];
if ($integracao !== null) {
    foreach (
        [
        'eventostotais' => 'relmensal_int_eventos',
        'eventosvinculados' => 'relmensal_int_vinculados',
        'eventossemvinculo' => 'relmensal_int_semvinculo',
        'diariosvinculados' => 'relmensal_int_diarios',
        ] as $campo => $rotulo
    ) {
        $linhasintegracao[] = [
            'rotulo' => get_string($rotulo, $componente),
            'atual' => $formatar($integracao[$campo]),
            'anterior' => $formatar($integracaoanterior[$campo] ?? 0),
            'destaque' => false,
        ];
    }
    $linhasintegracao[] = [
        'rotulo' => get_string('relmensal_int_cobertura', $componente),
        'atual' => $percentual($integracao['percentualvinculado']),
        'anterior' => $percentual($integracaoanterior['percentualvinculado'] ?? 0),
        'destaque' => true,
    ];
}

// Frequência do mês e do anterior.
$presenca = $atual['presenca'];
$presencaanterior = $anterior['presenca'];
$temacessopresenca = !empty($atual['areasDisponiveis']['listas']);
$taxaatual = (int) $presenca['total'] > 0 ? ($presenca['presentes'] / $presenca['total']) * 100 : null;
$taxaanterior = (int) $presencaanterior['total'] > 0
    ? ($presencaanterior['presentes'] / $presencaanterior['total']) * 100 : null;
$linhaspresenca = [];
foreach (
    ['presentes' => 'relmensal_presencas', 'ausentes' => 'relmensal_ausencias',
        'total' => 'relmensal_total_registros'] as $campo => $rotulo
) {
    $linhaspresenca[] = [
        'rotulo' => get_string($rotulo, $componente),
        'atual' => $temacessopresenca ? $formatar($presenca[$campo]) : $semacesso,
        'anterior' => $temacessopresenca ? $formatar($presencaanterior[$campo]) : $semacesso,
    ];
}
$taxa = static function (?float $valor) use ($temacessopresenca, $semacesso, $semdados, $percentual): string {
    if (!$temacessopresenca) {
        return $semacesso;
    }
    return $valor === null ? $semdados : $percentual($valor);
};
$linhaspresenca[] = [
    'rotulo' => get_string('relmensal_taxa_presenca', $componente),
    'atual' => $taxa($taxaatual),
    'anterior' => $taxa($taxaanterior),
];

// 4. Alertas gerenciais na data de emissão.
$niveis = ['alto' => 'relmensal_nivel_alto', 'medio' => 'relmensal_nivel_medio'];
$chavesalerta = ['enquete_taxa', 'fluxo_parado', 'lista_ausencias', 'curso_vinculo', 'programacao_vazia'];
$alertas = [];
foreach ($atual['alertas'] as $alerta) {
    $chave = in_array($alerta['chave'], $chavesalerta, true) ? $alerta['chave'] : 'outro';
    $alertas[] = [
        'nivel' => get_string($niveis[$alerta['nivel']] ?? 'relmensal_nivel_baixo', $componente),
        'descricao' => get_string('relmensal_alerta_' . $chave, $componente),
        'quantidade' => $formatar($alerta['valor']),
    ];
}

// 5. Recomendações derivadas dos indicadores.
$recomendacoes = [];
if ((int) $atual['pendenciasCriticas'] > 0) {
    $recomendacoes[] = get_string('relmensal_rec_criticas', $componente);
}
if ((int) $atual['pendenciasAtencao'] > 0) {
    $recomendacoes[] = get_string('relmensal_rec_atencao', $componente);
}
if ($integracao !== null && (int) $integracao['eventossemvinculo'] > 0) {
    $recomendacoes[] = get_string('relmensal_rec_integracao', $componente);
}
if ($taxaatual !== null && $taxaatual < 75) {
    $recomendacoes[] = get_string('relmensal_rec_frequencia', $componente);
}
if (!$recomendacoes) {
    $recomendacoes[] = get_string('relmensal_rec_padrao', $componente);
}

$contexto = [
    'periodo' => $nomeperiodo,
    'comparacao' => $nomeanterior,
    'emitidoem' => userdate(time(), get_string('strftimedatetime')),
    'responsavel' => $nomeusuario,
    'volume' => $volume,
    'cursostotal' => $temcursos ? $formatar($atual['kpis']['cursosTotal']) : $semacesso,
    'cursosvinculados' => $temcursos ? $formatar($atual['kpis']['cursosVinculados']) : $semacesso,
    'fluxospendentes' => $formatar($atual['kpis']['fluxosPendentes']),
    'pendenciascriticas' => $formatar($atual['pendenciasCriticas']),
    'pendenciasatencao' => $formatar($atual['pendenciasAtencao']),
    'gargalos' => $gargalos,
    'temintegracao' => $integracao !== null,
    'integracao' => $linhasintegracao,
    'presenca' => $linhaspresenca,
    'alertas' => $alertas,
    'recomendacoes' => $recomendacoes,
];
// Contexto e URL antes de renderizar: o template e o PDF dependem da página.
$PAGE->set_url(new moodle_url('/local/gestaoacademica/relatorio_mensal.php', ['ano' => $ano, 'mes' => $mes]));
$PAGE->set_context($context);
$titulo = get_string('relmensal_titulo', $componente);
$html = $OUTPUT->render_from_template('local_gestaoacademica/relatorio_mensal', $contexto);

if ($gerarpdf) {
    require_once($CFG->libdir . '/pdflib.php');
    if (!class_exists('pdf')) {
        throw new moodle_exception('erro_pdf_indisponivel', $componente);
    }
    $pdf = new pdf();
    $pdf->SetCreator('Moodle - ' . get_string('pluginname', $componente));
    $pdf->SetAuthor($nomeusuario);
    $pdf->SetTitle($titulo . ' - ' . $nomeperiodo);
    $pdf->SetSubject(get_string('relmensal_pdf_assunto', $componente));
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

$PAGE->set_title($titulo);
$PAGE->set_heading($titulo);
$PAGE->set_pagelayout('report');
$PAGE->requires->css(new moodle_url('/local/gestaoacademica/styles/relatorio_mensal.css'));

echo $OUTPUT->header();
echo html_writer::start_div('container-fluid');
echo html_writer::tag('h2', $titulo);
echo html_writer::start_tag('form', [
    'method' => 'get',
    'action' => (new moodle_url('/local/gestaoacademica/relatorio_mensal.php'))->out(false),
    'class' => 'form-inline mb-3',
]);
echo html_writer::tag('label', get_string('relmensal_ano', $componente), ['for' => 'ano', 'class' => 'mr-2']);
echo html_writer::empty_tag('input', [
    'type' => 'number',
    'name' => 'ano',
    'id' => 'ano',
    'min' => 2000,
    'max' => (int) userdate(time(), '%Y') + 1,
    'value' => $ano,
    'class' => 'form-control mr-3',
]);
echo html_writer::tag('label', get_string('relmensal_mes', $componente), ['for' => 'mes', 'class' => 'mr-2']);
$opcoesmes = [];
for ($i = 1; $i <= 12; $i++) {
    $opcoesmes[$i] = userdate(make_timestamp(2020, $i, 1), '%B');
}
echo html_writer::select($opcoesmes, 'mes', $mes, false, ['id' => 'mes', 'class' => 'custom-select mr-3']);
echo html_writer::tag('button', get_string('relmensal_visualizar', $componente), [
    'type' => 'submit',
    'class' => 'btn btn-secondary mr-2',
]);
$urlpdf = new moodle_url('/local/gestaoacademica/relatorio_mensal.php', ['ano' => $ano, 'mes' => $mes, 'pdf' => 1]);
echo html_writer::link($urlpdf, get_string('relmensal_gerar_pdf', $componente), [
    'class' => 'btn btn-primary',
    'target' => '_blank',
]);
echo html_writer::end_tag('form');
echo html_writer::div($html, 'ga-relatorio-mensal-conteudo');
echo html_writer::end_div();
echo $OUTPUT->footer();
