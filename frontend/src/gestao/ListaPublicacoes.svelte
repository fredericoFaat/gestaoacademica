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
    import FiltroColuna from '../lib/FiltroColuna.svelte';
    import { casaFiltro } from '../lib/filtros';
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
    // Filtros por coluna da tabela de avisos.
    let filtro = $state({
        id: '', titulo: '', modalidade: '', texto: '', tipo: '', checklistmodalidade: '', checklist: '',
        perfis: '', enviada: '', situacao: '', etapa: '',
    });

    /** Texto da coluna Check-list, o mesmo contador desenhado na célula. */
    function textoChecklist(item: Publicacao): string {
        const itens = item.checklist ?? [];
        return itens.length > 0
            ? `${itens.filter((ponto) => ponto.cumprido).length} de ${itens.length}`
            : SEM_DATA;
    }

    let filtrados = $derived(publicacoes.filter((item) =>
        casaFiltro(String(item.id), filtro.id)
        && casaFiltro(item.title, filtro.titulo)
        && casaFiltro(item.modalidadenome || item.name, filtro.modalidade)
        && casaFiltro(item.texto || SEM_DATA, filtro.texto)
        && casaFiltro(item.tipo || SEM_DATA, filtro.tipo)
        && casaFiltro(item.checklistmodalidadenome ?? '', filtro.checklistmodalidade)
        && casaFiltro(textoChecklist(item), filtro.checklist)
        && casaFiltro(rotuloPerfis(item.perfis), filtro.perfis)
        && casaFiltro(data(item.timecreated), filtro.enviada)
        && casaFiltro(item.arquivado ? 'Arquivada' : 'Em fluxo', filtro.situacao)
        && casaFiltro(etapa(item), filtro.etapa)));
    let pagina = $state(1);
    let totalPaginas = $derived(Math.max(1, Math.ceil(filtrados.length / POR_PAGINA)));
    // A página guardada pode passar do total depois de excluir um aviso.
    let paginaAtual = $derived(Math.min(pagina, totalPaginas));
    let visiveis = $derived(filtrados.slice((paginaAtual - 1) * POR_PAGINA, paginaAtual * POR_PAGINA));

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
    <!-- Editar e excluir são da gestão (`manage`): o técnico acadêmico vê a lista
         e exporta. -->
    {#if config.podeGerir === true}
        <SelecaoLote {config} entidade="publicacao" itens={visiveis} bind:selecionados {aoErro} {aoSucesso} />
    {/if}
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
                        <tr class="gs-filtros">
                            <th scope="col"><span class="sr-only">Filtros</span></th>
                            <FiltroColuna rotulo="ID" bind:valor={filtro.id} />
                            <FiltroColuna rotulo="Título" bind:valor={filtro.titulo} />
                            <FiltroColuna rotulo="Modalidade" bind:valor={filtro.modalidade} />
                            <FiltroColuna rotulo="Texto" bind:valor={filtro.texto} />
                            <FiltroColuna rotulo="Modalidade de fluxo" bind:valor={filtro.tipo} />
                            <FiltroColuna rotulo="Modalidade de check-list" bind:valor={filtro.checklistmodalidade} />
                            <FiltroColuna rotulo="Check-list" bind:valor={filtro.checklist} />
                            <FiltroColuna rotulo="Visível para" bind:valor={filtro.perfis} />
                            <FiltroColuna rotulo="Enviada em" bind:valor={filtro.enviada} />
                            <FiltroColuna rotulo="Etapa atual" bind:valor={filtro.etapa} />
                            <FiltroColuna rotulo="Situação" bind:valor={filtro.situacao} />
                            <th scope="col"><span class="sr-only">Sem filtro em ações</span></th>
                        </tr>
                </thead>
                <tbody>
                    {#if visiveis.length === 0}
                        <tr>
                            <td colspan="13" class="sys-muted gs-filtro-vazio">
                                Nenhum aviso encontrado com os filtros.
                            </td>
                        </tr>
                    {/if}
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
                            <td>{textoChecklist(item)}</td>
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
                                {#if config.podeGerir === true}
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
                                {/if}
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
