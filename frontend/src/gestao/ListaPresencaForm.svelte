<script lang="ts">
    import { ClipboardCheckOutline } from 'flowbite-svelte-icons';
    import Selo from '../lib/ui/Selo.svelte';
    import { onMount, tick } from 'svelte';
    import { operationApi } from '../lib/api';
    import { mesAnterior as mesAnteriorDe, chave, inicioDoMes, mesSeguinte as mesSeguinteDe, montarCalendario, type Celula } from '../lib/calendario';
    import { dataCurta, mesAno, SEM_DATA } from '../lib/datas';
    import type { ConfigApp } from '../lib/mount';
    import CalendarioMes from '../lib/CalendarioMes.svelte';
    import CodigoConfirmacao from './CodigoConfirmacao.svelte';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';
    import FluxoTipo from './FluxoTipo.svelte';
    import ListaPresencas from './ListaPresencas.svelte';
    import Alerta from '../lib/ui/Alerta.svelte';
    import type {
        Agenda,
        DadosDetalhe,
        ListaPresencaAluno,
        ListaPresencaEventoMoodle,
        TipoFluxo,
    } from './types';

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
    // Título da lista: gerado como Lista_de_presença_ + 4 números e editável.
    let titulo = $state('');
    let tipoid = $state(0);
    let agendaid = $state(0);
    let observacoes = $state('');
    let referencia = $state<Date>(inicioDoMes(new Date()));
    let eventos = $state<ListaPresencaEventoMoodle[]>([]);
    let selecionados = $state<ListaPresencaEventoMoodle[]>([]);
    let discentes = $state<Estudante[]>([]);
    let alunos = $state<Record<number, 'P' | 'A'>>({});
    // Filtro da lista de discentes: presentes, ausentes ou ambos. A marcação
    // padrão já nasce 'P' (ver carregarEstudantes).
    let filtroPresenca = $state<'todos' | 'P' | 'A'>('todos');
    // O responsável pelos motivos de ausência sai da mesma lista marcada em P/A.
    let responsavelid = $state(0);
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
        agendaid > 0 ? eventos.filter((evento) => evento.agendaid === agendaid) : eventos,
    );
    let discentesFiltrados = $derived(
        filtroPresenca === 'todos'
            ? discentes
            : discentes.filter((discente) => (alunos[discente.id] ?? 'P') === filtroPresenca),
    );
    let eventosPorDia = $derived.by(() => {
        const mapa = new Map<number, ListaPresencaEventoMoodle[]>();
        for (const evento of eventosDaAgenda) {
            const lista = mapa.get(evento.data) ?? [];
            lista.push(evento);
            mapa.set(evento.data, lista);
        }
        return mapa;
    });
    let unidadesSelecionadas = $derived.by(() => {
        const ids = new Set<number>();
        for (const evento of selecionados) {
            for (const id of evento.unidadesdocente) ids.add(id);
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
    let dentroDoPrazo = $derived(horarioLimite === 0 || Date.now() / 1000 < horarioLimite);

    function inicioDoEvento(evento: ListaPresencaEventoMoodle): number {
        const partes = evento.starttime.split(':');
        const dia = new Date(evento.data * 1000);
        return Math.floor(new Date(dia.getFullYear(), dia.getMonth(), dia.getDate(),
            Number(partes[0] ?? 0), Number(partes[1] ?? 0)).getTime() / 1000);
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
        const fim = chave(new Date(referencia.getFullYear(), referencia.getMonth() + 1, 0)) + 86399;
        const requisicao = ++requisicaoEventos;
        carregandoEventos = true;
        erro = '';
        const r = await operationApi<{ eventos: ListaPresencaEventoMoodle[] }>(
            config.apiUrl, config.sesskey, 'lista_presenca_eventos', { agendaid, inicio, fim },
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
        // Trocar o projeto muda a turma: o responsável escolhido pode não estar mais nela.
        if (!discentes.some((discente) => discente.id === responsavelid)) {
            responsavelid = 0;
        }
    }

    /** Mesmo curso do Moodle e dentro do tempo limite do primeiro evento. */
    function podeSelecionar(evento: ListaPresencaEventoMoodle): boolean {
        const usado = selecionados.find((item) => item.id === evento.id);
        if (usado) return true;
        // Só entra no fluxo o evento com unidade didática onde o usuário tem
        // designação em vigor (§11); os demais só aparecem.
        if (evento.unidadesdocente.length === 0) return false;
        if (!tipoSelecionado) return false;
        const lista = [...selecionados, evento];
        let cursos = [...lista[0].courseids];
        for (const item of lista.slice(1)) {
            cursos = cursos.filter((id) => item.courseids.includes(id));
        }
        if (cursos.length === 0) return false;
        const primeiro = lista.reduce((menor, item) => {
            const inicio = inicioDoEvento(item);
            return menor === 0 || inicio < menor ? inicio : menor;
        }, 0);
        return Date.now() / 1000 < primeiro + tempoLimite * 60;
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
            erro = evento.unidadesdocente.length === 0
                ? 'Este evento não tem unidade didática com designação sua em vigor.'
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
            erro = 'Não há discentes para listar no projeto pedagógico dos eventos.';
            return;
        }
        if (discentes.some((discente) => !alunos[discente.id])) {
            erro = 'Marque P (presente) ou A (ausente) para todos os discentes.';
            return;
        }
        if (!responsavelid || !discentes.some((discente) => discente.id === responsavelid)) {
            erro = 'Selecione o discente responsável pelos motivos de ausência entre os listados.';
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
            responsavelid,
            observacoes,
            eventos: selecionados.map((evento) => evento.id),
            alunos: discentes.map((discente) => ({
                userid: discente.id,
                presenca: alunos[discente.id],
            })),
        });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        versaoListas++;
        aoSalvo('Lista de presença encaminhada ao discente responsável pelos motivos de ausência.');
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
        responsavelid = 0;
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
            operationApi<{ tipos: TipoFluxo[] }>(config.apiUrl, config.sesskey, 'lista_presenca_listar'),
            operationApi<{ agendas: Agenda[] }>(config.apiUrl, config.sesskey, 'programacao_listar'),
            operationApi<{ titulo: string }>(config.apiUrl, config.sesskey,
                'lista_presenca_proximo_codigo', { campo: 'lista' }),
        ]);
        carregando = false;
        if (!lista.ok) {
            erro = lista.error;
        } else {
            tipos = lista.tipos;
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
        agendaid;
        void carregarEventos();
    });

    $effect(() => {
        // Trocar a agenda remove da seleção os eventos da agenda anterior.
        agendaid;
        const mantidos = selecionados.filter((evento) => agendaid === 0 || evento.agendaid === agendaid);
        if (mantidos.length !== selecionados.length) {
            selecionados = mantidos;
        }
    });

