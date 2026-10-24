<script lang="ts">
    import { tick } from 'svelte';
    import type { RegistroCurriculo } from './types';

    let { registro, aoFechar }: {
        registro: RegistroCurriculo;
        aoFechar: () => void;
    } = $props();

    let painel: HTMLElement | null = $state(null);

    // Foco no painel ao abrir (§17).
    $effect(() => {
        void registro.id;
        void tick().then(() => painel?.focus());
    });

    const ROTULO: Record<string, string> = {
        modulo: 'Tipo de módulo',
        periodo: 'Tipo de período',
        curriculo: 'Currículo',
        vinculo: 'Vínculo do currículo',
        avaliacao_tipo: 'Tipo de avaliação',
        avaliacao: 'Avaliação',
    };

    function dataHora(ts: number): string {
        return ts ? new Date(ts * 1000).toLocaleString('pt-BR') : '—';
    }

    function data(ts: number): string {
        return ts ? new Date(ts * 1000).toLocaleDateString('pt-BR') : '—';
    }
</script>

<div class="sys-drawer-direita" role="dialog" aria-labelledby="gs-ccr-detalhe-titulo" tabindex="-1"
    bind:this={painel}>
    <div class="sys-drawer-cabecalho">
        <div class="sys-faixa-escura">
            <h2 id="gs-ccr-detalhe-titulo">
                {registro.entidade === 'vinculo' ? registro.unidadecurricularnome : registro.name}
            </h2>
        </div>
        <button type="button" class="sys-btn sys-btn-ghost sys-btn-sm" onclick={aoFechar}>Fechar</button>
    </div>
    <div class="sys-drawer-corpo gs-detalhe">
        <dl>
            <dt>Registro</dt>
            <dd>{ROTULO[registro.entidade]}</dd>
            {#if registro.entidade !== 'vinculo'}
                <dt>Nome</dt>
                <dd>{registro.name}</dd>
                <dt>Código</dt>
                <dd>{registro.code}</dd>
            {/if}
            {#if registro.entidade === 'curriculo'}
                <dt>Data de início</dt>
                <dd>{data(registro.datainicio)}</dd>
            {/if}
            {#if registro.entidade === 'vinculo'}
                <dt>Currículo</dt>
                <dd>{registro.curriculonome || '—'}</dd>
                <dt>Unidade curricular</dt>
                <dd>{registro.unidadecurricularnome || '—'}</dd>
                <dt>Carga horária</dt>
                <dd>{registro.cargahoraria}</dd>
                <dt>Tipo de módulo</dt>
                <dd>{registro.modulonome || '—'}</dd>
                <dt>Tipo de período</dt>
                <dd>{registro.periodonome || '—'}</dd>
                <dt>Cursos do Moodle</dt>
                <dd>{registro.cursos.length > 0 ? registro.cursos.join(', ') : '—'}</dd>
                <dt>Pré-requisitos</dt>
                <dd>{registro.prerequisitos.length > 0 ? registro.prerequisitos.join(', ') : '—'}</dd>
            {/if}
            {#if registro.entidade === 'avaliacao'}
                <dt>Unidades curriculares</dt>
                <dd>{registro.unidades.length > 0 ? registro.unidades.join(', ') : '—'}</dd>
                <dt>Tipos de avaliação</dt>
                <dd>{registro.tipos.length > 0 ? registro.tipos.join(', ') : '—'}</dd>
                <dt>Quizzes</dt>
                <dd>{registro.quizzes.length > 0 ? registro.quizzes.join(', ') : '—'}</dd>
            {/if}
            {#if registro.entidade !== 'vinculo'}
                <dt>Descrição</dt>
                <dd>{registro.description || '—'}</dd>
            {/if}
            <dt>Criado em</dt>
            <dd>{dataHora(registro.timecreated)}</dd>
            <dt>Atualizado em</dt>
            <dd>{dataHora(registro.timemodified)}</dd>
        </dl>
    </div>
</div>
