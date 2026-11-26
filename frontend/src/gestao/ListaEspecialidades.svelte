<script lang="ts">
    import { Table, TableBodyRow } from 'flowbite-svelte';
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import { SEM_DATA } from '../lib/datas';
    import { textoArquivado } from '../lib/arquivado';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import SelecaoLote from '../lib/SelecaoLote.svelte';
    import SelecaoCaixa from '../lib/SelecaoCaixa.svelte';
    import BotaoExportar from '../lib/BotaoExportar.svelte';
    import Paginacao from '../lib/Paginacao.svelte';
    import FiltroColuna from '../lib/FiltroColuna.svelte';
    import { casaFiltro } from '../lib/filtros';
    import { paginar, totalPaginas } from '../lib/paginar';
    import type {
        DadosDetalhe,
        EntidadeEspecialidade,
        ItemCertificacao,
        ItemEspecialidade,
        ItemQuadro,
        RegistroEspecialidade,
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
        entidade: EntidadeEspecialidade;
        versao?: number;
        aoEditar: (registro: RegistroEspecialidade) => void;
        aoErro: (mensagem: string) => void;
        aoSucesso: (mensagem: string) => void;
        aoDetalhar: (dados: DadosDetalhe, gatilho: HTMLElement) => void;
    } = $props();

    // Rótulo da etapa, usado na mensagem de exclusão e no título do diálogo.
    const rotulos: Record<EntidadeEspecialidade, string> = {
        quadro: 'Quadro',
        especialidade: 'Especialidade',
        certificacao: 'Certificação',
    };

    let quadros = $state<ItemQuadro[]>([]);
    let especialidades = $state<ItemEspecialidade[]>([]);
    let certificacoes = $state<ItemCertificacao[]>([]);
    let carregando = $state(true);
    let paraExcluir = $state<{ id: number; name: string } | null>(null);
    // Seleção em lote (§16): a etapa ativa escolhe a entidade e a lista.
    let selecionados = $state<number[]>([]);
    // Filtros por coluna: filtram a lista da etapa aberta e a paginação passa a
    // valer sobre o resultado. Trocar de etapa zera os campos.
    let filtroId = $state('');
    let filtroArquivado = $state('');
    let filtroTitulo = $state('');
    let filtroDescricao = $state('');
    let filtroSigla = $state('');
    let filtroQuadros = $state('');
    let filtroOcupacoes = $state('');
    let quadrosFiltrados = $derived(quadros.filter((quadro) => casaFiltro(String(quadro.id), filtroId)
        && casaFiltro(textoArquivado(quadro.arquivado), filtroArquivado)
        && casaFiltro(quadro.title, filtroTitulo)
        && casaFiltro(quadro.description ?? '', filtroDescricao)
        && casaFiltro(quadro.sigla ?? '', filtroSigla)));
    let especialidadesFiltradas = $derived(especialidades.filter((especialidade) => casaFiltro(String(especialidade.id), filtroId)
        && casaFiltro(textoArquivado(especialidade.arquivado), filtroArquivado)
        && casaFiltro(especialidade.title, filtroTitulo)
        && casaFiltro(especialidade.description ?? '', filtroDescricao)
        && casaFiltro(especialidade.sigla ?? '', filtroSigla)
        && casaFiltro(especialidade.quadros.join(', '), filtroQuadros)
        && casaFiltro((especialidade.ocupacoes ?? []).join(', '), filtroOcupacoes)));
    let certificacoesFiltradas = $derived(certificacoes.filter((certificacao) => casaFiltro(String(certificacao.id), filtroId)
        && casaFiltro(textoArquivado(certificacao.arquivado), filtroArquivado)
        && casaFiltro(certificacao.title, filtroTitulo)
        && casaFiltro(certificacao.description ?? '', filtroDescricao)
        && casaFiltro(certificacao.sigla ?? '', filtroSigla)));
    let itensLote = $derived(entidade === 'quadro' ? quadrosFiltrados
        : entidade === 'certificacao' ? certificacoesFiltradas : especialidadesFiltradas);
    let geracao = 0;
    // Cadastrados paginados de 5 em 5 (§6).
    let pagina = $state(1);
    let paginas = $derived(Math.max(1, totalPaginas(itensLote)));
    let paginaMostrada = $derived(Math.min(pagina, paginas));
    let itensLotePagina = $derived(
        paginar<ItemQuadro | ItemEspecialidade | ItemCertificacao>(itensLote, pagina),
    );
    let quadrosPagina = $derived(paginar(quadrosFiltrados, pagina));
    let especialidadesPagina = $derived(paginar(especialidadesFiltradas, pagina));
    let certificacoesPagina = $derived(paginar(certificacoesFiltradas, pagina));

    /** Zera os filtros da etapa aberta. */
    function limparFiltros(): void {
        filtroId = '';
        filtroArquivado = '';
        filtroTitulo = '';
        filtroDescricao = '';
        filtroSigla = '';
        filtroQuadros = '';
        filtroOcupacoes = '';
    }

    let entidadeAnterior = '';
    $effect(() => {
        // Trocar de etapa começa na primeira página daquela lista, sem os
        // filtros da anterior.
        if (entidadeAnterior === entidade) return;
        entidadeAnterior = entidade;
        limparFiltros();
        pagina = 1;
    });

    /** Carrega quadros, especialidades e certificações; a etapa ativa escolhe a lista. */
    async function carregar(): Promise<void> {
        const minha = ++geracao;
        carregando = true;
        const r = await operationApi<{
            quadros: ItemQuadro[];
            especialidades: ItemEspecialidade[];
            certificacoes: ItemCertificacao[];
        }>(
            config.apiUrl,
            config.sesskey,
            'especialidade_listar',
        );
        if (minha !== geracao) return;
        carregando = false;
        if (r.ok) {
            quadros = r.quadros;
            especialidades = r.especialidades;
            certificacoes = r.certificacoes;
        } else {
            aoErro(r.error);
        }
    }

    /** Exclui o quadro ou a especialidade depois da confirmação. */
    async function excluir(): Promise<void> {
        const alvo = paraExcluir;
        paraExcluir = null;
        if (!alvo) return;
        const r = await operationApi(config.apiUrl, config.sesskey, 'especialidade_excluir', {
            entidade,
            id: alvo.id,
        });
        if (r.ok) {
            // `aoSucesso` sobe ao App, que incrementa 'versao' e dispara a recarga
            // pelo $effect: chamar carregar() aqui repetiria a requisição.
            aoSucesso(rotulos[entidade] + ' excluído' + (entidade === 'especialidade' ? 'a.' : '.'));
        } else {
            aoErro(r.error);
        }
    }

    $effect(() => {
        void versao;
        untrack(carregar);
    });
