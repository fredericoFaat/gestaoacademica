<script lang="ts">
    /**
     * Relatório de diários de rotina (§1): cabeçalho com os atalhos de Análise e
     * Arquivo da modalidade, filtros (situação, curso, legenda e busca), a lista
     * com seleção para o CSV e, por diário, os registros em accordion (fechado
     * por padrão), com o fluxo e os pareceres.
     */
    import { Table, TableBodyRow } from 'flowbite-svelte';
    import { ArchiveOutline, CalendarEditOutline } from 'flowbite-svelte-icons';
    import Selo from '../../lib/ui/Selo.svelte';
    import RegistrosRotina from '../../lib/RegistrosRotina.svelte';
    import Paginacao from '../../lib/Paginacao.svelte';
    import { paginar, totalPaginas } from '../../lib/paginar';
    import { baixarCsv } from '../../lib/csv';
    import { SEM_DATA, dataCurta, dataHora } from '../../lib/datas';
    import { rotuloTipoEtapa } from '../../lib/fluxo';
    import type { ResumoRotina } from '../tipos';

    let {
        rotinas = [],
        podeAnalisar = false,
        podeArquivar = false,
        aoAnalisar,
        aoArquivar,
    }: {
        rotinas?: ResumoRotina[];
        podeAnalisar?: boolean;
        podeArquivar?: boolean;
        aoAnalisar: (evento: MouseEvent) => void;
        aoArquivar: (evento: MouseEvent) => void;
    } = $props();

    let situacao = $state<'todas' | 'ativas' | 'arquivadas'>('todas');
    let curso = $state('');
    let legenda = $state('');
    let busca = $state('');
    let selecionados = $state<number[]>([]);
    let pagina = $state(1);

    let cursos = $derived([...new Set(rotinas.map((r) => r.curso).filter(Boolean))].sort());
    /** Títulos das legendas do registro (as antigas têm só a primeira). */
    function titulosLegendas(g: ResumoRotina['registros'][number]): string[] {
        return g.legendas?.length ? g.legendas.map((l) => l.title) : (g.legenda ? [g.legenda] : []);
    }
    let legendas = $derived([...new Set(rotinas.flatMap((r) => r.registros.flatMap(titulosLegendas)).filter(Boolean))].sort());

    function normalizar(texto: string): string {
        return texto.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
    }

    let filtradas = $derived(rotinas.filter((rotina) => {
        if (situacao === 'ativas' && rotina.arquivada) return false;
        if (situacao === 'arquivadas' && !rotina.arquivada) return false;
        if (curso && rotina.curso !== curso) return false;
        if (legenda && !rotina.registros.some((g) => titulosLegendas(g).includes(legenda))) return false;
        const termo = normalizar(busca.trim());
        if (!termo) return true;
        return normalizar([rotina.title, rotina.tipo, rotina.curso,
            ...rotina.registros.map((g) => `${g.descricao} ${g.turma}`)].join(' ')).includes(termo);
    }));
    let paginas = $derived(totalPaginas(filtradas));
    let paginaMostrada = $derived(Math.min(pagina, paginas));
    let visiveis = $derived(paginar(filtradas, pagina));
    let totalRegistros = $derived(filtradas.reduce((soma, r) => soma + r.totalregistros, 0));

    // Trocar um filtro volta à primeira página.
    $effect(() => {
        situacao; curso; legenda; busca;
        pagina = 1;
    });

    function etapaAtual(rotina: ResumoRotina): string {
        return rotina.etapaatual
            ? `${rotuloTipoEtapa(rotina.etapaatual.tipo as 'analise' | 'arquivamento')} com ${rotina.etapaatual.usuario}`
            : 'Fluxo concluído';
    }

    function alternar(id: number, marcado: boolean): void {
        selecionados = marcado ? [...selecionados.filter((x) => x !== id), id] : selecionados.filter((x) => x !== id);
    }

    function selecionarPagina(): void {
        selecionados = [...new Set([...selecionados, ...visiveis.map((r) => r.id)])];
    }

    /** CSV: uma linha por registro; com seleção vão só os marcados, senão a lista filtrada. */
    function exportar(): void {
        const base = selecionados.length ? filtradas.filter((r) => selecionados.includes(r.id)) : filtradas;
        const linhas: string[][] = [[
            'Título', 'Modalidade de fluxo', 'Curso acadêmico', 'Situação', 'Etapa atual', 'Enviado em',
            'Dias do diário', 'Legendas', 'Siglas', 'Descrição', 'Turma', 'Subturmas', 'Unidades didáticas',
        ]];
        for (const rotina of base) {
            const comuns = [rotina.title, rotina.tipo, rotina.curso, rotina.arquivada ? 'Arquivado' : 'Em andamento',
                etapaAtual(rotina), dataHora(rotina.timecreated)];
            if (rotina.registros.length === 0) {
                linhas.push([...comuns, '', '', '', '', '', '', '']);
            }
            for (const g of rotina.registros) {
                const lista = g.legendas?.length ? g.legendas : [{ title: g.legenda, sigla: g.legendasigla }];
                const dias = rotina.dias?.length
                    ? rotina.dias.map((d) => `${d.slice(8, 10)}/${d.slice(5, 7)}/${d.slice(0, 4)}`).join('|')
                    : dataCurta(g.data);
                linhas.push([...comuns, dias, lista.map((l) => l.title).join('|'),
                    lista.map((l) => l.sigla).filter(Boolean).join('|'), g.descricao, g.turma,
                    g.subturmas.map((s) => s.nome).join('|'), g.unidades.map((u) => u.nome).join('|')]);
            }
        }
        baixarCsv('relatorio-diarios-de-rotina.csv', linhas);
    }
