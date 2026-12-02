<script lang="ts">
    import { Table, TableBodyRow } from 'flowbite-svelte';
    /**
     * Cadastrados da etapa Modalidade de informe (§11).
     *
     * Mesmo desenho das demais listas, com **Exportar CSV**: a modalidade é o tipo de
     * fluxo (a fila do informe) e os campos do formulário. Editar abre
     * a etapa com o registro carregado; Excluir pede confirmação e a API recusa
     * modalidade em uso.
     */
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import { SEM_DATA } from '../lib/datas';
    import { textoArquivado } from '../lib/arquivado';
    import type { ConfigApp } from '../lib/mount';
    import Paginacao from '../lib/Paginacao.svelte';
    import BotaoExportar from '../lib/BotaoExportar.svelte';
    import Selo from '../lib/ui/Selo.svelte';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import SelecaoLote from '../lib/SelecaoLote.svelte';
    import SelecaoCaixa from '../lib/SelecaoCaixa.svelte';
    import FiltroColuna from '../lib/FiltroColuna.svelte';
    import { casaFiltro } from '../lib/filtros';
    import { rotulosPerfis } from '../lib/perfis';
    import type { DadosDetalhe, ModalidadeInforme } from '../lib/types';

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
        /** Abre a etapa Modalidade com o registro carregado. */
        aoEditar: (modalidade: ModalidadeInforme) => void;
        aoErro: (mensagem: string) => void;
        aoSucesso: (mensagem: string) => void;
        aoDetalhar: (dados: DadosDetalhe, gatilho: HTMLElement) => void;
    } = $props();

    let modalidades = $state<ModalidadeInforme[]>([]);
    let carregando = $state(true);
    let paraExcluir = $state<ModalidadeInforme | null>(null);
    // Seleção em lote (§16): modalidade em uso continua recusada pela exclusão.
    let selecionados = $state<number[]>([]);

    /** Paginação da lista: 5 modalidades por página, como o Avisos da Caixa. */
    const POR_PAGINA = 5;
    let pagina = $state(1);
    // Filtros por coluna da tabela de modalidades de informe.
    let filtroId = $state('');
    let filtroArquivado = $state('');
    let filtroTitulo = $state('');
    let filtroFluxo = $state('');
    let filtroChecklist = $state('');
    let filtroCampos = $state('');
    let filtroNatureza = $state('');
    /** Tipo da modalidade, como na célula: Formulário ou Enquete. */
    function textoNatureza(modalidade: ModalidadeInforme): string {
        return modalidade.natureza === 'enquete' ? 'Enquete' : 'Formulário';
    }
    let filtroPerfis = $state('');
    let filtroPessoal = $state('');
    /** Informações pessoais (§11): o conteúdo fica com o acompanhante e os perfis. */
    function textoPessoal(modalidade: ModalidadeInforme): string {
        return modalidade.pessoal ? 'Sim' : 'Não';
    }
    let filtrados = $derived(modalidades.filter((modalidade) => casaFiltro(String(modalidade.id), filtroId)
        && casaFiltro(textoArquivado(modalidade.arquivado), filtroArquivado)
        && casaFiltro(modalidade.title, filtroTitulo)
        && casaFiltro(modalidade.tiponome ?? '', filtroFluxo)
        && casaFiltro(modalidade.checklistnome ?? '', filtroChecklist)
        && casaFiltro(textoCampos(modalidade), filtroCampos)
        && casaFiltro(textoNatureza(modalidade), filtroNatureza)
        && casaFiltro(rotulosPerfis(modalidade.perfis), filtroPerfis)
        && casaFiltro(textoPessoal(modalidade), filtroPessoal)));
    let totalPaginas = $derived(Math.max(1, Math.ceil(filtrados.length / POR_PAGINA)));
    // A página guardada pode passar do total depois de excluir uma modalidade.
    let paginaAtual = $derived(Math.min(pagina, totalPaginas));
    let visiveis = $derived(filtrados.slice((paginaAtual - 1) * POR_PAGINA, paginaAtual * POR_PAGINA));

    /** Rótulo curto do tipo do campo, na tabela e no detalhe. */
    const ROTULO_TIPO: Record<string, string> = {
        texto: 'área de texto',
        input: 'texto',
        numero: 'número',
        arquivo: 'upload',
        data: 'data',
        legenda: 'legenda',
    };

    /** Texto da coluna Campos do informe, o mesmo desenhado na célula. */
    function textoCampos(modalidade: ModalidadeInforme): string {
        const colunas = modalidade.colunas ?? [];
        if (colunas.length) {
            return colunas
                .map((coluna) => `${coluna.titulo}: ${coluna.campos
                    .map((campo) => `${campo.rotulo} (${ROTULO_TIPO[campo.tipo] ?? 'texto'})`)
                    .join(', ')}`)
                .join(' · ');
        }
        if (!modalidade.areas.length) return 'Nenhum campo';
        return modalidade.areas
            .map((area) => `${area.nome} (${ROTULO_TIPO[area.tipo ?? 'texto'] ?? 'texto'})`)
            .join(' · ');
    }

    /** Carrega as modalidades de informe com a modalidade de fluxo e as áreas de texto. */
    async function carregar(): Promise<void> {
        carregando = true;
        const r = await operationApi<{ modalidades: ModalidadeInforme[] }>(config.apiUrl,
            config.sesskey, 'informe_modalidade_texto_listar');
        carregando = false;
        if (r.ok) {
            modalidades = r.modalidades;
        } else {
            aoErro(r.error);
        }
    }

    $effect(() => {
        void versao;
        untrack(carregar);
    });

    /** Exclui a modalidade depois da confirmação; em uso, a API recusa. */
    async function excluir(): Promise<void> {
        if (!paraExcluir) return;
        const alvo = paraExcluir;
        paraExcluir = null;
        const r = await operationApi(config.apiUrl, config.sesskey, 'informe_modalidade_texto_excluir', { id: alvo.id });
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        aoSucesso('Modalidade de formulário excluída.');
    }
