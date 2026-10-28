<script lang="ts">
    /**
     * Modelo de check-list do registro (§11).
     *
     * O informe e a publicação usam o mesmo cadastro (`_informe_modelo`) e a
     * mesma coluna de snapshot, então o campo e a prévia dos itens ficam em um
     * componente só: as duas telas importam este seletor em vez de repetir o
     * select. Os itens são copiados para o registro no encaminhamento; editar o
     * modelo depois não muda o que foi encaminhado.
     */
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import type { ModeloChecklistInforme } from './types';

    let {
        config,
        modeloId = $bindable(0),
        sufixoId = 'checklist',
        aoErro,
    }: {
        config: ConfigApp;
        /** Id do modelo escolhido; 0 encaminha o registro sem check-list. */
        modeloId?: number;
        /** Sufixo do id do campo: cada tela tem o seu, sem repetir id no DOM. */
        sufixoId?: string;
        aoErro?: (mensagem: string) => void;
    } = $props();

    let modelos = $state<ModeloChecklistInforme[]>([]);
    let carregando = $state(true);
    let modeloSelecionado = $derived(modelos.find((modelo) => modelo.id === modeloId) ?? null);

    onMount(async () => {
        const r = await operationApi<{ modelos: ModeloChecklistInforme[] }>(
            config.apiUrl, config.sesskey, 'informe_modelo_listar');
        carregando = false;
        if (r.ok) {
            modelos = r.modelos;
        } else {
            aoErro?.(r.error);
        }
    });
</script>

{#if carregando}
    <p class="sys-muted" role="status" aria-busy="true">Carregando os modelos de check-list…</p>
{:else}
    <label class="sys-label" for={`gs-${sufixoId}-modelo`}>Modelo de check-list (opcional)</label>
    <select id={`gs-${sufixoId}-modelo`} class="sys-select" bind:value={modeloId}>
        <option value={0}>Sem check-list</option>
        {#each modelos as modelo (modelo.id)}
            <option value={modelo.id}>{modelo.name} · {modelo.code}</option>
        {/each}
    </select>
    <p class="sys-muted">
        Os itens do modelo são copiados para o registro no encaminhamento: editar o modelo depois não
        muda este registro. Os modelos são os mesmos cadastrados em Informes.
    </p>

    {#if modeloSelecionado}
        <fieldset class="gs-fluxo">
            <legend>Prévia da check-list “{modeloSelecionado.name}”</legend>
            <ul class="gs-fluxo-lista">
                {#each modeloSelecionado.itens as item (item.ordem)}
                    <li>{item.ordem}. {item.texto}</li>
                {/each}
            </ul>
            <p class="sys-muted">
                O responsável pela etapa atual marca os itens durante a análise, no próprio registro.
            </p>
        </fieldset>
    {/if}
{/if}
