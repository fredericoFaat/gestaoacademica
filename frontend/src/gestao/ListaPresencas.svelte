<script lang="ts">
    import { Table, TableBodyRow } from 'flowbite-svelte';
    import Selo from '../lib/ui/Selo.svelte';
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import { SEM_DATA, dataHora } from '../lib/datas';
    import { rotuloTipoEtapa } from '../lib/fluxo';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import BotaoExportar from '../lib/BotaoExportar.svelte';
    import SelecaoLote from '../lib/SelecaoLote.svelte';
    import SelecaoCaixa from '../lib/SelecaoCaixa.svelte';
    import Paginacao from '../lib/Paginacao.svelte';
    import FiltroColuna from '../lib/FiltroColuna.svelte';
    import { casaFiltro } from '../lib/filtros';
    import { paginar, totalPaginas } from '../lib/paginar';
    import type { DadosDetalhe, ListaPresencaResumo } from '../lib/types';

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
        /** Abre a lista no formulário para edição (só a gestão). */
        aoEditar?: (lista: ListaPresencaResumo) => void;
    } = $props();

    let listas = $state<ListaPresencaResumo[]>([]);
    let carregando = $state(true);
    let paraExcluir = $state<ListaPresencaResumo | null>(null);
    // Seleção em lote (§16): a lista é identificada pelo `enqueteid`, que é o id
    // que a exclusão do serviço recebe.
    let selecionados = $state<number[]>([]);
    // Filtros por coluna da tabela de listas de presença.
    let filtro = $state({ id: '', titulo: '', projeto: '', curso: '', discentes: '', situacao: '', etapa: '' });
    /** Texto da coluna Situação, o mesmo selo da célula. */
    function situacao(lista: ListaPresencaResumo): string {
        return lista.arquivado ? 'Arquivada' : 'Em andamento';
    }

    /** Texto da coluna Etapa atual, o mesmo desenhado na célula. */
    function etapaAtual(lista: ListaPresencaResumo): string {
        return lista.etapaatual
            ? `${rotuloTipoEtapa(lista.etapaatual.tipo)} com ${lista.etapaatual.usuario}`
            : 'Fluxo concluído';
    }

    let filtrados = $derived(listas.filter((lista) =>
        casaFiltro(String(lista.id), filtro.id)
        && casaFiltro(lista.name || lista.title, filtro.titulo)
        && casaFiltro(lista.projetonome ?? '', filtro.projeto)
        && casaFiltro(lista.cursonome ?? '', filtro.curso)
        && casaFiltro(String(lista.estudantes), filtro.discentes)
        && casaFiltro(situacao(lista), filtro.situacao)
        && casaFiltro(etapaAtual(lista), filtro.etapa)));
    let itensSelecao = $derived(filtrados.map((lista) => ({
        id: lista.enqueteid,
        title: lista.name || lista.title,
    })));
    // Cadastrados paginados de 5 em 5 (§6).
    let pagina = $state(1);
    let paginas = $derived(totalPaginas(filtrados));
    let paginaMostrada = $derived(Math.min(pagina, paginas));
    let visiveis = $derived(paginar(filtrados, pagina));
    let visiveisSelecao = $derived(paginar(itensSelecao, pagina));

    async function carregar(): Promise<void> {
        carregando = true;
        const r = await operationApi<{ listas: ListaPresencaResumo[] }>(
            config.apiUrl, config.sesskey, 'lista_presenca_listar',
        );
        carregando = false;
        if (r.ok) {
            listas = r.listas;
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
        const r = await operationApi(config.apiUrl, config.sesskey, 'lista_presenca_excluir', {
            entidade: 'lista',
            id: alvo.enqueteid,
        });
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        aoSucesso('Lista de presença excluída.');
    }
</script>

<div aria-busy={carregando}>
    <!-- O CSV sai com todas as listas e todas as legendas (motivos de ausência):
         a exportação não tem recorte por legenda. -->
    <BotaoExportar {config} entidade="lista_presenca" {aoErro} />
    <SelecaoLote {config} entidade="lista_presenca" itens={visiveisSelecao} bind:selecionados {aoErro} {aoSucesso} />
    {#if carregando}
        <p class="sys-muted" role="status">Carregando…</p>
    {:else if listas.length === 0}
        <p class="sys-vazio">Nenhuma lista de presença encaminhada.</p>
    {:else}
        <div class="gs-lista-tabela">
            <Table hoverable={true} striped={true} border={false}
                class="sys-tabela gs-cadastrados-tabela" aria-label="Cadastrados: Lista de presença">
                <thead>
                    <tr>
                        <th scope="col"><span class="sr-only">Seleção</span></th>
                        <th scope="col">ID</th>
                        <th scope="col">Título</th>
                        <th scope="col">Projeto</th>
                        <th scope="col">Curso</th>
                        <th scope="col">Discentes</th>
                        <th scope="col">Situação</th>
                        <th scope="col">Etapa atual</th>
                        <th scope="col">Ações</th>
                    </tr>
                        <tr class="gs-filtros">
                            <th scope="col"><span class="sr-only">Filtros</span></th>
                            <FiltroColuna rotulo="ID" bind:valor={filtro.id} />
                            <FiltroColuna rotulo="Título" bind:valor={filtro.titulo} />
                            <FiltroColuna rotulo="Projeto" bind:valor={filtro.projeto} />
                            <FiltroColuna rotulo="Curso" bind:valor={filtro.curso} />
                            <FiltroColuna rotulo="Discentes" bind:valor={filtro.discentes} />
                            <FiltroColuna rotulo="Situação" bind:valor={filtro.situacao} />
                            <FiltroColuna rotulo="Etapa atual" bind:valor={filtro.etapa} />
                            <th scope="col"><span class="sr-only">Sem filtro em ações</span></th>
                        </tr>
                </thead>
                <tbody>
                    {#if visiveis.length === 0}
                        <tr>
                            <td colspan="9" class="sys-muted gs-filtro-vazio">
                                Nenhuma lista de presença encontrada com os filtros.
                            </td>
                        </tr>
                    {/if}
                    {#each visiveis as lista (lista.enqueteid)}
                        <TableBodyRow>
                            <td><SelecaoCaixa id={lista.enqueteid} rotulo={lista.name || lista.title} bind:selecionados /></td>
                            <td><code title="Use Nome#id no CSV para desambiguar">{lista.id}</code></td>
                            <td>{lista.name || lista.title}</td>
                            <td>{lista.projetonome || SEM_DATA}</td>
                            <td>{lista.cursonome || SEM_DATA}</td>
                            <td>{lista.estudantes}</td>
                            <td>
                                <Selo tom={lista.arquivado ? 'sucesso' : 'aviso'}>
                                    {lista.arquivado ? 'Arquivada' : 'Em andamento'}
                                </Selo>
                                <div class="sys-muted">Enviada em {dataHora(lista.timecreated)}</div>
                            </td>
                            <td>{etapaAtual(lista)}</td>
                            <td class="gs-acoes">
                                {#if config.podeGerir === true && aoEditar}
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                    onclick={() => aoEditar?.(lista)}>
                                    Editar<span class="sr-only"> {lista.name || lista.title}</span>
                                </button>
                                {/if}
                                {#if config.podeGerir === true}
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                    onclick={(e) => aoDetalhar(
                                        { listapresenca: 'lista', registro: lista }, e.currentTarget as HTMLElement)}>
                                    Detalhes<span class="sr-only"> {lista.name || lista.title}</span>
                                </button>
                                {/if}
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-xs"
                                    onclick={() => (paraExcluir = lista)}>
                                    Excluir<span class="sr-only"> {lista.name || lista.title}</span>
                                </button>
                            </td>
                        </TableBodyRow>
                    {/each}
                </tbody>
            </Table>
        </div>
        <Paginacao pagina={paginaMostrada} paginas={paginas} rotulo="listas de presença"
            aoMudar={(nova) => (pagina = nova)} />
    {/if}
</div>

<DialogoConfirmacao
    aberto={paraExcluir !== null}
    titulo="Excluir lista de presença"
    mensagem={`Excluir a lista "${paraExcluir?.name ?? ''}"? A ação será registrada no histórico de auditoria e não pode ser desfeita.`}
    textoConfirmar="Excluir"
    aoConfirmar={excluir}
    aoCancelar={() => (paraExcluir = null)}
/>
