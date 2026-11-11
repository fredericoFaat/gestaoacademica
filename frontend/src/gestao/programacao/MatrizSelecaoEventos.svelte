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
     */
    import type { Snippet } from 'svelte';
    import { untrack } from 'svelte';
    import { operationApi } from '../../lib/api';
    import { chaveDoDia, isoDoDia, semanaDoDia } from '../../lib/calendario';
    import { dataCurta, hojeInputData } from '../../lib/datas';
    import type { ConfigApp } from '../../lib/mount';
    import type { Agenda, HorarioModalidade, ListaPresencaEventoMoodle } from '../../lib/types';
    import CartaoMatriz from './CartaoMatriz.svelte';
    import MatrizAgendaEvento from './MatrizAgendaEvento.svelte';
    import SeletorSemana from './SeletorSemana.svelte';
    import type { EventoMatriz, LinhaMatriz, MatrizProgramacao, SlotMatriz } from './tipos';

    let {
        config,
        id,
        numero,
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
        children,
    }: {
        config: ConfigApp;
        id: string;
        numero?: number;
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
        descricao: string;
        /** Selos do card (quantas listas, sem designação...). */
        selos?: Snippet<[ListaPresencaEventoMoodle, boolean]>;
        /** Conteúdo ao fim do bloco da matriz (opções do formulário). */
        children?: Snippet;
    } = $props();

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
    let eventos = $derived(eventosPorDia.get(dia) ?? []);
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
    let eventoPorId = $derived(new Map(eventos.map((evento) => [evento.id, evento])));

    function modalidadeDaAgenda(agendaid: number): number {
        return Number(agendaPorId.get(agendaid)?.modalidadeid ?? 0);
    }
    /** Modalidades distintas (ids &gt; 0) de um conjunto de agendas. */
    function modalidadesDe(ids: number[]): number[] {
        return [...new Set(ids.map(modalidadeDaAgenda).filter((item) => item > 0))].sort((a, b) => a - b);
    }
    let nomesModalidades = $derived(modalidadesDe(agendaids)
        .map((item) => modalidadePorId.get(item)?.title ?? `#${item}`));
    // Modalidades das agendas escolhidas (e de alguma agenda que só apareça nos
    // eventos): dão as colunas mesmo no dia sem evento.
    let modalidadesDaMatriz = $derived(modalidadesDe([...agendaids, ...eventos.map((evento) => evento.agendaid)]));
    // Só as das agendas com evento no dia precisam da leitura de cores/numeração.
    let modalidadesDoDia = $derived(modalidadesDe(eventos.map((evento) => evento.agendaid)));

    // Colunas: os tempos das modalidades das agendas, sem repetir o mesmo
    // horário; o id da coluna é a posição.
    let slots = $derived.by(() => {
        const mapa = new Map<string, Omit<SlotMatriz, 'id'>>();
        for (const modalidadeid of modalidadesDaMatriz) {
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
    });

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
    let linhas = $derived.by(() => {
        const porAgenda = new Map<number, ListaPresencaEventoMoodle[]>(
            agendaids.map((agendaid) => [agendaid, []]));
        for (const evento of eventos) {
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
    async function carregarEventos(datas: string[], ids: number[]): Promise<void> {
        const pedido = ++requisicao;
        erro = '';
        const inicio = datas.length === 7 ? chaveDoDia(datas[0]) : 0;
        if (ids.length === 0 || inicio <= 0) {
            eventosDaSemana = [];
            carregando = false;
            return;
        }
        carregando = true;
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

    /** Lê a matriz da Programação do dia (por modalidade) para enriquecer os cards. */
    async function carregarInfo(data: string, ids: number[], modalidadeids: number[]): Promise<void> {
        const pedido = ++requisicaoInfo;
        if (modalidadeids.length === 0) {
            infoMatriz = new Map();
            return;
        }
        const respostas = await Promise.all(modalidadeids.map((modalidadeid) =>
            operationApi<MatrizProgramacao>(config.apiUrl, config.sesskey, 'programacao_matriz',
                { modalidadeid, data, agendaids: ids })));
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
        // Eventos do dia carregados: relê cores/numeração das modalidades deles.
        const data = dia;
        const ids = [...agendaids];
        const modalidadeids = modalidadesDoDia;
        untrack(() => void carregarInfo(data, ids, modalidadeids));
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

<MatrizAgendaEvento {id} {numero} bind:dia modalidades={nomesModalidades} {descricao}
    {slots} {linhas} {carregando} {erro}
    nota={eventos.length === 0
        ? `Nenhum evento da programação das agendas escolhidas em ${dataCurta(chaveDoDia(dia))}.`
        : ''}
    vazio="Selecione ao menos uma agenda para ver a matriz.">
    {#snippet seletor()}
        <!-- Dias da semana: escolher um dia leva a matriz (e a seleção) para ele. -->
        <SeletorSemana bind:dia contagem={(data) => (eventosPorDia.get(data) ?? []).length}
            desabilitado={carregando} />
    {/snippet}
    {#snippet card(_linha: LinhaMatriz, eventoMatriz: EventoMatriz)}
        {@const evento = eventoPorId.get(eventoMatriz.id)}
        {#if evento}
            {@const marcado = idsSelecionados.has(evento.id)}
            <CartaoMatriz evento={eventoMatriz}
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
        {/if}
    {/snippet}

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
                            onclick={() => void alternar(evento)}>
                            Remover<span class="sr-only"> {evento.name}</span>
                        </button>
                    </li>
                {/each}
            </ul>
        </fieldset>
    {/if}
    {@render children?.()}
</MatrizAgendaEvento>

{#snippet selosDoEvento(evento: ListaPresencaEventoMoodle, marcado: boolean)}
    {@render selos?.(evento, marcado)}
{/snippet}
