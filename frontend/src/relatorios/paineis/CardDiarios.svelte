<script lang="ts">
    /**
     * Indicadores do relatório de diários de instrução (AGENTS.md §1).
     *
     * Era o cartão consolidado que veio do Dashboard e agora adota o mesmo
     * desenho do relatório de listas de presença: cinco cartões de KPI
     * separados, no topo do relatório, com os números do filtro (tipo e
     * situação) calculados por quem monta a tela (`kpisDiario`). Só apresenta;
     * a lista completa é o `PainelDiarios` logo abaixo, por isso não repete a
     * tabela. O componente mantém o nome da importação em `KpisDiarios`.
     */
    import Kpi from './Kpi.svelte';

    let {
        kpis,
    }: {
        kpis: {
            total: number;
            andamento: number;
            arquivados: number;
            estudantes: number;
            eventos: number;
            progresso: number;
        };
    } = $props();
</script>

<section class="gs-kpis" aria-label="Indicadores dos diários de instrução">
    <Kpi rotulo="Diários no filtro" nota={`${kpis.progresso}% do fluxo concluído`}>{kpis.total}</Kpi>
    <Kpi rotulo="Em andamento" nota="Aguardando análise ou arquivamento">{kpis.andamento}</Kpi>
    <Kpi rotulo="Arquivados" nota="Fluxo encerrado">{kpis.arquivados}</Kpi>
    <Kpi rotulo="Discentes observados" nota="Somados nos diários do filtro">{kpis.estudantes}</Kpi>
    <Kpi rotulo="Eventos" nota="Somados nos diários do filtro">{kpis.eventos}</Kpi>
</section>
