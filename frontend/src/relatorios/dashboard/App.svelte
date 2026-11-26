<script lang="ts">
    /**
     * Dashboard: painel executivo do card do Relatório (AGENTS.md §1).
     *
     * Uma única chamada (`dashboard_resumo`) traz KPIs, séries e alertas; o painel
     * atualiza sozinho a cada 30s enquanto estiver visível. Os detalhes continuam
     * no Relatório, alcançados pelos atalhos.
     */
    import { onMount } from 'svelte';
    import { operationApi } from '../../lib/api';
    import type { ConfigApp } from '../../lib/mount';
    import ResumoExecutivo from './ResumoExecutivo.svelte';
    import GraficosPrincipais from './GraficosPrincipais.svelte';
    import CadastrosResumo from './CadastrosResumo.svelte';
    import IndicadoresAcademicos from './IndicadoresAcademicos.svelte';
    import FluxosPendentes from './FluxosPendentes.svelte';
    import type { ResumoDashboard } from './types';
    import Alerta from '../../lib/ui/Alerta.svelte';
    import CartaoPainel from './CartaoPainel.svelte';

    let { config }: { config: ConfigApp } = $props();

    /** O painel atualiza sozinho enquanto a aba está visível. */
    const INTERVALO_ATUALIZACAO = 30000;

    const PERIODOS = [
        { dias: 7, rotulo: 'Últimos 7 dias' },
        { dias: 30, rotulo: 'Últimos 30 dias' },
        { dias: 90, rotulo: 'Últimos 90 dias' },
        { dias: 365, rotulo: 'Último ano' },
        { dias: 0, rotulo: 'Todo o histórico' },
    ];

    let relatoriosUrl = $derived(String(config.relatoriosUrl ?? ''));
    let relatorioMensalUrl = $derived(String(config.relatorioMensalUrl ?? ''));
    let textoVazio = $derived(String(config.textoVazio ?? 'Nenhum dado disponível para o dashboard.'));

    let dias = $state(30);
    let resumo = $state<ResumoDashboard | null>(null);
    let erro = $state('');
    let carregando = $state(true);
    let atualizadoEm = $state(0);
    let agora = $state(Math.floor(Date.now() / 1000));
    let carregandoUsuario = $state(false);

    /** Busca o resumo; `silencioso` mantém o painel na tela durante o refresh. */
    async function carregar(silencioso = false): Promise<void> {
        if (!silencioso) {
            carregando = true;
        }
        const resposta = await operationApi<ResumoDashboard>(
            config.apiUrl,
            config.sesskey,
            'dashboard_resumo',
            { dias },
        );
        carregando = false;
        if (!resposta.ok) {
            erro = resposta.error;
            return;
        }
        erro = '';
        resumo = {
            areasDisponiveis: resposta.areasDisponiveis,
            academico: resposta.academico ?? null,
            periodo: resposta.periodo,
            kpis: resposta.kpis,
            cadastros: resposta.cadastros,
            volumeModalidade: resposta.volumeModalidade,
            volumePeriodo: resposta.volumePeriodo ?? {},
            taxaEnqueteSerie: resposta.taxaEnqueteSerie,
            fluxosPorEtapa: resposta.fluxosPorEtapa,
            fluxosPendentes: resposta.fluxosPendentes,
            gargalos: resposta.gargalos ?? [],
            pendenciasCriticas: resposta.pendenciasCriticas ?? 0,
            pendenciasAtencao: resposta.pendenciasAtencao ?? 0,
            cargaCursos: resposta.cargaCursos,
            eventosDiaSemana: resposta.eventosDiaSemana,
            presenca: resposta.presenca,
            alertas: resposta.alertas,
            alertasFrequenciaTotal: resposta.alertasFrequenciaTotal ?? null,
            alertasFrequenciaAbaixo: resposta.alertasFrequenciaAbaixo ?? null,
            integracaoProgramacaoDiario: resposta.integracaoProgramacaoDiario ?? null,
        };
        atualizadoEm = Math.floor(Date.now() / 1000);
    }

    /** Troca o período e recarrega com o indicador do botão. */
    async function trocarPeriodo(valor: number): Promise<void> {
        dias = valor;
        carregandoUsuario = true;
        await carregar(true);
        carregandoUsuario = false;
    }

    /**
     * Cards de presença e de taxa média só entram quando há registro no período:
     * sem lista de presença o total é 0 e sem enquete ativa a média seria 0%.
     */
    let temPresenca = $derived((resumo?.presenca.total ?? 0) > 0);
    let temTaxaEnquete = $derived((resumo?.kpis.enquetesAtivas ?? 0) > 0);

    /** Texto do "atualizado há": relógio curto, sem piscar a cada segundo. */
    let atualizadoHa = $derived.by(() => {
        if (!atualizadoEm) {
            return 'Ainda não atualizado';
        }
        const segundos = Math.max(0, agora - atualizadoEm);
        if (segundos < 10) {
            return 'Atualizado agora';
        }
        if (segundos < 60) {
            return `Atualizado há ${segundos}s`;
        }
        const minutos = Math.floor(segundos / 60);
        return minutos === 1 ? 'Atualizado há 1 min' : `Atualizado há ${minutos} min`;
    });

    onMount(() => {
        void carregar();

        const atualizacao = window.setInterval(() => {
            if (document.visibilityState === 'visible') {
                void carregar(true);
            }
        }, INTERVALO_ATUALIZACAO);

        const relogio = window.setInterval(() => {
            agora = Math.floor(Date.now() / 1000);
        }, 5000);

        // Voltou para a aba depois do intervalo: recarrega para não mostrar um
        // painel velho, mesmo que o intervalo tenha ficado suspenso.
        const aoVoltar = () => {
            if (document.visibilityState === 'visible'
                && Math.floor(Date.now() / 1000) - atualizadoEm >= INTERVALO_ATUALIZACAO / 1000) {
                void carregar(true);
            }
        };
        document.addEventListener('visibilitychange', aoVoltar);

        return () => {
            window.clearInterval(atualizacao);
            window.clearInterval(relogio);
            document.removeEventListener('visibilitychange', aoVoltar);
        };
    });
