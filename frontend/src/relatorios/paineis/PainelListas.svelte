<script lang="ts">
    import { Table, TableBodyRow } from 'flowbite-svelte';
    import Selo from '../../lib/ui/Selo.svelte';
    /**
     * Relatório de listas de presença (AGENTS.md §1).
     *
     * Só a lista: filtros, KPIs, gráficos e o detalhe continuam no
     * `RelatoriosPainel`. A lista de presença não tem nome — o código é o
     * título e a linha não repete o mesmo valor. A seleção de linhas existe para
     * exportar o CSV e para o **PDF único** do que foi marcado — um documento
     * com todas as listas e os discentes consolidados (§1) —, e é controlada
     * pelo pai. O desenho é o mesmo das demais modalidades: as classes
     * `gs-lista-*` do tema.
     */
    import { SEM_DATA, dataHora as data } from '../../lib/datas';
    import Paginacao from '../../lib/Paginacao.svelte';
    import { paginaEfetiva, paginar, totalPaginas } from '../../lib/paginar';
    import { diasEntre, nomeEtapa, percentualConcluido, rotuloDias } from '../comum';
    import type { ResumoLista } from '../tipos';

    let {
        listas,
        abertaId,
        textoVazio,
        selecionadas,
        contagemExportacao,
        aoAlternarTodas,
        aoAlternar,
        aoExportar,
        aoImprimir,
        imprimindo,
        aoDetalhar,
    }: {
        listas: ResumoLista[];
        abertaId: number | null;
        textoVazio: string;
        selecionadas: number[];
        /** Quantas linhas o CSV vai levar (seleção ou lista filtrada). */
        contagemExportacao: number;
        /** Recebe os ids da página visível: a seleção em lote marca só o que está à vista. */
        aoAlternarTodas: (ids: number[]) => void;
        aoAlternar: (id: number) => void;
        aoExportar: () => void;
        /** Imprime/PDF as listas marcadas (ou a lista filtrada) num documento único. */
        aoImprimir: () => void;
        /** Buscando os detalhes das listas para a impressão. */
        imprimindo: boolean;
        aoDetalhar: (id: number, evento: MouseEvent) => void;
    } = $props();

    // Cinco listas por página, como nas listas de Cadastrados (§6). O filtro do
    // Relatório recalcula a lista no pai; quando os ids mudam, a página volta à
    // primeira (a marcação e a abertura do detalhe não mexem na lista).
    let pagina = $state(1);
    let assinaturaAnterior = '';
    $effect(() => {
        const assinatura = listas.map((item) => item.id).join(',');
        if (assinatura !== assinaturaAnterior) {
            assinaturaAnterior = assinatura;
            pagina = 1;
        }
    });

    let total = $derived(totalPaginas(listas));
    let atual = $derived(paginaEfetiva(pagina, total));
    let visiveis = $derived(paginar(listas, atual));
    let todasMarcadas = $derived(
        visiveis.length > 0 && visiveis.every((item) => selecionadas.includes(item.id)),
    );
</script>

