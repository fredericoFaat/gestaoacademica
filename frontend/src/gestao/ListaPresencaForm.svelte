<script lang="ts">
    import { ChevronDownOutline, ClipboardCheckOutline } from 'flowbite-svelte-icons';
    import Selo from '../lib/ui/Selo.svelte';
    import { onMount, tick } from 'svelte';
    import { operationApi } from '../lib/api';
    import { mesAnterior as mesAnteriorDe, chave, chaveDoDia, inicioDoMes, isoDoDia, mesSeguinte as mesSeguinteDe, montarCalendario, type Celula } from '../lib/calendario';
    import { dataCurta, mesAno, SEM_DATA } from '../lib/datas';
    import type { ConfigApp } from '../lib/mount';
    import CalendarioMes from '../lib/CalendarioMes.svelte';
    import CodigoConfirmacao from '../lib/CodigoConfirmacao.svelte';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import FluxoTipo from './FluxoTipo.svelte';
    import MultiSelect from '../lib/MultiSelect.svelte';
    import Alerta from '../lib/ui/Alerta.svelte';
    import type {
        Agenda,
        DadosDetalhe,
        ListaPresencaAluno,
        ListaPresencaEventoMoodle,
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
        aoDetalhar = () => {},
    }: {
        config: ConfigApp;
        aoSalvo: (mensagem: string) => void;
        /**
         * 'novo' é a etapa Lista do assistente; 'acesso' é o formulário
         * alternativo de envio, numa tela só e no desenho do Acesso (§12).
         */
        variante?: 'novo' | 'acesso';
        /** Erro da lista embutida de listas cadastradas (etapa, não Acesso). */
        aoErro?: (mensagem: string) => void;
        aoDetalhar?: (dados: DadosDetalhe, gatilho: HTMLElement) => void;
    } = $props();

    // Mesmo formulário, duas apresentações: a etapa do assistente e o Acesso.
    // O estado e a gravação são únicos para as duas telas não divergirem.
    let ehAcesso = $derived(variante === 'acesso');
    // Recarrega as listas cadastradas no fim da etapa depois de encaminhar ou excluir.
    let versaoListas = $state(0);

    // Modalidades de fluxo da lista: a etapa Tipo de lista de presença saiu, então o
    // formulário escolhe a modalidade de fluxo e a fila vem dele.
    let tipos = $state<TipoFluxo[]>([]);
    // Tempo limite fixo (20 minutos) para montar a lista depois do primeiro evento;
    // o backend grava o snapshot na lista.
    const TEMPO_LIMITE = 20;
    let agendas = $state<Agenda[]>([]);
    // Legendas marcadas como motivo de ausência: escolhidas já na criação da lista.
    let legendas = $state<{ id: number; name: string; sigla?: string }[]>([]);
    // Título da lista: gerado como Lista_de_presença_ + 4 números e editável.
    let titulo = $state('');
    let tipoid = $state(0);
    // Mais de uma agenda pode compor a lista: o encontro pode ter eventos de
    // agendas diferentes (a seleção vira multiseleção de agendas).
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
     * Troca o filtro e limpa a agenda escolhida quando ela sai da lista ou o
     * curso volta ao estado inicial (a agenda fica escondida até a escolha).
     */
    function filtrarAgendas(valor: number): void {
        cursoFiltro = valor;
        if (valor === 0) {
            agendaids = [];
            selecionados = [];
            return;
        }
        const permitidas = new Set(agendas
            .filter((agenda) => valor === -1
                ? Number(agenda.cursoid ?? 0) <= 0
                : Number(agenda.cursoid ?? 0) === valor)
            .map((agenda) => agenda.id));
        agendaids = agendaids.filter((id) => permitidas.has(id));
        selecionados = selecionados.filter((evento) => agendaids.includes(evento.agendaid));
    }
    let observacoes = $state('');
    let referencia = $state<Date>(inicioDoMes(new Date()));
    let eventos = $state<ListaPresencaEventoMoodle[]>([]);
    let selecionados = $state<ListaPresencaEventoMoodle[]>([]);
    let discentes = $state<Estudante[]>([]);
    let alunos = $state<Record<number, 'P' | 'A'>>({});
    // Motivo de ausência de cada ausente, escolhido já na criação da lista: o
    // docente que a recebe não altera a marcação nem o motivo.
    let motivos = $state<Record<number, number>>({});
    // Docentes com designação de **docente** em vigor nas unidades dos eventos.
    let docentes = $state<{ id: number; nome: string; username: string }[]>([]);
    let docenteid = $state(0);
    // Docente ausente: a lista vai direto para a primeira tarefa do fluxo.
    let docenteausente = $state(false);
    // Acesso irregular: declara que a lista está sendo montada depois da janela de
    // 20 minutos. Libera a seleção do evento e fica gravado na lista.
    let acessoirregular = $state(false);
    // Presença de turma: libera os eventos das unidades em que o usuário está na
    // turma do vínculo do curso, mesmo sem ser estudante da subturma do evento.
    let presencadeturma = $state(false);
    // Filtro da lista de discentes: presentes, ausentes ou ambos. A marcação
    // padrão já nasce 'P' (ver carregarEstudantes).
    let filtroPresenca = $state<'todos' | 'P' | 'A'>('todos');

    let carregando = $state(true);
    let carregandoEventos = $state(false);
    let carregandoEstudantes = $state(false);
    let salvando = $state(false);
    let erro = $state('');
    let aviso = $state('');
    let confirmar = $state(false);
    let diaAberto = $state<number | null>(null);
    let dialogoDia: HTMLDialogElement | undefined = $state();
    let requisicaoEventos = 0;
    /** Evita que uma resposta atrasada do Título sobrescreva a seleção atual. */
    let requisicaoTitulo = 0;

    let tipoSelecionado = $derived(tipos.find((tipo) => tipo.id === tipoid) ?? null);
    const tempoLimite = TEMPO_LIMITE;
    let celulas = $derived(montarCalendario(referencia));
    let rotuloMes = $derived(mesAno(referencia));
    // O servidor já filtra por agenda; a tela reforça o filtro para a troca de
    // agenda não deixar no calendário um evento da agenda anterior.
    let eventosDaAgenda = $derived(
        agendaids.length > 0
            ? eventos.filter((evento) => agendaids.includes(evento.agendaid))
            : eventos,
    );
    let discentesFiltrados = $derived(
        filtroPresenca === 'todos'
            ? discentes
            : discentes.filter((discente) => (alunos[discente.id] ?? 'P') === filtroPresenca),
    );
    /** Chave local do dia do evento (a data de calendário, não o instante do site). */
    function diaDoEvento(evento: ListaPresencaEventoMoodle): number {
        return evento.datacalendario ? chaveDoDia(evento.datacalendario) : evento.data;
    }
    let eventosPorDia = $derived.by(() => {
        const mapa = new Map<number, ListaPresencaEventoMoodle[]>();
        for (const evento of eventosDaAgenda) {
            const dia = diaDoEvento(evento);
            const lista = mapa.get(dia) ?? [];
            lista.push(evento);
            mapa.set(dia, lista);
        }
        return mapa;
    });
    // Subturmas herdadas pelos eventos selecionados: delas saem os discentes.
    let subturmasSelecionadas = $derived.by(() => {
        const ids = new Set<number>();
        for (const evento of selecionados) {
            for (const id of evento.subturmaids ?? []) ids.add(id);
        }
        return [...ids];
    });
    // Unidades da lista: as da designação em vigor e, no caminho da "Presença de
    // turma", as unidades em que o usuário está na turma do vínculo do curso.
    let unidadesSelecionadas = $derived.by(() => {
        const ids = new Set<number>();
        for (const evento of selecionados) {
            const unidades = evento.unidadesdocente.length > 0
                ? evento.unidadesdocente
                : (evento.unidadesturma ?? []);
            for (const id of unidades) ids.add(id);
        }
        return [...ids];
    });
    // Todas as unidades dos eventos escolhidos: os docentes designados saem delas,
    // inclusive para quem monta a lista como estudante da subturma (§11).
    let unidadesDosEventos = $derived.by(() => {
        const ids = new Set<number>();
        for (const evento of selecionados) {
            for (const id of evento.unidadeids ?? []) ids.add(id);
        }
        return [...ids];
    });
    let cursoComum = $derived.by(() => {
        if (selecionados.length === 0) return 0;
        let comuns = [...selecionados[0].courseids];
        for (const evento of selecionados.slice(1)) {
            comuns = comuns.filter((id) => evento.courseids.includes(id));
        }
        return comuns[0] ?? 0;
    });
    // O projeto pedagógico é **herdado dos eventos**: a unidade didática com
    // designação em vigor chega ao currículo e o vínculo do curso traz o
    // projeto. Só vale o projeto comum a todos os eventos escolhidos — a tela não
    // oferece dropdown para trocar (§16).
    let projetosComuns = $derived.by(() => {
        if (selecionados.length === 0) return [];
        let comuns = selecionados[0].projetos.map((projeto) => projeto.id);
        for (const evento of selecionados.slice(1)) {
            const ids = evento.projetos.map((projeto) => projeto.id);
            comuns = comuns.filter((id) => ids.includes(id));
        }
        return comuns;
    });
    let projetoHerdado = $derived.by(() => {
        if (projetosComuns.length !== 1) return null;
        const id = projetosComuns[0];
        for (const evento of selecionados) {
            const projeto = evento.projetos.find((item) => item.id === id);
            if (projeto) return projeto;
        }
        return null;
    });
    let projetoid = $derived(projetoHerdado?.id ?? 0);
    // Explica por que não há projeto herdado (o envio fica bloqueado).
    let motivoSemProjeto = $derived.by(() => {
        if (selecionados.length === 0 || projetoid > 0) return '';
        return projetosComuns.length > 1
            ? 'As unidades didáticas dos eventos selecionados estão em mais de um projeto pedagógico.'
            : 'As unidades didáticas dos eventos selecionados não estão em nenhum projeto pedagógico.';
    });
    let diaDetalhe = $derived(eventosPorDia.get(diaAberto ?? 0) ?? []);
    let horarioLimite = $derived.by(() => {
        if (!tipoSelecionado || selecionados.length === 0) return 0;
        const primeiro = selecionados.reduce((menor, evento) => {
            const inicio = inicioDoEvento(evento);
            return menor === 0 || inicio < menor ? inicio : menor;
        }, 0);
        return primeiro + tempoLimite * 60;
    });
    // Acesso irregular abre a janela: a marcação é o registro de que ela foi ampliada.
    let dentroDoPrazo = $derived(acessoirregular || horarioLimite === 0 || Date.now() / 1000 < horarioLimite);

    function inicioDoEvento(evento: ListaPresencaEventoMoodle): number {
        // `data` é a meia-noite do site: somar o horário dá o instante real do
        // evento em qualquer fuso (reconstruir a data local deslocava a janela).
        const [hora, minuto] = evento.starttime.split(':').map(Number);
        return evento.data + (hora || 0) * 3600 + (minuto || 0) * 60;
    }

    function mesAnterior(): void {
        referencia = mesAnteriorDe(referencia);
    }

    function mesSeguinte(): void {
        referencia = mesSeguinteDe(referencia);
    }

    /** Nome acessível do dia: data e quantidade de eventos da programação. */
    function rotuloDiaPresenca(celula: Celula): string {
        const doDia = eventosPorDia.get(celula.data) ?? [];
        return `${dataCurta(celula.data)}${doDia.length > 0 ? `, ${doDia.length} evento(s)` : ''}`;
    }

    /** Eventos da programação nas unidades em que o usuário é docente em vigor. */
    async function carregarEventos(): Promise<void> {
        const inicio = chave(referencia);
        const ultimoDia = new Date(referencia.getFullYear(), referencia.getMonth() + 1, 0);
        const fim = chave(ultimoDia) + 86399;
        const requisicao = ++requisicaoEventos;
        carregandoEventos = true;
        erro = '';
        // O recorte do mês vai também em datas ISO: o dia da programação é gravado
        // no fuso do site e o timestamp bruto pode cair no mês anterior.
        const r = await operationApi<{ eventos: ListaPresencaEventoMoodle[] }>(
            config.apiUrl, config.sesskey, 'lista_presenca_eventos', {
                agendaids, inicio, fim,
                inicioData: isoDoDia(referencia), fimData: isoDoDia(ultimoDia),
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

    async function carregarEstudantes(): Promise<void> {
        if (!projetoid || !cursoComum) {
            discentes = [];
            return;
        }
        carregandoEstudantes = true;
        const r = await operationApi<{ estudantes: Estudante[] }>(
            config.apiUrl, config.sesskey, 'lista_presenca_estudantes', {
                cursoid: cursoComum,
                projetoid,
                unidadeids: unidadesSelecionadas,
                subturmaids: subturmasSelecionadas,
            },
        );
        carregandoEstudantes = false;
        if (!r.ok) {
            erro = r.error;
            discentes = [];
            return;
        }
        discentes = r.estudantes;
        const marcações: Record<number, 'P' | 'A'> = {};
        for (const discente of discentes) {
            marcações[discente.id] = alunos[discente.id] ?? 'P';
        }
        alunos = marcações;
        // Trocar os eventos muda as subturmas: motivo de quem saiu da lista cai.
        const motivosAtuais: Record<number, number> = {};
        for (const discente of discentes) {
            if (motivos[discente.id]) {
                motivosAtuais[discente.id] = motivos[discente.id];
            }
        }
        motivos = motivosAtuais;
    }

    /** Docentes com designação de docente em vigor nas unidades dos eventos. */
    async function carregarDocentes(): Promise<void> {
        if (unidadesDosEventos.length === 0) {
            docentes = [];
            docenteid = 0;
            return;
        }
        const r = await operationApi<{ docentes: { id: number; nome: string; username: string }[] }>(
            config.apiUrl, config.sesskey, 'lista_presenca_docentes', {
                unidadeids: unidadesDosEventos,
            },
        );
        if (!r.ok) {
            return;
        }
        docentes = r.docentes;
        if (!docentes.some((docente) => docente.id === docenteid)) {
            docenteid = 0;
        }
    }

    /** Mesmo curso do Moodle e dentro do tempo limite do primeiro evento. */
    function podeSelecionar(evento: ListaPresencaEventoMoodle): boolean {
        const usado = selecionados.find((item) => item.id === evento.id);
        if (usado) return true;
        if (!temPermissaoEvento(evento)) return false;
        if (!tipoSelecionado) return false;
        const lista = [...selecionados, evento];
        let cursos = [...lista[0].courseids];
        for (const item of lista.slice(1)) {
            cursos = cursos.filter((id) => item.courseids.includes(id));
        }
        if (cursos.length === 0) return false;
        // Acesso irregular declarado pela gestão: a janela de 20 minutos não é
        // conferida aqui nem no servidor, e a marcação vai gravada na lista.
        if (acessoirregular) return true;
        const primeiro = lista.reduce((menor, item) => {
            const inicio = inicioDoEvento(item);
            return menor === 0 || inicio < menor ? inicio : menor;
        }, 0);
        return Date.now() / 1000 < primeiro + tempoLimite * 60;
    }

    /**
     * Permissão de montar a lista com o evento: designação em vigor na unidade
     * didática, estudante da subturma do evento (§11) ou — com **Presença de
     * turma** marcada — a turma do vínculo do curso da unidade.
     */
    function temPermissaoEvento(evento: ListaPresencaEventoMoodle): boolean {
        if (evento.unidadesdocente.length > 0 || evento.souestudante) return true;
        return presencadeturma && (evento.unidadesturma?.length ?? 0) > 0;
    }

    async function alternarEvento(evento: ListaPresencaEventoMoodle): Promise<void> {
        erro = '';
        aviso = '';
        if (selecionados.some((item) => item.id === evento.id)) {
            selecionados = selecionados.filter((item) => item.id !== evento.id);
            await recarregarSelecao();
            return;
        }
        if (!podeSelecionar(evento)) {
            erro = !temPermissaoEvento(evento)
                ? 'Este evento não tem unidade didática com designação sua em vigor, turma sua sem “Presença de turma” marcado nem subturma sua.'
                : 'Os eventos precisam ser do mesmo curso do Moodle e o tempo limite do primeiro evento já passou.';
            return;
        }
        selecionados = [...selecionados, evento].sort((a, b) => inicioDoEvento(a) - inicioDoEvento(b));
        await recarregarSelecao();
    }

    /** Depois de mudar os eventos, recarrega os discentes da turma do projeto herdado. */
    async function recarregarSelecao(): Promise<void> {
        alunos = {};
        discentes = [];
        await carregarEstudantes();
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

    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        erro = '';
        aviso = '';
        if (!tipoid) {
            erro = 'Selecione a modalidade de fluxo da lista de presença.';
            return;
        }
        if (selecionados.length === 0) {
            erro = 'Selecione ao menos um evento no calendário.';
            return;
        }
        if (!dentroDoPrazo) {
            erro = 'O tempo limite para montar a lista de presença já passou.';
            return;
        }
        if (!projetoid) {
            erro = motivoSemProjeto || 'Os eventos escolhidos não têm um projeto pedagógico em comum.';
            return;
        }
        if (discentes.length === 0) {
            erro = 'Não há discentes nas subturmas dos eventos inscritos no curso do Moodle.';
            return;
        }
        if (discentes.some((discente) => !alunos[discente.id])) {
            erro = 'Marque P (presente) ou A (ausente) para todos os discentes.';
            return;
        }
        if (discentes.some((discente) => alunos[discente.id] === 'A' && !motivos[discente.id])) {
            erro = 'Selecione o motivo de ausência de cada discente marcado como ausente.';
            return;
        }
        if (!docenteausente && !docenteid) {
            erro = 'Selecione o docente designado que recebe a lista ou marque “Docente ausente”.';
            return;
        }
        // O Título mora no modal de confirmação (§6): não bloqueia aqui. Vazio, o
        // servidor gera o próximo na criação; preenchido, grava o valor digitado.
        confirmar = true;
    }

    $effect(() => {
        // O Título automático depende do projeto e do primeiro evento: refaz a
        // sugestão quando a seleção muda (o valor é editável na confirmação).
        projetoid;
        selecionados.map((evento) => evento.id).join(',');
        void carregarProximoTitulo();
    });

    async function salvar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const r = await operationApi(config.apiUrl, config.sesskey, 'lista_presenca_salvar', {
            entidade: 'lista',
            name: titulo.trim(),
            tipoid,
            projetoid,
            docenteid,
            docenteausente: docenteausente ? 1 : 0,
            acessoirregular: acessoirregular ? 1 : 0,
            presencadeturma: presencadeturma ? 1 : 0,
            observacoes,
            eventos: selecionados.map((evento) => evento.id),
            alunos: discentes.map((discente) => ({
                userid: discente.id,
                presenca: alunos[discente.id],
                motivolegendaid: motivos[discente.id] ?? 0,
            })),
        });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        versaoListas++;
        aoSalvo(docenteausente
            ? 'Lista de presença encaminhada direto para a primeira tarefa do fluxo (docente ausente).'
            : 'Lista de presença encaminhada ao docente designado.');
        reiniciar();
    }

    /** Exclusão na lista embutida: atualiza as listas e avisa pelo toast. */
    function excluiu(mensagem: string): void {
        versaoListas++;
        aoSalvo(mensagem);
    }

    async function reiniciar(): Promise<void> {
        titulo = '';
        observacoes = '';
        selecionados = [];
        discentes = [];
        alunos = {};
        motivos = {};
        docenteid = 0;
        docenteausente = false;
        acessoirregular = false;
        presencadeturma = false;
        await carregarProximoTitulo();
        await carregarEventos();
    }

    /**
     * Título sugerido pelo servidor (editável no modal de confirmação):
     * `<sigla do projeto>_<unidade>_<data do evento>_<evento>_` + 4 números.
     */
    async function carregarProximoTitulo(): Promise<void> {
        const requisicao = ++requisicaoTitulo;
        const r = await operationApi<{ titulo: string }>(config.apiUrl, config.sesskey,
            'lista_presenca_proximo_codigo', {
                campo: 'lista',
                projetoid,
                eventos: selecionados.map((evento) => evento.id),
            });
        if (requisicao !== requisicaoTitulo) return;
        titulo = r.ok ? (r.titulo ?? '') : '';
    }

    onMount(async () => {
        const [lista, prog, tituloLista] = await Promise.all([
            operationApi<{ tipos: TipoFluxo[]; legendas: { id: number; name: string; sigla?: string }[] }>(
                config.apiUrl, config.sesskey, 'lista_presenca_listar'),
            operationApi<{ agendas: Agenda[] }>(config.apiUrl, config.sesskey, 'programacao_listar'),
            operationApi<{ titulo: string }>(config.apiUrl, config.sesskey,
                'lista_presenca_proximo_codigo', { campo: 'lista' }),
        ]);
        carregando = false;
        if (!lista.ok) {
            erro = lista.error;
        } else {
            tipos = lista.tipos;
            legendas = lista.legendas ?? [];
        }
        if (prog.ok) {
            agendas = prog.agendas;
        }
        if (tituloLista.ok) {
            titulo = tituloLista.titulo ?? '';
        }
        await carregarEventos();
    });

    $effect(() => {
        // Recarrega o calendário ao trocar mês ou agenda.
        referencia;
        agendaids.join(',');
        void carregarEventos();
    });

    $effect(() => {
        // As unidades dos eventos definem os docentes designados disponíveis.
        unidadesDosEventos.join(',');
        void carregarDocentes();
    });

    $effect(() => {
        // Trocar as agendas remove da seleção os eventos que saíram delas.
        agendaids.join(',');
        const mantidos = selecionados.filter((evento) => agendaids.length === 0
            || agendaids.includes(evento.agendaid));
        if (mantidos.length !== selecionados.length) {
            selecionados = mantidos;
        }
    });

</script>

<div class="gs-acesso">
    <!-- Formulário inteiro em um card com accordion (padrão do Aviso e da
         Programação): o cabeçalho é o resumo e o corpo traz os alertas, os
         blocos e as ações. A lista de cadastrados fica fora, no App (§13). -->
    <details class="sys-cartao gs-novo-card" open>
    <summary class="gs-acesso-hero gs-novo-resumo">
        <span class="gs-acesso-icone" aria-hidden="true">
            <ClipboardCheckOutline />
        </span>
        <div class="gs-acesso-chamada">
            <h3 id="gs-acesso-titulo">{ehAcesso ? 'Enviar lista de presença' : 'Lista de presença'}</h3>
            <p class="sys-muted">
                {ehAcesso
                    ? 'Monte a lista dos seus eventos, marque presenças e motivos e escolha o docente designado que assina a lista.'
                    : 'Monte a lista dos eventos, registre presenças e motivos e escolha o docente designado.'}
            </p>
        </div>
        <span class="gs-novo-seta" aria-hidden="true"><ChevronDownOutline /></span>
    </summary>

    <div class="sys-cartao-corpo gs-novo-corpo">
    {#if erro}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {/if}
    {#if aviso}
        <Alerta tom="sucesso" papel="status">{aviso}</Alerta>
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else if tipos.length === 0}
        <p class="sys-vazio">
            Cadastre um <strong>modalidade de fluxo</strong> em <strong>Modalidade de fluxo, check-list, legenda e ações</strong> antes de montar a lista.
        </p>
    {:else}
        <form class="gs-acesso-form" aria-labelledby="gs-acesso-titulo" onsubmit={pedirConfirmacao}>

            {#snippet blocoDados()}
                <label class="sys-label" for="gs-lp-tipo">Modalidade de fluxo</label>
                <select id="gs-lp-tipo" class="sys-selecao" required bind:value={tipoid}>
                    <option value={0}>Selecione a modalidade de fluxo…</option>
                    {#each tipos as tipo (tipo.id)}
                        <option value={tipo.id}>{tipo.title}</option>
                    {/each}
                </select>
                {#if tipoSelecionado && (tipoSelecionado.tarefas ?? []).length > 0}
                    <FluxoTipo tarefas={tipoSelecionado.tarefas ?? []}
                        rotulo={`Fluxo da modalidade de fluxo “${tipoSelecionado.title}”`} />
                {/if}
            {/snippet}

            {#snippet blocoEventos()}
                <label class="sys-label" for="gs-lp-curso">Curso</label>
                <select id="gs-lp-curso" class="sys-selecao" value={cursoFiltro}
                    onchange={(evento) => filtrarAgendas(Number(evento.currentTarget.value))}>
                    <option value={0}>Selecione o curso…</option>
                    <option value={-1}>Sem curso</option>
                    {#each cursosDasAgendas as curso (curso.id)}
                        <option value={curso.id}>{curso.nome}</option>
                    {/each}
                </select>
                <p class="sys-muted">Escolha o curso para ver as agendas da programação.</p>

                {#if cursoFiltro === 0}
                    <p class="sys-muted" role="status">
                        Selecione o curso para ver as agendas da programação.
                    </p>
                {:else}
                <MultiSelect rotulo="Agendas"
                    opcoes={opcoesAgendas}
                    bind:selecionados={agendaids} textoVazio="Nenhuma agenda para este curso." />

                {#if agendaids.length === 0}
                    <p class="sys-muted" role="status">
                        Selecione ao menos uma agenda para ver o calendário da programação.
                    </p>
                {:else}
                {#if carregandoEventos}
                    <p class="sys-muted" role="status" aria-busy="true">Carregando os eventos…</p>
                {/if}

                <CalendarioMes titulo="Eventos da programação" rotulo={rotuloMes} {celulas} aoAnterior={mesAnterior}
                    aoSeguinte={mesSeguinte} aoDia={abrirDia} rotuloDia={rotuloDiaPresenca}
                    contagem={(data: number) => (eventosPorDia.get(data) ?? []).length} />

                <p class="sys-muted">
                    O calendário mostra todos os eventos das agendas selecionadas. Só é possível selecionar os que têm
                    unidade didática com designação sua em vigor — cadastrada em Designação com o usuário,
                    as unidades didáticas e o período de início e término.
                </p>

                {#if selecionados.length > 0}
                    <fieldset class="gs-selecionados">
                        <legend>Eventos selecionados</legend>
                        <ul class="gs-eventos-lista">
                            {#each selecionados as evento (evento.id)}
                                <li class="gs-evento-item">
                                    <span>
                                        <strong>{evento.name}</strong>
                                        <span class="sys-muted">
                                            {dataCurta(diaDoEvento(evento))} · {evento.starttime}–{evento.endtime}
                                            {evento.unidades?.length ? ` · ${evento.unidades.join(', ')}` : ''}
                                        </span>
                                    </span>
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-xs"
                                        onclick={() => void alternarEvento(evento)}>
                                        Remover<span class="sr-only"> {evento.name}</span>
                                    </button>
                                </li>
                            {/each}
                        </ul>
                        <p class="sys-muted">
                            Tempo limite: até {tempoLimite} minuto(s) depois do início do primeiro evento.
                            A opção <strong>Acesso irregular</strong> fica no modal do dia, junto da seleção
                            dos eventos.
                        </p>
                    </fieldset>
                {/if}
                {/if}
                {/if}
            {/snippet}

            {#snippet blocoEstudantes()}
                <!-- Projeto herdado dos eventos: só leitura, sem dropdown. -->
                <span class="sys-label">Projeto pedagógico</span>
                <p>{projetoHerdado?.title ?? SEM_DATA}</p>
                <p class="sys-muted">
                    O projeto pedagógico vem dos eventos escolhidos: a unidade didática do evento chega ao
                    currículo e o vínculo do curso traz o projeto. Não há projeto a escolher.
                </p>
                {#if motivoSemProjeto}
                    <Alerta tom="aviso" papel="status">{motivoSemProjeto}</Alerta>
                {/if}

                {#if projetoid > 0}
                    <fieldset class="gs-discentes">
                        <legend>Discentes das subturmas dos eventos</legend>
                        <label class="sys-label" for="gs-lp-filtro-presenca">Filtrar por presença</label>
                        <select id="gs-lp-filtro-presenca" class="sys-selecao" bind:value={filtroPresenca}>
                            <option value="todos">Presentes e ausentes</option>
                            <option value="P">Presentes (P)</option>
                            <option value="A">Ausentes (A)</option>
                        </select>
                        {#if carregandoEstudantes}
                            <p class="sys-muted" role="status" aria-busy="true">Carregando os discentes…</p>
                        {:else if discentes.length === 0}
                            <p class="sys-vazio">
                                Nenhum discente inscrito no curso está nas subturmas herdadas pelos eventos.
                            </p>
                        {:else if discentesFiltrados.length === 0}
                            <p class="sys-vazio">Nenhum discente com a presença selecionada neste filtro.</p>
                        {:else}
                            <ul class="gs-discentes-lista">
                                {#each discentesFiltrados as discente (discente.id)}
                                    <li class="gs-discente">
                                        <span class="gs-discente-nome">
                                            <strong>{discente.nome}</strong>
                                        </span>
                                        <!-- Botões (não rádio oculto): o foco não rola o formulário ao
                                             marcar P/A, que era o salto de tela ao clicar (§17). -->
                                        <span class="gs-presenca" role="radiogroup" aria-label={`Presença de ${discente.nome}`}>
                                            <button type="button" role="radio"
                                                aria-checked={alunos[discente.id] === 'P'}
                                                class="sys-botao sys-botao-contorno sys-botao-xs"
                                                class:gs-presenca-ativo={alunos[discente.id] === 'P'}
                                                onclick={() => (alunos = { ...alunos, [discente.id]: 'P' })}>
                                                P
                                            </button>
                                            <button type="button" role="radio"
                                                aria-checked={alunos[discente.id] === 'A'}
                                                class="sys-botao sys-botao-contorno sys-botao-xs"
                                                class:gs-presenca-ativo={alunos[discente.id] === 'A'}
                                                onclick={() => (alunos = { ...alunos, [discente.id]: 'A' })}>
                                                A
                                            </button>
                                        </span>
                                        {#if alunos[discente.id] === 'A'}
                                            <label class="gs-motivo">
                                                <span class="sr-only">Motivo da ausência de {discente.nome}</span>
                                                <select class="sys-selecao sys-selecao-sm"
                                                    bind:value={motivos[discente.id]}>
                                                    <option value={0}>Selecione o motivo…</option>
                                                    {#each legendas as legenda (legenda.id)}
                                                        <option value={legenda.id}>
                                                            {legenda.sigla ? `${legenda.sigla} · ${legenda.name}` : legenda.name}
                                                        </option>
                                                    {/each}
                                                </select>
                                            </label>
                                        {/if}
                                    </li>
                                {/each}
                            </ul>
                        {/if}
                    </fieldset>
                {/if}

                <label class="sys-label" for="gs-lp-docente">Docente designado</label>
                <select id="gs-lp-docente" class="sys-selecao" bind:value={docenteid}
                    disabled={docenteausente || docentes.length === 0}>
                    <option value={0}>
                        {docentes.length === 0
                            ? 'Nenhum docente com designação de docente em vigor nestas unidades'
                            : 'Selecione o docente…'}
                    </option>
                    {#each docentes as docente (docente.id)}
                        <option value={docente.id}>{docente.nome}</option>
                    {/each}
                </select>
                <label class="gs-acesso-opcao">
                    <input type="checkbox" bind:checked={docenteausente} />
                    Docente ausente
                </label>
                <p class="sys-muted">
                    O docente escolhido recebe a lista com as marcações e os motivos já registrados:
                    ele não altera presença nem motivo, registra o parecer (ou não) e encaminha para o
                    responsável pela primeira tarefa do fluxo. Com <strong>docente ausente</strong> a
                    lista vai direto para essa primeira tarefa.
                </p>
            {/snippet}

            {#snippet blocoObservacoes()}
                <label class="sys-label" for="gs-lp-observacoes">Observações do docente</label>
                <textarea id="gs-lp-observacoes" class="sys-area-texto" rows="4" bind:value={observacoes}></textarea>
            {/snippet}

                <fieldset class="gs-acesso-bloco">
                    <legend class="gs-acesso-legenda">
                        <span class="gs-acesso-numero" aria-hidden="true">1</span> Dados da lista
                    </legend>
                    {@render blocoDados()}
                </fieldset>

                <fieldset class="gs-acesso-bloco">
                    <legend class="gs-acesso-legenda">
                        <span class="gs-acesso-numero" aria-hidden="true">2</span> Eventos da programação
                    </legend>
                    <p class="sys-muted">
                        Selecione os eventos das suas unidades como docente; a lista usa o mesmo curso do Moodle.
                    </p>
                    {@render blocoEventos()}
                </fieldset>

                <fieldset class="gs-acesso-bloco">
                    <legend class="gs-acesso-legenda">
                        <span class="gs-acesso-numero" aria-hidden="true">3</span> Discentes e presença
                    </legend>
                    {@render blocoEstudantes()}
                </fieldset>

                <fieldset class="gs-acesso-bloco">
                    <legend class="gs-acesso-legenda">
                        <span class="gs-acesso-numero" aria-hidden="true">4</span> Observações do docente
                    </legend>
                    {@render blocoObservacoes()}
                </fieldset>

                <div class="gs-acesso-acoes">
                    <button type="button" class="sys-botao sys-botao-contorno" onclick={() => void reiniciar()}>
                        Limpar
                    </button>
                    <button type="submit" class="sys-botao sys-botao-primario" disabled={salvando} aria-busy={salvando}>
                        {ehAcesso ? 'Enviar lista' : 'Encaminhar lista'}
                    </button>
                </div>
        </form>
    {/if}
    </div>
    </details>
</div>

<dialog bind:this={dialogoDia} class="sys-caixa-dialogo gs-modal-largo" aria-labelledby="gs-lp-dia-titulo"
    oncancel={(evento) => { evento.preventDefault(); fecharDia(); }}>
    <div class="sys-painel-cabecalho">
        <div class="sys-faixa-escura">
            <h2 id="gs-lp-dia-titulo">
                {diaAberto ? dataCurta(diaAberto) : 'Dia'}
            </h2>
        </div>
        <button type="button" class="sys-botao sys-botao-fantasma sys-botao-sm" onclick={fecharDia}>Fechar</button>
    </div>
    <div class="sys-cartao-corpo sys-dialogo-corpo">

        {#if diaDetalhe.length === 0}
            <p class="sys-vazio">Nenhum evento da programação nesta data.</p>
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
                        <!-- Quantas listas de presença já registram este evento. -->
                        <Selo tom="neutro" tamanho="sm">{evento.listas ?? 0} lista(s)</Selo>
                        {#if !marcado && evento.unidadesdocente.length === 0}
                            <Selo tom="aviso">Sem designação</Selo>
                        {/if}
                        <!-- O usuário logado não está em nenhuma turma das unidades do evento. -->
                        {#if !evento.souturma}
                            <Selo tom="aviso">Sem turma nas unidades</Selo>
                        {/if}
                        <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                            disabled={!marcado && !podeSelecionar(evento)}
                            onclick={() => void alternarEvento(evento)}>
                            {marcado ? 'Remover' : 'Selecionar'}
                        </button>
                    </li>
                {/each}
            </ul>
        {/if}

        <!-- Acesso irregular e presença de turma moram no modal do dia: é onde o
             evento é escolhido e onde o botão Selecionar fica bloqueado.
             Mesma fonte de estado do formulário, gravada em `acessoirregular`. -->
        <div class="gs-acesso-opcoes">
            <label class="gs-acesso-opcao">
                <input type="checkbox" bind:checked={acessoirregular} />
                Acesso irregular
            </label>
            <!-- Presença de turma: os eventos das unidades em que o usuário está na
                 turma do vínculo do curso ficam selecionáveis, mesmo sem ele ser
                 estudante da subturma do evento. -->
            <label class="gs-acesso-opcao">
                <input type="checkbox" bind:checked={presencadeturma} />
                Presença de turma
            </label>
        </div>
        <p class="sys-muted">
            Tempo limite: até {tempoLimite} minuto(s) depois do início do primeiro evento.
            Com <strong>Acesso irregular</strong> marcado a janela não é conferida e a marcação fica
            registrada na lista. Com <strong>Presença de turma</strong>, os eventos das unidades da sua
            turma ficam selecionáveis mesmo que você não pertença à subturma do evento.
            {#if !dentroDoPrazo}
                <strong>O prazo terminou; marque “Acesso irregular” ou remova eventos.</strong>
            {/if}
        </p>
    </div>
</dialog>

<DialogoConfirmacao
    aberto={confirmar}
    titulo="Encaminhar lista de presença"
    mensagem={`Registrar a lista do tipo "${tipoSelecionado?.title ?? SEM_DATA}" com ${selecionados.length} evento(s) e ${discentes.length} discente(s), encaminhando-a ${docenteausente ? 'direto para a primeira tarefa do fluxo (docente ausente)' : 'ao docente designado'}? A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Encaminhar"
    aoConfirmar={salvar}
    aoCancelar={() => (confirmar = false)}
>
    <!-- O Título é o rótulo do registro e, como nos demais cadastros (§6), fica
         na confirmação da gravação: já vem preenchido pelo servidor e é editável. -->
    {#snippet detalhe()}
        <CodigoConfirmacao id="gs-lp-codigo-confirmacao" bind:valor={titulo}
            ajuda="Gerado automaticamente como Lista_de_presença_ + 4 números; pode ser editado." />
    {/snippet}
</DialogoConfirmacao>

<style>
    /* Calendário, eventos escolhidos e discentes vêm de `gestao/app.css`: as
       mesmas classes são usadas pelo diário de instrução. */
    /* As duas opções de liberação ficam lado a lado no rodapé do modal do dia. */
    .gs-acesso-opcoes {
        display: flex;
        flex-wrap: wrap;
        gap: 0.25rem 1.5rem;
    }
    .gs-presenca {
        display: inline-flex;
        gap: 0.35rem;
    }
    .gs-presenca-ativo {
        background: var(--sys-dark);
        border-color: var(--sys-dark);
        /* Texto claro sobre a faixa escura: token do tema, nunca hex solto (§6). */
        color: var(--color-primary-content);
    }
</style>
