<script lang="ts">
    import { tick } from 'svelte';
    import { operationApi } from '../lib/api';
    import { aprisionarFoco } from '../lib/foco';
    import type { ConfigApp } from '../lib/mount';
    import ToastStack from '../gestaoservicos/ToastStack.svelte';
    import DialogoConfirmacao from '../gestaoservicos/DialogoConfirmacao.svelte';
    import HistoricoMovimentos from '../lib/HistoricoMovimentos.svelte';
    import IconeInforme from '../lib/IconeInforme.svelte';
    import MapaFluxo from '../lib/MapaFluxo.svelte';
    import { passosDoFluxo } from '../lib/fluxo';

    let { config }: { config: ConfigApp } = $props();

    type Etapa = {
        id: number;
        enqueteid: number;
        ordem: number;
        tipo: 'analise' | 'arquivamento';
        userid: number;
        usuario: string;
        situacao: 'pendente' | 'concluida';
        timeconcluida: number;
    };
    type Parecer = { usuario: string; parecer: string; timemodified: number };
    type Arquivada = {
        id: number;
        enqueteid: number;
        name: string;
        code: string;
        modalidade?: 'enquete' | 'informe';
        description?: string;
        datainicio: number;
        datafim: number;
        timemodified: number;
        status: 'pendente' | 'arquivado';
        podearquivar: boolean;
        /** Fluxo completo e quem está com a etapa atual. */
        etapas: Etapa[];
        etapaatual: Etapa | null;
        etapasconcluidas: number;
        etapastotal: number;
    };
    type Resultado = {
        enquete: {
            id: number;
            name: string;
            code: string;
            modalidade?: 'enquete' | 'informe';
            description?: string;
            datainicio: number;
            datafim: number;
            anonima: boolean;
            arquivadaem: number;
            situacao: Situacao;
            timecreated: number;
            criadopor: string;
        };
        arquivadapor: string;
        arquivo?: { nome: string; tamanho: number; url: string } | null;
        etapas: Etapa[];
        etapaatual: Etapa | null;
        podearquivar: boolean;
        pareceres: Parecer[];
    };

    type Situacao = 'aguardando' | 'aberta' | 'encerrada';
    type Movimento = { id: number; origem: string | null; destino: string; timecreated: number };
    type Historico = {
        enquete: { id: number; name: string; code: string; datainicio: number; datafim: number; anonima: boolean; situacao: Situacao; respondida: boolean };
        movimentos: Movimento[];
    };

    let aberto = $state(false);
    let carregando = $state(true);
    let arquivadas = $state<Arquivada[]>([]);
    let finalizando = $state<number | null>(null);
    let confirmando = $state(false);
    let alvo = $state<Arquivada | null>(null);
    let painel = $state<HTMLElement | null>(null);
    let gatilho = $state<HTMLElement | null>(null);
    let historico = $state<Historico | null>(null);
    let resultado = $state<Resultado | null>(null);
    let carregandoHistorico = $state(false);
    let detalheGatilho: HTMLElement | null = null;
    let painelDetalhe: HTMLElement | null = $state(null);
    // Avisos e erros de ação vão para o ToastStack único (AGENTS.md §7).
    let toasts: ReturnType<typeof ToastStack> | undefined = $state();

    /** Seção escolhida no menu lateral do drawer. */
    let secaoAtiva = $state<'pendentes' | 'arquivadas'>('pendentes');
    /** Atalho que abriu o drawer: enquetes e informes têm listas separadas. */
    let modo = $state<'enquete' | 'informe'>('enquete');
    /** Itens da modalidade do atalho aberto (enquete ou informe). */
    let itensDoModo = $derived(arquivadas.filter((item) =>
        (item.modalidade === 'informe') === (modo === 'informe')));
    /** Itens que ainda aguardam arquivamento. */
    let pendentes = $derived(itensDoModo.filter((item) => item.status === 'pendente'));
    /** Itens já arquivados. */
    let concluidas = $derived(itensDoModo.filter((item) => item.status === 'arquivado'));
    let listaAtiva = $derived(secaoAtiva === 'pendentes' ? pendentes : concluidas);
    let ehInforme = $derived(modo === 'informe');
    let rotuloTabela = $derived(
        ehInforme
            ? (secaoAtiva === 'pendentes' ? 'Informes pendentes de arquivamento' : 'Informes arquivados')
            : (secaoAtiva === 'pendentes' ? 'Enquetes pendentes de arquivamento' : 'Enquetes arquivadas'),
    );
    let textoVazioSecao = $derived.by(() => {
        if (ehInforme) {
            return secaoAtiva === 'pendentes'
                ? 'Nenhum informe aguardando arquivamento.'
                : 'Nenhum informe arquivado ainda.';
        }
        if (arquivadas.length === 0) {
            return config.textoVazio ?? 'Nenhum item arquivado.';
        }
        return secaoAtiva === 'pendentes'
            ? 'Nenhuma enquete aguardando arquivamento.'
            : 'Nenhuma enquete arquivada ainda.';
    });

    /** Carrega as enquetes da caixa de arquivamento do usuário. */
    async function carregar(): Promise<void> {
        carregando = true;
        const r = await operationApi<{ enquetes: Arquivada[] }>(config.apiUrl, config.sesskey, 'arquivo_listar');
        carregando = false;
        if (r.ok) {
            arquivadas = r.enquetes;
        } else {
            toasts?.mostrar('error', r.error);
        }
    }

    /** Abre o drawer no atalho escolhido, guarda o gatilho e move o foco para o painel. */
    async function abrir(evento: MouseEvent, modoEscolhido: 'enquete' | 'informe'): Promise<void> {
        gatilho = evento.currentTarget as HTMLElement;
        modo = modoEscolhido;
        secaoAtiva = 'pendentes';
        aberto = true;
        void carregar();
        await tick();
        painel?.focus();
    }

    /** Fecha o drawer e devolve o foco ao botão que o abriu (§12). */
    async function fechar(): Promise<void> {
        aberto = false;
        await tick();
        // Com o detalhe aberto, o foco vai para ele em vez de voltar ao botão da
        // página: o painel da direita permanece na tela e continua utilizável.
        if (historico) {
            painelDetalhe?.focus();
            return;
        }
        gatilho?.focus();
    }

    function aoTeclar(evento: KeyboardEvent): void {
        // O <dialog> de confirmação tem o próprio Esc: não fecha as camadas por trás.
        if (confirmando) return;
        if (aberto && evento.key === 'Tab') {
            aprisionarFoco(evento, [painel, document.querySelector<HTMLElement>('.sys-drawer-direita')], painel);
            return;
        }
        if (evento.key !== 'Escape') return;
        // Esc em camadas: primeiro o detalhe, depois a lista.
        if (historico) {
            evento.preventDefault();
            void fecharDetalhe();
        } else if (aberto) {
            evento.preventDefault();
            void fechar();
        }
    }

    /** Abre o detalhe com as movimentações do usuário para a enquete. */
    async function verDetalhes(evento: MouseEvent, item: Arquivada): Promise<void> {
        detalheGatilho = evento.currentTarget as HTMLElement;
        carregandoHistorico = true;
        historico = null;
        resultado = null;
        const [r, res] = await Promise.all([
            operationApi<Historico>(config.apiUrl, config.sesskey, 'caixa_historico', { enqueteid: item.enqueteid }),
            operationApi<Resultado>(config.apiUrl, config.sesskey, 'arquivo_resultado', { enqueteid: item.enqueteid }),
        ]);
        carregandoHistorico = false;
        if (!r.ok) {
            toasts?.mostrar('error', r.error);
            return;
        }
        if (!res.ok) {
            toasts?.mostrar('error', res.error);
            return;
        }
        historico = r;
        resultado = res;
        await tick();
        painelDetalhe?.focus();
    }

    /** Fecha o detalhe e devolve o foco ao botão que o abriu (ou ao da página). */
    async function fecharDetalhe(): Promise<void> {
        const alvo = detalheGatilho?.isConnected ? detalheGatilho : gatilho;
        historico = null;
        resultado = null;
        await tick();
        alvo?.focus();
    }

    function rotuloSituacao(situacao: Situacao): string {
        if (situacao === 'aguardando') return 'Aguarda abertura';
        if (situacao === 'encerrada') return 'Encerrada';
        return 'Aberta';
    }

    /** Abre a confirmação antes de arquivar definitivamente. */
    function pedirFinalizacao(item: Arquivada): void {
        alvo = item;
        confirmando = true;
    }

    function cancelarFinalizacao(): void {
        confirmando = false;
        alvo = null;
    }

    /** Confirma o arquivamento e atualiza a linha na lista. */
    async function confirmarFinalizacao(): Promise<void> {
        const item = alvo;
        confirmando = false;
        alvo = null;
        if (!item) return;
        finalizando = item.enqueteid;
        const r = await operationApi(config.apiUrl, config.sesskey, 'etapa_concluir', { enqueteid: item.enqueteid });
        finalizando = null;
        if (r.ok) {
            // Recarrega: a etapa atual e o fluxo mudam ao arquivar.
            await carregar();
            if (resultado?.enquete.id === item.enqueteid) {
                await fecharDetalhe();
            }
            toasts?.mostrar('success', 'Registro arquivado.');
        } else {
            toasts?.mostrar('error', r.error);
        }
    }

    function data(ts: number): string {
        return ts ? new Date(ts * 1000).toLocaleDateString('pt-BR') : '—';
    }

    function dataHora(ts: number): string {
        return ts ? new Date(ts * 1000).toLocaleString('pt-BR') : '—';
    }
