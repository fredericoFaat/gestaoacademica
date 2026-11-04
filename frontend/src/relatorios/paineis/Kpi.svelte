<script lang="ts">
    /**
     * Tile de indicador do Relatório (AGENTS.md §1).
     *
     * Os painéis por modalidade (`Kpis*.svelte`), o detalhe do registro e o
     * Painel cognitivo mostram o mesmo cartão — rótulo, valor e uma nota curta.
     * O markup fica aqui uma vez só; o valor vai no conteúdo do componente,
     * para aceitar tanto um número quanto um texto composto ("3/8", "12 h").
     */
    import type { Snippet } from 'svelte';

    let {
        rotulo,
        nota,
        classeValor = '',
        children,
    }: {
        rotulo: string;
        nota?: string;
        /** Classe extra do valor, como o tom da taxa de resposta. */
        classeValor?: string;
        /** Valor do indicador (texto ou número já formatado). */
        children?: Snippet;
    } = $props();
</script>

<article class="sys-cartao">
    <div class="sys-cartao-corpo">
        <p class="gs-kpi-rotulo">{rotulo}</p>
        <p class="gs-kpi-valor {classeValor}">{@render children?.()}</p>
        {#if nota}
            <p class="sys-muted gs-kpi-nota">{nota}</p>
        {/if}
    </div>
</article>
