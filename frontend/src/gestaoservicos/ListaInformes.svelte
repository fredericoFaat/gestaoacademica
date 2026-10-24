<script lang="ts">
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';

    type Etapa = { ordem: number; tipo: 'analise' | 'arquivamento'; usuario: string };
    type Arquivo = { nome: string; tamanho: number; url: string };
    type Informe = {
        id: number;
        code: string;
        name: string;
        description: string;
        tipo: string;
        arquivado: boolean;
        timecreated: number;
        etapaatual: Etapa | null;
        arquivo: Arquivo | null;
    };

    let {
        config,
        versao = 0,
        aoErro,
    }: {
        config: ConfigApp;
        versao?: number;
        aoErro: (mensagem: string) => void;
    } = $props();

    let informes = $state<Informe[]>([]);
    let carregando = $state(true);

    /** Carrega os informes encaminhados. */
    async function carregar(): Promise<void> {
        carregando = true;
        const r = await operationApi<{ informes: Informe[] }>(config.apiUrl, config.sesskey, 'informe_listar');
        carregando = false;
        if (r.ok) {
            informes = r.informes;
        } else {
            aoErro(r.error);
        }
    }

    $effect(() => {
        void versao;
        untrack(carregar);
    });

    function dataHora(ts: number): string {
        return ts ? new Date(ts * 1000).toLocaleString('pt-BR') : '—';
    }
</script>

<div aria-busy={carregando}>
    {#if carregando}
        <p class="sys-muted" role="status">Carregando…</p>
    {:else if informes.length === 0}
        <p class="sys-vazio">Nenhum informe encaminhado.</p>
    {:else}
        <div class="overflow-x-auto">
            <table class="sys-table" aria-label="Cadastrados: Informe">
                <thead>
                    <tr>
                        <th scope="col">Código</th>
                        <th scope="col">Tipo</th>
                        <th scope="col">Descrição</th>
                        <th scope="col">Situação</th>
                        <th scope="col">Etapa atual</th>
                        <th scope="col">Ações</th>
                    </tr>
                </thead>
                <tbody>
                    {#each informes as informe (informe.id)}
                        <tr>
                            <td>{informe.code}</td>
                            <td>{informe.tipo}</td>
                            <td>{informe.description || '—'}</td>
                            <td>
                                <span class={informe.arquivado ? 'sys-badge sys-badge-success' : 'sys-badge sys-badge-warning'}>
                                    {informe.arquivado ? 'Arquivado' : 'Em andamento'}
                                </span>
                                <div class="sys-muted">Enviado em {dataHora(informe.timecreated)}</div>
                            </td>
                            <td>
                                {#if informe.etapaatual}
                                    {informe.etapaatual.tipo === 'analise' ? 'Análise' : 'Arquivamento'}
                                    com {informe.etapaatual.usuario}
                                {:else}
                                    Fluxo concluído
                                {/if}
                            </td>
                            <td class="gs-acoes">
                                {#if informe.arquivo}
                                    <a class="sys-btn sys-btn-outline sys-btn-primary sys-btn-xs" href={informe.arquivo.url}>
                                        Abrir anexo<span class="sr-only"> {informe.arquivo.nome}</span>
                                    </a>
                                {:else}
                                    <span class="sys-muted">Sem anexo</span>
                                {/if}
                            </td>
                        </tr>
                    {/each}
                </tbody>
            </table>
        </div>
    {/if}
</div>
