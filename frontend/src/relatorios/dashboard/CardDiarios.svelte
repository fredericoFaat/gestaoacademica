<script lang="ts">
    /**
     * Cartão "Diários de instrução" do Dashboard.
     *
     * O diário é modalidade própria (AGENTS.md §11): o cartão resume o período
     * escolhido no selo do painel e lista os últimos registros, com situação,
     * estudantes observados e a etapa atual do fluxo. A leitura completa fica no
     * Relatório (Análise e Arquivo do diário).
     */
    import { dataCurta, SEM_DATA } from '../../lib/datas';
    import type { CardDiarios } from './types';

    let {
        diarios,
        relatoriosUrl,
    }: {
        diarios: CardDiarios;
        /** URL do Relatório: o cartão leva para a leitura completa. */
        relatoriosUrl: string;
    } = $props();
</script>

<section class="sys-card dash-diarios" aria-labelledby="dash-diarios-titulo">
    <div class="sys-card-body">
        <div class="dash-diarios-topo">
            <h3 id="dash-diarios-titulo" class="sys-card-title">Diários de instrução</h3>
            <a class="sys-btn sys-btn-outline sys-btn-sm" href={relatoriosUrl}>Abrir o Relatório</a>
        </div>

        <p class="sys-card-texto sys-muted">
            Observações e fatos observados registrados por encontro, separados da lista de presença.
        </p>

        <dl class="dash-diarios-numeros">
            <div>
                <dt>No período</dt>
                <dd>{diarios.total}</dd>
            </div>
            <div>
                <dt>Em andamento</dt>
                <dd>{diarios.emAndamento}</dd>
            </div>
            <div>
                <dt>Arquivados</dt>
                <dd>{diarios.arquivados}</dd>
            </div>
            <div>
                <dt>Estudantes observados</dt>
                <dd>{diarios.estudantes}</dd>
            </div>
        </dl>

        {#if diarios.itens.length === 0}
            <p class="sys-vazio">Nenhum diário de instrução registrado.</p>
        {:else}
            <div class="overflow-x-auto">
                <table class="sys-table" aria-label="Últimos diários de instrução">
                    <thead>
                        <tr>
                            <th scope="col">Título</th>
                            <th scope="col">Criado em</th>
                            <th scope="col">Estudantes</th>
                            <th scope="col">Situação</th>
                        </tr>
                    </thead>
                    <tbody>
                        {#each diarios.itens as item (item.id)}
                            <tr>
                                <td>{item.nome || SEM_DATA}</td>
                                <td>{dataCurta(item.timecreated)}</td>
                                <td>{item.estudantes}</td>
                                <td>
                                    {#if item.arquivado}
                                        <span class="sys-badge sys-badge-success">Arquivado</span>
                                    {:else if item.etapaatual}
                                        <span class="sys-badge sys-badge-info">
                                            Etapa {item.etapaatual.ordem} com {item.etapaatual.usuario || SEM_DATA}
                                        </span>
                                    {:else}
                                        <span class="sys-badge sys-badge-warning">Em fluxo</span>
                                    {/if}
                                </td>
                            </tr>
                        {/each}
                    </tbody>
                </table>
            </div>
        {/if}
    </div>
</section>

<style>
    .dash-diarios-topo {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.6rem;
        flex-wrap: wrap;
    }

    .dash-diarios-numeros {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(9rem, 1fr));
        gap: 0.5rem;
        margin: 0.6rem 0;
    }

    .dash-diarios-numeros dt {
        font-size: 0.75rem;
        color: var(--sys-muted);
    }

    .dash-diarios-numeros dd {
        margin: 0;
        font-size: 1.25rem;
        font-weight: 700;
        color: var(--sys-dark);
    }
</style>
