<script lang="ts">
    /**
     * Gráfico de teia de aranha (radar) em SVG puro.
     * Clique em um eixo ou no polígono de uma série emite o ponto/série.
     */
    import type { SerieRadar, PontoRadar } from './types';

    let {
        series = [],
        ariaLabel = 'Gráfico de teia de aranha',
        tamanho = 220,
        onselect,
    }: {
        series: SerieRadar[];
        ariaLabel?: string;
        tamanho?: number;
        onselect?: (payload: { serie: SerieRadar; ponto?: PontoRadar }) => void;
    } = $props();

    const PALETA = [
        'var(--sys-brand)',
        'var(--sys-acento)',
        'color-mix(in oklab, var(--sys-brand) 55%, white)',
        'color-mix(in oklab, var(--sys-acento) 55%, var(--sys-brand))',
    ];

    /** Eixos = união dos eixos da primeira série (ou de todas). */
    let eixos = $derived.by(() => {
        if (!series.length) return [] as string[];
        const set = new Set<string>();
        for (const s of series) {
            for (const p of s.pontos) set.add(p.eixo);
        }
        return [...set];
    });

    let n = $derived(eixos.length);
    let cx = $derived(tamanho / 2);
    let cy = $derived(tamanho / 2);
    let raio = $derived(tamanho * 0.36);

    function angulo(i: number): number {
        // Começa no topo e gira horário.
        return -Math.PI / 2 + (i / Math.max(1, n)) * Math.PI * 2;
    }

    function pontoNo(i: number, r: number): { x: number; y: number } {
        const a = angulo(i);
        return { x: cx + Math.cos(a) * r, y: cy + Math.sin(a) * r };
    }

    function valorNoEixo(serie: SerieRadar, eixo: string): { valor: number; max: number; ponto?: PontoRadar } {
        const p = serie.pontos.find((pt) => pt.eixo === eixo);
        if (!p) return { valor: 0, max: 100 };
        return { valor: p.valor, max: p.max ?? 100, ponto: p };
    }

    function pathSerie(serie: SerieRadar): string {
        if (n < 3) return '';
        const pts = eixos.map((eixo, i) => {
            const { valor, max } = valorNoEixo(serie, eixo);
            const r = raio * Math.min(1, Math.max(0, valor / Math.max(1, max)));
            const p = pontoNo(i, r);
            return `${p.x.toFixed(2)},${p.y.toFixed(2)}`;
        });
        return `M${pts.join('L')}Z`;
    }

    /** Grades circulares (25/50/75/100%). */
    let grades = $derived([0.25, 0.5, 0.75, 1].map((f) => {
        if (n < 3) return '';
        const pts = eixos.map((_, i) => {
            const p = pontoNo(i, raio * f);
            return `${p.x.toFixed(2)},${p.y.toFixed(2)}`;
        });
        return `M${pts.join('L')}Z`;
    }));

    let selecionado = $state<string | null>(null);

    function selecionarSerie(serie: SerieRadar, ponto?: PontoRadar) {
        selecionado = String(serie.id ?? serie.rotulo);
        onselect?.({ serie, ponto });
    }
</script>

