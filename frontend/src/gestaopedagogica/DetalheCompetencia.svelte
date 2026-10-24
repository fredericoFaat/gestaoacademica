<script lang="ts">
    import { onMount, tick } from 'svelte';
    import type { RegistroCompetencia } from './types';

    let { registro, aoFechar }: {
        registro: RegistroCompetencia;
        aoFechar: () => void;
    } = $props();

    let painel: HTMLElement | null = $state(null);

    onMount(async () => {
        await tick();
        painel?.focus();
    });

    function dataHora(ts: number): string {
        return ts ? new Date(ts * 1000).toLocaleString('pt-BR') : '—';
    }
</script>

<div class="sys-drawer-direita" role="dialog" aria-labelledby="gs-ped-detalhe-titulo" tabindex="-1"
    bind:this={painel}>
    <div class="sys-drawer-cabecalho">
        <div class="sys-faixa-escura">
            <h2 id="gs-ped-detalhe-titulo">{registro.name}</h2>
        </div>
        <button type="button" class="sys-btn sys-btn-ghost sys-btn-sm" onclick={aoFechar}>Fechar</button>
    </div>
    <div class="sys-drawer-corpo gs-detalhe">
        <dl>
            <dt>Nome</dt>
            <dd>{registro.name}</dd>
            <dt>Código</dt>
            <dd>{registro.code}</dd>
            {#if registro.entidade === 'competencia'}
                <dt>Tipo de competência</dt>
                <dd>{registro.tiponome || '—'}</dd>
            {/if}
            {#if registro.entidade === 'perfil'}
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
