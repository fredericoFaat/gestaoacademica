<script lang="ts">
    /**
     * Perfil discente na Gestão curricular (atalho logo abaixo do Explorador de
     * competências): o mesmo `NeuroRelatorio` que vivia no Relatório, na página.
     * As leituras continuam com a chave `rel_neuro`; parecer e calibração da TRI
     * seguem com a gestão (`podeGerir`).
     *
     * Os utilitários `gs-num`, `gs-numero` e `gs-oculto` vinham do CSS do bundle de
     * relatórios, que a Gestão não carrega: este wrapper os define para o perfil.
     */
    import type { ConfigApp } from '../lib/mount';
    import NeuroRelatorio from '../relatorios/NeuroRelatorio.svelte';

    let { config, podeGerir }: { config: ConfigApp; podeGerir: boolean } = $props();
</script>

<div class="gs-perfil-gestao">
    <NeuroRelatorio config={{ section: config.section, sesskey: config.sesskey, apiUrl: config.apiUrl }}
        {podeGerir} naPagina />
</div>

<style>
    .gs-perfil-gestao {
        min-width: 0;
    }
    .gs-perfil-gestao :global(:is(.gs-num, .gs-numero)) {
        text-align: right;
        white-space: nowrap;
    }
    .gs-perfil-gestao :global(.gs-oculto) {
        position: absolute;
        width: 1px;
        height: 1px;
        margin: -1px;
        padding: 0;
        overflow: hidden;
        clip: rect(0, 0, 0, 0);
        white-space: nowrap;
        border: 0;
    }
</style>
