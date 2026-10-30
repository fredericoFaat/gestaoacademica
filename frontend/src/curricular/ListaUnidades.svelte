<script lang="ts">
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import { SEM_DATA } from '../lib/datas';
    import BotaoExportar from '../gestao/BotaoExportar.svelte';
    import DialogoConfirmacao from '../gestao/DialogoConfirmacao.svelte';
    import type {
        Ementa,
        ElementoCurricular,
        EntidadeUnidade,
        RegistroUnidade,
        TipoConteudoAprendizagem,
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
    let tiposconteudo = $state<TipoConteudoAprendizagem[]>([]);
    let elementos = $state<ElementoCurricular[]>([]);

    /** Te/Pr da linha; registro anterior às colunas espera nova edição. */
    function natureza(elemento: ElementoCurricular): string {
        if (elemento.teoria && elemento.pratica) return 'Te/Pr';
        if (elemento.teoria) return 'Te';
        if (elemento.pratica) return 'Pr';
        return SEM_DATA;
    }
    let carregando = $state(true);
    let paraExcluir = $state<RegistroUnidade | null>(null);
    let geracao = 0;

    const TITULO_EXCLUSAO: Record<EntidadeUnidade, string> = {
        tipo_uc: 'Excluir tipo de unidade didática',
        unidade: 'Excluir unidade didática',
        ementa: 'Excluir ementa',
        tipo_conteudo: 'Excluir tipo de conteúdo de aprendizagem',
        elemento: 'Excluir conteúdo de aprendizagem',
    };

    /** Nome do arquivo exportado; cada etapa tem o seu (§16). */
    const ARQUIVO_CSV: Record<EntidadeUnidade, string> = {
        tipo_uc: 'tipos-unidade-curricular.csv',
        unidade: 'unidades-curriculares.csv',
        ementa: 'ementas.csv',
        tipo_conteudo: 'tipos-conteudo-aprendizagem.csv',
        elemento: 'elementos-curriculares.csv',
    };

    /** Carrega as quatro listas; a etapa ativa escolhe qual tabela aparece. */
    async function carregar(): Promise<void> {
        const minha = ++geracao;
        carregando = true;
        const r = await operationApi<{
            tipos: TipoUnidadeCurricular[];
            unidades: UnidadeCurricular[];
            ementas: Ementa[];
            tiposconteudo: TipoConteudoAprendizagem[];
            elementos: ElementoCurricular[];
        }>(config.apiUrl, config.sesskey, 'unidade_listar');
        if (minha !== geracao) return;
        carregando = false;
        if (r.ok) {
            tipos = r.tipos;
            unidades = r.unidades;
            ementas = r.ementas;
            tiposconteudo = r.tiposconteudo;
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
            tipo_uc: 'Tipo de unidade didática excluído.',
            unidade: 'Unidade didática excluída.',
            ementa: 'Ementa excluída.',
            tipo_conteudo: 'Tipo de conteúdo de aprendizagem excluído.',
            elemento: 'Conteúdo de aprendizagem excluído.',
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
    <BotaoExportar {config} entidade={entidade} arquivo={ARQUIVO_CSV[entidade]} {aoErro} />
    {#if carregando}
        <p class="sys-muted" role="status">Carregando…</p>
    {:else if entidade === 'tipo_uc'}
        {#if tipos.length === 0}
            <p class="sys-vazio">Nenhum tipo de unidade didática cadastrado.</p>
        {:else}
            <div class="overflow-x-auto">
                <table class="sys-table" aria-label="Cadastrados: Tipo de unidade didática">
                    <thead>
                        <tr>
                            <!-- O tipo não tem Nome: o código é o rótulo. -->
                            <th scope="col">ID</th>
                            <th scope="col">Título</th>
                            <th scope="col"><span class="sys-muted">Ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        {#each tipos as tipo (tipo.id)}
                            <tr>
                                <td>{tipo.id}</td>
                                <td>{tipo.code}</td>
                                <td class="gs-acoes">
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-primary sys-btn-xs"
                                        onclick={() => aoEditar(tipo)}>
                                        Editar<span class="sr-only"> {tipo.name}</span>
                                    </button>
                                    {#if config.podeGerir === true}
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                        onclick={(e) => aoDetalhar(tipo, e.currentTarget as HTMLElement)}>
                                        Detalhes<span class="sr-only"> {tipo.name}</span>
                                    </button>
                                    {/if}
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
            <p class="sys-vazio">Nenhuma unidade didática cadastrada.</p>
        {:else}
            <div class="overflow-x-auto">
                <table class="sys-table" aria-label="Cadastrados: Unidade didática">
                    <thead>
                        <tr>
                            <th scope="col">ID</th>
                            <th scope="col">Nome</th>
                            <th scope="col">Título</th>
                            <th scope="col">Tipo</th>
                            <th scope="col"><span class="sys-muted">Ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        {#each unidades as unidade (unidade.id)}
                            <tr>
                                <td>{unidade.id}</td>
                                <td>{unidade.name}</td>
                                <td>{unidade.code}</td>
                                <td>{unidade.tiponome || SEM_DATA}</td>
                                <td class="gs-acoes">
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-primary sys-btn-xs"
                                        onclick={() => aoEditar(unidade)}>
                                        Editar<span class="sr-only"> {unidade.name}</span>
                                    </button>
                                    {#if config.podeGerir === true}
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                        onclick={(e) => aoDetalhar(unidade, e.currentTarget as HTMLElement)}>
                                        Detalhes<span class="sr-only"> {unidade.name}</span>
                                    </button>
                                    {/if}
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
                            <th scope="col">ID</th>
                            <th scope="col">Nome</th>
                            <th scope="col">Título</th>
                            <th scope="col">Unidades didáticas</th>
                            <th scope="col">Conteúdos de aprendizagem</th>
                            <th scope="col"><span class="sys-muted">Ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        {#each ementas as ementa (ementa.id)}
                            <tr>
                                <td>{ementa.id}</td>
                                <td>{ementa.name}</td>
                                <td>{ementa.code}</td>
                                <td>{ementa.unidades.length > 0 ? ementa.unidades.join(', ') : SEM_DATA}</td>
                                <td>{ementa.elementos.length > 0 ? ementa.elementos.join(', ') : SEM_DATA}</td>
                                <td class="gs-acoes">
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-primary sys-btn-xs"
                                        onclick={() => aoEditar(ementa)}>
                                        Editar<span class="sr-only"> {ementa.name}</span>
                                    </button>
                                    {#if config.podeGerir === true}
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                        onclick={(e) => aoDetalhar(ementa, e.currentTarget as HTMLElement)}>
                                        Detalhes<span class="sr-only"> {ementa.name}</span>
                                    </button>
                                    {/if}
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
    {:else if entidade === 'tipo_conteudo'}
        {#if tiposconteudo.length === 0}
            <p class="sys-vazio">Nenhum tipo de conteúdo de aprendizagem cadastrado.</p>
        {:else}
            <div class="overflow-x-auto">
                <table class="sys-table" aria-label="Cadastrados: Tipo de conteúdo de aprendizagem">
                    <thead>
                        <tr>
                            <!-- O tipo não tem Nome: o código é o rótulo. -->
                            <th scope="col">ID</th>
                            <th scope="col">Título</th>
                            <th scope="col"><span class="sys-muted">Ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        {#each tiposconteudo as tipo (tipo.id)}
                            <tr>
                                <td>{tipo.id}</td>
                                <td>{tipo.code}</td>
                                <td class="gs-acoes">
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-primary sys-btn-xs"
                                        onclick={() => aoEditar(tipo)}>
                                        Editar<span class="sr-only"> {tipo.name}</span>
                                    </button>
                                    {#if config.podeGerir === true}
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                        onclick={(e) => aoDetalhar(tipo, e.currentTarget as HTMLElement)}>
                                        Detalhes<span class="sr-only"> {tipo.name}</span>
                                    </button>
                                    {/if}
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
    {:else}
        {#if elementos.length === 0}
            <p class="sys-vazio">Nenhum conteúdo de aprendizagem cadastrado.</p>
        {:else}
            <div class="overflow-x-auto">
                <table class="sys-table" aria-label="Cadastrados: Conteúdo de aprendizagem">
                    <thead>
                        <tr>
                            <th scope="col">ID</th>
                            <th scope="col">Nome</th>
                            <th scope="col">Título</th>
                            <th scope="col">Ementas</th>
                            <th scope="col">Te/Pr</th>
                            <th scope="col">Competências</th>
                            <th scope="col">Tipos de conteúdo</th>
                            <th scope="col"><span class="sys-muted">Ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        {#each elementos as elemento (elemento.id)}
                            <tr>
                                <td>{elemento.id}</td>
                                <td>{elemento.name}</td>
                                <td>{elemento.code}</td>
                                <td>{elemento.ementas.length > 0 ? elemento.ementas.join(', ') : SEM_DATA}</td>
                                <td>{natureza(elemento)}</td>
                                <td>{elemento.competencias.length > 0 ? elemento.competencias.join(', ') : SEM_DATA}</td>
                                <td>{elemento.tiposconteudo.length > 0 ? elemento.tiposconteudo.join(', ') : SEM_DATA}</td>
                                <td class="gs-acoes">
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-primary sys-btn-xs"
                                        onclick={() => aoEditar(elemento)}>
                                        Editar<span class="sr-only"> {elemento.name}</span>
                                    </button>
                                    {#if config.podeGerir === true}
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                        onclick={(e) => aoDetalhar(elemento, e.currentTarget as HTMLElement)}>
                                        Detalhes<span class="sr-only"> {elemento.name}</span>
                                    </button>
                                    {/if}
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
