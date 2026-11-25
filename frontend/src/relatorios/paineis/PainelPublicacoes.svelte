<script lang="ts">
    import { Table, TableBodyRow } from 'flowbite-svelte';
    import Selo from '../../lib/ui/Selo.svelte';
    /**
     * Relatório de avisos (AGENTS.md §1).
     *
     * Só a lista: filtros, KPIs e o detalhe continuam no `RelatoriosPainel`. O
     * título da linha é o tipo do aviso, com o nome da modalidade logo abaixo,
     * como na lista de registros. A seleção de linhas existe para exportar o CSV
     * do que foi marcado e é controlada pelo pai. O desenho é o mesmo das demais
     * modalidades: as classes `gs-lista-*` do tema.
     */
    import { SEM_DATA, dataHora as data } from '../../lib/datas';
    import { rotuloPerfis } from '../../lib/publicacao';
    import Paginacao from '../../lib/Paginacao.svelte';
    import { paginaEfetiva, paginar, totalPaginas } from '../../lib/paginar';
    import { diasEntre, nomeEtapa, percentualConcluido, rotuloDias, textoSemTags } from '../comum';
    import type { ResumoPublicacao } from '../tipos';

    let {
        publicacoes,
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
        publicacoes: ResumoPublicacao[];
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
        /** Etapas do usuário por aviso: Analisar e Arquivar aparecem só onde há tarefa. */
        tarefas?: Record<number, { analise: boolean; analisada: boolean; arquivo: boolean; arquivada: boolean }>;
        aoAnalisar?: ((id: number, evento: MouseEvent) => void) | null;
        aoArquivar?: ((id: number, evento: MouseEvent) => void) | null;
        /** Só com `manage`: abre a confirmação da exclusão das linhas marcadas. */
        aoExcluirSelecionadas?: (() => void) | null;
        excluindo?: boolean;
    } = $props();

    // Cinco avisos por página, como nas listas de Cadastrados (§6). O filtro do
    // Relatório recalcula a lista no pai; quando os ids mudam, a página volta à
    // primeira (a marcação e a abertura do detalhe não mexem na lista).
    let pagina = $state(1);
    let assinaturaAnterior = '';
    $effect(() => {
        const assinatura = publicacoes.map((item) => item.id).join(',');
        if (assinatura !== assinaturaAnterior) {
            assinaturaAnterior = assinatura;
            pagina = 1;
        }
    });

    let total = $derived(totalPaginas(publicacoes));
    let atual = $derived(paginaEfetiva(pagina, total));
    let visiveis = $derived(paginar(publicacoes, atual));
    let todasMarcadas = $derived(
        visiveis.length > 0 && visiveis.every((item) => selecionadas.includes(item.id)),
    );
</script>

