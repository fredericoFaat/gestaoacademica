<script lang="ts">
    /** KPIs e gráficos do relatório de enquetes (AGENTS.md §1).
     *
     * Extraído do `RelatoriosPainel`: o pai passa as contagens do filtro
     * (e as fatias/volume já derivados) e o clique de qualquer gráfico
     * volta pelo `aoDetalhe`. O estilo das classes `gs-kpi*`/`gs-grafico*`
     * vem do `RelatoriosPainel` via `:global`.
     */
    import BarChart from '../../lib/graficos/BarChart.svelte';
    import PieChart from '../../lib/graficos/PieChart.svelte';
    import type { Barra as BarraPadrao } from '../../lib/graficos/types';
    import { SEM_DATA } from '../../lib/datas';
    import { classeTaxa } from '../comum';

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
        aoDetalhe: (titulo: string, dados?: Record<string, string | number | null> | null) => void;
    } = $props();
</script>

<section class="gs-kpis" aria-label="Indicadores das enquetes">
    <article class="sys-cartao">
        <div class="sys-cartao-corpo">
            <p class="gs-kpi-rotulo">Total de enquetes</p>
            <p class="gs-kpi-valor">{kpis.total}</p>
            <p class="sys-muted gs-kpi-nota">{kpis.andamento} em andamento</p>
        </div>
    </article>
    <article class="sys-cartao">
        <div class="sys-cartao-corpo">
            <p class="gs-kpi-rotulo">Em andamento</p>
            <p class="gs-kpi-valor">{kpis.andamento}</p>
            <p class="sys-muted gs-kpi-nota">Fora do arquivamento</p>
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
            <p class="gs-kpi-rotulo">Taxa média de resposta</p>
            <p class="gs-kpi-valor {classeTaxa(kpis.taxaMedia)}">
                {kpis.taxaMedia}%
            </p>
            <p class="sys-muted gs-kpi-nota">Consolidada: {kpis.taxaGeral}%</p>
        </div>
    </article>
    <article class="sys-cartao">
        <div class="sys-cartao-corpo">
            <p class="gs-kpi-rotulo">Respostas totais</p>
            <p class="gs-kpi-valor">{kpis.respondidos}</p>
            <p class="sys-muted gs-kpi-nota">de {kpis.enviados} encaminhamentos</p>
        </div>
    </article>
    <article class="sys-cartao">
        <div class="sys-cartao-corpo">
            <p class="gs-kpi-rotulo">Tempo médio no fluxo</p>
            <p class="gs-kpi-valor">
                {kpis.tempoMedio === null ? SEM_DATA : `${kpis.tempoMedio} d`}
            </p>
            <p class="sys-muted gs-kpi-nota">Da criação ao arquivamento</p>
        </div>
    </article>
</section>

<div class="gs-graficos">
    <section class="sys-cartao gs-grafico" aria-label="Taxa de resposta por enquete">
        <div class="sys-cartao-corpo">
            <h3 class="gs-grafico-titulo">Taxa de resposta por enquete</h3>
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
        </div>
    </section>

    <section class="sys-cartao gs-grafico" aria-label="Enquetes por tipo">
        <div class="sys-cartao-corpo">
            <h3 class="gs-grafico-titulo">Enquetes por tipo</h3>
            <PieChart
                fatias={fatiasTipo}
                centroTitulo={String(kpis.total)}
                centroSubtitulo="enquetes"
                ariaLabel="Enquetes por tipo"
                onselect={(f) => aoDetalhe(f.rotulo, { Tipo: f.rotulo, Total: f.total })}
            />
        </div>
    </section>

    <section class="sys-cartao gs-grafico" aria-label="Volume de respostas nos últimos seis meses">
        <div class="sys-cartao-corpo">
            <h3 class="gs-grafico-titulo">Volume de respostas</h3>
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
        </div>
    </section>

    <section class="sys-cartao gs-grafico" aria-label="Distribuição das enquetes por situação">
        <div class="sys-cartao-corpo">
            <h3 class="gs-grafico-titulo">Andamento × arquivadas</h3>
            <PieChart
                fatias={fatiasSituacao}
                centroTitulo={String(kpis.total)}
                centroSubtitulo="enquetes"
                ariaLabel="Andamento versus arquivadas"
                onselect={(f) => aoDetalhe(f.rotulo, { Situação: f.rotulo, Total: f.total })}
            />
        </div>
    </section>
</div>
