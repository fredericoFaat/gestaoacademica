<script lang="ts">
    /**
     * Donut em Apache ECharts, com o total no centro.
     * Clique em fatia ou na legenda emite o item selecionado para detalhe.
     */
    import type { EChartsOption } from 'echarts';
    import EChart from './EChart.svelte';
    import { resolverCor, tema } from './tema';
    import type { CliqueGrafico, Fatia } from './types';

    let {
        fatias = [],
        centroTitulo = '',
        centroSubtitulo = '',
        ariaLabel = 'Gráfico de pizza',
        onselect,
    }: {
        fatias: Fatia[];
        centroTitulo?: string;
        centroSubtitulo?: string;
        ariaLabel?: string;
        onselect?: (fatia: Fatia) => void;
    } = $props();

    let comValor = $derived(fatias.filter((fatia) => fatia.total > 0));

    let option = $derived.by((): EChartsOption => {
        const t = tema();
        const cores = comValor.map((fatia, indice) =>
            resolverCor(fatia.cor, t.paleta[indice % t.paleta.length]),
        );
        return {
            animation: false,
            aria: { enabled: true },
            tooltip: { trigger: 'item', confine: true, formatter: '{b}: {c} ({d}%)' },
            title: {
                text: centroTitulo,
                subtext: centroSubtitulo,
                left: '27%',
                top: '40%',
                textAlign: 'center',
                textStyle: { color: t.texto, fontSize: 18, fontWeight: 700 },
                subtextStyle: { color: t.muted, fontSize: 12 },
            },
            legend: {
                type: 'scroll',
                orient: 'vertical',
                right: 0,
                top: 'middle',
                icon: 'roundRect',
                itemWidth: 10,
                itemHeight: 10,
                textStyle: { color: t.texto, fontSize: 12 },
                formatter: (nome: string) => {
                    const fatia = comValor.find((candidata) => candidata.rotulo === nome);
                    return fatia ? `${nome}  ${fatia.total}` : nome;
                },
            },
            series: [
                {
                    type: 'pie',
                    radius: ['52%', '76%'],
                    center: ['27%', '50%'],
                    avoidLabelOverlap: true,
                    label: { show: false },
                    labelLine: { show: false },
                    itemStyle: { borderColor: t.superficie, borderWidth: 2 },
                    emphasis: { scale: true, scaleSize: 4 },
                    data: comValor.map((fatia, indice) => ({
                        name: fatia.rotulo,
                        value: fatia.total,
                        itemStyle: { color: cores[indice] },
                    })),
                },
            ],
        };
    });

    function aoClicar(parametro: CliqueGrafico): void {
        if (parametro.dataIndex === undefined) {
            return;
        }
        const fatia = comValor[parametro.dataIndex];
        if (fatia) {
            onselect?.(fatia);
        }
    }
</script>

{#if comValor.length}
    <EChart {option} altura="15rem" {ariaLabel} onClicar={aoClicar} />
{:else}
    <p class="sys-muted gc-vazio">Sem dados para o gráfico.</p>
{/if}

<style>
    .gc-vazio {
        margin: 0;
        font-size: 0.85rem;
    }
</style>
