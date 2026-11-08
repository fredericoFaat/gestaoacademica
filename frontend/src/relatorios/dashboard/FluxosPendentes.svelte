<script lang="ts">
    import { Table, TableBodyRow } from 'flowbite-svelte';
    import Selo from '../../lib/ui/Selo.svelte';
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


    function rotuloTempo(dias: number): string {
        if (dias <= 0) {
            return 'Hoje';
        }
        return dias === 1 ? '1 dia' : `${dias} dias`;
    }
</script>

<section class="sys-cartao" aria-labelledby="dash-pendentes-titulo">
    <div class="sys-cartao-corpo">
        <div class="sys-faixa-escura dash-painel-cabecalho">
            <h3 id="dash-pendentes-titulo" class="dash-secao-titulo">Fluxos pendentes</h3>
            <a class="sys-botao sys-botao-fantasma sys-botao-sm" href={relatoriosUrl}>Ver todos</a>
        </div>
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
                        {#each fluxos as fluxo (`${fluxo.modalidade}-${fluxo.id}`)}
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
        {:else}
            <p class="sys-muted dash-vazio">Nenhum fluxo em andamento.</p>
        {/if}
    </div>
</section>

<style>
    .dash-painel-cabecalho {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.5rem;
        margin-bottom: 0;
        padding: 0;
    }

    .dash-painel-cabecalho a {
        color: inherit;
    }

    .dash-secao-titulo {
        margin: 0;
        margin-left: 5px;
        font-size: 0.95rem;
        font-weight: 650;
        color: inherit;
    }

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
</style>