</script>

<div aria-busy={carregando}>
    <BotaoExportar {config} entidade={entidade} {aoErro} />
    <SelecaoLote {config} {entidade} itens={itensLotePagina} bind:selecionados {aoErro} {aoSucesso} />
    {#if carregando}
        <p class="sys-muted" role="status">Carregando…</p>
    {:else if entidade === 'certificacao'}
        {#if certificacoes.length === 0}
            <p class="sys-vazio">Nenhuma certificação cadastrada.</p>
        {:else}
            <div class="gs-lista-tabela">
                <Table hoverable={true} striped={true} border={false}
                    class="sys-tabela gs-cadastrados-tabela" aria-label="Cadastrados: Certificação">
                    <thead>
                        <tr>
                            <th scope="col"><span class="sr-only">Seleção</span></th>
                            <th scope="col">ID</th>
                            <th scope="col">Título</th>
                            <th scope="col">Descrição</th>
                            <th scope="col">Sigla</th>
                            <th scope="col">Arquivado</th>
                            <th scope="col"><span class="sys-muted">Ações</span></th>
                        </tr>
                    <tr class="gs-filtros">
                        <th scope="col"><span class="sr-only">Filtros</span></th>
                        <FiltroColuna rotulo="ID" bind:valor={filtroId} />
                        <FiltroColuna rotulo="Título" bind:valor={filtroTitulo} />
                        <FiltroColuna rotulo="Descrição" bind:valor={filtroDescricao} />
                        <FiltroColuna rotulo="Sigla" bind:valor={filtroSigla} />
                        <FiltroColuna rotulo="Arquivado" bind:valor={filtroArquivado} />
                        <th scope="col"><span class="sr-only">Sem filtro em ações</span></th>
                    </tr>
                    </thead>
                    <tbody>
                        {#if certificacoesPagina.length === 0}
                        <tr>
                            <td colspan="7" class="sys-muted gs-filtro-vazio">
                                Nenhum registro encontrado com os filtros.
                            </td>
                        </tr>
                        {/if}
                        {#each certificacoesPagina as certificacao (certificacao.id)}
                            <TableBodyRow>
                                <td><SelecaoCaixa id={certificacao.id} rotulo={certificacao.title} bind:selecionados /></td>
                                <td><code title="Use Nome#id no CSV para desambiguar">{certificacao.id}</code></td>
                                <td>{certificacao.title}</td>
                                <td>{certificacao.description || SEM_DATA}</td>
                                <td>{certificacao.sigla || SEM_DATA}</td>
                                <td>{textoArquivado(certificacao.arquivado)}</td>
                                <td class="gs-acoes">
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                        onclick={() => aoEditar({ entidade: 'certificacao', item: certificacao })}>
                                        Editar<span class="sr-only"> {certificacao.name}</span>
                                    </button>
                                    {#if config.podeGerir === true}
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                        onclick={(e) => aoDetalhar(
                                            { especialidade: 'certificacao', registro: certificacao },
                                            e.currentTarget as HTMLElement,
                                        )}>
                                        Detalhes<span class="sr-only"> {certificacao.name}</span>
                                    </button>
                                    {/if}
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-xs"
                                        onclick={() => (paraExcluir = { id: certificacao.id, name: certificacao.name })}>
                                        Excluir<span class="sr-only"> {certificacao.name}</span>
                                    </button>
                                </td>
                            </TableBodyRow>
                        {/each}
                    </tbody>
                </Table>
            </div>
            <Paginacao pagina={paginaMostrada} paginas={paginas} rotulo="certificações"
                aoMudar={(nova) => (pagina = nova)} />
        {/if}
    {:else if entidade === 'quadro'}
        {#if quadros.length === 0}
            <p class="sys-vazio">Nenhum quadro cadastrado.</p>
        {:else}
            <div class="gs-lista-tabela">
                <Table hoverable={true} striped={true} border={false}
                    class="sys-tabela gs-cadastrados-tabela" aria-label="Cadastrados: Quadro">
                    <thead>
                        <tr>
                            <th scope="col"><span class="sr-only">Seleção</span></th>
                            <th scope="col">ID</th>
                            <th scope="col">Título</th>
                            <th scope="col">Sigla</th>
                            <th scope="col">Descrição</th>
                            <th scope="col">Arquivado</th>
                            <th scope="col"><span class="sys-muted">Ações</span></th>
                        </tr>
                    <tr class="gs-filtros">
                        <th scope="col"><span class="sr-only">Filtros</span></th>
                        <FiltroColuna rotulo="ID" bind:valor={filtroId} />
                        <FiltroColuna rotulo="Título" bind:valor={filtroTitulo} />
                        <FiltroColuna rotulo="Sigla" bind:valor={filtroSigla} />
                        <FiltroColuna rotulo="Descrição" bind:valor={filtroDescricao} />
                        <FiltroColuna rotulo="Arquivado" bind:valor={filtroArquivado} />
                        <th scope="col"><span class="sr-only">Sem filtro em ações</span></th>
                    </tr>
                    </thead>
                    <tbody>
                        {#if quadrosPagina.length === 0}
                        <tr>
                            <td colspan="7" class="sys-muted gs-filtro-vazio">
                                Nenhum registro encontrado com os filtros.
                            </td>
                        </tr>
                        {/if}
                        {#each quadrosPagina as quadro (quadro.id)}
                            <TableBodyRow>
                                <td><SelecaoCaixa id={quadro.id} rotulo={quadro.title} bind:selecionados /></td>
                                <td><code title="Use Nome#id no CSV para desambiguar">{quadro.id}</code></td>
                                <td>{quadro.title}</td>
                                <td>{quadro.sigla || SEM_DATA}</td>
                                <td>{quadro.description || SEM_DATA}</td>
                                <td>{textoArquivado(quadro.arquivado)}</td>
                                <td class="gs-acoes">
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                        onclick={() => aoEditar({ entidade: 'quadro', item: quadro })}>
                                        Editar<span class="sr-only"> {quadro.name}</span>
                                    </button>
                                    {#if config.podeGerir === true}
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                        onclick={(e) => aoDetalhar(
                                            { especialidade: 'quadro', registro: quadro },
                                            e.currentTarget as HTMLElement,
                                        )}>
                                        Detalhes<span class="sr-only"> {quadro.name}</span>
                                    </button>
                                    {/if}
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-xs"
                                        onclick={() => (paraExcluir = { id: quadro.id, name: quadro.name })}>
                                        Excluir<span class="sr-only"> {quadro.name}</span>
                                    </button>
                                </td>
                            </TableBodyRow>
                        {/each}
                    </tbody>
                </Table>
            </div>
            <Paginacao pagina={paginaMostrada} paginas={paginas} rotulo="quadros"
                aoMudar={(nova) => (pagina = nova)} />
        {/if}
    {:else}
        {#if especialidades.length === 0}
            <p class="sys-vazio">Nenhuma especialidade cadastrada.</p>
        {:else}
            <div class="gs-lista-tabela">
                <Table hoverable={true} striped={true} border={false}
                    class="sys-tabela gs-cadastrados-tabela" aria-label="Cadastrados: Especialidade">
                    <thead>
                        <tr>
                            <th scope="col"><span class="sr-only">Seleção</span></th>
                            <th scope="col">ID</th>
                            <th scope="col">Título</th>
                            <th scope="col">Sigla</th>
                            <th scope="col">Descrição</th>
                            <th scope="col">Quadros</th>
                            <th scope="col">Ocupações</th>
                            <th scope="col">Arquivado</th>
                            <th scope="col"><span class="sys-muted">Ações</span></th>
                        </tr>
                    <tr class="gs-filtros">
                        <th scope="col"><span class="sr-only">Filtros</span></th>
                        <FiltroColuna rotulo="ID" bind:valor={filtroId} />
                        <FiltroColuna rotulo="Título" bind:valor={filtroTitulo} />
                        <FiltroColuna rotulo="Sigla" bind:valor={filtroSigla} />
                        <FiltroColuna rotulo="Descrição" bind:valor={filtroDescricao} />
                        <FiltroColuna rotulo="Quadros" bind:valor={filtroQuadros} />
                        <FiltroColuna rotulo="Ocupações" bind:valor={filtroOcupacoes} />
                        <FiltroColuna rotulo="Arquivado" bind:valor={filtroArquivado} />
                        <th scope="col"><span class="sr-only">Sem filtro em ações</span></th>
                    </tr>
                    </thead>
                    <tbody>
                        {#if especialidadesPagina.length === 0}
                        <tr>
                            <td colspan="9" class="sys-muted gs-filtro-vazio">
                                Nenhum registro encontrado com os filtros.
                            </td>
                        </tr>
                        {/if}
                        {#each especialidadesPagina as especialidade (especialidade.id)}
                            <TableBodyRow>
                                <td><SelecaoCaixa id={especialidade.id} rotulo={especialidade.title} bind:selecionados /></td>
                                <td><code title="Use Nome#id no CSV para desambiguar">{especialidade.id}</code></td>
                                <td>{especialidade.title}</td>
                                <td>{especialidade.sigla || SEM_DATA}</td>
                                <td>{especialidade.description || SEM_DATA}</td>
                                <td>{especialidade.quadros.length ? especialidade.quadros.join(', ') : SEM_DATA}</td>
                                <td>{(especialidade.ocupacoes ?? []).length ? (especialidade.ocupacoes ?? []).join(', ') : SEM_DATA}</td>
                                <td>{textoArquivado(especialidade.arquivado)}</td>
                                <td class="gs-acoes">
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                        onclick={() => aoEditar({ entidade: 'especialidade', item: especialidade })}>
                                        Editar<span class="sr-only"> {especialidade.name}</span>
                                    </button>
                                    {#if config.podeGerir === true}
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                        onclick={(e) => aoDetalhar(
                                            { especialidade: 'especialidade', registro: especialidade },
                                            e.currentTarget as HTMLElement,
                                        )}>
                                        Detalhes<span class="sr-only"> {especialidade.name}</span>
                                    </button>
                                    {/if}
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-xs"
                                        onclick={() => (paraExcluir = { id: especialidade.id, name: especialidade.name })}>
                                        Excluir<span class="sr-only"> {especialidade.name}</span>
                                    </button>
                                </td>
                            </TableBodyRow>
                        {/each}
                    </tbody>
                </Table>
            </div>
            <Paginacao pagina={paginaMostrada} paginas={paginas} rotulo="especialidades"
                aoMudar={(nova) => (pagina = nova)} />
        {/if}
    {/if}
</div>

<DialogoConfirmacao
    aberto={paraExcluir !== null}
    titulo={entidade === 'quadro' ? 'Excluir quadro' : entidade === 'certificacao' ? 'Excluir certificação' : 'Excluir especialidade'}
    mensagem={paraExcluir
        ? `Excluir "${paraExcluir.name}"? A ação será registrada no histórico de auditoria e não pode ser desfeita.`
        : ''}
    textoConfirmar="Excluir"
    aoConfirmar={excluir}
    aoCancelar={() => (paraExcluir = null)}
/>
