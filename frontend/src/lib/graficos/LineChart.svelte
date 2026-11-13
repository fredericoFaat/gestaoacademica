<script lang="ts">
    /**
     * Linhas em Apache ECharts sobre o eixo do tempo (um ponto por dia).
     *
     * Usado pelos perfis cognitivos e de questionários: cada série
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
        min = 0,
        max = 100,
        aoClicarPonto,
    }: {
        series: SerieLinha[];
        ariaLabel?: string;
        sufixo?: string;
        altura?: string;
        /** Piso do eixo Y; `null` deixa o ECharts escolher (resíduo Rasch é negativo). */
        min?: number | null;
        /** Teto do eixo Y; `null` deixa o ECharts escolher. */
        max?: number | null;
        /** Clique num ponto da série principal (a série tracejada não abre nada). */
        aoClicarPonto?: (ponto: { serie: string; indice: number }) => void;
    } = $props();

    /**
     * Nota do ponto (ex.: “2 questão(ões)”, “±3,1 p.p.”). O ECharts só recebe
     * `[data, valor]`, então a nota é recuperada pela série + índice no tooltip.
     *
     * @param titulo nome da série
     * @param indice índice do ponto
     * @returns texto da nota ou string vazia
     */
    function notaDoPonto(titulo: string, indice: number): string {
        const serie = series.find((item) => item.rotulo === titulo);
        return serie?.pontos[indice]?.nota ?? '';
    }

    /** Tooltip do eixo: data por extenso curta + o valor de cada série. */
    function formatarTooltip(parametros: unknown): string {
        const lista = (Array.isArray(parametros) ? parametros : [parametros]) as {
            marker?: string;
            seriesName?: string;
            value?: unknown;
            dataIndex?: unknown;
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
                const nota = notaDoPonto(item.seriesName ?? '', Number(item.dataIndex ?? -1));
                return `<li>${item.marker ?? ''}${item.seriesName ?? ''}: <strong>${par[1]}${sufixo}</strong>`
                    + (nota ? `<br><span class="gc-tooltip-nota">${nota}</span>` : '')
                    + '</li>';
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
                min: min ?? undefined,
                max: max ?? undefined,
                axisLabel: { color: t.muted, formatter: `{value}${sufixo}` },
                splitLine: { lineStyle: { color: t.grade } },
            },
            series: series.map((serie, indice) => {
                const cor = resolverCor(serie.cor, cores[indice % cores.length]);
                return {
                    type: 'line',
                    name: serie.rotulo,
                    showSymbol: true,
                    symbolSize: serie.somentePontos ? 11 : 6,
                    connectNulls: false,
                    // `somentePontos`: série de destaque (ex.: episódios), sem a linha.
                    lineStyle: {
                        color: cor,
                        width: serie.somentePontos ? 0 : 2,
                        type: serie.tracejada ? 'dashed' : 'solid',
                    },
                    itemStyle: { color: cor },
                    data: serie.pontos.map((ponto) => [ponto.data * 1000, ponto.valor]),
                };
            }),
        };
    });

    /**
     * Clique num ponto: a tela decide o que abrir (drill-down de evidências).
     * A série tracejada (erro-padrão) é decorativa e não abre nada.
     *
     * @param parametro evento de clique do ECharts
     */
    function aoClicar(parametro: CliqueGrafico): void {
        if (!aoClicarPonto) {
            return;
        }
        const serie = series.find((item) => item.rotulo === parametro.seriesName);
        if (!serie || serie.tracejada) {
            return;
        }
        aoClicarPonto({ serie: serie.rotulo, indice: Number(parametro.dataIndex ?? -1) });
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
