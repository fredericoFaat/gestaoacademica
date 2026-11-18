<script lang="ts">
    import { Table, TableBodyRow } from 'flowbite-svelte';
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import { SEM_DATA } from '../lib/datas';
    import { textoArquivado } from '../lib/arquivado';
    import type { ConfigApp } from '../lib/mount';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import BotaoExportar from '../lib/BotaoExportar.svelte';
    import SelecaoLote from '../lib/SelecaoLote.svelte';
    import SelecaoCaixa from '../lib/SelecaoCaixa.svelte';
    import Paginacao from '../lib/Paginacao.svelte';
    import FiltroColuna from '../lib/FiltroColuna.svelte';
    import { casaFiltro } from '../lib/filtros';
    import { paginar, totalPaginas } from '../lib/paginar';
    import { rotulosPerfis } from '../lib/perfis';
    import type { DadosDetalhe, ModalidadePublicacao, SlotPublicacao } from '../lib/types';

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

    let modalidades = $state<ModalidadePublicacao[]>([]);
    let carregando = $state(true);
    let paraExcluir = $state<ModalidadePublicacao | null>(null);
    // Seleção em lote (§16): modalidade em uso continua recusada pela exclusão.
    let selecionados = $state<number[]>([]);
    // Cadastrados paginados de 5 em 5 (§6).
    let pagina = $state(1);
    // Filtros por coluna da tabela de modalidades de aviso.
    let filtroId = $state('');
    let filtroArquivado = $state('');
    let filtroTitulo = $state('');
    let filtroFluxo = $state('');
    let filtroChecklist = $state('');
    let filtroTemplate = $state('');
    let filtroSlots = $state('');
    let filtroPerfis = $state('');
    let filtrados = $derived(modalidades.filter((modalidade) => casaFiltro(String(modalidade.id), filtroId)
        && casaFiltro(textoArquivado(modalidade.arquivado), filtroArquivado)
        && casaFiltro(modalidade.title, filtroTitulo)
        && casaFiltro(modalidade.tiponome ?? '', filtroFluxo)
        && casaFiltro(modalidade.checklistnome ?? '', filtroChecklist)
        && casaFiltro(modalidade.template ?? '', filtroTemplate)
        && casaFiltro(slots(modalidade), filtroSlots)
        && casaFiltro(rotulosPerfis(modalidade.perfis), filtroPerfis)));
    let paginas = $derived(Math.max(1, totalPaginas(filtrados)));
    let paginaMostrada = $derived(Math.min(pagina, paginas));
    let visiveis = $derived(paginar(filtrados, pagina));

    /** Carrega as modalidades de aviso com os campos de cada um. */
    async function carregar(): Promise<void> {
        carregando = true;
        const r = await operationApi<{ modalidades: ModalidadePublicacao[] }>(config.apiUrl, config.sesskey, 'publicacao_catalogo');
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

    /** Exclui a modalidade depois da confirmação; modalidade já usado é recusada. */
    async function excluir(): Promise<void> {
        if (!paraExcluir) return;
        const alvo = paraExcluir;
        paraExcluir = null;
        const r = await operationApi(config.apiUrl, config.sesskey, 'publicacao_excluir', {
            entidade: 'modalidade',
            id: alvo.id,
        });
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        // `aoSucesso` sobe ao App, que incrementa 'versao' e dispara a recarga
        // pelo $effect: chamar carregar() aqui repetiria a requisição.
        aoSucesso('Modalidade de aviso excluído.');
    }

    /** Slots do template, com o tipo de cada token. */
    function slots(modalidade: ModalidadePublicacao): string {
        if (!modalidade.slots?.length) return 'Sem slots';
        const rotulos: Record<string, string> = {
            texto: 'Texto',
            usuarios: 'Usuários',
            ocupacoes: 'Ocupações',
            unidades: 'Unidades didáticas',
            data: 'Data',
        };
        return modalidade.slots
            .map((slot: SlotPublicacao) => `${slot.token}: ${rotulos[slot.tipo] ?? slot.tipo}`)
            .join(' · ');
    }
</script>

<div aria-busy={carregando}>
    <BotaoExportar {config} entidade="publicacao_modalidade" {aoErro} />
    <SelecaoLote {config} entidade="publicacao_modalidade" itens={visiveis} bind:selecionados {aoErro} {aoSucesso} />
    {#if carregando}
        <p class="sys-muted" role="status">Carregando…</p>
    {:else if modalidades.length === 0}
        <p class="sys-vazio">Nenhuma modalidade de aviso cadastrado.</p>
    {:else}
        <div class="gs-lista-tabela">
            <Table hoverable={true} striped={true} border={false}
                class="sys-tabela gs-cadastrados-tabela" aria-label="Cadastrados: Modalidade de aviso">
                <thead>
                    <tr>
                        <th scope="col"><span class="sr-only">Seleção</span></th>
                        <th scope="col">ID</th>
                        <th scope="col">Título</th>
                        <th scope="col">Modalidade de fluxo</th>
                        <th scope="col">Check-list</th>
                        <th scope="col">Template</th>
                        <th scope="col">Slots</th>
                        <th scope="col">Perfis</th>
                        <th scope="col">Arquivado</th>
                        <th scope="col">Ações</th>
                    </tr>
                    <tr class="gs-filtros">
                        <th scope="col"><span class="sr-only">Filtros</span></th>
                        <FiltroColuna rotulo="ID" bind:valor={filtroId} />
                        <FiltroColuna rotulo="Título" bind:valor={filtroTitulo} />
                        <FiltroColuna rotulo="Modalidade de fluxo" bind:valor={filtroFluxo} />
                        <FiltroColuna rotulo="Check-list" bind:valor={filtroChecklist} />
                        <FiltroColuna rotulo="Template" bind:valor={filtroTemplate} />
                        <FiltroColuna rotulo="Slots" bind:valor={filtroSlots} />
                        <FiltroColuna rotulo="Perfis" bind:valor={filtroPerfis} />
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
                            <td class="gs-template-celula" title={m.template}>{m.template || SEM_DATA}</td>
                            <td>{slots(m)}</td>
                            <td>{rotulosPerfis(m.perfis)}</td>
                            <td>{textoArquivado(m.arquivado)}</td>
                            <td class="gs-acoes">
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                    onclick={() => aoEditar(m.id)}>
                                    Editar<span class="sr-only"> {m.name}</span>
                                </button>
                                {#if config.podeGerir === true}
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                    onclick={(e) => aoDetalhar({ publicacao: 'modalidade', registro: m }, e.currentTarget as HTMLElement)}>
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
        <Paginacao pagina={paginaMostrada} paginas={paginas} rotulo="modalidades de aviso"
            aoMudar={(nova) => (pagina = nova)} />
    {/if}
</div>

<DialogoConfirmacao
    aberto={paraExcluir !== null}
    titulo="Excluir modalidade de aviso"
    mensagem={`Excluir a modalidade "${paraExcluir?.name ?? ''}"? A ação será registrada no histórico de auditoria e não pode ser desfeita.`}
    textoConfirmar="Excluir"
    aoConfirmar={excluir}
    aoCancelar={() => (paraExcluir = null)}
/>

<style>
    .gs-template-celula {
        max-width: 18rem;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
</style>
