<script lang="ts">
    import { Table, TableBodyRow } from 'flowbite-svelte';
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import { SEM_DATA } from '../lib/datas';
    import { textoArquivado } from '../lib/arquivado';
    import BotaoExportar from '../lib/BotaoExportar.svelte';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import SelecaoLote from '../lib/SelecaoLote.svelte';
    import SelecaoCaixa from '../lib/SelecaoCaixa.svelte';
    import Paginacao from '../lib/Paginacao.svelte';
    import FiltroColuna from '../lib/FiltroColuna.svelte';
    import { casaFiltro } from '../lib/filtros';
    import { paginaEfetiva, paginar, totalPaginas } from '../lib/paginar';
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
    // Seleção da lista de conteúdos curriculares, para excluir só os marcados.
    let selecionados = $state<number[]>([]);
    let confirmarExclusaoSelecionados = $state(false);
    let excluindoSelecionados = $state(false);
    // Exclusão da unidade didática com as ementas e os conteúdos curriculares
    // que são só dela (a mesma regra de `unidades::excluir_com_conteudo()`).
    let cascataAlvo = $state<UnidadeCurricular | null>(null);
    let excluindoCascata = $state(false);
    let planoCascata = $derived.by(() => {
        if (!cascataAlvo) return { ementas: 0, conteudos: 0, ementasmantidas: 0, conteudosmantidos: 0 };
        const id = cascataAlvo.id;
        const daUnidade = ementas.filter((e) => (e.unidadecurricularids ?? []).map(Number).includes(id));
        const saem = new Set(daUnidade.filter((e) => e.unidadecurricularids.length === 1).map((e) => e.id));
        let conteudos = 0;
        let conteudosmantidos = 0;
        for (const elemento of elementos) {
            const ids = (elemento.ementaids ?? []).map(Number);
            if (!ids.some((x) => saem.has(x))) continue;
            if (ids.every((x) => saem.has(x))) conteudos++;
            else conteudosmantidos++;
        }
        return { ementas: saem.size, conteudos, ementasmantidas: daUnidade.length - saem.size, conteudosmantidos };
    });
    let mensagemCascata = $derived(cascataAlvo
        ? `Excluir a unidade didática "${cascataAlvo.title}" com ${planoCascata.ementas} ementa(s) e `
            + `${planoCascata.conteudos} conteúdo(s) curricular(es)?`
            + (planoCascata.ementasmantidas || planoCascata.conteudosmantidos
                ? ` Ficam ${planoCascata.ementasmantidas} ementa(s) e ${planoCascata.conteudosmantidos} conteúdo(s) `
                    + 'compartilhados com outras unidades ou ementas: eles só perdem a ligação com o que sai.'
                : '')
            + ' Os vínculos de currículo da unidade e as relações com os itens avaliativos e a gestão de conteúdo'
            + ' também são removidos. A ação será registrada no histórico de auditoria e não pode ser desfeita.'
        : '');

    /** Exclui a unidade com as ementas e os conteúdos curriculares dela, depois da confirmação. */
    async function excluirCascata(): Promise<void> {
        const alvo = cascataAlvo;
        cascataAlvo = null;
        if (!alvo) return;
        excluindoCascata = true;
        const r = await operationApi<{ ementas: number; conteudos: number }>(
            config.apiUrl, config.sesskey, 'unidade_excluir_cascata', { id: alvo.id });
        excluindoCascata = false;
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        aoSucesso(`Unidade didática excluída com ${r.ementas} ementa(s) e ${r.conteudos} conteúdo(s) curricular(es).`);
        await carregar();
    }
    // Filtros por coluna da lista de cada etapa.
    let filtroUnidade = $state({ arquivado: '', id: '', titulo: '', descricao: '', sigla: '', tipo: '' });
    let filtroEmenta = $state({ arquivado: '', id: '', titulo: '', unidades: '', conteudos: '' });
    let filtroElemento = $state({ arquivado: '', id: '', titulo: '', ementas: '', natureza: '', contextos: '', tipos: '' });
    let unidadesFiltradas = $derived(unidades.filter((unidade) =>
        casaFiltro(String(unidade.id), filtroUnidade.id)
        && casaFiltro(textoArquivado(unidade.arquivado), filtroUnidade.arquivado)
        && casaFiltro(unidade.title, filtroUnidade.titulo)
        && casaFiltro(unidade.description ?? '', filtroUnidade.descricao)
        && casaFiltro(unidade.sigla ?? '', filtroUnidade.sigla)
        && casaFiltro(unidade.tiponome ?? '', filtroUnidade.tipo)));
    let ementasFiltradas = $derived(ementas.filter((ementa) =>
        casaFiltro(String(ementa.id), filtroEmenta.id)
        && casaFiltro(textoArquivado(ementa.arquivado), filtroEmenta.arquivado)
        && casaFiltro(ementa.title, filtroEmenta.titulo)
        && casaFiltro(ementa.unidades.join(', '), filtroEmenta.unidades)
        && casaFiltro(ementa.elementos.join(', '), filtroEmenta.conteudos)));
    let elementosFiltrados = $derived(elementos.filter((elemento) =>
        casaFiltro(String(elemento.id), filtroElemento.id)
        && casaFiltro(textoArquivado(elemento.arquivado), filtroElemento.arquivado)
        && casaFiltro(elemento.title, filtroElemento.titulo)
        && casaFiltro(elemento.ementas.join(', '), filtroElemento.ementas)
        && casaFiltro(natureza(elemento), filtroElemento.natureza)
        && casaFiltro((elemento.contextos ?? []).join(', '), filtroElemento.contextos)
        && casaFiltro(elemento.tiposconteudo.join(', '), filtroElemento.tipos)));
    // Cadastrados paginados de 5 em 5, na lista da etapa aberta (§6).
    let pagina = $state(1);
    let paginasUnidades = $derived(totalPaginas(unidadesFiltradas));
    let paginasEmentas = $derived(totalPaginas(ementasFiltradas));
    let paginasElementos = $derived(totalPaginas(elementosFiltrados));
    let unidadesPagina = $derived(paginar(unidadesFiltradas, pagina));
    let ementasPagina = $derived(paginar(ementasFiltradas, pagina));
    let elementosPagina = $derived(paginar(elementosFiltrados, pagina));
    // “Selecionar todas” marca a página visível, como nas demais listas (§6).
    let todosSelecionados = $derived(
        elementosPagina.length > 0
            && elementosPagina.every((elemento) => selecionados.includes(elemento.id)),
    );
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

    /** Marca/desmarca os conteúdos curriculares da página visível. */
    function alternarTodos(marcado: boolean): void {
        selecionados = marcado ? elementosPagina.map((elemento) => elemento.id) : [];
    }

    /**
     * Exclui os conteúdos curriculares selecionados.
     *
     * A gravação é uma só no servidor (lote em uma transação, uma linha de
     * auditoria) e a lista recarrega, como na exclusão de todos.
     */
    async function excluirSelecionados(): Promise<void> {
        confirmarExclusaoSelecionados = false;
        const ids = [...selecionados];
        // Sem ids a ação exclui todos: o botão só aparece com seleção, mas a
        // guarda evita que um estado vazio apague o lote inteiro.
        if (ids.length === 0) return;
        excluindoSelecionados = true;
        const r = await operationApi<{ excluidos: number }>(
            config.apiUrl, config.sesskey, 'unidade_excluir_elementos', { ids },
        );
        excluindoSelecionados = false;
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
    /* Mesma barra de seleção em lote das demais listas do plugin. */
    .gs-selecao-lote {
        align-items: center;
        gap: 0.6rem;
        margin: 0.6rem 0;
    }

    .gs-selecao-todas {
        display: flex;
        align-items: center;
        gap: 0.4rem;
        font-size: 0.9rem;
        cursor: pointer;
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
        <div class="gs-barra gs-selecao-lote" role="group"
            aria-label="Seleção de conteúdos curriculares">
            <label class="gs-selecao-todas">
                <input type="checkbox" checked={todosSelecionados}
                    onchange={(evento) => alternarTodos((evento.currentTarget as HTMLInputElement).checked)} />
                Selecionar todas
            </label>
            {#if selecionados.length > 0}
                <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-xs"
                    onclick={() => (confirmarExclusaoSelecionados = true)} disabled={excluindoSelecionados}>
                    Excluir selecionados ({selecionados.length})
                </button>
            {/if}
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

    {#if carregando}
        <p class="sys-muted" role="status">Carregando…</p>
    {:else if entidade === 'unidade'}
        {#if unidades.length === 0}
            <p class="sys-vazio">Nenhuma unidade didática cadastrada.</p>
        {:else}
            <div class="gs-lista-tabela">
                <Table hoverable={true} striped={true} border={false}
                    class="sys-tabela gs-cadastrados-tabela" aria-label="Cadastrados: Unidade didática">
                    <thead>
                        <tr>
                            <th scope="col"><span class="sr-only">Seleção</span></th>
                            <th scope="col">ID</th>
                            <th scope="col">Título</th>
                            <th scope="col">Descrição</th>
                            <th scope="col">Sigla</th>
                            <th scope="col">Tipo</th>
                            <th scope="col">Arquivado</th>
                            <th scope="col"><span class="sys-muted">Ações</span></th>
                        </tr>
                        <tr class="gs-filtros">
                            <th scope="col"><span class="sr-only">Filtros</span></th>
                            <FiltroColuna rotulo="ID" bind:valor={filtroUnidade.id} />
                            <FiltroColuna rotulo="Título" bind:valor={filtroUnidade.titulo} />
                            <FiltroColuna rotulo="Descrição" bind:valor={filtroUnidade.descricao} />
                            <FiltroColuna rotulo="Sigla" bind:valor={filtroUnidade.sigla} />
                            <FiltroColuna rotulo="Tipo" bind:valor={filtroUnidade.tipo} />
                            <FiltroColuna rotulo="Arquivado" bind:valor={filtroUnidade.arquivado} />
                            <th scope="col"><span class="sr-only">Sem filtro em ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        {#if unidadesPagina.length === 0}
                            <tr>
                                <td colspan="8" class="sys-muted gs-filtro-vazio">
                                    Nenhuma unidade didática encontrada com os filtros.
                                </td>
                            </tr>
                        {/if}
                        {#each unidadesPagina as unidade (unidade.id)}
                            <TableBodyRow>
                                <td><SelecaoCaixa id={unidade.id} rotulo={unidade.title} bind:selecionados={selecionadosLote} /></td>
                                <td><code title="Use Nome#id no CSV para desambiguar">{unidade.id}</code></td>
                                <td>{unidade.title}</td>
                                <td>{unidade.description || SEM_DATA}</td>
                                <td>{unidade.sigla || SEM_DATA}</td>
                                <td>{unidade.tiponome || SEM_DATA}</td>
                                <td>{textoArquivado(unidade.arquivado)}</td>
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
                                    {#if config.podeGerir === true}
                                        <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-xs"
                                            disabled={excluindoCascata} onclick={() => (cascataAlvo = unidade)}>
                                            Excluir com ementas e conteúdos<span class="sr-only"> de {unidade.title}</span>
                                        </button>
                                    {/if}
                                </td>
                            </TableBodyRow>
                        {/each}
                    </tbody>
                </Table>
            </div>
            <Paginacao pagina={paginaEfetiva(pagina, paginasUnidades)} paginas={paginasUnidades}
                rotulo="unidades didáticas" aoMudar={(nova) => (pagina = nova)} />
        {/if}
    {:else if entidade === 'ementa'}
        {#if ementas.length === 0}
            <p class="sys-vazio">Nenhuma ementa cadastrada.</p>
        {:else}
            <div class="gs-lista-tabela">
                <Table hoverable={true} striped={true} border={false}
                    class="sys-tabela gs-cadastrados-tabela" aria-label="Cadastrados: Ementa">
                    <thead>
                        <tr>
                            <th scope="col"><span class="sr-only">Seleção</span></th>
                            <th scope="col">ID</th>
                            <th scope="col">Título</th>
                            <th scope="col">Unidades didáticas</th>
                            <th scope="col">Conteúdos curriculares</th>
                            <th scope="col">Arquivado</th>
                            <th scope="col"><span class="sys-muted">Ações</span></th>
                        </tr>
                        <tr class="gs-filtros">
                            <th scope="col"><span class="sr-only">Filtros</span></th>
                            <FiltroColuna rotulo="ID" bind:valor={filtroEmenta.id} />
                            <FiltroColuna rotulo="Título" bind:valor={filtroEmenta.titulo} />
                            <FiltroColuna rotulo="Unidades didáticas" bind:valor={filtroEmenta.unidades} />
                            <FiltroColuna rotulo="Conteúdos curriculares" bind:valor={filtroEmenta.conteudos} />
                            <FiltroColuna rotulo="Arquivado" bind:valor={filtroEmenta.arquivado} />
                            <th scope="col"><span class="sr-only">Sem filtro em ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        {#if ementasPagina.length === 0}
                            <tr>
                                <td colspan="7" class="sys-muted gs-filtro-vazio">
                                    Nenhuma ementa encontrada com os filtros.
                                </td>
                            </tr>
                        {/if}
                        {#each ementasPagina as ementa (ementa.id)}
                            <TableBodyRow>
                                <td><SelecaoCaixa id={ementa.id} rotulo={ementa.title} bind:selecionados={selecionadosLote} /></td>
                                <td><code title="Use Nome#id no CSV para desambiguar">{ementa.id}</code></td>
                                <td>{ementa.title}</td>
                                <td>{ementa.unidades.length > 0 ? ementa.unidades.join(', ') : SEM_DATA}</td>
                                <td>{ementa.elementos.length > 0 ? ementa.elementos.join(', ') : SEM_DATA}</td>
                                <td>{textoArquivado(ementa.arquivado)}</td>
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
                            </TableBodyRow>
                        {/each}
                    </tbody>
                </Table>
            </div>
            <Paginacao pagina={paginaEfetiva(pagina, paginasEmentas)} paginas={paginasEmentas}
                rotulo="ementas" aoMudar={(nova) => (pagina = nova)} />
        {/if}
    {:else}
        {#if elementos.length === 0}
            <p class="sys-vazio">Nenhum conteúdo curricular cadastrado.</p>
        {:else}
            <div class="gs-lista-tabela">
                <Table hoverable={true} striped={true} border={false}
                    class="sys-tabela gs-cadastrados-tabela" aria-label="Cadastrados: Conteúdo curricular">
                    <thead>
                        <tr>
                            {#if config.podeGerir === true}
                                <th scope="col"><span class="sr-only">Seleção</span></th>
                            {/if}
                            <th scope="col">ID</th>
                            <th scope="col">Título</th>
                            <th scope="col">Ementas</th>
                            <th scope="col">Te/Pr</th>
                            <th scope="col">Contextos ocupacionais</th>
                            <th scope="col">Tipos de conteúdo</th>
                            <th scope="col">Arquivado</th>
                            <th scope="col"><span class="sys-muted">Ações</span></th>
                        </tr>
                        <tr class="gs-filtros">
                            {#if config.podeGerir === true}
                                <th scope="col"><span class="sr-only">Filtros</span></th>
                            {/if}
                            <FiltroColuna rotulo="ID" bind:valor={filtroElemento.id} />
                            <FiltroColuna rotulo="Título" bind:valor={filtroElemento.titulo} />
                            <FiltroColuna rotulo="Ementas" bind:valor={filtroElemento.ementas} />
                            <FiltroColuna rotulo="Te/Pr" bind:valor={filtroElemento.natureza} />
                            <FiltroColuna rotulo="Contextos ocupacionais" bind:valor={filtroElemento.contextos} />
                            <FiltroColuna rotulo="Tipos de conteúdo" bind:valor={filtroElemento.tipos} />
                            <FiltroColuna rotulo="Arquivado" bind:valor={filtroElemento.arquivado} />
                            <th scope="col"><span class="sr-only">Sem filtro em ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        {#if elementosPagina.length === 0}
                            <tr>
                                <td colspan={config.podeGerir === true ? 8 : 7} class="sys-muted gs-filtro-vazio">
                                    Nenhum conteúdo curricular encontrado com os filtros.
                                </td>
                            </tr>
                        {/if}
                        {#each elementosPagina as elemento (elemento.id)}
                            <TableBodyRow>
                                {#if config.podeGerir === true}
                                    <td>
                                        <SelecaoCaixa id={elemento.id} rotulo={elemento.title}
                                            bind:selecionados={selecionados} />
                                    </td>
                                {/if}
                                <td><code title="Use Nome#id no CSV para desambiguar">{elemento.id}</code></td>
                                <td>{elemento.title}</td>
                                <td>{elemento.ementas.length > 0 ? elemento.ementas.join(', ') : SEM_DATA}</td>
                                <td>{natureza(elemento)}</td>
                                <td>{(elemento.contextos ?? []).length > 0 ? elemento.contextos.join(', ') : SEM_DATA}</td>
                                <td>{elemento.tiposconteudo.length > 0 ? elemento.tiposconteudo.join(', ') : SEM_DATA}</td>
                                <td>{textoArquivado(elemento.arquivado)}</td>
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
                            </TableBodyRow>
                        {/each}
                    </tbody>
                </Table>
            </div>
            <Paginacao pagina={paginaEfetiva(pagina, paginasElementos)} paginas={paginasElementos}
                rotulo="conteúdos curriculares" aoMudar={(nova) => (pagina = nova)} />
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

<DialogoConfirmacao
    aberto={cascataAlvo !== null}
    titulo="Excluir unidade didática, ementas e conteúdos"
    mensagem={mensagemCascata}
    textoConfirmar="Excluir tudo"
    aoConfirmar={excluirCascata}
    aoCancelar={() => (cascataAlvo = null)}
/>
