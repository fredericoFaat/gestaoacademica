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
    import type { ResumoCurso } from '../tipos';

    let {
        cursos,
        abertaId,
        podeGerir,
        textoVazio,
        aoExportar,
        aoDetalhar,
    }: {
        cursos: ResumoCurso[];
        abertaId: number | null;
        podeGerir: boolean;
        textoVazio: string;
        aoExportar: () => void;
        aoDetalhar: (id: number, evento: MouseEvent) => void;
    } = $props();
</script>

{#if cursos.length}
    <div class="gs-acoes gs-acoes-impressao">
        <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" onclick={aoExportar}>
            Exportar CSV ({cursos.length})
        </button>
    </div>
{/if}
{#if !cursos.length}
    <p class="sys-vazio">{textoVazio}</p>
{:else}
    <div class="gs-relatorio-tabela">
        <Table hoverable={true} striped={true} border={false} class="sys-tabela">
            <thead>
                <tr>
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
                {#each cursos as curso (curso.id)}
                    <TableBodyRow class={abertaId === curso.id ? 'gs-linha-ativa' : ''}>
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
{/if}
