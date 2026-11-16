<script lang="ts">
    import { Table, TableBodyRow } from 'flowbite-svelte';
    /**
     * Cadastrados da etapa Modalidade de check-list do informe (§11).
     *
     * Mesmo desenho das demais listas: exportação CSV da etapa, Editar (abre a
     * etapa do formulário com o registro carregado) e Excluir com confirmação. A
     * exclusão é recusada pela API quando a modalidade já foi usada por um informe.
     */
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import { SEM_DATA } from '../lib/datas';
    import { textoArquivado } from '../lib/arquivado';
    import type { ConfigApp } from '../lib/mount';
    import BotaoExportar from '../lib/BotaoExportar.svelte';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import SelecaoLote from '../lib/SelecaoLote.svelte';
    import SelecaoCaixa from '../lib/SelecaoCaixa.svelte';
    import Paginacao from '../lib/Paginacao.svelte';
    import FiltroColuna from '../lib/FiltroColuna.svelte';
    import { casaFiltro } from '../lib/filtros';
    import { paginar, totalPaginas } from '../lib/paginar';
    import type { ModalidadeChecklistInforme } from '../lib/types';

    let {
        config,
        versao = 0,
        aoEditar,
        aoErro,
        aoSucesso,
    }: {
        config: ConfigApp;
        versao?: number;
        /** Abre a etapa Modalidade com o registro carregado. */
        aoEditar: (modalidade: ModalidadeChecklistInforme) => void;
        aoErro: (mensagem: string) => void;
        aoSucesso: (mensagem: string) => void;
    } = $props();

    let modalidades = $state<ModalidadeChecklistInforme[]>([]);
    let carregando = $state(true);
    let paraExcluir = $state<ModalidadeChecklistInforme | null>(null);
    // Seleção em lote (§16): modalidade em uso continua recusada pela exclusão.
    let selecionados = $state<number[]>([]);
    // Cadastrados paginados de 5 em 5 (§6).
    let pagina = $state(1);
    // Filtros por coluna da tabela de modalidades.
    let filtroId = $state('');
    let filtroArquivado = $state('');
    let filtroTitulo = $state('');
    let filtroDescricao = $state('');
    let filtroItens = $state('');
    let filtrados = $derived(modalidades.filter((modalidade) => casaFiltro(String(modalidade.id), filtroId)
        && casaFiltro(textoArquivado(modalidade.arquivado), filtroArquivado)
        && casaFiltro(modalidade.title, filtroTitulo)
        && casaFiltro(modalidade.description ?? '', filtroDescricao)
        && casaFiltro(modalidade.itens.map((item) => item.texto).join(' · '), filtroItens)));
    let paginas = $derived(Math.max(1, totalPaginas(filtrados)));
    let paginaMostrada = $derived(Math.min(pagina, paginas));
    let visiveis = $derived(paginar(filtrados, pagina));

    /** Carrega as modalidades de check-list com os itens. */
    async function carregar(): Promise<void> {
        carregando = true;
        const r = await operationApi<{ modalidades: ModalidadeChecklistInforme[] }>(config.apiUrl,
            config.sesskey, 'informe_modalidade_listar');
        carregando = false;
        if (r.ok) {
            modalidades = r.modalidades;
        } else {
            aoErro(r.error);
        }
    }

    $effect(() => {
        void versao;
        untrack(carregar);
    });

    /** Exclui a modalidade depois da confirmação; em uso, a API recusa. */
    async function excluir(): Promise<void> {
        if (!paraExcluir) return;
        const alvo = paraExcluir;
        paraExcluir = null;
        const r = await operationApi(config.apiUrl, config.sesskey, 'informe_modalidade_excluir', { id: alvo.id });
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        aoSucesso('Modalidade de check-list excluída.');
    }
</script>

<div aria-busy={carregando}>
    <BotaoExportar {config} entidade="informe_modalidade" {aoErro} />
    <SelecaoLote {config} entidade="informe_modalidade" itens={visiveis} bind:selecionados {aoErro} {aoSucesso} />
    {#if carregando}
        <p class="sys-muted" role="status">Carregando…</p>
    {:else if modalidades.length === 0}
        <p class="sys-vazio">Nenhuma modalidade de check-list cadastrada.</p>
    {:else}
        <div class="gs-lista-tabela">
            <Table hoverable={true} striped={true} border={false}
                class="sys-tabela gs-cadastrados-tabela" aria-label="Cadastrados: Modalidade de check-list">
                <thead>
                    <tr>
                        <th scope="col"><span class="sr-only">Seleção</span></th>
                        <th scope="col">ID</th>
                        <th scope="col">Título</th>
                        <th scope="col">Descrição</th>
                        <th scope="col">Itens</th>
                        <th scope="col">Arquivado</th>
                        <th scope="col"><span class="sys-muted">Ações</span></th>
                    </tr>
                    <tr class="gs-filtros">
                        <th scope="col"><span class="sr-only">Filtros</span></th>
                        <FiltroColuna rotulo="ID" bind:valor={filtroId} />
                        <FiltroColuna rotulo="Título" bind:valor={filtroTitulo} />
                        <FiltroColuna rotulo="Descrição" bind:valor={filtroDescricao} />
                        <FiltroColuna rotulo="Itens" bind:valor={filtroItens} />
                        <FiltroColuna rotulo="Arquivado" bind:valor={filtroArquivado} />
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
                    {#each visiveis as modalidade (modalidade.id)}
                        <TableBodyRow>
                            <td><SelecaoCaixa id={modalidade.id} rotulo={modalidade.title} bind:selecionados /></td>
                            <td><code title="Use Nome#id no CSV para desambiguar">{modalidade.id}</code></td>
                            <td>{modalidade.title}</td>
                            <td>{modalidade.description || SEM_DATA}</td>
                            <td>{modalidade.itens.map((item) => item.texto).join(' · ')}</td>
                            <td>{textoArquivado(modalidade.arquivado)}</td>
                            <td class="gs-acoes">
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                    onclick={() => aoEditar(modalidade)}>
                                    Editar<span class="sr-only"> {modalidade.name}</span>
                                </button>
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-xs"
                                    onclick={() => (paraExcluir = modalidade)}>
                                    Excluir<span class="sr-only"> {modalidade.name}</span>
                                </button>
                            </td>
                        </TableBodyRow>
                    {/each}
                </tbody>
            </Table>
        </div>
        <Paginacao pagina={paginaMostrada} paginas={paginas} rotulo="modalidades de check-list"
            aoMudar={(nova) => (pagina = nova)} />
    {/if}
</div>

<DialogoConfirmacao
    aberto={paraExcluir !== null}
    titulo="Excluir modalidade de check-list"
    mensagem={`Excluir a modalidade "${paraExcluir?.name ?? ''}"? A ação será registrada no histórico de auditoria e não pode ser desfeita. Modalidades já usados por um formulário não são excluídos.`}
    textoConfirmar="Excluir"
    aoConfirmar={excluir}
    aoCancelar={() => (paraExcluir = null)}
/>
