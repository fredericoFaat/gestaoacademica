<script lang="ts">
    import { onMount } from 'svelte';
    import { operationApi } from './api';
    import type { ConfigApp } from './mount';

    let { config }: { config: ConfigApp } = $props();

    let carregando = $state(true);
    let erro = $state('');
    let total = $state(0);

    onMount(async () => {
        const resposta = await operationApi<{ total: number }>(config.apiUrl, config.sesskey, 'listar');
        carregando = false;
        if (resposta.ok) {
            total = resposta.total;
        } else {
            erro = resposta.error;
        }
    });
</script>

<section class="sys-card" aria-busy={carregando}>
    <div class="sys-card-body">
        {#if carregando}
            <p class="sys-muted" role="status">Carregando…</p>
        {:else if erro}
            <div class="sys-alert sys-alert-error" role="alert">{erro}</div>
        {:else if total === 0}
            <p class="sys-vazio">{config.textoVazio}</p>
        {:else}
            <p role="status">{total} registro(s).</p>
        {/if}
    </div>
</section>
