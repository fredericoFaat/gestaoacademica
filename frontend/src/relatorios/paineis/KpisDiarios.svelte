<script lang="ts">
    /** Cartão e gráficos do relatório de diários de instrução (§1).
     *
     * Extraído do `RelatoriosPainel`: no diário o cartão do Dashboard saiu do
     * painel de atalhos e fica acima dos gráficos, com os números do filtro.
     * O estilo das classes `gs-grafico*` vem do `RelatoriosPainel` via
     * `:global`.
     */
    import BarChart from '../../lib/graficos/BarChart.svelte';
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
        aoDetalhe: (titulo: string, dados?: Record<string, string | number | null> | null) => void;
    } = $props();
</script>

<!-- Cartão movido do Dashboard: resumo do filtro acima dos gráficos. -->
<CardDiarios {kpis} />

<div class="gs-graficos">
    <section class="sys-cartao gs-grafico" aria-label="Diários de instrução por tipo">
        <div class="sys-cartao-corpo">
            <h3 class="gs-grafico-titulo">Por tipo</h3>
            <PieChart
                fatias={fatiasTipo}
                centroTitulo={String(fatiasTipo.reduce((s, f) => s + f.total, 0))}
                centroSubtitulo="diários"
                ariaLabel="Diários por tipo"
                onselect={(f) => aoDetalhe(f.rotulo, { Tipo: f.rotulo, Total: f.total })}
            />
        </div>
    </section>

    <section class="sys-cartao gs-grafico" aria-label="Diários de instrução por situação">
        <div class="sys-cartao-corpo">
            <h3 class="gs-grafico-titulo">Situação</h3>
            <PieChart
                fatias={fatiasSituacao}
                centroTitulo={String(fatiasSituacao.reduce((s, f) => s + f.total, 0))}
                centroSubtitulo="diários"
                ariaLabel="Diários por situação"
                onselect={(f) => aoDetalhe(f.rotulo, { Situação: f.rotulo, Total: f.total })}
            />
        </div>
    </section>

    <section class="sys-cartao gs-grafico" aria-label="Volume mensal de diários de instrução">
        <div class="sys-cartao-corpo">
            <h3 class="gs-grafico-titulo">Volume mensal</h3>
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
        </div>
    </section>

    <section class="sys-cartao gs-grafico" aria-label="Progresso médio do fluxo do diário por tipo">
        <div class="sys-cartao-corpo">
            <h3 class="gs-grafico-titulo">Progresso médio do fluxo</h3>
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
        </div>
    </section>
</div>
