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
    import type { DadosDetalhe, ItemEstrutura } from '../lib/types';

    let {
        config,
        entidade,
        rotulo,
        versao = 0,
        aoEditar,
        aoErro,
        aoSucesso,
        aoDetalhar,
    }: {
        config: ConfigApp;
        entidade: 'setor' | 'ocupacao' | 'acao';
        rotulo: string;
        versao?: number;
        aoEditar: (item: ItemEstrutura) => void;
        aoErro: (mensagem: string) => void;
        aoSucesso: (mensagem: string) => void;
        aoDetalhar: (dados: DadosDetalhe, gatilho: HTMLElement) => void;
    } = $props();

    // Ação é feminino: as mensagens são escritas por entidade para não sair
    // "Nenhum ação cadastrada" nem "Ação excluído".
    const textoVazio: Record<'setor' | 'ocupacao' | 'acao', string> = {
        setor: 'Nenhum setor cadastrado.',
        ocupacao: 'Nenhuma ocupação cadastrada.',
        acao: 'Nenhuma ação cadastrada.',
    };
    const textoExcluido: Record<'setor' | 'ocupacao' | 'acao', string> = {
        setor: 'Setor excluído.',
        ocupacao: 'Ocupação excluída.',
        acao: 'Ação excluída.',
    };

    let itens = $state<ItemEstrutura[]>([]);
    let carregando = $state(true);
    let paraExcluir = $state<ItemEstrutura | null>(null);
    // Seleção em lote (§16): a entidade é a etapa ativa (setor, ocupação ou ação).
    let selecionados = $state<number[]>([]);
    let geracao = 0;
    // Filtros por coluna: cada campo casa com a coluna correspondente da tabela
    // da etapa aberta, sem diferenciar maiúsculas nem acentos.
    let filtroId = $state('');
    let filtroArquivado = $state('');
    let filtroTitulo = $state('');
    let filtroDescricao = $state('');
    let filtroSigla = $state('');
    let filtroCertificacoes = $state('');
    let filtroPerfis = $state('');
    let filtrados = $derived(itens.filter((item) => casaFiltro(String(item.id), filtroId)
        && casaFiltro(textoArquivado(item.arquivado), filtroArquivado)
        && casaFiltro(item.title, filtroTitulo)
        && casaFiltro(item.description ?? '', filtroDescricao)
        && casaFiltro(item.sigla ?? '', filtroSigla)
        && casaFiltro((item.certificacoes ?? []).join(', '), filtroCertificacoes)
        && casaFiltro((item.perfis ?? []).join(', '), filtroPerfis)));

    /** Zera os filtros: trocar de cadastro não herda o filtro da etapa anterior. */
    function limparFiltros(): void {
        filtroId = '';
        filtroArquivado = '';
        filtroTitulo = '';
        filtroDescricao = '';
        filtroSigla = '';
        filtroCertificacoes = '';
        filtroPerfis = '';
    }

    let entidadeAnterior = '';
    $effect(() => {
        // Trocar de cadastro começa sem os filtros da etapa anterior (um filtro
        // de setor esconderia as ocupações); a página e a seleção são da casca.
        if (entidadeAnterior === entidade) return;
        entidadeAnterior = entidade;
        limparFiltros();
    });

    async function carregar(): Promise<void> {
        const minha = ++geracao;
        carregando = true;
        const r = await operationApi<{
            setores: ItemEstrutura[];
            ocupacoes: ItemEstrutura[];
            acoes: ItemEstrutura[];
        }>(
            config.apiUrl, config.sesskey, 'estrutura_listar',
        );
        if (minha !== geracao) return;
        carregando = false;
        if (r.ok) {
            itens = entidade === 'setor' ? r.setores : entidade === 'ocupacao' ? r.ocupacoes : r.acoes;
        } else {
            aoErro(r.error);
        }
    }

    async function excluir(): Promise<void> {
        const alvo = paraExcluir;
        paraExcluir = null;
        if (!alvo) return;
        const r = await operationApi(config.apiUrl, config.sesskey, 'estrutura_excluir', {
            entidade,
            id: alvo.id,
        });
        if (r.ok) {
            aoSucesso(textoExcluido[entidade]);
        } else {
            aoErro(r.error);
        }
    }

    $effect(() => {
        void versao;
        untrack(carregar);
    });
