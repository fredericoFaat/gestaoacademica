<script lang="ts">
    /**
     * KPIs globais do painel (AGENTS.md §6: o tile é o `paineis/Kpi.svelte`).
     *
     * O estado atual aparece ao lado do volume do período: enquetes, informes e
     * fluxos pendentes são "agora"; avisos, listas, programações e
     * pareceres contam o que entrou no período escolhido. A grade `.gs-kpis` e
     * a tipografia `gs-kpi-*` são as mesmas dos painéis por modalidade.
     */
    import Kpi from '../paineis/Kpi.svelte';
    import type { Kpis, Periodo } from './types';

    let { kpis, periodo }: { kpis: Kpis; periodo: Periodo } = $props();

    /** "no período" × "no histórico", conforme o seletor da tela. */
    let escopo = $derived(periodo.dias === 0 ? 'no histórico' : `em ${periodo.dias} dias`);
</script>

<section class="gs-kpis" aria-label="Indicadores globais">
    <Kpi rotulo="Enquetes ativas" nota={`Taxa média de ${kpis.taxaMediaEnquete}%`}>
        {kpis.enquetesAtivas}
    </Kpi>
    <Kpi rotulo="Informes em fluxo" nota="Fora do arquivamento">{kpis.informesAndamento}</Kpi>
    <Kpi rotulo="Avisos" nota={escopo}>{kpis.publicacoes}</Kpi>
    <Kpi rotulo="Listas de presença" nota={`Presença média de ${kpis.taxaPresenca}%`}>
        {kpis.listas}
    </Kpi>
    <Kpi rotulo="Programações" nota={escopo}>{kpis.programacoes}</Kpi>
    <Kpi rotulo="Cursos com vínculo" nota="PPC, currículo, perfil e turmas"
        classeValor="dash-valor-ok">{kpis.cursosVinculados}</Kpi>
    <Kpi rotulo="Fluxos pendentes" nota="Informes, avisos e listas"
        classeValor="dash-valor-atencao">{kpis.fluxosPendentes}</Kpi>
    <Kpi rotulo="Pareceres" nota={escopo}>{kpis.pareceresPeriodo}</Kpi>
</section>

<style>
    /* Cor do valor: o tile é de outro componente, então o seletor é global. */
    :global(.dash-valor-ok) {
        color: var(--color-success);
    }

    :global(.dash-valor-atencao) {
        color: var(--color-warning);
    }
</style>
