<script lang="ts">
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import { SEM_DATA } from '../lib/datas';
    import BotaoExportar from '../lib/BotaoExportar.svelte';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import SelecaoLote from '../lib/SelecaoLote.svelte';
    import SelecaoCaixa from '../lib/SelecaoCaixa.svelte';
    import Paginacao from '../lib/Paginacao.svelte';
    import { paginar, totalPaginas } from '../lib/paginar';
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
    // Seleção em lote (§16) de unidades e ementas; o conteúdo curricular tem a sua.
    let selecionadosLote = $state<number[]>([]);
    let geracao = 0;
    // Exclusão em massa dos conteúdos curriculares: confirmada no diálogo do §8.
    let confirmarExclusaoMassa = $state(false);
    let excluindoTodos = $state(false);
    // Seleção da lista de conteúdos curriculares, para excluir só os marcados.
    let selecionados = $state<number[]>([]);
    let confirmarExclusaoSelecionados = $state(false);
    let excluindoSelecionados = $state(false);
    let todosSelecionados = $derived(elementos.length > 0 && selecionados.length === elementos.length);
    // Cadastrados paginados de 5 em 5, na lista da etapa aberta (§6).
    let pagina = $state(1);
    let paginas = $derived(totalPaginas(entidade === 'unidade' ? unidades
        : entidade === 'ementa' ? ementas : elementos));
    let paginaMostrada = $derived(Math.min(pagina, paginas));
    let unidadesPagina = $derived(paginar(unidades, pagina));
    let ementasPagina = $derived(paginar(ementas, pagina));
    let elementosPagina = $derived(paginar(elementos, pagina));
    let etapaAnterior = '';
    $effect(() => {
        // Trocar de etapa começa na primeira página daquela lista.
        if (etapaAnterior === entidade) return;
        etapaAnterior = entidade;
        pagina = 1;
    });

    const TITULO_EXCLUSAO: Record<EntidadeUnidade, string> = {
        unidade: 'Excluir unidade didática',
        ementa: 'Excluir ementa',
        elemento: 'Excluir conteúdo curricular',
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
            // A seleção não sobrevive à recarga: os ids podem já não existir.
            selecionados = [];
        } else {
            aoErro(r.error);
        }
    }

    /** Marca/desmarca um conteúdo curricular da lista. */
    function alternarSelecionado(id: number, marcado: boolean): void {
        if (marcado) {
            if (!selecionados.includes(id)) {
                selecionados = [...selecionados, id];
            }
            return;
        }
        selecionados = selecionados.filter((item) => item !== id);
    }

    /** Marca/desmarca todos os conteúdos curriculares visíveis. */
    function alternarTodos(marcado: boolean): void {
        selecionados = marcado ? elementos.map((elemento) => elemento.id) : [];
    }

    /**
     * Exclui os conteúdos curriculares selecionados.
     *
     * A gravação é uma só no servidor (lote em uma transação, uma linha de
     * auditoria) e a lista recarrega, como na exclusão de todos.
     */
    async function excluirSelecionados(): Promise<void> {
        confirmarExclusaoSelecionados = false;
        excluindoSelecionados = true;
        const r = await operationApi<{ excluidos: number }>(
            config.apiUrl, config.sesskey, 'unidade_excluir_elementos', { ids: selecionados },
        );
        excluindoSelecionados = false;
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        aoSucesso(`${r.excluidos} conteúdo(s) curricular(es) excluído(s).`);
        await carregar();
    }

    /**
     * Exclui todos os conteúdos curriculares cadastrados.
     *
     * A gravação é uma só no servidor (lote em uma transação, uma linha de auditoria)
     * e a lista recarrega para mostrar o estado vazio.
     */
    async function excluirTodos(): Promise<void> {
        confirmarExclusaoMassa = false;
        excluindoTodos = true;
        const r = await operationApi<{ excluidos: number }>(
            config.apiUrl, config.sesskey, 'unidade_excluir_elementos', {},
        );
        excluindoTodos = false;
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        aoSucesso(`${r.excluidos} conteúdo(s) curricular(es) excluído(s).`);
        await carregar();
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
            elemento: 'Conteúdo curricular excluído.',
        };
        aoSucesso(mensagens[alvo.entidade]);
        await carregar();
    }

    $effect(() => {
        void versao;
        untrack(carregar);
    });
</script>

<style>
    /* Ações de exclusão em massa dos conteúdos curriculares, abaixo do botão de
       exportação (que fica sozinho no topo, como nas demais listas do plugin). */
    .gs-lista-acoes {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.6rem;
        margin-bottom: 0.75rem;
    }
