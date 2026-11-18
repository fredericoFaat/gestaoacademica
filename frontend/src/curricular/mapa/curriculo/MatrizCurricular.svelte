<script lang="ts">
    import { Table, TableBodyRow } from 'flowbite-svelte';
    /**
     * Matriz curricular acadêmica: tabela com **módulos nas linhas** e **períodos
     * nas colunas**, cada célula com as unidades didáticas do vínculo, a carga
     * horária e os pré-requisitos de cada uma.
     *
     * Lê os mesmos nós e arestas do Design do currículo (nada é gravado aqui):
     * o vínculo aponta para o período e para o módulo (arestas pai → filho) e o
     * grafo de pré-requisitos liga uma unidade à que a exige. É somente leitura,
     * feita para consulta e impressão — a edição continua no Mapa.
     */
    import type { ArestaMapa } from '../tipos';
    import type { NoCurriculoMapa } from './tipos';
    import Selo from '../../../lib/ui/Selo.svelte';

    let {
        nos,
        arestas,
    }: {
        nos: NoCurriculoMapa[];
        /** Arestas do mapa: vínculo → módulo, vínculo → período e pré-requisitos. */
        arestas: ArestaMapa[];
    } = $props();

    /** Ordena pelo nome do registro (Período_0001, Módulo_0002...). */
    function porNome(a: NoCurriculoMapa, b: NoCurriculoMapa): number {
        return a.nome.localeCompare(b.nome, 'pt-BR');
    }

    /** Unidade de uma célula: nome, carga horária e pré-requisitos. */
    interface Celula {
        chave: string;
        nome: string;
        carga: string;
        prerequisitos: string[];
    }

    interface Coluna {
        chave: string;
        nome: string;
    }

    interface Linha {
        chave: string;
        nome: string;
    }

    let periodos = $derived(nos.filter((no) => no.entidade === 'periodo').slice().sort(porNome));
    let modulos = $derived(nos.filter((no) => no.entidade === 'modulo').slice().sort(porNome));

    /**
     * Situação de cada vínculo, resolvida pelas arestas: o período e o módulo a
     * que ele pertence (chave vazia = sem vínculo) e os nomes das unidades que
     * são pré-requisito dele.
     */
    let vinculos = $derived.by(() => {
        const porChave = new Map(nos.map((no) => [no.chave, no]));
        const periodoDe = new Map<string, string>();
        const moduloDe = new Map<string, string>();
        const prerequisitosDe = new Map<string, NoCurriculoMapa[]>();

        for (const aresta of arestas) {
            const de = porChave.get(aresta.de);
            const para = porChave.get(aresta.para);
            if (!de || !para) continue;
            if (de.entidade === 'vinculo' && para.entidade === 'periodo') {
                periodoDe.set(de.chave, para.chave);
            } else if (de.entidade === 'vinculo' && para.entidade === 'modulo') {
                moduloDe.set(de.chave, para.chave);
            } else if (de.entidade === 'vinculo' && para.entidade === 'vinculo') {
                const lista = prerequisitosDe.get(para.chave) ?? [];
                lista.push(de);
                prerequisitosDe.set(para.chave, lista);
            }
        }

        return nos
            .filter((no) => no.entidade === 'vinculo')
            .map((no) => ({
                chave: no.chave,
                nome: no.nome,
                carga: (no.cargahoraria ?? '').trim(),
                periodoid: periodoDe.get(no.chave) ?? '',
                moduloid: moduloDe.get(no.chave) ?? '',
                prerequisitos: (prerequisitosDe.get(no.chave) ?? [])
                    .map((item) => item.nome)
                    .sort((a, b) => a.localeCompare(b, 'pt-BR')),
            }))
            .sort((a, b) => a.nome.localeCompare(b.nome, 'pt-BR'));
    });

    /** Colunas: os períodos na ordem do nome, mais “Sem período” quando preciso. */
    let colunas = $derived.by((): Coluna[] => {
        const lista: Coluna[] = periodos.map((periodo) => ({ chave: periodo.chave, nome: periodo.nome }));
        if (vinculos.some((vinculo) => vinculo.periodoid === '')) {
            lista.push({ chave: '', nome: 'Sem período' });
        }
        return lista;
    });

    /** Linhas: os módulos na ordem do nome, mais “Sem módulo” quando preciso. */
    let linhas = $derived.by((): Linha[] => {
        const lista: Linha[] = modulos.map((modulo) => ({ chave: modulo.chave, nome: modulo.nome }));
        if (vinculos.some((vinculo) => vinculo.moduloid === '')) {
            lista.push({ chave: '', nome: 'Sem módulo' });
        }
        return lista;
    });

    /** Unidades de uma célula (módulo × período), na ordem do nome. */
    function celula(moduloid: string, periodoid: string): Celula[] {
        return vinculos
            .filter((vinculo) => vinculo.moduloid === moduloid && vinculo.periodoid === periodoid)
            .map((vinculo) => ({
                chave: vinculo.chave,
                nome: vinculo.nome,
                carga: vinculo.carga,
                prerequisitos: vinculo.prerequisitos,
            }));
    }

    /** Carga horária somada de uma linha (módulo) ou coluna (período). */
    function total(campo: 'moduloid' | 'periodoid', chave: string): number {
        return vinculos
            .filter((vinculo) => vinculo[campo] === chave)
            .reduce((soma, vinculo) => soma + (parseFloat(vinculo.carga) || 0), 0);
    }

    /** Carga da célula, no mesmo formato do vínculo (sem casas quando inteira). */
    function formatarCarga(valor: number): string {
        return Number.isInteger(valor) ? String(valor) : valor.toFixed(1).replace('.', ',');
    }
</script>

