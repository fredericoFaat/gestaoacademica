<script lang="ts">
    /**
     * Caixa de seleção de uma linha das listas de Cadastrados (§16).
     *
     * A seleção fica no pai (`bind:selecionados`), porque a barra `SelecaoLote` e
     * todas as linhas da mesma tabela compartilham a mesma lista de ids.
     */
    let {
        id,
        rotulo,
        selecionados = $bindable(),
    }: {
        id: number;
        rotulo: string;
        selecionados: number[];
    } = $props();

    /** Marca/desmarca a linha. */
    function alternar(): void {
        selecionados = selecionados.includes(id)
            ? selecionados.filter((selecionado) => selecionado !== id)
            : [...selecionados, id];
    }
</script>

<input type="checkbox" checked={selecionados.includes(id)} onchange={alternar}
    aria-label={`Selecionar ${rotulo}`} />
