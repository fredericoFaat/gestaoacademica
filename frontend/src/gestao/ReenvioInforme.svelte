<script lang="ts">
    import { onMount, tick } from 'svelte';
    import Alerta from '../lib/ui/Alerta.svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import { dataHora } from '../lib/datas';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';

    /**
     * Troca de informações do informe durante a análise (AGENTS.md §11).
     *
     * O responsável pela etapa de análise e quem encaminhou o informe acrescentam
     * uma informação (input) e reenviam o registro ao outro: o reenvio não move
     * caixas, o informe continua na entrada do analista e, concluída a análise, o
     * fluxo segue normalmente.
     */
    type Reenvio = {
        id: number;
        title: string;
        texto: string;
        usuario: string;
        destinatario: string;
        timecreated: number;
    };

    let { config, informeid, nome, aoFechar, aoReenviar, aoErro }: {
        config: ConfigApp;
        informeid: number;
        /** Título do informe, mostrado no cabeçalho do diálogo. */
        nome: string;
        aoFechar: () => void;
        /** Chamado depois do reenvio, para a tela recarregar o informe. */
        aoReenviar: () => void | Promise<void>;
        aoErro?: (mensagem: string) => void;
    } = $props();

    let dialogo: HTMLDialogElement | undefined = $state();
    let reenvios = $state<Reenvio[]>([]);
    let destinatario = $state('');
    let podereenviar = $state(false);
    /** Análise concluída: o informe está analisado e não recebe mais informação. */
    let analisada = $state(false);
    let carregando = $state(true);
    let enviando = $state(false);
    let erro = $state('');
    let texto = $state('');
    let confirmar = $state(false);

    /** Carrega as informações já acrescentadas e para quem o reenvio vai agora. */
    async function carregar(): Promise<void> {
        carregando = true;
        const r = await operationApi<{
            reenvios: Reenvio[]; podereenviar: boolean; destinatario: string; analisada: boolean;
        }>(config.apiUrl, config.sesskey, 'informe_reenvio_listar', { id: informeid });
        carregando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        reenvios = r.reenvios;
        podereenviar = r.podereenviar;
        destinatario = r.destinatario;
        analisada = r.analisada === true;
    }

    /** O envio é confirmado antes de gravar (§9). */
    function abrirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        if (texto.trim() === '') {
            erro = 'Informe o que será acrescentado ao informe.';
            return;
        }
        erro = '';
        confirmar = true;
    }

    async function enviar(): Promise<void> {
        confirmar = false;
        enviando = true;
        // O título da informação é gerado pelo servidor ("Informação N"): a tela
        // pede só o texto que será acrescentado ao informe.
        const r = await operationApi<{ reenvios: Reenvio[] }>(config.apiUrl, config.sesskey, 'informe_reenviar', {
            id: informeid,
            title: '',
            texto: texto.trim(),
        });
        enviando = false;
        if (!r.ok) {
            erro = r.error;
            aoErro?.(r.error);
            return;
        }
        reenvios = r.reenvios;
        texto = '';
        await aoReenviar();
        await fechar();
    }

    async function fechar(): Promise<void> {
        if (dialogo?.open) {
            dialogo.close();
        }
        await tick();
        aoFechar();
    }

    onMount(async () => {
        await carregar();
        await tick();
        dialogo?.showModal();
    });
</script>

