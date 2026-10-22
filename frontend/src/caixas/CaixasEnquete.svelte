<script lang="ts">
    import { onMount, tick } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';

    let { config }: { config: ConfigApp } = $props();

    type Caixa = 'entrada' | 'saida';
    type Situacao = 'aguardando' | 'aberta' | 'encerrada';
    type Item = {
        id: number;
        enqueteid: number;
        name: string;
        code: string;
        datainicio: number;
        datafim: number;
        situacao: Situacao;
        disponivel: boolean;
    };
    type Pergunta = { ordem: number; tipo: string; enunciado: string; alternativas: string[] };
    type Enquete = {
        id: number;
        name: string;
        code: string;
        datainicio: number;
        datafim: number;
        anonima: boolean;
        caixa: Caixa;
        situacao: Situacao;
        disponivel: boolean;
    };

    let caixaAtiva = $state<Caixa>('entrada');
    let itens = $state<Item[]>([]);
    let carregando = $state(true);
    let erro = $state('');
    let aviso = $state('');

    // Enquete aberta para resposta: os dados vêm do servidor, sempre pela caixa do usuário.
    let enquete = $state<Enquete | null>(null);
    let perguntas = $state<Pergunta[]>([]);
    let respostas = $state<string[]>([]);
    let carregandoEnquete = $state(false);
    let enviando = $state(false);
    let erroEnquete = $state('');
    let painel: HTMLElement | null = $state(null);
    // Guarda quem abriu o painel para devolver o foco ao fechar (§17).
    let gatilho: HTMLElement | null = null;

    /** Carrega as enquetes da caixa escolhida, sempre do usuário da sessão. */
    async function carregar(): Promise<void> {
        carregando = true;
        const r = await operationApi<{ enquetes: Item[] }>(config.apiUrl, config.sesskey, 'caixa_listar', { caixa: caixaAtiva });
        carregando = false;
        if (r.ok) {
            itens = r.enquetes;
        } else {
            erro = r.error;
        }
    }

    /** Troca a caixa mostrada, sem alterar nada no servidor. */
    function trocar(caixa: Caixa): void {
        if (caixaAtiva === caixa) return;
        caixaAtiva = caixa;
        erro = '';
        aviso = '';
        void carregar();
    }

    /** Busca a enquete e as perguntas do modelo e abre o painel de resposta. */
    async function abrir(item: Item): Promise<void> {
        // A lista já sabe a janela; o servidor revalida de qualquer forma.
        if (!item.disponivel) return;
        erro = '';
        aviso = '';
        erroEnquete = '';
        gatilho = document.activeElement instanceof HTMLElement ? document.activeElement : null;
        carregandoEnquete = true;
        const r = await operationApi<{ enquete: Enquete; perguntas: Pergunta[] }>(
            config.apiUrl, config.sesskey, 'caixa_obter', { enqueteid: item.enqueteid },
        );
        carregandoEnquete = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        enquete = r.enquete;
        perguntas = r.perguntas;
        respostas = perguntas.map(() => '');
        await tick();
        painel?.focus();
    }

    /** Fecha o painel sem gravar nada. */
    function fechar(): void {
        enquete = null;
        perguntas = [];
        respostas = [];
        erroEnquete = '';
        const anterior = gatilho;
        gatilho = null;
        void tick().then(() => anterior?.focus());
    }

    /** Esc fecha somente o painel de resposta. */
    function aoTeclar(evento: KeyboardEvent): void {
        if (evento.key === 'Escape' && enquete) {
            fechar();
        }
    }

    /** Envia as respostas na ordem das perguntas. O servidor revalida tudo. */
    async function responder(evento: SubmitEvent): Promise<void> {
        evento.preventDefault();
        if (!enquete) return;
        erroEnquete = '';
        if (respostas.some((valor) => valor.trim() === '')) {
            erroEnquete = 'Responda todas as perguntas antes de enviar.';
            return;
        }
        enviando = true;
        const r = await operationApi(config.apiUrl, config.sesskey, 'caixa_responder', {
            enqueteid: enquete.id,
            respostas,
        });
        enviando = false;
        if (!r.ok) {
            erroEnquete = r.error;
            return;
        }
        fechar();
        aviso = 'Resposta enviada.';
        caixaAtiva = 'saida';
        await carregar();
    }

    /** Data curta para o período de resposta. */
    function data(ts: number): string {
        return ts ? new Date(ts * 1000).toLocaleDateString('pt-BR') : '—';
    }

    /** Texto do período de resposta da enquete. */
    function periodo(item: Item): string {
        return `${data(item.datainicio)} a ${data(item.datafim)}`;
    }

    /** Rótulo da janela de resposta para o badge da lista. */
    function rotuloSituacao(situacao: Situacao): string {
        if (situacao === 'aguardando') return 'Aguarda abertura';
        if (situacao === 'encerrada') return 'Encerrada';
        return 'Aberta';
    }

    onMount(carregar);
