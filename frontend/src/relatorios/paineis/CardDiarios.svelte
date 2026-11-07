<script lang="ts">
    /**
     * Cartão "Diários de instrução" do Relatório detalhado (AGENTS.md §1).
     *
     * Era o cartão do Dashboard e passou para a leitura do diário, onde fica
     * acima dos gráficos: os números são os do filtro do relatório (tipo e
     * situação), calculados por quem monta a tela (`kpisDiario`). Só apresenta;
     * a lista completa é o `PainelDiarios` logo abaixo, por isso o cartão não
     * repete a tabela.
     */
    let {
        kpis,
    }: {
        kpis: {
            total: number;
            andamento: number;
            arquivados: number;
            estudantes: number;
            eventos: number;
            progresso: number;
        };
    } = $props();
</script>

<section class="sys-cartao gs-diarios" aria-labelledby="gs-diarios-titulo">
    <div class="sys-cartao-corpo">
        <div class="sys-faixa-escura">
            <h3 id="gs-diarios-titulo">Diários de instrução</h3>
        </div>

        <p class="sys-cartao-texto sys-muted">
            Observações e fatos observados registrados por encontro, separados da lista de presença.
        </p>

        <dl class="gs-diarios-numeros">
            <div>
                <dt>Diários no filtro</dt>
                <dd>{kpis.total}</dd>
            </div>
            <div>
                <dt>Em andamento</dt>
                <dd>{kpis.andamento}</dd>
            </div>
            <div>
                <dt>Arquivados</dt>
                <dd>{kpis.arquivados}</dd>
            </div>
            <div>
                <dt>Discentes observados</dt>
                <dd>{kpis.estudantes}</dd>
            </div>
            <div>
                <dt>Eventos</dt>
                <dd>{kpis.eventos}</dd>
            </div>
        </dl>

        <p class="sys-muted gs-diarios-nota">{kpis.progresso}% do fluxo concluído.</p>
    </div>
</section>

<style>
    .gs-diarios-numeros {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(9rem, 1fr));
        gap: 0.5rem;
        margin: 0.6rem 0;
    }

    .gs-diarios-numeros dt {
        font-size: 0.75rem;
        color: var(--sys-muted);
    }

    .gs-diarios-numeros dd {
        margin: 0;
        font-size: 1.25rem;
        font-weight: 700;
        color: var(--sys-dark);
    }

    .gs-diarios-nota {
        margin: 0;
        font-size: 0.8rem;
    }
</style>
