<script lang="ts">
    /**
     * Indicadores e gráficos do relatório de diários de rotina (§1), no desenho do
     * relatório de diários de instrução (`KpisDiarios`): os cartões de KPI com os
     * números do filtro, a **comparação de períodos** (`ComparativoPeriodo`) e os
     * gráficos — por tipo (modalidade de fluxo), por situação, volume mensal,
     * progresso médio do fluxo, registros por legenda e diários por curso
     * acadêmico. Os alertas e os gargalos operacionais (com as etapas de maior
     * concentração de pendências) vêm do `AlertasGerenciais`, montado logo abaixo
     * pelo `RelatoriosPainel`. Só apresenta: os números são calculados por quem
     * monta a tela, sobre a lista filtrada.
     */
    import BarChart from '../../lib/graficos/BarChart.svelte';
    import { SEM_DATA } from '../../lib/datas';
    import PieChart from '../../lib/graficos/PieChart.svelte';
    import CartaoGrafico from './CartaoGrafico.svelte';
    import ComparativoPeriodo from './ComparativoPeriodo.svelte';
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
        legendas,
        cursos,
        registrosComparacao,
        rotuloComparacao,
        aoDetalhe,
    }: {
        kpis: {
            total: number;
            andamento: number;
            arquivados: number;
            registros: number;
            dias: number;
            progresso: number;
            tempoMedio: number | null;
        };
        fatiasTipo: Fatia[];
        fatiasSituacao: Fatia[];
        volume: { rotulo: string; total: number }[];
        progresso: RotuloValor[];
        /** Registros por legenda (a sigla junto do título). */
        legendas: RotuloValor[];
        /** Diários por curso acadêmico. */
        cursos: RotuloValor[];
        registrosComparacao: { timestamp: number; valor: number }[];
        rotuloComparacao: string;
        aoDetalhe: (titulo: string, dados?: Record<string, string | number | null> | null) => void;
    } = $props();
</script>

<section class="gs-kpis" aria-label="Indicadores dos diários de rotina">
    <Kpi rotulo="Diários no filtro" nota={`${kpis.progresso}% do fluxo concluído`}>{kpis.total}</Kpi>
    <Kpi rotulo="Em andamento" nota="Aguardando análise ou arquivamento">{kpis.andamento}</Kpi>
    <Kpi rotulo="Arquivados" nota="Fluxo encerrado">{kpis.arquivados}</Kpi>
    <Kpi rotulo="Registros" nota="Somados nos diários do filtro">{kpis.registros}</Kpi>
    <Kpi rotulo="Dias registrados" nota="Dias distintos com registro">{kpis.dias}</Kpi>
    <Kpi rotulo="Tempo médio" nota="Do envio ao arquivamento ou à última etapa">
        {kpis.tempoMedio === null ? SEM_DATA : `${kpis.tempoMedio} dia(s)`}
    </Kpi>
</section>

<ComparativoPeriodo registros={registrosComparacao} rotulo={rotuloComparacao} />

<div class="gs-graficos">
    <CartaoGrafico titulo="Por tipo" rotulo="Diários de rotina por modalidade de fluxo">
        <PieChart
            fatias={fatiasTipo}
            centroTitulo={String(fatiasTipo.reduce((s, f) => s + f.total, 0))}
            centroSubtitulo="diários"
            ariaLabel="Diários de rotina por tipo"
            onselect={(f) => aoDetalhe(f.rotulo, { Tipo: f.rotulo, Total: f.total })}
        />
    </CartaoGrafico>

    <CartaoGrafico titulo="Situação" rotulo="Diários de rotina por situação">
        <PieChart
            fatias={fatiasSituacao}
            centroTitulo={String(fatiasSituacao.reduce((s, f) => s + f.total, 0))}
            centroSubtitulo="diários"
            ariaLabel="Diários de rotina por situação"
            onselect={(f) => aoDetalhe(f.rotulo, { Situação: f.rotulo, Total: f.total })}
        />
    </CartaoGrafico>

    <CartaoGrafico titulo="Volume mensal" rotulo="Volume mensal de diários de rotina">
        <BarChart
            barras={volume.map((mes) => ({
                id: mes.rotulo,
                rotulo: mes.rotulo,
                valor: mes.total,
                detalhe: { Mês: mes.rotulo, Diários: mes.total },
            }))}
            ariaLabel="Volume mensal de diários de rotina"
            onselect={(b) => aoDetalhe(`Volume · ${b.rotulo}`, b.detalhe)}
        />
        <p class="sys-muted gs-grafico-nota">Últimos seis meses. Clique para detalhe.</p>
    </CartaoGrafico>

    <CartaoGrafico titulo="Progresso médio do fluxo" rotulo="Progresso médio do fluxo do diário de rotina por tipo">
        <BarChart
            barras={progresso.map((item) => ({
                id: item.rotulo,
                rotulo: item.rotulo,
                valor: item.valor,
                max: 100,
                detalhe: { Tipo: item.rotulo, Progresso: `${item.valor}%` },
            }))}
            ariaLabel="Progresso médio do fluxo do diário de rotina"
            sufixo="%"
            onselect={(b) => aoDetalhe(b.rotulo, b.detalhe)}
        />
        <p class="sys-muted gs-grafico-nota">Etapas concluídas em média, por tipo.</p>
    </CartaoGrafico>

    <CartaoGrafico titulo="Registros por legenda" rotulo="Registros dos diários de rotina por legenda">
        <BarChart
            barras={legendas.map((item) => ({
                id: item.rotulo,
                rotulo: item.rotulo,
                valor: item.valor,
                detalhe: { Legenda: item.rotulo, Registros: item.valor },
            }))}
            ariaLabel="Registros por legenda"
            onselect={(b) => aoDetalhe(`Legenda · ${b.rotulo}`, b.detalhe)}
        />
        <p class="sys-muted gs-grafico-nota">Um registro conta em cada legenda marcada.</p>
    </CartaoGrafico>

    <CartaoGrafico titulo="Por curso acadêmico" rotulo="Diários de rotina por curso acadêmico">
        <BarChart
            barras={cursos.map((item) => ({
                id: item.rotulo,
                rotulo: item.rotulo,
                valor: item.valor,
                detalhe: { Curso: item.rotulo, Diários: item.valor },
            }))}
            ariaLabel="Diários de rotina por curso acadêmico"
            onselect={(b) => aoDetalhe(`Curso · ${b.rotulo}`, b.detalhe)}
        />
    </CartaoGrafico>
</div>