{#if vinculos.length === 0}
    <p class="sys-vazio">
        Nenhuma unidade vinculada. Associe unidades a módulos e períodos no Mapa para ver a matriz.
    </p>
{:else}
    <!-- A tabela rola na horizontal em telas estreitas: a região recebe foco para
         o teclado rolar o conteúdo (mesmo padrão do mapa do fluxo). -->
    <!-- svelte-ignore a11y_no_noninteractive_tabindex -->
    <div class="gs-matriz" role="region" aria-label="Matriz curricular" tabindex="0">
        <p class="sys-muted gs-matriz-dica">
            Módulos nas linhas, períodos nas colunas. Cada unidade mostra a carga horária e os
            pré-requisitos; a edição continua no Mapa.
        </p>
        <Table hoverable={true} striped={true} border={false} class="sys-tabela gs-matriz-tabela">
            <caption class="gs-matriz-legenda">Matriz curricular</caption>
            <thead>
                <tr>
                    <th scope="col">Módulo</th>
                    {#each colunas as coluna (coluna.chave)}
                        <th scope="col">{coluna.nome}</th>
                    {/each}
                </tr>
            </thead>
            <tbody>
                {#each linhas as linha (linha.chave)}
                    <TableBodyRow>
                        <th scope="row">{linha.nome}</th>
                        {#each colunas as coluna (coluna.chave)}
                            {@const unidades = celula(linha.chave, coluna.chave)}
                            <td>
                                {#if unidades.length === 0}
                                    <span class="sys-muted">—</span>
                                {:else}
                                    <ul class="gs-matriz-unidades">
                                        {#each unidades as unidade (unidade.chave)}
                                            <li class="gs-matriz-unidade">
                                                <span class="gs-matriz-nome">{unidade.nome}</span>
                                                {#if unidade.carga}
                                                    <Selo tom="neutro" tamanho="sm" classe="gs-matriz-carga">
                                                        {unidade.carga} h
                                                    </Selo>
                                                {/if}
                                                {#if unidade.prerequisitos.length > 0}
                                                    <span class="gs-matriz-prerequisito">
                                                        Pré-requisito: {unidade.prerequisitos.join(', ')}
                                                    </span>
                                                {/if}
                                            </li>
                                        {/each}
                                    </ul>
                                {/if}
                            </td>
                        {/each}
                    </TableBodyRow>
                {/each}
            </tbody>
            <tfoot>
                <tr>
                    <th scope="row">Carga horária</th>
                    {#each colunas as coluna (coluna.chave)}
                        <td>{formatarCarga(total('periodoid', coluna.chave))} h</td>
                    {/each}
                </tr>
            </tfoot>
        </Table>
    </div>
{/if}

<style>
    .gs-matriz {
        min-width: 0;
        overflow: auto;
        padding: 0.25rem 0.25rem 0.75rem;
    }
    .gs-matriz-dica {
        margin: 0 0 0.5rem;
        font-size: 0.8rem;
    }
    :global(.gs-matriz-tabela) {
        width: 100%;
        border-collapse: collapse;
        table-layout: fixed;
        min-width: 46rem;
    }
    .gs-matriz-legenda {
        caption-side: top;
        text-align: left;
        font-weight: 650;
        font-size: 0.85rem;
        padding-bottom: 0.35rem;
        color: var(--sys-texto);
    }
    :global(.gs-matriz-tabela) th,
    :global(.gs-matriz-tabela) td {
        vertical-align: top;
        text-align: left;
        padding: 0.5rem 0.55rem;
    }
    :global(.gs-matriz-tabela) thead th {
        font-size: 0.78rem;
        background: var(--sys-fundo-subtil);
        border-bottom: 2px solid var(--color-base-300);
        white-space: nowrap;
    }
    :global(.gs-matriz-tabela) tbody th {
        width: 9rem;
        font-size: 0.78rem;
        border-right: 1px solid var(--color-base-300);
        background: var(--sys-fundo-subtil);
    }
    :global(.gs-matriz-tabela) tbody td {
        border-top: 1px solid var(--color-base-300);
        border-right: 1px solid var(--color-base-300);
        font-size: 0.78rem;
    }
    :global(.gs-matriz-tabela) tfoot th,
    :global(.gs-matriz-tabela) tfoot td {
        border-top: 2px solid var(--color-base-300);
        font-size: 0.75rem;
        font-weight: 650;
        background: var(--sys-fundo-subtil);
    }
    .gs-matriz-unidades {
        list-style: none;
        margin: 0;
        padding: 0;
        display: flex;
        flex-direction: column;
        gap: 0.35rem;
    }
    .gs-matriz-unidade {
        display: flex;
        flex-direction: column;
        gap: 0.1rem;
        padding-bottom: 0.3rem;
        border-bottom: 1px dashed var(--color-base-300);
    }
    .gs-matriz-unidade:last-child {
        border-bottom: 0;
        padding-bottom: 0;
    }
    .gs-matriz-nome {
        font-weight: 600;
        color: var(--sys-texto);
    }
    /* O selo é do componente `Selo`: a classe extra chega por prop e o seletor
       precisa ser global, senão a regra some do CSS compilado. */
    :global(.gs-matriz-carga) {
        /* Fonte do selo vem do tema (`.sys-etiqueta`): tamanho e família únicos. */
        align-self: flex-start;
    }
    .gs-matriz-prerequisito {
        font-size: 0.7rem;
        color: var(--sys-muted);
    }

    @media print {
        .gs-matriz {
            overflow: visible;
            padding: 0;
        }
        .gs-matriz-dica {
            display: none;
        }
        :global(.gs-matriz-tabela) {
            min-width: 0;
            font-size: 8pt;
        }
        :global(.gs-matriz-tabela) tr {
            break-inside: avoid;
        }
    }
</style>
