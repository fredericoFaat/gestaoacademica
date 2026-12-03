<script lang="ts">
    /**
     * Seleção de eventos pela matriz agenda × evento — lista de presença e
     * diário de instrução.
     *
     * Substitui o antigo calendário do mês + modal do dia: o dia é o da matriz
     * (campo **Dia**), os eventos do dia vêm de `lista_presenca_eventos` (com as
     * regras de quem pode selecionar) e o card só **marca/desmarca** o evento já
     * criado na Programação — não cria, edita nem exclui. A cor das unidades, a
     * numeração da instrução e os docentes vêm de `programacao_matriz`; sem essa
     * leitura (agenda fora do escopo de leitura do usuário) o card cai no que o
     * evento traz e a seleção continua igual.
     *
     * A regra de seleção é do formulário (`podeSelecionar`/`aoAlternar`): a lista
     * confere curso e janela do tempo limite da agenda, o diário a designação com papel de
     * docente. Os eventos escolhidos ficam em “Eventos selecionados”, mesmo os de
     * outro dia.
     *
     * O desenho é o da Programação (`Painel de Programação.png`): a faixa com a
     * modalidade herdada e o dia escolhido (`FaixaMatriz`), o filtro "Filtrar na
     * programação…" e a semana do dia, um dia embaixo do outro e recolhível
     * (`GradeSemana`), com o card compacto de seleção no lugar do card de edição.
     * Os totais da semana sobem por `resumo` para os indicadores da barra
     * (`BarraProgramacao`), que fica no formulário.
     */
    import type { Snippet } from 'svelte';
    import { untrack } from 'svelte';
    import { operationApi } from '../../lib/api';
    import { chaveDoDia, isoDoDia, semanaDoDia } from '../../lib/calendario';
    import { dataCurta, hojeInputData } from '../../lib/datas';
    import type { ConfigApp } from '../../lib/mount';
    import type { Agenda, HorarioModalidade, ListaPresencaEventoMoodle } from '../../lib/types';
    import CampoFiltro from './CampoFiltro.svelte';
    import CartaoMatriz from './CartaoMatriz.svelte';
    import FaixaMatriz from './FaixaMatriz.svelte';
    import GradeSemana from './GradeSemana.svelte';
    import { filtrarLinhas, resumoDasLinhas, type ResumoEventos } from './matriz';
    import type { DiaGrade, EventoMatriz, LinhaMatriz, MatrizProgramacao, SlotMatriz } from './tipos';

    let {
        config,
        id,
        agendaids,
        agendas,
        modalidades,
        diario = false,
        dia = $bindable(hojeInputData()),
        versao = 0,
        selecionados,
        podeSelecionar,
        aoAlternar,
        aoErro = () => {},
        descricao,
        selos,
        avisoEvento,
        children,
        selecaoAbaixo = false,
        selecaoConteudo,
        mostrarSelecionados = true,
        ocultarFaixa = false,
        selecaoDias = false,
        diasMarcados = $bindable([]),
        diasBloqueados = [],
        motivoDiaBloqueado = '',
        resumo = $bindable({ eventos: 0, avulsos: 0, unidades: 0 }),
    }: {
        config: ConfigApp;
        id: string;
        /** Agendas escolhidas no formulário: as linhas da matriz. */
        agendaids: number[];
        agendas: Agenda[];
        modalidades: HorarioModalidade[];
        /** Diário de instrução: exige também o papel de docente no curso. */
        diario?: boolean;
        /** Dia da matriz em `aaaa-mm-dd` (hoje por padrão). */
        dia?: string;
        /** Muda depois de gravar: relê os eventos (contagem de listas, etc.). */
        versao?: number;
        selecionados: ListaPresencaEventoMoodle[];
        podeSelecionar: (evento: ListaPresencaEventoMoodle) => boolean;
        aoAlternar: (evento: ListaPresencaEventoMoodle) => void | Promise<void>;
        aoErro?: (mensagem: string) => void;
        descricao?: string;
        /** Selos do card (quantas listas, sem designação...). */
        selos?: Snippet<[ListaPresencaEventoMoodle, boolean]>;
        /**
         * Aviso abaixo do card (fora dele, que é interativo): o diário de rotina e o
         * diário de aprendizagem mostram o botão "Montar plano" da Programação.
         */
        avisoEvento?: Snippet<[ListaPresencaEventoMoodle]>;
        /** Conteúdo ao fim do bloco da matriz (opções do formulário). */
        children?: Snippet;
        /**
         * Move o card **Eventos selecionados** para baixo da matriz, junto do
         * conteúdo de `selecaoConteudo` (lista de presença e diário).
         */
        selecaoAbaixo?: boolean;
        /** Conteúdo dentro do card unificado, depois da lista de eventos. */
        selecaoConteudo?: Snippet;
        /**
         * Mostra o card de eventos selecionados. A lista de presença o exibe no
         * modal "Abrir lista de presença" e o esconde aqui.
         */
        mostrarSelecionados?: boolean;
        /** Esconde a faixa "Modalidade de horário (herdada da agenda) · Dia escolhido". */
        ocultarFaixa?: boolean;
        /**
         * Diário de rotina: marca **dias** (a caixa de cada dia da semana) em vez de
         * eventos — os cards ficam só para leitura e `diasMarcados` guarda os dias.
         */
        selecaoDias?: boolean;
        /** Dias marcados (`aaaa-mm-dd`) no modo `selecaoDias`. */
        diasMarcados?: string[];
        /** Dias que não podem ser marcados no modo `selecaoDias`, com o motivo. */
        diasBloqueados?: string[];
        motivoDiaBloqueado?: string;
        /** Totais da semana (já com o filtro), para os indicadores da barra. */
        resumo?: ResumoEventos;
    } = $props();

    // Texto do filtro "Filtrar na programação…": recorta os eventos de cada dia.
    let filtro = $state('');

    // Eventos da **semana** do dia (segunda a domingo): uma leitura só dá a
    // contagem de cada dia no seletor e a matriz do dia escolhido.
    let eventosDaSemana = $state<ListaPresencaEventoMoodle[]>([]);
    let semana = $derived(semanaDoDia(dia));
    // Chave da semana: trocar o dia dentro da mesma semana não relê os eventos.
    let chaveSemana = $derived(semana.join(','));
    // Eventos por dia (`aaaa-mm-dd`) e os do dia escolhido, que a matriz desenha.
    let eventosPorDia = $derived.by(() => {
        const mapa = new Map<string, ListaPresencaEventoMoodle[]>();
        for (const evento of eventosDaSemana) {
            const data = isoDoEvento(evento);
            mapa.set(data, [...(mapa.get(data) ?? []), evento]);
        }
        return mapa;
    });
    let carregando = $state(false);
    let erro = $state('');
    let requisicao = 0;
    // Leitura complementar da Programação, pelo id do evento.
    let infoMatriz = $state(new Map<number, EventoMatriz>());
    let requisicaoInfo = 0;

    // Índices por id: a matriz consulta agenda e modalidade por evento.
    let agendaPorId = $derived(new Map(agendas.map((agenda) => [agenda.id, agenda])));
    let modalidadePorId = $derived(new Map(modalidades.map((modalidade) => [modalidade.id, modalidade])));
    let idsSelecionados = $derived(new Set(selecionados.map((evento) => evento.id)));
    // Da semana inteira: a vista da semana desenha cards de qualquer dia.
    let eventoPorId = $derived(new Map(eventosDaSemana.map((evento) => [evento.id, evento])));

    function modalidadeDaAgenda(agendaid: number): number {
        return Number(agendaPorId.get(agendaid)?.modalidadeid ?? 0);
    }
    /** Modalidades distintas (ids &gt; 0) de um conjunto de agendas. */
    function modalidadesDe(ids: number[]): number[] {
        return [...new Set(ids.map(modalidadeDaAgenda).filter((item) => item > 0))].sort((a, b) => a - b);
    }
    let nomesModalidades = $derived(modalidadesDe(agendaids)
        .map((item) => modalidadePorId.get(item)?.title ?? `#${item}`));
    // Leitura de cores/numeração: só as modalidades das agendas com evento, no dia
    // escolhido ou, na vista da semana, em cada dia da semana que tem evento.
    let pedidosInfo = $derived(semana
        .map((data) => ({
            data,
            modalidadeids: modalidadesDe((eventosPorDia.get(data) ?? []).map((evento) => evento.agendaid)),
        }))
        .filter((pedido) => pedido.modalidadeids.length > 0));

    /** Tempos das modalidades das agendas escolhidas (e das que só aparecem nos eventos). */
    function slotsDe(doDia: ListaPresencaEventoMoodle[]): SlotMatriz[] {
        const mapa = new Map<string, Omit<SlotMatriz, 'id'>>();
        for (const modalidadeid of modalidadesDe([...agendaids, ...doDia.map((evento) => evento.agendaid)])) {
            for (const slot of modalidadePorId.get(modalidadeid)?.eventos ?? []) {
                const chave = `${slot.starttime}-${slot.endtime}`;
                if (!mapa.has(chave)) {
                    mapa.set(chave, { name: slot.name, starttime: slot.starttime, endtime: slot.endtime });
                }
            }
        }
        return [...mapa.values()]
            .sort((a, b) => a.starttime.localeCompare(b.starttime)
                || a.endtime.localeCompare(b.endtime)
                || a.name.localeCompare(b.name))
            .map((slot, indice) => ({ id: indice, ...slot }));
    }

    /** Evento da lista no formato do card, com a leitura da Programação. */
    function paraEventoMatriz(evento: ListaPresencaEventoMoodle): EventoMatriz {
        const info = infoMatriz.get(evento.id);
        return {
            id: evento.id,
            name: evento.name,
            starttime: evento.starttime,
            endtime: evento.endtime,
            unidades: evento.unidades ?? [],
            docentes: info?.docentes ?? [],
            subturmas: evento.subturmas ?? info?.subturmas ?? [],
            projetonome: info?.projetonome ?? '',
            unidadesinfo: info?.unidadesinfo ?? (evento.unidadeids ?? []).map((unidadeid, indice) => ({
                id: unidadeid, nome: evento.unidades?.[indice] ?? '', cor: '',
            })),
            ordem: info?.ordem ?? 0,
            total: info?.total ?? 0,
            reprogramacoes: evento.reprogramacoes ?? info?.reprogramacoes ?? [],
        };
    }

    // Uma linha por agenda escolhida — inclusive no dia sem evento, para a
    // matriz manter as agendas à vista; cada evento cai na coluna do seu
    // horário numa consulta só, e o que não casa vai para “Fora da modalidade”.
    /** Linhas de um dia: uma por agenda escolhida, cada evento na coluna do seu horário. */
    function linhasDe(doDiaTodo: ListaPresencaEventoMoodle[], slots: SlotMatriz[]): LinhaMatriz[] {
        const porAgenda = new Map<number, ListaPresencaEventoMoodle[]>(
            agendaids.map((agendaid) => [agendaid, []]));
        for (const evento of doDiaTodo) {
            const lista = porAgenda.get(evento.agendaid) ?? [];
            lista.push(evento);
            porAgenda.set(evento.agendaid, lista);
        }
        const coluna = new Map(slots.map((slot, indice) => [`${slot.starttime}-${slot.endtime}`, indice]));
        const resultado: LinhaMatriz[] = [];
        for (const [agendaid, doDia] of porAgenda) {
            const agenda = agendaPorId.get(agendaid);
            const celulas = slots.map((slot) => ({ slot: slot.id, eventos: [] as EventoMatriz[] }));
            const avulsos: EventoMatriz[] = [];
            for (const evento of doDia) {
                const indice = coluna.get(`${evento.starttime}-${evento.endtime}`);
                (indice === undefined ? avulsos : celulas[indice].eventos).push(paraEventoMatriz(evento));
            }
            resultado.push({
                agendaid,
                agendanome: agenda?.title || agenda?.name || doDia[0]?.agendanome || `Agenda ${agendaid}`,
                cursoid: Number(agenda?.cursoid ?? 0),
                cursonome: agenda?.cursonome ?? '',
                celulas,
                avulsos,
            });
        }
        return resultado.sort((a, b) => a.agendanome.localeCompare(b.agendanome));
    }

    // Vista da semana: os sete dias montados como na matriz da
    // Programação, cada um com os seus tempos e linhas.
    let diasDaSemana = $derived<DiaGrade[]>(semana.map((data) => {
        const doDia = eventosPorDia.get(data) ?? [];
        const slotsDoDia = slotsDe(doDia);
        return { data, slots: slotsDoDia, linhas: filtrarLinhas(linhasDe(doDia, slotsDoDia), filtro) };
    }));

    $effect(() => {
        resumo = resumoDasLinhas(diasDaSemana.flatMap((item) => item.linhas));
    });

    /** Data de calendário do evento (o dia da programação, não o instante). */
    function diaDoEvento(evento: ListaPresencaEventoMoodle): number {
        return evento.datacalendario ? chaveDoDia(evento.datacalendario) : evento.data;
    }

    /** Data de calendário (`aaaa-mm-dd`) do evento, no fuso do site. */
    function isoDoEvento(evento: ListaPresencaEventoMoodle): string {
        return evento.datacalendario ?? isoDoDia(new Date(evento.data * 1000));
    }

    /** Eventos da semana nas agendas escolhidas, com as regras de seleção do usuário. */
    // Semana e agendas da última leitura: a releitura da mesma semana (gravação ou
    // atualização periódica) é silenciosa, sem trocar a matriz pelo "Carregando".
    let chaveLida = '';

    async function carregarEventos(datas: string[], ids: number[]): Promise<void> {
        const pedido = ++requisicao;
        erro = '';
        const inicio = datas.length === 7 ? chaveDoDia(datas[0]) : 0;
        if (ids.length === 0 || inicio <= 0) {
            eventosDaSemana = [];
            carregando = false;
            chaveLida = '';
            return;
        }
        const chave = `${datas.join(',')}|${ids.join(',')}`;
        carregando = chave !== chaveLida;
        chaveLida = chave;
        const r = await operationApi<{ eventos: ListaPresencaEventoMoodle[] }>(
            config.apiUrl, config.sesskey, 'lista_presenca_eventos', {
                agendaids: ids, inicio, fim: chaveDoDia(datas[6]) + 86399,
                inicioData: datas[0], fimData: datas[6], diario,
            },
        );
        if (pedido !== requisicao) return;
        carregando = false;
        if (!r.ok) {
            erro = r.error;
            eventosDaSemana = [];
            return;
        }
        eventosDaSemana = r.eventos;
    }

    /** Lê a matriz da Programação dos dias (por modalidade) para enriquecer os cards. */
    async function carregarInfo(pedidos: { data: string; modalidadeids: number[] }[], ids: number[]): Promise<void> {
        const pedido = ++requisicaoInfo;
        if (pedidos.length === 0) {
            infoMatriz = new Map();
            return;
        }
        const respostas = await Promise.all(pedidos.flatMap(({ data, modalidadeids }) =>
            modalidadeids.map((modalidadeid) =>
                operationApi<MatrizProgramacao>(config.apiUrl, config.sesskey, 'programacao_matriz',
                    { modalidadeid, data, agendaids: ids }))));
        if (pedido !== requisicaoInfo) return;
        const mapa = new Map<number, EventoMatriz>();
        for (const resposta of respostas) {
            if (!resposta.ok) continue;
            for (const linha of resposta.linhas ?? []) {
                for (const evento of [...linha.celulas.flatMap((celula) => celula.eventos), ...linha.avulsos]) {
                    mapa.set(evento.id, evento);
                }
            }
        }
        infoMatriz = mapa;
    }

    $effect(() => {
        // Semana, agendas ou gravação nova: relê os eventos da semana. Trocar o
        // dia dentro da mesma semana só refiltra (`eventos`), sem nova leitura.
        const datas = chaveSemana === '' ? [] : chaveSemana.split(',');
        const ids = agendaids.join(',');
        versao;
        untrack(() => void carregarEventos(datas, ids === '' ? [] : ids.split(',').map(Number)));
    });

    $effect(() => {
        // Eventos carregados: relê cores/numeração das modalidades deles. A chave
        // evita reler quando a lista de pedidos é recriada com o mesmo conteúdo.
        const chave = JSON.stringify(pedidosInfo);
        const ids = [...agendaids];
        untrack(() => void carregarInfo(JSON.parse(chave), ids));
    });

    async function alternar(evento: ListaPresencaEventoMoodle, campo?: HTMLInputElement): Promise<void> {
        try {
            await aoAlternar(evento);
        } catch (falha) {
            aoErro(falha instanceof Error ? falha.message : String(falha));
        }
        // Seleção recusada (regra do formulário): devolve o checkbox ao estado real.
        if (campo) campo.checked = idsSelecionados.has(evento.id);
    }
