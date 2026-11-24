<script lang="ts">
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import { SEM_DATA, paraInputData } from '../lib/datas';
    import { contarPerguntas, ehRotulo, numerosDasPerguntas } from '../lib/enquetes';
    import type { ConfigApp } from '../lib/mount';
    import type { DadosDetalhe, DetalheEnquete, SubturmaOpcao, Usuario } from '../lib/types';
    import DestinatariosEnquete from './DestinatariosEnquete.svelte';
    import MultiSelect from '../lib/MultiSelect.svelte';
    import FluxoTipo from './FluxoTipo.svelte';
    import CodigoConfirmacao from '../lib/CodigoConfirmacao.svelte';
    import PerfisModalidade from './PerfisModalidade.svelte';
    import SeletorChecklist from './SeletorChecklist.svelte';
    import CampoArquivado from '../lib/CampoArquivado.svelte';
    import { estaArquivado } from '../lib/arquivado';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import CampoTitulo from '../lib/CampoTitulo.svelte';
    import CadastroPlano from './CadastroPlano.svelte';
    import MetadadosCurriculares from '../lib/MetadadosCurriculares.svelte';
    import {
        BookOpenOutline,
        CalendarWeekOutline,
        ChevronDownOutline,
        ClipboardCheckOutline,
        ClipboardListOutline,
        CloseOutline,
        FileLinesOutline,
        OrderedListOutline,
        UsersOutline,
    } from 'flowbite-svelte-icons';
    import Alerta from '../lib/ui/Alerta.svelte';
    import AvisoEdicao from '../lib/AvisoEdicao.svelte';

    // A etapa fica no App (bindable) para a sidebar Cadastrados saber qual lista mostrar.
    // As etapas e a navegação Voltar/Próximo ficam no shell do drawer.
    /** Etapas do drawer: a modalidade de enquete escolhe a modalidade de fluxo e a enquete herda dele. */
    type Entidade = 'modalidade' | 'enquete';
    /** Tarefa da fila da modalidade de fluxo: análise (em ordem) ou arquivamento (a última). */
    type TipoTarefa = 'analise' | 'arquivamento';
    type Tarefa = { tipo: TipoTarefa; userid: number; usuario?: string };
    let {
        config,
        aoSalvo,
        entidade = $bindable('modalidade'),
        registro = null,
        aoCancelar,
        aoErro,
        aoDetalhar,
        aoEditar,
    }: {
        config: ConfigApp;
        aoSalvo: (mensagem: string) => void;
        entidade?: Entidade;
        /** Registro em edição carregado pela lista (Editar); nulo cria um novo. */
        registro?: DetalheEnquete | null;
        aoCancelar?: () => void;
        /** Erro, detalhe e edição vindos da lista embutida de cadastrados. */
        aoErro: (mensagem: string) => void;
        aoDetalhar: (dados: DadosDetalhe, gatilho: HTMLElement) => void;
        aoEditar: (entidade: Entidade, id: number) => void;
    } = $props();

    // Recarrega a lista embutida depois de salvar ou excluir um cadastro.
    let versaoListas = $state(0);

    // Modalidade: código, modalidade de fluxo e perguntas. Perguntas têm tipo e enunciado; alternativas só nos tipos que pedem.
    type TipoPergunta = 'curta' | 'longa' | 'alternativas5' | 'numerica' | 'escala10' | 'likert5' | 'rotulo';
    const rotulosPergunta: Record<TipoPergunta, string> = {
        curta: 'Resposta curta',
        longa: 'Resposta longa',
        alternativas5: '5 alternativas',
        numerica: 'Entrada numérica',
        escala10: 'Pontuação de 1 a 10',
        likert5: 'Likert 5',
        rotulo: 'Rótulo',
    };
    /** Pergunta da modalidade escolhida, mostrada somente leitura no modal da enquete. */
    type PerguntaLeitura = { tipo: string; pagina: number; enunciado: string; alternativas: string[] };
    /** Pergunta em edição na modalidade: a página é a posição dela no questionário. */
    type PerguntaModalidadeForm = { tipo: TipoPergunta; enunciado: string; alternativas: string[]; pagina: number };
    let nomeModalidade = $state('');
    let codigoModalidade = $state('');
    let perguntas = $state<PerguntaModalidadeForm[]>([]);
    // Páginas da modalidade: primeiro se cria a página, depois as perguntas entram nela.
    // Sem página criada o botão de adicionar pergunta fica indisponível.
    let totalPaginas = $state(0);
    /** Página aberta no modal de perguntas; 0 quando a modalidade ainda não tem página. */
    let paginaAtual = $state(0);
    let perguntasAbertas = $state(false);
    let dialogoPerguntas: HTMLDialogElement | undefined = $state();
    /**
     * Modal "Abrir enquete": unidade didática, destinatários, período e as ações
     * Limpar/Encaminhar ficam num <dialog> aberto pelo botão no fim do card
     * Modalidade e fluxo. O diálogo fica dentro do <form>, então o Encaminhar
     * continua sendo o submit com a validação nativa de todos os campos.
     */
    let enqueteAberta = $state(false);
    /**
     * Páginas da modalidade escolhida, com o número de cada pergunta na ordem do
     * questionário (o rótulo não conta, `numerosDasPerguntas`).
     */
    let paginasModalidade = $derived.by(() => {
        const lista = modalidadesLista.find((m) => m.id === Number(modalidadeId))?.perguntas ?? [];
        const numeros = numerosDasPerguntas(lista);
        const paginas = new Map<number, { pergunta: PerguntaLeitura; numero: number }[]>();
        lista.forEach((pergunta, indice) => {
            const itens = paginas.get(pergunta.pagina) ?? [];
            itens.push({ pergunta, numero: numeros[indice] });
            paginas.set(pergunta.pagina, itens);
        });
        return [...paginas.entries()].sort(([a], [b]) => a - b)
            .map(([pagina, itens]) => ({ pagina, itens }));
    });
    let dialogoEnquete: HTMLDialogElement | undefined = $state();
    let gatilhoEnquete: HTMLElement | null = null;
    /** Página aguardando a confirmação da exclusão (a remoção apaga as perguntas dela). */
    let paginaRemover = $state(0);
    let tipoNova = $state<TipoPergunta>('curta');
    // Modalidade de fluxo da modalidade de enquete: define a fila de tarefas da enquete encaminhada.
    // A lista só traz os tipos marcados para **Enquete** (`enquete_listar`).
    let tipoFluxoModalidadeId = $state(0);
    // Modalidade de fluxo gravada na modalidade em edição: continua na lista mesmo
    // marcada "Fora do fluxo", para o campo não abrir vazio.
    let tipoGravadoModalidade = $state(0);
    // Booleano da modalidade de enquete, padrão Não (false).
    let arquivadoModalidade = $state(false);
    // Perfis que veem a modalidade na escolha da enquete (vazio = todos).
    let perfisModalidade = $state<string[]>([]);
    // Modalidade de check-list herdada pela enquete encaminhada (0 = sem, §11).
    let checklistModalidadeId = $state(0);
    // Metadados curriculares opcionais da modalidade (cursos, unidades, ementas e conteúdos).
    let metaCursoIds = $state<number[]>([]);
    let metaUnidadeIds = $state<number[]>([]);
    let metaEmentaIds = $state<number[]>([]);
    let metaConteudoIds = $state<number[]>([]);
    let totalMetadados = $derived(metaCursoIds.length + metaUnidadeIds.length + metaEmentaIds.length
        + metaConteudoIds.length);

    /** Zera os metadados curriculares da modalidade (novo cadastro, cancelar, depois de salvar). */
    function limparMetadados(): void {
        metaCursoIds = [];
        metaUnidadeIds = [];
        metaEmentaIds = [];
        metaConteudoIds = [];
    }

    // Enquete: modalidade (dropdown, 1 seleção), código gerado, subturmas (multiseleção) e datas.
    let tiposLista = $state<{ id: number; name: string; title: string; tarefas: Tarefa[]; forafluxo: boolean }[]>([]);
    // Acompanhante do fluxo: pedido quando a modalidade de fluxo da modalidade
    // escolhida está marcada "Fora do fluxo" (§11). Só no encaminhamento.
    // O rótulo de cada opção é o Título (§6): o nome antigo só fica como reserva
    // para registros que ainda não foram regravados.
    let modalidadesLista = $state<{ id: number; name: string; title: string; tipoid: number;
        perguntas: PerguntaLeitura[];
        /** Check-list herdada pela enquete (nome e itens), mostrada no modal da nova enquete. */
        checklistnome: string; checklistitens: { ordem: number; texto: string }[];
        /** Metadados curriculares herdados da modalidade (títulos). */
        cursos: string[]; unidades: string[]; ementas: string[]; conteudos: string[] }[]>([]);
    // Subturmas com os usuários do snapshot: a tela mostra e ajusta os destinatários.
    let subturmasLista = $state<SubturmaOpcao[]>([]);
    let modalidadeId = $state(0);
    /** Código Enquete_ da enquete nova; na edição vem do registro e não muda. */
    let codigoEnquete = $state('');
    let subturmaids = $state<number[]>([]);
    /** Usuários da subturma retirados e usuários acrescentados na tela. */
    let removidos = $state<number[]>([]);
    let adicionados = $state<number[]>([]);
    let dataInicio = $state('');
    let dataFim = $state('');
    let anonima = $state(false);
    let assinaturaAberta = $state(false);

    // A lista de usuários vem do Moodle para mostrar o responsável de cada tarefa
    // da modalidade de fluxo na prévia e os destinatários escolhidos.
    let usuarios = $state<Usuario[]>([]);

    let erro = $state('');
    let salvando = $state(false);
    // Confirmação do Salvar da modalidade (§8); a enquete já confirma em assinaturaAberta.
    let confirmacaoModalidade = $state(false);

    onMount(async () => {
        const u = await operationApi<{ usuarios: Usuario[] }>(config.apiUrl, config.sesskey, 'usuarios_buscar');
        if (u.ok) {
            // Sem esta lista os selects de responsável pelas tarefas ficariam vazios.
            usuarios = u.usuarios.map((x) => ({ ...x, id: Number(x.id) }));
        }
        await atualizarCodigoModalidade();
        await atualizarCodigoEnquete();
        await carregarDropdownsEnquete();
    });


    /**
     * Tipos, modalidades e subturmas para os dropdowns da enquete.
     *
     * Roda no onMount e de novo ao entrar na etapa Enquete, porque o tipo, a
     * modalidade ou a subturma podem ter acabado de ser criados no drawer.
     */
    async function carregarDropdownsEnquete(reaplicar = true): Promise<void> {
        // A listagem administrativa (`enquete_listar`) é da gestão; quem só envia a
        // enquete (sem `manage`) lê o catálogo público do envio, sem os responsáveis.
        const [en, sub] = await Promise.all([
            operationApi<{
                tipos: { id: number; name: string; title: string; forafluxo?: boolean | number | string; tarefas?: { tipo: string; userid: number; usuario?: string }[] }[];
                modalidades: { id: number; name: string; title: string; tipoid: number;
                    perguntas?: { tipo: string; pagina?: number; enunciado?: string; alternativas?: string[] }[];
                    checklistnome?: string; checklistitens?: { ordem?: number; texto: string }[];
                    cursos?: string[]; unidades?: string[]; ementas?: string[]; conteudos?: string[] }[];
            }>(
                config.apiUrl, config.sesskey,
                config.podeGerirEnquete === true ? 'enquete_listar' : 'enquete_catalogo',
                // `escolha` recorta as modalidades pelos perfis de cada uma: a nova
                // enquete só oferece as modalidades que o perfil do usuário vê (§11).
                { escolha: true },
            ),
            operationApi<{
                registros: { id: number; name: string; userids: string }[];
            }>(config.apiUrl, config.sesskey, 'listar', { tipo: 'subturma' }),
        ]);
        if (en.ok) {
            // A fila da modalidade de fluxo vem junto: a modalidade e a nova enquete mostram
            // a prévia do fluxo do tipo escolhido.
            tiposLista = en.tipos.map((t) => ({
                id: Number(t.id),
                name: t.name,
                title: t.title,
                // `enquete_listar` traz o registro cru ("0"/"1"); o catálogo, booleano.
                forafluxo: t.forafluxo === true || Number(t.forafluxo ?? 0) === 1,
                tarefas: (t.tarefas ?? []).map((tarefa) => ({
                    tipo: tarefa.tipo === 'arquivamento' ? 'arquivamento' : 'analise',
                    userid: Number(tarefa.userid),
                    usuario: tarefa.usuario,
                })),
            }));
            modalidadesLista = en.modalidades.map((m) => ({
                id: Number(m.id),
                name: m.name,
                title: m.title,
                tipoid: Number(m.tipoid ?? 0),
                perguntas: (m.perguntas ?? []).map((p) => ({
                    tipo: String(p.tipo ?? ''),
                    pagina: Math.max(1, Number(p.pagina ?? 1)),
                    enunciado: String(p.enunciado ?? ''),
                    alternativas: (p.alternativas ?? []).map(String),
                })),
                checklistnome: String(m.checklistnome ?? ''),
                checklistitens: (m.checklistitens ?? []).map((item, indice) => ({
                    ordem: Number(item.ordem ?? indice + 1),
                    texto: String(item.texto ?? ''),
                })),
                cursos: (m.cursos ?? []).map(String),
                unidades: (m.unidades ?? []).map(String),
                ementas: (m.ementas ?? []).map(String),
                conteudos: (m.conteudos ?? []).map(String),
            }));
        }
        if (sub.ok) {
            // O snapshot de cada subturma já traz quem ela leva para a enquete.
            subturmasLista = sub.registros.map((subturma) => ({
                id: Number(subturma.id),
                nome: subturma.name,
                userids: idsDoJson(subturma.userids),
            }));
        }
        // Os selects só aceitam o valor depois que as opções existem: reaplica a edição aqui.
        if (reaplicar && registro) aplicarRegistro(registro);
    }

    // O drawer mantém o componente montado entre as etapas: sem esta recarga a
    // etapa Enquete continuaria com os tipos e modalidades carregados na abertura.
    let dropdownsDaEtapaEnquete = true;
    $effect(() => {
        if (entidade !== 'enquete') {
            dropdownsDaEtapaEnquete = false;
            return;
        }
        if (dropdownsDaEtapaEnquete) return;
        dropdownsDaEtapaEnquete = true;
        // Só atualiza as opções: os campos já preenchidos pelo usuário ficam como estão.
        void carregarDropdownsEnquete(false);
    });

    /** Converte um campo JSON de ids (subturma/userids) em lista de números. */
    function idsDoJson(valor?: string): number[] {
        try {
            const lista = JSON.parse(valor ?? '[]');
            return Array.isArray(lista) ? lista.map(Number).filter((n) => n > 0) : [];
        } catch {
            return [];
        }
    }

    /** Nome do usuário usando a lista já carregada no onMount. */
    function nomeUsuario(id: number): string {
        return usuarios.find((u) => u.id === id)?.nome ?? `Usuário #${id}`;
    }

    /** Usuários (união) das subturmas escolhidas, na ordem dos snapshots. */
    function usuariosDeSubturmas(ids: number[]): number[] {
        const uniao: number[] = [];
        for (const subturma of subturmasLista) {
            if (!ids.includes(subturma.id)) continue;
            for (const uid of subturma.userids) {
                if (!uniao.includes(uid)) uniao.push(uid);
            }
        }
        return uniao;
    }

    /** Converte timestamp em aaaa-mm-dd no fuso do navegador (valor de input type=date). */
    /** Preenche a etapa atual com o registro vindo da lista (Editar). */
    function aplicarRegistro(r: DetalheEnquete): void {
        erro = '';
        if (r.entidade === 'modalidade') {
            nomeModalidade = r.name ?? '';
            // O código do registro em edição não pode ser trocado pelo próximo da etapa.
            geracaoCodigoModalidade++;
            codigoModalidade = r.title ?? '';
            tipoFluxoModalidadeId = Number(r.tipoid ?? 0);
            tipoGravadoModalidade = tipoFluxoModalidadeId;
            perfisModalidade = [...(r.perfis ?? [])];
            checklistModalidadeId = Number(r.informemodalidadeid ?? 0);
            const meta = r as { cursoids?: unknown[]; unidadeids?: unknown[]; ementaids?: unknown[]; conteudoids?: unknown[] };
            metaCursoIds = (meta.cursoids ?? []).map(Number);
            metaUnidadeIds = (meta.unidadeids ?? []).map(Number);
            metaEmentaIds = (meta.ementaids ?? []).map(Number);
            metaConteudoIds = (meta.conteudoids ?? []).map(Number);
            arquivadoModalidade = estaArquivado((r as { arquivado?: unknown }).arquivado);
            perguntas = (r.perguntas ?? []).map((p) => ({
                tipo: p.tipo as TipoPergunta,
                enunciado: p.enunciado,
                alternativas: [...(p.alternativas ?? [])],
                pagina: Number(p.pagina ?? 1),
            }));
            // As páginas vêm das perguntas gravadas: a última página usada é a última da modalidade.
            totalPaginas = perguntas.reduce((maior, p) => Math.max(maior, p.pagina), 0);
            paginaAtual = totalPaginas > 0 ? 1 : 0;
            return;
        }
        // O código da enquete em edição não pode ser trocado pelo próximo da etapa.
        geracaoCodigoEnquete++;
        codigoEnquete = r.title ?? '';
        modalidadeId = Number(r.modalidadeid ?? 0);
        subturmaids = (r.subturmaids ?? []).map(Number);
        // O gravado é a lista final: a diferença para os usuários da subturma
        // reconstrói o que foi removido e o que foi acrescentado.
        const finais = (r.userids ?? []).map(Number);
        const daSubturma = usuariosDeSubturmas(subturmaids);
        removidos = daSubturma.filter((uid) => !finais.includes(uid));
        adicionados = finais.filter((uid) => !daSubturma.includes(uid));
        dataInicio = paraInputData(r.datainicio);
        dataFim = paraInputData(r.datafim);
        anonima = Boolean(r.anonima);
    }

    // Aplica o registro uma vez por id; a lista só troca o registro ao clicar em Editar.
    let idAplicado = 0;
    $effect(() => {
        const r = registro;
        if (!r || r.id === idAplicado) return;
        idAplicado = r.id;
        aplicarRegistro(r);
    });

    /** Cancela a edição: limpa a etapa, volta ao modo Novo e devolve o registro ao App. */
    /** Limpa a etapa da enquete para encaminhar outra. */
    function limparEnquete(): void {
        modalidadeId = 0;
        subturmaids = [];
        removidos = [];
        adicionados = [];
        dataInicio = '';
        dataFim = '';
        anonima = false;
        idAplicado = 0;
        void atualizarCodigoEnquete();
    }

    function cancelar(): void {
        erro = '';
        idAplicado = 0;
        if (entidade === 'modalidade') {
            nomeModalidade = '';
            tipoFluxoModalidadeId = 0;
        tipoGravadoModalidade = 0;
            tipoGravadoModalidade = 0;
            perfisModalidade = [];
            checklistModalidadeId = 0;
            limparMetadados();
            arquivadoModalidade = false;
            perguntas = [];
            totalPaginas = 0;
            paginaAtual = 0;
            perguntasAbertas = false;
            void atualizarCodigoModalidade();
        } else {
            modalidadeId = 0;
            subturmaids = [];
            removidos = [];
            adicionados = [];
            dataInicio = '';
            dataFim = '';
            anonima = false;
            void atualizarCodigoEnquete();
        }
        aoCancelar?.();
    }

    /** Limpa a modalidade de enquete sem fechar o drawer. */
    function limparModalidade(): void {
        nomeModalidade = '';
        tipoFluxoModalidadeId = 0;
        tipoGravadoModalidade = 0;
        perfisModalidade = [];
        checklistModalidadeId = 0;
        limparMetadados();
        arquivadoModalidade = false;
        perguntas = [];
        totalPaginas = 0;
        paginaAtual = 0;
        perguntasAbertas = false;
        erro = '';
        void atualizarCodigoModalidade();
    }

    /** Modalidade de fluxo da modalidade de enquete em edição ou sendo criado. */
    /**
     * Modalidades de fluxo oferecidas na modalidade de enquete: todas as da
     * modalidade — "Fora do fluxo" é só do formulário (§11) e não muda a enquete.
     */
    const tiposModalidade = $derived(tiposLista);
    const tipoFluxoDoModalidade = $derived(tiposLista.find((tipo) => tipo.id === tipoFluxoModalidadeId) ?? null);

    /** Modalidade escolhida na etapa Enquete; a modalidade de fluxo dele define a fila. */
    const modalidadeSelecionado = $derived(modalidadesLista.find((m) => m.id === modalidadeId) ?? null);

    /** Fila da modalidade de fluxo escolhida, para a prévia do fluxo. */
    const fluxoSelecionado = $derived(
        tiposLista.find((tipo) => tipo.id === (modalidadeSelecionado?.tipoid ?? 0))?.tarefas ?? [],
    );

    // Respostas atrasadas do próximo código não podem sobrescrever o código
    // da modalidade ou da enquete que está sendo editado.
    let geracaoCodigoModalidade = 0;
    let geracaoCodigoEnquete = 0;

    /** Perguntas da página aberta no modal: cada página mostra só as suas. */
    const perguntasDaPagina = $derived(perguntas.filter((p) => p.pagina === paginaAtual));

    // O <dialog> nativo é a camada modal do perguntas: showModal/close seguem o estado.
    $effect(() => {
        if (!dialogoPerguntas) return;
        if (perguntasAbertas && !dialogoPerguntas.open) {
            dialogoPerguntas.showModal();
        } else if (!perguntasAbertas && dialogoPerguntas.open) {
            dialogoPerguntas.close();
        }
    });

    // showModal/close seguem o estado; sem modalidade (Limpar, gravação) o modal sai.
    $effect(() => {
        if (modalidadeId <= 0) enqueteAberta = false;
        if (!dialogoEnquete) return;
        if (enqueteAberta && !dialogoEnquete.open) {
            dialogoEnquete.showModal();
        } else if (!enqueteAberta && dialogoEnquete.open) {
            dialogoEnquete.close();
        }
    });

    function abrirEnquete(evento: MouseEvent): void {
        gatilhoEnquete = evento.currentTarget as HTMLElement;
        erro = '';
        enqueteAberta = true;
    }

    /** Fecha o modal da enquete e devolve o foco ao botão "Abrir enquete" (§17). */
    function fecharEnquete(): void {
        enqueteAberta = false;
        if (dialogoEnquete?.open) {
            dialogoEnquete.close();
        }
        if (gatilhoEnquete?.isConnected) {
            gatilhoEnquete.focus();
        }
    }

    /** Abre o modal de perguntas; sem página criada ele só oferece criar a primeira. */
    function abrirPerguntas(): void {
        if (totalPaginas > 0) {
            paginaAtual = Math.min(Math.max(1, paginaAtual), totalPaginas);
        }
        perguntasAbertas = true;
    }

    function fecharPerguntas(): void {
        perguntasAbertas = false;
        // O Esc do <dialog> nativo não passa por aqui: fecha pelo estado e mantém o botão coerente.
        if (dialogoPerguntas?.open) {
            dialogoPerguntas.close();
        }
    }

    /** Cria a página seguinte: é pré-requisito para inserir perguntas. */
    function novaPagina(): void {
        totalPaginas += 1;
        paginaAtual = totalPaginas;
        erro = '';
    }

    function irParaPagina(pagina: number): void {
        if (totalPaginas === 0) return;
        paginaAtual = Math.min(Math.max(1, pagina), totalPaginas);
    }

    /** Remove a página aberta; com perguntas nela, confirma antes (perde os itens). */
    function pedirRemoverPagina(): void {
        if (totalPaginas === 0) return;
        if (perguntas.some((p) => p.pagina === paginaAtual)) {
            paginaRemover = paginaAtual;
            return;
        }
        removerPagina(paginaAtual);
    }

    function removerPagina(pagina: number): void {
        // As páginas são a ordem do questionário: as seguintes sobem uma posição.
        perguntas = perguntas
            .filter((p) => p.pagina !== pagina)
            .map((p) => (p.pagina > pagina ? { ...p, pagina: p.pagina - 1 } : p));
        totalPaginas = Math.max(0, totalPaginas - 1);
        paginaAtual = totalPaginas === 0 ? 0 : Math.min(pagina, totalPaginas);
        paginaRemover = 0;
    }

    /** Adiciona uma pergunta na página aberta. Sem página criada não há onde inserir. */
    function adicionarPergunta(): void {
        if (totalPaginas === 0) {
            erro = 'Crie uma página antes de adicionar perguntas.';
            return;
        }
        erro = '';
        const alternativas = tipoNova === 'alternativas5' ? ['', '', '', '', ''] : [];
        perguntas = [...perguntas, { tipo: tipoNova, enunciado: '', alternativas, pagina: paginaAtual }];
    }

    function removerPergunta(alvo: PerguntaModalidadeForm): void {
        perguntas = perguntas.filter((p) => p !== alvo);
    }

    /** Exclusão na lista embutida: recarrega os cadastros e avisa pelo toast. */
    function excluiu(mensagem: string): void {
        versaoListas++;
        aoSalvo(mensagem);
    }

    /**
     * Numeração da pergunta na modalidade, como o respondente a vê: o rótulo é
     * texto de apoio e não conta, então a sequência não abre buraco no meio.
     */
    function numeroPergunta(alvo: PerguntaModalidadeForm): number {
        return contarPerguntas(perguntas.slice(0, perguntas.indexOf(alvo) + 1));
    }

    /** Abre a confirmação da modalidade antes de gravar. */
    // Modalidade no padrão do plano de aprendizagem (CadastroPlano): números da
    // barra e dos indicadores.
    let camposModalidade = $derived(
        [Number(tipoFluxoModalidadeId) > 0, contarPerguntas(perguntas) > 0, Number(checklistModalidadeId) > 0]
            .filter(Boolean).length,
    );

    function pedirConfirmacaoModalidade(evento: SubmitEvent): void {
        evento.preventDefault();
        if (salvando) return;
        confirmacaoModalidade = true;
    }

    async function salvarModalidade(): Promise<void> {
        erro = '';
        if (!tipoFluxoModalidadeId) {
            erro = 'Escolha a modalidade de fluxo: ela define as tarefas da enquete.';
            return;
        }
        if (totalPaginas === 0) {
            erro = 'Crie ao menos uma página e insira as perguntas nela.';
            return;
        }
        if (perguntas.length === 0) {
            erro = 'Adicione ao menos uma pergunta à modalidade.';
            return;
        }
        // As perguntas ficam no modal, fora do <form>: a validação nativa não
        // alcança esses campos, então a checagem é feita aqui antes de enviar.
        if (perguntas.some((p) => !p.enunciado.trim())) {
            erro = 'Preencha o enunciado de todas as perguntas.';
            return;
        }
        if (perguntas.some((p) => p.tipo === 'alternativas5' && p.alternativas.some((a) => !a.trim()))) {
            erro = 'Preencha as 5 alternativas de cada pergunta de 5 alternativas.';
            return;
        }
        salvando = true;
        const editando = registro?.entidade === 'modalidade';
        const r = await operationApi(config.apiUrl, config.sesskey, 'enquete_salvar', {
            entidade: 'modalidade',
            ...(editando ? { id: registro!.id } : {}),
            name: nomeModalidade,
            title: codigoModalidade,
            // O formulário não pede descrição: ao editar, a já gravada é mantida.
            
            tipoid: tipoFluxoModalidadeId,
            arquivado: arquivadoModalidade,
            perfis: perfisModalidade,
            informemodalidadeid: checklistModalidadeId,
            cursoids: metaCursoIds,
            unidadeids: metaUnidadeIds,
            ementaids: metaEmentaIds,
            conteudoids: metaConteudoIds,
            perguntas,
        });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        versaoListas++;
        aoSalvo(editando ? 'Modalidade de enquete atualizado.' : 'Modalidade de enquete salva.');
        nomeModalidade = '';
        tipoFluxoModalidadeId = 0;
        tipoGravadoModalidade = 0;
        perfisModalidade = [];
        checklistModalidadeId = 0;
        limparMetadados();
        arquivadoModalidade = false;
        perguntas = [];
        totalPaginas = 0;
        paginaAtual = 0;
        perguntasAbertas = false;
        await atualizarCodigoModalidade();
    }

    /** Pede confirmação antes de encaminhar a enquete (assinatura, §9 do pedido). */
    function pedirAssinatura(evento: SubmitEvent): void {
        evento.preventDefault();
        erro = '';
        assinaturaAberta = true;
    }

    /** Grava a enquete depois da confirmação. Na criação, o código é gerado pelo backend (Enquete_). */
    async function confirmarEnquete(): Promise<void> {
        assinaturaAberta = false;
        erro = '';
        salvando = true;
        const editando = registro?.entidade === 'enquete';
        const r = await operationApi(config.apiUrl, config.sesskey, 'enquete_salvar', {
            entidade: 'enquete',
            ...(editando ? { id: registro!.id } : {}),
            title: codigoEnquete,
            modalidadeid: modalidadeId,
            subturmaids,
            removidos,
            adicionados,
            datainicio: dataInicio,
            datafim: dataFim,
            anonima,
        });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        versaoListas++;
        enqueteAberta = false;
        aoSalvo(editando ? 'Enquete atualizada.' : 'Enquete encaminhada.');
        subturmaids = [];
        removidos = [];
        adicionados = [];
        dataInicio = '';
        dataFim = '';
        anonima = false;
        // O App limpa o registro em edição; a etapa volta ao modo Novo com o próximo código.
        idAplicado = 0;
        modalidadeId = 0;
        await atualizarCodigoEnquete();
    }

    /** Última chave (data + subturmas) usada para sugerir o Título da enquete. */
    let chaveSugestaoTitulo = '';

    /**
     * Título automático da enquete nova: `<data de abertura>_<título da subturma>_`
     * + 4 números crescentes (§6). O formato é montado no servidor; a tela manda a
     * data de abertura e as subturmas escolhidas.
     */
    async function atualizarCodigoEnquete(): Promise<void> {
        const minha = ++geracaoCodigoEnquete;
        const r = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey,
            'enquete_proximo_codigo', { entidade: 'enquete', datainicio: dataInicio, subturmaids });
        if (minha !== geracaoCodigoEnquete) return;
        if (r.ok) codigoEnquete = r.codigo;
    }

    // A sugestão depende da data de abertura e da subturma: refaz quando elas mudam
    // (o contador de geração descarta a resposta atrasada). Em edição o Título
    // gravado prevalece e a sugestão não roda.
    $effect(() => {
        if (registro?.entidade === 'enquete') return;
        const chave = `${dataInicio}|${subturmaids.join(',')}`;
        if (chave === chaveSugestaoTitulo) return;
        chaveSugestaoTitulo = chave;
        void atualizarCodigoEnquete();
    });

    /** Código automático da modalidade de enquete, somente leitura na tela. */
    async function atualizarCodigoModalidade(): Promise<void> {
        const minha = ++geracaoCodigoModalidade;
        const r = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey, 'enquete_proximo_codigo', { entidade: 'modalidade' });
        if (minha !== geracaoCodigoModalidade) return;
        if (r.ok) codigoModalidade = r.codigo;
    }

