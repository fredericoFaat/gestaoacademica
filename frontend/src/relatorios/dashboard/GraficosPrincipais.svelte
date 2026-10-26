<script lang="ts">
    /**
     * Gráficos principais do Dashboard.
     *
     * Desenhados com o tema do kit (colunas, barras, donut e uma área em SVG),
     * como no restante do plugin: nenhuma biblioteca de gráficos entra no bundle
     * só para o painel. Cores sempre por variável do tema (§6).
     */
    import { DIAS_SEMANA } from '../../lib/calendario';
    import type { Modalidade, ResumoDashboard } from './types';

    let { resumo }: { resumo: ResumoDashboard } = $props();

    const MODALIDADE_ROTULO: Record<Modalidade, string> = {
        enquete: 'Enquete',
        informe: 'Informe',
        publicacao: 'Publicação',
        lista_presenca: 'Lista de presença',
    };

    /** Paleta dos gráficos: só tokens do tema, sem hex solto no componente. */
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

    /** Total de cada mês no gráfico de volume por modalidade. */
    let volume = $derived.by(() =>
        resumo.volumeModalidade.meses.map((mes) => ({
            mes: mes.mes,
            totais: mes.totais,
            total: resumo.volumeModalidade.modalidades.reduce((soma, modalidade) => soma + (mes.totais[modalidade] ?? 0), 0),
        })),
    );
    let maiorVolume = $derived(Math.max(1, ...volume.map((mes) => mes.total)));

    /**
     * Taxa de resposta por mês: enviados e respondidos das enquetes criadas no
     * mês. Mês sem encaminhamento não tem taxa (o ponto fica fora da linha).
     */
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
            .filter((mes): mes is { mes: number; enviados: number; respondidos: number; taxa: number; indice: number } =>
                mes.taxa !== null);
        if (validos.length < 2) {
            return null;
        }
        const largura = 100;
        const altura = 40;
        const total = serieTaxa.length;
        const pontos = validos.map((mes) => {
            const x = total > 1 ? (mes.indice / (total - 1)) * largura : largura / 2;
            const y = altura - 2 - (mes.taxa / 100) * (altura - 4);
            return { ...mes, x, y };
        });
        const linha = pontos.map((ponto) => `${ponto.x.toFixed(2)},${ponto.y.toFixed(2)}`).join(' ');
        const area = `M0,${altura} L${pontos.map((ponto) => `${ponto.x.toFixed(2)},${ponto.y.toFixed(2)}`).join(' L')} L${largura},${altura} Z`;
        return { pontos, linha, area };
    });
    let maiorEtapa = $derived(Math.max(1, ...resumo.fluxosPorEtapa.map((etapa) => etapa.total)));
    let maiorCarga = $derived(Math.max(1, ...resumo.cargaCursos.map((curso) => curso.carga)));
    let maiorDia = $derived(Math.max(1, ...resumo.eventosDiaSemana.map((dia) => dia.total)));

    /** Donut da presença, montado com conic-gradient a partir das fatias. */
    let fatiasPresenca = $derived.by(() => {
        const presentes = resumo.presenca.presentes;
        const comMotivo = resumo.presenca.comMotivo;
        const semMotivo = resumo.presenca.ausentes - comMotivo;
        return [
            { rotulo: 'Presentes', total: presentes, cor: PALETA[0] },
            { rotulo: 'Ausentes com motivo', total: comMotivo, cor: PALETA[1] },
            { rotulo: 'Ausentes sem motivo', total: semMotivo, cor: PALETA[2] },
        ].filter((fatia) => fatia.total > 0);
    });
    let gradientePresenca = $derived.by(() => {
        const total = fatiasPresenca.reduce((soma, fatia) => soma + fatia.total, 0);
        if (!total) {
            return 'color-mix(in oklab, var(--sys-dark) 12%, transparent)';
        }
        let acumulado = 0;
        const partes = fatiasPresenca.map((fatia) => {
            const inicio = (acumulado / total) * 100;
            acumulado += fatia.total;
            const fim = (acumulado / total) * 100;
            return `${fatia.cor} ${inicio}% ${fim}%`;
        });
        return `conic-gradient(${partes.join(', ')})`;
    });
    let taxaPresenca = $derived(resumo.presenca.total > 0
        ? Math.round((resumo.presenca.presentes / resumo.presenca.total) * 100)
        : 0);

    function rotuloEtapa(ordem: number, tipo: string): string {
        if (!ordem) {
            return 'Sem etapa';
        }
        return `Etapa ${ordem} · ${tipo === 'analise' ? 'Análise' : 'Arquivamento'}`;
    }
