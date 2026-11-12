<script lang="ts">
    import { Table, TableBodyRow } from 'flowbite-svelte';
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import BotaoExportar from '../lib/BotaoExportar.svelte';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import SelecaoLote from '../lib/SelecaoLote.svelte';
    import SelecaoCaixa from '../lib/SelecaoCaixa.svelte';
    import Paginacao from '../lib/Paginacao.svelte';
    import FiltroColuna from '../lib/FiltroColuna.svelte';
    import { casaFiltro } from '../lib/filtros';
    import { paginar, totalPaginas } from '../lib/paginar';
    import type { DadosDetalhe } from '../lib/types';
    import { dataCurta as data } from '../lib/datas';

    type Linha = { id: number; name: string; title: string; datainicio: number; datafim: number; anonima: number };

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

    let enquetes = $state<Linha[]>([]);
    let carregando = $state(true);
    // Exclusão só depois da confirmação; o registro guardado também nomeia o diálogo.
    let paraExcluir = $state<Linha | null>(null);
    // Seleção em lote (§16): caixas, movimentos e respostas de cada enquete saem junto.
    let selecionados = $state<number[]>([]);
    // Filtros por coluna da tabela de enquetes.
    let filtro = $state({ id: '', titulo: '', abertura: '', encerramento: '', anonima: '' });
    let filtrados = $derived(enquetes.filter((enquete) =>
        casaFiltro(String(enquete.id), filtro.id)
        && casaFiltro(enquete.title, filtro.titulo)
        && casaFiltro(data(enquete.datainicio), filtro.abertura)
        && casaFiltro(data(enquete.datafim), filtro.encerramento)
        && casaFiltro(enquete.anonima ? 'Sim' : 'Não', filtro.anonima)));
    // Cadastrados paginados de 5 em 5 (§6).
    let pagina = $state(1);
    let paginas = $derived(totalPaginas(filtrados));
    let paginaMostrada = $derived(Math.min(pagina, paginas));
    let visiveis = $derived(paginar(filtrados, pagina));

    /** Carrega as enquetes encaminhadas. */
    async function carregar(): Promise<void> {
        carregando = true;
        const r = await operationApi<{ enquetes: Linha[] }>(config.apiUrl, config.sesskey, 'enquete_listar');
        carregando = false;
        if (r.ok) enquetes = r.enquetes;
    }

    // Carrega ao montar e de novo quando 'versao' muda. O efeito só lê 'versao'.
    $effect(() => {
        void versao;
        untrack(carregar);
    });

    /** Exclui depois da confirmação; remove caixas, movimentos e respostas junto. */
    async function excluir(): Promise<void> {
        if (!paraExcluir) return;
        const alvo = paraExcluir;
        paraExcluir = null;
        const r = await operationApi(config.apiUrl, config.sesskey, 'enquete_excluir', { entidade: 'enquete', id: alvo.id });
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        aoSucesso('Enquete excluída.');
    }
</script>

<div aria-busy={carregando}>
    <BotaoExportar {config} entidade="enquete" {aoErro} />
    <!-- Editar e excluir são da gestão (`manage`): o técnico acadêmico vê a lista
         e exporta. -->
    {#if config.podeGerir === true}
        <SelecaoLote {config} entidade="enquete" itens={visiveis} bind:selecionados {aoErro} {aoSucesso} />
    {/if}
    {#if carregando}
        <p class="sys-muted" role="status">Carregando…</p>
    {:else if enquetes.length === 0}
        <p class="sys-vazio">Nenhuma enquete encaminhada.</p>
    {:else}
        <div class="gs-lista-tabela">
            <Table hoverable={true} striped={true} border={false}
                class="sys-tabela gs-cadastrados-tabela" aria-label="Cadastrados: Enquete">
                <thead>
                    <tr>
                        <th scope="col"><span class="sr-only">Seleção</span></th>
                        <th scope="col">ID</th>
                        <th scope="col">Título</th>
                        <th scope="col">Abertura</th>
                        <th scope="col">Encerramento</th>
                        <th scope="col">Anônima</th>
                        <th scope="col">Ações</th>
                    </tr>
                        <tr class="gs-filtros">
                            <th scope="col"><span class="sr-only">Filtros</span></th>
                            <FiltroColuna rotulo="ID" bind:valor={filtro.id} />
                            <FiltroColuna rotulo="Título" bind:valor={filtro.titulo} />
                            <FiltroColuna rotulo="Abertura" bind:valor={filtro.abertura} />
                            <FiltroColuna rotulo="Encerramento" bind:valor={filtro.encerramento} />
                            <FiltroColuna rotulo="Anônima" bind:valor={filtro.anonima} />
                            <th scope="col"><span class="sr-only">Sem filtro em ações</span></th>
                        </tr>
                </thead>
                <tbody>
                    {#if visiveis.length === 0}
                        <tr>
                            <td colspan="7" class="sys-muted gs-filtro-vazio">
                                Nenhuma enquete encontrada com os filtros.
                            </td>
                        </tr>
                    {/if}
                    {#each visiveis as e (e.id)}
                        <TableBodyRow>
                            <td><SelecaoCaixa id={e.id} rotulo={e.title} bind:selecionados /></td>
                            <td><code title="Use Nome#id no CSV para desambiguar">{e.id}</code></td>
                            <td>{e.title}</td>
                            <td>{data(e.datainicio)}</td>
                            <td>{data(e.datafim)}</td>
                            <td>{e.anonima ? 'Sim' : 'Não'}</td>
                            <td class="gs-acoes">
                                {#if config.podeGerir === true}
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                    onclick={() => aoEditar(e.id)}>
                                    Editar<span class="sr-only"> {e.name}</span>
                                </button>
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                    onclick={(evento) => aoDetalhar({ enquete: 'enquete', registro: e }, evento.currentTarget as HTMLElement)}>
                                    Detalhes<span class="sr-only"> {e.name}</span>
                                </button>
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-xs"
                                    onclick={() => (paraExcluir = e)}>
                                    Excluir<span class="sr-only"> {e.name}</span>
                                </button>
                                {/if}
                            </td>
                        </TableBodyRow>
                    {/each}
                </tbody>
            </Table>
        </div>
        <Paginacao pagina={paginaMostrada} paginas={paginas} rotulo="enquetes"
            aoMudar={(nova) => (pagina = nova)} />
    {/if}
</div>

<DialogoConfirmacao
    aberto={paraExcluir !== null}
    titulo="Excluir enquete"
    mensagem={`Excluir a enquete "${paraExcluir?.name ?? ''}"? As caixas, os movimentos e as respostas ligados a ela serão apagados. A ação será registrada no histórico de auditoria e não pode ser desfeita.`}
    textoConfirmar="Excluir"
    aoConfirmar={excluir}
    aoCancelar={() => (paraExcluir = null)}
/>
