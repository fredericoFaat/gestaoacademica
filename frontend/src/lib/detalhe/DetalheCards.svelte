<script lang="ts">
    /**
     * Cards de identificação do registro nos drawers de Detalhes (AGENTS.md §12).
     *
     * Mesma grade e mesma fonte em todos os detalhes: título, tipo, situação e
     * quem arquivou/analisou. A tela só passa os pares; o desenho fica aqui.
     */
    import { SEM_DATA } from '../datas';

    let {
        cards,
    }: {
        cards: { rotulo: string; valor: string; nota?: string }[];
    } = $props();
</script>

{#if cards.length > 0}
    <div class="gs-detalhe-cards">
        {#each cards as card (card.rotulo)}
            <div class="sys-cartao">
                <div class="sys-cartao-corpo">
                    <p class="gs-detalhe-card-rotulo">{card.rotulo}</p>
                    <p class="gs-detalhe-card-valor">{card.valor || SEM_DATA}</p>
                    {#if card.nota}
                        <p class="sys-muted gs-detalhe-card-nota">{card.nota}</p>
                    {/if}
                </div>
            </div>
        {/each}
    </div>
{/if}

<style>
    .gs-detalhe-cards {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(9.5rem, 1fr));
        gap: 0.6rem;
    }

    .gs-detalhe-card-rotulo {
        margin: 0;
        font-size: 0.72rem;
        text-transform: uppercase;
        letter-spacing: 0.03em;
        color: var(--sys-muted);
    }

    .gs-detalhe-card-valor {
        margin: 0.15rem 0 0;
        font-size: 0.95rem;
        font-weight: 650;
        color: var(--sys-texto);
        overflow-wrap: anywhere;
    }

    .gs-detalhe-card-nota {
        margin: 0.15rem 0 0;
        font-size: 0.75rem;
    }
</style>
