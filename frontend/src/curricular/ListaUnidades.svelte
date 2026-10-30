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

    let unidades = $state<UnidadeCurricular[]>([]);
    let ementas = $state<Ementa[]>([]);
    let elementos = $state<ElementoCurricular[]>([]);

    /** Te/Pr da linha; registro anterior às colunas espera nova edição. */
    function natureza(elemento: ElementoCurricular): string {
        if (elemento.teoria && elemento.pratica) return 'Te/Pr';
        if (elemento.teoria) return 'Te';
        if (elemento.pratica) return 'Pr';
        return SEM_DATA;
    }
    let carregando = $state(true);
    // A etapa do tipo de unidade saiu do fluxo: a lista só exclui as quatro
    // entidades restantes.
    let paraExcluir = $state<Exclude<RegistroUnidade, TipoUnidadeCurricular> | null>(null);
    let geracao = 0;

    const TITULO_EXCLUSAO: Record<EntidadeUnidade, string> = {
        unidade: 'Excluir unidade didática',
        ementa: 'Excluir ementa',
        elemento: 'Excluir conteúdo de aprendizagem',
    };

    /** Nome do arquivo exportado; cada etapa tem o seu (§16). */
    const ARQUIVO_CSV: Record<EntidadeUnidade, string> = {
        unidade: 'unidades-curriculares.csv',
        ementa: 'ementas.csv',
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
            elementos: ElementoCurricular[];
        }>(config.apiUrl, config.sesskey, 'unidade_listar');
        if (minha !== geracao) return;
        carregando = false;
        if (r.ok) {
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
            unidade: 'Unidade didática excluída.',
            ementa: 'Ementa excluída.',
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
    {:else if entidade === 'unidade'}
        {#if unidades.length === 0}
            <p class="sys-vazio">Nenhuma unidade didática cadastrada.</p>
        {:else}
            <div class="overflow-x-auto">
                <table class="sys-table" aria-label="Cadastrados: Unidade didática">
                    <thead>
                        <tr>
                            <th scope="col">ID</th>
                            <th scope="col">Título</th>
                            <th scope="col">Tipo</th>
                            <th scope="col"><span class="sys-muted">Ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        {#each unidades as unidade (unidade.id)}
                            <tr>
                                <td>{unidade.id}</td>
                                <td>{unidade.code}</td>
                                <td>{unidade.tiponome || SEM_DATA}</td>
                                <td class="gs-acoes">
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-primary sys-btn-xs"
                                        onclick={() => aoEditar(unidade)}>
                                        Editar<span class="sr-only"> {unidade.code}</span>
                                    </button>
                                    {#if config.podeGerir === true}
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                        onclick={(e) => aoDetalhar(unidade, e.currentTarget as HTMLElement)}>
                                        Detalhes<span class="sr-only"> {unidade.code}</span>
                                    </button>
                                    {/if}
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-error sys-btn-xs"
                                        onclick={() => (paraExcluir = unidade)}>
                                        Excluir<span class="sr-only"> {unidade.code}</span>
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
                                <td>{ementa.code}</td>
                                <td>{ementa.unidades.length > 0 ? ementa.unidades.join(', ') : SEM_DATA}</td>
                                <td>{ementa.elementos.length > 0 ? ementa.elementos.join(', ') : SEM_DATA}</td>
                                <td class="gs-acoes">
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-primary sys-btn-xs"
                                        onclick={() => aoEditar(ementa)}>
                                        Editar<span class="sr-only"> {ementa.code}</span>
                                    </button>
                                    {#if config.podeGerir === true}
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                        onclick={(e) => aoDetalhar(ementa, e.currentTarget as HTMLElement)}>
                                        Detalhes<span class="sr-only"> {ementa.code}</span>
                                    </button>
                                    {/if}
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-error sys-btn-xs"
                                        onclick={() => (paraExcluir = ementa)}>
                                        Excluir<span class="sr-only"> {ementa.code}</span>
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
                                <td>{elemento.code}</td>
                                <td>{elemento.ementas.length > 0 ? elemento.ementas.join(', ') : SEM_DATA}</td>
                                <td>{natureza(elemento)}</td>
                                <td>{elemento.competencias.length > 0 ? elemento.competencias.join(', ') : SEM_DATA}</td>
                                <td>{elemento.tiposconteudo.length > 0 ? elemento.tiposconteudo.join(', ') : SEM_DATA}</td>
                                <td class="gs-acoes">
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-primary sys-btn-xs"
                                        onclick={() => aoEditar(elemento)}>
                                        Editar<span class="sr-only"> {elemento.code}</span>
                                    </button>
                                    {#if config.podeGerir === true}
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                        onclick={(e) => aoDetalhar(elemento, e.currentTarget as HTMLElement)}>
                                        Detalhes<span class="sr-only"> {elemento.code}</span>
                                    </button>
                                    {/if}
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-error sys-btn-xs"
                                        onclick={() => (paraExcluir = elemento)}>
                                        Excluir<span class="sr-only"> {elemento.code}</span>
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
