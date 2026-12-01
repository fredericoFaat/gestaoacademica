<script lang="ts">
    /**
     * Tabela da matriz agenda × evento: uma linha por agenda e uma coluna por
     * tempo da modalidade de horário, mais “Fora da modalidade” quando alguma
     * linha tem evento com horário sem tempo cadastrado.
     *
     * Desenho do `Painel de Programação.png`: a coluna da agenda traz as subturmas
     * dos eventos em selo, o Título da agenda e a contagem (que filtra a matriz
     * pela agenda); o cabeçalho de cada tempo leva o nome e o horário. A coluna
     * **Intervalo** do modelo (pausa entre tempos) saiu a pedido: não recriar.
     *
     * É a mesma grade na Programação (card que edita) e na lista de presença
     * (card que seleciona): quem monta passa o card pelo snippet `card`.
     */
    import type { Snippet } from 'svelte';
    import { Table } from 'flowbite-svelte';
    import Selo from '../../lib/ui/Selo.svelte';
    import { subturmasDaLinha, textoResumoLinha } from './matriz';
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

    // Tom do selo da subturma: o mesmo nome tem sempre a mesma cor nas linhas.
    const TONS = ['info', 'sucesso', 'aviso', 'neutro'] as const;
    function tomDaSubturma(nome: string): (typeof TONS)[number] {
        let soma = 0;
        for (const letra of nome) soma = (soma * 31 + letra.charCodeAt(0)) % 997;
        return TONS[soma % TONS.length];
    }

    function eventosDoSlot(linha: LinhaMatriz, slotid: number): EventoMatriz[] {
        return linha.celulas.find((celula) => celula.slot === slotid)?.eventos ?? [];
    }
</script>

<div class="gs-matriz-rolagem">
    <Table hoverable={false} striped={false} border={false}
        class="sys-tabela gs-matriz-tabela" aria-label={rotulo}>
        <thead>
            <tr>
                <th scope="col" class="gs-matriz-th-agenda">Agenda</th>
                {#each slots as slot (slot.id)}
                    <th scope="col" class="gs-matriz-th-tempo">
                        <strong>{slot.name}</strong>
                        <span>{slot.starttime} – {slot.endtime}</span>
                    </th>
                {/each}
                {#if temAvulsos}
                    <th scope="col" class="gs-matriz-th-tempo">
                        <strong>Fora da modalidade</strong>
                        <span>horário sem tempo cadastrado</span>
                    </th>
                {/if}
            </tr>
        </thead>
        <tbody>
            {#each visiveis as linha (linha.agendaid)}
                {@const subturmas = subturmasDaLinha(linha)}
                <tr class:gs-matriz-linha-filtrada={agendaFiltrada === linha.agendaid}>
                    <th scope="row" class="gs-matriz-agenda">
                        {#if subturmas.length > 0}
                            <span class="gs-matriz-subturmas">
                                {#each subturmas as nome (nome)}
                                    <Selo tom={tomDaSubturma(nome)} tamanho="sm">{nome}</Selo>
                                {/each}
                            </span>
                        {/if}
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
                    {#each slots as slot (slot.id)}
                        <td>
                            <div class="gs-matriz-celula">
                                {#each eventosDoSlot(linha, slot.id) as evento (evento.id)}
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
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
    }
    /* A tabela é o componente `Table` do Flowbite: a classe extra chega ao
       elemento dele, então o seletor precisa ser global (§6). */
    :global(.gs-matriz-tabela) {
        min-width: 48rem;
        margin: 0;
    }
    :global(.gs-matriz-tabela th),
    :global(.gs-matriz-tabela td) {
        vertical-align: top;
        padding: 0.45rem 0.5rem;
        border-bottom: 1px solid var(--color-base-300);
    }
    :global(.gs-matriz-tabela td + td),
    :global(.gs-matriz-tabela th + td),
    :global(.gs-matriz-tabela th + th) {
        border-left: 1px solid var(--color-base-300);
    }
    :global(.gs-matriz-tabela thead th) {
        background: var(--sys-fundo-subtil);
        color: var(--sys-texto);
        font-size: 0.78rem;
        text-transform: none;
    }
    .gs-matriz-th-agenda {
        vertical-align: middle !important;
        min-width: 11rem;
        text-align: left;
    }
    .gs-matriz-th-tempo {
        text-align: center;
        min-width: 8.5rem;
    }
    .gs-matriz-th-tempo strong,
    .gs-matriz-th-tempo span {
        display: block;
        white-space: nowrap;
    }
    .gs-matriz-th-tempo span {
        font-weight: 400;
        color: var(--sys-muted);
    }
    .gs-matriz-agenda {
        display: grid;
        gap: 0.15rem;
        text-align: left;
        background: var(--sys-superficie);
    }
    .gs-matriz-subturmas {
        display: flex;
        flex-wrap: wrap;
        gap: 0.25rem;
        margin-bottom: 0.15rem;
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