</style>

<div aria-busy={carregando}>
    <BotaoExportar {config} entidade={entidade} arquivo={ARQUIVO_CSV[entidade]} {aoErro} />
    {#if entidade !== 'elemento'}
        <!-- O conteúdo curricular tem a exclusão em lote própria (seleção por ementa). -->
        <SelecaoLote {config} {entidade} itens={entidade === 'unidade' ? unidadesPagina : ementasPagina}
            bind:selecionados={selecionadosLote} {aoErro} {aoSucesso} />
    {/if}
    {#if entidade === 'elemento' && config.podeGerir === true && elementos.length > 0}
        <div class="gs-lista-acoes">
            <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-sm"
                onclick={() => (confirmarExclusaoSelecionados = true)}
                disabled={selecionados.length === 0 || excluindoSelecionados}>
                Excluir selecionados{selecionados.length > 0 ? ` (${selecionados.length})` : ''}
            </button>
            <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-sm"
                onclick={() => (confirmarExclusaoMassa = true)} disabled={excluindoTodos || excluindoSelecionados}>
                Excluir todos os conteúdos curriculares
            </button>
        </div>
    {/if}

    <DialogoConfirmacao
        aberto={confirmarExclusaoSelecionados}
        titulo="Excluir conteúdos curriculares selecionados"
        mensagem={`Excluir os ${selecionados.length} conteúdo(s) curricular(es) selecionados? As ementas e as unidades didáticas são mantidas e as relações com as questões dos itens avaliativos também são removidas. A ação será registrada no histórico de auditoria.`}
        textoConfirmar="Excluir selecionados"
        aoConfirmar={() => void excluirSelecionados()}
        aoCancelar={() => (confirmarExclusaoSelecionados = false)}
    />

    <DialogoConfirmacao
        aberto={confirmarExclusaoMassa}
        titulo="Excluir todos os conteúdos curriculares"
        mensagem={`Excluir os ${elementos.length} conteúdo(s) curricular(es) cadastrados? As ementas e as unidades didáticas são mantidas e as relações com as questões dos itens avaliativos também são removidas. A ação será registrada no histórico de auditoria.`}
        textoConfirmar="Excluir todos"
        aoConfirmar={() => void excluirTodos()}
        aoCancelar={() => (confirmarExclusaoMassa = false)}
    />

    {#if carregando}
        <p class="sys-muted" role="status">Carregando…</p>
    {:else if entidade === 'unidade'}
        {#if unidades.length === 0}
            <p class="sys-vazio">Nenhuma unidade didática cadastrada.</p>
        {:else}
            <div class="overflow-x-auto">
                <table class="sys-tabela" aria-label="Cadastrados: Unidade didática">
                    <thead>
                        <tr>
                            <th scope="col"><span class="sr-only">Seleção</span></th>
                            <th scope="col">ID</th>
                            <th scope="col">Título</th>
                            <th scope="col">Sigla</th>
                            <th scope="col">Tipo</th>
                            <th scope="col"><span class="sys-muted">Ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        {#each unidadesPagina as unidade (unidade.id)}
                            <tr>
                                <td><SelecaoCaixa id={unidade.id} rotulo={unidade.title} bind:selecionados={selecionadosLote} /></td>
                                <td>{unidade.id}</td>
                                <td>{unidade.title}</td>
                                <td>{unidade.sigla || SEM_DATA}</td>
                                <td>{unidade.tiponome || SEM_DATA}</td>
                                <td class="gs-acoes">
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                        onclick={() => aoEditar(unidade)}>
                                        Editar<span class="sr-only"> {unidade.title}</span>
                                    </button>
                                    {#if config.podeGerir === true}
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                        onclick={(e) => aoDetalhar(unidade, e.currentTarget as HTMLElement)}>
                                        Detalhes<span class="sr-only"> {unidade.title}</span>
                                    </button>
                                    {/if}
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-xs"
                                        onclick={() => (paraExcluir = unidade)}>
                                        Excluir<span class="sr-only"> {unidade.title}</span>
                                    </button>
                                </td>
                            </tr>
                        {/each}
                    </tbody>
                </table>
            </div>
            <Paginacao pagina={paginaMostrada} paginas={paginas} rotulo="unidades didáticas"
                aoMudar={(nova) => (pagina = nova)} />
        {/if}
    {:else if entidade === 'ementa'}
        {#if ementas.length === 0}
            <p class="sys-vazio">Nenhuma ementa cadastrada.</p>
        {:else}
            <div class="overflow-x-auto">
                <table class="sys-tabela" aria-label="Cadastrados: Ementa">
                    <thead>
                        <tr>
                            <th scope="col"><span class="sr-only">Seleção</span></th>
                            <th scope="col">ID</th>
                            <th scope="col">Título</th>
                            <th scope="col">Unidades didáticas</th>
                            <th scope="col">Conteúdos curriculares</th>
                            <th scope="col"><span class="sys-muted">Ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        {#each ementasPagina as ementa (ementa.id)}
                            <tr>
                                <td><SelecaoCaixa id={ementa.id} rotulo={ementa.title} bind:selecionados={selecionadosLote} /></td>
                                <td>{ementa.id}</td>
                                <td>{ementa.title}</td>
                                <td>{ementa.unidades.length > 0 ? ementa.unidades.join(', ') : SEM_DATA}</td>
                                <td>{ementa.elementos.length > 0 ? ementa.elementos.join(', ') : SEM_DATA}</td>
                                <td class="gs-acoes">
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                        onclick={() => aoEditar(ementa)}>
                                        Editar<span class="sr-only"> {ementa.title}</span>
                                    </button>
                                    {#if config.podeGerir === true}
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                        onclick={(e) => aoDetalhar(ementa, e.currentTarget as HTMLElement)}>
                                        Detalhes<span class="sr-only"> {ementa.title}</span>
                                    </button>
                                    {/if}
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-xs"
                                        onclick={() => (paraExcluir = ementa)}>
                                        Excluir<span class="sr-only"> {ementa.title}</span>
                                    </button>
                                </td>
                            </tr>
                        {/each}
                    </tbody>
                </table>
            </div>
            <Paginacao pagina={paginaMostrada} paginas={paginas} rotulo="ementas"
                aoMudar={(nova) => (pagina = nova)} />
        {/if}
    {:else}
        {#if elementos.length === 0}
            <p class="sys-vazio">Nenhum conteúdo curricular cadastrado.</p>
        {:else}
            <div class="overflow-x-auto">
                <table class="sys-tabela" aria-label="Cadastrados: Conteúdo curricular">
                    <thead>
                        <tr>
                            {#if config.podeGerir === true}
                                <th scope="col">
                                    <input type="checkbox" class="sys-caixa-selecao" checked={todosSelecionados}
                                        aria-label="Selecionar todos os conteúdos curriculares"
                                        onchange={(evento) => alternarTodos((evento.currentTarget as HTMLInputElement).checked)} />
                                </th>
                            {/if}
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
                        {#each elementosPagina as elemento (elemento.id)}
                            <tr>
                                {#if config.podeGerir === true}
                                    <td>
                                        <input type="checkbox" class="sys-caixa-selecao"
                                            checked={selecionados.includes(elemento.id)}
                                            aria-label={`Selecionar ${elemento.title}`}
                                            onchange={(evento) => alternarSelecionado(elemento.id, (evento.currentTarget as HTMLInputElement).checked)} />
                                    </td>
                                {/if}
                                <td>{elemento.id}</td>
                                <td>{elemento.title}</td>
                                <td>{elemento.ementas.length > 0 ? elemento.ementas.join(', ') : SEM_DATA}</td>
                                <td>{natureza(elemento)}</td>
                                <td>{elemento.competencias.length > 0 ? elemento.competencias.join(', ') : SEM_DATA}</td>
                                <td>{elemento.tiposconteudo.length > 0 ? elemento.tiposconteudo.join(', ') : SEM_DATA}</td>
                                <td class="gs-acoes">
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                        onclick={() => aoEditar(elemento)}>
                                        Editar<span class="sr-only"> {elemento.title}</span>
                                    </button>
                                    {#if config.podeGerir === true}
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                        onclick={(e) => aoDetalhar(elemento, e.currentTarget as HTMLElement)}>
                                        Detalhes<span class="sr-only"> {elemento.title}</span>
                                    </button>
                                    {/if}
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-xs"
                                        onclick={() => (paraExcluir = elemento)}>
                                        Excluir<span class="sr-only"> {elemento.title}</span>
                                    </button>
                                </td>
                            </tr>
                        {/each}
                    </tbody>
                </table>
            </div>
            <Paginacao pagina={paginaMostrada} paginas={paginas} rotulo="conteúdos curriculares"
                aoMudar={(nova) => (pagina = nova)} />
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
