<script lang="ts">
    import { TableBodyRow } from 'flowbite-svelte';
    /**
     * Cadastrados da etapa Modalidade de legenda (§11).
     *
     * Mesmo desenho das demais listas: Editar e Excluir com confirmação. A
     * categoria em uso por uma legenda não é excluída; a mensagem vem do
     * serviço. A paginação e a casca da tabela vêm de `lib/ListaPaginada.svelte`.
     */
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import { SEM_DATA } from '../lib/datas';
    import { textoArquivado } from '../lib/arquivado';
    import type { ConfigApp } from '../lib/mount';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import ListaPaginada from '../lib/ListaPaginada.svelte';
    import FiltroColuna from '../lib/FiltroColuna.svelte';
    import { casaFiltro } from '../lib/filtros';
    import type { CategoriaLegenda } from '../lib/types';

    let {
        config,
        versao = 0,
        aoEditar,
        aoErro,
        aoSucesso,
    }: {
        config: ConfigApp;
        versao?: number;
        aoEditar: (registro: CategoriaLegenda) => void;
        aoErro: (mensagem: string) => void;
        aoSucesso: (mensagem: string) => void;
    } = $props();

    let registros = $state<CategoriaLegenda[]>([]);
    let carregando = $state(true);
    let paraExcluir = $state<CategoriaLegenda | null>(null);
    let filtroId = $state('');
    let filtroTitulo = $state('');
    let filtroDescricao = $state('');
    let filtroSigla = $state('');
    let filtroArquivado = $state('');
    let filtrados = $derived(registros.filter((registro) => casaFiltro(String(registro.id), filtroId)
        && casaFiltro(registro.title, filtroTitulo)
        && casaFiltro(registro.description ?? '', filtroDescricao)
        && casaFiltro(registro.sigla ?? '', filtroSigla)
        && casaFiltro(textoArquivado(registro.arquivado), filtroArquivado)));

    /** Carrega as categorias cadastradas. */
    async function carregar(): Promise<void> {
        carregando = true;
        const r = await operationApi<{ registros: CategoriaLegenda[] }>(config.apiUrl, config.sesskey,
            'legenda_categoria_listar');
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

    /** Exclui a categoria depois da confirmação. */
    async function excluir(): Promise<void> {
        if (!paraExcluir) return;
        const alvo = paraExcluir;
        paraExcluir = null;
        const r = await operationApi(config.apiUrl, config.sesskey, 'legenda_categoria_excluir',
            { id: alvo.id });
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        aoSucesso('Modalidade de legenda excluída.');
    }
</script>

<ListaPaginada
    {config}
    ariaLabel="Cadastrados: Modalidade de legenda"
    rotulo="modalidades de legenda"
    {carregando}
    total={registros.length}
    itens={filtrados}
    colspan={6}
    chave={versao}
    vazio="Nenhuma modalidade de legenda cadastrada."
    {aoErro}
    {aoSucesso}
>
    {#snippet cabecalho()}
        <tr>
            <th scope="col">ID</th>
            <th scope="col">Título</th>
            <th scope="col">Descrição</th>
            <th scope="col">Sigla</th>
            <th scope="col">Arquivado</th>
            <th scope="col"><span class="sys-muted">Ações</span></th>
        </tr>
        <tr class="gs-filtros">
            <FiltroColuna rotulo="ID" bind:valor={filtroId} />
            <FiltroColuna rotulo="Título" bind:valor={filtroTitulo} />
            <FiltroColuna rotulo="Descrição" bind:valor={filtroDescricao} />
            <FiltroColuna rotulo="Sigla" bind:valor={filtroSigla} />
            <FiltroColuna rotulo="Arquivado" bind:valor={filtroArquivado} />
            <th scope="col"><span class="sr-only">Sem filtro em ações</span></th>
        </tr>
    {/snippet}

    {#snippet linha(registro)}
        <TableBodyRow>
            <td><code title="Use Nome#id no CSV para desambiguar">{registro.id}</code></td>
            <td>{registro.title}</td>
            <td>{registro.description || SEM_DATA}</td>
            <td>{registro.sigla || SEM_DATA}</td>
            <td>{textoArquivado(registro.arquivado)}</td>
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
    {/snippet}
</ListaPaginada>

<DialogoConfirmacao
    aberto={paraExcluir !== null}
    titulo="Excluir modalidade de legenda"
    mensagem={`Excluir "${paraExcluir?.title ?? ''}"? A ação será registrada no histórico de auditoria e não pode ser desfeita.`}
    textoConfirmar="Excluir"
    aoConfirmar={excluir}
    aoCancelar={() => (paraExcluir = null)}
/>
