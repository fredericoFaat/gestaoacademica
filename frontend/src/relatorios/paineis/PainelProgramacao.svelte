<script lang="ts">
    /**
     * Relatório de programação (AGENTS.md §1).
     *
     * Só a lista: filtros, KPIs e detalhe continuam no `RelatoriosPainel`, que
     * passa as linhas já filtradas. Sem estado próprio além do que recebe, para
     * a atualização automática do dashboard não depender deste componente.
     */
    import { SEM_DATA, dataCurta, dataHora as data } from '../../lib/datas';
    import type { ResumoProgramacao } from '../tipos';

    let {
        programacoes,
        abertaId,
        podeGerir,
        textoVazio,
        aoExportar,
        aoDetalhar,
    }: {
        programacoes: ResumoProgramacao[];
        abertaId: number | null;
        podeGerir: boolean;
        textoVazio: string;
        aoExportar: () => void;
        aoDetalhar: (id: number, evento: MouseEvent) => void;
    } = $props();
</script>

{#if programacoes.length}
    <div class="gs-acoes gs-acoes-impressao">
        <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" onclick={aoExportar}>
            Exportar CSV ({programacoes.length})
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
                            <strong>{programacao.agendanome}</strong>
                            <div class="gs-relatorio-meta">
                                <span>{programacao.agendacode}</span>
                            </div>
                        </td>
                        <td>
                            {programacao.modalidadenome}
                            <div class="gs-relatorio-meta">{programacao.modalidadecode}</div>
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
