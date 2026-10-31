<script lang="ts">
    import { tick } from 'svelte';
    import type { ProjetoPedagogico } from './types';
    import { SEM_DATA, dataHora } from '../lib/datas';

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

</script>

<div class="sys-drawer-direita" role="dialog" aria-labelledby="gs-ppr-detalhe-titulo" tabindex="-1"
    bind:this={painel}>
    <div class="sys-drawer-cabecalho">
        <div class="sys-faixa-escura">
            <h2 id="gs-ppr-detalhe-titulo">{registro.title}</h2>
        </div>
        <button type="button" class="sys-btn sys-btn-ghost sys-btn-sm" onclick={aoFechar}>Fechar</button>
    </div>
    <div class="sys-drawer-corpo gs-detalhe">
        <dl>
            <dt>Título</dt>
            <dd>{registro.title}</dd>
            <dt>Sigla</dt>
            <dd>{registro.sigla || SEM_DATA}</dd>
            <dt>Criado em</dt>
            <dd>{dataHora(registro.timecreated)}</dd>
            <dt>Atualizado em</dt>
            <dd>{dataHora(registro.timemodified)}</dd>
        </dl>
    </div>
</div>
