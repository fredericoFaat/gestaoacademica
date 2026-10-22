<script lang="ts">
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';

    let { config, versao = 0 }: { config: ConfigApp; versao?: number } = $props();

    let tipos = $state<{ id: number; name: string; code: string }[]>([]);
    let carregando = $state(true);

    /** Carrega os tipos de enquete cadastrados. */
    async function carregar(): Promise<void> {
        carregando = true;
        const r = await operationApi<{ tipos: { id: number; name: string; code: string }[] }>(
            config.apiUrl, config.sesskey, 'enquete_listar',
        );
        carregando = false;
        if (r.ok) tipos = r.tipos;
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
    {:else if tipos.length === 0}
        <p class="sys-vazio">Nenhum tipo de enquete cadastrado.</p>
    {:else}
        <div class="overflow-x-auto">
            <table class="sys-table" aria-label="Cadastrados: Tipo de enquete">
                <thead>
                    <tr>
                        <th scope="col">Nome</th>
                        <th scope="col">Código</th>
                    </tr>
                </thead>
                <tbody>
                    {#each tipos as t (t.id)}
                        <tr>
                            <td>{t.name}</td>
                            <td>{t.code}</td>
                        </tr>
                    {/each}
                </tbody>
            </table>
        </div>
    {/if}
</div>
