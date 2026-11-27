<script lang="ts">
    /**
     * Gráficos principais do Dashboard — padronizados em Apache ECharts.
     *
     * Componentes reutilizáveis em `lib/graficos` (pizza/donut, barras,
     * teia de aranha) e o casco `EChart` para as colunas empilhadas e a área.
     * Clique em fatia, barra ou ponto abre o painel de detalhe abaixo do
     * gráfico (§6 AGENTS).
     */
    import type { EChartsOption } from 'echarts';
    import CartaoGrafico from '../paineis/CartaoGrafico.svelte';
    import { DIAS_SEMANA } from '../../lib/calendario';
    import { rotuloEtapa, rotuloTipoEtapa } from '../../lib/fluxo';
    import { rotuloModalidade } from '../../lib/modalidades';
    import { MESES_CURTOS } from '../comum';
    import PieChart from '../../lib/graficos/PieChart.svelte';
    import BarChart from '../../lib/graficos/BarChart.svelte';
    import EChart from '../../lib/graficos/EChart.svelte';
    import DetalheGrafico from '../../lib/graficos/DetalheGrafico.svelte';
    import { comAlfa, tema } from '../../lib/graficos/tema';
    import type { Fatia, Barra, CliqueGrafico } from '../../lib/graficos/types';
    import type { Modalidade, ResumoDashboard } from './types';

    let { resumo }: { resumo: ResumoDashboard } = $props();

    /** Paleta do kit em valores de canvas (o ECharts não resolve `var()`). */
    let coresGrafico = $derived(tema().paleta);

    function rotuloMes(timestamp: number): string {
        return MESES_CURTOS[new Date(timestamp * 1000).getMonth()];
    }

    // --- Volume por modalidade (colunas empilhadas simplificadas como barras totais clicáveis) ---
    let volume = $derived.by(() =>
        resumo.volumeModalidade.meses.map((mes) => ({
            mes: mes.mes,
            totais: mes.totais,
            total: resumo.volumeModalidade.modalidades.reduce(
                (soma, modalidade) => soma + (mes.totais[modalidade] ?? 0),
                0,
            ),
        })),
    );



    /** Colunas empilhadas por modalidade, com o total do mês no tooltip. */
    let opcaoVolume = $derived.by((): EChartsOption => {
        const t = tema();
        const cores = coresGrafico;
        return {
            animation: false,
            grid: { left: 8, right: 8, top: 12, bottom: 44, containLabel: true },
            tooltip: { trigger: 'axis', confine: true, axisPointer: { type: 'shadow' } },
            legend: {
                bottom: 0,
                icon: 'roundRect',
                itemWidth: 10,
                itemHeight: 10,
                textStyle: { color: t.texto, fontSize: 11 },
            },
            xAxis: {
                type: 'category',
                data: volume.map((mes) => rotuloMes(mes.mes)),
                axisTick: { show: false },
                axisLine: { lineStyle: { color: t.borda } },
                axisLabel: { color: t.muted },
            },
            yAxis: {
                type: 'value',
                axisLabel: { color: t.muted },
                splitLine: { lineStyle: { color: t.grade } },
            },
            series: resumo.volumeModalidade.modalidades.map((modalidade, indice) => ({
                type: 'bar',
                name: rotuloModalidade(modalidade),
                stack: 'volume',
                barMaxWidth: 26,
                itemStyle: {
                    color: cores[indice % cores.length],
                    borderRadius: indice === resumo.volumeModalidade.modalidades.length - 1 ? [3, 3, 0, 0] : 0,
                },
                data: volume.map((mes) => mes.totais[modalidade] ?? 0),
            })),
        };
    });


    // --- Barras de fluxos e carga ---
    let barrasFluxo = $derived<Barra[]>(
        resumo.fluxosPorEtapa.map((etapa) => ({
            id: `${etapa.ordem}-${etapa.tipo}`,
            rotulo: rotuloEtapa(etapa.ordem, etapa.tipo),
            valor: etapa.total,
            detalhe: {
                Ordem: etapa.ordem,
                Tipo: rotuloTipoEtapa(etapa.tipo),
                Total: etapa.total,
            },
        })),
    );

    let barrasCarga = $derived<Barra[]>(
        resumo.cargaCursos.map((curso) => ({
            id: curso.nome,
            rotulo: curso.nome,
            valor: curso.carga,
            cor: 'var(--sys-acento)',
            detalhe: {
                Curso: curso.nome,
                'Carga (h)': curso.carga,
                Unidades: curso.unidades,
            },
        })),
    );

    let barrasDia = $derived<Barra[]>(
        resumo.eventosDiaSemana.map((dia) => ({
            id: dia.dia,
            rotulo: DIAS_SEMANA[dia.dia],
            valor: dia.total,
            detalhe: {
                Dia: DIAS_SEMANA[dia.dia],
                Eventos: dia.total,
            },
        })),
    );

    // --- Presença (pizza) ---
    let fatiasPresenca = $derived.by((): Fatia[] => {
        const presentes = resumo.presenca.presentes;
        const comMotivo = resumo.presenca.comMotivo;
        const semMotivo = resumo.presenca.ausentes - comMotivo;
        // A lista é anotada aqui, antes do filtro: com a anotação só no tipo de
        // retorno, os três literais viram um tipo com chaves opcionais
        // (`'Com motivo'?: undefined`) que não satisfaz `Fatia`.
        const fatias: Fatia[] = [
            {
                id: 'presentes',
                rotulo: 'Presentes',
                total: presentes,
                cor: coresGrafico[0],
                detalhe: { Presentes: presentes, Total: resumo.presenca.total },
            },
            {
                id: 'com-motivo',
                rotulo: 'Ausentes com motivo',
                total: comMotivo,
                cor: coresGrafico[1],
                detalhe: { 'Com motivo': comMotivo, Ausentes: resumo.presenca.ausentes },
            },
            {
                id: 'sem-motivo',
                rotulo: 'Ausentes sem motivo',
                total: semMotivo,
                cor: coresGrafico[2],
                detalhe: { 'Sem motivo': semMotivo, Ausentes: resumo.presenca.ausentes },
            },
        ];
        return fatias.filter((f) => f.total > 0);
    });
    let taxaPresenca = $derived(
        resumo.presenca.total > 0
            ? Math.round((resumo.presenca.presentes / resumo.presenca.total) * 100)
            : 0,
    );

    // --- Estado do detalhe ---
    type DetalheEstado = {
        titulo: string;
        itens: { rotulo: string; valor: string | number | null }[];
    } | null;

    let detalhe = $state<DetalheEstado>(null);

    function abrirDetalhe(titulo: string, dados?: Record<string, string | number | null>) {
        if (!dados) {
            detalhe = { titulo, itens: [] };
            return;
        }
        detalhe = {
            titulo,
            itens: Object.entries(dados).map(([rotulo, valor]) => ({ rotulo, valor })),
        };
    }

    function fecharDetalhe() {
        detalhe = null;
    }

    /** Detalhe do mês clicado nas colunas empilhadas. */
    function detalheVolume(parametro: CliqueGrafico): void {
        const mes = parametro.dataIndex === undefined ? undefined : volume[parametro.dataIndex];
        if (!mes) {
            return;
        }
        abrirDetalhe(`Volume · ${rotuloMes(mes.mes)}`, {
            Total: mes.total,
            ...Object.fromEntries(
                resumo.volumeModalidade.modalidades.map((modalidade) => [
                    rotuloModalidade(modalidade),
                    mes.totais[modalidade] ?? 0,
                ]),
            ),
        });
    }

