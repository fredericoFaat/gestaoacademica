<script lang="ts">
    import { Table, TableBodyRow } from 'flowbite-svelte';
    import ReprogramacaoEvento from '../lib/ReprogramacaoEvento.svelte';
    import { CheckOutline, ClockOutline } from 'flowbite-svelte-icons';
    import Selo from '../lib/ui/Selo.svelte';
    import { onMount, tick } from 'svelte';
    import { operationApi } from '../lib/api';
    import { aprisionarFoco } from '../lib/foco';
    import { dica } from '../lib/dica';
    import type { ConfigApp } from '../lib/mount';
    import ToastStack from '../lib/ToastStack.svelte';
    import type { Auditoria, ConteudoRotina, ItemChecklistInforme, Reprogramacao } from '../lib/types';
    import RegistrosRotina from '../lib/RegistrosRotina.svelte';
    import { linhaSecundaria } from '../lib/registros';
    import { rotuloSituacao, rotuloTipoEtapa, type Situacao } from '../lib/fluxo';
    import DialogoParecer from './DialogoParecer.svelte';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import ChecklistInforme from '../lib/ChecklistInforme.svelte';
    import InformacoesInforme from '../lib/InformacoesInforme.svelte';
    import DetalheFluxo from '../lib/detalhe/DetalheFluxo.svelte';
    import Paginacao from '../lib/Paginacao.svelte';
    import { paginar, totalPaginas } from '../lib/paginar';
    import { SEM_DATA, dataCurta as data, dataHora } from '../lib/datas';

    /**
     * Modo embutido: a Caixa abre a análise sem sair da página (AGENTS.md §1).
     *
     * Sem os atalhos (o anfitrião tem os próprios), abrindo direto em
     * `modoInicial`/`registroInicial`; ao fechar o drawer, avisa o anfitrião por
     * `aoFechar` em vez de devolver o foco a um botão daqui (não existe).
     */
    let { config, embutido = false, naPagina = false, modoInicial = null, registroInicial = 0,
        diario = false, rotina = false, semCabecalho = false, secaoInicial = null, aoFechar = null, aoAtualizar = null,
        aoAbrirRelatorio = null, aoAviso = null }: {
        config: ConfigApp;
        embutido?: boolean;
        /** Sem a faixa escura do título (card do Relatório de enquetes). */
        semCabecalho?: boolean;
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
         * Diário de rotina: chega como o diário (`lista_presenca` + variante) e a
         * lista pede a modalidade `rotina` ao servidor; o conteúdo são os registros.
         */
        rotina?: boolean;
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
        /**
         * Montado na página do Relatório (§1): devolve a página ao relatório da
         * modalidade. O app abre no lugar do relatório e só voltava pela sidebar;
         * o botão fica ao lado das abas e só existe quando o anfitrião passa a
         * ação (na Caixa ele não aparece).
         */
        aoAbrirRelatorio?: (() => void) | null;
        /**
         * Toasts do anfitrião: no informe embutido só o modal existe e o app é
         * desmontado ao fechar, levando junto o próprio ToastStack.
         */
        aoAviso?: ((tipo: 'success' | 'error', texto: string) => void) | null;
    } = $props();

    /**
     * Informe e lista de presença embutidos (Caixa): o botão Analisar abre
     * **só o modal** da análise, sem o drawer da lista (Em análise/Analisadas) —
     * o relatório da modalidade já traz o que a lista mostrava. Fechar o modal
     * devolve a página ao anfitrião (`aoFechar`). Vale também para o diário de
     * instrução, que chega com o mesmo modo (`lista_presenca` + `diario`).
     */
    let somenteModal = $derived(embutido && !naPagina
        && (modoInicial === 'informe' || modoInicial === 'lista_presenca'));

    /** Toast do anfitrião quando só o modal existe; senão, o da própria tela. */
    function avisar(tipo: 'success' | 'error', texto: string): void {
        if (somenteModal && aoAviso) {
            aoAviso(tipo, texto);
            return;
        }
        toasts?.mostrar(tipo, texto);
    }

    type Analise = {
        enqueteid: number;
        name: string;
        title: string;
        modalidade?: 'enquete' | 'informe' | 'publicacao' | 'lista_presenca' | 'diario' | 'rotina';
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
            modalidade?: 'enquete' | 'informe' | 'publicacao' | 'lista_presenca' | 'diario' | 'rotina';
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
        informecampos?: {
            ordem: number;
            coluna?: string;
            nome: string;
            tipo?: string;
            valor: string;
            /** Sigla da legenda escolhida no campo do tipo `legenda`. */
            sigla?: string;
            /** Quem preencheu o campo (acompanhante ou quem encaminhou). */
            preenchidopor?: string;
            arquivo?: { nome: string; tamanho: number; url: string } | null;
        }[];
        /** Aviso: texto renderizado e slots preenchidos (não há respostas). */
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
                /** Lista de presença: quem informa os motivos de ausência. */
                responsavelid?: number;
                responsavelnome?: string;
                /** Docente designado que assina a lista e quem a encaminhou primeiro. */
                docentenome?: string;
                docenteausente?: number;
                acessoirregular?: number;
                presencadeturma?: number;
                /** Reprogramação: presença registrada para outra unidade do currículo. */
                reprogramacao?: number;
                unidadereprogramadanome?: string;
                /** Usuário que encaminhou a lista primeiro (0 quando ainda não houve). */
                encaminhadorid?: number;
                encaminhadornome?: string;
                assinatura?: {
                    docenteid: number;
                    docentenome: string;
                    parecer: string;
                    data: number;
                };
                /** Diário: ementas, conteúdos curriculares e metodologias escolhidos. */
                ementas?: { id: number; nome: string; codigo?: string }[];
                conteudos?: { id: number; nome: string; codigo?: string }[];
                metodologias?: { id: number; nome: string; sigla?: string }[];
            } | null;
            eventos: { id: number; data: number; nome: string; starttime: string; endtime: string;
                reprogramacoes?: Reprogramacao[] }[];
            alunos: {
                id: number; userid: number; nome: string; email: string; presenca: 'P' | 'A'; motivo: string;
                /** Sigla da legenda de motivo de ausência. */
                motivosigla?: string;
                /** Diário: observação do docente e fatos observados do discente. */
                observacao?: string;
                fatolegendaids?: number[];
                fatos?: string[];
                /** Siglas dos fatos, na mesma ordem dos nomes. */
                fatosiglas?: string[];
            }[];
        };
        /** Diário de rotina: curso acadêmico e registros (somente leitura). */
        rotina?: ConteudoRotina | null;
        pareceres: Parecer[];
        pareceratual: { parecer: string; timemodified: number } | null;
        podeparecer: boolean;
        podeconcluir: boolean;
        etapaatual: Etapa | null;
        etapas: Etapa[];
    };

    let dialogoParecerAberto = $state(false);
    let confirmarConclusaoAberta = $state(false);
    // Filtro da lista de presença: presentes, ausentes ou ambos (§17).
    let filtroPresencaLista = $state<'todos' | 'P' | 'A'>('todos');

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
    /** Página da lista da seção ativa: 5 itens por página (§6). */
    let pagina = $state(1);
    /** Atalho que abriu o drawer: enquetes, informes, avisos e listas de presença têm listas separadas. */
    let modo = $state<'enquete' | 'informe' | 'publicacao' | 'lista_presenca'>('enquete');
    /** Itens da modalidade do atalho aberto. */
    // O diário tem modalidade própria (`diario`): a tela dele filtra pela
    // modalidade do registro, e não pela modalidade do atalho.
    let itensDoModo = $derived(enquetes.filter((item) =>
        (item.modalidade ?? 'enquete') === (rotina ? 'rotina' : diario ? 'diario' : modo)));
    /** Itens que ainda aguardam análise deste analista. */
    let pendentes = $derived(itensDoModo.filter((item) => !item.enviado && !item.arquivado));
    /** Itens já analisados, enviados para o arquivo ou arquivados. */
    let analisadas = $derived(itensDoModo.filter((item) => item.enviado || item.arquivado));
    let listaAtiva = $derived(secaoAtiva === 'analise' ? pendentes : analisadas);
    let paginas = $derived(totalPaginas(listaAtiva));
    let paginaMostrada = $derived(Math.min(pagina, paginas));
    let visiveis = $derived(paginar(listaAtiva, pagina));

    // Trocar de seção ou de modalidade recomeça da primeira página; a página
    // guardada também nunca passa do total depois de concluir uma análise.
    $effect(() => {
        secaoAtiva;
        modo;
        diario;
        rotina;
        pagina = 1;
    });
    let ehInforme = $derived(modo === 'informe');
    let ehPublicacao = $derived(modo === 'publicacao');
    let ehListaPresenca = $derived(modo === 'lista_presenca');
    /** Rótulo do botão que volta ao relatório da modalidade (um por modalidade). */
    let rotuloRelatorio = $derived(ehInforme ? 'Relatório de formulários'
        : ehPublicacao ? 'Relatório de avisos'
        : ehListaPresenca
            ? (rotina ? 'Relatório de diários de rotina'
                : diario ? 'Relatório de diários de instrução' : 'Relatório de listas de presença')
            : 'Relatório de enquetes');
    /** Nome da modalidade, usado no subtítulo do modal e no cabeçalho do drawer. */
    let nomeModalidade = $derived(ehInforme ? 'Formulário'
        : ehPublicacao ? 'Aviso'
        : ehListaPresenca
            ? (rotina ? 'Diário de rotina' : diario ? 'Diário de instrução' : 'Lista de presença')
            : 'Enquete');
    /** Rótulo do subtítulo do modal de análise (a enquete diz o modo de resposta). */
    let rotuloModalidade = $derived(modo === 'enquete'
        ? ((historico?.enquete.anonima ?? resultado?.enquete.anonima) ? 'Anônima' : 'Identificada')
        : nomeModalidade);
    /** Rótulo no plural da modalidade do atalho, usado nos títulos e no vazio. */
    let nomePlural = $derived(ehInforme ? 'informes' : ehPublicacao ? 'avisos'
        : ehListaPresenca ? 'listas de presença' : 'enquetes');
    /** Concordância dos rótulos com o plural da modalidade (informe é masculino). */
    let rotuloConcluido = $derived(ehInforme ? 'analisados' : 'analisadas');
    let rotuloTabela = $derived(
        `${nomePlural.charAt(0).toUpperCase()}${nomePlural.slice(1)} ` +
        (secaoAtiva === 'analise' ? 'em análise' : rotuloConcluido),
    );
    let textoVazioSecao = $derived.by(() => {
        if (ehInforme) {
            return secaoAtiva === 'analise' ? 'Nenhum formulário aguardando análise.' : 'Nenhum formulário analisado ainda.';
        }
        if (ehPublicacao) {
            return secaoAtiva === 'analise' ? 'Nenhumo aviso aguardando análise.' : 'Nenhumo aviso analisado ainda.';
        }
        if (ehListaPresenca && rotina) {
            return secaoAtiva === 'analise'
                ? 'Nenhum diário de rotina aguardando análise.'
                : 'Nenhum diário de rotina analisado ainda.';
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
    /**
     * Cabeçalho da faixa escura (§12): o drawer e a seção da página mostram o
     * mesmo título e a mesma descrição, como os relatórios de modalidade (§1).
     */
    let tituloSecao = $derived(ehInforme ? 'Análise de formulário'
        : ehPublicacao ? 'Análise de aviso'
            : ehListaPresenca
                ? (rotina ? 'Análise de diário de rotina'
                    : diario ? 'Análise de diário de instrução' : 'Análise de lista de presença')
                : 'Análise de enquete');
    let descricaoSecao = $derived(ehInforme
        ? 'Formulários recebidos para análise e os já analisados.'
        : ehPublicacao
            ? 'Avisos recebidos para análise e os já analisados.'
            : ehListaPresenca
                ? (rotina
                    ? 'Diários de rotina recebidos para análise e os já analisados.'
                    : diario
                    ? 'Diários de instrução recebidos para análise e os já analisados.'
                    : 'Listas de presença recebidas para análise e as já analisadas.')
                : 'Enquetes recebidas para análise e as já analisadas.');

    /** Carrega as enquetes recebidas para análise e as já analisadas pelo usuário. */
    async function carregar(): Promise<void> {
        carregando = true;
        const r = await operationApi<{ enquetes: Analise[] }>(config.apiUrl, config.sesskey,
            // Só o diário manda o filtro: `false` fazia o backend filtrar a lista de
            // presença e descartar enquete, informe e aviso (§14).
            'analise_listar', rotina ? { modalidade: 'rotina' } : diario ? { diario: true } : {});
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
            avisar('error', res.error);
            return;
        }
        if (hist && !hist.ok) {
            avisar('error', hist.error);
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
        // aviso e lista de presença usam o mesmo nome da tabela lógica.
        const entidadeAuditoria = item.modalidade === 'informe' ? 'informe'
            : item.modalidade === 'publicacao' ? 'publicacao'
                : item.modalidade === 'rotina' ? 'rotina'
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
            avisar('error', r.error);
            return;
        }
        avisar('success', r.arquivada
            ? 'Fluxo concluído: registro arquivado.'
            : 'Análise concluída: registro enviado para a próxima etapa.');
        if (somenteModal) {
            // Avisa a Caixa antes de fechar: fechar o modal desmonta este app.
            aoAtualizar?.();
            await fecharDetalhe();
            return;
        }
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
        if (somenteModal) {
            // Sem o drawer por trás: fechar o modal encerra a análise na Caixa,
            // que desmonta o app e devolve o foco ao botão Analisar (§17).
            aoFechar?.();
            return;
        }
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

    onMount(async () => {
        await carregar();
        // Embutido na Caixa: abre o drawer no modo pedido e, em seguida, o modal
        // de análise do registro clicado, sem passar pelos atalhos da seção.
        if (!embutido || !modoInicial) {
            return;
        }
        if (somenteModal) {
            // Informe, lista de presença e diário: sem o drawer da lista, direto no
            // modal do registro.
            modo = modoInicial;
            const alvo = enquetes.find((registro) => registro.enqueteid === registroInicial);
            if (alvo) {
                await abrirAnalise(null, alvo);
            }
            if (!modalAberto) {
                if (!alvo) {
                    avisar('error', modoInicial === 'informe'
                        ? 'Este formulário não está mais na sua análise.'
                        : rotina
                            ? 'Este diário de rotina não está mais na sua análise.'
                        : diario
                            ? 'Este diário de instrução não está mais na sua análise.'
                            : 'Esta lista de presença não está mais na sua análise.');
                }
                aoFechar?.();
            }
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
    let diarioCarregado: string | null = null;
    $effect(() => {
        const alvo = rotina ? 'rotina' : diario ? 'diario' : 'lista';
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

<!-- As quatro modalidades de Análise abrem pela sidebar do Relatório; o app
     aqui é sempre embutido (Caixa/Relatório), sem atalhos próprios. -->

{#if aberto || naPagina}
    {#if !naPagina}
        <div class="sys-painel-fundo" onclick={fechar} aria-hidden="true"></div>
    {/if}
    <!-- Na página o painel não é uma camada: sem papel de diálogo, sem Fechar e
         sem foco preso — a navegação do Relatório continua disponível. -->
    <div class={naPagina ? 'gs-na-pagina' : 'sys-painel'}
        {...(naPagina ? {} : { role: 'dialog', 'aria-modal': 'true',
            'aria-labelledby': 'gs-analises-titulo', tabindex: -1 })}
        bind:this={painel}>
        {#if !naPagina}
        <div class="sys-painel-cabecalho">
            <div class="sys-faixa-escura">
                <h2 id="gs-analises-titulo">{tituloSecao}</h2>
                <p class="sys-muted">{descricaoSecao}</p>
            </div>
            <button type="button" class="sys-botao sys-botao-fantasma sys-botao-sm" onclick={fechar}>Fechar</button>
        </div>
        {:else}
        <!-- Seção do Relatório detalhado: a faixa escura abre o painel da página,
             como no relatório de enquetes, em vez do cabeçalho do drawer (§1).
             O card do Relatório de enquetes dispensa a faixa (`semCabecalho`). -->
        {#if !semCabecalho}
        <div class="sys-faixa-escura">
            <h2 id="gs-analises-titulo">{tituloSecao}</h2>
            <p class="sys-muted">{descricaoSecao}</p>
        </div>
        {/if}
        {/if}
        <div class={naPagina ? 'gs-na-pagina' : 'sys-painel-corpo gs-drawer-corpo'}>
            {#if naPagina}
                <!-- Na página as duas seções são abas, não itens da sidebar (§1). -->
                <div class="gs-abas" role="group" aria-label="Seções da análise">
                    <button type="button" class="sys-botao sys-botao-sm"
                        class:sys-botao-primario={secaoAtiva === 'analise'}
                        class:sys-botao-contorno={secaoAtiva !== 'analise'}
                        aria-pressed={secaoAtiva === 'analise'}
                        onclick={() => (secaoAtiva = 'analise')}>Em análise</button>
                    <button type="button" class="sys-botao sys-botao-sm"
                        class:sys-botao-primario={secaoAtiva === 'analisadas'}
                        class:sys-botao-contorno={secaoAtiva !== 'analisadas'}
                        aria-pressed={secaoAtiva === 'analisadas'}
                        onclick={() => (secaoAtiva = 'analisadas')}>{ehInforme ? 'Analisados' : 'Analisadas'}</button>
                    {#if aoAbrirRelatorio}
                        <!-- O app abre no lugar do relatório; este botão volta à
                             lista do relatório sem passar pela sidebar. -->
                        <button type="button"
                            class="sys-botao sys-botao-contorno sys-botao-sm gs-aba-relatorio"
                            onclick={aoAbrirRelatorio}>{rotuloRelatorio}</button>
                    {/if}
                </div>
            {:else}
            <nav class="gs-menu" aria-label="Seções da análise">
                <button type="button" class="sys-botao sys-btn-quadrado gs-menu-item" use:dica
                    class:gs-menu-ativo={secaoAtiva === 'analise'}
                    aria-label={`${nomePlural.charAt(0).toUpperCase()}${nomePlural.slice(1)} em análise`} data-dica="Em análise"
                    aria-current={secaoAtiva === 'analise' ? 'page' : undefined}
                    onclick={() => (secaoAtiva = 'analise')}>
                    <ClockOutline />
                </button>
                <button type="button" class="sys-botao sys-btn-quadrado gs-menu-item" use:dica
                    class:gs-menu-ativo={secaoAtiva === 'analisadas'}
                    aria-label={`${nomePlural.charAt(0).toUpperCase()}${nomePlural.slice(1)} ${rotuloConcluido}`} data-dica="Analisadas"
                    aria-current={secaoAtiva === 'analisadas' ? 'page' : undefined}
                    onclick={() => (secaoAtiva = 'analisadas')}>
                    <CheckOutline />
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
                        <Table hoverable={true} striped={true} border={false}
                            class="sys-tabela gs-tabela-analise" aria-label={rotuloTabela}>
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
                                {#each visiveis as item (item.enqueteid)}
                                    <TableBodyRow>
                                        <td>
                                            {item.name}
                                            {#if item.modalidade === 'rotina'}
                                                <Selo tom="info">Diário de rotina</Selo>
                                                <div class="sys-muted">{linhaSecundaria(item.name, item.title)}</div>
                                            {:else if item.modalidade === 'lista_presenca' || item.modalidade === 'diario'}
                                                <Selo tom="info">{item.diario
                                                    ? 'Diário de instrução'
                                                    : 'Lista de presença'}</Selo>
                                                <div class="sys-muted">{linhaSecundaria(item.name, item.title)}</div>
                                            {:else if item.modalidade === 'informe'}
                                                <Selo tom="info">Formulário</Selo>
                                                <div class="sys-muted">{linhaSecundaria(item.name, item.title)}</div>
                                            {:else if item.modalidade === 'publicacao'}
                                                <Selo tom="info">Aviso</Selo>
                                                <div class="sys-muted">{linhaSecundaria(item.name, item.title)}</div>
                                            {:else}
                                                <div class="sys-muted">{linhaSecundaria(item.name, item.title,
                                                    `${data(item.datainicio)} a ${data(item.datafim)}`)}</div>
                                            {/if}
                                            <div class="gs-fluxo-resumo">
                                                {#if item.etapaatual}
                                                    <Selo tom="info">
                                                        Etapa {item.etapaatual.ordem} de {item.etapastotal}
                                                    </Selo>
                                                    <span class="sys-muted">
                                                        {rotuloTipoEtapa(item.etapaatual.tipo)}
                                                        com {item.etapaatual.usuario}
                                                    </span>
                                                {:else}
                                                    <Selo tom="sucesso">Fluxo concluído</Selo>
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
                                            <Selo tom={item.arquivado
                                                ? 'sucesso'
                                                : item.enviado ? 'neutro' : 'aviso'}>
                                                {item.arquivado
                                                    ? ((item.modalidade ?? 'enquete') === 'enquete'
                                                        || item.modalidade === 'lista_presenca' ? 'Arquivada' : 'Arquivado')
                                                    : item.enviado ? 'Analisada' : 'Em análise'}
                                            </Selo>
                                        </td>
                                        <td class="gs-acoes">
                                            <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                                disabled={carregandoHistorico}
                                                onclick={(evento) => abrirAnalise(evento, item)}>
                                                Análise<span class="sr-only"> {item.name}</span>
                                            </button>
                                            <!-- O Detalhes é do analista em todas as modalidades (§17):
                                                 caixa_historico e analise_resultado liberam quem tem etapa no
                                                 fluxo; a trilha de auditoria é complementar. -->
                                            <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                                onclick={(evento) => abrirDrawer(evento, item)}>
                                                Detalhes<span class="sr-only"> {item.name}</span>
                                            </button>
                                        </td>
                                    </TableBodyRow>
                                {/each}
                            </tbody>
                        </Table>
                    </div>
                    <Paginacao pagina={paginaMostrada} paginas={paginas} rotulo={rotuloTabela}
                        aoMudar={(nova) => (pagina = nova)} />
                {/if}
            </div>
        </div>
    </div>
{/if}

<!-- Análise em modal central (§17): conteúdo para analisar, usuários, pareceres e
     conclusão da etapa. O <dialog> nativo prende o foco e tem o Esc; no informe o fluxo
     e o histórico ficam no drawer Detalhes, aberto pelo botão ao lado. -->
{#if modalAberto && resultado}
    <dialog class="sys-caixa-dialogo gs-modal-analise gs-modal-analise-cheia"
        aria-labelledby="gs-analise-detalhe-titulo" tabindex="-1"
        bind:this={dialogoAnalise}
        oncancel={(evento) => {
            evento.preventDefault();
            void fecharDetalhe();
        }}>
        <!-- Cabeçalho, corpo e rodapé no padrão único das caixas de diálogo (§6/§17). -->
        <div class="sys-painel-cabecalho">
            <div class="sys-faixa-escura">
                <h2 id="gs-analise-detalhe-titulo">{resultado.enquete.name}</h2>
                <p class="sys-muted gs-modal-subtitulo">
                    {linhaSecundaria(resultado.enquete.name, resultado.enquete.title, rotuloModalidade)}
                </p>
            </div>
            <button type="button" class="sys-botao sys-botao-fantasma sys-botao-sm" onclick={fecharDetalhe}>Fechar</button>
        </div>
        <div class="sys-cartao-corpo sys-dialogo-corpo gs-relatorio">
            <!-- Código e tipo ficam só no cabeçalho; aqui vai o que é próprio de cada modalidade. -->
            <dl class="gs-relatorio-respostas">
                {#if resultado?.enquete.modalidade === 'informe'}
                    <!-- Quem encaminhou o informe (§11): o analista vê o remetente no
                         próprio modal da análise, como na lista de presença. -->
                    <dt>Encaminhado por</dt>
                    <dd>
                        {resultado.enquete.criadopor || SEM_DATA}
                        <span class="sys-muted"> · {resultado.enquete.timecreated
                            ? dataHora(resultado.enquete.timecreated)
                            : SEM_DATA}</span>
                    </dd>
                    {#if resultado.arquivo}
                        <dt>Anexo</dt>
                        <dd><a class="sys-botao sys-botao-contorno sys-botao-sm" href={resultado.arquivo.url}>Abrir anexo</a></dd>
                    {/if}
                    {#each resultado.informecampos ?? [] as campo (campo.ordem)}
                        <dt>{campo.coluna ? `${campo.coluna} · ${campo.nome}` : campo.nome}{#if campo.preenchidopor} <span class="sys-muted">· preenchido por {campo.preenchidopor}</span>{/if}</dt>
                        <dd class="gs-campo-valor">
                            {#if campo.tipo === 'arquivo'}
                                {#if campo.arquivo}
                                    <a class="sys-botao sys-botao-contorno sys-botao-sm" href={campo.arquivo.url}>
                                        Abrir {campo.arquivo.nome}
                                    </a>
                                {:else}
                                    {SEM_DATA}
                                {/if}
                            {:else if campo.tipo === 'data' && campo.valor}
                                {campo.valor.slice(8, 10)}/{campo.valor.slice(5, 7)}/{campo.valor.slice(0, 4)}
                            {:else}
                                {campo.valor
                                    ? `${campo.valor}${campo.sigla ? ` — ${campo.sigla}` : ''}`
                                    : SEM_DATA}
                            {/if}
                        </dd>
                    {/each}
                {:else if resultado?.enquete.modalidade !== 'lista_presenca'
                    && resultado?.enquete.modalidade !== 'diario'
                    && resultado?.enquete.modalidade !== 'rotina' && historico}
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
                    <!-- Check-list do informe e do aviso: quem marca é o responsável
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

                {#if resultado.enquete.modalidade === 'rotina'}
                    <!-- Diário de rotina: o conteúdo são os registros (§11). -->
                    <section aria-labelledby="gs-resultado-titulo">
                        <h4 id="gs-resultado-titulo">Diário de rotina</h4>
                        <dl class="gs-relatorio-respostas">
                            <dt>Encaminhado por</dt>
                            <dd>
                                {resultado.enquete.criadopor || SEM_DATA}
                                <span class="sys-muted"> · {resultado.enquete.timecreated
                                    ? dataHora(resultado.enquete.timecreated) : SEM_DATA}</span>
                            </dd>
                            <dt>Curso acadêmico</dt>
                            <dd>{resultado.rotina?.cursonome || SEM_DATA}</dd>
                        </dl>
                        <RegistrosRotina registros={resultado.rotina?.registros ?? []} />
                    </section>
                {:else if resultado.enquete.modalidade === 'lista_presenca'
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
                                {#if diario}
                                    <!-- O diário também tem remetente (§11): quem
                                         encaminhou aparece na análise, com a data. -->
                                    <dt>Encaminhado por</dt>
                                    <dd>
                                        {resultado.enquete.criadopor || SEM_DATA}
                                        <span class="sys-muted"> · {resultado.enquete.timecreated
                                            ? dataHora(resultado.enquete.timecreated)
                                            : SEM_DATA}</span>
                                    </dd>
                                {/if}
                                {#if !diario}
                                    <dt>Tempo limite</dt>
                                    <dd>{resultado.lista.lista.tempo_limite} minuto(s)</dd>
                                    <dt>Acesso irregular (fora do prazo)</dt>
                                    <dd>{resultado.lista.lista.acessoirregular ? 'Sim' : 'Não'}</dd>
                                    <dt>Presença de turma (sem subturma)</dt>
                                    <dd>{resultado.lista.lista.presencadeturma ? 'Sim' : 'Não'}</dd>
                                    <dt>Reprogramação</dt>
                                    <dd>{resultado.lista.lista.reprogramacao
                                        ? `Sim — ${resultado.lista.lista.unidadereprogramadanome || SEM_DATA}`
                                        : 'Não'}</dd>
                                    {#if resultado.lista.lista.encaminhadorid}
                                        <!-- Quem encaminhou a lista primeiro (§11): o analista
                                             vê o remetente, não só o docente que assina. -->
                                        <dt>Encaminhada por</dt>
                                        <dd>
                                            {resultado.lista.lista.encaminhadornome || SEM_DATA}
                                            <span class="sys-muted"> · {resultado.enquete.timecreated
                                                ? dataHora(resultado.enquete.timecreated)
                                                : SEM_DATA}</span>
                                        </dd>
                                    {/if}
                                    <dt>Docente designado (assinatura)</dt>
                                    <dd>{resultado.lista.lista.docenteausente
                                        ? 'Docente ausente'
                                        : (resultado.lista.lista.docentenome || SEM_DATA)}</dd>
                                    {#if resultado.lista.lista.assinatura?.parecer}
                                        <dt>Parecer da assinatura</dt>
                                        <dd>{resultado.lista.lista.assinatura.parecer}</dd>
                                    {/if}
                                    {#if resultado.lista.lista.assinatura?.data}
                                        <dt>Assinado em</dt>
                                        <dd>{data(resultado.lista.lista.assinatura.data)}</dd>
                                    {/if}
                                {/if}
                                <dt>Observações do docente</dt>
                                <dd>{resultado.lista.lista.observacoes || SEM_DATA}</dd>
                                {#if diario && resultado.lista.lista.assinatura}
                                    <!-- O diário não tem etapa de docente designado: quem
                                         assina é o responsável pela 1.ª etapa (§11). -->
                                    <dt>Assinatura (1.ª etapa)</dt>
                                    <dd>{resultado.lista.lista.assinatura.docentenome || SEM_DATA}</dd>
                                    {#if resultado.lista.lista.assinatura.parecer}
                                        <dt>Parecer da assinatura</dt>
                                        <dd>{resultado.lista.lista.assinatura.parecer}</dd>
                                    {/if}
                                    {#if resultado.lista.lista.assinatura.data}
                                        <dt>Assinado em</dt>
                                        <dd>{data(resultado.lista.lista.assinatura.data)}</dd>
                                    {/if}
                                {/if}
                            </dl>
                        {/if}
                        <h5>Eventos</h5>
                        {#if (resultado.lista?.eventos ?? []).length === 0}
                            <p class="sys-muted">Nenhum evento vinculado.</p>
                        {:else}
                            <ul class="gs-lista-simples">
                                {#each resultado.lista?.eventos ?? [] as evento (evento.id)}
                                    <li>{data(evento.data)} · {evento.starttime}–{evento.endtime} · {evento.nome}
                                        <ReprogramacaoEvento reprogramacoes={evento.reprogramacoes} /></li>
                                {/each}
                            </ul>
                        {/if}
                        {#if diario}
                            <!-- O diário registra ementas, conteúdos curriculares e
                                 metodologias didáticas, além dos fatos observados. -->
                            <h5>Ementas</h5>
                            {#if (resultado.lista?.lista?.ementas ?? []).length === 0}
                                <p class="sys-muted">Nenhuma ementa registrada.</p>
                            {:else}
                                <ul class="gs-lista-simples">
                                    {#each resultado.lista?.lista?.ementas ?? [] as ementa (ementa.id)}
                                        <li>{ementa.nome}</li>
                                    {/each}
                                </ul>
                            {/if}
                            <h5>Conteúdos curriculares</h5>
                            {#if (resultado.lista?.lista?.conteudos ?? []).length === 0}
                                <p class="sys-muted">Nenhum conteúdo curricular registrado.</p>
                            {:else}
                                <ul class="gs-lista-simples">
                                    {#each resultado.lista?.lista?.conteudos ?? [] as conteudo (conteudo.id)}
                                        <li>{conteudo.nome}</li>
                                    {/each}
                                </ul>
                            {/if}
                            <h5>Metodologias didáticas</h5>
                            {#if (resultado.lista?.lista?.metodologias ?? []).length === 0}
                                <p class="sys-muted">Nenhuma metodologia registrada.</p>
                            {:else}
                                <ul class="gs-lista-simples">
                                    {#each resultado.lista?.lista?.metodologias ?? [] as metodologia (metodologia.id)}
                                        <li>{metodologia.nome}{metodologia.sigla ? ` (${metodologia.sigla})` : ''}</li>
                                    {/each}
                                </ul>
                            {/if}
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
                            <h5>Discentes</h5>
                            {#if (resultado.lista?.alunos ?? []).length === 0}
                                <p class="sys-muted">Nenhum discente.</p>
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
                            {@const alunosVisiveis = (resultado.lista?.alunos ?? []).filter(
                                (aluno) => filtroPresencaLista === 'todos' || aluno.presenca === filtroPresencaLista,
                            )}
                            <h5>Presenças</h5>
                            <label class="sys-label" for="gs-analise-filtro-presenca">Filtrar por presença</label>
                            <select id="gs-analise-filtro-presenca" class="sys-selecao sys-selecao-sm"
                                bind:value={filtroPresencaLista}>
                                <option value="todos">Presentes e ausentes</option>
                                <option value="P">Presentes (P)</option>
                                <option value="A">Ausentes (A)</option>
                            </select>
                            {#if (resultado.lista?.alunos ?? []).length === 0}
                                <p class="sys-muted">Nenhum discente.</p>
                            {:else if alunosVisiveis.length === 0}
                                <p class="sys-muted">Nenhum discente com a presença selecionada.</p>
                            {:else}
                                <ul class="gs-lista-simples">
                                    {#each alunosVisiveis as aluno (aluno.id)}
                                        <li>
                                            {aluno.nome} — {aluno.presenca === 'P' ? 'Presente' : 'Ausente'}
                                            <!-- Só a sigla da legenda do motivo de ausência. -->
                                            {aluno.motivosigla || aluno.motivo
                                                ? ` · ${aluno.motivosigla || aluno.motivo}`
                                                : ''}
                                            {#if aluno.observacao}
                                                <span class="sys-muted"> — {aluno.observacao}</span>
                                            {/if}
                                        </li>
                                    {/each}
                                </ul>
                            {/if}
                        {/if}
                    </section>
                {:else if resultado.enquete.modalidade === 'informe'}
                    {@render checklistDoFluxo(resultado)}
                    <!-- Acréscimo de informações durante a análise (§11): o analista e
                         quem encaminhou trocam informações sem sair do modal. O mesmo
                         bloco é o diálogo aberto pela linha da Caixa. -->
                    <InformacoesInforme {config} informeid={resultado.enquete.id}
                        aoReenviar={async () => {
                            // A informação acrescentada entra nos campos do informe: relê o modal.
                            await recarregarDetalhe();
                            avisar('success', 'Informação acrescentada ao formulário.');
                        }}
                        aoErro={(mensagem) => avisar('error', mensagem)} />
                {:else if resultado.enquete.modalidade === 'publicacao'}
                    <section aria-labelledby="gs-resultado-titulo">
                        <h4 id="gs-resultado-titulo">Conteúdo publicado</h4>
                        <!-- Remetente do aviso (§11): quem encaminhou e a data do envio,
                             como no informe, na lista de presença e no diário. -->
                        <dl class="gs-relatorio-respostas">
                            <dt>Encaminhado por</dt>
                            <dd>
                                {resultado.enquete.criadopor || SEM_DATA}
                                <span class="sys-muted"> · {resultado.enquete.timecreated
                                    ? dataHora(resultado.enquete.timecreated)
                                    : SEM_DATA}</span>
                            </dd>
                        </dl>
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
                        <!-- Anônima: as respostas aparecem, sem identificar quem respondeu (§10). -->
                        <p class="sys-muted">Enquete anônima: as respostas aparecem sem identificar o respondente.</p>
                    {/if}
                    {#if resultado.respostas.length === 0}
                        <p class="sys-muted">Nenhuma resposta registrada.</p>
                    {:else}
                        {#each resultado.respostas as resposta (resposta.id)}
                            <!-- Cada resposta em um collapse: a lista fica compacta e o
                                 analista abre só a que precisa ler. -->
                            <details class="gs-resposta">
                                <summary>
                                    <span class="gs-relatorio-meta">
                                        {resultado.anonima ? 'Respondente anônimo' : resposta.usuario}
                                        · {dataHora(resposta.timecreated)}
                                    </span>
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
                            <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" onclick={() => (dialogoParecerAberto = true)}>
                                {resultado.pareceratual ? 'Editar parecer desta etapa' : 'Adicionar parecer'}
                            </button>
                        </div>
                    {/if}
                    {#if resultado.podeconcluir}
                        <!-- O parecer é opcional: a análise pode ser concluída sem ele (§11). -->
                        <div class="gs-parecer-acoes">
                            <button type="button" class="sys-botao sys-botao-primario sys-botao-sm"
                                onclick={() => (confirmarConclusaoAberta = true)}>
                                Concluir análise
                            </button>
                        </div>
                    {/if}
                </section>
            {/if}

        </div>
    </dialog>
{/if}

<!-- Detalhes do fluxo: o MESMO drawer da direita usado pelo Arquivo (§12). -->
{#if detalheAberto}
    <DetalheFluxo {config} resultado={detalheResultado} historico={detalheHistorico}
        auditoria={detalheAuditoria} carregando={detalheCarregando} situacao={detalheSituacao}
        aoFechar={fecharDrawer} aoErro={(mensagem) => toasts?.mostrar('error', mensagem)} />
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
       disponível e o corpo (.sys-cartao-corpo) toma o tamanho inteiro, rolando por
       dentro — com o cabeçalho (e o Fechar) fixo no topo. */
    /* Coluna com o cabeçalho no lugar e só o corpo rolando: a faixa escura e o
       Fechar continuam visíveis no topo do modal (§6/§17). */
    .gs-modal-analise-cheia {
        display: flex;
        flex-direction: column;
        height: calc(100vh - 3rem);
        overflow: hidden;
    }
    .gs-modal-analise-cheia > .sys-cartao-corpo {
        box-sizing: border-box;
        width: 100%;
        flex: 1 1 auto;
        min-height: 0;
        overflow-y: auto;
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

    /* Cada registro ocupa uma linha: as colunas de números, situação e ações
       não quebram. Sem largura suficiente, a tabela rola na horizontal em vez
       de empilhar os botões e aumentar a linha. */
    .gs-relatorio-tabela :global(.gs-tabela-analise) {
        min-width: 58rem;
    }

    .gs-relatorio-tabela :global(.gs-tabela-analise th:not(:first-child)),
    .gs-relatorio-tabela :global(.gs-tabela-analise td:not(:first-child)) {
        white-space: nowrap;
    }

    .gs-relatorio-tabela :global(.gs-tabela-analise .gs-acoes) {
        flex-wrap: nowrap;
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
