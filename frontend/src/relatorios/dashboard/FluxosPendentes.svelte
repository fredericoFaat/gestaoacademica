<script lang="ts">
    import { Table, TableBodyRow } from 'flowbite-svelte';
    import Selo from '../../lib/ui/Selo.svelte';
    import CartaoPainel from './CartaoPainel.svelte';
    import Paginacao from '../../lib/Paginacao.svelte';
    import { paginaEfetiva, paginar, totalPaginas } from '../../lib/paginar';
    /**
     * Fluxos pendentes: informes, avisos e listas ainda no fluxo, do mais
     * parado ao mais recente. "Ver todos" abre a grade de relatórios, já que a
     * tabela mistura as três modalidades.
     */
    import { SEM_DATA } from '../../lib/datas';
    import { rotuloEtapa } from '../../lib/fluxo';
    import { rotuloModalidade } from '../../lib/modalidades';
    import type { FluxoPendente } from './types';

    let { fluxos, relatoriosUrl }: { fluxos: FluxoPendente[]; relatoriosUrl: string } = $props();

    // A tabela é curta por natureza: a paginação de 5 em 5 (§6) mantém o card
    // estável no Dashboard. `paginar` limita a página ao total quando a
    // atualização de 30s devolve menos registros.
    let pagina = $state(1);
    let paginas = $derived(totalPaginas(fluxos));
    let fluxosVisiveis = $derived(paginar(fluxos, pagina));


    function rotuloTempo(dias: number): string {
        if (dias <= 0) {
            return 'Hoje';
        }
        return dias === 1 ? '1 dia' : `${dias} dias`;
    }
</script>

<CartaoPainel titulo="Fluxos pendentes" id="dash-pendentes-titulo">
    {#snippet acoes()}
        <a class="sys-botao sys-botao-contorno sys-botao-sm" href={relatoriosUrl}>Ver todos</a>
    {/snippet}
    {#if fluxos.length}
            <div class="overflow-x-auto">
                <Table hoverable={true} striped={true} border={false} class="sys-tabela">
                    <thead>
                        <tr>
                            <th scope="col">Item</th>
                            <th scope="col">Modalidade</th>
                            <th scope="col">Etapa</th>
                            <th scope="col">Responsável</th>
                            <th scope="col">Há</th>
                        </tr>
                    </thead>
                    <tbody>
                        {#each fluxosVisiveis as fluxo (`${fluxo.modalidade}-${fluxo.id}`)}
                            <TableBodyRow>
                                <td>
                                    <strong>{fluxo.nome}</strong>
                                    <div class="sys-muted dash-meta">{fluxo.codigo}</div>
                                </td>
                                <td><Selo tom="neutro">{rotuloModalidade(fluxo.modalidade)}</Selo></td>
                                <td>{rotuloEtapa(fluxo.etapaordem, fluxo.etapatipo)}</td>
                                <td>{fluxo.responsavel || SEM_DATA}</td>
                                <td class="dash-tempo">{rotuloTempo(fluxo.tempo)}</td>
                            </TableBodyRow>
                        {/each}
                    </tbody>
                </Table>
            </div>
            <div class="dash-paginacao">
                <Paginacao pagina={paginaEfetiva(pagina, paginas)} paginas={paginas}
                    rotulo="Fluxos pendentes" aoMudar={(nova) => (pagina = nova)} />
            </div>
        {:else}
            <p class="sys-muted dash-vazio">Nenhum fluxo em andamento.</p>
        {/if}
</CartaoPainel>

<style>
    .dash-meta {
        font-size: 0.75rem;
    }

    .dash-tempo {
        white-space: nowrap;
    }

    .dash-vazio {
        margin: 0;
        font-size: 0.85rem;
    }

    .dash-paginacao {
        margin-top: 0.6rem;
    }
</style>
