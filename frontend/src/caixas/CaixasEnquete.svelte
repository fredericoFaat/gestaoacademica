<script lang="ts">
    import { onMount, tick } from 'svelte';
    import { operationApi } from '../lib/api';
    import { aprisionarFoco } from '../lib/foco';
    import type { ConfigApp } from '../lib/mount';
    import DialogoConfirmacao from '../gestaoservicos/DialogoConfirmacao.svelte';
    import ToastStack from '../gestaoservicos/ToastStack.svelte';
    import HistoricoMovimentos from '../lib/HistoricoMovimentos.svelte';
    import MapaFluxo from '../lib/MapaFluxo.svelte';
    import { passosDoFluxo, type EtapaFluxo } from '../lib/fluxo';

    let { config }: { config: ConfigApp } = $props();

    type Caixa = 'entrada' | 'saida';
    type Situacao = 'aguardando' | 'aberta' | 'encerrada';
    type Item = {
        id: number;
        enqueteid: number;
        name: string;
        code: string;
        modalidade?: 'enquete' | 'informe';
        description?: string;
        datainicio: number;
        datafim: number;
        situacao: Situacao;
        disponivel: boolean;
        /** Entrada que sobrou depois de responder: é a caixa de análise do analista. */
        analise?: boolean;
        /** O usuário respondeu a enquete. */
        respondida?: boolean;
        /** O usuário concluiu uma tarefa do fluxo (análise ou arquivamento). */
        concluida?: boolean;
        /** Usuário é analista do tipo da enquete. */
        analista?: boolean;
        /** Usuário é destinatário pelo snapshot dos grupos. */
        destinatario?: boolean;
        /** Entrada do analista que não é destinatário: aguarda análise, não resposta. */
        paraAnalisar?: boolean;
        /** Enquete enviada ao Arquivo: aparece na entrada (pendente) ou na saída. */
        arquivamento?: boolean;
        status?: 'pendente' | 'arquivado';
    };
    type Pendente = { enqueteid: number; name: string; code: string; datainicio: number; datafim: number };
    type Pergunta = { ordem: number; tipo: string; enunciado: string; alternativas: string[] };
    type Enquete = {
        id: number;
        name: string;
        code: string;
        modalidade?: 'enquete' | 'informe';
        description?: string;
        datainicio: number;
        datafim: number;
        anonima: boolean;
        caixa: Caixa;
        situacao: Situacao;
        disponivel: boolean;
    };

    type FiltroModalidade = 'todas' | 'enquete' | 'informe';
    // Status disponíveis em cada caixa: os mesmos selos que a lista desenha.
    type FiltroStatus = 'todos' | 'aberta' | 'aguardando' | 'encerrada' | 'analise' | 'arquivo'
        | 'respondida' | 'concluida' | 'analisada' | 'arquivada';

    // Entrada e saída ficam lado a lado, cada uma com a sua lista.
    let itensPorCaixa = $state<Record<Caixa, Item[]>>({ entrada: [], saida: [] });
    // Filtro de tipo independente por caixa: esconde só a modalidade escolhida.
    let filtroPorCaixa = $state<Record<Caixa, FiltroModalidade>>({ entrada: 'todas', saida: 'todas' });
    // Filtro de status independente por caixa.
    let statusPorCaixa = $state<Record<Caixa, FiltroStatus>>({ entrada: 'todos', saida: 'todos' });
    const opcoesStatus: Record<Caixa, { valor: FiltroStatus; rotulo: string }[]> = {
        entrada: [
            { valor: 'todos', rotulo: 'Todos' },
            { valor: 'aberta', rotulo: 'Para responder' },
            { valor: 'aguardando', rotulo: 'Aguardando abertura' },
            { valor: 'encerrada', rotulo: 'Encerrada' },
            { valor: 'analise', rotulo: 'Aguardando análise' },
            { valor: 'arquivo', rotulo: 'Para arquivo' },
        ],
        saida: [
            { valor: 'todos', rotulo: 'Todos' },
            { valor: 'respondida', rotulo: 'Respondida' },
            { valor: 'concluida', rotulo: 'Tarefa concluída' },
            { valor: 'analise', rotulo: 'Em análise' },
            { valor: 'analisada', rotulo: 'Analisada' },
            { valor: 'arquivada', rotulo: 'Arquivada' },
        ],
    };
    let carregando = $state(true);
    // Avisos e erros de ação vão para o ToastStack único (AGENTS.md §7).
    let toasts: ReturnType<typeof ToastStack> | undefined = $state();

    // Enquete aberta para resposta: os dados vêm do servidor, sempre pela caixa do usuário.
    let enquete = $state<Enquete | null>(null);
    let perguntas = $state<Pergunta[]>([]);
    let respostas = $state<string[]>([]);
    let carregandoEnquete = $state(false);
    let enviando = $state(false);
    let erroEnquete = $state('');
    // Enviar resposta é uma gravação: confirma antes e registra na auditoria (§8).
    let confirmacaoAberta = $state(false);
    let painel: HTMLElement | null = $state(null);
    // Guarda quem abriu o painel para devolver o foco ao fechar (§17).
    let gatilho: HTMLElement | null = null;

    /** Carrega as duas caixas do usuário da sessão. */
    async function carregar(): Promise<void> {
        carregando = true;
        const [entrada, saida] = await Promise.all([
            operationApi<{ enquetes: Item[] }>(config.apiUrl, config.sesskey, 'caixa_listar', { caixa: 'entrada' }),
            operationApi<{ enquetes: Item[] }>(config.apiUrl, config.sesskey, 'caixa_listar', { caixa: 'saida' }),
        ]);
        carregando = false;
        if (entrada.ok && saida.ok) {
            itensPorCaixa = { entrada: entrada.enquetes, saida: saida.enquetes };
        } else {
            const falha = entrada.ok ? saida : entrada;
            toasts?.mostrar('error', falha.ok ? 'Falha ao carregar as caixas.' : falha.error);
        }
    }

    type Movimento = { id: number; origem: string | null; destino: string; timecreated: number };
    // Etapas do fluxo (sem pareceres: a Caixa só mostra etapa, responsável e situação).
    type Historico = {
        enquete: {
            name: string;
            code: string;
            modalidade?: 'enquete' | 'informe';
            description?: string;
            datainicio: number;
            datafim: number;
            anonima: boolean;
            situacao: Situacao;
            respondida: boolean;
            timecreated: number;
            criadopor: string;
        };
        etapas: EtapaFluxo[];
        etapaatual: EtapaFluxo | null;
        /** Falso para quem só respondeu: o backend já remove os nomes. */
        nomesvisiveis: boolean;
        movimentos: Movimento[];
        arquivo?: { nome: string; tamanho: number; url: string } | null;
    };
    const rotulosCaixa: Record<string, string> = { entrada: 'Caixa de entrada', saida: 'Caixa de saída', analise: 'Análise', arquivamento: 'Arquivo' };
    let historico = $state<Historico | null>(null);
    let carregandoHistorico = $state(false);
    let painelHistorico: HTMLElement | null = $state(null);
    // Botão "Detalhes" que abriu o histórico: recebe o foco de volta ao fechar (§17).
    let historicoGatilho: HTMLElement | null = null;

    /** Abre o detalhe da enquete com o histórico de movimentações do usuário. */
    async function verDetalhes(item: Item, evento: MouseEvent): Promise<void> {
        historicoGatilho = evento.currentTarget as HTMLElement;
        carregandoHistorico = true;
        historico = null;
        const r = await operationApi<Historico>(config.apiUrl, config.sesskey, 'caixa_historico', { enqueteid: item.enqueteid });
        carregandoHistorico = false;
        if (r.ok) {
            historico = r;
        } else {
            toasts?.mostrar('error', r.error);
        }
    }

    /**
     * Fecha o histórico e devolve o foco ao botão "Detalhes" que o abriu (ou ao
     * atalho da página, se a linha sumiu). Com o painel de resposta aberto, o
     * foco vai para o painel: a lista está atrás dele e não pode receber foco.
     */
    async function fecharDetalhes(): Promise<void> {
        const alvo = historicoGatilho?.isConnected ? historicoGatilho : gatilho;
        historico = null;
        await tick();
        if (enquete) {
            painel?.focus();
        } else {
            alvo?.focus();
        }
        historicoGatilho = null;
    }

    function dataHora(ts: number): string {
        return ts ? new Date(ts * 1000).toLocaleString('pt-BR') : '—';
    }

    /** Busca a enquete e as perguntas do modelo e abre o painel de resposta. */
    async function abrir(item: Item): Promise<void> {
        // A lista já sabe a janela; o servidor revalida de qualquer forma.
        if (!item.disponivel) return;
        erroEnquete = '';
        gatilho = document.activeElement instanceof HTMLElement ? document.activeElement : null;
        carregandoEnquete = true;
        const r = await operationApi<{ enquete: Enquete; perguntas: Pergunta[] }>(
            config.apiUrl, config.sesskey, 'caixa_obter', { enqueteid: item.enqueteid },
        );
        carregandoEnquete = false;
        if (!r.ok) {
            toasts?.mostrar('error', r.error);
            return;
        }
        enquete = r.enquete;
        perguntas = r.perguntas;
        respostas = perguntas.map(() => '');
        await tick();
        painel?.focus();
    }

    /** Fecha o painel sem gravar nada; o histórico aberto continua (§12). */
    function fechar(): void {
        confirmacaoAberta = false;
        enquete = null;
        perguntas = [];
        respostas = [];
        erroEnquete = '';
        const anterior = gatilho;
        gatilho = null;
        void tick().then(() => {
            // Com o histórico aberto, o foco vai para ele em vez de voltar ao
            // botão da lista, que fica atrás das camadas.
            if (historico) {
                painelHistorico?.focus();
                return;
            }
            anterior?.focus();
        });
    }

    /**
     * Esc em camadas: primeiro o histórico, depois o painel de resposta. Com um
     * <dialog> de confirmação aberto, o Esc pertence a ele; com o painel aberto,
     * o Tab fica preso nas camadas (§8, §12 e §17).
     */
    function aoTeclar(evento: KeyboardEvent): void {
        if (document.querySelector('dialog[open]')) return;
        if (enquete && evento.key === 'Tab') {
            aprisionarFoco(evento, [painel, painelHistorico], painel);
            return;
        }
        if (evento.key === 'Escape' && historico) {
            evento.preventDefault();
            void fecharDetalhes();
            return;
        }
        if (evento.key === 'Escape' && enquete) {
            evento.preventDefault();
            fechar();
        }
    }

    /** Valida as respostas e abre a confirmação; o envio só ocorre depois do aceite. */
    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        if (!enquete || enviando) return;
        erroEnquete = '';
        if (respostas.some((valor) => valor.trim() === '')) {
            erroEnquete = 'Responda todas as perguntas antes de enviar.';
            return;
        }
        confirmacaoAberta = true;
    }

    /** Envia as respostas na ordem das perguntas. O servidor revalida tudo. */
    async function responder(): Promise<void> {
        if (!enquete) return;
        erroEnquete = '';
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
        toasts?.mostrar('success', 'Resposta enviada.');
        await carregar();
    }

    /** Item entra no filtro da caixa: "todas" aceita enquete e informe. */
    function pertenceAoFiltro(item: Item, filtro: FiltroModalidade): boolean {
        return filtro === 'todas' || (item.modalidade ?? 'enquete') === filtro;
    }

    /** Status efetivo da entrada, na mesma prioridade dos selos da lista. */
    function statusEntrada(item: Item): FiltroStatus {
        if (item.arquivamento) return 'arquivo';
        if (item.paraAnalisar || item.analise) return 'analise';
        return item.situacao;
    }

    /** A saída mostra mais de um selo por item: o filtro aceita qualquer um deles. */
    function correspondeStatus(item: Item, cx: Caixa, filtro: FiltroStatus): boolean {
        if (filtro === 'todos') return true;
        if (cx === 'entrada') return statusEntrada(item) === filtro;
        const arquivada = item.status === 'arquivado';
        if (filtro === 'arquivada') return arquivada;
        if (filtro === 'analisada') return Boolean(item.arquivamento) && !arquivada;
        if (filtro === 'respondida') return Boolean(item.respondida);
        if (filtro === 'concluida') return Boolean(item.concluida);
        // "Em análise": o fluxo ainda não chegou ao arquivamento.
        return !item.arquivamento && !arquivada;
    }

    /** Texto do vazio da caixa, distinguindo lista sem itens de filtro sem resultado. */
    function textoVazioCaixa(cx: Caixa, total: number): string {
        if (total > 0) return 'Nenhum registro com os filtros selecionados.';
        return cx === 'entrada' ? 'Nenhuma enquete para responder.' : 'Nenhuma enquete respondida ou concluída.';
    }

    /** Data curta para o período de resposta. */
    function data(ts: number): string {
        return ts ? new Date(ts * 1000).toLocaleDateString('pt-BR') : '—';
    }

    /** Texto do período de resposta da enquete. */
    function periodo(item: Item | Pendente): string {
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

<div class="gs-caixas">    <div class="gs-colunas">
    {#each ['entrada', 'saida'] as const as cx (cx)}
    {@const itens = itensPorCaixa[cx]}
    {@const visiveis = itens.filter((item) =>
        pertenceAoFiltro(item, filtroPorCaixa[cx]) && correspondeStatus(item, cx, statusPorCaixa[cx]))}
    <section class="gs-coluna" aria-labelledby={`gs-cx-${cx}`}>
        <div class="gs-coluna-topo">
            <h3 id={`gs-cx-${cx}`}>{rotulosCaixa[cx]}</h3>
            <div class="gs-filtros">
                <label class="gs-filtro">
                    <span>Tipo</span>
                    <select class="sys-select sys-select-sm" bind:value={filtroPorCaixa[cx]}
                        aria-label={`Filtrar ${rotulosCaixa[cx]} por tipo`}>
                        <option value="todas">Enquetes e informes</option>
                        <option value="enquete">Enquetes</option>
                        <option value="informe">Informes</option>
                    </select>
                </label>
                <label class="gs-filtro">
                    <span>Status</span>
                    <select class="sys-select sys-select-sm" bind:value={statusPorCaixa[cx]}
                        aria-label={`Filtrar ${rotulosCaixa[cx]} por status`}>
                        {#each opcoesStatus[cx] as opcao (opcao.valor)}
                            <option value={opcao.valor}>{opcao.rotulo}</option>
                        {/each}
                    </select>
                </label>
            </div>
        </div>
    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else if visiveis.length === 0}
        <p class="sys-vazio">{textoVazioCaixa(cx, itens.length)}</p>
    {:else}
        <ul class="gs-lista-caixa" aria-label={rotulosCaixa[cx]}>
            {#each visiveis as item (item.arquivamento ? `arq-${item.enqueteid}` : item.id)}
                <li class="gs-item">
                    <div class="gs-item-texto">
                        <strong>{item.name}</strong>
                        {#if item.modalidade === 'informe'}
                            <span class="sys-badge sys-badge-info">Informe</span>
                            <span class="sys-muted">{item.code}{item.description ? ` · ${item.description}` : ''}</span>
                        {:else}
                            <span class="sys-muted">{item.code} · {periodo(item)}</span>
                        {/if}
                    </div>
                    {#if item.arquivamento && cx === 'entrada'}
                        <span class="sys-badge sys-badge-warning"
                            title="Enquete analisada: esta entrada é para o arquivamento.">Para arquivo</span>
                        <a class="sys-btn sys-btn-primary sys-btn-sm" href={String(config.arquivoUrl)}>
                            Arquivar<span class="sr-only"> {item.name}</span>
                        </a>
                    {:else if cx === 'entrada'}
                        {#if item.paraAnalisar || item.analise}
                            <span class="sys-badge sys-badge-info"
                                title="Enquete respondida: esta entrada é para a sua análise.">Aguardando análise</span>
                            <a class="sys-btn sys-btn-primary sys-btn-sm" href={String(config.analisesUrl)}>
                                Analisar<span class="sr-only"> {item.name}</span>
                            </a>
                        {:else}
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
                        {/if}
                    {:else}
                        {@const arquivada = item.status === 'arquivado'}
                        {@const analisada = Boolean(item.arquivamento)}
                        {@const rotulo = [
                            item.respondida ? 'Respondida' : '',
                            item.concluida ? 'tarefa concluída' : '',
                            analisada ? 'analisada' : 'em análise',
                            arquivada ? 'arquivada' : 'para arquivo',
                        ].filter(Boolean).join(', ')}
                        <span class="gs-etapas" aria-label={`Situação: ${rotulo}`}>
                            {#if item.respondida}
                                <span class="sys-badge sys-badge-success">Respondida</span>
                            {/if}
                            {#if item.concluida}
                                <span class="sys-badge sys-badge-success">Tarefa concluída</span>
                            {/if}
                            <span class={analisada ? 'sys-badge sys-badge-success' : 'sys-badge sys-badge-warning'}>{analisada ? 'Analisada' : 'Em análise'}</span>
                            <span class={arquivada ? 'sys-badge sys-badge-success' : 'sys-badge sys-badge-ghost'}>{arquivada ? 'Arquivada' : 'Para arquivo'}</span>
                        </span>
                    {/if}
                    <button type="button" class="sys-btn sys-btn-ghost sys-btn-sm"
                        onclick={(evento) => verDetalhes(item, evento)}>
                        Detalhes<span class="sr-only"> {item.name}</span>
                    </button>
                </li>
            {/each}
        </ul>
    {/if}
    </section>
    {/each}
    </div>

{#if carregandoHistorico || historico}
    <div class="sys-drawer-direita" role="dialog" aria-labelledby="gs-historico-titulo" tabindex="-1"
        bind:this={painelHistorico}>
        <div class="sys-drawer-cabecalho">
            <div class="sys-faixa-escura">
                <h2 id="gs-historico-titulo">{historico?.enquete.name ?? 'Detalhes'}</h2>
            </div>
            <button type="button" class="sys-btn sys-btn-ghost sys-btn-sm" onclick={fecharDetalhes}>Fechar</button>
        </div>
        <div class="sys-drawer-corpo gs-detalhe">
        {#if carregandoHistorico}
            <p class="sys-muted" role="status" aria-busy="true">Carregando detalhes…</p>
        {:else if historico}
            {#if historico.enquete.modalidade === 'informe'}
                <p class="sys-muted">{historico.enquete.code} · Informe</p>
                {#if historico.enquete.description}
                    <p>{historico.enquete.description}</p>
                {/if}
                {#if historico.arquivo}
                    <p><a class="sys-btn sys-btn-outline sys-btn-sm" href={historico.arquivo.url}>Abrir anexo</a></p>
                {/if}
            {:else}
                <p class="sys-muted">{historico.enquete.code} · {data(historico.enquete.datainicio)} a {data(historico.enquete.datafim)} · {historico.enquete.respondida ? 'Respondida' : 'Não respondida'}{historico.enquete.anonima ? ' · Anônima' : ''}</p>
            {/if}
            <MapaFluxo id="gs-caixa-mapa"
                passos={passosDoFluxo({
                    timecreated: historico.enquete.timecreated,
                    criadopor: historico.enquete.criadopor,
                    etapas: historico.etapas,
                    etapaatual: historico.etapaatual,
                    nomesvisiveis: historico.nomesvisiveis,
                })}
                descricao="Onde a enquete está no fluxo de análise e arquivamento."
                vazio="A enquete ainda não possui etapas." />
            <HistoricoMovimentos id="gs-caixa-historico" movimentos={historico.movimentos} />
        {/if}
        </div>
    </div>
{/if}

{#if enquete}
    <div class="sys-drawer-esquerda" role="dialog" aria-labelledby="gs-caixa-titulo" tabindex="-1" bind:this={painel}>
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
                <form class="gs-campos" onsubmit={pedirConfirmacao}>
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
</div>

<DialogoConfirmacao
    aberto={confirmacaoAberta}
    titulo="Enviar resposta"
    mensagem={`Confirmar o envio das respostas de "${enquete?.name ?? ''}"? Depois de enviadas, elas não podem ser alteradas. A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Enviar"
    aoConfirmar={() => {
        confirmacaoAberta = false;
        void responder();
    }}
    aoCancelar={() => (confirmacaoAberta = false)}
/>

{#if carregandoEnquete}
    <p class="sr-only" role="status">Carregando enquete…</p>
{/if}

<ToastStack bind:this={toasts} />

<style>
    .gs-etapas {
        display: inline-flex;
        flex-wrap: wrap;
        gap: 0.3rem;
    }

    .gs-caixas {
        display: grid;
        gap: 1rem;
    }
    .gs-colunas {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 1rem;
        align-items: start;
    }
    .gs-coluna {
        display: grid;
        gap: 0.5rem;
        min-width: 0;
    }
    .gs-coluna-topo {
        display: flex;
        align-items: flex-end;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 0.75rem;
    }
    .gs-filtros {
        display: flex;
        flex-wrap: wrap;
        gap: 0.6rem;
    }
    .gs-filtro {
        display: flex;
        flex-direction: column;
        gap: 0.25rem;
        font-size: 0.8rem;
        color: var(--sys-muted);
    }
    @media (max-width: 900px) {
        .gs-colunas {
            grid-template-columns: minmax(0, 1fr);
        }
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
