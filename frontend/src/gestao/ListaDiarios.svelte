<script lang="ts">
    import { Table, TableBodyRow } from 'flowbite-svelte';
    // Diários de instrução cadastrados: a lista embutida no fim do formulário
    // Novo da Gestão, com o detalhe somente leitura, o Editar (o formulário
    // reabre com o snapshot gravado) e a exclusão confirmada (§8). A lista é da
    // gestão: só aparece com `manage`.
    import Selo from '../lib/ui/Selo.svelte';
    import { onMount, untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import { SEM_DATA, dataHora } from '../lib/datas';
    import { rotuloTipoEtapa } from '../lib/fluxo';
    import BotaoExportar from '../lib/BotaoExportar.svelte';
    import SeletorLegendaCsv from '../lib/SeletorLegendaCsv.svelte';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import SelecaoLote from '../lib/SelecaoLote.svelte';
    import SelecaoCaixa from '../lib/SelecaoCaixa.svelte';
    import Paginacao from '../lib/Paginacao.svelte';
    import FiltroColuna from '../lib/FiltroColuna.svelte';
    import { casaFiltro } from '../lib/filtros';
    import { paginar, totalPaginas } from '../lib/paginar';
    import type { DiarioResumo, RegistroLegenda } from '../lib/types';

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
        aoDetalhar: (registro: DiarioResumo, gatilho: HTMLElement) => void;
        /** Abre o formulário do diário com o registro carregado. */
        aoEditar: (registro: DiarioResumo) => void;
    } = $props();

    let diarios = $state<DiarioResumo[]>([]);
    let carregando = $state(true);
    let paraExcluir = $state<DiarioResumo | null>(null);
    // Seleção em lote (§16).
    let selecionados = $state<number[]>([]);
    // Filtros por coluna da tabela de diários de instrução.
    let filtro = $state({ id: '', titulo: '', curso: '', discentes: '', situacao: '', etapa: '' });
    // Filtro da exportação: o CSV leva a sigla de cada fato observado e o
    // seletor restringe o arquivo à legenda escolhida.
    let legendas = $state<RegistroLegenda[]>([]);
    let legendaCsv = $state('');

    onMount(async () => {
        const r = await operationApi<{ registros: RegistroLegenda[] }>(config.apiUrl, config.sesskey,
            'legenda_listar', { uso: 'diario' });
        if (r.ok) {
            legendas = r.registros;
        }
    });

    /** Texto da coluna Situação, o mesmo selo da célula. */
    function situacao(diario: DiarioResumo): string {
        return diario.arquivado ? 'Arquivado' : 'Em andamento';
    }

    /** Texto da coluna Etapa atual, o mesmo desenhado na célula. */
    function etapaAtual(diario: DiarioResumo): string {
        return diario.etapaatual
            ? `${rotuloTipoEtapa(diario.etapaatual.tipo)} com ${diario.etapaatual.usuario}`
            : 'Fluxo concluído';
    }

    let filtrados = $derived(diarios.filter((diario) =>
        casaFiltro(String(diario.id), filtro.id)
        && casaFiltro(diario.title || diario.name, filtro.titulo)
        && casaFiltro(diario.cursonome ?? '', filtro.curso)
        && casaFiltro(String(diario.estudantes), filtro.discentes)
        && casaFiltro(situacao(diario), filtro.situacao)
        && casaFiltro(etapaAtual(diario), filtro.etapa)));
    // Cadastrados paginados de 5 em 5 (§6).
    let pagina = $state(1);
    let paginas = $derived(totalPaginas(filtrados));
    let paginaMostrada = $derived(Math.min(pagina, paginas));
    let visiveis = $derived(paginar(filtrados, pagina));

    /** Carrega os diários encaminhados, do mais recente para o mais antigo. */
    async function carregar(): Promise<void> {
        carregando = true;
        const r = await operationApi<{ registros: DiarioResumo[] }>(
            config.apiUrl, config.sesskey, 'diario_listar',
        );
        carregando = false;
        if (r.ok) {
            diarios = r.registros;
        } else {
            aoErro(r.error);
        }
    }

    $effect(() => {
        void versao;
        untrack(carregar);
    });

    /** Exclusão depois do aceite: a API audita e a lista recarrega pelo `versao`. */
    async function excluir(): Promise<void> {
        const alvo = paraExcluir;
        paraExcluir = null;
        if (!alvo) return;
        const r = await operationApi(config.apiUrl, config.sesskey, 'diario_excluir', { id: alvo.id });
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        aoSucesso('Diário de instrução excluído.');
    }
