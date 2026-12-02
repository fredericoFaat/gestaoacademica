<script lang="ts">
    import { dataCurta } from '../../lib/datas';
    import ReprogramacaoEvento from '../../lib/ReprogramacaoEvento.svelte';
    import type { Opcao } from '../../lib/types';
    import Selo from '../../lib/ui/Selo.svelte';
    import AvisoSemPlano from './AvisoSemPlano.svelte';
    import { eventoPertenceAAgenda } from './gravacao';
    import type { DiaRascunho, EventoRascunho, SobreposicaoEvento } from './tipos';

    interface Props {
        aberto: boolean;
        dia: DiaRascunho | null;
        agendaids: number[];
        resumo: string;
        /** Cronograma de aprendizagem de cada evento gravado do dia, pelo id (`planomotivo` da matriz). */
        planomotivos: Map<number, string>;
        unidades: Opcao[];
        nomesProjetos: Map<number, string>;
        nomesSubturmas: Map<number, string>;
        nomeAgenda: (agendaid: number) => string;
        conflitos: (evento: EventoRascunho, data: number, ignorar: number | null) => SobreposicaoEvento[];
        podeCriarEventos: boolean;
        aoFechar: () => void;
        aoEditar: (indice: number) => void;
        aoExcluir: (alvo: { dia: number; indice: number; nome: string }) => void;
        aoExcluirVarios: (indices: number[]) => void;
        aoCriarEventos: () => void;
        aoNovoEvento: () => void;
    }

    let {
        aberto,
        dia,
        agendaids,
        resumo,
        planomotivos,
        unidades,
        nomesProjetos,
        nomesSubturmas,
        nomeAgenda,
        conflitos,
        podeCriarEventos,
        aoFechar,
        aoEditar,
        aoExcluir,
        aoExcluirVarios,
        aoCriarEventos,
        aoNovoEvento,
    }: Props = $props();

    let dialogo: HTMLDialogElement;
    let selecionados = $state<number[]>([]);

    // A seleção é por índice da lista atual: trocar o dia, excluir um evento ou
    // reabrir o modal recomeça a seleção (os índices passariam a apontar para
    // outro evento).
    $effect(() => {
        void dia;
        void aberto;
        selecionados = [];
    });

    let todosSelecionados = $derived(
        !!dia && dia.eventos.length > 0 && selecionados.length === dia.eventos.length,
    );

    // O rascunho é a união das agendas selecionadas. Cada card mostra a agenda
    // com os eventos que valem para ela; evento sem origem (criado no rascunho)
    // vale para todas, e o evento de mais de uma agenda aparece em cada uma com
    // a indicação das outras.
    let gruposPorAgenda = $derived.by(() => {
        if (!dia) {
            return [];
        }
        const eventos = dia.eventos.map((evento, indice) => ({ evento, indice }));
        const ids = [...new Set([
            ...agendaids,
            ...eventos.flatMap(({ evento }) => evento.agendas ?? []),
        ])];
        if (ids.length === 0) {
            return [{ agendaid: 0, nome: 'Agenda', eventos }];
        }
        return ids
            .map((agendaid) => ({
                agendaid,
                nome: agendaid > 0 ? nomeAgenda(agendaid) : 'Agenda',
                eventos: eventos.filter(({ evento }) => eventoPertenceAAgenda(evento, agendaid)),
            }))
            .filter((grupo) => grupo.eventos.length > 0);
    });

    /**
     * Motivo do evento fora do cronograma de aprendizagem, pelo id gravado do evento.
     *
     * O rascunho pode trazer evento ainda não salvo (sem id e sem plano possível)
     * e o mesmo evento em mais de uma agenda: basta um id conhecido na matriz do
     * dia. Só a unidade sem plano nenhum bloqueia o diário, então é o único motivo
     * que o detalhe do dia repete.
     */
    function motivoPlano(evento: EventoRascunho): string {
        for (const id of evento.ids ?? (evento.id ? [evento.id] : [])) {
            if (planomotivos.get(id) === 'unidade') {
                return 'unidade';
            }
        }
        return '';
    }

    function alternarSelecionado(indice: number): void {
        selecionados = selecionados.includes(indice)
            ? selecionados.filter((item) => item !== indice)
            : [...selecionados, indice];
    }

    function alternarTodos(): void {
        if (!dia) {
            return;
        }
        selecionados = todosSelecionados ? [] : dia.eventos.map((_, indice) => indice);
    }

    // O modal é dirigido pelo estado (`diaAberto`): abrir/fechar é reagir ao
    // `aberto`, como o restante da tela, e não um `showModal()` chamado de fora.
    $effect(() => {
        if (!dialogo) {
            return;
        }
        if (aberto && !dialogo.open) {
            dialogo.showModal();
        } else if (!aberto && dialogo.open) {
            dialogo.close();
        }
    });
