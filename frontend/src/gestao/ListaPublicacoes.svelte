<script lang="ts">
    import { Table, TableBodyRow } from 'flowbite-svelte';
    import Selo from '../lib/ui/Selo.svelte';
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import BotaoExportar from '../lib/BotaoExportar.svelte';
    import SelecaoLote from '../lib/SelecaoLote.svelte';
    import SelecaoCaixa from '../lib/SelecaoCaixa.svelte';
    import Paginacao from '../lib/Paginacao.svelte';
    import { SEM_DATA, dataCurta as data } from '../lib/datas';
    import type { DadosDetalhe, Publicacao } from '../lib/types';
    import { rotuloPerfis } from '../lib/publicacao';
    import { rotuloTipoEtapa } from '../lib/fluxo';

    let {
        config,
        versao = 0,
        aoErro,
        aoSucesso,
        aoDetalhar,
        aoEditar,
    }: {
        config: ConfigApp;
        versao?: number;
        aoErro: (mensagem: string) => void;
        aoSucesso: (mensagem: string) => void;
        aoDetalhar: (dados: DadosDetalhe, gatilho: HTMLElement) => void;
        /** Abre a etapa Aviso com o registro carregado (Editar). */
        aoEditar?: (publicacao: Publicacao) => void;
    } = $props();

    let publicacoes = $state<Publicacao[]>([]);
    let carregando = $state(true);
    let paraExcluir = $state<Publicacao | null>(null);
    // Seleção em lote (§16): o post e o fluxo de cada aviso marcado saem junto.
    let selecionados = $state<number[]>([]);

    // Paginação: 5 avisos por página, como o Avisos da Caixa e a lista de
    // modalidades de informe (§13). A seleção em lote enxerga só a página visível.
    const POR_PAGINA = 5;
    let pagina = $state(1);
    let totalPaginas = $derived(Math.max(1, Math.ceil(publicacoes.length / POR_PAGINA)));
    // A página guardada pode passar do total depois de excluir um aviso.
    let paginaAtual = $derived(Math.min(pagina, totalPaginas));
    let visiveis = $derived(publicacoes.slice((paginaAtual - 1) * POR_PAGINA, paginaAtual * POR_PAGINA));

    /** Carrega os avisos encaminhados, com modalidade, tipo e etapa atual. */
    async function carregar(): Promise<void> {
        carregando = true;
        const r = await operationApi<{ publicacoes: Publicacao[] }>(config.apiUrl, config.sesskey, 'publicacao_listar');
        carregando = false;
        if (r.ok) {
            publicacoes = r.publicacoes;
        } else {
            aoErro(r.error);
        }
    }

    $effect(() => {
        void versao;
        untrack(carregar);
    });

    /** Exclui o aviso com os valores e o rastro do fluxo. */
    async function excluir(): Promise<void> {
        if (!paraExcluir) return;
        const alvo = paraExcluir;
        paraExcluir = null;
        const r = await operationApi(config.apiUrl, config.sesskey, 'publicacao_excluir', {
            entidade: 'publicacao',
            id: alvo.id,
        });
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        // `aoSucesso` sobe ao App, que incrementa 'versao' e dispara a recarga
        // pelo $effect: chamar carregar() aqui repetiria a requisição.
        aoSucesso('Aviso excluído.');
    }

    /** Etapa atual do aviso, na forma “Análise com Fulano”. */
    function etapa(item: Publicacao): string {
        if (!item.etapaatual) return 'Fluxo concluído';
        return `${rotuloTipoEtapa(item.etapaatual.tipo)} com ${item.etapaatual.usuario}`;
    }
</script>

