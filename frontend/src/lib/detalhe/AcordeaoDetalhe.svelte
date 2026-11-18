<script lang="ts">
    /**
     * Accordion dos blocos de detalhe (§12): Mapa do fluxo, Check-list e Trilha
     * de auditoria. Um componente só para todos os detalhes (registro e
     * cadastro), para o `details`/`summary`, o título e a seta não se repetirem
     * em cada tela.
     *
     * Abre **fechado** por padrão, como os accordions dos relatórios (§1). O
     * título fica dentro do `summary` (o nome acessível do controle) e o id dele
     * continua disponível para `aria-labelledby`.
     */
    import type { Snippet } from 'svelte';
    import { ChevronDownOutline } from 'flowbite-svelte-icons';

    let {
        id,
        titulo,
        nivel = 4,
        aberto = $bindable(false),
        children,
    }: {
        /** Base dos ids: o título recebe `${id}-titulo`. */
        id: string;
        titulo: string;
        /** Nível do título (h3 no detalhe de cadastro, h4 no de registro). */
        nivel?: 3 | 4;
        aberto?: boolean;
        children: Snippet;
    } = $props();
</script>

<details class="gs-acordeao-detalhe" bind:open={aberto} {id}>
    <summary class="gs-acordeao-detalhe-resumo">
        <svelte:element this={`h${nivel}`} id={`${id}-titulo`} class="sys-cartao-titulo">{titulo}</svelte:element>
        <span class="gs-acordeao-detalhe-seta" aria-hidden="true"><ChevronDownOutline /></span>
    </summary>
    <div class="gs-acordeao-detalhe-corpo">
        {@render children()}
    </div>
</details>

<style>
    .gs-acordeao-detalhe {
        margin: 0 0 0.75rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-superficie);
    }
    .gs-acordeao-detalhe-resumo {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.6rem;
        padding: 0.6rem 0.75rem;
        cursor: pointer;
        list-style: none;
    }
    /* Esconde o marcador nativo: a seta do kit indica o estado. */
    .gs-acordeao-detalhe-resumo::-webkit-details-marker {
        display: none;
    }
    .gs-acordeao-detalhe-resumo:focus-visible {
        outline: 2px solid var(--sys-acento);
        outline-offset: 2px;
    }
    .gs-acordeao-detalhe-seta {
        display: inline-flex;
        color: var(--sys-muted);
        transition: transform 0.18s ease;
    }
    .gs-acordeao-detalhe-seta :global(svg) {
        width: 1.1rem;
        height: 1.1rem;
    }
    .gs-acordeao-detalhe[open] .gs-acordeao-detalhe-seta {
        transform: rotate(180deg);
    }
    .gs-acordeao-detalhe-corpo {
        display: grid;
        gap: 0.5rem;
        padding: 0 0.75rem 0.75rem;
    }
    @media (prefers-reduced-motion: reduce) {
        .gs-acordeao-detalhe-seta {
            transition: none;
        }
    }
</style>