{#if n >= 3 && series.length}
    <div class="gc-radar" role="img" aria-label={ariaLabel}>
        <svg viewBox={`0 0 ${tamanho} ${tamanho}`} class="gc-radar-svg">
            <!-- Grades -->
            {#each grades as g, gi}
                <path d={g} class="gc-grade" class:gc-grade-ext={gi === grades.length - 1} />
            {/each}

            <!-- Eixos e rótulos -->
            {#each eixos as eixo, i}
                {@const p = pontoNo(i, raio)}
                {@const pl = pontoNo(i, raio * 1.18)}
                <line x1={cx} y1={cy} x2={p.x} y2={p.y} class="gc-eixo" />
                <text
                    x={pl.x}
                    y={pl.y}
                    class="gc-eixo-rotulo"
                    text-anchor="middle"
                    dominant-baseline="middle"
                >{eixo}</text>
            {/each}

            <!-- Séries -->
            {#each series as serie, si (serie.id ?? serie.rotulo)}
                {@const cor = serie.cor ?? PALETA[si % PALETA.length]}
                <path
                    d={pathSerie(serie)}
                    class="gc-poligono"
                    class:gc-selecionado={selecionado === String(serie.id ?? serie.rotulo)}
                    fill={cor}
                    stroke={cor}
                    role="button"
                    tabindex="0"
                    aria-label={serie.rotulo}
                    onclick={() => selecionarSerie(serie)}
                    onkeydown={(e) => (e.key === 'Enter' || e.key === ' ') && selecionarSerie(serie)}
                />
                {#each eixos as eixo, i}
                    {@const { valor, max, ponto } = valorNoEixo(serie, eixo)}
                    {@const r = raio * Math.min(1, Math.max(0, valor / Math.max(1, max)))}
                    {@const pt = pontoNo(i, r)}
                    <circle
                        cx={pt.x}
                        cy={pt.y}
                        r="3.2"
                        fill={cor}
                        class="gc-ponto"
                        role="button"
                        tabindex="0"
                        aria-label="{serie.rotulo}: {eixo} = {valor}"
                        onclick={() => selecionarSerie(serie, ponto)}
                        onkeydown={(e) => (e.key === 'Enter' || e.key === ' ') && selecionarSerie(serie, ponto)}
                    />
                {/each}
            {/each}
        </svg>

        <ul class="gc-radar-legenda" aria-label="Séries">
            {#each series as serie, si (serie.id ?? serie.rotulo)}
                {@const cor = serie.cor ?? PALETA[si % PALETA.length]}
                <li>
                    <button
                        type="button"
                        class="gc-radar-legenda-item"
                        class:gc-selecionado={selecionado === String(serie.id ?? serie.rotulo)}
                        onclick={() => selecionarSerie(serie)}
                    >
                        <span class="gc-legenda-cor" style:background={cor} aria-hidden="true"></span>
                        <span>{serie.rotulo}</span>
                    </button>
                </li>
            {/each}
        </ul>
    </div>
{:else}
    <p class="sys-muted gc-vazio">Dados insuficientes para a teia (mínimo 3 eixos).</p>
{/if}

<style>
    .gc-radar {
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 0.5rem;
        width: 100%;
    }

    .gc-radar-svg {
        width: 100%;
        max-width: 16rem;
        height: auto;
        overflow: visible;
    }

    .gc-grade {
        fill: none;
        stroke: color-mix(in oklab, var(--sys-dark) 14%, transparent);
        stroke-width: 1;
    }

    .gc-grade-ext {
        stroke: color-mix(in oklab, var(--sys-dark) 22%, transparent);
    }

    .gc-eixo {
        stroke: color-mix(in oklab, var(--sys-dark) 18%, transparent);
        stroke-width: 1;
    }

    .gc-eixo-rotulo {
        font-size: 9px;
        fill: var(--sys-texto);
        pointer-events: none;
    }

    .gc-poligono {
        fill-opacity: 0.22;
        stroke-width: 1.8;
        cursor: pointer;
        transition: fill-opacity 0.15s ease, stroke-width 0.15s ease;
    }

    .gc-poligono:hover,
    .gc-poligono:focus-visible,
    .gc-poligono.gc-selecionado {
        fill-opacity: 0.38;
        stroke-width: 2.4;
        outline: none;
    }

    .gc-ponto {
        cursor: pointer;
        stroke: var(--sys-superficie);
        stroke-width: 1;
        transition: r 0.12s ease;
    }

    .gc-ponto:hover,
    .gc-ponto:focus-visible {
        r: 4.5;
        outline: none;
    }

    .gc-radar-legenda {
        list-style: none;
        margin: 0;
        padding: 0;
        display: flex;
        flex-wrap: wrap;
        gap: 0.4rem 0.75rem;
        justify-content: center;
    }

    .gc-radar-legenda-item {
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
        border: none;
        background: transparent;
        padding: 0.2rem 0.4rem;
        border-radius: 0.35rem;
        cursor: pointer;
        font: inherit;
        font-size: 0.8rem;
        color: inherit;
        transition: background 0.12s ease;
    }

    .gc-radar-legenda-item:hover,
    .gc-radar-legenda-item:focus-visible,
    .gc-radar-legenda-item.gc-selecionado {
        background: color-mix(in oklab, var(--sys-brand) 12%, transparent);
        outline: none;
    }

    .gc-legenda-cor {
        width: 0.7rem;
        height: 0.7rem;
        border-radius: 0.2rem;
    }

    .gc-vazio {
        margin: 0;
        font-size: 0.85rem;
    }
</style>
