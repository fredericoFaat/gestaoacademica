<script lang="ts">
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';
    import DetalhesDrawer from './DetalhesDrawer.svelte';
    import type { ItemEstrutura } from './types';

    let {
        config,
        entidade,
        rotulo,
        versao = 0,
        aoEditar,
        aoErro,
        aoSucesso,
        aoDetalheMudar = undefined,
    }: {
        config: ConfigApp;
        entidade: 'setor' | 'cargo';
        rotulo: string;
        versao?: number;
        aoEditar: (item: ItemEstrutura) => void;
        aoErro: (mensagem: string) => void;
        aoSucesso: (mensagem: string) => void;
        aoDetalheMudar?: (aberto: boolean) => void;
    } = $props();

    let itens = $state<ItemEstrutura[]>([]);
    let carregando = $state(true);
    let paraExcluir = $state<ItemEstrutura | null>(null);
    let emDetalhe = $state<ItemEstrutura | null>(null);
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
        const r = await operationApi<{ setores: ItemEstrutura[]; cargos: ItemEstrutura[] }>(
            config.apiUrl, config.sesskey, 'estrutura_listar',
        );
        if (minha !== geracao) return;
        carregando = false;
        if (r.ok) {
            itens = entidade === 'setor' ? r.setores : r.cargos;
        } else {
            aoErro(r.error);
        }
    }

    async function excluir(): Promise<void> {
        const alvo = paraExcluir;
        paraExcluir = null;
        if (!alvo) return;
        const r = await operationApi(config.apiUrl, config.sesskey, 'estrutura_excluir', {
            entidade,
            id: alvo.id,
        });
        if (r.ok) {
            if (emDetalhe?.id === alvo.id) {
                emDetalhe = null;
            }
            aoSucesso(`${rotulo} excluído.`);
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
    {:else if itens.length === 0}
        <p class="sys-vazio">Nenhum {rotulo.toLowerCase()} cadastrado.</p>
    {:else}
        <div class="overflow-x-auto">
            <table class="sys-table" aria-label={`Cadastrados: ${rotulo}`}>
                <thead>
                    <tr>
                        <th scope="col">Nome</th>
                        <th scope="col">Código</th>
                        <th scope="col"><span class="sys-muted">Ações</span></th>
                    </tr>
                </thead>
                <tbody>
                    {#each itens as item (item.id)}
                        <tr>
                            <td>{item.name}</td>
                            <td>{item.code}</td>
                            <td class="gs-acoes">
                                <button type="button" class="sys-btn sys-btn-outline sys-btn-primary sys-btn-xs"
                                    onclick={() => aoEditar(item)}>
                                    Editar<span class="sr-only"> {item.name}</span>
                                </button>
                                <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                    onclick={(e) => { gatilhoDetalhe = e.currentTarget as HTMLElement; emDetalhe = item; }}>
                                    Detalhes<span class="sr-only"> {item.name}</span>
                                </button>
                                <button type="button" class="sys-btn sys-btn-outline sys-btn-error sys-btn-xs"
                                    onclick={() => (paraExcluir = item)}>
                                    Excluir<span class="sr-only"> {item.name}</span>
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
    <DetalhesDrawer {config} {entidade} registro={emDetalhe}
        aoFechar={() => { emDetalhe = null; gatilhoDetalhe?.focus(); }} />
{/if}

<DialogoConfirmacao
    aberto={paraExcluir !== null}
    titulo={`Excluir ${rotulo.toLowerCase()}`}
    mensagem={paraExcluir ? `Excluir "${paraExcluir.name}"? Esta ação não pode ser desfeita.` : ''}
    textoConfirmar="Excluir"
    aoConfirmar={excluir}
    aoCancelar={() => (paraExcluir = null)}
/>
