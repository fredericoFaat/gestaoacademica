<script lang="ts">
    import { Table, TableBodyRow } from 'flowbite-svelte';
    import Selo from '../../lib/ui/Selo.svelte';
    /**
     * Relatório de enquetes (AGENTS.md §1).
     *
     * Só a lista: filtros, KPIs, gráficos e o drawer de resultados continuam no
     * `RelatoriosPainel`. A seleção de linhas existe para exportar o CSV de
     * respostas de uma mesma modalidade, então ela é controlada pelo pai e chega
     * aqui como estado. O desenho (card da tabela, meta, barras e realce da linha
     * com tarefa) vem das classes `gs-lista-*` do tema, que são as mesmas de
     * todas as modalidades.
     */
    import { SEM_DATA, dataCurta } from '../../lib/datas';
    import { classeTaxa, diasEntre, nomeEtapa, percentualConcluido, rotuloDias } from '../comum';
    import type { ResumoEnquete } from '../tipos';

    let {
        enquetes,
        abertaId,
        textoVazio,
        selecionadas,
        todasMarcadas,
        marcaTodas,
        modalidadeSelecao,
        contagemExportacao,
        aoAlternarTodas,
        aoAlternar,        aoExportar,
        aoDetalhar,
        tarefas = {},
        aoAnalisar = null,
        aoArquivar = null,
        aoExcluirSelecionadas = null,
        excluindo = false,
    }:{
        enquetes: ResumoEnquete[];
        abertaId: number | null;
        textoVazio: string;
        selecionadas: number[];
        todasMarcadas: boolean;
        /** Quantas enquetes o "Selecionar todas" alcança (mesma modalidade). */
        marcaTodas: number;
        /** Modalidade fixado pela seleção; 0 quando nada está selecionado. */
        modalidadeSelecao: number;
        /** Quantas linhas o CSV vai levar. */
        contagemExportacao: number;
        aoAlternarTodas: () => void;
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
</script>

{#if enquetes.length}
    <div class="gs-lista-acoes gs-acoes-impressao">
        <div class="gs-lista-acoes-botoes">
            <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" onclick={aoAlternarTodas}>
                {todasMarcadas ? 'Limpar seleção' : `Selecionar todas (${marcaTodas})`}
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
{#if !enquetes.length}
    <p class="sys-vazio">{textoVazio}</p>
{:else}
    <div class="gs-lista-tabela">
        <Table hoverable={true} striped={true} border={false}
            class="sys-tabela gs-cadastrados-tabela" aria-label="Relatório de enquetes">
            <thead>
                <tr>
                    <th scope="col"><span class="gs-oculto">Selecionar</span></th>
                    <th scope="col">Enquete</th>
                    <th scope="col">Período</th>
                    <th scope="col">Respostas</th>
                    <th scope="col" class="gs-numero">Pendentes</th>
                    <th scope="col">Progresso do fluxo</th>
                    <th scope="col">Tempo na etapa</th>
                    <th scope="col">Situação</th>
                    <th scope="col"><span class="gs-oculto">Ações</span></th>
                </tr>
            </thead>
            <tbody>
                {#each enquetes as enquete (enquete.id)}
                    <!-- Destaque: a etapa atual é uma tarefa do usuário logado. -->
                    <TableBodyRow class={abertaId === enquete.id ? 'gs-linha-ativa' : ''}>
                        <td>
                            <input type="checkbox" class="sys-caixa-selecao"
                                aria-label={`Selecionar ${enquete.name}`}
                                checked={selecionadas.includes(enquete.id)}
                                disabled={modalidadeSelecao > 0
                                    && enquete.modalidadeid !== modalidadeSelecao
                                    && !selecionadas.includes(enquete.id)}
                                onchange={() => aoAlternar(enquete.id)} />
                        </td>
                        <td>
                            <strong class="gs-lista-nome">{enquete.name}</strong>
                            {#if enquete.title && enquete.title !== enquete.name}
                                <div class="sys-muted gs-lista-titulo">{enquete.title}</div>
                            {/if}
                            <div class="gs-lista-meta">
                                <Selo tom="neutro" tamanho="sm">{enquete.modalidade}</Selo>
                                {#if enquete.anonima}
                                    <Selo tom="info" tamanho="sm">Anônima</Selo>
                                {/if}
                                <span>{enquete.tipo}</span>
                                <span>{enquete.perguntas} pergunta(s)</span>
                                {#if (enquete.subturmas ?? []).length > 0}
                                    <span>{enquete.subturmas.length} subturma(s)</span>
                                {/if}
                            </div>
                            {#if enquete.minhaetapa === 'analise'}
                                <Selo tom="aviso">Sua análise</Selo>
                            {:else if enquete.minhaetapa === 'arquivamento'}
                                <Selo tom="aviso">Seu arquivo</Selo>
                            {/if}
                        </td>
                        <td>
                            {#if enquete.datainicio || enquete.datafim}
                                {dataCurta(enquete.datainicio)} a {dataCurta(enquete.datafim)}
                            {:else}
                                <span class="sys-muted">Sem janela</span>
                            {/if}
                            <div class="gs-lista-meta">
                                <span>Criada em {dataCurta(enquete.timecreated)}</span>
                            </div>
                        </td>
                        <td>
                            <div class="gs-lista-progresso">
                                <div class="gs-lista-progresso-topo">
                                    <span>{enquete.respondidos} de {enquete.enviados}</span>
                                    <span class={classeTaxa(enquete.taxa)}>{enquete.taxa}%</span>
                                </div>
                                <span class="gs-lista-barra" aria-hidden="true">
                                    <span class="gs-lista-barra-preenchida {classeTaxa(enquete.taxa)}"
                                        style:width={`${Math.min(100, enquete.taxa)}%`}></span>
                                </span>
                            </div>
                        </td>
                        <td class="gs-numero">{enquete.pendentes}</td>
                        <td>
                            <div class="gs-lista-progresso">
                                <div class="gs-lista-progresso-topo">
                                    <span>{nomeEtapa(enquete.etapaatual)}</span>
                                    <span>{percentualConcluido(enquete)}%</span>
                                </div>
                                <span class="gs-lista-barra" aria-hidden="true">
                                    <span class="gs-lista-barra-preenchida"
                                        style:width={`${percentualConcluido(enquete)}%`}></span>
                                </span>
                                <span class="gs-lista-meta">
                                    {enquete.etapasconcluidas} de {enquete.etapastotal} etapas concluídas
                                    {#if enquete.etapaatual}
                                        · com {enquete.etapaatual.usuario || `Usuário #${enquete.etapaatual.userid}`}
                                    {/if}
                                </span>
                            </div>
                        </td>
                        <td>
                            {#if enquete.arquivada || enquete.etapaatual === null}
                                <span class="sys-muted">{SEM_DATA}</span>
                            {:else}
                                {rotuloDias(diasEntre(enquete.etapaemt, Math.floor(Date.now() / 1000)))}
                            {/if}
                        </td>
                        <td>
                            <Selo tom={enquete.arquivada ? 'sucesso' : 'info'}>
                                {enquete.arquivada ? 'Arquivada' : 'Em andamento'}
                            </Selo>
                        </td>
                        <td class="gs-lista-acoes-celula">
                            <!-- Detalhes é leitura: aparece para todo mundo que vê o relatório. -->
                            <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                aria-haspopup="dialog"
                                onclick={(evento) => aoDetalhar(enquete.id, evento)}>
                                Detalhes<span class="gs-oculto"> {enquete.name}</span>
                            </button>
                            {#if aoAnalisar && tarefas[enquete.id]?.analise}
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                    aria-haspopup="dialog"
                                    onclick={(evento) => aoAnalisar?.(enquete.id, evento)}>
                                    {tarefas[enquete.id]?.analisada ? 'Ver análise' : 'Analisar'}<span class="gs-oculto"> {enquete.name}</span>
                                </button>
                            {/if}
                            {#if aoArquivar && tarefas[enquete.id]?.arquivo}
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                    aria-haspopup="dialog"
                                    onclick={(evento) => aoArquivar?.(enquete.id, evento)}>
                                    {tarefas[enquete.id]?.arquivada ? 'Ver arquivo' : 'Arquivar'}<span class="gs-oculto"> {enquete.name}</span>
                                </button>
                            {/if}
                        </td>
                    </TableBodyRow>
                {/each}
            </tbody>
        </Table>
    </div>
{/if}
