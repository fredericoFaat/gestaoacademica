<script lang="ts">
    /**
     * Detalhe da programação no Relatório (modalidade `programacao`).
     *
     * Era o bloco inline do `RelatoriosPainel`: indicadores, identificação,
     * calendário do mês, dias/eventos e eventos por unidade didática. O mês e o
     * dia escolhido são estado local; o detalhe carregado vem do pai.
     */
    import BarChart from '../../lib/graficos/BarChart.svelte';
    import CalendarioMes from '../../lib/CalendarioMes.svelte';
    import ReprogramacaoEvento from '../../lib/ReprogramacaoEvento.svelte';
    import Alerta from '../../lib/ui/Alerta.svelte';
    import Selo from '../../lib/ui/Selo.svelte';
    import { SEM_DATA, dataCurta, dataHora as data, mesAno } from '../../lib/datas';
    import {
        inicioDoMes,
        mesAnterior,
        mesSeguinte,
        montarCalendario,
        type Celula,
    } from '../../lib/calendario';
    import Kpi from './Kpi.svelte';
    import type { DetalheProgramacaoRelatorio, EventoProgramacaoRelatorio } from '../tiposPainel';

    let {
        detalhe,
        carregando,
        erro,
        aoDetalheGrafico,
    }: {
        detalhe: DetalheProgramacaoRelatorio | null;
        carregando: boolean;
        erro: string;
        aoDetalheGrafico: (titulo: string, dados?: Record<string, string | number | null> | null) => void;
    } = $props();

    let referencia = $state<Date>(inicioDoMes(new Date()));
    let dia = $state<number | null>(null);
    let idAtual: number | null = null;

    // Cada programação aberta começa no mês do primeiro dia dela.
    $effect(() => {
        const id = detalhe?.id ?? null;
        if (id === idAtual) return;
        idAtual = id;
        dia = null;
        const primeiro = detalhe?.dias?.[0]?.data;
        referencia = inicioDoMes(primeiro ? new Date(primeiro * 1000) : new Date());
    });

    let celulas = $derived(montarCalendario(referencia));
    let rotuloMes = $derived(mesAno(referencia));
    let porData = $derived.by(() => {
        const mapa = new Map<number, { data: number; eventos: EventoProgramacaoRelatorio[] }>();
        for (const item of detalhe?.dias ?? []) mapa.set(item.data, item);
        return mapa;
    });
    let diasVisiveis = $derived(
        dia === null ? (detalhe?.dias ?? []) : (detalhe?.dias ?? []).filter((item) => item.data === dia),
    );

    function alternarDia(dataDia: number): void {
        dia = dia === dataDia ? null : dataDia;
    }

    function rotuloDia(celula: Celula): string {
        const achado = porData.get(celula.data);
        return `${dataCurta(celula.data)}${achado ? `, ${achado.eventos.length} evento(s)` : ''}`;
    }
</script>

