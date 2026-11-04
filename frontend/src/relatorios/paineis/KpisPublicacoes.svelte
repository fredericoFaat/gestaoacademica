<script lang="ts">
    /** KPIs e gráficos do relatório de avisos (§1).
     *
     * Extraído do `RelatoriosPainel`: o pai passa as contagens do filtro
     * (e as fatias/volume/tempo já derivados) e o clique de qualquer
     * gráfico volta pelo `aoDetalhe`. O estilo das classes `gs-kpi*`/
     * `gs-grafico*` vem do `RelatoriosPainel` via `:global`.
     */
    import BarChart from '../../lib/graficos/BarChart.svelte';
    import PieChart from '../../lib/graficos/PieChart.svelte';
    import { SEM_DATA } from '../../lib/datas';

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
        aoDetalhe: (titulo: string, dados?: Record<string, string | number | null> | null) => void;
    } = $props();
</script>

<section class="gs-kpis" aria-label="Indicadores dos avisos">
    <article class="sys-cartao">
        <div class="sys-cartao-corpo">
            <p class="gs-kpi-rotulo">Total de avisos</p>
            <p class="gs-kpi-valor">{kpis.total}</p>
            <p class="sys-muted gs-kpi-nota">{kpis.progresso}% do fluxo concluído</p>
        </div>
    </article>
    <article class="sys-cartao">
        <div class="sys-cartao-corpo">
            <p class="gs-kpi-rotulo">Em andamento</p>
            <p class="gs-kpi-valor">{kpis.andamento}</p>
            <p class="sys-muted gs-kpi-nota">Aguardando análise ou arquivamento</p>
        </div>
    </article>
    <article class="sys-cartao">
        <div class="sys-cartao-corpo">
            <p class="gs-kpi-rotulo">Arquivadas</p>
            <p class="gs-kpi-valor">{kpis.arquivadas}</p>
            <p class="sys-muted gs-kpi-nota">Fluxo encerrado</p>
        </div>
    </article>
    <article class="sys-cartao">
        <div class="sys-cartao-corpo">
            <p class="gs-kpi-rotulo">Pareceres médios</p>
            <p class="gs-kpi-valor">{kpis.pareceresMedios}</p>
            <p class="sys-muted gs-kpi-nota">Por aviso</p>
        </div>
    </article>
    <article class="sys-cartao">
        <div class="sys-cartao-corpo">
            <p class="gs-kpi-rotulo">Tempo médio no fluxo</p>
            <p class="gs-kpi-valor">
                {kpis.tempoMedio === null ? SEM_DATA : `${kpis.tempoMedio} d`}
            </p>
            <p class="sys-muted gs-kpi-nota">Da criação à última conclusão</p>
        </div>
    </article>
</section>

<div class="gs-graficos">
    <section class="sys-cartao gs-grafico" aria-label="Avisos por tipo">
        <div class="sys-cartao-corpo">
            <h3 class="gs-grafico-titulo">Por tipo</h3>
            <PieChart
                fatias={fatiasTipo}
                centroTitulo={String(fatiasTipo.reduce((s, f) => s + f.total, 0))}
                centroSubtitulo="avisos"
                ariaLabel="Avisos por tipo"
                onselect={(f) => aoDetalhe(f.rotulo, { Tipo: f.rotulo, Total: f.total })}
            />
        </div>
    </section>

    <section class="sys-cartao gs-grafico" aria-label="Avisos por situação">
        <div class="sys-cartao-corpo">
            <h3 class="gs-grafico-titulo">Situação</h3>
            <PieChart
                fatias={fatiasSituacao}
                centroTitulo={String(fatiasSituacao.reduce((s, f) => s + f.total, 0))}
                centroSubtitulo="avisos"
                ariaLabel="Avisos por situação"
                onselect={(f) => aoDetalhe(f.rotulo, { Situação: f.rotulo, Total: f.total })}
            />
        </div>
    </section>

    <section class="sys-cartao gs-grafico" aria-label="Volume mensal de avisos">
        <div class="sys-cartao-corpo">
            <h3 class="gs-grafico-titulo">Volume mensal</h3>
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
        </div>
    </section>

    <section class="sys-cartao gs-grafico" aria-label="Tempo médio até o arquivamento por tipo">
        <div class="sys-cartao-corpo">
            <h3 class="gs-grafico-titulo">Tempo até o arquivamento</h3>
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
        </div>
    </section>
</div>
