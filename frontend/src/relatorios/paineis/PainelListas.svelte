<script lang="ts">
    import { Table, TableBodyRow } from 'flowbite-svelte';
    import Selo from '../../lib/ui/Selo.svelte';
    import FiltroColuna from '../../lib/FiltroColuna.svelte';
    /**
     * Relatório de listas de presença (AGENTS.md §1).
     *
     * Só a lista: filtros, KPIs, gráficos e o detalhe continuam no
     * `RelatoriosPainel`. A lista de presença não tem nome — o código é o
     * título e a linha não repete o mesmo valor. A seleção de linhas existe para
     * exportar o CSV e para o **PDF único** do que foi marcado — um documento
     * com todas as listas e os discentes consolidados (§1) —, e é controlada
     * pelo pai. O desenho é o mesmo das demais modalidades: as classes
     * `gs-lista-*` do tema.
     */
    import { SEM_DATA, dataHora as data } from '../../lib/datas';
    import Paginacao from '../../lib/Paginacao.svelte';
    import { paginaEfetiva, paginar, totalPaginas } from '../../lib/paginar';
    import { diasEntre, nomeEtapa, percentualConcluido, rotuloDias } from '../comum';
    import type { ResumoLista } from '../tipos';

    /** Filtros por coluna da tabela — o pai os aplica na lista filtrada. */
    type FiltroColunas = {
        lista: string;
        curso: string;
        criada: string;
        eventos: string;
        discentes: string;
        progresso: string;
        tempo: string;
        situacao: string;
    };

    let {
        listas,
        abertaId,
        textoVazio,
        selecionadas,
        filtro = $bindable({
            lista: '',
            curso: '',
            criada: '',
            eventos: '',
            discentes: '',
            progresso: '',
            tempo: '',
            situacao: '',
        }),
        contagemExportacao,
        aoAlternarTodas,
        aoAlternar,
        aoExportar,
        aoDetalhar,
        tarefas = {},
        aoAnalisar = null,
        aoArquivar = null,
        aoExcluirSelecionadas = null,
        excluindo = false,
    }: {
        listas: ResumoLista[];
        abertaId: number | null;
        textoVazio: string;
        selecionadas: number[];
        /** Valores digitados na linha de filtro; o pai filtra a lista por eles. */
        filtro: FiltroColunas;
        /** Quantas linhas o CSV vai levar (seleção ou lista filtrada). */
        contagemExportacao: number;
        /** Recebe os ids da página visível: a seleção em lote marca só o que está à vista. */
        aoAlternarTodas: (ids: number[]) => void;
        aoAlternar: (id: number) => void;
        aoExportar: () => void;
        aoDetalhar: (id: number, evento: MouseEvent) => void;
        /** Etapas do usuário por registro: Analisar e Arquivar aparecem só onde há tarefa. */
        tarefas?: Record<number, { analise: boolean; analisada: boolean; arquivo: boolean; arquivada: boolean }>;
        aoAnalisar?: ((id: number, evento: MouseEvent) => void) | null;
        aoArquivar?: ((id: number, evento: MouseEvent) => void) | null;
        /** Só com `manage`: abre a confirmação da exclusão das linhas marcadas. */
        aoExcluirSelecionadas?: (() => void) | null;
        excluindo?: boolean;
    } = $props();

    // Cinco listas por página, como nas listas de Cadastrados (§6). O filtro do
    // Relatório recalcula a lista no pai; quando os ids mudam, a página volta à
    // primeira (a marcação e a abertura do detalhe não mexem na lista).
    let pagina = $state(1);
    let assinaturaAnterior = '';
    $effect(() => {
        const assinatura = listas.map((item) => item.id).join(',');
        if (assinatura !== assinaturaAnterior) {
            assinaturaAnterior = assinatura;
            pagina = 1;
        }
    });

    let total = $derived(totalPaginas(listas));
    let atual = $derived(paginaEfetiva(pagina, total));
    let visiveis = $derived(paginar(listas, atual));
    // Com algo digitado na linha de filtro a tabela continua na tela, mesmo sem
    // resultado: sem ela os campos sumiam e não havia como apagar o texto. A
    // mensagem de vazio vai numa linha dentro da tabela, como nos Cadastrados.
    let filtrandoColunas = $derived(Object.values(filtro).some((valor) => valor.trim() !== ''));
    let mostrarTabela = $derived(listas.length > 0 || filtrandoColunas);

    let todasMarcadas = $derived(
        visiveis.length > 0 && visiveis.every((item) => selecionadas.includes(item.id)),
    );
</script>

