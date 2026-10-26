<script lang="ts">
    import { SEM_DATA, dataHora } from './datas';
    /** Uma linha do histórico: pode não ter origem (primeira entrada na caixa). */
    type Movimento = { id: number; origem: string | null; destino: string; timecreated: number };

    let { id, movimentos, titulo = 'Histórico de movimentações' }: {
        id: string;
        movimentos: Movimento[];
        titulo?: string;
    } = $props();

    const rotulos: Record<string, string> = {
        entrada: 'Caixa de entrada',
        saida: 'Caixa de saída',
        analise: 'Análise',
        arquivamento: 'Arquivo',
    };

    function rotulo(caixa: string | null): string {
        if (!caixa) return SEM_DATA;
        return rotulos[caixa] ?? caixa;
    }

</script>

<section class="gs-historico" aria-labelledby={`${id}-titulo`}>
    <h4 id={`${id}-titulo`}>{titulo}</h4>
    {#if movimentos.length === 0}
        <p class="sys-vazio">Nenhuma movimentação registrada.</p>
    {:else}
        <ol class="gs-movimentos">
            {#each movimentos as movimento (movimento.id)}
                <li class="gs-movimento">
                    <span class="gs-movimento-rota">
                        {#if movimento.origem}
                            <span class="sys-muted">{rotulo(movimento.origem)}</span> →
                        {/if}
                        {rotulo(movimento.destino)}
                    </span>
                    <span class="gs-movimento-data">{dataHora(movimento.timecreated)}</span>
                </li>
            {/each}
        </ol>
    {/if}
</section>

<style>
    .gs-historico {
        display: grid;
        gap: 0.5rem;
    }

    .gs-movimentos {
        list-style: none;
        margin: 0;
        padding: 0;
        display: grid;
        gap: 0.5rem;
    }

    .gs-movimento {
        display: flex;
        flex-wrap: wrap;
        align-items: baseline;
        justify-content: space-between;
        gap: 0.25rem 1rem;
        border: 1px solid var(--color-base-300);
        border-radius: 0.5rem;
        padding: 0.5rem 0.75rem;
        font-size: 0.875rem;
    }

    .gs-movimento-rota {
        font-weight: 500;
    }

    .gs-movimento-data {
        color: var(--sys-muted);
        font-size: 0.8125rem;
    }
</style>
