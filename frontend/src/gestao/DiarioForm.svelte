<script lang="ts">
    /**
     * Etapa Diário do atalho "Novo diário de instrução" (§11).
     *
     * Duplica o formulário da lista de presença com as mudanças do diário:
     *
     * - não há presença P/A;
     * - os **eventos da programação** do curso escolhido aparecem no **calendário**
     *   do mês, como na lista de presença, e os dias escolhidos são gravados com o
     *   diário (a aula a que a observação se refere);
     * - os **fatos observados** são as **legendas marcadas como fato observado**
     *   em Nova modalidade de fluxo, check-list, legenda e ações: a tela oferece as
     *   legendas direto, sem cadastro intermediário;
     * - cada estudante do curso do Moodle tem uma **observação** (textarea) e o
     *   multiselect dessas legendas;
     * - o fluxo é o do tipo escolhido: o diário não troca o responsável pela
     *   primeira tarefa, então não há seleção de estudante responsável.
     */
    import { onMount, tick } from 'svelte';
    import { operationApi } from '../lib/api';
    import { chave, inicioDoMes, mesAnterior as mesAnteriorDe, mesSeguinte as mesSeguinteDe, montarCalendario, type Celula } from '../lib/calendario';
    import CalendarioMes from '../lib/CalendarioMes.svelte';
    import { dataCurta, mesAno } from '../lib/datas';
    import type { ConfigApp } from '../lib/mount';
    import BotaoExportar from './BotaoExportar.svelte';
    import CodigoConfirmacao from './CodigoConfirmacao.svelte';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';
    import FluxoTipo from './FluxoTipo.svelte';
    import MultiSelect from './MultiSelect.svelte';
    import type {
        Agenda,
        ListaPresencaEventoMoodle,
        Opcao,
        RegistroLegenda,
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
    } = $props();

    // Mesmo formulário, duas apresentações: a etapa do assistente e o Acesso.
    // O estado e a gravação são únicos para as duas telas não divergirem.
    let ehAcesso = $derived(variante === 'acesso');

    let tipos = $state<TipoFluxo[]>([]);
    let legendas = $state<RegistroLegenda[]>([]);
    // Agenda escolhida: o calendário mostra só os eventos dela, como na lista.
    let agendas = $state<Agenda[]>([]);
    let agendaid = $state(0);
    let estudantes = $state<Estudante[]>([]);
    // Modalidade de fluxo escolhida.
    let tipoid = $state(0);
    // O diário não tem campo Nome: o código (Diário_de_instrução_ + 4 números) é o rótulo.
    let codigo = $state('');
    // Observação de cada estudante e os fatos observados marcados nele.
    let observacoes = $state<Record<number, string>>({});
    let fatosPorEstudante = $state<Record<number, number[]>>({});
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
    let eventosPorDia = $derived.by(() => {
        const mapa = new Map<number, ListaPresencaEventoMoodle[]>();
        for (const evento of eventos) {
            const lista = mapa.get(evento.data) ?? [];
            lista.push(evento);
            mapa.set(evento.data, lista);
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
        const fim = chave(new Date(referencia.getFullYear(), referencia.getMonth() + 1, 0)) + 86399;
        const requisicao = ++requisicaoEventos;
        carregandoEventos = true;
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
        // unidade didática onde o usuário tem publicação como docente em vigor.
        if (evento.unidadesdocente.length === 0) {
            erro = 'Este evento não tem unidade didática com publicação sua como docente em vigor.';
            return;
        }
        selecionados = [...selecionados, evento].sort((a, b) =>
            a.data - b.data || a.starttime.localeCompare(b.starttime));
    }

    async function carregarEstudantes(): Promise<void> {
        const cursoid = cursoDerivado;
        if (!cursoid) {
            estudantes = [];
            return;
        }
        carregandoEstudantes = true;
        const r = await operationApi<{ estudantes: Estudante[] }>(
            config.apiUrl, config.sesskey, 'diario_estudantes', { cursoid },
        );
        carregandoEstudantes = false;
        if (!r.ok) {
            erro = r.error;
            estudantes = [];
            return;
        }
        estudantes = r.estudantes;
        const texto: Record<number, string> = {};
        const fatos: Record<number, number[]> = {};
        for (const estudante of estudantes) {
            texto[estudante.id] = observacoes[estudante.id] ?? '';
            fatos[estudante.id] = fatosPorEstudante[estudante.id] ?? [];
        }
        observacoes = texto;
        fatosPorEstudante = fatos;
    }

    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        erro = '';
        if (!tipoid) {
            erro = 'Selecione a modalidade de fluxo do diário.';
            return;
        }
        if (legendasDoTipo.length === 0) {
            erro = 'Nenhuma legenda marcada como fato observado: marque o uso em Nova modalidade de fluxo, check-list, legenda e ações antes de montar o diário.';
            return;
        }
        if (!agendaid) {
            erro = 'Selecione a agenda da programação do diário.';
            return;
        }
        if (selecionados.length === 0) {
            erro = 'Selecione ao menos um evento da programação no calendário.';
            return;
        }
        if (selecionados.some((evento) => evento.unidadesdocente.length === 0)) {
            erro = 'Remova os eventos sem unidade didática com publicação sua como docente em vigor.';
            return;
        }
        if (!cursoDerivado) {
            erro = 'Selecione eventos da programação de um mesmo curso do Moodle.';
            return;
        }
        if (estudantes.length === 0) {
            erro = 'Não há estudantes inscritos no curso selecionado.';
            return;
        }
        // Observação e fatos observados são **opcionais**: o estudante sem registro
        // continua na lista (o diário registra o que foi observado, e pode não haver nada).
        confirmar = true;
    }

    async function salvar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const r = await operationApi(config.apiUrl, config.sesskey, 'diario_salvar', {
            title: codigo.trim(),

            tipoid,
            legendaids: legendasDoTipo.map((legenda) => legenda.id),
            cursoid: cursoDerivado,
            eventos: selecionados.map((evento) => evento.id),
            alunos: estudantes.map((estudante) => ({
                userid: estudante.id,
                observacao: observacoes[estudante.id] ?? '',
                fatolegendaids: fatosPorEstudante[estudante.id] ?? [],
            })),
        });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        aoSalvo('Diário de instrução encaminhado ao fluxo do tipo escolhido.');
        await reiniciar();
    }

    async function reiniciar(): Promise<void> {
        observacoes = {};
        fatosPorEstudante = {};
        selecionados = [];
        const c = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey,
            'diario_proximo_codigo');
        codigo = c.ok ? c.codigo : '';
        await carregarEstudantes();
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
        // Trocar a agenda troca os eventos: a seleção da agenda anterior sai.
        agendaid;
        const mantidos = selecionados.filter((evento) => evento.agendaid === agendaid);
        if (mantidos.length !== selecionados.length) {
            selecionados = mantidos;
        }
    });
