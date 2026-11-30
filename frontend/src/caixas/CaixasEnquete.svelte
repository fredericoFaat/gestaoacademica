<script lang="ts">
    import { ArchiveOutline, BookOutline, BullhornOutline, CheckOutline, ChevronDownOutline, ClipboardCheckOutline, ClipboardListOutline, ClockOutline, FileLinesOutline, FloppyDiskOutline, CloseOutline, LockOutline, PlusOutline } from 'flowbite-svelte-icons';
    import ReprogramacaoEvento from '../lib/ReprogramacaoEvento.svelte';
    import Selo from '../lib/ui/Selo.svelte';
    import { onMount, tick } from 'svelte';
    import { operationApi } from '../lib/api';
    import { aprisionarFoco } from '../lib/foco';
    import type { ConfigApp } from '../lib/mount';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import ToastStack from '../lib/ToastStack.svelte';
    // Rótulo da visibilidade do aviso no Avisos (mesma regra da Gestão).
    import { rotuloPerfis } from '../lib/publicacao';
    import Paginacao from '../lib/Paginacao.svelte';
    import { rotuloCaixa, rotuloSituacao, type Situacao } from '../lib/fluxo';
    import { contarPerguntas, numerosDasPerguntas } from '../lib/enquetes';
    import DetalheCards from '../lib/detalhe/DetalheCards.svelte';
    import DetalheFluxo from '../lib/detalhe/DetalheFluxo.svelte';
    import AuditoriaLista from '../lib/AuditoriaLista.svelte';
    import type { EtapaFluxo } from '../lib/fluxo';
    import { dataDoCalendario, SEM_DATA, dataCurta as data, dataHora } from '../lib/datas';
    import type { Auditoria, DetalheListaPresenca, ItemChecklistInforme } from '../lib/types';
    import VerFormulario from './VerFormulario.svelte';
    import ChecklistInforme from '../lib/ChecklistInforme.svelte';
    // Análise e arquivamento embutidos: a Caixa abre o drawer da seção
    // correspondente sem sair da página (§1).
    import AnalisesEnquete from '../analises/AnalisesEnquete.svelte';
    import ArquivoEnquete from '../arquivo/ArquivoEnquete.svelte';
    import Alerta from '../lib/ui/Alerta.svelte';
    import PerfilAcesso from '../lib/PerfilAcesso.svelte';
    import { antesDoCabecalho } from '../lib/portal';
    // Card de Alertas: veio do Dashboard do Relatório para a Caixa.
    import AlertasPainel from './AlertasPainel.svelte';
    import { rotuloLegenda } from '../lib/legendas';
    import { Table, TableBodyRow } from 'flowbite-svelte';

    let { config }: { config: ConfigApp } = $props();

    type Caixa = 'entrada' | 'saida';
    type Modalidade = 'enquete' | 'informe' | 'publicacao' | 'lista_presenca' | 'rotina';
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
        /** O usuário tem etapa de análise/arquivamento: é quem abre os drawers do selo. */
        detalheAnalise?: boolean;
        /** Respondente da enquete identificada: o selo Enquete abre só as respostas dele. */
        detalheResposta?: boolean;
        detalheArquivo?: boolean;
        status?: 'pendente' | 'arquivado';
        /**
         * Card de acompanhamento: o usuário encaminhou e só segue o fluxo.
         * Não é tarefa nem resposta — mostra os selos e o Detalhes (§11).
         */
        acompanhamento?: boolean;
        /**
         * O usuário encaminhou o registro e o card da saída é dele: mesmo com
         * Respondida/Tarefa concluída, a linha traz o selo Acompanhamento (§11).
         */
        acompanhando?: boolean;
        /** Informe: modalidade escolhida no encaminhamento, mostrado no lugar do código. */
        informemodalidadetextonome?: string;
        /** Informe: o usuário pode acrescentar uma informação e reenviar o registro (§11). */
        podeReenviarInforme?: boolean;
        /** Informe: quem encaminhou marca a própria coluna da check-list (§11). */
        podeAtualizarChecklist?: boolean;
        /** Informe "Fora do fluxo": o acompanhante preenche os campos que são dele (§11). */
        podePreencherCampos?: boolean;
        /** Formulário com a modalidade de fluxo "Fora do fluxo" (o botão vira Verificar). */
        semfluxo?: boolean;
        /** Informe: informações acrescentadas durante a análise (quantas e quantas do outro lado). */
        informacoes?: number;
        /** Siglas das legendas escolhidas nos campos do informe. */
        legendasiglas?: string[];
        informacoesnovas?: number;
        /** Formulário alterado no Verificar (campos do acompanhante ou check-list) e ainda não visto. */
        novainformacao?: boolean;
        /** Informe: autor, título e data da última informação acrescentada. */
        informacaoautor?: string;
        informacaotitulo?: string;
        informacaodata?: number;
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

    type FiltroModalidade = 'todas' | 'informe' | 'publicacao' | 'lista_presenca' | 'rotina';
    // Status disponíveis em cada caixa: os mesmos selos que a lista desenha.
    type FiltroStatus = 'todos' | 'aberta' | 'aguardando' | 'encerrada' | 'analise' | 'arquivo'
        | 'respondida' | 'concluida' | 'analisada' | 'arquivada' | 'acompanhamento';

    // Avisos (abaixo do cabeçalho da página): posts entregues na caixa do usuário.
    type PublicacaoAvisos = {
        id: number;
        publicacaoid: number;
        title: string;
        name: string;
        modalidadenome: string;
        tiponome: string;
        texto: string;
        valores: Record<string, unknown>;
        /** Perfis que veem o aviso; vazio = todos os perfis. */
        perfis?: string[];
        arquivadaem: number;
    };
    let boletim = $state<PublicacaoAvisos[]>([]);
    // Perfis de acesso do usuário (§15): o card do topo mostra todos eles.
    let perfisAcesso = $derived(
        Array.isArray((config as unknown as { perfisAcesso?: string[] }).perfisAcesso)
            ? ((config as unknown as { perfisAcesso: string[] }).perfisAcesso)
            : [],
    );
    let carregandoAvisos = $state(true);
    // O card mantém o boletim inteiro e o filtro restringe por modalidade de aviso.
    let filtroAvisos = $state('todos');
    // Paginação do card: 5 avisos por página, com a página atual no estado.
    const POR_PAGINA_BOLETIM = 5;
    let paginaAvisos = $state(1);
    let modalidadesDoAvisos = $derived(
        [...new Set(boletim.map((item) => item.modalidadenome).filter(Boolean))].sort(),
    );
    /** Avisos ainda não vistos, pela marca de aviso novo do backend. */
    let novosAvisos = $derived(
        boletim.filter((item) => (item as { novo?: boolean }).novo === true).length,
    );
    let boletimVisivel = $derived(
        filtroAvisos === 'todos' ? boletim : boletim.filter((item) => item.modalidadenome === filtroAvisos),
    );
    let paginasAvisos = $derived(Math.max(1, Math.ceil(boletimVisivel.length / POR_PAGINA_BOLETIM)));
    // A página guardada pode passar do total depois de filtrar ou recarregar: a
    // exibida é sempre válida, sem precisar zerar o estado em cada recarga.
    let paginaAvisosAtual = $derived(Math.min(paginaAvisos, paginasAvisos));
    let boletimPagina = $derived(boletimVisivel.slice(
        (paginaAvisosAtual - 1) * POR_PAGINA_BOLETIM, paginaAvisosAtual * POR_PAGINA_BOLETIM,
    ));

    // Entrada e saída ficam lado a lado, cada uma com a sua lista.
    let itensPorCaixa = $state<Record<Caixa, Item[]>>({ entrada: [], saida: [] });
    /**
     * Caixas da tela: cada uma é uma **caixa de entrada** ou uma **caixa de
     * saída** (cartão em acordeão) com filtros de tipo e de status e página
     * próprios. Começa com uma de cada e o usuário acrescenta outras (ex.: uma
     * entrada só de enquetes e outra só de informes) — todas leem a mesma lista do
     * servidor (`itensPorCaixa`), a caixa extra é só uma vista. Fica sempre ao
     * menos uma de cada.
     */
    interface PainelCaixa {
        id: string;
        /** Coluna em que o card fica (esquerda = entrada, direita = saída). */
        coluna: Caixa;
        /** O que o card mostra: a caixa de entrada ou a de saída (escolha do usuário). */
        cx: Caixa;
        filtro: FiltroModalidade;
        status: FiltroStatus;
        pagina: number;
    }

    const FILTROS_MODALIDADE: FiltroModalidade[] = ['todas', 'informe', 'publicacao', 'lista_presenca', 'rotina'];
    /**
     * Disposição antiga, guardada só no navegador: lida uma vez, como reserva,
     * enquanto o usuário não salvou a disposição no servidor.
     */
    const CHAVE_PAINEIS = 'local_gestaoacademica_caixas_paineis';
    type DisposicaoPainel = { coluna?: Caixa; cx: Caixa; filtro: FiltroModalidade; status: FiltroStatus };
    type Disposicao = { paineis: DisposicaoPainel[]; avisos: string };
    /** Disposição salva no servidor (preferência do usuário), passada pela página. */
    function disposicaoSalvaInicial(): Disposicao | null {
        return (config as unknown as { disposicaoCaixas?: Disposicao | null }).disposicaoCaixas ?? null;
    }
    let proximoPainel = 1;

    function novoPainel(cx: Caixa, filtro: FiltroModalidade = 'todas', status: FiltroStatus = 'todos',
        coluna: Caixa = cx): PainelCaixa {
        return { id: `p${proximoPainel++}`, coluna, cx, filtro, status, pagina: 1 };
    }

    /** Disposição salva: descarta o que não for válido e garante uma caixa de cada. */
    function paineisIniciais(): PainelCaixa[] {
        let salvos: PainelCaixa[] = [];
        try {
            // A disposição salva pelo botão vale primeiro; sem ela, a antiga do navegador.
            const lidos = disposicaoSalvaInicial()?.paineis
                ?? JSON.parse(localStorage.getItem(CHAVE_PAINEIS) ?? '[]');
            if (Array.isArray(lidos)) {
                salvos = lidos
                    .filter((p) => p && (p.cx === 'entrada' || p.cx === 'saida'))
                    .slice(0, 12)
                    .map((p) => novoPainel(
                        p.cx,
                        FILTROS_MODALIDADE.includes(p.filtro) ? p.filtro : 'todas',
                        opcoesStatus[p.cx as Caixa].some((o) => o.valor === p.status) ? p.status : 'todos',
                        // Disposição antiga não tem coluna: o card fica na coluna do que mostra.
                        p.coluna === 'entrada' || p.coluna === 'saida' ? p.coluna : p.cx,
                    ));
            }
        } catch {
            salvos = [];
        }
        for (const cx of ['entrada', 'saida'] as const) {
            if (!salvos.some((p) => p.coluna === cx)) {
                salvos.push(novoPainel(cx));
            }
        }
        return salvos;
    }

    let paineis = $state<PainelCaixa[]>([]);

    /** Disposição atual da tela, no formato que o servidor grava. */
    function disposicaoAtual(): Disposicao {
        return {
            paineis: paineis.map((p) => ({ coluna: p.coluna, cx: p.cx, filtro: p.filtro, status: p.status })),
            avisos: filtroAvisos,
        };
    }

    /**
     * Disposição gravada no servidor (texto, para comparar). Começa na que a
     * página trouxe; sem nada salvo, na disposição inicial da tela — assim o
     * aviso de "não salva" só aparece depois que o usuário mexe em algo.
     */
    let disposicaoGravada = $state('');
    let salvandoDisposicao = $state(false);
    let confirmarDisposicao = $state(false);
    let alteracoesNaoSalvas = $derived(disposicaoGravada !== '' && JSON.stringify(disposicaoAtual()) !== disposicaoGravada);

    /** Grava a disposição (quantidade de caixas e filtros) na preferência do usuário. */
    async function salvarDisposicao(): Promise<void> {
        salvandoDisposicao = true;
        const r = await operationApi<{ disposicao: Disposicao }>(
            config.apiUrl, config.sesskey, 'caixa_disposicao_salvar', disposicaoAtual());
        salvandoDisposicao = false;
        if (!r.ok) {
            toasts?.mostrar('error', r.error);
            return;
        }
        disposicaoGravada = JSON.stringify(r.disposicao);
        // A reserva do navegador sai: daqui em diante vale a disposição do servidor.
        try {
            localStorage.removeItem(CHAVE_PAINEIS);
        } catch {
            // Sem armazenamento: nada a limpar.
        }
        toasts?.mostrar('success', 'Disposição das caixas salva. Ela será usada sempre que você abrir a Caixa.');
    }

    /** Cards que mostram uma caixa, na ordem em que foram criados. */
    function paineisDa(cx: Caixa): PainelCaixa[] {
        return paineis.filter((p) => p.cx === cx);
    }

    /** Cards de uma coluna da tela, na ordem em que foram criados. */
    function paineisDaColuna(coluna: Caixa): PainelCaixa[] {
        return paineis.filter((p) => p.coluna === coluna);
    }

    /**
     * Troca o que o card mostra (entrada ⇄ saída). O card fica na mesma coluna;
     * o status que não existe na outra caixa volta a "Todos" e a página à primeira.
     */
    function trocarCaixaDoPainel(p: PainelCaixa, cx: Caixa): void {
        p.cx = cx;
        if (!opcoesStatus[cx].some((o) => o.valor === p.status)) {
            p.status = 'todos';
        }
        p.pagina = 1;
    }

    /** "Caixa de entrada", "Caixa de entrada 2"... pela ordem do painel na caixa. */
    function rotuloPainel(p: PainelCaixa): string {
        const indice = paineisDa(p.cx).indexOf(p);
        return indice > 0 ? `${rotuloCaixa(p.cx)} ${indice + 1}` : rotuloCaixa(p.cx);
    }

    /** Itens do painel depois dos filtros de tipo e de status (a lista e a contagem). */
    function visiveisDoPainel(p: PainelCaixa): Item[] {
        return itensPorCaixa[p.cx].filter((item) =>
            pertenceAoFiltro(item, p.filtro) && correspondeStatus(item, p.cx, p.status));
    }

    let botoesAdicionar: Record<Caixa, HTMLButtonElement | null> = { entrada: null, saida: null };

    async function adicionarPainel(cx: Caixa): Promise<void> {
        // O card novo nasce na coluna do botão, mostrando a caixa dela; o
        // seletor "Mostrar" troca depois.
        const painel = novoPainel(cx);
        paineis.push(painel);
        await tick();
        // O foco vai para o primeiro filtro da caixa nova, que já nasce aberta.
        document.getElementById(`gs-cx-${painel.id}-corpo`)?.querySelector<HTMLElement>('select')?.focus();
    }

    /** Remove o painel (é só uma vista: nada é apagado) e devolve o foco ao Adicionar. */
    async function removerPainel(p: PainelCaixa): Promise<void> {
        if (paineisDaColuna(p.coluna).length <= 1) {
            return;
        }
        paineis = paineis.filter((outro) => outro.id !== p.id);
        await tick();
        botoesAdicionar[p.coluna]?.focus();
    }

    const opcoesStatus: Record<Caixa, { valor: FiltroStatus; rotulo: string }[]> = {
        entrada: [
            { valor: 'todos', rotulo: 'Todos' },
            { valor: 'aberta', rotulo: 'Para responder' },
            { valor: 'aguardando', rotulo: 'Aguardando abertura' },
            { valor: 'encerrada', rotulo: 'Encerrada' },
            { valor: 'analise', rotulo: 'Aguardando análise' },
            { valor: 'arquivo', rotulo: 'Para arquivo' },
            // Fora do fluxo: o acompanhante segue o registro na entrada até o arquivamento (§11).
            { valor: 'acompanhamento', rotulo: 'Acompanhamento' },
        ],
        saida: [
            { valor: 'todos', rotulo: 'Todos' },
            { valor: 'respondida', rotulo: 'Respondida' },
            { valor: 'concluida', rotulo: 'Tarefa concluída' },
            { valor: 'analise', rotulo: 'Em análise' },
            { valor: 'analisada', rotulo: 'Analisada' },
            { valor: 'arquivada', rotulo: 'Arquivada' },
            { valor: 'acompanhamento', rotulo: 'Acompanhamento' },
        ],
    };
    // Depois de `opcoesStatus`, que a leitura da disposição salva usa para validar o status.
    paineis = paineisIniciais();
    filtroAvisos = disposicaoSalvaInicial()?.avisos || 'todos';
    disposicaoGravada = JSON.stringify(disposicaoAtual());
    // Paginação própria de cada caixa: 5 itens por página, com a página guardada
    // no estado e sempre limitada ao total (filtrar ou recarregar não estoura).
    const POR_PAGINA_CAIXA = 5;
    /** Total de páginas da lista (mínimo 1, para o estado vazio não zerar). */
    function paginasDaCaixa(itens: Item[]): number {
        return Math.max(1, Math.ceil(itens.length / POR_PAGINA_CAIXA));
    }

    /** Página exibida: a guardada no painel, limitada ao total atual. */
    function paginaAtualDoPainel(p: PainelCaixa, itens: Item[]): number {
        return Math.min(p.pagina, paginasDaCaixa(itens));
    }

    /** Itens da página atual do painel. */
    function itensDaPagina(p: PainelCaixa, itens: Item[]): Item[] {
        const pagina = paginaAtualDoPainel(p, itens);
        return itens.slice((pagina - 1) * POR_PAGINA_CAIXA, pagina * POR_PAGINA_CAIXA);
    }

    let carregando = $state(true);
    // Detalhes (histórico do fluxo) só para a gestão (§12): `view` sem `manage`
    // não abre o histórico da linha.

    /**
     * Autorizações (§15): botão liberado para o perfil do usuário, definido no
     * atalho Autorizações da Gestão. Sem a lista na configuração, tudo fica
     * liberado (mesmo padrão do servidor).
     */
    function podeBotao(chave: string): boolean {
        const liberados = (config as unknown as { autorizacoes?: { chaves?: string[] } })
            .autorizacoes?.chaves;
        if (!Array.isArray(liberados)) {
            return true;
        }
        return liberados.map(String).includes(chave);
    }
    // Avisos e erros de ação vão para o ToastStack único (AGENTS.md §7).
    let toasts: ReturnType<typeof ToastStack> | undefined = $state();

    // Enquete aberta para resposta: os dados vêm do servidor, sempre pela caixa do usuário.
    let enquete = $state<Enquete | null>(null);
    // Lista de presença aberta no painel: detalhe próprio e motivos dos ausentes.
    let listaPresenca = $state<DetalheListaPresenca | null>(null);
    // Parecer do docente designado: a etapa dele só assina — não altera presença
    // nem motivo — e o parecer é opcional.
    let parecerDocente = $state('');
    // Parecer da ciência: gravado antes de encaminhar e reeditável (`parecer_salvar`).
    let parecerSalvoEm = $state(0);
    let parecerSalvoTexto = $state('');
    let salvandoParecer = $state(false);
    let confirmandoParecer = $state(false);
    let somenteAusentes = $state(false);
    let perguntas = $state<Pergunta[]>([]);
    // Um conjunto de respostas por avaliado (formulário com avaliados); sem
    // avaliados há um conjunto só. `alvo` é o avaliado da tela.
    let conjuntos = $state<string[][]>([]);
    let avaliados = $state<{ id: number; nome: string }[]>([]);
    let alvo = $state(0);
    const totalAlvos = $derived(Math.max(1, avaliados.length));
    let paginaResposta = $state(1);
    // A modalidade pode ter páginas: o modal responde uma por vez, com Voltar/Próximo.
    const paginasResposta = $derived(
        perguntas.length ? Math.max(...perguntas.map((p) => Number(p.pagina ?? 1))) : 1,
    );
    // O rótulo é texto de apoio: não entra na numeração das perguntas do modal.
    const numerosPerguntas = $derived(numerosDasPerguntas(perguntas));
    // Fim do questionário: última página do último avaliado.
    const ultimaPaginaResposta = $derived(paginaResposta >= paginasResposta && alvo >= totalAlvos - 1);

    /** Avança uma página; depois da última, passa ao próximo avaliado. */
    function proximoPasso(): void {
        if (paginaResposta < paginasResposta) {
            paginaResposta += 1;
        } else if (alvo < totalAlvos - 1) {
            alvo += 1;
            paginaResposta = 1;
        }
    }

    /** Volta uma página; antes da primeira, volta à última do avaliado anterior. */
    function passoAnterior(): void {
        if (paginaResposta > 1) {
            paginaResposta -= 1;
        } else if (alvo > 0) {
            alvo -= 1;
            paginaResposta = paginasResposta;
        }
    }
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
    /**
     * Formulário aberto no diálogo **Ver formulário** (§11): um botão e um modal
     * só, com os campos do acompanhante, a check-list em tabela e a troca de
     * informações entre o analista e o remetente.
     */
    let verFormularioAlvo = $state<Item | null>(null);
    // O gatilho recebe o foco de volta ao fechar (§17).
    let verFormularioGatilho: HTMLElement | null = null;

    /**
     * Abrir o formulário (Analisar ou Verificar) é a leitura do que é novo: o selo
     * "Nova informação" some na hora, em todas as caixas, sem esperar o
     * recarregamento (o servidor marca a leitura ao abrir o modal, §11).
     */
    function marcarNovidadesLidas(enqueteid: number): void {
        const limpar = (lista: Item[]): Item[] => lista.map((linha) => (linha.enqueteid === enqueteid
            ? { ...linha, novainformacao: false, informacoesnovas: 0 }
            : linha));
        itensPorCaixa = { entrada: limpar(itensPorCaixa.entrada), saida: limpar(itensPorCaixa.saida) };
    }

    function abrirVerFormulario(item: Item, evento: MouseEvent): void {
        marcarNovidadesLidas(item.enqueteid);
        verFormularioGatilho = evento.currentTarget as HTMLElement;
        verFormularioAlvo = item;
    }

    async function fecharVerFormulario(): Promise<void> {
        verFormularioAlvo = null;
        await tick();
        if (verFormularioGatilho?.isConnected) {
            verFormularioGatilho.focus();
        }
        verFormularioGatilho = null;
        await carregar(true);
    }
    let analiseAlvo = $state<{
        modo: Modalidade;
        enqueteid: number;
        /** Seção do app embutido: o selo Analisada abre a lista em Analisadas. */
        secao: 'analise' | 'analisadas';
    } | null>(null);
    let arquivoAlvo = $state<Modalidade | null>(null);
    /** Registro da linha: o informe abre direto a confirmação do arquivamento. */
    let arquivoRegistro = $state(0);
    let analiseGatilho: HTMLElement | null = null;
    let arquivoGatilho: HTMLElement | null = null;

    /**
     * Abre o drawer da Análise no registro da linha. O selo "Analisada" da saída
     * abre na seção **Analisadas**; o botão **Analisar** abre em **Em análise**.
     */
    function abrirAnalise(evento: MouseEvent, item: Item, secao: 'analise' | 'analisadas' = 'analise'): void {
        if (item.modalidade === 'informe') {
            marcarNovidadesLidas(item.enqueteid);
        }
        analiseGatilho = evento.currentTarget as HTMLElement;
        analiseAlvo = {
            modo: item.modalidade ?? 'enquete',
            enqueteid: item.enqueteid,
            secao,
        };
    }

    /**
     * Modalidades em que, na saída, o selo da própria modalidade abre a análise
     * (o selo Analisada vira só texto nelas): todas — formulário, aviso, diário de
     * rotina, lista de presença e enquete. Linha sem `modalidade` é enquete.
     */
    const SELO_MODALIDADE_ABRE_ANALISE = ['informe', 'publicacao', 'rotina', 'lista_presenca', 'enquete'];


    /** O selo da modalidade (Formulário/Aviso/Diário de rotina) abre a análise já concluída da saída. */
    function seloModalidadeAbreAnalise(cx: Caixa, item: Item): boolean {
        return cx === 'saida' && SELO_MODALIDADE_ABRE_ANALISE.includes(item.modalidade ?? 'enquete')
            && Boolean(item.arquivamento) && item.detalheAnalise === true;
    }

    /**
     * Formulário **fora do fluxo** na saída do acompanhante (já analisado): o selo
     * Formulário abre o modal **Verificar** — os campos, a check-list e os reenvios
     * do registro que ele segue (§11), no lugar da análise.
     */
    function seloFormularioAbreVerificar(cx: Caixa, item: Item): boolean {
        return cx === 'saida' && item.modalidade === 'informe' && Boolean(item.acompanhamento)
            && Boolean(item.semfluxo);
    }

    /**
     * Rótulo do botão e do modal: **Verificar** para o acompanhante fora do fluxo e
     * para quem encaminhou (o card de acompanhamento, que só abre o modal na
     * entrada, em análise); **Ver formulário** para os demais.
     */
    function rotuloVerFormulario(item: Item): string {
        return item.semfluxo || (item.modalidade === 'informe' && item.acompanhamento) ? 'Verificar' : 'Ver formulário';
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
        arquivoRegistro = item.enqueteid;
    }

    /** Fechar o arquivo desmonta o app embutido e devolve o foco ao botão. */
    function fecharArquivo(): void {
        arquivoAlvo = null;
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
     * Carrega o boletim: avisos que passaram por todas as etapas e foram
     * arquivadas. É leitura para qualquer usuário logado, como a Caixa.
     */
    async function carregarAvisos(): Promise<void> {
        carregandoAvisos = true;
        const r = await operationApi<{ publicacoes: PublicacaoAvisos[] }>(
            config.apiUrl, config.sesskey, 'boletim_listar', { limite: 30 });
        carregandoAvisos = false;
        if (r.ok) {
            boletim = r.publicacoes;
            // O filtro salvo é o nome de uma modalidade: se ela não está mais no
            // boletim, o card volta a mostrar todas (o select não teria a opção).
            if (filtroAvisos !== 'todos' && !boletim.some((item) => item.modalidadenome === filtroAvisos)) {
                filtroAvisos = 'todos';
            }
            // A lista já foi exibida: os avisos contam como vistos a partir de
            // agora e o selo some na próxima carga do card.
            if (r.publicacoes.some((item) => (item as { novo?: boolean }).novo === true)) {
                void operationApi(config.apiUrl, config.sesskey, 'boletim_marcar_vistos', {});
            }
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


    /** Entidade da trilha de auditoria (§10) por modalidade do registro. */
    const ENTIDADE_AUDITORIA: Record<string, string> = {
        enquete: 'enquete', informe: 'informe', publicacao: 'publicacao',
        lista_presenca: 'lista_presenca', rotina: 'rotina',
    };
    let historico = $state<Historico | null>(null);
    /**
     * O detalhe da Caixa é o MESMO `DetalheFluxo` da Análise, do Arquivo e do
     * Relatório (§12): o histórico do fluxo entra no contrato daquele componente.
     */
    let detalheHistorico = $derived(historico ? {
        enquete: {
            id: historico.enquete.id,
            name: historico.enquete.name,
            title: historico.enquete.title,
            modalidade: historico.enquete.modalidade,
            datainicio: historico.enquete.datainicio,
            datafim: historico.enquete.datafim,
            anonima: historico.enquete.anonima,
            respondida: historico.enquete.respondida,
            situacao: historico.enquete.situacao,
            timecreated: historico.enquete.timecreated,
            criadopor: historico.enquete.criadopor,
        },
        etapas: historico.etapas,
        etapaatual: historico.etapaatual,
        pareceres: [],
        checklist: historico.checklist ?? [],
        arquivo: historico.arquivo ?? null,
    } : null);
    let carregandoHistorico = $state(false);
    /** Trilha de auditoria do registro: `null` quando a leitura não é permitida. */
    let auditoriaDetalhe = $state<Auditoria[] | null>(null);
    let painelHistorico: HTMLElement | null = $state(null);
    // Botão "Detalhes" que abriu o histórico: recebe o foco de volta ao fechar (§17).
    let historicoGatilho: HTMLElement | null = null;

    /** Abre o detalhe da enquete com o histórico de movimentações do usuário. */
    async function verDetalhes(item: Item, evento: MouseEvent): Promise<void> {
        historicoGatilho = evento.currentTarget as HTMLElement;
        carregandoHistorico = true;
        historico = null;
        auditoriaDetalhe = null;
        const r = await operationApi<Historico>(config.apiUrl, config.sesskey, 'caixa_historico', { enqueteid: item.enqueteid });
        if (r.ok) {
            historico = r;
            // Trilha de auditoria (§10): a leitura pede `view`; sem ela o bloco fica oculto.
            const trilha = await operationApi<{ registros: Auditoria[] }>(config.apiUrl, config.sesskey,
                'auditoria_listar', {
                    entidade: ENTIDADE_AUDITORIA[r.enquete.modalidade ?? 'enquete'],
                    itemid: r.enquete.id,
                });
            // Sem `view` a leitura é recusada: a seção fica oculta (null), em vez de
            // dizer que não há registro.
            auditoriaDetalhe = trilha.ok ? trilha.registros : null;
        } else {
            toasts?.mostrar('error', r.error);
        }
        carregandoHistorico = false;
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
        void carregarAvisos();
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
            parecerDocente = r.registro.parecer_atual?.parecer ?? '';
            parecerSalvoTexto = parecerDocente;
            parecerSalvoEm = r.registro.parecer_atual?.timemodified ?? 0;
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
            conjuntos = [];
            avaliados = [];
            await tick();
            abrirDialogo();
            return;
        }
        const r = await operationApi<{ enquete: Enquete; perguntas: Pergunta[]; avaliados?: { id: number; nome: string }[] }>(
            config.apiUrl, config.sesskey, 'caixa_obter', { enqueteid: item.enqueteid },
        );
        carregandoEnquete = false;
        if (!r.ok) {
            toasts?.mostrar('error', r.error);
            return;
        }
        enquete = r.enquete;
        perguntas = r.perguntas;
        avaliados = r.avaliados ?? [];
        conjuntos = Array.from({ length: Math.max(1, avaliados.length) }, () => perguntas.map(() => ''));
        alvo = 0;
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
        conjuntos = [];
        avaliados = [];
        alvo = 0;
        listaPresenca = null;
        parecerDocente = '';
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
        // Rótulo é texto de apoio: aparece na enquete e não pede resposta. Com
        // avaliados, todos os conjuntos precisam estar completos.
        const pendente = listaPresenca ? -1 : conjuntos.findIndex((conjunto) =>
            conjunto.some((valor, i) => perguntas[i]?.tipo !== 'rotulo' && valor.trim() === ''));
        if (pendente >= 0) {
            if (avaliados.length > 0) {
                // Leva ao avaliado que ainda tem pergunta em branco.
                alvo = pendente;
                paginaResposta = 1;
                erroEnquete = `Responda todas as perguntas sobre ${avaliados[pendente].nome} antes de enviar.`;
                return;
            }
            erroEnquete = 'Responda todas as perguntas antes de enviar.';
            return;
        }
        confirmacaoAberta = true;
    }

    /** Grava o parecer da ciência sem encaminhar a lista; pode ser reeditado depois. */
    async function salvarParecerDocente(): Promise<void> {
        confirmandoParecer = false;
        if (!enquete || parecerDocente.trim() === '') return;
        erroEnquete = '';
        salvandoParecer = true;
        const r = await operationApi(config.apiUrl, config.sesskey, 'parecer_salvar', {
            enqueteid: enquete.id,
            parecer: parecerDocente,
        });
        salvandoParecer = false;
        if (!r.ok) {
            erroEnquete = r.error;
            return;
        }
        parecerSalvoTexto = parecerDocente.trim();
        parecerSalvoEm = Math.floor(Date.now() / 1000);
        toasts?.mostrar('success', 'Parecer salvo. Você pode editá-lo antes de encaminhar.');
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
                parecer: parecerDocente,
            })
            : await operationApi(config.apiUrl, config.sesskey, 'caixa_responder', {
                enqueteid: enquete.id,
                // Com avaliados, um conjunto por avaliado; sem eles, um só.
                ...(avaliados.length > 0
                    ? { avaliacoes: avaliados.map((avaliado, k) => ({ avaliadoid: avaliado.id, respostas: conjuntos[k] })) }
                    : { respostas: conjuntos[0] ?? [] }),
            });
        enviando = false;
        if (!r.ok) {
            erroEnquete = r.error;
            return;
        }
        fechar();
        toasts?.mostrar('success', eraListaPresenca
            ? 'Parecer registrado e lista encaminhada.'
            : 'Resposta enviada.');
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
        // O acompanhamento do envio não entra na fila de resposta nem de tarefa.
        if (item.acompanhamento) return 'acompanhamento';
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
        if (filtro === 'acompanhamento') return Boolean(item.acompanhamento || item.acompanhando);
        if (filtro === 'arquivada') return arquivada;
        // Selos são cumulativos: "Analisada" continua no item depois do
        // arquivamento, então o filtro também continua casando com ele (§11).
        if (filtro === 'analisada') return Boolean(item.arquivamento);
        if (filtro === 'respondida') return Boolean(item.respondida);
        if (filtro === 'concluida') return Boolean(item.concluida);
        // "Em análise": o fluxo ainda não chegou ao arquivamento. Vale também para o
        // card de acompanhamento, que desenha o mesmo selo "Em análise" — antes ele
        // ficava de fora e o filtro não casava com o selo da própria linha (§11).
        return !item.arquivamento && !arquivada;
    }

    /** Texto do vazio da caixa, distinguindo lista sem itens de filtro sem resultado. */
    function textoVazioCaixa(_cx: Caixa, total: number): string {
        if (total > 0) return 'Nenhum registro com os filtros selecionados.';
        // Entrada e saída usam o mesmo texto: a caixa reúne todas as modalidades.
        return 'Caixa vazia';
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
            // Título do aviso (o código Aviso_), e não o nome da modalidade;
            // sem o código (registro antigo), o nome gravado continua valendo.
            return item.title || item.name;
        }
        return item.name;
    }

    // Alertas do Dashboard: a Caixa os mostra para quem tem acesso à leitura do
    // `dashboard_resumo` (`config.podeAlertas`, calculado no PHP).
    type AlertaPainel = {
        chave: string;
        nivel: 'alto' | 'medio' | 'baixo';
        valor: number;
        referencia?: string;
        taxa?: number;
        dias?: number;
        percentual?: number;
    };
    /** Discente abaixo (ou até 5 pontos acima) da regra de frequência da unidade. */
    type AlertaFrequencia = {
        userid: number;
        usuario: string;
        unidadeid: number;
        unidade: string;
        percentual: number;
        presencas: number;
        total: number;
        referencia: number;
    };

    /** `null` enquanto não carregou: sem isso o card pisca “Nenhum alerta”. */
    let alertas = $state<AlertaPainel[] | null>(null);
    let alertasFrequencia = $state<AlertaFrequencia[]>([]);

    /** Carrega os alertas do painel; sem acesso ao Dashboard a chamada não é feita. */
    async function carregarAlertas(): Promise<void> {
        if (!config.podeAlertas) {
            return;
        }
        // O resumo do Dashboard só traz a contagem da frequência: a lista com nome,
        // curso, turma e subturma vem da ação própria `alertas_frequencia_listar`.
        const [r, f] = await Promise.all([
            operationApi<{ alertas: AlertaPainel[] }>(config.apiUrl, config.sesskey, 'dashboard_resumo', { dias: 30 }),
            operationApi<{ alertas: AlertaFrequencia[] }>(config.apiUrl, config.sesskey, 'alertas_frequencia_listar'),
        ]);
        alertas = r.ok ? r.alertas : [];
        alertasFrequencia = f.ok ? (f.alertas ?? []) : [];
    }

    /**
     * Selos reativos da Caixa (§11): a cada 30s, com a aba visível, e ao voltar
     * para a aba, a Caixa relê a entrada e a saída e troca os cards de **todas as
     * modalidades** (enquete, formulário, aviso, lista de presença e diários) pela
     * versão do servidor — selos do fluxo (Aguardando análise, Analisada, Para
     * arquivo, Arquivada, Acompanhamento/Finalizada), botões liberados pela etapa
     * e o selo "Nova informação". Assim, quando outro usuário conclui a análise ou
     * o arquivamento, o card muda sem recarregar a página. Antes só os cards de
     * formulário eram trocados, e o card de aviso da saída ficava parado no estado
     * antigo. O card que saiu da caixa sai da lista e o que chegou (a etapa nova de
     * quem arquiva, o acompanhamento que passou para a saída) entra; a página e os
     * filtros ficam como estão. A leitura é a mesma
     * `caixa_listar` (mesma autorização). Com um modal aberto
     * (Analisar/Verificar/Arquivar) a consulta espera: o servidor marca a leitura
     * ao abrir, e o selo não deve voltar enquanto o usuário lê.
     */
    const INTERVALO_NOVIDADES_MS = 30000;
    let consultandoNovidades = false;

    /** Mesma chave do `#each` da lista: o card de acompanhamento e o de arquivo são linhas próprias. */
    function chaveItem(item: Item): string {
        return item.acompanhamento ? `ac-${item.enqueteid}`
            : item.arquivamento ? `arq-${item.enqueteid}` : `id-${item.id}`;
    }

    /**
     * Troca os cards da caixa pelos do servidor mantendo a posição dos que já
     * estavam na tela: o que saiu do servidor sai da lista e o card novo entra na
     * posição do servidor (a lista vem ordenada por data).
     */
    function mesclarItens(locais: Item[], servidor: Item[]): Item[] {
        const doServidor = new Map(servidor.map((item) => [chaveItem(item), item]));
        const resultado = locais
            .filter((item) => doServidor.has(chaveItem(item)))
            .map((item) => doServidor.get(chaveItem(item)) ?? item);
        const presentes = new Set(resultado.map(chaveItem));
        servidor.forEach((item, indice) => {
            if (!presentes.has(chaveItem(item))) {
                resultado.splice(Math.min(indice, resultado.length), 0, item);
            }
        });
        return resultado;
    }

    async function atualizarNovidades(): Promise<void> {
        if (consultandoNovidades || document.visibilityState !== 'visible'
            || verFormularioAlvo || analiseAlvo || arquivoAlvo) {
            return;
        }
        consultandoNovidades = true;
        const [entrada, saida] = await Promise.all([
            operationApi<{ enquetes: Item[] }>(config.apiUrl, config.sesskey, 'caixa_listar', { caixa: 'entrada' }),
            operationApi<{ enquetes: Item[] }>(config.apiUrl, config.sesskey, 'caixa_listar', { caixa: 'saida' }),
        ]);
        consultandoNovidades = false;
        // Um modal pode ter aberto enquanto a consulta corria: não trocar o card sob ele.
        if (verFormularioAlvo || analiseAlvo || arquivoAlvo) {
            return;
        }
        itensPorCaixa = {
            entrada: entrada.ok ? mesclarItens(itensPorCaixa.entrada, entrada.enquetes) : itensPorCaixa.entrada,
            saida: saida.ok ? mesclarItens(itensPorCaixa.saida, saida.enquetes) : itensPorCaixa.saida,
        };
    }

    onMount(() => {
        void Promise.all([carregar(), carregarAvisos(), carregarAlertas()]);
        const temporizador = window.setInterval(() => void atualizarNovidades(), INTERVALO_NOVIDADES_MS);
        const aoVoltar = (): void => {
            if (document.visibilityState === 'visible') {
                void atualizarNovidades();
            }
        };
        document.addEventListener('visibilitychange', aoVoltar);
        return () => {
            window.clearInterval(temporizador);
            document.removeEventListener('visibilitychange', aoVoltar);
        };
    });
