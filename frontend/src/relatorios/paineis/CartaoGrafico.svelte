<script lang="ts">
    /**
     * Cartão de um gráfico do Relatório (AGENTS.md §1).
     *
     * Painéis por modalidade e Dashboard montavam o mesmo
     * `section.sys-cartao > .sys-cartao-corpo > h3 + gráfico + nota` à mão. O
     * título, o `aria-label` da região e o corpo ficam aqui; a tipografia
     * `gs-grafico-titulo`/`gs-grafico-nota` vem do `RelatoriosPainel` por
     * `:global`, junto das classes `gs-kpi*` (os dois componentes são montados
     * dentro dele).
     */
    import type { Snippet } from 'svelte';

    let {
        titulo,
        rotulo = titulo,
        children,
    }: {
        titulo: string;
        /** Nome acessível da região, quando difere do título visível. */
        rotulo?: string;
        /** Gráfico e, quando houver, a nota abaixo dele. */
        children?: Snippet;
    } = $props();
</script>

<section class="sys-cartao gs-grafico" aria-label={rotulo}>
    <div class="sys-cartao-corpo">
        <h3 class="gs-grafico-titulo">{titulo}</h3>
        {@render children?.()}
    </div>
</section>
