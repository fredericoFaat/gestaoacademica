<script lang="ts">
    import { Table, TableBodyRow } from 'flowbite-svelte';
    /**
     * Cadastrados da Configuração cognitiva (fase 2 do modelo de perfis).
     *
     * Mesmo desenho das demais listas (§6/§16): seleção em lote, filtros por
     * coluna, 5 por página, Detalhes (somente leitura), Editar e Excluir com
     * confirmação. A coluna Funções mostra a sigla e a parte de cada peso.
     */
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import { SEM_DATA } from '../lib/datas';
    import { textoArquivado } from '../lib/arquivado';
    import type { ConfigApp } from '../lib/mount';
    import type { ConfiguracaoCognitiva, FuncaoConfiguracao } from '../lib/types';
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
        aoDetalhar: (registro: ConfiguracaoCognitiva, gatilho: HTMLElement) => void;
        aoEditar: (registro: ConfiguracaoCognitiva) => void;
        aoErro: (mensagem: string) => void;
        aoSucesso: (mensagem: string) => void;
    } = $props();

    let registros = $state<ConfiguracaoCognitiva[]>([]);
    let carregando = $state(true);
    let paraExcluir = $state<ConfiguracaoCognitiva | null>(null);
    let selecionados = $state<number[]>([]);
    let pagina = $state(1);
    let filtroId = $state('');
    let filtroTitulo = $state('');
    let filtroSigla = $state('');
    let filtroFuncoes = $state('');
    let filtroArquivado = $state('');

    function textoFuncoes(funcoes: FuncaoConfiguracao[]): string {
        return funcoes.map((f) => `${f.sigla || f.title} ${f.percentual.toLocaleString('pt-BR', { maximumFractionDigits: 1 })}%`)
            .join(' · ');
    }

    let filtrados = $derived(registros.filter((registro) => casaFiltro(String(registro.id), filtroId)
        && casaFiltro(registro.title, filtroTitulo)
        && casaFiltro(registro.sigla ?? '', filtroSigla)
        && casaFiltro(`${textoFuncoes(registro.funcoes)} ${registro.funcoes.map((f) => f.title).join(' ')}`, filtroFuncoes)
        && casaFiltro(textoArquivado(registro.arquivado), filtroArquivado)));
    let paginas = $derived(Math.max(1, totalPaginas(filtrados)));
    let paginaMostrada = $derived(Math.min(pagina, paginas));
    let visiveis = $derived(paginar(filtrados, pagina));

    async function carregar(): Promise<void> {
        carregando = true;
        const r = await operationApi<{ registros: ConfiguracaoCognitiva[] }>(config.apiUrl, config.sesskey,
            'configuracao_cognitiva_listar');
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
        const r = await operationApi(config.apiUrl, config.sesskey, 'configuracao_cognitiva_excluir', { id: alvo.id });
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        aoSucesso('Configuração cognitiva excluída.');
    }
</script>

<div aria-busy={carregando}>
    <SelecaoLote {config} entidade="configuracao_cognitiva" itens={visiveis} bind:selecionados {aoErro} {aoSucesso} />
    {#if carregando}
        <p class="sys-muted" role="status">Carregando…</p>
    {:else if registros.length === 0}
        <p class="sys-vazio">Nenhuma configuração cognitiva cadastrada.</p>
    {:else}
        <div class="gs-lista-tabela">
            <Table hoverable={true} striped={true} border={false}
                class="sys-tabela gs-cadastrados-tabela" aria-label="Cadastrados: Configuração cognitiva">
                <thead>
                    <tr>
                        <th scope="col"><span class="sr-only">Seleção</span></th>
                        <th scope="col">ID</th>
                        <th scope="col">Título</th>
                        <th scope="col">Sigla</th>
                        <th scope="col">Funções (parte do peso)</th>
                        <th scope="col">Arquivado</th>
                        <th scope="col"><span class="sys-muted">Ações</span></th>
                    </tr>
                    <tr class="gs-filtros">
                        <th scope="col"><span class="sr-only">Filtros</span></th>
                        <FiltroColuna rotulo="ID" bind:valor={filtroId} />
                        <FiltroColuna rotulo="Título" bind:valor={filtroTitulo} />
                        <FiltroColuna rotulo="Sigla" bind:valor={filtroSigla} />
                        <FiltroColuna rotulo="Funções" bind:valor={filtroFuncoes} />
                        <FiltroColuna rotulo="Arquivado" bind:valor={filtroArquivado} />
                        <th scope="col"><span class="sr-only">Sem filtro em ações</span></th>
                    </tr>
                </thead>
                <tbody>
                    {#if visiveis.length === 0}
                        <tr>
                            <td colspan="7" class="sys-muted gs-filtro-vazio">Nenhum registro encontrado com os filtros.</td>
                        </tr>
                    {/if}
                    {#each visiveis as registro (registro.id)}
                        <TableBodyRow>
                            <td><SelecaoCaixa id={registro.id} rotulo={registro.title} bind:selecionados /></td>
                            <td><code title="Use Título#id no CSV para desambiguar">{registro.id}</code></td>
                            <td>{registro.title}</td>
                            <td>{registro.sigla || SEM_DATA}</td>
                            <td>{registro.funcoes.length ? textoFuncoes(registro.funcoes) : SEM_DATA}</td>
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
        <Paginacao pagina={paginaMostrada} paginas={paginas} rotulo="configurações cognitivas"
            aoMudar={(nova) => (pagina = nova)} />
    {/if}
</div>

<DialogoConfirmacao
    aberto={paraExcluir !== null}
    titulo="Excluir configuração cognitiva"
    mensagem={`Excluir "${paraExcluir?.title ?? ''}"? A ação será registrada no histórico de auditoria e não pode ser desfeita.`}
    textoConfirmar="Excluir"
    aoConfirmar={excluir}
    aoCancelar={() => (paraExcluir = null)}
/>
