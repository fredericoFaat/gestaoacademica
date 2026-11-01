<script lang="ts">
    import Selo from '../lib/ui/Selo.svelte';
    import { onMount, tick } from 'svelte';
    import { operationApi } from '../lib/api';
    import { aprisionarFoco } from '../lib/foco';
    import type { ConfigApp } from '../lib/mount';
    import DialogoConfirmacao from '../gestao/DialogoConfirmacao.svelte';
    import ToastStack from '../gestao/ToastStack.svelte';
    // Exportação do boletim: mesmo botão (e mesmo formato CSV) das listas de cadastro.
    import BotaoExportar from '../gestao/BotaoExportar.svelte';
    import HistoricoMovimentos from '../lib/HistoricoMovimentos.svelte';
    import MapaFluxo from '../lib/MapaFluxo.svelte';
    import { passosDoFluxo, type EtapaFluxo } from '../lib/fluxo';
    import { SEM_DATA, dataCurta as data, dataHora } from '../lib/datas';
    import type { DetalheListaPresenca, ItemChecklistInforme, RegistroLegenda } from '../gestao/types';
    import ChecklistInforme from '../gestao/ChecklistInforme.svelte';
    // Análise e arquivamento embutidos: a Caixa abre o drawer da seção
    // correspondente sem sair da página (§1).
    import AnalisesEnquete from '../analises/AnalisesEnquete.svelte';
    import ArquivoEnquete from '../arquivo/ArquivoEnquete.svelte';
    import Alerta from '../lib/ui/Alerta.svelte';

    let { config }: { config: ConfigApp } = $props();

    type Caixa = 'entrada' | 'saida';
    type Situacao = 'aguardando' | 'aberta' | 'encerrada';
    type Modalidade = 'enquete' | 'informe' | 'publicacao' | 'lista_presenca' | 'diario';
    type Item = {
        id: number;
        enqueteid: number;
        name: string;
        title: string;
        modalidade?: Modalidade;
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
        /** Lista de presença: só o responsável pela primeira tarefa informa os motivos. */
        podeMotivos?: boolean;
        /** Diário de instrução: mesma modalidade, com o selo próprio da Caixa. */
        diario?: boolean;
        /** O usuário tem etapa de análise/arquivamento: é quem abre os drawers do selo. */
        detalheAnalise?: boolean;
        detalheArquivo?: boolean;
        status?: 'pendente' | 'arquivado';
        /** Informe: modalidade escolhida no encaminhamento, mostrado no lugar do código. */
        informemodalidadetextonome?: string;
    };
    type Pendente = { enqueteid: number; name: string; title: string; datainicio: number; datafim: number };
    type Pergunta = { ordem: number; tipo: string; enunciado: string; alternativas: string[]; pagina?: number };
    type Enquete = {
        id: number;
        name: string;
        title: string;
        modalidade?: Modalidade;
        description?: string;
        datainicio: number;
        datafim: number;
        anonima: boolean;
        caixa: Caixa;
        situacao: Situacao;
        disponivel: boolean;
        informemodalidadetextonome?: string;
    };

    type FiltroModalidade = 'todas' | 'enquete' | 'informe' | 'publicacao' | 'lista_presenca' | 'diario';
    // Status disponíveis em cada caixa: os mesmos selos que a lista desenha.
    type FiltroStatus = 'todos' | 'aberta' | 'aguardando' | 'encerrada' | 'analise' | 'arquivo'
        | 'respondida' | 'concluida' | 'analisada' | 'arquivada';

    // Boletim (abaixo do cabeçalho da página): posts entregues na caixa do usuário.
    type PublicacaoBoletim = {
        id: number;
        publicacaoid: number;
        title: string;
        name: string;
        modalidadenome: string;
        tiponome: string;
        texto: string;
        valores: Record<string, unknown>;
        arquivadaem: number;
    };
    let boletim = $state<PublicacaoBoletim[]>([]);
    let carregandoBoletim = $state(true);
    // O card mantém o boletim inteiro e o filtro restringe por modalidade de publicação.
    let filtroBoletim = $state('todos');
    // Paginação do card: 5 publicações por página, com a página atual no estado.
    const POR_PAGINA_BOLETIM = 5;
    let paginaBoletim = $state(1);
    let modalidadesDoBoletim = $derived(
        [...new Set(boletim.map((item) => item.modalidadenome).filter(Boolean))].sort(),
    );
    let boletimVisivel = $derived(
        filtroBoletim === 'todos' ? boletim : boletim.filter((item) => item.modalidadenome === filtroBoletim),
    );
    let paginasBoletim = $derived(Math.max(1, Math.ceil(boletimVisivel.length / POR_PAGINA_BOLETIM)));
    // A página guardada pode passar do total depois de filtrar ou recarregar: a
    // exibida é sempre válida, sem precisar zerar o estado em cada recarga.
    let paginaBoletimAtual = $derived(Math.min(paginaBoletim, paginasBoletim));
    let boletimPagina = $derived(boletimVisivel.slice(
        (paginaBoletimAtual - 1) * POR_PAGINA_BOLETIM, paginaBoletimAtual * POR_PAGINA_BOLETIM,
    ));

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
    // Paginação própria de cada caixa: 5 itens por página, com a página guardada
    // no estado e sempre limitada ao total (filtrar ou recarregar não estoura).
    const POR_PAGINA_CAIXA = 5;
    let paginaPorCaixa = $state<Record<Caixa, number>>({ entrada: 1, saida: 1 });

    /** Total de páginas da lista (mínimo 1, para o estado vazio não zerar). */
    function paginasDaCaixa(itens: Item[]): number {
        return Math.max(1, Math.ceil(itens.length / POR_PAGINA_CAIXA));
    }

    /** Página exibida: a guardada, limitada ao total atual. */
    function paginaAtualDaCaixa(cx: Caixa, itens: Item[]): number {
        return Math.min(paginaPorCaixa[cx], paginasDaCaixa(itens));
    }

    /** Itens da página atual da caixa. */
    function itensDaPagina(cx: Caixa, itens: Item[]): Item[] {
        const pagina = paginaAtualDaCaixa(cx, itens);
        return itens.slice((pagina - 1) * POR_PAGINA_CAIXA, pagina * POR_PAGINA_CAIXA);
    }

    /** Troca a página da caixa; os filtros voltam à primeira página. */
    function irParaPagina(cx: Caixa, pagina: number): void {
        paginaPorCaixa = { ...paginaPorCaixa, [cx]: pagina };
    }

    let carregando = $state(true);
    // Detalhes (histórico do fluxo) só para a gestão (§12): `view` sem `manage`
    // não abre o histórico da linha.
    let podeDetalhar = $derived(config.podeGerir === true);
    // Avisos e erros de ação vão para o ToastStack único (AGENTS.md §7).
    let toasts: ReturnType<typeof ToastStack> | undefined = $state();

    // Enquete aberta para resposta: os dados vêm do servidor, sempre pela caixa do usuário.
    let enquete = $state<Enquete | null>(null);
    // Lista de presença aberta no painel: detalhe próprio e motivos dos ausentes.
    let listaPresenca = $state<DetalheListaPresenca | null>(null);
    // Motivos dos ausentes: as legendas marcadas como motivo de ausência.
    let legendasMotivo = $state<RegistroLegenda[]>([]);
    let motivosAusentes = $state<Record<number, number>>({});
    let somenteAusentes = $state(false);
    let perguntas = $state<Pergunta[]>([]);
    let respostas = $state<string[]>([]);
    let paginaResposta = $state(1);
    // A modalidade pode ter páginas: o modal responde uma por vez, com Voltar/Próximo.
    const paginasResposta = $derived(
        perguntas.length ? Math.max(...perguntas.map((p) => Number(p.pagina ?? 1))) : 1,
    );
    const ultimaPaginaResposta = $derived(paginaResposta >= paginasResposta);
    let carregandoEnquete = $state(false);
    let enviando = $state(false);
    let erroEnquete = $state('');
    // Enviar resposta é uma gravação: confirma antes e registra na auditoria (§8).
    let confirmacaoAberta = $state(false);
    // Resposta em modal central (§6/§12): <dialog> nativo, foco preso pelo navegador.
    let dialogoResposta: HTMLDialogElement | undefined = $state();
    // Guarda quem abriu o painel para devolver o foco ao fechar (§17).
    let gatilho: HTMLElement | null = null;

    // Registro que o anfitrião pediu para analisar ou arquivar: com o alvo
    // definido, o app da seção é montado embutido e abre direto no registro.
    // O diário de instrução usa a modalidade da lista, mas tem a análise e o
    // arquivo próprios: a marca `diario` acompanha o alvo para o app filtrar.
    let analiseAlvo = $state<{
        modo: Modalidade;
        enqueteid: number;
        diario: boolean;
        /** Seção do app embutido: o selo Analisada abre a lista em Analisadas. */
        secao: 'analise' | 'analisadas';
    } | null>(null);
    let arquivoAlvo = $state<Modalidade | null>(null);
    let arquivoDiario = $state(false);
    let analiseGatilho: HTMLElement | null = null;
    let arquivoGatilho: HTMLElement | null = null;

    /**
     * Abre o drawer da Análise no registro da linha. O selo "Analisada" da saída
     * abre na seção **Analisadas**; o botão **Analisar** abre em **Em análise**.
     */
    function abrirAnalise(evento: MouseEvent, item: Item, secao: 'analise' | 'analisadas' = 'analise'): void {
        analiseGatilho = evento.currentTarget as HTMLElement;
        analiseAlvo = {
            modo: item.modalidade ?? 'enquete',
            enqueteid: item.enqueteid,
            diario: item.modalidade === 'diario',
            secao,
        };
    }

    /** Fechar a análise desmonta o app embutido e devolve o foco ao botão. */
    function fecharAnalise(): void {
        analiseAlvo = null;
        void tick().then(() => analiseGatilho?.focus());
    }

    /** Botão Arquivar: abre o drawer do Arquivo na modalidade da linha. */
    function abrirArquivo(evento: MouseEvent, item: Item): void {
        arquivoGatilho = evento.currentTarget as HTMLElement;
        arquivoAlvo = item.modalidade ?? 'enquete';
        arquivoDiario = item.modalidade === 'diario';
    }

    /** Fechar o arquivo desmonta o app embutido e devolve o foco ao botão. */
    function fecharArquivo(): void {
        arquivoAlvo = null;
        arquivoDiario = false;
        void tick().then(() => arquivoGatilho?.focus());
    }

    /**
     * Carrega as duas caixas do usuário da sessão.
     *
     * `silencioso` mantém a lista atual na tela até a resposta: a análise e o
     * arquivamento concluídos na Caixa atualizam as duas caixas sem o
     * "Carregando…" piscando por causa de uma ação que o usuário já viu.
     */
    async function carregar(silencioso = false): Promise<void> {
        if (!silencioso) {
            carregando = true;
        }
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

    /**
     * Carrega o boletim: publicações que passaram por todas as etapas e foram
     * arquivadas. É leitura para qualquer usuário logado, como a Caixa.
     */
    async function carregarBoletim(): Promise<void> {
        carregandoBoletim = true;
        const r = await operationApi<{ publicacoes: PublicacaoBoletim[] }>(
            config.apiUrl, config.sesskey, 'boletim_listar', { limite: 30 });
        carregandoBoletim = false;
        if (r.ok) {
            boletim = r.publicacoes;
        } else {
            toasts?.mostrar('error', r.error);
        }
    }

    type Movimento = { id: number; origem: string | null; destino: string; timecreated: number };
    // Etapas do fluxo (sem pareceres: a Caixa só mostra etapa, responsável e situação).
    type Historico = {
        enquete: {
            id: number;
            name: string;
            title: string;
            modalidade?: Modalidade;
            description?: string;
            informemodalidadetextonome?: string;
            /** Diário de instrução: mesma modalidade da lista, com o rótulo próprio. */
            diario?: boolean;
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
        /** Informe: check-list do snapshot, somente leitura aqui (§12). */
        checklist?: ItemChecklistInforme[];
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
        // Com o modal de resposta aberto, o foco pertence a ele.
        if (enquete) {
            dialogoResposta?.focus();
        } else {
            alvo?.focus();
        }
        historicoGatilho = null;
    }

    /**
     * Recarrega as caixas e o boletim depois de uma etapa concluída na Caixa.
     *
     * Sem isso, a lista só refletia a análise/arquivamento depois de recarregar
     * a página: a linha continuava na entrada e o selo da saída não mudava.
     */
    function atualizarAposFluxo(): void {
        void carregar(true);
        void carregarBoletim();
    }

    /** Busca a enquete e as perguntas da modalidade e abre o painel de resposta. */
    async function abrir(item: Item): Promise<void> {
        // A lista já sabe a janela; o servidor revalida de qualquer forma.
        if (item.modalidade === 'lista_presenca' && !item.podeMotivos) return;
        if (item.modalidade !== 'lista_presenca' && !item.disponivel) return;
        erroEnquete = '';
        gatilho = document.activeElement instanceof HTMLElement ? document.activeElement : null;
        carregandoEnquete = true;
        if (item.modalidade === 'lista_presenca') {
            // Os motivos vêm no próprio detalhe: o discente responsável não tem
            // `view` e não pode chamar a listagem de gestão (AGENTS.md §14).
            const r = await operationApi<{ registro: DetalheListaPresenca }>(
                config.apiUrl, config.sesskey, 'lista_presenca_obter', { enqueteid: item.enqueteid });
            carregandoEnquete = false;
            if (!r.ok) {
                toasts?.mostrar('error', r.error);
                return;
            }
            listaPresenca = r.registro;
            legendasMotivo = r.registro.legendas ?? [];
            motivosAusentes = {};
            for (const aluno of r.registro.alunos) {
                if (aluno.presenca === 'A' && (aluno.motivolegendaid ?? 0) > 0) {
                    motivosAusentes[aluno.userid] = Number(aluno.motivolegendaid);
                }
            }
            somenteAusentes = false;
            enquete = {
                id: r.registro.enqueteid,
                name: r.registro.name,
                title: r.registro.title,
                modalidade: 'lista_presenca',

                datainicio: 0,
                datafim: 0,
                anonima: false,
                caixa: 'entrada',
                situacao: 'aberta',
                disponivel: true,
            };
            perguntas = [];
            respostas = [];
            await tick();
            abrirDialogo();
            return;
        }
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
        paginaResposta = 1;
        await tick();
        abrirDialogo();
    }

    /** Abre o <dialog> modal central da resposta e move o foco para dentro dele. */
    async function abrirDialogo(): Promise<void> {
        await tick();
        if (dialogoResposta && !dialogoResposta.open) {
            dialogoResposta.showModal();
        }
        dialogoResposta?.focus();
    }

    /** Fecha o painel sem gravar nada; o histórico aberto continua (§12). */
    function fechar(): void {
        confirmacaoAberta = false;
        if (dialogoResposta?.open) {
            dialogoResposta.close();
        }
        enquete = null;
        perguntas = [];
        respostas = [];
        listaPresenca = null;
        legendasMotivo = [];
        motivosAusentes = {};
        somenteAusentes = false;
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
     * Esc do histórico e Tab preso nas camadas. O modal de resposta é um
     * <dialog> nativo: ele tem o próprio Esc/foco e, enquanto aberto, pinta
     * acima de qualquer z-index (§8), então o teclado global não o alcança.
     */
    function aoTeclar(evento: KeyboardEvent): void {
        if (document.querySelector('dialog[open]')) return;
        if (historico) {
            if (evento.key === 'Tab') {
                aprisionarFoco(evento, [painelHistorico], painelHistorico);
                return;
            }
            if (evento.key === 'Escape') {
                evento.preventDefault();
                void fecharDetalhes();
            }
        }
    }

    /** Valida as respostas e abre a confirmação; o envio só ocorre depois do aceite. */
    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        if (!enquete || enviando) return;
        erroEnquete = '';
        if (listaPresenca) {
            const ausentes = listaPresenca.alunos.filter((aluno) => aluno.presenca === 'A');
            if (ausentes.some((aluno) => !motivosAusentes[aluno.userid])) {
                erroEnquete = 'Selecione o motivo de ausência de cada discente ausente.';
                return;
            }
        } else if (respostas.some((valor, i) => perguntas[i]?.tipo !== 'rotulo' && valor.trim() === '')) {
            // Rótulo é texto de apoio: aparece na enquete e não pede resposta.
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
        // Guardado antes de fechar: fechar() limpa `listaPresenca` e a mensagem
        // precisa refletir a ação que foi gravada.
        const eraListaPresenca = listaPresenca !== null;
        const r = listaPresenca
            ? await operationApi(config.apiUrl, config.sesskey, 'lista_presenca_motivos_salvar', {
                enqueteid: enquete.id,
                motivos: motivosAusentes,
            })
            : await operationApi(config.apiUrl, config.sesskey, 'caixa_responder', {
                enqueteid: enquete.id,
                respostas,
            });
        enviando = false;
        if (!r.ok) {
            erroEnquete = r.error;
            return;
        }
        fechar();
        toasts?.mostrar('success', eraListaPresenca ? 'Motivos salvos e tarefa concluída.' : 'Resposta enviada.');
        await carregar();
    }

    /** Item entra no filtro da caixa: "todas" aceita enquete e informe. */
    function pertenceAoFiltro(item: Item, filtro: FiltroModalidade): boolean {
        return filtro === 'todas' || (item.modalidade ?? 'enquete') === filtro;
    }

    /**
     * Ainda deve responder: destinatário do grupo sem resposta dele e fora do
     * encerramento. Vale mesmo com etapa de análise/arquivamento atual — a
     * resposta vem antes do trabalho.
     */
    function deveResponder(item: Item): boolean {
        return Boolean(item.destinatario) && !item.analise && item.situacao !== 'encerrada';
    }

    /** Status efetivo da entrada, na mesma prioridade dos selos da lista. */
    function statusEntrada(item: Item): FiltroStatus {
        // Quem ainda deve responder entra pelo estado da janela (aberta/aguardando),
        // não pelo trabalho que já pode estar na caixa dele.
        if (deveResponder(item)) return item.situacao;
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
        // Selos são cumulativos: "Analisada" continua no item depois do
        // arquivamento, então o filtro também continua casando com ele (§11).
        if (filtro === 'analisada') return Boolean(item.arquivamento);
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


    /**
     * Título do registro na lista.
     *
     * O informe aparece pelo **Título dele** (`code`, o campo editável na
     * confirmação de gravação); a modalidade de informe fica como informação
     * secundária, no corpo do drawer Detalhes. A **enquete** também aparece pelo
     * Título (`Enquete_` + 4 números, editável na confirmação de gravação).
     *
     * A lista de presença também aparece pelo Título (`Lista_de_presença_` + 4
     * números, editável) e, sem ele, pelo nome gravado.
     */
    function tituloRegistro(item: {
        name: string;
        title?: string;
        modalidade?: Modalidade;
        informemodalidadetextonome?: string;
        description?: string;
    }): string {
        if (item.modalidade === 'enquete') {
            // Título da enquete; um nome legado (importação antiga) que difere do
            // código continua identificando a linha.
            return item.name && item.name !== item.title ? item.name : (item.title || 'Enquete');
        }
        if (item.modalidade === 'informe') {
            // Título do informe; sem ele (registro antigo), o nome gravado.
            return item.title || item.name;
        }
        if (item.modalidade === 'lista_presenca') {
            // Título da lista (`Lista_de_presença_` + 4 números, editável, gravado em
            // `_enquete.title`/`name`); o nome cobre registro antigo, sem título.
            return item.title || item.name;
        }
        if (item.modalidade === 'publicacao') {
            // Título da publicação (o código Publicação_), e não o nome da modalidade;
            // sem o código (registro antigo), o nome gravado continua valendo.
            return item.title || item.name;
        }
        return item.name;
    }

    /** Rótulo da janela de resposta para o badge da lista. */
    function rotuloSituacao(situacao: Situacao): string {
        if (situacao === 'aguardando') return 'Aguarda abertura';
        if (situacao === 'encerrada') return 'Encerrada';
        return 'Aberta';
    }

    onMount(async () => {
        await Promise.all([carregar(), carregarBoletim()]);
    });
</script>

<!-- Ícones dos selos (Lucide): cada selo é um badge do daisyUI com ícone + texto. -->
{#snippet iconeSelo(nome: 'relogio' | 'check' | 'arquivo' | 'lista' | 'diario' | 'enquete' | 'informe' | 'publicacao' | 'bloqueado')}
    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
        {#if nome === 'relogio'}
            <circle cx="12" cy="12" r="10" />
            <polyline points="12 6 12 12 16 14" />
        {:else if nome === 'check'}
            <path d="M20 6 9 17l-5-5" />
        {:else if nome === 'arquivo'}
            <rect width="20" height="5" x="2" y="3" rx="1" />
            <path d="M4 8v11a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8" />
            <path d="M10 12h4" />
        {:else if nome === 'lista'}
            <rect width="8" height="4" x="8" y="2" rx="1" ry="1" />
            <path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2" />
            <path d="m9 14 2 2 4-4" />
        {:else if nome === 'diario'}
            <!-- Diário de instrução: Lucide `notebook-pen`, o mesmo ícone da modalidade. -->
            <path d="M13.4 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-7.4" />
            <path d="M2 6h4" /><path d="M2 10h4" /><path d="M2 14h4" /><path d="M2 18h4" />
            <path d="M21.378 5.626a1 1 0 1 0-3.004-3.004l-5.01 5.012a2 2 0 0 0-.506.854l-.837 2.87a.5.5 0 0 0 .62.62l2.87-.837a2 2 0 0 0 .854-.506z" />
        {:else if nome === 'informe'}
            <path d="M6 22a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h8a2.4 2.4 0 0 1 1.704.706l3.588 3.588A2.4 2.4 0 0 1 20 8v12a2 2 0 0 1-2 2z" />
            <path d="M14 2v5a1 1 0 0 0 1 1h5" />
            <path d="M10 9H8" />
            <path d="M16 13H8" />
            <path d="M16 17H8" />
        {:else if nome === 'enquete'}
            <rect width="8" height="4" x="8" y="2" rx="1" ry="1" />
            <path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2" />
            <path d="M12 11h4" />
            <path d="M12 16h4" />
            <path d="M8 11h.01" />
            <path d="M8 16h.01" />
        {:else if nome === 'publicacao'}
            <path d="m3 11 18-5v12L3 14v-3z" />
            <path d="M11.6 16.8a3 3 0 1 1-5.8-1.6" />
        {:else}
            <rect width="18" height="11" x="3" y="11" rx="2" ry="2" />
            <path d="M7 11V7a5 5 0 0 1 10 0v4" />
        {/if}
    </svg>
{/snippet}

<svelte:window onkeydown={aoTeclar} />

<div class="gs-caixas">
    <!-- Boletim logo abaixo do cabeçalho da página: publicações arquivadas. -->
    <section class="sys-cartao gs-boletim" aria-labelledby="gs-boletim-titulo">
        <div class="sys-cartao-corpo">
            <h2 id="gs-boletim-titulo" class="sys-cartao-titulo">Boletim</h2>
            <p class="sys-cartao-texto">
                Publicações que concluíram o fluxo de análise e arquivamento.
            </p>
            <BotaoExportar {config} acao="boletim_exportar" arquivo="boletim.csv"
                aoErro={(mensagem) => toasts?.mostrar('error', mensagem)} />
            {#if boletim.length > 0}
                <div class="gs-boletim-controles">
                    <label class="sys-label" for="gs-boletim-modalidade">Modalidade</label>
                    <select id="gs-boletim-modalidade" class="sys-selecao sys-selecao-sm" value={filtroBoletim}
                        onchange={(evento) => {
                            filtroBoletim = (evento.currentTarget as HTMLSelectElement).value;
                            // Filtrar volta à primeira página: a página guardada podia não existir.
                            paginaBoletim = 1;
                        }}>
                        <option value="todos">Todas as modalidades</option>
                        {#each modalidadesDoBoletim as modalidade (modalidade)}
                            <option value={modalidade}>{modalidade}</option>
                        {/each}
                    </select>
                </div>
            {/if}
            {#if carregandoBoletim}
                <p class="sys-muted" role="status" aria-busy="true">Carregando o boletim…</p>
            {:else if boletim.length === 0}
                <p class="sys-vazio">Nenhuma publicação arquivada ainda.</p>
            {:else if boletimVisivel.length === 0}
                <p class="sys-vazio">Nenhuma publicação para esta modalidade.</p>
            {:else}
                <ul class="gs-boletim-lista" aria-label="Publicações">
                    {#each boletimPagina as item (item.id)}
                        <li class="gs-boletim-item">
                            <div class="gs-boletim-topo">
                                <strong>{item.title || item.name}</strong>
                            </div>
                            <p class="gs-boletim-texto">{item.texto}</p>
                            <p class="gs-boletim-data">Publicado em {dataHora(item.arquivadaem)}</p>
                        </li>
                    {/each}
                </ul>

                {#if paginasBoletim > 1}
                    <nav class="gs-boletim-paginacao" aria-label="Paginação do boletim">
                        <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm"
                            disabled={paginaBoletimAtual === 1}
                            onclick={() => (paginaBoletim = paginaBoletimAtual - 1)}>
                            Anterior<span class="sr-only"> página do boletim</span>
                        </button>
                        <span class="sys-muted" role="status">Página {paginaBoletimAtual} de {paginasBoletim}</span>
                        <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm"
                            disabled={paginaBoletimAtual === paginasBoletim}
                            onclick={() => (paginaBoletim = paginaBoletimAtual + 1)}>
                            Próxima<span class="sr-only"> página do boletim</span>
                        </button>
                    </nav>
                {/if}
            {/if}
        </div>
    </section>

    <div class="gs-colunas">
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
                    <select class="sys-selecao sys-selecao-sm" bind:value={filtroPorCaixa[cx]}
                        onchange={() => irParaPagina(cx, 1)}
                        aria-label={`Filtrar ${rotulosCaixa[cx]} por tipo`}>
                        <option value="todas">Enquetes, informes, publicações e listas</option>
                        <option value="enquete">Enquetes</option>
                        <option value="informe">Informes</option>
                        <option value="publicacao">Publicações</option>
                        <option value="lista_presenca">Listas de presença</option>
                        <option value="diario">Diários de instrução</option>
                    </select>
                </label>
                <label class="gs-filtro">
                    <span>Status</span>
                    <select class="sys-selecao sys-selecao-sm" bind:value={statusPorCaixa[cx]}
                        onchange={() => irParaPagina(cx, 1)}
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
            {#each itensDaPagina(cx, visiveis) as item (item.arquivamento ? `arq-${item.enqueteid}` : item.id)}
                <li class="gs-item">
                    <div class="gs-item-texto">
                        <strong>{tituloRegistro(item)}</strong>
                        <!-- O Título identifica a linha em todas as modalidades. O selo
                             diz a modalidade; a lista de presença e a publicação mostram a
                             descrição quando houver. O período de resposta fica no modal de
                             resposta e no histórico. -->
                        {#if item.modalidade === 'lista_presenca' || item.modalidade === 'diario'}
                            <Selo tom="info" classe="gs-selo">{@render iconeSelo(item.diario ? 'diario' : 'lista')}{item.diario
                                ? 'Diário de instrução'
                                : 'Lista de presença'}</Selo>
                        {:else if item.modalidade === 'informe'}
                            <Selo tom="info" classe="gs-selo">{@render iconeSelo('informe')}Informe</Selo>
                        {:else if item.modalidade === 'publicacao'}
                            <Selo tom="info" classe="gs-selo">{@render iconeSelo('publicacao')}Publicação</Selo>
                        {:else}
                            <Selo tom="info" classe="gs-selo">{@render iconeSelo('enquete')}Enquete</Selo>
                        {/if}
                    </div>
                    {#if item.modalidade === 'lista_presenca' && item.podeMotivos && cx === 'entrada'}
                        <button type="button" class="sys-botao sys-botao-contorno sys-botao-primario sys-botao-sm"
                            onclick={() => abrir(item)}>
                            Informar motivos<span class="sr-only"> {tituloRegistro(item)}</span>
                        </button>
                    {:else if cx === 'entrada' && deveResponder(item)}
                        <!-- Respondente que ainda não respondeu: a resposta vem antes
                             do trabalho, mesmo quando a etapa atual é dele também. -->
                        {#if item.situacao !== 'aberta'}
                            <Selo tom={item.situacao === 'aguardando' ? 'aviso' : 'neutro'} classe="gs-selo">
                                {@render iconeSelo(item.situacao === 'aguardando' ? 'relogio' : 'bloqueado')}
                                {rotuloSituacao(item.situacao)}
                            </Selo>
                        {/if}
                        <button type="button" class="sys-botao sys-botao-contorno sys-botao-primario sys-botao-sm"
                            disabled={!item.disponivel}
                            title={item.disponivel ? undefined : rotuloSituacao(item.situacao)}
                            onclick={() => abrir(item)}>
                            Responder<span class="sr-only"> {tituloRegistro(item)}</span>
                        </button>
                    {:else if item.arquivamento && cx === 'entrada'}
                        <Selo tom="aviso" classe="gs-selo" titulo="Enquete analisada: esta entrada é para o arquivamento.">{@render iconeSelo('arquivo')}Para arquivo</Selo>
                        <button type="button" class="sys-botao sys-botao-primario sys-botao-sm"
                            onclick={(evento) => abrirArquivo(evento, item)}>
                            Arquivar<span class="sr-only"> {tituloRegistro(item)}</span>
                        </button>
                    {:else if cx === 'entrada'}
                        {#if item.paraAnalisar || item.analise}
                            <Selo tom="info" classe="gs-selo" titulo="Enquete respondida: esta entrada é para a sua análise.">{@render iconeSelo('relogio')}Aguardando análise</Selo>
                            <button type="button" class="sys-botao sys-botao-primario sys-botao-sm"
                                onclick={(evento) => abrirAnalise(evento, item)}>
                                Analisar<span class="sr-only"> {tituloRegistro(item)}</span>
                            </button>
                        {:else}
                            {#if item.situacao !== 'aberta'}
                                <Selo tom={item.situacao === 'aguardando' ? 'aviso' : 'neutro'} classe="gs-selo">
                                    {@render iconeSelo(item.situacao === 'aguardando' ? 'relogio' : 'bloqueado')}
                                    {rotuloSituacao(item.situacao)}
                                </Selo>
                            {/if}
                            <button type="button" class="sys-botao sys-botao-contorno sys-botao-primario sys-botao-sm"
                                disabled
                                title={rotuloSituacao(item.situacao)}
                                onclick={() => abrir(item)}>
                                Responder<span class="sr-only"> {tituloRegistro(item)}</span>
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
                                <Selo tom="sucesso" classe="gs-selo">{@render iconeSelo('check')}Respondida</Selo>
                            {/if}
                            {#if item.concluida}
                                <Selo tom="sucesso" classe="gs-selo">{@render iconeSelo('check')}Tarefa concluída</Selo>
                            {/if}
                        {#if analisada && item.detalheAnalise}
                            <!-- Selo clicável: abre o mesmo drawer do atalho "Análise de ..." da modalidade. -->
                            <Selo como="button" tom="sucesso" classe="gs-selo gs-selo-acao"
                                onclick={(evento) => abrirAnalise(evento, item, 'analisadas')}
                                rotulo={`Analisada: abrir a análise de ${tituloRegistro(item)}`}>{@render iconeSelo('check')}Analisada</Selo>
                            {:else}
                                <Selo tom={analisada ? 'sucesso' : 'aviso'} classe="gs-selo">
                                {@render iconeSelo(analisada ? 'check' : 'relogio')}{analisada ? 'Analisada' : 'Em análise'}
                            </Selo>
                            {/if}
                            {#if arquivada && item.detalheArquivo}
                                <!-- Selo clicável: abre o mesmo drawer do atalho "Arquivo de ..." da modalidade. -->
                                <Selo como="button" tom="sucesso" classe="gs-selo gs-selo-acao"
                                    onclick={(evento) => abrirArquivo(evento, item)}
                                    rotulo={`Arquivada: abrir o arquivo de ${tituloRegistro(item)}`}>{@render iconeSelo('arquivo')}Arquivada</Selo>
                            {:else}
                                <Selo tom={arquivada ? 'sucesso' : 'neutro'} classe="gs-selo">
                                {@render iconeSelo('arquivo')}{arquivada ? 'Arquivada' : 'Para arquivo'}
                            </Selo>
                            {/if}
                        </span>
                    {/if}
                    {#if podeDetalhar}
                        <button type="button" class="sys-botao sys-botao-fantasma sys-botao-sm"
                            onclick={(evento) => verDetalhes(item, evento)}>
                            Detalhes<span class="sr-only"> {tituloRegistro(item)}</span>
                        </button>
                    {/if}
                </li>
            {/each}
        </ul>

        {#if paginasDaCaixa(visiveis) > 1}
            <nav class="gs-boletim-paginacao" aria-label={`Paginação de ${rotulosCaixa[cx]}`}>
                <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm"
                    disabled={paginaAtualDaCaixa(cx, visiveis) === 1}
                    onclick={() => irParaPagina(cx, paginaAtualDaCaixa(cx, visiveis) - 1)}>
                    Anterior<span class="sr-only"> página de {rotulosCaixa[cx]}</span>
                </button>
                <span class="sys-muted" role="status">
                    Página {paginaAtualDaCaixa(cx, visiveis)} de {paginasDaCaixa(visiveis)}
                </span>
                <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm"
                    disabled={paginaAtualDaCaixa(cx, visiveis) === paginasDaCaixa(visiveis)}
                    onclick={() => irParaPagina(cx, paginaAtualDaCaixa(cx, visiveis) + 1)}>
                    Próxima<span class="sr-only"> página de {rotulosCaixa[cx]}</span>
                </button>
            </nav>
        {/if}
    {/if}
    </section>
    {/each}
    </div>

{#if carregandoHistorico || historico}
    <div class="sys-painel-direita" role="dialog" aria-labelledby="gs-historico-titulo" tabindex="-1"
        bind:this={painelHistorico}>
        <div class="sys-painel-cabecalho">
            <div class="sys-faixa-escura">
                <h2 id="gs-historico-titulo">{historico ? tituloRegistro(historico.enquete) : 'Detalhes'}</h2>
            </div>
            <button type="button" class="sys-botao sys-botao-fantasma sys-botao-sm" onclick={fecharDetalhes}>Fechar</button>
        </div>
        <div class="sys-painel-corpo gs-detalhe">
        {#if carregandoHistorico}
            <p class="sys-muted" role="status" aria-busy="true">Carregando detalhes…</p>
        {:else if historico}
            {#if historico.enquete.modalidade === 'informe'}
                <p class="sys-muted">
                    Informe{#if historico.enquete.informemodalidadetextonome} · {historico.enquete.informemodalidadetextonome}{/if}
                </p>
                {#if historico.arquivo}
                    <p><a class="sys-botao sys-botao-contorno sys-botao-sm" href={historico.arquivo.url}>Abrir anexo</a></p>
                {/if}
                <!-- Check-list só de leitura na Caixa: quem marca é o responsável pela
                     etapa atual, e ele faz isso na Análise (§12). -->
                {#if (historico.checklist ?? []).length > 0}
                    <h4>Check-list</h4>
                    <ChecklistInforme {config} enqueteid={historico.enquete.id}
                        itens={historico.checklist ?? []} aoErro={(mensagem) => toasts?.mostrar('error', mensagem)} />
                {/if}
            {:else if historico.enquete.modalidade === 'publicacao'}
                <p class="sys-muted">Publicação</p>
            {:else if historico.enquete.modalidade === 'lista_presenca'
                || historico.enquete.modalidade === 'diario'}
                <!-- A lista não tem período de resposta: o código fica fora da Caixa e
                     a descrição já é o título do drawer. -->
                <p class="sys-muted">{historico.enquete.diario ? 'Diário de instrução' : 'Lista de presença'}</p>
            {:else}
                <p class="sys-muted">{data(historico.enquete.datainicio)} a {data(historico.enquete.datafim)} · {historico.enquete.respondida ? 'Respondida' : 'Não respondida'}{historico.enquete.anonima ? ' · Anônima' : ''}</p>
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

</div>

<!-- Resposta (enquete e lista de presença) em modal central, não em drawer (§6). -->
{#if enquete}
    <dialog class="sys-caixa-dialogo gs-modal-resposta" aria-labelledby="gs-caixa-titulo" tabindex="-1"
        bind:this={dialogoResposta}
        oncancel={(evento) => {
            evento.preventDefault();
            fechar();
        }}>
        <div class="sys-cartao-corpo gs-caixa-form">
            <div class="gs-modal-cabecalho">
                <div>
                    <h2 id="gs-caixa-titulo" class="sys-cartao-titulo">{tituloRegistro(enquete)}</h2>
                    <p class="sys-muted gs-modal-subtitulo">
                            {#if enquete.modalidade === 'lista_presenca'}
                                Lista de presença
                            {:else}
                                {data(enquete.datainicio)} a {data(enquete.datafim)}
                            {/if}
                        </p>
                </div>
                <button type="button" class="sys-botao sys-botao-fantasma sys-botao-sm" onclick={fechar}>Fechar</button>
            </div>
            {#if erroEnquete}
                <Alerta tom="erro" papel="alert">{erroEnquete}</Alerta>
            {/if}

            {#if listaPresenca}
                <form class="gs-campos" onsubmit={pedirConfirmacao}>
                    <p class="sys-muted">
                        {listaPresenca.projetonome || SEM_DATA} · {listaPresenca.cursonome || SEM_DATA} ·
                        {listaPresenca.eventos.length} evento(s) · {listaPresenca.alunos.length} estudante(s)
                    </p>

                    {#if listaPresenca.observacoes}
                        <Alerta tom="info" papel="status">
                            <strong>Observações do docente:</strong> {listaPresenca.observacoes}
                        </Alerta>
                    {/if}

                    <h3 class="gs-detalhe-titulo">Eventos</h3>
                    <ul class="gs-lista-simples">
                        {#each listaPresenca.eventos as evento (evento.id)}
                            <li>{data(evento.data)} · {evento.starttime}–{evento.endtime} · {evento.nome}</li>
                        {/each}
                    </ul>

                    <h3 class="gs-detalhe-titulo">Presenças</h3>
                    <label class="gs-filtro-ausentes">
                        <input type="checkbox" bind:checked={somenteAusentes} />
                        Mostrar somente os ausentes
                    </label>

                    <ul class="gs-lista-alunos">
                        {#each listaPresenca.alunos.filter((aluno) => !somenteAusentes || aluno.presenca === 'A') as aluno (aluno.id)}
                            <li class="gs-aluno">
                                <div class="gs-aluno-info">
                                    <strong>{aluno.nome}</strong>
                                    <span class="sys-muted">{aluno.email}</span>
                                </div>
                                <Selo tom={aluno.presenca === 'P' ? 'sucesso' : 'aviso'}>
                                    {aluno.presenca === 'P' ? 'Presente' : 'Ausente'}
                                </Selo>
                                {#if aluno.presenca === 'A'}
                                    {#if listaPresenca.pode_motivos}
                                        <label class="gs-motivo">
                                            <span class="sr-only">Motivo da ausência de {aluno.nome}</span>
                                            <select class="sys-selecao sys-selecao-sm"
                                                bind:value={motivosAusentes[aluno.userid]}>
                                                <option value={0}>Selecione o motivo…</option>
                                                {#each legendasMotivo as legenda (legenda.id)}
                                                    <option value={legenda.id}>
                                                        {legenda.sigla ? `${legenda.sigla} · ${legenda.name}` : legenda.name}
                                                    </option>
                                                {/each}
                                            </select>
                                        </label>
                                    {:else}
                                        <span class="sys-muted">{aluno.motivo || 'Motivo não informado'}</span>
                                    {/if}
                                {/if}
                            </li>
                        {/each}
                    </ul>

                    {#if listaPresenca.pode_motivos && legendasMotivo.length === 0}
                        <Alerta tom="aviso" papel="status">
                            Nenhuma legenda marcada como motivo de ausência: cadastre em
                            <strong>Modalidade de fluxo, check-list, legenda e ações</strong>.
                        </Alerta>
                    {/if}
                    {#if listaPresenca.pode_motivos}
                        <div class="gs-rodape">
                            <button type="submit" class="sys-botao sys-botao-primario" disabled={enviando} aria-busy={enviando}>
                                Salvar motivos e concluir tarefa
                            </button>
                        </div>
                    {/if}
                </form>
            {:else}
            {#if enquete.anonima}
                <p class="sys-muted">Enquete anônima: sua resposta não é vinculada ao seu usuário.</p>
            {/if}

            {#if enquete.situacao !== 'aberta'}
                <Alerta tom="aviso" papel="alert">
                    {enquete.situacao === 'encerrada'
                        ? 'Esta enquete já foi encerrada e não aceita mais respostas.'
                        : 'Esta enquete ainda não está aberta para respostas.'}
                </Alerta>
            {:else}
                <form class="gs-campos" onsubmit={pedirConfirmacao}>
                    {#each perguntas as pergunta, i (i)}
                        {#if (pergunta.pagina ?? 1) === paginaResposta}
                        {#if pergunta.tipo === 'rotulo'}
                            <!-- Rótulo: texto de apoio do questionário, sem campo de resposta. -->
                            <p class="gs-rotulo">{pergunta.enunciado}</p>
                        {:else}
                        <fieldset class="gs-pergunta">
                            <legend>{pergunta.ordem}. {pergunta.enunciado}</legend>

                            {#if pergunta.tipo === 'longa'}
                                <label class="sys-label" for={`gs-r-${i}`}>Resposta</label>
                                <textarea id={`gs-r-${i}`} class="sys-area-texto" rows="4" required
                                    value={respostas[i]}
                                    oninput={(e) => (respostas[i] = e.currentTarget.value)}></textarea>
                            {:else if pergunta.tipo === 'numerica'}
                                <label class="sys-label" for={`gs-r-${i}`}>Número</label>
                                <input id={`gs-r-${i}`} class="sys-campo" type="number" step="any" required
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
                                <input id={`gs-r-${i}`} class="sys-campo" type="text" required
                                    value={respostas[i]}
                                    oninput={(e) => (respostas[i] = e.currentTarget.value)} />
                            {/if}
                        </fieldset>
                        {/if}
                        {/if}
                    {/each}

                    <div class="gs-rodape">
                        {#if paginasResposta > 1}
                            <span class="sys-muted" role="status">Página {paginaResposta} de {paginasResposta}</span>
                            <button type="button" class="sys-botao sys-botao-contorno" disabled={paginaResposta <= 1}
                                onclick={() => (paginaResposta = Math.max(1, paginaResposta - 1))}>Voltar</button>
                        {/if}
                        {#if !ultimaPaginaResposta}
                            <button type="button" class="sys-botao sys-botao-contorno"
                                onclick={() => (paginaResposta = Math.min(paginasResposta, paginaResposta + 1))}>Próximo</button>
                        {:else}
                            <button type="submit" class="sys-botao sys-botao-primario" disabled={enviando} aria-busy={enviando}>
                                Enviar resposta
                            </button>
                        {/if}
                    </div>
                </form>
            {/if}
            {/if}
        </div>
    </dialog>
{/if}

<DialogoConfirmacao
    aberto={confirmacaoAberta}
    titulo={listaPresenca ? 'Salvar motivos dos ausentes' : 'Enviar resposta'}
    mensagem={listaPresenca
        ? `Confirmar os motivos dos ausentes de "${enquete ? tituloRegistro(enquete) : ''}"? A tarefa será concluída e a lista seguirá para a próxima etapa. A ação será registrada no histórico de auditoria.`
        : `Confirmar o envio das respostas de "${enquete ? tituloRegistro(enquete) : ''}"? Depois de enviadas, elas não podem ser alteradas. A ação será registrada no histórico de auditoria.`}
    textoConfirmar={listaPresenca ? 'Salvar' : 'Enviar'}
    aoConfirmar={() => {
        confirmacaoAberta = false;
        void responder();
    }}
    aoCancelar={() => (confirmacaoAberta = false)}
/>

{#if carregandoEnquete}
    <p class="sr-only" role="status">Carregando enquete…</p>
{/if}

<!-- Análise e arquivamento sem sair da Caixa: o app da seção é montado aqui,
     sem os atalhos dele, já aberto no registro que o usuário clicou. -->    {#if analiseAlvo}
    <AnalisesEnquete
        config={{ section: config.section, sesskey: config.sesskey, apiUrl: config.apiUrl,
            podeGerir: config.podeGerir }}
        embutido
        modoInicial={analiseAlvo.modo === 'diario' ? 'lista_presenca' : analiseAlvo.modo}
        registroInicial={analiseAlvo.enqueteid}
        diario={analiseAlvo.diario}
        secaoInicial={analiseAlvo.secao}
        aoFechar={fecharAnalise}
        aoAtualizar={atualizarAposFluxo} />
{/if}

{#if arquivoAlvo}
    <ArquivoEnquete
        config={{ section: config.section, sesskey: config.sesskey, apiUrl: config.apiUrl,
            podeGerir: config.podeGerir }}
        embutido
        modoInicial={arquivoAlvo === 'diario' ? 'lista_presenca' : arquivoAlvo}
        diario={arquivoDiario}
        aoFechar={fecharArquivo}
        aoAtualizar={atualizarAposFluxo} />
{/if}

<ToastStack bind:this={toasts} />

<style>
    .gs-filtro-ausentes {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
    }
    .gs-lista-simples,
    .gs-lista-alunos {
        list-style: none;
        margin: 0;
        padding: 0;
        display: grid;
        gap: 0.5rem;
    }
    .gs-aluno {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.6rem;
        padding: 0.5rem 0.6rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
    }
    .gs-aluno-info {
        display: grid;
        gap: 0.15rem;
        flex: 1 1 12rem;
    }
    .gs-motivo {
        flex: 1 1 12rem;
    }
    .gs-etapas {
        display: inline-flex;
        flex-wrap: wrap;
        gap: 0.3rem;
    }
    /* Selo: badge do daisyUI com o ícone Lucide à esquerda do texto. */
    :global(.sys-etiqueta.gs-selo) {
        display: inline-flex;
        align-items: center;
        gap: 0.3rem;
        height: auto;
        padding: 0.12rem 0.45rem;
    }
    :global(.gs-selo svg) {
        width: 0.9rem;
        height: 0.9rem;
        flex: none;
        fill: none;
        stroke: currentColor;
        stroke-width: 2;
        stroke-linecap: round;
        stroke-linejoin: round;
    }
    /* Selo que abre o detalhe: continua badge, mas com affordance de botão. */
    :global(.gs-selo-acao) {
        cursor: pointer;
        border: 0;
        font: inherit;
    }
    :global(.gs-selo-acao:hover) {
        filter: brightness(0.94);
    }
    :global(.gs-selo-acao:focus-visible) {
        outline: 2px solid var(--sys-acento);
        outline-offset: 2px;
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
    /* Modal central da resposta: largura de leitura e cabeçalho em uma linha. */
    .gs-modal-resposta {
        width: min(720px, calc(100vw - 2rem));
        max-height: calc(100vh - 3rem);
        overflow-y: auto;
    }
    .gs-modal-cabecalho {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 0.75rem;
    }
    .gs-modal-subtitulo {
        margin: 0.15rem 0 0;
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
    /* Rótulo da enquete: texto de apoio, sem caixa de resposta e sem número. */
    .gs-rotulo {
        margin: 0;
        padding: 0.5rem 0.75rem;
        border-left: 3px solid var(--sys-acento);
        background: var(--sys-fundo-subtil);
        border-radius: var(--sys-raio);
        font-weight: 600;
        white-space: pre-line;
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

    /* Boletim: card fixo logo abaixo do cabeçalho, antes das caixas. */
    .gs-boletim-lista {
        display: grid;
        gap: 0.75rem;
        list-style: none;
        margin: 0.5rem 0 0;
        padding: 0;
    }
    .gs-boletim-item {
        display: grid;
        gap: 0.4rem;
        padding: 0.75rem 1rem;
        background: var(--sys-superficie);
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
    }
    .gs-boletim-topo {
        display: flex;
        flex-wrap: wrap;
        align-items: baseline;
        gap: 0.5rem;
    }
    .gs-boletim-controles {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.5rem;
        margin-top: 0.5rem;
    }
    .gs-boletim-controles .sys-selecao {
        width: auto;
        min-width: 12rem;
    }
    .gs-boletim-paginacao {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.6rem;
        margin-top: 0.6rem;
    }
    .gs-boletim-texto {
        margin: 0;
        white-space: pre-wrap;
        overflow-wrap: anywhere;
    }
    .gs-boletim-data {
        margin: 0;
        font-size: 0.8125rem;
        color: var(--sys-muted);
    }
</style>
