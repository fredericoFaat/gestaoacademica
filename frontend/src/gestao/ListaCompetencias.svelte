<script lang="ts">
    import { Table, TableBodyRow } from 'flowbite-svelte';
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import { SEM_DATA } from '../lib/datas';
    import type { ConfigApp } from '../lib/mount';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import BotaoExportar from '../lib/BotaoExportar.svelte';
    import SelecaoLote from '../lib/SelecaoLote.svelte';
    import SelecaoCaixa from '../lib/SelecaoCaixa.svelte';
    import Paginacao from '../lib/Paginacao.svelte';
    import FiltroColuna from '../lib/FiltroColuna.svelte';
    import { casaFiltro } from '../lib/filtros';
    import { paginar, totalPaginas } from '../lib/paginar';
    import type {
        Competencia,
        EntidadeCompetencia,
        EntidadeCsv,
        FuncaoCognitiva,
        Perfil,
        RegistroCompetencia,
    } from '../lib/types';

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
        entidade: EntidadeCompetencia;
        versao?: number;
        aoEditar: (registro: RegistroCompetencia) => void;
        aoErro: (mensagem: string) => void;
        aoSucesso: (mensagem: string) => void;
        aoDetalhar: (registro: RegistroCompetencia, gatilho: HTMLElement) => void;
    } = $props();

    // As etapas têm o mesmo nome da entidade CSV.
    const CSV: Record<EntidadeCompetencia, EntidadeCsv> = {
        competencia: 'competencia',
        perfil: 'perfil',
        funcao_cognitiva: 'funcao_cognitiva',
    };

    let competencias = $state<Competencia[]>([]);
    let perfis = $state<Perfil[]>([]);
    let funcoescognitivas = $state<FuncaoCognitiva[]>([]);
    let carregando = $state(true);
    let paraExcluir = $state<RegistroCompetencia | null>(null);
    // Seleção em lote (§16): a etapa ativa escolhe a entidade e a lista.
    let selecionados = $state<number[]>([]);
    // Filtros por coluna: valem para a lista da etapa aberta e alimentam também
    // a seleção em lote. Trocar de etapa zera os campos.
    let filtroId = $state('');
    let filtroTitulo = $state('');
    let filtroDescricao = $state('');
    let filtroSigla = $state('');
    let filtroCompetencias = $state('');
    let filtroModalidades = $state('');
    let perfisFiltrados = $derived(perfis.filter((perfil) => casaFiltro(String(perfil.id), filtroId)
        && casaFiltro(perfil.title, filtroTitulo)
        && casaFiltro(perfil.description ?? '', filtroDescricao)
        && casaFiltro(perfil.competencias.join(', '), filtroCompetencias)));
    let funcoesFiltradas = $derived(funcoescognitivas.filter((funcao) => casaFiltro(String(funcao.id), filtroId)
        && casaFiltro(funcao.title, filtroTitulo)
        && casaFiltro(funcao.description ?? '', filtroDescricao)
        && casaFiltro(funcao.sigla ?? '', filtroSigla)));
    let competenciasFiltradas = $derived(competencias.filter((competencia) => casaFiltro(String(competencia.id), filtroId)
        && casaFiltro(competencia.title, filtroTitulo)
        && casaFiltro(competencia.description ?? '', filtroDescricao)
        && casaFiltro((competencia.modalidades ?? []).join(', '), filtroModalidades)));
    let itensLote = $derived(entidade === 'perfil' ? perfisFiltrados
        : entidade === 'funcao_cognitiva' ? funcoesFiltradas : competenciasFiltradas);
    let geracao = 0;
    // Cadastrados paginados de 5 em 5, na lista da etapa aberta (§6).
    let pagina = $state(1);
    let paginas = $derived(Math.max(1, totalPaginas(itensLote)));
    let paginaMostrada = $derived(Math.min(pagina, paginas));
    // O tipo explícito é a união das etapas: sem ele o TS fixa a primeira lista.
    let itensLotePagina = $derived(paginar<RegistroCompetencia>(itensLote, pagina));
    let perfisPagina = $derived(paginar(perfisFiltrados, pagina));
    let funcoesPagina = $derived(paginar(funcoesFiltradas, pagina));
    let competenciasPagina = $derived(paginar(competenciasFiltradas, pagina));

    /** Zera os filtros da etapa aberta. */
    function limparFiltros(): void {
        filtroId = '';
        filtroTitulo = '';
        filtroDescricao = '';
        filtroSigla = '';
        filtroCompetencias = '';
        filtroModalidades = '';
    }

    // A seleção é da lista visível: trocar de etapa limpa a marcação, porque os ids
    // marcados são de outra tabela.
    let etapaAnterior = '';

    $effect(() => {
        if (etapaAnterior === entidade) return;
        etapaAnterior = entidade;
        selecionados = [];
        limparFiltros();
        // Trocar de etapa começa na primeira página daquela lista.
        pagina = 1;
    });

    /** Carrega as listas; a etapa ativa escolhe qual tabela aparece. */
    async function carregar(): Promise<void> {
        const minha = ++geracao;
        carregando = true;
        const r = await operationApi<{
            competencias: Competencia[];
            perfis: Perfil[];
            funcoescognitivas: FuncaoCognitiva[];
        }>(config.apiUrl, config.sesskey, 'competencia_listar');
        if (minha !== geracao) return;
        carregando = false;
        if (r.ok) {
            competencias = r.competencias;
            perfis = r.perfis;
            funcoescognitivas = r.funcoescognitivas;
        } else {
            aoErro(r.error);
        }
    }

    /** Exclui o registro depois da confirmação. */
    async function excluir(): Promise<void> {
        const alvo = paraExcluir;
        paraExcluir = null;
        if (!alvo) return;
        const acao = alvo.entidade === 'perfil' ? 'perfil_excluir' : 'competencia_excluir';
        const r = await operationApi(config.apiUrl, config.sesskey, acao, {
            entidade: alvo.entidade,
            id: alvo.id,
        });
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        aoSucesso(alvo.entidade === 'perfil' ? 'Perfil excluído.'
            : alvo.entidade === 'funcao_cognitiva' ? 'Função cognitiva excluída.'
                : 'Competência excluída.');
        await carregar();
    }

    $effect(() => {
        void versao;
        untrack(carregar);
    });
