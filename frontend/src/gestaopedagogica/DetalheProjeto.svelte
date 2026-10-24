<script lang="ts">
    import { tick } from 'svelte';
    import type { ProjetoPedagogico } from './types';

    let { registro, aoFechar }: {
        registro: ProjetoPedagogico;
        aoFechar: () => void;
    } = $props();

    let painel: HTMLElement | null = $state(null);

    // Foco no painel ao abrir (§17).
    $effect(() => {
        void registro.id;
        void tick().then(() => painel?.focus());
    });

    function dataHora(ts: number): string {
        return ts ? new Date(ts * 1000).toLocaleString('pt-BR') : '—';
    }
</script>

<div class="sys-drawer-direita" role="dialog" aria-labelledby="gs-ppr-detalhe-titulo" tabindex="-1"
    bind:this={painel}>
    <div class="sys-drawer-cabecalho">
        <div class="sys-faixa-escura">
            <h2 id="gs-ppr-detalhe-titulo">{registro.name}</h2>
        </div>
        <button type="button" class="sys-btn sys-btn-ghost sys-btn-sm" onclick={aoFechar}>Fechar</button>
    </div>
    <div class="sys-drawer-corpo gs-detalhe">
        <dl>
            <dt>Nome</dt>
            <dd>{registro.name}</dd>
            <dt>Código</dt>
            <dd>{registro.code}</dd>
            <dt>Currículos</dt>
            <dd>{registro.curriculos.length > 0 ? registro.curriculos.join(', ') : '—'}</dd>
            <dt>Perfis de egresso</dt>
            <dd>{registro.perfis.length > 0 ? registro.perfis.join(', ') : '—'}</dd>
            <dt>Cursos acadêmicos</dt>
            <dd>{registro.cursos.length > 0 ? registro.cursos.join(', ') : '—'}</dd>
            <dt>Descrição</dt>
            <dd>{registro.description || '—'}</dd>
            <dt>Criado em</dt>
            <dd>{dataHora(registro.timecreated)}</dd>
            <dt>Atualizado em</dt>
            <dd>{dataHora(registro.timemodified)}</dd>
        </dl>
    </div>
</div>
