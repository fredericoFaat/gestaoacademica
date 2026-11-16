<script lang="ts">
    import { Table, TableBodyRow } from 'flowbite-svelte';
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import { SEM_DATA } from '../lib/datas';
    import { textoArquivado } from '../lib/arquivado';
    import type { ConfigApp } from '../lib/mount';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import BotaoExportar from '../lib/BotaoExportar.svelte';
    import { rotulosModalidades } from '../lib/modalidades';
    import { rotuloTipoEtapa } from '../lib/fluxo';
    import SelecaoLote from '../lib/SelecaoLote.svelte';
    import SelecaoCaixa from '../lib/SelecaoCaixa.svelte';
    import Paginacao from '../lib/Paginacao.svelte';
    import FiltroColuna from '../lib/FiltroColuna.svelte';
    import { casaFiltro } from '../lib/filtros';
    import { paginar, totalPaginas } from '../lib/paginar';
    import type { DadosDetalhe, TarefaEnquete } from '../lib/types';

    type Tipo = {
        id: number; name: string; title: string; modalidades?: string[]; tarefas?: TarefaEnquete[];
        arquivado?: boolean | string | number;
        /** "Fora do fluxo" (§11), lido como o arquivado: "0" é verdadeiro em JS. */
        forafluxo?: boolean | string | number;
    };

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

    let tipos = $state<Tipo[]>([]);
    let carregando = $state(true);
    let paraExcluir = $state<Tipo | null>(null);
    // Seleção em lote (§16): tipo em uso continua recusado pela exclusão do serviço.
    let selecionados = $state<number[]>([]);
    // Cadastrados paginados de 5 em 5 (§6).
    let pagina = $state(1);
    // Filtros por coluna da tabela de modalidades de fluxo.
    let filtroId = $state('');
    let filtroArquivado = $state('');
    let filtroTitulo = $state('');
    let filtroModalidades = $state('');
    let filtroTarefas = $state('');
    let filtrados = $derived(tipos.filter((t) => casaFiltro(String(t.id), filtroId)
        && casaFiltro(textoArquivado(t.arquivado), filtroArquivado)
        && casaFiltro(t.title, filtroTitulo)
        && casaFiltro(rotulosModalidades(t.modalidades), filtroModalidades)
        && casaFiltro(fila(t), filtroTarefas)));
    let paginas = $derived(Math.max(1, totalPaginas(filtrados)));
    let paginaMostrada = $derived(Math.min(pagina, paginas));
    let visiveis = $derived(paginar(filtrados, pagina));

    /** Carrega as modalidades de fluxo com a fila de tarefas. */
    async function carregar(): Promise<void> {
        carregando = true;
        const r = await operationApi<{ tipos: Tipo[] }>(config.apiUrl, config.sesskey, 'fluxo_tipo_listar');
        carregando = false;
        if (r.ok) {
            tipos = r.tipos;
        } else {
            aoErro(r.error);
        }
    }

    $effect(() => {
        void versao;
        untrack(carregar);
    });

    /** Exclui o tipo depois da confirmação; tipo já usado não é excluído. */
    async function excluir(): Promise<void> {
        if (!paraExcluir) return;
        const alvo = paraExcluir;
        paraExcluir = null;
        const r = await operationApi(config.apiUrl, config.sesskey, 'fluxo_tipo_excluir', { id: alvo.id });
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        aoSucesso('Modalidade de fluxo excluída.');
    }

    /** Texto da fila de tarefas na tabela. */
    function fila(tipo: Tipo): string {
        if (!tipo.tarefas?.length) return 'Sem tarefas';
        return tipo.tarefas
            .map((tarefa) => `${rotuloTipoEtapa(tarefa.tipo)}: ${tarefa.usuario ?? SEM_DATA}`)
            .join(' → ');
    }
</script>

