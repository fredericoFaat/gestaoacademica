<script lang="ts">
    /**
     * Relatório agregado de enquetes — o PDF do card "Relatórios" do relatório de
     * enquetes. Um bloco por **modalidade** (as enquetes com as mesmas perguntas
     * são somadas): cabeçalho da instituição, as enquetes que entraram, os totais
     * (enviados, respondidos, pendentes e taxa) e, por pergunta, a distribuição
     * em **valores inteiros** e em **porcentagem** sobre as respostas da pergunta,
     * com a média nas numéricas/escala/Likert e os textos nas abertas. A4 em pé;
     * cada modalidade começa numa página.
     */
    import { SEM_DATA, dataCurta } from '../../lib/datas';
    import type { GrupoEnquetesAgregado } from '../tipos';

    let { grupos, geradoEm }: { grupos: GrupoEnquetesAgregado[]; geradoEm: number } = $props();

    const TIPOS: Record<string, string> = {
        curta: 'Resposta curta',
        longa: 'Resposta longa',
        alternativas5: 'Múltipla escolha',
        numerica: 'Numérica',
        escala10: 'Escala de 1 a 10',
        likert5: 'Escala Likert',
    };

    /** Porcentagem com vírgula e uma casa (ex.: 33,3%). */
    function pct(valor: number): string {
        return `${valor.toLocaleString('pt-BR', { minimumFractionDigits: 1, maximumFractionDigits: 1 })}%`;
    }

    function periodo(inicio: number, fim: number): string {
        return inicio || fim ? `${dataCurta(inicio)} a ${dataCurta(fim)}` : SEM_DATA;
    }
</script>

<svelte:head>
    {@html '<style id="gs-ficha-enquetes-pdf-pagina">@page { size: A4 portrait; margin: 14mm; }</style>'}
</svelte:head>