</script>

<dialog bind:this={dialogo} class="sys-caixa-dialogo gs-modal-largo" aria-labelledby="gs-dia-titulo"
    oncancel={(evento) => { evento.preventDefault(); aoFechar(); }}>
    <div class="sys-painel-cabecalho">
        <div class="sys-faixa-escura">
            <h2 id="gs-dia-titulo">
                {dia ? dataCurta(dia.data) : 'Dia'}
            </h2>
            {#if resumo}
                <span class="sys-muted gs-dia-resumo">{resumo}</span>
            {/if}
        </div>
        <button type="button" class="sys-botao sys-botao-fantasma sys-botao-sm" onclick={aoFechar}>Fechar</button>
    </div>
    <div class="sys-cartao-corpo sys-dialogo-corpo">

        {#if dia && dia.eventos.length === 0}
            <p class="sys-vazio">Nenhum evento da programação neste dia.</p>
        {:else if dia}
            <div class="gs-eventos-selecao">
                <label class="gs-selecao-todos">
                    <input type="checkbox" checked={todosSelecionados} onchange={alternarTodos} />
                    Selecionar todos
                </label>
                {#if selecionados.length > 0}
                    <button type="button" class="gs-selecao-limpar" onclick={() => (selecionados = [])}>
                        Limpar
                    </button>
                {/if}
            </div>
            <div class="gs-agendas-dia">
                {#each gruposPorAgenda as grupo (grupo.agendaid)}
                    <section class="gs-agenda-dia" aria-labelledby={`gs-agenda-dia-${grupo.agendaid}`}>
                        <header class="gs-agenda-dia-cabecalho">
                            <h3 id={`gs-agenda-dia-${grupo.agendaid}`}>{grupo.nome}</h3>
                            <span class="sys-muted">{grupo.eventos.length} evento(s)</span>
                        </header>
                        <ul class="gs-eventos-dia" aria-label={`Eventos da agenda ${grupo.nome}`}>
                            {#each grupo.eventos as { evento, indice } (indice)}
                                {@const choques = conflitos(evento, dia.data, indice)}
                                <li class="gs-evento-dia">
                                    <input class="gs-evento-check" type="checkbox"
                                        checked={selecionados.includes(indice)}
                                        aria-label={`Selecionar o evento ${evento.name} na agenda ${grupo.nome}`}
                                        onchange={() => alternarSelecionado(indice)} />
                                    <div class="gs-evento-dia-info">
                                        <strong>{evento.name}</strong>
                                        <span class="sys-muted">{evento.starttime}–{evento.endtime}</span>
                                        <span class="gs-evento-unidades">
                                            {evento.unidadeids.length > 0
                                                ? evento.unidadeids.map((id) => unidades.find((u) => u.id === id)?.nome ?? `#${id}`).join(', ')
                                                : 'Sem unidade didática'}
                                        </span>
                                        {#if (evento.docentes ?? []).length > 0}
                                            <span class="gs-evento-unidades">
                                                Docentes: {(evento.docentes ?? []).join(', ')}
                                            </span>
                                        {/if}
                                        <ReprogramacaoEvento reprogramacoes={evento.reprogramacoes} bloco />
                                        {#if motivoPlano(evento) === 'unidade'}
                                            <span class="gs-evento-unidades">
                                                <AvisoSemPlano unidadeid={evento.unidadeids[0] ?? 0}
                                                    motivo="unidade"
                                                    eventoids={evento.ids ?? (evento.id ? [evento.id] : [])} />
                                            </span>
                                        {/if}
                                        {#if (evento.agendas ?? []).length > 1}
                                            <span class="gs-evento-unidades">
                                                Também em: {(evento.agendas ?? [])
                                                    .filter((id) => id !== grupo.agendaid)
                                                    .map(nomeAgenda)
                                                    .join(' · ')}
                                            </span>
                                        {/if}
                                        {#if evento.projetoid > 0}
                                            <span class="gs-evento-unidades">
                                                {nomesProjetos.get(evento.projetoid) ?? 'Projeto pedagógico'} ·
                                                {evento.subturmaids.length > 0
                                                    ? `subturmas: ${evento.subturmaids.map((id) => nomesSubturmas.get(id) ?? `#${id}`).join(', ')}`
                                                    : 'sem subturma mantida'}
                                            </span>
                                        {/if}
                                        {#if choques.length > 0}
                                            <span class="gs-evento-conflito-linha">
                                                <Selo tom="aviso" tamanho="sm">Sobreposição</Selo>
                                                {choques.map((conflito) =>
                                                    `${dataCurta(conflito.data)} · ${conflito.inicio}–${conflito.fim} · ${conflito.nome} · ${conflito.agendas}`
                                                ).join(' | ')}
                                            </span>
                                        {/if}
                                    </div>
                                    <div class="gs-evento-dia-acoes">
                                        <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                            onclick={() => aoEditar(indice)}>
                                            Editar<span class="sr-only"> {evento.name} na agenda {grupo.nome}</span>
                                        </button>
                                        <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-xs"
                                            onclick={() => aoExcluir({ dia: dia.data, indice, nome: evento.name })}>
                                            Excluir<span class="sr-only"> {evento.name} na agenda {grupo.nome}</span>
                                        </button>
                                    </div>
                                </li>
                            {/each}
                        </ul>
                    </section>
                {/each}
            </div>
        {/if}

        <div class="sys-dialogo-rodape">
            <button type="button" class="sys-botao sys-botao-perigo" disabled={selecionados.length === 0}
                onclick={() => {
                    const indices = [...selecionados];
                    selecionados = [];
                    aoExcluirVarios(indices);
                }}>
                Excluir selecionados ({selecionados.length})
            </button>
            <button type="button" class="sys-botao sys-botao-contorno" disabled={!podeCriarEventos}
                onclick={aoCriarEventos}>
                Criar os eventos da modalidade neste dia
            </button>
            <button type="button" class="sys-botao sys-botao-primario" onclick={aoNovoEvento}>
                Novo evento
            </button>
        </div>
    </div>
</dialog>

<style>
    /* Resumo do dia na faixa do modal (mesma contagem do título da matriz). */
    .gs-dia-resumo {
        font-size: 0.8rem;
    }
    .gs-eventos-selecao {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.75rem;
        font-size: 0.85rem;
    }
    .gs-selecao-todos {
        display: flex;
        align-items: center;
        gap: 0.35rem;
    }
    .gs-selecao-limpar {
        padding: 0;
        border: 0;
        background: none;
        color: var(--sys-brand);
        font: inherit;
        font-size: 0.8rem;
        cursor: pointer;
        text-decoration: underline;
    }
    .gs-evento-check {
        margin-top: 0.2rem;
    }
    .gs-agendas-dia {
        display: grid;
        gap: 0.75rem;
    }
    .gs-agenda-dia {
        overflow: hidden;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-fundo-subtil);
    }
    .gs-agenda-dia-cabecalho {
        display: flex;
        flex-wrap: wrap;
        align-items: baseline;
        justify-content: space-between;
        gap: 0.5rem;
        padding: 0.55rem 0.75rem;
        border-bottom: 1px solid var(--color-base-300);
    }
    .gs-agenda-dia-cabecalho h3 {
        margin: 0;
        font-size: 0.9rem;
        color: var(--sys-texto);
    }
    .gs-agenda-dia .gs-eventos-dia {
        padding: 0.65rem;
    }
    .gs-eventos-dia {
        list-style: none;
        margin: 0;
        padding: 0;
        display: grid;
        gap: 0.5rem;
    }
    .gs-evento-dia {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.5rem;
        padding: 0.5rem 0.6rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-superficie);
    }
    .gs-evento-dia-info {
        display: grid;
        gap: 0.15rem;
        grid-template-columns: auto auto;
        align-items: baseline;
        column-gap: 0.6rem;
    }
    .gs-evento-unidades {
        grid-column: 1 / -1;
        font-size: 0.85rem;
        color: var(--sys-muted);
    }
    .gs-evento-conflito-linha {
        grid-column: 1 / -1;
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.35rem;
        font-size: 0.82rem;
    }
    .gs-evento-dia-acoes {
        display: flex;
        flex-wrap: wrap;
        gap: 0.35rem;
    }
</style>
