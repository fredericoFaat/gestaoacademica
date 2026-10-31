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
    import KpiCards from './KpiCards.svelte';
    import GraficosPrincipais from './GraficosPrincipais.svelte';
    import AtalhosRelatorios from './AtalhosRelatorios.svelte';
    import CardDiarios from './CardDiarios.svelte';
    import FluxosPendentes from './FluxosPendentes.svelte';
    import AlertasPainel from './AlertasPainel.svelte';
    import type { ResumoDashboard } from './types';

    let {
        config,
        aoAbrirRelatorio,
    }: {
        config: ConfigApp;
        /** Abre o relatório da modalidade no painel, sem recarregar a página. */
        aoAbrirRelatorio?: (evento: MouseEvent, modo: 'enquete' | 'informe' | 'publicacao' | 'lista_presenca' | 'programacao' | 'curso') => void;
    } = $props();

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
            periodo: resposta.periodo,
            kpis: resposta.kpis,
            diarios: resposta.diarios,
            volumeModalidade: resposta.volumeModalidade,
            taxaEnqueteSerie: resposta.taxaEnqueteSerie,
            fluxosPorEtapa: resposta.fluxosPorEtapa,
            fluxosPendentes: resposta.fluxosPendentes,
            cargaCursos: resposta.cargaCursos,
            eventosDiaSemana: resposta.eventosDiaSemana,
            presenca: resposta.presenca,
            alertas: resposta.alertas,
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
            <select class="sys-select sys-select-sm" value={dias}
                onchange={(evento) => void trocarPeriodo(Number(evento.currentTarget.value))}>
                {#each PERIODOS as periodo (periodo.dias)}
                    <option value={periodo.dias}>{periodo.rotulo}</option>
                {/each}
            </select>
        </label>
        <button type="button" class="sys-btn sys-btn-outline sys-btn-sm"
            onclick={() => void trocarPeriodo(dias)} disabled={carregandoUsuario}
            aria-busy={carregandoUsuario}>
            Atualizar
        </button>
        <span class="sys-muted dash-atualizado" role="status">{atualizadoHa}</span>
    </div>

    {#if erro}
        <div class="sys-alert sys-alert-error" role="alert">{erro}</div>
    {/if}

    {#if !resumo && carregando}
        <p class="sys-muted dash-carregando" role="status">Carregando o painel…</p>
    {:else if !resumo}
        <p class="sys-vazio">{textoVazio}</p>
    {:else}
        <KpiCards kpis={resumo.kpis} periodo={resumo.periodo} />

        <CardDiarios diarios={resumo.diarios} {relatoriosUrl} />

        <GraficosPrincipais {resumo} />

        <AtalhosRelatorios {relatoriosUrl} kpis={resumo.kpis} {aoAbrirRelatorio} />

        <div class="dash-paineis">
            <FluxosPendentes fluxos={resumo.fluxosPendentes} {relatoriosUrl} />
            <AlertasPainel alertas={resumo.alertas} />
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

    .dash-paineis {
        display: grid;
        grid-template-columns: minmax(0, 2fr) minmax(0, 1fr);
        gap: 0.75rem;
    }

    .dash-carregando {
        margin: 0;
    }

    @media (max-width: 900px) {
        .dash-paineis {
            grid-template-columns: 1fr;
        }

        .dash-atualizado {
            margin-left: 0;
        }
    }
</style>
