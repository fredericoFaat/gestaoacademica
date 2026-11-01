<script lang="ts">
    /**
     * Gráficos principais do Dashboard — padronizados.
     *
     * Componentes reutilizáveis em `lib/graficos` (pizza/donut, barras,
     * teia de aranha). Clique em fatia, barra ou ponto abre o painel de
     * detalhe abaixo do gráfico. Sem biblioteca externa (§6 AGENTS).
     */
    import { DIAS_SEMANA } from '../../lib/calendario';
    import { SEM_DATA } from '../../lib/datas';
    import PieChart from '../../lib/graficos/PieChart.svelte';
    import BarChart from '../../lib/graficos/BarChart.svelte';
    import RadarChart from '../../lib/graficos/RadarChart.svelte';
    import DetalheGrafico from '../../lib/graficos/DetalheGrafico.svelte';
    import type { Fatia, Barra, SerieRadar } from '../../lib/graficos/types';
    import type { Modalidade, ResumoDashboard } from './types';

    let { resumo }: { resumo: ResumoDashboard } = $props();

    const MODALIDADE_ROTULO: Record<Modalidade, string> = {
        enquete: 'Enquete',
        informe: 'Informe',
        publicacao: 'Publicação',
        lista_presenca: 'Lista de presença',
        diario: 'Diário de instrução',
    };

    const PALETA = [
        'var(--sys-brand)',
        'var(--sys-acento)',
        'color-mix(in oklab, var(--sys-brand) 62%, white)',
        'color-mix(in oklab, var(--sys-brand) 32%, white)',
    ];

    const MESES_CURTOS = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];

    function rotuloMes(timestamp: number): string {
        return MESES_CURTOS[new Date(timestamp * 1000).getMonth()];
    }

    function rotuloEtapa(ordem: number, tipo: string): string {
        if (!ordem) return 'Sem etapa';
        return `Etapa ${ordem} · ${tipo === 'analise' ? 'Análise' : 'Arquivamento'}`;
    }

    // --- Volume por modalidade (colunas empilhadas simplificadas como barras totais clicáveis) ---
    let volume = $derived.by(() =>
        resumo.volumeModalidade.meses.map((mes) => ({
            mes: mes.mes,
            totais: mes.totais,
            total: resumo.volumeModalidade.modalidades.reduce(
                (soma, modalidade) => soma + (mes.totais[modalidade] ?? 0),
                0,
            ),
        })),
    );
    let maiorVolume = $derived(Math.max(1, ...volume.map((mes) => mes.total)));

    // --- Taxa de resposta (série) ---
    let serieTaxa = $derived.by(() =>
        resumo.taxaEnqueteSerie.map((mes) => ({
            mes: mes.mes,
            enviados: mes.enviados,
            respondidos: mes.respondidos,
            taxa: mes.enviados > 0 ? Math.min(100, Math.round((mes.respondidos / mes.enviados) * 100)) : null,
        })),
    );
    let pontosTaxa = $derived.by(() => {
        const validos = serieTaxa
            .map((mes, indice) => ({ ...mes, indice }))
            .filter(
                (mes): mes is { mes: number; enviados: number; respondidos: number; taxa: number; indice: number } =>
                    mes.taxa !== null,
            );
        if (validos.length < 2) return null;
        const largura = 100;
        const altura = 40;
        const total = serieTaxa.length;
        const pontos = validos.map((mes) => {
            const x = total > 1 ? (mes.indice / (total - 1)) * largura : largura / 2;
            const y = altura - 2 - (mes.taxa / 100) * (altura - 4);
            return { ...mes, x, y };
        });
        const linha = pontos.map((p) => `${p.x.toFixed(2)},${p.y.toFixed(2)}`).join(' ');
        const area = `M0,${altura} L${pontos.map((p) => `${p.x.toFixed(2)},${p.y.toFixed(2)}`).join(' L')} L${largura},${altura} Z`;
        return { pontos, linha, area };
    });

    // --- Barras de fluxos e carga ---
    let barrasFluxo = $derived<Barra[]>(
        resumo.fluxosPorEtapa.map((etapa) => ({
            id: `${etapa.ordem}-${etapa.tipo}`,
            rotulo: rotuloEtapa(etapa.ordem, etapa.tipo),
            valor: etapa.total,
            detalhe: {
                Ordem: etapa.ordem,
                Tipo: etapa.tipo === 'analise' ? 'Análise' : 'Arquivamento',
                Total: etapa.total,
            },
        })),
    );

    let barrasCarga = $derived<Barra[]>(
        resumo.cargaCursos.map((curso) => ({
            id: curso.nome,
            rotulo: curso.nome,
            valor: curso.carga,
            cor: 'var(--sys-acento)',
            detalhe: {
                Curso: curso.nome,
                'Carga (h)': curso.carga,
                Unidades: curso.unidades,
            },
        })),
    );

    let barrasDia = $derived<Barra[]>(
        resumo.eventosDiaSemana.map((dia) => ({
            id: dia.dia,
            rotulo: DIAS_SEMANA[dia.dia],
            valor: dia.total,
            detalhe: {
                Dia: DIAS_SEMANA[dia.dia],
                Eventos: dia.total,
            },
        })),
    );

    // --- Presença (pizza) ---
    let fatiasPresenca = $derived.by((): Fatia[] => {
        const presentes = resumo.presenca.presentes;
        const comMotivo = resumo.presenca.comMotivo;
        const semMotivo = resumo.presenca.ausentes - comMotivo;
        // A lista é anotada aqui, antes do filtro: com a anotação só no tipo de
        // retorno, os três literais viram um tipo com chaves opcionais
        // (`'Com motivo'?: undefined`) que não satisfaz `Fatia`.
        const fatias: Fatia[] = [
            {
                id: 'presentes',
                rotulo: 'Presentes',
                total: presentes,
                cor: PALETA[0],
                detalhe: { Presentes: presentes, Total: resumo.presenca.total },
            },
            {
                id: 'com-motivo',
                rotulo: 'Ausentes com motivo',
                total: comMotivo,
                cor: PALETA[1],
                detalhe: { 'Com motivo': comMotivo, Ausentes: resumo.presenca.ausentes },
            },
            {
                id: 'sem-motivo',
                rotulo: 'Ausentes sem motivo',
                total: semMotivo,
                cor: PALETA[2],
                detalhe: { 'Sem motivo': semMotivo, Ausentes: resumo.presenca.ausentes },
            },
        ];
        return fatias.filter((f) => f.total > 0);
    });
    let taxaPresenca = $derived(
        resumo.presenca.total > 0
            ? Math.round((resumo.presenca.presentes / resumo.presenca.total) * 100)
            : 0,
    );

    // --- Teia de aranha: indicadores normalizados do período ---
    let serieRadar = $derived.by((): SerieRadar[] => {
        const k = resumo.kpis;
        const maxFluxo = Math.max(1, k.fluxosPendentes, 10);
        const maxEnquetes = Math.max(1, k.enquetesAtivas, 10);
        return [
            {
                id: 'periodo',
                rotulo: 'Indicadores do período',
                pontos: [
                    { eixo: 'Taxa enquete', valor: k.taxaMediaEnquete, max: 100, detalhe: { Taxa: `${k.taxaMediaEnquete}%` } },
                    { eixo: 'Presença', valor: k.taxaPresenca, max: 100, detalhe: { Taxa: `${k.taxaPresenca}%` } },
                    {
                        eixo: 'Enquetes ativas',
                        valor: Math.min(100, Math.round((k.enquetesAtivas / maxEnquetes) * 100)),
                        max: 100,
                        detalhe: { Total: k.enquetesAtivas },
                    },
                    {
                        eixo: 'Fluxos pend.',
                        valor: Math.min(100, Math.round((k.fluxosPendentes / maxFluxo) * 100)),
                        max: 100,
                        detalhe: { Total: k.fluxosPendentes },
                    },
                    {
                        eixo: 'Informes and.',
                        valor: Math.min(100, Math.round((k.informesAndamento / Math.max(1, k.informesAndamento + 5)) * 100)),
                        max: 100,
                        detalhe: { Total: k.informesAndamento },
                    },
                    {
                        eixo: 'Cursos vinc.',
                        valor: Math.min(100, Math.round((k.cursosVinculados / Math.max(1, k.cursosVinculados + 3)) * 100)),
                        max: 100,
                        detalhe: { Total: k.cursosVinculados },
                    },
                ],
            },
        ];
    });

    // --- Estado do detalhe ---
    type DetalheEstado = {
        titulo: string;
        itens: { rotulo: string; valor: string | number | null }[];
    } | null;

    let detalhe = $state<DetalheEstado>(null);

    function abrirDetalhe(titulo: string, dados?: Record<string, string | number | null>) {
        if (!dados) {
            detalhe = { titulo, itens: [] };
            return;
        }
        detalhe = {
            titulo,
            itens: Object.entries(dados).map(([rotulo, valor]) => ({ rotulo, valor })),
        };
    }

    function fecharDetalhe() {
        detalhe = null;
    }
