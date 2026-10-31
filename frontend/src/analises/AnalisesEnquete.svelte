<script lang="ts">
    import { onMount, tick } from 'svelte';
    import { operationApi } from '../lib/api';
    import { aprisionarFoco } from '../lib/foco';
    import type { ConfigApp } from '../lib/mount';
    import ToastStack from '../gestao/ToastStack.svelte';
    import type { Auditoria, ItemChecklistInforme } from '../gestao/types';
    import ChecklistInforme from '../gestao/ChecklistInforme.svelte';
    import { linhaSecundaria } from '../lib/registros';
    import AuditoriaLista from '../lib/AuditoriaLista.svelte';
    import DialogoParecer from './DialogoParecer.svelte';
    import DialogoConfirmacao from '../gestao/DialogoConfirmacao.svelte';
    import HistoricoMovimentos from '../lib/HistoricoMovimentos.svelte';
    import IconeInforme from '../lib/IconeInforme.svelte';
    import IconePublicacao from '../lib/IconePublicacao.svelte';
    import MapaFluxo from '../lib/MapaFluxo.svelte';
    import { passosDoFluxo } from '../lib/fluxo';
    import { SEM_DATA, dataCurta as data, dataHora } from '../lib/datas';

    /**
     * Modo embutido: a Caixa abre a análise sem sair da página (AGENTS.md §1).
     *
     * Sem os atalhos (o anfitrião tem os próprios), abrindo direto em
     * `modoInicial`/`registroInicial`; ao fechar o drawer, avisa o anfitrião por
     * `aoFechar` em vez de devolver o foco a um botão daqui (não existe).
     */
    let { config, embutido = false, naPagina = false, modoInicial = null, registroInicial = 0,
        diario = false, secaoInicial = null, aoFechar = null, aoAtualizar = null }: {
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
        registroInicial?: number;
        /**
         * Diário de instrução: usa a modalidade da lista de presença, mas a tela é
         * própria (§1) e a lista filtra a coluna `diario` no servidor.
         */
        diario?: boolean;
        /**
         * Seção em que o app embutido abre: o selo "Analisada" da Caixa de saída
         * abre a lista já em Analisadas.
         */
        secaoInicial?: 'analise' | 'analisadas' | null;
        aoFechar?: (() => void) | null;
        /**
         * Embutido na Caixa: avisa o anfitrião depois de concluir a etapa, para
         * ele recarregar entrada/saída sem esperar a página ser recarregada.
         */
        aoAtualizar?: (() => void) | null;
    } = $props();

    type Analise = {
        enqueteid: number;
        name: string;
        title: string;
        modalidade?: 'enquete' | 'informe' | 'publicacao' | 'lista_presenca' | 'diario';
        description?: string;
        datainicio: number;
        datafim: number;
        arquivado: boolean;
        /** Diário de instrução: mesma modalidade da lista, com o selo próprio. */
        diario?: boolean;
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
        enquete: { name: string; title: string; datainicio: number; datafim: number; anonima: boolean; situacao: Situacao; respondida: boolean };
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
            title: string;
            modalidade?: 'enquete' | 'informe' | 'publicacao' | 'lista_presenca' | 'diario';
            description?: string;
            anonima: boolean;
            situacao: Situacao;
            arquivadaem: number;
            arquivadapor: string;
            timecreated: number;
            criadopor: string;
        };
        anonima: boolean;
        arquivo?: { nome: string; tamanho: number; url: string } | null;
        /** Informe: check-list do snapshot e a marcação do responsável pela etapa. */
        checklist?: ItemChecklistInforme[];
        podechecklist?: boolean;
        /** Informe: áreas de texto da modalidade com o valor preenchido. */
        informecampos?: { ordem: number; nome: string; valor: string }[];
        /** Publicação: texto renderizado e slots preenchidos (não há respostas). */
        texto?: string;
        campos?: { indice: number; rotulo: string; tipo: string; valor: string }[];
        respostas: RespostaResultado[];
        /** Lista de presença: eventos e presenças (não há respostas). */
        lista?: {
            lista: {
                tempo_limite: number;
                projetonome: string;
                projetocode?: string;
                cursonome: string;
                observacoes: string;
                /** Diário de instrução: a mesma modalidade da lista, sem presença. */
                diario?: boolean;
                fatos?: { id: number; legendaid: number; name: string; sigla: string; title: string }[];
            } | null;
            eventos: { id: number; data: number; nome: string; starttime: string; endtime: string }[];
            alunos: {
                id: number; userid: number; nome: string; email: string; presenca: 'P' | 'A'; motivo: string;
                /** Diário: observação do docente e fatos observados do estudante. */
                observacao?: string;
                fatolegendaids?: number[];
                fatos?: string[];
                /** Siglas dos fatos, na mesma ordem dos nomes. */
                fatosiglas?: string[];
            }[];
        };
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
    // Drawer Detalhes: identificação em cards e trilha de auditoria no fim.
    let detalheAuditoria = $state<Auditoria[]>([]);
    let detalheSituacao = $state('');
    let modalGatilho: HTMLElement | null = null;
    let detalheGatilho: HTMLElement | null = null;
    // Modal central da análise: <dialog> nativo com foco preso e Esc próprio.
    let dialogoAnalise: HTMLDialogElement | undefined = $state();
    // O modal só existe enquanto aberto (no informe o histórico e o fluxo ficam no drawer).
    let modalAberto = $state(false);
    // Detalhe do informe: drawer da direita, não modal (§12), com fluxo e histórico.
    let detalheAberto = $state(false);
    let detalheResultado = $state<Resultado | null>(null);
    let detalheHistorico = $state<Historico | null>(null);
    let detalheCarregando = $state(false);
    let painelDetalhe: HTMLElement | null = $state(null);
    let carregando = $state(true);
    // O drawer só abre pelo botão, nunca automaticamente.
    let aberto = $state(false);
    let gatilho: HTMLElement | null = null;
    let painel: HTMLElement | null = $state(null);
    let toasts: ReturnType<typeof ToastStack> | undefined = $state();

    /** Seção escolhida no menu lateral do drawer. */
    let secaoAtiva = $state<'analise' | 'analisadas'>('analise');
    /** Atalho que abriu o drawer: enquetes, informes, publicações e listas de presença têm listas separadas. */
    let modo = $state<'enquete' | 'informe' | 'publicacao' | 'lista_presenca'>('enquete');
    /** Itens da modalidade do atalho aberto. */
    // O diário tem modalidade própria (`diario`): a tela dele filtra pela
    // modalidade do registro, e não pela modalidade do atalho.
    let itensDoModo = $derived(enquetes.filter((item) =>
        (item.modalidade ?? 'enquete') === (diario ? 'diario' : modo)));
    /** Itens que ainda aguardam análise deste analista. */
    let pendentes = $derived(itensDoModo.filter((item) => !item.enviado && !item.arquivado));
    /** Itens já analisados, enviados para o arquivo ou arquivados. */
    let analisadas = $derived(itensDoModo.filter((item) => item.enviado || item.arquivado));
    let listaAtiva = $derived(secaoAtiva === 'analise' ? pendentes : analisadas);
    let ehInforme = $derived(modo === 'informe');
    let ehPublicacao = $derived(modo === 'publicacao');
    let ehListaPresenca = $derived(modo === 'lista_presenca');
    /** Nome da modalidade, usado no subtítulo do modal e no cabeçalho do drawer. */
    let nomeModalidade = $derived(ehInforme ? 'Informe'
        : ehPublicacao ? 'Publicação'
        : ehListaPresenca ? (diario ? 'Diário de instrução' : 'Lista de presença') : 'Enquete');
    /** Rótulo do subtítulo do modal de análise (a enquete diz o modo de resposta). */
    let rotuloModalidade = $derived(modo === 'enquete'
        ? ((historico?.enquete.anonima ?? resultado?.enquete.anonima) ? 'Anônima' : 'Identificada')
        : nomeModalidade);
    /** Na lista de presença o parecer é opcional; nas demais modalidades ele é exigido (§11). */
    let parecerObrigatorio = $derived(!ehListaPresenca);
    /** Rótulo no plural da modalidade do atalho, usado nos títulos e no vazio. */
    let nomePlural = $derived(ehInforme ? 'informes' : ehPublicacao ? 'publicações'
        : ehListaPresenca ? 'listas de presença' : 'enquetes');
    /** Concordância dos rótulos com o plural da modalidade (informe é masculino). */
    let rotuloConcluido = $derived(ehInforme ? 'analisados' : 'analisadas');
    let rotuloTabela = $derived(
        `${nomePlural.charAt(0).toUpperCase()}${nomePlural.slice(1)} ` +
        (secaoAtiva === 'analise' ? 'em análise' : rotuloConcluido),
    );
    let textoVazioSecao = $derived.by(() => {
        if (ehInforme) {
            return secaoAtiva === 'analise' ? 'Nenhum informe aguardando análise.' : 'Nenhum informe analisado ainda.';
        }
        if (ehPublicacao) {
            return secaoAtiva === 'analise' ? 'Nenhuma publicação aguardando análise.' : 'Nenhuma publicação analisada ainda.';
        }
        if (ehListaPresenca) {
            return secaoAtiva === 'analise'
                ? 'Nenhuma lista de presença aguardando análise.'
                : 'Nenhuma lista de presença analisada ainda.';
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
        const r = await operationApi<{ enquetes: Analise[] }>(config.apiUrl, config.sesskey,
            // Só o diário manda o filtro: `false` fazia o backend filtrar a lista de
            // presença e descartar enquete, informe e publicação (§14).
            'analise_listar', diario ? { diario: true } : {});
        carregando = false;
        if (r.ok) {
            enquetes = r.enquetes;
        } else {
            toasts?.mostrar('error', r.error);
        }
    }

    /** Abre o drawer no atalho escolhido e move o foco para o painel. */
    async function abrir(evento: MouseEvent | null, modoEscolhido: 'enquete' | 'informe' | 'publicacao' | 'lista_presenca'): Promise<void> {
        // Embutido na Caixa não há atalho daqui para receber o foco de volta.
        gatilho = evento ? evento.currentTarget as HTMLElement : null;
        modo = modoEscolhido;
        secaoAtiva = 'analise';
        aberto = true;
        await tick();
        painel?.focus();
    }

    /** Fecha só o drawer da lista; as camadas abertas por cima continuam. */
    async function fechar(): Promise<void> {
        aberto = false;
        await tick();
        // Embutido na Caixa: fechar a lista devolve a página ao anfitrião, que
        // desmonta a análise e devolve o foco ao botão Analisar (§17).
        if (embutido) {
            aoFechar?.();
            return;
        }
        // Com o modal aberto, o foco pertence a ele (top layer).
        if (dialogoAnalise?.open) {
            dialogoAnalise.focus();
            return;
        }
        gatilho?.focus();
    }

    function aoTeclar(evento: KeyboardEvent): void {
        // Qualquer <dialog> aberto (análise, parecer ou conclusão) está na top
        // layer: tem o próprio Esc/foco e a lista por trás não recebe teclas.
        if (document.querySelector('dialog[open]')) return;
        // Na página não há camada para prender nem para fechar com Esc: só o
        // detalhe da direita, quando estiver aberto.
        if (aberto && !naPagina && evento.key === 'Tab') {
            // O detalhe do informe, quando aberto, também entra no trap (§12).
            aprisionarFoco(evento, [painel, painelDetalhe], painel);
            return;
        }
        if (evento.key !== 'Escape') return;
        // Esc em camadas: o detalhe do informe fecha antes da lista.
        if (detalheAberto) {
            evento.preventDefault();
            void fecharDrawer();
            return;
        }
        if (aberto && !naPagina) {
            evento.preventDefault();
            void fechar();
        }
    }

    /**
     * Botão Análise: abre o modal central com o que é preciso para analisar (descrição,
     * anexo, usuários do fluxo e a modalidade) e as ações de parecer/conclusão.
     */
    async function abrirAnalise(evento: MouseEvent | null, item: Analise): Promise<void> {
        modalGatilho = evento ? evento.currentTarget as HTMLElement : null;
        carregandoHistorico = true;
        resultado = null;
        historico = null;
        const res = await operationApi<Resultado>(config.apiUrl, config.sesskey, 'analise_resultado', {
            enqueteid: item.enqueteid,
        });
        // Na enquete o modal mostra período, modo e situação: vêm do histórico da caixa.
        const hist = (item.modalidade ?? 'enquete') === 'enquete'
            ? await operationApi<Historico>(config.apiUrl, config.sesskey, 'caixa_historico', {
                enqueteid: item.enqueteid,
            })
            : null;
        carregandoHistorico = false;
        if (!res.ok) {
            toasts?.mostrar('error', res.error);
            return;
        }
        if (hist && !hist.ok) {
            toasts?.mostrar('error', hist.error);
            return;
        }
        resultado = res;
        historico = hist;
        modalAberto = true;
        await tick();
        if (dialogoAnalise && !dialogoAnalise.open) {
            dialogoAnalise.showModal();
        }
        dialogoAnalise?.focus();
    }

    /** Botão Detalhes: drawer da direita com cabeçalho, mapa do fluxo e histórico. */
    async function abrirDrawer(evento: MouseEvent, item: Analise): Promise<void> {
        detalheGatilho = evento.currentTarget as HTMLElement;
        detalheAberto = true;
        detalheCarregando = true;
        detalheResultado = null;
        detalheHistorico = null;
        detalheAuditoria = [];
        detalheSituacao = rotuloSituacaoItem(item);
        // A entidade da trilha acompanha a modalidade do registro (§10): informe,
        // publicação e lista de presença usam o mesmo nome da tabela lógica.
        const entidadeAuditoria = item.modalidade === 'informe' ? 'informe'
            : item.modalidade === 'publicacao' ? 'publicacao'
                : (item.modalidade === 'lista_presenca' || item.modalidade === 'diario')
                    ? 'lista_presenca'
                    : 'enquete';
        const [r, res, aud] = await Promise.all([
            operationApi<Historico>(config.apiUrl, config.sesskey, 'caixa_historico', { enqueteid: item.enqueteid }),
            operationApi<Resultado>(config.apiUrl, config.sesskey, 'analise_resultado', { enqueteid: item.enqueteid }),
            operationApi<{ registros: Auditoria[] }>(config.apiUrl, config.sesskey, 'auditoria_listar', {
                entidade: entidadeAuditoria,
                itemid: item.enqueteid,
            }),
        ]);
        detalheCarregando = false;
        if (!r.ok) {
            toasts?.mostrar('error', r.error);
            return;
        }
        if (!res.ok) {
            toasts?.mostrar('error', res.error);
            return;
        }
        detalheHistorico = r;
        detalheResultado = res;
        // A trilha é complementar: sem view o analista continua vendo o detalhe.
        detalheAuditoria = aud.ok ? aud.registros : [];
        await tick();
        painelDetalhe?.focus();
    }

    /** Situação do registro na tela, a mesma do selo da lista. */
    function rotuloSituacaoItem(item: Analise): string {
        if (item.arquivado) {
            const modalidade = item.modalidade ?? 'enquete';
            return modalidade === 'enquete' || modalidade === 'lista_presenca' ? 'Arquivada' : 'Arquivado';
        }
        return item.enviado ? 'Analisada' : 'Em análise';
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
            : 'Análise concluída: registro enviado para a próxima etapa.');
        await fecharDetalhe();
        if (detalheAberto) {
            await fecharDrawer();
        }
        await carregar();
        // A Caixa é o anfitrião: as duas listas dela mudaram de estado agora.
        aoAtualizar?.();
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

    /** Fecha o modal da análise e devolve o foco ao botão que o abriu. */
    async function fecharDetalhe(): Promise<void> {
        const alvo = modalGatilho?.isConnected ? modalGatilho : gatilho;
        if (dialogoAnalise?.open) {
            dialogoAnalise.close();
        }
        historico = null;
        resultado = null;
        modalAberto = false;
        await tick();
        alvo?.focus();
    }

    /** Fecha o drawer de detalhes e devolve o foco ao botão Detalhes. */
    async function fecharDrawer(): Promise<void> {
        const alvo = detalheGatilho?.isConnected ? detalheGatilho : gatilho;
        detalheAberto = false;
        detalheResultado = null;
        detalheHistorico = null;
        detalheAuditoria = [];
        detalheSituacao = '';
        await tick();
        alvo?.focus();
    }

    function rotuloSituacao(situacao: Situacao): string {
        if (situacao === 'aguardando') return 'Aguarda abertura';
        if (situacao === 'encerrada') return 'Encerrada';
        return 'Aberta';
    }

    onMount(async () => {
        await carregar();
        // Embutido na Caixa: abre o drawer no modo pedido e, em seguida, o modal
        // de análise do registro clicado, sem passar pelos atalhos da seção.
        if (!embutido || !modoInicial) {
            return;
        }
        await abrir(null, modoInicial);
        // O selo "Analisada" da Caixa abre a lista já na seção Analisadas (§11).
        secaoAtiva = secaoInicial ?? 'analise';
        const item = enquetes.find((registro) => registro.enqueteid === registroInicial);
        if (item) {
            await abrirAnalise(null, item);
        }
    });

    // Embutido na página (Relatório detalhado): a lista já foi carregada no
    // onMount acima; a modalidade vem da sidebar, que troca de seção sem
    // desmontar o app.
    $effect(() => {
        if (!naPagina || !modoInicial || modoInicial === modo) {
            return;
        }
        modo = modoInicial;
        secaoAtiva = 'analise';
    });

    // A seção do diário e a da lista compartilham a modalidade: recarrega a lista ao
    // alternar entre elas, senão a tela continuaria com os itens da outra.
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
            <span>Análise de enquete</span>
        </button>
        <button type="button" class="sys-btn sys-btn-quadrado-rotulo"
            onclick={(evento) => abrir(evento, 'informe')} aria-haspopup="dialog">
            <IconeInforme />
            <span>Análise de informe</span>
        </button>
        <button type="button" class="sys-btn sys-btn-quadrado-rotulo"
            onclick={(evento) => abrir(evento, 'publicacao')} aria-haspopup="dialog">
            <IconePublicacao />
            <span>Análise de publicação</span>
        </button>
        <button type="button" class="sys-btn sys-btn-quadrado-rotulo"
            onclick={(evento) => abrir(evento, 'lista_presenca')} aria-haspopup="dialog">
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <rect width="8" height="4" x="8" y="2" rx="1" ry="1" />
                <path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2" />
                <path d="m9 14 2 2 4-4" />
            </svg>
            <span>Análise de lista de presença</span>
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
            'aria-labelledby': 'gs-analises-titulo', tabindex: -1 })}
        bind:this={painel}>
        {#if !naPagina}
        <div class="sys-drawer-cabecalho">
            <div class="sys-faixa-escura">
                <h2 id="gs-analises-titulo">{ehInforme ? 'Análise de informe'
                    : ehPublicacao ? 'Análise de publicação'
                    : ehListaPresenca
                        ? (diario ? 'Análise de diário de instrução' : 'Análise de lista de presença')
                        : 'Análise de enquete'}</h2>
                <p class="sys-muted">
                    {ehInforme
                        ? 'Informes recebidos para análise e os já analisados.'
                        : ehPublicacao
                            ? 'Publicações recebidas para análise e as já analisadas.'
                            : ehListaPresenca
                                ? (diario
                                    ? 'Diários de instrução recebidos para análise e os já analisados.'
                                    : 'Listas de presença recebidas para análise e as já analisadas.')
                            : 'Enquetes recebidas para análise e as já analisadas.'}
                </p>
            </div>
            <button type="button" class="sys-btn sys-btn-ghost sys-btn-sm" onclick={fechar}>Fechar</button>
        </div>
        {/if}
        <div class={naPagina ? 'gs-na-pagina' : 'sys-drawer-corpo gs-drawer-corpo'}>
            {#if naPagina}
                <!-- Na página as duas seções são abas, não itens da sidebar (§1). -->
                <div class="gs-abas" role="group" aria-label="Seções da análise">
                    <button type="button" class="sys-btn sys-btn-sm"
                        class:sys-btn-primary={secaoAtiva === 'analise'}
                        class:sys-btn-outline={secaoAtiva !== 'analise'}
                        aria-pressed={secaoAtiva === 'analise'}
                        onclick={() => (secaoAtiva = 'analise')}>Em análise</button>
                    <button type="button" class="sys-btn sys-btn-sm"
                        class:sys-btn-primary={secaoAtiva === 'analisadas'}
                        class:sys-btn-outline={secaoAtiva !== 'analisadas'}
                        aria-pressed={secaoAtiva === 'analisadas'}
                        onclick={() => (secaoAtiva = 'analisadas')}>{ehInforme ? 'Analisados' : 'Analisadas'}</button>
                </div>
            {:else}
            <nav class="gs-menu" aria-label="Seções da análise">
                <button type="button" class="sys-btn sys-btn-quadrado gs-menu-item"
                    class:gs-menu-ativo={secaoAtiva === 'analise'}
                    aria-label={`${nomePlural.charAt(0).toUpperCase()}${nomePlural.slice(1)} em análise`} data-dica="Em análise"
                    aria-current={secaoAtiva === 'analise' ? 'page' : undefined}
                    onclick={() => (secaoAtiva = 'analise')}>
                    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                        <circle cx="12" cy="12" r="10" />
                        <path d="M12 6v6l4 2" />
                    </svg>
                </button>
                <button type="button" class="sys-btn sys-btn-quadrado gs-menu-item"
                    class:gs-menu-ativo={secaoAtiva === 'analisadas'}
                    aria-label={`${nomePlural.charAt(0).toUpperCase()}${nomePlural.slice(1)} ${rotuloConcluido}`} data-dica="Analisadas"
                    aria-current={secaoAtiva === 'analisadas' ? 'page' : undefined}
                    onclick={() => (secaoAtiva = 'analisadas')}>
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
                                    {#if modo === 'enquete'}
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
                                        {#if modo === 'enquete'}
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
                                                    ? ((item.modalidade ?? 'enquete') === 'enquete'
                                                        || item.modalidade === 'lista_presenca' ? 'Arquivada' : 'Arquivado')
                                                    : item.enviado ? 'Analisada' : 'Em análise'}
                                            </span>
                                        </td>
                                        <td class="gs-acoes">
                                            <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                                disabled={carregandoHistorico}
                                                onclick={(evento) => abrirAnalise(evento, item)}>
                                                Análise<span class="sr-only"> {item.name}</span>
                                            </button>
                                            <!-- O Detalhes é do analista em todas as modalidades (§17):
                                                 caixa_historico e analise_resultado liberam quem tem etapa no
                                                 fluxo; a trilha de auditoria é complementar. -->
                                            <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                                onclick={(evento) => abrirDrawer(evento, item)}>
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

<!-- Análise em modal central (§17): conteúdo para analisar, usuários, pareceres e
     conclusão da etapa. O <dialog> nativo prende o foco e tem o Esc; no informe o fluxo
     e o histórico ficam no drawer Detalhes, aberto pelo botão ao lado. -->
{#if modalAberto && resultado}
    <dialog class="sys-modal gs-modal-analise gs-modal-analise-cheia"
        aria-labelledby="gs-analise-detalhe-titulo" tabindex="-1"
        bind:this={dialogoAnalise}
        oncancel={(evento) => {
            evento.preventDefault();
            void fecharDetalhe();
        }}>
        <div class="sys-card-body gs-relatorio">
            <div class="sys-drawer-cabecalho">
                <div class="sys-faixa-escura">
                    <h2 id="gs-analise-detalhe-titulo">{resultado.enquete.name}</h2>
                    <p class="sys-muted gs-modal-subtitulo">
                        {linhaSecundaria(resultado.enquete.name, resultado.enquete.title, rotuloModalidade)}
                    </p>
                </div>
                <button type="button" class="sys-btn sys-btn-ghost sys-btn-sm" onclick={fecharDetalhe}>Fechar</button>
            </div>
            <!-- Código e tipo ficam só no cabeçalho; aqui vai o que é próprio de cada modalidade. -->
            <dl class="gs-relatorio-respostas">
                {#if resultado?.enquete.modalidade === 'informe'}
                    {#if resultado.arquivo}
                        <dt>Anexo</dt>
                        <dd><a class="sys-btn sys-btn-outline sys-btn-sm" href={resultado.arquivo.url}>Abrir anexo</a></dd>
                    {/if}
                    {#each resultado.informecampos ?? [] as campo (campo.nome)}
                        <dt>{campo.nome}</dt>
                        <dd class="gs-campo-valor">{campo.valor || SEM_DATA}</dd>
                    {/each}
                {:else if resultado?.enquete.modalidade !== 'lista_presenca'
                    && resultado?.enquete.modalidade !== 'diario' && historico}
                    <dt>Período</dt>
                    <dd>{data(historico.enquete.datainicio)} a {data(historico.enquete.datafim)}</dd>
                    <dt>Modo</dt>
                    <dd>{historico.enquete.anonima ? 'Anônima' : 'Identificada'}</dd>
                    <dt>Resposta</dt>
                    <dd>{historico.enquete.respondida ? 'Respondida' : 'Não respondida'}</dd>
                {/if}
                {#if historico}
                    <dt>Situação</dt>
                    <dd>{rotuloSituacao(historico.enquete.situacao)}</dd>
                {/if}
            </dl>

            {#if resultado}
                {#snippet checklistDoFluxo(atual: NonNullable<typeof resultado>)}
                    <!-- Check-list do informe e da publicação: quem marca é o responsável
                         pela etapa de análise atual (§11). -->
                    <section aria-labelledby="gs-analise-checklist-titulo">
                        <h4 id="gs-analise-checklist-titulo">Check-list</h4>
                        <ChecklistInforme {config} enqueteid={atual.enquete.id}
                            itens={atual.checklist ?? []} podeMarcar={atual.podechecklist ?? false}
                            aoErro={(mensagem) => toasts?.mostrar('error', mensagem)}
                            aoAtualizar={(itens) => {
                                // O modal é a fonte da tela: a marcação vai para o resultado aberto.
                                if (resultado) resultado = { ...resultado, checklist: itens };
                            }} />
                    </section>
                {/snippet}

                {#if resultado.enquete.modalidade === 'lista_presenca'
                    || resultado.enquete.modalidade === 'diario'}
                    {@const diario = resultado.enquete.modalidade === 'diario'
                        || resultado.lista?.lista?.diario === true}
                    <section aria-labelledby="gs-resultado-titulo">
                        <!-- O diário de instrução é a mesma modalidade da lista: sem
                             presença P/A, o conteúdo é a observação e os fatos. -->
                        <h4 id="gs-resultado-titulo">{diario ? 'Diário de instrução' : 'Lista de presença'}</h4>
                        {#if resultado.lista?.lista}
                            <dl class="gs-relatorio-respostas">
                                {#if !diario}
                                    <dt>Projeto pedagógico</dt>
                                    <dd>{resultado.lista.lista.projetonome || SEM_DATA}</dd>
                                {/if}
                                <dt>Curso</dt>
                                <dd>{resultado.lista.lista.cursonome || SEM_DATA}</dd>
                                {#if !diario}
                                    <dt>Tempo limite</dt>
                                    <dd>{resultado.lista.lista.tempo_limite} minuto(s)</dd>
                                {/if}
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
                                        <li>{fato.sigla ? `${fato.sigla} · ` : ''}{fato.name}</li>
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
                                                <!-- A sigla da legenda acompanha o fato observado do estudante. -->
                                                <span class="sys-muted"> · Fatos: {aluno.fatos?.map((nome, indice) =>
                                                    aluno.fatosiglas?.[indice]
                                                        ? `${nome} (${aluno.fatosiglas?.[indice]})`
                                                        : nome).join(', ')}</span>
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
                                        <li>
                                            {aluno.nome} — {aluno.presenca === 'P' ? 'Presente' : 'Ausente'}
                                            {aluno.motivo ? ` · ${aluno.motivo}` : ''}
                                        </li>
                                    {/each}
                                </ul>
                            {/if}
                        {/if}
                    </section>
                {:else if resultado.enquete.modalidade === 'informe'}
                    {@render checklistDoFluxo(resultado)}
                {:else if resultado.enquete.modalidade === 'publicacao'}
                    <section aria-labelledby="gs-resultado-titulo">
                        <h4 id="gs-resultado-titulo">Conteúdo publicado</h4>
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
                {:else}
                <section aria-labelledby="gs-resultado-titulo">
                    <h4 id="gs-resultado-titulo">Resultados</h4>
                    {#if resultado.anonima}
                        <p class="sys-muted">Enquete anônima: as respostas não são exibidas.</p>
                    {:else if resultado.respostas.length === 0}
                        <p class="sys-muted">Nenhuma resposta registrada.</p>
                    {:else}
                        {#each resultado.respostas as resposta (resposta.id)}
                            <!-- Cada resposta em um collapse: a lista fica compacta e o
                                 analista abre só a que precisa ler. -->
                            <details class="gs-resposta">
                                <summary>
                                    <span class="gs-relatorio-meta">{resposta.usuario} · {dataHora(resposta.timecreated)}</span>
                                </summary>
                                <dl class="gs-relatorio-respostas">
                                    {#each resposta.itens as item (item.ordem)}
                                        <dt>{item.enunciado}</dt>
                                        <dd>{item.resposta || SEM_DATA}</dd>
                                    {/each}
                                </dl>
                            </details>
                        {/each}
                    {/if}
                </section>
                {/if}

                <!-- Pareceres no fim do modal: primeiro o que se analisa, depois a opinião e a conclusão. -->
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
                        {@const faltaParecer = parecerObrigatorio && !resultado.pareceratual}
                        <div class="gs-parecer-acoes">
                            <button type="button" class="sys-btn sys-btn-primary sys-btn-sm"
                                disabled={faltaParecer}
                                title={faltaParecer ? 'Registre o parecer antes de concluir a análise.' : undefined}
                                onclick={() => (confirmarConclusaoAberta = true)}>
                                Concluir análise
                            </button>
                            {#if faltaParecer}
                                <p class="sys-muted">Registre o parecer desta etapa para concluir a análise.</p>
                            {/if}
                        </div>
                    {/if}
                </section>
            {/if}

        </div>
    </dialog>
{/if}

<!-- Detalhes das modalidades com duas camadas: drawer da direita, não modal (§12).
     Fecha só por Fechar e Esc, sem backdrop; o fluxo (mapa) e o histórico ficam aqui. -->
{#if detalheAberto}
    <div class="sys-drawer-direita" role="dialog" aria-labelledby="gs-analise-drawer-titulo" tabindex="-1"
        bind:this={painelDetalhe}>
        <div class="sys-drawer-cabecalho">
            <div class="sys-faixa-escura">
                <h2 id="gs-analise-drawer-titulo">{detalheResultado?.enquete.name ?? 'Detalhes'}</h2>
                <p class="sys-muted">Fluxo, histórico e auditoria</p>
            </div>
            <button type="button" class="sys-btn sys-btn-ghost sys-btn-sm" onclick={fecharDrawer}>Fechar</button>
        </div>
        <div class="sys-drawer-corpo gs-detalhe">
            {#if detalheCarregando}
                <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
            {:else if detalheResultado}
                <!-- Identificação em cards separados, como pedido para o drawer. -->
                <div class="gs-analise-cards">
                    <div class="sys-card">
                        <div class="sys-card-body">
                            <p class="gs-analise-card-rotulo">Título</p>
                            <p class="gs-analise-card-valor">{detalheResultado.enquete.title || SEM_DATA}</p>
                        </div>
                    </div>
                    <div class="sys-card">
                        <div class="sys-card-body">
                            <p class="gs-analise-card-rotulo">Tipo</p>
                            <p class="gs-analise-card-valor">{nomeModalidade}</p>
                        </div>
                    </div>
                    <div class="sys-card">
                        <div class="sys-card-body">
                        </div>
                    </div>
                    <div class="sys-card">
                        <div class="sys-card-body">
                            <p class="gs-analise-card-rotulo">Situação</p>
                            <p class="gs-analise-card-valor">{detalheSituacao || SEM_DATA}</p>
                        </div>
                    </div>
                    <div class="sys-card">
                        <div class="sys-card-body">
                            <p class="gs-analise-card-rotulo">Arquivada por</p>
                            <p class="gs-analise-card-valor">{detalheResultado.enquete.arquivadapor || SEM_DATA}</p>
                        </div>
                    </div>
                </div>

                <section class="gs-analise-usuarios" aria-labelledby="gs-analise-usuarios-titulo">
                    <h3 id="gs-analise-usuarios-titulo" class="sys-card-title">Usuários</h3>
                    <dl class="gs-relatorio-respostas">
                        <dt>Enviado por</dt>
                        <dd>{detalheResultado.enquete.criadopor || SEM_DATA}</dd>
                        <dt>Enviado em</dt>
                        <dd>{dataHora(detalheResultado.enquete.timecreated)}</dd>
                        {#if detalheResultado.etapaatual}
                            <dt>Etapa atual</dt>
                            <dd>
                                {detalheResultado.etapaatual.tipo === 'analise' ? 'Análise' : 'Arquivamento'}
                                com {detalheResultado.etapaatual.usuario || SEM_DATA}
                            </dd>
                        {/if}
                    </dl>
                </section>

                <MapaFluxo id="gs-analise-drawer-mapa"
                    passos={passosDoFluxo({
                        timecreated: detalheResultado.enquete.timecreated,
                        criadopor: detalheResultado.enquete.criadopor,
                        etapas: detalheResultado.etapas,
                        etapaatual: detalheResultado.etapaatual,
                    })}
                    descricao="Da criação às etapas de análise e arquivamento, com o responsável de cada uma." />

                <section class="gs-analise-usuarios" aria-labelledby="gs-analise-participantes-titulo">
                    <h3 id="gs-analise-participantes-titulo" class="sys-card-title">Participantes do fluxo</h3>
                    {#if (detalheResultado.etapas ?? []).length === 0}
                        <p class="sys-muted">Nenhuma etapa definida.</p>
                    {:else}
                        <ul class="gs-lista-simples">
                            {#each detalheResultado.etapas as etapa (etapa.id)}
                                <li>
                                    {etapa.ordem}. {etapa.tipo === 'analise' ? 'Análise' : 'Arquivamento'} — {etapa.usuario}
                                    {etapa.situacao === 'concluida' ? ' (concluída)' : ''}
                                </li>
                            {/each}
                        </ul>
                    {/if}
                </section>

                {#if detalheHistorico}
                    <HistoricoMovimentos id="gs-analise-drawer-historico"
                        movimentos={detalheHistorico.movimentos} />
                {/if}

                <section aria-labelledby="gs-analise-drawer-auditoria-titulo">
                    <h3 id="gs-analise-drawer-auditoria-titulo" class="sys-card-title">Trilha de auditoria</h3>
                    {#if detalheAuditoria.length === 0}
                        <p class="sys-muted">Nenhum registro de auditoria.</p>
                    {:else}
                        <AuditoriaLista registros={detalheAuditoria} />
                    {/if}
                </section>
            {/if}
        </div>
    </div>
{/if}

<DialogoConfirmacao
    aberto={confirmarConclusaoAberta}
    titulo="Concluir análise"
    mensagem={`Concluir a análise de "${resultado?.enquete.name ?? ''}"? O registro segue para a próxima etapa do fluxo e a ação será registrada no histórico de auditoria.`}
    textoConfirmar="Concluir"
    aoConfirmar={concluirAnalise}
    aoCancelar={() => (confirmarConclusaoAberta = false)}
/>

{#if modalAberto && resultado && resultado.podeparecer}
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
    /* Ações de parecer e conclusão da etapa: alinhadas à direita, sem
       empilhar cada botão numa linha própria. */
    .gs-parecer-acoes {
        display: flex;
        flex-wrap: wrap;
        justify-content: flex-end;
        gap: 0.6rem;
    }
    /* Áreas de texto do informe: o conteúdo digitado mantém as quebras de linha. */
    .gs-campo-valor {
        white-space: pre-wrap;
    }
    .gs-lista-simples {
        list-style: none;
        margin: 0 0 0.6rem;
        padding: 0;
        display: grid;
        gap: 0.25rem;
    }
    .gs-modal-analise {
        width: min(760px, calc(100vw - 2rem));
        max-height: calc(100vh - 3rem);
        overflow-y: auto;
    }
    /* O conteúdo ocupa todo o modal em todas as modalidades. O diálogo usa a altura
       disponível e o corpo (.sys-card-body) toma o tamanho inteiro, rolando por
       dentro — com o cabeçalho (e o Fechar) fixo no topo. */
    .gs-modal-analise-cheia {
        height: calc(100vh - 3rem);
        overflow: hidden;
    }
    .gs-modal-analise-cheia > .sys-card-body {
        box-sizing: border-box;
        width: 100%;
        height: 100%;
        overflow-y: auto;
    }
    /* Cabeçalho no padrão do drawer (faixa escura + Fechar no canto), fixo no topo
       enquanto o corpo rola. */
    .gs-modal-analise-cheia > .sys-card-body > .sys-drawer-cabecalho {
        position: sticky;
        top: 0;
        z-index: 1;
        padding-bottom: 0.5rem;
        background: var(--sys-superficie);
    }
    .gs-modal-subtitulo {
        margin: 0.15rem 0 0;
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

    .gs-relatorio-item {
        border: 1px solid var(--color-base-300);
        border-radius: 0.5rem;
        padding: 0.75rem;
        display: grid;
        gap: 0.5rem;
    }

    /* Resposta da enquete em collapse: só o cabeçalho aparece até abrir. */
    .gs-resposta {
        border: 1px solid var(--color-base-300);
        border-radius: 0.5rem;
        padding: 0.5rem 0.75rem;
    }

    .gs-resposta summary {
        cursor: pointer;
        font-weight: 600;
    }

    .gs-resposta[open] summary {
        margin-bottom: 0.5rem;
    }

    .gs-relatorio-meta {
        margin: 0;
        font-size: 0.8125rem;
        color: var(--sys-muted);
    }

    .gs-parecer {
        display: grid;
        gap: 0.5rem;
        justify-items: start;
    }

    .gs-analise-usuarios {
        display: grid;
        gap: 0.5rem;
        justify-items: start;
        margin-top: 0.25rem;
    }

    /* Identificação do drawer Detalhes: um card por informação. */
    .gs-analise-cards {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(12rem, 1fr));
        gap: 0.6rem;
    }

    .gs-analise-cards .sys-card-body {
        padding: 0.7rem 0.85rem;
        gap: 0.15rem;
    }

    .gs-analise-card-rotulo {
        margin: 0;
        font-size: 0.72rem;
        font-weight: 650;
        letter-spacing: 0.03em;
        text-transform: uppercase;
        color: var(--sys-muted);
    }

    .gs-analise-card-valor {
        margin: 0;
        color: var(--sys-texto);
        overflow-wrap: anywhere;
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
