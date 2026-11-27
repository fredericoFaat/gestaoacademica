<script lang="ts">
    import { Table, TableBodyRow } from 'flowbite-svelte';
    import { CheckOutline, CloseOutline, InboxOutline } from 'flowbite-svelte-icons';
    import IconeModalidade from '../lib/detalhe/IconeModalidade.svelte';
    import Selo from '../lib/ui/Selo.svelte';
    import { onMount, tick } from 'svelte';
    import { operationApi } from '../lib/api';
    import { aprisionarFoco } from '../lib/foco';
    import { dica } from '../lib/dica';
    import type { ConfigApp } from '../lib/mount';
    import ToastStack from '../lib/ToastStack.svelte';
    import { linhaSecundaria } from '../lib/registros';
    import { rotuloSituacao, rotuloTipoEtapa, type Situacao } from '../lib/fluxo';
    import type { Auditoria } from '../lib/types';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import DetalheFluxo from '../lib/detalhe/DetalheFluxo.svelte';
    import ConteudoModalFluxo, { type ResultadoModalFluxo } from '../lib/detalhe/ConteudoModalFluxo.svelte';
    import ModalFluxoModerno, { nomeModalidadeFluxo, usaModalModerno } from '../lib/detalhe/ModalFluxoModerno.svelte';
    import Paginacao from '../lib/Paginacao.svelte';
    import { paginar, totalPaginas } from '../lib/paginar';
    import { dataCurta as data, dataHora } from '../lib/datas';

    /**
     * Modo embutido: a Caixa abre o arquivamento sem sair da página (§1).
     *
     * Sem os atalhos (o anfitrião tem os próprios), abrindo direto em
     * `modoInicial`; ao fechar o drawer, avisa o anfitrião por `aoFechar` em vez
     * de devolver o foco a um botão daqui (não existe).
     */
    let { config, embutido = false, naPagina = false, modoInicial = null, diario = false, rotina = false,
        registroInicial = 0, semCabecalho = false, aoFechar = null, aoAtualizar = null,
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
        /** Registro aberto direto da linha do relatório (0 = só a lista). */
        registroInicial?: number;
        /** Diário de instrução: usa a modalidade da lista, com a tela de arquivo própria. */
        diario?: boolean;
        /** Diário de rotina: como o diário, com a lista na modalidade `rotina`. */
        rotina?: boolean;
        aoFechar?: (() => void) | null;
        /**
         * Embutido na Caixa: avisa o anfitrião depois de arquivar, para ele
         * recarregar entrada/saída sem esperar a página ser recarregada.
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
     * Enquete, informe, aviso e lista de presença embutidos (Caixa): o Arquivar abre **só o
     * modal** de confirmação do arquivamento, sem o drawer da lista — o
     * relatório da modalidade já traz o que a lista mostrava. Registro já
     * arquivado (selo Arquivada) abre o detalhe do fluxo, somente leitura.
     * Fechar devolve a página ao anfitrião (`aoFechar`). Vale também para o
     * diário de instrução, que chega com o mesmo modo (`lista_presenca` + `diario`).
     */
    let somenteModal = $derived(embutido && !naPagina
        && (modoInicial === 'enquete' || modoInicial === 'informe' || modoInicial === 'lista_presenca'
            || modoInicial === 'publicacao'));

    /** Toast do anfitrião quando só o modal existe; senão, o da própria tela. */
    function avisar(tipo: 'success' | 'error', texto: string): void {
        if (somenteModal && aoAviso) {
            aoAviso(tipo, texto);
            return;
        }
        toasts?.mostrar(tipo, texto);
    }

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
        modalidade?: 'enquete' | 'informe' | 'publicacao' | 'lista_presenca' | 'diario' | 'rotina';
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
    /** `arquivo_resultado`: o conteúdo comum do modal mais o estado do arquivamento. */
    type Resultado = ResultadoModalFluxo & {
        arquivadapor: string;
        etapas: Etapa[];
        etapaatual: Etapa | null;
        podearquivar: boolean;
        pareceres: Parecer[];
    };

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
    /** Trilha de auditoria do registro (§10): `null` enquanto não carregada. */
    let auditoriaDetalhe = $state<Auditoria[] | null>(null);
    /** Entidade da trilha por modalidade (o diário tem a sua própria). */
    const ENTIDADE_AUDITORIA: Record<string, string> = {
        enquete: 'enquete', informe: 'informe', publicacao: 'publicacao',
        lista_presenca: 'lista_presenca', diario: 'diario', rotina: 'rotina',
    };
    let detalheGatilho: HTMLElement | null = null;
    /**
     * Modal central do arquivamento (§11/§17): o mesmo desenho do modal de análise
     * (`ConteudoModalFluxo`), com o Concluir arquivamento no canto direito.
     */
    let modalAberto = $state(false);
    let modalResultado = $state<Resultado | null>(null);
    let modalHistorico = $state<Historico | null>(null);
    let modalItem = $state<Arquivada | null>(null);
    let modalGatilho: HTMLElement | null = null;
    let dialogoArquivo: HTMLDialogElement | undefined = $state();
    const NOME_MODALIDADE: Record<string, string> = {
        informe: 'Formulário', publicacao: 'Aviso', lista_presenca: 'Lista de presença',
        diario: 'Diário de instrução', rotina: 'Diário de rotina',
    };
    let rotuloModalidade = $derived(!modalResultado ? ''
        : (modalResultado.enquete.modalidade ?? 'enquete') === 'enquete'
            ? (modalResultado.enquete.anonima ? 'Anônima' : 'Identificada')
            : modalResultado.lista?.lista?.diario === true
                ? 'Diário de instrução'
                : NOME_MODALIDADE[modalResultado.enquete.modalidade ?? ''] ?? '');
    /** O registro pedido pelo anfitrião já foi aberto (só uma vez por montagem). */
    let abriuRegistroInicial = false;
    let painelDetalhe: HTMLElement | null = $state(null);
    // Avisos e erros de ação vão para o ToastStack único (AGENTS.md §7).
    let toasts: ReturnType<typeof ToastStack> | undefined = $state();

    /** Seção escolhida no menu lateral do drawer. */
    let secaoAtiva = $state<'pendentes' | 'arquivadas'>('pendentes');
    /** Página da lista da seção ativa: 5 itens por página (§6). */
    let pagina = $state(1);
    /** Atalho que abriu o drawer: enquetes, informes, avisos e listas de presença têm listas separadas. */
    let modo = $state<'enquete' | 'informe' | 'publicacao' | 'lista_presenca'>('informe');
    /** Itens da modalidade do atalho aberto. */
    // O diário tem modalidade própria (`diario`): a tela dele filtra pela
    // modalidade do registro, e não pela modalidade do atalho.
    let itensDoModo = $derived(arquivadas.filter((item) =>
        (item.modalidade ?? 'enquete') === (rotina ? 'rotina' : diario ? 'diario' : modo)));
    /** Itens que ainda aguardam arquivamento. */
    let pendentes = $derived(itensDoModo.filter((item) => item.status === 'pendente'));
    /** Itens já arquivados. */
    let concluidas = $derived(itensDoModo.filter((item) => item.status === 'arquivado'));
    let listaAtiva = $derived(secaoAtiva === 'pendentes' ? pendentes : concluidas);
    let paginas = $derived(totalPaginas(listaAtiva));
    let paginaMostrada = $derived(Math.min(pagina, paginas));
    let visiveis = $derived(paginar(listaAtiva, pagina));

    // Trocar de seção ou de modalidade recomeça da primeira página; a página
    // guardada também nunca passa do total depois de arquivar um registro.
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
    // Diário de instrução: usa a mesma lista por dentro, mas os rótulos da tela
    // são os do diário — nunca "lista de presença" (§1).
    let ehDiario = $derived(diario === true);
    // Diário de rotina: a mesma forma do diário, com os rótulos próprios.
    let ehRotina = $derived(rotina === true);
    /** Rótulo do botão que volta ao relatório da modalidade (um por modalidade). */
    let rotuloRelatorio = $derived(ehInforme ? 'Relatório de formulários'
        : ehPublicacao ? 'Relatório de avisos'
        : ehRotina ? 'Relatório de diários de rotina'
        : ehDiario ? 'Relatório de diários de instrução'
        : ehListaPresenca ? 'Relatório de listas de presença'
        : 'Relatório de enquetes');
    /** Rótulo no plural da modalidade do atalho, usado nos títulos e no vazio. */
    let nomePlural = $derived(ehInforme ? 'informes' : ehPublicacao ? 'avisos'
        : ehRotina ? 'diários de rotina'
        : ehDiario ? 'diários de instrução'
            : ehListaPresenca ? 'listas de presença' : 'enquetes');
    /** Concordância dos rótulos com o plural da modalidade (informe e diário são masculinos). */
    let rotuloConcluido = $derived(ehInforme || ehDiario || ehRotina ? 'arquivados' : 'arquivadas');
    let rotuloTabela = $derived(
        `${nomePlural.charAt(0).toUpperCase()}${nomePlural.slice(1)} ` +
        (secaoAtiva === 'pendentes' ? 'pendentes de arquivamento' : rotuloConcluido),
    );
    let textoVazioSecao = $derived.by(() => {
        if (ehInforme) {
            return secaoAtiva === 'pendentes' ? 'Nenhum formulário aguardando arquivamento.' : 'Nenhum formulário arquivado ainda.';
        }
        if (ehPublicacao) {
            return secaoAtiva === 'pendentes' ? 'Nenhumo aviso aguardando arquivamento.' : 'Nenhumo aviso arquivado ainda.';
        }
        if (ehRotina) {
            return secaoAtiva === 'pendentes'
                ? 'Nenhum diário de rotina aguardando arquivamento.'
                : 'Nenhum diário de rotina arquivado ainda.';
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
    /**
     * Cabeçalho da faixa escura (§12): o drawer e a seção da página mostram o
     * mesmo título e a mesma descrição, como os relatórios de modalidade (§1).
     */
    let tituloSecao = $derived(ehInforme ? 'Arquivo de formulário'
        : ehPublicacao ? 'Arquivo de aviso'
            : ehRotina ? 'Arquivo de diário de rotina'
            : ehDiario ? 'Arquivo de diário de instrução'
                : ehListaPresenca ? 'Arquivo de lista de presença' : 'Arquivo de enquete');
    let descricaoSecao = $derived(ehInforme
        ? 'Formulários pendentes de arquivamento e já arquivados.'
        : ehPublicacao
            ? 'Avisos pendentes de arquivamento e já arquivados.'
            : ehRotina
                ? 'Diários de rotina pendentes de arquivamento e já arquivados.'
            : ehDiario
                ? 'Diários de instrução pendentes de arquivamento e já arquivados.'
                : ehListaPresenca
                    ? 'Listas de presença pendentes de arquivamento e já arquivadas.'
                    : 'Enquetes pendentes de arquivamento e já arquivadas.');

    /** Carrega as enquetes da caixa de arquivamento do usuário. */
    async function carregar(): Promise<void> {
        carregando = true;
        const r = await operationApi<{ enquetes: Arquivada[] }>(config.apiUrl, config.sesskey,
            // Só o diário manda o filtro: `false` fazia o backend filtrar a lista de
            // presença e descartar as demais modalidades (§14).
            'arquivo_listar', rotina ? { modalidade: 'rotina' } : diario ? { diario: true } : {});
        carregando = false;
        if (r.ok) {
            arquivadas = r.enquetes;
            // Aberto pela linha do relatório: cai direto no registro pedido, com o
            // detalhe do fluxo na tela (o botão Arquivar fica nele).
            if (registroInicial > 0 && !abriuRegistroInicial && !somenteModal) {
                abriuRegistroInicial = true;
                const item = arquivadas.find((registro) => registro.enqueteid === registroInicial);
                if (item) {
                    secaoAtiva = item.status === 'arquivado' ? 'arquivadas' : 'pendentes';
                    await tick();
                    void verDetalhes(null, item);
                }
            }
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
        // Os <dialog> (modal do arquivamento e confirmação) estão na top layer e têm
        // o próprio Esc/foco: não fecham as camadas por trás.
        if (confirmando || document.querySelector('dialog[open]')) return;
        // Na página não há camada para prender nem para fechar com Esc: só o
        // detalhe da direita, quando estiver aberto.
        if (aberto && !naPagina && evento.key === 'Tab') {
            aprisionarFoco(evento, [painel, document.querySelector<HTMLElement>('.sys-painel-direita')], painel);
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
    async function verDetalhes(evento: MouseEvent | null, item: Arquivada): Promise<void> {
        detalheGatilho = evento ? evento.currentTarget as HTMLElement : null;
        carregandoHistorico = true;
        historico = null;
        resultado = null;
        auditoriaDetalhe = null;
        const [r, res, trilha] = await Promise.all([
            operationApi<Historico>(config.apiUrl, config.sesskey, 'caixa_historico', { enqueteid: item.enqueteid }),
            operationApi<Resultado>(config.apiUrl, config.sesskey, 'arquivo_resultado', { enqueteid: item.enqueteid }),
            // A trilha é leitura com `view`: sem a capability o bloco fica oculto.
            operationApi<{ registros: Auditoria[] }>(config.apiUrl, config.sesskey, 'auditoria_listar', {
                entidade: ENTIDADE_AUDITORIA[item.modalidade ?? 'enquete'],
                itemid: item.enqueteid,
            }),
        ]);
        carregandoHistorico = false;
        auditoriaDetalhe = trilha.ok ? trilha.registros : [];
        if (!r.ok || !res.ok) {
            avisar('error', !r.ok ? r.error : (!res.ok ? res.error : ''));
            if (somenteModal) {
                aoFechar?.();
            }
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
        if (somenteModal) {
            aoFechar?.();
            return;
        }
        alvo?.focus();
    }

    /**
     * Botão Arquivar: abre o modal central com o conteúdo do registro, os pareceres
     * e o Concluir arquivamento — o mesmo desenho do modal de análise.
     */
    async function abrirModal(evento: MouseEvent | null, item: Arquivada): Promise<void> {
        modalGatilho = evento ? evento.currentTarget as HTMLElement : null;
        carregandoHistorico = true;
        const [res, hist] = await Promise.all([
            operationApi<Resultado>(config.apiUrl, config.sesskey, 'arquivo_resultado', { enqueteid: item.enqueteid }),
            // Na enquete o modal mostra período, modo e situação: vêm do histórico da caixa.
            (item.modalidade ?? 'enquete') === 'enquete'
                ? operationApi<Historico>(config.apiUrl, config.sesskey, 'caixa_historico', { enqueteid: item.enqueteid })
                : Promise.resolve(null),
        ]);
        carregandoHistorico = false;
        if (!res.ok || (hist && !hist.ok)) {
            avisar('error', !res.ok ? res.error : (hist && !hist.ok ? hist.error : ''));
            if (somenteModal) {
                aoFechar?.();
            }
            return;
        }
        modalResultado = res;
        modalHistorico = hist;
        modalItem = item;
        modalAberto = true;
        await tick();
        if (dialogoArquivo && !dialogoArquivo.open) {
            dialogoArquivo.showModal();
        }
        dialogoArquivo?.focus();
    }

    /** Fecha o modal do arquivamento e devolve o foco ao botão que o abriu. */
    async function fecharModal(): Promise<void> {
        const destino = modalGatilho?.isConnected ? modalGatilho : gatilho;
        if (dialogoArquivo?.open) {
            dialogoArquivo.close();
        }
        modalAberto = false;
        modalResultado = null;
        modalHistorico = null;
        modalItem = null;
        await tick();
        if (somenteModal) {
            // Sem o drawer por trás: fechar o modal encerra o arquivamento na Caixa.
            aoFechar?.();
            return;
        }
        destino?.focus();
    }

    /** Abre a confirmação antes de arquivar definitivamente. */
    function pedirFinalizacao(item: Arquivada): void {
        alvo = item;
        confirmando = true;
    }

    function cancelarFinalizacao(): void {
        confirmando = false;
        alvo = null;
        // Cancelar volta ao modal do arquivamento, que continua aberto.
        dialogoArquivo?.focus();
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
        if (r.ok && modalAberto) {
            // Arquivado: o modal sai junto (na Caixa, `fecharModal` devolve a página a ela).
            if (somenteModal) {
                avisar('success', 'Registro arquivado.');
                aoAtualizar?.();
                await fecharModal();
                return;
            }
            await fecharModal();
        }
        if (somenteModal) {
            // Só o modal existia: avisa e atualiza a Caixa, e devolve a página a ela.
            if (r.ok) {
                avisar('success', 'Registro arquivado.');
                aoAtualizar?.();
            } else {
                avisar('error', r.error);
            }
            aoFechar?.();
            return;
        }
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
        if (somenteModal && modoInicial) {
            // Todas as modalidades: sem o drawer da lista, direto no
            // modal do arquivamento do registro.
            modo = modoInicial;
            await carregar();
            const item = arquivadas.find((registro) => registro.enqueteid === registroInicial);
            // Arquivar e o selo "Arquivada" abrem o mesmo modal, em todas as
            // modalidades: já arquivado ele sai sem o Concluir arquivamento
            // (podearquivar falso), só leitura.
            if (item) {
                await abrirModal(null, item);
            } else {
                avisar('error', modoInicial === 'enquete'
                    ? 'Esta enquete não está mais no seu arquivamento.'
                    : modoInicial === 'informe'
                    ? 'Este formulário não está mais no seu arquivamento.'
                    : modoInicial === 'publicacao'
                        ? 'Este aviso não está mais no seu arquivamento.'
                    : rotina
                        ? 'Este diário de rotina não está mais no seu arquivamento.'
                    : diario
                        ? 'Este diário de instrução não está mais no seu arquivamento.'
                        : 'Esta lista de presença não está mais no seu arquivamento.');
                aoFechar?.();
            }
            return;
        }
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

<!-- As quatro modalidades de Arquivo abrem pela sidebar do Relatório; o app
     aqui é sempre embutido (Caixa/Relatório), sem atalhos próprios. -->

{#if aberto || naPagina}
    {#if !naPagina}
        <div class="sys-painel-fundo" onclick={fechar} aria-hidden="true"></div>
    {/if}
    <!-- Na página o painel não é uma camada: sem papel de diálogo, sem Fechar e
         sem foco preso — a navegação do Relatório continua disponível. -->
    <div class={naPagina ? 'gs-na-pagina' : 'sys-painel'}
        {...(naPagina ? {} : { role: 'dialog', 'aria-modal': 'true',
            'aria-labelledby': 'gs-arquivo-titulo', tabindex: -1 })}
        bind:this={painel}>
        {#if !naPagina}
        <div class="sys-painel-cabecalho">
            <div class="sys-faixa-escura">
                <h2 id="gs-arquivo-titulo">{tituloSecao}</h2>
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
            <h2 id="gs-arquivo-titulo">{tituloSecao}</h2>
            <p class="sys-muted">{descricaoSecao}</p>
        </div>
        {/if}
        {/if}
        <div class={naPagina ? 'gs-na-pagina' : 'sys-painel-corpo gs-drawer-corpo'}>
            {#if naPagina}
                <!-- Na página as duas seções são abas, não itens da sidebar (§1). -->
                <div class="gs-abas" role="group" aria-label="Seções do arquivo">
                    <button type="button" class="sys-botao sys-botao-sm"
                        class:sys-botao-primario={secaoAtiva === 'pendentes'}
                        class:sys-botao-contorno={secaoAtiva !== 'pendentes'}
                        aria-pressed={secaoAtiva === 'pendentes'}
                        onclick={() => (secaoAtiva = 'pendentes')}>Pendentes</button>
                    <button type="button" class="sys-botao sys-botao-sm"
                        class:sys-botao-primario={secaoAtiva === 'arquivadas'}
                        class:sys-botao-contorno={secaoAtiva !== 'arquivadas'}
                        aria-pressed={secaoAtiva === 'arquivadas'}
                        onclick={() => (secaoAtiva = 'arquivadas')}>Arquivadas</button>
                    {#if aoAbrirRelatorio}
                        <!-- O app abre no lugar do relatório; este botão volta à
                             lista do relatório sem passar pela sidebar. -->
                        <button type="button"
                            class="sys-botao sys-botao-contorno sys-botao-sm gs-aba-relatorio"
                            onclick={aoAbrirRelatorio}>{rotuloRelatorio}</button>
                    {/if}
                </div>
            {:else}
            <nav class="gs-menu" aria-label="Seções do arquivo">
                <button type="button" class="sys-botao sys-btn-quadrado gs-menu-item" use:dica
                    class:gs-menu-ativo={secaoAtiva === 'pendentes'}
                    aria-label={`${nomePlural.charAt(0).toUpperCase()}${nomePlural.slice(1)} pendentes`} data-dica="Pendentes"
                    aria-current={secaoAtiva === 'pendentes' ? 'page' : undefined}
                    onclick={() => (secaoAtiva = 'pendentes')}>
                    <InboxOutline />
                </button>
                <button type="button" class="sys-botao sys-btn-quadrado gs-menu-item" use:dica
                    class:gs-menu-ativo={secaoAtiva === 'arquivadas'}
                    aria-label={`${nomePlural.charAt(0).toUpperCase()}${nomePlural.slice(1)} ${rotuloConcluido}`} data-dica="Arquivadas"
                    aria-current={secaoAtiva === 'arquivadas' ? 'page' : undefined}
                    onclick={() => (secaoAtiva = 'arquivadas')}>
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
                        <Table hoverable={true} striped={true} border={false} class="sys-tabela" aria-label={rotuloTabela}>
                            <thead>
                                <tr>
                                    <th scope="col">Registro</th>
                                    <th scope="col">Recebida em</th>
                                    <th scope="col">Situação</th>
                                    <th scope="col"><span class="sys-muted">Ações</span></th>
                                </tr>
                            </thead>
                            <tbody>
                                {#each visiveis as item (item.id)}
                                    <TableBodyRow>
                                        <td>
                                            {item.name}
                                            {#if item.modalidade === 'rotina'}
                                                <Selo tom="info">Diário de rotina</Selo>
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
                                        <td>{dataHora(item.timemodified)}</td>
                                        <td>
                                            <Selo tom={item.status === 'arquivado'
                                                ? 'sucesso'
                                                : item.podearquivar ? 'aviso' : 'neutro'}>
                                                {item.status === 'arquivado'
                                                    ? 'Arquivado'
                                                    : item.podearquivar
                                                      ? 'Aguardando arquivamento'
                                                      : 'Aguardando etapa anterior'}
                                            </Selo>
                                        </td>
                                        <td class="gs-acoes">
                                            {#if config.podeGerir === true}
                                            <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                                disabled={carregandoHistorico}
                                                onclick={(evento) => verDetalhes(evento, item)}>
                                                Detalhes<span class="sr-only"> {item.name}</span>
                                            </button>
                                            {/if}
                                            {#if item.podearquivar}
                                                <button
                                                    type="button"
                                                    class="sys-botao sys-botao-primario sys-botao-xs"
                                                    disabled={finalizando === item.enqueteid || carregandoHistorico}
                                                    onclick={(evento) => abrirModal(evento, item)}
                                                >
                                                    Arquivar<span class="sr-only"> {item.name}</span>
                                                </button>
                                            {/if}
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

<!-- Arquivamento em modal central (§17): o mesmo desenho do modal de análise —
     dados do registro, blocos separados por divisor, pareceres (só leitura) e o
     Concluir arquivamento no canto direito, com a confirmação do §8. -->
{#if modalAberto && modalResultado}
    <dialog class="sys-caixa-dialogo gs-modal-arquivo"
        class:gs-modal-arquivo-md={usaModalModerno(modalResultado)}
        aria-labelledby="gs-arquivo-modal-titulo" tabindex="-1"
        bind:this={dialogoArquivo}
        oncancel={(evento) => {
            evento.preventDefault();
            // Com a confirmação aberta, o Esc é dela.
            if (!confirmando) void fecharModal();
        }}>
        {#if usaModalModerno(modalResultado)}
            <!-- Formulário no padrão do formato de curso Moderno (gs-md-*, o desenho do
                 Novo grupo), o mesmo do modal de Analisar formulário: check-list,
                 campos, informações acrescentadas e pareceres em abas, só leitura, e o
                 Concluir arquivamento no rodapé (confirmação do §8). -->
            <ModalFluxoModerno {config} resultado={modalResultado} historico={modalHistorico}
                idTitulo="gs-arquivo-modal-titulo"
                sobrelinha={`Arquivo de ${nomeModalidadeFluxo(modalResultado)}${modalResultado.informemodalidadetextonome ? ` · ${modalResultado.informemodalidadetextonome}` : ''}`}
                subtitulo={linhaSecundaria(modalResultado.enquete.name, modalResultado.enquete.title, rotuloModalidade)}
                tituloConteudo={`Arquivamento ${nomeModalidadeFluxo(modalResultado) === 'lista de presença' ? 'da' : 'do'} ${nomeModalidadeFluxo(modalResultado)}`}
                aoFechar={fecharModal}
                aoErro={(mensagem) => avisar('error', mensagem)}>
                {#snippet rodape()}
                    <!-- O arquivamento não tem parecer: é a última etapa do fluxo (§11). -->
                    <button type="button" class="gs-md-botao gs-md-botao-contorno" onclick={fecharModal}>Fechar</button>
                    {#if modalResultado?.podearquivar && modalItem}
                        <button type="button" class="gs-md-botao gs-md-botao-primario"
                            disabled={finalizando === modalItem.enqueteid}
                            onclick={() => modalItem && pedirFinalizacao(modalItem)}>
                            Concluir arquivamento
                        </button>
                    {/if}
                {/snippet}
            </ModalFluxoModerno>
        {:else}
        <div class="sys-painel-cabecalho">
            <div class="sys-faixa-escura">
                <!-- Desenho do modal de Análise do formulário: ícone da modalidade. -->
                <h2 id="gs-arquivo-modal-titulo" class="gs-fm-titulo">
                    <span class="gs-fm-icone" aria-hidden="true">
                        <IconeModalidade modalidade={modalResultado.enquete.modalidade}
                            diario={modalResultado.lista?.lista?.diario === true} />
                    </span>
                    {modalResultado.enquete.name}
                </h2>
                <p class="sys-muted gs-modal-subtitulo">
                    {linhaSecundaria(modalResultado.enquete.name, modalResultado.enquete.title, rotuloModalidade)}
                </p>
            </div>
            <button type="button" class="sys-botao sys-botao-fantasma sys-botao-sm gs-fm-fechar"
                onclick={fecharModal}>Fechar <CloseOutline /></button>
        </div>
        <div class="sys-cartao-corpo sys-dialogo-corpo gs-relatorio">
            <ConteudoModalFluxo {config} resultado={modalResultado} historico={modalHistorico}
                aoErro={(mensagem) => avisar('error', mensagem)}>
                {#snippet conclusao()}
                    {#if modalResultado?.podearquivar && modalItem}
                        <!-- O arquivamento não tem parecer: é a última etapa do fluxo (§11).
                             O Concluir fica no fim do modal, depois de todas as informações,
                             com o separador horizontal logo acima (só junto do botão). -->
                        <hr class="gs-conclusao-divisor" />
                        <div class="gs-arquivo-acoes">
                            <button type="button" class="sys-botao sys-botao-primario sys-botao-sm"
                                disabled={finalizando === modalItem.enqueteid}
                                onclick={() => modalItem && pedirFinalizacao(modalItem)}>
                                Concluir arquivamento
                            </button>
                        </div>
                    {/if}
                {/snippet}
            </ConteudoModalFluxo>
        </div>
        {/if}
    </dialog>
{/if}

<!-- Detalhes do fluxo: o MESMO drawer da direita usado pela Análise (§12). -->
{#if historico}
    <DetalheFluxo {config} {resultado} {historico}
        auditoria={auditoriaDetalhe ?? []} carregando={carregandoHistorico}
        situacao={rotuloSituacao(historico.enquete.situacao)}
        aoFechar={fecharDetalhe} aoErro={(mensagem) => toasts?.mostrar('error', mensagem)} />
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
    /* Separador acima do Concluir arquivamento: o mesmo desenho dos divisores do
       modal (gs-analise-divisor, do ConteudoModalFluxo). */
    .gs-conclusao-divisor {
        width: 100%;
        margin: 0.25rem 0;
        border: 0;
        border-top: 1px solid var(--color-base-300);
        opacity: 1;
    }
    /* Modal do arquivamento: as mesmas medidas do modal de análise (836px em
       todas as modalidades), com o cabeçalho fixo e só o corpo rolando (§6/§17). */
    .gs-modal-arquivo {
        width: min(836px, calc(100vw - 2rem));
        max-height: calc(100vh - 3rem);
        display: flex;
        flex-direction: column;
        height: calc(100vh - 3rem);
        overflow: hidden;
    }
    .gs-modal-arquivo > .sys-cartao-corpo {
        box-sizing: border-box;
        width: 100%;
        flex: 1 1 auto;
        min-height: 0;
        overflow-y: auto;
    }
    /* Formulário no padrão Moderno (gs-md): a largura do drawer do Novo grupo,
       a mesma do modal de Analisar formulário; cantos retos do painel. */
    .gs-modal-arquivo-md {
        width: min(1120px, calc(100vw - 2rem));
        border-radius: 0;
    }
    .gs-modal-subtitulo {
        margin: 0.15rem 0 0;
    }
    /* Respiro das seções numeradas (gs-fm-secao), como no modal de análise. */
    .gs-modal-arquivo > .sys-cartao-corpo {
        gap: 1.25rem;
    }
    /* Concluir arquivamento no canto direito, como o Concluir análise. */
    .gs-arquivo-acoes {
        display: flex;
        flex-wrap: wrap;
        justify-content: flex-end;
        gap: 0.6rem;
        justify-self: stretch;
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


</style>
