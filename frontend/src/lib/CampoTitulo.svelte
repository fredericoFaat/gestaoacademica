<script lang="ts">
    /**
     * Campo Título **no corpo do formulário** (exceção ao §6, que o põe no modal
     * de confirmação): grupo, turma, subturma, setor, ocupação e contexto
     * ocupacional. O formulário guarda o código no próprio estado (`bind:valor`)
     * e já o recebe preenchido com o próximo código do servidor; vazio, o
     * serviço gera o próximo na gravação. A dica muda com o campo vazio ou
     * preenchido, como no `CodigoConfirmacao`.
     */
    let {
        id,
        valor = $bindable(''),
        prefixo,
    }: {
        id: string;
        valor?: string;
        /** Prefixo do código automático, com o sublinhado (ex.: `Setor_`). */
        prefixo: string;
    } = $props();
</script>

<label class="sys-label" for={id}>Título</label>
<input {id} class="sys-campo" type="text" maxlength="80" bind:value={valor}
    aria-describedby={`${id}-ajuda`} />
<p class="sys-muted gs-campo-titulo-ajuda" id={`${id}-ajuda`}>
    {valor.trim() === ''
        ? `Deixe em branco para gerar ${prefixo} + 4 números.`
        : `Sugerido como ${prefixo} + 4 números; pode ser editado.`}
</p>

<style>
    .gs-campo-titulo-ajuda {
        margin: 0;
        font-size: 0.82rem;
    }
</style>
