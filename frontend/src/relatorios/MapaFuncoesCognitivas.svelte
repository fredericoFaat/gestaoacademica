<script lang="ts">
    /**
     * Mapa das funções cognitivas (Perfil cognitivo, fase 1).
     *
     * A medida de cada função é a habilidade θ do discente na régua da TRI, não o
     * acerto bruto: o `b` calibrado de cada item desconta a dificuldade, então a
     * função medida só por itens difíceis não parece fraca. Para leitura, θ vira
     * 0–100 (chance de acerto num item de dificuldade média), com o intervalo de
     * 95%. A faixa é hipotética e o intervalo diz se ela é firme; "mais
     * desenvolvida"/"a desenvolver" compara a função com a habilidade do próprio
     * discente sem ela, com Bonferroni pelas funções comparadas. Todo o cálculo é
     * do servidor (`perfil_cognitivo::mapa()`): a tela só desenha.
     */
    import { Table, TableBodyRow } from 'flowbite-svelte';
    import Selo from '../lib/ui/Selo.svelte';
    import RadarChart from '../lib/graficos/RadarChart.svelte';
    import LineChart from '../lib/graficos/LineChart.svelte';
    import type { SerieLinha, SerieRadar } from '../lib/graficos/types';
    import { SEM_DATA } from '../lib/datas';
    import CartaoPainel from './dashboard/CartaoPainel.svelte';
    import {
        ROTULOS_FAIXA, ROTULOS_RELATIVO, TONS_FAIXA, TONS_RELATIVO,
        type FaixaMapa, type FuncaoMapa, type MapaFuncoes,
    } from './mapaFuncoes';

    let { mapa }: { mapa: MapaFuncoes } = $props();

    /** Função da evolução (0 = a primeira com medida). */
    let funcaoEvolucaoId = $state(0);

    let comMedida = $derived(mapa.funcoes.filter((funcao) => funcao.escala !== null));
    let semMedida = $derived(mapa.funcoes.filter((funcao) => funcao.escala === null));
    let funcaoEvolucao = $derived(
        comMedida.find((funcao) => funcao.id === funcaoEvolucaoId) ?? comMedida[0] ?? null,
    );

    let faixasOrdem = $derived(
        (Object.entries(mapa.faixas) as [FaixaMapa, number][]).sort((a, b) => a[1] - b[1]),
    );

    function numero(valor: number | null | undefined, casas = 1): string {
        return valor === null || valor === undefined
            ? SEM_DATA
            : valor.toLocaleString('pt-BR', { minimumFractionDigits: casas, maximumFractionDigits: casas });
    }

    function rotulo(funcao: FuncaoMapa): string {
        return funcao.sigla ? `${funcao.sigla} — ${funcao.nome}` : funcao.nome;
    }

    /** Intervalo da faixa: "40 a 59". */
    function intervaloFaixa(indice: number): string {
        const piso = faixasOrdem[indice][1];
        const proximo = faixasOrdem[indice + 1]?.[1];
        return proximo === undefined ? `${numero(piso, 0)} a 100` : `${numero(piso, 0)} a ${numero(proximo - 1, 0)}`;
    }

    /** Radar: a medida de cada função e a habilidade geral como referência. */
    let seriesRadar = $derived.by<SerieRadar[]>(() => {
        if (comMedida.length < 3) {
            return [];
        }
        const eixo = (funcao: FuncaoMapa) => funcao.sigla || funcao.nome;
        const series: SerieRadar[] = [{
            id: 'funcoes',
            rotulo: 'Medida na função',
            cor: 'var(--sys-brand)',
            pontos: comMedida.map((funcao) => ({ eixo: eixo(funcao), valor: funcao.escala?.medida ?? 0, max: 100 })),
        }];
        if (mapa.geral) {
            const geral = mapa.geral.medida;
            series.push({
                id: 'geral',
                rotulo: 'Habilidade geral',
                cor: 'var(--sys-muted)',
                pontos: comMedida.map((funcao) => ({ eixo: eixo(funcao), valor: geral, max: 100 })),
            });
        }
        return series;
    });

    /** Evolução semanal da função escolhida, com o intervalo de 95%. */
    let seriesEvolucao = $derived.by<SerieLinha[]>(() => {
        const pontos = funcaoEvolucao?.evolucao ?? [];
        if (pontos.length === 0) {
            return [];
        }
        return [
            {
                id: 'medida',
                rotulo: 'Medida na semana',
                cor: 'var(--sys-brand)',
                pontos: pontos.map((ponto) => ({
                    data: ponto.data,
                    valor: ponto.medida,
                    nota: `${numero(ponto.inferior)} a ${numero(ponto.superior)} · ${ponto.respostas} resposta(s)`,
                })),
            },
            {
                id: 'inferior',
                rotulo: 'Limite inferior (95%)',
                cor: 'var(--sys-muted)',
                tracejada: true,
                pontos: pontos.map((ponto) => ({ data: ponto.data, valor: ponto.inferior, nota: '' })),
            },
            {
                id: 'superior',
                rotulo: 'Limite superior (95%)',
                cor: 'var(--sys-muted)',
                tracejada: true,
                pontos: pontos.map((ponto) => ({ data: ponto.data, valor: ponto.superior, nota: '' })),
            },
        ];
    });
