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
     * - a etapa **Fato observado** cadastra as **legendas marcadas como fato
     *   observado**, como a etapa Motivo de ausência da lista: marca-se a legenda e
     *   o servidor grava o fato (nome, sigla e código copiados); as que já estão
     *   cadastradas aparecem com o selo "Já é fato observado";
     * - cada estudante do curso do Moodle tem uma **observação** (textarea) e o
     *   multiselect dos fatos observados;
     * - o fluxo é o do tipo escolhido: o diário não troca o responsável pela
     *   primeira tarefa, então não há seleção de estudante responsável.
     */
    import { onMount, tick } from 'svelte';
    import { operationApi } from '../lib/api';
    import { chave, inicioDoMes, mesAnterior as mesAnteriorDe, mesSeguinte as mesSeguinteDe, montarCalendario, type Celula } from '../lib/calendario';
    import CalendarioMes from '../lib/CalendarioMes.svelte';
    import { dataCurta, mesAno, SEM_DATA } from '../lib/datas';
    import type { ConfigApp } from '../lib/mount';
    import BotaoExportar from './BotaoExportar.svelte';
    import CodigoConfirmacao from './CodigoConfirmacao.svelte';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';
    import FluxoTipo from './FluxoTipo.svelte';
    import ListaFatosObservados from './ListaFatosObservados.svelte';
    import MultiSelect from './MultiSelect.svelte';
    import type {
        Agenda,
        DiarioFato,
        EntidadeDiario,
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

    let { config, etapa, aoSalvo, aoErro, aoDetalhar }: {
        config: ConfigApp;
        /** Etapa ativa do assistente: Fato observado ou Diário de instrução. */
        etapa: EntidadeDiario;
        aoSalvo: (mensagem: string) => void;
        /** Erro da exportação CSV da etapa (§16). */
        aoErro: (mensagem: string) => void;
        /** Detalhe somente leitura do fato observado, elevado ao App. */
        aoDetalhar: (registro: DiarioFato, gatilho: HTMLElement) => void;
    } = $props();

    // A etapa Fato observado mostra as legendas marcadas como fato observado (são
    // elas que viram os fatos); a etapa Diário escolhe o curso e preenche cada
    // estudante. O estado é único para as duas etapas, que o mesmo componente
    // mantém montado.
    let ehFato = $derived(etapa === 'fato');

    let tipos = $state<TipoFluxo[]>([]);
    let legendas = $state<RegistroLegenda[]>([]);
    // Fatos observados já cadastrados (etapa Fato observado).
    let fatos = $state<DiarioFato[]>([]);
    // Legendas marcadas na etapa Fato observado para virar fato.
    let marcadas = $state<number[]>([]);
    // Agenda escolhida: o calendário mostra só os eventos dela, como na lista.
    let agendas = $state<Agenda[]>([]);
    let agendaid = $state(0);
    let estudantes = $state<Estudante[]>([]);
    // Modalidade de fluxo escolhida.
    let tipoid = $state(0);
    // O diário não tem campo Nome: o código (DINT + 4 números) é o rótulo.
    let codigo = $state('');
    let descricao = $state('');
    // Observação de cada estudante e os fatos observados marcados nele.
    let observacoes = $state<Record<number, string>>({});
    let fatosPorEstudante = $state<Record<number, number[]>>({});
    // Calendário do mês com os eventos da programação do curso escolhido: os dias
    // marcados são a aula a que o diário se refere, como na lista de presença.
    let referencia = $state<Date>(inicioDoMes(new Date()));
    let eventos = $state<ListaPresencaEventoMoodle[]>([]);
    let selecionados = $state<ListaPresencaEventoMoodle[]>([]);
    let carregando = $state(true);
    // Recarrega a lista de fatos cadastrados depois de salvar um fato novo.
    let versaoFatos = $state(0);
    let carregandoEstudantes = $state(false);
    let carregandoEventos = $state(false);
    let salvando = $state(false);
    let erro = $state('');
    let confirmar = $state(false);
    let confirmarFatos = $state(false);
    // Dia aberto no modal dos eventos e a requisição corrente (descarta resposta atrasada).
    let diaAberto = $state<number | null>(null);
    let dialogoDia: HTMLDialogElement | undefined = $state();
    let requisicaoEventos = 0;

    let tipoSelecionado = $derived(tipos.find((tipo) => tipo.id === tipoid) ?? null);
    // Legendas marcadas como fato observado: a origem dos fatos da etapa.
    let legendasDoTipo = $derived(legendas.filter((legenda) => legenda.fatoobservado));
    // Ids de legendas que já são fato observado (o cadastro não duplica).
    let jaCadastradas = $derived(new Set(fatos.map((fato) => Number(fato.legendaid))));
    // O diário só oferece os fatos cadastrados na etapa anterior, como os motivos.
    let opcoesFato = $derived<Opcao[]>(fatos.map((fato) => ({
        id: fato.legendaid,
        nome: `${fato.sigla ? `${fato.sigla} · ` : ''}${fato.name} (${fato.code})`,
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

    /** Alterna a legenda da etapa Fato observado. */
    function alternarFato(id: number): void {
        marcadas = marcadas.includes(id)
            ? marcadas.filter((valor) => valor !== id)
            : [...marcadas, id];
    }

    /** Recarrega os fatos observados cadastrados. */
    async function carregarFatos(): Promise<void> {
        const r = await operationApi<{ fatos: DiarioFato[] }>(config.apiUrl, config.sesskey, 'diario_fatos');
        if (r.ok) {
            fatos = r.fatos ?? [];
        }
    }

    /** Etapa Fato observado: exige ao menos uma legenda marcada. */
    function pedirConfirmacaoFatos(evento: SubmitEvent): void {
        evento.preventDefault();
        erro = '';
        if (marcadas.length === 0) {
            erro = 'Marque ao menos uma legenda para cadastrar como fato observado.';
            return;
        }
        confirmarFatos = true;
    }

    /** Cadastra as legendas marcadas como fatos observados. */
    async function salvarFatos(): Promise<void> {
        confirmarFatos = false;
        salvando = true;
        erro = '';
        const r = await operationApi<{ criados?: number }>(config.apiUrl, config.sesskey,
            'diario_fato_salvar', { legendaids: marcadas });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        const criados = Number(r.criados ?? 0);
        aoSalvo(criados > 0
            ? `${criados} fato(s) observado(s) cadastrado(s) a partir das legendas.`
            : 'Nenhum fato novo: as legendas marcadas já estavam cadastradas.');
        marcadas = [];
        await carregarFatos();
        versaoFatos++;
    }

    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        erro = '';
        if (!tipoid) {
            erro = 'Selecione a modalidade de fluxo do diário.';
            return;
        }
        if (fatos.length === 0) {
            erro = 'Nenhum fato observado cadastrado: cadastre as legendas na etapa Fato observado antes de montar o diário.';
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
        // O diário é o registro do observado: estudante sem observação e sem fato
        // não registra nada. O servidor recusa a mesma coisa (`erro_diario_estudante_vazio`).
        const semconteudo = estudantes.filter((estudante) =>
            (observacoes[estudante.id] ?? '').trim() === ''
            && (fatosPorEstudante[estudante.id] ?? []).length === 0);
        if (semconteudo.length > 0) {
            erro = semconteudo.length === 1
                ? `Escreva a observação ou marque ao menos um fato observado de ${semconteudo[0].nome}.`
                : 'Escreva a observação ou marque ao menos um fato observado de cada estudante.';
            return;
        }
        confirmar = true;
    }

    async function salvar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const r = await operationApi(config.apiUrl, config.sesskey, 'diario_salvar', {
            code: codigo.trim(),
            description: descricao,
            tipoid,
            legendaids: fatos.map((fato) => fato.legendaid),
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
        descricao = '';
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
            operationApi<{ tipos: TipoFluxo[]; fatos: DiarioFato[] }>(
                config.apiUrl, config.sesskey, 'diario_cursos'),
            operationApi<{ registros: RegistroLegenda[] }>(config.apiUrl, config.sesskey,
                'legenda_listar', { uso: 'fatoobservado' }),
            operationApi<{ codigo: string }>(config.apiUrl, config.sesskey, 'diario_proximo_codigo'),
            operationApi<{ agendas: Agenda[] }>(config.apiUrl, config.sesskey, 'programacao_listar'),
        ]);
        carregando = false;
        codigo = codigoR.ok ? codigoR.codigo : '';
        if (dados.ok) {
            tipos = dados.tipos;
            fatos = dados.fatos ?? [];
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

<div class="gs-form">
    <h3 class="gs-passo-titulo">{ehFato ? 'Novo: Fato observado' : 'Novo: Diário de instrução'}</h3>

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
        <form class="gs-campos" onsubmit={ehFato ? pedirConfirmacaoFatos : pedirConfirmacao}>
            {#if !ehFato}
            <label class="sys-label" for="gs-di-tipo">Modalidade de fluxo</label>
            <select id="gs-di-tipo" class="sys-select" required bind:value={tipoid}>
                <option value={0}>Selecione a modalidade de fluxo…</option>
                {#each tipos as tipo (tipo.id)}
                    <option value={tipo.id}>{tipo.name} · {tipo.code}</option>
                {/each}
            </select>
            {#if tipoSelecionado && (tipoSelecionado.tarefas ?? []).length > 0}
                <FluxoTipo tarefas={tipoSelecionado.tarefas ?? []}
                    rotulo={`Fluxo da modalidade de fluxo “${tipoSelecionado.name}”`} />
            {/if}

            <label class="sys-label" for="gs-di-descricao">Descrição</label>
            <textarea id="gs-di-descricao" class="sys-textarea" rows="3" bind:value={descricao}></textarea>
            {/if}

            {#if ehFato}
                {#if legendasDoTipo.length === 0}
                    <p class="sys-vazio">
                        Nenhuma legenda marcada como fato observado. Marque o uso em
                        <strong>Nova modalidade de fluxo, check-list, legenda e ações</strong>.
                    </p>
                {:else}
                    <p class="sys-muted">
                        Marque as legendas que devem ser cadastradas como fatos observados. Cada uma
                        vira um fato do diário, com a sigla e o título dela.
                    </p>
                    <fieldset class="gs-fatos">
                        <legend>Legendas de fato observado</legend>
                        <ul class="gs-fatos-lista">
                            {#each legendasDoTipo as legenda (legenda.id)}
                                {@const jaCadastrada = jaCadastradas.has(legenda.id)}
                                <li class="gs-fato">
                                    <label class="gs-fato-escolha">
                                        <input type="checkbox" checked={marcadas.includes(legenda.id)}
                                            onchange={() => alternarFato(legenda.id)} />
                                        <span class="gs-fato-nome">{legenda.name}</span>
                                    </label>
                                    <code class="gs-fato-sigla">{legenda.sigla || SEM_DATA}</code>
                                    <code class="gs-fato-codigo">{legenda.code}</code>
                                    {#if jaCadastrada}
                                        <span class="sys-badge sys-badge-success">Já é fato observado</span>
                                    {/if}
                                </li>
                            {/each}
                        </ul>
                    </fieldset>
                {/if}
            {:else if fatos.length === 0}
                <p class="sys-alert sys-alert-warning" role="status">
                    Nenhum fato observado cadastrado. Cadastre as legendas na etapa
                    <strong>Fato observado</strong> antes de montar o diário.
                </p>
            {/if}

            {#if !ehFato}
            <label class="sys-label" for="gs-di-agenda">Agenda da programação</label>
            <select id="gs-di-agenda" class="sys-select" required bind:value={agendaid}>
                <option value={0}>Selecione a agenda…</option>
                {#each agendas as agenda (agenda.id)}
                    <option value={agenda.id}>{agenda.name}</option>
                {/each}
            </select>

            <!-- Calendário do mês com os eventos da agenda: o curso do diário vem
                 dos eventos escolhidos (todos do mesmo curso), sem dropdown. O
                 calendário fica sempre visível; sem agenda, ele abre vazio. -->
            {#if agendaid && carregandoEventos}
                    <p class="sys-muted" role="status" aria-busy="true">Carregando os eventos…</p>
                {/if}

                <CalendarioMes titulo="Eventos da programação" rotulo={rotuloMes} {celulas}
                    aoAnterior={mesAnterior} aoSeguinte={mesSeguinte} aoDia={abrirDia}
                    rotuloDia={rotuloDiaDiario}
                    contagem={(data: number) => (eventosPorDia.get(data) ?? []).length} />

                <p class="sys-muted">
                    {#if agendaid}
                        O calendário mostra todos os eventos da agenda. Só é possível selecionar os que têm
                        unidade didática com publicação sua como docente em vigor.
                    {:else}
                        Selecione a agenda para carregar os eventos do mês. O calendário já fica disponível
                        para navegar entre os meses.
                    {/if}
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
                                            textoVazio="Nenhum fato observado cadastrado." />
                                    </div>
                                </li>
                            {/each}
                        </ul>
                    {/if}
                </fieldset>
            {/if}

            {/if}

            <!-- Exportação da etapa (§16): as legendas do tipo na etapa Fato
                 observado e os diários encaminhados na etapa Diário de instrução. -->
            <div class="gs-exportar">
                <BotaoExportar {config} entidade={ehFato ? 'legenda' : 'diario'} {aoErro} />
            </div>

            {#if ehFato}
            <div class="gs-rodape">
                <button type="submit" class="sys-btn sys-btn-primary"
                    disabled={salvando || marcadas.length === 0} aria-busy={salvando}>
                    Salvar
                </button>
            </div>
            {:else}
            <div class="gs-rodape">
                <button type="submit" class="sys-btn sys-btn-primary" disabled={salvando} aria-busy={salvando}>
                    Encaminhar diário
                </button>
            </div>
            {/if}
        </form>
    {/if}

    {#if ehFato && !carregando}
        <!-- Fatos observados cadastrados: a lista fica no fim da etapa Fato
             observado, como os motivos no fim da etapa Motivo. Somente leitura — o
             fato é a legenda e não tem edição; a seção Cadastrados não existe
             para este fluxo (§13). -->
        <section class="gs-cadastrados-embutidos" aria-label="Fatos observados cadastrados">
            <hr class="gs-divisor" />
            <h4 class="gs-passo-subtitulo">Fatos observados cadastrados</h4>
            <ListaFatosObservados {config} versao={versaoFatos} aoErro={aoErro}
                aoSucesso={aoSalvo} {aoDetalhar}
                aoAlterar={() => { versaoFatos++; void carregarFatos(); }} />
        </section>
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

<DialogoConfirmacao aberto={confirmarFatos} titulo="Salvar fatos observados"
    mensagem={`Cadastrar ${marcadas.length} legenda(s) como fato observado? As que já estão cadastradas são mantidas e a ação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar" aoConfirmar={salvarFatos} aoCancelar={() => (confirmarFatos = false)} />

<DialogoConfirmacao aberto={confirmar} titulo="Encaminhar diário de instrução"
    mensagem={`Encaminhar o diário ao fluxo do tipo escolhido, com ${selecionados.length} evento(s) da programação, ${fatos.length} fato(s) observado(s) e ${estudantes.length} estudante(s)? A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Encaminhar"
    aoConfirmar={() => void salvar()} aoCancelar={() => (confirmar = false)}>
    {#snippet detalhe()}
        <CodigoConfirmacao id="gs-di-codigo-confirmacao" bind:valor={codigo}
            ajuda="Gerado automaticamente como DINT + 4 números." />
    {/snippet}
</DialogoConfirmacao>

<style>
    .gs-fatos {
        display: grid;
        gap: 0.4rem;
        padding: 0.6rem 0.75rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-fundo-subtil);
    }
    .gs-fatos-lista {
        display: grid;
        gap: 0.2rem;
        margin: 0;
        padding: 0;
        list-style: none;
    }
    .gs-fato {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.5rem;
        font-size: 0.85rem;
    }
    /* Checkbox + nome: o alvo de clique acompanha o título da legenda. */
    .gs-fato-escolha {
        display: flex;
        flex: 1;
        align-items: center;
        gap: 0.5rem;
        cursor: pointer;
    }
    .gs-fato-nome {
        font-weight: 600;
    }
    .gs-fato-sigla,
    .gs-fato-codigo {
        font-size: 0.75rem;
        color: var(--sys-muted);
    }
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
