<script lang="ts">
    import { Table, TableBodyRow } from 'flowbite-svelte';
    import Selo from '../../lib/ui/Selo.svelte';
    /**
     * Relatório de diários de instrução (AGENTS.md §1).
     *
     * Só a lista: filtros, KPIs, gráficos e o detalhe continuam no
     * `RelatoriosPainel`. O diário não tem nome — o código é o título e a linha
     * não repete o mesmo valor. Os estudantes e os fatos observados aparecem no
     * detalhe, que é a mesma camada do registro (lista de presença/aviso). A
     * seleção de linhas existe para exportar o CSV do que foi marcado. O desenho
     * é o mesmo das demais modalidades: as classes `gs-lista-*` do tema.
     */
    import { SEM_DATA, dataHora as data } from '../../lib/datas';
    import Paginacao from '../../lib/Paginacao.svelte';
    import { paginaEfetiva, paginar, totalPaginas } from '../../lib/paginar';
    import { diasEntre, nomeEtapa, percentualConcluido, rotuloDias } from '../comum';
    import type { ResumoDiario } from '../tipos';

    let {
        diarios,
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
        diarios: ResumoDiario[];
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
        /** Etapas do usuário por registro: Analisar e Arquivar aparecem só onde há tarefa. */
        tarefas?: Record<number, { analise: boolean; analisada: boolean; arquivo: boolean; arquivada: boolean }>;
        aoAnalisar?: ((id: number, evento: MouseEvent) => void) | null;
        aoArquivar?: ((id: number, evento: MouseEvent) => void) | null;
        /** Só com `manage`: abre a confirmação da exclusão das linhas marcadas. */
        aoExcluirSelecionadas?: (() => void) | null;
        excluindo?: boolean;
    } = $props();

    // Cinco diários por página, como nas listas de Cadastrados (§6). O filtro do
    // Relatório recalcula a lista no pai; quando os ids mudam, a página volta à
    // primeira (a marcação e a abertura do detalhe não mexem na lista).
    let pagina = $state(1);
    let assinaturaAnterior = '';
    $effect(() => {
        const assinatura = diarios.map((item) => item.id).join(',');
        if (assinatura !== assinaturaAnterior) {
            assinaturaAnterior = assinatura;
            pagina = 1;
        }
    });

    let total = $derived(totalPaginas(diarios));
    let atual = $derived(paginaEfetiva(pagina, total));
    let visiveis = $derived(paginar(diarios, atual));
    let todasMarcadas = $derived(
        visiveis.length > 0 && visiveis.every((item) => selecionadas.includes(item.id)),
    );
</script>

{#if diarios.length}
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
{#if !diarios.length}
    <p class="sys-vazio">{textoVazio}</p>
{:else}
    <div class="gs-lista-tabela">
        <Table hoverable={true} striped={true} border={false} class="sys-tabela">
            <thead>
                <tr>
                    <th scope="col"><span class="gs-oculto">Selecionar</span></th>
                    <th scope="col">Diário de instrução</th>
                    <th scope="col">Criado em</th>
                    <th scope="col" class="gs-numero">Eventos</th>
                    <th scope="col" class="gs-numero">Discentes</th>
                    <th scope="col">Progresso do fluxo</th>
                    <th scope="col">Tempo na etapa</th>
                    <th scope="col">Situação</th>
                    <th scope="col"><span class="gs-oculto">Ações</span></th>
                </tr>
            </thead>
            <tbody>
                {#each visiveis as diario (diario.id)}
                    <TableBodyRow class={abertaId === diario.id ? 'gs-linha-ativa' : ''}>
                        <td>
                            <input type="checkbox" class="sys-caixa-selecao"
                                aria-label={`Selecionar ${diario.name}`}
                                checked={selecionadas.includes(diario.id)}
                                onchange={() => aoAlternar(diario.id)} />
                        </td>
                        <td>
                            <strong class="gs-lista-nome">{diario.name}</strong>
                            <div class="gs-lista-meta">
                                <!-- O Título é o rótulo do diário; o código só aparece quando difere dele. -->
                                {#if diario.name !== diario.title}
                                    <span>{diario.title}</span>
                                {/if}
                                <Selo tom="neutro" tamanho="sm">{diario.tipo}</Selo>
                                {#if diario.curso}<span>{diario.curso}</span>{/if}
                                {#if diario.ementas}<span>{diario.ementas} ementa(s)</span>{/if}
                                {#if diario.metodologias}
                                    <span>{diario.metodologias} metodologia(s)</span>
                                {/if}
                            </div>
                            {#if diario.minhaetapa === 'analise'}
                                <Selo tom="aviso">Sua análise</Selo>
                            {:else if diario.minhaetapa === 'arquivamento'}
                                <Selo tom="aviso">Seu arquivo</Selo>
                            {/if}
                        </td>
                        <td>{data(diario.timecreated)}</td>
                        <td class="gs-numero">{diario.eventos}</td>
                        <td class="gs-numero">{diario.estudantes}</td>
                        <td>
                            <div class="gs-lista-progresso">
                                <div class="gs-lista-progresso-topo">
                                    <span>{nomeEtapa(diario.etapaatual)}</span>
                                    <span>{percentualConcluido(diario)}%</span>
                                </div>
                                <span class="gs-lista-barra" aria-hidden="true">
                                    <span class="gs-lista-barra-preenchida"
                                        style:width={`${percentualConcluido(diario)}%`}></span>
                                </span>
                                <span class="gs-lista-meta">
                                    {diario.etapasconcluidas} de {diario.etapastotal} etapas concluídas
                                    {#if diario.etapaatual}
                                        · com {diario.etapaatual.usuario || `Usuário #${diario.etapaatual.userid}`}
                                    {/if}
                                </span>
                            </div>
                        </td>
                        <td>
                            {#if diario.arquivada || diario.etapaatual === null}
                                <span class="sys-muted">{SEM_DATA}</span>
                            {:else}
                                {rotuloDias(diasEntre(diario.etapaemt, Math.floor(Date.now() / 1000)))}
                            {/if}
                        </td>
                        <td>
                            <Selo tom={diario.arquivada ? 'sucesso' : 'info'}>
                                {diario.arquivada ? 'Arquivado' : 'Em andamento'}
                            </Selo>
                        </td>
                        <td class="gs-lista-acoes-celula">
                            <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                aria-haspopup="dialog"
                                onclick={(evento) => aoDetalhar(diario.id, evento)}>
                                Detalhes<span class="gs-oculto"> {diario.name}</span>
                            </button>
                            {#if aoAnalisar && tarefas[diario.id]?.analise}
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                    aria-haspopup="dialog"
                                    onclick={(evento) => aoAnalisar?.(diario.id, evento)}>
                                    {tarefas[diario.id]?.analisada ? 'Ver análise' : 'Analisar'}<span class="gs-oculto"> {diario.name}</span>
                                </button>
                            {/if}
                            {#if aoArquivar && tarefas[diario.id]?.arquivo}
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                    aria-haspopup="dialog"
                                    onclick={(evento) => aoArquivar?.(diario.id, evento)}>
                                    {tarefas[diario.id]?.arquivada ? 'Ver arquivo' : 'Arquivar'}<span class="gs-oculto"> {diario.name}</span>
                                </button>
                            {/if}
                        </td>
                    </TableBodyRow>
                {/each}
            </tbody>
        </Table>
    </div>
    <Paginacao pagina={atual} paginas={total} rotulo="diários de instrução cadastrados"
        aoMudar={(nova) => (pagina = nova)} />
{/if}
