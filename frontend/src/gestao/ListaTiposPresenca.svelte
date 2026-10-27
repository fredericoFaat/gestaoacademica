<script lang="ts">
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import { SEM_DATA } from '../lib/datas';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';
    import type {
        DadosDetalhe,
        EntidadeListaPresenca,
        MotivoListaPresenca,
        TarefaEnquete,
        TipoListaPresenca,
    } from './types';

    let {
        config,
        entidade,
        versao = 0,
        aoEditar,
        aoErro,
        aoSucesso,
        aoDetalhar,
    }: {
        config: ConfigApp;
        entidade: 'tipo' | 'motivo';
        versao?: number;
        aoEditar: (id: number) => void;
        aoErro: (mensagem: string) => void;
        aoSucesso: (mensagem: string) => void;
        aoDetalhar: (dados: DadosDetalhe, gatilho: HTMLElement) => void;
    } = $props();

    let tipos = $state<TipoListaPresenca[]>([]);
    let motivos = $state<MotivoListaPresenca[]>([]);
    let carregando = $state(true);
    let paraExcluir = $state<{ id: number; nome: string } | null>(null);

    async function carregar(): Promise<void> {
        carregando = true;
        const r = await operationApi<{ tipos?: TipoListaPresenca[]; motivos?: MotivoListaPresenca[] }>(
            config.apiUrl, config.sesskey, 'lista_presenca_listar');
        carregando = false;
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        // A listagem devolve tipos e motivos juntos: a etapa decide qual tabela
        // preencher. Antes a checagem era pela presença da chave e o motivo, que
        // nunca vem sem `tipos`, deixava a tabela de motivos vazia.
        if (entidade === 'tipo') {
            tipos = r.tipos ?? [];
        } else {
            motivos = r.motivos ?? [];
        }
    }

    $effect(() => {
        void entidade;
        void versao;
        untrack(carregar);
    });

    function fila(tipo: TipoListaPresenca): string {
        if (!tipo.tarefas?.length) return 'Sem tarefas';
        return tipo.tarefas
            .map((tarefa: TarefaEnquete) => `${tarefa.tipo === 'analise' ? 'Análise' : 'Arquivamento'}: ${tarefa.usuario ?? SEM_DATA}`)
            .join(' → ');
    }

    async function excluir(): Promise<void> {
        if (!paraExcluir) return;
        const alvo = paraExcluir;
        paraExcluir = null;
        const r = await operationApi(config.apiUrl, config.sesskey, 'lista_presenca_excluir', {
            entidade,
            id: alvo.id,
        });
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        aoSucesso(entidade === 'tipo' ? 'Tipo de lista de presença excluído.' : 'Motivo de ausência excluído.');
    }

    function aoDetalharRegistro(registro: TipoListaPresenca | MotivoListaPresenca, gatilho: HTMLElement): void {
        aoDetalhar({ listapresenca: entidade as EntidadeListaPresenca, registro }, gatilho);
    }
</script>

<div aria-busy={carregando}>
    {#if carregando}
        <p class="sys-muted" role="status">Carregando…</p>
    {:else if entidade === 'tipo'}
        {#if tipos.length === 0}
            <p class="sys-vazio">Nenhum tipo de lista de presença cadastrado.</p>
        {:else}
            <div class="overflow-x-auto">
                <table class="sys-table" aria-label="Cadastrados: Tipo de lista de presença">
                    <thead>
                        <tr>
                            <th scope="col">Nome</th>
                            <th scope="col">Código</th>
                            <th scope="col">Tempo limite</th>
                            <th scope="col">Tarefas</th>
                            <th scope="col">Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        {#each tipos as tipo (tipo.id)}
                            <tr>
                                <td>{tipo.name}</td>
                                <td>{tipo.code}</td>
                                <td>{tipo.tempolimite} min</td>
                                <td>{fila(tipo)}</td>
                                <td class="gs-acoes">
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-primary sys-btn-xs"
                                        onclick={() => aoEditar(tipo.id)}>
                                        Editar<span class="sr-only"> {tipo.name}</span>
                                    </button>
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                        onclick={(e) => aoDetalharRegistro(tipo, e.currentTarget as HTMLElement)}>
                                        Detalhes<span class="sr-only"> {tipo.name}</span>
                                    </button>
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-error sys-btn-xs"
                                        onclick={() => (paraExcluir = { id: tipo.id, nome: tipo.name })}>
                                        Excluir<span class="sr-only"> {tipo.name}</span>
                                    </button>
                                </td>
                            </tr>
                        {/each}
                    </tbody>
                </table>
            </div>
        {/if}
    {:else}
        {#if motivos.length === 0}
            <p class="sys-vazio">Nenhum motivo de ausência cadastrado.</p>
        {:else}
            <div class="overflow-x-auto">
                <table class="sys-table" aria-label="Cadastrados: Motivo de ausência">
                    <thead>
                        <tr>
                            <th scope="col">Nome</th>
                            <th scope="col">Sigla</th>
                            <th scope="col">Código</th>
                            <th scope="col">Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        {#each motivos as motivo (motivo.id)}
                            <tr>
                                <td>{motivo.name}</td>
                                <td>{motivo.sigla}</td>
                                <td>{motivo.code}</td>
                                <td class="gs-acoes">
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-primary sys-btn-xs"
                                        onclick={() => aoEditar(motivo.id)}>
                                        Editar<span class="sr-only"> {motivo.name}</span>
                                    </button>
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                        onclick={(e) => aoDetalharRegistro(motivo, e.currentTarget as HTMLElement)}>
                                        Detalhes<span class="sr-only"> {motivo.name}</span>
                                    </button>
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-error sys-btn-xs"
                                        onclick={() => (paraExcluir = { id: motivo.id, nome: motivo.name })}>
                                        Excluir<span class="sr-only"> {motivo.name}</span>
                                    </button>
                                </td>
                            </tr>
                        {/each}
                    </tbody>
                </table>
            </div>
        {/if}
    {/if}
</div>

<DialogoConfirmacao
    aberto={paraExcluir !== null}
    titulo={entidade === 'tipo' ? 'Excluir tipo de lista de presença' : 'Excluir motivo de ausência'}
    mensagem={`Excluir "${paraExcluir?.nome ?? ''}"? A ação será registrada no histórico de auditoria e não pode ser desfeita.`}
    textoConfirmar="Excluir"
    aoConfirmar={excluir}
    aoCancelar={() => (paraExcluir = null)}
/>
