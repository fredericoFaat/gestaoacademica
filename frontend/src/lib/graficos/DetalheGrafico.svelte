<script lang="ts">
    /**
     * Painel de detalhe exibido após clique em fatia/barra/ponto do gráfico.
     */
    import { SEM_DATA } from '../datas';

    let {
        titulo = '',
        itens = [],
        onfechar,
    }: {
        titulo?: string;
        itens?: { rotulo: string; valor: string | number | null }[];
        onfechar?: () => void;
    } = $props();
</script>

{#if titulo || itens.length}
    <aside class="gc-detalhe" aria-live="polite">
        <div class="gc-detalhe-cab">
            <strong>{titulo || 'Detalhe'}</strong>
            {#if onfechar}
                <button type="button" class="gc-detalhe-fechar" aria-label="Fechar detalhe" onclick={onfechar}>
                    ×
                </button>
            {/if}
        </div>
        {#if itens.length}
            <dl class="gc-detalhe-lista">
                {#each itens as item (item.rotulo)}
                    <div>
                        <dt>{item.rotulo}</dt>
                        <dd>{item.valor ?? SEM_DATA}</dd>
                    </div>
                {/each}
            </dl>
        {/if}
    </aside>
{/if}

<style>
    .gc-detalhe {
        margin-top: 0.75rem;
        padding: 0.65rem 0.8rem;
        border-radius: 0.5rem;
        background: color-mix(in oklab, var(--sys-brand) 8%, var(--sys-superficie));
        border: 1px solid color-mix(in oklab, var(--sys-brand) 22%, transparent);
        animation: gc-in 0.18s ease;
    }

    @keyframes gc-in {
        from {
            opacity: 0;
            transform: translateY(-4px);
        }
        to {
            opacity: 1;
            transform: translateY(0);
        }
    }

    .gc-detalhe-cab {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.5rem;
        margin-bottom: 0.4rem;
    }

    .gc-detalhe-cab strong {
        font-size: 0.9rem;
    }

    .gc-detalhe-fechar {
        border: none;
        background: transparent;
        font-size: 1.2rem;
        line-height: 1;
        cursor: pointer;
        color: var(--sys-texto);
        padding: 0 0.2rem;
        border-radius: 0.25rem;
    }

    .gc-detalhe-fechar:hover,
    .gc-detalhe-fechar:focus-visible {
        background: color-mix(in oklab, var(--sys-dark) 10%, transparent);
        outline: none;
    }

    .gc-detalhe-lista {
        margin: 0;
        display: grid;
        gap: 0.25rem;
    }

    .gc-detalhe-lista div {
        display: grid;
        grid-template-columns: 1fr auto;
        gap: 0.75rem;
        font-size: 0.82rem;
    }

    .gc-detalhe-lista dt {
        color: var(--sys-muted);
        margin: 0;
    }

    .gc-detalhe-lista dd {
        margin: 0;
        font-weight: 600;
        font-variant-numeric: tabular-nums;
        text-align: right;
    }
</style>
