<script lang="ts">
    /**
     * Barra Anterior/Próxima das listas paginadas.
     *
     * O mesmo markup estava copiado no boletim, nas caixas e na lista de
     * modalidades de informe; a barra é uma só para o rótulo acessível, o
     * `role="status"` e os botões não divergirem entre as telas (AGENTS.md §6).
     * O desenho fica aqui: o CSS de um componente não alcança o que outro
     * componente desenha.
     */
    let {
        pagina,
        paginas,
        rotulo,
        aoMudar,
    }: {
        pagina: number;
        paginas: number;
        /** Nome da lista, usado no `aria-label` e no texto acessível dos botões. */
        rotulo: string;
        aoMudar: (pagina: number) => void;
    } = $props();
</script>

{#if paginas > 1}
    <nav class="gs-paginacao" aria-label={`Paginação de ${rotulo}`}>
        <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm"
            disabled={pagina <= 1} onclick={() => aoMudar(pagina - 1)}>
            Anterior<span class="sr-only"> página de {rotulo}</span>
        </button>
        <span class="sys-muted" role="status">Página {pagina} de {paginas}</span>
        <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm"
            disabled={pagina >= paginas} onclick={() => aoMudar(pagina + 1)}>
            Próxima<span class="sr-only"> página de {rotulo}</span>
        </button>
    </nav>
{/if}

<style>
    /* Anterior e Próxima ladeando a página atual, alinhados à direita da lista. */
    .gs-paginacao {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: flex-end;
        gap: 0.6rem;
        margin-top: 0.6rem;
    }
</style>
