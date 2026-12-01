<script lang="ts">
    /**
     * Campo "Filtrar na programação…" da barra da semana (`GradeSemana`,
     * `ferramentas`): Programação, lista de presença e diário de aprendizagem.
     * O texto recorta os eventos de cada dia (`filtrarLinhas`).
     */
    import { SearchOutline } from 'flowbite-svelte-icons';

    let { valor = $bindable('') }: { valor?: string } = $props();
</script>

<label class="gs-prog-busca">
    <SearchOutline />
    <input type="search" class="sys-campo" placeholder="Filtrar na programação…"
        aria-label="Filtrar na programação" bind:value={valor} />
</label>

<style>
    .gs-prog-busca {
        position: relative;
        display: block;
        width: 100%;
        max-width: 26rem;
        min-width: 0;
        margin: 0;
    }
    .gs-prog-busca :global(svg) {
        position: absolute;
        top: 50%;
        left: 0.6rem;
        width: 1.05rem;
        height: 1.05rem;
        color: var(--sys-muted);
        transform: translateY(-50%);
        pointer-events: none;
    }
    .gs-prog-busca input {
        width: 100%;
        padding-left: 2.1rem;
    }
</style>
