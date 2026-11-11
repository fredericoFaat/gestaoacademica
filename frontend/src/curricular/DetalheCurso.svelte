<script lang="ts">
    import { tick } from 'svelte';
    import type { RegistroCursoAcademico } from './types';
    import { SEM_DATA, dataCurta, dataHora } from '../lib/datas';
    import { textoArquivado } from '../lib/arquivado';

    let { registro, aoFechar }: {
        registro: RegistroCursoAcademico;
        aoFechar: () => void;
    } = $props();

    let painel: HTMLElement | null = $state(null);

    const ROTULO: Record<RegistroCursoAcademico['entidade'], string> = {
        curso_tipo: 'Modalidade de curso',
        curso: 'Curso acadêmico',
        projeto: 'Projeto pedagógico de curso',
        curso_vinculo: 'Vínculo do curso',
    };
    let titulo = $derived(registro.entidade === 'curso_vinculo'
        ? `${registro.cursonome} · ${registro.projetonome}`
        : registro.title);

    // Foco no painel ao abrir (§17).
    $effect(() => {
        void registro.id;
        void tick().then(() => painel?.focus());
    });
</script>

<div class="sys-painel-direita" role="dialog" aria-labelledby="gs-crs-detalhe-titulo" tabindex="-1"
    bind:this={painel}>
    <div class="sys-painel-cabecalho">
        <div class="sys-faixa-escura">
            <h2 id="gs-crs-detalhe-titulo">{titulo}</h2>
        </div>
        <button type="button" class="sys-botao sys-botao-fantasma sys-botao-sm" onclick={aoFechar}>Fechar</button>
    </div>
    <div class="sys-painel-corpo gs-detalhe">
        <dl>
            <dt>Registro</dt>
            <dd>{ROTULO[registro.entidade]}</dd>
            {#if registro.entidade === 'curso_vinculo'}
                <dt>Título</dt>
                <dd>{registro.title || SEM_DATA}</dd>
                <dt>Curso acadêmico</dt>
                <dd>{registro.cursonome || SEM_DATA}</dd>
                <dt>Projeto pedagógico</dt>
                <dd>{registro.projetonome || SEM_DATA}</dd>
                <dt>Currículo</dt>
                <dd>{registro.curriculonome || SEM_DATA}</dd>
                <dt>Perfil por competências</dt>
                <dd>{registro.perfilnome || SEM_DATA}</dd>
                <dt>Turmas</dt>
                <dd>{registro.turmas.length > 0 ? registro.turmas.join(', ') : SEM_DATA}</dd>
                <dt>Especialidades</dt>
                <dd>{registro.especialidades.length > 0 ? registro.especialidades.join(', ') : SEM_DATA}</dd>
            {:else}
                <dt>Título</dt>
                <dd>{registro.title}</dd>
                <dt>Descrição</dt>
                <dd>{registro.description || SEM_DATA}</dd>
                {#if registro.entidade === 'curso'}
                    <dt>Sigla</dt>
                    <dd>{registro.sigla || SEM_DATA}</dd>
                    <dt>Modalidade de curso</dt>
                    <dd>{registro.tiponome || SEM_DATA}</dd>
                    <dt>Início em</dt>
                    <dd>{registro.datainicio ? dataCurta(registro.datainicio) : SEM_DATA}</dd>
                    <dt>Término em</dt>
                    <dd>{registro.datafim ? dataCurta(registro.datafim) : SEM_DATA}</dd>
                {/if}
                <dt>Arquivado</dt>
                <dd>{textoArquivado(registro.arquivado)}</dd>
            {/if}
            <dt>Criado em</dt>
            <dd>{dataHora(registro.timecreated)}</dd>
            <dt>Atualizado em</dt>
            <dd>{dataHora(registro.timemodified)}</dd>
        </dl>
    </div>
</div>