</script>

<div class="dash-graficos">
    <section class="sys-card dash-grafico" aria-label="Volume por modalidade nos últimos seis meses">
        <div class="sys-card-body">
            <h3 class="dash-grafico-titulo">Volume por modalidade</h3>
            {#if volume.some((mes) => mes.total > 0)}
                <ul class="dash-colunas">
                    {#each volume as mes (mes.mes)}
                        <li>
                            <span class="dash-coluna-trilho">
                                <span class="dash-coluna"
                                    style:height={`${Math.round((mes.total / maiorVolume) * 100)}%`}>
                                    {#each resumo.volumeModalidade.modalidades as modalidade, indice (modalidade)}
                                        {@const valor = mes.totais[modalidade] ?? 0}
                                        {#if valor > 0}
                                            <span class="dash-segmento"
                                                style:height={`${(valor / mes.total) * 100}%`}
                                                style:background={PALETA[indice % PALETA.length]}
                                                title={`${MODALIDADE_ROTULO[modalidade]}: ${valor}`}></span>
                                        {/if}
                                    {/each}
                                </span>
                            </span>
                            <span class="dash-coluna-total">{mes.total}</span>
                            <span class="dash-coluna-rotulo">{rotuloMes(mes.mes)}</span>
                        </li>
                    {/each}
                </ul>
                <ul class="dash-legenda" aria-label="Modalidades">
                    {#each resumo.volumeModalidade.modalidades as modalidade, indice (modalidade)}
                        <li>
                            <span class="dash-legenda-cor" style:background={PALETA[indice % PALETA.length]}
                                aria-hidden="true"></span>
                            <span>{MODALIDADE_ROTULO[modalidade]}</span>
                        </li>
                    {/each}
                </ul>
            {:else}
                <p class="sys-muted dash-vazio">Nenhum registro nos últimos seis meses.</p>
            {/if}
        </div>
    </section>

    <section class="sys-card dash-grafico" aria-label="Taxa de resposta das enquetes nos últimos seis meses">
        <div class="sys-card-body">
            <h3 class="dash-grafico-titulo">Taxa de resposta das enquetes</h3>
            {#if pontosTaxa}
                <svg class="dash-area" viewBox="0 0 100 40" preserveAspectRatio="none" role="img"
                    aria-label="Evolução da taxa de resposta das enquetes criadas em cada mês">
                    <path d={pontosTaxa.area} class="dash-area-fundo"></path>
                    <polyline points={pontosTaxa.linha} class="dash-area-linha"></polyline>
                    {#each pontosTaxa.pontos as ponto (ponto.mes)}
                        <circle cx={ponto.x} cy={ponto.y} r="1.4" class="dash-area-ponto"></circle>
                    {/each}
                </svg>
                <ul class="dash-area-rotulos">
                    {#each serieTaxa as mes (mes.mes)}
                        <li>
                            <span class="dash-area-mes">{rotuloMes(mes.mes)}</span>
                            <span class="dash-area-taxa">{mes.taxa === null ? '—' : `${mes.taxa}%`}</span>
                            <span class="sys-muted dash-area-base">{mes.respondidos}/{mes.enviados}</span>
                        </li>
                    {/each}
                </ul>
                <p class="sys-muted dash-nota">
                    Enquetes criadas em cada mês; o eixo mostra respondidos sobre encaminhados.
                </p>
            {:else}
                <p class="sys-muted dash-vazio">Sem encaminhamentos em meses suficientes para a série.</p>
            {/if}
        </div>
    </section>

    <section class="sys-card dash-grafico" aria-label="Fluxos em andamento por etapa">
        <div class="sys-card-body">
            <h3 class="dash-grafico-titulo">Fluxos em andamento por etapa</h3>
            {#if resumo.fluxosPorEtapa.length}
                <ul class="dash-barras">
                    {#each resumo.fluxosPorEtapa as etapa (`${etapa.ordem}-${etapa.tipo}`)}
                        <li>
                            <span class="dash-barra-rotulo">{rotuloEtapa(etapa.ordem, etapa.tipo)}</span>
                            <span class="dash-barra-trilho" aria-hidden="true">
                                <span class="dash-barra-preenchida"
                                    style:width={`${Math.round((etapa.total / maiorEtapa) * 100)}%`}></span>
                            </span>
                            <span class="dash-barra-total">{etapa.total}</span>
                        </li>
                    {/each}
                </ul>
            {:else}
                <p class="sys-muted dash-vazio">Nenhum fluxo em andamento.</p>
            {/if}
        </div>
    </section>

    <section class="sys-card dash-grafico" aria-label="Carga horária por curso">
        <div class="sys-card-body">
            <h3 class="dash-grafico-titulo">Carga horária por curso</h3>
            {#if resumo.cargaCursos.length}
                <ul class="dash-barras">
                    {#each resumo.cargaCursos as curso (curso.nome)}
                        <li>
                            <span class="dash-barra-rotulo" title={curso.nome}>{curso.nome}</span>
                            <span class="dash-barra-trilho" aria-hidden="true">
                                <span class="dash-barra-preenchida dash-barra-acento"
                                    style:width={`${Math.round((curso.carga / maiorCarga) * 100)}%`}></span>
                            </span>
                            <span class="dash-barra-total">{curso.carga} h</span>
                        </li>
                    {/each}
                </ul>
                <p class="sys-muted dash-nota">Soma das cargas do currículo, até oito cursos.</p>
            {:else}
                <p class="sys-muted dash-vazio">Nenhum currículo com carga horária.</p>
            {/if}
        </div>
    </section>

    <section class="sys-card dash-grafico" aria-label="Eventos de programação por dia da semana">
        <div class="sys-card-body">
            <h3 class="dash-grafico-titulo">Eventos por dia da semana</h3>
            {#if resumo.eventosDiaSemana.some((dia) => dia.total > 0)}
                <ul class="dash-colunas dash-colunas-semana">
                    {#each resumo.eventosDiaSemana as dia (dia.dia)}
                        <li>
                            <span class="dash-coluna-trilho">
                                <span class="dash-coluna dash-coluna-unica"
                                    style:height={`${Math.round((dia.total / maiorDia) * 100)}%`}></span>
                            </span>
                            <span class="dash-coluna-total">{dia.total}</span>
                            <span class="dash-coluna-rotulo">{DIAS_SEMANA[dia.dia]}</span>
                        </li>
                    {/each}
                </ul>
                <p class="sys-muted dash-nota">Eventos dos dias programados no período.</p>
            {:else}
                <p class="sys-muted dash-vazio">Nenhum evento de programação no período.</p>
            {/if}
        </div>
    </section>

    <section class="sys-card dash-grafico" aria-label="Distribuição de presença">
        <div class="sys-card-body">
            <h3 class="dash-grafico-titulo">Distribuição de presença</h3>
            {#if fatiasPresenca.length}
                <div class="dash-donut-area">
                    <div class="dash-donut" style:background={gradientePresenca}>
                        <span class="dash-donut-centro">
                            <strong>{taxaPresenca}%</strong>
                            <span class="sys-muted">presença</span>
                        </span>
                    </div>
                    <ul class="dash-legenda dash-legenda-coluna">
                        {#each fatiasPresenca as fatia (fatia.rotulo)}
                            <li>
                                <span class="dash-legenda-cor" style:background={fatia.cor} aria-hidden="true"></span>
                                <span>{fatia.rotulo}</span>
                                <span class="dash-legenda-total">{fatia.total}</span>
                            </li>
                        {/each}
                    </ul>
                </div>
                <p class="sys-muted dash-nota">Estudantes das listas do período.</p>
            {:else}
                <p class="sys-muted dash-vazio">Nenhuma lista de presença no período.</p>
            {/if}
        </div>
    </section>
</div>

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

    /* Colunas empilhadas: segmento por modalidade dentro do total do mês. */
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

    .dash-colunas li {
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 0.2rem;
        flex: 1 1 0;
        height: 100%;
        min-width: 1.6rem;
    }

    .dash-coluna-trilho {
        display: flex;
        align-items: flex-end;
        width: 100%;
        height: 100%;
    }

    .dash-coluna {
        display: flex;
        flex-direction: column-reverse;
        width: 100%;
        min-height: 2px;
        border-radius: 0.3rem 0.3rem 0 0;
        overflow: hidden;
        background: color-mix(in oklab, var(--sys-brand) 10%, transparent);
    }

    .dash-segmento {
        display: block;
        width: 100%;
        min-height: 2px;
    }

    .dash-coluna-unica {
        background: var(--sys-brand);
    }

    .dash-coluna-total {
        font-size: 0.72rem;
        font-weight: 650;
        color: var(--sys-texto);
    }

    .dash-coluna-rotulo {
        font-size: 0.72rem;
        color: var(--sys-muted);
    }

    .dash-legenda {
        display: flex;
        flex-wrap: wrap;
        gap: 0.4rem 0.9rem;
        list-style: none;
        margin: 0.75rem 0 0;
        padding: 0;
        font-size: 0.75rem;
        color: var(--sys-muted);
    }

    .dash-legenda li {
        display: flex;
        align-items: center;
        gap: 0.35rem;
    }

    .dash-legenda-coluna {
        flex-direction: column;
        align-items: flex-start;
        gap: 0.35rem;
        margin: 0;
    }

    .dash-legenda-cor {
        width: 0.7rem;
        height: 0.7rem;
        border-radius: 0.2rem;
        flex: none;
    }

    .dash-legenda-total {
        margin-left: auto;
        font-weight: 650;
        color: var(--sys-texto);
    }

    /* Área da taxa de resposta, desenhada em SVG. */
    .dash-area {
        display: block;
        width: 100%;
        height: 8rem;
        overflow: visible;
    }

    .dash-area-fundo {
        fill: color-mix(in oklab, var(--sys-brand) 12%, transparent);
    }

    .dash-area-linha {
        fill: none;
        stroke: var(--sys-brand);
        stroke-width: 1.4;
        stroke-linecap: round;
        stroke-linejoin: round;
        vector-effect: non-scaling-stroke;
    }

    .dash-area-ponto {
        fill: var(--sys-acento);
        stroke: var(--sys-brand);
        stroke-width: 0.6;
    }

    .dash-area-rotulos {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(2.2rem, 1fr));
        gap: 0.25rem;
        list-style: none;
        margin: 0.4rem 0 0;
        padding: 0;
        text-align: center;
    }

    .dash-area-rotulos li {
        display: flex;
        flex-direction: column;
        gap: 0.1rem;
    }

    .dash-area-mes {
        font-size: 0.72rem;
        color: var(--sys-muted);
    }

    .dash-area-taxa {
        font-size: 0.8rem;
        font-weight: 650;
        color: var(--sys-texto);
    }

    .dash-area-base {
        font-size: 0.68rem;
    }

    /* Barras horizontais: etapas do fluxo e carga por curso. */
    .dash-barras {
        display: flex;
        flex-direction: column;
        gap: 0.45rem;
        list-style: none;
        margin: 0;
        padding: 0;
    }

    .dash-barras li {
        display: grid;
        grid-template-columns: minmax(6rem, 10rem) minmax(0, 1fr) auto;
        align-items: center;
        gap: 0.5rem;
        font-size: 0.78rem;
    }

    .dash-barra-rotulo {
        color: var(--sys-texto);
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .dash-barra-trilho {
        height: 0.55rem;
        border-radius: 0.3rem;
        background: color-mix(in oklab, var(--sys-brand) 10%, transparent);
        overflow: hidden;
    }

    .dash-barra-preenchida {
        display: block;
        height: 100%;
        border-radius: 0.3rem;
        background: var(--sys-brand);
        transition: width 0.25s ease;
    }

    .dash-barra-acento {
        background: var(--sys-acento);
    }

    .dash-barra-total {
        font-weight: 650;
        color: var(--sys-texto);
        white-space: nowrap;
    }

    /* Donut da presença. */
    .dash-donut-area {
        display: flex;
        align-items: center;
        gap: 1rem;
        flex-wrap: wrap;
    }

    .dash-donut {
        position: relative;
        width: 6.5rem;
        height: 6.5rem;
        border-radius: 50%;
        flex: none;
    }

    .dash-donut::after {
        content: '';
        position: absolute;
        inset: 22%;
        border-radius: 50%;
        background: var(--sys-superficie);
    }

    .dash-donut-centro {
        position: absolute;
        inset: 0;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        gap: 0.05rem;
        font-size: 0.7rem;
        text-align: center;
        z-index: 1;
    }

    .dash-donut-centro strong {
        font-size: 1rem;
        color: var(--sys-texto);
    }

    @media (prefers-reduced-motion: reduce) {
        .dash-barra-preenchida {
            transition: none;
        }
    }
</style>
