<script lang="ts">
    /**
     * Linhas em Apache ECharts sobre o eixo do tempo (um ponto por dia).
     *
     * Usado pelos relatórios de neuroaprendizagem e de questionários: cada série
     * é um conteúdo curricular e o eixo X são as datas dos resultados.
     */
    import type { EChartsOption } from 'echarts';
    import EChart from './EChart.svelte';
    import { dataCurta } from '../datas';
    import { paletaSeries, resolverCor, tema } from './tema';
    import type { CliqueGrafico, SerieLinha } from './types';

    let {
        series = [],
        ariaLabel = 'Gráfico de linhas',
        sufixo = '%',
        altura = '18rem',
    }: {
        series: SerieLinha[];
        ariaLabel?: string;
        sufixo?: string;
        altura?: string;
    } = $props();

    /** Tooltip do eixo: data por extenso curta + o valor de cada série. */
    function formatarTooltip(parametros: unknown): string {
        const lista = (Array.isArray(parametros) ? parametros : [parametros]) as {
            marker?: string;
            seriesName?: string;
            value?: unknown;
        }[];
        const primeiro = lista[0];
        const valor = Array.isArray(primeiro?.value) ? primeiro?.value : [];
        const dia = Number(valor[0]);
        if (!Number.isFinite(dia)) {
            return '';
        }
        const linhas = lista
            .map((item) => {
                const par = Array.isArray(item.value) ? item.value : [];
                return `<li>${item.marker ?? ''}${item.seriesName ?? ''}: <strong>${par[1]}${sufixo}</strong></li>`;
            })
            .join('');
        return `<div class="gc-tooltip"><strong>${dataCurta(Math.floor(dia / 1000))}</strong><ul>${linhas}</ul></div>`;
    }

    let option = $derived.by((): EChartsOption => {
        const t = tema();
        const cores = paletaSeries();
        return {
            animation: false,
            aria: { enabled: true },
            grid: { left: 8, right: 16, top: 16, bottom: 56, containLabel: true },
            tooltip: { trigger: 'axis', confine: true, formatter: formatarTooltip },
            legend: {
                type: 'scroll',
                bottom: 0,
                icon: 'roundRect',
                itemWidth: 10,
                itemHeight: 10,
                textStyle: { color: t.texto, fontSize: 11 },
            },
            xAxis: {
                type: 'time',
                axisLabel: { color: t.muted, formatter: (valor: number) => dataCurta(Math.floor(valor / 1000)) },
                axisLine: { lineStyle: { color: t.borda } },
                splitLine: { show: false },
            },
            yAxis: {
                type: 'value',
                min: 0,
                max: 100,
                axisLabel: { color: t.muted, formatter: `{value}${sufixo}` },
                splitLine: { lineStyle: { color: t.grade } },
            },
            series: series.map((serie, indice) => {
                const cor = resolverCor(serie.cor, cores[indice % cores.length]);
                return {
                    type: 'line',
                    name: serie.rotulo,
                    showSymbol: true,
                    symbolSize: 6,
                    connectNulls: false,
                    lineStyle: { color: cor, width: 2 },
                    itemStyle: { color: cor },
                    data: serie.pontos.map((ponto) => [ponto.data * 1000, ponto.valor]),
                };
            }),
        };
    });

    /** Clique num ponto não abre detalhe: o tooltip já traz data e valor. */
    function aoClicar(_parametro: CliqueGrafico): void {
        return;
    }
</script>

{#if series.length}
    <EChart {option} {altura} {ariaLabel} onClicar={aoClicar} />
{:else}
    <p class="sys-muted gc-vazio">Sem dados para o gráfico.</p>
{/if}

<style>
    .gc-vazio {
        margin: 0;
        font-size: 0.85rem;
    }
</style>
