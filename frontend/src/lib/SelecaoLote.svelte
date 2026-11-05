<script lang="ts">
    /**
     * Barra de seleção em lote das listas de Cadastrados (§16).
     *
     * Desenha **Selecionar todas** e **Excluir selecionados (N)** e faz a chamada
     * única `excluir_lote`: o backend exclui o lote em uma transação e grava **uma**
     * linha de auditoria com a contagem, como a importação de CSV (§10). A tela
     * apenas informa a entidade e os registros visíveis; a seleção mora no pai.
     */
    import { operationApi } from './api';
    import type { ConfigApp } from './mount';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';

    let {
        config,
        entidade,
        itens,
        selecionados = $bindable(),
        aoErro,
        aoSucesso,
    }: {
        config: ConfigApp;
        entidade: string;
        itens: { id: number; title?: string }[];
        selecionados: number[];
        aoErro: (mensagem: string) => void;
        aoSucesso: (mensagem: string) => void;
    } = $props();

    let confirmando = $state(false);
    let todos = $derived(itens.length > 0 && selecionados.length === itens.length);

    /** Marca/desmarca todas as linhas listadas. */
    function alternarTodas(): void {
        selecionados = todos ? [] : itens.map((item) => item.id);
    }

    /** Exclui as linhas marcadas em uma chamada, com uma linha de auditoria. */
    async function excluir(): Promise<void> {
        confirmando = false;
        const ids = [...selecionados];
        if (ids.length === 0) {
            return;
        }
        const resposta = await operationApi<{ excluidos: number }>(config.apiUrl, config.sesskey,
            'excluir_lote', { tipo: entidade, ids });
        if (resposta.ok) {
            selecionados = [];
            aoSucesso(`${resposta.excluidos} registro(s) excluído(s).`);
        } else {
            aoErro(resposta.error);
        }
    }
</script>

{#if itens.length > 0}
    <div class="gs-barra gs-selecao-lote" role="group" aria-label="Seleção de registros">
        <label class="gs-selecao-todas">
            <input type="checkbox" checked={todos} onchange={alternarTodas} />
            Selecionar todas
        </label>
        {#if selecionados.length > 0}
            <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                onclick={() => (confirmando = true)}>
                Excluir selecionados ({selecionados.length})
            </button>
        {/if}
    </div>
{/if}

<DialogoConfirmacao
    aberto={confirmando}
    titulo="Excluir cadastros"
    mensagem={`Excluir ${selecionados.length} registro(s) selecionado(s)? Esta ação não pode ser desfeita.`}
    textoConfirmar="Excluir"
    aoConfirmar={excluir}
    aoCancelar={() => (confirmando = false)}
/>

<style>
    /* Barra da seleção em lote: a ação fica ao lado do “Selecionar todas”. */
    .gs-selecao-lote {
        align-items: center;
        gap: 0.6rem;
        margin: 0.6rem 0;
    }

    .gs-selecao-todas {
        display: flex;
        align-items: center;
        gap: 0.4rem;
        font-size: 0.9rem;
        cursor: pointer;
    }
</style>