</script>

<section class="sys-cartao" aria-labelledby="gs-relatorio-rotina-titulo">
    <div class="sys-faixa-escura">
        <h2 id="gs-relatorio-rotina-titulo">Relatório de diários de rotina</h2>
    </div>
    <div class="sys-cartao-corpo gs-rotina-corpo">
        {#if podeAnalisar || podeArquivar}
            <div class="gs-rotina-acoes">
                {#if podeAnalisar}
                    <button type="button" class="sys-botao sys-btn-quadrado sys-btn-quadrado-rotulo" onclick={aoAnalisar}>
                        <CalendarEditOutline />
                        <span>Análise de diário de rotina</span>
                    </button>
                {/if}
                {#if podeArquivar}
                    <button type="button" class="sys-botao sys-btn-quadrado sys-btn-quadrado-rotulo" onclick={aoArquivar}>
                        <ArchiveOutline />
                        <span>Arquivo de diário de rotina</span>
                    </button>
                {/if}
            </div>
        {/if}

        <div class="gs-barra gs-barra-ampla">
            <label class="gs-filtro">
                <span>Situação</span>
                <select class="sys-selecao sys-selecao-sm" bind:value={situacao}>
                    <option value="todas">Todas</option>
                    <option value="ativas">Em andamento</option>
                    <option value="arquivadas">Arquivadas</option>
                </select>
            </label>
            <label class="gs-filtro">
                <span>Curso acadêmico</span>
                <select class="sys-selecao sys-selecao-sm" bind:value={curso}>
                    <option value="">Todos</option>
                    {#each cursos as item (item)}<option value={item}>{item}</option>{/each}
                </select>
            </label>
            <label class="gs-filtro">
                <span>Legenda</span>
                <select class="sys-selecao sys-selecao-sm" bind:value={legenda}>
                    <option value="">Todas</option>
                    {#each legendas as item (item)}<option value={item}>{item}</option>{/each}
                </select>
            </label>
            <label class="gs-filtro">
                <span>Buscar</span>
                <input class="sys-campo" type="search" bind:value={busca} placeholder="Título, descrição ou turma" />
            </label>
        </div>

        <p class="sys-muted" role="status">
            {filtradas.length} diário(s) · {totalRegistros} registro(s)
        </p>

        <div class="gs-rotina-acoes-lista">
            <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" onclick={selecionarPagina}
                disabled={visiveis.length === 0}>Selecionar todas</button>
            <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" onclick={() => (selecionados = [])}
                disabled={selecionados.length === 0}>Limpar</button>
            <button type="button" class="sys-botao sys-botao-primario sys-botao-sm" onclick={exportar}
                disabled={filtradas.length === 0}>Exportar CSV{selecionados.length ? ` (${selecionados.length})` : ''}</button>
        </div>

        {#if rotinas.length === 0}
            <p class="sys-vazio">Nenhum diário de rotina encaminhado.</p>
        {:else if filtradas.length === 0}
            <p class="sys-vazio">Nenhum diário de rotina com os filtros escolhidos.</p>
        {:else}
            <div class="gs-lista-tabela">
                <Table striped={true} border={false} class="sys-tabela" aria-label="Diários de rotina">
                    <thead>
                        <tr>
                            <th scope="col"><span class="sr-only">Seleção</span></th>
                            <th scope="col">Título</th>
                            <th scope="col">Curso acadêmico</th>
                            <th scope="col">Registros</th>
                            <th scope="col">Situação</th>
                            <th scope="col">Etapa atual</th>
                        </tr>
                    </thead>
                    <tbody>
                        {#each visiveis as rotina (rotina.id)}
                            <TableBodyRow>
                                <td>
                                    <input type="checkbox" checked={selecionados.includes(rotina.id)}
                                        aria-label={`Selecionar ${rotina.title}`}
                                        onchange={(e) => alternar(rotina.id, (e.currentTarget as HTMLInputElement).checked)} />
                                </td>
                                <td>
                                    <details class="gs-rotina-detalhe">
                                        <summary>{rotina.title}</summary>
                                        <p class="sys-muted">
                                            {rotina.tipo} · enviado em {dataHora(rotina.timecreated)}
                                            {#if rotina.arquivadaem} · arquivado em {dataHora(rotina.arquivadaem)}{/if}
                                        </p>
                                        <RegistrosRotina registros={rotina.registros} dias={rotina.dias ?? []}
                                            rotulo={`Registros de ${rotina.title}`} />
                                        {#if rotina.pareceres.length > 0}
                                            <h4 class="sys-cartao-titulo">Pareceres</h4>
                                            <ul class="gs-rotina-pareceres">
                                                {#each rotina.pareceres as parecer, i (i)}
                                                    <li>
                                                        <strong>{parecer.usuario}</strong>
                                                        <span class="sys-muted">{dataHora(parecer.timemodified)}</span>
                                                        <p>{parecer.parecer || SEM_DATA}</p>
                                                    </li>
                                                {/each}
                                            </ul>
                                        {/if}
                                    </details>
                                </td>
                                <td>{rotina.curso || SEM_DATA}</td>
                                <td>{rotina.totalregistros}</td>
                                <td>
                                    <Selo tom={rotina.arquivada ? 'sucesso' : 'aviso'}>
                                        {rotina.arquivada ? 'Arquivado' : 'Em andamento'}
                                    </Selo>
                                    {#if rotina.minhaetapa}
                                        <Selo tom="info">Sua tarefa</Selo>
                                    {/if}
                                </td>
                                <td>
                                    {etapaAtual(rotina)}
                                    <div class="sys-muted">{rotina.etapasconcluidas} de {rotina.etapastotal} etapa(s)</div>
                                </td>
                            </TableBodyRow>
                        {/each}
                    </tbody>
                </Table>
            </div>
            <Paginacao pagina={paginaMostrada} paginas={paginas} rotulo="diários de rotina"
                aoMudar={(nova) => (pagina = nova)} />
        {/if}
    </div>
</section>

<style>
    .gs-rotina-corpo {
        display: grid;
        gap: 0.75rem;
    }
    .gs-rotina-acoes {
        display: flex;
        flex-wrap: wrap;
        justify-content: center;
        gap: 0.6rem;
    }
    .gs-rotina-acoes-lista {
        display: flex;
        flex-wrap: wrap;
        justify-content: flex-end;
        gap: 0.5rem;
    }
    .gs-rotina-detalhe > summary {
        cursor: pointer;
        font-weight: 600;
    }
    .gs-rotina-pareceres {
        list-style: none;
        margin: 0;
        padding: 0;
        display: grid;
        gap: 0.4rem;
    }
    .gs-rotina-pareceres p {
        margin: 0.15rem 0 0;
    }
</style>
