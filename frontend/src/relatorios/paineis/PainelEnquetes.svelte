<script lang="ts">
    import Selo from '../../lib/ui/Selo.svelte';
    /**
     * Relatório de enquetes (AGENTS.md §1).
     *
     * Só a lista: filtros, KPIs, gráficos e o drawer de resultados continuam no
     * `RelatoriosPainel`. A seleção de linhas existe para exportar o CSV de
     * respostas de uma mesma modalidade, então ela é controlada pelo pai e chega
     * aqui como estado.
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
        aoAnalisar,
        aoArquivar,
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
        /** Linha com a análise pendente do usuário: abre a Análise no registro. */
        aoAnalisar: (id: number, evento: MouseEvent) => void;
        /** Linha com o arquivamento pendente do usuário: abre o Arquivo. */
        aoArquivar: (id: number, evento: MouseEvent) => void;
    } = $props();
</script>

{#if enquetes.length}
    <div class="gs-acoes gs-acoes-impressao">
        <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" onclick={aoAlternarTodas}>
            {todasMarcadas ? 'Limpar seleção' : `Selecionar todas (${marcaTodas})`}
        </button>
        <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" onclick={aoExportar}>
            Exportar CSV ({contagemExportacao})
        </button>
    </div>
    <p class="sys-muted gs-enquetes-nota">
        O CSV sai com uma coluna por pergunta e uma linha por resposta. A seleção
        aceita apenas enquetes da mesma modalidade; sem seleção, exporta a lista filtrada.
    </p>
{/if}
{#if !enquetes.length}
    <p class="sys-vazio">{textoVazio}</p>
{:else}
    <div class="gs-relatorio-tabela">
        <table class="sys-tabela">
            <thead>
                <tr>
                    <th scope="col"><span class="gs-oculto">Selecionar</span></th>
                    <th scope="col">Enquete</th>
                    <th scope="col">Período</th>
                    <th scope="col">Respostas</th>
                    <th scope="col" class="gs-numero">Enviados</th>
                    <th scope="col" class="gs-numero">Respondidos</th>
                    <th scope="col" class="gs-numero">Pendentes</th>
                    <th scope="col" class="gs-numero">Taxa</th>
                    <th scope="col">Progresso do fluxo</th>
                    <th scope="col">Tempo na etapa</th>
                    <th scope="col">Situação</th>
                    <th scope="col"><span class="gs-oculto">Ações</span></th>
                </tr>
            </thead>
            <tbody>
                {#each enquetes as enquete (enquete.id)}
                    <!-- Destaque: a etapa atual é uma tarefa do usuário logado. -->
                    <tr class:gs-linha-ativa={abertaId === enquete.id}
                        class:gs-linha-minha={(enquete.minhaetapa ?? '') !== ''}>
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
                            <strong>{enquete.name}</strong>
                            <div class="gs-relatorio-meta">
                                <span>{enquete.title}</span>
                                <span>{enquete.tipo}</span>
                                <span>{enquete.modalidade}</span>
                                <span>{enquete.perguntas} pergunta(s)</span>
                                {#if (enquete.subturmas ?? []).length > 0}
                                    <span>{enquete.subturmas.length} subturma(s)</span>
                                {/if}
                                {#if enquete.anonima}<span>Anônima</span>{/if}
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
                            <div class="gs-relatorio-meta">
                                <span>Criada em {dataCurta(enquete.timecreated)}</span>
                            </div>
                        </td>
                        <td>
                            <div class="gs-progresso">
                                <div class="gs-progresso-topo">
                                    <span>{enquete.respondidos} de {enquete.enviados}</span>
                                    <span class={classeTaxa(enquete.taxa)}>{enquete.taxa}%</span>
                                </div>
                                <span class="gs-barra-trilho" aria-hidden="true">
                                    <span class="gs-barra-preenchida {classeTaxa(enquete.taxa)}"
                                        style:width={`${Math.min(100, enquete.taxa)}%`}></span>
                                </span>
                            </div>
                        </td>
                        <td class="gs-numero">{enquete.enviados}</td>
                        <td class="gs-numero">{enquete.respondidos}</td>
                        <td class="gs-numero">{enquete.pendentes}</td>
                        <td class="gs-numero">
                            <span class={classeTaxa(enquete.taxa)}>{enquete.taxa}%</span>
                        </td>
                        <td>
                            <div class="gs-progresso">
                                <div class="gs-progresso-topo">
                                    <span>{nomeEtapa(enquete.etapaatual)}</span>
                                    <span>{percentualConcluido(enquete)}%</span>
                                </div>
                                <span class="gs-barra-trilho" aria-hidden="true">
                                    <span class="gs-barra-preenchida"
                                        style:width={`${percentualConcluido(enquete)}%`}></span>
                                </span>
                                <span class="gs-relatorio-meta">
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
                        <td>
                            <!-- Linha destacada: a tarefa pendente abre o app direto nela. -->
                            {#if enquete.minhaetapa === 'analise'}
                                <button type="button" class="sys-botao sys-botao-primario sys-botao-xs"
                                    onclick={(evento) => aoAnalisar(enquete.id, evento)}>
                                    Analisar<span class="gs-oculto"> {enquete.name}</span>
                                </button>
                            {:else if enquete.minhaetapa === 'arquivamento'}
                                <button type="button" class="sys-botao sys-botao-primario sys-botao-xs"
                                    onclick={(evento) => aoArquivar(enquete.id, evento)}>
                                    Arquivar<span class="gs-oculto"> {enquete.name}</span>
                                </button>
                            {/if}
                            <!-- Detalhes é leitura: aparece para todo mundo que vê o relatório. -->
                            <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                aria-haspopup="dialog"
                                onclick={(evento) => aoDetalhar(enquete.id, evento)}>
                                Detalhes<span class="gs-oculto"> {enquete.name}</span>
                            </button>
                        </td>
                    </tr>
                {/each}
            </tbody>
        </table>
    </div>
{/if}

<style>
    /* Linha com tarefa pendente do usuário: realce do acento do kit. */
    tr.gs-linha-minha > td {
        background: var(--sys-fundo-subtil, var(--sys-superficie));
        border-left: 3px solid var(--sys-acento);
    }
    /* Nota da exportação: um pouco menor que o texto da página. */
    .gs-enquetes-nota {
        margin: 0 0 0.5rem;
        font-size: 0.82rem;
    }
</style>
