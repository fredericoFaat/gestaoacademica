<script lang="ts">
    /**
     * Fatos observados cadastrados na etapa **Fato observado** do diário (§11).
     *
     * Somente leitura: o fato nasce da legenda marcada como fato observado e não
     * tem nome, sigla ou código próprios para editar. É essa lista que alimenta o
     * multiselect de cada estudante na etapa Diário de instrução.
     */
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import { SEM_DATA } from '../lib/datas';
    import type { ConfigApp } from '../lib/mount';

    interface FatoObservado {
        legendaid: number;
        name: string;
        sigla: string;
        code: string;
    }

    let {
        config,
        versao = 0,
        aoErro,
    }: {
        config: ConfigApp;
        /** Versão dos cadastros: recarrega depois de salvar um fato novo. */
        versao?: number;
        aoErro: (mensagem: string) => void;
    } = $props();

    let registros = $state<FatoObservado[]>([]);
    let carregando = $state(true);

    async function carregar(): Promise<void> {
        carregando = true;
        const r = await operationApi<{ fatos?: FatoObservado[] }>(
            config.apiUrl, config.sesskey, 'diario_fatos',
        );
        carregando = false;
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        registros = r.fatos ?? [];
    }

    $effect(() => {
        void versao;
        untrack(carregar);
    });
</script>

<div aria-busy={carregando}>
    {#if carregando}
        <p class="sys-muted" role="status">Carregando…</p>
    {:else if registros.length === 0}
        <p class="sys-vazio">Nenhum fato observado cadastrado.</p>
    {:else}
        <div class="overflow-x-auto">
            <table class="sys-table" aria-label="Cadastrados: Fato observado">
                <thead>
                    <tr>
                        <th scope="col">ID</th>
                        <th scope="col">Título</th>
                        <th scope="col">Sigla</th>
                        <th scope="col">Código</th>
                    </tr>
                </thead>
                <tbody>
                    {#each registros as fato (fato.legendaid)}
                        <tr>
                            <td>{fato.legendaid}</td>
                            <td>{fato.name}</td>
                            <td>{fato.sigla || SEM_DATA}</td>
                            <td><code>{fato.code}</code></td>
                        </tr>
                    {/each}
                </tbody>
            </table>
        </div>
    {/if}
</div>
