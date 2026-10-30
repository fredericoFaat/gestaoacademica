<script lang="ts">
    import { onMount, tick } from 'svelte';
    import { operationApi } from '../lib/api';
    import { mesAnterior as mesAnteriorDe, chave, inicioDoMes, mesSeguinte as mesSeguinteDe, montarCalendario, type Celula } from '../lib/calendario';
    import { dataCurta, mesAno, SEM_DATA } from '../lib/datas';
    import type { ConfigApp } from '../lib/mount';
    import CalendarioMes from '../lib/CalendarioMes.svelte';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';
    import FluxoTipo from './FluxoTipo.svelte';
    import ListaPresencas from './ListaPresencas.svelte';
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

    interface Projeto {
        id: number;
        name: string;
        code: string;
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
    // Tempo limite configurado na etapa Motivo de ausência (o backend grava o
    // snapshot na lista).
    let tempolimite = $state(0);
    let agendas = $state<Agenda[]>([]);
    // Título da lista: gerado como Lista_de_presença_ + 4 números e editável.
    let titulo = $state('');
    let tipoid = $state(0);
    let agendaid = $state(0);
    let observacoes = $state('');
    let referencia = $state<Date>(inicioDoMes(new Date()));
    let eventos = $state<ListaPresencaEventoMoodle[]>([]);
    let selecionados = $state<ListaPresencaEventoMoodle[]>([]);
    let projetos = $state<Projeto[]>([]);
    let projetoid = $state(0);
    let estudantes = $state<Estudante[]>([]);
    let alunos = $state<Record<number, 'P' | 'A'>>({});
    // O responsável pela primeira tarefa sai da mesma lista marcada em P/A.
    let responsavelid = $state(0);
    let carregando = $state(true);
    let carregandoEventos = $state(false);
    let carregandoProjetos = $state(false);
    let carregandoEstudantes = $state(false);
    let salvando = $state(false);
    let erro = $state('');
    let aviso = $state('');
    let confirmar = $state(false);
    let diaAberto = $state<number | null>(null);
    let dialogoDia: HTMLDialogElement | undefined = $state();
    let requisicaoEventos = 0;

    let tipoSelecionado = $derived(tipos.find((tipo) => tipo.id === tipoid) ?? null);
    let tempoLimite = $derived(tempolimite);
    let celulas = $derived(montarCalendario(referencia));
    let rotuloMes = $derived(mesAno(referencia));
    // O servidor já filtra por agenda; a tela reforça o filtro para a troca de
    // agenda não deixar no calendário um evento da agenda anterior.
    let eventosDaAgenda = $derived(
        agendaid > 0 ? eventos.filter((evento) => evento.agendaid === agendaid) : eventos,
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

    async function carregarProjetos(): Promise<void> {
        if (unidadesSelecionadas.length === 0) {
            projetos = [];
            projetoid = 0;
            return;
        }
        carregandoProjetos = true;
        const r = await operationApi<{ projetos: Projeto[] }>(
            config.apiUrl, config.sesskey, 'lista_presenca_projetos', { unidadeids: unidadesSelecionadas },
        );
        carregandoProjetos = false;
        if (!r.ok) {
            erro = r.error;
            projetos = [];
            return;
        }
        projetos = r.projetos;
        if (!projetos.some((projeto) => projeto.id === projetoid)) {
            projetoid = 0;
            estudantes = [];
            alunos = {};
        }
    }

    async function carregarEstudantes(): Promise<void> {
        if (!projetoid || !cursoComum) {
            estudantes = [];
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
            estudantes = [];
            return;
        }
        estudantes = r.estudantes;
        const marcações: Record<number, 'P' | 'A'> = {};
        for (const estudante of estudantes) {
            marcações[estudante.id] = alunos[estudante.id] ?? 'P';
        }
        alunos = marcações;
        // Trocar o projeto muda a turma: o responsável escolhido pode não estar mais nela.
        if (!estudantes.some((estudante) => estudante.id === responsavelid)) {
            responsavelid = 0;
        }
    }

    /** Mesmo curso do Moodle e dentro do tempo limite do primeiro evento. */
    function podeSelecionar(evento: ListaPresencaEventoMoodle): boolean {
        const usado = selecionados.find((item) => item.id === evento.id);
        if (usado) return true;
        // Só entra no fluxo o evento com unidade didática onde o usuário tem
        // publicação como docente em vigor (§11); os demais só aparecem.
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
                ? 'Este evento não tem unidade didática com publicação sua como docente em vigor.'
                : 'Os eventos precisam ser do mesmo curso do Moodle e o tempo limite do primeiro evento já passou.';
            return;
        }
        selecionados = [...selecionados, evento].sort((a, b) => inicioDoEvento(a) - inicioDoEvento(b));
        await recarregarSelecao();
    }

    /** Depois de mudar os eventos, recarrega os projetos e os estudantes da turma. */
    async function recarregarSelecao(): Promise<void> {
        alunos = {};
        await carregarProjetos();
        if (projetoid) await carregarEstudantes();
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
            erro = 'Selecione o projeto pedagógico da lista.';
            return;
        }
        if (estudantes.length === 0) {
            erro = 'Não há estudantes para listar no projeto selecionado.';
            return;
        }
        if (estudantes.some((estudante) => !alunos[estudante.id])) {
            erro = 'Marque P (presente) ou A (ausente) para todos os estudantes.';
            return;
        }
        if (!responsavelid || !estudantes.some((estudante) => estudante.id === responsavelid)) {
            erro = 'Selecione o estudante responsável pela primeira tarefa entre os listados.';
            return;
        }
        if (!titulo.trim()) {
            erro = 'Preencha o título da lista de presença.';
            return;
        }
        confirmar = true;
    }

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
            alunos: estudantes.map((estudante) => ({
                userid: estudante.id,
                presenca: alunos[estudante.id],
            })),
        });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        versaoListas++;
        aoSalvo('Lista de presença encaminhada ao responsável pela primeira tarefa.');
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
        projetos = [];
        projetoid = 0;
        estudantes = [];
        alunos = {};
        responsavelid = 0;
        await carregarProximoTitulo();
        await carregarEventos();
    }

    /** Título sugerido pelo servidor: Lista_de_presença_ + 4 números (editável). */
    async function carregarProximoTitulo(): Promise<void> {
        const r = await operationApi<{ titulo: string }>(config.apiUrl, config.sesskey,
            'lista_presenca_proximo_codigo', { campo: 'lista' });
        titulo = r.ok ? (r.titulo ?? '') : '';
    }

    onMount(async () => {
        const [lista, prog, tituloLista] = await Promise.all([
            operationApi<{ tipos: TipoFluxo[]; tempolimite: number }>(config.apiUrl, config.sesskey, 'lista_presenca_listar'),
            operationApi<{ agendas: Agenda[] }>(config.apiUrl, config.sesskey, 'programacao_listar'),
            operationApi<{ titulo: string }>(config.apiUrl, config.sesskey,
                'lista_presenca_proximo_codigo', { campo: 'lista' }),
        ]);
        carregando = false;
        if (!lista.ok) {
            erro = lista.error;
        } else {
            tipos = lista.tipos;
            tempolimite = Number(lista.tempolimite ?? 0);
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

    $effect(() => {
        // Ao trocar o projeto, busca os estudantes da turma.
        projetoid;
        cursoComum;
        void carregarEstudantes();
    });
</script>

<div class={ehAcesso ? 'gs-acesso' : 'gs-form'}>
    {#if ehAcesso}
        <!-- Formulário alternativo de envio (Acesso): uma tela só, sem etapas,
             no mesmo desenho do Acesso do informe (AGENTS.md §12). -->
        <header class="gs-acesso-hero">
            <span class="gs-acesso-icone" aria-hidden="true">
                <svg viewBox="0 0 24 24" focusable="false">
                    <rect width="8" height="4" x="8" y="2" rx="1" ry="1" />
                    <path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2" />
                    <path d="m9 14 2 2 4-4" />
                </svg>
            </span>
            <div class="gs-acesso-chamada">
                <h3 id="gs-acesso-titulo">Enviar lista de presença</h3>
                <p class="sys-muted">
                    Monte a lista dos seus eventos e encaminhe ao responsável pela primeira tarefa.
                </p>
            </div>
            <ul class="gs-acesso-selos" aria-label="Vantagens do envio">
                <li>Rápido</li>
                <li>Fácil</li>
                <li>Seguro</li>
            </ul>
        </header>
    {:else}
        <h3 class="gs-passo-titulo">Novo: Lista de presença</h3>
    {/if}

    {#if erro}
        <div class="sys-alert sys-alert-error" role="alert">{erro}</div>
    {/if}
    {#if aviso}
        <div class="sys-alert sys-alert-success" role="status">{aviso}</div>
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else if tipos.length === 0}
        <p class="sys-vazio">
            Cadastre um <strong>modalidade de fluxo</strong> em <strong>Nova modalidade de fluxo, check-list, legenda e ações</strong> antes de montar a lista.
        </p>
    {:else if tempoLimite <= 0}
        <p class="sys-vazio">
            Defina o <strong>tempo limite</strong> na etapa <strong>Motivo</strong> antes de montar a lista.
        </p>
    {:else}
        <form class={ehAcesso ? 'gs-acesso-form' : 'gs-campos'} onsubmit={pedirConfirmacao}
            aria-labelledby={ehAcesso ? 'gs-acesso-titulo' : undefined}>

            {#snippet ferramentasCalendario()}
                <label class="sr-only" for="gs-lp-agenda">Filtrar por agenda</label>
                <select id="gs-lp-agenda" class="sys-select" bind:value={agendaid}>
                    <option value={0}>Todas as agendas</option>
                    {#each agendas as agenda (agenda.id)}
                        <option value={agenda.id}>{agenda.name}</option>
                    {/each}
                </select>
            {/snippet}

            {#snippet blocoDados()}
                <label class="sys-label" for="gs-lp-tipo">Modalidade de fluxo</label>
                <select id="gs-lp-tipo" class="sys-select" required bind:value={tipoid}>
                    <option value={0}>Selecione a modalidade de fluxo…</option>
                    {#each tipos as tipo (tipo.id)}
                        <option value={tipo.id}>{tipo.name} · {tipo.code}</option>
                    {/each}
                </select>
                {#if tipoSelecionado && (tipoSelecionado.tarefas ?? []).length > 0}
                    <FluxoTipo tarefas={tipoSelecionado.tarefas ?? []}
                        rotulo={`Fluxo da modalidade de fluxo “${tipoSelecionado.name}”`} />
                {/if}
            {/snippet}

            {#snippet blocoEventos()}
                {#if carregandoEventos}
                    <p class="sys-muted" role="status" aria-busy="true">Carregando os eventos…</p>
                {/if}

                <CalendarioMes titulo="Eventos da programação" rotulo={rotuloMes} {celulas} aoAnterior={mesAnterior}
                    aoSeguinte={mesSeguinte} aoDia={abrirDia} rotuloDia={rotuloDiaPresenca}
                    ferramentas={ferramentasCalendario}
                    contagem={(data: number) => (eventosPorDia.get(data) ?? []).length} />

                <p class="sys-muted">
                    O calendário mostra todos os eventos da agenda. Só é possível selecionar os que têm
                    unidade didática com publicação sua como docente em vigor — designado como docente na
                    unidade, com início na data da publicação e término na data final dela.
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
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-error sys-btn-xs"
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
            {/snippet}

            {#snippet blocoEstudantes()}
                <label class="sys-label" for="gs-lp-projeto">Projeto pedagógico</label>
                <select id="gs-lp-projeto" class="sys-select" bind:value={projetoid}
                    disabled={carregandoProjetos || projetos.length === 0}>
                    <option value={0}>Selecione o projeto…</option>
                    {#each projetos as projeto (projeto.id)}
                        <option value={projeto.id}>{projeto.name} · {projeto.code}</option>
                    {/each}
                </select>
                {#if selecionados.length > 0 && projetos.length === 0 && !carregandoProjetos}
                    <p class="sys-muted">Nenhum projeto pedagógico relacionado às unidades didáticas dos eventos.</p>
                {/if}

                {#if projetoid > 0}
                    <fieldset class="gs-estudantes">
                        <legend>Estudantes da turma do projeto</legend>
                        {#if carregandoEstudantes}
                            <p class="sys-muted" role="status" aria-busy="true">Carregando os estudantes…</p>
                        {:else if estudantes.length === 0}
                            <p class="sys-vazio">Nenhum estudante inscrito no curso está na turma do projeto.</p>
                        {:else}
                            <ul class="gs-estudantes-lista">
                                {#each estudantes as estudante (estudante.id)}
                                    <li class="gs-estudante">
                                        <span class="gs-estudante-nome">
                                            <strong>{estudante.nome}</strong>
                                            <span class="sys-muted">{estudante.email}</span>
                                        </span>
                                        <!-- Botões (não rádio oculto): o foco não rola o formulário ao
                                             marcar P/A, que era o salto de tela ao clicar (§17). -->
                                        <span class="gs-presenca" role="radiogroup" aria-label={`Presença de ${estudante.nome}`}>
                                            <button type="button" role="radio"
                                                aria-checked={alunos[estudante.id] === 'P'}
                                                class="sys-btn sys-btn-outline sys-btn-xs"
                                                class:gs-presenca-ativo={alunos[estudante.id] === 'P'}
                                                onclick={() => (alunos = { ...alunos, [estudante.id]: 'P' })}>
                                                P
                                            </button>
                                            <button type="button" role="radio"
                                                aria-checked={alunos[estudante.id] === 'A'}
                                                class="sys-btn sys-btn-outline sys-btn-xs"
                                                class:gs-presenca-ativo={alunos[estudante.id] === 'A'}
                                                onclick={() => (alunos = { ...alunos, [estudante.id]: 'A' })}>
                                                A
                                            </button>
                                        </span>
                                    </li>
                                {/each}
                            </ul>
                        {/if}
                    </fieldset>
                {/if}

                <label class="sys-label" for="gs-lp-responsavel">Estudante responsável pela primeira tarefa</label>
                <select id="gs-lp-responsavel" class="sys-select" bind:value={responsavelid}
                    disabled={estudantes.length === 0}>
                    <option value={0}>Selecione o estudante…</option>
                    {#each estudantes as estudante (estudante.id)}
                        <option value={estudante.id}>{estudante.nome} · {estudante.email}</option>
                    {/each}
                </select>
                <p class="sys-muted">
                    A lista é a mesma dos estudantes marcados acima: o escolhido substitui o usuário
                    responsável pela primeira tarefa definido no tipo.
                </p>
            {/snippet}

            {#snippet blocoObservacoes()}
                <label class="sys-label" for="gs-lp-observacoes">Observações do docente</label>
                <textarea id="gs-lp-observacoes" class="sys-textarea" rows="4" bind:value={observacoes}></textarea>
            {/snippet}

            <!-- Título no fim do formulário: é o rótulo do registro, já preenchido
                 pelo servidor, e fecha a lista depois dos eventos e das presenças. -->
            {#snippet blocoTitulo()}
                <label class="sys-label" for="gs-lp-titulo">Título</label>
                <input id="gs-lp-titulo" class="sys-input" type="text" maxlength="80" required
                    bind:value={titulo} />
                <p class="sys-muted">
                    Gerado automaticamente como Lista_de_presença_ + 4 números; pode ser editado.
                </p>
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
                        <span class="gs-acesso-numero" aria-hidden="true">3</span> Estudantes e presença
                    </legend>
                    {@render blocoEstudantes()}
                </fieldset>

                <fieldset class="gs-acesso-bloco">
                    <legend class="gs-acesso-legenda">
                        <span class="gs-acesso-numero" aria-hidden="true">4</span> Observações do docente
                    </legend>
                    {@render blocoObservacoes()}
                </fieldset>

                <fieldset class="gs-acesso-bloco">
                    <legend class="gs-acesso-legenda">
                        <span class="gs-acesso-numero" aria-hidden="true">5</span> Título da lista
                    </legend>
                    {@render blocoTitulo()}
                </fieldset>

                <div class="gs-acesso-acoes">
                    <button type="button" class="sys-btn sys-btn-outline" onclick={() => void reiniciar()}>
                        Limpar
                    </button>
                    <button type="submit" class="sys-btn sys-btn-primary" disabled={salvando} aria-busy={salvando}>
                        Enviar lista
                    </button>
                </div>
            {:else}
                {@render blocoDados()}
                {@render blocoEventos()}
                {@render blocoEstudantes()}
                {@render blocoObservacoes()}
                {@render blocoTitulo()}

                <div class="gs-rodape">
                    <button type="submit" class="sys-btn sys-btn-primary" disabled={salvando} aria-busy={salvando}>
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

<dialog bind:this={dialogoDia} class="sys-modal gs-modal-largo" aria-labelledby="gs-lp-dia-titulo"
    oncancel={(evento) => { evento.preventDefault(); fecharDia(); }}>
    <div class="sys-card-body">
        <div class="gs-modal-cabecalho">
            <h3 id="gs-lp-dia-titulo" class="sys-card-title">
                {diaAberto ? dataCurta(diaAberto) : 'Dia'}
            </h3>
            <button type="button" class="sys-btn sys-btn-ghost sys-btn-sm" onclick={fecharDia}>Fechar</button>
        </div>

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
                            <span class="sys-badge sys-badge-warning">Sem publicação docente</span>
                        {/if}
                        <button type="button" class="sys-btn sys-btn-outline sys-btn-primary sys-btn-xs"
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
    mensagem={`Registrar a lista do tipo "${tipoSelecionado?.name ?? SEM_DATA}" com ${selecionados.length} evento(s) e ${estudantes.length} estudante(s), encaminhando-a ao responsável pela primeira tarefa? A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Encaminhar"
    aoConfirmar={salvar}
    aoCancelar={() => (confirmar = false)}
></DialogoConfirmacao>

<style>
    /* Calendário, eventos escolhidos e estudantes vêm de `gestao/app.css`: as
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
    .gs-modal-cabecalho {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.5rem;
        margin-bottom: 0.6rem;
    }
</style>
