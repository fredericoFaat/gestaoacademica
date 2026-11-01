<script lang="ts">
    /**
     * Casco único dos gráficos em Apache ECharts (AGENTS.md §6).
     *
     * As telas e os adaptadores de `lib/graficos` montam a `option`; este
     * componente cuida do ciclo de vida: inicializa no canvas, acompanha o
     * tamanho do container, repassa o clique e descarta o gráfico ao desmontar.
     */
    import { onMount } from 'svelte';
    import { init, use } from 'echarts/core';
    import {
        BarChart as GraficoBarras,
        LineChart as GraficoLinhas,
        PieChart as GraficoPizza,
        RadarChart as GraficoRadar,
    } from 'echarts/charts';
    import {
        AriaComponent,
        GridComponent,
        LegendComponent,
        MarkLineComponent,
        RadarComponent,
        TitleComponent,
        TooltipComponent,
    } from 'echarts/components';
    import { CanvasRenderer } from 'echarts/renderers';
    import type { EChartsOption } from 'echarts';
    import type { CliqueGrafico } from './types';

    // Só os módulos usados entram no bundle (um por tipo de gráfico do plugin).
    use([
        GraficoBarras,
        GraficoLinhas,
        GraficoPizza,
        GraficoRadar,
        GridComponent,
        LegendComponent,
        MarkLineComponent,
        RadarComponent,
        TitleComponent,
        TooltipComponent,
        AriaComponent,
        CanvasRenderer,
    ]);

    type Instancia = ReturnType<typeof init>;

    let {
        option,
        altura = '16rem',
        ariaLabel = 'Gráfico',
        onClicar,
    }: {
        option: EChartsOption;
        /** Altura do container; o ECharts desenha no tamanho que ele tiver. */
        altura?: string;
        ariaLabel?: string;
        onClicar?: (parametro: CliqueGrafico) => void;
    } = $props();

    let area = $state<HTMLDivElement>();
    let grafico: Instancia | null = null;
    let observador: ResizeObserver | null = null;

    onMount(() => {
        if (!area) {
            return;
        }
        grafico = init(area, undefined, { renderer: 'canvas' });
        grafico.setOption(option);
        grafico.on('click', (parametro) => onClicar?.(parametro as CliqueGrafico));
        // O painel muda de largura com a sidebar/drawer: o canvas acompanha.
        observador = new ResizeObserver(() => grafico?.resize());
        observador.observe(area);
        return () => {
            observador?.disconnect();
            observador = null;
            grafico?.dispose();
            grafico = null;
        };
    });

    // A `option` é reativa (troca de filtro, de discente, de período): atualiza
    // no mesmo gráfico, sem recriar o canvas.
    $effect(() => {
        const opcao = option;
        grafico?.setOption(opcao, true);
    });
</script>

<div class="gc-echart" bind:this={area} style:height={altura} role="img" aria-label={ariaLabel}></div>

<style>
    .gc-echart {
        width: 100%;
        min-height: 8rem;
    }
</style>