</script>

<!-- O mesmo desenho da Programação: faixa da modalidade, filtro e a semana. -->
<div class="gs-matriz-selecao" {id}>
    {#if descricao}
        <p class="sys-muted gs-matriz-selecao-descricao">{descricao}</p>
    {/if}
    {#if !ocultarFaixa}
        <FaixaMatriz modalidades={nomesModalidades} {dia} />
    {/if}
    <GradeSemana bind:dia dias={diasDaSemana} {carregando} {erro}
        aviso={agendaids.length === 0 ? 'Selecione ao menos uma agenda para ver a matriz.' : ''}
        marcavel={selecaoDias} recolhidos bind:marcados={diasMarcados} motivoMarca="no diário"
        bloqueados={diasBloqueados} motivoBloqueio={motivoDiaBloqueado}>
        {#snippet ferramentas()}
            <CampoFiltro bind:valor={filtro} />
        {/snippet}
        {#snippet card(_linha: LinhaMatriz, eventoMatriz: EventoMatriz)}
            {@render cartaoSelecao(eventoMatriz)}
        {/snippet}
    </GradeSemana>

    {#if mostrarSelecionados && !selecaoAbaixo && selecionados.length > 0}
        <fieldset class="gs-selecionados">
            <legend>Eventos selecionados</legend>
            {@render listaSelecionados()}
        </fieldset>
    {/if}
    {@render children?.()}
</div>

{#if mostrarSelecionados && selecaoAbaixo && selecionados.length > 0}
    <fieldset class="gs-selecionados gs-acesso-bloco gs-selecao-unificada">
        <legend>Eventos selecionados</legend>
        {@render listaSelecionados()}
        {@render selecaoConteudo?.()}
    </fieldset>
{/if}

{#snippet listaSelecionados()}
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
                    onclick={() => void alternar(evento)}>
                    Remover<span class="sr-only"> {evento.name}</span>
                </button>
            </li>
        {/each}
    </ul>
{/snippet}

{#snippet selosDoEvento(evento: ListaPresencaEventoMoodle, marcado: boolean)}
    {@render selos?.(evento, marcado)}
{/snippet}

<!-- Card da lista de presença/diário: só marca ou desmarca o evento já criado. -->
{#snippet cartaoSelecao(eventoMatriz: EventoMatriz)}
    {@const evento = eventoPorId.get(eventoMatriz.id)}
    {#if evento && selecaoDias}
        <!-- Seleção por dia: o card só mostra o evento (sem caixa) e o aviso do
             formulário fica abaixo dele (o card é um botão, sem conteúdo interativo). -->
        <div class="gs-matriz-selecao-evento">
            <CartaoMatriz evento={eventoMatriz} compacto
                titulo={`${evento.name} · ${evento.starttime}–${evento.endtime}`} />
            {@render avisoEvento?.(evento)}
        </div>
    {:else if evento}
        {@const marcado = idsSelecionados.has(evento.id)}
        <!-- O aviso do formulário (ex.: o botão "Montar plano" do diário) fica abaixo do
             card, como na Programação: o card tem a caixa de marcação. -->
        <div class="gs-matriz-selecao-pilha">
        <CartaoMatriz evento={eventoMatriz} compacto
            titulo={`${evento.name} · ${evento.starttime}–${evento.endtime}`}
            selecao={{
                marcado,
                bloqueado: !marcado && !podeSelecionar(evento),
                rotulo: `${marcado ? 'Remover' : 'Selecionar'} ${evento.name} das ${evento.starttime} às ${evento.endtime}`,
                aoAlternar: (campo) => void alternar(evento, campo),
            }}>
            {#snippet selos()}
                {@render selosDoEvento(evento, marcado)}
            {/snippet}
        </CartaoMatriz>
        {@render avisoEvento?.(evento)}
        </div>
    {/if}
{/snippet}

<style>
    .gs-matriz-selecao {
        display: grid;
        grid-template-columns: minmax(0, 1fr);
        gap: 0.75rem;
        min-width: 0;
    }
    .gs-matriz-selecao > :global(*) {
        min-width: 0;
    }
    .gs-matriz-selecao-descricao {
        margin: 0;
    }
    /* Seleção por dia (diário de rotina): card e aviso na mesma moldura. */
    /* Card de seleção com o aviso abaixo, sem moldura própria. */
    .gs-matriz-selecao-pilha {
        display: grid;
        gap: 0.3rem;
        min-width: 0;
    }
    .gs-matriz-selecao-evento {
        display: grid;
        gap: 0.3rem;
        padding: 0.3rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-superficie);
    }
</style>
