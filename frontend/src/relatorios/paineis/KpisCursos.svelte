<script lang="ts">
    /** KPIs e gráficos do relatório de cursos acadêmicos (§1).
     *
     * Extraído do `RelatoriosPainel`: o pai passa as contagens do filtro
     * (e as fatias/carga já derivados) e o clique de qualquer gráfico volta
     * pelo `aoDetalhe`. O estilo das classes `gs-kpi*`/`gs-grafico*` vem do
     * `RelatoriosPainel` via `:global`.
     */
    import BarChart from '../../lib/graficos/BarChart.svelte';
    import PieChart from '../../lib/graficos/PieChart.svelte';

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
        aoDetalhe: (titulo: string, dados?: Record<string, string | number | null> | null) => void;
    } = $props();
</script>

<section class="gs-kpis" aria-label="Indicadores dos cursos acadêmicos">
    <article class="sys-cartao">
        <div class="sys-cartao-corpo">
            <p class="gs-kpi-rotulo">Cursos acadêmicos</p>
            <p class="gs-kpi-valor">{kpis.cursos}</p>
            <p class="sys-muted gs-kpi-nota">Na seleção filtrada</p>
        </div>
    </article>
    <article class="sys-cartao">
        <div class="sys-cartao-corpo">
            <p class="gs-kpi-rotulo">Com vínculo completo</p>
            <p class="gs-kpi-valor">{kpis.comVinculo}</p>
            <p class="sys-muted gs-kpi-nota">PPC, currículo, perfil e vínculos</p>
        </div>
    </article>
    <article class="sys-cartao">
        <div class="sys-cartao-corpo">
            <p class="gs-kpi-rotulo">Projetos pedagógicos</p>
            <p class="gs-kpi-valor">{kpis.projetos}</p>
            <p class="sys-muted gs-kpi-nota">Distintos na seleção</p>
        </div>
    </article>
    <article class="sys-cartao">
        <div class="sys-cartao-corpo">
            <p class="gs-kpi-rotulo">Currículos vinculados</p>
            <p class="gs-kpi-valor">{kpis.curriculos}</p>
            <p class="sys-muted gs-kpi-nota">Um por vínculo do curso</p>
        </div>
    </article>
    <article class="sys-cartao">
        <div class="sys-cartao-corpo">
            <p class="gs-kpi-rotulo">Unidades no total</p>
            <p class="gs-kpi-valor">{kpis.unidades}</p>
            <p class="sys-muted gs-kpi-nota">{kpis.carga} h somadas</p>
        </div>
    </article>
</section>

<div class="gs-graficos">
    <section class="sys-cartao gs-grafico" aria-label="Cursos por tipo">
        <div class="sys-cartao-corpo">
            <h3 class="gs-grafico-titulo">Cursos por tipo</h3>
            <PieChart
                fatias={fatiasTipo}
                centroTitulo={String(fatiasTipo.reduce((s, f) => s + f.total, 0))}
                centroSubtitulo="cursos"
                ariaLabel="Cursos por tipo"
                onselect={(f) => aoDetalhe(f.rotulo, { Tipo: f.rotulo, Total: f.total })}
            />
        </div>
    </section>

    <section class="sys-cartao gs-grafico" aria-label="Cobertura do vínculo do curso">
        <div class="sys-cartao-corpo">
            <h3 class="gs-grafico-titulo">Cobertura de vínculo</h3>
            <PieChart
                fatias={fatiasVinculo}
                centroTitulo={String(fatiasVinculo.reduce((s, f) => s + f.total, 0))}
                centroSubtitulo="cursos"
                ariaLabel="Cobertura de vínculo"
                onselect={(f) => aoDetalhe(f.rotulo, { Vínculo: f.rotulo, Total: f.total })}
            />
        </div>
    </section>

    <section class="sys-cartao gs-grafico" aria-label="Carga horária total por curso">
        <div class="sys-cartao-corpo">
            <h3 class="gs-grafico-titulo">Carga horária por curso</h3>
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
        </div>
    </section>
</div>
