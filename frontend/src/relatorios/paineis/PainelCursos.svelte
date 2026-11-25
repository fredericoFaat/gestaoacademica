<script lang="ts">
    import { Table, TableBodyRow } from 'flowbite-svelte';
    import Selo from '../../lib/ui/Selo.svelte';
    /**
     * Relatório de cursos (AGENTS.md §1).
     *
     * Só a lista: filtros, gráficos e o detalhe do curso continuam no
     * `RelatoriosPainel`, que passa as linhas já filtradas.
     */
    import { SEM_DATA, dataCurta } from '../../lib/datas';
    import { rotuloVinculo, tomVinculo } from '../comum';
    import Paginacao from '../../lib/Paginacao.svelte';
    import { paginaEfetiva, paginar, totalPaginas } from '../../lib/paginar';
    import type { ResumoCurso } from '../tipos';

    let {
        cursos,
        abertaId,
        podeGerir,
        textoVazio,
        selecionadas = [],
        aoAlternarTodas,
        aoAlternar,
        aoExportar,
        aoDetalhar,
        aoExcluirSelecionadas = null,
        excluindo = false,
    }: {
        cursos: ResumoCurso[];
        abertaId: number | null;
        podeGerir: boolean;
        textoVazio: string;
        /** Linhas marcadas: o CSV leva só elas; sem seleção, a lista filtrada. */
        selecionadas?: number[];
        /** Recebe os ids da página visível: a seleção em lote marca só o que está à vista. */
        aoAlternarTodas: (ids: number[]) => void;
        aoAlternar: (id: number) => void;
        aoExportar: () => void;
        aoDetalhar: (id: number, evento: MouseEvent) => void;
        /** Só com `manage`: abre a confirmação da exclusão das linhas marcadas. */
        aoExcluirSelecionadas?: (() => void) | null;
        excluindo?: boolean;
    } = $props();

    // Cinco cursos por página, como nas listas de Cadastrados (§6); a página volta
    // à primeira quando o filtro muda a lista.
    let pagina = $state(1);
    let assinaturaAnterior = '';
    $effect(() => {
        const assinatura = cursos.map((item) => item.id).join(',');
        if (assinatura !== assinaturaAnterior) {
            assinaturaAnterior = assinatura;
            pagina = 1;
        }
    });
    let total = $derived(totalPaginas(cursos));
    let atual = $derived(paginaEfetiva(pagina, total));
    let visiveis = $derived(paginar(cursos, atual));
    let todasMarcadas = $derived(visiveis.length > 0 && visiveis.every((item) => selecionadas.includes(item.id)));
    let contagemExportacao = $derived(selecionadas.length || cursos.length);
</script>

{#if cursos.length}
    <div class="gs-lista-acoes gs-acoes-impressao">
        <div class="gs-lista-acoes-botoes">
            <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm"
                onclick={() => aoAlternarTodas(visiveis.map((item) => item.id))}>
                {todasMarcadas ? 'Limpar seleção' : `Selecionar todas (${visiveis.length})`}
            </button>
            <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" onclick={aoExportar}>
                Exportar CSV ({contagemExportacao})
            </button>
            {#if aoExcluirSelecionadas && selecionadas.length > 0}
                <button type="button" class="sys-botao sys-botao-perigo sys-botao-sm" aria-haspopup="dialog"
                    disabled={excluindo} onclick={() => aoExcluirSelecionadas?.()}>
                    {excluindo ? 'Excluindo…' : `Excluir selecionados (${selecionadas.length})`}
                </button>
            {/if}
        </div>
    </div>
{/if}
{#if !cursos.length}
    <p class="sys-vazio">{textoVazio}</p>
{:else}
    <div class="gs-lista-tabela">
        <Table hoverable={true} striped={true} border={false} class="sys-tabela gs-cadastrados-tabela"
            aria-label="Relatório de cursos">
            <thead>
                <tr>
                    <th scope="col"><span class="gs-oculto">Selecionar</span></th>
                    <th scope="col">Curso acadêmico</th>
                    <th scope="col">Projeto pedagógico</th>
                    <th scope="col">Currículo</th>
                    <th scope="col" class="gs-numero">Unidades</th>
                    <th scope="col" class="gs-numero">Carga</th>
                    <th scope="col">Turmas e especialidades</th>
                    <th scope="col">Vínculo</th>
                    <th scope="col"><span class="gs-oculto">Ações</span></th>
                </tr>
            </thead>
            <tbody>
                {#each visiveis as curso (curso.id)}
                    <TableBodyRow class={abertaId === curso.id ? 'gs-linha-ativa' : ''}>
                        <td>
                            <input type="checkbox" class="sys-caixa-selecao"
                                checked={selecionadas.includes(curso.id)}
                                aria-label={`Selecionar ${curso.name}`}
                                onchange={() => aoAlternar(curso.id)} />
                        </td>
                        <td>
                            <strong>{curso.name}</strong>
                            <div class="gs-relatorio-meta">
                                <span>{curso.sigla || 'Sem sigla'}</span>
                                <span>{curso.tiponome || 'Sem tipo'}</span>
                                {#if curso.perfilnome}
                                    <span>Perfil: {curso.perfilnome}</span>
                                {/if}
                                {#if curso.totalvinculos > 1}
                                    <span>{curso.totalvinculos} vínculos</span>
                                {/if}
                            </div>
                        </td>
                        <td>
                            {#if curso.projetonome}
                                {curso.projetonome}
                            {:else}
                                <span class="sys-muted">{SEM_DATA}</span>
                            {/if}
                        </td>
                        <td>
                            {#if curso.curriculonome}
                                {curso.curriculonome}
                                {#if curso.curriculodatainicio}
                                    <div class="gs-relatorio-meta">
                                        Início em {dataCurta(curso.curriculodatainicio)}
                                    </div>
                                {/if}
                            {:else}
                                <span class="sys-muted">{SEM_DATA}</span>
                            {/if}
                        </td>
                        <td class="gs-numero">{curso.totalunidades}</td>
                        <td class="gs-numero">{curso.cargahorariatotal} h</td>
                        <td>
                            <div class="gs-curso-vinculos">
                                <Selo tom="neutro">
                                    {curso.turmas.length} turma(s)
                                </Selo>
                                <Selo tom="neutro">
                                    {curso.especialidades.length} esp.
                                </Selo>
                            </div>
                        </td>
                        <td>
                            <Selo tom={tomVinculo(curso.situacaovinculo)}>
                                {rotuloVinculo(curso.situacaovinculo)}
                            </Selo>
                        </td>
                        <td>
                            <!-- O detalhe do curso é da gestão, como na seção. -->
                            {#if podeGerir}
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                    aria-haspopup="dialog"
                                    onclick={(evento) => aoDetalhar(curso.id, evento)}>
                                    Detalhes<span class="gs-oculto"> {curso.name}</span>
                                </button>
                            {/if}
                        </td>
                    </TableBodyRow>
                {/each}
            </tbody>
        </Table>
    </div>
    <Paginacao pagina={atual} paginas={total} rotulo="cursos cadastrados"
        aoMudar={(nova) => (pagina = nova)} />
{/if}