<!-- Cabeçalho, corpo e rodapé no padrão único das caixas de diálogo (§6). -->
<dialog bind:this={dialogo} class="sys-caixa-dialogo gs-reenvio" aria-labelledby="gs-reenvio-titulo"
    oncancel={(evento) => {
        evento.preventDefault();
        void fechar();
    }}>
    <div class="sys-painel-cabecalho">
        <div class="sys-faixa-escura">
            <h2 id="gs-reenvio-titulo">Acrescentar informação ao informe</h2>
            <p class="sys-muted">{nome}</p>
        </div>
        <button type="button" class="sys-botao sys-botao-fantasma sys-botao-sm" onclick={fechar}>Fechar</button>
    </div>
    <div class="sys-cartao-corpo sys-dialogo-corpo">
        {#if carregando}
            <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
        {:else}
            {#if erro}
                <Alerta tom="erro" papel="alert">{erro}</Alerta>
            {/if}

            <section aria-labelledby="gs-reenvio-lista-titulo">
                <h4 id="gs-reenvio-lista-titulo" class="sys-cartao-titulo">Reenvios do informe</h4>
                <p class="sys-muted">
                    Cada informação acrescentada reenvia o informe à outra ponta do fluxo; a lista
                    mostra o que foi enviado e recebido até aqui.
                </p>
                {#if reenvios.length === 0}
                    <p class="sys-muted">O informe não foi reenviado durante a análise.</p>
                {:else}
                    <ul class="gs-reenvio-lista">
                        {#each reenvios as reenvio (reenvio.id)}
                            <li>
                                <p class="gs-reenvio-meta">
                                    {reenvio.usuario}{reenvio.destinatario ? ` → ${reenvio.destinatario}` : ''} · {dataHora(reenvio.timecreated)}
                                </p>
                                <p class="gs-reenvio-titulo">{reenvio.title}</p>
                                <p class="gs-reenvio-texto">{reenvio.texto}</p>
                            </li>
                        {/each}
                    </ul>
                {/if}
            </section>

            {#if podereenviar}
                <form class="gs-campos" onsubmit={abrirConfirmacao}>
                    <label class="gs-campo-rotulo">
                        <span class="sys-label">Informação</span>
                        <input class="sys-campo" type="text" required bind:value={texto}
                            placeholder="Acrescente a nova informação ao informe." />
                    </label>
                    <p class="sys-muted gs-reenvio-destino">
                        {#if destinatario}
                            O informe será reenviado a {destinatario}, que poderá acrescentar outra informação
                            e devolvê-lo. Ele continua na sua caixa de entrada e, concluída a análise, segue o
                            fluxo normalmente.
                        {:else}
                            Não há destinatário para reenviar o informe neste momento.
                        {/if}
                    </p>
                    <div class="sys-dialogo-rodape">
                        <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" onclick={fechar}>Cancelar</button>
                        <button type="submit" class="sys-botao sys-botao-primario sys-botao-sm"
                            disabled={enviando || destinatario === ''}>
                            {enviando ? 'Reenviando…' : 'Reenviar informe'}
                        </button>
                    </div>
                </form>
            {:else}
                <p class="sys-muted">
                    {#if analisada}
                        A análise do informe já foi concluída: não é possível acrescentar informações.
                    {:else}
                        O informe não está em análise para você: só o responsável pela análise atual e quem
                        encaminhou o informe podem acrescentar informações.
                    {/if}
                </p>
                <div class="sys-dialogo-rodape">
                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" onclick={fechar}>Fechar</button>
                </div>
            {/if}
        {/if}
    </div>
</dialog>

<DialogoConfirmacao
    aberto={confirmar}
    titulo="Reenviar informe"
    mensagem={`Acrescentar a nova informação ao informe e reenviá-lo${destinatario ? ` a ${destinatario}` : ''}? O informe continua na caixa de entrada da análise.`}
    textoConfirmar="Reenviar"
    aoConfirmar={enviar}
    aoCancelar={() => (confirmar = false)}
/>

<style>
    .gs-reenvio {
        width: min(640px, calc(100vw - 2rem));
        max-height: calc(100vh - 3rem);
        overflow-y: auto;
    }
    .gs-campo-rotulo {
        display: grid;
        gap: 0.35rem;
    }
    .gs-reenvio-lista {
        list-style: none;
        margin: 0;
        padding: 0;
        display: grid;
        gap: 0.5rem;
    }
    .gs-reenvio-lista > li {
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        padding: 0.5rem 0.75rem;
        display: grid;
        gap: 0.25rem;
    }
    .gs-reenvio-meta {
        margin: 0;
        font-size: 0.8125rem;
        color: var(--sys-muted);
    }
    .gs-reenvio-titulo {
        margin: 0;
        font-weight: 650;
    }
    .gs-reenvio-texto {
        margin: 0;
        white-space: pre-wrap;
    }
    .gs-reenvio-destino {
        margin: 0;
    }
</style>
