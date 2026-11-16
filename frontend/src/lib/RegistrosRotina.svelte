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
        rotulo = 'Registros do diário de rotina',
    }: {
        registros?: RegistroRotina[];
        rotulo?: string;
    } = $props();

    function nomes(lista: { nome: string }[]): string {
        return lista.length ? lista.map((item) => item.nome).join(', ') : SEM_DATA;
    }
</script>

{#if registros.length === 0}
    <p class="sys-vazio">Nenhum registro no diário de rotina.</p>
{:else}
    <div class="gs-lista-tabela">
        <Table striped={true} border={false} class="sys-tabela" aria-label={rotulo}>
            <thead>
                <tr>
                    <th scope="col">#</th>
                    <th scope="col">Data</th>
                    <th scope="col">Legenda</th>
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
                        <td>{registro.data ? dataCurta(registro.data) : SEM_DATA}</td>
                        <td>
                            {registro.legenda || SEM_DATA}
                            {#if registro.legendasigla}
                                <Selo tom="info" tamanho="sm">{registro.legendasigla}</Selo>
                            {/if}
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
    .gs-rr-descricao {
        white-space: pre-line;
        min-width: 14rem;
    }
</style>
