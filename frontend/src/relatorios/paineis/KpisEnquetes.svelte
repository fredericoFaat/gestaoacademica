<script lang="ts">
    import ComparativoPeriodo from './ComparativoPeriodo.svelte';
    /** KPIs e gráficos do relatório de enquetes (AGENTS.md §1).
     *
     * Extraído do `RelatoriosPainel`: o pai passa as contagens do filtro
     * (e as fatias/volume já derivados) e o clique de qualquer gráfico
     * volta pelo `aoDetalhe`. O estilo das classes `gs-kpi*`/`gs-grafico*`
     * vem do `RelatoriosPainel` via `:global`.
     */
    import BarChart from '../../lib/graficos/BarChart.svelte';
    import CartaoGrafico from './CartaoGrafico.svelte';
    import PieChart from '../../lib/graficos/PieChart.svelte';
    import type { Barra as BarraPadrao } from '../../lib/graficos/types';
    import { SEM_DATA } from '../../lib/datas';
    import { classeTaxa } from '../comum';
    import Kpi from './Kpi.svelte';

    interface Fatia {
        rotulo: string;
        total: number;
        cor: string;
    }

    let {
        kpis,
        taxa,
        fatiasTipo,
        fatiasSituacao,
        volume,
        registrosComparacao,
        rotuloComparacao,
        aoDetalhe,
    }: {
        kpis: {
            total: number;
            andamento: number;
            arquivadas: number;
            taxaMedia: number;
            taxaGeral: number;
            respondidos: number;
            enviados: number;
            tempoMedio: number | null;
        };
        taxa: BarraPadrao[];
        fatiasTipo: Fatia[];
        fatiasSituacao: Fatia[];
        volume: { rotulo: string; total: number }[];
        registrosComparacao: { timestamp: number; valor: number }[];
        rotuloComparacao: string;
        aoDetalhe: (titulo: string, dados?: Record<string, string | number | null> | null) => void;
    } = $props();
</script>

<section class="gs-kpis" aria-label="Indicadores das enquetes">
    <Kpi rotulo="Total de enquetes" nota={`${kpis.andamento} em andamento`}>{kpis.total}</Kpi>
    <Kpi rotulo="Em andamento" nota="Fora do arquivamento">{kpis.andamento}</Kpi>
    <Kpi rotulo="Arquivadas" nota="Fluxo encerrado">{kpis.arquivadas}</Kpi>
    <Kpi rotulo="Taxa média de resposta" classeValor={classeTaxa(kpis.taxaMedia)}
        nota={`Consolidada: ${kpis.taxaGeral}%`}>{kpis.taxaMedia}%</Kpi>
    <Kpi rotulo="Respostas totais" nota={`de ${kpis.enviados} encaminhamentos`}>{kpis.respondidos}</Kpi>
    <Kpi rotulo="Tempo médio no fluxo" nota="Da criação ao arquivamento">
        {kpis.tempoMedio === null ? SEM_DATA : `${kpis.tempoMedio} d`}
    </Kpi>
</section>

<ComparativoPeriodo registros={registrosComparacao} rotulo={rotuloComparacao} />

<div class="gs-graficos">
    <CartaoGrafico titulo="Taxa de resposta por enquete">
        <BarChart
            barras={taxa}
            ariaLabel="Taxa de resposta por enquete"
            sufixo="%"
            classeValor={classeTaxa}
            onselect={(b) => aoDetalhe(b.rotulo, b.detalhe)}
        />
        <p class="sys-muted gs-grafico-nota">
            Até oito enquetes, da maior para a menor taxa. Clique para detalhe.
        </p>
    </CartaoGrafico>

    <CartaoGrafico titulo="Enquetes por tipo">
        <PieChart
            fatias={fatiasTipo}
            centroTitulo={String(kpis.total)}
            centroSubtitulo="enquetes"
            ariaLabel="Enquetes por tipo"
            onselect={(f) => aoDetalhe(f.rotulo, { Tipo: f.rotulo, Total: f.total })}
        />
    </CartaoGrafico>

    <CartaoGrafico titulo="Volume de respostas" rotulo="Volume de respostas nos últimos seis meses">
        <BarChart
            barras={volume.map((mes) => ({
                id: mes.rotulo,
                rotulo: mes.rotulo,
                valor: mes.total,
                detalhe: { Mês: mes.rotulo, Respostas: mes.total },
            }))}
            ariaLabel="Volume de respostas"
            onselect={(b) => aoDetalhe(`Volume · ${b.rotulo}`, b.detalhe)}
        />
        <p class="sys-muted gs-grafico-nota">Últimos seis meses. Clique para detalhe.</p>
    </CartaoGrafico>

    <CartaoGrafico titulo="Andamento × arquivadas" rotulo="Distribuição das enquetes por situação">
        <PieChart
            fatias={fatiasSituacao}
            centroTitulo={String(kpis.total)}
            centroSubtitulo="enquetes"
            ariaLabel="Andamento versus arquivadas"
            onselect={(f) => aoDetalhe(f.rotulo, { Situação: f.rotulo, Total: f.total })}
        />
    </CartaoGrafico>
</div>