</script>

<div class="gs-graficos">
    <!-- Volume por modalidade (colunas empilhadas, com clique no mês) -->
    <CartaoGrafico titulo="Volume por modalidade" rotulo="Volume por modalidade nos últimos seis meses">
        {#if volume.some((mes) => mes.total > 0)}
            <EChart
                option={opcaoVolume}
                altura="12rem"
                ariaLabel="Volume de registros por modalidade nos últimos seis meses"
                onClicar={detalheVolume}
            />
        {:else}
            <p class="sys-muted dash-vazio">Nenhum registro nos últimos seis meses.</p>
        {/if}
    </CartaoGrafico>


    <!-- Fluxos por etapa (barras padronizadas) -->
    <CartaoGrafico titulo="Fluxos em andamento por etapa">
        <BarChart
            barras={barrasFluxo}
            ariaLabel="Fluxos por etapa"
            onselect={(b) => abrirDetalhe(b.rotulo, b.detalhe)}
        />
    </CartaoGrafico>

    <!-- Carga horária -->
    <CartaoGrafico titulo="Carga horária por curso">
        <BarChart
            barras={barrasCarga}
            ariaLabel="Carga por curso"
            sufixo=" h"
            onselect={(b) => abrirDetalhe(b.rotulo, b.detalhe)}
        />
        <p class="sys-muted dash-nota">Soma das cargas do currículo, até oito cursos.</p>
    </CartaoGrafico>

    <!-- Eventos por dia (barras) -->
    <CartaoGrafico titulo="Eventos por dia da semana" rotulo="Eventos de programação por dia da semana">
        <BarChart
            barras={barrasDia}
            ariaLabel="Eventos por dia"
            onselect={(b) => abrirDetalhe(b.rotulo, b.detalhe)}
        />
        <p class="sys-muted dash-nota">Eventos dos dias programados no período.</p>
    </CartaoGrafico>

    <!-- Presença (pizza). O radar que vinha depois saiu: ele replotava, normalizados,
         os seis números que os cards de KPI acima já mostram. -->
    <CartaoGrafico titulo="Distribuição de presença">
        <PieChart
            fatias={fatiasPresenca}
            centroTitulo={`${taxaPresenca}%`}
            centroSubtitulo="presença"
            ariaLabel="Distribuição de presença"
            onselect={(f) => abrirDetalhe(f.rotulo, f.detalhe)}
        />
        <p class="sys-muted dash-nota">Discentes das listas do período.</p>
    </CartaoGrafico>

</div>

{#if detalhe}
    <DetalheGrafico titulo={detalhe.titulo} itens={detalhe.itens} onfechar={fecharDetalhe} />
{/if}

<style>
    .dash-nota {
        margin: 0.5rem 0 0;
        font-size: 0.75rem;
    }

    .dash-vazio {
        margin: 0;
        font-size: 0.85rem;
    }
</style>
