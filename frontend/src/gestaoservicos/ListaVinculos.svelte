<script lang="ts">
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';
    import DetalhesDrawer from './DetalhesDrawer.svelte';
    import type { VinculoEstrutura } from './types';

    let {
        config,
        versao = 0,
        aoEditar,
        aoErro,
        aoSucesso,
        aoDetalheMudar = undefined,
    }: {
        config: ConfigApp;
        versao?: number;
        aoEditar: (vinculo: VinculoEstrutura) => void;
        aoErro: (mensagem: string) => void;
        aoSucesso: (mensagem: string) => void;
        aoDetalheMudar?: (aberto: boolean) => void;
    } = $props();

    let vinculos = $state<VinculoEstrutura[]>([]);
    let carregando = $state(true);
    let paraExcluir = $state<VinculoEstrutura | null>(null);
    let emDetalhe = $state<VinculoEstrutura | null>(null);
    let gatilhoDetalhe: HTMLElement | null = null;
    let geracao = 0;

    // O App precisa saber que o detalhe está aberto para o Esc não fechar o drawer esquerdo antes.
    $effect(() => {
        const aberto = emDetalhe !== null;
        aoDetalheMudar?.(aberto);
        return () => {
            if (aberto) {
                aoDetalheMudar?.(false);
            }
        };
    });

    async function carregar(): Promise<void> {
        const minha = ++geracao;
        carregando = true;
        const r = await operationApi<{ vinculos: VinculoEstrutura[] }>(
            config.apiUrl, config.sesskey, 'estrutura_listar',
        );
        if (minha !== geracao) return;
        carregando = false;
        if (r.ok) {
            vinculos = r.vinculos;
        } else {
            aoErro(r.error);
        }
    }

    async function excluir(): Promise<void> {
        const alvo = paraExcluir;
        paraExcluir = null;
        if (!alvo) return;
        const r = await operationApi(config.apiUrl, config.sesskey, 'estrutura_excluir', {
            entidade: 'vinculo',
            id: alvo.id,
        });
        if (r.ok) {
            if (emDetalhe?.id === alvo.id) {
                emDetalhe = null;
            }
            aoSucesso('Vínculo excluído.');
        } else {
            aoErro(r.error);
        }
    }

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
                        <th scope="col"><span class="sys-muted">Ações</span></th>
                    </tr>
                </thead>
                <tbody>
                    {#each vinculos as v (v.id)}
                        <tr>
                            <td>{v.usuario}</td>
                            <td>{v.cargos.join(', ') || '—'}</td>
                            <td>{v.setores.join(', ') || '—'}</td>
                            <td class="gs-acoes">
                                <button type="button" class="sys-btn sys-btn-outline sys-btn-primary sys-btn-xs"
                                    onclick={() => aoEditar(v)}>
                                    Editar<span class="sr-only"> {v.usuario}</span>
                                </button>
                                <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                    onclick={(e) => { gatilhoDetalhe = e.currentTarget as HTMLElement; emDetalhe = v; }}>
                                    Detalhes<span class="sr-only"> {v.usuario}</span>
                                </button>
                                <button type="button" class="sys-btn sys-btn-outline sys-btn-error sys-btn-xs"
                                    onclick={() => (paraExcluir = v)}>
                                    Excluir<span class="sr-only"> {v.usuario}</span>
                                </button>
                            </td>
                        </tr>
                    {/each}
                </tbody>
            </table>
        </div>
    {/if}
</div>

{#if emDetalhe}
    <DetalhesDrawer {config} entidade="vinculo" registro={emDetalhe}
        aoFechar={() => { emDetalhe = null; gatilhoDetalhe?.focus(); }} />
{/if}

<DialogoConfirmacao
    aberto={paraExcluir !== null}
    titulo="Excluir vínculo"
    mensagem={paraExcluir ? `Excluir o vínculo de "${paraExcluir.usuario}"? Esta ação não pode ser desfeita.` : ''}
    textoConfirmar="Excluir"
    aoConfirmar={excluir}
    aoCancelar={() => (paraExcluir = null)}
/>
