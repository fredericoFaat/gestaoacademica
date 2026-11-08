<script lang="ts">
    import ComparativoPeriodo from './ComparativoPeriodo.svelte';
    /** Cartão e gráficos do relatório de diários de instrução (§1).
     *
     * Extraído do `RelatoriosPainel`: no diário o cartão do Dashboard saiu do
     * painel de atalhos e fica acima dos gráficos, com os números do filtro.
     * O estilo das classes `gs-grafico*` vem do `RelatoriosPainel` via
     * `:global`.
     */
    import BarChart from '../../lib/graficos/BarChart.svelte';
    import CartaoGrafico from './CartaoGrafico.svelte';
    import PieChart from '../../lib/graficos/PieChart.svelte';
    import CardDiarios from './CardDiarios.svelte';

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

<!-- Cartão movido do Dashboard: resumo do filtro acima dos gráficos. -->
<CardDiarios {kpis} />

<ComparativoPeriodo registros={registrosComparacao} rotulo={rotuloComparacao} />

<div class="gs-graficos">
    <CartaoGrafico titulo="Por tipo" rotulo="Diários de instrução por tipo">
        <PieChart
            fatias={fatiasTipo}
            centroTitulo={String(fatiasTipo.reduce((s, f) => s + f.total, 0))}
            centroSubtitulo="diários"
            ariaLabel="Diários por tipo"
            onselect={(f) => aoDetalhe(f.rotulo, { Tipo: f.rotulo, Total: f.total })}
        />
    </CartaoGrafico>

    <CartaoGrafico titulo="Situação" rotulo="Diários de instrução por situação">
        <PieChart
            fatias={fatiasSituacao}
            centroTitulo={String(fatiasSituacao.reduce((s, f) => s + f.total, 0))}
            centroSubtitulo="diários"
            ariaLabel="Diários por situação"
            onselect={(f) => aoDetalhe(f.rotulo, { Situação: f.rotulo, Total: f.total })}
        />
    </CartaoGrafico>

    <CartaoGrafico titulo="Volume mensal" rotulo="Volume mensal de diários de instrução">
        <BarChart
            barras={volume.map((mes) => ({
                id: mes.rotulo,
                rotulo: mes.rotulo,
                valor: mes.total,
                detalhe: { Mês: mes.rotulo, Diários: mes.total },
            }))}
            ariaLabel="Volume mensal de diários"
            onselect={(b) => aoDetalhe(`Volume · ${b.rotulo}`, b.detalhe)}
        />
        <p class="sys-muted gs-grafico-nota">Últimos seis meses. Clique para detalhe.</p>
    </CartaoGrafico>

    <CartaoGrafico titulo="Progresso médio do fluxo" rotulo="Progresso médio do fluxo do diário por tipo">
        <BarChart
            barras={progresso.map((item) => ({
                id: item.rotulo,
                rotulo: item.rotulo,
                valor: item.valor,
                max: 100,
                detalhe: { Tipo: item.rotulo, Progresso: `${item.valor}%` },
            }))}
            ariaLabel="Progresso médio do fluxo do diário"
            sufixo="%"
            onselect={(b) => aoDetalhe(b.rotulo, b.detalhe)}
        />
        <p class="sys-muted gs-grafico-nota">Etapas concluídas em média, por tipo.</p>
    </CartaoGrafico>
</div>
