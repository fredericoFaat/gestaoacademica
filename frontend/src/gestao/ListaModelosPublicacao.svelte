<script lang="ts">
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import { SEM_DATA } from '../lib/datas';
    import type { ConfigApp } from '../lib/mount';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';
    import BotaoExportar from './BotaoExportar.svelte';
    import type { DadosDetalhe, ModeloPublicacao, SlotPublicacao } from './types';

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
        aoEditar: (id: number) => void;
        aoErro: (mensagem: string) => void;
        aoSucesso: (mensagem: string) => void;
        aoDetalhar: (dados: DadosDetalhe, gatilho: HTMLElement) => void;
    } = $props();

    let modelos = $state<ModeloPublicacao[]>([]);
    let carregando = $state(true);
    let paraExcluir = $state<ModeloPublicacao | null>(null);

    /** Carrega os modelos de publicação com os campos de cada um. */
    async function carregar(): Promise<void> {
        carregando = true;
        const r = await operationApi<{ modelos: ModeloPublicacao[] }>(config.apiUrl, config.sesskey, 'publicacao_listar');
        carregando = false;
        if (r.ok) {
            modelos = r.modelos;
        } else {
            aoErro(r.error);
        }
    }

    $effect(() => {
        void versao;
        untrack(carregar);
    });

    /** Exclui o modelo depois da confirmação; modelo já usado é recusado. */
    async function excluir(): Promise<void> {
        if (!paraExcluir) return;
        const alvo = paraExcluir;
        paraExcluir = null;
        const r = await operationApi(config.apiUrl, config.sesskey, 'publicacao_excluir', {
            entidade: 'modelo',
            id: alvo.id,
        });
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        // `aoSucesso` sobe ao App, que incrementa 'versao' e dispara a recarga
        // pelo $effect: chamar carregar() aqui repetiria a requisição.
        aoSucesso('Modelo de publicação excluído.');
    }

    /** Slots do template, com o tipo de cada token. */
    function slots(modelo: ModeloPublicacao): string {
        if (!modelo.slots?.length) return 'Sem slots';
        const rotulos: Record<string, string> = {
            texto: 'Texto',
            usuarios: 'Usuários',
            ocupacoes: 'Ocupações',
            unidades: 'Unidades curriculares',
            data: 'Data',
        };
        return modelo.slots
            .map((slot: SlotPublicacao) => `${slot.token}: ${rotulos[slot.tipo] ?? slot.tipo}`)
            .join(' · ');
    }
</script>

<div aria-busy={carregando}>
    <BotaoExportar {config} entidade="publicacao_modelo" {aoErro} />
    {#if carregando}
        <p class="sys-muted" role="status">Carregando…</p>
    {:else if modelos.length === 0}
        <p class="sys-vazio">Nenhum modelo de publicação cadastrado.</p>
    {:else}
        <div class="overflow-x-auto">
            <table class="sys-table" aria-label="Cadastrados: Modelo de publicação">
                <thead>
                    <tr>
                        <th scope="col">Nome</th>
                        <th scope="col">Código</th>
                        <th scope="col">Tipo de fluxo</th>
                        <th scope="col">Template</th>
                        <th scope="col">Slots</th>
                        <th scope="col">Ações</th>
                    </tr>
                </thead>
                <tbody>
                    {#each modelos as m (m.id)}
                        <tr>
                            <td>{m.name}</td>
                            <td>{m.code}</td>
                            <td>{m.tiponome || SEM_DATA}</td>
                            <td class="gs-template-celula" title={m.template}>{m.template || SEM_DATA}</td>
                            <td>{slots(m)}</td>
                            <td class="gs-acoes">
                                <button type="button" class="sys-btn sys-btn-outline sys-btn-primary sys-btn-xs"
                                    onclick={() => aoEditar(m.id)}>
                                    Editar<span class="sr-only"> {m.name}</span>
                                </button>
                                {#if config.podeGerir === true}
                                <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                    onclick={(e) => aoDetalhar({ publicacao: 'modelo', registro: m }, e.currentTarget as HTMLElement)}>
                                    Detalhes<span class="sr-only"> {m.name}</span>
                                </button>
                                {/if}
                                <button type="button" class="sys-btn sys-btn-outline sys-btn-error sys-btn-xs"
                                    onclick={() => (paraExcluir = m)}>
                                    Excluir<span class="sr-only"> {m.name}</span>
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
    titulo="Excluir modelo de publicação"
    mensagem={`Excluir o modelo "${paraExcluir?.name ?? ''}"? A ação será registrada no histórico de auditoria e não pode ser desfeita.`}
    textoConfirmar="Excluir"
    aoConfirmar={excluir}
    aoCancelar={() => (paraExcluir = null)}
/>

<style>
    .gs-template-celula {
        max-width: 18rem;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
</style>
