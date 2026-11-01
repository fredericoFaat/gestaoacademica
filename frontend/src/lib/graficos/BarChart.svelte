<script lang="ts">
    /**
     * Barras horizontais em Apache ECharts. Clique emite o item.
     */
    import type { EChartsOption } from 'echarts';
    import EChart from './EChart.svelte';
    import { resolverCor, tema } from './tema';
    import type { Barra, CliqueGrafico } from './types';

    let {
        barras = [],
        ariaLabel = 'Gráfico de barras',
        sufixo = '',
        onselect,
    }: {
        barras: Barra[];
        ariaLabel?: string;
        sufixo?: string;
        onselect?: (barra: Barra) => void;
        /** Aceito por compatibilidade; o valor é desenhado pelo ECharts. */
        classeValor?: (valor: number) => string;
    } = $props();

    let altura = $derived(`${Math.max(8.5, barras.length * 2.1)}rem`);

    let option = $derived.by((): EChartsOption => {
        const t = tema();
        const maximo = Math.max(1, ...barras.map((barra) => barra.max ?? barra.valor));
        return {
            animation: false,
            aria: { enabled: true },
            grid: { left: 8, right: 48, top: 8, bottom: 8, containLabel: true },
            tooltip: { trigger: 'item', confine: true },
            xAxis: {
                type: 'value',
                max: maximo,
                axisLabel: { color: t.muted },
                splitLine: { lineStyle: { color: t.grade } },
            },
            yAxis: {
                type: 'category',
                inverse: true,
                data: barras.map((barra) => barra.rotulo),
                axisTick: { show: false },
                axisLine: { lineStyle: { color: t.borda } },
                axisLabel: { color: t.texto, width: 130, overflow: 'truncate' },
            },
            series: [
                {
                    type: 'bar',
                    barMaxWidth: 14,
                    data: barras.map((barra, indice) => ({
                        value: barra.valor,
                        itemStyle: {
                            color: resolverCor(barra.cor, t.paleta[indice % t.paleta.length]),
                            borderRadius: [0, 4, 4, 0],
                        },
                    })),
                    label: {
                        show: true,
                        position: 'right',
                        color: t.texto,
                        fontWeight: 600,
                        formatter: ({ value }) => `${value}${sufixo}`,
                    },
                },
            ],
        };
    });

    function aoClicar(parametro: CliqueGrafico): void {
        const barra = parametro.dataIndex === undefined ? undefined : barras[parametro.dataIndex];
        if (barra) {
            onselect?.(barra);
        }
    }
</script>

{#if barras.length}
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
