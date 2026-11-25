<script lang="ts">
    /**
     * Relatório de diários de rotina (§1): só a lista de Cadastrados, no desenho
     * do relatório de diários de instrução (`PainelDiarios`). Os filtros, os
     * indicadores (KPIs, comparação de períodos, gráficos, alertas e gargalos), o
     * Relatório em PDF e o detalhe ficam no `RelatoriosPainel`, que passa as linhas
     * já filtradas. A seleção de linhas é controlada pelo pai (CSV e Excluir
     * selecionados); na linha, Detalhes, Analisar e Arquivar.
     */
    import { Table, TableBodyRow } from 'flowbite-svelte';
    import Selo from '../../lib/ui/Selo.svelte';
    import Paginacao from '../../lib/Paginacao.svelte';
    import { paginaEfetiva, paginar, totalPaginas } from '../../lib/paginar';
    import { SEM_DATA, dataHora } from '../../lib/datas';
    import { diasEntre, nomeEtapa, percentualConcluido, rotuloDias } from '../comum';
    import type { ResumoRotina } from '../tipos';

    type Tarefa = { analise: boolean; analisada: boolean; arquivo: boolean; arquivada: boolean };

    let {
        rotinas,
        abertaId,
        textoVazio,
        selecionadas,
        contagemExportacao,
        aoAlternarTodas,
        aoAlternar,
        aoExportar,
        aoDetalhar,
        tarefas = {},
        aoAnalisar = null,
        aoArquivar = null,
        aoExcluirSelecionadas = null,
        excluindo = false,
    }: {
        rotinas: ResumoRotina[];
        abertaId: number | null;
        textoVazio: string;
        selecionadas: number[];
        /** Quantas linhas o CSV vai levar (seleção ou lista filtrada). */
        contagemExportacao: number;
        /** Recebe os ids da página visível: a seleção em lote marca só o que está à vista. */
        aoAlternarTodas: (ids: number[]) => void;
        aoAlternar: (id: number) => void;
        aoExportar: () => void;
        aoDetalhar: (id: number, evento: MouseEvent) => void;
        /** Etapas do usuário por diário: Analisar e Arquivar aparecem só onde há tarefa. */
        tarefas?: Record<number, Tarefa>;
        aoAnalisar?: ((id: number, evento: MouseEvent) => void) | null;
        aoArquivar?: ((id: number, evento: MouseEvent) => void) | null;
        /** Só com `manage`: abre a confirmação da exclusão das linhas marcadas. */
        aoExcluirSelecionadas?: (() => void) | null;
        excluindo?: boolean;
    } = $props();

    // Cinco diários por página (§6); a página volta à primeira quando o filtro
    // muda a lista.
    let pagina = $state(1);
    let assinaturaAnterior = '';
    $effect(() => {
        const assinatura = rotinas.map((item) => item.id).join(',');
        if (assinatura !== assinaturaAnterior) {
            assinaturaAnterior = assinatura;
            pagina = 1;
        }
    });
    let total = $derived(totalPaginas(rotinas));
    let atual = $derived(paginaEfetiva(pagina, total));
    let visiveis = $derived(paginar(rotinas, atual));
    let todasMarcadas = $derived(visiveis.length > 0 && visiveis.every((item) => selecionadas.includes(item.id)));
    const agora = Math.floor(Date.now() / 1000);
</script>

{#if rotinas.length}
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
{#if !rotinas.length}
    <p class="sys-vazio">{textoVazio}</p>
{:else}
    <div class="gs-lista-tabela">
        <Table hoverable={true} striped={true} border={false}
            class="sys-tabela gs-cadastrados-tabela" aria-label="Relatório de diários de rotina">
            <thead>
                <tr>
                    <th scope="col"><span class="gs-oculto">Selecionar</span></th>
                    <th scope="col">Diário de rotina</th>
                    <th scope="col">Enviado em</th>
                    <th scope="col" class="gs-numero">Registros</th>
                    <th scope="col">Progresso do fluxo</th>
                    <th scope="col">Tempo na etapa</th>
                    <th scope="col">Situação</th>
                    <th scope="col"><span class="gs-oculto">Ações</span></th>
                </tr>
            </thead>
            <tbody>
                {#each visiveis as rotina (rotina.id)}
                    <TableBodyRow class={abertaId === rotina.id ? 'gs-linha-ativa' : ''}>
                        <td>
                            <input type="checkbox" class="sys-caixa-selecao"
                                checked={selecionadas.includes(rotina.id)}
                                aria-label={`Selecionar ${rotina.title || rotina.name}`}
                                onchange={() => aoAlternar(rotina.id)} />
                        </td>
                        <td>
                            <strong>{rotina.title || rotina.name}</strong>
                            <div class="gs-relatorio-meta">
                                <span>{rotina.tipo}</span>
                                <span>{rotina.curso || 'Sem curso'}</span>
                            </div>
                            {#if rotina.minhaetapa === 'analise'}
                                <Selo tom="aviso">Sua análise</Selo>
                            {:else if rotina.minhaetapa === 'arquivamento'}
                                <Selo tom="aviso">Seu arquivo</Selo>
                            {/if}
                        </td>
                        <td>{dataHora(rotina.timecreated)}</td>
                        <td class="gs-numero">{rotina.totalregistros}</td>
                        <td>
                            {percentualConcluido(rotina)}%
                            <div class="sys-muted">
                                {rotina.etapasconcluidas} de {rotina.etapastotal} · {nomeEtapa(rotina.etapaatual)}
                            </div>
                        </td>
                        <td>
                            {rotina.arquivada || !rotina.etapaatual
                                ? SEM_DATA
                                : rotuloDias(diasEntre(rotina.etapaemt ?? rotina.timecreated, agora))}
                        </td>
                        <td>
                            <Selo tom={rotina.arquivada ? 'sucesso' : 'info'}>
                                {rotina.arquivada ? 'Arquivado' : 'Em andamento'}
                            </Selo>
                        </td>
                        <td class="gs-lista-acoes-celula">
                            <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                aria-haspopup="dialog"
                                onclick={(evento) => aoDetalhar(rotina.id, evento)}>
                                Detalhes<span class="gs-oculto"> {rotina.title || rotina.name}</span>
                            </button>
                            {#if aoAnalisar && tarefas[rotina.id]?.analise}
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                    aria-haspopup="dialog"
                                    onclick={(evento) => aoAnalisar?.(rotina.id, evento)}>
                                    {tarefas[rotina.id]?.analisada ? 'Ver análise' : 'Analisar'}<span class="gs-oculto"> {rotina.title || rotina.name}</span>
                                </button>
                            {/if}
                            {#if aoArquivar && tarefas[rotina.id]?.arquivo}
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                    aria-haspopup="dialog"
                                    onclick={(evento) => aoArquivar?.(rotina.id, evento)}>
                                    {tarefas[rotina.id]?.arquivada ? 'Ver arquivo' : 'Arquivar'}<span class="gs-oculto"> {rotina.title || rotina.name}</span>
                                </button>
                            {/if}
                        </td>
                    </TableBodyRow>
                {/each}
            </tbody>
        </Table>
    </div>
    <Paginacao pagina={atual} paginas={total} rotulo="diários de rotina"
        aoMudar={(nova) => (pagina = nova)} />
{/if}