</script>

{#snippet iconeModalidade()}<OrderedListOutline />{/snippet}

<div class="gs-acesso">
{#if entidade === 'modalidade'}
    <!-- Modalidade de enquete no padrão do plano de aprendizagem: casca
         CadastroPlano (gs-pa-*). A enquete continua no cartão abaixo. -->
    <CadastroPlano idTitulo="gs-enq-modalidade-titulo"
        titulo={registro ? `Editar modalidade de enquete: ${codigoModalidade}` : 'Nova modalidade de enquete'}
        raiz="Modalidade de enquete" icone={iconeModalidade}
        selos={[
            { texto: registro ? 'Em edição' : 'Novo cadastro', tom: registro ? 'aviso' : 'info' },
            tipoFluxoDoModalidade ? { texto: tipoFluxoDoModalidade.title, tom: 'info' } : { texto: 'Sem modalidade de fluxo', tom: 'aviso' },
            { texto: `${totalPaginas} página(s) · ${contarPerguntas(perguntas)} pergunta(s)`, tom: contarPerguntas(perguntas) > 0 ? 'neutro' : 'aviso' },
            { texto: Number(checklistModalidadeId) > 0 ? 'Com check-list' : 'Sem check-list', tom: 'neutro' },
            { texto: totalMetadados > 0 ? `${totalMetadados} metadado(s) curricular(es)` : 'Sem metadados curriculares', tom: 'neutro' },
            { texto: arquivadoModalidade ? 'Arquivado' : 'Ativo', tom: arquivadoModalidade ? 'neutro' : 'sucesso' },
        ]}
        preenchidos={camposModalidade} campos={3}
        seletor={perguntasModalidade} tituloSeletor="Perguntas da modalidade"
        quadros={[{ titulo: 'Fluxo herdado, check-list e perfis', conteudo: fluxoChecklistPerfis },
            { titulo: 'Metadados curriculares', conteudo: metadadosModalidade }]}
        indicadores={[
            { rotulo: 'Páginas', texto: String(totalPaginas) },
            { rotulo: 'Perguntas', texto: String(contarPerguntas(perguntas)) },
            { rotulo: 'Campos', texto: `${camposModalidade} / 3`, percentual: Math.round((camposModalidade * 100) / 3) },
        ]}
        topo={topoModalidade} acoes={acoesModalidade} aoEnviar={pedirConfirmacaoModalidade}>
        {#snippet dados()}
            <!-- Título no próprio formulário (exceção ao §6). -->
            <CampoTitulo id="enq-modalidade-titulo-campo" bind:valor={codigoModalidade} prefixo="Modalidade_de_enquete_" ajuda={false} />
            <label class="sys-label" for="enq-modalidade-tipo">Modalidade de fluxo</label>
            <select id="enq-modalidade-tipo" class="sys-selecao" required bind:value={tipoFluxoModalidadeId}>
                <option value={0} disabled>Escolha a modalidade de fluxo</option>
                {#each tiposModalidade as tipo (tipo.id)}
                    <option value={tipo.id}>{tipo.title}</option>
                {/each}
            </select>
            {#if tiposModalidade.length === 0}
                <p class="sys-vazio">
                    Nenhuma modalidade de fluxo marcada para Enquete (fora as marcadas “Fora do fluxo”). Cadastre uma em
                    <strong>Modalidade de fluxo, check-list e legenda</strong>.
                </p>
            {/if}
            <CampoArquivado id="enq-modalidade-arquivado" bind:arquivado={arquivadoModalidade} />
        {/snippet}
    </CadastroPlano>
{:else}
    <details class="sys-cartao gs-novo-card" open>
    <summary class="gs-acesso-hero gs-novo-resumo">
        <span class="gs-acesso-icone" aria-hidden="true"><ClipboardListOutline /></span>
        <div class="gs-acesso-chamada">
            <h3 id="gs-enq-titulo">{registro ? 'Editar enquete' : 'Nova enquete'}</h3>
        </div>
        <span class="gs-novo-seta" aria-hidden="true"><ChevronDownOutline /></span>
    </summary>

    <div class="sys-cartao-corpo gs-novo-corpo">
    {#if erro}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {/if}

    {#if registro}
        <!-- O formulário do Novo e o de edição são o mesmo: a faixa vermelha
             avisa que o Salvar substitui o cadastro em edição. -->
        <AvisoEdicao {registro} />
    {/if}

    {#if entidade === 'enquete'}
        <form class="gs-acesso-form" aria-labelledby="gs-enq-titulo" onsubmit={pedirAssinatura}>
            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">1</span> Modalidade e fluxo
                </legend>
                <label class="sys-label" for="enq-modalidade-sel">Modalidade</label>
                <select id="enq-modalidade-sel" class="sys-selecao" required bind:value={modalidadeId}>
                    <option value={0} disabled>Escolha uma modalidade</option>
                    {#each modalidadesLista as m (m.id)}
                        <option value={m.id}>{m.title || m.name}</option>
                    {/each}
                </select>

                {#if fluxoSelecionado.length}
                    <FluxoTipo tarefas={fluxoSelecionado} rotulo="Fluxo da modalidade de fluxo"
                        nomeUsuario={nomeUsuario} />
                {/if}

                {#if modalidadeId > 0}
                    <!-- O resto da enquete abre num modal, no canto direito do card. -->
                    <div class="gs-abrir-enquete">
                        <button type="button" class="sys-botao sys-botao-primario" onclick={abrirEnquete}>
                            Abrir enquete
                        </button>
                    </div>
                {/if}
            </fieldset>

            <!-- Unidade didática, destinatários, período e as ações em modal central
                 (§6): só depois de escolhida a modalidade de enquete, de onde vêm as
                 perguntas e o fluxo. -->
            {#if modalidadeId > 0}
            <!-- Desenho do modal de Novo formulário (gs-fm-*): ícone e Fechar com X,
                 blocos numerados com a linha até a borda, check-list herdada no
                 quadro azul-claro e o conteúdo em cards com faixa azul-marinho. -->
            <dialog class="sys-caixa-dialogo gs-modal-enquete" aria-labelledby="gs-enquete-modal-titulo"
                bind:this={dialogoEnquete}
                oncancel={(evento) => {
                    evento.preventDefault();
                    fecharEnquete();
                }}>
                <div class="sys-painel-cabecalho">
                    <div class="sys-faixa-escura">
                        <h2 id="gs-enquete-modal-titulo" class="gs-fm-titulo">
                            <span class="gs-fm-icone" aria-hidden="true"><ClipboardListOutline /></span>
                            {registro ? 'Editar enquete' : 'Nova enquete'}
                        </h2>
                    </div>
                    <button type="button" class="sys-botao sys-botao-fantasma sys-botao-sm gs-fm-fechar"
                        onclick={fecharEnquete}>Fechar <CloseOutline /></button>
                </div>
                <div class="sys-cartao-corpo sys-dialogo-corpo gs-enq-modal-corpo">
                    {#if erro}
                        <!-- O erro também aparece aqui: o formulário fica atrás do modal (§7). -->
                        <Alerta tom="erro" papel="alert">{erro}</Alerta>
                    {/if}

                    <!-- 2) A modalidade escolhida, somente leitura: a check-list herdada e as
                         páginas do questionário (uma página por card). -->
                    <fieldset class="gs-acesso-bloco gs-if-bloco">
                        <legend class="gs-acesso-legenda gs-if-legenda">
                            <span class="gs-acesso-numero" aria-hidden="true">2</span>
                            <span>Informações da enquete</span>
                        </legend>
                        <section class="gs-fm-checklist" aria-labelledby="enq-checklist-titulo">
                            <span class="gs-fm-checklist-icone" aria-hidden="true"><ClipboardCheckOutline /></span>
                            <div class="gs-fm-checklist-texto">
                                {#if (modalidadeSelecionado?.checklistitens ?? []).length > 0}
                                    <h3 id="enq-checklist-titulo" class="gs-fm-checklist-titulo">
                                        Check-list herdada{modalidadeSelecionado?.checklistnome ? ` “${modalidadeSelecionado.checklistnome}”` : ''}
                                    </h3>
                                    <ol class="gs-fm-checklist-lista">
                                        {#each modalidadeSelecionado?.checklistitens ?? [] as item (item.ordem)}
                                            <li>{item.texto}</li>
                                        {/each}
                                    </ol>
                                {:else}
                                    <h3 id="enq-checklist-titulo" class="gs-fm-checklist-titulo">Check-list</h3>
                                    <p class="sys-muted">A modalidade de enquete escolhida não tem check-list.</p>
                                {/if}
                            </div>
                        </section>

                        {#if paginasModalidade.length === 0}
                            <p class="sys-muted">A modalidade não tem perguntas cadastradas.</p>
                        {:else}
                            <div class="gs-fm-colunas">
                                {#each paginasModalidade as pagina (pagina.pagina)}
                                    <section class="gs-fm-coluna" aria-labelledby={`enq-pagina-${pagina.pagina}`}>
                                        <h3 class="gs-fm-coluna-cabecalho" id={`enq-pagina-${pagina.pagina}`}>
                                            <span class="gs-fm-coluna-icone" aria-hidden="true"><FileLinesOutline /></span>
                                            Página {pagina.pagina}
                                            <span class="gs-enq-contagem">· {contarPerguntas(pagina.itens.map((i) => i.pergunta))} pergunta(s)</span>
                                        </h3>
                                        <div class="gs-fm-coluna-corpo">
                                            <ol class="gs-lista-perguntas">
                                                {#each pagina.itens as { pergunta, numero }, indice (indice)}
                                                    <li>
                                                        {#if ehRotulo(pergunta)}
                                                            <p class="gs-pergunta-rotulo">{pergunta.enunciado}</p>
                                                        {:else}
                                                            <p><strong>{numero}.</strong> {pergunta.enunciado}
                                                                <span class="sys-muted">· {rotulosPergunta[pergunta.tipo as TipoPergunta] ?? pergunta.tipo}</span></p>
                                                            {#if pergunta.tipo === 'alternativas5' && pergunta.alternativas.length > 0}
                                                                <ul class="gs-alternativas-leitura">
                                                                    {#each pergunta.alternativas as alternativa, j (j)}
                                                                        <li>{alternativa}</li>
                                                                    {/each}
                                                                </ul>
                                                            {/if}
                                                        {/if}
                                                    </li>
                                                {/each}
                                            </ol>
                                        </div>
                                    </section>
                                {/each}
                            </div>
                        {/if}
                    </fieldset>

                    <!-- 3) O que quem encaminha preenche: unidade didática e período lado a
                         lado e, abaixo, os destinatários (a lista é larga). -->
                    <fieldset class="gs-acesso-bloco gs-if-bloco">
                        <legend class="gs-acesso-legenda gs-if-legenda">
                            <span class="gs-acesso-numero" aria-hidden="true">3</span>
                            <span>Metadados, destinatários e período</span>
                        </legend>
                        <div class="gs-fm-colunas">
                            <section class="gs-fm-coluna" aria-labelledby="enq-secao-metadados">
                                <h3 class="gs-fm-coluna-cabecalho" id="enq-secao-metadados">
                                    <span class="gs-fm-coluna-icone" aria-hidden="true"><BookOpenOutline /></span>
                                    Metadados curriculares
                                </h3>
                                <!-- Herdados da modalidade de enquete, somente leitura: a enquete
                                     não escolhe curso, unidade, ementa nem conteúdo. -->
                                <dl class="gs-fm-coluna-corpo gs-enq-metadados">
                                    {#each [
                                        ['Cursos', modalidadeSelecionado?.cursos ?? []],
                                        ['Unidades didáticas', modalidadeSelecionado?.unidades ?? []],
                                        ['Ementas', modalidadeSelecionado?.ementas ?? []],
                                        ['Conteúdos curriculares', modalidadeSelecionado?.conteudos ?? []],
                                    ] as [rotulo, lista] (rotulo)}
                                        <dt class="sys-label">{rotulo}</dt>
                                        <dd>{(lista as string[]).join(', ') || SEM_DATA}</dd>
                                    {/each}
                                </dl>
                            </section>
                            <section class="gs-fm-coluna" aria-labelledby="enq-secao-periodo">
                                <h3 class="gs-fm-coluna-cabecalho" id="enq-secao-periodo">
                                    <span class="gs-fm-coluna-icone" aria-hidden="true"><CalendarWeekOutline /></span>
                                    Período de resposta
                                </h3>
                                <div class="gs-fm-coluna-corpo">
                                    <label class="sys-label" for="enq-inicio">
                                        Data de abertura<span class="gs-fm-obrigatorio" aria-hidden="true"> *</span>
                                    </label>
                                    <input id="enq-inicio" class="sys-campo" type="date" required bind:value={dataInicio} />

                                    <label class="sys-label" for="enq-fim">
                                        Data de encerramento<span class="gs-fm-obrigatorio" aria-hidden="true"> *</span>
                                    </label>
                                    <input id="enq-fim" class="sys-campo" type="date" required bind:value={dataFim} />

                                    <label class="sys-label"><input type="checkbox" bind:checked={anonima} /> Anônima</label>
                                </div>
                            </section>
                        </div>
                        <section class="gs-fm-coluna gs-enq-destinatarios" aria-labelledby="enq-secao-destinatarios">
                            <h3 class="gs-fm-coluna-cabecalho" id="enq-secao-destinatarios">
                                <span class="gs-fm-coluna-icone" aria-hidden="true"><UsersOutline /></span>
                                Destinatários
                            </h3>
                            <div class="gs-fm-coluna-corpo">
                                <DestinatariosEnquete subturmas={subturmasLista} {usuarios}
                                    bind:subturmaids bind:removidos bind:adicionados />
                            </div>
                        </section>
                    </fieldset>

                    <div class="sys-dialogo-rodape gs-fm-rodape">
                        {#if registro}
                            <button type="button" class="sys-botao sys-botao-contorno" onclick={() => {
                                fecharEnquete();
                                cancelar();
                            }}>Cancelar</button>
                        {:else}
                            <button type="button" class="sys-botao sys-botao-contorno" onclick={limparEnquete}>Limpar</button>
                        {/if}
                        <button type="submit" class="sys-botao sys-botao-primario" disabled={salvando} aria-busy={salvando}>
                            {registro ? 'Salvar' : 'Encaminhar enquete'}
                        </button>
                    </div>
                </div>
            </dialog>
            {/if}
        </form>
    {/if}

    </div>
    </details>
{/if}
</div>

{#snippet topoModalidade()}
    {#if erro}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {/if}
    {#if registro}
        <!-- O formulário do Novo e o de edição são o mesmo: a faixa vermelha
             avisa que o Salvar substitui o cadastro em edição. -->
        <AvisoEdicao {registro} />
    {/if}
{/snippet}

{#snippet perguntasModalidade()}
    <section class="gs-perguntas-resumo" aria-label="Perguntas da modalidade">
        <!-- Sem páginas o resumo não aparece: o botão ao lado já traz a ação. -->
        {#if totalPaginas > 0}
            <p class="sys-muted">
                {totalPaginas} {totalPaginas === 1 ? 'página' : 'páginas'} ·
                {contarPerguntas(perguntas)} {contarPerguntas(perguntas) === 1 ? 'pergunta' : 'perguntas'}
            </p>
        {/if}
        <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" onclick={abrirPerguntas}>
            {totalPaginas === 0 ? 'Criar páginas e perguntas' : 'Gerenciar perguntas'}
        </button>
    </section>
{/snippet}

{#snippet fluxoChecklistPerfis()}
    {#if tipoFluxoDoModalidade}
        <FluxoTipo tarefas={tipoFluxoDoModalidade.tarefas ?? []}
            rotulo={`Fluxo da modalidade de fluxo “${tipoFluxoDoModalidade.title}”`}
            nomeUsuario={nomeUsuario} />
    {/if}
    <!-- A enquete que escolhe esta modalidade copia os itens da check-list no
         encaminhamento e o analista os marca (§11). -->
    <SeletorChecklist {config} bind:modalidadeId={checklistModalidadeId} sufixoId="enq"
        ajuda={false} aoErro={(mensagem) => (erro = mensagem)} />
    <PerfisModalidade idBase="enq-modalidade-perfil" bind:perfis={perfisModalidade} />
{/snippet}

{#snippet metadadosModalidade()}
    <MetadadosCurriculares {config} bind:cursoids={metaCursoIds} bind:unidadeids={metaUnidadeIds}
        bind:ementaids={metaEmentaIds} bind:conteudoids={metaConteudoIds} aoErro={(mensagem) => (erro = mensagem)} />
{/snippet}

{#snippet acoesModalidade()}
    {#if registro}
        <button type="button" class="sys-botao sys-botao-contorno" onclick={cancelar}>Cancelar</button>
    {:else}
        <button type="button" class="sys-botao sys-botao-contorno" onclick={limparModalidade}>Limpar</button>
    {/if}
    <button type="submit" class="sys-botao sys-botao-primario" disabled={salvando || perguntas.length === 0} aria-busy={salvando}>Salvar</button>
{/snippet}

<!-- Perguntas da modalidade em modal central: a página é criada primeiro e as
     perguntas entram nela; Voltar/Próximo percorrem as páginas do questionário. -->
<dialog class="sys-caixa-dialogo gs-modal-perguntas" aria-labelledby="gs-perguntas-titulo"
    bind:this={dialogoPerguntas}
    oncancel={(evento) => {
        evento.preventDefault();
        fecharPerguntas();
    }}>
    <div class="sys-painel-cabecalho">
        <div class="sys-faixa-escura">
            <h2 id="gs-perguntas-titulo">Perguntas da modalidade</h2>
        </div>
        <button type="button" class="sys-botao sys-botao-fantasma sys-botao-sm" onclick={fecharPerguntas}>Fechar</button>
    </div>
    <div class="sys-cartao-corpo sys-dialogo-corpo">

        {#if erro}
            <!-- O erro também aparece aqui: o formulário fica atrás do modal. -->
            <Alerta tom="erro" papel="alert">{erro}</Alerta>
        {/if}

        {#if totalPaginas === 0}
            <!-- Sem páginas o texto de estado vazio não aparece: o botão cria a primeira. -->
            <div class="sys-dialogo-rodape">
                <button type="button" class="sys-botao sys-botao-primario" onclick={novaPagina}>Nova página</button>
            </div>
        {:else}
            <div class="gs-paginas-nav">
                <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" disabled={paginaAtual <= 1}
                    onclick={() => irParaPagina(paginaAtual - 1)}>Voltar</button>
                <span class="sys-muted" role="status">Página {paginaAtual} de {totalPaginas}</span>
                <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" disabled={paginaAtual >= totalPaginas}
                    onclick={() => irParaPagina(paginaAtual + 1)}>Próximo</button>
                <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" onclick={novaPagina}>Nova página</button>
                <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm sys-botao-perigo"
                    onclick={pedirRemoverPagina}>Remover página</button>
            </div>

            <div class="gs-perguntas">
                {#if perguntasDaPagina.length === 0}
                    <p class="sys-vazio">Nenhuma pergunta nesta página.</p>
                {/if}
                {#each perguntasDaPagina as p, i (p)}
                    <fieldset class="gs-pergunta">
                        <legend>
                            {ehRotulo(p)
                                ? 'Texto de apoio'
                                : `Pergunta ${numeroPergunta(p)} · ${rotulosPergunta[p.tipo]}`}
                        </legend>
                        <label class="sys-label" for={`enq-p-${paginaAtual}-${i}`}>Enunciado</label>
                        {#if p.tipo === 'rotulo'}
                            <textarea id={`enq-p-${paginaAtual}-${i}`} class="sys-area-texto" rows="3" required
                                bind:value={p.enunciado}></textarea>
                        {:else}
                            <input id={`enq-p-${paginaAtual}-${i}`} class="sys-campo" type="text" required
                                bind:value={p.enunciado} />
                        {/if}
                        {#if p.tipo === 'alternativas5'}
                            {#each p.alternativas as _, j}
                                <label class="sys-label" for={`enq-p-${paginaAtual}-${i}-${j}`}>Alternativa {j + 1}</label>
                                <input id={`enq-p-${paginaAtual}-${i}-${j}`} class="sys-campo" type="text" required
                                    bind:value={p.alternativas[j]} />
                            {/each}
                        {:else if p.tipo === 'escala10'}
                            <p class="sys-muted">Alternativas: 1, 2, 3, 4, 5, 6, 7, 8, 9, 10 (escolha única).</p>
                        {:else if p.tipo === 'likert5'}
                            <p class="sys-muted">
                                Alternativas (escolha única, com os pesos do relatório): Concordo totalmente (peso 5) ·
                                Concordo parcialmente (peso 4) · Nem concordo nem discordo (peso 3) ·
                                Discordo parcialmente (peso 2) · Discordo totalmente (peso 1).
                            </p>
                        {/if}
                        <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-sm"
                            onclick={() => removerPergunta(p)}>Remover pergunta</button>
                    </fieldset>
                {/each}
            </div>

            <div class="sys-dialogo-rodape">
                <select class="sys-selecao" aria-label="Tipo da nova pergunta" bind:value={tipoNova}>
                    {#each Object.entries(rotulosPergunta) as [valor, rotulo] (valor)}
                        <option value={valor}>{rotulo}</option>
                    {/each}
                </select>
                <button type="button" class="sys-botao sys-botao-contorno" onclick={adicionarPergunta}>Adicionar pergunta</button>
            </div>
        {/if}
    </div>
</dialog>

<DialogoConfirmacao
    aberto={paginaRemover > 0}
    titulo="Remover página"
    mensagem={`Remover a página ${paginaRemover} da modalidade? As perguntas dessa página também serão removidas.`}
    textoConfirmar="Remover"
    aoConfirmar={() => removerPagina(paginaRemover)}
    aoCancelar={() => (paginaRemover = 0)}
/>

<DialogoConfirmacao
    aberto={assinaturaAberta}
    titulo="Encaminhar enquete"
    mensagem="Confirmar o encaminhamento desta enquete aos destinatários escolhidos?"
    textoConfirmar="Encaminhar"
    aoConfirmar={confirmarEnquete}
    aoCancelar={() => (assinaturaAberta = false)}
>
    {#snippet detalhe()}
        <CodigoConfirmacao id="enq-codigo-confirmacao" bind:valor={codigoEnquete}
            ajuda="Gerado automaticamente como data de abertura_título da subturma_ + 4 números" />
    {/snippet}
</DialogoConfirmacao>

<DialogoConfirmacao
    aberto={confirmacaoModalidade}
    titulo="Salvar modalidade"
    mensagem={`Confirmar o cadastro da modalidade ${codigoModalidade.trim() || 'Modalidade_de_enquete_ (próximo número)'}? A gravação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={() => {
        confirmacaoModalidade = false;
        void salvarModalidade();
    }}
    aoCancelar={() => (confirmacaoModalidade = false)}
/>

<style>
    /* Resumo das perguntas no formulário: o trabalho acontece no modal. */
    .gs-perguntas-resumo {
        display: grid;
        gap: 0.35rem;
        justify-items: start;
    }
    /* Modal de perguntas: mais largo que o de confirmação, porque cada página
       traz os campos de todas as perguntas dela. */
    /* Perguntas da modalidade: 792px (720px + 10%) de largura e altura fixa de
       88% da tela, igual em todas as páginas de perguntas (o tema usa
       `fit-content`); o conteúdo maior rola por dentro. */
    .gs-modal-perguntas {
        width: min(792px, calc(100vw - 2rem));
        height: min(88vh, calc(100vh - 3rem));
        max-height: calc(100vh - 3rem);
        overflow-y: auto;
    }
    /* Voltar/Próximo das páginas do questionário, com as ações de página. */
    .gs-paginas-nav {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.5rem;
        margin: 0.75rem 0;
    }
    /* Perguntas da modalidade: uma pilha de blocos e cada pergunta no padrão do
       formulário de resposta (fieldset com borda e legenda). */
    .gs-perguntas {
        display: grid;
        gap: 0.6rem;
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
    /* A prévia do fluxo é o `FluxoTipo`, que traz o desenho e as regras. */
    /* Questionário somente leitura no modal da enquete: uma página por card
       (gs-fm-coluna). */
    .gs-enq-contagem {
        font-weight: 400;
        font-size: 0.85rem;
        opacity: 0.85;
    }
    .gs-enq-modal-corpo {
        gap: 1.25rem;
    }
    .gs-enq-destinatarios {
        min-width: 0;
    }
    .gs-lista-perguntas {
        list-style: none;
        margin: 0;
        padding: 0;
        display: grid;
        gap: 0.4rem;
    }
    .gs-lista-perguntas p {
        margin: 0;
    }
    .gs-pergunta-rotulo {
        font-style: italic;
        color: var(--sys-muted);
        white-space: pre-wrap;
    }
    .gs-alternativas-leitura {
        margin: 0.2rem 0 0 1.25rem;
        padding: 0;
    }
    /* "Abrir enquete" no fim do card Modalidade e fluxo, no canto direito. */
    .gs-abrir-enquete {
        display: flex;
        justify-content: flex-end;
    }
    /* Modal da enquete: a largura do Novo formulário (as páginas e os cards
       ficam lado a lado); o conteúdo maior rola por dentro. */
    .gs-modal-enquete {
        width: min(1120px, calc(100vw - 2rem));
        max-height: calc(100vh - 3rem);
        overflow-y: auto;
    }
</style>
