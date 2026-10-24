<script lang="ts">
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import DialogoConfirmacao from '../gestaoservicos/DialogoConfirmacao.svelte';
    import type {
        Ementa,
        ElementoCurricular,
        EntidadeUnidade,
        RegistroUnidade,
        TipoUnidadeCurricular,
        UnidadeCurricular,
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
        entidade: EntidadeUnidade;
        versao?: number;
        aoEditar: (registro: RegistroUnidade) => void;
        aoErro: (mensagem: string) => void;
        aoSucesso: (mensagem: string) => void;
        aoDetalhar: (registro: RegistroUnidade, gatilho: HTMLElement) => void;
    } = $props();

    let tipos = $state<TipoUnidadeCurricular[]>([]);
    let unidades = $state<UnidadeCurricular[]>([]);
    let ementas = $state<Ementa[]>([]);
    let elementos = $state<ElementoCurricular[]>([]);
    let carregando = $state(true);
    let paraExcluir = $state<RegistroUnidade | null>(null);
    let geracao = 0;

    const TITULO_EXCLUSAO: Record<EntidadeUnidade, string> = {
        tipo_uc: 'Excluir tipo de unidade curricular',
        unidade: 'Excluir unidade curricular',
        ementa: 'Excluir ementa',
        elemento: 'Excluir elemento curricular',
    };

    /** Carrega as quatro listas; a etapa ativa escolhe qual tabela aparece. */
    async function carregar(): Promise<void> {
        const minha = ++geracao;
        carregando = true;
        const r = await operationApi<{
            tipos: TipoUnidadeCurricular[];
            unidades: UnidadeCurricular[];
            ementas: Ementa[];
            elementos: ElementoCurricular[];
        }>(config.apiUrl, config.sesskey, 'unidade_listar');
        if (minha !== geracao) return;
        carregando = false;
        if (r.ok) {
            tipos = r.tipos;
            unidades = r.unidades;
            ementas = r.ementas;
            elementos = r.elementos;
        } else {
            aoErro(r.error);
        }
    }

    /** Exclui o registro depois da confirmação; as referências são limpas no serviço. */
    async function excluir(): Promise<void> {
        const alvo = paraExcluir;
        paraExcluir = null;
        if (!alvo) return;
        const r = await operationApi(config.apiUrl, config.sesskey, 'unidade_excluir', {
            entidade: alvo.entidade,
            id: alvo.id,
        });
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        const mensagens: Record<EntidadeUnidade, string> = {
            tipo_uc: 'Tipo de unidade curricular excluído.',
            unidade: 'Unidade curricular excluída.',
            ementa: 'Ementa excluída.',
            elemento: 'Elemento curricular excluído.',
        };
        aoSucesso(mensagens[alvo.entidade]);
        await carregar();
    }

    $effect(() => {
        void versao;
        untrack(carregar);
    });
</script>

