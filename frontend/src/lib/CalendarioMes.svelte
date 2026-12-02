<script lang="ts">
    import { Table, TableBodyRow } from 'flowbite-svelte';
    import Selo from './ui/Selo.svelte';
    import type { Snippet } from 'svelte';
    import { DIAS_SEMANA, chave, type Celula } from './calendario';

    /**
     * Grade do mês compartilhada pela programação e pela lista de presença.
     *
     * As duas telas montavam o mesmo calendário à mão (cabeçalho, navegação,
     * tabela e botão do dia). A estrutura e o visual ficam aqui; cada tela diz
     * quais dias estão marcados, o nome acessível de cada dia e o que desenhar
     * dentro do botão (as marcas de evento).
     */
    let {
        titulo,
        rotulo,
        celulas,
        aoAnterior,
        aoSeguinte,
        aoDia,
        rotuloDia,
        selecionado = undefined,
        ferramentas = undefined,
        contagem = undefined,
        destaque = undefined,
    }: {
        titulo: string;
        rotulo: string;
        celulas: (Celula | null)[];
        aoAnterior: () => void;
        aoSeguinte: () => void;
        aoDia: (data: number) => void;
        rotuloDia: (celula: Celula) => string;
        /** Dias marcados: quando existe, o dia vira alternável (`aria-pressed`). */
        selecionado?: (data: number) => boolean;
        /** Controles extras à esquerda da navegação (ex.: filtro de agenda). */
        ferramentas?: Snippet;
        /** Quantidade de eventos do dia: o calendário desenha o badge do daisyUI. */
        contagem?: (data: number) => number;
        /**
         * Quantos eventos do dia já estão registrados (o cronograma de aprendizagem):
         * com valor &gt; 0 o dia ganha o anel verde e o selo "✓N".
         */
        destaque?: (data: number) => number;
    } = $props();

    // Hoje é marcado na grade (contorno amarelo) e no nome acessível do dia: sem
    // isso o usuário tinha de procurar a data no cabeçalho do mês para se orientar.
    const hoje = chave(new Date());
</script>

