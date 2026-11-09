<script lang="ts">
    import { Table, TableBodyRow } from 'flowbite-svelte';
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import { SEM_DATA } from '../lib/datas';
    import type { ConfigApp } from '../lib/mount';
    import BotaoExportar from '../lib/BotaoExportar.svelte';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import SelecaoLote from '../lib/SelecaoLote.svelte';
    import SelecaoCaixa from '../lib/SelecaoCaixa.svelte';
    import Paginacao from '../lib/Paginacao.svelte';
    import FiltroColuna from '../lib/FiltroColuna.svelte';
    import { casaFiltro } from '../lib/filtros';
    import { paginar, totalPaginas } from '../lib/paginar';
    import type { ContextoEmprego, EntidadeEstrutura, RegistroContexto } from '../lib/types';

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
        aoEditar: (registro: RegistroContexto) => void;
        aoErro: (mensagem: string) => void;
        aoSucesso: (mensagem: string) => void;
        aoDetalhar: (entidade: EntidadeEstrutura, registro: ContextoEmprego, gatilho: HTMLElement) => void;
    } = $props();

    let itens = $state<ContextoEmprego[]>([]);
    let carregando = $state(true);
    let paraExcluir = $state<ContextoEmprego | null>(null);
    // Seleção em lote (§16).
    let selecionados = $state<number[]>([]);
    let geracao = 0;
    // Cadastrados paginados de 5 em 5 (§6).
    let pagina = $state(1);
    // Filtros por coluna: cada campo casa com a coluna da tabela e a paginação
    // passa a valer sobre o resultado filtrado.
    let filtroId = $state('');
    let filtroTitulo = $state('');
    let filtroDescricao = $state('');
    let filtroOcupacoes = $state('');
    let filtroCompetencias = $state('');
    let filtrados = $derived(itens.filter((item) => casaFiltro(String(item.id), filtroId)
        && casaFiltro(item.title, filtroTitulo)
        && casaFiltro(item.description ?? '', filtroDescricao)
        && casaFiltro(item.ocupacoes.join(', '), filtroOcupacoes)
        && casaFiltro(item.competencias.join(', '), filtroCompetencias)));
    let paginas = $derived(Math.max(1, totalPaginas(filtrados)));
    let paginaMostrada = $derived(Math.min(pagina, paginas));
    let visiveis = $derived(paginar(filtrados, pagina));

    async function carregar(): Promise<void> {
        const minha = ++geracao;
        carregando = true;
        const r = await operationApi<{ contextos: ContextoEmprego[] }>(
            config.apiUrl, config.sesskey, 'estrutura_listar',
        );
        if (minha !== geracao) return;
        carregando = false;
        if (r.ok) {
            itens = r.contextos;
        } else {
            aoErro(r.error);
        }
    }

    /** Exclui o contexto depois da confirmação (§8). */
    async function excluir(): Promise<void> {
        const alvo = paraExcluir;
        paraExcluir = null;
        if (!alvo) return;
        const r = await operationApi(config.apiUrl, config.sesskey, 'estrutura_excluir', {
            entidade: 'contexto',
            id: alvo.id,
        });
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        // `aoSucesso` sobe ao App, que incrementa 'versao' e dispara a recarga
        // pelo $effect: chamar carregar() aqui repetiria a requisição.
        aoSucesso('Contexto ocupacional excluído.');
    }

    $effect(() => {
        void versao;
        untrack(carregar);
    });
</script>

<div aria-busy={carregando}>
    <BotaoExportar {config} entidade="contexto" {aoErro} />
    <SelecaoLote {config} entidade="contexto" itens={visiveis} bind:selecionados {aoErro} {aoSucesso} />
    {#if carregando}
        <p class="sys-muted" role="status">Carregando…</p>
    {:else if itens.length === 0}
        <p class="sys-vazio">Nenhum contexto ocupacional cadastrado.</p>
    {:else}
        <div class="gs-lista-tabela">
            <Table hoverable={true} striped={true} border={false}
                class="sys-tabela gs-cadastrados-tabela" aria-label="Cadastrados: Contexto ocupacional">
                <thead>
                    <tr>
                        <th scope="col"><span class="sr-only">Seleção</span></th>
                        <th scope="col">ID</th>
                        <th scope="col">Título</th>
                        <th scope="col">Descrição</th>
                        <th scope="col">Ocupações</th>
                        <th scope="col">Competências</th>
                        <th scope="col"><span class="sys-muted">Ações</span></th>
                    </tr>
                    <tr class="gs-filtros">
                        <th scope="col"><span class="sr-only">Filtros</span></th>
                        <FiltroColuna rotulo="ID" bind:valor={filtroId} />
                        <FiltroColuna rotulo="Título" bind:valor={filtroTitulo} />
                        <FiltroColuna rotulo="Descrição" bind:valor={filtroDescricao} />
                        <FiltroColuna rotulo="Ocupações" bind:valor={filtroOcupacoes} />
                        <FiltroColuna rotulo="Competências" bind:valor={filtroCompetencias} />
                        <th scope="col"><span class="sr-only">Sem filtro em ações</span></th>
                    </tr>
                </thead>
                <tbody>
                    {#if visiveis.length === 0}
                        <tr>
                            <td colspan="7" class="sys-muted gs-filtro-vazio">
                                Nenhum registro encontrado com os filtros.
                            </td>
                        </tr>
                    {/if}
                    {#each visiveis as item (item.id)}
                        <TableBodyRow>
                            <td><SelecaoCaixa id={item.id} rotulo={item.title} bind:selecionados /></td>
                            <td><code title="Use Nome#id no CSV para desambiguar">{item.id}</code></td>
                            <td>{item.title}</td>
                            <td>{item.description || SEM_DATA}</td>
                            <td>{item.ocupacoes.length > 0 ? item.ocupacoes.join(', ') : SEM_DATA}</td>
                            <td>{item.competencias.length > 0 ? item.competencias.join(', ') : SEM_DATA}</td>
                            <td class="gs-acoes">
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                    onclick={() => aoEditar(item)}>
                                    Editar<span class="sr-only"> {item.name}</span>
                                </button>
                                {#if config.podeGerir === true}
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                    onclick={(e) => aoDetalhar('contexto', item, e.currentTarget as HTMLElement)}>
                                    Detalhes<span class="sr-only"> {item.name}</span>
                                </button>
                                {/if}
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-xs"
                                    onclick={() => (paraExcluir = item)}>
                                    Excluir<span class="sr-only"> {item.name}</span>
                                </button>
                            </td>
                        </TableBodyRow>
                    {/each}
                </tbody>
            </Table>
        </div>
        <Paginacao pagina={paginaMostrada} paginas={paginas} rotulo="contextos ocupacionais"
            aoMudar={(nova) => (pagina = nova)} />
    {/if}
</div>

<DialogoConfirmacao
    aberto={paraExcluir !== null}
    titulo="Excluir contexto ocupacional"
    mensagem={paraExcluir ? `Excluir "${paraExcluir.name}"? Esta ação não pode ser desfeita.` : ''}
    textoConfirmar="Excluir"
    aoConfirmar={excluir}
    aoCancelar={() => (paraExcluir = null)}
/>