</script>

<div class="dash-app">
    <div class="dash-controles">
        <label class="dash-controle">
            <span class="sys-label">Período</span>
            <select class="sys-selecao sys-selecao-sm" value={dias}
                onchange={(evento) => void trocarPeriodo(Number(evento.currentTarget.value))}>
                {#each PERIODOS as periodo (periodo.dias)}
                    <option value={periodo.dias}>{periodo.rotulo}</option>
                {/each}
            </select>
        </label>
        <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm"
            onclick={() => void trocarPeriodo(dias)} disabled={carregandoUsuario}
            aria-busy={carregandoUsuario}>
            Atualizar
        </button>
        {#if relatorioMensalUrl}
            <a class="sys-botao sys-botao-primario sys-botao-sm" href={relatorioMensalUrl}>
                Relatório mensal de gestão
            </a>
        {/if}
        <span class="sys-muted dash-atualizado" role="status">{atualizadoHa}</span>
    </div>

    {#if erro}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {/if}

    {#if !resumo && carregando}
        <p class="sys-muted dash-carregando" role="status">Carregando o painel…</p>
    {:else if !resumo}
        <p class="sys-vazio">{textoVazio}</p>
    {:else}
        <!-- 1. Visão executiva consolidada das oito áreas -->
        <ResumoExecutivo
            kpis={resumo.kpis}
            alertas={resumo.alertas}
            alertasFrequenciaTotal={resumo.alertasFrequenciaTotal}
            alertasFrequenciaAbaixo={resumo.alertasFrequenciaAbaixo}
            gargalos={resumo.gargalos}
            pendenciasCriticas={resumo.pendenciasCriticas}
            pendenciasAtencao={resumo.pendenciasAtencao}
            integracao={resumo.integracaoProgramacaoDiario}
            areasDisponiveis={resumo.areasDisponiveis}
            {relatoriosUrl}
        />

        <!-- 2. Gráficos analíticos de volume, resposta, fluxo, carga e presença -->
        <GraficosPrincipais {resumo} />

        <!-- 3. Presença e o anel da taxa média de enquetes, lado a lado.
             Sem registros no período, o card correspondente não aparece. -->
        {#if temPresenca || temTaxaEnquete}
        <div class="dash-grid-2" class:dash-grid-unico={!(temPresenca && temTaxaEnquete)}>
            {#if temPresenca}
            <CartaoPainel titulo="Presença" id="dash-presenca-titulo">
                <div class="dash-presenca-numeros">
                    <div>
                        <span class="dash-numero-grande">{resumo.presenca.presentes}</span>
                        <span class="sys-muted">Presentes</span>
                    </div>
                    <div>
                        <span class="dash-numero-grande">{resumo.presenca.ausentes}</span>
                        <span class="sys-muted">Ausentes</span>
                    </div>
                    <div>
                        <span class="dash-numero-grande">{resumo.presenca.comMotivo}</span>
                        <span class="sys-muted">Com motivo</span>
                    </div>
                </div>
                {#if resumo.presenca.total > 0}
                    <div class="dash-barra" role="presentation">
                        <div class="dash-barra-preenchida"
                            style:width={`${(resumo.presenca.presentes / resumo.presenca.total) * 100}%`}></div>
                    </div>
                {/if}
                <p class="sys-muted dash-presenca-taxa">
                    Taxa de presença: <strong>{resumo.kpis.taxaPresenca}%</strong>
                    · Retificadas: <strong>{resumo.presenca.retificadas ?? 0}</strong>
                    · Com observação: <strong>{resumo.presenca.comObservacao ?? 0}</strong>
                </p>
                <!-- Ausências por motivo (marcação efetiva, já com as retificações). -->
                {#if (resumo.presenca.porMotivo ?? []).length > 0}
                    <ul class="dash-motivos" aria-label="Ausências por motivo">
                        {#each resumo.presenca.porMotivo ?? [] as motivo (motivo.id)}
                            <li>
                                <span>{motivo.rotulo}</span>
                                <strong>{motivo.quantidade}</strong>
                                <span class="sys-muted">
                                    ({resumo.presenca.ausentes > 0
                                        ? Math.round((motivo.quantidade * 100) / resumo.presenca.ausentes) : 0}%)
                                </span>
                            </li>
                        {/each}
                    </ul>
                {/if}
            </CartaoPainel>
            {/if}

            {#if temTaxaEnquete}
            <CartaoPainel titulo="Taxa média de enquetes" id="dash-taxa-titulo">
                <div class="dash-anel-centro">
                    <div class="dash-anel" style:--p={resumo.kpis.taxaMediaEnquete}
                        role="img" aria-label={`Taxa média de ${resumo.kpis.taxaMediaEnquete}%`}>
                        <span class="dash-anel-valor">{resumo.kpis.taxaMediaEnquete}%</span>
                    </div>
                    <p class="sys-muted dash-anel-nota">
                        Média das enquetes no período selecionado.
                    </p>
                </div>
            </CartaoPainel>
            {/if}
        </div>
        {/if}

        <!-- 4. Notas, situação acadêmica, gestão de conteúdo e análise cognitiva -->
        {#if resumo.academico}
            <IndicadoresAcademicos academico={resumo.academico} />
        {/if}

        <!-- 5. Fluxos pendentes e cadastros da gestão, lado a lado -->
        <div class="dash-grid-2">
            <FluxosPendentes fluxos={resumo.fluxosPendentes} {relatoriosUrl} />
            <CadastrosResumo cadastros={resumo.cadastros} />
        </div>
    {/if}
</div>

<style>
    .dash-app {
        display: flex;
        flex-direction: column;
        gap: 1rem;
    }

    .dash-controles {
        display: flex;
        align-items: flex-end;
        gap: 0.6rem;
        flex-wrap: wrap;
    }

    .dash-controle {
        display: flex;
        flex-direction: column;
        gap: 0.2rem;
    }

    .dash-controle .sys-label {
        margin: 0;
        font-size: 0.75rem;
    }

    .dash-atualizado {
        font-size: 0.78rem;
        margin-left: auto;
    }

    .dash-carregando {
        margin: 0;
    }

    /* Duas colunas no desktop (grid de cards do painel) e uma no mobile. */
    .dash-grid-2 {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 1rem;
        align-items: start;
    }

    /* Um card só não fica na metade da linha. */
    .dash-grid-2.dash-grid-unico {
        grid-template-columns: 1fr;
    }

    .dash-presenca-numeros {
        display: flex;
        flex-wrap: wrap;
        gap: 1.5rem;
    }

    .dash-presenca-numeros > div {
        display: flex;
        flex-direction: column;
        gap: 0.15rem;
    }

    .dash-numero-grande {
        font-size: 1.45rem;
        font-weight: 700;
        font-variant-numeric: tabular-nums;
        line-height: 1.1;
        color: var(--sys-brand);
    }

    .dash-barra {
        height: 8px;
        margin: 0.9rem 0 0.5rem;
        border-radius: 999px;
        overflow: hidden;
        background: var(--color-base-200);
    }

    .dash-barra-preenchida {
        height: 100%;
        border-radius: 999px;
        background: var(--color-success);
        transition: width 0.4s ease;
    }

    .dash-motivos {
        display: grid;
        gap: 0.25rem;
        margin: 0.5rem 0 0;
        padding: 0;
        list-style: none;
        font-size: 0.85rem;
    }
    .dash-motivos li {
        display: flex;
        gap: 0.4rem;
        align-items: baseline;
    }
    .dash-motivos li span:first-child {
        flex: 1;
    }
    .dash-presenca-taxa {
        margin: 0;
        font-size: 0.8rem;
    }

    /* Anel da taxa média: conic-gradient só com os tokens do tema. */
    .dash-anel-centro {
        display: grid;
        justify-items: center;
        gap: 0.75rem;
    }

    .dash-anel {
        width: 7.5rem;
        height: 7.5rem;
        border-radius: 50%;
        display: grid;
        place-items: center;
        position: relative;
        background: conic-gradient(
            var(--sys-brand) calc(var(--p) * 1%),
            var(--color-base-200) 0
        );
    }

    .dash-anel::before {
        content: '';
        position: absolute;
        inset: 12px;
        border-radius: 50%;
        background: var(--sys-superficie);
    }

    .dash-anel-valor {
        position: relative;
        font-size: 1.45rem;
        font-weight: 700;
        font-variant-numeric: tabular-nums;
    }

    .dash-anel-nota {
        margin: 0;
        font-size: 0.8rem;
        text-align: center;
    }

    @media (prefers-reduced-motion: reduce) {
        .dash-barra-preenchida {
            transition: none;
        }
    }

    @media (max-width: 900px) {
        .dash-grid-2 {
            grid-template-columns: 1fr;
        }

        .dash-atualizado {
            margin-left: 0;
        }
    }
</style>
