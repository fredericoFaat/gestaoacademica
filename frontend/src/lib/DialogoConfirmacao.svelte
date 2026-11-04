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

<dialog bind:this={dialogo} class="sys-caixa-dialogo" aria-labelledby="gs-confirma-titulo"
    oncancel={aoCancelarNativo} onclick={cliqueFundo} onkeydown={teclar}>
    <!-- Cabeçalho, corpo e rodapé no padrão único das caixas de diálogo (§6/§17). -->
    <div class="sys-painel-cabecalho">
        <div class="sys-faixa-escura">
            <h2 id="gs-confirma-titulo">{titulo}</h2>
        </div>
        <button type="button" class="sys-botao sys-botao-fantasma sys-botao-sm" onclick={aoCancelar}>Fechar</button>
    </div>
    <div class="sys-cartao-corpo sys-dialogo-corpo">
        <p class="sys-muted">{mensagem}</p>
        {#if detalhe}
            <div class="gs-confirmacao-detalhe">
                {@render detalhe()}
            </div>
        {/if}
        <div class="sys-dialogo-rodape">
            <button type="button" class="sys-botao sys-botao-contorno" onclick={aoCancelar}>Cancelar</button>
            <button type="button" class="sys-botao sys-botao-perigo" onclick={aoConfirmar}>{textoConfirmar}</button>
        </div>
    </div>
</dialog>

<style>
    /* O detalhe (código do registro, por exemplo) fica junto da mensagem; o resto
       do desenho do diálogo vem do tema (`.sys-dialogo-*`, §6). */
    .gs-confirmacao-detalhe {
        margin-top: 0.25rem;
    }
</style>