</script>

<BotaoExportar {config} {entidade} {aoErro} />

<ListaPaginada
    {config}
    {entidade}
    ariaLabel={`Cadastrados: ${rotulo}`}
    rotulo={rotulo.toLowerCase()}
    {carregando}
    total={itens.length}
    itens={filtrados}
    colspan={entidade === 'setor' ? 6 : entidade === 'ocupacao' ? 7 : 4}
    chave={entidade}
    vazio={textoVazio[entidade]}
    bind:selecionados
    {aoErro}
    {aoSucesso}
>
    {#snippet cabecalho()}
        <tr>
            <th scope="col"><span class="sr-only">Seleção</span></th>
            <th scope="col">ID</th>
            <th scope="col">Título</th>
            {#if entidade !== 'acao'}
                <th scope="col">Descrição</th>
            {/if}
            {#if entidade === 'setor'}
                <th scope="col">Sigla</th>
            {/if}
            {#if entidade === 'ocupacao'}
                <th scope="col">Certificações</th>
                <th scope="col">Perfis por competências</th>
            {/if}
            <th scope="col">Arquivado</th>
            <th scope="col"><span class="sys-muted">Ações</span></th>
        </tr>
        <tr class="gs-filtros">
            <th scope="col"><span class="sr-only">Filtros</span></th>
            <FiltroColuna rotulo="ID" bind:valor={filtroId} />
            <FiltroColuna rotulo="Título" bind:valor={filtroTitulo} />
            {#if entidade !== 'acao'}
                <FiltroColuna rotulo="Descrição" bind:valor={filtroDescricao} />
            {/if}
            {#if entidade === 'setor'}
                <FiltroColuna rotulo="Sigla" bind:valor={filtroSigla} />
            {/if}
            {#if entidade === 'ocupacao'}
                <FiltroColuna rotulo="Certificações" bind:valor={filtroCertificacoes} />
                <FiltroColuna rotulo="Perfis" bind:valor={filtroPerfis} />
            {/if}
            <FiltroColuna rotulo="Arquivado" bind:valor={filtroArquivado} />
            <th scope="col"><span class="sr-only">Sem filtro em ações</span></th>
        </tr>
    {/snippet}

    {#snippet linha(item)}
        <TableBodyRow>
            <td><SelecaoCaixa id={item.id} rotulo={item.title} bind:selecionados /></td>
            <td><code title="Use Nome#id no CSV para desambiguar">{item.id}</code></td>
            <td>{item.title}</td>
            {#if entidade !== 'acao'}
                <td>{item.description || SEM_DATA}</td>
            {/if}
            {#if entidade === 'setor'}
                <td>{item.sigla || SEM_DATA}</td>
            {/if}
            {#if entidade === 'ocupacao'}
                <td>{(item.certificacoes ?? []).length > 0
                    ? (item.certificacoes ?? []).join(', ') : SEM_DATA}</td>
                <td>{(item.perfis ?? []).length > 0
                    ? (item.perfis ?? []).join(', ') : SEM_DATA}</td>
            {/if}
            <td>{textoArquivado(item.arquivado)}</td>
            <td class="gs-acoes">
                <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                    onclick={() => aoEditar(item)}>
                    Editar<span class="sr-only"> {item.name}</span>
                </button>
                {#if config.podeGerir === true}
                <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                    onclick={(e) => aoDetalhar({ entidade, registro: item }, e.currentTarget as HTMLElement)}>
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
    titulo={`Excluir ${rotulo.toLowerCase()}`}
    mensagem={paraExcluir ? `Excluir "${paraExcluir.name}"? Esta ação não pode ser desfeita.` : ''}
    textoConfirmar="Excluir"
    aoConfirmar={excluir}
    aoCancelar={() => (paraExcluir = null)}
/>
