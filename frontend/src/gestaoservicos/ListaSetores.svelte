<script lang="ts">
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';

    let { config, versao = 0 }: { config: ConfigApp; versao?: number } = $props();

    let setores = $state<{ id: number; name: string; code: string }[]>([]);
    let carregando = $state(true);

    /** Carrega os setores da estrutura organizacional. */
    async function carregar(): Promise<void> {
        carregando = true;
        const r = await operationApi<{ setores: { id: number; name: string; code: string }[] }>(
            config.apiUrl, config.sesskey, 'estrutura_listar',
        );
        carregando = false;
        if (r.ok) setores = r.setores;
    }

    // Carrega ao montar e de novo sempre que 'versao' muda (salvar setor, cargo ou vínculo).
    // O efeito só lê 'versao': a carga mexe em 'carregando' e 'setores', então não entram no efeito.
    $effect(() => {
        void versao;
        untrack(carregar);
    });
</script>

<div aria-busy={carregando}>
    {#if carregando}
        <p class="sys-muted" role="status">Carregando…</p>
    {:else if setores.length === 0}
        <p class="sys-vazio">Nenhum setor cadastrado.</p>
    {:else}
        <div class="overflow-x-auto">
            <table class="sys-table" aria-label="Cadastrados: Setor">
                <thead>
                    <tr>
                        <th scope="col">Nome</th>
                        <th scope="col">Código</th>
                    </tr>
                </thead>
                <tbody>
                    {#each setores as s (s.id)}
                        <tr>
                            <td>{s.name}</td>
                            <td>{s.code}</td>
                        </tr>
                    {/each}
                </tbody>
            </table>
        </div>
    {/if}
</div>
