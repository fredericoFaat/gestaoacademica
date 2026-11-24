<script lang="ts">
    import { Table, TableBodyRow } from 'flowbite-svelte';
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import BotaoExportar from '../lib/BotaoExportar.svelte';
    import type { DadosDetalhe, PerguntaModalidade } from '../lib/types';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import SelecaoLote from '../lib/SelecaoLote.svelte';
    import SelecaoCaixa from '../lib/SelecaoCaixa.svelte';
    import Paginacao from '../lib/Paginacao.svelte';
    import FiltroColuna from '../lib/FiltroColuna.svelte';
    import { casaFiltro } from '../lib/filtros';
    import { paginar, totalPaginas } from '../lib/paginar';
    import { SEM_DATA } from '../lib/datas';
    import { textoArquivado } from '../lib/arquivado';
    import { contarPerguntas } from '../lib/enquetes';
    import { rotulosPerfis } from '../lib/perfis';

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

    type Linha = {
        id: number;
        arquivado?: boolean | string | number;
        name: string;
        title: string;
        tiponome?: string;
        /** Título da modalidade de check-list herdada pela enquete (vazio = sem). */
        checklistnome?: string;
        /** Perfis que veem a modalidade na escolha; vazio = todos (§11). */
        perfis?: string[];
        perguntas: PerguntaModalidade[];
        /** Metadados curriculares (títulos), opcionais. */
        cursos?: string[];
        unidades?: string[];
        ementas?: string[];
        conteudos?: string[];
    };

    /** Texto da coluna Metadados: as quatro listas, só as preenchidas. */
    function textoMetadados(m: Linha): string {
        return [
            ['Cursos', m.cursos], ['Unidades', m.unidades], ['Ementas', m.ementas], ['Conteúdos', m.conteudos],
        ].filter(([, lista]) => (lista as string[] | undefined)?.length)
            .map(([rotulo, lista]) => `${rotulo}: ${(lista as string[]).join(', ')}`).join(' · ');
    }
    let modalidades = $state<Linha[]>([]);
    let carregando = $state(true);
    let paraExcluir = $state<{ id: number; name: string } | null>(null);
    // Seleção em lote (§16): modalidade em uso continua recusada pela exclusão.
    let selecionados = $state<number[]>([]);
    // Cadastrados paginados de 5 em 5 (§6).
    let pagina = $state(1);
    // Filtros por coluna da tabela de modalidades de enquete.
    let filtroId = $state('');
    let filtroArquivado = $state('');
    let filtroTitulo = $state('');
    let filtroFluxo = $state('');
    let filtroPerguntas = $state('');
    let filtroChecklist = $state('');
    let filtroPerfis = $state('');
    let filtroMetadados = $state('');
    let filtrados = $derived(modalidades.filter((modalidade) => casaFiltro(String(modalidade.id), filtroId)
        && casaFiltro(textoArquivado(modalidade.arquivado), filtroArquivado)
        && casaFiltro(modalidade.title, filtroTitulo)
        && casaFiltro(modalidade.tiponome ?? '', filtroFluxo)
        && casaFiltro(modalidade.checklistnome ?? '', filtroChecklist)
        && casaFiltro(modalidade.perguntas.map((pergunta) => pergunta.enunciado).join(' · '), filtroPerguntas)
        && casaFiltro(rotulosPerfis(modalidade.perfis), filtroPerfis)
        && casaFiltro(textoMetadados(modalidade), filtroMetadados)));
    let paginas = $derived(Math.max(1, totalPaginas(filtrados)));
    let paginaMostrada = $derived(Math.min(pagina, paginas));
    let visiveis = $derived(paginar(filtrados, pagina));

    /** Carrega as modalidades; o backend já devolve as perguntas decodificadas. */
    async function carregar(): Promise<void> {
        carregando = true;
        const r = await operationApi<{ modalidades: Linha[] }>(config.apiUrl, config.sesskey, 'enquete_listar');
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

    /** Exclui depois da confirmação; modalidade em uso por enquete volta como toast. */
    async function excluir(): Promise<void> {
        if (!paraExcluir) return;
        const alvo = paraExcluir;
        paraExcluir = null;
        const r = await operationApi(config.apiUrl, config.sesskey, 'enquete_excluir', { entidade: 'modalidade', id: alvo.id });
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        aoSucesso('Modalidade de enquete excluída.');
    }
</script>

<div aria-busy={carregando}>
    <BotaoExportar {config} entidade="modalidade" {aoErro} />
    <SelecaoLote {config} entidade="modalidade" itens={visiveis} bind:selecionados {aoErro} {aoSucesso} />
    {#if carregando}
        <p class="sys-muted" role="status">Carregando…</p>
    {:else if modalidades.length === 0}
        <p class="sys-vazio">Nenhuma modalidade de enquete cadastrada.</p>
    {:else}
        <div class="gs-lista-tabela">
            <Table hoverable={true} striped={true} border={false}
                class="sys-tabela gs-cadastrados-tabela" aria-label="Cadastrados: Modalidade de enquete">
                <thead>
                    <tr>
                        <th scope="col"><span class="sr-only">Seleção</span></th>
                        <th scope="col">ID</th>
                        <th scope="col">Título</th>
                        <th scope="col">Modalidade de fluxo</th>
                        <th scope="col">Check-list</th>
                        <th scope="col">Perguntas</th>
                        <th scope="col">Perfis</th>
                        <th scope="col">Metadados curriculares</th>
                        <th scope="col">Arquivado</th>
                        <th scope="col">Ações</th>
                    </tr>
                    <tr class="gs-filtros">
                        <th scope="col"><span class="sr-only">Filtros</span></th>
                        <FiltroColuna rotulo="ID" bind:valor={filtroId} />
                        <FiltroColuna rotulo="Título" bind:valor={filtroTitulo} />
                        <FiltroColuna rotulo="Modalidade de fluxo" bind:valor={filtroFluxo} />
                        <FiltroColuna rotulo="Check-list" bind:valor={filtroChecklist} />
                        <FiltroColuna rotulo="Perguntas" bind:valor={filtroPerguntas} />
                        <FiltroColuna rotulo="Perfis" bind:valor={filtroPerfis} />
                        <FiltroColuna rotulo="Metadados curriculares" bind:valor={filtroMetadados} />
                        <FiltroColuna rotulo="Arquivado" bind:valor={filtroArquivado} />
                        <th scope="col"><span class="sr-only">Sem filtro em ações</span></th>
                    </tr>
                </thead>
                <tbody>
                    {#if visiveis.length === 0}
                        <tr>
                            <td colspan="10" class="sys-muted gs-filtro-vazio">
                                Nenhum registro encontrado com os filtros.
                            </td>
                        </tr>
                    {/if}
                    {#each visiveis as m (m.id)}
                        <TableBodyRow>
                            <td><SelecaoCaixa id={m.id} rotulo={m.title} bind:selecionados /></td>
                            <td><code title="Use Nome#id no CSV para desambiguar">{m.id}</code></td>
                            <td>{m.title}</td>
                            <td>{m.tiponome || SEM_DATA}</td>
                            <td>{m.checklistnome || SEM_DATA}</td>
                            <td>{contarPerguntas(m.perguntas)}</td>
                            <td>{rotulosPerfis(m.perfis)}</td>
                            <td>{textoMetadados(m) || SEM_DATA}</td>
                            <td>{textoArquivado(m.arquivado)}</td>
                            <td class="gs-acoes">
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                        onclick={() => aoEditar(m.id)}>
                                        Editar<span class="sr-only"> {m.name}</span>
                                    </button>
                                    {#if config.podeGerir === true}
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                        onclick={(e) => aoDetalhar({ enquete: 'modalidade', registro: m }, e.currentTarget as HTMLElement)}>
                                        Detalhes<span class="sr-only"> {m.name}</span>
                                    </button>
                                    {/if}
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-xs"
                                        onclick={() => (paraExcluir = m)}>
                                        Excluir<span class="sr-only"> {m.name}</span>
                                    </button>
                            </td>
                        </TableBodyRow>
                    {/each}
                </tbody>
            </Table>
        </div>
        <Paginacao pagina={paginaMostrada} paginas={paginas} rotulo="modalidades de enquete"
            aoMudar={(nova) => (pagina = nova)} />
    {/if}
</div>

<DialogoConfirmacao
    aberto={paraExcluir !== null}
    titulo="Excluir modalidade de enquete"
    mensagem={`Excluir a modalidade "${paraExcluir?.name ?? ''}"? A ação será registrada no histórico de auditoria e não pode ser desfeita.`}
    textoConfirmar="Excluir"
    aoConfirmar={excluir}
    aoCancelar={() => (paraExcluir = null)}
/>
