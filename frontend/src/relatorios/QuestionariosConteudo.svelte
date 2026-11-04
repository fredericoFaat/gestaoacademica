<script lang="ts">
    /**
     * Bloco **Questionários** do Diagnóstico discente (§16).
     *
     * É o conteúdo do antigo Relatório de questionários, sem seletor de discente
     * e sem cartão próprio: o diagnóstico escolhe o estudante e envolve este
     * bloco no cartão da seção. Os conteúdos curriculares e as competências de
     * cada questão continuam vindo do Classificador de itens avaliativos.
     */
    import { dataCurta, dataHora, SEM_DATA } from '../lib/datas';
    import LineChart from '../lib/graficos/LineChart.svelte';
    import type { SerieLinha } from '../lib/graficos/types';
    import type { RelatorioQuestionarios, SerieEvolucaoQuestionario } from './questionarios/tipos';

    let { relatorio }: { relatorio: RelatorioQuestionarios } = $props();

    let cursosComTentativas = $derived(relatorio.cursos.filter((curso) => curso.quizzes.length > 0));
    let totalTentativas = $derived(cursosComTentativas.reduce((soma, curso) => soma
        + curso.quizzes.reduce((parcial, quiz) => parcial + quiz.tentativas.length, 0), 0));

    // Gráfico de linhas: % de acerto de cada conteúdo na data dos resultados.
    let evolucao = $derived(relatorio.evolucao);
    let temEvolucao = $derived(evolucao.series.some((serie) => serie.pontos.length > 0));

    /** Séries do gráfico de linhas (ECharts), já no formato de `LineChart`. */
    let seriesEvolucao = $derived<SerieLinha[]>(
        evolucao.series
            .filter((serie: SerieEvolucaoQuestionario) => serie.pontos.length > 0)
            .map((serie: SerieEvolucaoQuestionario) => ({
                id: serie.id,
                rotulo: serie.nome,
                pontos: serie.pontos.map((ponto) => ({
                    data: ponto.data,
                    valor: ponto.percentual,
                    nota: `${ponto.questoes} questão(ões)`,
                })),
            })),
    );
</script>

<p class="sys-muted gs-questionarios-nota">
    {relatorio.usuario.nome} ({relatorio.usuario.username}) · {cursosComTentativas.length} curso(s)
    com tentativas · {totalTentativas} tentativa(s)
</p>

