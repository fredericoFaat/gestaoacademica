<script lang="ts">
    /**
     * Cartão claro do Relatório, no desenho do card “Principais gargalos”:
     * moldura clara, cabeçalho com título/apoio e conteúdo, sem accordion.
     *
     * O Dashboard (presença, taxa média, fluxos pendentes e cadastros) e o
     * Histórico acadêmico discente usam este componente para não divergirem.
     */
    import type { Snippet } from 'svelte';

    let {
        titulo,
        id,
        texto = '',
        acoes,
        children,
    }: {
        titulo: string;
        /** Id do `h3`, usado no `aria-labelledby` da seção. */
        id: string;
        /** Texto de apoio ao lado do título, quando houver. */
        texto?: string;
        /** Ação opcional à direita do cabeçalho. */
        acoes?: Snippet;
        children: Snippet;
    } = $props();
</script>

<section class="dash-cartao" aria-labelledby={id}>
    <div class="dash-cartao-cabecalho">
        <div class="dash-cartao-titulo">
            <h3 id={id}>{titulo}</h3>
            {#if texto}
                <span>{texto}</span>
            {/if}
        </div>
        {#if acoes}
            <div class="dash-cartao-acoes">{@render acoes()}</div>
        {/if}
    </div>
    {@render children()}
</section>

<style>
    /* Mesma moldura e cabeçalho dos cards de ResumoExecutivo (§6). */
    .dash-cartao {
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio-card);
        background: var(--color-base-100);
        padding: 0.85rem;
    }

    .dash-cartao-cabecalho {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 0.75rem;
        margin-bottom: 0.65rem;
    }

    .dash-cartao-titulo {
        display: flex;
        align-items: baseline;
        flex-wrap: wrap;
        gap: 0.6rem;
        min-width: 0;
    }

    .dash-cartao-titulo h3 {
        margin: 0;
        font-size: 0.94rem;
        font-weight: 700;
    }

    .dash-cartao-titulo span {
        color: var(--sys-muted);
        font-size: 0.78rem;
    }

    .dash-cartao-acoes {
        display: flex;
        align-items: center;
        gap: 0.4rem;
    }
</style>
