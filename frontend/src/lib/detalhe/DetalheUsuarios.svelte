<script lang="ts">
    /**
     * Seção "Usuários" do drawer de Detalhes (AGENTS.md §12).
     *
     * Todo detalhe de fluxo mostra os mesmos rótulos (enviado por, enviado em,
     * etapa atual, respondentes) nesta posição — logo abaixo dos cards de
     * identificação e antes do conteúdo próprio da modalidade.
     */
    import { SEM_DATA } from '../datas';

    let {
        id,
        linhas,
    }: {
        id: string;
        linhas: { rotulo: string; valor: string }[];
    } = $props();
</script>

{#if linhas.length > 0}
    <section class="gs-detalhe-linhas" aria-labelledby={`${id}-titulo`}>
        <h3 id={`${id}-titulo`} class="sys-cartao-titulo">Usuários</h3>
        <dl class="gs-detalhe-dl">
            {#each linhas as linha (linha.rotulo)}
                <dt>{linha.rotulo}</dt>
                <dd>{linha.valor || SEM_DATA}</dd>
            {/each}
        </dl>
    </section>
{/if}

<style>
    .gs-detalhe-linhas {
        display: grid;
        gap: 0.4rem;
    }

    .gs-detalhe-linhas .sys-cartao-titulo {
        margin: 0;
    }

    .gs-detalhe-dl {
        display: grid;
        grid-template-columns: minmax(7rem, auto) minmax(0, 1fr);
        gap: 0.3rem 1rem;
        margin: 0;
        font-size: 0.9rem;
    }

    .gs-detalhe-dl dt {
        color: var(--sys-muted);
    }

    .gs-detalhe-dl dd {
        margin: 0;
        overflow-wrap: anywhere;
    }
</style>
