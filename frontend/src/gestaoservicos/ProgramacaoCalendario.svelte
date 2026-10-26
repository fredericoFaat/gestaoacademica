<script lang="ts">
    import { onMount, tick } from 'svelte';
    import { operationApi } from '../lib/api';
    import { mesAnterior as mesAnteriorDe, chave, inicioDoMes, mesSeguinte as mesSeguinteDe, montarCalendario, type Celula } from '../lib/calendario';
    import { dataCurta, horaCurta, mesAno } from '../lib/datas';
    import type { ConfigApp } from '../lib/mount';
    import CalendarioMes from '../lib/CalendarioMes.svelte';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';
    import MultiSelect from './MultiSelect.svelte';
    import type {
        Agenda,
        DetalheProgramacao,
        EventoMoodleProgramacao,
        HorarioModelo,
        Opcao,
        ProgramacaoEvento,
    } from './types';

    let {
        config,
        registro = null,
        aoSalvo,
    }: {
        config: ConfigApp;
        registro?: DetalheProgramacao | null;
        aoSalvo: (mensagem: string) => void;
    } = $props();

    interface EventoRascunho {
        name: string;
        starttime: string;
        endtime: string;
        unidadeids: number[];
    }

    interface DiaRascunho {
        data: number;
        eventos: EventoRascunho[];
    }

    let agendas = $state<Agenda[]>([]);
    let modelos = $state<HorarioModelo[]>([]);
    let unidades = $state<Opcao[]>([]);
    let carregando = $state(true);
    let salvando = $state(false);
    let erro = $state('');
    let aviso = $state('');
    let agendaid = $state(0);
    let modeloid = $state(0);
    let dias = $state<DiaRascunho[]>([]);
    // Eventos dos dias desmarcados: remarcar o dia devolve o rascunho como estava.
    let eventosGuardados = $state<Map<number, EventoRascunho[]>>(new Map());
    let referencia = $state<Date>(inicioDoMes(new Date()));
    let confirmar = $state(false);

    // Eventos reais do Moodle no mês visível, apenas como referência de leitura.
    let eventosMoodle = $state<EventoMoodleProgramacao[]>([]);
    let carregandoMoodle = $state(false);
    let erroMoodle = $state('');
    let requisicaoMoodle = 0;

    // A programação da agenda escolhida: carregada para edição dos dias/eventos.
    let carregandoProgramacao = $state(false);
    let requisicaoProgramacao = 0;

    // Dia aberto no modal de detalhes e evento em edição no modal central.
    let diaAberto = $state<number | null>(null);
    let dialogoDia: HTMLDialogElement | undefined = $state();
    let eventoEmEdicao = $state<number | null | undefined>(undefined);
    let formEvento = $state<EventoRascunho>({ name: '', starttime: '', endtime: '', unidadeids: [] });
    let dialogoEvento: HTMLDialogElement | undefined = $state();
    let paraExcluir = $state<{ dia: number; indice: number; nome: string } | null>(null);

    let modeloEscolhido = $derived(modelos.find((modelo) => modelo.id === modeloid) ?? null);
    let diaDetalhe = $derived(dias.find((dia) => dia.data === diaAberto) ?? null);
    let celulas = $derived(montarCalendario(referencia));
    let rotuloMes = $derived(mesAno(referencia));
    let selecionados = $derived(dias.map((dia) => dia.data));
    let eventosMoodlePorDia = $derived.by(() => {
        const mapa = new Map<number, EventoMoodleProgramacao[]>();
        for (const evento of eventosMoodle) {
            const dia = chave(new Date(evento.timestart * 1000));
            const lista = mapa.get(dia) ?? [];
            lista.push(evento);
            mapa.set(dia, lista);
        }
        return mapa;
    });

    function mesAnterior(): void {
        referencia = mesAnteriorDe(referencia);
    }

    function mesSeguinte(): void {
        referencia = mesSeguinteDe(referencia);
    }

    /** Eventos da programação do dia, contando também o rascunho de dia desmarcado. */
    function totalEventosDoDia(data: number): number {
        const dia = dias.find((item) => item.data === data);
        return dia ? dia.eventos.length : (eventosGuardados.get(data) ?? []).length;
    }

    /** Nome acessível do dia: data, eventos da programação e eventos do Moodle. */
    function rotuloDiaProgramacao(celula: Celula): string {
        const total = totalEventosDoDia(celula.data);
        const moodle = eventosMoodlePorDia.get(celula.data) ?? [];
        return `${dataCurta(celula.data)}${total > 0 ? `, ${total} evento(s) da programação` : ''}${moodle.length > 0 ? `, ${moodle.length} evento(s) do Moodle` : ''}`;
    }

    /**
     * Busca os eventos do Moodle do mês visível.
     *
     * O calendário da programação continua sendo o do plugin: os eventos do
     * Moodle entram só como referência, para o usuário não marcar um dia sem
     * ver o que já existe no calendário do site.
     */
    async function carregarEventosMoodle(): Promise<void> {
        const inicio = chave(referencia);
        const fim = chave(new Date(referencia.getFullYear(), referencia.getMonth() + 1, 0)) + 86399;
        const requisicao = ++requisicaoMoodle;
        carregandoMoodle = true;
        erroMoodle = '';
        const r = await operationApi<{ eventos: EventoMoodleProgramacao[] }>(
            config.apiUrl, config.sesskey, 'programacao_eventos_moodle', { inicio, fim },
        );
        // Resposta atrasada de um mês já trocado não pode sobrescrever a grade.
        if (requisicao !== requisicaoMoodle) {
            return;
        }
        carregandoMoodle = false;
        if (!r.ok) {
            erroMoodle = r.error;
            eventosMoodle = [];
            return;
        }
        eventosMoodle = r.eventos;
    }

    /**
     * Carrega a programação da agenda escolhida para edição.
     *
     * Como só existe uma programação por agenda, os dias e eventos gravados
     * entram direto no rascunho: podem ser editados, removidos ou completados
     * com o modelo de horários.
     */
    async function carregarProgramacaoAgenda(): Promise<void> {
        const agenda = agendaid;
        const requisicao = ++requisicaoProgramacao;
        erro = '';
        aviso = '';
        if (agenda <= 0) {
            carregandoProgramacao = false;
            modeloid = 0;
            dias = [];
            return;
        }

        carregandoProgramacao = true;
        const r = await operationApi<{ registro: DetalheProgramacao | null }>(
            config.apiUrl, config.sesskey, 'programacao_por_agenda', { agendaid: agenda },
        );
        // Resposta atrasada de uma agenda já trocada não pode sobrescrever a tela.
        if (requisicao !== requisicaoProgramacao) {
            return;
        }
        carregandoProgramacao = false;
        if (!r.ok) {
            erro = r.error;
            dias = [];
            modeloid = 0;
            return;
        }

        modeloid = Number(r.registro?.modeloid ?? 0);
        // A carga é a fonte da verdade: nada de restaurar eventos de um estado anterior.
        eventosGuardados = new Map();
        dias = (r.registro?.dias ?? []).map((dia) => ({
            data: dia.data,
            eventos: dia.eventos.map((evento: ProgramacaoEvento) => ({
                name: evento.name,
                starttime: evento.starttime,
                endtime: evento.endtime,
                unidadeids: [...evento.unidadeids],
            })),
        }));
        if (dias.length > 0) {
            referencia = inicioDoMes(new Date(dias[0].data * 1000));
        }
    }

    $effect(() => {
        // O mês visível recarrega só os eventos de referência do Moodle.
        referencia;
        void carregarEventosMoodle();
    });

    $effect(() => {
        // Trocar a agenda carrega a programação dela para o rascunho.
        agendaid;
        void carregarProgramacaoAgenda();
    });

    /**
     * Marca ou desmarca o dia direto no calendário, sem abrir diálogo.
     *
     * Os eventos do dia e o botão Novo evento ficam no botão Detalhes da
     * lista de dias selecionados; assim a seleção em lote continua rápida.
     */
    function alternarDia(data: number): void {
        aviso = '';
        const dia = dias.find((item) => item.data === data);
        if (dia) {
            // Desmarcar não apaga o rascunho do dia: os eventos ficam guardados e
            // voltam ao remarcar (antes o dia reaparecia vazio e o salvamento
            // apagava os eventos já gravados da agenda).
            eventosGuardados = new Map(eventosGuardados).set(data, dia.eventos);
            dias = dias.filter((item) => item.data !== data);
            if (diaAberto === data) {
                fecharDia();
            }
            return;
        }
        const guardados = (eventosGuardados.get(data) ?? []).map((evento) => ({
            name: evento.name,
            starttime: evento.starttime,
            endtime: evento.endtime,
            unidadeids: [...evento.unidadeids],
        }));
        dias = [...dias, { data, eventos: guardados }].sort((a, b) => a.data - b.data);
    }

    /** Copia os eventos do modelo escolhido para cada dia selecionado. */
    function replicar(): void {
        aviso = '';
        erro = '';
        if (!modeloEscolhido) {
            erro = 'Selecione um modelo de horários para replicar.';
            return;
        }
        if (dias.length === 0) {
            erro = 'Selecione ao menos um dia no calendário.';
            return;
        }
        dias = dias.map((dia) => {
            const existentes = [...dia.eventos];
            for (const evento of modeloEscolhido.eventos) {
                const repetido = existentes.some((item) => item.name === evento.name
                    && item.starttime === evento.starttime && item.endtime === evento.endtime);
                if (!repetido) {
                    existentes.push({
                        name: evento.name,
                        starttime: evento.starttime,
                        endtime: evento.endtime,
                        unidadeids: [],
                    });
                }
            }
            return { ...dia, eventos: existentes };
        });
        aviso = `Modelo replicado em ${dias.length} dia(s).`;
    }

    async function abrirDia(data: number): Promise<void> {
        diaAberto = data;
        await tick();
        if (dialogoDia && !dialogoDia.open) {
            dialogoDia.showModal();
        }
    }

    function fecharDia(): void {
        diaAberto = null;
        if (dialogoDia?.open) {
            dialogoDia.close();
        }
    }

    async function abrirEvento(indice: number | null): Promise<void> {
        if (!diaDetalhe) return;
        erro = '';
        if (indice === null) {
            formEvento = { name: '', starttime: '', endtime: '', unidadeids: [] };
        } else {
            const evento = diaDetalhe.eventos[indice];
            formEvento = {
                name: evento.name,
                starttime: evento.starttime,
                endtime: evento.endtime,
                unidadeids: [...evento.unidadeids],
            };
        }
        eventoEmEdicao = indice;
        await tick();
        if (dialogoEvento && !dialogoEvento.open) {
            dialogoEvento.showModal();
        }
    }

    function fecharEvento(): void {
        eventoEmEdicao = undefined;
        if (dialogoEvento?.open) {
            dialogoEvento.close();
        }
    }

    /**
     * Grava o evento no rascunho do dia aberto e pede a gravação da programação.
     *
     * O rascunho sozinho não vale: o evento só chega ao banco com a
     * programação, então a confirmação é aberta na hora (o servidor repete as
     * validações da agenda, do modelo e dos dias).
     */
    function salvarEvento(): void {
        if (!diaDetalhe) return;
        erro = '';
        if (formEvento.name.trim() === '') {
            erro = 'Informe o nome do evento.';
            return;
        }
        if (formEvento.starttime === '' || formEvento.endtime === '') {
            erro = 'Informe o horário de início e o horário de término do evento.';
            return;
        }
        if (formEvento.endtime <= formEvento.starttime) {
            erro = 'O horário de término precisa ser depois do horário de início.';
            return;
        }
        const evento: EventoRascunho = {
            name: formEvento.name.trim(),
            starttime: formEvento.starttime,
            endtime: formEvento.endtime,
            unidadeids: [...formEvento.unidadeids],
        };
        dias = dias.map((dia) => {
            if (dia.data !== diaDetalhe.data) return dia;
            const lista = [...dia.eventos];
            if (eventoEmEdicao === null || eventoEmEdicao === undefined) {
                lista.push(evento);
            } else {
                lista[eventoEmEdicao] = evento;
            }
            return { ...dia, eventos: lista };
        });
        fecharEvento();
        // O evento é gravado na programação da agenda: salvar no diálogo do dia
        // também pede a confirmação de gravação, como o Salvar do formulário.
        if (validarProgramacao()) {
            confirmar = true;
        }
    }

    function confirmarExclusaoEvento(): void {
        const alvo = paraExcluir;
        paraExcluir = null;
        if (!alvo) return;
        dias = dias.map((dia) => dia.data === alvo.dia
            ? { ...dia, eventos: dia.eventos.filter((_, indice) => indice !== alvo.indice) }
            : dia);
    }

    /** Valida o rascunho antes de pedir a confirmação; o servidor repete as regras. */
    function validarProgramacao(): boolean {
        aviso = '';
        erro = '';
        if (salvando) {
            return false;
        }
        if (agendaid <= 0) {
            erro = 'Selecione a agenda.';
            return false;
        }
        if (modeloid <= 0) {
            erro = 'Selecione o modelo de horários.';
            return false;
        }
        if (dias.length === 0) {
            erro = 'Selecione ao menos um dia no calendário.';
            return false;
        }
        return true;
    }

    /** Valida o rascunho e abre a confirmação de gravação. */
    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        if (validarProgramacao()) {
            confirmar = true;
        }
    }

    async function salvar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const r = await operationApi<{ id: number }>(
            config.apiUrl, config.sesskey, 'programacao_salvar', {
                entidade: 'programacao',
                agendaid,
                modeloid,
                dias: dias.map((dia) => ({
                    data: dia.data,
                    eventos: dia.eventos.map((evento, indice) => ({
                        name: evento.name,
                        starttime: evento.starttime,
                        endtime: evento.endtime,
                        unidadeids: evento.unidadeids,
                        sortorder: indice,
                    })),
                })),
            },
        );
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        aoSalvo('Programação da agenda atualizada.');
        await carregarProgramacaoAgenda();
    }

    onMount(() => {
        void carregar();
    });

    async function carregar(): Promise<void> {
        const [lista, listaUnidades] = await Promise.all([
            operationApi<{ agendas: Agenda[]; modelos: HorarioModelo[] }>(
                config.apiUrl, config.sesskey, 'programacao_listar',
            ),
            operationApi<{ unidades: { id: number; name: string }[] }>(
                config.apiUrl, config.sesskey, 'unidade_listar',
            ),
        ]);
        if (!lista.ok) {
            erro = lista.error;
            carregando = false;
            return;
        }
        agendas = lista.agendas;
        modelos = lista.modelos;
        if (listaUnidades.ok) {
            unidades = listaUnidades.unidades.map((unidade) => ({ id: unidade.id, nome: unidade.name }));
        }
        // Ao abrir pelo Editar da lista, a etapa já começa na agenda daquela
        // programação; a carga dos dias é feita pela API por agenda.
        if (registro?.agendaid) {
            agendaid = Number(registro.agendaid);
        }
        carregando = false;
    }
