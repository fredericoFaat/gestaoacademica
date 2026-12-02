<script lang="ts">
    /**
     * Sidebar de seções do Relatório (AGENTS.md §1).
     *
     * Aparece no Dashboard e no Relatório detalhado: o primeiro item é o
     * Dashboard, destacado dos relatórios por um divisor. Saiu do
     * `RelatoriosPainel` junto do mapa de ícones, que só ela usava.
     */
    import {
        ArchiveOutline,
        BookOutline,
        BrainOutline,
        BullhornOutline,
        CalendarWeekOutline,
        ClipboardCheckOutline,
        ClipboardListOutline,
        FileLinesOutline,
        GraduationCapOutline,
        GridOutline,
        SchoolOutline,
        ShareNodesOutline,
        UserGraduateOutline,
    } from 'flowbite-svelte-icons';
    import { dica } from '../../lib/dica';
    import type { ItemSidebar } from '../tiposPainel';

    let {
        vista,
        itens,
        mostrarDashboard,
        estaAtivo,
        aoDashboard,
        aoItem,
    }: {
        vista: 'dashboard' | 'detalhado';
        itens: ItemSidebar[];
        mostrarDashboard: boolean;
        estaAtivo: (item: ItemSidebar) => boolean;
        aoDashboard: () => void;
        aoItem: (evento: MouseEvent, item: ItemSidebar) => void;
    } = $props();
</script>

{#snippet glifo(nome: string)}
    {#if nome === 'enquete'}
        <ClipboardListOutline />
    {:else if nome === 'diario'}
        <BookOutline />
    {:else if nome === 'informe'}
        <FileLinesOutline />
    {:else if nome === 'lista_presenca'}
        <ClipboardCheckOutline />
    {:else if nome === 'publicacao'}
        <BullhornOutline />
    {:else if nome === 'programacao'}
        <CalendarWeekOutline />
    {:else if nome === 'curso'}
        <SchoolOutline />
    {:else if nome === 'neuro'}
        <BrainOutline />
    {:else if nome === 'explorador'}
        <ShareNodesOutline />
    {:else if nome === 'dashboard'}
        <GridOutline />
    {:else if nome === 'historico'}
        <GraduationCapOutline />
    {:else if nome === 'docente'}
        <UserGraduateOutline />
    {:else}
        <ArchiveOutline />
    {/if}
{/snippet}

<!-- Sidebar das seções: aparece no Dashboard e no Relatório detalhado (§1).
     O Dashboard é o primeiro item, destacado dos relatórios pelo divisor. -->
<nav class="gs-menu gs-detalhado-menu" aria-label="Seções do relatório">
    {#if mostrarDashboard}
        <button type="button" class="sys-botao sys-btn-quadrado gs-menu-item" use:dica
            class:gs-menu-ativo={vista === 'dashboard'}
            aria-label="Dashboard" data-dica="Dashboard"
            aria-current={vista === 'dashboard' ? 'page' : undefined}
            onclick={aoDashboard}>
            {@render glifo('dashboard')}
        </button>
    {/if}
    <hr class="gs-detalhado-divisor" />
    <div class="gs-menu-grupo" role="group" aria-label="Relatórios">
        {#each itens as item (item.modo ?? item.secao)}
            {#if item.separador}
                <hr class="gs-detalhado-divisor" />
            {/if}
            <button type="button" class="sys-botao sys-btn-quadrado gs-menu-item" use:dica
                class:gs-menu-ativo={estaAtivo(item)}
                aria-label={item.rotulo} data-dica={item.rotulo}
                aria-current={estaAtivo(item) ? 'page' : undefined}
                onclick={(evento) => aoItem(evento, item)}>
                {@render glifo(item.modo ?? item.secao ?? '')}
            </button>
        {/each}
    </div>

    <!-- Análise e Arquivo não têm mais itens na sidebar: cada modalidade abre
         os seus no próprio relatório, logo abaixo do cabeçalho (§1). -->
</nav>
