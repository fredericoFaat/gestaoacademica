<script lang="ts">
    import { tick } from 'svelte';
    import type { RegistroCurriculo } from './types';
    import { SEM_DATA, dataCurta as data, dataHora } from '../lib/datas';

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
        modulo: 'Módulo',
        periodo: 'Período',
        curriculo: 'Currículo',
        vinculo: 'Vínculo do currículo',
        avaliacao_tipo: 'Modalidade de avaliação',
        avaliacao: 'Avaliação',
    };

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
                {#if registro.entidade !== 'avaliacao'}
                    <dt>Nome</dt>
                    <dd>{registro.name}</dd>
                {/if}
                <dt>Título</dt>
                <dd>{registro.code}</dd>
            {/if}
            {#if registro.entidade === 'curriculo'}
                <dt>Data de início</dt>
                <dd>{data(registro.datainicio)}</dd>
            {/if}
            {#if registro.entidade === 'vinculo'}
                <dt>Currículo</dt>
                <dd>{registro.curriculonome || SEM_DATA}</dd>
                <dt>Unidade didática</dt>
                <dd>{registro.unidadecurricularnome || SEM_DATA}</dd>
                <dt>Carga horária</dt>
                <dd>{registro.cargahoraria}</dd>
                <dt>Módulo</dt>
                <dd>{registro.modulonome || SEM_DATA}</dd>
                <dt>Período</dt>
                <dd>{registro.periodonome || SEM_DATA}</dd>
                <dt>Cursos do Moodle</dt>
                <dd>{registro.cursos.length > 0 ? registro.cursos.join(', ') : SEM_DATA}</dd>
                <dt>Pré-requisitos</dt>
                <dd>{registro.prerequisitos.length > 0 ? registro.prerequisitos.join(', ') : SEM_DATA}</dd>
            {/if}
            {#if registro.entidade === 'avaliacao'}
                <dt>Sigla</dt>
                <dd>{registro.sigla || SEM_DATA}</dd>
                <dt>Unidades didáticas</dt>
                <dd>{registro.unidades.length > 0 ? registro.unidades.join(', ') : SEM_DATA}</dd>
                <dt>Modalidades de avaliação</dt>
                <dd>{registro.tipos.length > 0 ? registro.tipos.join(', ') : SEM_DATA}</dd>
                <dt>Quizzes</dt>
                <dd>{registro.quizzes.length > 0 ? registro.quizzes.join(', ') : SEM_DATA}</dd>
            {/if}
            {#if registro.entidade !== 'vinculo' && registro.entidade !== 'avaliacao'}
                <dt>Descrição</dt>
                <dd>{registro.description || SEM_DATA}</dd>
            {/if}
            <dt>Criado em</dt>
            <dd>{dataHora(registro.timecreated)}</dd>
            <dt>Atualizado em</dt>
            <dd>{dataHora(registro.timemodified)}</dd>
        </dl>
    </div>
</div>