</script>

<svelte:window onkeydown={aoTeclar} />

<div class="gs-app">
    <div class="sys-card-atalho gs-atalhos">
        <button type="button" class="sys-btn sys-btn-quadrado-rotulo"
            onclick={(evento) => abrir(evento, 'enquete')} aria-haspopup="dialog">
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <rect width="8" height="4" x="8" y="2" rx="1" ry="1" />
                <path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2" />
                <path d="M12 11h4" /><path d="M12 16h4" />
                <path d="M8 11h.01" /><path d="M8 16h.01" />
            </svg>
            <span>Arquivo de enquete</span>
        </button>
        <button type="button" class="sys-btn sys-btn-quadrado-rotulo"
            onclick={(evento) => abrir(evento, 'informe')} aria-haspopup="dialog">
            <IconeInforme />
            <span>Arquivo de informe</span>
        </button>
    </div>
</div>

{#if aberto}
    <div class="sys-drawer-fundo" onclick={fechar} aria-hidden="true"></div>
    <div class="sys-drawer" role="dialog" aria-modal="true" aria-labelledby="gs-arquivo-titulo" tabindex="-1" bind:this={painel}>
        <div class="sys-drawer-cabecalho">
            <div class="sys-faixa-escura">
                <h2 id="gs-arquivo-titulo">{ehInforme ? 'Arquivo de informe' : 'Arquivo de enquete'}</h2>
                <p class="sys-muted">
                    {ehInforme
                        ? 'Informes pendentes de arquivamento e já arquivados.'
                        : 'Enquetes pendentes de arquivamento e já arquivadas.'}
                </p>
            </div>
            <button type="button" class="sys-btn sys-btn-ghost sys-btn-sm" onclick={fechar}>Fechar</button>
        </div>
        <div class="sys-drawer-corpo gs-drawer-corpo">
            <nav class="gs-menu" aria-label="Seções do arquivo">
                <button type="button" class="sys-btn sys-btn-quadrado gs-menu-item"
                    class:gs-menu-ativo={secaoAtiva === 'pendentes'}
                    aria-label={ehInforme ? 'Informes pendentes' : 'Enquetes pendentes'} data-dica="Pendentes"
                    aria-current={secaoAtiva === 'pendentes' ? 'page' : undefined}
                    onclick={() => (secaoAtiva = 'pendentes')}>
                    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                        <polyline points="22 12 16 12 14 15 10 15 8 12 2 12" />
                        <path d="M5.45 5.11 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z" />
                    </svg>
                </button>
                <button type="button" class="sys-btn sys-btn-quadrado gs-menu-item"
                    class:gs-menu-ativo={secaoAtiva === 'arquivadas'}
                    aria-label={ehInforme ? 'Informes arquivados' : 'Enquetes arquivadas'} data-dica="Arquivadas"
                    aria-current={secaoAtiva === 'arquivadas' ? 'page' : undefined}
                    onclick={() => (secaoAtiva = 'arquivadas')}>
                    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                        <path d="M20 6 9 17l-5-5" />
                    </svg>
                </button>
            </nav>

            <div class="gs-conteudo gs-relatorio">
                {#if carregando}
                    <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
                {:else if listaAtiva.length === 0}
                    <p class="sys-vazio">{textoVazioSecao}</p>
                {:else}
                    <div class="gs-relatorio-tabela">
                        <table class="sys-table" aria-label={rotuloTabela}>
                            <thead>
                                <tr>
                                    <th scope="col">Registro</th>
                                    <th scope="col">Recebida em</th>
                                    <th scope="col">Situação</th>
                                    <th scope="col"><span class="sys-muted">Ações</span></th>
                                </tr>
                            </thead>
                            <tbody>
                                {#each listaAtiva as item (item.id)}
                                    <tr>
                                        <td>
                                            {item.name}
                                            {#if item.modalidade === 'informe'}
                                                <span class="sys-badge sys-badge-info">Informe</span>
                                                <div class="sys-muted">{item.code}{item.description ? ` · ${item.description}` : ''}</div>
                                            {:else}
                                                <div class="sys-muted">{item.code} · {data(item.datainicio)} a {data(item.datafim)}</div>
                                            {/if}
                                            <div class="gs-fluxo-resumo">
                                                {#if item.etapaatual}
                                                    <span class="sys-badge sys-badge-info">
                                                        Etapa {item.etapaatual.ordem} de {item.etapastotal}
                                                    </span>
                                                    <span class="sys-muted">
                                                        {item.etapaatual.tipo === 'analise' ? 'Análise' : 'Arquivamento'}
                                                        com {item.etapaatual.usuario}
                                                    </span>
                                                {:else}
                                                    <span class="sys-badge sys-badge-success">Fluxo concluído</span>
                                                {/if}
                                            </div>
                                        </td>
                                        <td>{dataHora(item.timemodified)}</td>
                                        <td>
                                            <span class={item.status === 'arquivado'
                                                ? 'sys-badge sys-badge-success'
                                                : item.podearquivar
                                                  ? 'sys-badge sys-badge-warning'
                                                  : 'sys-badge sys-badge-ghost'}>
                                                {item.status === 'arquivado'
                                                    ? 'Arquivado'
                                                    : item.podearquivar
                                                      ? 'Aguardando arquivamento'
                                                      : 'Aguardando etapa anterior'}
                                            </span>
                                        </td>
                                        <td class="gs-acoes">
                                            <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                                disabled={carregandoHistorico}
                                                onclick={(evento) => verDetalhes(evento, item)}>
                                                Detalhes<span class="sr-only"> {item.name}</span>
                                            </button>
                                            {#if item.podearquivar}
                                                <button
                                                    type="button"
                                                    class="sys-btn sys-btn-primary sys-btn-xs"
                                                    disabled={finalizando === item.enqueteid}
                                                    onclick={() => pedirFinalizacao(item)}
                                                >
                                                    Arquivar<span class="sr-only"> {item.name}</span>
                                                </button>
                                            {/if}
                                        </td>
                                    </tr>
                                {/each}
                            </tbody>
                        </table>
                    </div>
                {/if}
            </div>
        </div>
    </div>
{/if}

{#if historico}
    <div class="sys-drawer-direita" role="dialog" aria-labelledby="gs-arquivo-detalhe-titulo" tabindex="-1" bind:this={painelDetalhe}>
        <div class="sys-drawer-cabecalho">
            <div class="sys-faixa-escura">
                <h2 id="gs-arquivo-detalhe-titulo">{historico.enquete.name}</h2>
                {#if resultado?.enquete.modalidade === 'informe'}
                    <p class="sys-muted">{historico.enquete.code} · Informe</p>
                {:else}
                    <p class="sys-muted">{historico.enquete.code} · {historico.enquete.anonima ? 'Anônima' : 'Identificada'}</p>
                {/if}
            </div>
            <button type="button" class="sys-btn sys-btn-ghost sys-btn-sm" onclick={fecharDetalhe}>Fechar</button>
        </div>
        <div class="sys-drawer-corpo gs-relatorio">
            <dl class="gs-relatorio-respostas">
                <dt>Código</dt>
                <dd>{historico.enquete.code}</dd>
                {#if resultado?.enquete.modalidade === 'informe'}
                    <dt>Tipo</dt>
                    <dd>Informe</dd>
                    {#if resultado.enquete.description}
                        <dt>Descrição</dt>
                        <dd>{resultado.enquete.description}</dd>
                    {/if}
                    {#if resultado.arquivo}
                        <dt>Anexo</dt>
                        <dd><a class="sys-btn sys-btn-outline sys-btn-sm" href={resultado.arquivo.url}>Abrir anexo</a></dd>
                    {/if}
                {:else}
                    <dt>Período</dt>
                    <dd>{data(historico.enquete.datainicio)} a {data(historico.enquete.datafim)}</dd>
                    <dt>Modo</dt>
                    <dd>{historico.enquete.anonima ? 'Anônima' : 'Identificada'}</dd>
                    <dt>Resposta</dt>
                    <dd>{historico.enquete.respondida ? 'Respondida' : 'Não respondida'}</dd>
                {/if}
                <dt>Situação</dt>
                <dd>{rotuloSituacao(historico.enquete.situacao)}</dd>
                {#if resultado?.enquete.arquivadaem}
                    <dt>Arquivada por</dt>
                    <dd>{resultado.arquivadapor || '—'} · {dataHora(resultado.enquete.arquivadaem)}</dd>
                {/if}
            </dl>

            {#if resultado}
                <MapaFluxo id="gs-arquivo-mapa"
                    passos={passosDoFluxo({
                        timecreated: resultado.enquete.timecreated,
                        criadopor: resultado.enquete.criadopor,
                        etapas: resultado.etapas,
                        etapaatual: resultado.etapaatual,
                    })}
                    descricao="Da criação às etapas de análise e arquivamento, com o responsável de cada uma."
                    vazio="A enquete ainda não foi encaminhada: as etapas nascem das tarefas do tipo de enquete." />
                {#if resultado.enquete.arquivadaem}
                    <p class="sys-muted">Fluxo concluído{resultado.arquivadapor ? ` — arquivado por ${resultado.arquivadapor}` : ''}.</p>
                {/if}

                <section aria-labelledby="gs-arquivo-pareceres-titulo">
                    <h4 id="gs-arquivo-pareceres-titulo">Pareceres</h4>
                    {#if resultado.pareceres.length === 0}
                        <p class="sys-muted">Nenhum parecer registrado.</p>
                    {:else}
                        {#each resultado.pareceres as parecer, indice (indice)}
                            <article class="gs-parecer-texto">
                                <p class="gs-relatorio-meta">{parecer.usuario} · {dataHora(parecer.timemodified)}</p>
                                <p>{parecer.parecer}</p>
                            </article>
                        {/each}
                    {/if}
                </section>
            {/if}

            <HistoricoMovimentos id="gs-arquivo-historico" movimentos={historico.movimentos} />
        </div>
    </div>
{/if}

<DialogoConfirmacao
    aberto={confirmando}
    titulo="Concluir arquivamento"                    mensagem={`Concluir o arquivamento de "${alvo?.name ?? ''}"? Esta é a última etapa do fluxo: o registro passa a constar como arquivado e a ação será registrada no histórico de auditoria.`}
    textoConfirmar="Arquivar"
    aoConfirmar={confirmarFinalizacao}
    aoCancelar={cancelarFinalizacao}
/>

<ToastStack bind:this={toasts} />

<style>
    .gs-relatorio {
        display: grid;
        gap: 0.75rem;
        align-content: start;
    }

    .gs-relatorio-tabela {
        overflow-x: auto;
    }

    .gs-fluxo-resumo {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.25rem 0.5rem;
        margin-top: 0.2rem;
        font-size: 0.8125rem;
    }

    .gs-parecer-texto {
        white-space: pre-wrap;
        margin: 0 0 0.5rem;
    }

    .gs-relatorio-meta {
        margin: 0;
        font-size: 0.8125rem;
        color: var(--sys-muted);
    }
</style>
