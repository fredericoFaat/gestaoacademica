<script lang="ts">
    import { Table, TableBodyRow } from 'flowbite-svelte';
    // Atividades especializadas cadastradas: a lista da seção
    // "Cadastradas" da sidebar, com edição e exclusão confirmada (§8 e §12).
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
    import { paginar, totalPaginas } from '../lib/paginar';
    import type { RegistroNeuroAtividade } from '../lib/types';

    let {
        config,
        versao = 0,
        aoEditar,
        aoErro,
        aoSucesso,
    }: {
        config: ConfigApp;
        versao?: number;
        aoEditar: (registro: RegistroNeuroAtividade) => void;
        aoErro: (mensagem: string) => void;
        aoSucesso: (mensagem: string) => void;
    } = $props();

    let atividades = $state<RegistroNeuroAtividade[]>([]);
    let carregando = $state(true);
    let paraExcluir = $state<RegistroNeuroAtividade | null>(null);
    // Seleção em lote (§16) limitada ao filtro de área: só o que está na tela.
    let selecionados = $state<number[]>([]);
    let geracao = 0;

    /** Filtro por área: vazio mostra as atividades de todas as áreas. */
    let areaFiltro = $state('');
    const AREAS = [
        { chave: 'neuroaprendizagem', nome: 'Neuroaprendizagem' },
        { chave: 'psicopedagogia', nome: 'Psicopedagogia' },
        { chave: 'coordenacao', nome: 'Coordenação pedagógica' },
    ];
    let atividadesVisiveis = $derived(
        areaFiltro ? atividades.filter((atividade) => atividade.area === areaFiltro) : atividades,
    );
    // Cadastrados paginados de 5 em 5 (§6), sobre a lista do filtro de área.
    let pagina = $state(1);
    let paginas = $derived(totalPaginas(atividadesVisiveis));
    let paginaMostrada = $derived(Math.min(pagina, paginas));
    let visiveis = $derived(paginar(atividadesVisiveis, pagina));
    let filtroAnterior = '';
    $effect(() => {
        // Trocar de área começa na primeira página daquela lista.
        if (filtroAnterior === areaFiltro) return;
        filtroAnterior = areaFiltro;
        pagina = 1;
    });

    /** Carrega as atividades cadastradas, com os nomes resolvidos pelo backend. */
    async function carregar(): Promise<void> {
        const minha = ++geracao;
        carregando = true;
        const r = await operationApi<{ atividades: RegistroNeuroAtividade[] }>(
            config.apiUrl, config.sesskey, 'neuro_atividade_listar',
        );
        if (minha !== geracao) return;
        carregando = false;
        if (r.ok) {
            atividades = r.atividades;
        } else {
            aoErro(r.error);
        }
    }

    async function excluir(): Promise<void> {
        const alvo = paraExcluir;
        paraExcluir = null;
        if (!alvo) return;
        const r = await operationApi(config.apiUrl, config.sesskey, 'neuro_atividade_excluir', { id: alvo.id });
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        // `aoSucesso` sobe ao App, que incrementa 'versao' e dispara a recarga
        // pelo $effect: chamar carregar() aqui repetiria a requisição.
        aoSucesso('Atividades especializadas excluídas.');
    }

    /** Nomes das atividades escolhidas, separados por vírgula. */
    function nomes(itens: { id: number; nome: string }[]): string {
        return itens.length ? itens.map((item) => item.nome).join(', ') : SEM_DATA;
    }

    $effect(() => {
        void versao;
        untrack(carregar);
    });
</script>

<div aria-busy={carregando}>
    {#if carregando}
        <p class="sys-muted" role="status">Carregando…</p>
    {:else if atividades.length === 0}
        <p class="sys-vazio">Nenhuma atividade especializada cadastrada.</p>
    {:else}
        <BotaoExportar {config} entidade="neuro_atividade" {aoErro} />
        <div class="gs-neuro-filtro">
            <label class="sys-label" for="gs-neuro-area-filtro">Área</label>
            <select id="gs-neuro-area-filtro" class="sys-selecao" bind:value={areaFiltro}>
                <option value="">Todas as áreas</option>
                {#each AREAS as area (area.chave)}
                    <option value={area.chave}>{area.nome}</option>
                {/each}
            </select>
        </div>
        {#if atividadesVisiveis.length === 0}
            <p class="sys-vazio">Nenhuma atividade especializada cadastrada para esta área.</p>
        {:else}
        <SelecaoLote {config} entidade="neuro_atividade" itens={visiveis}
            bind:selecionados {aoErro} {aoSucesso} />
        <div class="gs-lista-tabela">
            <Table hoverable={true} striped={true} border={false}
                class="sys-tabela gs-cadastrados-tabela" aria-label="Atividades especializadas cadastradas">
                <thead>
                    <tr>
                        <th scope="col"><span class="sr-only">Seleção</span></th>
                        <th scope="col">ID</th>
                        <th scope="col">Área</th>
                        <th scope="col">Unidade didática</th>
                        <th scope="col">Curso do Moodle</th>
                        <th scope="col">Quizzes</th>
                        <th scope="col">Lessons</th>
                        <th scope="col">Arquivado</th>
                        <th scope="col"><span class="sys-muted">Ações</span></th>
                    </tr>
                </thead>
                <tbody>
                    {#each visiveis as atividade (atividade.id)}
                        <TableBodyRow>
                            <td><SelecaoCaixa id={atividade.id} rotulo={atividade.unidadenome} bind:selecionados /></td>
                            <td><code title="Use Nome#id no CSV para desambiguar">{atividade.id}</code></td>
                            <td>{atividade.areanome || SEM_DATA}</td>
                            <td>{atividade.unidadenome || SEM_DATA}</td>
                            <td>{atividade.cursonome || SEM_DATA}</td>
                            <td>{nomes(atividade.quizzes)}</td>
                            <td>{nomes(atividade.lessons)}</td>
                            <td>{textoArquivado(atividade.arquivado)}</td>
                            <td class="gs-acoes">
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                    onclick={() => aoEditar(atividade)}>
                                    Editar<span class="sr-only"> {atividade.unidadenome}</span>
                                </button>
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-xs"
                                    onclick={() => (paraExcluir = atividade)}>
                                    Excluir<span class="sr-only"> {atividade.unidadenome}</span>
                                </button>
                            </td>
                        </TableBodyRow>
                    {/each}
                </tbody>
            </Table>
        </div>
        <Paginacao pagina={paginaMostrada} paginas={paginas} rotulo="atividades especializadas"
            aoMudar={(nova) => (pagina = nova)} />
        {/if}
    {/if}
</div>

<style>
    .gs-neuro-filtro {
        display: grid;
        gap: 0.35rem;
        max-width: 18rem;
        margin-bottom: 0.85rem;
    }
</style>

<DialogoConfirmacao
    aberto={paraExcluir !== null}
    titulo="Excluir atividades especializadas"
    mensagem={paraExcluir
        ? `Excluir as atividades de "${paraExcluir.unidadenome}" em "${paraExcluir.cursonome}"? A ação será registrada no histórico de auditoria e não pode ser desfeita.`
        : ''}
    textoConfirmar="Excluir"
    aoConfirmar={excluir}
    aoCancelar={() => (paraExcluir = null)}
/>
