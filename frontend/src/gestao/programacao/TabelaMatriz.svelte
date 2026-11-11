<script lang="ts">
    /**
     * Tabela da matriz agenda × evento: uma linha por agenda e uma coluna por
     * tempo da modalidade de horário, mais “Fora da modalidade” quando alguma
     * linha tem evento com horário sem tempo cadastrado.
     *
     * É a mesma grade na Programação (card que edita) e na lista de presença
     * (card que seleciona): quem monta passa o card pelo snippet `card`. A
     * contagem da linha filtra a matriz pela agenda (`agendaFiltrada`).
     */
    import type { Snippet } from 'svelte';
    import { Table } from 'flowbite-svelte';
    import { textoResumoLinha } from './matriz';
    import type { EventoMatriz, LinhaMatriz, SlotMatriz } from './tipos';

    let {
        slots,
        linhas,
        rotulo,
        agendaFiltrada = null,
        aoFiltrar,
        card,
    }: {
        slots: SlotMatriz[];
        linhas: LinhaMatriz[];
        /** Nome acessível da tabela (modalidade e dia). */
        rotulo: string;
        agendaFiltrada?: number | null;
        aoFiltrar: (agendaid: number | null) => void;
        card: Snippet<[LinhaMatriz, EventoMatriz]>;
    } = $props();

    // Filtro por agenda: a matriz mostra só a linha escolhida; sem filtro, todas.
    let visiveis = $derived(agendaFiltrada === null
        ? linhas
        : linhas.filter((linha) => linha.agendaid === agendaFiltrada));
    // Coluna extra: só entra quando alguma linha visível tem evento avulso.
    let temAvulsos = $derived(visiveis.some((linha) => linha.avulsos.length > 0));
</script>

<div class="gs-matriz-rolagem">
    <Table hoverable={true} striped={true} border={false}
        class="sys-tabela gs-matriz-tabela" aria-label={rotulo}>
        <thead>
            <tr>
                <th scope="col">Agenda</th>
                {#each slots as slot (slot.id)}
                    <th scope="col">
                        {slot.name}
                        <span class="sys-muted">{slot.starttime}–{slot.endtime}</span>
                    </th>
                {/each}
                {#if temAvulsos}
                    <th scope="col">
                        Fora da modalidade
                        <span class="sys-muted">horário sem tempo cadastrado</span>
                    </th>
                {/if}
            </tr>
        </thead>
        <tbody>
            {#each visiveis as linha (linha.agendaid)}
                <tr class:gs-matriz-linha-filtrada={agendaFiltrada === linha.agendaid}>
                    <th scope="row" class="gs-matriz-agenda">
                        <strong>{linha.agendanome}</strong>
                        {#if linha.cursonome}
                            <span class="sys-muted">{linha.cursonome}</span>
                        {/if}
                        <button type="button" class="gs-matriz-resumo"
                            class:gs-matriz-resumo-ativo={agendaFiltrada === linha.agendaid}
                            aria-pressed={agendaFiltrada === linha.agendaid}
                            title="Filtrar a matriz por esta agenda"
                            onclick={() => aoFiltrar(agendaFiltrada === linha.agendaid ? null : linha.agendaid)}>
                            {textoResumoLinha(linha)}
                        </button>
                    </th>
                    {#each linha.celulas as celula (celula.slot)}
                        <td>
                            <div class="gs-matriz-celula">
                                {#each celula.eventos as evento (evento.id)}
                                    {@render card(linha, evento)}
                                {/each}
                            </div>
                        </td>
                    {/each}
                    {#if temAvulsos}
                        <td>
                            <div class="gs-matriz-celula">
                                {#each linha.avulsos as evento (evento.id)}
                                    {@render card(linha, evento)}
                                {/each}
                            </div>
                        </td>
                    {/if}
                </tr>
            {/each}
        </tbody>
    </Table>
</div>

<style>
    /* A grade rola na horizontal (uma coluna por tempo da modalidade) e cada
       célula recebe um card por evento do dia. */
    .gs-matriz-rolagem {
        overflow-x: auto;
    }
    /* A tabela é o componente `Table` do Flowbite: a classe extra chega ao
       elemento dele, então o seletor precisa ser global (§6). */
    :global(.gs-matriz-tabela) {
        min-width: 48rem;
    }
    :global(.gs-matriz-tabela th),
    :global(.gs-matriz-tabela td) {
        vertical-align: top;
    }
    .gs-matriz-agenda {
        display: grid;
        gap: 0.15rem;
        text-align: left;
    }
    .gs-matriz-celula {
        display: grid;
        align-content: start;
        gap: 0.35rem;
    }
    /* Contagem da linha (eventos, unidades e avulsos): é o botão que destaca a
       agenda na matriz — texto de apoio do nome, sem moldura de botão. */
    .gs-matriz-resumo {
        padding: 0;
        border: 0;
        background: none;
        color: var(--sys-muted);
        font: inherit;
        font-size: 0.75rem;
        text-align: left;
        cursor: pointer;
        text-decoration: underline dotted;
    }
    .gs-matriz-resumo-ativo {
        color: var(--sys-brand);
        text-decoration: underline;
    }
    .gs-matriz-linha-filtrada {
        background: var(--sys-fundo-subtil);
    }
</style>
