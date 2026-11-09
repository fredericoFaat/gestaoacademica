<script lang="ts">
    /**
     * Célula de filtro de uma coluna das tabelas de cadastrados.
     *
     * É um `<th>` com o campo de busca: a lista monta a linha `tr.gs-filtros`
     * com um componente por coluna, na mesma ordem do cabeçalho. O desenho
     * (`.gs-filtro`) vem do tema; a tela só passa o rótulo e o valor.
     */
    let {
        rotulo,
        valor = $bindable(''),
    }: {
        rotulo: string;
        valor: string;
    } = $props();
</script>

<th scope="col">
    <input class="sys-campo gs-filtro-campo" type="search" placeholder={`Filtrar ${rotulo.toLowerCase()}`}
        aria-label={`Filtrar por ${rotulo.toLowerCase()}`} bind:value={valor} />
</th>
