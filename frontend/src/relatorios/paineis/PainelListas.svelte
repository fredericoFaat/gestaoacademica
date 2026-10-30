<script lang="ts">
    /**
     * Relatório de listas de presença (AGENTS.md §1).
     *
     * Só a lista: filtros, KPIs, gráficos e o detalhe continuam no
     * `RelatoriosPainel`. A lista de presença não tem nome — o código é o
     * título e a linha não repete o mesmo valor.
     */
    import { SEM_DATA, dataHora as data } from '../../lib/datas';
    import { diasEntre, nomeEtapa, percentualConcluido, rotuloDias } from '../comum';
    import type { ResumoLista } from '../tipos';

    let {
        listas,
        abertaId,
        textoVazio,
        aoDetalhar,
    }: {
        listas: ResumoLista[];
        abertaId: number | null;
        textoVazio: string;
        aoDetalhar: (id: number, evento: MouseEvent) => void;
    } = $props();
</script>

{#if !listas.length}
    <p class="sys-vazio">{textoVazio}</p>
{:else}
    <div class="gs-relatorio-tabela">
        <table class="sys-table">
            <thead>
                <tr>
                    <th scope="col">Lista de presença</th>
                    <th scope="col">Criada em</th>
                    <th scope="col" class="gs-numero">Eventos</th>
                    <th scope="col" class="gs-numero">Estudantes</th>
                    <th scope="col">Progresso do fluxo</th>
                    <th scope="col">Tempo na etapa</th>
                    <th scope="col">Situação</th>
                    <th scope="col"><span class="gs-oculto">Ações</span></th>
                </tr>
            </thead>
            <tbody>
                {#each listas as lista (lista.id)}
                    <tr class:gs-linha-ativa={abertaId === lista.id}>
                        <td>
                            <strong>{lista.name}</strong>
                            <div class="gs-relatorio-meta">
                                <!-- O Título é o rótulo da lista; o código LTPR só aparece quando difere. -->
                                {#if lista.name !== lista.code}
                                    <span>{lista.code}</span>
                                {/if}
                                <span>{lista.tipo}</span>
                            </div>
                            {#if lista.description}
                                <p class="gs-relatorio-meta">{lista.description}</p>
                            {/if}
                        </td>
                        <td>{data(lista.timecreated)}</td>
                        <td class="gs-numero">{lista.eventos}</td>
                        <td class="gs-numero">{lista.estudantes}</td>
                        <td>
                            <div class="gs-progresso">
                                <div class="gs-progresso-topo">
                                    <span>{nomeEtapa(lista.etapaatual)}</span>
                                    <span>{percentualConcluido(lista)}%</span>
                                </div>
                                <span class="gs-barra-trilho" aria-hidden="true">
                                    <span class="gs-barra-preenchida"
                                        style:width={`${percentualConcluido(lista)}%`}></span>
                                </span>
                                <span class="gs-relatorio-meta">
                                    {lista.etapasconcluidas} de {lista.etapastotal} etapas concluídas
                                    {#if lista.etapaatual}
                                        · com {lista.etapaatual.usuario || `Usuário #${lista.etapaatual.userid}`}
                                    {/if}
                                </span>
                            </div>
                        </td>
                        <td>
                            {#if lista.arquivada || lista.etapaatual === null}
                                <span class="sys-muted">{SEM_DATA}</span>
                            {:else}
                                {rotuloDias(diasEntre(lista.etapaemt, Math.floor(Date.now() / 1000)))}
                            {/if}
                        </td>
                        <td>
                            <span class={lista.arquivada
                                ? 'sys-badge sys-badge-success'
                                : 'sys-badge sys-badge-info'}>
                                {lista.arquivada ? 'Arquivada' : 'Em andamento'}
                            </span>
                        </td>
                        <td>
                            <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                aria-haspopup="dialog"
                                onclick={(evento) => aoDetalhar(lista.id, evento)}>
                                Detalhes<span class="gs-oculto"> {lista.name}</span>
                            </button>
                        </td>
                    </tr>
                {/each}
            </tbody>
        </table>
    </div>
{/if}
