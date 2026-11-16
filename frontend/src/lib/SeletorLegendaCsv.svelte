<script lang="ts">
    /**
     * Seletor da legenda no CSV das listas de presença e dos diários.
     *
     * A exportação leva a sigla da legenda de cada presença (motivo de ausência)
     * e de cada fato observado; o seletor restringe o arquivo às linhas em que
     * ela aparece. O recorte é só da exportação — a tabela continua com os seus
     * próprios filtros.
     */
    import type { RegistroLegenda } from './types';

    let {
        id,
        rotulo = 'Legenda no CSV',
        legendas,
        valor = $bindable(''),
    }: {
        id: string;
        rotulo?: string;
        legendas: RegistroLegenda[];
        valor?: string;
    } = $props();
</script>

<div class="gs-legenda-csv">
    <label class="sys-label" for={id}>{rotulo}</label>
    <select {id} class="sys-selecao sys-selecao-sm" bind:value={valor}>
        <option value="">Todas as legendas</option>
        {#each legendas as legenda (legenda.id)}
            <option value={legenda.sigla || legenda.title}>
                {legenda.sigla ? `${legenda.sigla} — ${legenda.title}` : legenda.title}
            </option>
        {/each}
    </select>
</div>

<style>
    /* Fica acima do botão Exportar CSV, alinhado à direita. */
    .gs-legenda-csv {
        display: flex;
        align-items: center;
        justify-content: flex-end;
        gap: 0.5rem;
        margin-bottom: 0.25rem;
    }
    .gs-legenda-csv .sys-label {
        margin: 0;
    }
</style>
