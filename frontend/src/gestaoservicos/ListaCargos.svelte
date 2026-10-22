<script lang="ts">
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';

    let { config, versao = 0 }: { config: ConfigApp; versao?: number } = $props();

    let cargos = $state<{ id: number; name: string; code: string }[]>([]);
    let carregando = $state(true);

    /** Carrega os cargos da estrutura organizacional. */
    async function carregar(): Promise<void> {
        carregando = true;
        const r = await operationApi<{ cargos: { id: number; name: string; code: string }[] }>(
            config.apiUrl, config.sesskey, 'estrutura_listar',
        );
        carregando = false;
        if (r.ok) cargos = r.cargos;
    }

    // Carrega ao montar e de novo sempre que 'versao' muda (salvar setor, cargo ou vínculo).
    // O efeito só lê 'versao': a carga mexe em 'carregando' e 'cargos', então não entram no efeito.
    $effect(() => {
        void versao;
        untrack(carregar);
    });
</script>

<div aria-busy={carregando}>
    {#if carregando}
        <p class="sys-muted" role="status">Carregando…</p>
    {:else if cargos.length === 0}
        <p class="sys-vazio">Nenhum cargo cadastrado.</p>
    {:else}
        <div class="overflow-x-auto">
            <table class="sys-table" aria-label="Cadastrados: Cargo">
                <thead>
                    <tr>
                        <th scope="col">Nome</th>
                        <th scope="col">Código</th>
                    </tr>
                </thead>
                <tbody>
                    {#each cargos as c (c.id)}
                        <tr>
                            <td>{c.name}</td>
                            <td>{c.code}</td>
                        </tr>
                    {/each}
                </tbody>
            </table>
        </div>
    {/if}
</div>
