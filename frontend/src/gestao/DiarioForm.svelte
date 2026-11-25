<script lang="ts">
    import type { Snippet } from 'svelte';
    import { BookOutline, ChevronDownOutline, ClipboardCheckOutline } from 'flowbite-svelte-icons';
    import Selo from '../lib/ui/Selo.svelte';
    /**
     * Etapa Diário do atalho "Diário de instrução" (§11).
     *
     * Duplica o formulário da lista de presença com as mudanças do diário:
     *
     * - não há presença P/A;
     * - os **eventos da programação** da agenda escolhida são selecionados na
     *   **matriz agenda × evento** (`MatrizSelecaoEventos`, a mesma da lista de
     *   presença) e gravados com o diário (a aula a que a observação se refere);
     * - os **fatos observados** são as **legendas marcadas como fato observado**
     *   em Modalidade de fluxo, check-list, legenda e ações: a tela oferece as
     *   legendas direto, sem cadastro intermediário;
     * - cada discente do curso do Moodle tem uma **observação** (textarea) e o
     *   multiselect dessas legendas;
     * - o fluxo é o do tipo escolhido: o diário não troca o responsável pela
     *   primeira tarefa, então não há seleção de discente responsável.
     */
    import { onMount, untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import { chaveDoDia, isoDoDia } from '../lib/calendario';
    import { dataCurta, hojeInputData } from '../lib/datas';
    import type { ConfigApp } from '../lib/mount';
    import CodigoConfirmacao from '../lib/CodigoConfirmacao.svelte';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import FluxoTipo from './FluxoTipo.svelte';
    import MatrizSelecaoEventos from './programacao/MatrizSelecaoEventos.svelte';
    import MultiSelect from '../lib/MultiSelect.svelte';
    import Alerta from '../lib/ui/Alerta.svelte';
    import AvisoEdicao from '../lib/AvisoEdicao.svelte';
    import type {
        Agenda,
        DetalheDiario,
        DiarioResumo,
        HorarioModalidade,
        ListaPresencaEventoMoodle,
        ModalidadeDiario,
        Opcao,
        RegistroLegenda,
        TipoFluxo,
    } from '../lib/types';

    interface Estudante {
        id: number;
        nome: string;
        email: string;
        username: string;
    }

    let {
        config,
        aoSalvo,
        aoErro = () => {},
        versao = 0,
        aoDetalhar,
        registro = null,
        aoCancelar = () => {},
        aoDetalharMetodologia,
        detalhe,
        aoModal = () => {},
        eventoInicial = null,
        aoEventoInicial = () => {},
    }: {
        config: ConfigApp;
        aoSalvo: (mensagem: string) => void;
        /** Erro da exportação CSV da etapa (§16). */
        aoErro?: (mensagem: string) => void;
        /** Versão das listas do App: a lista embutida recarrega quando ela muda. */
        versao?: number;
        /** Detalhe somente leitura da lista embutida (gestão). */
        aoDetalhar?: (registro: DiarioResumo, gatilho: HTMLElement) => void;
        /** Diário carregado por Cadastrados: o formulário abre em edição. */
        registro?: DetalheDiario | null;
        /** Sai da edição e volta ao Novo. */
        aoCancelar?: () => void;
        /**
         * Abre o detalhe de uma metodologia escolhida (drawer da direita do App).
         * Sem ele (sem `view`) o botão Detalhes não aparece.
         */
        aoDetalharMetodologia?: (registro: { id: number; title: string }, gatilho: HTMLElement) => void;
        /**
         * Detalhe da metodologia desenhado **dentro** do <dialog> (§12/§21): a
         * camada modal pinta acima de qualquer z-index, então o drawer da
         * direita só aparece na frente do modal se for filho dele.
         */
        detalhe?: Snippet;
        /** Avisa o App quando a camada modal abre/fecha (o detalhe muda de lugar). */
        aoModal?: (aberto: boolean) => void;
        /**
         * Evento da programação pedido pelo link direto (`gestao.php?abrir=diario&eventoid=N`):
         * o diário novo abre com o curso, a agenda, o dia e o evento já escolhidos.
         */
        eventoInicial?: { eventoid: number; agendaid: number; data: string } | null;
        /** Avisa o App que o evento inicial foi aplicado (ele não volta a ser aplicado). */
        aoEventoInicial?: () => void;
    } = $props();

    // Edição aberta pela lista: o fluxo já copiado é preservado e a gravação
    // atualiza o snapshot do registro (não cria outro diário).
    let editandoId = $derived(registro?.id ?? 0);
    // Eventos gravados no diário em edição: a contagem do card mostra os **outros**
    // diários do evento, então o próprio não entra.
    let eventosDoDiarioEditado = $derived(new Set((registro?.eventos ?? []).map((evento) => evento.eventoid)));

    /** Outros diários de instrução já cadastrados no evento. */
    function outrosDiarios(evento: ListaPresencaEventoMoodle): number {
        const total = Number(evento.diarios ?? 0);
        return Math.max(0, total - (eventosDoDiarioEditado.has(evento.id) ? 1 : 0));
    }

    let tipos = $state<TipoFluxo[]>([]);
    // Modalidades de diário de instrução que o perfil alcança: o diário escolhe uma e
    // herda dela a modalidade de fluxo e a check-list (como o diário de rotina, §11).
    let modalidadesDiario = $state<ModalidadeDiario[]>([]);
    let modalidadeid = $state(0);
    let modalidadeSelecionada = $derived(
        modalidadesDiario.find((modalidade) => Number(modalidade.id) === Number(modalidadeid)) ?? null,
    );
    let legendas = $state<RegistroLegenda[]>([]);
    // Modalidades de legenda: o formulário avisa quando a de fatos observados não existe.
    let categorias = $state<{ id: number; tipo: string }[]>([]);
    let categoriaFatoExiste = $derived(categorias.some(
        (categoria) => categoria.tipo === 'fatoobservado'));
    // Agendas da programação; as escolhidas são as linhas da matriz.
    let agendas = $state<Agenda[]>([]);
    // Modalidades de horário: os tempos dão as colunas da matriz agenda × evento.
    let modalidades = $state<HorarioModalidade[]>([]);
    // Uma ou mais agendas do curso, como na lista de presença: a matriz mostra
    // os eventos de todas elas.
    let agendaids = $state<number[]>([]);
    // Filtro do seletor de agendas pelo curso acadêmico do cadastro da agenda
    // (etapa Agenda): 0 = nenhum curso escolhido (a agenda só aparece depois da
    // escolha), -1 = agendas sem curso. O filtro só recorta a lista; a agenda
    // continua cadastrada e volta quando o curso é escolhido de novo.
    let cursoFiltro = $state(0);
    let cursosDasAgendas = $derived.by(() => {
        const mapa = new Map<number, string>();
        for (const agenda of agendas) {
            const id = Number(agenda.cursoid ?? 0);
            if (id > 0 && !mapa.has(id)) {
                mapa.set(id, agenda.cursonome || `#${id}`);
            }
        }
        return [...mapa].map(([id, nome]) => ({ id, nome }));
    });
    let agendasFiltradas = $derived(
        cursoFiltro === 0 ? []
            : cursoFiltro === -1 ? agendas.filter((agenda) => Number(agenda.cursoid ?? 0) <= 0)
                : agendas.filter((agenda) => Number(agenda.cursoid ?? 0) === cursoFiltro),
    );
    // Opções do seletor com o curso de cada agenda: duas agendas de mesmo
    // Título em cursos diferentes precisam ser distinguíveis na escolha.
    let opcoesAgendas = $derived(agendasFiltradas.map((agenda) => ({
        id: agenda.id,
        nome: agenda.cursonome
            ? `${agenda.title || agenda.name} — ${agenda.cursonome}`
            : (agenda.title || agenda.name),
    })));

    /**
     * Troca o filtro e tira da escolha as agendas que saem da lista (ou todas,
     * quando o curso volta ao estado inicial: as agendas ficam escondidas).
     */
    function filtrarAgendas(valor: number): void {
        cursoFiltro = valor;
        const permitidas = new Set(agendas
            .filter((agenda) => valor === -1
                ? Number(agenda.cursoid ?? 0) <= 0
                : Number(agenda.cursoid ?? 0) === valor)
            .map((agenda) => agenda.id));
        agendaids = valor === 0 ? [] : agendaids.filter((id) => permitidas.has(id));
    }
    let discentes = $state<Estudante[]>([]);
    // Modalidade de fluxo escolhida.
    let tipoid = $state(0);
    // O diário não tem campo Nome: o código (Diário_de_instrução_ + 4 números) é o rótulo.
    let codigo = $state('');
    // Observação de cada discente e os fatos observados marcados nele.
    let observacoes = $state<Record<number, string>>({});
    let fatosPorEstudante = $state<Record<number, number[]>>({});
    // Ementas das unidades didáticas dos eventos escolhidos e, delas, os
    // conteúdos curriculares: as duas multiseleções registram o que foi
    // trabalhado na aula do diário, e a segunda depende da primeira.
    let ementasDisponiveis = $state<Opcao[]>([]);
    let ementaids = $state<number[]>([]);
    let conteudosDisponiveis = $state<Opcao[]>([]);
    let conteudoids = $state<number[]>([]);
    // Metodologias didáticas usadas na aula (cadastro próprio da Gestão).
    let metodologiasDisponiveis = $state<Opcao[]>([]);
    let metodologiaids = $state<number[]>([]);
    // As escolhidas, na ordem do catálogo, para o botão Detalhes de cada uma.
    let metodologiasEscolhidas = $derived(metodologiasDisponiveis
        .filter((metodologia) => metodologiaids.includes(metodologia.id)));
    // Eventos escolhidos na matriz agenda × evento (a aula a que o diário se
    // refere) e o dia aberto nela.
    let diaMatriz = $state(hojeInputData());
    let selecionados = $state<ListaPresencaEventoMoodle[]>([]);
    let carregando = $state(true);
    let carregandoEstudantes = $state(false);
    let salvando = $state(false);
    let erro = $state('');
    let confirmar = $state(false);
    // Modal "Abrir diário de instrução": eventos escolhidos, discentes e ações.
    let diarioAberto = $state(false);
    let dialogoDiario = $state<HTMLDialogElement | null>(null);

    // O id do tipo chega cru do banco (texto): compara pelos números.
    let tipoSelecionado = $derived(tipos.find((tipo) => Number(tipo.id) === Number(tipoid)) ?? null);
    // No registro novo a modalidade de fluxo é a da modalidade escolhida: o servidor
    // também a deriva e ignora o `tipoid` do cliente. A edição preserva o gravado.
    $effect(() => {
        if (editandoId) {
            return;
        }
        tipoid = Number(modalidadeSelecionada?.tipoid ?? 0);
    });
    // Os fatos observados são as legendas marcadas para o serviço **Diário de
    // instrução** no atalho da modalidade de fluxo, check-list, legenda e ações:
    // a tela usa a legenda direto, sem cadastro intermediário.
    let legendasDoTipo = $derived(
        legendas.filter((legenda) => legenda.categoriatipo === 'fatoobservado'),
    );
    // O fato observado aparece com a **sigla e o Título** da legenda ("SIGLA — Título");
    // sem sigla, só o Título.
    let opcoesFato = $derived<Opcao[]>(legendasDoTipo.map((legenda) => ({
        id: legenda.id,
        nome: legenda.sigla ? `${legenda.sigla} — ${legenda.title}` : legenda.title,
    })));
    // Sem dropdown de curso: o curso do diário é o dos eventos escolhidos. A
    // interseção exige que todos os eventos selecionados sejam do mesmo curso.
    let cursosDosSelecionados = $derived.by(() => {
        if (selecionados.length === 0) {
            return [] as number[];
        }
        return selecionados
            .map((evento) => evento.courseids)
            .reduce((comuns, atuais) => comuns.filter((id) => atuais.includes(id)));
    });
    let cursoDerivado = $derived(cursosDosSelecionados[0] ?? 0);

    function alternarEvento(evento: ListaPresencaEventoMoodle): void {
        erro = '';
        if (selecionados.some((item) => item.id === evento.id)) {
            selecionados = selecionados.filter((item) => item.id !== evento.id);
            return;
        }
        // O calendário mostra a agenda inteira; só entra no diário o evento com
        // unidade didática onde o usuário tem designação em vigor **e** papel de
        // docente no curso do Moodle vinculado a ela (o backend já filtra).
        if (evento.unidadesdocente.length === 0) {
            erro = 'Este evento não tem unidade didática com designação sua em vigor e papel de docente no curso do Moodle.';
            return;
        }
        if (!mesmoEncontro(evento)) {
            erro = 'Os eventos do diário precisam ser do mesmo dia, ter o mesmo início e término e a mesma unidade didática.';
            return;
        }
        selecionados = [...selecionados, evento].sort((a, b) =>
            a.data - b.data || a.starttime.localeCompare(b.starttime));
    }

    /** O evento entra no diário: designação com papel de docente e o mesmo encontro dos já escolhidos. */
    function podeSelecionarEvento(evento: ListaPresencaEventoMoodle): boolean {
        return evento.unidadesdocente.length > 0 && mesmoEncontro(evento);
    }

    /** Unidades didáticas presentes em todos os eventos. */
    function unidadesComuns(lista: ListaPresencaEventoMoodle[]): number[] {
        if (lista.length === 0) return [];
        return lista.slice(1).reduce(
            (comuns, evento) => comuns.filter((id) => (evento.unidadeids ?? []).includes(id)),
            [...(lista[0].unidadeids ?? [])],
        );
    }

    /**
     * Vários eventos (de agendas diferentes) formam um único encontro: mesmo dia,
     * mesmo início e término e ao menos uma unidade didática em comum — a mesma
     * regra da lista de presença e de `diarios::salvar()`.
     */
    function mesmoEncontro(evento: ListaPresencaEventoMoodle): boolean {
        if (selecionados.length === 0) return true;
        const referencia = selecionados[0];
        return diaDoEvento(evento) === diaDoEvento(referencia)
            && evento.starttime === referencia.starttime
            && evento.endtime === referencia.endtime
            && unidadesComuns([...selecionados, evento]).length > 0;
    }

    /** Data de calendário do evento (o dia da programação, não o instante). */
    function diaDoEvento(evento: ListaPresencaEventoMoodle): string {
        return evento.datacalendario ?? String(evento.data);
    }

    async function carregarEstudantes(): Promise<void> {
        const cursoid = cursoDerivado;
        if (!cursoid) {
            discentes = [];
            return;
        }
        carregandoEstudantes = true;
        const r = await operationApi<{ estudantes: Estudante[] }>(
            config.apiUrl, config.sesskey, 'diario_estudantes', { cursoid },
        );
        carregandoEstudantes = false;
        if (!r.ok) {
            erro = r.error;
            discentes = [];
            return;
        }
        discentes = r.estudantes;
        const texto: Record<number, string> = {};
        const fatos: Record<number, number[]> = {};
        for (const discente of discentes) {
            texto[discente.id] = observacoes[discente.id] ?? '';
            fatos[discente.id] = fatosPorEstudante[discente.id] ?? [];
        }
        observacoes = texto;
        fatosPorEstudante = fatos;
    }

    /** Ementas das unidades didáticas dos eventos escolhidos (com designação). */
    async function carregarEmentas(eventoids: number[]): Promise<void> {
        if (eventoids.length === 0) {
            ementasDisponiveis = [];
            ementaids = [];
            conteudoids = [];
            return;
        }
        const r = await operationApi<{ ementas: Opcao[] }>(
            config.apiUrl, config.sesskey, 'diario_ementas', { eventos: eventoids },
        );
        if (!r.ok) {
            ementasDisponiveis = [];
            return;
        }
        ementasDisponiveis = r.ementas;
        // Edição: a lista da tela pode vir vazia para quem não tem designação em
        // vigor; nesse caso a seleção gravada é preservada e o servidor revalida.
        if (r.ementas.length === 0 && editandoId) {
            return;
        }
        // Trocar os eventos troca a unidade: a ementa que saiu do catálogo cai.
        ementaids = ementaids.filter((id) => r.ementas.some((opcao) => opcao.id === id));
    }

    /** Conteúdos curriculares das ementas escolhidas. */
    async function carregarConteudos(eventoids: number[], ementas: number[]): Promise<void> {
        if (eventoids.length === 0 || ementas.length === 0) {
            conteudosDisponiveis = [];
            conteudoids = [];
            return;
        }
        const r = await operationApi<{ conteudos: Opcao[] }>(
            config.apiUrl, config.sesskey, 'diario_conteudos',
            { eventos: eventoids, ementaids: ementas },
        );
        if (!r.ok) {
            conteudosDisponiveis = [];
            return;
        }
        conteudosDisponiveis = r.conteudos;
        if (r.conteudos.length === 0 && editandoId) {
            return;
        }
        // Trocar as ementas troca o catálogo: a seleção que saiu dele cai.
        conteudoids = conteudoids.filter((id) => r.conteudos.some((opcao) => opcao.id === id));
    }

    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        erro = '';
        if (!editandoId && !modalidadeid) {
            erro = 'Selecione a modalidade de diário de instrução.';
            return;
        }
        if (!tipoid) {
            erro = 'A modalidade de diário de instrução escolhida não tem modalidade de fluxo.';
            return;
        }
        if (!categoriaFatoExiste) {
            erro = 'A modalidade de legenda "Fatos observados" não existe: cadastre-a em Modalidade de legenda antes de montar o diário.';
            return;
        }
        if (legendasDoTipo.length === 0) {
            erro = 'Nenhuma legenda cadastrada na modalidade de legenda "Fatos observados": cadastre as legendas de fato observado antes de montar o diário.';
            return;
        }
        if (agendaids.length === 0) {
            erro = 'Selecione o curso e ao menos uma agenda da programação do diário.';
            return;
        }
        if (selecionados.length === 0) {
            erro = 'Selecione ao menos um evento da programação no calendário.';
            return;
        }
        if (selecionados.some((evento) => evento.unidadesdocente.length === 0)) {
            erro = 'Remova os eventos sem unidade didática com designação sua em vigor e papel de docente no curso do Moodle.';
            return;
        }
        if (!cursoDerivado) {
            erro = 'Selecione eventos da programação de um mesmo curso do Moodle.';
            return;
        }
        // A ementa é opcional; sem ela não há conteúdo curricular (eles saem dela).
        if (discentes.length === 0) {
            erro = 'Não há discentes inscritos no curso selecionado.';
            return;
        }
        // Observação e fatos observados são **opcionais**: o discente sem registro
        // continua na lista (o diário registra o que foi observado, e pode não haver nada).
        diarioAberto = false;
        confirmar = true;
    }

    /** Abre o modal com eventos e discentes; só faz sentido com seleção. */
    function abrirDiario(): void {
        erro = '';
        if (selecionados.length === 0) {
            erro = 'Selecione ao menos um evento na matriz agenda × evento.';
            return;
        }
        diarioAberto = true;
    }

    /** Fecha o modal sem alterar a seleção. */
    function fecharDiario(): void {
        diarioAberto = false;
    }

    // O App desenha o detalhe da metodologia aqui dentro enquanto o modal está
    // aberto; fechado, ele volta ao root da página (fora do <dialog> fechado).
    $effect(() => {
        aoModal(diarioAberto);
    });

    // O <dialog> nativo segue o estado, como os demais modais do plugin.
    $effect(() => {
        if (!dialogoDiario) return;
        if (diarioAberto && !dialogoDiario.open) {
            dialogoDiario.showModal();
        } else if (!diarioAberto && dialogoDiario.open) {
            dialogoDiario.close();
        }
    });

    async function salvar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const r = await operationApi(config.apiUrl, config.sesskey, 'diario_salvar', {
            // Com id a API atualiza o diário; sem id, cria um novo.
            id: editandoId || undefined,
            title: codigo.trim(),
            tipoid,
            modalidadeid,
            legendaids: legendasDoTipo.map((legenda) => legenda.id),
            cursoid: cursoDerivado,
            eventos: selecionados.map((evento) => evento.id),
            ementaids,
            conteudoids,
            metodologiaids,
            alunos: discentes.map((discente) => ({
                userid: discente.id,
                observacao: observacoes[discente.id] ?? '',
                fatolegendaids: fatosPorEstudante[discente.id] ?? [],
            })),
        });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        aoSalvo(editandoId
            ? 'Diário de instrução atualizado.'
            : 'Diário de instrução encaminhado ao fluxo do tipo escolhido.');
        await reiniciar();
    }

    async function reiniciar(): Promise<void> {
        diarioAberto = false;
        observacoes = {};
        fatosPorEstudante = {};
        ementaids = [];
        conteudoids = [];
        metodologiaids = [];
        selecionados = [];
        await atualizarCodigo();
        await carregarEstudantes();
    }

    /**
     * Abre o formulário em edição com o snapshot gravado: eventos, ementas,
     * conteúdos, metodologias, observações e fatos de cada discente. A agenda e o
     * dia da matriz vêm do primeiro evento; a seleção é montada do próprio
     * snapshot e a matriz permite acrescentar ou remover eventos.
     */
    function aplicarRegistro(diario: DetalheDiario): void {
        codigo = diario.title;
        tipoid = diario.tipoid;
        modalidadeid = Number(diario.modalidadeid ?? 0);
        ementaids = diario.ementas.map((ementa) => ementa.id);
        conteudoids = diario.conteudos.map((conteudo) => conteudo.id);
        metodologiaids = diario.metodologias.map((metodologia) => metodologia.id);
        for (const aluno of diario.alunos) {
            observacoes[aluno.userid] = aluno.observacao ?? '';
            fatosPorEstudante[aluno.userid] = [...(aluno.fatolegendaids ?? [])];
        }
        if (diario.eventos.length === 0) {
            return;
        }
        const primeiro = diario.eventos[0];
        const agenda = agendas.find((item) => item.id === primeiro.agendaid);
        const cursoDaAgenda = Number(agenda?.cursoid ?? 0);
        cursoFiltro = cursoDaAgenda > 0 ? cursoDaAgenda : -1;
        // Todas as agendas dos eventos gravados: o diário pode reunir várias.
        agendaids = [...new Set(diario.eventos
            .map((evento) => Number(evento.agendaid ?? 0))
            .filter((id) => id > 0))];
        const dia = primeiro.datacalendario ?? isoDoDia(new Date(primeiro.data * 1000));
        diaMatriz = dia;
        selecionados = diario.eventos.map((evento) => ({
            id: evento.eventoid,
            name: evento.nome || evento.name || `Evento ${evento.eventoid}`,
            data: evento.data,
            datacalendario: evento.datacalendario,
            starttime: evento.starttime,
            endtime: evento.endtime,
            agendaid: evento.agendaid ?? 0,
            agendanome: evento.agendanome ?? agenda?.title ?? '',
            unidadeids: [...evento.unidadeids],
            // A unidade já foi validada na criação: a edição não exige que o
            // editor tenha designação em vigor nela.
            unidadesdocente: [...evento.unidadeids],
            unidades: [],
            courseids: [...evento.courseids],
            projetos: [],
        }));
    }

    onMount(async () => {
        const [dados, legendasR, codigoR, progR] = await Promise.all([
            operationApi<{ tipos: TipoFluxo[]; modalidades?: ModalidadeDiario[] }>(config.apiUrl, config.sesskey,
                'diario_cursos'),
            operationApi<{ registros: RegistroLegenda[]; categorias?: { id: number; tipo: string }[] }>(
                config.apiUrl, config.sesskey, 'legenda_listar', { uso: 'diario' }),
            operationApi<{ codigo: string }>(config.apiUrl, config.sesskey, 'diario_proximo_codigo'),
            operationApi<{ agendas: Agenda[]; modalidades: HorarioModalidade[] }>(config.apiUrl, config.sesskey,
                'programacao_listar'),
        ]);
        carregando = false;
        codigo = codigoR.ok ? codigoR.codigo : '';
        if (dados.ok) {
            tipos = dados.tipos;
            modalidadesDiario = (dados.modalidades ?? []).map((modalidade) => ({
                ...modalidade, id: Number(modalidade.id), tipoid: Number(modalidade.tipoid),
            }));
        } else {
            erro = dados.error;
        }
        if (legendasR.ok) {
            legendas = legendasR.registros;
            categorias = legendasR.categorias ?? [];
        }
        if (progR.ok) {
            agendas = progR.agendas;
            modalidades = progR.modalidades ?? [];
        }
        const metR = await operationApi<{ metodologias: Opcao[] }>(
            config.apiUrl, config.sesskey, 'diario_metodologias',
        );
        if (metR.ok) {
            metodologiasDisponiveis = metR.metodologias;
        }
        if (registro) {
            aplicarRegistro(registro);
        } else if (eventoInicial) {
            const pedido = eventoInicial;
            aoEventoInicial();
            await aplicarEventoInicial(pedido);
        }
    });

    /**
     * Link direto: escolhe o curso e a agenda do evento, abre o dia dele na matriz e
     * seleciona o evento com as mesmas regras do clique no card (designação em vigor
     * e papel de docente no curso do Moodle). O evento é lido por
     * `lista_presenca_eventos`, a mesma leitura da matriz.
     */
    async function aplicarEventoInicial(pedido: { eventoid: number; agendaid: number; data: string }): Promise<void> {
        const agenda = agendas.find((item) => Number(item.id) === Number(pedido.agendaid));
        if (!agenda) {
            erro = 'A agenda do evento escolhido não está disponível para o seu perfil.';
            return;
        }
        const cursoDaAgenda = Number(agenda.cursoid ?? 0);
        cursoFiltro = cursoDaAgenda > 0 ? cursoDaAgenda : -1;
        agendaids = [Number(agenda.id)];
        diaMatriz = pedido.data;
        const inicio = chaveDoDia(pedido.data);
        const r = await operationApi<{ eventos: ListaPresencaEventoMoodle[] }>(
            config.apiUrl, config.sesskey, 'lista_presenca_eventos', {
                agendaids: [Number(agenda.id)], inicio, fim: inicio + 86399,
                inicioData: pedido.data, fimData: pedido.data, diario: true,
            },
        );
        if (!r.ok) {
            erro = r.error;
            return;
        }
        const evento = r.eventos.find((item) => Number(item.id) === Number(pedido.eventoid));
        if (!evento) {
            erro = 'O evento escolhido não foi encontrado na programação da agenda.';
            return;
        }
        alternarEvento(evento);
    }

    // Contador de geração do Título sugerido: descarta a resposta atrasada quando
    // o curso ou os eventos mudam antes de ela chegar.
    let geracaoCodigo = 0;

    /**
     * Título automático do diário: `<sigla do projeto>_<sigla da unidade didática>_<data do
     * evento>_<evento>_` + 4 números (§6). A base é montada no servidor a partir do
     * curso dos eventos e dos eventos escolhidos.
     */
    async function atualizarCodigo(): Promise<void> {
        // Em edição o Título gravado é preservado; a sugestão só vale no Novo.
        if (editandoId) {
            return;
        }
        const minha = ++geracaoCodigo;
        const r = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey,
            'diario_proximo_codigo', {
                cursoid: cursoDerivado,
                eventos: selecionados.map((evento) => evento.id),
            });
        if (minha !== geracaoCodigo) {
            return;
        }
        if (r.ok) {
            codigo = r.codigo;
        }
    }

    // O Título depende do curso e dos eventos: refaz a sugestão quando eles mudam.
    $effect(() => {
        cursoDerivado;
        selecionados.map((evento) => evento.id).join(',');
        void atualizarCodigo();
    });

    $effect(() => {
        // O curso vem dos eventos escolhidos: mudar a seleção recarrega a turma.
        cursoDerivado;
        void carregarEstudantes();
    });



    $effect(() => {
        // As ementas são as das unidades didáticas dos eventos escolhidos.
        const eventoids = selecionados.map((evento) => evento.id);
        void carregarEmentas(eventoids);
    });

    $effect(() => {
        // Os conteúdos vêm das ementas escolhidas (e das unidades dos eventos).
        const eventoids = selecionados.map((evento) => evento.id);
        const escolhidas = ementaids;
        void carregarConteudos(eventoids, escolhidas);
    });

    $effect(() => {
        // Tirar uma agenda da escolha tira os eventos dela da seleção; os das
        // agendas que continuam escolhidas ficam.
        const escolhidas = new Set(agendaids);
        const mantidos = untrack(() => selecionados)
            .filter((evento) => escolhidas.has(Number(evento.agendaid ?? 0)));
        if (mantidos.length !== selecionados.length) {
            selecionados = mantidos;
        }
    });
