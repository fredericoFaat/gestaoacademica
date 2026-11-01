<script lang="ts">
    import { tick } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import DialogoConfirmacao from '../gestao/DialogoConfirmacao.svelte';
    import Alerta from '../lib/ui/Alerta.svelte';

    // Modal central (AGENTS.md §8): <dialog> nativo com showModal(). Grava o parecer
    // via parecer_salvar e avisa o pai pelo aoSalvo.
    let {
        aberto,
        enqueteId,
        nomeEnquete,
        parecerAtual,
        config,
        aoSalvo,
        aoFechar,
    }: {
        aberto: boolean;
        enqueteId: number;
        nomeEnquete: string;
        parecerAtual: string;
        config: ConfigApp;
        aoSalvo: () => void | Promise<void>;
        aoFechar: () => void;
    } = $props();

    let dialogo: HTMLDialogElement | undefined = $state();
    let texto = $state('');
    let erro = $state('');
    let salvando = $state(false);
    // Gravar pede confirmação antes da chamada à API (AGENTS.md §9).
    let confirmacaoAberta = $state(false);

    $effect(() => {
        if (!dialogo) return;
        if (aberto && !dialogo.open) {
            texto = parecerAtual;
            erro = '';
            dialogo.showModal();
        } else if (!aberto && dialogo.open) {
            dialogo.close();
        }
    });

    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        if (texto.trim() === '') {
            erro = 'Escreva o parecer antes de salvar.';
            return;
        }
        confirmacaoAberta = true;
    }

    async function salvar(): Promise<void> {
        confirmacaoAberta = false;
        salvando = true;
        erro = '';
        const r = await operationApi(config.apiUrl, config.sesskey, 'parecer_salvar', {
            enqueteid: enqueteId,
            parecer: texto,
        });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        await aoSalvo();
    }

    // Clique no fundo (fora da caixa) fecha sem gravar.
    function cliqueFundo(evento: MouseEvent): void {
        if (evento.target === dialogo) {
            aoFechar();
        }
    }

    // Esc do <dialog> nativo: fecha sem gravar.
    function aoCancelarNativo(evento: Event): void {
        evento.preventDefault();
        aoFechar();
    }

    async function fechar(): Promise<void> {
        aoFechar();
        await tick();
    }
</script>

<dialog bind:this={dialogo} class="sys-caixa-dialogo" aria-labelledby="gs-parecer-dialogo-titulo"
    oncancel={aoCancelarNativo} onclick={cliqueFundo}>
    <!-- Cabeçalho, corpo e rodapé no padrão único das caixas de diálogo (§6/§17). -->
    <div class="sys-painel-cabecalho">
        <div class="sys-faixa-escura">
            <h2 id="gs-parecer-dialogo-titulo">Parecer da enquete</h2>
            <p class="sys-muted">{nomeEnquete}</p>
        </div>
        <button type="button" class="sys-botao sys-botao-fantasma sys-botao-sm" onclick={fechar}>Fechar</button>
    </div>

    <form class="sys-cartao-corpo sys-dialogo-corpo" onsubmit={pedirConfirmacao}>
        {#if erro}
            <Alerta tom="erro" papel="alert">{erro}</Alerta>
        {/if}

        <label class="sys-label" for="gs-parecer-dialogo-texto">Parecer</label>
        <textarea id="gs-parecer-dialogo-texto" class="sys-area-texto" rows="6" bind:value={texto}
            aria-describedby={erro ? 'gs-parecer-dialogo-erro' : undefined}></textarea>

        <div class="sys-dialogo-rodape">
            <button type="button" class="sys-botao sys-botao-contorno" onclick={fechar}>Cancelar</button>
            <button type="submit" class="sys-botao sys-botao-primario" disabled={salvando} aria-busy={salvando}>
                Salvar parecer
            </button>
        </div>
    </form>
</dialog>

<DialogoConfirmacao
    aberto={confirmacaoAberta}
    titulo="Salvar parecer"
    mensagem={`Confirmar o parecer de "${nomeEnquete}"? A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={salvar}
    aoCancelar={() => (confirmacaoAberta = false)}
/>

