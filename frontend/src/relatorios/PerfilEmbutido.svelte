<script lang="ts">
    /**
     * Visão geral do perfil discente embutida (`embutido.php?fluxo=perfil&courseid=N`,
     * layout `embedded`): o formato de curso Moderno abre esta página em um iframe,
     * no modal do botão "Perfil discente" da página do curso.
     *
     * Só a aba **Visão geral** do Perfil discente (`NeuroRelatorio`), somente
     * leitura (sem parecer, sem calibração, sem as outras abas):
     * - quem lê o relatório Perfil discente escolhe o discente entre os
     *   **matriculados no curso** do Moodle (`courseid`);
     * - o discente sem esse relatório vê **o próprio perfil** (`proprio`), sem
     *   seletor; o servidor só aceita o próprio `userid` e só os pareceres
     *   publicados (`roteador::leitura_propria`).
     */
    import type { ConfigApp } from '../lib/mount';
    import Alerta from '../lib/ui/Alerta.svelte';
    import NeuroRelatorio from './NeuroRelatorio.svelte';

    let { config }: { config: ConfigApp } = $props();

    let permitido = $derived(Boolean(config.permitido));
    let courseid = $derived(Number(config.courseid ?? 0));
    let proprio = $derived(Number(config.proprio ?? 0));

    // Esc dentro do iframe não chega ao <dialog> da página que embute: pede para fechar.
    function teclado(evento: KeyboardEvent): void {
        if (evento.key !== 'Escape' || evento.defaultPrevented || window.parent === window) return;
        if (document.querySelector('dialog[open]')) return;
        window.parent.postMessage({ origem: 'local_gestaoacademica', fluxo: 'perfil', tipo: 'fechar', mensagem: '' },
            window.location.origin);
    }
</script>

<svelte:window onkeydown={teclado} />

<div class="gs-app gs-perfil-embutido">
    {#if !permitido}
        <Alerta tom="erro" papel="alert">Seu perfil não tem acesso ao perfil discente.</Alerta>
    {:else}
        <NeuroRelatorio config={{ section: config.section, sesskey: config.sesskey, apiUrl: config.apiUrl }}
            podeGerir={false} naPagina somenteVisaoGeral {courseid} {proprio} />
    {/if}
</div>

<style>
    .gs-perfil-embutido {
        padding: 1rem;
    }
</style>
