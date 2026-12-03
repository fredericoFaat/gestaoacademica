<script lang="ts">
    import { Table, TableBodyRow } from 'flowbite-svelte';
    /**
     * Relatório de programação (AGENTS.md §1).
     *
     * Só a lista: filtros, KPIs e detalhe continuam no `RelatoriosPainel`, que
     * passa as linhas já filtradas. Sem estado próprio além do que recebe, para
     * a atualização automática do dashboard não depender deste componente. A
     * seleção de linhas existe para exportar o CSV do que foi marcado. O desenho
     * é o do relatório de avisos: as classes `gs-lista-*` do tema, 5 linhas por
     * página e a seleção em lote marcando só a página visível.
     */
    import { SEM_DATA, dataCurta, dataHora as data } from '../../lib/datas';
    import Paginacao from '../../lib/Paginacao.svelte';
    import { paginaEfetiva, paginar, totalPaginas } from '../../lib/paginar';
    import type { ResumoProgramacao } from '../tipos';

    let {
        programacoes,
        abertaId,
        podeGerir,
        textoVazio,
        selecionadas,
        contagemExportacao,
        aoAlternarTodas,
        aoAlternar,
        aoExportar,
        aoDetalhar,
        aoExcluirSelecionadas = null,
        excluindo = false,
    }: {
        programacoes: ResumoProgramacao[];
        abertaId: number | null;
        podeGerir: boolean;
        textoVazio: string;
        selecionadas: number[];
        /** Quantas linhas o CSV vai levar (seleção ou lista filtrada). */
        contagemExportacao: number;
        /** Recebe os ids da página visível: a seleção em lote marca só o que está à vista. */
        aoAlternarTodas: (ids: number[]) => void;
        aoAlternar: (id: number) => void;
        aoExportar: () => void;
        aoDetalhar: (id: number, evento: MouseEvent) => void;
        /** Só com `manage`: abre a confirmação da exclusão das linhas marcadas. */
        aoExcluirSelecionadas?: (() => void) | null;
        excluindo?: boolean;
    } = $props();

    // Cinco programações por página, como nas listas de Cadastrados (§6). Quando
    // o filtro do Relatório muda a lista, a página volta à primeira.
    let pagina = $state(1);
    let assinaturaAnterior = '';
    $effect(() => {
        const assinatura = programacoes.map((item) => item.id).join(',');
        if (assinatura !== assinaturaAnterior) {
            assinaturaAnterior = assinatura;
            pagina = 1;
        }
    });

    let total = $derived(totalPaginas(programacoes));
    let atual = $derived(paginaEfetiva(pagina, total));
    let visiveis = $derived(paginar(programacoes, atual));
    let todasMarcadas = $derived(
        visiveis.length > 0 && visiveis.every((item) => selecionadas.includes(item.id)),
    );
</script>

{#if programacoes.length}
    <div class="gs-lista-acoes gs-acoes-impressao">
        <div class="gs-lista-acoes-botoes">
            <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm"
                onclick={() => aoAlternarTodas(visiveis.map((item) => item.id))}>
                {todasMarcadas ? 'Limpar seleção' : `Selecionar todas (${visiveis.length})`}
            </button>
            <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" onclick={aoExportar}>
                Exportar CSV ({contagemExportacao})
            </button>
            {#if aoExcluirSelecionadas && selecionadas.length > 0}
                <button type="button" class="sys-botao sys-botao-perigo sys-botao-sm" aria-haspopup="dialog"
                    disabled={excluindo} onclick={() => aoExcluirSelecionadas?.()}>
                    {excluindo ? 'Excluindo…' : `Excluir selecionados (${selecionadas.length})`}
                </button>
            {/if}
        </div>
    </div>
{/if}
{#if !programacoes.length}
    <p class="sys-vazio">{textoVazio}</p>
{:else}
    <div class="gs-lista-tabela">
        <Table hoverable={true} striped={true} border={false} class="sys-tabela">
            <thead>
                <tr>
                    <th scope="col"><span class="gs-oculto">Selecionar</span></th>
                    <th scope="col">Programação</th>
                    <th scope="col">Modalidade de horário</th>
                    <th scope="col" class="gs-numero">Dias</th>
                    <th scope="col" class="gs-numero">Eventos</th>
                    <th scope="col" class="gs-numero">Unidades</th>
                    <th scope="col">Período coberto</th>
                    <th scope="col">Criada em</th>
                    <th scope="col"><span class="gs-oculto">Ações</span></th>
                </tr>
            </thead>
            <tbody>
                {#each visiveis as programacao (programacao.id)}
                    <TableBodyRow class={abertaId === programacao.id ? 'gs-linha-ativa' : ''}>
                        <td>
                            <input type="checkbox" class="sys-caixa-selecao"
                                aria-label={`Selecionar ${programacao.agendanome}`}
                                checked={selecionadas.includes(programacao.id)}
                                onchange={() => aoAlternar(programacao.id)} />
                        </td>
                        <td>
                            <strong class="gs-lista-nome">{programacao.agendanome}</strong>
                            {#if programacao.agendacode && programacao.agendacode !== programacao.agendanome}
                                <div class="gs-lista-meta">
                                    <span>{programacao.agendacode}</span>
                                </div>
                            {/if}
                        </td>
                        <td>
                            {programacao.modalidadenome}
                            {#if programacao.modalidadecode && programacao.modalidadecode !== programacao.modalidadenome}
                                <div class="gs-lista-meta">{programacao.modalidadecode}</div>
                            {/if}
                        </td>
                        <td class="gs-numero">{programacao.totaldias}</td>
                        <td class="gs-numero">{programacao.totaleventos}</td>
                        <td class="gs-numero">{programacao.totalunidades}</td>
                        <td>
                            {#if programacao.primeirodia && programacao.ultimodia}
                                {dataCurta(programacao.primeirodia)} a
                                {dataCurta(programacao.ultimodia)}
                            {:else}
                                <span class="sys-muted">{SEM_DATA}</span>
                            {/if}
                        </td>
                        <td>{data(programacao.timecreated)}</td>
                        <td class="gs-lista-acoes-celula">
                            <!-- O detalhe da programação é da gestão, como na seção. -->
                            {#if podeGerir}
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                    aria-haspopup="dialog"
                                    onclick={(evento) => aoDetalhar(programacao.id, evento)}>
                                    Detalhes<span class="gs-oculto"> {programacao.agendanome}</span>
                                </button>
                            {/if}
                        </td>
                    </TableBodyRow>
                {/each}
            </tbody>
        </Table>
    </div>
    <Paginacao pagina={atual} paginas={total} rotulo="programações cadastradas"
        aoMudar={(nova) => (pagina = nova)} />
{/if}
