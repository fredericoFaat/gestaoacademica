<script lang="ts">
    import { tick } from 'svelte';
    import type { RegistroUnidade } from './types';

    let { registro, aoFechar, aoAbrirElemento }: {
        registro: RegistroUnidade;
        aoFechar: () => void;
        /** Abre o detalhe de um elemento curricular que usa a ementa. */
        aoAbrirElemento?: (id: number) => void;
    } = $props();

    let painel: HTMLElement | null = $state(null);

    // Foco no painel ao abrir e ao trocar de registro (ementa → elemento).
    $effect(() => {
        void registro.id;
        void tick().then(() => painel?.focus());
    });

    function dataHora(ts: number): string {
        return ts ? new Date(ts * 1000).toLocaleString('pt-BR') : '—';
    }
</script>

<div class="sys-drawer-direita" role="dialog" aria-labelledby="gs-uc-detalhe-titulo" tabindex="-1"
    bind:this={painel}>
    <div class="sys-drawer-cabecalho">
        <div class="sys-faixa-escura">
            <h2 id="gs-uc-detalhe-titulo">{registro.name}</h2>
        </div>
        <button type="button" class="sys-btn sys-btn-ghost sys-btn-sm" onclick={aoFechar}>Fechar</button>
    </div>
    <div class="sys-drawer-corpo gs-detalhe">
        <dl>
            <dt>Nome</dt>
            <dd>{registro.name}</dd>
            <dt>Código</dt>
            <dd>{registro.code}</dd>
            {#if registro.entidade === 'unidade'}
                <dt>Tipo de unidade curricular</dt>
                <dd>{registro.tiponome || '—'}</dd>
            {/if}
            {#if registro.entidade === 'ementa'}
                <dt>Unidades curriculares</dt>
                <dd>{registro.unidades.length > 0 ? registro.unidades.join(', ') : '—'}</dd>
                <dt>Elementos curriculares</dt>
                <dd>
                    {#if registro.elementos.length === 0}
                        —
                    {:else}
                        <ul class="gs-vinculos">
                            {#each registro.elementos as nome, i (registro.elementosids[i] ?? i)}
                                <li>
                                    {#if aoAbrirElemento}
                                        <button type="button" class="sys-btn sys-btn-ghost sys-btn-xs"
                                            onclick={() => aoAbrirElemento?.(registro.elementosids[i])}>
                                            {nome}
                                        </button>
                                    {:else}
                                        {nome}
                                    {/if}
                                </li>
                            {/each}
                        </ul>
                    {/if}
                </dd>
            {/if}
            {#if registro.entidade === 'elemento'}
                <dt>Ementas</dt>
                <dd>{registro.ementas.length > 0 ? registro.ementas.join(', ') : '—'}</dd>
                <dt>Competências</dt>
                <dd>{registro.competencias.length > 0 ? registro.competencias.join(', ') : '—'}</dd>
            {/if}
            <dt>Descrição</dt>
            <dd>{registro.description || '—'}</dd>
            <dt>Criado em</dt>
            <dd>{dataHora(registro.timecreated)}</dd>
            <dt>Atualizado em</dt>
            <dd>{dataHora(registro.timemodified)}</dd>
        </dl>
    </div>
</div>

<style>
    .gs-vinculos {
        display: flex;
        flex-wrap: wrap;
        gap: 0.35rem;
        list-style: none;
        margin: 0;
        padding: 0;
    }
</style>
