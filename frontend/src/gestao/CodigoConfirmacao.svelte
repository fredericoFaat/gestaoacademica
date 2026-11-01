<script lang="ts">
    /**
     * Campo Título (código) do modal de confirmação (AGENTS.md §6 e §9).
     *
     * Mostra o código que será gravado, ligado ao mesmo estado do formulário por
     * `bind:valor`. O campo é **editável em todos os cadastros**: o valor digitado
     * é o gravado, e o formulário já traz o próximo código sugerido pelo servidor.
     */
    let {
        id,
        valor = $bindable(''),
        ajuda = '',
    }: {
        id: string;
        valor?: string;
        /** Dica abaixo do campo; vazia não imprime o parágrafo. */
        ajuda?: string;
    } = $props();
</script>

<div class="gs-campos">
    <label class="sys-label" for={id}>Título</label>
    <input {id} class="sys-campo" type="text" maxlength="80" bind:value={valor} />
    {#if ajuda}
        <p class="sys-muted">{ajuda}</p>
    {/if}
</div>
