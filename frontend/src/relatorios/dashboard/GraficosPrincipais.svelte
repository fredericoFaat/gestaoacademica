<script lang="ts">
    /**
     * Gráficos principais do Dashboard — padronizados em Apache ECharts.
     *
     * Componentes reutilizáveis em `lib/graficos` (pizza/donut, barras,
     * teia de aranha) e o casco `EChart` para as colunas empilhadas e a área.
     * Clique em fatia, barra ou ponto abre o painel de detalhe abaixo do
     * gráfico (§6 AGENTS).
     */
    import type { EChartsOption } from 'echarts';
    import { DIAS_SEMANA } from '../../lib/calendario';
    import { SEM_DATA } from '../../lib/datas';
    import PieChart from '../../lib/graficos/PieChart.svelte';
    import BarChart from '../../lib/graficos/BarChart.svelte';
    import RadarChart from '../../lib/graficos/RadarChart.svelte';
    import EChart from '../../lib/graficos/EChart.svelte';
    import DetalheGrafico from '../../lib/graficos/DetalheGrafico.svelte';
    import { comAlfa, tema } from '../../lib/graficos/tema';
    import type { Fatia, Barra, SerieRadar, CliqueGrafico } from '../../lib/graficos/types';
    import type { Modalidade, ResumoDashboard } from './types';

    let { resumo }: { resumo: ResumoDashboard } = $props();

    const MODALIDADE_ROTULO: Record<Modalidade, string> = {
        enquete: 'Enquete',
        informe: 'Informe',
        publicacao: 'Publicação',
        lista_presenca: 'Lista de presença',
        diario: 'Diário de instrução',
    };

    /** Paleta do kit em valores de canvas (o ECharts não resolve `var()`). */
    let coresGrafico = $derived(tema().paleta);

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


    // --- Taxa de resposta (série) ---
    let serieTaxa = $derived.by(() =>
        resumo.taxaEnqueteSerie.map((mes) => ({
            mes: mes.mes,
            enviados: mes.enviados,
            respondidos: mes.respondidos,
            taxa: mes.enviados > 0 ? Math.min(100, Math.round((mes.respondidos / mes.enviados) * 100)) : null,
        })),
    );
    /** A área só faz sentido com dois meses respondidos. */
    let temSerieTaxa = $derived(serieTaxa.filter((mes) => mes.taxa !== null).length >= 2);

    /** Colunas empilhadas por modalidade, com o total do mês no tooltip. */
    let opcaoVolume = $derived.by((): EChartsOption => {
        const t = tema();
        const cores = coresGrafico;
        return {
            animation: false,
            grid: { left: 8, right: 8, top: 12, bottom: 44, containLabel: true },
            tooltip: { trigger: 'axis', confine: true, axisPointer: { type: 'shadow' } },
            legend: {
                bottom: 0,
                icon: 'roundRect',
                itemWidth: 10,
                itemHeight: 10,
                textStyle: { color: t.texto, fontSize: 11 },
            },
            xAxis: {
                type: 'category',
                data: volume.map((mes) => rotuloMes(mes.mes)),
                axisTick: { show: false },
                axisLine: { lineStyle: { color: t.borda } },
                axisLabel: { color: t.muted },
            },
            yAxis: {
                type: 'value',
                axisLabel: { color: t.muted },
                splitLine: { lineStyle: { color: t.grade } },
            },
            series: resumo.volumeModalidade.modalidades.map((modalidade, indice) => ({
                type: 'bar',
                name: MODALIDADE_ROTULO[modalidade],
                stack: 'volume',
                barMaxWidth: 26,
                itemStyle: {
                    color: cores[indice % cores.length],
                    borderRadius: indice === resumo.volumeModalidade.modalidades.length - 1 ? [3, 3, 0, 0] : 0,
                },
                data: volume.map((mes) => mes.totais[modalidade] ?? 0),
            })),
        };
    });

    /** Área da taxa de resposta, mês a mês. */
    let opcaoTaxa = $derived.by((): EChartsOption => {
        const t = tema();
        return {
            animation: false,
            grid: { left: 8, right: 16, top: 12, bottom: 8, containLabel: true },
            tooltip: {
                trigger: 'axis',
                confine: true,
                valueFormatter: (valor) =>
                    valor === null || valor === undefined ? String(SEM_DATA) : `${valor}%`,
            },
            xAxis: {
                type: 'category',
                data: serieTaxa.map((mes) => rotuloMes(mes.mes)),
                axisTick: { show: false },
                axisLine: { lineStyle: { color: t.borda } },
                axisLabel: { color: t.muted },
                boundaryGap: false,
            },
            yAxis: {
                type: 'value',
                min: 0,
                max: 100,
                axisLabel: { color: t.muted, formatter: '{value}%' },
                splitLine: { lineStyle: { color: t.grade } },
            },
            series: [
                {
                    type: 'line',
                    name: 'Taxa de resposta',
                    symbolSize: 6,
                    connectNulls: false,
                    lineStyle: { color: t.brand, width: 2 },
                    itemStyle: { color: t.brand },
                    areaStyle: { color: comAlfa(t.brand, 0.18) },
                    data: serieTaxa.map((mes) => mes.taxa),
                },
            ],
        };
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
                cor: coresGrafico[0],
                detalhe: { Presentes: presentes, Total: resumo.presenca.total },
            },
            {
                id: 'com-motivo',
                rotulo: 'Ausentes com motivo',
                total: comMotivo,
                cor: coresGrafico[1],
                detalhe: { 'Com motivo': comMotivo, Ausentes: resumo.presenca.ausentes },
            },
            {
                id: 'sem-motivo',
                rotulo: 'Ausentes sem motivo',
                total: semMotivo,
                cor: coresGrafico[2],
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

    /** Detalhe do mês clicado nas colunas empilhadas. */
    function detalheVolume(parametro: CliqueGrafico): void {
        const mes = parametro.dataIndex === undefined ? undefined : volume[parametro.dataIndex];
        if (!mes) {
            return;
        }
        abrirDetalhe(`Volume · ${rotuloMes(mes.mes)}`, {
            Total: mes.total,
            ...Object.fromEntries(
                resumo.volumeModalidade.modalidades.map((modalidade) => [
                    MODALIDADE_ROTULO[modalidade],
                    mes.totais[modalidade] ?? 0,
                ]),
            ),
        });
    }

    /** Detalhe do mês clicado na área da taxa de resposta. */
    function detalheTaxa(parametro: CliqueGrafico): void {
        const mes = parametro.dataIndex === undefined ? undefined : serieTaxa[parametro.dataIndex];
        if (!mes || mes.taxa === null) {
            return;
        }
        abrirDetalhe(`Taxa · ${rotuloMes(mes.mes)}`, {
            Taxa: `${mes.taxa}%`,
            Respondidos: mes.respondidos,
            Encaminhados: mes.enviados,
        });
    }
</script>

<div class="dash-graficos">
    <!-- Volume por modalidade (colunas empilhadas, com clique no mês) -->
    <section class="sys-cartao dash-grafico" aria-label="Volume por modalidade nos últimos seis meses">
        <div class="sys-cartao-corpo">
            <h3 class="dash-grafico-titulo">Volume por modalidade</h3>
            {#if volume.some((mes) => mes.total > 0)}
                <EChart
                    option={opcaoVolume}
                    altura="12rem"
                    ariaLabel="Volume de registros por modalidade nos últimos seis meses"
                    onClicar={detalheVolume}
                />
            {:else}
                <p class="sys-muted dash-vazio">Nenhum registro nos últimos seis meses.</p>
            {/if}
        </div>
    </section>

    <!-- Taxa de resposta (área, clique nos pontos) -->
    <section class="sys-cartao dash-grafico" aria-label="Taxa de resposta das enquetes nos últimos seis meses">
        <div class="sys-cartao-corpo">
            <h3 class="dash-grafico-titulo">Taxa de resposta das enquetes</h3>
            {#if temSerieTaxa}
                <EChart
                    option={opcaoTaxa}
                    altura="8.5rem"
                    ariaLabel="Evolução da taxa de resposta das enquetes criadas em cada mês"
                    onClicar={detalheTaxa}
                />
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
