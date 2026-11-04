<script lang="ts">
    /** KPIs e gráficos do relatório de listas de presença (§1).
     *
     * Extraído do `RelatoriosPainel`: o pai passa as contagens do filtro
     * (e as fatias/volume/progresso já derivados) e o clique de qualquer
     * gráfico volta pelo `aoDetalhe`. O estilo das classes `gs-kpi*`/
     * `gs-grafico*` vem do `RelatoriosPainel` via `:global`.
     */
    import BarChart from '../../lib/graficos/BarChart.svelte';
    import PieChart from '../../lib/graficos/PieChart.svelte';

    interface Fatia {
        rotulo: string;
        total: number;
        cor: string;
    }

    interface RotuloValor {
        rotulo: string;
        valor: number;
    }

    let {
        kpis,
        fatiasTipo,
        fatiasSituacao,
        volume,
        progresso,
        aoDetalhe,
    }: {
        kpis: {
            total: number;
            andamento: number;
            arquivadas: number;
            estudantes: number;
            eventos: number;
            progresso: number;
        };
        fatiasTipo: Fatia[];
        fatiasSituacao: Fatia[];
        volume: { rotulo: string; total: number }[];
        progresso: RotuloValor[];
        aoDetalhe: (titulo: string, dados?: Record<string, string | number | null> | null) => void;
    } = $props();
</script>

<section class="gs-kpis" aria-label="Indicadores das listas de presença">
    <article class="sys-cartao">
        <div class="sys-cartao-corpo">
            <p class="gs-kpi-rotulo">Total de listas</p>
            <p class="gs-kpi-valor">{kpis.total}</p>
            <p class="sys-muted gs-kpi-nota">{kpis.progresso}% do fluxo concluído</p>
        </div>
    </article>
    <article class="sys-cartao">
        <div class="sys-cartao-corpo">
            <p class="gs-kpi-rotulo">Em andamento</p>
            <p class="gs-kpi-valor">{kpis.andamento}</p>
            <p class="sys-muted gs-kpi-nota">Aguardando análise ou arquivamento</p>
        </div>
    </article>
    <article class="sys-cartao">
        <div class="sys-cartao-corpo">
            <p class="gs-kpi-rotulo">Arquivadas</p>
            <p class="gs-kpi-valor">{kpis.arquivadas}</p>
            <p class="sys-muted gs-kpi-nota">Fluxo encerrado</p>
        </div>
    </article>
    <article class="sys-cartao">
        <div class="sys-cartao-corpo">
            <p class="gs-kpi-rotulo">Discentes</p>
            <p class="gs-kpi-valor">{kpis.estudantes}</p>
            <p class="sys-muted gs-kpi-nota">Somados nas listas do filtro</p>
        </div>
    </article>
    <article class="sys-cartao">
        <div class="sys-cartao-corpo">
            <p class="gs-kpi-rotulo">Eventos</p>
            <p class="gs-kpi-valor">{kpis.eventos}</p>
            <p class="sys-muted gs-kpi-nota">Somados nas listas do filtro</p>
        </div>
    </article>
</section>

<div class="gs-graficos">
    <section class="sys-cartao gs-grafico" aria-label="Listas de presença por tipo">
        <div class="sys-cartao-corpo">
            <h3 class="gs-grafico-titulo">Por tipo</h3>
            <PieChart
                fatias={fatiasTipo}
                centroTitulo={String(fatiasTipo.reduce((s, f) => s + f.total, 0))}
                centroSubtitulo="listas"
                ariaLabel="Listas por tipo"
                onselect={(f) => aoDetalhe(f.rotulo, { Tipo: f.rotulo, Total: f.total })}
            />
        </div>
    </section>

    <section class="sys-cartao gs-grafico" aria-label="Listas de presença por situação">
        <div class="sys-cartao-corpo">
            <h3 class="gs-grafico-titulo">Situação</h3>
            <PieChart
                fatias={fatiasSituacao}
                centroTitulo={String(fatiasSituacao.reduce((s, f) => s + f.total, 0))}
                centroSubtitulo="listas"
                ariaLabel="Listas por situação"
                onselect={(f) => aoDetalhe(f.rotulo, { Situação: f.rotulo, Total: f.total })}
            />
        </div>
    </section>

    <section class="sys-cartao gs-grafico" aria-label="Volume mensal de listas de presença">
        <div class="sys-cartao-corpo">
            <h3 class="gs-grafico-titulo">Volume mensal</h3>
            <BarChart
                barras={volume.map((mes) => ({
                    id: mes.rotulo,
                    rotulo: mes.rotulo,
                    valor: mes.total,
                    detalhe: { Mês: mes.rotulo, Listas: mes.total },
                }))}
                ariaLabel="Volume mensal de listas"
                onselect={(b) => aoDetalhe(`Volume · ${b.rotulo}`, b.detalhe)}
            />
            <p class="sys-muted gs-grafico-nota">Últimos seis meses. Clique para detalhe.</p>
        </div>
    </section>

    <section class="sys-cartao gs-grafico" aria-label="Progresso médio do fluxo por tipo">
        <div class="sys-cartao-corpo">
            <h3 class="gs-grafico-titulo">Progresso médio do fluxo</h3>
            <BarChart
                barras={progresso.map((item) => ({
                    id: item.rotulo,
                    rotulo: item.rotulo,
                    valor: item.valor,
                    max: 100,
                    detalhe: { Tipo: item.rotulo, Progresso: `${item.valor}%` },
                }))}
                ariaLabel="Progresso médio do fluxo"
                sufixo="%"
                onselect={(b) => aoDetalhe(b.rotulo, b.detalhe)}
            />
            <p class="sys-muted gs-grafico-nota">Etapas concluídas em média, por tipo.</p>
        </div>
    </section>
</div>