{#if listas.length}
    <div class="gs-lista-acoes gs-acoes-impressao">
        <div class="gs-lista-acoes-botoes">
            <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm"
                onclick={() => aoAlternarTodas(visiveis.map((item) => item.id))}>
                {todasMarcadas ? 'Limpar seleção' : `Selecionar todas (${visiveis.length})`}
            </button>
            <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" onclick={aoExportar}>
                Exportar CSV ({contagemExportacao})
            </button>
            {#if aoExcluirSelecionadas && selecionadas.length > 0}
                <button type="button" class="sys-botao sys-botao-perigo sys-botao-sm" aria-haspopup="dialog"
                    disabled={excluindo} onclick={() => aoExcluirSelecionadas?.()}>
                    {excluindo ? 'Excluindo…' : `Excluir selecionados (${selecionadas.length})`}
                </button>
            {/if}
        </div>
    </div>
{/if}
{#if !mostrarTabela}
    <p class="sys-vazio">{textoVazio}</p>
{:else}
    <div class="gs-lista-tabela">
        <Table hoverable={true} striped={true} border={false} class="sys-tabela">
            <thead>
                <tr>
                    <th scope="col"><span class="gs-oculto">Selecionar</span></th>
                    <th scope="col">Lista de presença</th>
                    <th scope="col">Curso</th>
                    <th scope="col">Criada em</th>
                    <th scope="col" class="gs-numero">Eventos</th>
                    <th scope="col" class="gs-numero">Discentes</th>
                    <th scope="col">Progresso do fluxo</th>
                    <th scope="col">Tempo na etapa</th>
                    <th scope="col">Situação</th>
                    <th scope="col"><span class="gs-oculto">Ações</span></th>
                </tr>
                <!-- Filtro por coluna: um campo por coluna da tabela (§6). -->
                <tr class="gs-filtros">
                    <th scope="col"><span class="gs-oculto">Filtros</span></th>
                    <FiltroColuna rotulo="Lista de presença" bind:valor={filtro.lista} />
                    <FiltroColuna rotulo="Curso" bind:valor={filtro.curso} />
                    <FiltroColuna rotulo="Criada em" bind:valor={filtro.criada} />
                    <FiltroColuna rotulo="Eventos" bind:valor={filtro.eventos} />
                    <FiltroColuna rotulo="Discentes" bind:valor={filtro.discentes} />
                    <FiltroColuna rotulo="Progresso do fluxo" bind:valor={filtro.progresso} />
                    <FiltroColuna rotulo="Tempo na etapa" bind:valor={filtro.tempo} />
                    <FiltroColuna rotulo="Situação" bind:valor={filtro.situacao} />
                    <th scope="col"><span class="gs-oculto">Sem filtro em ações</span></th>
                </tr>
            </thead>
            <tbody>
                {#if visiveis.length === 0}
                    <tr>
                        <td colspan="10" class="sys-vazio">{textoVazio}</td>
                    </tr>
                {/if}
                {#each visiveis as lista (lista.id)}
                    <TableBodyRow class={abertaId === lista.id ? 'gs-linha-ativa' : ''}>
                        <td>
                            <input type="checkbox" class="sys-caixa-selecao"
                                aria-label={`Selecionar ${lista.name}`}
                                checked={selecionadas.includes(lista.id)}
                                onchange={() => aoAlternar(lista.id)} />
                        </td>
                        <td>
                            <strong class="gs-lista-nome">{lista.name}</strong>
                            <div class="gs-lista-meta">
                                <!-- O Título é o rótulo da lista; o código só aparece quando difere dele. -->
                                {#if lista.name !== lista.title}
                                    <span>{lista.title}</span>
                                {/if}
                                <Selo tom="neutro" tamanho="sm">{lista.tipo}</Selo>
                                {#if lista.projeto}<span>{lista.projeto}</span>{/if}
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
                        <td>{lista.curso || SEM_DATA}</td>
                        <td>{data(lista.timecreated)}</td>
                        <td class="gs-numero">{lista.eventos}</td>
                        <td class="gs-numero">{lista.estudantes}</td>
                        <td>
                            <div class="gs-lista-progresso">
                                <div class="gs-lista-progresso-topo">
                                    <span>{nomeEtapa(lista.etapaatual)}</span>
                                    <span>{percentualConcluido(lista)}%</span>
                                </div>
                                <span class="gs-lista-barra" aria-hidden="true">
                                    <span class="gs-lista-barra-preenchida"
                                        style:width={`${percentualConcluido(lista)}%`}></span>
                                </span>
                                <span class="gs-lista-meta">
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
                        <td class="gs-lista-acoes-celula">
                            <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                aria-haspopup="dialog"
                                onclick={(evento) => aoDetalhar(lista.id, evento)}>
                                Detalhes<span class="gs-oculto"> {lista.name}</span>
                            </button>
                            {#if aoAnalisar && tarefas[lista.id]?.analise}
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                    aria-haspopup="dialog"
                                    onclick={(evento) => aoAnalisar?.(lista.id, evento)}>
                                    {tarefas[lista.id]?.analisada ? 'Ver análise' : 'Analisar'}<span class="gs-oculto"> {lista.name}</span>
                                </button>
                            {/if}
                            {#if aoArquivar && tarefas[lista.id]?.arquivo}
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                    aria-haspopup="dialog"
                                    onclick={(evento) => aoArquivar?.(lista.id, evento)}>
                                    {tarefas[lista.id]?.arquivada ? 'Ver arquivo' : 'Arquivar'}<span class="gs-oculto"> {lista.name}</span>
                                </button>
                            {/if}
                        </td>
                    </TableBodyRow>
                {/each}
            </tbody>
        </Table>
    </div>
    {#if listas.length}
        <Paginacao pagina={atual} paginas={total} rotulo="listas de presença cadastradas"
            aoMudar={(nova) => (pagina = nova)} />
    {/if}
{/if}
