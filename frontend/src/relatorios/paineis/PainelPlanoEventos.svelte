<script lang="ts">
    /**
     * Relatório de diário de aprendizagem (AGENTS.md §1): o que o Diário de
     * aprendizagem gravou em cada evento da programação — os discentes presentes e,
     * para cada um, observações, fatos observados, metodologias, ementas e conteúdos.
     *
     * Segue o padrão do relatório de avisos (§1): o card "Filtros, indicadores e
     * gráficos" e o card "Diários de aprendizagem cadastrados" são accordions fechados
     * sempre na página; a bottom navigation fixa tem só **Indicadores** (rola até o
     * card e fecha o detalhe aberto); a tabela pagina de 5 em 5, com **Selecionar
     * todas** da página visível, **Exportar CSV** (uma linha por discente), **Relatório
     * em PDF** (uma ficha por evento, A4 deitado, impressa sozinha por `use:portal`) e,
     * para o Gestor, **Excluir selecionados** (`diario_excluir`, confirmação do §8); o
     * **Detalhes** abre o card do diário embaixo da tabela, fechado pelo próprio botão.
     */
    import { BottomNav, BottomNavItem, Table, TableBodyRow } from 'flowbite-svelte';
    import { GridOutline } from 'flowbite-svelte-icons';
    import { tick, type Snippet } from 'svelte';
    import { operationApi } from '../../lib/api';
    import DialogoConfirmacao from '../../lib/DialogoConfirmacao.svelte';
    import { baixarCsv } from '../../lib/csv';
    import { SEM_DATA, dataDoCalendario, dataHora } from '../../lib/datas';
    import Paginacao from '../../lib/Paginacao.svelte';
    import { paginaEfetiva, paginar, totalPaginas } from '../../lib/paginar';
    import { portal } from '../../lib/portal';
    import Selo from '../../lib/ui/Selo.svelte';
    import type { EventoPlano, ItemPlanoEvento } from '../tipos';

    let {
        eventos,
        config = null,
        podeGerir = false,
        aoAviso = () => {},
        aoAtualizar = () => {},
        extras,
    }: {
        eventos: EventoPlano[];
        /** API do plugin: só a exclusão grava. */
        config?: { apiUrl: string; sesskey: string } | null;
        /** Gestor (`manage`): mostra o Excluir selecionados. */
        podeGerir?: boolean;
        aoAviso?: (tipo: 'success' | 'error', texto: string) => void;
        /** Recarrega o relatório depois da exclusão. */
        aoAtualizar?: () => void;
        /** Bloco a mais no fim do card de indicadores (cruzamento com a programação). */
        extras?: Snippet;
    } = $props();

    let acordeaoIndicadores = $state(false);
    let acordeaoCadastrados = $state(false);
    let confirmandoExclusao = $state(false);
    let excluindo = $state(false);
    let painelDetalhe = $state<HTMLElement | null>(null);
    let gatilhoDetalhe: HTMLElement | null = null;

    let filtroCurso = $state(0);
    let filtroUnidade = $state(0);
    let inicio = $state('');
    let fim = $state('');
    let busca = $state('');
    let pagina = $state(1);
    let aberto = $state<number | null>(null);
    let selecionados = $state<number[]>([]);
    let imprimindo = $state<EventoPlano[]>([]);

    let cursos = $derived([...new Map(eventos.filter((e) => e.courseid > 0)
        .map((e) => [e.courseid, e.curso || `#${e.courseid}`])).entries()]
        .map(([id, nome]) => ({ id, nome })).sort((a, b) => a.nome.localeCompare(b.nome)));
    let unidades = $derived([...new Map(eventos.flatMap((e) => e.unidades)
        .map((u) => [u.id, rotulo(u)])).entries()]
        .map(([id, nome]) => ({ id, nome })).sort((a, b) => a.nome.localeCompare(b.nome)));

    function rotulo(item: ItemPlanoEvento): string {
        return item.sigla ? `${item.sigla} — ${item.title}` : item.title;
    }

    function juntar(itens: ItemPlanoEvento[]): string {
        return itens.length ? itens.map(rotulo).join('; ') : SEM_DATA;
    }

    function normalizar(texto: string): string {
        return texto.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
    }

    let filtrados = $derived(eventos.filter((evento) => {
        if (filtroCurso && evento.courseid !== filtroCurso) return false;
        if (filtroUnidade && !evento.unidades.some((u) => u.id === filtroUnidade)) return false;
        if (inicio && evento.datacalendario < inicio) return false;
        if (fim && evento.datacalendario > fim) return false;
        const termo = normalizar(busca.trim());
        if (termo) {
            const alvo = normalizar([evento.name, evento.agenda, evento.curso, evento.registradopor,
                ...evento.alunos.map((a) => a.nome)].join(' '));
            if (!alvo.includes(termo)) return false;
        }
        return true;
    }));

    let paginas = $derived(totalPaginas(filtrados));
    let paginaMostrada = $derived(paginaEfetiva(pagina, paginas));
    let visiveis = $derived(paginar(filtrados, paginaMostrada));
    // Filtrar volta à primeira página.
    $effect(() => {
        void [filtroCurso, filtroUnidade, inicio, fim, busca];
        pagina = 1;
    });

    let kpis = $derived.by(() => {
        const alunos = filtrados.flatMap((e) => e.alunos);
        return {
            eventos: filtrados.length,
            discentes: alunos.length,
            media: filtrados.length ? Math.round((alunos.length / filtrados.length) * 10) / 10 : 0,
            comFatos: alunos.filter((a) => a.fatos.length > 0).length,
            comObservacao: alunos.filter((a) => a.observacao.trim() !== '').length,
            metodologias: new Set(alunos.flatMap((a) => a.metodologias.map((m) => m.id))).size,
        };
    });

    /** Base da exportação e do PDF: os marcados ou, sem marcação, os filtrados. */
    let alvo = $derived(selecionados.length
        ? filtrados.filter((e) => selecionados.includes(e.id)) : filtrados);

    let eventoAberto = $derived(aberto === null ? null : eventos.find((e) => e.id === aberto) ?? null);
    let todasMarcadas = $derived(visiveis.length > 0 && visiveis.every((e) => selecionados.includes(e.id)));

    async function abrirDetalhe(id: number, evento: MouseEvent): Promise<void> {
        gatilhoDetalhe = evento.currentTarget as HTMLElement;
        aberto = id;
        await tick();
        painelDetalhe?.focus();
        painelDetalhe?.scrollIntoView({ block: 'start', behavior: 'smooth' });
    }

    async function fecharDetalhe(): Promise<void> {
        aberto = null;
        await tick();
        gatilhoDetalhe?.focus();
    }

    /** Item Indicadores da bottom navigation: fecha o detalhe e rola até o card. */
    async function irParaIndicadores(): Promise<void> {
        aberto = null;
        await tick();
        document.getElementById('gs-diario-indicadores')?.scrollIntoView({ block: 'start', behavior: 'smooth' });
    }

    async function excluirSelecionados(): Promise<void> {
        confirmandoExclusao = false;
        const ids = [...selecionados];
        if (!config || ids.length === 0) {
            return;
        }
        excluindo = true;
        const resposta = await operationApi<{ total: number }>(config.apiUrl, config.sesskey,
            'diario_excluir', { eventoids: ids });
        excluindo = false;
        if (!resposta.ok) {
            aoAviso('error', resposta.error);
            return;
        }
        if (aberto !== null && ids.includes(aberto)) {
            aberto = null;
        }
        selecionados = [];
        aoAviso('success', `${ids.length} diário(s) de aprendizagem excluído(s).`);
        aoAtualizar();
    }

    function alternar(id: number): void {
        selecionados = selecionados.includes(id) ? selecionados.filter((x) => x !== id) : [...selecionados, id];
    }

    function selecionarPagina(): void {
        const ids = visiveis.map((e) => e.id);
        const todos = ids.length > 0 && ids.every((id) => selecionados.includes(id));
        selecionados = todos ? selecionados.filter((id) => !ids.includes(id)) : [...new Set([...selecionados, ...ids])];
    }

    function exportar(): void {
        const linhas: string[][] = [['Data', 'Início', 'Término', 'Evento', 'Agenda', 'Curso', 'Unidades didáticas',
            'Registrado por', 'Discente', 'E-mail', 'Observações', 'Fatos observados', 'Metodologias didáticas',
            'Ementas', 'Conteúdos curriculares']];
        for (const evento of alvo) {
            for (const aluno of evento.alunos) {
                linhas.push([dataDoCalendario(evento.datacalendario, evento.data), evento.starttime, evento.endtime,
                    evento.name, evento.agenda, evento.curso, juntar(evento.unidades), evento.registradopor,
                    aluno.nome, aluno.email, aluno.observacao, juntar(aluno.fatos), juntar(aluno.metodologias),
                    juntar(aluno.ementas), juntar(aluno.conteudos)]);
            }
        }
        baixarCsv('relatorio-diario-de-aprendizagem.csv', linhas);
    }

    async function gerarPdf(): Promise<void> {
        if (!alvo.length) return;
        imprimindo = [...alvo];
        await tick();
        window.print();
        // O documento fica no <body> até a próxima interação: a pré-visualização pode
        // ser remontada depois do `afterprint`.
        const limpar = (): void => {
            imprimindo = [];
            document.removeEventListener('pointerdown', limpar, true);
            document.removeEventListener('keydown', limpar, true);
        };
        window.setTimeout(() => {
            document.addEventListener('pointerdown', limpar, true);
            document.addEventListener('keydown', limpar, true);
        }, 0);
    }