</script>

<div class="gs-form">
    <h3 class="gs-passo-titulo">Edição de programação</h3>

    {#if erro}
        <div class="sys-alert sys-alert-error" role="alert">{erro}</div>
    {/if}
    {#if aviso}
        <div class="sys-alert sys-alert-success" role="status">{aviso}</div>
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else}
        {#if agendas.length === 0 || modelos.length === 0}
            <p class="sys-vazio">
                Cadastre ao menos uma agenda e um modelo de horário antes de montar a programação.
            </p>
        {/if}

        <form class="gs-campos" onsubmit={pedirConfirmacao}>
            <label class="sys-label" for="gs-programacao-agenda">Agenda</label>
            <select id="gs-programacao-agenda" class="sys-input" bind:value={agendaid} disabled={agendas.length === 0}>
                <option value={0}>Selecione…</option>
                {#each agendas as agenda (agenda.id)}
                    <option value={agenda.id}>{agenda.name} ({agenda.code})</option>
                {/each}
            </select>

            {#if agendaid <= 0}
                <p class="sys-vazio">Selecione a agenda para carregar a programação dela.</p>
            {:else if carregandoProgramacao}
                <p class="sys-muted" role="status" aria-busy="true">Carregando a programação da agenda…</p>
            {:else}
            <p class="sys-muted">
                Os eventos já gravados nesta agenda estão carregados abaixo e podem ser editados.
            </p>

            <label class="sys-label" for="gs-programacao-modelo">Modelo de horários</label>
            <select id="gs-programacao-modelo" class="sys-input" bind:value={modeloid} disabled={modelos.length === 0}>
                <option value={0}>Selecione…</option>
                {#each modelos as modelo (modelo.id)}
                    <option value={modelo.id}>{modelo.name} ({modelo.code})</option>
                {/each}
            </select>

            <!-- A contagem vale para o dia marcado e para o desmarcado (rascunho guardado). -->
            {#snippet conteudoDia(celula: Celula, marcado: boolean)}
                {@const totalEventos = totalEventosDoDia(celula.data)}
                {#if totalEventos > 0}
                    <span class="gs-dia-eventos" class:gs-dia-eventos-ativo={marcado} aria-hidden="true">{totalEventos}</span>
                {/if}
                {#if (eventosMoodlePorDia.get(celula.data) ?? []).length > 0}
                    <span class="gs-dia-moodle" aria-hidden="true">{(eventosMoodlePorDia.get(celula.data) ?? []).length}</span>
                {/if}
            {/snippet}

            <CalendarioMes titulo="Dias da programação" rotulo={rotuloMes} {celulas} aoAnterior={mesAnterior}
                aoSeguinte={mesSeguinte} aoDia={alternarDia} rotuloDia={rotuloDiaProgramacao}
                selecionado={(data: number) => selecionados.includes(data)} conteudo={conteudoDia} />

            <p class="gs-calendario-legenda sys-muted">
                Clique em um dia para selecioná-lo; use Detalhes para abrir os eventos e incluir novos.
                <span class="gs-legenda-item"><span class="gs-legenda-eventos" aria-hidden="true">3</span> Eventos da programação</span>
                <span class="gs-legenda-item"><span class="gs-legenda-moodle" aria-hidden="true"></span> Eventos do Moodle</span>
                {#if carregandoMoodle}
                    <span role="status" aria-busy="true">Carregando os eventos do Moodle…</span>
                {/if}
            </p>

            {#if erroMoodle}
                <p class="sys-alert sys-alert-warning" role="alert">{erroMoodle}</p>
            {/if}

            <div class="gs-replicar">
                <button type="button" class="sys-btn sys-btn-outline sys-btn-primary"
                    disabled={!modeloEscolhido || dias.length === 0} onclick={replicar}>
                    Replicar modelo de horários nos dias selecionados
                </button>
                <span class="sys-muted">{dias.length} dia(s) selecionado(s)</span>
            </div>

            {#if dias.length > 0}
                <ul class="gs-dias-lista" aria-label="Dias selecionados">
                    {#each dias as dia (dia.data)}
                        <li class="gs-dia-item">
                            <div class="gs-dia-info">
                                <strong>{dataCurta(dia.data)}</strong>
                                <span class="sys-muted">{dia.eventos.length} evento(s)</span>
                            </div>
                            <button type="button" class="sys-btn sys-btn-outline sys-btn-primary sys-btn-sm"
                                onclick={() => abrirDia(dia.data)}>
                                Detalhes<span class="sr-only"> de {dataCurta(dia.data)}</span>
                            </button>
                        </li>
                    {/each}
                </ul>
            {/if}

            <div class="gs-rodape">
                <button type="submit" class="sys-btn sys-btn-primary" disabled={salvando}
                    aria-busy={salvando}>Salvar</button>
            </div>
            {/if}
        </form>
    {/if}
</div>

<dialog bind:this={dialogoDia} class="sys-modal gs-modal-largo" aria-labelledby="gs-dia-titulo"
    oncancel={(evento) => { evento.preventDefault(); fecharDia(); }}>
    <div class="sys-card-body">
        <div class="gs-modal-cabecalho">
            <h3 id="gs-dia-titulo" class="sys-card-title">
                {diaDetalhe ? dataCurta(diaDetalhe.data) : 'Dia'}
            </h3>
            <button type="button" class="sys-btn sys-btn-ghost sys-btn-sm" onclick={fecharDia}>Fechar</button>
        </div>

        {#if diaDetalhe && diaDetalhe.eventos.length === 0}
            <p class="sys-vazio">Nenhum evento da programação neste dia.</p>
        {:else if diaDetalhe}
            <ul class="gs-eventos-dia">
                {#each diaDetalhe.eventos as evento, indice (indice)}
                    <li class="gs-evento-dia">
                        <div class="gs-evento-dia-info">
                            <strong>{evento.name}</strong>
                            <span class="sys-muted">{evento.starttime}–{evento.endtime}</span>
                            <span class="gs-evento-unidades">
                                {evento.unidadeids.length > 0
                                    ? evento.unidadeids.map((id) => unidades.find((u) => u.id === id)?.nome ?? `#${id}`).join(', ')
                                    : 'Sem unidade curricular'}
                            </span>
                        </div>
                        <div class="gs-evento-dia-acoes">
                            <button type="button" class="sys-btn sys-btn-outline sys-btn-primary sys-btn-xs"
                                onclick={() => abrirEvento(indice)}>
                                Editar<span class="sr-only"> {evento.name}</span>
                            </button>
                            <button type="button" class="sys-btn sys-btn-outline sys-btn-error sys-btn-xs"
                                onclick={() => (paraExcluir = { dia: diaDetalhe.data, indice, nome: evento.name })}>
                                Excluir<span class="sr-only"> {evento.name}</span>
                            </button>
                        </div>
                    </li>
                {/each}
            </ul>
        {/if}

        {#if diaDetalhe}
            {@const moodleDoDia = eventosMoodlePorDia.get(diaDetalhe.data) ?? []}
            <section class="gs-moodle-dia" aria-labelledby="gs-moodle-dia-titulo">
                <h4 id="gs-moodle-dia-titulo">Eventos do Moodle neste dia</h4>
                {#if moodleDoDia.length === 0}
                    <p class="sys-muted">Nenhum evento do Moodle neste dia.</p>
                {:else}
                    <ul class="gs-eventos-dia">
                        {#each moodleDoDia as evento (evento.id)}
                            <li class="gs-evento-dia gs-evento-moodle">
                                <div class="gs-evento-dia-info">
                                    <strong>{evento.name}</strong>
                                    <span class="sys-muted">{horaCurta(evento.timestart)}–{horaCurta(evento.timestart + evento.duration)}</span>
                                    <span class="gs-evento-unidades">{evento.coursename}</span>
                                </div>
                            </li>
                        {/each}
                    </ul>
                {/if}
            </section>
        {/if}

        <div class="gs-rodape">
            <button type="button" class="sys-btn sys-btn-primary" onclick={() => abrirEvento(null)}>
                Novo evento
            </button>
        </div>
    </div>
</dialog>

<dialog bind:this={dialogoEvento} class="sys-modal" aria-labelledby="gs-evento-titulo"
    oncancel={(evento) => { evento.preventDefault(); fecharEvento(); }}>
    <div class="sys-card-body gs-evento-form">
        <h3 id="gs-evento-titulo" class="sys-card-title">
            {eventoEmEdicao === null || eventoEmEdicao === undefined ? 'Novo evento' : 'Editar evento'}
        </h3>

        {#if erro}
            <div class="sys-alert sys-alert-error" role="alert">{erro}</div>
        {/if}

        <label class="sys-label" for="gs-evento-nome">Nome do evento</label>
        <input id="gs-evento-nome" class="sys-input" type="text" maxlength="255" bind:value={formEvento.name} />

        <div class="gs-evento-horarios">
            <div>
                <label class="sys-label" for="gs-evento-inicio">Início</label>
                <input id="gs-evento-inicio" class="sys-input" type="time" bind:value={formEvento.starttime} />
            </div>
            <div>
                <label class="sys-label" for="gs-evento-fim">Término</label>
                <input id="gs-evento-fim" class="sys-input" type="time" bind:value={formEvento.endtime} />
            </div>
        </div>

        <MultiSelect rotulo="Unidades curriculares" opcoes={unidades}
            bind:selecionados={formEvento.unidadeids}
            textoVazio="Nenhuma unidade curricular cadastrada." />

        <div class="gs-rodape">
            <button type="button" class="sys-btn sys-btn-outline" onclick={fecharEvento}>Cancelar</button>
            <button type="button" class="sys-btn sys-btn-primary" onclick={salvarEvento}>Salvar evento</button>
        </div>
    </div>
</dialog>

<DialogoConfirmacao aberto={paraExcluir !== null} titulo="Excluir evento"
    mensagem={paraExcluir
        ? `Excluir "${paraExcluir.nome}" do dia ${dataCurta(paraExcluir.dia)}? A ação será registrada no histórico de auditoria e não pode ser desfeita.`
        : ''}
    textoConfirmar="Excluir" aoConfirmar={confirmarExclusaoEvento}
    aoCancelar={() => (paraExcluir = null)} />

<DialogoConfirmacao aberto={confirmar} titulo="Salvar programação"
    mensagem={`Gravar ${dias.length} dia(s) com os eventos montados para a agenda selecionada?`}
    textoConfirmar="Salvar" aoConfirmar={salvar} aoCancelar={() => (confirmar = false)} />

<style>
    .gs-form,
    .gs-campos {
        display: grid;
        gap: 0.6rem;
    }
    .gs-dia-eventos,
    .gs-legenda-eventos {
        display: inline-block;
        min-width: 1rem;
        padding: 0 0.2rem;
        border-radius: 999px;
        background: var(--sys-texto);
        color: var(--sys-superficie);
        font-size: 0.62rem;
        font-weight: 700;
        line-height: 1rem;
        text-align: center;
    }
    .gs-dia-eventos {
        position: absolute;
        right: 0.25rem;
        bottom: 0.2rem;
    }
    /* Dia marcado: o selo inverte para continuar legível sobre o azul cheio. */
    .gs-dia-eventos-ativo {
        background: var(--color-primary-content);
        color: var(--color-primary);
    }
    .gs-dia-moodle {
        position: absolute;
        top: 0.15rem;
        right: 0.2rem;
        min-width: 0.95rem;
        padding: 0 0.15rem;
        border-radius: 999px;
        background: var(--sys-acento);
        color: var(--sys-texto);
        font-size: 0.62rem;
        font-weight: 700;
        line-height: 0.95rem;
        text-align: center;
    }
    .gs-calendario-legenda {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.75rem;
        font-size: 0.8rem;
    }
    .gs-legenda-item {
        display: inline-flex;
        align-items: center;
        gap: 0.3rem;
    }
    .gs-legenda-moodle {
        width: 0.55rem;
        height: 0.55rem;
        border-radius: 999px;
        background: var(--sys-acento);
    }
    .gs-moodle-dia {
        margin-top: 0.8rem;
        padding-top: 0.6rem;
        border-top: 1px solid var(--color-base-300);
    }
    .gs-moodle-dia h4 {
        margin: 0 0 0.4rem;
        font-size: 0.95rem;
    }
    .gs-evento-moodle {
        background: var(--sys-fundo-subtil);
    }
    .gs-replicar {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.6rem;
        margin-top: 0.4rem;
    }
    .gs-dias-lista,
    .gs-eventos-dia {
        list-style: none;
        margin: 0;
        padding: 0;
        display: grid;
        gap: 0.5rem;
    }
    .gs-dia-item,
    .gs-evento-dia {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.5rem;
        padding: 0.5rem 0.6rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
    }
    .gs-dia-info,
    .gs-evento-dia-info {
        display: grid;
        gap: 0.15rem;
    }
    .gs-evento-dia-info {
        grid-template-columns: auto auto;
        align-items: baseline;
        column-gap: 0.6rem;
    }
    .gs-evento-unidades {
        grid-column: 1 / -1;
        font-size: 0.85rem;
        color: var(--sys-muted);
    }
    .gs-evento-dia-acoes {
        display: flex;
        flex-wrap: wrap;
        gap: 0.35rem;
    }
    .gs-modal-cabecalho {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.5rem;
        margin-bottom: 0.6rem;
    }
    .gs-modal-largo {
        width: min(680px, calc(100vw - 2rem));
    }
    .gs-evento-form {
        display: grid;
        gap: 0.5rem;
    }
    .gs-evento-horarios {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(8rem, 1fr));
        gap: 0.5rem;
    }
    .gs-rodape {
        display: flex;
        flex-wrap: wrap;
        justify-content: flex-end;
        gap: 0.6rem;
        margin-top: 0.5rem;
    }
</style>
