<script lang="ts">
    /** KPIs e gráficos do relatório de informes (AGENTS.md §1).
     *
     * Extraído do `RelatoriosPainel`: o pai passa as contagens do filtro
     * (e as fatias/volume/progresso já derivados) e o clique de qualquer
     * gráfico volta pelo `aoDetalhe`. O estilo das classes `gs-kpi*`/
     * `gs-grafico*` vem do `RelatoriosPainel` via `:global`.
     */
    import BarChart from '../../lib/graficos/BarChart.svelte';
    import PieChart from '../../lib/graficos/PieChart.svelte';
    import { SEM_DATA } from '../../lib/datas';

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
            arquivados: number;
            tempoMedio: number | null;
            progresso: number;
        };
        fatiasTipo: Fatia[];
        fatiasSituacao: Fatia[];
        volume: { rotulo: string; total: number }[];
        progresso: RotuloValor[];
        aoDetalhe: (titulo: string, dados?: Record<string, string | number | null> | null) => void;
    } = $props();
</script>

<section class="gs-kpis" aria-label="Indicadores dos informes">
    <article class="sys-cartao">
        <div class="sys-cartao-corpo">
            <p class="gs-kpi-rotulo">Total de informes</p>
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
            <p class="gs-kpi-rotulo">Arquivados</p>
            <p class="gs-kpi-valor">{kpis.arquivados}</p>
            <p class="sys-muted gs-kpi-nota">Fluxo encerrado</p>
        </div>
    </article>
    <article class="sys-cartao">
        <div class="sys-cartao-corpo">
            <p class="gs-kpi-rotulo">Tempo médio no fluxo</p>
            <p class="gs-kpi-valor">
                {kpis.tempoMedio === null ? SEM_DATA : `${kpis.tempoMedio} d`}
            </p>
            <p class="sys-muted gs-kpi-nota">Da criação à última conclusão</p>
        </div>
    </article>
</section>

<div class="gs-graficos">
    <section class="sys-cartao gs-grafico" aria-label="Informes por tipo">
        <div class="sys-cartao-corpo">
            <h3 class="gs-grafico-titulo">Por tipo</h3>
            <PieChart
                fatias={fatiasTipo}
                centroTitulo={String(kpis.total)}
                centroSubtitulo="informes"
                ariaLabel="Informes por tipo"
                onselect={(f) => aoDetalhe(f.rotulo, { Tipo: f.rotulo, Total: f.total })}
            />
        </div>
    </section>

    <section class="sys-cartao gs-grafico" aria-label="Informes por situação">
        <div class="sys-cartao-corpo">
            <h3 class="gs-grafico-titulo">Situação</h3>
            <PieChart
                fatias={fatiasSituacao}
                centroTitulo={String(kpis.andamento)}
                centroSubtitulo="em andamento"
                ariaLabel="Informes por situação"
                onselect={(f) => aoDetalhe(f.rotulo, { Situação: f.rotulo, Total: f.total })}
            />
        </div>
    </section>

    <section class="sys-cartao gs-grafico" aria-label="Volume mensal de informes">
        <div class="sys-cartao-corpo">
            <h3 class="gs-grafico-titulo">Volume mensal</h3>
            <BarChart
                barras={volume.map((mes) => ({
                    id: mes.rotulo,
                    rotulo: mes.rotulo,
                    valor: mes.total,
                    detalhe: { Mês: mes.rotulo, Informes: mes.total },
                }))}
                ariaLabel="Volume mensal de informes"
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
