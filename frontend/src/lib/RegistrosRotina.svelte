<script lang="ts">
    /**
     * Registros do diário de rotina, somente leitura (§11): o mesmo desenho no
     * detalhe da Gestão, na Análise, no Arquivo, na Caixa e no Relatório.
     */
    import { Table, TableBodyRow } from 'flowbite-svelte';
    import Selo from './ui/Selo.svelte';
    import { SEM_DATA, dataCurta } from './datas';
    import type { RegistroRotina } from './types';

    let {
        registros = [],
        dias = [],
        rotulo = 'Registros do diário de rotina',
    }: {
        registros?: RegistroRotina[];
        /**
         * Dias do diário marcados na matriz agenda × evento: com eles a tabela
         * mostra os dias acima e deixa de ter a coluna Data (do diário antigo).
         */
        dias?: string[];
        rotulo?: string;
    } = $props();

    let comDias = $derived(dias.length > 0);

    /** Legendas do registro (as antigas têm só a primeira). */
    function legendasDe(registro: RegistroRotina): { id: number; title: string; sigla: string }[] {
        if (registro.legendas?.length) return registro.legendas;
        return registro.legenda
            ? [{ id: registro.legendaid, title: registro.legenda, sigla: registro.legendasigla }]
            : [];
    }

    function diaCurto(iso: string): string {
        return `${iso.slice(8, 10)}/${iso.slice(5, 7)}/${iso.slice(0, 4)}`;
    }

    function nomes(lista: { nome: string }[]): string {
        return lista.length ? lista.map((item) => item.nome).join(', ') : SEM_DATA;
    }
</script>

{#if comDias}
    <p class="gs-rr-dias"><strong>Dias do diário:</strong> {dias.map(diaCurto).join(', ')}</p>
{/if}
{#if registros.length === 0}
    <p class="sys-vazio">Nenhum registro no diário de rotina.</p>
{:else}
    <div class="gs-lista-tabela">
        <Table striped={true} border={false} class="sys-tabela" aria-label={rotulo}>
            <thead>
                <tr>
                    <th scope="col">#</th>
                    {#if !comDias}
                        <th scope="col">Data</th>
                    {/if}
                    <th scope="col">Legendas</th>
                    <th scope="col">Descrição</th>
                    <th scope="col">Turma</th>
                    <th scope="col">Subturmas</th>
                    <th scope="col">Unidades didáticas</th>
                </tr>
            </thead>
            <tbody>
                {#each registros as registro, indice (registro.id ?? indice)}
                    <TableBodyRow>
                        <td>{indice + 1}</td>
                        {#if !comDias}
                            <td>{registro.data ? dataCurta(registro.data) : SEM_DATA}</td>
                        {/if}
                        <td>
                            {#each legendasDe(registro) as legenda, i (legenda.id || i)}
                                <span class="gs-rr-legenda">
                                    {legenda.title}
                                    {#if legenda.sigla}<Selo tom="info" tamanho="sm">{legenda.sigla}</Selo>{/if}
                                </span>
                            {:else}
                                {SEM_DATA}
                            {/each}
                        </td>
                        <td class="gs-rr-descricao">{registro.descricao || SEM_DATA}</td>
                        <td>{registro.turma || SEM_DATA}</td>
                        <td>{nomes(registro.subturmas)}</td>
                        <td>{nomes(registro.unidades)}</td>
                    </TableBodyRow>
                {/each}
            </tbody>
        </Table>
    </div>
{/if}

<style>
    .gs-rr-dias {
        margin: 0 0 0.5rem;
    }
    .gs-rr-legenda {
        display: inline-flex;
        align-items: center;
        gap: 0.25rem;
        margin: 0 0.4rem 0.2rem 0;
    }
    .gs-rr-descricao {
        white-space: pre-line;
        min-width: 14rem;
    }
</style>
