<script lang="ts">
    import { Table, TableBodyRow } from 'flowbite-svelte';
    // Diários de rotina cadastrados: a lista embutida no fim do formulário Novo
    // da Gestão (§13), com Detalhes, Editar, Exportar CSV, exclusão em lote e
    // Excluir confirmado (§8). A lista é da gestão: só aparece com `manage`.
    import Selo from '../lib/ui/Selo.svelte';
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import { SEM_DATA, dataHora } from '../lib/datas';
    import { rotuloTipoEtapa } from '../lib/fluxo';
    import BotaoExportar from '../lib/BotaoExportar.svelte';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import SelecaoLote from '../lib/SelecaoLote.svelte';
    import SelecaoCaixa from '../lib/SelecaoCaixa.svelte';
    import Paginacao from '../lib/Paginacao.svelte';
    import FiltroColuna from '../lib/FiltroColuna.svelte';
    import { casaFiltro } from '../lib/filtros';
    import { paginar, totalPaginas } from '../lib/paginar';
    import type { RotinaResumo } from '../lib/types';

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
        aoDetalhar: (registro: RotinaResumo, gatilho: HTMLElement) => void;
        aoEditar: (registro: RotinaResumo) => void;
    } = $props();

    let rotinas = $state<RotinaResumo[]>([]);
    let carregando = $state(true);
    let paraExcluir = $state<RotinaResumo | null>(null);
    let selecionados = $state<number[]>([]);
    let filtro = $state({ id: '', titulo: '', curso: '', registros: '', situacao: '', etapa: '' });

    function situacao(rotina: RotinaResumo): string {
        return rotina.arquivado ? 'Arquivado' : 'Em andamento';
    }

    function etapaAtual(rotina: RotinaResumo): string {
        return rotina.etapaatual
            ? `${rotuloTipoEtapa(rotina.etapaatual.tipo)} com ${rotina.etapaatual.usuario}`
            : 'Fluxo concluído';
    }

    let filtrados = $derived(rotinas.filter((rotina) =>
        casaFiltro(String(rotina.id), filtro.id)
        && casaFiltro(rotina.title, filtro.titulo)
        && casaFiltro(rotina.cursonome ?? '', filtro.curso)
        && casaFiltro(String(rotina.registros), filtro.registros)
        && casaFiltro(situacao(rotina), filtro.situacao)
        && casaFiltro(etapaAtual(rotina), filtro.etapa)));
    // Cadastrados paginados de 5 em 5 (§6).
    let pagina = $state(1);
    let paginas = $derived(totalPaginas(filtrados));
    let paginaMostrada = $derived(Math.min(pagina, paginas));
    let visiveis = $derived(paginar(filtrados, pagina));

    async function carregar(): Promise<void> {
        carregando = true;
        const r = await operationApi<{ registros: RotinaResumo[] }>(config.apiUrl, config.sesskey, 'rotina_listar');
        carregando = false;
        if (r.ok) {
            rotinas = r.registros;
        } else {
            aoErro(r.error);
        }
    }

    $effect(() => {
        void versao;
        untrack(carregar);
    });

    async function excluir(): Promise<void> {
        const alvo = paraExcluir;
        paraExcluir = null;
        if (!alvo) return;
        const r = await operationApi(config.apiUrl, config.sesskey, 'rotina_excluir', { id: alvo.id });
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        aoSucesso('Diário de rotina excluído.');
    }
</script>

<div aria-busy={carregando}>
    <BotaoExportar {config} entidade="rotina" {aoErro} />
    <SelecaoLote {config} entidade="rotina" itens={visiveis} bind:selecionados {aoErro} {aoSucesso} />
    {#if carregando}
        <p class="sys-muted" role="status">Carregando…</p>
    {:else if rotinas.length === 0}
        <p class="sys-vazio">Nenhum diário de rotina encaminhado.</p>
    {:else}
        <div class="gs-lista-tabela">
            <Table hoverable={true} striped={true} border={false}
                class="sys-tabela gs-cadastrados-tabela" aria-label="Cadastrados: Diário de rotina">
                <thead>
                    <tr>
                        <th scope="col"><span class="sr-only">Seleção</span></th>
                        <th scope="col">ID</th>
                        <th scope="col">Título</th>
                        <th scope="col">Curso</th>
                        <th scope="col">Registros</th>
                        <th scope="col">Situação</th>
                        <th scope="col">Etapa atual</th>
                        <th scope="col">Ações</th>
                    </tr>
                    <tr class="gs-filtros">
                        <th scope="col"><span class="sr-only">Filtros</span></th>
                        <FiltroColuna rotulo="ID" bind:valor={filtro.id} />
                        <FiltroColuna rotulo="Título" bind:valor={filtro.titulo} />
                        <FiltroColuna rotulo="Curso" bind:valor={filtro.curso} />
                        <FiltroColuna rotulo="Registros" bind:valor={filtro.registros} />
                        <FiltroColuna rotulo="Situação" bind:valor={filtro.situacao} />
                        <FiltroColuna rotulo="Etapa atual" bind:valor={filtro.etapa} />
                        <th scope="col"><span class="sr-only">Sem filtro em ações</span></th>
                    </tr>
                </thead>
                <tbody>
                    {#if visiveis.length === 0}
                        <tr>
                            <td colspan="8" class="sys-muted gs-filtro-vazio">
                                Nenhum diário de rotina encontrado com os filtros.
                            </td>
                        </tr>
                    {/if}
                    {#each visiveis as rotina (rotina.id)}
                        <TableBodyRow>
                            <td><SelecaoCaixa id={rotina.id} rotulo={rotina.title} bind:selecionados /></td>
                            <td><code>{rotina.id}</code></td>
                            <td>{rotina.title}</td>
                            <td>{rotina.cursonome || SEM_DATA}</td>
                            <td>{rotina.registros}</td>
                            <td>
                                <Selo tom={rotina.arquivado ? 'sucesso' : 'aviso'}>{situacao(rotina)}</Selo>
                                <div class="sys-muted">Enviado em {dataHora(rotina.timecreated)}</div>
                            </td>
                            <td>{etapaAtual(rotina)}</td>
                            <td class="gs-acoes">
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                    onclick={(e) => aoDetalhar(rotina, e.currentTarget as HTMLElement)}>
                                    Detalhes<span class="sr-only"> {rotina.title}</span>
                                </button>
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                    onclick={() => aoEditar(rotina)}>
                                    Editar<span class="sr-only"> {rotina.title}</span>
                                </button>
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-xs"
                                    onclick={() => (paraExcluir = rotina)}>
                                    Excluir<span class="sr-only"> {rotina.title}</span>
                                </button>
                            </td>
                        </TableBodyRow>
                    {/each}
                </tbody>
            </Table>
        </div>
        <Paginacao pagina={paginaMostrada} paginas={paginas} rotulo="diários de rotina"
            aoMudar={(nova) => (pagina = nova)} />
    {/if}
</div>

<DialogoConfirmacao
    aberto={paraExcluir !== null}
    titulo="Excluir diário de rotina"
    mensagem={`Excluir o diário "${paraExcluir?.title ?? ''}"? Os registros, o fluxo, as caixas e os pareceres dele serão apagados. A ação será registrada no histórico de auditoria e não pode ser desfeita.`}
    textoConfirmar="Excluir"
    aoConfirmar={excluir}
    aoCancelar={() => (paraExcluir = null)}
/>