</script>

<CartaoPainel titulo="Mapa das funções cognitivas" id="gs-neuro-mapa"
    texto="Habilidade em cada função na régua da TRI">
    <p class="sys-muted gs-mapa-nota">
        A medida é a habilidade do discente na função (θ, TRI), convertida para 0–100: a chance de acertar um item de
        dificuldade média do banco. Diferente do acerto bruto, ela desconta a dificuldade dos itens que caíram.
        {#if mapa.geral}
            Habilidade geral: <strong>{numero(mapa.geral.medida)}</strong>
            ({numero(mapa.geral.inferior)} a {numero(mapa.geral.superior)}).
        {/if}
    </p>

    {#if comMedida.length === 0}
        <p class="sys-vazio">
            Nenhuma função tem medida: faltam respostas a itens classificados com a dificuldade calibrada pela TRI.
        </p>
    {:else}
        <ul class="gs-mapa-faixas" aria-label="Faixas da escala">
            {#each faixasOrdem as [faixa], indice (faixa)}
                <li><Selo tom={TONS_FAIXA[faixa]} tamanho="sm">{ROTULOS_FAIXA[faixa]}</Selo> {intervaloFaixa(indice)}</li>
            {/each}
            <li class="sys-muted">Faixas hipotéticas, a validar — não são níveis oficiais de Feuerstein.</li>
        </ul>

        <div class="gs-mapa-grade">
            {#if seriesRadar.length > 0}
                <figure class="gs-mapa-radar">
                    <RadarChart series={seriesRadar}
                        ariaLabel="Medida do discente em cada função cognitiva, com a habilidade geral como referência" />
                    <figcaption class="sys-muted">Medida em cada função (0–100) e a habilidade geral.</figcaption>
                </figure>
            {/if}

            <div class="gs-mapa-tabela overflow-x-auto">
                <Table hoverable={true} striped={true} border={false} class="sys-tabela">
                    <thead>
                        <tr>
                            <th>Função cognitiva</th>
                            <th class="gs-numero">Medida (95%)</th>
                            <th>Faixa</th>
                            <th>Em relação ao discente</th>
                            <th class="gs-numero">Respostas</th>
                            <th class="gs-numero">Acerto bruto</th>
                        </tr>
                    </thead>
                    <tbody>
                        {#each comMedida as funcao (funcao.id)}
                            <TableBodyRow>
                                <td>
                                    <strong>{rotulo(funcao)}</strong>
                                    {#if funcao.arquivado}
                                        <Selo tom="neutro" tamanho="sm">arquivada</Selo>
                                    {/if}
                                </td>
                                <td class="gs-numero">
                                    <strong>{numero(funcao.escala?.medida)}</strong>
                                    <span class="sys-muted">({numero(funcao.escala?.inferior)} a {numero(funcao.escala?.superior)})</span>
                                </td>
                                <td>
                                    {#if funcao.faixa}
                                        {#if funcao.faixa.firme}
                                            <Selo tom={TONS_FAIXA[funcao.faixa.valor]} tamanho="sm">
                                                {ROTULOS_FAIXA[funcao.faixa.valor]}
                                            </Selo>
                                        {:else}
                                            <span class="gs-mapa-entre">
                                                entre
                                                <Selo tom={TONS_FAIXA[funcao.faixa.inferior]} tamanho="sm">
                                                    {ROTULOS_FAIXA[funcao.faixa.inferior]}
                                                </Selo>
                                                e
                                                <Selo tom={TONS_FAIXA[funcao.faixa.superior]} tamanho="sm">
                                                    {ROTULOS_FAIXA[funcao.faixa.superior]}
                                                </Selo>
                                            </span>
                                        {/if}
                                    {:else}
                                        <span class="sys-muted">poucas respostas</span>
                                    {/if}
                                </td>
                                <td>
                                    {#if funcao.relativo}
                                        <Selo tom={TONS_RELATIVO[funcao.relativo.classe]} tamanho="sm">
                                            {ROTULOS_RELATIVO[funcao.relativo.classe]}
                                        </Selo>
                                        <span class="sys-muted">
                                            {funcao.relativo.diferenca > 0 ? '+' : ''}{numero(funcao.relativo.diferenca)}
                                        </span>
                                    {:else}
                                        <span class="sys-muted">{SEM_DATA}</span>
                                    {/if}
                                </td>
                                <td class="gs-numero">{funcao.respostas}</td>
                                <td class="gs-numero">{funcao.bruto === null ? SEM_DATA : `${numero(funcao.bruto)}%`}</td>
                            </TableBodyRow>
                        {/each}
                    </tbody>
                </Table>
            </div>
        </div>

        {#if comMedida.some((funcao) => funcao.arquivado)}
            <p class="sys-muted gs-mapa-nota">
                Funções <em>arquivadas</em> aparecem enquanto houver questões ligadas a elas; somem depois que as
                questões forem reclassificadas no Classificador de itens avaliativos.
            </p>
        {/if}

        {#if semMedida.length > 0}
            <p class="sys-muted gs-mapa-nota">
                Sem medida (nenhuma resposta a item calibrado): {semMedida.map(rotulo).join(', ')}.
            </p>
        {/if}

        <section class="gs-mapa-evolucao" aria-labelledby="gs-mapa-evolucao-titulo">
            <div class="gs-mapa-evolucao-topo">
                <h4 id="gs-mapa-evolucao-titulo" class="gs-mapa-subtitulo">Evolução semanal</h4>
                <label class="gs-filtro">
                    <span>Função</span>
                    <select class="sys-selecao sys-selecao-sm" value={funcaoEvolucao?.id ?? 0}
                        onchange={(evento) => (funcaoEvolucaoId = Number((evento.currentTarget as HTMLSelectElement).value))}
                        aria-label="Função da evolução semanal">
                        {#each comMedida as funcao (funcao.id)}
                            <option value={funcao.id}>{rotulo(funcao)}</option>
                        {/each}
                    </select>
                </label>
            </div>
            {#if seriesEvolucao.length > 0}
                <LineChart series={seriesEvolucao} sufixo="" min={0} max={100} altura="16rem"
                    ariaLabel={`Evolução semanal da medida de ${funcaoEvolucao ? rotulo(funcaoEvolucao) : ''}`} />
                <p class="sys-muted gs-mapa-nota">
                    Cada ponto usa só as respostas daquela semana (segunda a domingo); as linhas tracejadas são o
                    intervalo de 95%.
                </p>
            {:else}
                <p class="sys-vazio">Nenhuma semana com respostas suficientes nesta função.</p>
            {/if}
        </section>
    {/if}

    <details class="gs-mapa-metodo">
        <summary>Como o mapa é calculado</summary>
        <ol>
            <li>
                <strong>Medida da função:</strong> a habilidade θ do discente estimada só com as respostas aos itens da
                função, com a dificuldade <em>b</em> de cada item calibrada pela TRI (Rasch).
            </li>
            <li>
                <strong>Escala 0–100:</strong> a chance de acerto num item de dificuldade média do banco; o intervalo
                de 95% vem do erro-padrão de θ.
            </li>
            <li>
                <strong>Faixa:</strong> a faixa da medida. Quando o intervalo cruza duas faixas, a função fica
                “entre” elas. Abaixo de {mapa.minrespostas} respostas não há faixa nem comparação.
            </li>
            <li>
                <strong>Em relação ao discente:</strong> a função comparada com a habilidade do próprio discente sem
                os itens dela. É <em>mais desenvolvida</em> ou <em>a desenvolver</em> só quando a diferença passa de
                {numero(mapa.zcritico, 2)} erros-padrão (Bonferroni pelas {mapa.comparadas} funções comparadas).
            </li>
            <li>
                <strong>Itens com mais de uma função</strong> contam para todas as funções do item, então funções
                classificadas sempre juntas tendem a ter medidas parecidas.
            </li>
        </ol>
        <p class="sys-muted">
            Leitura para investigação pedagógica, não diagnóstico. A interpretação é do professor, no Parecer cognitivo.
        </p>
    </details>
</CartaoPainel>

<style>
    .gs-mapa-nota {
        margin: 0 0 0.75rem;
        font-size: 0.85rem;
    }
    .gs-mapa-faixas {
        display: flex;
        flex-wrap: wrap;
        gap: 0.4rem 1rem;
        align-items: center;
        margin: 0 0 1rem;
        padding: 0;
        list-style: none;
        font-size: 0.85rem;
    }
    .gs-mapa-grade {
        display: grid;
        grid-template-columns: minmax(0, 22rem) minmax(0, 1fr);
        gap: 1rem;
        align-items: start;
    }
    .gs-mapa-grade > :only-child {
        grid-column: 1 / -1;
    }
    .gs-mapa-radar {
        margin: 0;
        height: 22rem;
        display: grid;
        grid-template-rows: minmax(0, 1fr) auto;
    }
    .gs-mapa-radar figcaption {
        font-size: 0.8rem;
        text-align: center;
    }
    .gs-mapa-tabela {
        min-width: 0;
    }
    .gs-mapa-entre {
        display: inline-flex;
        flex-wrap: wrap;
        gap: 0.25rem;
        align-items: center;
        font-size: 0.8rem;
    }
    .gs-mapa-evolucao {
        margin-top: 1.25rem;
    }
    .gs-mapa-evolucao-topo {
        display: flex;
        flex-wrap: wrap;
        justify-content: space-between;
        align-items: end;
        gap: 0.75rem;
        margin-bottom: 0.5rem;
    }
    .gs-mapa-subtitulo {
        margin: 0;
        font-size: 1rem;
        color: var(--sys-texto);
    }
    .gs-mapa-metodo {
        margin-top: 1rem;
        font-size: 0.85rem;
    }
    .gs-mapa-metodo summary {
        cursor: pointer;
        font-weight: 600;
        color: var(--sys-brand);
    }
    .gs-mapa-metodo summary:focus-visible {
        outline: 2px solid var(--sys-acento);
        outline-offset: 2px;
    }
    .gs-numero {
        text-align: right;
        white-space: nowrap;
    }
    @media (max-width: 900px) {
        .gs-mapa-grade {
            grid-template-columns: minmax(0, 1fr);
        }
    }
</style>