<div aria-busy={carregando}>
    <BotaoExportar {config} entidade="publicacao" {aoErro} />
    <SelecaoLote {config} entidade="publicacao" itens={visiveis} bind:selecionados {aoErro} {aoSucesso} />
    {#if carregando}
        <p class="sys-muted" role="status">Carregando…</p>
    {:else if publicacoes.length === 0}
        <p class="sys-vazio">Nenhumo aviso encaminhado.</p>
    {:else}
        <div class="gs-lista-tabela">
            <Table hoverable={true} striped={true} border={false}
                class="sys-tabela gs-cadastrados-tabela" aria-label="Cadastrados: Aviso">
                <thead>
                    <tr>
                        <th scope="col"><span class="sr-only">Seleção</span></th>
                        <th scope="col">ID</th>
                        <th scope="col">Título</th>
                        <th scope="col">Modalidade</th>
                        <th scope="col">Texto</th>
                        <th scope="col">Modalidade de fluxo</th>
                        <th scope="col">Modalidade de check-list</th>
                        <th scope="col">Check-list</th>
                        <th scope="col">Visível para</th>
                        <th scope="col">Enviada em</th>
                        <th scope="col">Etapa atual</th>
                        <th scope="col">Situação</th>
                        <th scope="col">Ações</th>
                    </tr>
                </thead>
                <tbody>
                    {#each visiveis as item (item.id)}
                        <TableBodyRow>
                            <td><SelecaoCaixa id={item.id} rotulo={item.title} bind:selecionados /></td>
                            <td><code title="Use Nome#id no CSV para desambiguar">{item.id}</code></td>
                            <td>{item.title}</td>
                            <td>{item.modalidadenome || item.name}</td>
                            <td class="gs-post-texto" title={item.texto}>{item.texto || SEM_DATA}</td>
                            <td>{item.tipo || SEM_DATA}</td>
                            <td>
                                {#if item.checklistmodalidadenome}
                                    {item.checklistmodalidadenome}
                                {:else}
                                    <span class="sys-muted">{SEM_DATA}</span>
                                {/if}
                            </td>
                            <!-- Andamento dos itens do snapshot, como a coluna do relatório (§11). -->
                            <td>
                                {#if (item.checklist ?? []).length > 0}
                                    {(item.checklist ?? []).filter((ponto) => ponto.cumprido).length} de {(item.checklist ?? []).length}
                                {:else}
                                    <span class="sys-muted">{SEM_DATA}</span>
                                {/if}
                            </td>
                            <td>{rotuloPerfis(item.perfis)}</td>
                            <td>{data(item.timecreated)}</td>
                            <td>{etapa(item)}</td>
                            <td>
                                <Selo tom={item.arquivado ? 'sucesso' : 'aviso'}>
                                    {item.arquivado ? 'Arquivada' : 'Em fluxo'}
                                </Selo>
                            </td>
                            <td class="gs-acoes">
                                {#if config.podeGerir === true}
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                    onclick={(e) => aoDetalhar({ publicacao: 'publicacao', registro: item }, e.currentTarget as HTMLElement)}>
                                    Detalhes<span class="sr-only"> {item.title}</span>
                                </button>
                                {/if}
                                {#if aoEditar}
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                        onclick={() => aoEditar(item)}>
                                        Editar<span class="sr-only"> {item.title}</span>
                                    </button>
                                {/if}
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-xs"
                                    onclick={() => (paraExcluir = item)}>
                                    Excluir<span class="sr-only"> {item.title}</span>
                                </button>
                            </td>
                        </TableBodyRow>
                    {/each}
                </tbody>
            </Table>
        </div>
        <Paginacao pagina={paginaAtual} paginas={totalPaginas} rotulo="avisos"
            aoMudar={(nova) => (pagina = nova)} />
    {/if}
</div>

<DialogoConfirmacao
    aberto={paraExcluir !== null}
    titulo="Excluir aviso"
    mensagem={`Excluir o aviso "${paraExcluir?.title ?? ''}"? As etapas, as caixas e os pareceres do fluxo são removidos junto. A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Excluir"
    aoConfirmar={excluir}
    aoCancelar={() => (paraExcluir = null)}
/>

<style>
    .gs-post-texto {
        max-width: 22rem;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
</style>