</script>

<div class={ehAcesso ? 'gs-acesso' : 'gs-form'}>
    {#if ehAcesso}
        <!-- Formulário alternativo de envio (Acesso): uma tela só, sem etapas,
             no mesmo desenho do Acesso do informe (AGENTS.md §12). -->
        <header class="gs-acesso-hero">
            <span class="gs-acesso-icone" aria-hidden="true">
                <ClipboardCheckOutline />
            </span>
            <div class="gs-acesso-chamada">
                <h3 id="gs-acesso-titulo">Enviar lista de presença</h3>
                <p class="sys-muted">
                    Monte a lista dos seus eventos e escolha o discente que registra os motivos de ausência.
                </p>
            </div>
        </header>
    {:else}
        <h3 class="gs-passo-titulo">Lista de presença</h3>
    {/if}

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
        <form class={ehAcesso ? 'gs-acesso-form' : 'gs-campos'} onsubmit={pedirConfirmacao}
            aria-labelledby={ehAcesso ? 'gs-acesso-titulo' : undefined}>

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
                <label class="sys-label" for="gs-lp-agenda">Agenda</label>
                <select id="gs-lp-agenda" class="sys-selecao" bind:value={agendaid}>
                    <option value={0}>Selecione a agenda…</option>
                    {#each agendas as agenda (agenda.id)}
                        <option value={agenda.id}>{agenda.name}</option>
                    {/each}
                </select>

                {#if agendaid === 0}
                    <p class="sys-muted" role="status">
                        Selecione a agenda para ver o calendário da programação.
                    </p>
                {:else}
                {#if carregandoEventos}
                    <p class="sys-muted" role="status" aria-busy="true">Carregando os eventos…</p>
                {/if}

                <CalendarioMes titulo="Eventos da programação" rotulo={rotuloMes} {celulas} aoAnterior={mesAnterior}
                    aoSeguinte={mesSeguinte} aoDia={abrirDia} rotuloDia={rotuloDiaPresenca}
                    contagem={(data: number) => (eventosPorDia.get(data) ?? []).length} />

                <p class="sys-muted">
                    O calendário mostra todos os eventos da agenda. Só é possível selecionar os que têm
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
                                            {dataCurta(evento.data)} · {evento.starttime}–{evento.endtime}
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
                            {#if !dentroDoPrazo}
                                <strong>O prazo terminou; remova eventos ou comece uma nova lista no horário permitido.</strong>
                            {/if}
                        </p>
                    </fieldset>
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
                        <legend>Discentes da turma do projeto</legend>
                        <label class="sys-label" for="gs-lp-filtro-presenca">Filtrar por presença</label>
                        <select id="gs-lp-filtro-presenca" class="sys-selecao" bind:value={filtroPresenca}>
                            <option value="todos">Presentes e ausentes</option>
                            <option value="P">Presentes (P)</option>
                            <option value="A">Ausentes (A)</option>
                        </select>
                        {#if carregandoEstudantes}
                            <p class="sys-muted" role="status" aria-busy="true">Carregando os discentes…</p>
                        {:else if discentes.length === 0}
                            <p class="sys-vazio">Nenhum discente inscrito no curso está na turma do projeto.</p>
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
                                    </li>
                                {/each}
                            </ul>
                        {/if}
                    </fieldset>
                {/if}

                <label class="sys-label" for="gs-lp-responsavel">Discente responsável pelos motivos de ausência</label>
                <select id="gs-lp-responsavel" class="sys-selecao" bind:value={responsavelid}
                    disabled={discentes.length === 0}>
                    <option value={0}>Selecione o discente…</option>
                    {#each discentes as discente (discente.id)}
                        <option value={discente.id}>{discente.nome}</option>
                    {/each}
                </select>
                <p class="sys-muted">
                    A lista é a mesma dos discentes marcados acima: o escolhido passa a ter uma tarefa
                    nova, a primeira do fluxo, para informar o motivo de cada ausente. A fila do tipo
                    não é alterada.
                </p>
            {/snippet}

            {#snippet blocoObservacoes()}
                <label class="sys-label" for="gs-lp-observacoes">Observações do docente</label>
                <textarea id="gs-lp-observacoes" class="sys-area-texto" rows="4" bind:value={observacoes}></textarea>
            {/snippet}

            {#if ehAcesso}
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
                        Enviar lista
                    </button>
                </div>
            {:else}
                {@render blocoDados()}
                {@render blocoEventos()}
                {@render blocoEstudantes()}
                {@render blocoObservacoes()}

                <div class="gs-rodape">
                    <button type="submit" class="sys-botao sys-botao-primario" disabled={salvando} aria-busy={salvando}>
                        Encaminhar lista
                    </button>
                </div>
            {/if}
        </form>

        {#if !ehAcesso}
            <!-- Listas cadastradas: a tabela da antiga seção Cadastrados, no fim da
                 etapa, para consultar, exportar, abrir o detalhe e excluir. -->
            <section class="gs-cadastrados-embutidos" aria-label="Listas de presença cadastradas">
                <hr class="gs-divisor" />
                <h4 class="gs-passo-subtitulo">Listas de presença cadastradas</h4>
                <ListaPresencas {config} versao={versaoListas} aoErro={aoErro} aoSucesso={excluiu}
                    {aoDetalhar} />
            </section>
        {/if}
    {/if}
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
                        {#if !marcado && evento.unidadesdocente.length === 0}
                            <Selo tom="aviso">Sem designação</Selo>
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
    </div>
</dialog>

<DialogoConfirmacao
    aberto={confirmar}
    titulo="Encaminhar lista de presença"
    mensagem={`Registrar a lista do tipo "${tipoSelecionado?.title ?? SEM_DATA}" com ${selecionados.length} evento(s) e ${discentes.length} discente(s), encaminhando-a ao discente responsável pelos motivos de ausência? A ação será registrada no histórico de auditoria.`}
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
