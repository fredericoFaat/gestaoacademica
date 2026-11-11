<script lang="ts">
    import { TableBodyRow } from 'flowbite-svelte';
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import { SEM_DATA } from '../lib/datas';
    import { textoArquivado } from '../lib/arquivado';
    import type { ConfigApp } from '../lib/mount';
    import BotaoExportar from '../lib/BotaoExportar.svelte';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import ListaPaginada from '../lib/ListaPaginada.svelte';
    import SelecaoCaixa from '../lib/SelecaoCaixa.svelte';
    import FiltroColuna from '../lib/FiltroColuna.svelte';
    import { casaFiltro } from '../lib/filtros';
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
    // Filtros por coluna: cada campo casa com a coluna da tabela e a paginação
    // passa a valer sobre o resultado filtrado.
    let filtroId = $state('');
    let filtroArquivado = $state('');
    let filtroTitulo = $state('');
    let filtroDescricao = $state('');
    let filtroOcupacoes = $state('');
    let filtroCompetencias = $state('');
    let filtrados = $derived(itens.filter((item) => casaFiltro(String(item.id), filtroId)
        && casaFiltro(textoArquivado(item.arquivado), filtroArquivado)
        && casaFiltro(item.title, filtroTitulo)
        && casaFiltro(item.description ?? '', filtroDescricao)
        && casaFiltro(item.ocupacoes.join(', '), filtroOcupacoes)
        && casaFiltro(item.competencias.join(', '), filtroCompetencias)));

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

<BotaoExportar {config} entidade="contexto" {aoErro} />

<ListaPaginada
    {config}
    entidade="contexto"
    ariaLabel="Cadastrados: Contexto ocupacional"
    rotulo="contextos ocupacionais"
    {carregando}
    total={itens.length}
    itens={filtrados}
    colspan={8}
    chave={versao}
    vazio="Nenhum contexto ocupacional cadastrado."
    bind:selecionados
    {aoErro}
    {aoSucesso}
>
    {#snippet cabecalho()}
        <tr>
            <th scope="col"><span class="sr-only">Seleção</span></th>
            <th scope="col">ID</th>
            <th scope="col">Título</th>
            <th scope="col">Descrição</th>
            <th scope="col">Ocupações</th>
            <th scope="col">Competências</th>
            <th scope="col">Arquivado</th>
            <th scope="col"><span class="sys-muted">Ações</span></th>
        </tr>
        <tr class="gs-filtros">
            <th scope="col"><span class="sr-only">Filtros</span></th>
            <FiltroColuna rotulo="ID" bind:valor={filtroId} />
            <FiltroColuna rotulo="Título" bind:valor={filtroTitulo} />
            <FiltroColuna rotulo="Descrição" bind:valor={filtroDescricao} />
            <FiltroColuna rotulo="Ocupações" bind:valor={filtroOcupacoes} />
            <FiltroColuna rotulo="Competências" bind:valor={filtroCompetencias} />
            <FiltroColuna rotulo="Arquivado" bind:valor={filtroArquivado} />
            <th scope="col"><span class="sr-only">Sem filtro em ações</span></th>
        </tr>
    {/snippet}

    {#snippet linha(item)}
        <TableBodyRow>
            <td><SelecaoCaixa id={item.id} rotulo={item.title} bind:selecionados /></td>
            <td><code title="Use Nome#id no CSV para desambiguar">{item.id}</code></td>
            <td>{item.title}</td>
            <td>{item.description || SEM_DATA}</td>
            <td>{item.ocupacoes.length > 0 ? item.ocupacoes.join(', ') : SEM_DATA}</td>
            <td>{item.competencias.length > 0 ? item.competencias.join(', ') : SEM_DATA}</td>
            <td>{textoArquivado(item.arquivado)}</td>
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
    {/snippet}
</ListaPaginada>

<DialogoConfirmacao
    aberto={paraExcluir !== null}
    titulo="Excluir contexto ocupacional"
    mensagem={paraExcluir ? `Excluir "${paraExcluir.name}"? Esta ação não pode ser desfeita.` : ''}
    textoConfirmar="Excluir"
    aoConfirmar={excluir}
    aoCancelar={() => (paraExcluir = null)}
/>
