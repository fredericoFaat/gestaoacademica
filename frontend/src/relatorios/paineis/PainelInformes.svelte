<script lang="ts">
    import { Table, TableBodyRow } from 'flowbite-svelte';
    import { PaperClipOutline } from 'flowbite-svelte-icons';
    import Selo from '../../lib/ui/Selo.svelte';
    /**
     * Relatório de informes (AGENTS.md §1).
     *
     * Só a lista: filtros, KPIs e o detalhe continuam no `RelatoriosPainel`. O
     * botão **Detalhes** é de leitura e aparece para quem vê o relatório — a
     * autorização fina fica no serviço (`informe_detalhar`). A seleção de linhas
     * existe para exportar o CSV do que foi marcado e é controlada pelo pai. O
     * desenho é o mesmo das demais modalidades: as classes `gs-lista-*` do tema.
     */
    import { SEM_DATA, dataHora as data } from '../../lib/datas';
    import Paginacao from '../../lib/Paginacao.svelte';
    import { paginaEfetiva, paginar, totalPaginas } from '../../lib/paginar';
    import { diasEntre, nomeEtapa, percentualConcluido, rotuloDias } from '../comum';
    import type { ResumoInforme } from '../tipos';

    let {
        informes,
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
        informes: ResumoInforme[];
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

    // Cinco informes por página, como nas listas de Cadastrados e na lista de
    // avisos (§6). O filtro do Relatório recalcula a lista no pai; quando os ids
    // mudam, a página volta à primeira (a marcação e o detalhe não mexem nela).
    let pagina = $state(1);
    let assinaturaAnterior = '';
    $effect(() => {
        const assinatura = informes.map((item) => item.id).join(',');
        if (assinatura !== assinaturaAnterior) {
            assinaturaAnterior = assinatura;
            pagina = 1;
        }
    });

    let total = $derived(totalPaginas(informes));
    let atual = $derived(paginaEfetiva(pagina, total));
    let visiveis = $derived(paginar(informes, atual));
    let todasMarcadas = $derived(
        visiveis.length > 0 && visiveis.every((item) => selecionadas.includes(item.id)),
    );
</script>

{#if informes.length}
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
{#if !informes.length}
    <p class="sys-vazio">{textoVazio}</p>
{:else}
    <div class="gs-lista-tabela">
        <Table hoverable={true} striped={true} border={false} class="sys-tabela">
            <thead>
                <tr>
                    <th scope="col"><span class="gs-oculto">Selecionar</span></th>
                    <th scope="col">Formulário</th>
                    <th scope="col">Recebido em</th>
                    <th scope="col">Progresso do fluxo</th>
                    <th scope="col" class="gs-numero">Check-list</th>
                    <th scope="col" class="gs-numero">Reenvios</th>
                    <th scope="col">Tempo na etapa</th>
                    <th scope="col">Situação</th>
                    <th scope="col" class="gs-numero">Pareceres</th>
                    <th scope="col" class="gs-numero">Anexo</th>
                    <th scope="col"><span class="gs-oculto">Ações</span></th>
                </tr>
            </thead>
            <tbody>
                {#each visiveis as informe (informe.id)}
                    <TableBodyRow class={abertaId === informe.id ? 'gs-linha-ativa' : ''}>
                        <td>
                            <input type="checkbox" class="sys-caixa-selecao"
                                aria-label={`Selecionar ${informe.name}`}
                                checked={selecionadas.includes(informe.id)}
                                onchange={() => aoAlternar(informe.id)} />
                        </td>
                        <td>
                            <strong class="gs-lista-nome">{informe.name}</strong>
                            <div class="gs-lista-meta">
                                <Selo tom="neutro" tamanho="sm">{informe.tipo}</Selo>
                                {#if informe.modalidade}
                                    <span>Modalidade de formulário: {informe.modalidade}</span>
                                {/if}
                                {#if informe.checklistmodalidade}
                                    <span>Check-list: {informe.checklistmodalidade}</span>
                                {/if}
                                {#if informe.natureza === 'enquete'}
                                    <!-- Formulário do tipo Enquete: vai a vários destinatários. -->
                                    <Selo tom="info" tamanho="sm">Enquete</Selo>
                                    <span>{informe.respondidos ?? 0} de {informe.destinatarios ?? 0} responderam</span>
                                {:else if (informe.campos ?? []).length > 0}
                                    <span>{(informe.campos ?? []).length} campo(s)</span>
                                {/if}
                            </div>
                            {#if informe.minhaetapa === 'analise'}
                                <Selo tom="aviso">Sua análise</Selo>
                            {:else if informe.minhaetapa === 'arquivamento'}
                                <Selo tom="aviso">Seu arquivo</Selo>
                            {/if}
                        </td>
                        <td>{data(informe.timecreated)}</td>
                        <td>
                            <div class="gs-lista-progresso">
                                <div class="gs-lista-progresso-topo">
                                    <span>{nomeEtapa(informe.etapaatual)}</span>
                                    <span>{percentualConcluido(informe)}%</span>
                                </div>
                                <span class="gs-lista-barra" aria-hidden="true">
                                    <span class="gs-lista-barra-preenchida"
                                        style:width={`${percentualConcluido(informe)}%`}></span>
                                </span>
                                <span class="gs-lista-meta">
                                    {informe.etapasconcluidas} de {informe.etapastotal} etapas concluídas
                                    {#if informe.etapaatual}
                                        · com {informe.etapaatual.usuario || `Usuário #${informe.etapaatual.userid}`}
                                    {/if}
                                </span>
                            </div>
                        </td>
                        <td class="gs-numero">
                            {#if (informe.checklist ?? []).length > 0}
                                {(informe.checklist ?? []).filter((item) => item.cumprido).length} de {(informe.checklist ?? []).length}
                            {:else}
                                <span class="sys-muted">{SEM_DATA}</span>
                            {/if}
                        </td>
                        <td class="gs-numero">
                            {#if (informe.informacoes ?? 0) > 0}
                                <Selo tom="info" tamanho="sm">Reenviado</Selo>
                                {informe.informacoes}
                            {:else}
                                <span class="sys-muted">{SEM_DATA}</span>
                            {/if}
                        </td>
                        <td>
                            {#if informe.arquivada || informe.etapaatual === null}
                                <span class="sys-muted">{SEM_DATA}</span>
                            {:else}
                                {rotuloDias(diasEntre(informe.etapaemt, Math.floor(Date.now() / 1000)))}
                            {/if}
                        </td>
                        <td>
                            <Selo tom={informe.arquivada ? 'sucesso' : 'info'}>
                                {informe.arquivada ? 'Arquivado' : 'Em andamento'}
                            </Selo>
                        </td>
                        <td class="gs-numero">{(informe.pareceres ?? []).length}</td>
                        <td class="gs-numero">
                            {#if informe.arquivo}
                                <span class="gs-anexo-selo" title={informe.arquivo.nome}>
                                    <PaperClipOutline />
                                    <span class="gs-oculto">Com anexo</span>
                                </span>
                            {:else}
                                <span class="sys-muted">{SEM_DATA}</span>
                            {/if}
                        </td>
                        <td class="gs-lista-acoes-celula">
                            <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                aria-haspopup="dialog"
                                onclick={(evento) => aoDetalhar(informe.id, evento)}>
                                Detalhes<span class="gs-oculto"> {informe.name}</span>
                            </button>
                            {#if aoAnalisar && tarefas[informe.id]?.analise}
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                    aria-haspopup="dialog"
                                    onclick={(evento) => aoAnalisar?.(informe.id, evento)}>
                                    {tarefas[informe.id]?.analisada ? 'Ver análise' : 'Analisar'}<span class="gs-oculto"> {informe.name}</span>
                                </button>
                            {/if}
                            {#if aoArquivar && tarefas[informe.id]?.arquivo}
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                    aria-haspopup="dialog"
                                    onclick={(evento) => aoArquivar?.(informe.id, evento)}>
                                    {tarefas[informe.id]?.arquivada ? 'Ver arquivo' : 'Arquivar'}<span class="gs-oculto"> {informe.name}</span>
                                </button>
                            {/if}
                        </td>
                    </TableBodyRow>
                {/each}
            </tbody>
        </Table>
    </div>
    <Paginacao pagina={atual} paginas={total} rotulo="formulários cadastrados"
        aoMudar={(nova) => (pagina = nova)} />
{/if}

<style>
    /* Selo do anexo: ícone do clipe no mesmo traço do kit, ao lado do título. */
    .gs-anexo-selo {
        display: inline-flex;
        color: var(--sys-brand);
    }

    .gs-anexo-selo :global(svg) {
        width: 1.05rem;
        height: 1.05rem;
        fill: none;
        stroke: currentColor;
        stroke-width: 2;
        stroke-linecap: round;
        stroke-linejoin: round;
    }
</style>
