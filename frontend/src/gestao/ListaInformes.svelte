<script lang="ts">
    import { Table, TableBodyRow } from 'flowbite-svelte';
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
    import { paginar, totalPaginas } from '../lib/paginar';
    import type { InformeResumo } from '../lib/types';

    let {
        config,
        versao = 0,
        aoEditar,
        aoErro,
        aoSucesso,
    }: {
        config: ConfigApp;
        versao?: number;
        /** Abre a etapa Informe com o registro carregado. */
        aoEditar: (informe: InformeResumo) => void;
        aoErro: (mensagem: string) => void;
        aoSucesso: (mensagem: string) => void;
    } = $props();

    let informes = $state<InformeResumo[]>([]);
    let carregando = $state(true);
    // Exclusão só depois da confirmação; o registro guardado também nomeia o diálogo.
    let paraExcluir = $state<InformeResumo | null>(null);
    // Seleção em lote (§16): o anexo e o fluxo de cada informe marcado saem junto.
    let selecionados = $state<number[]>([]);
    // Cadastrados paginados de 5 em 5 (§6).
    let pagina = $state(1);
    let paginas = $derived(totalPaginas(informes));
    let paginaMostrada = $derived(Math.min(pagina, paginas));
    let visiveis = $derived(paginar(informes, pagina));

    /** Carrega os informes encaminhados. */
    async function carregar(): Promise<void> {
        carregando = true;
        const r = await operationApi<{ informes: InformeResumo[] }>(config.apiUrl, config.sesskey, 'informe_listar');
        carregando = false;
        if (r.ok) {
            informes = r.informes;
        } else {
            aoErro(r.error);
        }
    }

    $effect(() => {
        void versao;
        untrack(carregar);
    });

    /** Exclui depois da confirmação; o anexo e o fluxo do informe saem junto. */
    async function excluir(): Promise<void> {
        if (!paraExcluir) return;
        const alvo = paraExcluir;
        paraExcluir = null;
        const r = await operationApi(config.apiUrl, config.sesskey, 'informe_excluir', { id: alvo.id });
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        aoSucesso('Informe excluído.');
    }
</script>

<div aria-busy={carregando}>
    <BotaoExportar {config} entidade="informe" {aoErro} />
    <SelecaoLote {config} entidade="informe" itens={visiveis} bind:selecionados {aoErro} {aoSucesso} />
    {#if carregando}
        <p class="sys-muted" role="status">Carregando…</p>
    {:else if informes.length === 0}
        <p class="sys-vazio">Nenhum informe encaminhado.</p>
    {:else}
        <div class="overflow-x-auto">
            <Table hoverable={true} striped={true} border={false}
                class="sys-tabela gs-cadastrados-tabela" aria-label="Cadastrados: Informe">
                <thead>
                    <tr>
                        <th scope="col"><span class="sr-only">Seleção</span></th>
                        <th scope="col">ID</th>
                        <th scope="col">Título</th>
                        <th scope="col">Tipo</th>
                        <th scope="col">Modalidade de check-list</th>
                        <th scope="col">Reenvio</th>
                        <th scope="col">Situação</th>
                        <th scope="col">Etapa atual</th>
                        <th scope="col">Ações</th>
                    </tr>
                </thead>
                <tbody>
                    {#each visiveis as informe (informe.id)}
                        <TableBodyRow>
                            <td><SelecaoCaixa id={informe.id} rotulo={informe.title} bind:selecionados /></td>
                            <td><code title="Use Nome#id no CSV para desambiguar">{informe.id}</code></td>
                            <td>{informe.title}</td>
                            <td>{informe.tipo}</td>
                            <td>
                                {#if informe.modalidadenome}
                                    {informe.modalidadenome}
                                {:else}
                                    <span class="sys-muted">{SEM_DATA}</span>
                                {/if}
                            </td>
                            <td>
                                <!-- Reenvio (§11): o informe reenviado durante a análise e
                                     o que foi endereçado a quem está vendo a lista. -->
                                {#if (informe.informacoes ?? 0) > 0}
                                    <Selo tom="info" tamanho="sm">Reenviado</Selo>
                                    <div class="sys-muted">
                                        {informe.informacoes}
                                        {informe.informacoes === 1 ? 'informação' : 'informações'}
                                    </div>
                                {:else}
                                    <span class="sys-muted">{SEM_DATA}</span>
                                {/if}
                                {#if (informe.recebidas ?? 0) > 0}
                                    <div>
                                        <Selo tom="aviso" tamanho="sm">Recebido por reenvio</Selo>
                                    </div>
                                {/if}
                            </td>
                            <td>
                                <Selo tom={informe.arquivado ? 'sucesso' : 'aviso'}>
                                    {informe.arquivado ? 'Arquivado' : 'Em andamento'}
                                </Selo>
                                <div class="sys-muted">Enviado em {dataHora(informe.timecreated)}</div>
                            </td>
                            <td>
                                {#if informe.etapaatual}
                                    {rotuloTipoEtapa(informe.etapaatual.tipo)}
                                    com {informe.etapaatual.usuario}
                                {:else}
                                    Fluxo concluído
                                {/if}
                            </td>
                            <td class="gs-acoes">
                                {#if informe.arquivo}
                                    <a class="sys-botao sys-botao-contorno sys-botao-xs" href={informe.arquivo.url}>
                                        Abrir anexo<span class="sr-only"> {informe.arquivo.nome}</span>
                                    </a>
                                {:else}
                                    <span class="sys-muted">Sem anexo</span>
                                {/if}
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                    onclick={() => aoEditar(informe)}>
                                    Editar<span class="sr-only"> {informe.title}</span>
                                </button>
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-xs"
                                    onclick={() => (paraExcluir = informe)}>
                                    Excluir<span class="sr-only"> {informe.title}</span>
                                </button>
                            </td>
                        </TableBodyRow>
                    {/each}
                </tbody>
            </Table>
        </div>
        <Paginacao pagina={paginaMostrada} paginas={paginas} rotulo="informes"
            aoMudar={(nova) => (pagina = nova)} />
    {/if}
</div>

<DialogoConfirmacao
    aberto={paraExcluir !== null}
    titulo="Excluir informe"
    mensagem={`Excluir o informe "${paraExcluir?.title ?? ''}"? O anexo, o fluxo, as caixas e os pareceres ligados a ele serão apagados. A ação será registrada no histórico de auditoria e não pode ser desfeita.`}
    textoConfirmar="Excluir"
    aoConfirmar={excluir}
    aoCancelar={() => (paraExcluir = null)}
/>
