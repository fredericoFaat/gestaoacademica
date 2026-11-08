<script lang="ts">
    import { Table, TableBodyRow } from 'flowbite-svelte';
    import Selo from '../../lib/ui/Selo.svelte';
    /**
     * Relatório de avisos (AGENTS.md §1).
     *
     * Só a lista: filtros, KPIs e o detalhe continuam no `RelatoriosPainel`. O
     * título da linha é o tipo do aviso, com o nome da modalidade logo abaixo,
     * como na lista de registros. A seleção de linhas existe para exportar o CSV
     * do que foi marcado e é controlada pelo pai. O desenho é o mesmo das demais
     * modalidades: as classes `gs-lista-*` do tema.
     */
    import { SEM_DATA, dataHora as data } from '../../lib/datas';
    import { rotuloPerfis } from '../../lib/publicacao';
    import { diasEntre, nomeEtapa, percentualConcluido, rotuloDias, textoSemTags } from '../comum';
    import type { ResumoPublicacao } from '../tipos';

    let {
        publicacoes,
        abertaId,
        textoVazio,
        selecionadas,
        todasMarcadas,
        contagemExportacao,
        aoAlternarTodas,
        aoAlternar,
        aoExportar,
        aoDetalhar,
    }: {
        publicacoes: ResumoPublicacao[];
        abertaId: number | null;
        textoVazio: string;
        selecionadas: number[];
        todasMarcadas: boolean;
        /** Quantas linhas o CSV vai levar (seleção ou lista filtrada). */
        contagemExportacao: number;
        aoAlternarTodas: () => void;
        aoAlternar: (id: number) => void;
        aoExportar: () => void;
        aoDetalhar: (id: number, evento: MouseEvent) => void;
    } = $props();
</script>

{#if publicacoes.length}
    <div class="gs-lista-acoes gs-acoes-impressao">
        <div class="gs-lista-acoes-botoes">
            <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" onclick={aoAlternarTodas}>
                {todasMarcadas ? 'Limpar seleção' : `Selecionar todas (${publicacoes.length})`}
            </button>
            <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" onclick={aoExportar}>
                Exportar CSV ({contagemExportacao})
            </button>
        </div>
        <p class="sys-muted gs-lista-nota">
            O CSV sai com o texto renderizado e os perfis que veem o aviso. Sem seleção,
            exporta a lista filtrada.
        </p>
    </div>
{/if}
{#if !publicacoes.length}
    <p class="sys-vazio">{textoVazio}</p>
{:else}
    <div class="gs-lista-tabela">
        <Table hoverable={true} striped={true} border={false} class="sys-tabela">
            <thead>
                <tr>
                    <th scope="col"><span class="gs-oculto">Selecionar</span></th>
                    <th scope="col">Aviso</th>
                    <th scope="col">Criada em</th>
                    <th scope="col">Progresso do fluxo</th>
                    <th scope="col" class="gs-numero">Check-list</th>
                    <th scope="col">Tempo na etapa</th>
                    <th scope="col">Situação</th>
                    <th scope="col" class="gs-numero">Pareceres</th>
                    <th scope="col"><span class="gs-oculto">Ações</span></th>
                </tr>
            </thead>
            <tbody>
                {#each publicacoes as publicacao (publicacao.id)}
                    <TableBodyRow class={abertaId === publicacao.id ? 'gs-linha-ativa' : ''}>
                        <td>
                            <input type="checkbox" class="sys-caixa-selecao"
                                aria-label={`Selecionar ${publicacao.name}`}
                                checked={selecionadas.includes(publicacao.id)}
                                onchange={() => aoAlternar(publicacao.id)} />
                        </td>
                        <td>
                            <strong class="gs-lista-nome">{publicacao.tipo || publicacao.name}</strong>
                            <div class="gs-lista-meta">
                                <!-- Título (Aviso_) e tipo são o mesmo valor quando não há
                                     modalidade de fluxo; o cabeçalho já mostra um dos dois. -->
                                {#if publicacao.name !== (publicacao.tipo || '')}
                                    <span>{publicacao.name}</span>
                                {/if}
                                {#if publicacao.modalidade}
                                    <Selo tom="neutro" tamanho="sm">{publicacao.modalidade}</Selo>
                                {/if}
                                <span>{rotuloPerfis(publicacao.perfis)}</span>
                            </div>
                            {#if textoSemTags(publicacao.texto)}
                                <p class="sys-muted gs-lista-meta gs-lista-corte">
                                    {textoSemTags(publicacao.texto)}
                                </p>
                            {/if}
                        </td>
                        <td>{data(publicacao.timecreated)}</td>
                        <td>
                            <div class="gs-lista-progresso">
                                <div class="gs-lista-progresso-topo">
                                    <span>{nomeEtapa(publicacao.etapaatual)}</span>
                                    <span>{percentualConcluido(publicacao)}%</span>
                                </div>
                                <span class="gs-lista-barra" aria-hidden="true">
                                    <span class="gs-lista-barra-preenchida"
                                        style:width={`${percentualConcluido(publicacao)}%`}></span>
                                </span>
                                <span class="gs-lista-meta">
                                    {publicacao.etapasconcluidas} de {publicacao.etapastotal} etapas concluídas
                                    {#if publicacao.etapaatual}
                                        · com {publicacao.etapaatual.usuario
                                            || `Usuário #${publicacao.etapaatual.userid}`}
                                    {/if}
                                </span>
                            </div>
                        </td>
                        <td class="gs-numero">
                            {#if (publicacao.checklist ?? []).length > 0}
                                {(publicacao.checklist ?? []).filter((item) => item.cumprido).length} de {(publicacao.checklist ?? []).length}
                            {:else}
                                <span class="sys-muted">{SEM_DATA}</span>
                            {/if}
                        </td>
                        <td>
                            {#if publicacao.arquivada || publicacao.etapaatual === null}
                                <span class="sys-muted">{SEM_DATA}</span>
                            {:else}
                                {rotuloDias(diasEntre(publicacao.etapaemt,
                                    Math.floor(Date.now() / 1000)))}
                            {/if}
                        </td>
                        <td>
                            <Selo tom={publicacao.arquivada ? 'sucesso' : 'info'}>
                                {publicacao.arquivada ? 'Arquivada' : 'Em andamento'}
                            </Selo>
                        </td>
                        <td class="gs-numero">{(publicacao.pareceres ?? []).length}</td>
                        <td class="gs-lista-acoes-celula">
                            <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                aria-haspopup="dialog"
                                onclick={(evento) => aoDetalhar(publicacao.id, evento)}>
                                Detalhes<span class="gs-oculto"> {publicacao.name}</span>
                            </button>
                        </td>
                    </TableBodyRow>
                {/each}
            </tbody>
        </Table>
    </div>
{/if}
