<script lang="ts">
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import { SEM_DATA } from '../lib/datas';
    import type { ConfigApp } from '../lib/mount';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';
    import BotaoExportar from './BotaoExportar.svelte';
    import type { DadosDetalhe, TarefaEnquete } from './types';

    type Tipo = { id: number; name: string; code: string; tarefas?: TarefaEnquete[] };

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

    let tipos = $state<Tipo[]>([]);
    let carregando = $state(true);
    let paraExcluir = $state<Tipo | null>(null);

    /** Carrega os tipos de publicação com a fila de tarefas. */
    async function carregar(): Promise<void> {
        carregando = true;
        const r = await operationApi<{ tipos: Tipo[] }>(config.apiUrl, config.sesskey, 'publicacao_listar');
        carregando = false;
        if (r.ok) {
            tipos = r.tipos;
        } else {
            aoErro(r.error);
        }
    }

    $effect(() => {
        void versao;
        untrack(carregar);
    });

    /** Exclui o tipo depois da confirmação; tipo usado por modelo não é excluído. */
    async function excluir(): Promise<void> {
        if (!paraExcluir) return;
        const alvo = paraExcluir;
        paraExcluir = null;
        const r = await operationApi(config.apiUrl, config.sesskey, 'publicacao_excluir', {
            entidade: 'tipo',
            id: alvo.id,
        });
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        // `aoSucesso` sobe ao App, que incrementa 'versao' e dispara a recarga
        // pelo $effect: chamar carregar() aqui repetiria a requisição.
        aoSucesso('Tipo de publicação excluído.');
    }

    /** Texto da fila de tarefas na tabela. */
    function fila(tipo: Tipo): string {
        if (!tipo.tarefas?.length) return 'Sem tarefas';
        return tipo.tarefas
            .map((tarefa) => `${tarefa.tipo === 'analise' ? 'Análise' : 'Arquivamento'}: ${tarefa.usuario ?? SEM_DATA}`)
            .join(' → ');
    }
</script>

<div aria-busy={carregando}>
    <BotaoExportar {config} entidade="publicacao_tipo" {aoErro} />
    {#if carregando}
        <p class="sys-muted" role="status">Carregando…</p>
    {:else if tipos.length === 0}
        <p class="sys-vazio">Nenhum tipo de publicação cadastrado.</p>
    {:else}
        <div class="overflow-x-auto">
            <table class="sys-table" aria-label="Cadastrados: Tipo de publicação">
                <thead>
                    <tr>
                        <th scope="col">Nome</th>
                        <th scope="col">Código</th>
                        <th scope="col">Tarefas</th>
                        <th scope="col">Ações</th>
                    </tr>
                </thead>
                <tbody>
                    {#each tipos as t (t.id)}
                        <tr>
                            <td>{t.name}</td>
                            <td>{t.code}</td>
                            <td>{fila(t)}</td>
                            <td class="gs-acoes">
                                <button type="button" class="sys-btn sys-btn-outline sys-btn-primary sys-btn-xs"
                                    onclick={() => aoEditar(t.id)}>
                                    Editar<span class="sr-only"> {t.name}</span>
                                </button>
                                <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                    onclick={(e) => aoDetalhar({ publicacao: 'tipo', registro: t }, e.currentTarget as HTMLElement)}>
                                    Detalhes<span class="sr-only"> {t.name}</span>
                                </button>
                                <button type="button" class="sys-btn sys-btn-outline sys-btn-error sys-btn-xs"
                                    onclick={() => (paraExcluir = t)}>
                                    Excluir<span class="sr-only"> {t.name}</span>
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
    titulo="Excluir tipo de publicação"
    mensagem={`Excluir o tipo "${paraExcluir?.name ?? ''}"? A ação será registrada no histórico de auditoria e não pode ser desfeita.`}
    textoConfirmar="Excluir"
    aoConfirmar={excluir}
    aoCancelar={() => (paraExcluir = null)}
/>
