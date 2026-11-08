<script lang="ts">
    import ComparativoPeriodo from './ComparativoPeriodo.svelte';
    /** KPIs e gráficos do relatório de programação (§1).
     *
     * Extraído do `RelatoriosPainel`: o pai passa as contagens do filtro
     * (e o volume/dia da semana/unidades já derivados) e o clique de qualquer
     * gráfico volta pelo `aoDetalhe`. O estilo das classes `gs-kpi*`/
     * `gs-grafico*` vem do `RelatoriosPainel` via `:global`.
     */
    import BarChart from '../../lib/graficos/BarChart.svelte';
    import CartaoGrafico from './CartaoGrafico.svelte';
    import Kpi from './Kpi.svelte';

    let {
        kpis,
        volume,
        diaSemana,
        unidades,
        registrosComparacao,
        rotuloComparacao,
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
        registrosComparacao: { timestamp: number; valor: number }[];
        rotuloComparacao: string;
        aoDetalhe: (titulo: string, dados?: Record<string, string | number | null> | null) => void;
    } = $props();
</script>

<section class="gs-kpis" aria-label="Indicadores das programações">
    <Kpi rotulo="Programações" nota="Na seleção filtrada">{kpis.programacoes}</Kpi>
    <Kpi rotulo="Agendas" nota="Distintas na seleção">{kpis.agendas}</Kpi>
    <Kpi rotulo="Modalidades de horário" nota="Base das programações">{kpis.modalidades}</Kpi>
    <Kpi rotulo="Dias programados" nota="Somados nas programações">{kpis.dias}</Kpi>
    <Kpi rotulo="Eventos" nota="Soma em todos os dias">{kpis.eventos}</Kpi>
</section>

<ComparativoPeriodo registros={registrosComparacao} rotulo={rotuloComparacao} />

<div class="gs-graficos">
    <CartaoGrafico titulo="Dias programados por mês">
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
    </CartaoGrafico>

    <CartaoGrafico titulo="Eventos por dia da semana">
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
    </CartaoGrafico>

    <CartaoGrafico titulo="Unidades mais programadas" rotulo="Unidades didáticas mais programadas">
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
    </CartaoGrafico>
</div>