</script>

<div aria-busy={carregando}>
    <BotaoExportar {config} entidade={CSV[entidade]} {aoErro} />
    <SelecaoLote {config} {entidade} itens={itensLotePagina} bind:selecionados {aoErro} {aoSucesso} />
    {#if carregando}
        <p class="sys-muted" role="status">Carregando…</p>
    {:else if entidade === 'perfil'}
        {#if perfis.length === 0}
            <p class="sys-vazio">Nenhum perfil por competências cadastrado.</p>
        {:else}
            <div class="gs-lista-tabela">
                <Table hoverable={true} striped={true} border={false}
                    class="sys-tabela gs-cadastrados-tabela" aria-label="Cadastrados: Perfil por competências">
                    <thead>
                        <tr>
                            <th scope="col"><span class="sr-only">Seleção</span></th>
                            <th scope="col">ID</th>
                            <th scope="col">Título</th>
                            <th scope="col">Descrição</th>
                            <th scope="col">Competências</th>
                            <th scope="col"><span class="sys-muted">Ações</span></th>
                        </tr>
                    <tr class="gs-filtros">
                        <th scope="col"><span class="sr-only">Filtros</span></th>
                        <FiltroColuna rotulo="ID" bind:valor={filtroId} />
                        <FiltroColuna rotulo="Título" bind:valor={filtroTitulo} />
                        <FiltroColuna rotulo="Descrição" bind:valor={filtroDescricao} />
                        <FiltroColuna rotulo="Competências" bind:valor={filtroCompetencias} />
                        <th scope="col"><span class="sr-only">Sem filtro em ações</span></th>
                    </tr>
                    </thead>
                    <tbody>
                        {#if perfisPagina.length === 0}
                        <tr>
                            <td colspan="6" class="sys-muted gs-filtro-vazio">
                                Nenhum registro encontrado com os filtros.
                            </td>
                        </tr>
                        {/if}
                        {#each perfisPagina as perfil (perfil.id)}
                            <TableBodyRow>
                                <td><SelecaoCaixa id={perfil.id} rotulo={perfil.title} bind:selecionados /></td>
                                <td><code title="Use Nome#id no CSV para desambiguar">{perfil.id}</code></td>
                                <td>{perfil.title}</td>
                                <td>{perfil.description || SEM_DATA}</td>
                                <td>{perfil.competencias.length > 0 ? perfil.competencias.join(', ') : SEM_DATA}</td>
                                <td class="gs-acoes">
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                        onclick={() => aoEditar(perfil)}>
                                        Editar<span class="sr-only"> {perfil.name}</span>
                                    </button>
                                    {#if config.podeGerir === true}
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                        onclick={(e) => aoDetalhar(perfil, e.currentTarget as HTMLElement)}>
                                        Detalhes<span class="sr-only"> {perfil.name}</span>
                                    </button>
                                    {/if}
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-xs"
                                        onclick={() => (paraExcluir = perfil)}>
                                        Excluir<span class="sr-only"> {perfil.name}</span>
                                    </button>
                                </td>
                            </TableBodyRow>
                        {/each}
                    </tbody>
                </Table>
            </div>
            <Paginacao pagina={paginaMostrada} paginas={paginas} rotulo="perfis por competências"
                aoMudar={(nova) => (pagina = nova)} />
        {/if}
    {:else if entidade === 'funcao_cognitiva'}
        {#if funcoescognitivas.length === 0}
            <p class="sys-vazio">Nenhuma função cognitiva cadastrada.</p>
        {:else}
            <div class="gs-lista-tabela">
                <Table hoverable={true} striped={true} border={false}
                    class="sys-tabela gs-cadastrados-tabela" aria-label="Cadastrados: Função cognitiva">
                    <thead>
                        <tr>
                            <th scope="col"><span class="sr-only">Seleção</span></th>
                            <th scope="col">ID</th>
                            <th scope="col">Sigla</th>
                            <th scope="col">Título</th>
                            <th scope="col">Descrição</th>
                            <th scope="col"><span class="sys-muted">Ações</span></th>
                        </tr>
                    <tr class="gs-filtros">
                        <th scope="col"><span class="sr-only">Filtros</span></th>
                        <FiltroColuna rotulo="ID" bind:valor={filtroId} />
                        <FiltroColuna rotulo="Sigla" bind:valor={filtroSigla} />
                        <FiltroColuna rotulo="Título" bind:valor={filtroTitulo} />
                        <FiltroColuna rotulo="Descrição" bind:valor={filtroDescricao} />
                        <th scope="col"><span class="sr-only">Sem filtro em ações</span></th>
                    </tr>
                    </thead>
                    <tbody>
                        {#if funcoesPagina.length === 0}
                        <tr>
                            <td colspan="6" class="sys-muted gs-filtro-vazio">
                                Nenhum registro encontrado com os filtros.
                            </td>
                        </tr>
                        {/if}
                        {#each funcoesPagina as funcao (funcao.id)}
                            <TableBodyRow>
                                <td><SelecaoCaixa id={funcao.id} rotulo={funcao.title} bind:selecionados /></td>
                                <td><code title="Use Nome#id no CSV para desambiguar">{funcao.id}</code></td>
                                <td>{funcao.sigla || SEM_DATA}</td>
                                <td>{funcao.title}</td>
                                <td>{funcao.description || SEM_DATA}</td>
                                <td class="gs-acoes">
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                        onclick={() => aoEditar(funcao)}>
                                        Editar<span class="sr-only"> {funcao.name}</span>
                                    </button>
                                    {#if config.podeGerir === true}
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                        onclick={(e) => aoDetalhar(funcao, e.currentTarget as HTMLElement)}>
                                        Detalhes<span class="sr-only"> {funcao.name}</span>
                                    </button>
                                    {/if}
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-xs"
                                        onclick={() => (paraExcluir = funcao)}>
                                        Excluir<span class="sr-only"> {funcao.name}</span>
                                    </button>
                                </td>
                            </TableBodyRow>
                        {/each}
                    </tbody>
                </Table>
            </div>
            <Paginacao pagina={paginaMostrada} paginas={paginas} rotulo="funções cognitivas"
                aoMudar={(nova) => (pagina = nova)} />
        {/if}
    {:else}
        {#if competencias.length === 0}
            <p class="sys-vazio">Nenhuma competência cadastrada.</p>
        {:else}
            <div class="gs-lista-tabela">
                <Table hoverable={true} striped={true} border={false}
                    class="sys-tabela gs-cadastrados-tabela" aria-label="Cadastrados: Competência">
                    <thead>
                        <tr>
                            <th scope="col"><span class="sr-only">Seleção</span></th>
                            <th scope="col">ID</th>
                            <th scope="col">Título</th>
                            <th scope="col">Descrição</th>
                            <th scope="col">Modalidades</th>
                            <th scope="col"><span class="sys-muted">Ações</span></th>
                        </tr>
                    <tr class="gs-filtros">
                        <th scope="col"><span class="sr-only">Filtros</span></th>
                        <FiltroColuna rotulo="ID" bind:valor={filtroId} />
                        <FiltroColuna rotulo="Título" bind:valor={filtroTitulo} />
                        <FiltroColuna rotulo="Descrição" bind:valor={filtroDescricao} />
                        <FiltroColuna rotulo="Modalidades" bind:valor={filtroModalidades} />
                        <th scope="col"><span class="sr-only">Sem filtro em ações</span></th>
                    </tr>
                    </thead>
                    <tbody>
                        {#if competenciasPagina.length === 0}
                        <tr>
                            <td colspan="6" class="sys-muted gs-filtro-vazio">
                                Nenhum registro encontrado com os filtros.
                            </td>
                        </tr>
                        {/if}
                        {#each competenciasPagina as competencia (competencia.id)}
                            <TableBodyRow>
                                <td><SelecaoCaixa id={competencia.id} rotulo={competencia.title} bind:selecionados /></td>
                                <td><code title="Use Nome#id no CSV para desambiguar">{competencia.id}</code></td>
                                <td>{competencia.title}</td>
                                <td>{competencia.description || SEM_DATA}</td>
                                <td>{(competencia.modalidades ?? []).length > 0
                                    ? (competencia.modalidades ?? []).join(', ')
                                    : SEM_DATA}</td>
                                <td class="gs-acoes">
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                        onclick={() => aoEditar(competencia)}>
                                        Editar<span class="sr-only"> {competencia.name}</span>
                                    </button>
                                    {#if config.podeGerir === true}
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                        onclick={(e) => aoDetalhar(competencia, e.currentTarget as HTMLElement)}>
                                        Detalhes<span class="sr-only"> {competencia.name}</span>
                                    </button>
                                    {/if}
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-xs"
                                        onclick={() => (paraExcluir = competencia)}>
                                        Excluir<span class="sr-only"> {competencia.name}</span>
                                    </button>
                                </td>
                            </TableBodyRow>
                        {/each}
                    </tbody>
                </Table>
            </div>
            <Paginacao pagina={paginaMostrada} paginas={paginas} rotulo="competências"
                aoMudar={(nova) => (pagina = nova)} />
        {/if}
    {/if}
</div>

<DialogoConfirmacao
    aberto={paraExcluir !== null}
    titulo={paraExcluir?.entidade === 'perfil' ? 'Excluir perfil'
        : paraExcluir?.entidade === 'funcao_cognitiva' ? 'Excluir função cognitiva'
            : 'Excluir competência'}
    mensagem={paraExcluir
        ? `Excluir "${paraExcluir.name}"? A ação será registrada no histórico de auditoria e não pode ser desfeita.`
        : ''}
    textoConfirmar="Excluir"
    aoConfirmar={excluir}
    aoCancelar={() => (paraExcluir = null)}
/>
