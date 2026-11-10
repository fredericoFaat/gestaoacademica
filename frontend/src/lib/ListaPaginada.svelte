<script lang="ts" generics="T extends { id: number }">
    /**
     * Casca das listas de cadastrados paginadas (§6/§16).
     *
     * As listas `Lista*.svelte` repetiam o mesmo bloco: `selecionados`, `pagina`,
     * `paginas`, `paginaMostrada`, `visiveis`, o `SelecaoLote`, os estados de
     * carregando/vazio, a `Table` e a barra `Paginacao`. A casca é uma só e a
     * tela passa as colunas (`cabecalho`) e a linha (`linha`); a seleção em lote
     * continua no pai pelo `bind:selecionados`, para o `SelecaoCaixa` da linha
     * escrever na mesma lista.
     */
    import { Table } from 'flowbite-svelte';
    import type { Snippet } from 'svelte';
    import type { ConfigApp } from '../lib/mount';
    import Paginacao from '../lib/Paginacao.svelte';
    import SelecaoLote from '../lib/SelecaoLote.svelte';
    import { paginar, totalPaginas } from '../lib/paginar';

    let {
        config,
        entidade,
        ariaLabel,
        rotulo,
        carregando,
        total,
        itens,
        vazio,
        colspan,
        chave = null,
        selecionados = $bindable<number[]>([]),
        cabecalho,
        linha,
        filtroVazio = 'Nenhum registro encontrado com os filtros.',
        aoErro,
        aoSucesso,
    }: {
        config: ConfigApp;
        /** Entidade do CSV: com ela a barra de exclusão em lote aparece. */
        entidade?: string;
        /** Nome acessível da tabela ("Cadastrados: Metodologia didática"). */
        ariaLabel: string;
        /** Nome da lista no texto da paginação ("metodologias didáticas"). */
        rotulo: string;
        carregando: boolean;
        /** Registros sem filtro: distingue lista vazia de filtro sem resultado. */
        total: number;
        /** Registros depois do filtro da tela. */
        itens: T[];
        /** Mensagem da lista sem nenhum cadastro. */
        vazio: string;
        /** Colunas da tabela, para o texto da linha sem resultado. */
        colspan: number;
        /** Trocar este valor volta à primeira página e limpa a seleção. */
        chave?: unknown;
        selecionados?: number[];
        cabecalho: Snippet;
        linha: Snippet<[T]>;
        filtroVazio?: string;
        aoErro: (mensagem: string) => void;
        aoSucesso: (mensagem: string) => void;
    } = $props();

    let pagina = $state(1);
    let paginas = $derived(totalPaginas(itens));
    let paginaMostrada = $derived(Math.min(pagina, paginas));
    let visiveis = $derived(paginar(itens, pagina));

    // Trocar de etapa ou salvar/excluir recomeça a lista e limpa a marcação.
    $effect(() => {
        void chave;
        pagina = 1;
        selecionados = [];
    });
</script>

{#if entidade}
    <SelecaoLote {config} {entidade} itens={visiveis} bind:selecionados {aoErro} {aoSucesso} />
{/if}

<div aria-busy={carregando}>
    {#if carregando}
        <p class="sys-muted" role="status">Carregando…</p>
    {:else if total === 0}
        <p class="sys-vazio">{vazio}</p>
    {:else}
        <div class="gs-lista-tabela">
            <Table hoverable={true} striped={true} border={false}
                class="sys-tabela gs-cadastrados-tabela" aria-label={ariaLabel}>
                <thead>
                    {@render cabecalho()}
                </thead>
                <tbody>
                    {#if visiveis.length === 0}
                        <tr>
                            <td colspan={colspan} class="sys-muted gs-filtro-vazio">{filtroVazio}</td>
                        </tr>
                    {/if}
                    {#each visiveis as item (item.id)}
                        {@render linha(item)}
                    {/each}
                </tbody>
            </Table>
        </div>
        <Paginacao pagina={paginaMostrada} paginas={paginas} {rotulo}
            aoMudar={(nova) => (pagina = nova)} />
    {/if}
</div>

<style>
    /* A linha do filtro sem resultado, dentro da tabela. */
    .gs-filtro-vazio {
        padding: 0.75rem 0.5rem;
    }
</style>