<section class="gs-resultados" aria-live="polite">
    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando programação…</p>
    {:else if erro}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {:else if detalhe}
        <section class="gs-kpis" aria-label="Indicadores da programação">
            <Kpi rotulo="Dias programados" nota="No período coberto">
                {detalhe.metricas.dias}</Kpi>
            <Kpi rotulo="Eventos" nota="Somados nos dias">
                {detalhe.metricas.eventos}</Kpi>
            <Kpi rotulo="Unidades" nota="Distintas nos eventos">
                {detalhe.metricas.unidades}</Kpi>
            <Kpi rotulo="Carga horária" nota="Soma das durações">
                {detalhe.metricas.cargahoras} h</Kpi>
            <Kpi rotulo="Média por dia" nota="Eventos por dia programado">
                {detalhe.metricas.mediaeventos}</Kpi>
        </section>

        <dl class="gs-informe-dados">
            <div>
                <dt>Agenda</dt>
                <dd>{detalhe.agenda.name}
                    <span class="sys-muted">{detalhe.agenda.title}</span></dd>
            </div>
            <div>
                <dt>Modalidade de horário</dt>
                <dd>{detalhe.modalidade.name}
                    <span class="sys-muted">{detalhe.modalidade.title}</span></dd>
            </div>
            <div>
                <dt>Período coberto</dt>
                <dd>
                    {#if detalhe.dias.length}
                        {dataCurta(detalhe.dias[0].data)} a
                        {dataCurta(detalhe.dias[detalhe.dias.length - 1].data)}
                    {:else}
                        {SEM_DATA}
                    {/if}
                </dd>
            </div>
            <div>
                <dt>Criada em</dt>
                <dd>{data(detalhe.timecreated)}</dd>
            </div>
            <div>
                <dt>Atualizada em</dt>
                <dd>{data(detalhe.timemodified)}</dd>
            </div>
        </dl>


        <section class="gs-bloco">
            <h4>Calendário</h4>
            <CalendarioMes titulo="Dias programados" rotulo={rotuloMes}
                celulas={celulas} aoAnterior={() => (referencia = mesAnterior(referencia))}
                aoSeguinte={() => (referencia = mesSeguinte(referencia))} aoDia={alternarDia}
                rotuloDia={rotuloDia}
                selecionado={(data) => dia === data}
                contagem={(data: number) => (porData.get(data)?.eventos.length ?? 0)} />
            <p class="sys-muted">
                Clique em um dia para ver só os eventos dele.
                {#if dia !== null}
                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                        onclick={() => (dia = null)}>
                        Mostrar todos os dias
                    </button>
                {/if}
            </p>
        </section>

        <section class="gs-bloco">
            <h4>
                {dia === null
                    ? 'Dias e eventos'
                    : `Eventos de ${dataCurta(dia)}`}
            </h4>
            {#if diasVisiveis.length === 0}
                <p class="sys-vazio">Nenhum dia programado nesta seleção.</p>
            {:else}
                {#each diasVisiveis as dia (dia.data)}
                    <article class="gs-programacao-dia">
                        <header class="gs-programacao-dia-cabecalho">
                            <h5>{dataCurta(dia.data)}</h5>
                            <Selo tom="neutro">
                                {dia.eventos.length} evento(s)
                            </Selo>
                        </header>
                        {#if dia.eventos.length === 0}
                            <p class="sys-muted">Nenhum evento neste dia.</p>
                        {:else}
                            <ul class="gs-programacao-eventos">
                                {#each dia.eventos as evento (evento.id)}
                                    <li>
                                        <span class="gs-programacao-horario">
                                            {evento.starttime}–{evento.endtime}
                                        </span>
                                        <span class="gs-programacao-evento">
                                            <strong>{evento.name}</strong>
                                            <span class="sys-muted">
                                                {evento.unidades.length
                                                    ? evento.unidades.join(' · ')
                                                    : 'Sem unidade didática'}
                                            </span>
                                            <ReprogramacaoEvento reprogramacoes={evento.reprogramacoes} bloco />
                                        </span>
                                    </li>
                                {/each}
                            </ul>
                        {/if}
                    </article>
                {/each}
            {/if}
        </section>

        <section class="gs-bloco">
            <h4>Unidades didáticas</h4>
            {#if detalhe.unidades.length === 0}
                <p class="sys-muted">Nenhuma unidade didática vinculada aos eventos.</p>
            {:else}
                <BarChart
                    barras={detalhe.unidades.map((u) => ({
                        id: u.id,
                        rotulo: u.nome,
                        valor: u.eventos,
                        detalhe: { Unidade: u.nome, Eventos: u.eventos },
                    }))}
                    ariaLabel="Eventos por unidade"
                    onselect={(b) => aoDetalheGrafico(b.rotulo, b.detalhe)}
                />
                <p class="sys-muted gs-grafico-nota">Eventos por unidade didática. Clique para detalhe.</p>
            {/if}
        </section>
    {/if}
</section>
