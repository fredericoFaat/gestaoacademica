<script lang="ts">
    /**
     * Relatório de publicações (AGENTS.md §1).
     *
     * Só a lista: filtros, KPIs e o detalhe continuam no `RelatoriosPainel`. O
     * título da linha é o tipo da publicação, com o nome da modalidade logo abaixo,
     * como na lista de registros.
     */
    import { SEM_DATA, dataHora as data } from '../../lib/datas';
    import { diasEntre, nomeEtapa, percentualConcluido, rotuloDias, textoSemTags } from '../comum';
    import type { ResumoPublicacao } from '../tipos';

    let {
        publicacoes,
        abertaId,
        textoVazio,
        aoExportar,
        aoDetalhar,
    }: {
        publicacoes: ResumoPublicacao[];
        abertaId: number | null;
        textoVazio: string;
        aoExportar: () => void;
        aoDetalhar: (id: number, evento: MouseEvent) => void;
    } = $props();
</script>

{#if publicacoes.length}
    <div class="gs-acoes gs-acoes-impressao">
        <button type="button" class="sys-btn sys-btn-outline sys-btn-sm" onclick={aoExportar}>
            Exportar CSV ({publicacoes.length})
        </button>
    </div>
{/if}
{#if !publicacoes.length}
    <p class="sys-vazio">{textoVazio}</p>
{:else}
    <div class="gs-relatorio-tabela">
        <table class="sys-table">
            <thead>
                <tr>
                    <th scope="col">Publicação</th>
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
                {#each publicacoes as publicacao (publicacao.id)}
                    <tr class:gs-linha-ativa={abertaId === publicacao.id}>
                        <td>
                            <strong>{publicacao.tipo || publicacao.name}</strong>
                            <div class="gs-relatorio-meta">
                                <span>{publicacao.title}</span>
                                <span>{publicacao.name}</span>
                            </div>
                            {#if textoSemTags(publicacao.texto)}
                                <p class="gs-relatorio-meta gs-texto-corte">
                                    {textoSemTags(publicacao.texto)}
                                </p>
                            {/if}
                        </td>
                        <td>{data(publicacao.timecreated)}</td>
                        <td>
                            <div class="gs-progresso">
                                <div class="gs-progresso-topo">
                                    <span>{nomeEtapa(publicacao.etapaatual)}</span>
                                    <span>{percentualConcluido(publicacao)}%</span>
                                </div>
                                <span class="gs-barra-trilho" aria-hidden="true">
                                    <span class="gs-barra-preenchida"
                                        style:width={`${percentualConcluido(publicacao)}%`}></span>
                                </span>
                                <span class="gs-relatorio-meta">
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
                            <span class={publicacao.arquivada
                                ? 'sys-badge sys-badge-success'
                                : 'sys-badge sys-badge-info'}>
                                {publicacao.arquivada ? 'Arquivada' : 'Em andamento'}
                            </span>
                        </td>
                        <td class="gs-numero">{(publicacao.pareceres ?? []).length}</td>
                        <td>
                            <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                aria-haspopup="dialog"
                                onclick={(evento) => aoDetalhar(publicacao.id, evento)}>
                                Detalhes<span class="gs-oculto"> {publicacao.name}</span>
                            </button>
                        </td>
                    </tr>
                {/each}
            </tbody>
        </table>
    </div>
{/if}
