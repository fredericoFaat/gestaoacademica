<script lang="ts">
    /**
     * KPIs globais do painel (AGENTS.md §6: `.sys-cartao` + `.sys-cartao-corpo`).
     *
     * O estado atual aparece ao lado do volume do período: enquetes, informes e
     * fluxos pendentes são "agora"; publicações, listas, programações e
     * pareceres contam o que entrou no período escolhido.
     */
    import type { Kpis, Periodo } from './types';

    let { kpis, periodo }: { kpis: Kpis; periodo: Periodo } = $props();

    /** "no período" × "no histórico", conforme o seletor da tela. */
    let escopo = $derived(periodo.dias === 0 ? 'no histórico' : `em ${periodo.dias} dias`);
</script>

<section class="dash-kpis" aria-label="Indicadores globais">
    <article class="sys-cartao">
        <div class="sys-cartao-corpo">
            <p class="dash-kpi-rotulo">Enquetes ativas</p>
            <p class="dash-kpi-valor">{kpis.enquetesAtivas}</p>
            <p class="sys-muted dash-kpi-nota">Taxa média de {kpis.taxaMediaEnquete}%</p>
        </div>
    </article>
    <article class="sys-cartao">
        <div class="sys-cartao-corpo">
            <p class="dash-kpi-rotulo">Informes em fluxo</p>
            <p class="dash-kpi-valor">{kpis.informesAndamento}</p>
            <p class="sys-muted dash-kpi-nota">Fora do arquivamento</p>
        </div>
    </article>
    <article class="sys-cartao">
        <div class="sys-cartao-corpo">
            <p class="dash-kpi-rotulo">Publicações</p>
            <p class="dash-kpi-valor">{kpis.publicacoes}</p>
            <p class="sys-muted dash-kpi-nota">{escopo}</p>
        </div>
    </article>
    <article class="sys-cartao">
        <div class="sys-cartao-corpo">
            <p class="dash-kpi-rotulo">Listas de presença</p>
            <p class="dash-kpi-valor">{kpis.listas}</p>
            <p class="sys-muted dash-kpi-nota">Presença média de {kpis.taxaPresenca}%</p>
        </div>
    </article>
    <article class="sys-cartao">
        <div class="sys-cartao-corpo">
            <p class="dash-kpi-rotulo">Programações</p>
            <p class="dash-kpi-valor">{kpis.programacoes}</p>
            <p class="sys-muted dash-kpi-nota">{escopo}</p>
        </div>
    </article>
    <article class="sys-cartao">
        <div class="sys-cartao-corpo">
            <p class="dash-kpi-rotulo">Cursos com vínculo</p>
            <p class="dash-kpi-valor dash-valor-ok">{kpis.cursosVinculados}</p>
            <p class="sys-muted dash-kpi-nota">PPC, currículo, perfil e turmas</p>
        </div>
    </article>
    <article class="sys-cartao">
        <div class="sys-cartao-corpo">
            <p class="dash-kpi-rotulo">Fluxos pendentes</p>
            <p class="dash-kpi-valor dash-valor-atencao">{kpis.fluxosPendentes}</p>
            <p class="sys-muted dash-kpi-nota">Informes, publicações e listas</p>
        </div>
    </article>
    <article class="sys-cartao">
        <div class="sys-cartao-corpo">
            <p class="dash-kpi-rotulo">Pareceres</p>
            <p class="dash-kpi-valor">{kpis.pareceresPeriodo}</p>
            <p class="sys-muted dash-kpi-nota">{escopo}</p>
        </div>
    </article>
</section>

<style>
    .dash-kpis {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(11rem, 1fr));
        gap: 0.75rem;
    }

    .dash-kpis .sys-cartao-corpo {
        display: flex;
        flex-direction: column;
        gap: 0.15rem;
    }

    .dash-kpi-rotulo {
        margin: 0;
        font-size: 0.78rem;
        letter-spacing: 0.02em;
        text-transform: uppercase;
        color: var(--sys-muted);
    }

    .dash-kpi-valor {
        margin: 0;
        font-size: 1.6rem;
        font-weight: 700;
        line-height: 1.1;
        color: var(--sys-texto);
    }

    .dash-valor-ok {
        color: var(--color-success);
    }

    .dash-valor-atencao {
        color: var(--color-warning);
    }

    .dash-kpi-nota {
        margin: 0;
        font-size: 0.78rem;
    }
</style>
