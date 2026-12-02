<script lang="ts">
    /** Relatório curricular restrito ao curso Moodle que abriu o modal (só quem lê o relatório de curso; o discente não). */
    import { onMount } from 'svelte';
    import type { ConfigApp } from '../lib/mount';
    import { operationApi } from '../lib/api';
    import Alerta from '../lib/ui/Alerta.svelte';
    import type { DetalheCursoRelatorio } from './tipos';
    import RelatorioCurricular from './paineis/RelatorioCurricular.svelte';

    let { config }: { config: ConfigApp } = $props();
    let permitido = $derived(Boolean(config.permitido));
    let cursos = $state<DetalheCursoRelatorio[]>([]);
    let carregando = $state(true);
    let erro = $state('');

    onMount(async () => {
        if (!permitido) {
            carregando = false;
            return;
        }
        try {
            const resposta = await operationApi<{ cursos: DetalheCursoRelatorio[] }>(
                config.apiUrl, config.sesskey, 'relatorio_curriculo_embutido',
                { courseid: Number(config.courseid ?? 0) },
            );
            if (resposta.ok) cursos = resposta.cursos;
            else erro = resposta.error || 'Não foi possível carregar o currículo.';
        } catch {
            erro = 'Não foi possível carregar o currículo.';
        } finally {
            carregando = false;
        }
    });
</script>

<div class="gs-app gs-curriculo-embutido">
    {#if !permitido}
        <Alerta tom="erro" papel="alert">Seu perfil não tem acesso às informações do curso.</Alerta>
    {:else if carregando}
        <p role="status">Carregando currículo…</p>
    {:else if erro}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {:else if cursos.length}
        {#each cursos as curso (curso.id)}
            <RelatorioCurricular {curso} />
        {/each}
    {:else}
        <Alerta tom="info">Não há currículo vinculado a este curso.</Alerta>
    {/if}
</div>

<style>
    .gs-curriculo-embutido { padding: 1rem; }
</style>
