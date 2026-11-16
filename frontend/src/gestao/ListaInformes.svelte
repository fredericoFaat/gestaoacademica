<script lang="ts">
    import { Table, TableBodyRow } from 'flowbite-svelte';
    import Selo from '../lib/ui/Selo.svelte';
    import { onMount, untrack } from 'svelte';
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
    import type { InformeResumo, RegistroLegenda } from '../lib/types';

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
    // Filtros por coluna da tabela de informes.
    let filtro = $state({ id: '', titulo: '', tipo: '', modalidade: '', legenda: '', reenvio: '', situacao: '', etapa: '' });
    // Filtro múltiplo da exportação: o CSV do informe leva as siglas das legendas
    // dos campos, então o seletor restringe o arquivo aos informes que citam
    // qualquer uma das legenda escolhidas.
    let legendas = $state<RegistroLegenda[]>([]);
    let legendasCsv = $state<string[]>([]);

    /** Marca/desmarca a legenda no filtro da exportação. */
    function alternarLegenda(valor: string, marcado: boolean): void {
        legendasCsv = marcado
            ? [...legendasCsv.filter((sigla) => sigla !== valor), valor]
            : legendasCsv.filter((sigla) => sigla !== valor);
    }

    onMount(async () => {
        const r = await operationApi<{ registros: RegistroLegenda[] }>(config.apiUrl, config.sesskey,
            'legenda_listar', { uso: 'informe' });
        if (r.ok) {
            legendas = r.registros;
        }
    });

    /** Texto da coluna Reenvio, o mesmo conteúdo das marcas da célula. */
    function textoReenvio(informe: InformeResumo): string {
        const partes: string[] = [];
        if ((informe.informacoes ?? 0) > 0) partes.push(`Reenviado ${informe.informacoes}`);
        if ((informe.recebidas ?? 0) > 0) partes.push('Recebido por reenvio');
        return partes.length > 0 ? partes.join(' · ') : SEM_DATA;
    }

    /** Texto da coluna Situação, o mesmo selo da célula. */
    function situacao(informe: InformeResumo): string {
        return informe.arquivado ? 'Arquivado' : 'Em andamento';
    }

    /** Texto da coluna Etapa atual, o mesmo desenhado na célula. */
    function etapaAtual(informe: InformeResumo): string {
        return informe.etapaatual
            ? `${rotuloTipoEtapa(informe.etapaatual.tipo)} com ${informe.etapaatual.usuario}`
            : 'Fluxo concluído';
    }

    let filtrados = $derived(informes.filter((informe) =>
        casaFiltro(String(informe.id), filtro.id)
        && casaFiltro(informe.title, filtro.titulo)
        && casaFiltro(informe.tipo, filtro.tipo)
        && casaFiltro(informe.modalidadenome ?? '', filtro.modalidade)
        && casaFiltro((informe.legendasiglas ?? []).join(', '), filtro.legenda)
        && casaFiltro(textoReenvio(informe), filtro.reenvio)
        && casaFiltro(situacao(informe), filtro.situacao)
        && casaFiltro(etapaAtual(informe), filtro.etapa)));
    // Cadastrados paginados de 5 em 5 (§6).
    let pagina = $state(1);
    let paginas = $derived(totalPaginas(filtrados));
    let paginaMostrada = $derived(Math.min(pagina, paginas));
    let visiveis = $derived(paginar(filtrados, pagina));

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
    <!-- O CSV do informe leva, na última coluna, as siglas das legendas
         escolhidas nos campos; as caixas marcam uma ou mais legendas que
         recortam a exportação (nenhuma marcada = todas). -->
    <div class="gs-informe-exportar">
        <fieldset class="gs-informe-legendas">
            <legend class="sys-label">Legenda no CSV</legend>
            {#each legendas as legenda (legenda.id)}
                {@const valor = legenda.sigla || legenda.title}
                <label class="gs-informe-legenda">
                    <input type="checkbox" checked={legendasCsv.includes(valor)}
                        onchange={(evento) => alternarLegenda(valor,
                            (evento.currentTarget as HTMLInputElement).checked)} />
                    {legenda.sigla ? `${legenda.sigla} — ${legenda.title}` : legenda.title}
                </label>
            {/each}
            {#if legendas.length === 0}
                <span class="sys-muted">Nenhuma legenda marcada para o serviço Informe.</span>
            {/if}
        </fieldset>
    </div>
    <BotaoExportar {config} entidade="informe" payload={{ legendas: legendasCsv }} {aoErro} />
    <!-- Editar e excluir são da gestão (`manage`): o técnico acadêmico vê a lista,
         abre o anexo e exporta. -->
    {#if config.podeGerir === true}
        <SelecaoLote {config} entidade="informe" itens={visiveis} bind:selecionados {aoErro} {aoSucesso} />
    {/if}
    {#if carregando}
        <p class="sys-muted" role="status">Carregando…</p>
    {:else if informes.length === 0}
        <p class="sys-vazio">Nenhum informe encaminhado.</p>
    {:else}
        <div class="gs-lista-tabela">
            <Table hoverable={true} striped={true} border={false}
                class="sys-tabela gs-cadastrados-tabela" aria-label="Cadastrados: Informe">
                <thead>
                    <tr>
                        <th scope="col"><span class="sr-only">Seleção</span></th>
                        <th scope="col">ID</th>
                        <th scope="col">Título</th>
                        <th scope="col">Tipo</th>
                        <th scope="col">Modalidade de check-list</th>
                        <th scope="col">Legenda</th>
                        <th scope="col">Reenvio</th>
                        <th scope="col">Situação</th>
                        <th scope="col">Etapa atual</th>
                        <th scope="col">Ações</th>
                    </tr>
                        <tr class="gs-filtros">
                            <th scope="col"><span class="sr-only">Filtros</span></th>
                            <FiltroColuna rotulo="ID" bind:valor={filtro.id} />
                            <FiltroColuna rotulo="Título" bind:valor={filtro.titulo} />
                            <FiltroColuna rotulo="Tipo" bind:valor={filtro.tipo} />
                            <FiltroColuna rotulo="Modalidade de check-list" bind:valor={filtro.modalidade} />
                            <FiltroColuna rotulo="Legenda" bind:valor={filtro.legenda} />
                            <FiltroColuna rotulo="Reenvio" bind:valor={filtro.reenvio} />
                            <FiltroColuna rotulo="Situação" bind:valor={filtro.situacao} />
                            <FiltroColuna rotulo="Etapa atual" bind:valor={filtro.etapa} />
                            <th scope="col"><span class="sr-only">Sem filtro em ações</span></th>
                        </tr>
                </thead>
                <tbody>
                    {#if visiveis.length === 0}
                        <tr>
                            <td colspan="10" class="sys-muted gs-filtro-vazio">
                                Nenhum informe encontrado com os filtros.
                            </td>
                        </tr>
                    {/if}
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
                                {#if (informe.legendasiglas ?? []).length > 0}
                                    {#each informe.legendasiglas as sigla (sigla)}
                                        <Selo tom="neutro" tamanho="sm">{sigla}</Selo>
                                    {/each}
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
                            <td>{etapaAtual(informe)}</td>
                            <td class="gs-acoes">
                                {#if informe.arquivo}
                                    <a class="sys-botao sys-botao-contorno sys-botao-xs" href={informe.arquivo.url}>
                                        Abrir anexo<span class="sr-only"> {informe.arquivo.nome}</span>
                                    </a>
                                {:else}
                                    <span class="sys-muted">Sem anexo</span>
                                {/if}
                                {#if config.podeGerir === true}
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                    onclick={() => aoEditar(informe)}>
                                    Editar<span class="sr-only"> {informe.title}</span>
                                </button>
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-xs"
                                    onclick={() => (paraExcluir = informe)}>
                                    Excluir<span class="sr-only"> {informe.title}</span>
                                </button>
                                {/if}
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

<style>
    /* Seletor da exportação: fica acima do botão Exportar CSV, alinhado à direita. */
    .gs-informe-exportar {
        display: flex;
        align-items: center;
        justify-content: flex-end;
        gap: 0.5rem;
        margin-bottom: 0.25rem;
    }
    .gs-informe-exportar .sys-label {
        margin: 0;
    }
    /* As legendas do filtro da exportação, ao lado do botão. */
    .gs-informe-legendas {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.35rem 0.9rem;
        border: 0;
        margin: 0;
        padding: 0;
    }
    .gs-informe-legendas legend {
        margin-right: 0.35rem;
        padding: 0;
    }
    .gs-informe-legenda {
        display: flex;
        align-items: center;
        gap: 0.35rem;
        font-size: 0.9rem;
    }
</style>
