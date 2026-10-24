<script lang="ts">
    import { onMount, tick } from 'svelte';
    import type { RegistroFuncao } from './types';

    let { registro, aoFechar }: {
        registro: RegistroFuncao;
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

<div class="sys-drawer-direita" role="dialog" aria-labelledby="gs-fun-detalhe-titulo" tabindex="-1"
    bind:this={painel}>
    <div class="sys-drawer-cabecalho">
        <div class="sys-faixa-escura">
            <h2 id="gs-fun-detalhe-titulo">{registro.name}</h2>
        </div>
        <button type="button" class="sys-btn sys-btn-ghost sys-btn-sm" onclick={aoFechar}>Fechar</button>
    </div>
    <div class="sys-drawer-corpo gs-detalhe">
        <dl>
            <dt>Nome</dt>
            <dd>{registro.name}</dd>
            <dt>Código</dt>
            <dd>{registro.code}</dd>
            {#if registro.entidade === 'funcao'}
                <dt>Especialidades</dt>
                <dd>{registro.especialidades.length > 0 ? registro.especialidades.join(', ') : '—'}</dd>
            {:else}
                <dt>Funções operacionais</dt>
                <dd>{registro.funcoes.length > 0 ? registro.funcoes.join(', ') : '—'}</dd>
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
