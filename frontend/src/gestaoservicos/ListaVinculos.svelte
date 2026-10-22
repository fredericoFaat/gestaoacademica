<script lang="ts">
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';

    let { config, versao = 0 }: { config: ConfigApp; versao?: number } = $props();

    let vinculos = $state<{ id: number; usuario: string; cargos: string[]; setores: string[] }[]>([]);
    let carregando = $state(true);

    /** Carrega os vínculos da estrutura organizacional, com nomes de usuário, cargos e setores. */
    async function carregar(): Promise<void> {
        carregando = true;
        const r = await operationApi<{ vinculos: { id: number; usuario: string; cargos: string[]; setores: string[] }[] }>(
            config.apiUrl, config.sesskey, 'estrutura_listar',
        );
        carregando = false;
        if (r.ok) vinculos = r.vinculos;
    }

    // Carrega ao montar e de novo sempre que 'versao' muda (salvar setor, cargo ou vínculo).
    // O efeito só lê 'versao': a carga mexe em 'carregando' e 'vinculos', então não entram no efeito.
    $effect(() => {
        void versao;
        untrack(carregar);
    });
</script>

<div aria-busy={carregando}>
    {#if carregando}
        <p class="sys-muted" role="status">Carregando…</p>
    {:else if vinculos.length === 0}
        <p class="sys-vazio">Nenhum vínculo cadastrado.</p>
    {:else}
        <div class="overflow-x-auto">
            <table class="sys-table" aria-label="Cadastrados: Vínculo">
                <thead>
                    <tr>
                        <th scope="col">Usuário</th>
                        <th scope="col">Cargos</th>
                        <th scope="col">Setores</th>
                    </tr>
                </thead>
                <tbody>
                    {#each vinculos as v (v.id)}
                        <tr>
                            <td>{v.usuario}</td>
                            <td>{v.cargos.join(', ') || '—'}</td>
                            <td>{v.setores.join(', ') || '—'}</td>
                        </tr>
                    {/each}
                </tbody>
            </table>
        </div>
    {/if}
</div>
