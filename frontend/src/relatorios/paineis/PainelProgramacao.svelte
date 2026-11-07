<script lang="ts">
    /**
     * Relatório de programação (AGENTS.md §1).
     *
     * Só a lista: filtros, KPIs e detalhe continuam no `RelatoriosPainel`, que
     * passa as linhas já filtradas. Sem estado próprio além do que recebe, para
     * a atualização automática do dashboard não depender deste componente. A
     * seleção de linhas existe para exportar o CSV do que foi marcado.
     */
    import { SEM_DATA, dataCurta, dataHora as data } from '../../lib/datas';
    import type { ResumoProgramacao } from '../tipos';

    let {
        programacoes,
        abertaId,
        podeGerir,
        textoVazio,
        selecionadas,
        todasMarcadas,
        contagemExportacao,
        aoAlternarTodas,
        aoAlternar,
        aoExportar,
        aoDetalhar,
    }: {
        programacoes: ResumoProgramacao[];
        abertaId: number | null;
        podeGerir: boolean;
        textoVazio: string;
        selecionadas: number[];
        todasMarcadas: boolean;
        /** Quantas linhas o CSV vai levar (seleção ou lista filtrada). */
        contagemExportacao: number;
        aoAlternarTodas: () => void;
        aoAlternar: (id: number) => void;
        aoExportar: () => void;
        aoDetalhar: (id: number, evento: MouseEvent) => void;
    } = $props();
</script>

{#if programacoes.length}
    <div class="gs-acoes gs-acoes-impressao">
        <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" onclick={aoAlternarTodas}>
            {todasMarcadas ? 'Limpar seleção' : `Selecionar todas (${programacoes.length})`}
        </button>
        <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" onclick={aoExportar}>
            Exportar CSV ({contagemExportacao})
        </button>
    </div>
{/if}
{#if !programacoes.length}
    <p class="sys-vazio">{textoVazio}</p>
{:else}
    <div class="gs-relatorio-tabela">
        <table class="sys-tabela">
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
                {#each programacoes as programacao (programacao.id)}
                    <tr class:gs-linha-ativa={abertaId === programacao.id}>
                        <td>
                            <input type="checkbox" class="sys-caixa-selecao"
                                aria-label={`Selecionar ${programacao.agendanome}`}
                                checked={selecionadas.includes(programacao.id)}
                                onchange={() => aoAlternar(programacao.id)} />
                        </td>
                        <td>
                            <strong>{programacao.agendanome}</strong>
                            {#if programacao.agendacode && programacao.agendacode !== programacao.agendanome}
                                <div class="gs-relatorio-meta">
                                    <span>{programacao.agendacode}</span>
                                </div>
                            {/if}
                        </td>
                        <td>
                            {programacao.modalidadenome}
                            {#if programacao.modalidadecode && programacao.modalidadecode !== programacao.modalidadenome}
                                <div class="gs-relatorio-meta">{programacao.modalidadecode}</div>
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
                        <td>
                            <!-- O detalhe da programação é da gestão, como na seção. -->
                            {#if podeGerir}
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                    aria-haspopup="dialog"
                                    onclick={(evento) => aoDetalhar(programacao.id, evento)}>
                                    Detalhes<span class="gs-oculto"> {programacao.agendanome}</span>
                                </button>
                            {/if}
                        </td>
                    </tr>
                {/each}
            </tbody>
        </table>
    </div>
{/if}