</script>

<svelte:window onkeydown={aoTeclar} />

<div class="gs-caixas">
    <div class="gs-cards" role="group" aria-label="Caixas de enquete">
        <button type="button" class="sys-card gs-card" aria-pressed={caixaAtiva === 'entrada'}
            class:gs-card-ativo={caixaAtiva === 'entrada'} onclick={() => trocar('entrada')}>
            <h3>Caixa de entrada</h3>
        </button>
        <button type="button" class="sys-card gs-card" aria-pressed={caixaAtiva === 'saida'}
            class:gs-card-ativo={caixaAtiva === 'saida'} onclick={() => trocar('saida')}>
            <h3>Caixa de saída</h3>
        </button>
    </div>

    {#if erro}
        <div class="sys-alert sys-alert-error" role="alert">{erro}</div>
    {/if}
    {#if aviso}
        <div class="sys-alert sys-alert-success" role="status">{aviso}</div>
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else if itens.length === 0}
        <p class="sys-vazio">Nenhuma enquete {caixaAtiva === 'entrada' ? 'para responder' : 'respondida'}.</p>
    {:else}
        <ul class="gs-lista-caixa" aria-label={caixaAtiva === 'entrada' ? 'Caixa de entrada' : 'Caixa de saída'}>
            {#each itens as item (item.id)}
                <li class="gs-item">
                    <div class="gs-item-texto">
                        <strong>{item.name}</strong>
                        <span class="sys-muted">{item.code} · {periodo(item)}</span>
                    </div>
                    {#if caixaAtiva === 'entrada'}
                        {#if item.situacao !== 'aberta'}
                            <span class={item.situacao === 'aguardando'
                                ? 'sys-badge sys-badge-warning'
                                : 'sys-badge sys-badge-ghost'}>
                                {rotuloSituacao(item.situacao)}
                            </span>
                        {/if}
                        <button type="button" class="sys-btn sys-btn-outline sys-btn-primary sys-btn-sm"
                            disabled={!item.disponivel}
                            title={item.disponivel ? undefined : rotuloSituacao(item.situacao)}
                            onclick={() => abrir(item)}>
                            Responder<span class="sr-only"> {item.name}</span>
                        </button>
                    {:else}
                        <span class="sys-badge sys-badge-success">Respondida</span>
                    {/if}
                </li>
            {/each}
        </ul>
    {/if}
</div>

{#if enquete}
    <div class="sys-drawer-direita" role="dialog" aria-labelledby="gs-caixa-titulo" tabindex="-1" bind:this={painel}>
        <div class="sys-drawer-cabecalho">
            <div class="sys-faixa-escura">
                <h2 id="gs-caixa-titulo">{enquete.name}</h2>
                <p class="sys-muted">{enquete.code} · {data(enquete.datainicio)} a {data(enquete.datafim)}</p>
            </div>
            <button type="button" class="sys-btn sys-btn-ghost sys-btn-sm" onclick={fechar}>Fechar</button>
        </div>

        <div class="sys-drawer-corpo gs-caixa-form">
            {#if erroEnquete}
                <div class="sys-alert sys-alert-error" role="alert">{erroEnquete}</div>
            {/if}

            {#if enquete.anonima}
                <p class="sys-muted">Enquete anônima: sua resposta não é vinculada ao seu usuário.</p>
            {/if}

            {#if enquete.situacao !== 'aberta'}
                <div class="sys-alert sys-alert-warning" role="alert">
                    {enquete.situacao === 'encerrada'
                        ? 'Esta enquete já foi encerrada e não aceita mais respostas.'
                        : 'Esta enquete ainda não está aberta para respostas.'}
                </div>
            {:else}
                <form class="gs-campos" onsubmit={responder}>
                    {#each perguntas as pergunta, i (i)}
                        <fieldset class="gs-pergunta">
                            <legend>{pergunta.ordem}. {pergunta.enunciado}</legend>

                            {#if pergunta.tipo === 'longa'}
                                <label class="sys-label" for={`gs-r-${i}`}>Resposta</label>
                                <textarea id={`gs-r-${i}`} class="sys-textarea" rows="4" required
                                    value={respostas[i]}
                                    oninput={(e) => (respostas[i] = e.currentTarget.value)}></textarea>
                            {:else if pergunta.tipo === 'numerica'}
                                <label class="sys-label" for={`gs-r-${i}`}>Número</label>
                                <input id={`gs-r-${i}`} class="sys-input" type="number" step="any" required
                                    value={respostas[i]}
                                    oninput={(e) => (respostas[i] = e.currentTarget.value)} />
                            {:else if pergunta.alternativas.length > 0}
                                <div class="gs-alternativas">
                                    {#each pergunta.alternativas as alternativa (alternativa)}
                                        <label class="gs-alternativa">
                                            <input type="radio" name={`gs-r-${i}`} value={alternativa} required
                                                checked={respostas[i] === alternativa}
                                                onchange={() => (respostas[i] = alternativa)} />
                                            {alternativa}
                                        </label>
                                    {/each}
                                </div>
                            {:else}
                                <label class="sys-label" for={`gs-r-${i}`}>Resposta</label>
                                <input id={`gs-r-${i}`} class="sys-input" type="text" required
                                    value={respostas[i]}
                                    oninput={(e) => (respostas[i] = e.currentTarget.value)} />
                            {/if}
                        </fieldset>
                    {/each}

                    <div class="gs-rodape">
                        <button type="submit" class="sys-btn sys-btn-primary" disabled={enviando} aria-busy={enviando}>
                            Enviar resposta
                        </button>
                    </div>
                </form>
            {/if}
        </div>
    </div>
{/if}

{#if carregandoEnquete}
    <p class="sr-only" role="status">Carregando enquete…</p>
{/if}

<style>
    .gs-caixas {
        display: grid;
        gap: 1rem;
    }
    .gs-cards {
        display: grid;
        grid-template-columns: repeat(2, 1fr);
        gap: 1rem;
    }
    .gs-card {
        text-align: left;
        cursor: pointer;
        padding: 1rem;
    }
    .gs-card-ativo {
        outline: 2px solid var(--sys-dark);
        outline-offset: 2px;
    }
    .gs-lista-caixa {
        display: grid;
        gap: 0.5rem;
        list-style: none;
        padding: 0;
        margin: 0;
    }
    .gs-item {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.75rem;
        padding: 0.75rem 1rem;
        background: var(--sys-superficie);
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
    }
    .gs-item-texto {
        display: grid;
        gap: 0.15rem;
    }
    .gs-caixa-form {
        display: grid;
        gap: 1rem;
    }
    .gs-campos {
        display: grid;
        gap: 1rem;
    }
    .gs-pergunta {
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        padding: 0.75rem;
        display: grid;
        gap: 0.5rem;
    }
    .gs-pergunta legend {
        font-weight: 650;
        padding: 0 0.35rem;
    }
    .gs-alternativas {
        display: grid;
        gap: 0.35rem;
    }
    .gs-alternativa {
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }
    .gs-rodape {
        display: flex;
        justify-content: flex-end;
        gap: 0.6rem;
    }
</style>
