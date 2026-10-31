<script lang="ts">
    import { onMount, tick } from 'svelte';
    import { operationApi } from '../lib/api';
    import { aprisionarFoco } from '../lib/foco';
    import type { ConfigApp } from '../lib/mount';
    import ToastStack from '../gestao/ToastStack.svelte';
    import ChecklistInforme from '../gestao/ChecklistInforme.svelte';
    import { linhaSecundaria } from '../lib/registros';
    import type { ItemChecklistInforme } from '../gestao/types';
    import DialogoConfirmacao from '../gestao/DialogoConfirmacao.svelte';
    import HistoricoMovimentos from '../lib/HistoricoMovimentos.svelte';
    import IconeInforme from '../lib/IconeInforme.svelte';
    import IconePublicacao from '../lib/IconePublicacao.svelte';
    import MapaFluxo from '../lib/MapaFluxo.svelte';
    import { passosDoFluxo } from '../lib/fluxo';
    import { SEM_DATA, dataCurta as data, dataHora } from '../lib/datas';

    /**
     * Modo embutido: a Caixa abre o arquivamento sem sair da página (§1).
     *
     * Sem os atalhos (o anfitrião tem os próprios), abrindo direto em
     * `modoInicial`; ao fechar o drawer, avisa o anfitrião por `aoFechar` em vez
     * de devolver o foco a um botão daqui (não existe).
     */
    let { config, embutido = false, naPagina = false, modoInicial = null, diario = false,
        aoFechar = null, aoAtualizar = null }: {
        config: ConfigApp;
        embutido?: boolean;
        /**
         * Embutido na página do Relatório detalhado (§1): em vez do drawer, o app
         * sai dentro da página, com as seções em abas, sem fundo, Fechar nem foco
         * preso. A modalidade acompanha `modoInicial` quando a sidebar do
         * Relatório troca de seção.
         */
        naPagina?: boolean;
        modoInicial?: 'enquete' | 'informe' | 'publicacao' | 'lista_presenca' | null;
        /** Diário de instrução: usa a modalidade da lista, com a tela de arquivo própria. */
        diario?: boolean;
        aoFechar?: (() => void) | null;
        /**
         * Embutido na Caixa: avisa o anfitrião depois de arquivar, para ele
         * recarregar entrada/saída sem esperar a página ser recarregada.
         */
        aoAtualizar?: (() => void) | null;
    } = $props();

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
        title: string;
        modalidade?: 'enquete' | 'informe' | 'publicacao' | 'lista_presenca' | 'diario';
        description?: string;
        datainicio: number;
        datafim: number;
        timemodified: number;
        status: 'pendente' | 'arquivado';
        podearquivar: boolean;
        /** Diário de instrução: mesma modalidade da lista, com o selo próprio. */
        diario?: boolean;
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
            title: string;
            modalidade?: 'enquete' | 'informe' | 'publicacao' | 'lista_presenca' | 'diario';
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
        /** Informe: check-list do snapshot e a marcação do responsável pela etapa. */
        checklist?: ItemChecklistInforme[];
        podechecklist?: boolean;
        /** Publicação: texto renderizado e slots preenchidos (não há respostas). */
        texto?: string;
        campos?: { indice: number; rotulo: string; tipo: string; valor: string }[];
        /** Lista de presença: eventos e presenças (não há respostas). */
        lista?: {
            lista: {
                tempo_limite: number;
                projetonome: string;
                cursonome: string;
                observacoes: string;
                /** Diário de instrução: a mesma modalidade da lista, sem presença. */
                diario?: boolean;
                fatos?: { id: number; legendaid: number; name: string; sigla: string; title: string }[];
            } | null;
            eventos: { id: number; data: number; nome: string; starttime: string; endtime: string }[];
            alunos: {
                id: number; nome: string; presenca: 'P' | 'A'; motivo: string;
                /** Diário: observação do docente e fatos observados do estudante. */
                observacao?: string;
                fatolegendaids?: number[];
                fatos?: string[];
            }[];
        };
        etapas: Etapa[];
        etapaatual: Etapa | null;
        podearquivar: boolean;
        pareceres: Parecer[];
    };

    type Situacao = 'aguardando' | 'aberta' | 'encerrada';
    type Movimento = { id: number; origem: string | null; destino: string; timecreated: number };
    type Historico = {
        enquete: { id: number; name: string; title: string; datainicio: number; datafim: number; anonima: boolean; situacao: Situacao; respondida: boolean };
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
    /** Atalho que abriu o drawer: enquetes, informes, publicações e listas de presença têm listas separadas. */
    let modo = $state<'enquete' | 'informe' | 'publicacao' | 'lista_presenca'>('enquete');
    /** Itens da modalidade do atalho aberto. */
    // O diário tem modalidade própria (`diario`): a tela dele filtra pela
    // modalidade do registro, e não pela modalidade do atalho.
    let itensDoModo = $derived(arquivadas.filter((item) =>
        (item.modalidade ?? 'enquete') === (diario ? 'diario' : modo)));
    /** Itens que ainda aguardam arquivamento. */
    let pendentes = $derived(itensDoModo.filter((item) => item.status === 'pendente'));
    /** Itens já arquivados. */
    let concluidas = $derived(itensDoModo.filter((item) => item.status === 'arquivado'));
    let listaAtiva = $derived(secaoAtiva === 'pendentes' ? pendentes : concluidas);
    let ehInforme = $derived(modo === 'informe');
    let ehPublicacao = $derived(modo === 'publicacao');
    let ehListaPresenca = $derived(modo === 'lista_presenca');
    // Diário de instrução: usa a mesma lista por dentro, mas os rótulos da tela
    // são os do diário — nunca "lista de presença" (§1).
    let ehDiario = $derived(diario === true);
    /** Rótulo no plural da modalidade do atalho, usado nos títulos e no vazio. */
    let nomePlural = $derived(ehInforme ? 'informes' : ehPublicacao ? 'publicações'
        : ehDiario ? 'diários de instrução'
            : ehListaPresenca ? 'listas de presença' : 'enquetes');
    /** Concordância dos rótulos com o plural da modalidade (informe e diário são masculinos). */
    let rotuloConcluido = $derived(ehInforme || ehDiario ? 'arquivados' : 'arquivadas');
    let rotuloTabela = $derived(
        `${nomePlural.charAt(0).toUpperCase()}${nomePlural.slice(1)} ` +
        (secaoAtiva === 'pendentes' ? 'pendentes de arquivamento' : rotuloConcluido),
    );
    let textoVazioSecao = $derived.by(() => {
        if (ehInforme) {
            return secaoAtiva === 'pendentes' ? 'Nenhum informe aguardando arquivamento.' : 'Nenhum informe arquivado ainda.';
        }
        if (ehPublicacao) {
            return secaoAtiva === 'pendentes' ? 'Nenhuma publicação aguardando arquivamento.' : 'Nenhuma publicação arquivada ainda.';
        }
        if (ehDiario) {
            return secaoAtiva === 'pendentes'
                ? 'Nenhum diário de instrução aguardando arquivamento.'
                : 'Nenhum diário de instrução arquivado ainda.';
        }
        if (ehListaPresenca) {
            return secaoAtiva === 'pendentes'
                ? 'Nenhuma lista de presença aguardando arquivamento.'
                : 'Nenhuma lista de presença arquivada ainda.';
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
        const r = await operationApi<{ enquetes: Arquivada[] }>(config.apiUrl, config.sesskey,
            // Só o diário manda o filtro: `false` fazia o backend filtrar a lista de
            // presença e descartar as demais modalidades (§14).
            'arquivo_listar', diario ? { diario: true } : {});
        carregando = false;
        if (r.ok) {
            arquivadas = r.enquetes;
        } else {
            toasts?.mostrar('error', r.error);
        }
    }

    /** Abre o drawer no atalho escolhido, guarda o gatilho e move o foco para o painel. */
    async function abrir(evento: MouseEvent | null, modoEscolhido: 'enquete' | 'informe' | 'publicacao' | 'lista_presenca'): Promise<void> {
        // Embutido na Caixa não há atalho daqui para receber o foco de volta.
        gatilho = evento ? evento.currentTarget as HTMLElement : null;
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
        // Embutido na Caixa: fechar a lista devolve a página ao anfitrião, que
        // desmonta o arquivo e devolve o foco ao botão Arquivar (§17).
        if (embutido) {
            aoFechar?.();
            return;
        }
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
        // Na página não há camada para prender nem para fechar com Esc: só o
        // detalhe da direita, quando estiver aberto.
        if (aberto && !naPagina && evento.key === 'Tab') {
            aprisionarFoco(evento, [painel, document.querySelector<HTMLElement>('.sys-drawer-direita')], painel);
            return;
        }
        if (evento.key !== 'Escape') return;
        // Esc em camadas: primeiro o detalhe, depois a lista.
        if (historico) {
            evento.preventDefault();
            void fecharDetalhe();
        } else if (aberto && !naPagina) {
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
            // O registro saiu da entrada e virou "Arquivada" na saída da Caixa.
            aoAtualizar?.();
        } else {
            toasts?.mostrar('error', r.error);
        }
    }

    // Embutido na Caixa: abre o drawer da modalidade pedida, sem os atalhos.
    onMount(async () => {
        if (embutido && modoInicial) {
            await abrir(null, modoInicial);
        }
    });

    // Embutido na página: nada de drawer — carrega a lista e segue a modalidade
    // escolhida na sidebar do Relatório.
    onMount(() => {
        if (naPagina) {
            void carregar();
        }
    });

    $effect(() => {
        if (!naPagina || !modoInicial || modoInicial === modo) {
            return;
        }
        modo = modoInicial;
        secaoAtiva = 'pendentes';
    });

    // A seção do diário e a da lista compartilham a modalidade: recarrega a lista ao
    // alternar entre elas.
    let diarioCarregado: boolean | null = null;
    $effect(() => {
        const alvo = diario;
        if (!naPagina) {
            return;
        }
        // Primeira execução só registra a seção aberta (a lista já veio do onMount).
        if (diarioCarregado === null) {
            diarioCarregado = alvo;
            return;
        }
        if (alvo === diarioCarregado) {
            return;
        }
        diarioCarregado = alvo;
        void carregar();
    });
</script>

<svelte:window onkeydown={aoTeclar} />

{#if !embutido}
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
        <button type="button" class="sys-btn sys-btn-quadrado-rotulo"
            onclick={(evento) => abrir(evento, 'publicacao')} aria-haspopup="dialog">
            <IconePublicacao />
            <span>Arquivo de publicação</span>
        </button>
        <button type="button" class="sys-btn sys-btn-quadrado-rotulo"
            onclick={(evento) => abrir(evento, 'lista_presenca')} aria-haspopup="dialog">
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <rect width="8" height="4" x="8" y="2" rx="1" ry="1" />
                <path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2" />
                <path d="m9 14 2 2 4-4" />
            </svg>
            <span>Arquivo de lista de presença</span>
        </button>
    </div>
</div>
{/if}

{#if aberto || naPagina}
    {#if !naPagina}
        <div class="sys-drawer-fundo" onclick={fechar} aria-hidden="true"></div>
    {/if}
    <!-- Na página o painel não é uma camada: sem papel de diálogo, sem Fechar e
         sem foco preso — a navegação do Relatório continua disponível. -->
    <div class={naPagina ? 'gs-na-pagina' : 'sys-drawer'}
        {...(naPagina ? {} : { role: 'dialog', 'aria-modal': 'true',
            'aria-labelledby': 'gs-arquivo-titulo', tabindex: -1 })}
        bind:this={painel}>
        {#if !naPagina}
        <div class="sys-drawer-cabecalho">
            <div class="sys-faixa-escura">
                <h2 id="gs-arquivo-titulo">{ehInforme ? 'Arquivo de informe'
                    : ehPublicacao ? 'Arquivo de publicação'
                    : ehDiario ? 'Arquivo de diário de instrução'
                    : ehListaPresenca ? 'Arquivo de lista de presença' : 'Arquivo de enquete'}</h2>
                <p class="sys-muted">
                    {ehInforme
                        ? 'Informes pendentes de arquivamento e já arquivados.'
                        : ehPublicacao
                            ? 'Publicações pendentes de arquivamento e já arquivadas.'
                            : ehDiario
                                ? 'Diários de instrução pendentes de arquivamento e já arquivados.'
                            : ehListaPresenca
                                ? 'Listas de presença pendentes de arquivamento e já arquivadas.'
                            : 'Enquetes pendentes de arquivamento e já arquivadas.'}
                </p>
            </div>
            <button type="button" class="sys-btn sys-btn-ghost sys-btn-sm" onclick={fechar}>Fechar</button>
        </div>
        {/if}
        <div class={naPagina ? 'gs-na-pagina' : 'sys-drawer-corpo gs-drawer-corpo'}>
            {#if naPagina}
                <!-- Na página as duas seções são abas, não itens da sidebar (§1). -->
                <div class="gs-abas" role="group" aria-label="Seções do arquivo">
                    <button type="button" class="sys-btn sys-btn-sm"
                        class:sys-btn-primary={secaoAtiva === 'pendentes'}
                        class:sys-btn-outline={secaoAtiva !== 'pendentes'}
                        aria-pressed={secaoAtiva === 'pendentes'}
                        onclick={() => (secaoAtiva = 'pendentes')}>Pendentes</button>
                    <button type="button" class="sys-btn sys-btn-sm"
                        class:sys-btn-primary={secaoAtiva === 'arquivadas'}
                        class:sys-btn-outline={secaoAtiva !== 'arquivadas'}
                        aria-pressed={secaoAtiva === 'arquivadas'}
                        onclick={() => (secaoAtiva = 'arquivadas')}>Arquivadas</button>
                </div>
            {:else}
            <nav class="gs-menu" aria-label="Seções do arquivo">
                <button type="button" class="sys-btn sys-btn-quadrado gs-menu-item"
                    class:gs-menu-ativo={secaoAtiva === 'pendentes'}
                    aria-label={`${nomePlural.charAt(0).toUpperCase()}${nomePlural.slice(1)} pendentes`} data-dica="Pendentes"
                    aria-current={secaoAtiva === 'pendentes' ? 'page' : undefined}
                    onclick={() => (secaoAtiva = 'pendentes')}>
                    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                        <polyline points="22 12 16 12 14 15 10 15 8 12 2 12" />
                        <path d="M5.45 5.11 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z" />
                    </svg>
                </button>
                <button type="button" class="sys-btn sys-btn-quadrado gs-menu-item"
                    class:gs-menu-ativo={secaoAtiva === 'arquivadas'}
                    aria-label={`${nomePlural.charAt(0).toUpperCase()}${nomePlural.slice(1)} ${rotuloConcluido}`} data-dica="Arquivadas"
                    aria-current={secaoAtiva === 'arquivadas' ? 'page' : undefined}
                    onclick={() => (secaoAtiva = 'arquivadas')}>
                    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                        <path d="M20 6 9 17l-5-5" />
                    </svg>
                </button>
            </nav>
            {/if}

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
                                            {#if item.modalidade === 'lista_presenca' || item.modalidade === 'diario'}
                                                <span class="sys-badge sys-badge-info">{item.diario
                                                    ? 'Diário de instrução'
                                                    : 'Lista de presença'}</span>
                                                <div class="sys-muted">{linhaSecundaria(item.name, item.title)}</div>
                                            {:else if item.modalidade === 'informe'}
                                                <span class="sys-badge sys-badge-info">Informe</span>
                                                <div class="sys-muted">{linhaSecundaria(item.name, item.title)}</div>
                                            {:else if item.modalidade === 'publicacao'}
                                                <span class="sys-badge sys-badge-info">Publicação</span>
                                                <div class="sys-muted">{linhaSecundaria(item.name, item.title)}</div>
                                            {:else}
                                                <div class="sys-muted">{linhaSecundaria(item.name, item.title,
                                                    `${data(item.datainicio)} a ${data(item.datafim)}`)}</div>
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
                                            {#if config.podeGerir === true}
                                            <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                                disabled={carregandoHistorico}
                                                onclick={(evento) => verDetalhes(evento, item)}>
                                                Detalhes<span class="sr-only"> {item.name}</span>
                                            </button>
                                            {/if}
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
                {#if resultado?.enquete.modalidade === 'lista_presenca'
                    || resultado?.enquete.modalidade === 'diario'}
                    <p class="sys-muted">{linhaSecundaria(historico.enquete.name, historico.enquete.title,
                        resultado?.enquete.modalidade === 'diario' || resultado?.lista?.lista?.diario
                            ? 'Diário de instrução'
                            : 'Lista de presença')}</p>
                {:else if resultado?.enquete.modalidade === 'informe'}
                    <p class="sys-muted">{linhaSecundaria(historico.enquete.name, historico.enquete.title,
                        'Informe')}</p>
                {:else if resultado?.enquete.modalidade === 'publicacao'}
                    <p class="sys-muted">{linhaSecundaria(historico.enquete.name, historico.enquete.title,
                        'Publicação')}</p>
                {:else}
                    <p class="sys-muted">{linhaSecundaria(historico.enquete.name, historico.enquete.title,
                        historico.enquete.anonima ? 'Anônima' : 'Identificada')}</p>
                {/if}
            </div>
            <button type="button" class="sys-btn sys-btn-ghost sys-btn-sm" onclick={fecharDetalhe}>Fechar</button>
        </div>
        <div class="sys-drawer-corpo gs-relatorio">
            <dl class="gs-relatorio-respostas">
                <dt>Título</dt>
                <dd>{historico.enquete.title}</dd>
                {#if resultado?.enquete.modalidade === 'lista_presenca'
                    || resultado?.enquete.modalidade === 'diario'}
                    <dt>Tipo</dt>
                    <dd>{resultado.enquete.modalidade === 'diario' || resultado.lista?.lista?.diario
                        ? 'Diário de instrução'
                        : 'Lista de presença'}</dd>
                {:else if resultado?.enquete.modalidade === 'informe'}
                    <dt>Tipo</dt>
                    <dd>Informe</dd>
                    {#if resultado.arquivo}
                        <dt>Anexo</dt>
                        <dd><a class="sys-btn sys-btn-outline sys-btn-sm" href={resultado.arquivo.url}>Abrir anexo</a></dd>
                    {/if}
                {:else if resultado?.enquete.modalidade === 'publicacao'}
                    <dt>Tipo</dt>
                    <dd>Publicação</dd>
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
                    <dd>{resultado.arquivadapor || SEM_DATA} · {dataHora(resultado.enquete.arquivadaem)}</dd>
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

                {#snippet checklistDoFluxo(atual: NonNullable<typeof resultado>)}
                    <!-- A check-list fecha na análise: no arquivamento ela é só leitura (§11). -->
                    <section aria-labelledby="gs-arquivo-checklist-titulo">
                        <h4 id="gs-arquivo-checklist-titulo">Check-list</h4>
                        <ChecklistInforme {config} enqueteid={atual.enquete.id}
                            itens={atual.checklist ?? []} podeMarcar={atual.podechecklist ?? false}
                            aoErro={(mensagem) => toasts?.mostrar('error', mensagem)}
                            aoAtualizar={(itens) => {
                                if (resultado) resultado = { ...resultado, checklist: itens };
                            }} />
                    </section>
                {/snippet}

                {#if resultado.enquete.modalidade === 'lista_presenca'
                    || resultado.enquete.modalidade === 'diario'}
                    {@const diario = resultado.lista?.lista?.diario === true}
                    <section aria-labelledby="gs-arquivo-lista-titulo">
                        <!-- Diário de instrução: mesma modalidade da lista, com fatos
                             observados e a observação de cada estudante. -->
                        <h4 id="gs-arquivo-lista-titulo">{diario ? 'Diário de instrução' : 'Lista de presença'}</h4>
                        {#if resultado.lista?.lista}
                            <dl class="gs-relatorio-respostas">
                                {#if !diario}
                                    <dt>Projeto pedagógico</dt>
                                    <dd>{resultado.lista.lista.projetonome || SEM_DATA}</dd>
                                {/if}
                                <dt>Curso</dt>
                                <dd>{resultado.lista.lista.cursonome || SEM_DATA}</dd>
                                <dt>Observações do docente</dt>
                                <dd>{resultado.lista.lista.observacoes || SEM_DATA}</dd>
                            </dl>
                        {/if}
                        <h5>Eventos</h5>
                        {#if (resultado.lista?.eventos ?? []).length === 0}
                            <p class="sys-muted">Nenhum evento vinculado.</p>
                        {:else}
                            <ul class="gs-lista-simples">
                                {#each resultado.lista?.eventos ?? [] as evento (evento.id)}
                                    <li>{data(evento.data)} · {evento.starttime}–{evento.endtime} · {evento.nome}</li>
                                {/each}
                            </ul>
                        {/if}
                        {#if diario}
                            <h5>Fatos observados</h5>
                            {#if (resultado.lista?.lista?.fatos ?? []).length === 0}
                                <p class="sys-muted">Nenhum fato observado registrado.</p>
                            {:else}
                                <ul class="gs-lista-simples">
                                    {#each resultado.lista?.lista?.fatos ?? [] as fato (fato.id)}
                                        <li>{fato.sigla ? `${fato.sigla} · ` : ''}{fato.name} ({fato.title})</li>
                                    {/each}
                                </ul>
                            {/if}
                            <h5>Estudantes</h5>
                            {#if (resultado.lista?.alunos ?? []).length === 0}
                                <p class="sys-muted">Nenhum estudante.</p>
                            {:else}
                                <ul class="gs-lista-simples">
                                    {#each resultado.lista?.alunos ?? [] as aluno (aluno.id)}
                                        <li>
                                            <strong>{aluno.nome}</strong>
                                            {#if aluno.observacao}
                                                <span class="sys-muted"> — {aluno.observacao}</span>
                                            {/if}
                                            {#if (aluno.fatos ?? []).length > 0}
                                                <span class="sys-muted"> · Fatos: {aluno.fatos?.join(', ')}</span>
                                            {/if}
                                        </li>
                                    {/each}
                                </ul>
                            {/if}
                        {:else}
                            <h5>Presenças</h5>
                            {#if (resultado.lista?.alunos ?? []).length === 0}
                                <p class="sys-muted">Nenhum estudante.</p>
                            {:else}
                                <ul class="gs-lista-simples">
                                    {#each resultado.lista?.alunos ?? [] as aluno (aluno.id)}
                                        <li>{aluno.nome} — {aluno.presenca === 'P' ? 'Presente' : 'Ausente'}{aluno.motivo ? ` · ${aluno.motivo}` : ''}</li>
                                    {/each}
                                </ul>
                            {/if}
                        {/if}
                    </section>
                {:else if resultado.enquete.modalidade === 'informe'}
                    {@render checklistDoFluxo(resultado)}
                {:else if resultado.enquete.modalidade === 'publicacao'}
                    <section aria-labelledby="gs-arquivo-conteudo-titulo">
                        <h4 id="gs-arquivo-conteudo-titulo">Conteúdo publicado</h4>
                        {#if resultado.texto}
                            <p class="gs-relatorio-texto">{resultado.texto}</p>
                        {/if}
                        {#if (resultado.campos ?? []).length === 0}
                            <p class="sys-muted">Nenhum slot preenchido.</p>
                        {:else}
                            <dl class="gs-relatorio-respostas">
                                {#each resultado.campos ?? [] as campo (campo.indice)}
                                    <dt>{campo.rotulo}</dt>
                                    <dd>{campo.valor || SEM_DATA}</dd>
                                {/each}
                            </dl>
                        {/if}
                    </section>
                    {@render checklistDoFluxo(resultado)}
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
    .gs-lista-simples {
        list-style: none;
        margin: 0 0 0.6rem;
        padding: 0;
        display: grid;
        gap: 0.25rem;
    }
    .gs-relatorio-texto {
        margin: 0;
        padding: 0.6rem 0.75rem;
        background: var(--sys-fundo-subtil);
        border-left: 3px solid var(--sys-acento);
        border-radius: var(--sys-raio);
        white-space: pre-wrap;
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
