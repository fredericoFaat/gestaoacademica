<script lang="ts">
    /**
     * Teia de aranha (radar) em Apache ECharts.
     * Clique no polígono de uma série emite a série selecionada.
     */
    import type { EChartsOption } from 'echarts';
    import EChart from './EChart.svelte';
    import { comAlfa, resolverCor, tema } from './tema';
    import type { CliqueGrafico, PontoRadar, SerieRadar } from './types';

    let {
        series = [],
        ariaLabel = 'Gráfico de teia de aranha',
        onselect,
    }: {
        series: SerieRadar[];
        ariaLabel?: string;
        onselect?: (payload: { serie: SerieRadar; ponto?: PontoRadar }) => void;
        /** Aceito por compatibilidade: o tamanho agora vem do container. */
        tamanho?: number;
    } = $props();

    /** Eixos = união dos eixos de todas as séries. */
    let eixos = $derived.by(() => {
        const nomes = new Set<string>();
        for (const serie of series) {
            for (const ponto of serie.pontos) {
                nomes.add(ponto.eixo);
            }
        }
        return [...nomes];
    });

    /** Máximo de cada eixo: o maior `max` declarado nos pontos (padrão 100). */
    let maximos = $derived(
        eixos.map((eixo) =>
            Math.max(
                1,
                ...series.map(
                    (serie) => serie.pontos.find((ponto) => ponto.eixo === eixo)?.max ?? 100,
                ),
            ),
        ),
    );

    let option = $derived.by((): EChartsOption => {
        const t = tema();
        return {
            animation: false,
            aria: { enabled: true },
            tooltip: { trigger: 'item', confine: true },
            legend: { bottom: 0, icon: 'roundRect', itemWidth: 10, itemHeight: 10, textStyle: { color: t.texto } },
            radar: {
                indicator: eixos.map((eixo, indice) => ({ name: eixo, max: maximos[indice] })),
                radius: '62%',
                center: ['50%', '47%'],
                axisName: { color: t.texto, fontSize: 11 },
                axisLine: { lineStyle: { color: t.grade } },
                splitLine: { lineStyle: { color: t.grade } },
                splitArea: { show: false },
            },
            series: [
                {
                    type: 'radar',
                    symbolSize: 4,
                    data: series.map((serie, indice) => {
                        const cor = resolverCor(serie.cor, t.paleta[indice % t.paleta.length]);
                        return {
                            name: serie.rotulo,
                            value: eixos.map(
                                (eixo) =>
                                    serie.pontos.find((ponto) => ponto.eixo === eixo)?.valor ?? 0,
                            ),
                            itemStyle: { color: cor },
                            lineStyle: { color: cor, width: 2 },
                            areaStyle: { color: comAlfa(cor, 0.22) },
                        };
                    }),
                },
            ],
        };
    });

    function aoClicar(parametro: CliqueGrafico): void {
        const serie =
            series.find((candidata) => candidata.rotulo === parametro.name) ??
            series.find((candidata) => candidata.rotulo === parametro.seriesName);
        if (serie) {
            onselect?.({ serie });
        }
    }
</script>

{#if eixos.length >= 3 && series.length}
    <EChart {option} altura="17rem" {ariaLabel} onClicar={aoClicar} />
{:else}
    <p class="sys-muted gc-vazio">Dados insuficientes para a teia (mínimo 3 eixos).</p>
{/if}

<style>
    .gc-vazio {
        margin: 0;
        font-size: 0.85rem;
    }
</style>
