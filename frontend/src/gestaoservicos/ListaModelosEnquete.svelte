<script lang="ts">
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';

    let { config, versao = 0 }: { config: ConfigApp; versao?: number } = $props();

    let modelos = $state<{ id: number; name: string; code: string; perguntas: unknown[] }[]>([]);
    let carregando = $state(true);

    /** Carrega os modelos de enquete cadastrados. */
    async function carregar(): Promise<void> {
        carregando = true;
        const r = await operationApi<{ modelos: { id: number; name: string; code: string; perguntas: unknown[] }[] }>(
            config.apiUrl, config.sesskey, 'enquete_listar',
        );
        carregando = false;
        if (r.ok) modelos = r.modelos;
    }

    // Carrega ao montar e de novo quando 'versao' muda. O efeito só lê 'versao'.
    $effect(() => {
        void versao;
        untrack(carregar);
    });
</script>

<div aria-busy={carregando}>
    {#if carregando}
        <p class="sys-muted" role="status">Carregando…</p>
    {:else if modelos.length === 0}
        <p class="sys-vazio">Nenhum modelo de enquete cadastrado.</p>
    {:else}
        <div class="overflow-x-auto">
            <table class="sys-table" aria-label="Cadastrados: Modelo de enquete">
                <thead>
                    <tr>
                        <th scope="col">Nome</th>
                        <th scope="col">Código</th>
                        <th scope="col">Perguntas</th>
                    </tr>
                </thead>
                <tbody>
                    {#each modelos as m (m.id)}
                        <tr>
                            <td>{m.name}</td>
                            <td>{m.code}</td>
                            <td>{m.perguntas.length}</td>
                        </tr>
                    {/each}
                </tbody>
            </table>
        </div>
    {/if}
</div>