<div aria-busy={carregando}>
    {#if carregando}
        <p class="sys-muted" role="status">Carregando…</p>
    {:else if entidade === 'tipo_uc'}
        {#if tipos.length === 0}
            <p class="sys-vazio">Nenhum tipo de unidade curricular cadastrado.</p>
        {:else}
            <div class="overflow-x-auto">
                <table class="sys-table" aria-label="Cadastrados: Tipo de unidade curricular">
                    <thead>
                        <tr>
                            <th scope="col">Nome</th>
                            <th scope="col">Código</th>
                            <th scope="col"><span class="sys-muted">Ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        {#each tipos as tipo (tipo.id)}
                            <tr>
                                <td>{tipo.name}</td>
                                <td>{tipo.code}</td>
                                <td class="gs-acoes">
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-primary sys-btn-xs"
                                        onclick={() => aoEditar(tipo)}>
                                        Editar<span class="sr-only"> {tipo.name}</span>
                                    </button>
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                        onclick={(e) => aoDetalhar(tipo, e.currentTarget as HTMLElement)}>
                                        Detalhes<span class="sr-only"> {tipo.name}</span>
                                    </button>
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-error sys-btn-xs"
                                        onclick={() => (paraExcluir = tipo)}>
                                        Excluir<span class="sr-only"> {tipo.name}</span>
                                    </button>
                                </td>
                            </tr>
                        {/each}
                    </tbody>
                </table>
            </div>
        {/if}
    {:else if entidade === 'unidade'}
        {#if unidades.length === 0}
            <p class="sys-vazio">Nenhuma unidade curricular cadastrada.</p>
        {:else}
            <div class="overflow-x-auto">
                <table class="sys-table" aria-label="Cadastrados: Unidade curricular">
                    <thead>
                        <tr>
                            <th scope="col">Nome</th>
                            <th scope="col">Código</th>
                            <th scope="col">Tipo</th>
                            <th scope="col"><span class="sys-muted">Ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        {#each unidades as unidade (unidade.id)}
                            <tr>
                                <td>{unidade.name}</td>
                                <td>{unidade.code}</td>
                                <td>{unidade.tiponome || '—'}</td>
                                <td class="gs-acoes">
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-primary sys-btn-xs"
                                        onclick={() => aoEditar(unidade)}>
                                        Editar<span class="sr-only"> {unidade.name}</span>
                                    </button>
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                        onclick={(e) => aoDetalhar(unidade, e.currentTarget as HTMLElement)}>
                                        Detalhes<span class="sr-only"> {unidade.name}</span>
                                    </button>
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-error sys-btn-xs"
                                        onclick={() => (paraExcluir = unidade)}>
                                        Excluir<span class="sr-only"> {unidade.name}</span>
                                    </button>
                                </td>
                            </tr>
                        {/each}
                    </tbody>
                </table>
            </div>
        {/if}
    {:else if entidade === 'ementa'}
        {#if ementas.length === 0}
            <p class="sys-vazio">Nenhuma ementa cadastrada.</p>
        {:else}
            <div class="overflow-x-auto">
                <table class="sys-table" aria-label="Cadastrados: Ementa">
                    <thead>
                        <tr>
                            <th scope="col">Nome</th>
                            <th scope="col">Código</th>
                            <th scope="col">Unidades curriculares</th>
                            <th scope="col">Elementos curriculares</th>
                            <th scope="col"><span class="sys-muted">Ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        {#each ementas as ementa (ementa.id)}
                            <tr>
                                <td>{ementa.name}</td>
                                <td>{ementa.code}</td>
                                <td>{ementa.unidades.length > 0 ? ementa.unidades.join(', ') : '—'}</td>
                                <td>{ementa.elementos.length > 0 ? ementa.elementos.join(', ') : '—'}</td>
                                <td class="gs-acoes">
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-primary sys-btn-xs"
                                        onclick={() => aoEditar(ementa)}>
                                        Editar<span class="sr-only"> {ementa.name}</span>
                                    </button>
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                        onclick={(e) => aoDetalhar(ementa, e.currentTarget as HTMLElement)}>
                                        Detalhes<span class="sr-only"> {ementa.name}</span>
                                    </button>
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-error sys-btn-xs"
                                        onclick={() => (paraExcluir = ementa)}>
                                        Excluir<span class="sr-only"> {ementa.name}</span>
                                    </button>
                                </td>
                            </tr>
                        {/each}
                    </tbody>
                </table>
            </div>
        {/if}
    {:else}
        {#if elementos.length === 0}
            <p class="sys-vazio">Nenhum elemento curricular cadastrado.</p>
        {:else}
            <div class="overflow-x-auto">
                <table class="sys-table" aria-label="Cadastrados: Elemento curricular">
                    <thead>
                        <tr>
                            <th scope="col">Nome</th>
                            <th scope="col">Código</th>
                            <th scope="col">Ementas</th>
                            <th scope="col">Competências</th>
                            <th scope="col"><span class="sys-muted">Ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        {#each elementos as elemento (elemento.id)}
                            <tr>
                                <td>{elemento.name}</td>
                                <td>{elemento.code}</td>
                                <td>{elemento.ementas.length > 0 ? elemento.ementas.join(', ') : '—'}</td>
                                <td>{elemento.competencias.length > 0 ? elemento.competencias.join(', ') : '—'}</td>
                                <td class="gs-acoes">
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-primary sys-btn-xs"
                                        onclick={() => aoEditar(elemento)}>
                                        Editar<span class="sr-only"> {elemento.name}</span>
                                    </button>
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                        onclick={(e) => aoDetalhar(elemento, e.currentTarget as HTMLElement)}>
                                        Detalhes<span class="sr-only"> {elemento.name}</span>
                                    </button>
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-error sys-btn-xs"
                                        onclick={() => (paraExcluir = elemento)}>
                                        Excluir<span class="sr-only"> {elemento.name}</span>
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
    titulo={paraExcluir ? TITULO_EXCLUSAO[paraExcluir.entidade] : ''}
    mensagem={paraExcluir
        ? `Excluir "${paraExcluir.name}"? A ação será registrada no histórico de auditoria e não pode ser desfeita.`
        : ''}
    textoConfirmar="Excluir"
    aoConfirmar={excluir}
    aoCancelar={() => (paraExcluir = null)}
/>
