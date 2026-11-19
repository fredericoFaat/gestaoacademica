<script lang="ts">
    import SeloNovo from './SeloNovo.svelte';
    import { ehNovo, type VistoAnterior } from './novidades';
    import { onMount } from 'svelte';
    import Alerta from './ui/Alerta.svelte';
    import { operationApi } from './api';
    import type { ConfigApp } from './mount';
    import { dataHora } from './datas';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';

    /**
     * Troca de informações do informe durante a análise (AGENTS.md §11).
     *
     * O responsável pela etapa de análise e quem encaminhou o informe acrescentam
     * uma informação (input) e reenviam o registro ao outro: o reenvio não move
     * caixas, o informe continua na entrada do analista e, concluída a análise, o
     * fluxo segue normalmente.
     *
     * Aparece no modal de análise do informe (AnalisesEnquete).
     */
    type Reenvio = {
        id: number;
        title: string;
        texto: string;
        usuario: string;
        destinatario: string;
        timecreated: number;
    };

    let { config, informeid, aoReenviar = null, aoCancelar = null, aoErro = null, vistoAnterior = null, mostrarTitulo = true, mostrarCabecalho = true }: {
        config: ConfigApp;
        informeid: number;
        /** O que o usuário já tinha visto: as informações depois dela ganham o selo "Nova". */
        vistoAnterior?: VistoAnterior;
        /** Mostra o título numerado ("Informação N"); o Verificar esconde. */
        mostrarTitulo?: boolean;
        /**
         * Mostra o cabeçalho "Reenvios do formulário" do bloco; os modais com
         * seções numeradas (gs-fm-secao) escondem, porque a seção já tem o título.
         */
        mostrarCabecalho?: boolean;
        /** Chamado depois do reenvio, para a tela recarregar o informe. */
        aoReenviar?: (() => void | Promise<void>) | null;
        /** Botão Cancelar do rodapé (o modal de análise não tem rodapé próprio). */
        aoCancelar?: (() => void) | null;
        aoErro?: ((mensagem: string) => void) | null;
    } = $props();

    /** Ids únicos: o bloco pode aparecer em mais de uma camada da página. */
    const sufixo = Math.random().toString(36).slice(2, 8);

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
            erro = 'Informe o que será acrescentado ao formulário.';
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
        await aoReenviar?.();
    }

    onMount(carregar);
</script>

{#if carregando}
    <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
{:else}
    {#if erro}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {/if}

    <section aria-labelledby={mostrarCabecalho ? `gs-reenvio-lista-titulo-${sufixo}` : undefined}
        aria-label={mostrarCabecalho ? undefined : 'Reenvios do formulário'}>
        {#if mostrarCabecalho}
            <h4 id={`gs-reenvio-lista-titulo-${sufixo}`} class="sys-cartao-titulo">Reenvios do formulário</h4>
        {/if}
        {#if reenvios.length === 0}
            <p class="sys-muted">O formulário não foi reenviado durante a análise.</p>
        {:else}
            <ul class="gs-reenvio-lista">
                {#each reenvios as reenvio (reenvio.id)}
                    <li>
                        <p class="gs-reenvio-meta">
                            {reenvio.usuario}{reenvio.destinatario ? ` → ${reenvio.destinatario}` : ''} · {dataHora(reenvio.timecreated)}
                            {#if !mostrarTitulo && ehNovo({ reenvioid: reenvio.id }, vistoAnterior)} <SeloNovo />{/if}
                        </p>
                        {#if mostrarTitulo}
                            <p class="gs-reenvio-titulo">{reenvio.title}{#if ehNovo({ reenvioid: reenvio.id }, vistoAnterior)} <SeloNovo />{/if}</p>
                        {/if}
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
                    placeholder="Acrescente a nova informação ao formulário." />
            </label>
            {#if !destinatario}
                <p class="sys-muted gs-reenvio-destino">
                    Não há destinatário para reenviar o formulário neste momento.
                </p>
            {/if}
            <div class="sys-dialogo-rodape">
                {#if aoCancelar}
                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm"
                        onclick={aoCancelar}>Cancelar</button>
                {/if}
                <button type="submit" class="sys-botao sys-botao-primario sys-botao-sm"
                    disabled={enviando || destinatario === ''}>
                    {enviando ? 'Reenviando…' : 'Reenviar formulário'}
                </button>
            </div>
        </form>
    {:else}
        <p class="sys-muted">
            {#if analisada}
                A análise do formulário já foi concluída: não é possível acrescentar informações.
            {:else}
                O formulário não está em análise para você: só o responsável pela análise atual e quem
                encaminhou o formulário podem acrescentar informações.
            {/if}
        </p>
        {#if aoCancelar}
            <div class="sys-dialogo-rodape">
                <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm"
                    onclick={aoCancelar}>Fechar</button>
            </div>
        {/if}
    {/if}
{/if}

<DialogoConfirmacao
    aberto={confirmar}
    titulo="Reenviar formulário"
    mensagem={`Acrescentar a nova informação ao formulário e reenviá-lo${destinatario ? ` a ${destinatario}` : ''}? O formulário continua na caixa de entrada da análise.`}
    textoConfirmar="Reenviar"
    aoConfirmar={enviar}
    aoCancelar={() => (confirmar = false)}
/>

<style>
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
    form {
        display: grid;
        gap: 0.6rem;
    }
</style>
