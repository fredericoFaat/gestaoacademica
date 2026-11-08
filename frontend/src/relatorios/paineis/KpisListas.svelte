<script lang="ts">
    import ComparativoPeriodo from './ComparativoPeriodo.svelte';
    /** KPIs e gráficos do relatório de listas de presença (§1).
     *
     * Extraído do `RelatoriosPainel`: o pai passa as contagens do filtro
     * (e as fatias/volume/progresso já derivados) e o clique de qualquer
     * gráfico volta pelo `aoDetalhe`. O estilo das classes `gs-kpi*`/
     * `gs-grafico*` vem do `RelatoriosPainel` via `:global`.
     */
    import BarChart from '../../lib/graficos/BarChart.svelte';
    import CartaoGrafico from './CartaoGrafico.svelte';
    import PieChart from '../../lib/graficos/PieChart.svelte';
    import Kpi from './Kpi.svelte';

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
        registrosComparacao,
        rotuloComparacao,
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
        registrosComparacao: { timestamp: number; valor: number }[];
        rotuloComparacao: string;
        aoDetalhe: (titulo: string, dados?: Record<string, string | number | null> | null) => void;
    } = $props();
</script>

<section class="gs-kpis" aria-label="Indicadores das listas de presença">
    <Kpi rotulo="Total de listas" nota={`${kpis.progresso}% do fluxo concluído`}>{kpis.total}</Kpi>
    <Kpi rotulo="Em andamento" nota="Aguardando análise ou arquivamento">{kpis.andamento}</Kpi>
    <Kpi rotulo="Arquivadas" nota="Fluxo encerrado">{kpis.arquivadas}</Kpi>
    <Kpi rotulo="Discentes" nota="Somados nas listas do filtro">{kpis.estudantes}</Kpi>
    <Kpi rotulo="Eventos" nota="Somados nas listas do filtro">{kpis.eventos}</Kpi>
</section>

<ComparativoPeriodo registros={registrosComparacao} rotulo={rotuloComparacao} />

<div class="gs-graficos">
    <CartaoGrafico titulo="Por tipo" rotulo="Listas de presença por tipo">
        <PieChart
            fatias={fatiasTipo}
            centroTitulo={String(fatiasTipo.reduce((s, f) => s + f.total, 0))}
            centroSubtitulo="listas"
            ariaLabel="Listas por tipo"
            onselect={(f) => aoDetalhe(f.rotulo, { Tipo: f.rotulo, Total: f.total })}
        />
    </CartaoGrafico>

    <CartaoGrafico titulo="Situação" rotulo="Listas de presença por situação">
        <PieChart
            fatias={fatiasSituacao}
            centroTitulo={String(fatiasSituacao.reduce((s, f) => s + f.total, 0))}
            centroSubtitulo="listas"
            ariaLabel="Listas por situação"
            onselect={(f) => aoDetalhe(f.rotulo, { Situação: f.rotulo, Total: f.total })}
        />
    </CartaoGrafico>

    <CartaoGrafico titulo="Volume mensal" rotulo="Volume mensal de listas de presença">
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
    </CartaoGrafico>

    <CartaoGrafico titulo="Progresso médio do fluxo" rotulo="Progresso médio do fluxo por tipo">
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
    </CartaoGrafico>
</div>