</script>

<div class="dash-graficos">
    <!-- Volume por modalidade (colunas empilhadas originais, com clique no total) -->
    <section class="sys-cartao dash-grafico" aria-label="Volume por modalidade nos últimos seis meses">
        <div class="sys-cartao-corpo">
            <h3 class="dash-grafico-titulo">Volume por modalidade</h3>
            {#if volume.some((mes) => mes.total > 0)}
                <ul class="dash-colunas">
                    {#each volume as mes (mes.mes)}
                        <li>
                            <button
                                type="button"
                                class="dash-coluna-btn"
                                onclick={() =>
                                    abrirDetalhe(`Volume · ${rotuloMes(mes.mes)}`, {
                                        Total: mes.total,
                                        ...Object.fromEntries(
                                            resumo.volumeModalidade.modalidades.map((m) => [
                                                MODALIDADE_ROTULO[m],
                                                mes.totais[m] ?? 0,
                                            ]),
                                        ),
                                    })}
                            >
                                <span class="dash-coluna-trilho">
                                    <span class="dash-coluna" style:height={`${Math.round((mes.total / maiorVolume) * 100)}%`}>
                                        {#each resumo.volumeModalidade.modalidades as modalidade, indice (modalidade)}
                                            {@const valor = mes.totais[modalidade] ?? 0}
                                            {#if valor > 0}
                                                <span
                                                    class="dash-segmento"
                                                    style:height={`${(valor / mes.total) * 100}%`}
                                                    style:background={PALETA[indice % PALETA.length]}
                                                    title={`${MODALIDADE_ROTULO[modalidade]}: ${valor}`}
                                                ></span>
                                            {/if}
                                        {/each}
                                    </span>
                                </span>
                                <span class="dash-coluna-total">{mes.total}</span>
                                <span class="dash-coluna-rotulo">{rotuloMes(mes.mes)}</span>
                            </button>
                        </li>
                    {/each}
                </ul>
                <ul class="dash-legenda" aria-label="Modalidades">
                    {#each resumo.volumeModalidade.modalidades as modalidade, indice (modalidade)}
                        <li>
                            <span class="dash-legenda-cor" style:background={PALETA[indice % PALETA.length]} aria-hidden="true"></span>
                            <span>{MODALIDADE_ROTULO[modalidade]}</span>
                        </li>
                    {/each}
                </ul>
            {:else}
                <p class="sys-muted dash-vazio">Nenhum registro nos últimos seis meses.</p>
            {/if}
        </div>
    </section>

    <!-- Taxa de resposta (área SVG, clique nos pontos) -->
    <section class="sys-cartao dash-grafico" aria-label="Taxa de resposta das enquetes nos últimos seis meses">
        <div class="sys-cartao-corpo">
            <h3 class="dash-grafico-titulo">Taxa de resposta das enquetes</h3>
            {#if pontosTaxa}
                <svg
                    class="dash-area"
                    viewBox="0 0 100 40"
                    preserveAspectRatio="none"
                    role="img"
                    aria-label="Evolução da taxa de resposta das enquetes criadas em cada mês"
                >
                    <path d={pontosTaxa.area} class="dash-area-fundo"></path>
                    <polyline points={pontosTaxa.linha} class="dash-area-linha"></polyline>
                    {#each pontosTaxa.pontos as ponto (ponto.mes)}
                        <circle
                            cx={ponto.x}
                            cy={ponto.y}
                            r="1.8"
                            class="dash-area-ponto"
                            role="button"
                            tabindex="0"
                            style:cursor="pointer"
                            onclick={() =>
                                abrirDetalhe(`Taxa · ${rotuloMes(ponto.mes)}`, {
                                    Taxa: `${ponto.taxa}%`,
                                    Respondidos: ponto.respondidos,
                                    Encaminhados: ponto.enviados,
                                })}
                            onkeydown={(e) =>
                                (e.key === 'Enter' || e.key === ' ') &&
                                abrirDetalhe(`Taxa · ${rotuloMes(ponto.mes)}`, {
                                    Taxa: `${ponto.taxa}%`,
                                    Respondidos: ponto.respondidos,
                                    Encaminhados: ponto.enviados,
                                })}
                        ></circle>
                    {/each}
                </svg>
                <ul class="dash-area-rotulos">
                    {#each serieTaxa as mes (mes.mes)}
                        <li>
                            <span class="dash-area-mes">{rotuloMes(mes.mes)}</span>
                            <span class="dash-area-taxa">{mes.taxa === null ? SEM_DATA : `${mes.taxa}%`}</span>
                            <span class="sys-muted dash-area-base">{mes.respondidos}/{mes.enviados}</span>
                        </li>
                    {/each}
                </ul>
                <p class="sys-muted dash-nota">Enquetes criadas em cada mês; o eixo mostra respondidos sobre encaminhados.</p>
            {:else}
                <p class="sys-muted dash-vazio">Sem encaminhamentos em meses suficientes para a série.</p>
            {/if}
        </div>
    </section>

    <!-- Fluxos por etapa (barras padronizadas) -->
    <section class="sys-cartao dash-grafico" aria-label="Fluxos em andamento por etapa">
        <div class="sys-cartao-corpo">
            <h3 class="dash-grafico-titulo">Fluxos em andamento por etapa</h3>
            <BarChart
                barras={barrasFluxo}
                ariaLabel="Fluxos por etapa"
                onselect={(b) => abrirDetalhe(b.rotulo, b.detalhe)}
            />
        </div>
    </section>

    <!-- Carga horária -->
    <section class="sys-cartao dash-grafico" aria-label="Carga horária por curso">
        <div class="sys-cartao-corpo">
            <h3 class="dash-grafico-titulo">Carga horária por curso</h3>
            <BarChart
                barras={barrasCarga}
                ariaLabel="Carga por curso"
                sufixo=" h"
                onselect={(b) => abrirDetalhe(b.rotulo, b.detalhe)}
            />
            <p class="sys-muted dash-nota">Soma das cargas do currículo, até oito cursos.</p>
        </div>
    </section>

    <!-- Eventos por dia (barras) -->
    <section class="sys-cartao dash-grafico" aria-label="Eventos de programação por dia da semana">
        <div class="sys-cartao-corpo">
            <h3 class="dash-grafico-titulo">Eventos por dia da semana</h3>
            <BarChart
                barras={barrasDia}
                ariaLabel="Eventos por dia"
                onselect={(b) => abrirDetalhe(b.rotulo, b.detalhe)}
            />
            <p class="sys-muted dash-nota">Eventos dos dias programados no período.</p>
        </div>
    </section>

    <!-- Presença (pizza) -->
    <section class="sys-cartao dash-grafico" aria-label="Distribuição de presença">
        <div class="sys-cartao-corpo">
            <h3 class="dash-grafico-titulo">Distribuição de presença</h3>
            <PieChart
                fatias={fatiasPresenca}
                centroTitulo={`${taxaPresenca}%`}
                centroSubtitulo="presença"
                ariaLabel="Distribuição de presença"
                onselect={(f) => abrirDetalhe(f.rotulo, f.detalhe)}
            />
            <p class="sys-muted dash-nota">Discentes das listas do período.</p>
        </div>
    </section>

    <!-- Teia de aranha (radar) -->
    <section class="sys-cartao dash-grafico" aria-label="Visão radar dos indicadores">
        <div class="sys-cartao-corpo">
            <h3 class="dash-grafico-titulo">Visão em teia de aranha</h3>
            <RadarChart
                series={serieRadar}
                ariaLabel="Indicadores normalizados do período"
                onselect={({ serie, ponto }) =>
                    abrirDetalhe(
                        ponto ? `${serie.rotulo} · ${ponto.eixo}` : serie.rotulo,
                        ponto?.detalhe ?? serie.detalhe,
                    )}
            />
            <p class="sys-muted dash-nota">Indicadores normalizados (0–100) do período selecionado.</p>
        </div>
    </section>
</div>

{#if detalhe}
    <DetalheGrafico titulo={detalhe.titulo} itens={detalhe.itens} onfechar={fecharDetalhe} />
{/if}

<style>
    .dash-graficos {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(20rem, 1fr));
        gap: 0.75rem;
    }

    .dash-grafico-titulo {
        margin: 0 0 0.75rem;
        font-size: 0.95rem;
        font-weight: 650;
        color: var(--sys-texto);
    }

    .dash-nota {
        margin: 0.5rem 0 0;
        font-size: 0.75rem;
    }

    .dash-vazio {
        margin: 0;
        font-size: 0.85rem;
    }

    /* Colunas empilhadas */
    .dash-colunas {
        display: flex;
        align-items: flex-end;
        justify-content: space-between;
        gap: 0.5rem;
        list-style: none;
        margin: 0;
        padding: 0;
        height: 9rem;
    }

    .dash-coluna-btn {
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 0.25rem;
        width: 100%;
        border: none;
        background: transparent;
        padding: 0;
        cursor: pointer;
        font: inherit;
        color: inherit;
        border-radius: 0.35rem;
        transition: background 0.12s ease;
    }

    .dash-coluna-btn:hover,
    .dash-coluna-btn:focus-visible {
        background: color-mix(in oklab, var(--sys-brand) 8%, transparent);
        outline: none;
    }

    .dash-coluna-trilho {
        flex: 1;
        width: 100%;
        display: flex;
        align-items: flex-end;
        justify-content: center;
        min-height: 5rem;
    }

    .dash-coluna {
        width: 70%;
        max-width: 2.2rem;
        display: flex;
        flex-direction: column-reverse;
        border-radius: 0.25rem 0.25rem 0 0;
        overflow: hidden;
        min-height: 4px;
    }

    .dash-segmento {
        display: block;
        width: 100%;
        min-height: 2px;
    }

    .dash-coluna-total {
        font-size: 0.8rem;
        font-weight: 650;
        font-variant-numeric: tabular-nums;
    }

    .dash-coluna-rotulo {
        font-size: 0.72rem;
        color: var(--sys-muted);
        text-transform: uppercase;
    }

    .dash-legenda {
        list-style: none;
        margin: 0.6rem 0 0;
        padding: 0;
        display: flex;
        flex-wrap: wrap;
        gap: 0.4rem 0.85rem;
    }

    .dash-legenda li {
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
        font-size: 0.8rem;
    }

    .dash-legenda-cor {
        width: 0.7rem;
        height: 0.7rem;
        border-radius: 0.2rem;
    }

    /* Área da taxa */
    .dash-area {
        width: 100%;
        height: 6.5rem;
        display: block;
    }

    .dash-area-fundo {
        fill: color-mix(in oklab, var(--sys-brand) 18%, transparent);
    }

    .dash-area-linha {
        fill: none;
        stroke: var(--sys-brand);
        stroke-width: 1.5;
        stroke-linejoin: round;
        stroke-linecap: round;
    }

    .dash-area-ponto {
        fill: var(--sys-brand);
        stroke: var(--sys-superficie);
        stroke-width: 0.6;
    }

    .dash-area-rotulos {
        list-style: none;
        margin: 0.4rem 0 0;
        padding: 0;
        display: flex;
        justify-content: space-between;
        gap: 0.25rem;
    }

    .dash-area-rotulos li {
        display: flex;
        flex-direction: column;
        align-items: center;
        font-size: 0.72rem;
        min-width: 0;
    }

    .dash-area-mes {
        text-transform: uppercase;
        color: var(--sys-muted);
    }

    .dash-area-taxa {
        font-weight: 650;
    }

    .dash-area-base {
        font-size: 0.68rem;
    }
</style>