{#if listas.length}
    <div class="gs-lista-acoes gs-acoes-impressao">
        <div class="gs-lista-acoes-botoes">
            <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm"
                onclick={() => aoAlternarTodas(visiveis.map((item) => item.id))}>
                {todasMarcadas ? 'Limpar seleção' : `Selecionar todas (${visiveis.length})`}
            </button>
            <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" onclick={aoExportar}>
                Exportar CSV ({contagemExportacao})
            </button>
            <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm"
                disabled={imprimindo} onclick={aoImprimir}>
                {imprimindo ? 'Preparando…' : `Imprimir/PDF (${contagemExportacao})`}
            </button>
        </div>
        <p class="sys-muted gs-lista-nota">
            Com linhas marcadas, o PDF sai com as listas incluídas, os discentes
            consolidados e o detalhe de cada lista. Sem seleção, imprime a lista filtrada.
        </p>
    </div>
{/if}
{#if !listas.length}
    <p class="sys-vazio">{textoVazio}</p>
{:else}
    <div class="gs-lista-tabela">
        <Table hoverable={true} striped={true} border={false} class="sys-tabela">
            <thead>
                <tr>
                    <th scope="col"><span class="gs-oculto">Selecionar</span></th>
                    <th scope="col">Lista de presença</th>
                    <th scope="col">Criada em</th>
                    <th scope="col" class="gs-numero">Eventos</th>
                    <th scope="col" class="gs-numero">Discentes</th>
                    <th scope="col">Progresso do fluxo</th>
                    <th scope="col">Tempo na etapa</th>
                    <th scope="col">Situação</th>
                    <th scope="col"><span class="gs-oculto">Ações</span></th>
                </tr>
            </thead>
            <tbody>
                {#each visiveis as lista (lista.id)}
                    <TableBodyRow class={abertaId === lista.id ? 'gs-linha-ativa' : ''}>
                        <td>
                            <input type="checkbox" class="sys-caixa-selecao"
                                aria-label={`Selecionar ${lista.name}`}
                                checked={selecionadas.includes(lista.id)}
                                onchange={() => aoAlternar(lista.id)} />
                        </td>
                        <td>
                            <strong class="gs-lista-nome">{lista.name}</strong>
                            <div class="gs-lista-meta">
                                <!-- O Título é o rótulo da lista; o código só aparece quando difere dele. -->
                                {#if lista.name !== lista.title}
                                    <span>{lista.title}</span>
                                {/if}
                                <Selo tom="neutro" tamanho="sm">{lista.tipo}</Selo>
                                {#if lista.projeto}<span>{lista.projeto}</span>{/if}
                                {#if lista.curso}<span>{lista.curso}</span>{/if}
                                {#if lista.responsavel}
                                    <span>Docente designado: {lista.responsavel}</span>
                                {/if}
                                {#if lista.tempo_limite}
                                    <span>Prazo: {lista.tempo_limite} min</span>
                                {/if}
                            </div>
                            {#if lista.minhaetapa === 'analise'}
                                <Selo tom="aviso">Sua análise</Selo>
                            {:else if lista.minhaetapa === 'arquivamento'}
                                <Selo tom="aviso">Seu arquivo</Selo>
                            {/if}
                        </td>
                        <td>{data(lista.timecreated)}</td>
                        <td class="gs-numero">{lista.eventos}</td>
                        <td class="gs-numero">{lista.estudantes}</td>
                        <td>
                            <div class="gs-lista-progresso">
                                <div class="gs-lista-progresso-topo">
                                    <span>{nomeEtapa(lista.etapaatual)}</span>
                                    <span>{percentualConcluido(lista)}%</span>
                                </div>
                                <span class="gs-lista-barra" aria-hidden="true">
                                    <span class="gs-lista-barra-preenchida"
                                        style:width={`${percentualConcluido(lista)}%`}></span>
                                </span>
                                <span class="gs-lista-meta">
                                    {lista.etapasconcluidas} de {lista.etapastotal} etapas concluídas
                                    {#if lista.etapaatual}
                                        · com {lista.etapaatual.usuario || `Usuário #${lista.etapaatual.userid}`}
                                    {/if}
                                </span>
                            </div>
                        </td>
                        <td>
                            {#if lista.arquivada || lista.etapaatual === null}
                                <span class="sys-muted">{SEM_DATA}</span>
                            {:else}
                                {rotuloDias(diasEntre(lista.etapaemt, Math.floor(Date.now() / 1000)))}
                            {/if}
                        </td>
                        <td>
                            <Selo tom={lista.arquivada ? 'sucesso' : 'info'}>
                                {lista.arquivada ? 'Arquivada' : 'Em andamento'}
                            </Selo>
                        </td>
                        <td class="gs-lista-acoes-celula">
                            <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                aria-haspopup="dialog"
                                onclick={(evento) => aoDetalhar(lista.id, evento)}>
                                Detalhes<span class="gs-oculto"> {lista.name}</span>
                            </button>
                        </td>
                    </TableBodyRow>
                {/each}
            </tbody>
        </Table>
    </div>
    <Paginacao pagina={atual} paginas={total} rotulo="listas de presença cadastradas"
        aoMudar={(nova) => (pagina = nova)} />
{/if}
