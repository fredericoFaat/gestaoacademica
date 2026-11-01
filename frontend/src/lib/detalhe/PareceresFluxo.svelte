<script lang="ts">
    /**
     * "Pareceres" do drawer de Detalhes (AGENTS.md §12).
     *
     * A análise de cada etapa aparece com autor, data e texto, na mesma posição
     * em Análise, Arquivo, Acompanhamento e Relatório.
     */
    import { SEM_DATA, dataHora } from '../datas';

    let {
        id,
        pareceres,
    }: {
        id: string;
        pareceres: { usuario: string; parecer: string; timemodified?: number; data?: number }[];
    } = $props();
</script>

<section class="gs-detalhe-pareceres" aria-labelledby={`${id}-titulo`}>
    <h3 id={`${id}-titulo`} class="sys-cartao-titulo">Pareceres</h3>
    {#if pareceres.length === 0}
        <p class="sys-muted">Nenhum parecer registrado.</p>
    {:else}
        <ul class="gs-pareceres">
            {#each pareceres as parecer, indice (indice)}
                <li class="gs-parecer">
                    <p class="gs-parecer-topo">
                        <strong>{parecer.usuario || SEM_DATA}</strong>
                        <span class="sys-muted">{dataHora(parecer.timemodified ?? parecer.data ?? 0)}</span>
                    </p>
                    <p class="gs-parecer-texto">{parecer.parecer || SEM_DATA}</p>
                </li>
            {/each}
        </ul>
    {/if}
</section>

<style>
    .gs-detalhe-pareceres {
        display: grid;
        gap: 0.4rem;
    }

    .gs-detalhe-pareceres .sys-cartao-titulo {
        margin: 0;
    }

    .gs-pareceres {
        list-style: none;
        margin: 0;
        padding: 0;
        display: grid;
        gap: 0.5rem;
    }

    .gs-parecer {
        border: 1px solid var(--color-base-300);
        border-radius: 0.5rem;
        padding: 0.6rem 0.75rem;
        display: grid;
        gap: 0.25rem;
    }

    .gs-parecer-topo {
        display: flex;
        flex-wrap: wrap;
        align-items: baseline;
        justify-content: space-between;
        gap: 0.5rem;
        margin: 0;
        font-size: 0.875rem;
    }

    .gs-parecer-texto {
        margin: 0;
        white-space: pre-wrap;
        overflow-wrap: anywhere;
        font-size: 0.9rem;
    }
</style>
