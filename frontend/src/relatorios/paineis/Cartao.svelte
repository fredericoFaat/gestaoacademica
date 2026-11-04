<script lang="ts">
    /**
     * Casca única do cartão do Relatório: `section.sys-cartao > .sys-cartao-corpo`
     * com o `h3.sys-cartao-titulo` e o conteúdo por slot (§6).
     *
     * O cartão do Relatório se repetia à mão em cada tela (diagnóstico, históricos,
     * neuroaprendizagem, exploração), e a casca divergia sem querer. Aqui a seção
     * recebe o `aria-labelledby` do próprio título, então a tela só passa o texto e
     * o id — o resto (corpo, título e o texto de apoio opcional) vem do componente.
     */
    import type { Snippet } from 'svelte';

    let {
        titulo,
        id,
        texto = '',
        children,
    }: {
        titulo: string;
        /** Id do `h3`, usado no `aria-labelledby` da seção. */
        id: string;
        /** Texto de apoio abaixo do título (`p.sys-cartao-texto`), quando houver. */
        texto?: string;
        children: Snippet;
    } = $props();
</script>

<section class="sys-cartao" aria-labelledby={id}>
    <div class="sys-cartao-corpo">
        <h3 class="sys-cartao-titulo" id={id}>{titulo}</h3>
        {#if texto}
            <p class="sys-cartao-texto">{texto}</p>
        {/if}
        {@render children()}
    </div>
</section>
