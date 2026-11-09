<script lang="ts">
    import { Table, TableBodyRow } from 'flowbite-svelte';
    /**
     * Cadastrados da etapa Legenda (§11).
     *
     * Mesmo desenho das demais listas: Editar (abre a etapa com o registro
     * carregado) e Excluir com confirmação. A coluna Usos mostra onde a legenda
     * aparece: motivo de ausência da lista de presença e/ou fato observado do
     * diário de instrução.
     */
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import { SEM_DATA } from '../lib/datas';
    import type { ConfigApp } from '../lib/mount';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import SelecaoLote from '../lib/SelecaoLote.svelte';
    import SelecaoCaixa from '../lib/SelecaoCaixa.svelte';
    import Paginacao from '../lib/Paginacao.svelte';
    import FiltroColuna from '../lib/FiltroColuna.svelte';
    import { casaFiltro } from '../lib/filtros';
    import { paginar, totalPaginas } from '../lib/paginar';
    import type { RegistroLegenda } from '../lib/types';

    let {
        config,
        versao = 0,
        aoEditar,
        aoErro,
        aoSucesso,
    }: {
        config: ConfigApp;
        versao?: number;
        aoEditar: (registro: RegistroLegenda) => void;
        aoErro: (mensagem: string) => void;
        aoSucesso: (mensagem: string) => void;
    } = $props();

    let registros = $state<RegistroLegenda[]>([]);
    let carregando = $state(true);
    let paraExcluir = $state<RegistroLegenda | null>(null);
    // Seleção em lote (§16): a exclusão dos marcados vai em uma chamada e uma
    // linha de auditoria.
    let selecionados = $state<number[]>([]);
    // Cadastrados paginados de 5 em 5 (§6).
    let pagina = $state(1);
    // Filtros por coluna da tabela de legendas.
    let filtroId = $state('');
    let filtroTitulo = $state('');
    let filtroDescricao = $state('');
    let filtroSigla = $state('');
    let filtroUsos = $state('');
    let filtrados = $derived(registros.filter((registro) => casaFiltro(String(registro.id), filtroId)
        && casaFiltro(registro.title, filtroTitulo)
        && casaFiltro(registro.description ?? '', filtroDescricao)
        && casaFiltro(registro.sigla ?? '', filtroSigla)
        && casaFiltro(usos(registro), filtroUsos)));
    let paginas = $derived(Math.max(1, totalPaginas(filtrados)));
    let paginaMostrada = $derived(Math.min(pagina, paginas));
    let visiveis = $derived(paginar(filtrados, pagina));

    /** Carrega as legendas cadastradas. */
    async function carregar(): Promise<void> {
        carregando = true;
        const r = await operationApi<{ registros: RegistroLegenda[] }>(config.apiUrl, config.sesskey,
            'legenda_listar');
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

    /** Exclui a legenda depois da confirmação. */
    async function excluir(): Promise<void> {
        if (!paraExcluir) return;
        const alvo = paraExcluir;
        paraExcluir = null;
        const r = await operationApi(config.apiUrl, config.sesskey, 'legenda_excluir',
            { id: alvo.id });
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        aoSucesso('Legenda excluída.');
    }

    /** Usos marcados na legenda, na ordem em que aparecem nas telas. */
    function usos(registro: RegistroLegenda): string {
        const lista: string[] = [];
        if (registro.motivoausencia) {
            lista.push('Motivo de ausência');
        }
        if (registro.fatoobservado) {
            lista.push('Fato observado');
        }
        return lista.length > 0 ? lista.join(', ') : SEM_DATA;
    }
</script>

<div aria-busy={carregando}>
    <SelecaoLote {config} entidade="legenda" itens={visiveis} bind:selecionados {aoErro} {aoSucesso} />
    {#if carregando}
        <p class="sys-muted" role="status">Carregando…</p>
    {:else if registros.length === 0}
        <p class="sys-vazio">Nenhuma legenda cadastrada.</p>
    {:else}
        <div class="gs-lista-tabela">
            <Table hoverable={true} striped={true} border={false}
                class="sys-tabela gs-cadastrados-tabela" aria-label="Cadastrados: Legenda">
                <thead>
                    <tr>
                        <th scope="col"><span class="sr-only">Seleção</span></th>
                        <th scope="col">ID</th>
                        <th scope="col">Título</th>
                        <th scope="col">Descrição</th>
                        <th scope="col">Sigla</th>
                        <th scope="col">Usos</th>
                        <th scope="col"><span class="sys-muted">Ações</span></th>
                    </tr>
                    <tr class="gs-filtros">
                        <th scope="col"><span class="sr-only">Filtros</span></th>
                        <FiltroColuna rotulo="ID" bind:valor={filtroId} />
                        <FiltroColuna rotulo="Título" bind:valor={filtroTitulo} />
                        <FiltroColuna rotulo="Descrição" bind:valor={filtroDescricao} />
                        <FiltroColuna rotulo="Sigla" bind:valor={filtroSigla} />
                        <FiltroColuna rotulo="Usos" bind:valor={filtroUsos} />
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
                    {#each visiveis as registro (registro.id)}
                        <TableBodyRow>
                            <td><SelecaoCaixa id={registro.id} rotulo={registro.title} bind:selecionados /></td>
                            <td><code title="Use Nome#id no CSV para desambiguar">{registro.id}</code></td>
                            <td>{registro.title}</td>
                            <td>{registro.description || SEM_DATA}</td>
                            <td>{registro.sigla || SEM_DATA}</td>
                            <td>{usos(registro)}</td>
                            <td class="gs-acoes">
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
        <Paginacao pagina={paginaMostrada} paginas={paginas} rotulo="legendas"
            aoMudar={(nova) => (pagina = nova)} />
    {/if}
</div>

<DialogoConfirmacao
    aberto={paraExcluir !== null}
    titulo="Excluir legenda"
    mensagem={`Excluir "${paraExcluir?.title ?? ''}"? A ação será registrada no histórico de auditoria e não pode ser desfeita.`}
    textoConfirmar="Excluir"
    aoConfirmar={excluir}
    aoCancelar={() => (paraExcluir = null)}
/>
