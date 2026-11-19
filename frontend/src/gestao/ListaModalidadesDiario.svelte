<script lang="ts">
    import { Table, TableBodyRow } from 'flowbite-svelte';
    /**
     * Cadastrados da modalidade de diário — de rotina ou de instrução (§16): o mesmo desenho das
     * demais listas — filtros por coluna, paginação de 5 em 5, seleção em lote,
     * Editar e Excluir com confirmação. Modalidade já usada por um diário não é
     * excluída (`erro_modalidade_rotina_em_uso` / `erro_modalidade_diario_em_uso`).
     */
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import { SEM_DATA } from '../lib/datas';
    import { textoArquivado } from '../lib/arquivado';
    import { rotuloPerfis } from '../lib/publicacao';
    import type { ConfigApp } from '../lib/mount';
    import type { ModalidadeDiario } from '../lib/types';
    import { MODALIDADES_DIARIO, type TipoDiario } from './modalidadesDiario';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import SelecaoLote from '../lib/SelecaoLote.svelte';
    import SelecaoCaixa from '../lib/SelecaoCaixa.svelte';
    import Paginacao from '../lib/Paginacao.svelte';
    import FiltroColuna from '../lib/FiltroColuna.svelte';
    import { casaFiltro } from '../lib/filtros';
    import { paginar, totalPaginas } from '../lib/paginar';

    let {
        config,
        diario = 'rotina',
        versao = 0,
        aoEditar,
        aoErro,
        aoSucesso,
    }: {
        config: ConfigApp;
        /** Qual cadastro: modalidade de diário de rotina ou de instrução. */
        diario?: TipoDiario;
        versao?: number;
        aoEditar: (registro: ModalidadeDiario) => void;
        aoErro: (mensagem: string) => void;
        aoSucesso: (mensagem: string) => void;
    } = $props();

    let def = $derived(MODALIDADES_DIARIO[diario]);
    let registros = $state<ModalidadeDiario[]>([]);
    let carregando = $state(true);
    let paraExcluir = $state<ModalidadeDiario | null>(null);
    let selecionados = $state<number[]>([]);
    let pagina = $state(1);
    let filtroTitulo = $state('');
    let filtroTipo = $state('');
    let filtroChecklist = $state('');
    let filtroPerfis = $state('');
    let filtroArquivado = $state('');
    let filtrados = $derived(registros.filter((registro) => casaFiltro(registro.title, filtroTitulo)
        && casaFiltro(registro.tiponome, filtroTipo)
        && casaFiltro(registro.checklistnome || 'Sem check-list', filtroChecklist)
        && casaFiltro(rotuloPerfis(registro.perfis), filtroPerfis)
        && casaFiltro(textoArquivado(registro.arquivado), filtroArquivado)));
    let paginas = $derived(Math.max(1, totalPaginas(filtrados)));
    let paginaMostrada = $derived(Math.min(pagina, paginas));
    let visiveis = $derived(paginar(filtrados, pagina));

    async function carregar(): Promise<void> {
        carregando = true;
        const r = await operationApi<{ modalidades: ModalidadeDiario[] }>(config.apiUrl, config.sesskey,
            `${def.acao}_listar`);
        carregando = false;
        if (r.ok) {
            registros = r.modalidades;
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
        const r = await operationApi(config.apiUrl, config.sesskey, `${def.acao}_excluir`, { id: alvo.id });
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        aoSucesso(`Modalidade de ${def.nome} excluída.`);
    }
</script>

<div aria-busy={carregando}>
    <SelecaoLote {config} entidade={def.acao} itens={visiveis} bind:selecionados {aoErro} {aoSucesso} />
    {#if carregando}
        <p class="sys-muted" role="status">Carregando…</p>
    {:else if registros.length === 0}
        <p class="sys-vazio">Nenhuma modalidade de {def.nome} cadastrada.</p>
    {:else}
        <div class="gs-lista-tabela">
            <Table hoverable={true} striped={true} border={false}
                class="sys-tabela gs-cadastrados-tabela" aria-label={`Cadastrados: Modalidade de ${def.nome}`}>
                <thead>
                    <tr>
                        <th scope="col"><span class="sr-only">Seleção</span></th>
                        <th scope="col">Título</th>
                        <th scope="col">Modalidade de fluxo</th>
                        <th scope="col">Check-list</th>
                        <th scope="col">Visível para</th>
                        <th scope="col">Arquivado</th>
                        <th scope="col"><span class="sys-muted">Ações</span></th>
                    </tr>
                    <tr class="gs-filtros">
                        <th scope="col"><span class="sr-only">Filtros</span></th>
                        <FiltroColuna rotulo="Título" bind:valor={filtroTitulo} />
                        <FiltroColuna rotulo="Modalidade de fluxo" bind:valor={filtroTipo} />
                        <FiltroColuna rotulo="Check-list" bind:valor={filtroChecklist} />
                        <FiltroColuna rotulo="Visível para" bind:valor={filtroPerfis} />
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
                            <td>
                                {registro.title}
                                {#if registro.description}<div class="sys-muted">{registro.description}</div>{/if}
                            </td>
                            <td>{registro.tiponome || SEM_DATA}</td>
                            <td>{registro.checklistnome || 'Sem check-list'}</td>
                            <td>{rotuloPerfis(registro.perfis)}</td>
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
                    {/each}
                </tbody>
            </Table>
        </div>
        <Paginacao pagina={paginaMostrada} paginas={paginas} rotulo={`modalidades de ${def.nome}`}
            aoMudar={(nova) => (pagina = nova)} />
    {/if}
</div>

<DialogoConfirmacao
    aberto={paraExcluir !== null}
    titulo={`Excluir modalidade de ${def.nome}`}
    mensagem={`Excluir "${paraExcluir?.title ?? ''}"? A ação será registrada no histórico de auditoria e não pode ser desfeita.`}
    textoConfirmar="Excluir"
    aoConfirmar={excluir}
    aoCancelar={() => (paraExcluir = null)}
/>