</script>

<!-- Ícones dos selos (Lucide): cada selo é um badge do daisyUI com ícone + texto. -->
{#snippet iconeSelo(nome: 'relogio' | 'check' | 'arquivo' | 'lista' | 'rotina' | 'enquete' | 'informe' | 'publicacao' | 'bloqueado')}
    {#if nome === 'relogio'}
        <ClockOutline />
    {:else if nome === 'check'}
        <CheckOutline />
    {:else if nome === 'arquivo'}
        <ArchiveOutline />
    {:else if nome === 'lista'}
        <ClipboardCheckOutline />
    {:else if nome === 'rotina'}
        <BookOutline />
    {:else if nome === 'informe'}
        <FileLinesOutline />
    {:else if nome === 'enquete'}
        <ClipboardListOutline />
    {:else if nome === 'publicacao'}
        <BullhornOutline />
    {:else}
        <LockOutline />
    {/if}
{/snippet}

<svelte:window onkeydown={aoTeclar} />

<div class="gs-caixas">
    <!-- Perfil de acesso acima do cabeçalho "Caixas" (impresso pelo PHP). -->
    <div class="gs-perfil-topo" use:antesDoCabecalho>
        <PerfilAcesso perfis={perfisAcesso} />
    </div>
    <!-- Avisos e Alertas lado a lado, logo abaixo do cabeçalho da página: o Avisos
         (avisos arquivados) à esquerda e o Alertas (vindo do Dashboard, só com
         `podeAlertas`) à direita. Sem Alertas, o Avisos ocupa a linha inteira; em
         tela estreita os dois empilham. -->
    <div class="gs-topo-cards" class:gs-topo-cards-duplo={config.podeAlertas && alertas}>
    <section class="sys-cartao gs-boletim" aria-labelledby="gs-boletim-titulo">
        <!-- Acordeão: o título (com a contagem de novos) é o resumo e o conteúdo
             abre/fecha no próprio card, sem tirar o Avisos do topo da Caixa. -->
        <details class="gs-boletim-acordeao">
            <summary class="sys-cartao-corpo gs-boletim-resumo">
                <h2 id="gs-boletim-titulo" class="sys-cartao-titulo">
                    Avisos
                    {#if novosAvisos > 0}
                        <Selo tom="info" tamanho="sm">
                            {novosAvisos} novo{novosAvisos > 1 ? 's' : ''}
                        </Selo>
                    {/if}
                </h2>
            </summary>
            <div class="sys-cartao-corpo gs-boletim-corpo">
            <!-- O texto de apoio do card saiu e o Exportar CSV do boletim foi
                 removido: o card mostra os avisos e o filtro por modalidade. -->
            {#if boletim.length > 0}
                <div class="gs-boletim-controles">
                    <label class="sys-label" for="gs-boletim-modalidade">Modalidade</label>
                    <select id="gs-boletim-modalidade" class="sys-selecao sys-selecao-sm" value={filtroAvisos}
                        onchange={(evento) => {
                            filtroAvisos = (evento.currentTarget as HTMLSelectElement).value;
                            // Filtrar volta à primeira página: a página guardada podia não existir.
                            paginaAvisos = 1;
                        }}>
                        <option value="todos">Todas as modalidades</option>
                        {#each modalidadesDoAvisos as modalidade (modalidade)}
                            <option value={modalidade}>{modalidade}</option>
                        {/each}
                    </select>
                </div>
            {/if}
            {#if carregandoAvisos}
                <p class="sys-muted" role="status" aria-busy="true">Carregando o boletim…</p>
            {:else if boletim.length === 0}
                <p class="sys-vazio">Nenhum aviso</p>
            {:else if boletimVisivel.length === 0}
                <p class="sys-vazio">Nenhumo aviso para esta modalidade.</p>
            {:else}
                <ul class="gs-boletim-lista" aria-label="Avisos">
                    {#each boletimPagina as item (item.id)}
                        <li class="gs-boletim-item">
                            <div class="gs-boletim-topo">
                                <strong>{item.title || item.name}</strong>
                                {#if (item as { novo?: boolean }).novo}
                                    <Selo tom="info" tamanho="sm">Novo</Selo>
                                {/if}
                                <Selo tom="neutro" tamanho="sm">{rotuloPerfis(item.perfis)}</Selo>
                            </div>
                            <p class="gs-boletim-texto">{item.texto}</p>
                            <p class="gs-boletim-data">Publicado em {dataHora(item.arquivadaem)}</p>
                        </li>
                    {/each}
                </ul>

                <Paginacao pagina={paginaAvisosAtual} paginas={paginasAvisos} rotulo="avisos"
                    aoMudar={(nova) => (paginaAvisos = nova)} />
            {/if}
            </div>
        </details>
    </section>
    {#if config.podeAlertas && alertas}
        <AlertasPainel {alertas} frequencias={alertasFrequencia} />
    {/if}
    </div>

    <!-- Corpo de uma caixa (filtros, lista e paginação): o mesmo na entrada,
         dentro do painel arrastável, e na saída, no cartão em acordeão. -->
    {#snippet corpoCaixa(painel: PainelCaixa)}
    {@const cx = painel.cx}
    {@const itens = itensPorCaixa[cx]}
    {@const visiveis = visiveisDoPainel(painel)}
            <div class="gs-filtros">
                <!-- O usuário escolhe se o card mostra a caixa de entrada ou a de saída;
                     é só a vista (nada é gravado até Salvar disposição). -->
                <label class="gs-filtro">
                    <span>Mostrar</span>
                    <select class="sys-selecao sys-selecao-sm" value={painel.cx}
                        onchange={(e) => trocarCaixaDoPainel(painel, e.currentTarget.value as Caixa)}
                        aria-label={`Escolher a caixa mostrada em ${rotuloPainel(painel)}`}>
                        <option value="entrada">Caixa de entrada</option>
                        <option value="saida">Caixa de saída</option>
                    </select>
                </label>
                <label class="gs-filtro">
                    <span>Tipo</span>
                    <select class="sys-selecao sys-selecao-sm" bind:value={painel.filtro}
                        onchange={() => (painel.pagina = 1)}
                        aria-label={`Filtrar ${rotuloPainel(painel)} por tipo`}>
                        <option value="todas">Enquetes, formulários, avisos e listas</option>
                        <option value="informe">Formulários</option>
                        <option value="publicacao">Avisos</option>
                        <option value="lista_presenca">Listas de presença</option>
                        <option value="rotina">Diários de rotina</option>
                    </select>
                </label>
                <label class="gs-filtro">
                    <span>Status</span>
                    <select class="sys-selecao sys-selecao-sm" bind:value={painel.status}
                        onchange={() => (painel.pagina = 1)}
                        aria-label={`Filtrar ${rotuloPainel(painel)} por status`}>
                        {#each opcoesStatus[cx] as opcao (opcao.valor)}
                            <option value={opcao.valor}>{opcao.rotulo}</option>
                        {/each}
                    </select>
                </label>
            </div>
    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else if visiveis.length === 0}
        <p class="sys-vazio">{textoVazioCaixa(cx, itens.length)}</p>
    {:else}
        <ul class="gs-lista-caixa" aria-label={rotuloPainel(painel)}>
            {#each itensDaPagina(painel, visiveis) as item (item.acompanhamento
                ? `ac-${item.enqueteid}`
                : item.arquivamento ? `arq-${item.enqueteid}` : item.id)}
                <li class="gs-item">
                    <div class="gs-item-texto">
                        <strong>{tituloRegistro(item)}</strong>
                        <!-- O Título identifica a linha em todas as modalidades. O selo
                             diz a modalidade; a lista de presença e o aviso mostram a
                             descrição quando houver. O período de resposta fica no modal de
                             resposta e no histórico. -->
                        {#if item.modalidade === 'rotina'}
                            {#if seloModalidadeAbreAnalise(cx, item)}
                                <!-- Diário de rotina analisado na saída: o selo da modalidade
                                     abre o modal da análise (o mesmo que o selo Analisada abria). -->
                                <Selo como="button" tom="info" classe="gs-selo gs-selo-acao gs-selo-contorno"
                                    onclick={(evento) => abrirAnalise(evento, item, 'analisadas')}
                                    rotulo={`Diário de rotina: abrir a análise de ${tituloRegistro(item)}`}>{@render iconeSelo('rotina')}Diário de rotina</Selo>
                            {:else}
                                <Selo tom="info" classe={cx === 'saida' ? 'gs-selo gs-selo-contorno' : 'gs-selo'}>{@render iconeSelo('rotina')}Diário de rotina</Selo>
                            {/if}
                        {:else if item.modalidade === 'lista_presenca'}
                            {#if seloModalidadeAbreAnalise(cx, item)}
                                <!-- Lista de presença analisada na saída: o selo da modalidade
                                     abre o modal da análise (o mesmo que o selo Analisada abria). -->
                                <Selo como="button" tom="info" classe="gs-selo gs-selo-acao gs-selo-contorno"
                                    onclick={(evento) => abrirAnalise(evento, item, 'analisadas')}
                                    rotulo={`Lista de presença: abrir a análise de ${tituloRegistro(item)}`}>{@render iconeSelo('lista')}Lista de presença</Selo>
                            {:else}
                                <Selo tom="info" classe={cx === 'saida' ? 'gs-selo gs-selo-contorno' : 'gs-selo'}>{@render iconeSelo('lista')}Lista de presença</Selo>
                            {/if}
                        {:else if item.modalidade === 'informe'}
                            {#if seloFormularioAbreVerificar(cx, item)}
                                <!-- Acompanhante fora do fluxo, na saída: o selo abre o Verificar. -->
                                <Selo como="button" tom="info" classe="gs-selo gs-selo-acao gs-selo-contorno"
                                    onclick={(evento) => abrirVerFormulario(item, evento)}
                                    rotulo={`Formulário: verificar ${tituloRegistro(item)}`}>{@render iconeSelo('informe')}Formulário</Selo>
                            {:else if seloModalidadeAbreAnalise(cx, item)}
                                <!-- Formulário analisado na saída: o selo da modalidade abre o
                                     modal da análise (o mesmo que o selo Analisada abria). -->
                                <Selo como="button" tom="info" classe="gs-selo gs-selo-acao gs-selo-contorno"
                                    onclick={(evento) => abrirAnalise(evento, item, 'analisadas')}
                                    rotulo={`Formulário: abrir a análise de ${tituloRegistro(item)}`}>{@render iconeSelo('informe')}Formulário</Selo>
                            {:else if cx === 'saida' && item.detalheResposta}
                                <!-- Destinatário do formulário do tipo Enquete que já respondeu:
                                     o selo abre o Verificar, só com as respostas dele (§11). -->
                                <Selo como="button" tom="info" classe="gs-selo gs-selo-acao gs-selo-contorno"
                                    onclick={(evento) => abrirAnalise(evento, item, 'analisadas')}
                                    rotulo={`Formulário: verificar as suas respostas de ${tituloRegistro(item)}`}>{@render iconeSelo('informe')}Formulário</Selo>
                            {:else}
                                <!-- Na saída o selo Formulário tem sempre o contorno, clicável ou não. -->
                                <Selo tom="info" classe={cx === 'saida' ? 'gs-selo gs-selo-contorno' : 'gs-selo'}>{@render iconeSelo('informe')}Formulário</Selo>
                            {/if}
                        {:else if item.modalidade === 'publicacao'}
                            {#if seloModalidadeAbreAnalise(cx, item)}
                                <!-- Aviso analisado na saída: o selo da modalidade abre o modal
                                     da análise (o mesmo que o selo Analisada abria). -->
                                <Selo como="button" tom="info" classe="gs-selo gs-selo-acao gs-selo-contorno"
                                    onclick={(evento) => abrirAnalise(evento, item, 'analisadas')}
                                    rotulo={`Aviso: abrir a análise de ${tituloRegistro(item)}`}>{@render iconeSelo('publicacao')}Aviso</Selo>
                            {:else}
                                <Selo tom="info" classe={cx === 'saida' ? 'gs-selo gs-selo-contorno' : 'gs-selo'}>{@render iconeSelo('publicacao')}Aviso</Selo>
                            {/if}
                        {:else}
                            {#if seloModalidadeAbreAnalise(cx, item) || (cx === 'saida' && item.detalheResposta)}
                                <!-- Enquete na saída: o selo abre o modal da análise — completo para
                                     o analista e, para o respondente, só com as respostas dele. -->
                                <Selo como="button" tom="info" classe="gs-selo gs-selo-acao gs-selo-contorno"
                                    onclick={(evento) => abrirAnalise(evento, item, 'analisadas')}
                                    rotulo={`Enquete: abrir a análise de ${tituloRegistro(item)}`}>{@render iconeSelo('enquete')}Enquete</Selo>
                            {:else}
                                <Selo tom="info" classe={cx === 'saida' ? 'gs-selo gs-selo-contorno' : 'gs-selo'}>{@render iconeSelo('enquete')}Enquete</Selo>
                            {/if}
                        {/if}
                        <!-- Siglas das legendas escolhidas no informe (campo do tipo
                             legenda): aparecem na própria linha, sem abrir o detalhe (§11). -->
                        {#each item.legendasiglas ?? [] as sigla (sigla)}
                            <Selo tom="neutro" classe="gs-selo">Legenda {sigla}</Selo>
                        {/each}
                        <!-- Informe: sinaliza a informação nova enquanto ela não foi lida.
                             Abrir o diálogo ou os detalhes marca a leitura e o selo some (§11). -->
                        <!-- Os selos "Nova informação" são só da caixa de entrada. -->
                        {#if cx === 'entrada' && (item.informacoesnovas ?? 0) > 0}
                            {@const novasInformacoes = item.informacoesnovas ?? 0}
                            <!-- Reenvio não lido: o mesmo selo laranja "Nova informação" das
                                 alterações do Verificar (com a contagem quando há mais de uma). -->
                            <Selo tom="aviso" classe="gs-selo gs-selo-nova-informacao"
                                titulo={`Informação nova por ${item.informacaoautor || SEM_DATA} em ${item.informacaodata ? dataHora(item.informacaodata) : SEM_DATA}: ${item.informacaotitulo || SEM_DATA}`}>
                                {@render iconeSelo('informe')}{novasInformacoes === 1
                                    ? 'Nova informação'
                                    : `${novasInformacoes} novas informações`}
                            </Selo>
                        {/if}
                        <!-- Formulário: alguém mudou o que o modal Verificar mostra (campos do
                             acompanhante ou check-list). Abrir o Verificar, a Análise ou os
                             Detalhes marca a leitura e o selo some (§11). Com reenvio não lido o
                             selo acima já diz "Nova informação": este não se repete. -->
                        {#if cx === 'entrada' && item.modalidade === 'informe' && item.novainformacao && (item.informacoesnovas ?? 0) === 0}
                            <Selo tom="aviso" classe="gs-selo gs-selo-nova-informacao"
                                titulo="Os campos ou a check-list do formulário mudaram desde a sua última visualização.">
                                {@render iconeSelo('informe')}Nova informação
                            </Selo>
                        {/if}
                    </div>
                    {#if item.acompanhamento}
                        <!-- Acompanhamento: o usuário encaminhou e só segue o fluxo. Não há
                             Responder, Analisar nem Arquivar — só os selos do andamento e o
                             Detalhes, como nas demais linhas (§11). Registro arquivado,
                             em qualquer modalidade, vira Finalizada, no verde. -->
                        {@const acompanhada = item.status === 'arquivado'}
                        <span class="gs-etapas"
                            aria-label={`${acompanhada ? 'Finalizada' : 'Acompanhamento'}: ${item.status === 'arquivado'
                                ? 'arquivada'
                                : (item.arquivamento ? 'analisada, para arquivo' : 'em análise')}`}>
                            <Selo tom={acompanhada ? 'sucesso' : 'neutro'} classe="gs-selo">{@render iconeSelo(acompanhada ? 'check' : 'relogio')}{acompanhada ? 'Finalizada' : 'Acompanhamento'}</Selo>
                            <Selo tom={item.arquivamento ? 'sucesso' : 'aviso'} classe="gs-selo">
                                {@render iconeSelo(item.arquivamento ? 'check' : 'relogio')}{item.arquivamento
                                    ? 'Analisada'
                                    : 'Em análise'}
                            </Selo>
                            <Selo tom={item.status === 'arquivado' ? 'sucesso' : 'aviso'} classe="gs-selo">
                                {@render iconeSelo(item.status === 'arquivado' ? 'check' : 'arquivo')}{item.status === 'arquivado' ? 'Arquivada' : 'Para arquivo'}
                            </Selo>
                        </span>
                    {:else if item.modalidade === 'lista_presenca' && item.podeMotivos && cx === 'entrada'}
                        {#if podeBotao('cx_motivos')}
                        <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm"
                            onclick={() => abrir(item)}>
                            Registrar ciência<span class="sr-only"> {tituloRegistro(item)}</span>
                        </button>
                        {/if}
                    {:else if cx === 'entrada' && deveResponder(item)}
                        <!-- Respondente que ainda não respondeu: a resposta vem antes
                             do trabalho, mesmo quando a etapa atual é dele também. -->
                        {#if item.situacao !== 'aberta'}
                            <Selo tom={item.situacao === 'aguardando' ? 'aviso' : 'neutro'} classe="gs-selo">
                                {@render iconeSelo(item.situacao === 'aguardando' ? 'relogio' : 'bloqueado')}
                                {rotuloSituacao(item.situacao)}
                            </Selo>
                        {/if}
                        {#if podeBotao('cx_responder')}
                        <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm"
                            disabled={!item.disponivel}
                            title={item.disponivel ? undefined : rotuloSituacao(item.situacao)}
                            onclick={() => abrir(item)}>
                            Responder<span class="sr-only"> {tituloRegistro(item)}</span>
                        </button>
                        {/if}
                    {:else if item.arquivamento && cx === 'entrada'}
                        <!-- Entrada: Arquivar e Analisar no estilo de contorno (fundo branco,
                             borda e fonte azuis) em todas as modalidades, não no primário. -->
                        <Selo tom="aviso" classe="gs-selo" titulo="Enquete analisada: esta entrada é para o arquivamento.">{@render iconeSelo('arquivo')}Para arquivo</Selo>
                        {#if podeBotao('cx_arquivar')}
                        <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm"
                            onclick={(evento) => abrirArquivo(evento, item)}>
                            Arquivar<span class="sr-only"> {tituloRegistro(item)}</span>
                        </button>
                        {/if}
                    {:else if cx === 'entrada'}
                        {#if item.paraAnalisar || item.analise}
                            <!-- O selo diz "Em análise" em todas as modalidades; a dica muda conforme
                                 o registro. O filtro de status mantém o rótulo "Aguardando análise". -->
                            <!-- Mesmo tom (aviso) dos demais selos "Em análise" da Caixa e da Análise. -->
                            <Selo tom="aviso" classe="gs-selo"
                                titulo={item.modalidade === 'informe'
                                    ? 'Formulário recebido: esta entrada é para a sua análise.'
                                    : 'Enquete respondida: esta entrada é para a sua análise.'}>{@render iconeSelo('relogio')}Em análise</Selo>
                            {#if podeBotao('cx_analisar')}
                            <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm"
                                onclick={(evento) => abrirAnalise(evento, item)}>
                                Analisar<span class="sr-only"> {tituloRegistro(item)}</span>
                            </button>
                            {/if}
                        {:else}
                            {#if item.situacao !== 'aberta'}
                                <Selo tom={item.situacao === 'aguardando' ? 'aviso' : 'neutro'} classe="gs-selo">
                                    {@render iconeSelo(item.situacao === 'aguardando' ? 'relogio' : 'bloqueado')}
                                    {rotuloSituacao(item.situacao)}
                                </Selo>
                            {/if}
                            {#if podeBotao('cx_responder')}
                            <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm"
                                disabled
                                title={rotuloSituacao(item.situacao)}
                                onclick={() => abrir(item)}>
                                Responder<span class="sr-only"> {tituloRegistro(item)}</span>
                            </button>
                            {/if}
                        {/if}
                    {:else}
                        {@const arquivada = item.status === 'arquivado'}
                        {@const analisada = Boolean(item.arquivamento)}
                        {@const rotulo = [
                            item.acompanhando
                                ? (item.status === 'arquivado' ? 'acompanhada' : 'acompanhamento do envio')
                                : '',
                            item.respondida ? 'Respondida' : '',
                            item.concluida ? 'tarefa concluída' : '',
                            analisada ? 'analisada' : 'em análise',
                            arquivada ? 'arquivada' : 'para arquivo',
                        ].filter(Boolean).join(', ')}
                        <span class="gs-etapas" aria-label={`Situação: ${rotulo}`}>
                            {#if item.acompanhando}
                                <!-- O registro que o usuário encaminhou é acompanhado por
                                     ele na saída: o selo fica no próprio card, que também
                                     mostra o que ele respondeu/concluiu — sem um
                                     segundo card do mesmo registro (§11). Registro
                                     arquivado, em qualquer modalidade, vira Finalizada. -->
                                {@const acompanhada = item.status === 'arquivado'}
                                <Selo tom={acompanhada ? 'sucesso' : 'neutro'} classe="gs-selo"
                                    titulo={acompanhada
                                        ? 'Registro arquivado: o acompanhamento terminou.'
                                        : 'Você encaminhou este registro: o acompanhamento fica na saída.'}>{@render iconeSelo(acompanhada ? 'check' : 'relogio')}{acompanhada ? 'Finalizada' : 'Acompanhamento'}</Selo>
                            {/if}
                            {#if item.respondida}
                                <Selo tom="sucesso" classe="gs-selo">{@render iconeSelo('check')}Respondida</Selo>
                            {/if}
                            {#if item.concluida}
                                <Selo tom="sucesso" classe="gs-selo">{@render iconeSelo('check')}Tarefa concluída</Selo>
                            {/if}
                        {#if analisada && item.detalheAnalise
                            && !SELO_MODALIDADE_ABRE_ANALISE.includes(item.modalidade ?? 'enquete')}
                            <!-- Selo clicável: abre o mesmo drawer do atalho "Análise de ..." da modalidade. -->
                            <Selo como="button" tom="sucesso" classe="gs-selo gs-selo-acao"
                                onclick={(evento) => abrirAnalise(evento, item, 'analisadas')}
                                rotulo={`Analisada: abrir a análise de ${tituloRegistro(item)}`}>{@render iconeSelo('check')}Analisada</Selo>
                            {:else}
                                <Selo tom={analisada ? 'sucesso' : 'aviso'} classe="gs-selo">
                                {@render iconeSelo(analisada ? 'check' : 'relogio')}{analisada ? 'Analisada' : 'Em análise'}
                            </Selo>
                            {/if}
                            <!-- Arquivada/Para arquivo é só selo, em todas as modalidades: o
                                 arquivamento abre pelo Arquivar da entrada. -->
                            <Selo tom={arquivada ? 'sucesso' : 'aviso'} classe="gs-selo">
                                {@render iconeSelo(arquivada ? 'check' : 'arquivo')}{arquivada ? 'Arquivada' : 'Para arquivo'}
                            </Selo>
                        </span>
                    {/if}
                    {#if cx === 'entrada' && item.modalidade === 'informe'
                        && !item.arquivamento && item.status !== 'arquivado'
                        && (item.podePreencherCampos || ((item.podeAtualizarChecklist || item.podeReenviarInforme)
                        && !(item.paraAnalisar || item.analise)))}
                        <!-- Formulário: um único botão abre o **Ver formulário**, que reúne
                             os campos do acompanhante (fora do fluxo), a check-list de quem
                             encaminhou e a troca de informações entre o analista e o
                             remetente (§11). Só na caixa de entrada: na saída o formulário
                             tem só os selos e o Detalhes. Em "Aguardando análise" fica só o
                             Analisar, e na linha de arquivamento do responsável (Para arquivo)
                             fica só o Arquivar. Formulário já analisado (`arquivamento`,
                             inclusive no card de acompanhamento) ou arquivado não mostra
                             o botão. -->
                        <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm"
                            onclick={(evento) => abrirVerFormulario(item, evento)}>
                            <!-- Fora do fluxo o acompanhante e, dentro do fluxo, quem encaminhou
                                 verificam o formulário: o rótulo é Verificar. -->
                            {rotuloVerFormulario(item)}<span class="sr-only"> {tituloRegistro(item)}</span>
                        </button>
                    {/if}
                    <!-- Detalhes é de todos os perfis (só a matriz de Autorizações o esconde):
                         `caixa_historico` autoriza pela linha da caixa, pela etapa, por quem
                         encaminhou ou acompanha, e tira os nomes de quem só respondeu. -->
                    {#if podeBotao('cx_detalhes')}
                        <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm"
                            onclick={(evento) => verDetalhes(item, evento)}>
                            Detalhes<span class="sr-only"> {tituloRegistro(item)}</span>
                        </button>
                    {/if}
                </li>
            {/each}
        </ul>

        <Paginacao pagina={paginaAtualDoPainel(painel, visiveis)} paginas={paginasDaCaixa(visiveis)}
            rotulo={rotuloPainel(painel)} aoMudar={(nova) => (painel.pagina = nova)} />
    {/if}
    {/snippet}

    <!-- Caixas: as de entrada na coluna da esquerda e as de saída na da direita,
         cada uma num cartão em acordeão com filtros, lista e paginação próprios.
         Cada coluna termina no botão de adicionar outra caixa. -->
    <!-- Salvar disposição: guarda quantas caixas estão abertas e os filtros de
         cada uma (e o do Avisos) na preferência do usuário; a página volta nela. -->
    <div class="gs-disposicao">
        {#if alteracoesNaoSalvas}
            <span class="sys-muted" role="status">Disposição alterada e ainda não salva.</span>
        {/if}
        <button type="button" class="sys-botao sys-botao-primario sys-botao-sm gs-disposicao-salvar"
            disabled={salvandoDisposicao} aria-busy={salvandoDisposicao}
            onclick={() => (confirmarDisposicao = true)}>
            <FloppyDiskOutline />
            <span>{salvandoDisposicao ? 'Salvando…' : 'Salvar disposição das caixas'}</span>
        </button>
    </div>
    <div class="gs-colunas">
    {#each ['entrada', 'saida'] as const as coluna (coluna)}
    <div class="gs-coluna-pilha">
    {#each paineisDaColuna(coluna) as painel (painel.id)}
    {@const visiveis = visiveisDoPainel(painel)}
    {@const nome = rotuloPainel(painel)}
    {@const extra = paineisDaColuna(coluna).length > 1}
    <!-- Cartão em acordeão (aberto, é a área de trabalho); as caixas extras seguem
         o mesmo desenho, com o Remover no topo do corpo — botão dentro do
         <summary> não é permitido. -->
    <section class="sys-cartao gs-coluna" aria-labelledby={`gs-cx-${painel.id}`}>
        <details class="gs-coluna-acordeao" open>
            <summary class="sys-cartao-corpo gs-coluna-topo gs-coluna-resumo">
                <h3 id={`gs-cx-${painel.id}`}>{nome}</h3>
                <span class="gs-coluna-resumo-dica">
                    <span class="sys-muted gs-coluna-contagem">
                        {visiveis.length} {visiveis.length === 1 ? 'item' : 'itens'}
                    </span>
                    <ChevronDownOutline />
                </span>
            </summary>
            <div class="sys-cartao-corpo gs-coluna-corpo" id={`gs-cx-${painel.id}-corpo`}>
                {#if extra}
                    <button type="button" class="sys-botao sys-botao-fantasma sys-botao-sm gs-painel-remover gs-coluna-remover"
                        onclick={() => void removerPainel(painel)}
                        title={`Remover ${nome} (só a vista; nada é apagado)`}>
                        <CloseOutline />
                        <span>Remover<span class="sr-only"> {nome}</span></span>
                    </button>
                {/if}
                {@render corpoCaixa(painel)}
            </div>
        </details>
    </section>
    {/each}
    <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm gs-painel-adicionar"
        bind:this={botoesAdicionar[coluna]} onclick={() => void adicionarPainel(coluna)}>
        <PlusOutline />
        <span>Adicionar caixa</span>
    </button>
    </div>
    {/each}
    </div>

{#if carregandoHistorico || historico}
    <DetalheFluxo {config} resultado={detalheHistorico} historico={historico}
        auditoria={auditoriaDetalhe} carregando={carregandoHistorico}
        nomesvisiveis={historico?.nomesvisiveis ?? true} mostrarPareceres={false}
        tituloCustom={historico ? tituloRegistro(historico.enquete) : 'Detalhes'}
        situacao={historico ? rotuloSituacao(historico.enquete.situacao) : SEM_DATA}
        aoFechar={fecharDetalhes}
        aoErro={(mensagem) => toasts?.mostrar('error', mensagem)} />
{/if}

</div>

<!-- Resposta (enquete e lista de presença) em modal central, não em drawer (§6). -->
{#if enquete}
    <dialog class="sys-caixa-dialogo gs-modal-resposta" aria-labelledby="gs-caixa-titulo" tabindex="-1"
        class:gs-modal-ciencia={true}
        bind:this={dialogoResposta}
        oncancel={(evento) => {
            evento.preventDefault();
            fechar();
        }}>
        <!-- Cabeçalho, corpo e rodapé no padrão único das caixas de diálogo (§6/§17). -->
        <div class="sys-painel-cabecalho">
            <div class="sys-faixa-escura">
                <!-- Registrar ciência e resposta da enquete: o desenho do modal de Análise
                     (gs-fm-*), com o ícone da modalidade e o Fechar com X. -->
                <h2 id="gs-caixa-titulo" class="gs-fm-titulo">
                    <span class="gs-fm-icone" aria-hidden="true">
                        {#if listaPresenca}<ClipboardCheckOutline />{:else}<ClipboardListOutline />{/if}
                    </span>
                    {tituloRegistro(enquete)}
                </h2>
                <p class="sys-muted gs-modal-subtitulo">
                    {#if enquete.modalidade === 'lista_presenca'}
                        Lista de presença
                    {:else}
                        {data(enquete.datainicio)} a {data(enquete.datafim)}
                    {/if}
                </p>
            </div>
            <button type="button" class="sys-botao sys-botao-fantasma sys-botao-sm gs-fm-fechar"
                onclick={fechar}>Fechar <CloseOutline /></button>
        </div>
        <div class="sys-cartao-corpo sys-dialogo-corpo gs-caixa-form">
            {#if erroEnquete}
                <Alerta tom="erro" papel="alert">{erroEnquete}</Alerta>
            {/if}

            {#if listaPresenca}
                <!-- Registrar ciência no desenho do modal de Análise do aviso: seções
                     numeradas — parecer, informações da lista, eventos e presenças — e o
                     encaminhamento no fim, depois da linha. -->
                {@const secaoInfo = listaPresenca.pode_parecer ? 2 : 1}
                <form class="gs-ciencia" onsubmit={pedirConfirmacao}>
                    {#if listaPresenca.pode_parecer}
                        <section class="gs-fm-secao" aria-labelledby="gs-ciencia-parecer">
                            <h3 id="gs-ciencia-parecer" class="gs-fm-secao-titulo">
                                <span class="gs-fm-numero" aria-hidden="true">1</span> Parecer
                            </h3>
                            <label class="sys-label" for="gs-lista-parecer">Seu parecer (opcional)</label>
                            <textarea id="gs-lista-parecer" class="sys-area-texto" rows="4"
                                bind:value={parecerDocente}></textarea>
                            <!-- O parecer pode ser salvo e reeditado antes de encaminhar. -->
                            <div class="gs-ciencia-parecer-acoes">
                                <span class="sys-muted" role="status">
                                    {#if parecerSalvoEm > 0}
                                        Parecer salvo em {dataHora(parecerSalvoEm)}{parecerDocente.trim() !== parecerSalvoTexto
                                            ? ' · alterações não salvas' : ''}
                                    {/if}
                                </span>
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm"
                                    disabled={salvandoParecer || enviando || parecerDocente.trim() === ''
                                        || parecerDocente.trim() === parecerSalvoTexto}
                                    onclick={() => { erroEnquete = ''; confirmandoParecer = true; }}>
                                    {salvandoParecer ? 'Salvando…' : 'Salvar parecer'}
                                </button>
                            </div>
                        </section>
                    {/if}

                    <section class="gs-fm-secao" aria-labelledby="gs-ciencia-info">
                        <h3 id="gs-ciencia-info" class="gs-fm-secao-titulo">
                            <span class="gs-fm-numero" aria-hidden="true">{secaoInfo}</span> Informações da lista
                        </h3>
                        <!-- Informações da lista em cards (§12), no mesmo desenho do modal de
                             Analisar a lista. -->
                        <DetalheCards cards={[
                            { rotulo: 'Encaminhada por', valor: listaPresenca.encaminhadornome || SEM_DATA },
                            { rotulo: 'Projeto pedagógico', valor: listaPresenca.projetonome || SEM_DATA },
                            { rotulo: 'Curso', valor: listaPresenca.cursonome || SEM_DATA },
                            {
                                rotulo: 'Docente designado',
                                valor: listaPresenca.docenteausente ? 'Docente ausente' : (listaPresenca.docentenome || SEM_DATA),
                            },
                            { rotulo: 'Acesso irregular (fora do prazo)', valor: listaPresenca.acessoirregular ? 'Sim' : 'Não' },
                            { rotulo: 'Presença de turma (sem subturma)', valor: listaPresenca.presencadeturma ? 'Sim' : 'Não' },
                            {
                                rotulo: 'Reprogramação',
                                valor: listaPresenca.reprogramacao
                                    ? `Sim — ${listaPresenca.unidadereprogramadanome || SEM_DATA}`
                                    : 'Não',
                            },
                            { rotulo: 'Observações', valor: listaPresenca.observacoes || SEM_DATA },
                        ]} />
                    </section>

                    <section class="gs-fm-secao" aria-labelledby="gs-ciencia-eventos">
                        <h3 id="gs-ciencia-eventos" class="gs-fm-secao-titulo">
                            <span class="gs-fm-numero" aria-hidden="true">{secaoInfo + 1}</span> Eventos
                        </h3>
                        {#if listaPresenca.eventos.length === 0}
                            <p class="sys-muted">Nenhum evento vinculado.</p>
                        {:else}
                            <ul class="gs-lista-simples">
                                {#each listaPresenca.eventos as evento (evento.id)}
                                    <li>{dataDoCalendario(evento.datacalendario, evento.data)} · {evento.starttime}–{evento.endtime} · {evento.nome}
                                        <ReprogramacaoEvento reprogramacoes={evento.reprogramacoes} /></li>
                                {/each}
                            </ul>
                        {/if}
                    </section>

                    <section class="gs-fm-secao" aria-labelledby="gs-ciencia-presencas">
                        <h3 id="gs-ciencia-presencas" class="gs-fm-secao-titulo">
                            <span class="gs-fm-numero" aria-hidden="true">{secaoInfo + 2}</span>
                            Presenças ({listaPresenca.alunos.length})
                        </h3>
                        <label class="gs-filtro-ausentes">
                            <input type="checkbox" bind:checked={somenteAusentes} />
                            Mostrar somente os ausentes
                        </label>
                        <!-- Presenças em tabela (§6, Table do kit com .sys-tabela): discente,
                             presença, motivo da ausência (sigla e título da legenda) e
                             observação. -->
                        <div class="gs-lista-tabela gs-presencas-tabela">
                            <Table striped={true} border={false} class="sys-tabela" aria-label="Presenças da lista">
                                <thead>
                                    <tr>
                                        <th scope="col">Discente</th>
                                        <th scope="col">Presença</th>
                                        <th scope="col">Motivo da ausência</th>
                                        <th scope="col">Observações</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {#each listaPresenca.alunos.filter((aluno) => !somenteAusentes || aluno.presenca === 'A') as aluno (aluno.id)}
                                        <TableBodyRow>
                                            <td>
                                                <strong>{aluno.nome}</strong>
                                                {#if aluno.email}<div class="sys-muted">{aluno.email}</div>{/if}
                                            </td>
                                            <td>
                                                <Selo tom={aluno.presenca === 'P' ? 'sucesso' : 'aviso'}>
                                                    {aluno.presenca === 'P' ? 'Presente' : 'Ausente'}
                                                </Selo>
                                            </td>
                                            <td>
                                                {aluno.presenca === 'A'
                                                    ? (rotuloLegenda(aluno.motivosigla, aluno.motivo) || 'Motivo não informado')
                                                    : SEM_DATA}
                                            </td>
                                            <td class="gs-presenca-obs">{aluno.observacao || SEM_DATA}</td>
                                        </TableBodyRow>
                                    {/each}
                                </tbody>
                            </Table>
                        </div>
                    </section>

                    {#if listaPresenca.pode_parecer}
                        <!-- Conclusão no fim do modal, como o Concluir análise: a linha só junto do botão. -->
                        <div class="sys-dialogo-rodape gs-fm-rodape">
                            <button type="submit" class="sys-botao sys-botao-primario" disabled={enviando} aria-busy={enviando}>
                                Registrar ciência e encaminhar
                            </button>
                        </div>
                    {/if}
                </form>
            {:else}
            <!-- Resposta da enquete no desenho do modal de Análise do formulário:
                 seções numeradas e uma pergunta por card (faixa azul-marinho). -->
            <div class="gs-ciencia">
                <section class="gs-fm-secao" aria-labelledby="gs-resposta-info">
                    <h3 id="gs-resposta-info" class="gs-fm-secao-titulo">
                        <span class="gs-fm-numero" aria-hidden="true">1</span> Informações da enquete
                    </h3>
                    <dl class="gs-relatorio-respostas">
                        <dt>Período de resposta</dt>
                        <dd>{data(enquete.datainicio)} a {data(enquete.datafim)}</dd>
                        <dt>Modo</dt>
                        <dd>{enquete.anonima
                            ? 'Anônima: sua resposta não é vinculada ao seu usuário'
                            : 'Identificada'}</dd>
                        <dt>Perguntas</dt>
                        <dd>{contarPerguntas(perguntas)}{paginasResposta > 1 ? ` em ${paginasResposta} páginas` : ''}</dd>
                        {#if avaliados.length > 0}
                            <!-- Formulário com avaliados: as perguntas são sobre cada um deles. -->
                            <dt>Avaliados</dt>
                            <dd>{avaliados.map((avaliado) => avaliado.nome).join(', ')}
                                — responda as perguntas sobre cada um</dd>
                        {/if}
                    </dl>
                </section>

                {#if enquete.situacao !== 'aberta'}
                    <Alerta tom="aviso" papel="alert">
                        {enquete.situacao === 'encerrada'
                            ? 'Esta enquete já foi encerrada e não aceita mais respostas.'
                            : 'Esta enquete ainda não está aberta para respostas.'}
                    </Alerta>
                {:else}
                    <form class="gs-ciencia" onsubmit={pedirConfirmacao}>
                        <section class="gs-fm-secao" aria-labelledby="gs-resposta-pagina">
                            <h3 id="gs-resposta-pagina" class="gs-fm-secao-titulo">
                                <span class="gs-fm-numero" aria-hidden="true">2</span>
                                {avaliados.length > 0 ? `Sobre ${avaliados[alvo]?.nome ?? ''} — ` : ''}{paginasResposta > 1 ? `Perguntas — página ${paginaResposta} de ${paginasResposta}` : 'Perguntas'}
                            </h3>
                            <div class="gs-resposta-perguntas">
                                {#each perguntas as pergunta, i (i)}
                                    {#if (pergunta.pagina ?? 1) === paginaResposta}
                                    {#if pergunta.tipo === 'rotulo'}
                                        <!-- Rótulo: texto de apoio do questionário, sem campo de resposta. -->
                                        <p class="gs-rotulo">{pergunta.enunciado}</p>
                                    {:else}
                                    <fieldset class="gs-fm-coluna gs-resposta-card">
                                        <legend class="gs-fm-coluna-cabecalho">
                                            <span class="gs-fm-coluna-icone" aria-hidden="true"><FileLinesOutline /></span>
                                            Pergunta {numerosPerguntas[i]}
                                        </legend>
                                        <div class="gs-fm-coluna-corpo">
                                            <p class="gs-resposta-enunciado">
                                                {pergunta.enunciado}<span class="gs-fm-obrigatorio" aria-hidden="true"> *</span>
                                            </p>
                                            {#if pergunta.tipo === 'longa'}
                                                <label class="sys-label" for={`gs-r-${i}`}>Resposta</label>
                                                <textarea id={`gs-r-${i}`} class="sys-area-texto" rows="4" required
                                                    value={conjuntos[alvo]?.[i] ?? ''}
                                                    oninput={(e) => (conjuntos[alvo][i] = e.currentTarget.value)}></textarea>
                                            {:else if pergunta.tipo === 'numerica'}
                                                <label class="sys-label" for={`gs-r-${i}`}>Número</label>
                                                <input id={`gs-r-${i}`} class="sys-campo" type="number" step="any" required
                                                    value={conjuntos[alvo]?.[i] ?? ''}
                                                    oninput={(e) => (conjuntos[alvo][i] = e.currentTarget.value)} />
                                            {:else if pergunta.alternativas.length > 0}
                                                <div class="gs-alternativas">
                                                    {#each pergunta.alternativas as alternativa (alternativa)}
                                                        <label class="gs-alternativa">
                                                            <!-- O nome leva o avaliado: cada um tem a sua marcação. -->
                                                            <input type="radio" name={`gs-r-${alvo}-${i}`} value={alternativa} required
                                                                checked={conjuntos[alvo]?.[i] === alternativa}
                                                                onchange={() => (conjuntos[alvo][i] = alternativa)} />
                                                            {alternativa}
                                                        </label>
                                                    {/each}
                                                </div>
                                            {:else}
                                                <label class="sys-label" for={`gs-r-${i}`}>Resposta</label>
                                                <input id={`gs-r-${i}`} class="sys-campo" type="text" required
                                                    value={conjuntos[alvo]?.[i] ?? ''}
                                                    oninput={(e) => (conjuntos[alvo][i] = e.currentTarget.value)} />
                                            {/if}
                                        </div>
                                    </fieldset>
                                    {/if}
                                    {/if}
                                {/each}
                            </div>
                        </section>

                        <div class="sys-dialogo-rodape gs-fm-rodape">
                            {#if paginasResposta > 1 || totalAlvos > 1}
                                <span class="sys-muted" role="status">
                                    {totalAlvos > 1 ? `Avaliado ${alvo + 1} de ${totalAlvos} · ` : ''}Página {paginaResposta} de {paginasResposta}
                                </span>
                                <button type="button" class="sys-botao sys-botao-contorno"
                                    disabled={paginaResposta <= 1 && alvo === 0}
                                    onclick={passoAnterior}>Voltar</button>
                            {/if}
                            {#if !ultimaPaginaResposta}
                                <button type="button" class="sys-botao sys-botao-contorno"
                                    onclick={proximoPasso}>Próximo</button>
                            {:else}
                                <button type="submit" class="sys-botao sys-botao-primario" disabled={enviando} aria-busy={enviando}>
                                    Enviar resposta
                                </button>
                            {/if}
                        </div>
                    </form>
                {/if}
            </div>
            {/if}
        </div>
    </dialog>
{/if}

<DialogoConfirmacao
    aberto={confirmacaoAberta}
    titulo={listaPresenca ? 'Registrar ciência' : 'Enviar resposta'}
    mensagem={listaPresenca
        ? `Registrar ciência e encaminhar "${enquete ? tituloRegistro(enquete) : ''}"? A sua ciência ${parecerDocente.trim() === '' ? '(sem parecer) ' : '(com parecer) '}será registrada e a lista seguirá para o responsável pela primeira tarefa do fluxo. A ação entra no histórico de auditoria.`
        : `Confirmar o envio das respostas de "${enquete ? tituloRegistro(enquete) : ''}"? Depois de enviadas, elas não podem ser alteradas. A ação será registrada no histórico de auditoria.`}
    textoConfirmar={listaPresenca ? 'Encaminhar' : 'Enviar'}
    aoConfirmar={() => {
        confirmacaoAberta = false;
        void responder();
    }}
    aoCancelar={() => (confirmacaoAberta = false)}
/>

<DialogoConfirmacao
    aberto={confirmandoParecer}
    titulo="Salvar parecer"
    mensagem={`Salvar o parecer de "${enquete ? tituloRegistro(enquete) : ''}"? A lista não é encaminhada: o parecer pode ser editado até você registrar a ciência. A ação entra no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={() => void salvarParecerDocente()}
    aoCancelar={() => (confirmandoParecer = false)}
/>

<DialogoConfirmacao
    aberto={confirmarDisposicao}
    titulo="Salvar disposição das caixas"
    mensagem={`Salvar ${paineisDa('entrada').length} caixa(s) de entrada e ${paineisDa('saida').length} caixa(s) de saída, com os filtros atuais de cada uma e o filtro do Avisos? A Caixa passa a abrir sempre nesta disposição.`}
    textoConfirmar="Salvar"
    aoConfirmar={() => {
        confirmarDisposicao = false;
        void salvarDisposicao();
    }}
    aoCancelar={() => (confirmarDisposicao = false)}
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
        modoInicial={analiseAlvo.modo === 'rotina' ? 'lista_presenca' : analiseAlvo.modo}
        registroInicial={analiseAlvo.enqueteid}
        rotina={analiseAlvo.modo === 'rotina'}
        secaoInicial={analiseAlvo.secao}
        aoAviso={(tipo, texto) => toasts?.mostrar(tipo, texto)}
        aoFechar={fecharAnalise}
        aoAtualizar={atualizarAposFluxo} />
{/if}

{#if arquivoAlvo}
    <!-- Todas as modalidades abrem só o modal e precisam do id do registro; sem
         ele o app procurava o registro 0 e avisava que ele "não está mais no seu
         arquivamento". -->
    <ArquivoEnquete
        config={{ section: config.section, sesskey: config.sesskey, apiUrl: config.apiUrl,
            podeGerir: config.podeGerir }}
        embutido
        modoInicial={arquivoAlvo === 'rotina' ? 'lista_presenca' : arquivoAlvo}
        rotina={arquivoAlvo === 'rotina'}
        registroInicial={arquivoRegistro}
        aoAviso={(tipo, texto) => toasts?.mostrar(tipo, texto)}
        aoFechar={fecharArquivo}
        aoAtualizar={atualizarAposFluxo} />
{/if}


<!-- Formulário: um diálogo só (Ver formulário) com os campos do acompanhante,
     a check-list em tabela e a troca de informações (§11). -->
{#if verFormularioAlvo}
    <VerFormulario {config} formularioid={verFormularioAlvo.enqueteid} nome={tituloRegistro(verFormularioAlvo)}
        titulo={rotuloVerFormulario(verFormularioAlvo)}
        podePreencher={Boolean(verFormularioAlvo.podePreencherCampos)}
        aoFechar={fecharVerFormulario}
        aoReenviar={async () => {
            toasts?.mostrar('success', 'Informação acrescentada: formulário reenviado.');
            await carregar(true);
        }}
        aoAtualizar={() => carregar(true)}
        aoCamposSalvos={async () => {
            toasts?.mostrar('success', 'Campos do formulário salvos.');
            await carregar(true);
        }}
        aoErro={(mensagem) => toasts?.mostrar('error', mensagem)} />
{/if}

<ToastStack bind:this={toasts} />

<style>
    /* Presenças em tabela: a observação quebra linha; a tabela rola na horizontal. */
    .gs-presencas-tabela :global(.gs-presenca-obs) {
        white-space: pre-wrap;
        min-width: 12rem;
    }
    .gs-filtro-ausentes {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
    }
    .gs-lista-simples {
        list-style: none;
        margin: 0;
        padding: 0;
        display: grid;
        gap: 0.5rem;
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
    /* Só a família vem do contexto: `font: inherit` também trazia o tamanho e o
       peso do texto ao redor, e o selo-botão ficava diferente dos outros selos. */
    :global(.gs-selo-acao) {
        cursor: pointer;
        border: 0;
        font-family: inherit;
    }
    /* Selos de modalidade da saída (todas as modalidades): contorno azul-marinho (inclusive quando é botão,
       que perde a borda pela regra acima). */
    :global(.gs-selo-contorno),
    :global(.gs-selo-acao.gs-selo-contorno) {
        border: 1px solid var(--sys-dark);
        color: var(--sys-dark);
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
    /* Caixas embutida no modal do formato de curso (caixas.php?embutido=1). */
    :global([data-embutido='caixas']) .gs-caixas {
        padding: 5%;
    }
    /* Avisos e Alertas na mesma linha, em colunas iguais; cada card cuida da
       própria altura (os dois são acordeões), por isso align-items: start. */
    .gs-topo-cards {
        display: grid;
        grid-template-columns: minmax(0, 1fr);
        gap: 1rem;
        align-items: start;
    }
    .gs-topo-cards-duplo {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
    .gs-topo-cards > :global(*) {
        min-width: 0;
    }
    .gs-disposicao {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: flex-end;
        gap: 0.6rem;
        margin-bottom: 0.75rem;
    }
    .gs-disposicao-salvar {
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
    }
    .gs-disposicao-salvar :global(svg) {
        width: 1rem;
        height: 1rem;
    }
    .gs-colunas {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 1rem;
        align-items: start;
    }
    .gs-coluna {
        display: block;
        min-width: 0;
    }
    /* Cada coluna empilha as caixas do seu tipo e termina no Adicionar. */
    .gs-coluna-pilha {
        display: grid;
        gap: 1rem;
        align-content: start;
        min-width: 0;
    }
    .gs-painel-adicionar,
    .gs-painel-remover {
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
    }
    .gs-painel-adicionar {
        justify-self: start;
    }
    .gs-painel-adicionar :global(svg),
    .gs-painel-remover :global(svg) {
        width: 1rem;
        height: 1rem;
    }
    .gs-coluna-topo {
        display: flex;
        align-items: flex-end;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 0.75rem;
    }
    /* Acordeão das caixas: o resumo é o cabeçalho da coluna. */
    .gs-coluna-resumo {
        flex-direction: row;
        align-items: center;
        justify-content: space-between;
        padding-bottom: 0.5rem;
        cursor: pointer;
    }
    .gs-coluna-resumo h3 {
        margin: 0;
    }
    .gs-coluna-resumo-dica {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
    }
    .gs-coluna-contagem {
        font-size: 0.8125rem;
    }
    .gs-coluna-resumo :global(svg) {
        width: 1.1rem;
        height: 1.1rem;
        transition: transform 0.15s ease;
    }
    .gs-coluna-acordeao[open] > .gs-coluna-resumo :global(svg) {
        transform: rotate(180deg);
    }
    .gs-coluna-corpo {
        display: grid;
        gap: 0.5rem;
        min-width: 0;
        padding-top: 0;
    }
    .gs-coluna-remover {
        justify-self: end;
    }
    @media (prefers-reduced-motion: reduce) {
        .gs-coluna-resumo :global(svg) {
            transition: none;
        }
    }
    .gs-filtros {
        display: flex;
        flex-wrap: wrap;
        gap: 0.6rem;
    }
    @media (max-width: 900px) {
        .gs-colunas,
        .gs-topo-cards-duplo {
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
    /* Registrar ciência e resposta da enquete: a largura dos modais de Análise. */
    .gs-modal-resposta.gs-modal-ciencia {
        width: min(836px, calc(100vw - 2rem));
    }
    /* Salvar parecer da ciência: estado à esquerda, botão à direita. */
    .gs-ciencia-parecer-acoes {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.5rem;
        margin-top: 0.4rem;
        font-size: 0.85rem;
    }
    .gs-ciencia {
        display: grid;
        gap: 1.25rem;
    }
    .gs-resposta-perguntas {
        display: grid;
        gap: 0.75rem;
    }
    /* A pergunta é um fieldset com a faixa como legend: sem a borda e o recuo do fieldset. */
    .gs-resposta-card {
        margin: 0;
        padding: 0;
        min-inline-size: 0;
    }
    .gs-resposta-card > legend {
        float: left;
        width: 100%;
        box-sizing: border-box;
    }
    .gs-resposta-card > legend + * {
        clear: both;
    }
    .gs-resposta-enunciado {
        margin: 0;
        font-weight: 600;
    }
    .gs-modal-subtitulo {
        margin: 0.15rem 0 0;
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

    /* Avisos: card fixo logo abaixo do cabeçalho, antes das caixas. */
    /* Acordeão: o resumo é o cabeçalho do card e o conteúdo abre/fecha nele. */
    .gs-boletim-resumo {
        cursor: pointer;
    }
    .gs-boletim-resumo .sys-cartao-titulo {
        display: inline;
        margin: 0;
    }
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
    /* Fora do app, antes do cabeçalho: o espaço até a faixa escura. */
    :global(.gs-perfil-topo) {
        margin-bottom: 0.75rem;
    }
</style>
