<script lang="ts">
    import ComparativoPeriodo from './ComparativoPeriodo.svelte';
    /** KPIs e gráficos do relatório de cursos acadêmicos (§1).
     *
     * Extraído do `RelatoriosPainel`: o pai passa as contagens do filtro
     * (e as fatias/carga já derivados) e o clique de qualquer gráfico volta
     * pelo `aoDetalhe`. O estilo das classes `gs-kpi*`/`gs-grafico*` vem do
     * `RelatoriosPainel` via `:global`.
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

    let {
        kpis,
        fatiasTipo,
        fatiasVinculo,
        carga,
        registrosComparacao,
        rotuloComparacao,
        aoDetalhe,
    }: {
        kpis: {
            cursos: number;
            comVinculo: number;
            projetos: number;
            curriculos: number;
            unidades: number;
            carga: number;
        };
        fatiasTipo: Fatia[];
        fatiasVinculo: Fatia[];
        carga: { rotulo: string; total: number }[];
        registrosComparacao: { timestamp: number; valor: number }[];
        rotuloComparacao: string;
        aoDetalhe: (titulo: string, dados?: Record<string, string | number | null> | null) => void;
    } = $props();
</script>

<section class="gs-kpis" aria-label="Indicadores dos cursos acadêmicos">
    <Kpi rotulo="Cursos acadêmicos" nota="Na seleção filtrada">{kpis.cursos}</Kpi>
    <Kpi rotulo="Com vínculo completo" nota="PPC, currículo, perfil e vínculos">{kpis.comVinculo}</Kpi>
    <Kpi rotulo="Projetos pedagógicos" nota="Distintos na seleção">{kpis.projetos}</Kpi>
    <Kpi rotulo="Currículos vinculados" nota="Um por vínculo do curso">{kpis.curriculos}</Kpi>
    <Kpi rotulo="Unidades no total" nota={`${kpis.carga} h somadas`}>{kpis.unidades}</Kpi>
</section>

<ComparativoPeriodo registros={registrosComparacao} rotulo={rotuloComparacao} />

<div class="gs-graficos">
    <CartaoGrafico titulo="Cursos por tipo">
        <PieChart
            fatias={fatiasTipo}
            centroTitulo={String(fatiasTipo.reduce((s, f) => s + f.total, 0))}
            centroSubtitulo="cursos"
            ariaLabel="Cursos por tipo"
            onselect={(f) => aoDetalhe(f.rotulo, { Tipo: f.rotulo, Total: f.total })}
        />
    </CartaoGrafico>

    <CartaoGrafico titulo="Cobertura de vínculo" rotulo="Cobertura do vínculo do curso">
        <PieChart
            fatias={fatiasVinculo}
            centroTitulo={String(fatiasVinculo.reduce((s, f) => s + f.total, 0))}
            centroSubtitulo="cursos"
            ariaLabel="Cobertura de vínculo"
            onselect={(f) => aoDetalhe(f.rotulo, { Vínculo: f.rotulo, Total: f.total })}
        />
    </CartaoGrafico>

    <CartaoGrafico titulo="Carga horária por curso" rotulo="Carga horária total por curso">
        <BarChart
            barras={carga.map((c) => ({
                id: c.rotulo,
                rotulo: c.rotulo,
                valor: c.total,
                detalhe: { Curso: c.rotulo, 'Carga (h)': c.total },
            }))}
            ariaLabel="Carga horária por curso"
            sufixo=" h"
            onselect={(b) => aoDetalhe(b.rotulo, b.detalhe)}
        />
    </CartaoGrafico>
</div>