{#if cursosComTentativas.length === 0}
    <p class="sys-vazio">Nenhuma tentativa finalizada nos cursos com matrícula ativa.</p>
{:else}
    <div class="gs-questionarios-bloco">
        <h4 class="gs-passo-subtitulo">Acerto por conteúdo curricular</h4>
        <p class="sys-muted gs-questionarios-nota">
            Percentual ponderado pela nota de cada questão, em todas as tentativas do discente.
        </p>
        {#if relatorio.conteudos.length === 0}
            <p class="sys-vazio">
                Nenhuma questão das tentativas está relacionada a um conteúdo curricular no Classificador.
            </p>
        {:else}
            <ul class="gs-questionarios-barras">
                {#each relatorio.conteudos as conteudo (conteudo.id)}
                    <li>
                        <span class="gs-questionarios-rotulo" title={conteudo.nome}>{conteudo.nome}</span>
                        <span class="gs-questionarios-trilho" aria-hidden="true">
                            <span class="gs-questionarios-preenchida"
                                style:width={`${conteudo.percentual}%`}></span>
                        </span>
                        <span class="gs-questionarios-valor">{conteudo.percentual}%</span>
                        <span class="sys-muted gs-questionarios-questoes">{conteudo.questoes} questão(ões)</span>
                    </li>
                {/each}
            </ul>
        {/if}
    </div>

    <div class="gs-questionarios-bloco">
        <h4 class="gs-passo-subtitulo">Evolução do acerto por conteúdo</h4>
        <p class="sys-muted gs-questionarios-nota">
            Percentual de acerto de cada conteúdo curricular na data dos resultados, dia a dia.
        </p>
        {#if !temEvolucao}
            <p class="sys-vazio">Nenhum resultado com data para mostrar a evolução.</p>
        {:else}
            <LineChart
                series={seriesEvolucao}
                ariaLabel="Evolução do acerto por conteúdo curricular, com um ponto por dia de resultado"
            />
        {/if}
    </div>

    {#each cursosComTentativas as curso (curso.id)}
        <div class="gs-questionarios-bloco">
            <h4 class="gs-passo-subtitulo">{curso.nome}</h4>
            {#each curso.quizzes as quiz (quiz.id)}
                <div class="gs-questionarios-quiz">
                    <h5>{quiz.nome}</h5>
                    {#each quiz.tentativas as tentativa (tentativa.id)}
                        <details class="gs-questionarios-tentativa">
                            <summary>
                                <span>Tentativa {tentativa.numero}</span>
                                <span class="sys-muted gs-questionarios-resumo">
                                    {dataCurta(tentativa.fim)}
                                    {#if tentativa.nota !== null} · nota {tentativa.nota.toFixed(2)}{/if}
                                </span>
                            </summary>
                            <p class="sys-muted gs-questionarios-nota">
                                Início {dataHora(tentativa.inicio)} · Fim {dataHora(tentativa.fim)}
                            </p>

                            {#if tentativa.questoes.length === 0}
                                <p class="sys-vazio">Nenhuma questão registrada nesta tentativa.</p>
                            {:else}
                                <div class="overflow-x-auto">
                                    <table class="sys-tabela">
                                        <thead>
                                            <tr><th>Questão</th><th>Acerto</th><th>Conteúdos</th></tr>
                                        </thead>
                                        <tbody>
                                            {#each tentativa.questoes as questao (questao.id)}
                                                <tr>
                                                    <td>{questao.nome}</td>
                                                    <td>{questao.percentual}%</td>
                                                    <td>
                                                        {questao.conteudos.length > 0
                                                            ? questao.conteudos.join(' · ')
                                                            : SEM_DATA}
                                                    </td>
                                                </tr>
                                            {/each}
                                        </tbody>
                                    </table>
                                </div>
                            {/if}

                            {#if tentativa.conteudos.length > 0}
                                <h6 class="gs-questionarios-subtitulo">Conteúdos e competências</h6>
                                <ul class="gs-questionarios-conteudos">
                                    {#each tentativa.conteudos as conteudo (conteudo.id)}
                                        <li>
                                            <span class="gs-questionarios-conteudo">
                                                <strong>{conteudo.nome}</strong>
                                                <span class="sys-muted">· {conteudo.percentual}% em {conteudo.questoes} questão(ões)</span>
                                            </span>
                                            {#if conteudo.competencias.length > 0}
                                                <span class="sys-muted gs-questionarios-competencias">
                                                    {conteudo.competencias.join(' · ')}
                                                </span>
                                            {/if}
                                        </li>
                                    {/each}
                                </ul>
                            {/if}
                        </details>
                    {/each}
                </div>
            {/each}
        </div>
    {/each}
{/if}

<style>
    .gs-questionarios-bloco {
        margin-top: 1rem;
    }

    .gs-questionarios-nota {
        margin: 0 0 0.6rem;
        font-size: 0.82rem;
    }

    .gs-questionarios-barras {
        display: flex;
        flex-direction: column;
        gap: 0.45rem;
        list-style: none;
        margin: 0;
        padding: 0;
    }

    .gs-questionarios-barras li {
        display: grid;
        grid-template-columns: minmax(6rem, 12rem) minmax(0, 1fr) auto auto;
        align-items: center;
        gap: 0.5rem;
        font-size: 0.8rem;
    }

    .gs-questionarios-rotulo {
        font-weight: 650;
        color: var(--sys-texto);
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .gs-questionarios-trilho {
        height: 0.55rem;
        border-radius: 0.3rem;
        background: color-mix(in oklab, var(--sys-brand) 10%, transparent);
        overflow: hidden;
    }

    .gs-questionarios-preenchida {
        display: block;
        height: 100%;
        border-radius: 0.3rem;
        background: var(--sys-brand);
    }

    .gs-questionarios-valor {
        font-weight: 650;
        color: var(--sys-texto);
    }

    .gs-questionarios-questoes {
        font-size: 0.72rem;
        white-space: nowrap;
    }

    .gs-questionarios-quiz {
        margin-top: 0.75rem;
    }

    .gs-questionarios-quiz h5 {
        margin: 0 0 0.35rem;
        font-size: 0.88rem;
        font-weight: 650;
        color: var(--sys-texto);
    }

    .gs-questionarios-tentativa {
        border-top: 1px solid var(--color-base-300);
        padding: 0.55rem 0;
    }

    .gs-questionarios-tentativa summary {
        cursor: pointer;
        display: flex;
        flex-wrap: wrap;
        gap: 0.35rem 0.6rem;
        align-items: baseline;
        font-weight: 650;
        font-size: 0.85rem;
        color: var(--sys-texto);
    }

    .gs-questionarios-tentativa summary:focus-visible {
        outline: 2px solid var(--sys-acento);
        outline-offset: 2px;
    }

    .gs-questionarios-resumo {
        font-weight: 400;
        font-size: 0.78rem;
    }

    .gs-questionarios-subtitulo {
        margin: 0.6rem 0 0.35rem;
        font-size: 0.82rem;
        font-weight: 650;
        color: var(--sys-texto);
    }

    .gs-questionarios-conteudos {
        display: flex;
        flex-direction: column;
        gap: 0.3rem;
        list-style: none;
        margin: 0;
        padding: 0;
        font-size: 0.8rem;
    }

    .gs-questionarios-conteudos li {
        display: flex;
        flex-direction: column;
        gap: 0.1rem;
        padding: 0.35rem 0;
        border-top: 1px dashed var(--color-base-300);
    }

    .gs-questionarios-conteudo {
        display: flex;
        flex-wrap: wrap;
        gap: 0.1rem 0.35rem;
        align-items: baseline;
    }

    .gs-questionarios-competencias {
        font-size: 0.75rem;
    }
</style>
