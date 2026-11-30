<script lang="ts">
    import { Table, TableBodyRow } from 'flowbite-svelte';
    /**
     * Cadastrados da Característica social.
     *
     * Mesmo desenho das demais listas (§6/§16): seleção em lote, filtros por
     * coluna, 5 por página, Detalhes (somente leitura), Editar e Excluir com
     * confirmação. A coluna Perguntas mostra quantas perguntas de escala a avaliam.
     */
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import { SEM_DATA } from '../lib/datas';
    import { textoArquivado } from '../lib/arquivado';
    import type { ConfigApp } from '../lib/mount';
    import type { CaracteristicaSocial } from '../lib/types';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import SelecaoLote from '../lib/SelecaoLote.svelte';
    import SelecaoCaixa from '../lib/SelecaoCaixa.svelte';
    import Paginacao from '../lib/Paginacao.svelte';
    import FiltroColuna from '../lib/FiltroColuna.svelte';
    import { casaFiltro } from '../lib/filtros';
    import { paginar, totalPaginas } from '../lib/paginar';

    let {
        config,
        versao = 0,
        aoDetalhar,
        aoEditar,
        aoErro,
        aoSucesso,
    }: {
        config: ConfigApp;
        versao?: number;
        aoDetalhar: (registro: CaracteristicaSocial, gatilho: HTMLElement) => void;
        aoEditar: (registro: CaracteristicaSocial) => void;
        aoErro: (mensagem: string) => void;
        aoSucesso: (mensagem: string) => void;
    } = $props();

    let registros = $state<CaracteristicaSocial[]>([]);
    let carregando = $state(true);
    let paraExcluir = $state<CaracteristicaSocial | null>(null);
    let selecionados = $state<number[]>([]);
    let pagina = $state(1);
    let filtroId = $state('');
    let filtroTitulo = $state('');
    let filtroSigla = $state('');
    let filtroDescricao = $state('');
    let filtroArquivado = $state('');

    let filtrados = $derived(registros.filter((registro) => casaFiltro(String(registro.id), filtroId)
        && casaFiltro(registro.title, filtroTitulo)
        && casaFiltro(registro.sigla ?? '', filtroSigla)
        && casaFiltro(registro.description ?? '', filtroDescricao)
        && casaFiltro(textoArquivado(registro.arquivado), filtroArquivado)));
    let paginas = $derived(Math.max(1, totalPaginas(filtrados)));
    let paginaMostrada = $derived(Math.min(pagina, paginas));
    let visiveis = $derived(paginar(filtrados, pagina));

    async function carregar(): Promise<void> {
        carregando = true;
        const r = await operationApi<{ registros: CaracteristicaSocial[] }>(config.apiUrl, config.sesskey,
            'caracteristica_social_listar');
        carregando = false;
        if (r.ok) {
            registros = r.registros;
        } else {
            aoErro(r.error);
        }
    }

    $effect(() => {
        void versao;
        untrack(carregar);
    });

    async function excluir(): Promise<void> {
        if (!paraExcluir) return;
        const alvo = paraExcluir;
        paraExcluir = null;
        const r = await operationApi(config.apiUrl, config.sesskey, 'caracteristica_social_excluir', { id: alvo.id });
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        aoSucesso('Característica social excluída.');
    }
</script>

<div aria-busy={carregando}>
    <SelecaoLote {config} entidade="caracteristica_social" itens={visiveis} bind:selecionados {aoErro} {aoSucesso} />
    {#if carregando}
        <p class="sys-muted" role="status">Carregando…</p>
    {:else if registros.length === 0}
        <p class="sys-vazio">Nenhuma característica social cadastrada.</p>
    {:else}
        <div class="gs-lista-tabela">
            <Table hoverable={true} striped={true} border={false}
                class="sys-tabela gs-cadastrados-tabela" aria-label="Cadastrados: Característica social">
                <thead>
                    <tr>
                        <th scope="col"><span class="sr-only">Seleção</span></th>
                        <th scope="col">ID</th>
                        <th scope="col">Título</th>
                        <th scope="col">Sigla</th>
                        <th scope="col">Descrição</th>
                        <th scope="col">Perguntas</th>
                        <th scope="col">Arquivado</th>
                        <th scope="col"><span class="sys-muted">Ações</span></th>
                    </tr>
                    <tr class="gs-filtros">
                        <th scope="col"><span class="sr-only">Filtros</span></th>
                        <FiltroColuna rotulo="ID" bind:valor={filtroId} />
                        <FiltroColuna rotulo="Título" bind:valor={filtroTitulo} />
                        <FiltroColuna rotulo="Sigla" bind:valor={filtroSigla} />
                        <FiltroColuna rotulo="Descrição" bind:valor={filtroDescricao} />
                        <th scope="col"><span class="sr-only">Sem filtro em perguntas</span></th>
                        <FiltroColuna rotulo="Arquivado" bind:valor={filtroArquivado} />
                        <th scope="col"><span class="sr-only">Sem filtro em ações</span></th>
                    </tr>
                </thead>
                <tbody>
                    {#if visiveis.length === 0}
                        <tr>
                            <td colspan="8" class="sys-muted gs-filtro-vazio">Nenhum registro encontrado com os filtros.</td>
                        </tr>
                    {/if}
                    {#each visiveis as registro (registro.id)}
                        <TableBodyRow>
                            <td><SelecaoCaixa id={registro.id} rotulo={registro.title} bind:selecionados /></td>
                            <td><code title="Use Título#id no CSV para desambiguar">{registro.id}</code></td>
                            <td>{registro.title}</td>
                            <td>{registro.sigla || SEM_DATA}</td>
                            <td>{registro.description || SEM_DATA}</td>
                            <td>{registro.perguntas ?? 0}</td>
                            <td>{textoArquivado(registro.arquivado)}</td>
                            <td class="gs-acoes">
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                    onclick={(evento) => aoDetalhar(registro, evento.currentTarget)}>
                                    Detalhes<span class="sr-only"> {registro.title}</span>
                                </button>
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                    onclick={() => aoEditar(registro)}>
                                    Editar<span class="sr-only"> {registro.title}</span>
                                </button>
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-xs"
                                    onclick={() => (paraExcluir = registro)}>
                                    Excluir<span class="sr-only"> {registro.title}</span>
                                </button>
                            </td>
                        </TableBodyRow>
                    {/each}
                </tbody>
            </Table>
        </div>
        <Paginacao pagina={paginaMostrada} paginas={paginas} rotulo="características sociais"
            aoMudar={(nova) => (pagina = nova)} />
    {/if}
</div>

<DialogoConfirmacao
    aberto={paraExcluir !== null}
    titulo="Excluir característica social"
    mensagem={`Excluir "${paraExcluir?.title ?? ''}"? A ação será registrada no histórico de auditoria e não pode ser desfeita.`}
    textoConfirmar="Excluir"
    aoConfirmar={excluir}
    aoCancelar={() => (paraExcluir = null)}
/>