{#each grupos as grupo (grupo.modalidadeid)}
    <article class="gs-fe-pdf" aria-label={`Relatório agregado da modalidade ${grupo.modalidade}`}>
        <header class="gs-fe-cabecalho">
            <span>ACADEMIA DA FORÇA AÉREA</span>
            <span>DIVISÃO DE ENSINO</span>
            <span>RELATÓRIO AGREGADO DE ENQUETES</span>
        </header>

        <table class="gs-fe-tabela">
            <tbody>
                <tr><th scope="row">Modalidade:</th><td colspan="3">{grupo.modalidade}</td></tr>
                <tr>
                    <th scope="row">Enviados:</th><td>{grupo.estatisticas.enviados}</td>
                    <th scope="row">Respondidos:</th><td>{grupo.estatisticas.respondidos}</td>
                </tr>
                <tr>
                    <th scope="row">Pendentes:</th><td>{grupo.estatisticas.pendentes}</td>
                    <th scope="row">Taxa de resposta:</th><td>{grupo.estatisticas.taxa}%</td>
                </tr>
                <tr><th scope="row">Gerado em:</th><td colspan="3">{dataCurta(geradoEm)}</td></tr>
            </tbody>
        </table>

        <h2 class="gs-fe-secao">Enquetes agregadas ({grupo.enquetes.length})</h2>
        <table class="gs-fe-tabela">
            <tbody>
                <tr>
                    <th scope="col">Título</th>
                    <th scope="col">Período</th>
                    <th scope="col">Enviados</th>
                    <th scope="col">Respondidos</th>
                    <th scope="col">Taxa</th>
                </tr>
                {#each grupo.enquetes as enquete (enquete.id)}
                    <tr>
                        <td>{enquete.title}{enquete.anonima ? ' (anônima)' : ''}</td>
                        <td>{periodo(enquete.datainicio, enquete.datafim)}</td>
                        <td class="gs-fe-num">{enquete.enviados}</td>
                        <td class="gs-fe-num">{enquete.respondidos}</td>
                        <td class="gs-fe-num">
                            {enquete.enviados ? Math.round((enquete.respondidos / enquete.enviados) * 100) : 0}%
                        </td>
                    </tr>
                {/each}
            </tbody>
        </table>

        <h2 class="gs-fe-secao">Resultados por pergunta</h2>
        {#if grupo.perguntas.length === 0}
            <p>A modalidade não tem perguntas respondíveis.</p>
        {/if}
        {#each grupo.perguntas as pergunta (pergunta.numero)}
            <section class="gs-fe-pergunta">
                <h3>{pergunta.numero}. {pergunta.enunciado || SEM_DATA}</h3>
                <p class="gs-fe-meta">
                    {TIPOS[pergunta.tipo] ?? pergunta.tipo} · {pergunta.total}
                    {pergunta.total === 1 ? 'resposta' : 'respostas'}
                    {#if pergunta.media !== null}
                        · média {pergunta.media.toLocaleString('pt-BR')}{pergunta.tipo === 'likert5' ? ' (pelos pesos)' : ''}
                    {/if}
                </p>
                {#if pergunta.tipo === 'curta' || pergunta.tipo === 'longa'}
                    {#if pergunta.textos.length === 0}
                        <p>Sem respostas.</p>
                    {:else}
                        <ol class="gs-fe-textos">
                            {#each pergunta.textos as texto, indice (indice)}<li>{texto}</li>{/each}
                        </ol>
                    {/if}
                {:else if pergunta.distribuicao.length === 0}
                    <p>Sem respostas.</p>
                {:else}
                    <table class="gs-fe-tabela">
                        <tbody>
                            <tr>
                                <th scope="col">Resposta</th>
                                <th scope="col">Quantidade</th>
                                <th scope="col">Porcentagem</th>
                            </tr>
                            {#each pergunta.distribuicao as item (item.rotulo)}
                                <tr>
                                    <td>{item.rotulo}{item.peso ? ` (peso ${item.peso})` : ''}</td>
                                    <td class="gs-fe-num">{item.total}</td>
                                    <td class="gs-fe-num">{pct(item.percentual)}</td>
                                </tr>
                            {/each}
                            <tr class="gs-fe-total">
                                <th scope="row">Total</th>
                                <td class="gs-fe-num">{pergunta.total}</td>
                                <td class="gs-fe-num">{pergunta.total ? '100%' : '0%'}</td>
                            </tr>
                        </tbody>
                    </table>
                {/if}
            </section>
        {/each}
    </article>
{/each}

<style>
    /* Sem cor de tela: o PDF é texto preto sobre branco, com bordas finas. */
    .gs-fe-pdf {
        color: var(--sys-texto);
        font-family: 'Liberation Serif', 'Times New Roman', serif;
        font-size: 10.5pt;
    }
    .gs-fe-pdf + .gs-fe-pdf {
        break-before: page;
    }
    .gs-fe-cabecalho {
        display: grid;
        text-align: center;
        font-weight: 700;
        margin-bottom: 0.6rem;
    }
    .gs-fe-secao {
        font-size: 11.5pt;
        font-weight: 700;
        margin: 0.8rem 0 0.35rem;
        break-after: avoid;
    }
    .gs-fe-tabela {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 0.4rem;
    }
    .gs-fe-tabela th,
    .gs-fe-tabela td {
        border: 1px solid currentColor;
        padding: 0.2rem 0.4rem;
        text-align: left;
        vertical-align: top;
    }
    .gs-fe-tabela th[scope='row'] {
        white-space: nowrap;
        width: 1%;
    }
    .gs-fe-tabela tr {
        break-inside: avoid;
    }
    .gs-fe-num {
        text-align: right !important;
        white-space: nowrap;
    }
    .gs-fe-total {
        font-weight: 700;
    }
    .gs-fe-pergunta {
        break-inside: avoid;
        margin-bottom: 0.5rem;
    }
    .gs-fe-pergunta h3 {
        font-size: 10.5pt;
        font-weight: 700;
        margin: 0.4rem 0 0.1rem;
    }
    .gs-fe-meta {
        margin: 0 0 0.25rem;
        font-size: 9.5pt;
    }
    .gs-fe-textos {
        margin: 0;
        padding-left: 1.3rem;
    }
    .gs-fe-textos li {
        break-inside: avoid;
    }
</style>