{#if publicacoes.length}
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
{#if !publicacoes.length}
    <p class="sys-vazio">{textoVazio}</p>
{:else}
    <div class="gs-lista-tabela">
        <Table hoverable={true} striped={true} border={false} class="sys-tabela">
            <thead>
                <tr>
                    <th scope="col"><span class="gs-oculto">Selecionar</span></th>
                    <th scope="col">Aviso</th>
                    <th scope="col">Criada em</th>
                    <th scope="col">Progresso do fluxo</th>
                    <th scope="col" class="gs-numero">Check-list</th>
                    <th scope="col">Tempo na etapa</th>
                    <th scope="col">Situação</th>
                    <th scope="col" class="gs-numero">Pareceres</th>
                    <th scope="col"><span class="gs-oculto">Ações</span></th>
                </tr>
            </thead>
            <tbody>
                {#each visiveis as publicacao (publicacao.id)}
                    <TableBodyRow class={abertaId === publicacao.id ? 'gs-linha-ativa' : ''}>
                        <td>
                            <input type="checkbox" class="sys-caixa-selecao"
                                aria-label={`Selecionar ${publicacao.name}`}
                                checked={selecionadas.includes(publicacao.id)}
                                onchange={() => aoAlternar(publicacao.id)} />
                        </td>
                        <td>
                            <strong class="gs-lista-nome">{publicacao.tipo || publicacao.name}</strong>
                            <div class="gs-lista-meta">
                                <!-- Título (Aviso_) e tipo são o mesmo valor quando não há
                                     modalidade de fluxo; o cabeçalho já mostra um dos dois. -->
                                {#if publicacao.name !== (publicacao.tipo || '')}
                                    <span>{publicacao.name}</span>
                                {/if}
                                {#if publicacao.modalidade}
                                    <Selo tom="neutro" tamanho="sm">{publicacao.modalidade}</Selo>
                                {/if}
                                <span>{rotuloPerfis(publicacao.perfis)}</span>
                            </div>
                            {#if textoSemTags(publicacao.texto)}
                                <p class="sys-muted gs-lista-meta gs-lista-corte">
                                    {textoSemTags(publicacao.texto)}
                                </p>
                            {/if}
                        </td>
                        <td>{data(publicacao.timecreated)}</td>
                        <td>
                            <div class="gs-lista-progresso">
                                <div class="gs-lista-progresso-topo">
                                    <span>{nomeEtapa(publicacao.etapaatual)}</span>
                                    <span>{percentualConcluido(publicacao)}%</span>
                                </div>
                                <span class="gs-lista-barra" aria-hidden="true">
                                    <span class="gs-lista-barra-preenchida"
                                        style:width={`${percentualConcluido(publicacao)}%`}></span>
                                </span>
                                <span class="gs-lista-meta">
                                    {publicacao.etapasconcluidas} de {publicacao.etapastotal} etapas concluídas
                                    {#if publicacao.etapaatual}
                                        · com {publicacao.etapaatual.usuario
                                            || `Usuário #${publicacao.etapaatual.userid}`}
                                    {/if}
                                </span>
                            </div>
                        </td>
                        <td class="gs-numero">
                            {#if (publicacao.checklist ?? []).length > 0}
                                {(publicacao.checklist ?? []).filter((item) => item.cumprido).length} de {(publicacao.checklist ?? []).length}
                            {:else}
                                <span class="sys-muted">{SEM_DATA}</span>
                            {/if}
                        </td>
                        <td>
                            {#if publicacao.arquivada || publicacao.etapaatual === null}
                                <span class="sys-muted">{SEM_DATA}</span>
                            {:else}
                                {rotuloDias(diasEntre(publicacao.etapaemt,
                                    Math.floor(Date.now() / 1000)))}
                            {/if}
                        </td>
                        <td>
                            <Selo tom={publicacao.arquivada ? 'sucesso' : 'info'}>
                                {publicacao.arquivada ? 'Arquivada' : 'Em andamento'}
                            </Selo>
                        </td>
                        <td class="gs-numero">{(publicacao.pareceres ?? []).length}</td>
                        <td class="gs-lista-acoes-celula">
                            <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                aria-haspopup="dialog"
                                onclick={(evento) => aoDetalhar(publicacao.id, evento)}>
                                Detalhes<span class="gs-oculto"> {publicacao.name}</span>
                            </button>
                            {#if aoAnalisar && tarefas[publicacao.id]?.analise}
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                    aria-haspopup="dialog"
                                    onclick={(evento) => aoAnalisar?.(publicacao.id, evento)}>
                                    {tarefas[publicacao.id]?.analisada ? 'Ver análise' : 'Analisar'}<span class="gs-oculto"> {publicacao.name}</span>
                                </button>
                            {/if}
                            {#if aoArquivar && tarefas[publicacao.id]?.arquivo}
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                    aria-haspopup="dialog"
                                    onclick={(evento) => aoArquivar?.(publicacao.id, evento)}>
                                    {tarefas[publicacao.id]?.arquivada ? 'Ver arquivo' : 'Arquivar'}<span class="gs-oculto"> {publicacao.name}</span>
                                </button>
                            {/if}
                        </td>
                    </TableBodyRow>
                {/each}
            </tbody>
        </Table>
    </div>
    <Paginacao pagina={atual} paginas={total} rotulo="avisos cadastrados"
        aoMudar={(nova) => (pagina = nova)} />
{/if}
