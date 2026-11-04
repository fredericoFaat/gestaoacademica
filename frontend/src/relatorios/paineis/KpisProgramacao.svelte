<script lang="ts">
    /** KPIs e gráficos do relatório de programação (§1).
     *
     * Extraído do `RelatoriosPainel`: o pai passa as contagens do filtro
     * (e o volume/dia da semana/unidades já derivados) e o clique de qualquer
     * gráfico volta pelo `aoDetalhe`. O estilo das classes `gs-kpi*`/
     * `gs-grafico*` vem do `RelatoriosPainel` via `:global`.
     */
    import BarChart from '../../lib/graficos/BarChart.svelte';

    let {
        kpis,
        volume,
        diaSemana,
        unidades,
        aoDetalhe,
    }: {
        kpis: {
            programacoes: number;
            agendas: number;
            modalidades: number;
            dias: number;
            eventos: number;
        };
        volume: { rotulo: string; total: number }[];
        diaSemana: { rotulo: string; total: number }[];
        unidades: { rotulo: string; total: number }[];
        aoDetalhe: (titulo: string, dados?: Record<string, string | number | null> | null) => void;
    } = $props();
</script>

<section class="gs-kpis" aria-label="Indicadores das programações">
    <article class="sys-cartao">
        <div class="sys-cartao-corpo">
            <p class="gs-kpi-rotulo">Programações</p>
            <p class="gs-kpi-valor">{kpis.programacoes}</p>
            <p class="sys-muted gs-kpi-nota">Na seleção filtrada</p>
        </div>
    </article>
    <article class="sys-cartao">
        <div class="sys-cartao-corpo">
            <p class="gs-kpi-rotulo">Agendas</p>
            <p class="gs-kpi-valor">{kpis.agendas}</p>
            <p class="sys-muted gs-kpi-nota">Distintas na seleção</p>
        </div>
    </article>
    <article class="sys-cartao">
        <div class="sys-cartao-corpo">
            <p class="gs-kpi-rotulo">Modalidades de horário</p>
            <p class="gs-kpi-valor">{kpis.modalidades}</p>
            <p class="sys-muted gs-kpi-nota">Base das programações</p>
        </div>
    </article>
    <article class="sys-cartao">
        <div class="sys-cartao-corpo">
            <p class="gs-kpi-rotulo">Dias programados</p>
            <p class="gs-kpi-valor">{kpis.dias}</p>
            <p class="sys-muted gs-kpi-nota">Somados nas programações</p>
        </div>
    </article>
    <article class="sys-cartao">
        <div class="sys-cartao-corpo">
            <p class="gs-kpi-rotulo">Eventos</p>
            <p class="gs-kpi-valor">{kpis.eventos}</p>
            <p class="sys-muted gs-kpi-nota">Soma em todos os dias</p>
        </div>
    </article>
</section>

<div class="gs-graficos">
    <section class="sys-cartao gs-grafico" aria-label="Dias programados por mês">
        <div class="sys-cartao-corpo">
            <h3 class="gs-grafico-titulo">Dias programados por mês</h3>
            <BarChart
                barras={volume.map((mes) => ({
                    id: mes.rotulo,
                    rotulo: mes.rotulo,
                    valor: mes.total,
                    detalhe: { Mês: mes.rotulo, Dias: mes.total },
                }))}
                ariaLabel="Dias programados por mês"
                onselect={(b) => aoDetalhe(`Dias · ${b.rotulo}`, b.detalhe)}
            />
            <p class="sys-muted gs-grafico-nota">Últimos seis meses. Clique para detalhe.</p>
        </div>
    </section>

    <section class="sys-cartao gs-grafico" aria-label="Eventos por dia da semana">
        <div class="sys-cartao-corpo">
            <h3 class="gs-grafico-titulo">Eventos por dia da semana</h3>
            <BarChart
                barras={diaSemana.map((dia) => ({
                    id: dia.rotulo,
                    rotulo: dia.rotulo,
                    valor: dia.total,
                    detalhe: { Dia: dia.rotulo, Eventos: dia.total },
                }))}
                ariaLabel="Eventos por dia da semana"
                onselect={(b) => aoDetalhe(b.rotulo, b.detalhe)}
            />
        </div>
    </section>

    <section class="sys-cartao gs-grafico" aria-label="Unidades didáticas mais programadas">
        <div class="sys-cartao-corpo">
            <h3 class="gs-grafico-titulo">Unidades mais programadas</h3>
            <BarChart
                barras={unidades.map((u) => ({
                    id: u.rotulo,
                    rotulo: u.rotulo,
                    valor: u.total,
                    detalhe: { Unidade: u.rotulo, Programações: u.total },
                }))}
                ariaLabel="Unidades mais programadas"
                onselect={(b) => aoDetalhe(b.rotulo, b.detalhe)}
            />
        </div>
    </section>
</div>