<div class="gs-calendario-cabecalho">
    <span class="sys-label">{titulo}</span>
    <div class="gs-calendario-navegacao">
        {#if ferramentas}
            {@render ferramentas()}
        {/if}
        <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" aria-label="Mês anterior"
            onclick={aoAnterior}>Anterior</button>
        <span class="gs-calendario-mes" aria-live="polite">{rotulo}</span>
        <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" aria-label="Próximo mês"
            onclick={aoSeguinte}>Próximo</button>
    </div>
</div>

<Table hoverable={true} striped={true} border={false} class="gs-calendario" aria-label={`Calendário de ${rotulo}`}>
    <thead>
        <tr>
            {#each DIAS_SEMANA as diaSemana (diaSemana)}
                <th scope="col">{diaSemana}</th>
            {/each}
        </tr>
    </thead>
    <tbody>
        {#each Array(celulas.length / 7) as _, linha (linha)}
            <TableBodyRow>
                {#each celulas.slice(linha * 7, linha * 7 + 7) as celula, coluna (coluna)}
                    <td>
                        {#if celula}
                            {@const marcado = selecionado ? selecionado(celula.data) : false}
                            {@const registrados = destaque ? destaque(celula.data) : 0}
                            <button type="button" class="gs-dia"
                                class:gs-dia-selecionado={marcado}
                                class:gs-dia-destaque={registrados > 0}
                                class:gs-dia-hoje={celula.data === hoje}
                                aria-pressed={selecionado ? marcado : undefined}
                                aria-current={celula.data === hoje ? 'date' : undefined}
                                aria-label={`${rotuloDia(celula)}${celula.data === hoje ? ', hoje' : ''}${registrados > 0 ? `, ${registrados} no plano` : ''}`}
                                onclick={() => aoDia(celula.data)}>
                                {celula.dia}
                                {#if celula.data === hoje}
                                    <span class="gs-dia-hoje-rotulo">hoje</span>
                                {/if}
                                {#if contagem}
                                    {@const total = contagem(celula.data)}
                                    {#if total > 0}
                                        <Selo tom="neutro" tamanho="sm" classe="gs-dia-badge" oculto>{total}</Selo>
                                    {/if}
                                {/if}
                                {#if registrados > 0}
                                    <Selo tom="sucesso" tamanho="sm" classe="gs-dia-badge-destaque" oculto>✓{registrados}</Selo>
                                {/if}
                            </button>
                        {/if}
                    </td>
                {/each}
            </TableBodyRow>
        {/each}
    </tbody>
</Table>

<style>
    .gs-calendario-cabecalho {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.5rem;
        margin-top: 0.4rem;
    }
    .gs-calendario-navegacao {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.5rem;
    }
    .gs-calendario-mes {
        font-weight: 600;
        text-transform: capitalize;
    }
    :global(.gs-calendario) {
        width: 100%;
        border-collapse: collapse;
        table-layout: fixed;
    }
    :global(.gs-calendario) th {
        padding: 0.35rem 0.2rem;
        font-size: 0.75rem;
        color: var(--sys-muted);
        text-align: center;
    }
    :global(.gs-calendario) td {
        padding: 0.15rem;
    }
    /* Número e contagem na mesma linha: o badge fica colado ao dia. */
    .gs-dia {
        position: relative;
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: center;
        gap: 0.15rem;
        width: 100%;
        min-height: 2.4rem;
        padding: 0.1rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-superficie);
        color: var(--sys-texto);
        cursor: pointer;
    }
    .gs-dia:hover {
        border-color: var(--color-primary);
    }
    .gs-dia-selecionado {
        background: var(--color-primary);
        border-color: var(--color-primary);
        color: var(--color-primary-content);
        font-weight: 600;
    }
    /* Contagem de eventos: selo do kit ao lado do número do dia. O `:global`
       alcança a classe repassada ao Selo pela prop `classe` (o elemento é do
       componente filho, fora do escopo dos estilos daqui). */
    .gs-dia :global(.gs-dia-badge) {
        /* Fonte do selo vem do tema (`.sys-etiqueta`); a altura acompanha o texto. */
        min-height: 1.05rem;
        min-width: 1.05rem;
        padding: 0 0.25rem;
        background: var(--sys-dark);
        border-color: var(--sys-dark);
        /* Branco vindo do token de conteúdo sobre a cor primária (§6): mesmo
           tom da faixa escura, sem hex solto no componente. */
        color: var(--color-primary-content);
    }
    .gs-dia-selecionado :global(.gs-dia-badge) {
        background: var(--color-primary-content);
        border-color: var(--color-primary-content);
        color: var(--color-primary);
    }
    /* Dia com eventos já registrados (cronograma de aprendizagem): anel verde e o
       selo "✓N" ao lado da contagem. */
    .gs-dia-destaque {
        border-color: var(--color-success);
        box-shadow: inset 0 0 0 2px var(--color-success);
    }
    .gs-dia :global(.gs-dia-badge-destaque) {
        min-height: 1.05rem;
        padding: 0 0.25rem;
        background: var(--color-success);
        border-color: var(--color-success);
        color: var(--color-primary-content);
    }
    /* Dia atual: anel e fundo do acento, mais o rótulo “hoje” abaixo do número.
       O anel continua visível quando o dia está marcado, para o usuário não
       perder a referência do mês atual. */
    .gs-dia-hoje {
        border-color: var(--sys-acento);
        box-shadow: inset 0 0 0 2px var(--sys-acento);
        background: color-mix(in srgb, var(--sys-acento) 16%, var(--sys-superficie));
        font-weight: 700;
    }
    .gs-dia-hoje-rotulo {
        flex-basis: 100%;
        font-size: 0.6rem;
        font-weight: 650;
        line-height: 1;
        text-transform: uppercase;
        letter-spacing: 0.02em;
        color: var(--sys-brand);
    }
    /* Hoje marcado: mantém o fundo do dia selecionado e o anel do acento. */
    .gs-dia-selecionado.gs-dia-hoje {
        background: var(--color-primary);
        box-shadow: inset 0 0 0 2px var(--sys-acento);
    }
    .gs-dia-selecionado .gs-dia-hoje-rotulo {
        color: var(--color-primary-content);
    }
</style>
