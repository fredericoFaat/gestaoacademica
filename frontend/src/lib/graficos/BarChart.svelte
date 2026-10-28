<script lang="ts">
    /**
     * Barras horizontais padronizadas. Clique emite o item.
     */
    import type { Barra } from './types';

    let {
        barras = [],
        ariaLabel = 'Gráfico de barras',
        sufixo = '',
        onselect,
        classeValor,
    }: {
        barras: Barra[];
        ariaLabel?: string;
        sufixo?: string;
        onselect?: (barra: Barra) => void;
        /** Função opcional que retorna classe CSS extra para o valor (ex.: classeTaxa). */
        classeValor?: (valor: number) => string;
    } = $props();

    let max = $derived(Math.max(1, ...barras.map((b) => b.max ?? b.valor)));
    let selecionadaId = $state<string | number | null>(null);

    function keyBarra(b: Barra): string {
        return String(b.id ?? b.rotulo);
    }

    function selecionar(b: Barra) {
        selecionadaId = keyBarra(b);
        onselect?.(b);
    }

    function pct(b: Barra): number {
        const m = b.max ?? max;
        return Math.round((b.valor / Math.max(1, m)) * 100);
    }
</script>

{#if barras.length}
    <ul class="gc-barras" aria-label={ariaLabel}>
        {#each barras as barra (keyBarra(barra))}
            <li>
                <button
                    type="button"
                    class="gc-barra-linha"
                    class:gc-selecionado={selecionadaId === keyBarra(barra)}
                    onclick={() => selecionar(barra)}
                >
                    <span class="gc-barra-rotulo" title={barra.rotulo}>{barra.rotulo}</span>
                    <span class="gc-barra-trilho" aria-hidden="true">
                        <span
                            class="gc-barra-preenchida"
                            style:width={`${Math.min(100, pct(barra))}%`}
                            style:background={barra.cor ?? 'var(--sys-brand)'}
                        ></span>
                    </span>
                    <span class="gc-barra-total {classeValor?.(barra.valor) ?? ''}">
                        {barra.valor}{sufixo}
                    </span>
                </button>
            </li>
        {/each}
    </ul>
{:else}
    <p class="sys-muted gc-vazio">Sem dados para o gráfico.</p>
{/if}

<style>
    .gc-barras {
        list-style: none;
        margin: 0;
        padding: 0;
        display: flex;
        flex-direction: column;
        gap: 0.45rem;
    }

    .gc-barra-linha {
        display: grid;
        grid-template-columns: minmax(5rem, 9rem) 1fr auto;
        align-items: center;
        gap: 0.5rem;
        width: 100%;
        border: none;
        background: transparent;
        padding: 0.25rem 0.35rem;
        border-radius: 0.4rem;
        cursor: pointer;
        font: inherit;
        color: inherit;
        text-align: left;
        transition: background 0.12s ease;
    }

    .gc-barra-linha:hover,
    .gc-barra-linha:focus-visible {
        background: color-mix(in oklab, var(--sys-brand) 10%, transparent);
        outline: none;
    }

    .gc-barra-linha.gc-selecionado {
        background: color-mix(in oklab, var(--sys-brand) 16%, transparent);
    }

    .gc-barra-rotulo {
        font-size: 0.82rem;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .gc-barra-trilho {
        height: 0.65rem;
        border-radius: 999px;
        background: color-mix(in oklab, var(--sys-dark) 10%, transparent);
        overflow: hidden;
    }

    .gc-barra-preenchida {
        display: block;
        height: 100%;
        border-radius: inherit;
        min-width: 2px;
        transition: width 0.25s ease;
    }

    .gc-barra-total {
        font-size: 0.85rem;
        font-weight: 650;
        font-variant-numeric: tabular-nums;
        min-width: 2.5rem;
        text-align: right;
    }

    .gc-vazio {
        margin: 0;
        font-size: 0.85rem;
    }
</style>