</script>

<div aria-busy={carregando}>
    <SeletorLegendaCsv id="gs-diario-legenda-csv" {legendas} bind:valor={legendaCsv} />
    <BotaoExportar {config} entidade="diario" payload={{ legenda: legendaCsv }} {aoErro} />
    <SelecaoLote {config} entidade="diario" itens={visiveis} bind:selecionados {aoErro} {aoSucesso} />
    {#if carregando}
        <p class="sys-muted" role="status">Carregando…</p>
    {:else if diarios.length === 0}
        <p class="sys-vazio">Nenhum diário de instrução encaminhado.</p>
    {:else}
        <div class="gs-lista-tabela">
            <Table hoverable={true} striped={true} border={false}
                class="sys-tabela gs-cadastrados-tabela" aria-label="Cadastrados: Diário de instrução">
                <thead>
                    <tr>
                        <th scope="col"><span class="sr-only">Seleção</span></th>
                        <th scope="col">ID</th>
                        <th scope="col">Título</th>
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
                            <td colspan="8" class="sys-muted gs-filtro-vazio">
                                Nenhum diário de instrução encontrado com os filtros.
                            </td>
                        </tr>
                    {/if}
                    {#each visiveis as diario (diario.id)}
                        <TableBodyRow>
                            <td><SelecaoCaixa id={diario.id} rotulo={diario.title || diario.name} bind:selecionados /></td>
                            <td><code title="Use Nome#id no CSV para desambiguar">{diario.id}</code></td>
                            <td>{diario.title || diario.name}</td>
                            <td>{diario.cursonome || SEM_DATA}</td>
                            <td>{diario.estudantes}</td>
                            <td>
                                <Selo tom={diario.arquivado ? 'sucesso' : 'aviso'}>
                                    {diario.arquivado ? 'Arquivado' : 'Em andamento'}
                                </Selo>
                                <div class="sys-muted">Enviado em {dataHora(diario.timecreated)}</div>
                            </td>
                            <td>{etapaAtual(diario)}</td>
                            <td class="gs-acoes">
                                {#if config.podeGerir === true}
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                    onclick={(e) => aoDetalhar(diario, e.currentTarget as HTMLElement)}>
                                    Detalhes<span class="sr-only"> {diario.title || diario.name}</span>
                                </button>
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                    onclick={() => aoEditar(diario)}>
                                    Editar<span class="sr-only"> {diario.title || diario.name}</span>
                                </button>
                                {/if}
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-xs"
                                    onclick={() => (paraExcluir = diario)}>
                                    Excluir<span class="sr-only"> {diario.title || diario.name}</span>
                                </button>
                            </td>
                        </TableBodyRow>
                    {/each}
                </tbody>
            </Table>
        </div>
        <Paginacao pagina={paginaMostrada} paginas={paginas} rotulo="diários de instrução"
            aoMudar={(nova) => (pagina = nova)} />
    {/if}
</div>

<DialogoConfirmacao
    aberto={paraExcluir !== null}
    titulo="Excluir diário de instrução"
    mensagem={`Excluir o diário "${paraExcluir?.title ?? ''}"? A ação será registrada no histórico de auditoria e não pode ser desfeita.`}
    textoConfirmar="Excluir"
    aoConfirmar={excluir}
    aoCancelar={() => (paraExcluir = null)}
/>
