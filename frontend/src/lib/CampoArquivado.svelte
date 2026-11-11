<script lang="ts">
    // Campo "Arquivado" dos formulários de cadastro (padrão: não). O formulário
    // guarda o estado e o envia no payload como `arquivado`; o serviço grava pela
    // chave (`comum::aplicar_arquivado()`).
    interface Props {
        /** Id do input, único na tela. */
        id: string;
        arquivado: boolean;
        desabilitado?: boolean;
    }

    let { id, arquivado = $bindable(false), desabilitado = false }: Props = $props();
</script>

<label class="sys-label gs-campo-arquivado" for={id}>
    <input {id} type="checkbox" class="sys-caixa-selecao" bind:checked={arquivado} disabled={desabilitado} />
    Arquivado
</label>

<style>
    .gs-campo-arquivado {
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
        cursor: pointer;
    }
</style>
