<script lang="ts">
    /**
     * Diário de rotina — o PDF do card "Relatório em PDF" do relatório de diários
     * de rotina, no mesmo desenho das fichas de presença e de instrução:
     * cabeçalho da instituição, identificação do diário (título, curso, modalidade
     * de fluxo, situação e envio) e a tabela dos registros (data, descrição,
     * legendas, turma, subturmas e unidades didáticas), com os pareceres. Um
     * diário por página, A4 deitado; as linhas que passam da página continuam na
     * seguinte sem repetir o cabeçalho (sem `<thead>`/`<tfoot>`).
     */
    import { SEM_DATA, dataCurta, dataHora } from '../../lib/datas';
    import type { ResumoRotina } from '../tipos';

    let { rotinas }: { rotinas: ResumoRotina[] } = $props();

    /** Legendas do registro (as antigas têm só a primeira), com a sigla. */
    function legendas(registro: ResumoRotina['registros'][number]): string {
        const lista = registro.legendas?.length
            ? registro.legendas
            : (registro.legenda ? [{ title: registro.legenda, sigla: registro.legendasigla }] : []);
        return lista.map((item) => (item.sigla ? `${item.sigla} — ${item.title}` : item.title)).join(' / ');
    }

    /** Dias do diário: os marcados na matriz ou, nos antigos, a data de cada registro. */
    function dias(rotina: ResumoRotina): string {
        if (rotina.dias?.length) {
            return rotina.dias.map((d) => `${d.slice(8, 10)}/${d.slice(5, 7)}/${d.slice(0, 4)}`).join(', ');
        }
        return [...new Set(rotina.registros.map((r) => dataCurta(r.data)))].join(', ') || SEM_DATA;
    }
</script>

<svelte:head>
    {@html '<style id="gs-ficha-rotina-pdf-pagina">@page { size: A4 landscape; margin: 12mm; }</style>'}
</svelte:head>

{#each rotinas as rotina (rotina.id)}
    <article class="gs-ficha-pdf" aria-label={`Diário de rotina ${rotina.title}`}>
        <table class="gs-ficha-pdf-tabela">
            <tbody class="gs-ficha-pdf-topo">
                <tr>
                    <th colspan="6" class="gs-ficha-pdf-titulo">
                        <span>ACADEMIA DA FORÇA AÉREA</span>
                        <span>DIVISÃO DE ENSINO</span>
                        <span>DIÁRIO DE ROTINA</span>
                    </th>
                </tr>
                <tr>
                    <th scope="row" class="gs-ficha-pdf-rotulo">Título:</th>
                    <td colspan="5">{rotina.title || rotina.name}</td>
                </tr>
                <tr>
                    <th scope="row" class="gs-ficha-pdf-rotulo">Nome do curso:</th>
                    <td colspan="5">{rotina.curso || SEM_DATA}</td>
                </tr>
                <tr>
                    <th scope="row" class="gs-ficha-pdf-rotulo">Dias:</th>
                    <td colspan="5">{dias(rotina)}</td>
                </tr>
                <tr>
                    <th scope="row" class="gs-ficha-pdf-rotulo">Modalidade de fluxo:</th>
                    <td colspan="2">{rotina.tipo || SEM_DATA}</td>
                    <th scope="row" class="gs-ficha-pdf-rotulo">Situação:</th>
                    <td colspan="2">
                        {rotina.arquivada ? 'Arquivado' : 'Em andamento'}
                        · enviado em {dataHora(rotina.timecreated)}
                    </td>
                </tr>
                <tr>
                    <th scope="col">Data</th>
                    <th scope="col">Descrição</th>
                    <th scope="col">Legendas</th>
                    <th scope="col">Turma</th>
                    <th scope="col">Subturmas</th>
                    <th scope="col">Unidades didáticas</th>
                </tr>
            </tbody>
            <tbody>
                {#if rotina.registros.length === 0}
                    <tr><td colspan="6" class="gs-ficha-pdf-centro">Nenhum registro.</td></tr>
                {/if}
                {#each rotina.registros as registro, indice (registro.id ?? indice)}
                    <tr>
                        <td class="gs-ficha-pdf-centro">{dataCurta(registro.data)}</td>
                        <td>{registro.descricao || SEM_DATA}</td>
                        <td>{legendas(registro) || SEM_DATA}</td>
                        <td>{registro.turma || SEM_DATA}</td>
                        <td>{registro.subturmas.map((item) => item.nome).join(', ') || SEM_DATA}</td>
                        <td>{registro.unidades.map((item) => item.nome).join(', ') || SEM_DATA}</td>
                    </tr>
                {/each}
            </tbody>
            <tbody class="gs-ficha-pdf-rodape">
                <tr>
                    <th scope="row" class="gs-ficha-pdf-rotulo">Total de registros:</th>
                    <td colspan="5">{rotina.registros.length}</td>
                </tr>
                <tr>
                    <th scope="row" class="gs-ficha-pdf-rotulo">Parecer do analista:</th>
                    <td colspan="5">
                        {#if rotina.pareceres.length === 0}
                            {SEM_DATA}
                        {:else}
                            {#each rotina.pareceres as parecer, i (i)}
                                <p class="gs-ficha-pdf-parecer">
                                    {parecer.parecer || SEM_DATA}
                                    <span>({parecer.usuario || SEM_DATA}, {dataHora(parecer.timemodified)})</span>
                                </p>
                            {/each}
                        {/if}
                    </td>
                </tr>
            </tbody>
        </table>
    </article>
{/each}

<style>
    /* O traço das fichas de presença e de instrução: tabela de bordas finas e
       fonte com serifa; cada diário começa numa página. */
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
    }
    .gs-ficha-pdf-tabela th,
    .gs-ficha-pdf-tabela td {
        border: 1px solid currentColor;
        padding: 0.2rem 0.35rem;
        vertical-align: top;
        text-align: left;
    }
    .gs-ficha-pdf-tabela th[scope='col'] {
        text-align: center;
    }
    .gs-ficha-pdf-tabela tr {
        break-inside: avoid;
    }
    .gs-ficha-pdf-titulo {
        text-align: center !important;
    }
    .gs-ficha-pdf-titulo span {
        display: block;
        font-weight: 700;
    }
    .gs-ficha-pdf-rotulo {
        white-space: nowrap;
        font-weight: 700;
    }
    .gs-ficha-pdf-centro {
        text-align: center !important;
    }
    /* Topo e rodapé não se partem entre páginas; os registros, sim (linha a linha). */
    .gs-ficha-pdf-topo,
    .gs-ficha-pdf-rodape {
        break-inside: avoid;
    }
    .gs-ficha-pdf-topo {
        break-after: avoid;
    }
    .gs-ficha-pdf-parecer {
        margin: 0 0 0.15rem;
    }
    .gs-ficha-pdf-parecer span {
        font-size: 8.5pt;
    }
</style>
