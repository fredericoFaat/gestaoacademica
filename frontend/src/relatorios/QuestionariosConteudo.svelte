<script lang="ts">
    import { Table, TableBodyRow } from 'flowbite-svelte';
    /**
     * Bloco **Questionários** do Diagnóstico discente (§16).
     *
     * É o conteúdo do antigo Relatório de questionários, sem seletor de discente
     * e sem cartão próprio: o diagnóstico escolhe o estudante e envolve este
     * bloco no cartão da seção.
     */
    import { dataCurta, dataHora } from '../lib/datas';
    import type { RelatorioQuestionarios } from './questionarios/tipos';

    let { relatorio }: { relatorio: RelatorioQuestionarios } = $props();

    let cursosComTentativas = $derived(relatorio.cursos.filter((curso) => curso.quizzes.length > 0));
    let totalTentativas = $derived(cursosComTentativas.reduce((soma, curso) => soma
        + curso.quizzes.reduce((parcial, quiz) => parcial + quiz.tentativas.length, 0), 0));
</script>

<p class="sys-muted gs-questionarios-nota">
    {relatorio.usuario.nome} ({relatorio.usuario.username}) · {cursosComTentativas.length} curso(s)
    com tentativas · {totalTentativas} tentativa(s)
</p>

{#if cursosComTentativas.length === 0}
    <p class="sys-vazio">Nenhuma tentativa finalizada nos cursos com matrícula ativa.</p>
{:else}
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
                                    <Table hoverable={true} striped={true} border={false} class="sys-tabela">
                                        <thead>
                                            <tr><th>Questão</th><th>Acerto</th></tr>
                                        </thead>
                                        <tbody>
                                            {#each tentativa.questoes as questao (questao.id)}
                                                <TableBodyRow>
                                                    <td>{questao.nome}</td>
                                                    <td>{questao.percentual}%</td>
                                                </TableBodyRow>
                                            {/each}
                                        </tbody>
                                    </Table>
                                </div>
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
</style>
