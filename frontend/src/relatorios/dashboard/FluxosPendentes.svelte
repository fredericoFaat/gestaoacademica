<script lang="ts">
    /**
     * Fluxos pendentes: informes, publicações e listas ainda no fluxo, do mais
     * parado ao mais recente. "Ver todos" abre a grade de relatórios, já que a
     * tabela mistura as três modalidades.
     */
    import { SEM_DATA } from '../../lib/datas';
    import type { Modalidade, FluxoPendente } from './types';

    let { fluxos, relatoriosUrl }: { fluxos: FluxoPendente[]; relatoriosUrl: string } = $props();

    const MODALIDADE_ROTULO: Record<Modalidade, string> = {
        enquete: 'Enquete',
        informe: 'Informe',
        publicacao: 'Publicação',
        lista_presenca: 'Lista de presença',
        diario: 'Diário de instrução',
    };

    function rotuloEtapa(fluxo: FluxoPendente): string {
        if (!fluxo.etapaordem) {
            return 'Sem etapa';
        }
        return `Etapa ${fluxo.etapaordem} · ${fluxo.etapatipo === 'analise' ? 'Análise' : 'Arquivamento'}`;
    }

    function rotuloTempo(dias: number): string {
        if (dias <= 0) {
            return 'Hoje';
        }
        return dias === 1 ? '1 dia' : `${dias} dias`;
    }
</script>

<section class="sys-card" aria-labelledby="dash-pendentes-titulo">
    <div class="sys-card-body">
        <div class="dash-painel-cabecalho">
            <h3 id="dash-pendentes-titulo" class="dash-secao-titulo">Fluxos pendentes</h3>
            <a class="sys-btn sys-btn-ghost sys-btn-xs" href={relatoriosUrl}>Ver todos</a>
        </div>
        {#if fluxos.length}
            <div class="overflow-x-auto">
                <table class="sys-table">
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
                            <tr>
                                <td>
                                    <strong>{fluxo.nome}</strong>
                                    <div class="sys-muted dash-meta">{fluxo.codigo}</div>
                                </td>
                                <td><span class="sys-badge sys-badge-ghost">{MODALIDADE_ROTULO[fluxo.modalidade]}</span></td>
                                <td>{rotuloEtapa(fluxo)}</td>
                                <td>{fluxo.responsavel || SEM_DATA}</td>
                                <td class="dash-tempo">{rotuloTempo(fluxo.tempo)}</td>
                            </tr>
                        {/each}
                    </tbody>
                </table>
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
        margin-bottom: 0.6rem;
    }

    .dash-secao-titulo {
        margin: 0;
        font-size: 0.95rem;
        font-weight: 650;
        color: var(--sys-texto);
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
