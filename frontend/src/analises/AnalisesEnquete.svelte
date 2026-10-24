<script lang="ts">
    import { onMount, tick } from 'svelte';
    import { operationApi } from '../lib/api';
    import { aprisionarFoco } from '../lib/foco';
    import type { ConfigApp } from '../lib/mount';
    import ToastStack from '../gestaoservicos/ToastStack.svelte';
    import DialogoParecer from './DialogoParecer.svelte';
    import DialogoConfirmacao from '../gestaoservicos/DialogoConfirmacao.svelte';
    import HistoricoMovimentos from '../lib/HistoricoMovimentos.svelte';
    import IconeInforme from '../lib/IconeInforme.svelte';
    import MapaFluxo from '../lib/MapaFluxo.svelte';
    import { passosDoFluxo } from '../lib/fluxo';

    let { config }: { config: ConfigApp } = $props();

    type Analise = {
        enqueteid: number;
        name: string;
        code: string;
        modalidade?: 'enquete' | 'informe';
        description?: string;
        datainicio: number;
        datafim: number;
        arquivado: boolean;
        /** Já foi analisada e enviada por este analista para o arquivo. */
        enviado: boolean;
        enviados: number;
        respondidos: number;
        pendentes: number;
        taxa: number;
        /** Fluxo completo e quem está com a etapa atual. */
        etapas: Etapa[];
        etapaatual: Etapa | null;
        etapasconcluidas: number;
        etapastotal: number;
    };

    type Situacao = 'aguardando' | 'aberta' | 'encerrada';
    type Movimento = { id: number; origem: string | null; destino: string; timecreated: number };
    type Historico = {
        enquete: { name: string; code: string; datainicio: number; datafim: number; anonima: boolean; situacao: Situacao; respondida: boolean };
        movimentos: Movimento[];
    };

    let enquetes = $state<Analise[]>([]);
    type ItemResultado = { ordem: number; tipo: string; enunciado: string; resposta: string };
    type RespostaResultado = { id: number; anonima: boolean; usuario: string; timecreated: number; itens: ItemResultado[] };
    type Parecer = { usuario: string; parecer: string; timemodified: number };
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
    type Resultado = {
        enquete: {
            id: number;
            name: string;
            code: string;
            modalidade?: 'enquete' | 'informe';
            description?: string;
            anonima: boolean;
            timecreated: number;
            criadopor: string;
        };
        anonima: boolean;
        arquivo?: { nome: string; tamanho: number; url: string } | null;
        respostas: RespostaResultado[];
        pareceres: Parecer[];
        pareceratual: { parecer: string; timemodified: number } | null;
        podeparecer: boolean;
        podeconcluir: boolean;
        etapaatual: Etapa | null;
        etapas: Etapa[];
    };

    let dialogoParecerAberto = $state(false);
    let confirmarConclusaoAberta = $state(false);

    let historico = $state<Historico | null>(null);
    let resultado = $state<Resultado | null>(null);
    let carregandoHistorico = $state(false);
    let detalheGatilho: HTMLElement | null = null;
    let painelDetalhe: HTMLElement | null = $state(null);
    let carregando = $state(true);
    // O drawer só abre pelo botão, nunca automaticamente.
    let aberto = $state(false);
    let gatilho: HTMLElement | null = null;
    let painel: HTMLElement | null = $state(null);
    let toasts: ReturnType<typeof ToastStack> | undefined = $state();

    /** Seção escolhida no menu lateral do drawer. */
    let secaoAtiva = $state<'analise' | 'analisadas'>('analise');
    /** Atalho que abriu o drawer: enquetes e informes têm listas separadas. */
    let modo = $state<'enquete' | 'informe'>('enquete');
    /** Itens da modalidade do atalho aberto (enquete ou informe). */
    let itensDoModo = $derived(enquetes.filter((item) =>
        (item.modalidade === 'informe') === (modo === 'informe')));
    /** Itens que ainda aguardam análise deste analista. */
    let pendentes = $derived(itensDoModo.filter((item) => !item.enviado && !item.arquivado));
    /** Itens já analisados, enviados para o arquivo ou arquivados. */
    let analisadas = $derived(itensDoModo.filter((item) => item.enviado || item.arquivado));
    let listaAtiva = $derived(secaoAtiva === 'analise' ? pendentes : analisadas);
    let ehInforme = $derived(modo === 'informe');
    let rotuloTabela = $derived(
        ehInforme
            ? (secaoAtiva === 'analise' ? 'Informes em análise' : 'Informes analisados')
            : (secaoAtiva === 'analise' ? 'Enquetes em análise' : 'Enquetes analisadas'),
    );
    let textoVazioSecao = $derived.by(() => {
        if (ehInforme) {
            return secaoAtiva === 'analise'
                ? 'Nenhum informe aguardando análise.'
                : 'Nenhum informe analisado ainda.';
        }
        if (enquetes.length === 0) {
            return config.textoVazio ?? 'Nenhuma enquete enviada para análise.';
        }
        return secaoAtiva === 'analise'
            ? 'Nenhuma enquete aguardando análise.'
            : 'Nenhuma enquete analisada ainda.';
    });

    /** Carrega as enquetes recebidas para análise e as já analisadas pelo usuário. */
    async function carregar(): Promise<void> {
        carregando = true;
        const r = await operationApi<{ enquetes: Analise[] }>(config.apiUrl, config.sesskey, 'analise_listar');
        carregando = false;
        if (r.ok) {
            enquetes = r.enquetes;
        } else {
            toasts?.mostrar('error', r.error);
        }
    }

    /** Abre o drawer no atalho escolhido e move o foco para o painel. */
    async function abrir(evento: MouseEvent, modoEscolhido: 'enquete' | 'informe'): Promise<void> {
        gatilho = evento.currentTarget as HTMLElement;
        modo = modoEscolhido;
        secaoAtiva = 'analise';
        aberto = true;
        await tick();
        painel?.focus();
    }

    /** Fecha só o drawer esquerdo; o detalhe da direita continua aberto (independente). */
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
        // O <dialog> aberto (parecer/conclusão) tem o próprio Esc: não fecha as
        // camadas por trás nem devolve o Tab para a página.
        if (dialogoParecerAberto || confirmarConclusaoAberta) return;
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

    /** Abre o detalhe da enquete com o histórico de movimentações do próprio analista. */
    async function verDetalhes(evento: MouseEvent, item: Analise): Promise<void> {
        detalheGatilho = evento.currentTarget as HTMLElement;
        carregandoHistorico = true;
        historico = null;
        resultado = null;
        const [r, res] = await Promise.all([
            operationApi<Historico>(config.apiUrl, config.sesskey, 'caixa_historico', { enqueteid: item.enqueteid }),
            operationApi<Resultado>(config.apiUrl, config.sesskey, 'analise_resultado', { enqueteid: item.enqueteid }),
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

    /** Conclui a etapa de análise atual; a enquete segue para a próxima tarefa do fluxo. */
    async function concluirAnalise(): Promise<void> {
        confirmarConclusaoAberta = false;
        if (!resultado) return;
        const r = await operationApi<{ arquivada: boolean }>(config.apiUrl, config.sesskey, 'etapa_concluir', {
            enqueteid: resultado.enquete.id,
        });
        if (!r.ok) {
            toasts?.mostrar('error', r.error);
            return;
        }
        toasts?.mostrar('success', r.arquivada
            ? 'Fluxo concluído: registro arquivado.'
            : 'Análise concluída: enviada para a próxima etapa.');
        await fecharDetalhe();
        await carregar();
    }

    /** Recarrega o resultado do detalhe aberto (após gravar o parecer). */
    async function recarregarDetalhe(): Promise<void> {
        if (!resultado) return;
        const res = await operationApi<Resultado>(config.apiUrl, config.sesskey, 'analise_resultado', { enqueteid: resultado.enquete.id });
        if (res.ok) {
            resultado = res;
        } else {
            toasts?.mostrar('error', res.error);
        }
    }

    /** Fecha o detalhe e devolve o foco ao botão que o abriu (ou ao botão da página). */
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

    function dataHora(ts: number): string {
        return ts ? new Date(ts * 1000).toLocaleString('pt-BR') : '—';
    }

    function data(ts: number): string {
        return ts ? new Date(ts * 1000).toLocaleDateString('pt-BR') : '—';
    }

    onMount(carregar);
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
            <span>Análise de enquete</span>
        </button>
        <button type="button" class="sys-btn sys-btn-quadrado-rotulo"
            onclick={(evento) => abrir(evento, 'informe')} aria-haspopup="dialog">
            <IconeInforme />
            <span>Análise de informe</span>
        </button>
    </div>
</div>

{#if aberto}
    <div class="sys-drawer-fundo" onclick={fechar} aria-hidden="true"></div>
    <div class="sys-drawer" role="dialog" aria-modal="true" aria-labelledby="gs-analises-titulo" tabindex="-1" bind:this={painel}>
        <div class="sys-drawer-cabecalho">
            <div class="sys-faixa-escura">
                <h2 id="gs-analises-titulo">{ehInforme ? 'Análise de informe' : 'Análise de enquete'}</h2>
                <p class="sys-muted">
                    {ehInforme
                        ? 'Informes recebidos para análise e os já analisados.'
                        : 'Enquetes recebidas para análise e as já analisadas.'}
                </p>
            </div>
            <button type="button" class="sys-btn sys-btn-ghost sys-btn-sm" onclick={fechar}>Fechar</button>
        </div>
        <div class="sys-drawer-corpo gs-drawer-corpo">
            <nav class="gs-menu" aria-label="Seções da análise">
                <button type="button" class="sys-btn sys-btn-quadrado gs-menu-item"
                    class:gs-menu-ativo={secaoAtiva === 'analise'}
                    aria-label={ehInforme ? 'Informes em análise' : 'Enquetes em análise'} data-dica="Em análise"
                    aria-current={secaoAtiva === 'analise' ? 'page' : undefined}
                    onclick={() => (secaoAtiva = 'analise')}>
                    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                        <circle cx="12" cy="12" r="10" />
                        <path d="M12 6v6l4 2" />
                    </svg>
                </button>
                <button type="button" class="sys-btn sys-btn-quadrado gs-menu-item"
                    class:gs-menu-ativo={secaoAtiva === 'analisadas'}
                    aria-label={ehInforme ? 'Informes analisados' : 'Enquetes analisadas'} data-dica="Analisadas"
                    aria-current={secaoAtiva === 'analisadas' ? 'page' : undefined}
                    onclick={() => (secaoAtiva = 'analisadas')}>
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
                                    {#if !ehInforme}
                                        <th scope="col">Enviados</th>
                                        <th scope="col">Respondidos</th>
                                        <th scope="col">Pendentes</th>
                                        <th scope="col">Taxa</th>
                                    {/if}
                                    <th scope="col">Situação</th>
                                    <th scope="col"><span class="sys-muted">Ações</span></th>
                                </tr>
                            </thead>
                            <tbody>
                                {#each listaAtiva as item (item.enqueteid)}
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
                                        {#if !ehInforme}
                                            <td>{item.enviados}</td>
                                            <td>{item.respondidos}</td>
                                            <td>{item.pendentes}</td>
                                            <td>{item.taxa}%</td>
                                        {/if}
                                        <td>
                                            <span class={item.arquivado
                                                ? 'sys-badge sys-badge-success'
                                                : item.enviado
                                                  ? 'sys-badge sys-badge-ghost'
                                                  : 'sys-badge sys-badge-warning'}>
                                                {item.arquivado
                                                    ? (item.modalidade === 'informe' ? 'Arquivado' : 'Arquivada')
                                                    : item.enviado ? 'Analisada' : 'Em análise'}
                                            </span>
                                        </td>
                                        <td class="gs-acoes">
                                            <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                                disabled={carregandoHistorico}
                                                onclick={(evento) => verDetalhes(evento, item)}>
                                                Detalhes<span class="sr-only"> {item.name}</span>
                                            </button>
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
    <div class="sys-drawer-direita" role="dialog" aria-labelledby="gs-analise-detalhe-titulo" tabindex="-1" bind:this={painelDetalhe}>
        <div class="sys-drawer-cabecalho">
            <div class="sys-faixa-escura">
                <h2 id="gs-analise-detalhe-titulo">{historico.enquete.name}</h2>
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
            </dl>

            <HistoricoMovimentos id="gs-analise-historico" movimentos={historico.movimentos} />

            {#if resultado}
                <section class="gs-parecer" aria-labelledby="gs-parecer-titulo">
                    <h4 id="gs-parecer-titulo">Pareceres</h4>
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
                    {#if resultado.podeparecer}
                        <div class="gs-parecer-acoes">
                            <button type="button" class="sys-btn sys-btn-outline sys-btn-sm" onclick={() => (dialogoParecerAberto = true)}>
                                {resultado.pareceratual ? 'Editar parecer desta etapa' : 'Adicionar parecer'}
                            </button>
                        </div>
                    {/if}
                    {#if resultado.podeconcluir}
                        <div class="gs-parecer-acoes">
                            <button type="button" class="sys-btn sys-btn-primary sys-btn-sm"
                                disabled={!resultado.pareceratual}
                                title={resultado.pareceratual ? undefined : 'Registre o parecer antes de concluir a análise.'}
                                onclick={() => (confirmarConclusaoAberta = true)}>
                                Concluir análise
                            </button>
                            {#if !resultado.pareceratual}
                                <p class="sys-muted">Registre o parecer desta etapa para concluir a análise.</p>
                            {/if}
                        </div>
                    {/if}
                </section>

                <MapaFluxo id="gs-analise-mapa"
                    passos={passosDoFluxo({
                        timecreated: resultado.enquete.timecreated,
                        criadopor: resultado.enquete.criadopor,
                        etapas: resultado.etapas,
                        etapaatual: resultado.etapaatual,
                    })}
                    descricao="Da criação às etapas de análise e arquivamento, com o responsável de cada uma." />

                {#if resultado.enquete.modalidade === 'informe'}
                    <p class="sys-muted">Informe: o resultado da análise é o parecer registrado nesta etapa.</p>
                {:else}
                <section aria-labelledby="gs-resultado-titulo">
                    <h4 id="gs-resultado-titulo">Resultados</h4>
                    {#if resultado.anonima}
                        <p class="sys-muted">Enquete anônima: as respostas não são exibidas.</p>
                    {:else if resultado.respostas.length === 0}
                        <p class="sys-muted">Nenhuma resposta registrada.</p>
                    {:else}
                        {#each resultado.respostas as resposta (resposta.id)}
                            <article class="gs-relatorio-item">
                                <p class="gs-relatorio-meta">{resposta.usuario} · {dataHora(resposta.timecreated)}</p>
                                <dl class="gs-relatorio-respostas">
                                    {#each resposta.itens as item (item.ordem)}
                                        <dt>{item.enunciado}</dt>
                                        <dd>{item.resposta || '—'}</dd>
                                    {/each}
                                </dl>
                            </article>
                        {/each}
                    {/if}
                </section>
                {/if}
            {/if}

        </div>
    </div>
{/if}

<DialogoConfirmacao
    aberto={confirmarConclusaoAberta}
    titulo="Concluir análise"
    mensagem={`Concluir a análise de "${resultado?.enquete.name ?? ''}"? A enquete segue para a próxima etapa do fluxo e a ação será registrada no histórico de auditoria.`}
    textoConfirmar="Concluir"
    aoConfirmar={concluirAnalise}
    aoCancelar={() => (confirmarConclusaoAberta = false)}
/>

{#if historico && resultado && resultado.podeparecer}
    <DialogoParecer
        aberto={dialogoParecerAberto}
        enqueteId={resultado.enquete.id}
        nomeEnquete={resultado.enquete.name}
        parecerAtual={resultado.pareceratual?.parecer ?? ''}
        {config}
        aoSalvo={async () => {
            dialogoParecerAberto = false;
            await recarregarDetalhe();
        }}
        aoFechar={() => (dialogoParecerAberto = false)}
    />
{/if}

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

    .gs-relatorio-item {
        border: 1px solid var(--color-base-300);
        border-radius: 0.5rem;
        padding: 0.75rem;
        display: grid;
        gap: 0.5rem;
    }

    .gs-relatorio-meta {
        margin: 0;
        font-size: 0.8125rem;
        color: var(--sys-muted);
    }

    .gs-relatorio-respostas {
        display: grid;
        grid-template-columns: minmax(0, 1fr);
        gap: 0.25rem 0.75rem;
        margin: 0;
        font-size: 0.875rem;
    }

    .gs-relatorio-respostas dt {
        font-weight: 500;
    }

    .gs-relatorio-respostas dd {
        margin: 0 0 0.5rem;
        color: var(--sys-muted);
    }

    .gs-parecer {
        display: grid;
        gap: 0.5rem;
        justify-items: start;
    }

    .gs-parecer-texto {
        white-space: pre-wrap;
        margin: 0;
    }

    .gs-fluxo-resumo {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.25rem 0.5rem;
        margin-top: 0.2rem;
        font-size: 0.8125rem;
    }
</style>
