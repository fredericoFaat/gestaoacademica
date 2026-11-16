<script lang="ts">
    import ComparativoPeriodo from './ComparativoPeriodo.svelte';
    /** KPIs e gráficos do relatório de informes (AGENTS.md §1).
     *
     * Extraído do `RelatoriosPainel`: o pai passa as contagens do filtro
     * (e as fatias/volume/progresso já derivados) e o clique de qualquer
     * gráfico volta pelo `aoDetalhe`. O estilo das classes `gs-kpi*`/
     * `gs-grafico*` vem do `RelatoriosPainel` via `:global`.
     */
    import BarChart from '../../lib/graficos/BarChart.svelte';
    import CartaoGrafico from './CartaoGrafico.svelte';
    import PieChart from '../../lib/graficos/PieChart.svelte';
    import { SEM_DATA } from '../../lib/datas';
    import Kpis from './Kpis.svelte';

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
            arquivados: number;
            tempoMedio: number | null;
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

<Kpis rotulo="Indicadores dos formulários" kpis={[
    { rotulo: 'Total de formulários', nota: `${kpis.progresso}% do fluxo concluído`, valor: kpis.total },
    { rotulo: 'Em andamento', nota: 'Aguardando análise ou arquivamento', valor: kpis.andamento },
    { rotulo: 'Arquivados', nota: 'Fluxo encerrado', valor: kpis.arquivados },
    {
        rotulo: 'Tempo médio no fluxo',
        nota: 'Da criação à última conclusão',
        valor: kpis.tempoMedio === null ? SEM_DATA : `${kpis.tempoMedio} d`,
    },
]} />

<ComparativoPeriodo registros={registrosComparacao} rotulo={rotuloComparacao} />

<div class="gs-graficos">
    <CartaoGrafico titulo="Por tipo" rotulo="Formulários por tipo">
        <PieChart
            fatias={fatiasTipo}
            centroTitulo={String(kpis.total)}
            centroSubtitulo="informes"
            ariaLabel="Formulários por tipo"
            onselect={(f) => aoDetalhe(f.rotulo, { Tipo: f.rotulo, Total: f.total })}
        />
    </CartaoGrafico>

    <CartaoGrafico titulo="Situação" rotulo="Formulários por situação">
        <PieChart
            fatias={fatiasSituacao}
            centroTitulo={String(kpis.andamento)}
            centroSubtitulo="em andamento"
            ariaLabel="Formulários por situação"
            onselect={(f) => aoDetalhe(f.rotulo, { Situação: f.rotulo, Total: f.total })}
        />
    </CartaoGrafico>

    <CartaoGrafico titulo="Volume mensal" rotulo="Volume mensal de formulários">
        <BarChart
            barras={volume.map((mes) => ({
                id: mes.rotulo,
                rotulo: mes.rotulo,
                valor: mes.total,
                detalhe: { Mês: mes.rotulo, 'Formulários': mes.total },
            }))}
            ariaLabel="Volume mensal de formulários"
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
