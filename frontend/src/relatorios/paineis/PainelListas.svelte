<script lang="ts">
    import Selo from '../../lib/ui/Selo.svelte';
    /**
     * Relatório de listas de presença (AGENTS.md §1).
     *
     * Só a lista: filtros, KPIs, gráficos e o detalhe continuam no
     * `RelatoriosPainel`. A lista de presença não tem nome — o código é o
     * título e a linha não repete o mesmo valor. A seleção de linhas existe para
     * exportar o CSV e para o **PDF único** do que foi marcado — um documento
     * com todas as listas e os discentes consolidados (§1) —, e é controlada
     * pelo pai.
     */
    import { SEM_DATA, dataHora as data } from '../../lib/datas';
    import { diasEntre, nomeEtapa, percentualConcluido, rotuloDias } from '../comum';
    import type { ResumoLista } from '../tipos';

    let {
        listas,
        abertaId,
        textoVazio,
        selecionadas,
        todasMarcadas,
        contagemExportacao,
        aoAlternarTodas,
        aoAlternar,
        aoExportar,
        aoImprimir,
        imprimindo,
        aoDetalhar,
    }: {
        listas: ResumoLista[];
        abertaId: number | null;
        textoVazio: string;
        selecionadas: number[];
        todasMarcadas: boolean;
        /** Quantas linhas o CSV vai levar (seleção ou lista filtrada). */
        contagemExportacao: number;
        aoAlternarTodas: () => void;
        aoAlternar: (id: number) => void;
        aoExportar: () => void;
        /** Imprime/PDF as listas marcadas (ou a lista filtrada) num documento único. */
        aoImprimir: () => void;
        /** Buscando os detalhes das listas para a impressão. */
        imprimindo: boolean;
        aoDetalhar: (id: number, evento: MouseEvent) => void;
    } = $props();
</script>

{#if listas.length}
    <div class="gs-acoes gs-acoes-impressao">
        <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" onclick={aoAlternarTodas}>
            {todasMarcadas ? 'Limpar seleção' : `Selecionar todas (${listas.length})`}
        </button>
        <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" onclick={aoExportar}>
            Exportar CSV ({contagemExportacao})
        </button>
        <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm"
            disabled={imprimindo} onclick={aoImprimir}>
            {imprimindo ? 'Preparando…' : `Imprimir/PDF (${contagemExportacao})`}
        </button>
    </div>
{/if}
{#if !listas.length}
    <p class="sys-vazio">{textoVazio}</p>
{:else}
    <div class="gs-relatorio-tabela">
        <table class="sys-tabela">
            <thead>
                <tr>
                    <th scope="col"><span class="gs-oculto">Selecionar</span></th>
                    <th scope="col">Lista de presença</th>
                    <th scope="col">Criada em</th>
                    <th scope="col" class="gs-numero">Eventos</th>
                    <th scope="col" class="gs-numero">Discentes</th>
                    <th scope="col">Progresso do fluxo</th>
                    <th scope="col">Tempo na etapa</th>
                    <th scope="col">Situação</th>
                    <th scope="col"><span class="gs-oculto">Ações</span></th>
                </tr>
            </thead>
            <tbody>
                {#each listas as lista (lista.id)}
                    <tr class:gs-linha-ativa={abertaId === lista.id}
                        class:gs-linha-minha={(lista.minhaetapa ?? '') !== ''}>
                        <td>
                            <input type="checkbox" class="sys-caixa-selecao"
                                aria-label={`Selecionar ${lista.name}`}
                                checked={selecionadas.includes(lista.id)}
                                onchange={() => aoAlternar(lista.id)} />
                        </td>
                        <td>
                            <strong>{lista.name}</strong>
                            <div class="gs-relatorio-meta">
                                <!-- O Título é o rótulo da lista; o código só aparece quando difere dele. -->
                                {#if lista.name !== lista.title}
                                    <span>{lista.title}</span>
                                {/if}
                                <span>{lista.tipo}</span>
                                {#if lista.projeto}<span>{lista.projeto}</span>{/if}
                                {#if lista.curso}<span>{lista.curso}</span>{/if}
                                {#if lista.responsavel}
                                    <span>Docente designado: {lista.responsavel}</span>
                                {/if}
                                {#if lista.tempo_limite}
                                    <span>Prazo: {lista.tempo_limite} min</span>
                                {/if}
                            </div>
                            {#if lista.minhaetapa === 'analise'}
                                <Selo tom="aviso">Sua análise</Selo>
                            {:else if lista.minhaetapa === 'arquivamento'}
                                <Selo tom="aviso">Seu arquivo</Selo>
                            {/if}
                        </td>
                        <td>{data(lista.timecreated)}</td>
                        <td class="gs-numero">{lista.eventos}</td>
                        <td class="gs-numero">{lista.estudantes}</td>
                        <td>
                            <div class="gs-progresso">
                                <div class="gs-progresso-topo">
                                    <span>{nomeEtapa(lista.etapaatual)}</span>
                                    <span>{percentualConcluido(lista)}%</span>
                                </div>
                                <span class="gs-barra-trilho" aria-hidden="true">
                                    <span class="gs-barra-preenchida"
                                        style:width={`${percentualConcluido(lista)}%`}></span>
                                </span>
                                <span class="gs-relatorio-meta">
                                    {lista.etapasconcluidas} de {lista.etapastotal} etapas concluídas
                                    {#if lista.etapaatual}
                                        · com {lista.etapaatual.usuario || `Usuário #${lista.etapaatual.userid}`}
                                    {/if}
                                </span>
                            </div>
                        </td>
                        <td>
                            {#if lista.arquivada || lista.etapaatual === null}
                                <span class="sys-muted">{SEM_DATA}</span>
                            {:else}
                                {rotuloDias(diasEntre(lista.etapaemt, Math.floor(Date.now() / 1000)))}
                            {/if}
                        </td>
                        <td>
                            <Selo tom={lista.arquivada ? 'sucesso' : 'info'}>
                                {lista.arquivada ? 'Arquivada' : 'Em andamento'}
                            </Selo>
                        </td>
                        <td>
                            <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                aria-haspopup="dialog"
                                onclick={(evento) => aoDetalhar(lista.id, evento)}>
                                Detalhes<span class="gs-oculto"> {lista.name}</span>
                            </button>
                        </td>
                    </tr>
                {/each}
            </tbody>
        </table>
    </div>
{/if}

<style>
    /* Linha com tarefa pendente do usuário: realce do acento do kit. */
    tr.gs-linha-minha > td {
        background: var(--sys-fundo-subtil, var(--sys-superficie));
        border-left: 3px solid var(--sys-acento);
    }
</style>
