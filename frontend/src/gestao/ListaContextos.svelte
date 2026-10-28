<script lang="ts">
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import { SEM_DATA } from '../lib/datas';
    import type { ConfigApp } from '../lib/mount';
    import BotaoExportar from './BotaoExportar.svelte';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';
    import type { ContextoEmprego, EntidadeEstrutura, RegistroContexto } from './types';

    let {
        config,
        versao = 0,
        aoEditar,
        aoErro,
        aoSucesso,
        aoDetalhar,
    }: {
        config: ConfigApp;
        versao?: number;
        aoEditar: (registro: RegistroContexto) => void;
        aoErro: (mensagem: string) => void;
        aoSucesso: (mensagem: string) => void;
        aoDetalhar: (entidade: EntidadeEstrutura, registro: ContextoEmprego, gatilho: HTMLElement) => void;
    } = $props();

    let itens = $state<ContextoEmprego[]>([]);
    let carregando = $state(true);
    let paraExcluir = $state<ContextoEmprego | null>(null);
    let geracao = 0;

    async function carregar(): Promise<void> {
        const minha = ++geracao;
        carregando = true;
        const r = await operationApi<{ contextos: ContextoEmprego[] }>(
            config.apiUrl, config.sesskey, 'estrutura_listar',
        );
        if (minha !== geracao) return;
        carregando = false;
        if (r.ok) {
            itens = r.contextos;
        } else {
            aoErro(r.error);
        }
    }

    /** Exclui o contexto depois da confirmação (§8). */
    async function excluir(): Promise<void> {
        const alvo = paraExcluir;
        paraExcluir = null;
        if (!alvo) return;
        const r = await operationApi(config.apiUrl, config.sesskey, 'estrutura_excluir', {
            entidade: 'contexto',
            id: alvo.id,
        });
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        // `aoSucesso` sobe ao App, que incrementa 'versao' e dispara a recarga
        // pelo $effect: chamar carregar() aqui repetiria a requisição.
        aoSucesso('Contexto ocupacional excluído.');
    }

    $effect(() => {
        void versao;
        untrack(carregar);
    });
</script>

<div aria-busy={carregando}>
    <BotaoExportar {config} entidade="contexto" {aoErro} />
    {#if carregando}
        <p class="sys-muted" role="status">Carregando…</p>
    {:else if itens.length === 0}
        <p class="sys-vazio">Nenhum contexto ocupacional cadastrado.</p>
    {:else}
        <div class="overflow-x-auto">
            <table class="sys-table" aria-label="Cadastrados: Contexto ocupacional">
                <thead>
                    <tr>
                        <th scope="col">Nome</th>
                        <th scope="col">Código</th>
                        <th scope="col">Sigla</th>
                        <th scope="col">Ocupações</th>
                        <th scope="col">Competências</th>
                        <th scope="col"><span class="sys-muted">Ações</span></th>
                    </tr>
                </thead>
                <tbody>
                    {#each itens as item (item.id)}
                        <tr>
                            <td>{item.name}</td>
                            <td>{item.code}</td>
                            <td>{item.sigla || SEM_DATA}</td>
                            <td>{item.ocupacoes.length > 0 ? item.ocupacoes.join(', ') : SEM_DATA}</td>
                            <td>{item.competencias.length > 0 ? item.competencias.join(', ') : SEM_DATA}</td>
                            <td class="gs-acoes">
                                <button type="button" class="sys-btn sys-btn-outline sys-btn-primary sys-btn-xs"
                                    onclick={() => aoEditar(item)}>
                                    Editar<span class="sr-only"> {item.name}</span>
                                </button>
                                {#if config.podeGerir === true}
                                <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                    onclick={(e) => aoDetalhar('contexto', item, e.currentTarget as HTMLElement)}>
                                    Detalhes<span class="sr-only"> {item.name}</span>
                                </button>
                                {/if}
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

<DialogoConfirmacao
    aberto={paraExcluir !== null}
    titulo="Excluir contexto ocupacional"
    mensagem={paraExcluir ? `Excluir "${paraExcluir.name}"? Esta ação não pode ser desfeita.` : ''}
    textoConfirmar="Excluir"
    aoConfirmar={excluir}
    aoCancelar={() => (paraExcluir = null)}
/>
