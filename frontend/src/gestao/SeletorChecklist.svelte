<script lang="ts">
    /**
     * Modalidade de check-list do registro (§11).
     *
     * O informe e a publicação usam o mesmo cadastro (`_informe_modalidade`) e a
     * mesma coluna de snapshot, então o campo e a prévia dos itens ficam em um
     * componente só: as duas telas importam este seletor em vez de repetir o
     * select. Os itens são copiados para o registro no encaminhamento; editar a
     * modalidade depois não muda o que foi encaminhado.
     */
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import type { ModalidadeChecklistInforme } from './types';

    let {
        config,
        modalidadeId = $bindable(0),
        sufixoId = 'checklist',
        aoErro,
    }: {
        config: ConfigApp;
        /** Id da modalidade escolhida; 0 encaminha o registro sem check-list. */
        modalidadeId?: number;
        /** Sufixo do id do campo: cada tela tem o seu, sem repetir id no DOM. */
        sufixoId?: string;
        aoErro?: (mensagem: string) => void;
    } = $props();

    let modalidades = $state<ModalidadeChecklistInforme[]>([]);
    let carregando = $state(true);
    let modalidadeSelecionado = $derived(modalidades.find((modalidade) => modalidade.id === modalidadeId) ?? null);

    onMount(async () => {
        const r = await operationApi<{ modalidades: ModalidadeChecklistInforme[] }>(
            config.apiUrl, config.sesskey, 'informe_modalidade_listar');
        carregando = false;
        if (r.ok) {
            modalidades = r.modalidades;
        } else {
            aoErro?.(r.error);
        }
    });
</script>

{#if carregando}
    <p class="sys-muted" role="status" aria-busy="true">Carregando as modalidades de check-list…</p>
{:else}
    <label class="sys-label" for={`gs-${sufixoId}-modalidade`}>Modalidade de check-list (opcional)</label>
    <select id={`gs-${sufixoId}-modalidade`} class="sys-selecao" bind:value={modalidadeId}>
        <option value={0}>Sem check-list</option>
        <!-- Rótulo pelo Título (§6): o nome é o mesmo código nos registros novos. -->
        {#each modalidades as modalidade (modalidade.id)}
            <option value={modalidade.id}>{modalidade.title || modalidade.name}</option>
        {/each}
    </select>
    <p class="sys-muted">
        Os itens da modalidade são copiados para o registro no encaminhamento: editar a modalidade depois não
        muda este registro. As modalidades são os mesmos cadastrados em Informes.
    </p>

    {#if modalidadeSelecionado}
        <fieldset class="gs-fluxo">
            <legend>Prévia da check-list “{modalidadeSelecionado.title || modalidadeSelecionado.name}”</legend>
            <ul class="gs-fluxo-lista">
                {#each modalidadeSelecionado.itens as item (item.ordem)}
                    <li>{item.ordem}. {item.texto}</li>
                {/each}
            </ul>
            <p class="sys-muted">
                O responsável pela etapa atual marca os itens durante a análise, no próprio registro.
            </p>
        </fieldset>
    {/if}
{/if}