</script>

<div class={ehAcesso ? 'gs-acesso' : 'gs-form'}>
    {#if ehAcesso}
        <!-- Formulário alternativo de envio (Acesso): uma tela só, sem etapas,
             no mesmo desenho do Acesso da lista de presença (AGENTS.md §12). -->
        <header class="gs-acesso-hero">
            <span class="gs-acesso-icone" aria-hidden="true">
                <svg viewBox="0 0 24 24" focusable="false">
                    <path d="M13.4 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-7.4" />
                    <path d="M2 6h4" /><path d="M2 10h4" /><path d="M2 14h4" /><path d="M2 18h4" />
                    <path d="M21.378 5.626a1 1 0 1 0-3.004-3.004l-5.01 5.012a2 2 0 0 0-.506.854l-.837 2.87a.5.5 0 0 0 .62.62l2.87-.837a2 2 0 0 0 .854-.506z" />
                </svg>
            </span>
            <div class="gs-acesso-chamada">
                <h3 id="gs-acesso-titulo">Enviar diário de instrução</h3>
                <p class="sys-muted">
                    Registre as observações e os fatos observados dos seus eventos da programação;
                    o diário segue a fila de tarefas da modalidade de fluxo escolhida.
                </p>
            </div>
        </header>
    {:else}
        <h3 class="gs-passo-titulo">Novo: Diário de instrução</h3>
    {/if}

    {#if erro}
        <div class="sys-alert sys-alert-error" role="alert">{erro}</div>
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else if tipos.length === 0}
        <p class="sys-vazio">
            Cadastre um <strong>modalidade de fluxo</strong> em <strong>Nova modalidade de fluxo, check-list, legenda e ações</strong> antes de montar o diário.
        </p>
    {:else}
        <form class={ehAcesso ? 'gs-acesso-form' : 'gs-campos'} onsubmit={pedirConfirmacao}
            aria-labelledby={ehAcesso ? 'gs-acesso-titulo' : undefined}>

            {#snippet blocoDados()}
            <label class="sys-label" for="gs-di-tipo">Modalidade de fluxo</label>
            <select id="gs-di-tipo" class="sys-select" required bind:value={tipoid}>
                <option value={0}>Selecione a modalidade de fluxo…</option>
                {#each tipos as tipo (tipo.id)}
                    <option value={tipo.id}>{tipo.title}</option>
                {/each}
            </select>
            {#if tipoSelecionado && (tipoSelecionado.tarefas ?? []).length > 0}
                <FluxoTipo tarefas={tipoSelecionado.tarefas ?? []}
                    rotulo={`Fluxo da modalidade de fluxo “${tipoSelecionado.title}”`} />
            {/if}


            {#if legendasDoTipo.length === 0}
                <p class="sys-alert sys-alert-warning" role="status">
                    Nenhuma legenda marcada como fato observado. Marque o uso em
                    <strong>Nova modalidade de fluxo, check-list, legenda e ações</strong>
                    antes de montar o diário.
                </p>
            {/if}
            {/snippet}

            {#snippet blocoEventos()}
            <label class="sys-label" for="gs-di-agenda">Agenda da programação</label>
            <select id="gs-di-agenda" class="sys-select" required bind:value={agendaid}>
                <option value={0}>Selecione a agenda…</option>
                {#each agendas as agenda (agenda.id)}
                    <option value={agenda.id}>{agenda.name}</option>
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
                    unidade didática com publicação sua como docente em vigor.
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
                                            {dataCurta(evento.data)} · {evento.starttime}–{evento.endtime}
                                            {evento.unidades?.length ? ` · ${evento.unidades.join(', ')}` : ''}
                                        </span>
                                    </span>
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-error sys-btn-xs"
                                        onclick={() => alternarEvento(evento)}>
                                        Remover<span class="sr-only"> {evento.name}</span>
                                    </button>
                                </li>
                            {/each}
                        </ul>
                    </fieldset>
                {/if}
            {/if}
            {/snippet}

            {#snippet blocoEstudantes()}
            {#if cursoDerivado > 0}
                <fieldset class="gs-estudantes">
                    <legend>Estudantes do curso</legend>
                    {#if carregandoEstudantes}
                        <p class="sys-muted" role="status" aria-busy="true">Carregando os estudantes…</p>
                    {:else if estudantes.length === 0}
                        <p class="sys-vazio">Nenhum estudante inscrito no curso está com o papel de estudante.</p>
                    {:else}
                        <!-- Cada estudante numa linha: nome, observação e fatos lado a lado. -->
                        <div class="gs-diario-cabecalho" aria-hidden="true">
                            <span>Estudante</span>
                            <span>Observação</span>
                            <span>Fatos observados</span>
                        </div>
                        <ul class="gs-estudantes-lista">
                            {#each estudantes as estudante (estudante.id)}
                                <li class="gs-estudante gs-estudante-diario">
                                    <span class="gs-estudante-nome">
                                        <strong>{estudante.nome}</strong>
                                        <span class="sys-muted">{estudante.email}</span>
                                    </span>
                                    <div class="gs-diario-campo">
                                        <label class="sr-only" for={`gs-di-obs-${estudante.id}`}>
                                            Observação de {estudante.nome}
                                        </label>
                                        <textarea id={`gs-di-obs-${estudante.id}`} class="sys-textarea" rows="2"
                                            placeholder="Observação"
                                            bind:value={observacoes[estudante.id]}></textarea>
                                    </div>
                                    <div class="gs-diario-campo">
                                        <MultiSelect rotulo={`Fatos observados de ${estudante.nome}`}
                                            opcoes={opcoesFato}
                                            bind:selecionados={fatosPorEstudante[estudante.id]}
                                            textoVazio="Nenhuma legenda marcada como fato observado." />
                                    </div>
                                </li>
                            {/each}
                        </ul>
                    {/if}
                </fieldset>
            {/if}
            {/snippet}

            {#if ehAcesso}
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
                        <span class="gs-acesso-numero" aria-hidden="true">3</span> Estudantes, observações e fatos observados
                    </legend>
                    {@render blocoEstudantes()}
                </fieldset>

                <div class="gs-acesso-acoes">
                    <button type="button" class="sys-btn sys-btn-outline" onclick={() => void reiniciar()}>
                        Limpar
                    </button>
                    <button type="submit" class="sys-btn sys-btn-primary" disabled={salvando} aria-busy={salvando}>
                        Enviar diário
                    </button>
                </div>
            {:else}
                {@render blocoDados()}
                {@render blocoEventos()}
                {@render blocoEstudantes()}

                <!-- Exportação da etapa (§16): os diários encaminhados. -->
                <div class="gs-exportar">
                    <BotaoExportar {config} entidade="diario" {aoErro} />
                </div>

                <div class="gs-rodape">
                    <button type="submit" class="sys-btn sys-btn-primary" disabled={salvando} aria-busy={salvando}>
                        Encaminhar diário
                    </button>
                </div>
            {/if}
        </form>
    {/if}

</div>

<!-- Dia do calendário: eventos do curso naquela data, com Selecionar/Remover. -->
<dialog bind:this={dialogoDia} class="sys-modal gs-modal-largo" aria-labelledby="gs-di-dia-titulo"
    oncancel={(evento) => { evento.preventDefault(); fecharDia(); }}>
    <div class="sys-card-body">
        <div class="gs-modal-cabecalho">
            <h3 id="gs-di-dia-titulo" class="sys-card-title">
                {diaAberto ? dataCurta(diaAberto) : 'Dia'}
            </h3>
            <button type="button" class="sys-btn sys-btn-ghost sys-btn-sm" onclick={fecharDia}>Fechar</button>
        </div>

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
                            <span class="sys-badge sys-badge-warning">Sem publicação docente</span>
                        {/if}
                        <button type="button" class="sys-btn sys-btn-outline sys-btn-primary sys-btn-xs"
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

<DialogoConfirmacao aberto={confirmar} titulo="Encaminhar diário de instrução"
    mensagem={`Encaminhar o diário ao fluxo do tipo escolhido, com ${selecionados.length} evento(s) da programação, ${legendasDoTipo.length} legenda(s) de fato observado e ${estudantes.length} estudante(s)? A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Encaminhar"
    aoConfirmar={() => void salvar()} aoCancelar={() => (confirmar = false)}>
    {#snippet detalhe()}
        <CodigoConfirmacao id="gs-di-codigo-confirmacao" bind:valor={codigo}
            ajuda="Gerado automaticamente como Diário_de_instrução_ + 4 números." />
    {/snippet}
</DialogoConfirmacao>

<style>
    /* Cada estudante numa linha: nome, observação e fatos observados alinhados. */
    .gs-diario-cabecalho,
    .gs-estudante-diario {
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
    .gs-estudante-diario {
        justify-content: normal;
    }
    .gs-estudante-diario .gs-estudante-nome {
        display: grid;
        gap: 0.15rem;
    }
    .gs-estudante-diario .gs-diario-campo {
        display: grid;
        gap: 0.25rem;
    }
    /* O nome da coluna está no cabeçalho: o rótulo do multiselect fica só para o leitor de tela.
       `:global` porque o `.gs-multi` vive dentro do componente MultiSelect. */
    :global(.gs-estudante-diario .gs-multi > .sys-label) {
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
        .gs-estudante-diario {
            grid-template-columns: 1fr;
        }
        :global(.gs-estudante-diario .gs-multi > .sys-label) {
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
