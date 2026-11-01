<script lang="ts">
    import type { Snippet } from 'svelte';
    import Botao from '../lib/ui/Botao.svelte';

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

<dialog bind:this={dialogo} class="sys-caixa-dialogo" aria-labelledby="gs-confirma-titulo"
    oncancel={aoCancelarNativo} onclick={cliqueFundo} onkeydown={teclar}>
    <div class="gs-dialogo-corpo">
        <h3 id="gs-confirma-titulo" class="gs-dialogo-titulo">{titulo}</h3>
        <p class="gs-dialogo-texto">{mensagem}</p>
        {#if detalhe}
            <div class="gs-confirmacao-detalhe">
                {@render detalhe()}
            </div>
        {/if}
        <div class="gs-rodape">
            <Botao variante="contorno" onclick={aoCancelar}>Cancelar</Botao>
            <Botao variante="perigo" onclick={aoConfirmar}>{textoConfirmar}</Botao>
        </div>
    </div>
</dialog>

<style>
    /* Corpo do diálogo: o `.sys-caixa-dialogo` do kit vem sem padding (é o invólucro do
       <dialog>), então o espaçamento interno mora aqui. */
    .gs-dialogo-corpo {
        display: flex;
        flex-direction: column;
        gap: 0.5rem;
        padding: 1.25rem;
    }

    .gs-dialogo-titulo {
        margin: 0;
        font-size: 1.1rem;
        font-weight: 650;
        color: var(--sys-texto);
    }

    .gs-dialogo-texto {
        margin: 0;
        color: var(--sys-muted);
    }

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
