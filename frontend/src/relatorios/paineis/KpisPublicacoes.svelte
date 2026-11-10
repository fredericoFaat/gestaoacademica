<script lang="ts">
    import ComparativoPeriodo from './ComparativoPeriodo.svelte';
    /** KPIs e gráficos do relatório de avisos (§1).
     *
     * Extraído do `RelatoriosPainel`: o pai passa as contagens do filtro
     * (e as fatias/volume/tempo já derivados) e o clique de qualquer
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
        tempo,
        registrosComparacao,
        rotuloComparacao,
        aoDetalhe,
    }: {
        kpis: {
            total: number;
            andamento: number;
            arquivadas: number;
            pareceresMedios: number;
            progresso: number;
            tempoMedio: number | null;
        };
        fatiasTipo: Fatia[];
        fatiasSituacao: Fatia[];
        volume: { rotulo: string; total: number }[];
        tempo: RotuloValor[];
        registrosComparacao: { timestamp: number; valor: number }[];
        rotuloComparacao: string;
        aoDetalhe: (titulo: string, dados?: Record<string, string | number | null> | null) => void;
    } = $props();
</script>

<Kpis rotulo="Indicadores dos avisos" kpis={[
    { rotulo: 'Total de avisos', nota: `${kpis.progresso}% do fluxo concluído`, valor: kpis.total },
    { rotulo: 'Em andamento', nota: 'Aguardando análise ou arquivamento', valor: kpis.andamento },
    { rotulo: 'Arquivadas', nota: 'Fluxo encerrado', valor: kpis.arquivadas },
    { rotulo: 'Pareceres médios', nota: 'Por aviso', valor: kpis.pareceresMedios },
    {
        rotulo: 'Tempo médio no fluxo',
        nota: 'Da criação à última conclusão',
        valor: kpis.tempoMedio === null ? SEM_DATA : `${kpis.tempoMedio} d`,
    },
]} />

<ComparativoPeriodo registros={registrosComparacao} rotulo={rotuloComparacao} />

<div class="gs-graficos">
    <CartaoGrafico titulo="Por tipo" rotulo="Avisos por tipo">
        <PieChart
            fatias={fatiasTipo}
            centroTitulo={String(fatiasTipo.reduce((s, f) => s + f.total, 0))}
            centroSubtitulo="avisos"
            ariaLabel="Avisos por tipo"
            onselect={(f) => aoDetalhe(f.rotulo, { Tipo: f.rotulo, Total: f.total })}
        />
    </CartaoGrafico>

    <CartaoGrafico titulo="Situação" rotulo="Avisos por situação">
        <PieChart
            fatias={fatiasSituacao}
            centroTitulo={String(fatiasSituacao.reduce((s, f) => s + f.total, 0))}
            centroSubtitulo="avisos"
            ariaLabel="Avisos por situação"
            onselect={(f) => aoDetalhe(f.rotulo, { Situação: f.rotulo, Total: f.total })}
        />
    </CartaoGrafico>

    <CartaoGrafico titulo="Volume mensal" rotulo="Volume mensal de avisos">
        <BarChart
            barras={volume.map((mes) => ({
                id: mes.rotulo,
                rotulo: mes.rotulo,
                valor: mes.total,
                detalhe: { Mês: mes.rotulo, Avisos: mes.total },
            }))}
            ariaLabel="Volume mensal de avisos"
            onselect={(b) => aoDetalhe(`Volume · ${b.rotulo}`, b.detalhe)}
        />
        <p class="sys-muted gs-grafico-nota">Últimos seis meses. Clique para detalhe.</p>
    </CartaoGrafico>

    <CartaoGrafico titulo="Tempo até o arquivamento" rotulo="Tempo médio até o arquivamento por tipo">
        <BarChart
            barras={tempo.map((item) => ({
                id: item.rotulo,
                rotulo: item.rotulo,
                valor: item.valor,
                detalhe: { Tipo: item.rotulo, 'Dias médios': item.valor },
            }))}
            ariaLabel="Tempo até o arquivamento"
            sufixo=" d"
            onselect={(b) => aoDetalhe(b.rotulo, b.detalhe)}
        />
        <p class="sys-muted gs-grafico-nota">Dias médios da criação ao arquivamento.</p>
    </CartaoGrafico>
</div>
