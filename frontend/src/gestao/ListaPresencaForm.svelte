<script module lang="ts">
/** Lista cadastrada aberta para edição (`lista_presenca_detalhar`). */
export interface ListaPresencaEdicao {
    id: number;
    enqueteid: number;
    title: string;
    name?: string;
    tipoid: number;
    tiponome?: string;
    modalidadeid?: number;
    modalidadenome?: string;
    projetoid: number;
    projetonome?: string;
    docentenome?: string;
    docenteid: number;
    docenteausente: number;
    acessoirregular: number;
    presencadeturma: number;
    reprogramacao: number;
    unidadereprogramadaid: number;
    observacoes: string;
    eventos: {
        eventoid: number; data: number; datacalendario?: string; nome: string; starttime: string;
        endtime: string; unidadeids: number[]; courseids: number[]; agendaid?: number;
    }[];
    alunos: { userid: number; presenca: string; motivolegendaid: number; observacao: string }[];
}
</script>

<script lang="ts">
    import PainelServico from './PainelServico.svelte';
    import { rotuloLegenda } from '../lib/legendas';
    import { Table, TableBodyRow } from 'flowbite-svelte';
    import { ChevronDownOutline, ClipboardCheckOutline } from 'flowbite-svelte-icons';
    import Selo from '../lib/ui/Selo.svelte';
    import { onMount, untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import { SEM_DATA, dataCurta, dataDoCalendario, hojeInputData } from '../lib/datas';
    import { chaveDoDia } from '../lib/calendario';
    import type { ConfigApp } from '../lib/mount';
    import CodigoConfirmacao from '../lib/CodigoConfirmacao.svelte';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import FluxoTipo from './FluxoTipo.svelte';
    import AvisoSemPlano from './programacao/AvisoSemPlano.svelte';
    import MatrizSelecaoEventos from './programacao/MatrizSelecaoEventos.svelte';
    import BarraProgramacao from './programacao/BarraProgramacao.svelte';
    import type { ResumoEventos } from './programacao/matriz';
    import Alerta from '../lib/ui/Alerta.svelte';
    import AvisoEdicao from '../lib/AvisoEdicao.svelte';
    import type {
        Agenda,
        HorarioModalidade,
        ListaPresencaEventoMoodle,
        ModalidadeDiario,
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
        eventoInicial = null,
        aoEventoInicial = () => {},
        registro = null,
        aoCancelar = () => {},
    }: {
        config: ConfigApp;
        aoSalvo: (mensagem: string) => void;
        /**
         * Lista cadastrada em edição (só a gestão): o formulário abre com o snapshot e
         * grava com `id`. Modalidade, fluxo e docente designado ficam como na criação.
         */
        registro?: ListaPresencaEdicao | null;
        /** Sai da edição (o App limpa o registro). */
        aoCancelar?: () => void;
        /**
         * Evento da programação pedido pelo link direto
         * (`gestao.php?abrir=listapresenca&eventoid=N`): a lista nova abre com o curso,
         * a agenda, o dia e o evento já escolhidos.
         */
        eventoInicial?: { eventoid: number; agendaid: number; data: string } | null;
        /** Avisa o App que o evento inicial foi aplicado (ele não volta a ser aplicado). */
        aoEventoInicial?: () => void;
    } = $props();
    // Dia aberto na matriz agenda × evento (o link direto abre no dia do evento).
    let diaMatriz = $state(hojeInputData());

    // Modalidades de fluxo da lista: a etapa Tipo de lista de presença saiu, então o
    // formulário escolhe a modalidade de fluxo e a fila vem dele.
    let tipos = $state<TipoFluxo[]>([]);
    // Modalidades de lista de presença que o perfil alcança: a lista escolhe uma e
    // herda dela a modalidade de fluxo e a check-list (como o diário de rotina, §11).
    let modalidadesLista = $state<ModalidadeDiario[]>([]);
    let modalidadeid = $state(0);
    let modalidadeSelecionada = $derived(
        modalidadesLista.find((modalidade) => Number(modalidade.id) === Number(modalidadeid)) ?? null,
    );
    // Reserva do tempo limite quando o evento não traz o da agenda (o padrão do
    // cadastro). O valor de verdade é o `tempolimite` da agenda de cada evento.
    const TEMPO_LIMITE_PADRAO = 20;
    let agendas = $state<Agenda[]>([]);
    // Eventos de cada modalidade de horário: dão as colunas da matriz de seleção.
    let modalidades = $state<HorarioModalidade[]>([]);
    // Legendas marcadas como motivo de ausência: escolhidas já na criação da lista.
    let legendas = $state<{ id: number; name: string; sigla?: string }[]>([]);
    // Modalidades de legenda: o formulário avisa quando a de motivos de ausência
    // não existe (as legendas do motivo saem dela, não da marcação de serviço).
    let categorias = $state<{ id: number; tipo: string }[]>([]);
    let categoriaMotivoExiste = $derived(categorias.some(
        (categoria) => categoria.tipo === 'motivoausencia'));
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
    // Totais da semana da matriz: os indicadores da barra (desenho da Programação).
    let resumoSemana = $state<ResumoEventos>({ eventos: 0, avulsos: 0, unidades: 0 });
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
    let selecionados = $state<ListaPresencaEventoMoodle[]>([]);
    let discentes = $state<Estudante[]>([]);
    let alunos = $state<Record<number, 'P' | 'A'>>({});
    // Motivo de ausência de cada ausente, escolhido já na criação da lista: o
    // docente que a recebe não altera a marcação nem o motivo.
    let motivos = $state<Record<number, number>>({});
    // Observação opcional de cada discente (texto livre de uma linha).
    let observacoesAlunos = $state<Record<number, string>>({});
    // Docentes com designação de **docente** em vigor nas unidades dos eventos.
    let docentes = $state<{ id: number; nome: string; username: string }[]>([]);
    let docenteid = $state(0);
    // Docente ausente: a lista vai direto para a primeira tarefa do fluxo.
    let docenteausente = $state(false);
    // Acesso irregular: o discente da subturma não conseguiu montar a lista dentro
    // do tempo limite da agenda; libera o evento fora do prazo e fica gravado.
    let acessoirregular = $state(false);
    // Presença de turma: quem cria a lista não é da subturma do evento (qualquer
    // usuário com acesso ao serviço); fica gravado na lista. Fora da subturma e
    // fora do prazo, as duas opções precisam estar marcadas.
    let presencadeturma = $state(false);
    // Reprogramação: a presença é registrada para outra unidade didática do
    // currículo do projeto herdado; os docentes designados e o docente escolhido
    // passam a ser dessa unidade, e a lista grava que houve reprogramação.
    let reprogramacao = $state(false);
    let unidadeReprogramadaId = $state(0);
    let unidadesProjeto = $state<{ id: number; nome: string }[]>([]);
    let carregandoUnidadesProjeto = $state(false);
    let requisicaoUnidadesProjeto = 0;
    // Filtro da lista de discentes: presentes, ausentes ou ambos. A marcação
    // padrão já nasce 'P' (ver carregarEstudantes).
    let filtroPresenca = $state<'todos' | 'P' | 'A'>('todos');

    let carregando = $state(true);
    let carregandoEstudantes = $state(false);
    let salvando = $state(false);
    let erro = $state('');
    let aviso = $state('');
    let confirmar = $state(false);
    // Modal "Abrir lista de presença": eventos escolhidos e ações de envio.
    let listaAberta = $state(false);
    let dialogoLista = $state<HTMLDialogElement | null>(null);
    // Muda depois de encaminhar: a matriz relê os eventos (contagem de listas).
    let versaoEventos = $state(0);
    /** Evita que uma resposta atrasada do Título sobrescreva a seleção atual. */
    let requisicaoTitulo = 0;

    // O id do tipo chega cru do banco (texto): compara pelos números.
    let tipoSelecionado = $derived(tipos.find((tipo) => Number(tipo.id) === Number(tipoid)) ?? null);
    // A modalidade de fluxo é a da modalidade escolhida: o servidor também a deriva e
    // ignora o `tipoid` do cliente.
    let editando = $derived((registro?.enqueteid ?? 0) > 0);
    /** Eventos da lista em edição: a própria lista não conta na regra de uma lista por evento. */
    let eventosDoRegistro = $derived(new Set((registro?.eventos ?? []).map((e) => Number(e.eventoid))));
    $effect(() => {
        // Na edição o fluxo já foi copiado: vale o tipo gravado na lista.
        tipoid = editando ? Number(registro?.tipoid ?? 0) : Number(modalidadeSelecionada?.tipoid ?? 0);
    });
    let discentesFiltrados = $derived(
        filtroPresenca === 'todos'
            ? discentes
            : discentes.filter((discente) => (alunos[discente.id] ?? 'P') === filtroPresenca),
    );
    // Subturmas herdadas pelos eventos selecionados: delas saem os discentes.
    let subturmasSelecionadas = $derived.by(() => {
        const ids = new Set<number>();
        for (const evento of selecionados) {
            for (const id of evento.subturmaids ?? []) ids.add(id);
        }
        return [...ids];
    });
    // Unidade da lista: a unidade didática **comum** aos eventos escolhidos (os
    // eventos do encontro precisam compartilhar a unidade) — a mesma regra de
    // `salvar_lista()`. Os discentes e os docentes designados saem dela.
    let unidadesDosEventos = $derived(unidadesComuns(selecionados));
    let unidadesSelecionadas = $derived(unidadesDosEventos);
    // Unidades que definem os docentes designados: a da reprogramação (quando
    // marcada) ou as dos eventos. Reprogramação sem unidade escolhida não lista
    // docentes — o docente precisa ser da unidade para a qual a presença vai.
    let unidadesDosDocentes = $derived(reprogramacao
        ? (unidadeReprogramadaId > 0 ? [unidadeReprogramadaId] : [])
        : unidadesDosEventos);
    // Ids escolhidos: o card e a seleção perguntam "está marcado?" por evento.
    let idsSelecionados = $derived(new Set(selecionados.map((evento) => evento.id)));
    let cursoComum = $derived(cursosEmComum(selecionados)[0] ?? 0);
    // O projeto pedagógico é **herdado dos eventos**: a unidade didática do
    // evento chega ao currículo e o vínculo do curso traz o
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
    // Todos os eventos escolhidos ainda dentro da janela da sua agenda (a regra é
    // por evento, como em `salvar_lista()`).
    let dentroDoPrazo = $derived(acessoirregular || selecionados.every(dentroDaJanela));

    function inicioDoEvento(evento: ListaPresencaEventoMoodle): number {
        // `data` é a meia-noite do site: somar o horário dá o instante real do
        // evento em qualquer fuso (reconstruir a data local deslocava a janela).
        const [hora, minuto] = evento.starttime.split(':').map(Number);
        return evento.data + (hora || 0) * 3600 + (minuto || 0) * 60;
    }

    /**
     * O evento está no prazo: já começou e ainda não passou do tempo limite da
     * agenda (início ≤ agora < início + tempo limite) — a mesma conta de
     * `salvar_lista()`.
     */
    function dentroDaJanela(evento: ListaPresencaEventoMoodle): boolean {
        // Evento que ainda não começou também está fora do prazo.
        const agora = Date.now() / 1000;
        const inicio = inicioDoEvento(evento);
        return agora >= inicio && agora < inicio + minutosDaAgenda(evento) * 60;
    }

    /** Tempo limite (minutos) cadastrado na agenda do evento. */
    function minutosDaAgenda(evento: ListaPresencaEventoMoodle): number {
        return evento.tempolimite && evento.tempolimite > 0 ? evento.tempolimite : TEMPO_LIMITE_PADRAO;
    }

    /** Cursos do Moodle comuns a todos os eventos (a lista é de um curso só). */
    function cursosEmComum(lista: ListaPresencaEventoMoodle[]): number[] {
        if (lista.length === 0) return [];
        return lista.slice(1).reduce(
            (comuns, evento) => comuns.filter((id) => evento.courseids.includes(id)),
            [...lista[0].courseids],
        );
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
        const marcacoes: Record<number, 'P' | 'A'> = {};
        for (const discente of discentes) {
            marcacoes[discente.id] = alunos[discente.id] ?? 'P';
        }
        alunos = marcacoes;
        // Trocar os eventos muda as subturmas: motivo de quem saiu da lista cai.
        const motivosAtuais: Record<number, number> = {};
        for (const discente of discentes) {
            if (motivos[discente.id]) {
                motivosAtuais[discente.id] = motivos[discente.id];
            }
        }
        motivos = motivosAtuais;
        // A observação de quem continua na lista é preservada; a de quem saiu cai.
        const observacoesAtuais: Record<number, string> = {};
        for (const discente of discentes) {
            if (observacoesAlunos[discente.id]) {
                observacoesAtuais[discente.id] = observacoesAlunos[discente.id];
            }
        }
        observacoesAlunos = observacoesAtuais;
    }

    /** Docentes com designação de docente em vigor na unidade da lista. */
    async function carregarDocentes(unidadeids: number[]): Promise<void> {
        if (unidadeids.length === 0) {
            docentes = [];
            docenteid = 0;
            return;
        }
        const r = await operationApi<{ docentes: { id: number; nome: string; username: string }[] }>(
            config.apiUrl, config.sesskey, 'lista_presenca_docentes', {
                unidadeids,
            },
        );
        if (!r.ok) {
            return;
        }
        docentes = r.docentes;
        // Na edição o docente é o gravado (dono da etapa 1): não é trocado aqui.
        if (!editando && !docentes.some((docente) => docente.id === docenteid)) {
            docenteid = 0;
        }
    }

    /** Unidades didáticas do currículo do projeto herdado (opção Reprogramação). */
    async function carregarUnidadesProjeto(projeto: number): Promise<void> {
        const pedido = ++requisicaoUnidadesProjeto;
        if (projeto <= 0) {
            unidadesProjeto = [];
            unidadeReprogramadaId = 0;
            return;
        }
        carregandoUnidadesProjeto = true;
        const r = await operationApi<{ unidades: { id: number; nome: string }[] }>(
            config.apiUrl, config.sesskey, 'lista_presenca_unidades_projeto', { projetoid: projeto },
        );
        if (pedido !== requisicaoUnidadesProjeto) return;
        carregandoUnidadesProjeto = false;
        unidadesProjeto = r.ok ? r.unidades : [];
        if (!r.ok) erro = r.error;
        // Outro projeto: a unidade escolhida antes pode não ser do novo currículo.
        if (!unidadesProjeto.some((unidade) => unidade.id === unidadeReprogramadaId)) {
            unidadeReprogramadaId = 0;
        }
    }

    /**
     * Quem pode selecionar: o **discente da subturma** do evento (§11) — ou, com
     * **Presença de turma**, qualquer usuário com acesso ao serviço — dentro do tempo
     * limite da agenda do evento ou, fora dele, com **Acesso irregular**. Os
     * eventos precisam estar no mesmo curso do Moodle. A designação de docente
     * não libera a seleção — o docente designado é quem recebe a lista.
     */
    /**
     * Uma lista de presença por evento: o evento que já tem lista não entra (na edição,
     * os eventos da própria lista continuam livres). O servidor reforça.
     */
    function jaTemLista(evento: ListaPresencaEventoMoodle): boolean {
        return Number(evento.listas ?? 0) > 0 && !eventosDoRegistro.has(evento.id);
    }

    function podeSelecionar(evento: ListaPresencaEventoMoodle): boolean {
        if (idsSelecionados.has(evento.id)) return true;
        if (jaTemLista(evento)) return false;
        if (!pertenceAoEvento(evento) || !noPrazo(evento) || !tipoSelecionado) return false;
        return mesmoEncontro(evento) && cursosEmComum([...selecionados, evento]).length > 0;
    }

    /** Unidades didáticas presentes em todos os eventos da lista. */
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
     * regra de `salvar_lista()`.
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

    /** Subturma do evento ou, fora dela, com "Presença de turma" declarada. */
    function pertenceAoEvento(evento: ListaPresencaEventoMoodle): boolean {
        return evento.souestudante === true || presencadeturma;
    }

    /** Dentro da janela da agenda ou, fora dela, com "Acesso irregular". */
    function noPrazo(evento: ListaPresencaEventoMoodle): boolean {
        return acessoirregular || dentroDaJanela(evento);
    }

    async function alternarEvento(evento: ListaPresencaEventoMoodle): Promise<void> {
        erro = '';
        aviso = '';
        if (idsSelecionados.has(evento.id)) {
            selecionados = selecionados.filter((item) => item.id !== evento.id);
            await recarregarSelecao();
            return;
        }
        if (!podeSelecionar(evento)) {
            erro = !pertenceAoEvento(evento)
                ? 'Você não está na subturma deste evento: marque “Presença de turma” para criar a lista mesmo assim.'
                : !noPrazo(evento)
                    ? 'O tempo limite da agenda para este evento já passou: marque “Acesso irregular”.'
                    : !mesmoEncontro(evento)
                        ? 'Os eventos da lista precisam ser do mesmo dia, ter o mesmo início e término e a mesma unidade didática.'
                        : 'Os eventos precisam ser do mesmo curso do Moodle.';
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


    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        erro = '';
        aviso = '';
        if (!modalidadeid && !editando) {
            erro = 'Selecione a modalidade de lista de presença.';
            return;
        }
        if (!tipoid) {
            erro = 'A modalidade de lista de presença escolhida não tem modalidade de fluxo.';
            return;
        }
        if (selecionados.length === 0) {
            erro = 'Selecione ao menos um evento na matriz agenda × evento.';
            return;
        }
        // Na edição a subturma e o prazo já foram conferidos na criação.
        if (!dentroDoPrazo && !editando) {
            erro = 'O tempo limite da agenda de um dos eventos escolhidos já passou: marque “Acesso irregular” ou remova-o da lista.';
            return;
        }
        // A opção que liberou um evento pode ter sido desmarcada depois da escolha.
        if (!editando && !selecionados.every(pertenceAoEvento)) {
            erro = 'Você não está na subturma de um dos eventos escolhidos: marque “Presença de turma” ou remova-o da lista.';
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
        if (reprogramacao && !unidadeReprogramadaId) {
            erro = 'Selecione a unidade didática da reprogramação.';
            return;
        }
        if (!editando && !docenteausente && !docenteid) {
            erro = 'Selecione o docente responsável que recebe a lista ou marque “Docente ausente”.';
            return;
        }
        // O Título mora no modal de confirmação (§6): não bloqueia aqui. Vazio, o
        // servidor gera o próximo na criação; preenchido, grava o valor digitado.
        listaAberta = false;
        confirmar = true;
    }

    /** Abre o modal com os eventos escolhidos; só faz sentido com seleção. */
    function abrirLista(): void {
        erro = '';
        if (selecionados.length === 0) {
            erro = 'Selecione ao menos um evento na matriz agenda × evento.';
            return;
        }
        listaAberta = true;
    }

    /** Fecha o modal sem alterar a seleção. */
    function fecharLista(): void {
        listaAberta = false;
    }

    // O <dialog> nativo segue o estado, como os demais modais do plugin.
    $effect(() => {
        if (!dialogoLista) return;
        if (listaAberta && !dialogoLista.open) {
            dialogoLista.showModal();
        } else if (!listaAberta && dialogoLista.open) {
            dialogoLista.close();
        }
    });

    $effect(() => {
        // O Título automático depende do projeto e do primeiro evento: refaz a
        // sugestão quando a seleção muda (o valor é editável na confirmação).
        projetoid;
        reprogramacao;
        unidadeReprogramadaId;
        selecionados.map((evento) => evento.id).join(',');
        void carregarProximoTitulo();
    });

    async function salvar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const r = await operationApi(config.apiUrl, config.sesskey, 'lista_presenca_salvar', {
            // Com id a API regrava o snapshot da lista (só a gestão); sem id, cria.
            id: editando ? registro?.enqueteid : undefined,
            entidade: 'lista',
            // O servidor lê o Título em `title` (§6): só `name` fazia o valor
            // digitado ser trocado pelo automático.
            title: titulo.trim(),
            name: titulo.trim(),
            tipoid,
            modalidadeid,
            projetoid,
            docenteid,
            docenteausente: docenteausente ? 1 : 0,
            acessoirregular: acessoirregular ? 1 : 0,
            presencadeturma: presencadeturma ? 1 : 0,
            reprogramacao: reprogramacao ? 1 : 0,
            unidadereprogramadaid: reprogramacao ? unidadeReprogramadaId : 0,
            observacoes,
            eventos: selecionados.map((evento) => evento.id),
            alunos: discentes.map((discente) => ({
                userid: discente.id,
                presenca: alunos[discente.id],
                motivolegendaid: motivos[discente.id] ?? 0,
                observacao: (observacoesAlunos[discente.id] ?? '').trim(),
            })),
        });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        if (editando) {
            listaAberta = false;
            aoSalvo('Lista de presença atualizada.');
            return;
        }
        aoSalvo(docenteausente
            ? 'Lista de presença encaminhada direto para a primeira tarefa do fluxo (docente ausente).'
            : 'Lista de presença encaminhada ao docente responsável.');
        void reiniciar();
    }

    async function reiniciar(): Promise<void> {
        listaAberta = false;
        titulo = '';
        observacoes = '';
        selecionados = [];
        discentes = [];
        alunos = {};
        motivos = {};
        observacoesAlunos = {};
        docenteid = 0;
        docenteausente = false;
        acessoirregular = false;
        presencadeturma = false;
        reprogramacao = false;
        unidadeReprogramadaId = 0;
        versaoEventos++;
        await carregarProximoTitulo();
    }

    /**
     * Título sugerido pelo servidor (editável no modal de confirmação):
     * `<sigla do projeto>_<unidade>_<data do evento>_<evento>_` + 4 números.
     */
    async function carregarProximoTitulo(): Promise<void> {
        const requisicao = ++requisicaoTitulo;
        // Na edição o Título é o gravado: a sugestão não o substitui.
        if (editando) return;
        const r = await operationApi<{ titulo: string }>(config.apiUrl, config.sesskey,
            'lista_presenca_proximo_codigo', {
                campo: 'lista',
                projetoid,
                eventos: selecionados.map((evento) => evento.id),
                // A reprogramação troca a unidade do Título pela escolhida.
                unidadereprogramadaid: reprogramacao ? unidadeReprogramadaId : 0,
            });
        if (requisicao !== requisicaoTitulo) return;
        titulo = r.ok ? (r.titulo ?? '') : '';
    }

    onMount(async () => {
        const [lista, prog, tituloLista] = await Promise.all([
            operationApi<{
                tipos: TipoFluxo[];
                modalidades?: ModalidadeDiario[];
                legendas: { id: number; name: string; sigla?: string }[];
                categorias?: { id: number; tipo: string }[];
            }>(
                config.apiUrl, config.sesskey, 'lista_presenca_listar'),
            operationApi<{ agendas: Agenda[]; modalidades: HorarioModalidade[] }>(config.apiUrl, config.sesskey,
                'programacao_listar'),
            operationApi<{ titulo: string }>(config.apiUrl, config.sesskey,
                'lista_presenca_proximo_codigo', { campo: 'lista' }),
        ]);
        carregando = false;
        if (!lista.ok) {
            erro = lista.error;
        } else {
            tipos = lista.tipos;
            modalidadesLista = (lista.modalidades ?? []).map((modalidade) => ({
                ...modalidade, id: Number(modalidade.id), tipoid: Number(modalidade.tipoid),
            }));
            legendas = lista.legendas ?? [];
            categorias = lista.categorias ?? [];
        }
        if (prog.ok) {
            agendas = prog.agendas;
            modalidades = prog.modalidades ?? [];
        }
        if (tituloLista.ok) {
            titulo = tituloLista.titulo ?? '';
        }
        if (registro) {
            await aplicarRegistro(registro);
        } else if (eventoInicial) {
            const pedido = eventoInicial;
            aoEventoInicial();
            await aplicarEventoInicial(pedido);
        }
    });

    /**
     * Abre a lista cadastrada para edição: Título, declarações, observações, os
     * eventos do snapshot (a matriz reabre nas agendas e no dia deles) e a marcação
     * de cada discente. Os eventos vêm do snapshot, com o projeto gravado, para o
     * projeto herdado e os discentes serem os da lista.
     */
    async function aplicarRegistro(lista: ListaPresencaEdicao): Promise<void> {
        titulo = lista.title;
        modalidadeid = Number(lista.modalidadeid ?? 0);
        observacoes = lista.observacoes ?? '';
        docenteid = Number(lista.docenteid ?? 0);
        docenteausente = Number(lista.docenteausente ?? 0) === 1;
        acessoirregular = Number(lista.acessoirregular ?? 0) === 1;
        presencadeturma = Number(lista.presencadeturma ?? 0) === 1;
        reprogramacao = Number(lista.reprogramacao ?? 0) === 1;
        unidadeReprogramadaId = Number(lista.unidadereprogramadaid ?? 0);
        const projeto = { id: Number(lista.projetoid), name: lista.projetonome ?? '', title: lista.projetonome ?? '' };
        const agendaids_ = [...new Set(lista.eventos.map((e) => Number(e.agendaid ?? 0)).filter((id) => id > 0))];
        if (agendaids_.length > 0) {
            const agenda = agendas.find((item) => Number(item.id) === agendaids_[0]);
            const cursoDaAgenda = Number(agenda?.cursoid ?? 0);
            cursoFiltro = cursoDaAgenda > 0 ? cursoDaAgenda : -1;
            agendaids = agendaids_;
        }
        const primeiro = lista.eventos[0];
        if (primeiro?.datacalendario) {
            diaMatriz = primeiro.datacalendario;
        }
        selecionados = lista.eventos.map((evento) => ({
            id: Number(evento.eventoid),
            name: evento.nome,
            data: evento.data,
            datacalendario: evento.datacalendario,
            starttime: evento.starttime,
            endtime: evento.endtime,
            agendaid: Number(evento.agendaid ?? 0),
            agendanome: agendas.find((item) => Number(item.id) === Number(evento.agendaid ?? 0))?.title ?? '',
            unidadeids: [...evento.unidadeids],
            unidadesdocente: [],
            // Já conferido na criação: a edição não volta a exigir subturma/prazo.
            souestudante: true,
            courseids: [...evento.courseids],
            projetos: [projeto],
        }));
        const marcacoes: Record<number, 'P' | 'A'> = {};
        const motivosGravados: Record<number, number> = {};
        const observacoesGravadas: Record<number, string> = {};
        for (const aluno of lista.alunos) {
            marcacoes[aluno.userid] = aluno.presenca === 'A' ? 'A' : 'P';
            if (aluno.motivolegendaid) motivosGravados[aluno.userid] = aluno.motivolegendaid;
            if (aluno.observacao) observacoesGravadas[aluno.userid] = aluno.observacao;
        }
        alunos = marcacoes;
        motivos = motivosGravados;
        observacoesAlunos = observacoesGravadas;
        await carregarEstudantes();
    }

    /**
     * Link direto: escolhe o curso e a agenda do evento, abre o dia dele na matriz e
     * seleciona o evento com as mesmas regras do clique no card (subturma ou
     * "Presença de turma", prazo da agenda ou "Acesso irregular"). Fora delas o evento
     * não entra e a tela mostra o motivo: marcada a opção, basta clicar no card.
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
                inicioData: pedido.data, fimData: pedido.data, diario: false,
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
        // O clique no card do Cronograma de aprendizagem identifica o evento inicial.
        // Pré-seleciona-o mesmo antes da modalidade; as validações de prazo e
        // subturma continuam bloqueando o envio até as opções correspondentes
        // serem marcadas pelo usuário.
        selecionados = [evento];
        await recarregarSelecao();
    }

    $effect(() => {
        // Reprogramação marcada: as unidades vêm do currículo do projeto herdado
        // (que muda com os eventos escolhidos).
        const projeto = reprogramacao ? projetoid : 0;
        untrack(() => void carregarUnidadesProjeto(projeto));
    });

    $effect(() => {
        // A unidade da lista (eventos ou reprogramação) define os docentes designados disponíveis.
        const unidadeids = unidadesDosDocentes;
        untrack(() => void carregarDocentes(unidadeids));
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
    <!-- Moldura do formato de curso Moderno (PainelServico, gs-md-*): o título e o
         Voltar no cabeçalho azul-marinho; o formulário do serviço no corpo. -->
    <PainelServico idTitulo="gs-acesso-titulo">
    {#snippet icone()}<ClipboardCheckOutline />{/snippet}
    {#snippet titulo()}{editando ? 'Editar lista de presença' : 'Lista de presença'}{/snippet}

    {#if erro}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {/if}
    {#if registro}
        <!-- Mesmo formulário do Novo: a faixa avisa que o Salvar substitui a lista. -->
        <AvisoEdicao {registro} />
    {/if}
    {#if aviso}
        <Alerta tom="sucesso" papel="status">{aviso}</Alerta>
    {/if}
    {#if !carregando && !categoriaMotivoExiste}
        <Alerta tom="aviso" papel="status">
            A modalidade de legenda <strong>Motivos de ausência</strong> não existe.
            Cadastre-a em <strong>Modalidade de legenda</strong> para escolher os motivos das ausências.
        </Alerta>
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else if modalidadesLista.length === 0 && !editando}
        <p class="sys-vazio">
            Cadastre uma <strong>Modalidade de lista de presença</strong> (grupo Cadastros) antes de montar a
            lista: é dela que a lista herda a modalidade de fluxo e a check-list.
        </p>
    {:else}
        <form id="gs-lp-form" class="gs-acesso-form gs-prog-form" aria-labelledby="gs-acesso-titulo" onsubmit={pedirConfirmacao}>

            {#snippet blocoDados()}
                <label class="sys-label" for="gs-lp-modalidade">Modalidade de lista de presença</label>
                <select id="gs-lp-modalidade" class="sys-selecao" required={!editando} disabled={editando}
                    bind:value={modalidadeid}>
                    <option value={0}>Selecione a modalidade de lista de presença…</option>
                    {#each modalidadesLista as modalidade (modalidade.id)}
                        <option value={Number(modalidade.id)}>{modalidade.title}</option>
                    {/each}
                </select>
                {#if modalidadeSelecionada && modalidadeSelecionada.tarefas.length > 0}
                    <FluxoTipo tarefas={modalidadeSelecionada.tarefas}
                        rotulo={`Fluxo herdado da modalidade de fluxo “${modalidadeSelecionada.tiponome}”`} />
                {/if}
                {#if editando}
                    <p class="sys-muted">
                        Na edição a modalidade{registro?.modalidadenome ? ` “${registro.modalidadenome}”` : ''}, o fluxo
                        {registro?.tiponome ? ` “${registro.tiponome}”` : ''} e o docente designado ficam como na criação.
                    </p>
                {/if}
                <!-- A check-list herdada fica no modal "Lista de presença", como nos diários. -->
            {/snippet}

            {#snippet blocoEventos()}
                <!-- A mesma barra da Programação: curso, agendas e os indicadores da semana. -->
                <BarraProgramacao id="gs-lp" {cursoFiltro} cursos={cursosDasAgendas} aoCurso={filtrarAgendas}
                    {opcoesAgendas} bind:agendaids resumo={resumoSemana} />
            {/snippet}

            {#snippet blocoEstudantes()}
                <!-- Projeto herdado dos eventos: só leitura, sem dropdown. -->
                <span class="sys-label">Projeto pedagógico</span>
                <p>{projetoHerdado?.title ?? SEM_DATA}</p>
                {#if motivoSemProjeto}
                    <Alerta tom="aviso" papel="status">{motivoSemProjeto}</Alerta>
                {/if}

                {#if projetoid > 0}
                    <div class="gs-discentes">
                        <h5 class="sys-label">Discentes das subturmas dos eventos</h5>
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
                            <!-- Uma linha por discente: nome, presença (P/A) e o motivo, que só
                                 é pedido para o ausente. Tabela do kit (§6). -->
                            <div class="gs-lp-presencas">
                                <Table striped={true} border={false} class="sys-tabela"
                                    aria-label="Discentes e presença">
                                    <thead>
                                        <tr>
                                            <th scope="col">Discente</th>
                                            <th scope="col">Presença</th>
                                            <th scope="col">Motivo da ausência</th>
                                            <th scope="col">Observação (opcional)</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {#each discentesFiltrados as discente (discente.id)}
                                            <TableBodyRow>
                                                <th scope="row" class="gs-lp-discente">{discente.nome}</th>
                                                <td>
                                                    <!-- Botões (não rádio oculto): o foco não rola o formulário ao
                                                         marcar P/A, que era o salto de tela ao clicar (§17). -->
                                                    <span class="gs-presenca" role="radiogroup"
                                                        aria-label={`Presença de ${discente.nome}`}>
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
                                                </td>
                                                <td>
                                                    {#if alunos[discente.id] === 'A'}
                                                        <label class="gs-motivo">
                                                            <span class="sr-only">Motivo da ausência de {discente.nome}</span>
                                                            <select class="sys-selecao sys-selecao-sm"
                                                                bind:value={motivos[discente.id]}>
                                                                <option value={0}>Selecione o motivo…</option>
                                                                {#each legendas as legenda (legenda.id)}
                                                                    <option value={legenda.id}>
                                                                        {rotuloLegenda(legenda.sigla, legenda.name)}
                                                                    </option>
                                                                {/each}
                                                            </select>
                                                        </label>
                                                    {:else}
                                                        <span class="sys-muted">{SEM_DATA}</span>
                                                    {/if}
                                                </td>
                                                <td>
                                                    <label class="gs-lp-observacao">
                                                        <span class="sr-only">Observação sobre {discente.nome}</span>
                                                        <input type="text" class="sys-campo sys-campo-sm" maxlength="500"
                                                            bind:value={observacoesAlunos[discente.id]} />
                                                    </label>
                                                </td>
                                            </TableBodyRow>
                                        {/each}
                                    </tbody>
                                </Table>
                            </div>
                        {/if}
                    </div>
                {/if}

                <label class="sys-label" for="gs-lp-docente">Docente responsável</label>
                {#if editando}
                    <!-- O docente é dono da etapa 1 do fluxo: a edição o preserva. -->
                    <p class="sys-muted">
                        {Number(registro?.docenteausente ?? 0) === 1
                            ? 'Docente ausente (definido na criação).'
                            : `Docente responsável: ${registro?.docentenome || SEM_DATA} (definido na criação).`}
                    </p>
                {:else}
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
                {/if}
            {/snippet}

            {#snippet blocoObservacoes()}
                <label class="sys-label" for="gs-lp-observacoes">Observações</label>
                <textarea id="gs-lp-observacoes" class="sys-area-texto" rows="4" bind:value={observacoes}></textarea>
            {/snippet}

                <fieldset class="gs-acesso-bloco">
                    <legend class="gs-acesso-legenda">
                        <span class="gs-acesso-numero" aria-hidden="true">1</span> Dados da lista
                    </legend>
                    {@render blocoDados()}
                </fieldset>

                <!-- Eventos da programação (e a matriz) só depois da modalidade de
                     fluxo: sem ela nenhum evento pode ser selecionado. -->
                {#if tipoid > 0}
                    <fieldset class="gs-acesso-bloco">
                        <legend class="gs-acesso-legenda">
                            <span class="gs-acesso-numero" aria-hidden="true">2</span> Eventos da programação
                        </legend>
                        {@render blocoEventos()}

                    <!-- Matriz agenda × evento (componente compartilhado com a Programação):
                         aqui só seleciona os eventos já criados para a nova lista. -->
                    {#if cursoFiltro !== 0 && agendaids.length > 0}
                    <!-- A mesma matriz da Programação (a semana do dia, um dia embaixo do
                         outro), com o card de seleção da lista. -->
                    <MatrizSelecaoEventos {config} id="gs-lp-matriz" {agendaids} {agendas} {modalidades}
                        bind:dia={diaMatriz}
                        mostrarSelecionados={false} versao={versaoEventos} {selecionados} {podeSelecionar} aoAlternar={alternarEvento}
                        bind:resumo={resumoSemana}
                        aoErro={(mensagem) => (erro = mensagem)}>
                        {#snippet selos(evento, marcado)}
                            <!-- Quantas listas de presença já registram este evento. -->
                            {#if !marcado && jaTemLista(evento)}
                                <!-- Uma lista de presença por evento. -->
                                <Selo tom="aviso" tamanho="sm">Já tem lista de presença</Selo>
                            {:else}
                                <Selo tom="neutro" tamanho="sm">{evento.listas ?? 0} lista(s)</Selo>
                            {/if}
                            <!-- Fora da subturma do evento: só com "Presença de turma". -->
                            {#if !marcado && !evento.souestudante}
                                <Selo tom="aviso" tamanho="sm">Sem subturma</Selo>
                            {/if}
                            <!-- A janela da agenda (início + tempo limite) já passou:
                                 só com "Acesso irregular". -->
                            {#if !marcado && !dentroDaJanela(evento)}
                                <Selo tom="aviso" tamanho="sm">Fora do prazo</Selo>
                            {/if}
                            <!-- Não forma o mesmo encontro dos já escolhidos (dia,
                                 horário ou unidade didática diferente). -->
                            {#if !marcado && !mesmoEncontro(evento)}
                                <Selo tom="aviso" tamanho="sm">Outro encontro</Selo>
                            {/if}
                            <!-- A unidade didática do evento ainda não tem plano de
                                 aprendizagem montado (a lista não exige plano): o mesmo
                                 aviso e atalho do diário e da Programação. -->
                            {#if !marcado && evento.planomotivo === 'unidade'}
                                <AvisoSemPlano unidadeid={evento.unidadeids[0] ?? 0} motivo="unidade" />
                            {/if}
                        {/snippet}

                        <!-- Opções da seleção, junto da matriz onde o evento é escolhido. -->
                        <div class="gs-acesso-opcoes">
                            <!-- Acesso irregular: discente da subturma fora do tempo limite. -->
                            <label class="gs-acesso-opcao">
                                <input type="checkbox" bind:checked={acessoirregular} />
                                Acesso irregular
                            </label>
                            <!-- Presença de turma: quem cria a lista não é da subturma do evento. -->
                            <label class="gs-acesso-opcao">
                                <input type="checkbox" bind:checked={presencadeturma} />
                                Presença de turma
                            </label>
                            <!-- Reprogramação: a presença vai para outra unidade didática do
                                 currículo do projeto herdado (e o docente também). -->
                            <label class="gs-acesso-opcao">
                                <input type="checkbox" bind:checked={reprogramacao} />
                                Reprogramação
                            </label>
                        </div>
                        {#if reprogramacao}
                            <div class="gs-lp-reprogramacao">
                                <label class="sys-label" for="gs-lp-unidade-reprogramada">
                                    Unidade didática da reprogramação
                                </label>
                                {#if !projetoid}
                                    <p class="sys-muted" role="status">
                                        Selecione os eventos para herdar o projeto pedagógico; as unidades didáticas
                                        vêm do currículo dele.
                                    </p>
                                {:else if carregandoUnidadesProjeto}
                                    <p class="sys-muted" role="status" aria-busy="true">Carregando as unidades didáticas…</p>
                                {:else}
                                    <select id="gs-lp-unidade-reprogramada" class="sys-selecao" required
                                        bind:value={unidadeReprogramadaId} disabled={unidadesProjeto.length === 0}>
                                        <option value={0}>
                                            {unidadesProjeto.length === 0
                                                ? 'Nenhuma unidade didática no currículo do projeto'
                                                : 'Selecione a unidade didática…'}
                                        </option>
                                        {#each unidadesProjeto as unidade (unidade.id)}
                                            <option value={unidade.id}>{unidade.nome}</option>
                                        {/each}
                                    </select>
                                {/if}
                            </div>
                        {/if}
                        {#if !dentroDoPrazo}
                            <p class="sys-muted">
                                <strong>O prazo de um dos eventos escolhidos terminou; marque “Acesso irregular” ou remova-o.</strong>
                            </p>
                        {/if}
                        <div class="gs-lp-abrir">
                            <button type="button" class="sys-botao sys-botao-primario"
                                onclick={abrirLista} disabled={selecionados.length === 0}>
                                Abrir lista de presença
                            </button>
                        </div>

                    </MatrizSelecaoEventos>
                    {/if}
                    </fieldset>
                {/if}

            {#snippet listaEventosSelecionados()}
                <ul class="gs-eventos-lista">
                    {#each selecionados as evento (evento.id)}
                        <li class="gs-evento-item">
                            <span class="gs-evento-info">
                                <strong>{evento.name}</strong>
                                <!-- A lista pode juntar eventos de agendas diferentes: cada
                                     linha diz de qual agenda o evento veio. -->
                                <span class="gs-evento-agenda">Agenda: {evento.agendanome || SEM_DATA}</span>
                                <span class="sys-muted">
                                    {dataDoCalendario(evento.datacalendario, evento.data)} · {evento.starttime}–{evento.endtime}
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
            {/snippet}

                <dialog bind:this={dialogoLista} class="sys-caixa-dialogo gs-modal-lista"
                    aria-labelledby="gs-lp-lista-titulo"
                    oncancel={(evento) => { evento.preventDefault(); fecharLista(); }}>
                    <div class="sys-painel-cabecalho">
                        <div class="sys-faixa-escura">
                            <h2 id="gs-lp-lista-titulo">Lista de presença</h2>
                            <p class="sys-muted">Confira os eventos escolhidos, registre a presença de cada discente e encaminhe a lista.</p>
                        </div>
                        <button type="button" class="sys-botao sys-botao-fantasma sys-botao-sm" onclick={fecharLista}>Fechar</button>
                    </div>
                    <div class="sys-cartao-corpo sys-dialogo-corpo">
                        {#if erro}
                            <Alerta tom="erro" papel="alert">{erro}</Alerta>
                        {/if}
                        <!-- Check-list herdada da modalidade de lista de presença: somente
                             leitura; copiada no encaminhamento e marcada pelo analista (§11).
                             Mesmo quadro dos modais dos diários de rotina e de instrução. -->
                        <section class="gs-fm-checklist" aria-labelledby="gs-lp-checklist-titulo">
                            <span class="gs-fm-checklist-icone" aria-hidden="true"><ClipboardCheckOutline /></span>
                            <div class="gs-fm-checklist-texto">
                                {#if modalidadeSelecionada && modalidadeSelecionada.checklistitens.length > 0}
                                    <h3 id="gs-lp-checklist-titulo" class="gs-fm-checklist-titulo">
                                        Check-list herdada{modalidadeSelecionada.checklistnome
                                            ? ` “${modalidadeSelecionada.checklistnome}”` : ''}
                                    </h3>
                                    <ol class="gs-fm-checklist-lista">
                                        {#each modalidadeSelecionada.checklistitens as item (item.ordem)}
                                            <li>{item.texto}</li>
                                        {/each}
                                    </ol>
                                {:else}
                                    <h3 id="gs-lp-checklist-titulo" class="gs-fm-checklist-titulo">Check-list</h3>
                                    <p class="sys-muted">A modalidade de lista de presença escolhida não tem check-list.</p>
                                {/if}
                            </div>
                        </section>
                        <fieldset class="gs-selecionados gs-acesso-bloco">
                            <legend>Eventos selecionados</legend>
                            {#if selecionados.length === 0}
                                <p class="sys-vazio">Nenhum evento selecionado.</p>
                            {:else}
                                {@render listaEventosSelecionados()}
                            {/if}
                        </fieldset>
                        <!-- Discentes, presença e observações: o card "Lista de presença" mora no
                             modal, junto dos eventos escolhidos, porque a marcação é feita aqui.
                             Os discentes saem das subturmas dos eventos selecionados. -->
                        {#if selecionados.length > 0}
                            <fieldset class="gs-acesso-bloco">
                                <legend class="gs-acesso-legenda">Lista de presença</legend>
                                <section class="gs-selecao-secao" aria-labelledby="gs-lp-discentes-titulo">
                                    <h4 class="gs-acesso-legenda" id="gs-lp-discentes-titulo">
                                        <span class="gs-acesso-numero" aria-hidden="true">3</span> Discentes e presença
                                    </h4>
                                    {@render blocoEstudantes()}
                                </section>
                                <section class="gs-selecao-secao" aria-labelledby="gs-lp-observacoes-titulo">
                                    <h4 class="gs-acesso-legenda" id="gs-lp-observacoes-titulo">
                                        <span class="gs-acesso-numero" aria-hidden="true">4</span> Observações
                                    </h4>
                                    {@render blocoObservacoes()}
                                </section>
                            </fieldset>
                        {/if}
                        <div class="sys-dialogo-rodape">
                            {#if editando}
                                <button type="button" class="sys-botao sys-botao-contorno"
                                    onclick={() => { listaAberta = false; aoCancelar(); }}>
                                    Cancelar
                                </button>
                            {:else}
                                <button type="button" class="sys-botao sys-botao-contorno"
                                    onclick={() => { listaAberta = false; void reiniciar(); }}>
                                    Limpar
                                </button>
                            {/if}
                            <button type="submit" form="gs-lp-form" class="sys-botao sys-botao-primario"
                                disabled={salvando || selecionados.length === 0} aria-busy={salvando}>
                                {editando ? 'Salvar lista' : 'Encaminhar lista'}
                            </button>
                        </div>
                    </div>
                </dialog>

        </form>
    {/if}
    </PainelServico>
</div>

<DialogoConfirmacao
    aberto={confirmar}
    titulo={editando ? 'Salvar lista de presença' : 'Encaminhar lista de presença'}
    mensagem={editando
        ? `Salvar as alterações da lista com ${selecionados.length} evento(s) e ${discentes.length} discente(s)? O fluxo, as etapas e os pareceres da lista não mudam. A ação será registrada no histórico de auditoria.`
        : `Registrar a lista da modalidade "${modalidadeSelecionada?.title ?? SEM_DATA}" com ${selecionados.length} evento(s) e ${discentes.length} discente(s), encaminhando-a ${docenteausente ? 'direto para a primeira tarefa do fluxo (docente ausente)' : 'ao docente responsável'}? A ação será registrada no histórico de auditoria.`}
    textoConfirmar={editando ? 'Salvar' : 'Encaminhar'}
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
    /* A matriz agenda × evento vem de `programacao/MatrizSelecaoEventos`; os
       discentes, de `gestao/app.css` (as mesmas classes do diário). */
    /* As duas opções de liberação ficam lado a lado no card da matriz. */
    .gs-acesso-opcoes {
        display: flex;
        flex-wrap: wrap;
        gap: 0.25rem 1.5rem;
    }
    /* Unidade da reprogramação logo abaixo das opções, no mesmo bloco da matriz. */
    .gs-lp-reprogramacao {
        display: grid;
        gap: 0.25rem;
        max-width: 32rem;
    }
    /* O botão que abre o modal fica no fim do card da matriz, depois das opções. */
    .gs-lp-abrir {
        display: flex;
        justify-content: flex-end;
    }
    .gs-presenca {
        display: inline-flex;
        gap: 0.35rem;
    }
    /* Tabela dos discentes: rola na horizontal só em tela estreita e o motivo
       ocupa a coluna dele. */
    .gs-lp-presencas {
        overflow-x: auto;
    }
    .gs-lp-discente {
        font-weight: 600;
        text-align: left;
    }
    .gs-lp-presencas .gs-motivo,
    .gs-lp-presencas .gs-lp-observacao {
        display: block;
        min-width: 12rem;
    }
    .gs-presenca-ativo {
        background: var(--sys-dark);
        border-color: var(--sys-dark);
        /* Texto claro sobre a faixa escura: token do tema, nunca hex solto (§6). */
        color: var(--color-primary-content);
    }
</style>