</script>

<div aria-busy={carregando}>
    <BotaoExportar {config} entidade="informe_modalidade_texto" {aoErro} />
    <SelecaoLote {config} entidade="informe_modalidade_texto" itens={visiveis} bind:selecionados {aoErro} {aoSucesso} />
    {#if carregando}
        <p class="sys-muted" role="status">Carregando…</p>
    {:else if modalidades.length === 0}
        <p class="sys-vazio">Nenhuma modalidade de formulário cadastrada.</p>
    {:else}
        <div class="gs-lista-tabela">
            <Table hoverable={true} striped={true} border={false}
                class="sys-tabela gs-cadastrados-tabela" aria-label="Cadastrados: Modalidade de formulário">
                <thead>
                    <tr>
                        <th scope="col"><span class="sr-only">Seleção</span></th>
                        <th scope="col">ID</th>
                        <th scope="col">Título</th>
                        <th scope="col">Tipo</th>
                        <th scope="col">Modalidade de fluxo</th>
                        <th scope="col">Check-list</th>
                        <th scope="col">Campos do formulário</th>
                        <th scope="col">Perfis</th>
                        <th scope="col">Informações pessoais</th>
                        <th scope="col">Arquivado</th>
                        <th scope="col"><span class="sys-muted">Ações</span></th>
                    </tr>
                    <tr class="gs-filtros">
                        <th scope="col"><span class="sr-only">Filtros</span></th>
                        <FiltroColuna rotulo="ID" bind:valor={filtroId} />
                        <FiltroColuna rotulo="Título" bind:valor={filtroTitulo} />
                        <FiltroColuna rotulo="Tipo" bind:valor={filtroNatureza} />
                        <FiltroColuna rotulo="Modalidade de fluxo" bind:valor={filtroFluxo} />
                        <FiltroColuna rotulo="Check-list" bind:valor={filtroChecklist} />
                        <FiltroColuna rotulo="Campos do formulário" bind:valor={filtroCampos} />
                        <FiltroColuna rotulo="Perfis" bind:valor={filtroPerfis} />
                        <FiltroColuna rotulo="Informações pessoais" bind:valor={filtroPessoal} />
                        <FiltroColuna rotulo="Arquivado" bind:valor={filtroArquivado} />
                        <th scope="col"><span class="sr-only">Sem filtro em ações</span></th>
                    </tr>
                </thead>
                <tbody>
                    {#if visiveis.length === 0}
                        <tr>
                            <td colspan="11" class="sys-muted gs-filtro-vazio">
                                Nenhum registro encontrado com os filtros.
                            </td>
                        </tr>
                    {/if}
                    {#each visiveis as modalidade (modalidade.id)}
                        <TableBodyRow>
                            <td><SelecaoCaixa id={modalidade.id} rotulo={modalidade.title} bind:selecionados /></td>
                            <td><code title="Use Nome#id no CSV para desambiguar">{modalidade.id}</code></td>
                            <td>{modalidade.title}</td>
                            <td>{textoNatureza(modalidade)}</td>
                            <td>{modalidade.tiponome || SEM_DATA}</td>
                            <td>{modalidade.checklistnome || SEM_DATA}</td>
                            <td>
                                {#if modalidade.areas.length}
                                    {textoCampos(modalidade)}
                                {:else}
                                    <span class="sys-muted">Nenhum campo</span>
                                {/if}
                            </td>
                            <td>{rotulosPerfis(modalidade.perfis)}</td>
                            <td>
                                {#if modalidade.pessoal}
                                    <Selo tom="erro" tamanho="sm">Sim</Selo>
                                {:else}
                                    Não
                                {/if}
                            </td>
                            <td>{textoArquivado(modalidade.arquivado)}</td>
                            <td class="gs-acoes">
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                    onclick={() => aoEditar(modalidade)}>
                                    Editar<span class="sr-only"> {modalidade.name}</span>
                                </button>
                                {#if config.podeGerir === true}
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                    onclick={(e) => aoDetalhar({ informe: 'modalidade', registro: modalidade }, e.currentTarget as HTMLElement)}>
                                    Detalhes<span class="sr-only"> {modalidade.name}</span>
                                </button>
                                {/if}
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-xs"
                                    onclick={() => (paraExcluir = modalidade)}>
                                    Excluir<span class="sr-only"> {modalidade.name}</span>
                                </button>
                            </td>
                        </TableBodyRow>
                    {/each}
                </tbody>
            </Table>
        </div>
        <Paginacao pagina={paginaAtual} paginas={totalPaginas} rotulo="modalidades de formulário"
            aoMudar={(nova) => (pagina = nova)} />
    {/if}
</div>

<DialogoConfirmacao
    aberto={paraExcluir !== null}
    titulo="Excluir modalidade de formulário"
    mensagem={`Excluir a modalidade "${paraExcluir?.name ?? ''}"? A ação será registrada no histórico de auditoria e não pode ser desfeita. Modalidades já usados por um formulário não são excluídos.`}
    textoConfirmar="Excluir"
    aoConfirmar={excluir}
    aoCancelar={() => (paraExcluir = null)}
/>
