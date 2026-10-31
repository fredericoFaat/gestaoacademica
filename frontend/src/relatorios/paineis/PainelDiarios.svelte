<script lang="ts">
    /**
     * Relatório de diários de instrução (AGENTS.md §1).
     *
     * Só a lista: filtros, KPIs, gráficos e o detalhe continuam no
     * `RelatoriosPainel`. O diário não tem nome — o código é o título e a linha
     * não repete o mesmo valor. Os estudantes e os fatos observados aparecem no
     * detalhe, que é a mesma camada do registro (lista de presença/publicação).
     */
    import { SEM_DATA, dataHora as data } from '../../lib/datas';
    import { diasEntre, nomeEtapa, percentualConcluido, rotuloDias } from '../comum';
    import type { ResumoDiario } from '../tipos';

    let {
        diarios,
        abertaId,
        textoVazio,
        aoDetalhar,
    }: {
        diarios: ResumoDiario[];
        abertaId: number | null;
        textoVazio: string;
        aoDetalhar: (id: number, evento: MouseEvent) => void;
    } = $props();
</script>

{#if !diarios.length}
    <p class="sys-vazio">{textoVazio}</p>
{:else}
    <div class="gs-relatorio-tabela">
        <table class="sys-table">
            <thead>
                <tr>
                    <th scope="col">Diário de instrução</th>
                    <th scope="col">Criado em</th>
                    <th scope="col" class="gs-numero">Eventos</th>
                    <th scope="col" class="gs-numero">Estudantes</th>
                    <th scope="col">Progresso do fluxo</th>
                    <th scope="col">Tempo na etapa</th>
                    <th scope="col">Situação</th>
                    <th scope="col"><span class="gs-oculto">Ações</span></th>
                </tr>
            </thead>
            <tbody>
                {#each diarios as diario (diario.id)}
                    <tr class:gs-linha-ativa={abertaId === diario.id}>
                        <td>
                            <strong>{diario.name}</strong>
                            <div class="gs-relatorio-meta">
                                <!-- O Título é o rótulo do diário; o código só aparece quando difere dele. -->
                                {#if diario.name !== diario.title}
                                    <span>{diario.title}</span>
                                {/if}
                                <span>{diario.tipo}</span>
                            </div>
                        </td>
                        <td>{data(diario.timecreated)}</td>
                        <td class="gs-numero">{diario.eventos}</td>
                        <td class="gs-numero">{diario.estudantes}</td>
                        <td>
                            <div class="gs-progresso">
                                <div class="gs-progresso-topo">
                                    <span>{nomeEtapa(diario.etapaatual)}</span>
                                    <span>{percentualConcluido(diario)}%</span>
                                </div>
                                <span class="gs-barra-trilho" aria-hidden="true">
                                    <span class="gs-barra-preenchida"
                                        style:width={`${percentualConcluido(diario)}%`}></span>
                                </span>
                                <span class="gs-relatorio-meta">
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
                            <span class={diario.arquivada
                                ? 'sys-badge sys-badge-success'
                                : 'sys-badge sys-badge-info'}>
                                {diario.arquivada ? 'Arquivado' : 'Em andamento'}
                            </span>
                        </td>
                        <td>
                            <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                aria-haspopup="dialog"
                                onclick={(evento) => aoDetalhar(diario.id, evento)}>
                                Detalhes<span class="gs-oculto"> {diario.name}</span>
                            </button>
                        </td>
                    </tr>
                {/each}
            </tbody>
        </table>
    </div>
{/if}
