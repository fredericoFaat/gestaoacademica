<script lang="ts">
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';

    let { config, versao = 0 }: { config: ConfigApp; versao?: number } = $props();

    let enquetes = $state<{ id: number; name: string; code: string; datainicio: number; datafim: number; anonima: number }[]>([]);
    let carregando = $state(true);

    /** Formata um timestamp como dd/mm/aaaa para a tabela. */
    function data(ts: number): string {
        if (!ts) return '—';
        return new Date(ts * 1000).toLocaleDateString('pt-BR');
    }

    /** Carrega as enquetes encaminhadas. */
    async function carregar(): Promise<void> {
        carregando = true;
        const r = await operationApi<{ enquetes: { id: number; name: string; code: string; datainicio: number; datafim: number; anonima: number }[] }>(
            config.apiUrl, config.sesskey, 'enquete_listar',
        );
        carregando = false;
        if (r.ok) enquetes = r.enquetes;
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
    {:else if enquetes.length === 0}
        <p class="sys-vazio">Nenhuma enquete encaminhada.</p>
    {:else}
        <div class="overflow-x-auto">
            <table class="sys-table" aria-label="Cadastrados: Enquete">
                <thead>
                    <tr>
                        <th scope="col">Título</th>
                        <th scope="col">Código</th>
                        <th scope="col">Abertura</th>
                        <th scope="col">Encerramento</th>
                        <th scope="col">Anônima</th>
                    </tr>
                </thead>
                <tbody>
                    {#each enquetes as e (e.id)}
                        <tr>
                            <td>{e.name}</td>
                            <td>{e.code}</td>
                            <td>{data(e.datainicio)}</td>
                            <td>{data(e.datafim)}</td>
                            <td>{e.anonima ? 'Sim' : 'Não'}</td>
                        </tr>
                    {/each}
                </tbody>
            </table>
        </div>
    {/if}
</div>