<div aria-busy={carregando}>
    <BotaoExportar {config} entidade="fluxo_tipo" {aoErro} />
    <SelecaoLote {config} entidade="fluxo_tipo" itens={visiveis} bind:selecionados {aoErro} {aoSucesso} />
    {#if carregando}
        <p class="sys-muted" role="status">Carregando…</p>
    {:else if tipos.length === 0}
        <p class="sys-vazio">Nenhuma modalidade de fluxo cadastrada.</p>
    {:else}
        <div class="gs-lista-tabela">
            <Table hoverable={true} striped={true} border={false}
                class="sys-tabela gs-cadastrados-tabela" aria-label="Cadastrados: Modalidade de fluxo">
                <thead>
                    <tr>
                        <th scope="col"><span class="sr-only">Seleção</span></th>
                        <th scope="col">ID</th>
                        <th scope="col">Título</th>
                        <th scope="col">Modalidades</th>
                        <th scope="col">Tarefas</th>
                        <th scope="col">Fora do fluxo</th>
                        <th scope="col">Arquivado</th>
                        <th scope="col">Ações</th>
                    </tr>
                    <tr class="gs-filtros">
                        <th scope="col"><span class="sr-only">Filtros</span></th>
                        <FiltroColuna rotulo="ID" bind:valor={filtroId} />
                        <FiltroColuna rotulo="Título" bind:valor={filtroTitulo} />
                        <FiltroColuna rotulo="Modalidades" bind:valor={filtroModalidades} />
                        <FiltroColuna rotulo="Tarefas" bind:valor={filtroTarefas} />
                        <th scope="col"><span class="sr-only">Sem filtro em fora do fluxo</span></th>
                        <FiltroColuna rotulo="Arquivado" bind:valor={filtroArquivado} />
                        <th scope="col"><span class="sr-only">Sem filtro em ações</span></th>
                    </tr>
                </thead>
                <tbody>
                    {#if visiveis.length === 0}
                        <tr>
                            <td colspan="8" class="sys-muted gs-filtro-vazio">
                                Nenhum registro encontrado com os filtros.
                            </td>
                        </tr>
                    {/if}
                    {#each visiveis as t (t.id)}
                        <TableBodyRow>
                            <td><SelecaoCaixa id={t.id} rotulo={t.title} bind:selecionados /></td>
                            <td><code title="Use Nome#id no CSV para desambiguar">{t.id}</code></td>
                            <td>{t.title}</td>
                            <td>{rotulosModalidades(t.modalidades) || SEM_DATA}</td>
                            <td>{fila(t)}</td>
                            <td>{textoArquivado(t.forafluxo)}</td>
                            <td>{textoArquivado(t.arquivado)}</td>
                            <td class="gs-acoes">
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                    onclick={() => aoEditar(t.id)}>
                                    Editar<span class="sr-only"> {t.name}</span>
                                </button>
                                {#if config.podeGerir === true}
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                    onclick={(e) => aoDetalhar({ informe: 'tipo', registro: t }, e.currentTarget as HTMLElement)}>
                                    Detalhes<span class="sr-only"> {t.name}</span>
                                </button>
                                {/if}
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-xs"
                                    onclick={() => (paraExcluir = t)}>
                                    Excluir<span class="sr-only"> {t.name}</span>
                                </button>
                            </td>
                        </TableBodyRow>
                    {/each}
                </tbody>
            </Table>
        </div>
        <Paginacao pagina={paginaMostrada} paginas={paginas} rotulo="modalidades de fluxo"
            aoMudar={(nova) => (pagina = nova)} />
    {/if}
</div>

<DialogoConfirmacao
    aberto={paraExcluir !== null}
    titulo="Excluir modalidade de fluxo"
    mensagem={`Excluir o tipo "${paraExcluir?.name ?? ''}"? A ação será registrada no histórico de auditoria e não pode ser desfeita.`}
    textoConfirmar="Excluir"
    aoConfirmar={excluir}
    aoCancelar={() => (paraExcluir = null)}
/>
