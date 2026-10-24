<script lang="ts">
    import { tick } from 'svelte';
    import type { RegistroCursoAcademico } from './types';

    let { registro, aoFechar }: {
        registro: RegistroCursoAcademico;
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

<div class="sys-drawer-direita" role="dialog" aria-labelledby="gs-crs-detalhe-titulo" tabindex="-1"
    bind:this={painel}>
    <div class="sys-drawer-cabecalho">
        <div class="sys-faixa-escura">
            <h2 id="gs-crs-detalhe-titulo">{registro.name}</h2>
        </div>
        <button type="button" class="sys-btn sys-btn-ghost sys-btn-sm" onclick={aoFechar}>Fechar</button>
    </div>
    <div class="sys-drawer-corpo gs-detalhe">
        <dl>
            <dt>Registro</dt>
            <dd>{registro.entidade === 'curso_tipo' ? 'Tipo de curso acadêmico' : 'Curso acadêmico'}</dd>
            <dt>Nome</dt>
            <dd>{registro.name}</dd>
            <dt>Código</dt>
            <dd>{registro.code}</dd>
            {#if registro.entidade === 'curso'}
                <dt>Tipo de curso acadêmico</dt>
                <dd>{registro.tiponome || '—'}</dd>
                <dt>Projetos pedagógicos</dt>
                <dd>{registro.projetos.length > 0 ? registro.projetos.join(', ') : '—'}</dd>
                <dt>Turmas</dt>
                <dd>{registro.turmas.length > 0 ? registro.turmas.join(', ') : '—'}</dd>
                <dt>Especialidades</dt>
                <dd>{registro.especialidades.length > 0 ? registro.especialidades.join(', ') : '—'}</dd>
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
