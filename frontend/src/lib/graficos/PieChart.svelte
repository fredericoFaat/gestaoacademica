<script lang="ts">
    /**
     * Donut / pizza padronizado (conic-gradient + legenda).
     * Clique em fatia ou legenda emite o item selecionado para detalhe.
     */
    import type { Fatia } from './types';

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

    const PALETA = [
        'var(--sys-brand)',
        'var(--sys-acento)',
        'color-mix(in oklab, var(--sys-brand) 62%, white)',
        'color-mix(in oklab, var(--sys-acento) 62%, var(--sys-brand))',
        'color-mix(in oklab, var(--sys-brand) 32%, white)',
        'color-mix(in oklab, var(--sys-acento) 32%, white)',
    ];

    let comCor = $derived(
        fatias
            .filter((f) => f.total > 0)
            .map((f, i) => ({
                ...f,
                cor: f.cor ?? PALETA[i % PALETA.length],
            })),
    );

    let total = $derived(comCor.reduce((s, f) => s + f.total, 0));

    let gradiente = $derived.by(() => {
        if (!total) {
            return 'color-mix(in oklab, var(--sys-dark) 12%, transparent)';
        }
        let acum = 0;
        const partes = comCor.map((f) => {
            const inicio = (acum / total) * 100;
            acum += f.total;
            const fim = (acum / total) * 100;
            return `${f.cor} ${inicio}% ${fim}%`;
        });
        return `conic-gradient(${partes.join(', ')})`;
    });

    let selecionadaId = $state<string | number | null>(null);

    function selecionar(f: Fatia) {
        selecionadaId = f.id ?? f.rotulo;
        onselect?.(f);
    }

    function keyFatia(f: Fatia): string {
        return String(f.id ?? f.rotulo);
    }
</script>

<div class="gc-pie" role="img" aria-label={ariaLabel}>
    {#if comCor.length}
        <div class="gc-pie-area">
            <button
                type="button"
                class="gc-donut"
                style:background={gradiente}
                aria-label="{ariaLabel}. Clique para detalhes."
                onclick={() => comCor[0] && selecionar(comCor[0])}
            >
                <span class="gc-donut-centro">
                    {#if centroTitulo}
                        <strong>{centroTitulo}</strong>
                    {/if}
                    {#if centroSubtitulo}
                        <span class="sys-muted">{centroSubtitulo}</span>
                    {/if}
                </span>
            </button>
            <ul class="gc-legenda" aria-label="Legenda">
                {#each comCor as fatia (keyFatia(fatia))}
                    <li>
                        <button
                            type="button"
                            class="gc-legenda-item"
                            class:gc-selecionado={selecionadaId === keyFatia(fatia)}
                            onclick={() => selecionar(fatia)}
                        >
                            <span class="gc-legenda-cor" style:background={fatia.cor} aria-hidden="true"></span>
                            <span class="gc-legenda-rotulo">{fatia.rotulo}</span>
                            <span class="gc-legenda-total">{fatia.total}</span>
                        </button>
                    </li>
                {/each}
            </ul>
        </div>
    {:else}
        <p class="sys-muted gc-vazio">Sem dados para o gráfico.</p>
    {/if}
</div>

<style>
    .gc-pie {
        width: 100%;
    }

    .gc-pie-area {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 1rem;
    }

    .gc-donut {
        position: relative;
        width: 8.5rem;
        height: 8.5rem;
        border-radius: 50%;
        border: none;
        padding: 0;
        cursor: pointer;
        flex-shrink: 0;
        transition: transform 0.15s ease, box-shadow 0.15s ease;
    }

    .gc-donut:hover,
    .gc-donut:focus-visible {
        transform: scale(1.03);
        box-shadow: 0 0 0 3px color-mix(in oklab, var(--sys-brand) 35%, transparent);
        outline: none;
    }

    .gc-donut-centro {
        position: absolute;
        inset: 22%;
        border-radius: 50%;
        background: var(--sys-superficie);
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        gap: 0.1rem;
        font-size: 0.8rem;
        line-height: 1.15;
        pointer-events: none;
    }

    .gc-donut-centro strong {
        font-size: 1.15rem;
        font-weight: 700;
        color: var(--sys-texto);
    }

    .gc-legenda {
        list-style: none;
        margin: 0;
        padding: 0;
        display: flex;
        flex-direction: column;
        gap: 0.35rem;
        min-width: 9rem;
        flex: 1;
    }

    .gc-legenda-item {
        display: grid;
        grid-template-columns: 0.75rem 1fr auto;
        align-items: center;
        gap: 0.45rem;
        width: 100%;
        border: none;
        background: transparent;
        padding: 0.2rem 0.35rem;
        border-radius: 0.35rem;
        cursor: pointer;
        font: inherit;
        color: inherit;
        text-align: left;
        transition: background 0.12s ease;
    }

    .gc-legenda-item:hover,
    .gc-legenda-item:focus-visible {
        background: color-mix(in oklab, var(--sys-brand) 10%, transparent);
        outline: none;
    }

    .gc-legenda-item.gc-selecionado {
        background: color-mix(in oklab, var(--sys-brand) 16%, transparent);
        font-weight: 600;
    }

    .gc-legenda-cor {
        width: 0.75rem;
        height: 0.75rem;
        border-radius: 0.2rem;
    }

    .gc-legenda-rotulo {
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
        font-size: 0.85rem;
    }

    .gc-legenda-total {
        font-size: 0.85rem;
        font-weight: 600;
        font-variant-numeric: tabular-nums;
    }

    .gc-vazio {
        margin: 0;
        font-size: 0.85rem;
    }
</style>
