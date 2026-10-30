<script lang="ts">
    import type { Snippet } from 'svelte';

    // Diálogo de confirmação compartilhado (AGENTS.md §8): só apresenta;
    // a decisão fica no pai via aoConfirmar/aoCancelar.
    let {
        aberto,
        titulo,
        mensagem,
        textoConfirmar = 'Confirmar',
        detalhe,
        aoConfirmar,
        aoCancelar,
    }: {
        aberto: boolean;
        titulo: string;
        mensagem: string;
        textoConfirmar?: string;
        /** Conteúdo extra entre a mensagem e os botões (ex.: o código do registro). */
        detalhe?: Snippet;
        aoConfirmar: () => void;
        aoCancelar: () => void;
    } = $props();

    let dialogo: HTMLDialogElement | undefined = $state();

    $effect(() => {
        if (!dialogo) return;
        if (aberto && !dialogo.open) {
            dialogo.showModal();
        } else if (!aberto && dialogo.open) {
            dialogo.close();
        }
    });

    // Clique no fundo (fora da caixa) cancela.
    function cliqueFundo(evento: MouseEvent): void {
        if (evento.target === dialogo) {
            aoCancelar();
        }
    }

    // Esc do <dialog> nativo dispara 'cancel': tratamos como cancelamento.
    function aoCancelarNativo(evento: Event): void {
        evento.preventDefault();
        aoCancelar();
    }

    // Enter confirma, quando o foco não está em um botão.
    function teclar(evento: KeyboardEvent): void {
        if (evento.key === 'Enter' && evento.target === dialogo) {
            evento.preventDefault();
            aoConfirmar();
        }
    }
</script>

<dialog bind:this={dialogo} class="sys-modal" aria-labelledby="gs-confirma-titulo"
    oncancel={aoCancelarNativo} onclick={cliqueFundo} onkeydown={teclar}>
    <div class="sys-card-body">
        <h3 id="gs-confirma-titulo" class="sys-card-title">{titulo}</h3>
        <p class="sys-card-texto">{mensagem}</p>
        {#if detalhe}
            <div class="gs-confirmacao-detalhe">
                {@render detalhe()}
            </div>
        {/if}
        <div class="gs-rodape">
            <button type="button" class="sys-btn sys-btn-outline" onclick={aoCancelar}>Cancelar</button>
            <button type="button" class="sys-btn sys-btn-outline sys-btn-error" onclick={aoConfirmar}>
                {textoConfirmar}
            </button>
        </div>
    </div>
</dialog>

<style>
    .gs-confirmacao-detalhe {
        margin-top: 0.75rem;
    }

    .gs-rodape {
        display: flex;
        flex-wrap: wrap;
        justify-content: flex-end;
        gap: 0.6rem;
        margin-top: 1rem;
    }
</style>
