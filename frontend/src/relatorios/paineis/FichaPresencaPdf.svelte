<script lang="ts">
    /**
     * Ficha de presença à instrução — o PDF do card "Relatório em PDF" do
     * relatório de listas de presença, desenhado só a partir do modelo
     * `listaPresencaPDF.odt` (mesmas linhas, rótulos e ordem): cabeçalho da
     * instituição, dia, curso, uma coluna por evento da modalidade de horário
     * (chefe da turma, docente ausente?, unidade didática), uma linha por
     * discente com P/A (motivo), parecer do docente e os totais. Uma ficha por
     * dia (as agendas do mesmo tempo dividem a coluna), cada uma começando numa
     * página; discentes que passam da página continuam sem repetir o cabeçalho.
     */
    import { dataFicha, type FichaPresenca } from './fichaPresenca';

    let { fichas, curso, turma }: { fichas: FichaPresenca[]; curso: string; turma: string } = $props();
</script>

<!-- A4 deitado só enquanto as fichas existem (o bloco só é montado para a
     impressão do card): uma página nomeada forçaria uma quebra e podia deixar
     uma primeira página em branco. -->
<svelte:head>
    {@html '<style id="gs-ficha-pdf-pagina">@page { size: A4 landscape; margin: 12mm; }</style>'}
</svelte:head>

{#each fichas as ficha (ficha.chave)}
    {@const colunas = ficha.colunas.length}
    <article class="gs-ficha-pdf" aria-label={`Ficha de presença à instrução de ${dataFicha(ficha.dia)}`}>
        <!-- Sem <thead>/<tfoot>: o navegador repetiria esses grupos a cada página.
             O topo e o rodapé ficam inteiros; só as linhas dos discentes continuam
             na página seguinte, sem repetir o cabeçalho do dia. -->
        <table class="gs-ficha-pdf-tabela">
            <tbody class="gs-ficha-pdf-topo">
                <tr>
                    <th colspan={2 + colunas} class="gs-ficha-pdf-titulo">
                        <span>ACADEMIA DA FORÇA AÉREA</span>
                        <span>DIVISÃO DE ENSINO</span>
                        <span>FICHA DE PRESENÇA À INSTRUÇÃO</span>
                    </th>
                </tr>
                <tr>
                    <th scope="row" class="gs-ficha-pdf-rotulo">Dia:</th>
                    <td colspan={1 + colunas}>{dataFicha(ficha.dia)}</td>
                </tr>
                <tr>
                    <th scope="row" class="gs-ficha-pdf-rotulo">Nome do curso:</th>
                    <td colspan={1 + colunas}>{curso}</td>
                </tr>
                <tr>
                    <th scope="row" class="gs-ficha-pdf-rotulo">Nome da turma:</th>
                    <td colspan={1 + colunas}>{turma || '—'}</td>
                </tr>
                <tr>
                    <td></td>
                    <th scope="row">Chefe da turma:</th>
                    {#each ficha.colunas as coluna (coluna.chave)}
                        <td class="gs-ficha-pdf-centro">{coluna.chefe || '—'}</td>
                    {/each}
                </tr>
                <tr>
                    <td></td>
                    <th scope="row">Docente ausente?</th>
                    {#each ficha.colunas as coluna (coluna.chave)}
                        <td class="gs-ficha-pdf-centro">
                            <span>{coluna.docente || '—'}</span>
                            <span>{coluna.docenteausente || '—'}</span>
                        </td>
                    {/each}
                </tr>
                <tr>
                    <td></td>
                    <td class="gs-ficha-pdf-centro">Unidade didática do evento</td>
                    {#each ficha.colunas as coluna (coluna.chave)}
                        <td class="gs-ficha-pdf-centro">{coluna.unidade || '—'}</td>
                    {/each}
                </tr>
                <tr>
                    <th scope="col">Nº</th>
                    <th scope="col">Discente</th>
                    {#each ficha.colunas as coluna (coluna.chave)}
                        <th scope="col">
                            <span>{coluna.evento}</span>
                            <span class="gs-ficha-pdf-horario">{coluna.horario}</span>
                        </th>
                    {/each}
                </tr>
            </tbody>
            <tbody class="gs-ficha-pdf-discentes">
                {#each ficha.discentes as discente (discente.userid)}
                    <tr>
                        <td class="gs-ficha-pdf-centro">{discente.username || discente.userid}</td>
                        <td>{discente.nome}</td>
                        {#each discente.celulas as valor, indice (indice)}
                            <td class="gs-ficha-pdf-centro">{valor ?? '—'}</td>
                        {/each}
                    </tr>
                {/each}
            </tbody>
            <tbody class="gs-ficha-pdf-rodape">
                <tr>
                    <th scope="row" colspan="2" class="gs-ficha-pdf-rotulo">Parecer do docente:</th>
                    {#each ficha.colunas as coluna (coluna.chave)}
                        <td class="gs-ficha-pdf-centro">{coluna.parecer || '—'}</td>
                    {/each}
                </tr>
                <tr>
                    <th scope="row" class="gs-ficha-pdf-rotulo">Total de Discentes:</th>
                    <td></td>
                    {#each ficha.colunas as coluna (coluna.chave)}
                        <td class="gs-ficha-pdf-centro">{coluna.totaldiscentes}</td>
                    {/each}
                </tr>
                <tr>
                    <th scope="row" class="gs-ficha-pdf-rotulo">Total de Ausências:</th>
                    <td></td>
                    {#each ficha.colunas as coluna (coluna.chave)}
                        <td class="gs-ficha-pdf-centro">{coluna.totalausencias}</td>
                    {/each}
                </tr>
            </tbody>
        </table>
    </article>
{/each}

<style>
    /* O desenho do modelo: tabela de bordas finas, fonte com serifa e texto
       centralizado nas colunas dos eventos. */
    .gs-ficha-pdf {
        color: var(--sys-texto);
        font-family: 'Liberation Serif', 'Times New Roman', serif;
        font-size: 10pt;
    }
    .gs-ficha-pdf + .gs-ficha-pdf {
        break-before: page;
    }
    .gs-ficha-pdf-tabela {
        width: 100%;
        border-collapse: collapse;
        table-layout: auto;
    }
    .gs-ficha-pdf-tabela th,
    .gs-ficha-pdf-tabela td {
        padding: 0.15rem 0.3rem;
        border: 1px solid currentColor;
        vertical-align: middle;
        font-weight: 400;
        text-align: left;
    }
    .gs-ficha-pdf-tabela th[scope='col'],
    .gs-ficha-pdf-tabela th[scope='row']:not(.gs-ficha-pdf-rotulo) {
        font-weight: 700;
        text-align: center;
    }
    .gs-ficha-pdf-tabela th span,
    .gs-ficha-pdf-tabela td span {
        display: block;
    }
    .gs-ficha-pdf-titulo {
        font-weight: 700 !important;
        text-align: center !important;
    }
    .gs-ficha-pdf-centro {
        text-align: center !important;
    }
    .gs-ficha-pdf-horario {
        font-weight: 400;
    }
    .gs-ficha-pdf-tabela tr {
        break-inside: avoid;
    }
    /* Topo e rodapé não se partem entre páginas; os discentes, sim (linha a linha). */
    .gs-ficha-pdf-topo,
    .gs-ficha-pdf-rodape {
        break-inside: avoid;
    }
    .gs-ficha-pdf-topo {
        break-after: avoid;
    }
</style>