</script>

<!-- Bottom navigation fixa, como no relatório de avisos: só Indicadores — o card dos
     diários cadastrados fica sempre na página. -->
<BottomNav position="fixed" class="gs-bottom-nav" classes={{ inner: 'grid-cols-1' }}
    aria-label="Ações do relatório de diários de aprendizagem">
    <BottomNavItem btnName="Indicadores" active={true}
        aria-pressed={true} onclick={() => void irParaIndicadores()}>
        <GridOutline />
        <span class="gs-bn-rotulo">Indicadores</span>
    </BottomNavItem>
</BottomNav>

<section id="gs-diario-indicadores" class="sys-cartao gs-cartao-filtros" aria-label="Filtros, indicadores e gráficos">
    <details class="gs-acordeao" bind:open={acordeaoIndicadores}>
        <summary class="gs-acordeao-resumo">Filtros, indicadores e gráficos</summary>
        <div class="sys-cartao-corpo gs-acordeao-corpo">
            <div class="gs-barra gs-barra-ampla">
                <label class="gs-filtro">
                    <span>Curso</span>
                    <select class="sys-selecao sys-selecao-sm" bind:value={filtroCurso}>
                        <option value={0}>Todos os cursos</option>
                        {#each cursos as curso (curso.id)}<option value={curso.id}>{curso.nome}</option>{/each}
                    </select>
                </label>
                <label class="gs-filtro">
                    <span>Unidade didática</span>
                    <select class="sys-selecao sys-selecao-sm" bind:value={filtroUnidade}>
                        <option value={0}>Todas as unidades</option>
                        {#each unidades as unidade (unidade.id)}<option value={unidade.id}>{unidade.nome}</option>{/each}
                    </select>
                </label>
                <label class="gs-filtro"><span>De</span>
                    <input type="date" class="sys-campo sys-campo-sm" bind:value={inicio} /></label>
                <label class="gs-filtro"><span>Até</span>
                    <input type="date" class="sys-campo sys-campo-sm" bind:value={fim} /></label>
                <label class="gs-filtro"><span>Busca</span>
                    <input type="search" class="sys-campo sys-campo-sm" placeholder="Evento, agenda ou discente"
                        bind:value={busca} /></label>
            </div>
            <div class="gs-kpis">
                <div class="gs-kpi"><strong>{kpis.eventos}</strong><span>Eventos com plano</span></div>
                <div class="gs-kpi"><strong>{kpis.discentes}</strong><span>Planos de discentes</span></div>
                <div class="gs-kpi"><strong>{kpis.media}</strong><span>Discentes por evento</span></div>
                <div class="gs-kpi"><strong>{kpis.comObservacao}</strong><span>Com observações</span></div>
                <div class="gs-kpi"><strong>{kpis.comFatos}</strong><span>Com fatos observados</span></div>
                <div class="gs-kpi"><strong>{kpis.metodologias}</strong><span>Metodologias distintas</span></div>
            </div>
            {@render extras?.()}
        </div>
    </details>
</section>

<section id="gs-lista-diarios" class="sys-cartao" aria-label="Diários de aprendizagem cadastrados">
    <details class="gs-acordeao" bind:open={acordeaoCadastrados}>
    <summary class="gs-acordeao-resumo">Diários de aprendizagem cadastrados</summary>
    <div class="sys-cartao-corpo gs-acordeao-corpo">
        {#if filtrados.length}
            <div class="gs-lista-acoes gs-acoes-impressao">
                <div class="gs-lista-acoes-botoes">
                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" onclick={selecionarPagina}>
                        {todasMarcadas ? 'Limpar seleção' : `Selecionar todas (${visiveis.length})`}
                    </button>
                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" onclick={exportar}>
                        Exportar CSV ({alvo.length})
                    </button>
                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" onclick={() => void gerarPdf()}>
                        Relatório em PDF ({alvo.length})
                    </button>
                    {#if podeGerir && config && selecionados.length > 0}
                        <button type="button" class="sys-botao sys-botao-perigo sys-botao-sm" aria-haspopup="dialog"
                            disabled={excluindo} onclick={() => (confirmandoExclusao = true)}>
                            {excluindo ? 'Excluindo…' : `Excluir selecionados (${selecionados.length})`}
                        </button>
                    {/if}
                </div>
            </div>
        {/if}
        {#if filtrados.length === 0}
            <p class="sys-vazio">{eventos.length === 0
                ? 'Nenhum cronograma de aprendizagem gravado pelo Diário de aprendizagem.'
                : 'Nenhum evento com plano para os filtros escolhidos.'}</p>
        {:else}
            <div class="gs-lista-tabela">
                <Table hoverable={true} striped={true} border={false} class="sys-tabela" aria-label="Diários de aprendizagem cadastrados">
                    <thead>
                        <tr>
                            <th scope="col"><span class="gs-oculto">Selecionar</span></th>
                            <th scope="col">Data</th>
                            <th scope="col">Evento</th>
                            <th scope="col">Agenda</th>
                            <th scope="col">Unidades didáticas</th>
                            <th scope="col">Discentes</th>
                            <th scope="col">Registrado por</th>
                            <th scope="col"><span class="gs-oculto">Ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        {#each visiveis as evento (evento.id)}
                            <TableBodyRow class={aberto === evento.id ? 'gs-linha-ativa' : ''}>
                                <td><input type="checkbox" class="sys-caixa-selecao" checked={selecionados.includes(evento.id)}
                                    aria-label={`Selecionar ${evento.name}`} onchange={() => alternar(evento.id)} /></td>
                                <td>{dataDoCalendario(evento.datacalendario, evento.data)}<div class="sys-muted">{evento.starttime}–{evento.endtime}</div></td>
                                <td>{evento.name || SEM_DATA}<div class="sys-muted">{evento.curso || SEM_DATA}</div></td>
                                <td>{evento.agenda || SEM_DATA}</td>
                                <td>{juntar(evento.unidades)}</td>
                                <td>{evento.discentes}</td>
                                <td>{evento.registradopor || SEM_DATA}<div class="sys-muted">{dataHora(evento.timemodified)}</div></td>
                                <td class="gs-lista-acoes-celula">
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                        aria-haspopup="dialog"
                                        onclick={(e) => void abrirDetalhe(evento.id, e)}>
                                        Detalhes<span class="gs-oculto"> {evento.name}</span>
                                    </button>
                                </td>
                            </TableBodyRow>
                        {/each}
                    </tbody>
                </Table>
            </div>
            <Paginacao pagina={paginaMostrada} {paginas} rotulo="diários de aprendizagem cadastrados"
                aoMudar={(nova) => (pagina = nova)} />
        {/if}
    </div>
    </details>
</section>

{#if eventoAberto}
    <!-- Detalhes do diário: embaixo da tabela de Cadastrados (padrão do relatório de avisos). -->
    <section class="sys-cartao gs-detalhe-pagina" aria-labelledby="gs-relatorio-diario-detalhe-titulo"
        tabindex="-1" bind:this={painelDetalhe}>
        <div class="sys-cartao-corpo">
            <div class="gs-detalhe-pagina-cabecalho">
                <h3 id="gs-relatorio-diario-detalhe-titulo">Detalhes do diário de aprendizagem</h3>
                <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm"
                    onclick={() => void fecharDetalhe()}>Fechar</button>
            </div>
            <p class="sys-muted">
                {dataDoCalendario(eventoAberto.datacalendario, eventoAberto.data)} · {eventoAberto.starttime}–{eventoAberto.endtime}
                · {eventoAberto.name || SEM_DATA} · {eventoAberto.agenda || SEM_DATA}
                · {juntar(eventoAberto.unidades)} · Registrado por {eventoAberto.registradopor || SEM_DATA}
            </p>
            <div class="gs-lista-tabela">
                <Table striped={true} border={false} class="sys-tabela"
                    aria-label={`Diário de aprendizagem dos discentes em ${eventoAberto.name}`}>
                    <thead>
                        <tr>
                            <th scope="col">Discente</th>
                            <th scope="col">Observações</th>
                            <th scope="col">Fatos observados</th>
                            <th scope="col">Metodologias</th>
                            <th scope="col">Ementas</th>
                            <th scope="col">Conteúdos curriculares</th>
                        </tr>
                    </thead>
                    <tbody>
                        {#each eventoAberto.alunos as aluno (aluno.userid)}
                            <TableBodyRow>
                                <td><strong>{aluno.nome}</strong><div class="sys-muted">{aluno.email}</div></td>
                                <td>{aluno.observacao || SEM_DATA}</td>
                                <td>
                                    {#if aluno.fatos.length}
                                        <span class="gs-plano-eventos-selos">
                                            {#each aluno.fatos as fato (fato.id)}<Selo tom="aviso" tamanho="sm">{rotulo(fato)}</Selo>{/each}
                                        </span>
                                    {:else}{SEM_DATA}{/if}
                                </td>
                                <td>{juntar(aluno.metodologias)}</td>
                                <td>{juntar(aluno.ementas)}</td>
                                <td>{juntar(aluno.conteudos)}</td>
                            </TableBodyRow>
                        {/each}
                    </tbody>
                </Table>
            </div>
        </div>
    </section>
{/if}

<DialogoConfirmacao aberto={confirmandoExclusao} titulo="Excluir diários de aprendizagem"
    mensagem={`Excluir o diário de aprendizagem de ${selecionados.length} evento(s)? O registro de todos os discentes nesses eventos também sai.`}
    textoConfirmar="Excluir" aoConfirmar={() => void excluirSelecionados()}
    aoCancelar={() => (confirmandoExclusao = false)} />

{#if imprimindo.length}
    <!-- Só as fichas vão para a impressão: a regra vale pela presença do documento no <body>. -->
    <section class="gs-relatorio-impressao gs-impressao-fichas gs-pdf-plano-doc" use:portal
        aria-label="Cronograma de aprendizagem por evento para impressão">
        {#each imprimindo as evento (evento.id)}
            <article class="gs-pdf-plano-ficha">
                <header>
                    <p class="gs-pdf-plano-inst">ACADEMIA DA FORÇA AÉREA · DIVISÃO DE ENSINO</p>
                    <h1>CRONOGRAMA DE APRENDIZAGEM POR EVENTO</h1>
                    <p><strong>Dia:</strong> {dataDoCalendario(evento.datacalendario, evento.data)} · {evento.starttime}–{evento.endtime}
                        · <strong>Evento:</strong> {evento.name} · <strong>Agenda:</strong> {evento.agenda || SEM_DATA}</p>
                    <p><strong>Curso:</strong> {evento.curso || SEM_DATA} · <strong>Unidades didáticas:</strong> {juntar(evento.unidades)}
                        · <strong>Registrado por:</strong> {evento.registradopor || SEM_DATA}</p>
                </header>
                <table>
                    <tbody>
                        <tr>
                            <th>Discente</th><th>Observações</th><th>Fatos observados</th>
                            <th>Metodologias</th><th>Ementas</th><th>Conteúdos curriculares</th>
                        </tr>
                        {#each evento.alunos as aluno (aluno.userid)}
                            <tr>
                                <td>{aluno.nome}</td>
                                <td>{aluno.observacao || SEM_DATA}</td>
                                <td>{juntar(aluno.fatos)}</td>
                                <td>{juntar(aluno.metodologias)}</td>
                                <td>{juntar(aluno.ementas)}</td>
                                <td>{juntar(aluno.conteudos)}</td>
                            </tr>
                        {/each}
                        <tr><td colspan="6"><strong>Total de discentes:</strong> {evento.discentes}</td></tr>
                    </tbody>
                </table>
            </article>
        {/each}
    </section>
{/if}

<svelte:head>
    {#if imprimindo.length}
        {@html '<style id="gs-pdf-plano-pagina">@page { size: A4 landscape; margin: 12mm; }</style>'}
    {/if}
</svelte:head>

<style>
    .gs-plano-eventos-selos {
        display: flex;
        flex-wrap: wrap;
        gap: 0.25rem;
    }
    .gs-kpi {
        display: grid;
        gap: 0.1rem;
    }
    .gs-pdf-plano-doc {
        display: none;
    }
    @media print {
        :global(body:has(> .gs-pdf-plano-doc) > *:not(.gs-pdf-plano-doc)) {
            display: none !important;
        }
        :global(body:has(> .gs-pdf-plano-doc)) {
            margin: 0 !important;
            padding: 0 !important;
        }
        .gs-pdf-plano-doc {
            display: block !important;
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            font-size: 9pt;
        }
        .gs-pdf-plano-doc,
        .gs-pdf-plano-doc :global(*) {
            visibility: visible;
        }
        .gs-pdf-plano-ficha {
            break-after: page;
        }
        .gs-pdf-plano-ficha:last-child {
            break-after: auto;
        }
        .gs-pdf-plano-ficha header {
            text-align: center;
            margin-bottom: 4mm;
        }
        .gs-pdf-plano-ficha h1 {
            margin: 1mm 0;
            font-size: 12pt;
        }
        .gs-pdf-plano-ficha p {
            margin: 0.5mm 0;
        }
        .gs-pdf-plano-ficha table {
            width: 100%;
            border-collapse: collapse;
        }
        .gs-pdf-plano-ficha th,
        .gs-pdf-plano-ficha td {
            border: 1px solid currentColor;
            padding: 1mm 1.5mm;
            vertical-align: top;
            text-align: left;
        }
        .gs-pdf-plano-ficha tr {
            break-inside: avoid;
        }
    }
</style>
