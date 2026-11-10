<script lang="ts">
    import { BookOutline, ChevronDownOutline } from 'flowbite-svelte-icons';
    import Selo from '../lib/ui/Selo.svelte';
    /**
     * Etapa Diário do atalho "Diário de instrução" (§11).
     *
     * Duplica o formulário da lista de presença com as mudanças do diário:
     *
     * - não há presença P/A;
     * - os **eventos da programação** do curso escolhido aparecem no **calendário**
     *   do mês, como na lista de presença, e os dias escolhidos são gravados com o
     *   diário (a aula a que a observação se refere);
     * - os **fatos observados** são as **legendas marcadas como fato observado**
     *   em Modalidade de fluxo, check-list, legenda e ações: a tela oferece as
     *   legendas direto, sem cadastro intermediário;
     * - cada discente do curso do Moodle tem uma **observação** (textarea) e o
     *   multiselect dessas legendas;
     * - o fluxo é o do tipo escolhido: o diário não troca o responsável pela
     *   primeira tarefa, então não há seleção de discente responsável.
     */
    import { onMount, tick } from 'svelte';
    import { operationApi } from '../lib/api';
    import { chave, chaveDoDia, inicioDoMes, isoDoDia, mesAnterior as mesAnteriorDe, mesSeguinte as mesSeguinteDe, montarCalendario, type Celula } from '../lib/calendario';
    import CalendarioMes from '../lib/CalendarioMes.svelte';
    import { dataCurta, mesAno } from '../lib/datas';
    import type { ConfigApp } from '../lib/mount';
    import BotaoExportar from '../lib/BotaoExportar.svelte';
    import CodigoConfirmacao from '../lib/CodigoConfirmacao.svelte';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import FluxoTipo from './FluxoTipo.svelte';
    import MultiSelect from '../lib/MultiSelect.svelte';
    import Alerta from '../lib/ui/Alerta.svelte';
    import type {
        Agenda,
        DetalheDiario,
        DiarioResumo,
        ListaPresencaEventoMoodle,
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
        variante = 'novo',
        aoErro = () => {},
        versao = 0,
        aoDetalhar,
        registro = null,
        aoCancelar = () => {},
    }: {
        config: ConfigApp;
        aoSalvo: (mensagem: string) => void;
        /**
         * 'novo' é a etapa do assistente; 'acesso' é o formulário alternativo de
         * envio, numa tela só e no desenho do Acesso (§12).
         */
        variante?: 'novo' | 'acesso';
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
    } = $props();

    // Mesmo formulário, duas apresentações: a etapa do assistente e o Acesso.
    // O estado e a gravação são únicos para as duas telas não divergirem.
    let ehAcesso = $derived(variante === 'acesso');
    // Edição aberta pela lista: o fluxo já copiado é preservado e a gravação
    // atualiza o snapshot do registro (não cria outro diário).
    let editandoId = $derived(registro?.id ?? 0);

    let tipos = $state<TipoFluxo[]>([]);
    let legendas = $state<RegistroLegenda[]>([]);
    // Agenda escolhida: o calendário mostra só os eventos dela, como na lista.
    let agendas = $state<Agenda[]>([]);
    let agendaid = $state(0);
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
     * Troca o filtro e limpa a agenda escolhida quando ela sai da lista ou o
     * curso volta ao estado inicial (a agenda fica escondida até a escolha).
     */
    function filtrarAgendas(valor: number): void {
        cursoFiltro = valor;
        const permitidas = new Set(agendas
            .filter((agenda) => valor === -1
                ? Number(agenda.cursoid ?? 0) <= 0
                : Number(agenda.cursoid ?? 0) === valor)
            .map((agenda) => agenda.id));
        if (valor === 0 || !permitidas.has(agendaid)) {
            agendaid = 0;
        }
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
    // Calendário do mês com os eventos da programação do curso escolhido: os dias
    // marcados são a aula a que o diário se refere, como na lista de presença.
    let referencia = $state<Date>(inicioDoMes(new Date()));
    let eventos = $state<ListaPresencaEventoMoodle[]>([]);
    let selecionados = $state<ListaPresencaEventoMoodle[]>([]);
    let carregando = $state(true);
    let carregandoEstudantes = $state(false);
    let carregandoEventos = $state(false);
    let salvando = $state(false);
    let erro = $state('');
    let confirmar = $state(false);
    // Dia aberto no modal dos eventos e a requisição corrente (descarta resposta atrasada).
    let diaAberto = $state<number | null>(null);
    let dialogoDia: HTMLDialogElement | undefined = $state();
    let requisicaoEventos = 0;

    let tipoSelecionado = $derived(tipos.find((tipo) => tipo.id === tipoid) ?? null);
    // Os fatos observados são as legendas marcadas como fato observado no atalho
    // da modalidade de fluxo, check-list, legenda e ações: a tela usa a legenda
    // direto, sem o cadastro intermediário que existia na etapa Fato observado.
    let legendasDoTipo = $derived(legendas.filter((legenda) => legenda.fatoobservado));
    // O fato observado aparece pela **sigla** da legenda; o Título entra só como
    // reserva quando a sigla está vazia, como nas funções cognitivas do classificador.
    let opcoesFato = $derived<Opcao[]>(legendasDoTipo.map((legenda) => ({
        id: legenda.id,
        nome: legenda.sigla || legenda.title,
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
    let celulas = $derived(montarCalendario(referencia));
    let rotuloMes = $derived(mesAno(referencia));
    /** Chave local do dia do evento (a data de calendário, não o instante do site). */
    function diaDoEvento(evento: ListaPresencaEventoMoodle): number {
        return evento.datacalendario ? chaveDoDia(evento.datacalendario) : evento.data;
    }
    let eventosPorDia = $derived.by(() => {
        const mapa = new Map<number, ListaPresencaEventoMoodle[]>();
        for (const evento of eventos) {
            const dia = diaDoEvento(evento);
            const lista = mapa.get(dia) ?? [];
            lista.push(evento);
            mapa.set(dia, lista);
        }
        return mapa;
    });
    let diaDetalhe = $derived(eventosPorDia.get(diaAberto ?? 0) ?? []);

    function mesAnterior(): void {
        referencia = mesAnteriorDe(referencia);
    }

    function mesSeguinte(): void {
        referencia = mesSeguinteDe(referencia);
    }

    /** Nome acessível do dia: data e quantidade de eventos do curso. */
    function rotuloDiaDiario(celula: Celula): string {
        const doDia = eventosPorDia.get(celula.data) ?? [];
        return `${dataCurta(celula.data)}${doDia.length > 0 ? `, ${doDia.length} evento(s)` : ''}`;
    }

    /** Eventos da agenda escolhida no mês, nas unidades em que o usuário é docente. */
    async function carregarEventos(): Promise<void> {
        if (!agendaid) {
            eventos = [];
            carregandoEventos = false;
            return;
        }
        const inicio = chave(referencia);
        const ultimoDia = new Date(referencia.getFullYear(), referencia.getMonth() + 1, 0);
        const fim = chave(ultimoDia) + 86399;
        const requisicao = ++requisicaoEventos;
        carregandoEventos = true;
        // O recorte do mês vai também em datas ISO: o dia da programação é gravado
        // no fuso do site e o timestamp bruto pode cair no mês anterior.
        const r = await operationApi<{ eventos: ListaPresencaEventoMoodle[] }>(
            config.apiUrl, config.sesskey, 'lista_presenca_eventos',
            {
                agendaid, inicio, fim,
                inicioData: isoDoDia(referencia), fimData: isoDoDia(ultimoDia),
                diario: true,
            },
        );
        if (requisicao !== requisicaoEventos) return;
        carregandoEventos = false;
        if (!r.ok) {
            erro = r.error;
            eventos = [];
            return;
        }
        eventos = r.eventos;
    }

    async function abrirDia(data: number): Promise<void> {
        diaAberto = data;
        await tick();
        if (dialogoDia && !dialogoDia.open) dialogoDia.showModal();
    }

    function fecharDia(): void {
        diaAberto = null;
        if (dialogoDia?.open) dialogoDia.close();
    }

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
        selecionados = [...selecionados, evento].sort((a, b) =>
            diaDoEvento(a) - diaDoEvento(b) || a.starttime.localeCompare(b.starttime));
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
        if (!tipoid) {
            erro = 'Selecione a modalidade de fluxo do diário.';
            return;
        }
        if (legendasDoTipo.length === 0) {
            erro = 'Nenhuma legenda marcada como fato observado: marque o uso em Modalidade de fluxo, check-list, legenda e ações antes de montar o diário.';
            return;
        }
        if (!agendaid) {
            erro = 'Selecione o curso e a agenda da programação do diário.';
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
        // A ementa é obrigatória: os conteúdos curriculares saem dela.
        if (ementaids.length === 0) {
            erro = 'Selecione ao menos uma ementa das unidades didáticas dos eventos.';
            return;
        }
        if (discentes.length === 0) {
            erro = 'Não há discentes inscritos no curso selecionado.';
            return;
        }
        // Observação e fatos observados são **opcionais**: o discente sem registro
        // continua na lista (o diário registra o que foi observado, e pode não haver nada).
        confirmar = true;
    }

    async function salvar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const r = await operationApi(config.apiUrl, config.sesskey, 'diario_salvar', {
            // Com id a API atualiza o diário; sem id, cria um novo.
            id: editandoId || undefined,
            title: codigo.trim(),

            tipoid,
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
     * mês vêm do primeiro evento; a seleção é montada do próprio snapshot e o
     * calendário do mês permite acrescentar ou remover eventos.
     */
    function aplicarRegistro(diario: DetalheDiario): void {
        codigo = diario.title;
        tipoid = diario.tipoid;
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
        agendaid = primeiro.agendaid ?? 0;
        const dia = primeiro.datacalendario ?? isoDoDia(new Date(primeiro.data * 1000));
        referencia = inicioDoMes(new Date(`${dia}T12:00:00`));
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
            operationApi<{ tipos: TipoFluxo[] }>(config.apiUrl, config.sesskey, 'diario_cursos'),
            operationApi<{ registros: RegistroLegenda[] }>(config.apiUrl, config.sesskey,
                'legenda_listar', { uso: 'fatoobservado' }),
            operationApi<{ codigo: string }>(config.apiUrl, config.sesskey, 'diario_proximo_codigo'),
            operationApi<{ agendas: Agenda[] }>(config.apiUrl, config.sesskey, 'programacao_listar'),
        ]);
        carregando = false;
        codigo = codigoR.ok ? codigoR.codigo : '';
        if (dados.ok) {
            tipos = dados.tipos;
        } else {
            erro = dados.error;
        }
        if (legendasR.ok) {
            legendas = legendasR.registros;
        }
        if (progR.ok) {
            agendas = progR.agendas;
        }
        const metR = await operationApi<{ metodologias: Opcao[] }>(
            config.apiUrl, config.sesskey, 'diario_metodologias',
        );
        if (metR.ok) {
            metodologiasDisponiveis = metR.metodologias;
        }
        if (registro) {
            aplicarRegistro(registro);
        }
    });

    // Contador de geração do Título sugerido: descarta a resposta atrasada quando
    // o curso ou os eventos mudam antes de ela chegar.
    let geracaoCodigo = 0;

    /**
     * Título automático do diário: `<sigla do projeto>_<unidade didática>_<data do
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
        // Recarrega o calendário ao trocar o mês ou a agenda; o curso filtra a lista.
        referencia;
        agendaid;
        void carregarEventos();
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
        // Trocar a agenda troca os eventos: a seleção da agenda anterior sai.
        agendaid;
        const mantidos = selecionados.filter((evento) => evento.agendaid === agendaid);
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
                : (ehAcesso ? 'Enviar diário de instrução' : 'Diário de instrução')}</h3>
            <p class="sys-muted">
                {ehAcesso
                    ? 'Registre as observações e os fatos observados dos seus eventos da programação; o diário segue a fila de tarefas da modalidade de fluxo escolhida.'
                    : 'Registre as observações e os fatos observados dos eventos da programação; o diário segue a fila de tarefas da modalidade de fluxo.'}
            </p>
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
        <Alerta tom="erro" papel="status">
            <strong>Editando:</strong> as alterações substituem o registro atual.
        </Alerta>
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else if tipos.length === 0}
        <p class="sys-vazio">
            Cadastre um <strong>modalidade de fluxo</strong> em <strong>Modalidade de fluxo, check-list, legenda e ações</strong> antes de montar o diário.
        </p>
    {:else}
        <form class="gs-acesso-form" aria-labelledby="gs-acesso-titulo" onsubmit={pedirConfirmacao}>

            {#snippet blocoDados()}
            <label class="sys-label" for="gs-di-tipo">Modalidade de fluxo</label>
            <select id="gs-di-tipo" class="sys-selecao" required bind:value={tipoid}
                disabled={editandoId > 0}>
                <option value={0}>Selecione a modalidade de fluxo…</option>
                {#each tipos as tipo (tipo.id)}
                    <option value={tipo.id}>{tipo.title}</option>
                {/each}
            </select>
            {#if editandoId}
                <p class="sys-muted">O fluxo já copiado é preservado na edição.</p>
            {/if}
            {#if tipoSelecionado && (tipoSelecionado.tarefas ?? []).length > 0}
                <FluxoTipo tarefas={tipoSelecionado.tarefas ?? []}
                    rotulo={`Fluxo da modalidade de fluxo “${tipoSelecionado.title}”`} />
            {/if}


            {#if legendasDoTipo.length === 0}
                <Alerta tom="aviso" papel="status">
                    Nenhuma legenda marcada como fato observado. Marque o uso em
                    <strong>Modalidade de fluxo, check-list, legenda e ações</strong>
                    antes de montar o diário.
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
            <p class="sys-muted">Escolha o curso para ver as agendas da programação.</p>

            {#if cursoFiltro !== 0}
            <label class="sys-label" for="gs-di-agenda">Agenda da programação</label>
            <select id="gs-di-agenda" class="sys-selecao" required bind:value={agendaid}>
                <option value={0}>Selecione a agenda…</option>
                {#each opcoesAgendas as agenda (agenda.id)}
                    <option value={agenda.id}>{agenda.nome}</option>
                {/each}
            </select>

            <!-- Calendário do mês com os eventos da agenda: o curso do diário vem
                 dos eventos escolhidos (todos do mesmo curso), sem dropdown. Como na
                 lista de presença, o calendário só aparece depois da agenda. -->
            {#if agendaid === 0}
                <p class="sys-muted" role="status">
                    Selecione a agenda para ver o calendário da programação.
                </p>
            {:else}
                {#if carregandoEventos}
                    <p class="sys-muted" role="status" aria-busy="true">Carregando os eventos…</p>
                {/if}

                <CalendarioMes titulo="Eventos da programação" rotulo={rotuloMes} {celulas}
                    aoAnterior={mesAnterior} aoSeguinte={mesSeguinte} aoDia={abrirDia}
                    rotuloDia={rotuloDiaDiario}
                    contagem={(data: number) => (eventosPorDia.get(data) ?? []).length} />

                <p class="sys-muted">
                    O calendário mostra todos os eventos da agenda. Só é possível selecionar os que têm
                    unidade didática com designação sua em vigor e em que você tem papel de docente no
                    curso do Moodle vinculado a ela.
                </p>

                {#if selecionados.length > 0}
                    <fieldset class="gs-selecionados">
                        <legend>Eventos selecionados</legend>
                        <ul class="gs-eventos-lista">
                            {#each selecionados as evento (evento.id)}
                                <li class="gs-evento-item">
                                    <span class="gs-evento-info">
                                        <strong>{evento.name}</strong>
                                        <span class="sys-muted">
                                            {dataCurta(diaDoEvento(evento))} · {evento.starttime}–{evento.endtime}
                                            {evento.unidades?.length ? ` · ${evento.unidades.join(', ')}` : ''}
                                        </span>
                                    </span>
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-xs"
                                        onclick={() => alternarEvento(evento)}>
                                        Remover<span class="sr-only"> {evento.name}</span>
                                    </button>
                                </li>
                            {/each}
                        </ul>
                    </fieldset>

                    <!-- Ementas das unidades didáticas dos eventos e, delas, os
                         conteúdos curriculares: duas multiseleções em sequência. -->
                    <div class="gs-diario-conteudos">
                        <MultiSelect rotulo="Ementas da unidade didática (obrigatório)"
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
                    </div>
                {/if}
            {/if}
            {:else}
                <p class="sys-muted" role="status">
                    Selecione o curso para ver as agendas da programação.
                </p>
            {/if}
            {/snippet}

            {#snippet blocoEstudantes()}
            {#if cursoDerivado > 0}
                <fieldset class="gs-discentes">
                    <legend>Discentes do curso</legend>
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
                </fieldset>
            {/if}
            {/snippet}

                <fieldset class="gs-acesso-bloco">
                    <legend class="gs-acesso-legenda">
                        <span class="gs-acesso-numero" aria-hidden="true">1</span> Dados do diário
                    </legend>
                    {@render blocoDados()}
                </fieldset>

                <fieldset class="gs-acesso-bloco">
                    <legend class="gs-acesso-legenda">
                        <span class="gs-acesso-numero" aria-hidden="true">2</span> Eventos da programação
                    </legend>
                    <p class="sys-muted">
                        Selecione os eventos das suas unidades como docente; o diário usa o mesmo curso do Moodle.
                    </p>
                    {@render blocoEventos()}
                </fieldset>

                <fieldset class="gs-acesso-bloco">
                    <legend class="gs-acesso-legenda">
                        <span class="gs-acesso-numero" aria-hidden="true">3</span> Discentes, observações e fatos observados
                    </legend>
                    {@render blocoEstudantes()}
                </fieldset>

                {#if !ehAcesso && !editandoId && config.podeGerir === true}
                    <!-- Exportação da etapa (§16): os diários encaminhados. A lista
                         de cadastrados e o CSV são da gestão (`manage`). -->
                    <div class="gs-exportar">
                        <BotaoExportar {config} entidade="diario" {aoErro} />
                    </div>
                {/if}

                <div class="gs-acesso-acoes">
                    {#if editandoId}
                        <button type="button" class="sys-botao sys-botao-contorno" onclick={aoCancelar}>
                            Cancelar
                        </button>
                    {:else}
                        <button type="button" class="sys-botao sys-botao-contorno" onclick={() => void reiniciar()}>
                            Limpar
                        </button>
                    {/if}
                    <button type="submit" class="sys-botao sys-botao-primario" disabled={salvando} aria-busy={salvando}>
                        {editandoId ? 'Salvar diário' : (ehAcesso ? 'Enviar diário' : 'Encaminhar diário')}
                    </button>
                </div>
        </form>
    {/if}
    </div>
    </details>
</div>

<!-- Dia do calendário: eventos do curso naquela data, com Selecionar/Remover. -->
<dialog bind:this={dialogoDia} class="sys-caixa-dialogo gs-modal-largo" aria-labelledby="gs-di-dia-titulo"
    oncancel={(evento) => { evento.preventDefault(); fecharDia(); }}>
    <div class="sys-painel-cabecalho">
        <div class="sys-faixa-escura">
            <h2 id="gs-di-dia-titulo">
                {diaAberto ? dataCurta(diaAberto) : 'Dia'}
            </h2>
        </div>
        <button type="button" class="sys-botao sys-botao-fantasma sys-botao-sm" onclick={fecharDia}>Fechar</button>
    </div>
    <div class="sys-cartao-corpo sys-dialogo-corpo">

        {#if diaDetalhe.length === 0}
            <p class="sys-vazio">Nenhum evento da programação deste curso nesta data.</p>
        {:else}
            <ul class="gs-eventos-lista">
                {#each diaDetalhe as evento (evento.id)}
                    {@const marcado = selecionados.some((item) => item.id === evento.id)}
                    <li class="gs-evento-item">
                        <div class="gs-evento-info">
                            <strong>{evento.name}</strong>
                            <span class="sys-muted">
                                {evento.starttime}–{evento.endtime} · {evento.agendanome}
                                {evento.unidades?.length ? ` · ${evento.unidades.join(', ')}` : ''}
                            </span>
                        </div>
                        {#if !marcado && evento.unidadesdocente.length === 0}
                            <Selo tom="aviso">Sem designação e papel de docente</Selo>
                        {/if}
                        <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                            disabled={!marcado && evento.unidadesdocente.length === 0}
                            onclick={() => alternarEvento(evento)}>
                            {marcado ? 'Remover' : 'Selecionar'}
                        </button>
                    </li>
                {/each}
            </ul>
        {/if}
    </div>
</dialog>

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
    /* Exportar CSV da etapa: botão à direita, como nos cadastrados da lista. */
    .gs-exportar {
        display: flex;
        justify-content: flex-end;
    }
</style>
