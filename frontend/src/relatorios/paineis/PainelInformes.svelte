<script lang="ts">
    /**
     * Relatório de informes (AGENTS.md §1).
     *
     * Só a lista: filtros, KPIs e o detalhe continuam no `RelatoriosPainel`. O
     * botão **Detalhes** é de leitura e aparece para quem vê o relatório — a
     * autorização fina fica no serviço (`informe_detalhar`).
     */
    import { SEM_DATA, dataHora as data } from '../../lib/datas';
    import { diasEntre, nomeEtapa, percentualConcluido, rotuloDias } from '../comum';
    import type { ResumoInforme } from '../tipos';

    let {
        informes,
        abertaId,
        textoVazio,
        aoExportar,
        aoDetalhar,
    }: {
        informes: ResumoInforme[];
        abertaId: number | null;
        textoVazio: string;
        aoExportar: () => void;
        aoDetalhar: (id: number, evento: MouseEvent) => void;
    } = $props();
</script>

{#if informes.length}
    <div class="gs-acoes gs-acoes-impressao">
        <button type="button" class="sys-btn sys-btn-outline sys-btn-sm" onclick={aoExportar}>
            Exportar CSV ({informes.length})
        </button>
    </div>
{/if}
{#if !informes.length}
    <p class="sys-vazio">{textoVazio}</p>
{:else}
    <div class="gs-relatorio-tabela">
        <table class="sys-table">
            <thead>
                <tr>
                    <th scope="col">Informe</th>
                    <th scope="col">Recebido em</th>
                    <th scope="col">Progresso do fluxo</th>
                    <th scope="col" class="gs-numero">Check-list</th>
                    <th scope="col">Tempo na etapa</th>
                    <th scope="col">Situação</th>
                    <th scope="col" class="gs-numero">Pareceres</th>
                    <th scope="col" class="gs-numero">Anexo</th>
                    <th scope="col"><span class="gs-oculto">Ações</span></th>
                </tr>
            </thead>
            <tbody>
                {#each informes as informe (informe.id)}
                    <tr class:gs-linha-ativa={abertaId === informe.id}>
                        <td>
                            <strong>{informe.name}</strong>
                            <div class="gs-relatorio-meta">
                                <span>{informe.code}</span>
                                <span>{informe.tipo}</span>
                            </div>
                            {#if informe.description}
                                <p class="gs-relatorio-meta">{informe.description}</p>
                            {/if}
                        </td>
                        <td>{data(informe.timecreated)}</td>
                        <td>
                            <div class="gs-progresso">
                                <div class="gs-progresso-topo">
                                    <span>{nomeEtapa(informe.etapaatual)}</span>
                                    <span>{percentualConcluido(informe)}%</span>
                                </div>
                                <span class="gs-barra-trilho" aria-hidden="true">
                                    <span class="gs-barra-preenchida"
                                        style:width={`${percentualConcluido(informe)}%`}></span>
                                </span>
                                <span class="gs-relatorio-meta">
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
                        <td>
                            {#if informe.arquivada || informe.etapaatual === null}
                                <span class="sys-muted">{SEM_DATA}</span>
                            {:else}
                                {rotuloDias(diasEntre(informe.etapaemt, Math.floor(Date.now() / 1000)))}
                            {/if}
                        </td>
                        <td>
                            <span class={informe.arquivada
                                ? 'sys-badge sys-badge-success'
                                : 'sys-badge sys-badge-info'}>
                                {informe.arquivada ? 'Arquivado' : 'Em andamento'}
                            </span>
                        </td>
                        <td class="gs-numero">{(informe.pareceres ?? []).length}</td>
                        <td class="gs-numero">
                            {#if informe.arquivo}
                                <span class="gs-anexo-selo" title={informe.arquivo.nome}>
                                    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                                        <path d="m21.44 11.05-9.19 9.19a6 6 0 0 1-8.49-8.49l8.57-8.57A4 4 0 1 1 18 8.84l-8.59 8.57a2 2 0 0 1-2.83-2.83l8.49-8.48" />
                                    </svg>
                                    <span class="gs-oculto">Com anexo</span>
                                </span>
                            {:else}
                                <span class="sys-muted">{SEM_DATA}</span>
                            {/if}
                        </td>
                        <td>
                            <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                aria-haspopup="dialog"
                                onclick={(evento) => aoDetalhar(informe.id, evento)}>
                                Detalhes<span class="gs-oculto"> {informe.name}</span>
                            </button>
                        </td>
                    </tr>
                {/each}
            </tbody>
        </table>
    </div>
{/if}

<style>
    /* Selo do anexo: ícone do clipe no mesmo traço do kit, ao lado do título. */
    .gs-anexo-selo {
        display: inline-flex;
        color: var(--sys-brand);
    }

    .gs-anexo-selo svg {
        width: 1.05rem;
        height: 1.05rem;
        fill: none;
        stroke: currentColor;
        stroke-width: 2;
        stroke-linecap: round;
        stroke-linejoin: round;
    }
</style>