</script>

<div class="gs-acesso">
    <!-- Formulário inteiro em um card com accordion (padrão do Aviso e da
         Programação): o cabeçalho é o resumo e o corpo traz os alertas, os
         blocos e as ações. A lista de diários fica fora, no App (§13). -->
    <details class="sys-cartao gs-novo-card" open>
    <summary class="gs-acesso-hero gs-novo-resumo">
        <span class="gs-acesso-icone" aria-hidden="true">
            <BookOutline />
        </span>
        <div class="gs-acesso-chamada">
            <h3 id="gs-acesso-titulo">{editandoId
                ? 'Editar: Diário de instrução'
                : 'Diário de instrução'}</h3>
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

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else if modalidadesDiario.length === 0 && !editandoId}
        <p class="sys-vazio">
            Cadastre uma <strong>Modalidade de diário de instrução</strong> (grupo Cadastros) antes de montar o
            diário: é dela que o diário herda a modalidade de fluxo e a check-list.
        </p>
    {:else}
        <form class="gs-acesso-form" aria-labelledby="gs-acesso-titulo" onsubmit={pedirConfirmacao}>

            {#snippet blocoDados()}
            <label class="sys-label" for="gs-di-modalidade">Modalidade de diário de instrução</label>
            {#if editandoId > 0 && !modalidadeSelecionada}
                <!-- Diário anterior às modalidades (ou modalidade fora do perfil): só a
                     modalidade de fluxo gravada. -->
                <p>{registro?.modalidadenome || tipoSelecionado?.title || 'Modalidade de fluxo gravada'}</p>
            {:else}
                <select id="gs-di-modalidade" class="sys-selecao" required bind:value={modalidadeid}
                    disabled={editandoId > 0}>
                    <option value={0}>Selecione a modalidade de diário de instrução…</option>
                    {#each modalidadesDiario as modalidade (modalidade.id)}
                        <option value={Number(modalidade.id)}>{modalidade.title}</option>
                    {/each}
                </select>
            {/if}
            {#if editandoId}
                <p class="sys-muted">A modalidade, o fluxo e a check-list já copiados são preservados na edição.</p>
            {/if}
            {#if modalidadeSelecionada && !editandoId && modalidadeSelecionada.tarefas.length > 0}
                <FluxoTipo tarefas={modalidadeSelecionada.tarefas}
                    rotulo={`Fluxo herdado da modalidade de fluxo “${modalidadeSelecionada.tiponome}”`} />
            {:else if tipoSelecionado && (tipoSelecionado.tarefas ?? []).length > 0}
                <FluxoTipo tarefas={tipoSelecionado.tarefas ?? []}
                    rotulo={`Fluxo da modalidade de fluxo “${tipoSelecionado.title}”`} />
            {/if}
            <!-- A check-list herdada fica no modal "Diário de instrução", como no Novo
                 diário de rotina. -->


            {#if !categoriaFatoExiste}
                <Alerta tom="aviso" papel="status">
                    A modalidade de legenda <strong>Fatos observados</strong> não existe.
                    Cadastre-a em <strong>Modalidade de legenda</strong> antes de montar o diário.
                </Alerta>
            {:else if legendasDoTipo.length === 0}
                <Alerta tom="aviso" papel="status">
                    Nenhuma legenda cadastrada na modalidade de legenda <strong>Fatos observados</strong>.
                    Cadastre as legendas de fato observado antes de montar o diário.
                </Alerta>
            {/if}
            {/snippet}

            {#snippet blocoEventos()}
            <label class="sys-label" for="gs-di-curso">Curso</label>
            <select id="gs-di-curso" class="sys-selecao" value={cursoFiltro}
                onchange={(evento) => filtrarAgendas(Number(evento.currentTarget.value))}>
                <option value={0}>Selecione o curso…</option>
                <option value={-1}>Sem curso</option>
                {#each cursosDasAgendas as curso (curso.id)}
                    <option value={curso.id}>{curso.nome}</option>
                {/each}
            </select>

            {#if cursoFiltro !== 0}
                <!-- Uma ou mais agendas do curso, como na lista de presença. -->
                <MultiSelect rotulo="Agendas da programação"
                    opcoes={opcoesAgendas}
                    bind:selecionados={agendaids} textoVazio="Nenhuma agenda para este curso." />
            {/if}
            {/snippet}

            {#snippet blocoMatriz()}
            <!-- Matriz agenda × evento (componente compartilhado com a Programação e a
                 lista de presença): aqui só seleciona os eventos já criados para o
                 diário. O curso do diário vem dos eventos escolhidos. -->
            {#if cursoFiltro !== 0 && agendaids.length > 0}
                <!-- A mesma matriz da Programação (a semana do dia, um dia embaixo do
                     outro), com o card de seleção do diário. -->
                <MatrizSelecaoEventos {config} id="gs-di-matriz" {agendaids} {agendas} {modalidades}
                    diario mostrarSelecionados={false} bind:dia={diaMatriz} {selecionados}
                    podeSelecionar={podeSelecionarEvento}
                    aoAlternar={alternarEvento} aoErro={(mensagem) => (erro = mensagem)}>
                    {#snippet selos(evento, marcado)}
                        <!-- Quantos outros diários de instrução já registram este evento
                             (como o "N lista(s)" da lista de presença). -->
                        <Selo tom="neutro" tamanho="sm"
                            titulo="Outros diários de instrução cadastrados neste evento">
                            {outrosDiarios(evento)} diário(s)
                        </Selo>
                        <!-- Selo curto como os da lista de presença: o texto longo
                             alargava a coluna e a tabela do dia ganhava rolagem. -->
                        {#if !marcado && evento.unidadesdocente.length === 0}
                            <Selo tom="aviso" tamanho="sm"
                                titulo="Sem designação em vigor e papel de docente na unidade didática do evento">
                                Sem designação/papel<span class="sr-only"> de docente</span>
                            </Selo>
                        {:else if !marcado && !mesmoEncontro(evento)}
                            <!-- Não forma o mesmo encontro dos já escolhidos (dia,
                                 horário ou unidade didática diferente). -->
                            <Selo tom="aviso" tamanho="sm"
                                titulo="Outro dia, horário ou unidade didática dos eventos já escolhidos">
                                Outro encontro
                            </Selo>
                        {/if}
                    {/snippet}

                    <div class="gs-di-abrir">
                        <button type="button" class="sys-botao sys-botao-primario"
                            onclick={abrirDiario} disabled={selecionados.length === 0}>
                            Abrir diário de instrução
                        </button>
                    </div>
                </MatrizSelecaoEventos>
            {/if}
            {/snippet}

            {#snippet blocoEstudantes()}
            {#if cursoDerivado > 0}
                <div class="gs-discentes">
                    <h5 class="sys-label">Discentes do curso</h5>
                    {#if carregandoEstudantes}
                        <p class="sys-muted" role="status" aria-busy="true">Carregando os discentes…</p>
                    {:else if discentes.length === 0}
                        <p class="sys-vazio">Nenhum discente inscrito no curso está com o papel de discente.</p>
                    {:else}
                        <!-- Cada discente numa linha: nome, observação e fatos lado a lado. -->
                        <div class="gs-diario-cabecalho" aria-hidden="true">
                            <span>Discente</span>
                            <span>Observação</span>
                            <span>Fatos observados</span>
                        </div>
                        <ul class="gs-discentes-lista">
                            {#each discentes as discente (discente.id)}
                                <li class="gs-discente gs-discente-diario">
                                    <span class="gs-discente-nome">
                                        <strong>{discente.nome}</strong>
                                        <span class="sys-muted">{discente.email}</span>
                                    </span>
                                    <div class="gs-diario-campo">
                                        <label class="sr-only" for={`gs-di-obs-${discente.id}`}>
                                            Observação de {discente.nome}
                                        </label>
                                        <textarea id={`gs-di-obs-${discente.id}`} class="sys-area-texto" rows="2"
                                            placeholder="Observação"
                                            bind:value={observacoes[discente.id]}></textarea>
                                    </div>
                                    <div class="gs-diario-campo">
                                        <MultiSelect rotulo={`Fatos observados de ${discente.nome}`}
                                            opcoes={opcoesFato}
                                            bind:selecionados={fatosPorEstudante[discente.id]}
                                            textoVazio="Nenhuma legenda marcada como fato observado." />
                                    </div>
                                </li>
                            {/each}
                        </ul>
                    {/if}
                </div>
            {/if}
            {/snippet}

                <fieldset class="gs-acesso-bloco">
                    <legend class="gs-acesso-legenda">
                        <span class="gs-acesso-numero" aria-hidden="true">1</span> Dados do diário
                    </legend>
                    {@render blocoDados()}
                </fieldset>

                <!-- Os eventos (e a matriz onde são escolhidos) só aparecem depois
                     da modalidade do diário: é dela que vem o fluxo. -->
                {#if tipoid > 0}
                    <fieldset class="gs-acesso-bloco">
                        <legend class="gs-acesso-legenda">
                            <span class="gs-acesso-numero" aria-hidden="true">2</span> Eventos da programação
                        </legend>
                        {@render blocoEventos()}
                    </fieldset>

                    {@render blocoMatriz()}

                {/if}

                {#snippet listaEventosDiario()}
                    <ul class="gs-eventos-lista">
                        {#each selecionados as evento (evento.id)}
                            <li class="gs-evento-item">
                                <span class="gs-evento-info">
                                    <strong>{evento.name}</strong>
                                    <span class="sys-muted">
                                        {dataCurta(evento.data)} · {evento.starttime}–{evento.endtime}
                                        {evento.agendanome ? ` · ${evento.agendanome}` : ''}
                                    </span>
                                </span>
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-xs"
                                    onclick={() => alternarEvento(evento)}>
                                    Remover<span class="sr-only"> {evento.name}</span>
                                </button>
                            </li>
                        {/each}
                    </ul>
                {/snippet}

                <!-- Eventos, ementas/conteúdos/metodologias, discentes e ações ficam
                     no modal aberto pelo botão no fim da matriz; o formulário continua
                     sendo o mesmo, e o modal usa o dobro da largura do modal largo. -->
                <dialog bind:this={dialogoDiario} class="sys-caixa-dialogo gs-modal-diario"
                    aria-labelledby="gs-di-dialogo-titulo"
                    oncancel={(evento) => { evento.preventDefault(); fecharDiario(); }}>
                    <div class="sys-painel-cabecalho">
                        <div class="sys-faixa-escura">
                            <h2 id="gs-di-dialogo-titulo">Diário de instrução</h2>
                            <p class="sys-muted">Confira os eventos e registre as observações de cada discente.</p>
                        </div>
                        <button type="button" class="sys-botao sys-botao-fantasma sys-botao-sm" onclick={fecharDiario}>Fechar</button>
                    </div>
                    <div class="sys-cartao-corpo sys-dialogo-corpo">
                        {#if erro}
                            <Alerta tom="erro" papel="alert">{erro}</Alerta>
                        {/if}
                        <!-- Check-list herdada da modalidade de diário de instrução: somente
                             leitura; copiada no encaminhamento e marcada pelo analista (§11).
                             Mesmo quadro do modal do Novo diário de rotina. -->
                        <section class="gs-fm-checklist" aria-labelledby="gs-di-checklist-titulo">
                            <span class="gs-fm-checklist-icone" aria-hidden="true"><ClipboardCheckOutline /></span>
                            <div class="gs-fm-checklist-texto">
                                {#if editandoId > 0}
                                    <h3 id="gs-di-checklist-titulo" class="gs-fm-checklist-titulo">Check-list</h3>
                                    <p class="sys-muted">A check-list já copiada para o diário é preservada na edição.</p>
                                {:else if modalidadeSelecionada && modalidadeSelecionada.checklistitens.length > 0}
                                    <h3 id="gs-di-checklist-titulo" class="gs-fm-checklist-titulo">
                                        Check-list herdada{modalidadeSelecionada.checklistnome
                                            ? ` “${modalidadeSelecionada.checklistnome}”` : ''}
                                    </h3>
                                    <ol class="gs-fm-checklist-lista">
                                        {#each modalidadeSelecionada.checklistitens as item (item.ordem)}
                                            <li>{item.texto}</li>
                                        {/each}
                                    </ol>
                                {:else}
                                    <h3 id="gs-di-checklist-titulo" class="gs-fm-checklist-titulo">Check-list</h3>
                                    <p class="sys-muted">A modalidade de diário de instrução escolhida não tem check-list.</p>
                                {/if}
                            </div>
                        </section>
                        <fieldset class="gs-selecionados gs-acesso-bloco">
                            <legend>Eventos selecionados</legend>
                            {#if selecionados.length === 0}
                                <p class="sys-vazio">Nenhum evento selecionado.</p>
                            {:else}
                                {@render listaEventosDiario()}
                            {/if}
                        </fieldset>

                        <!-- Ementas, conteúdos e metodologias: ficam no modal, depois dos
                             eventos escolhidos e antes dos discentes. -->
                        {#if selecionados.length > 0}
                            <fieldset class="gs-acesso-bloco">
                                <legend class="gs-acesso-legenda">
                                    <span class="gs-acesso-numero" aria-hidden="true">3</span> Ementas, conteúdos e metodologias
                                </legend>
                                <div class="gs-diario-conteudos">
                                    <MultiSelect rotulo="Ementas da unidade didática"
                                        opcoes={ementasDisponiveis}
                                        bind:selecionados={ementaids}
                                        textoVazio="Nenhuma ementa nas unidades didáticas dos eventos selecionados." />
                                    <MultiSelect rotulo="Conteúdos curriculares das ementas selecionadas"
                                        opcoes={conteudosDisponiveis}
                                        bind:selecionados={conteudoids}
                                        desabilitado={ementaids.length === 0}
                                        textoVazio={ementaids.length === 0
                                            ? 'Selecione ao menos uma ementa para ver os conteúdos curriculares.'
                                            : 'Nenhum conteúdo curricular nas ementas selecionadas.'} />
                                    <MultiSelect rotulo="Metodologias didáticas"
                                        opcoes={metodologiasDisponiveis}
                                        bind:selecionados={metodologiaids}
                                        textoVazio="Nenhuma metodologia didática cadastrada." />
                                    <!-- Detalhes de cada metodologia escolhida: o drawer da direita da
                                         lista de metodologias (somente leitura, não modal). -->
                                    {#if aoDetalharMetodologia && metodologiasEscolhidas.length > 0}
                                        <ul class="gs-diario-metodologias" aria-label="Metodologias didáticas selecionadas">
                                            {#each metodologiasEscolhidas as metodologia (metodologia.id)}
                                                <li>
                                                    <span>{metodologia.nome}</span>
                                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                                        onclick={(e) => aoDetalharMetodologia?.(
                                                            { id: metodologia.id, title: metodologia.nome },
                                                            e.currentTarget as HTMLElement)}>
                                                        Detalhes<span class="sr-only"> {metodologia.nome}</span>
                                                    </button>
                                                </li>
                                            {/each}
                                        </ul>
                                    {/if}
                                </div>
                            </fieldset>
                        {/if}
                        <fieldset class="gs-acesso-bloco">
                            <legend class="gs-acesso-legenda">
                                <span class="gs-acesso-numero" aria-hidden="true">4</span> Discentes, observações e fatos observados
                            </legend>
                            {@render blocoEstudantes()}
                        </fieldset>
                        <div class="sys-dialogo-rodape">
                            {#if editandoId}
                                <button type="button" class="sys-botao sys-botao-contorno"
                                    onclick={() => { diarioAberto = false; aoCancelar(); }}>
                                    Cancelar
                                </button>
                            {:else}
                                <button type="button" class="sys-botao sys-botao-contorno"
                                    onclick={() => { diarioAberto = false; void reiniciar(); }}>
                                    Limpar
                                </button>
                            {/if}
                            <button type="submit" class="sys-botao sys-botao-primario"
                                disabled={salvando || selecionados.length === 0} aria-busy={salvando}>
                                {editandoId ? 'Salvar diário' : 'Encaminhar diário'}
                            </button>
                        </div>
                        <!-- O detalhe da metodologia escolhida (drawer da direita) é
                             filho do próprio <dialog>: a camada modal pinta acima de
                             qualquer z-index e o drawer ficaria atrás do modal (§21). -->
                        {#if detalhe}
                            {@render detalhe()}
                        {/if}
                    </div>
                </dialog>
        </form>
    {/if}
    </div>
    </details>
</div>

<DialogoConfirmacao aberto={confirmar}
    titulo={editandoId ? 'Atualizar diário de instrução' : 'Encaminhar diário de instrução'}
    mensagem={editandoId
        ? `Atualizar o diário com ${selecionados.length} evento(s) da programação, ${legendasDoTipo.length} legenda(s) de fato observado e ${discentes.length} discente(s)? O fluxo já copiado é preservado e a ação será registrada no histórico de auditoria.`
        : `Encaminhar o diário ao fluxo do tipo escolhido, com ${selecionados.length} evento(s) da programação, ${legendasDoTipo.length} legenda(s) de fato observado e ${discentes.length} discente(s)? A ação será registrada no histórico de auditoria.`}
    textoConfirmar={editandoId ? 'Atualizar' : 'Encaminhar'}
    aoConfirmar={() => void salvar()} aoCancelar={() => (confirmar = false)}>
    {#snippet detalhe()}
        <CodigoConfirmacao id="gs-di-codigo-confirmacao" bind:valor={codigo}
            ajuda="Gerado automaticamente como Diário_de_instrução_ + 4 números." />
    {/snippet}
</DialogoConfirmacao>

<style>
    /* O botão que abre o modal fica no fim do card da matriz. */
    .gs-di-abrir {
        display: flex;
        justify-content: flex-end;
    }
    /* Cada discente numa linha: nome, observação e fatos observados alinhados. */
    .gs-diario-cabecalho,
    .gs-discente-diario {
        display: grid;
        grid-template-columns: minmax(10rem, 15rem) minmax(12rem, 1fr) minmax(12rem, 17rem);
        gap: 0.75rem;
        align-items: start;
    }
    .gs-diario-cabecalho {
        padding: 0 0.6rem;
        font-size: 0.8rem;
        font-weight: 650;
    }
    /* A lista base centraliza e distribui em linha; aqui o grid manda. */
    .gs-discente-diario {
        justify-content: normal;
    }
    .gs-discente-diario .gs-discente-nome {
        display: grid;
        gap: 0.15rem;
    }
    .gs-discente-diario .gs-diario-campo {
        display: grid;
        gap: 0.25rem;
    }
    /* O nome da coluna está no cabeçalho: o rótulo do multiselect fica só para o leitor de tela.
       `:global` porque o `.gs-multi` vive dentro do componente MultiSelect. */
    :global(.gs-discente-diario .gs-multi > .sys-label) {
        position: absolute;
        width: 1px;
        height: 1px;
        overflow: hidden;
        clip-path: inset(50%);
        white-space: nowrap;
    }
    @media (max-width: 900px) {
        .gs-diario-cabecalho {
            display: none;
        }
        .gs-discente-diario {
            grid-template-columns: 1fr;
        }
        :global(.gs-discente-diario .gs-multi > .sys-label) {
            position: static;
            width: auto;
            height: auto;
            overflow: visible;
            clip-path: none;
        }
    }
    /* Metodologias escolhidas: nome e o botão Detalhes, um por linha. */
    .gs-diario-metodologias {
        display: grid;
        gap: 0.35rem;
        margin: 0;
        padding: 0;
        list-style: none;
    }
    .gs-diario-metodologias li {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.5rem;
        padding: 0.35rem 0.6rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-superficie);
    }
</style>
