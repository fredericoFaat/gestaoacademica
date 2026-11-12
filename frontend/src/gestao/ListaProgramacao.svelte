<script lang="ts">
    import { Table, TableBodyRow } from 'flowbite-svelte';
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
    import FiltroColuna from '../lib/FiltroColuna.svelte';
    import { casaFiltro } from '../lib/filtros';
    import { paginar, totalPaginas } from '../lib/paginar';
    import type { Agenda, EntidadeCsv, EntidadeProgramacao, HorarioModalidade, Programacao, RegistroProgramacao } from '../lib/types';

    let {
        config,
        entidade,
        versao = 0,
        aoEditar,
        aoErro,
        aoSucesso,
        aoDetalhar,
    }: {
        config: ConfigApp;
        entidade: EntidadeProgramacao;
        versao?: number;
        aoEditar: (registro: RegistroProgramacao) => void;
        aoErro: (mensagem: string) => void;
        aoSucesso: (mensagem: string) => void;
        aoDetalhar: (registro: RegistroProgramacao, gatilho: HTMLElement) => void;
    } = $props();

    const ROTULO: Record<EntidadeProgramacao, string> = {
        agenda: 'Agenda',
        modalidade: 'Modalidade de horário',
        programacao: 'Programação',
    };

    // A etapa "modalidade" da tela chama-se "horario_modalidade" no CSV.
    const CSV: Record<EntidadeProgramacao, EntidadeCsv> = {
        agenda: 'agenda',
        modalidade: 'horario_modalidade',
        programacao: 'programacao',
    };

    let agendas = $state<Agenda[]>([]);
    let modalidades = $state<HorarioModalidade[]>([]);
    let programacoes = $state<Programacao[]>([]);
    // Filtro da lista de agendas pelo curso acadêmico do cadastro delas (etapa
    // Agenda): 0 = todos, -1 = agendas sem curso. Vale só para a etapa Agenda.
    let cursoFiltro = $state(0);
    let cursosDasAgendas = $derived.by(() => {
        const mapa = new Map<number, string>();
        for (const agenda of agendas) {
            const id = Number(agenda.cursoid ?? 0);
            if (id > 0 && !mapa.has(id)) {
                mapa.set(id, agenda.cursonome || `#${id}`);
            }
        }
        return [...mapa].map(([id, nome]) => ({ id, nome }));
    });
    // Filtros por coluna da lista de agendas, somados ao filtro de curso.
    let filtroId = $state('');
    let filtroArquivado = $state('');
    let filtroTitulo = $state('');
    let filtroDescricao = $state('');
    let filtroCurso = $state('');
    let filtroModalidadeAgenda = $state('');
    let filtroSubturmasAgenda = $state('');
    let filtroTempoAgenda = $state('');
    let agendasFiltradas = $derived(agendas
        .filter((agenda) => cursoFiltro === 0 ? true
            : cursoFiltro === -1 ? Number(agenda.cursoid ?? 0) <= 0
                : Number(agenda.cursoid ?? 0) === cursoFiltro)
        .filter((agenda) => casaFiltro(String(agenda.id), filtroId)
        && casaFiltro(textoArquivado(agenda.arquivado), filtroArquivado)
            && casaFiltro(agenda.title, filtroTitulo)
            && casaFiltro(agenda.description ?? '', filtroDescricao)
            && casaFiltro(agenda.modalidadecode || agenda.modalidadenome || SEM_DATA, filtroModalidadeAgenda)
            && casaFiltro(textoCursoAgenda(agenda), filtroCurso)
            && casaFiltro(textoSubturmasAgenda(agenda), filtroSubturmasAgenda)
            && casaFiltro(String(agenda.tempolimite ?? ''), filtroTempoAgenda)));
    // Filtros por coluna da lista de modalidades de horário (etapa Modalidade de horário).
    let filtroModalidadeId = $state('');
    let filtroModalidadeTitulo = $state('');
    let filtroModalidadeEventos = $state('');
    let modalidadesFiltradas = $derived(modalidades.filter((modalidade) => casaFiltro(String(modalidade.id), filtroModalidadeId)
        && casaFiltro(modalidade.title, filtroModalidadeTitulo)
        && casaFiltro(textoEventos(modalidade), filtroModalidadeEventos)));
    // Filtros por coluna da lista de programações (etapa Edição de programação).
    let filtroProgramacao = $state({ id: '', agenda: '', modalidade: '', dias: '' });
    let programacoesFiltradas = $derived(programacoes.filter((programacao) =>
        casaFiltro(String(programacao.id), filtroProgramacao.id)
        && casaFiltro(textoAgenda(programacao), filtroProgramacao.agenda)
        && casaFiltro(programacao.modalidadecode || programacao.modalidadenome || SEM_DATA, filtroProgramacao.modalidade)
        && casaFiltro(String(programacao.totaldias), filtroProgramacao.dias)));
    let carregando = $state(true);
    let paraExcluir = $state<RegistroProgramacao | null>(null);
    // Seleção em lote (§16): a chave da entidade é a mesma do serviço de exclusão
    // (`horario_modalidade` na etapa "modalidade").
    let selecionados = $state<number[]>([]);
    const LOTE: Record<EntidadeProgramacao, string> = {
        agenda: 'agenda',
        modalidade: 'horario_modalidade',
        programacao: 'programacao',
    };
    let itensLote = $derived(entidade === 'agenda' ? agendasFiltradas
        : entidade === 'modalidade' ? modalidadesFiltradas : programacoesFiltradas);
    let geracao = 0;
    // Cadastrados paginados de 5 em 5, por etapa aberta (§6).
    let pagina = $state(1);
    let entidadeAnterior: EntidadeProgramacao | null = null;
    let cursoAnterior = 0;
    let paginas = $derived(totalPaginas(itensLote));
    let paginaMostrada = $derived(Math.min(pagina, paginas));
    let agendasPagina = $derived(paginar(agendasFiltradas, pagina));
    let modalidadesPagina = $derived(paginar(modalidadesFiltradas, pagina));
    let programacoesPagina = $derived(paginar(programacoesFiltradas, pagina));
    // O tipo explícito é a união das etapas: sem ele o TS fixa a primeira lista.
    let itensLotePagina = $derived(paginar<RegistroProgramacao>(itensLote, pagina));
    /** Zera os filtros de coluna da etapa aberta. */
    function limparFiltros(): void {
        filtroId = '';
        filtroArquivado = '';
        filtroTitulo = '';
        filtroDescricao = '';
        filtroCurso = '';
        filtroModalidadeAgenda = '';
        filtroModalidadeId = '';
        filtroModalidadeTitulo = '';
        filtroModalidadeEventos = '';
        filtroProgramacao.id = '';
        filtroProgramacao.agenda = '';
        filtroProgramacao.modalidade = '';
        filtroProgramacao.dias = '';
    }

    /** Texto da coluna Eventos da modalidade de horário, o mesmo desenhado na célula. */
    function textoEventos(modalidade: HorarioModalidade): string {
        return modalidade.eventos.length > 0
            ? modalidade.eventos.map((evento) => `${evento.name} (${evento.starttime}–${evento.endtime})`).join(', ')
            : SEM_DATA;
    }

    /** Texto da coluna Curso da agenda, o mesmo usado no filtro. */
    function textoCursoAgenda(agenda: Agenda): string {
        return (agenda.cursonome ?? '').trim();
    }

    /** Texto da coluna Subturmas da agenda, o mesmo usado no filtro. */
    function textoSubturmasAgenda(agenda: Agenda): string {
        return (agenda.subturmas ?? []).join(', ');
    }

    /** Texto da coluna Agenda da programação, o mesmo desenhado na célula. */
    function textoAgenda(programacao: Programacao): string {
        const base = programacao.agendacode || programacao.agendanome || SEM_DATA;
        return programacao.agendacurso ? `${base} — ${programacao.agendacurso}` : base;
    }

    $effect(() => {
        // Trocar de etapa começa na primeira página daquela lista, sem os
        // filtros da anterior.
        if (entidadeAnterior === entidade) return;
        entidadeAnterior = entidade;
        limparFiltros();
        pagina = 1;
    });
    $effect(() => {
        // Trocar o filtro de curso volta à primeira página da lista de agendas.
        if (cursoAnterior === cursoFiltro) return;
        cursoAnterior = cursoFiltro;
        pagina = 1;
    });

    async function carregar(): Promise<void> {
        const minha = ++geracao;
        carregando = true;
        const r = await operationApi<{
            agendas: Agenda[];
            modalidades: HorarioModalidade[];
            programacoes: Programacao[];
        }>(config.apiUrl, config.sesskey, 'programacao_listar');
        if (minha !== geracao) return;
        carregando = false;
        if (r.ok) {
            agendas = r.agendas;
            modalidades = r.modalidades;
            programacoes = r.programacoes;
        } else {
            aoErro(r.error);
        }
    }

    async function excluir(): Promise<void> {
        const alvo = paraExcluir;
        paraExcluir = null;
        if (!alvo) return;
        const r = await operationApi(config.apiUrl, config.sesskey, 'programacao_excluir', {
            entidade: alvo.entidade,
            id: alvo.id,
        });
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        // `aoSucesso` sobe ao App, que incrementa 'versao' e dispara a recarga
        // pelo $effect: chamar carregar() aqui repetiria a requisição.
        aoSucesso(`${ROTULO[alvo.entidade]} excluído.`);
    }

    $effect(() => {
        void versao;
        untrack(carregar);
    });
</script>

<div aria-busy={carregando}>
    <BotaoExportar {config} entidade={CSV[entidade]} {aoErro} />
    <!-- Exclusão (em lote ou da linha) é da gestão (`manage`): o técnico acadêmico
         vê a lista, exporta e edita, mas não exclui. -->
    {#if config.podeGerir === true}
        <SelecaoLote {config} entidade={LOTE[entidade]} itens={itensLotePagina} bind:selecionados {aoErro} {aoSucesso} />
    {/if}
    {#if carregando}
        <p class="sys-muted" role="status">Carregando…</p>
    {:else if entidade === 'agenda'}
        {#if agendas.length > 0}
            <label class="sys-label" for="gs-agendas-curso">Curso</label>
            <select id="gs-agendas-curso" class="sys-selecao" value={cursoFiltro}
                onchange={(evento) => (cursoFiltro = Number(evento.currentTarget.value))}>
                <option value={0}>Todos os cursos</option>
                <option value={-1}>Sem curso</option>
                {#each cursosDasAgendas as curso (curso.id)}
                    <option value={curso.id}>{curso.nome}</option>
                {/each}
            </select>
        {/if}
        {#if agendas.length === 0}
            <p class="sys-vazio">Nenhuma agenda cadastrada.</p>
        {:else}
            <div class="gs-lista-tabela">
                <Table hoverable={true} striped={true} border={false}
                    class="sys-tabela gs-cadastrados-tabela" aria-label="Cadastrados: Agenda">
                    <thead>
                        <tr>
                            <th scope="col"><span class="sr-only">Seleção</span></th>
                            <th scope="col">ID</th>
                            <th scope="col">Título</th>
                            <th scope="col">Descrição</th>
                            <th scope="col">Modalidade</th>
                            <th scope="col">Curso</th>
                            <th scope="col">Subturmas</th>
                            <th scope="col">Tempo limite (min)</th>
                            <th scope="col">Arquivado</th>
                            <th scope="col"><span class="sys-muted">Ações</span></th>
                        </tr>
                    <tr class="gs-filtros">
                        <th scope="col"><span class="sr-only">Filtros</span></th>
                        <FiltroColuna rotulo="ID" bind:valor={filtroId} />
                        <FiltroColuna rotulo="Título" bind:valor={filtroTitulo} />
                        <FiltroColuna rotulo="Descrição" bind:valor={filtroDescricao} />
                        <FiltroColuna rotulo="Modalidade" bind:valor={filtroModalidadeAgenda} />
                        <FiltroColuna rotulo="Curso" bind:valor={filtroCurso} />
                        <FiltroColuna rotulo="Subturmas" bind:valor={filtroSubturmasAgenda} />
                        <FiltroColuna rotulo="Tempo limite" bind:valor={filtroTempoAgenda} />
                        <FiltroColuna rotulo="Arquivado" bind:valor={filtroArquivado} />
                        <th scope="col"><span class="sr-only">Sem filtro em ações</span></th>
                    </tr>
                    </thead>
                    <tbody>
                        {#if agendasPagina.length === 0}
                            <tr>
                                <td colspan="10" class="sys-muted gs-filtro-vazio">
                                    Nenhuma agenda encontrada com os filtros.
                                </td>
                            </tr>
                        {/if}
                        {#each agendasPagina as agenda (agenda.id)}
                            <TableBodyRow>
                                <td><SelecaoCaixa id={agenda.id} rotulo={agenda.title || agenda.name} bind:selecionados /></td>
                                <td><code title="Use Nome#id no CSV para desambiguar">{agenda.id}</code></td>
                                <td>{agenda.title}</td>
                                <td>{agenda.description || SEM_DATA}</td>
                                <td>{agenda.modalidadecode || SEM_DATA}</td>
                                <td>{textoCursoAgenda(agenda) || SEM_DATA}</td>
                                <td>{textoSubturmasAgenda(agenda) || SEM_DATA}</td>
                                <td>{agenda.tempolimite ?? SEM_DATA}</td>
                                <td>{textoArquivado(agenda.arquivado)}</td>
                                <td class="gs-acoes">
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                        onclick={() => aoEditar(agenda)}>
                                        Editar<span class="sr-only"> {agenda.title || agenda.name}</span>
                                    </button>
                                    {#if config.podeGerir === true}
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                        onclick={(e) => aoDetalhar(agenda, e.currentTarget as HTMLElement)}>
                                        Detalhes<span class="sr-only"> {agenda.title || agenda.name}</span>
                                    </button>
                                    {/if}
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-xs"
                                        onclick={() => (paraExcluir = agenda)}>
                                        Excluir<span class="sr-only"> {agenda.title || agenda.name}</span>
                                    </button>
                                </td>
                            </TableBodyRow>
                        {/each}
                    </tbody>
                </Table>
            </div>
            <Paginacao pagina={paginaMostrada} paginas={paginas} rotulo="agendas"
                aoMudar={(nova) => (pagina = nova)} />
        {/if}
    {:else if entidade === 'modalidade'}
        {#if modalidades.length === 0}
            <p class="sys-vazio">Nenhuma modalidade de horário cadastrada.</p>
        {:else}
            <div class="gs-lista-tabela">
                <Table hoverable={true} striped={true} border={false}
                    class="sys-tabela gs-cadastrados-tabela" aria-label="Cadastrados: Modalidade de horário">
                    <thead>
                        <tr>
                            <th scope="col"><span class="sr-only">Seleção</span></th>
                            <th scope="col">ID</th>
                            <th scope="col">Título</th>
                            <th scope="col">Eventos</th>
                            <th scope="col">Arquivado</th>
                            <th scope="col"><span class="sys-muted">Ações</span></th>
                        </tr>
                        <tr class="gs-filtros">
                            <th scope="col"><span class="sr-only">Filtros</span></th>
                            <FiltroColuna rotulo="ID" bind:valor={filtroModalidadeId} />
                            <FiltroColuna rotulo="Título" bind:valor={filtroModalidadeTitulo} />
                            <FiltroColuna rotulo="Eventos" bind:valor={filtroModalidadeEventos} />
                            <FiltroColuna rotulo="Arquivado" bind:valor={filtroArquivado} />
                            <th scope="col"><span class="sr-only">Sem filtro em ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        {#if modalidadesPagina.length === 0}
                            <tr>
                                <td colspan="6" class="sys-muted gs-filtro-vazio">
                                    Nenhuma modalidade de horário encontrada com os filtros.
                                </td>
                            </tr>
                        {/if}
                        {#each modalidadesPagina as modalidade (modalidade.id)}
                            <TableBodyRow>
                                <td><SelecaoCaixa id={modalidade.id} rotulo={modalidade.title || modalidade.name} bind:selecionados /></td>
                                <td><code title="Use Nome#id no CSV para desambiguar">{modalidade.id}</code></td>
                                <td>{modalidade.title}</td>
                                <td>{textoEventos(modalidade)}</td>
                                <td>{textoArquivado(modalidade.arquivado)}</td>
                                <td class="gs-acoes">
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                        onclick={() => aoEditar(modalidade)}>
                                        Editar<span class="sr-only"> {modalidade.title || modalidade.name}</span>
                                    </button>
                                    {#if config.podeGerir === true}
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                        onclick={(e) => aoDetalhar(modalidade, e.currentTarget as HTMLElement)}>
                                        Detalhes<span class="sr-only"> {modalidade.title || modalidade.name}</span>
                                    </button>
                                    {/if}
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-xs"
                                        onclick={() => (paraExcluir = modalidade)}>
                                        Excluir<span class="sr-only"> {modalidade.title || modalidade.name}</span>
                                    </button>
                                </td>
                            </TableBodyRow>
                        {/each}
                    </tbody>
                </Table>
            </div>
            <Paginacao pagina={paginaMostrada} paginas={paginas} rotulo="modalidades de horário"
                aoMudar={(nova) => (pagina = nova)} />
        {/if}
    {:else}
        {#if programacoes.length === 0}
            <p class="sys-vazio">Nenhuma programação cadastrada.</p>
        {:else}
            <div class="gs-lista-tabela">
                <Table hoverable={true} striped={true} border={false}
                    class="sys-tabela gs-cadastrados-tabela" aria-label="Cadastrados: Programação">
                    <thead>
                        <tr>
                            <th scope="col"><span class="sr-only">Seleção</span></th>
                            <th scope="col">ID</th>
                            <th scope="col">Agenda</th>
                            <th scope="col">Modalidade de horários</th>
                            <th scope="col">Dias</th>
                            <th scope="col"><span class="sys-muted">Ações</span></th>
                        </tr>
                        <tr class="gs-filtros">
                            <th scope="col"><span class="sr-only">Filtros</span></th>
                            <FiltroColuna rotulo="ID" bind:valor={filtroProgramacao.id} />
                            <FiltroColuna rotulo="Agenda" bind:valor={filtroProgramacao.agenda} />
                            <FiltroColuna rotulo="Modalidade de horários" bind:valor={filtroProgramacao.modalidade} />
                            <FiltroColuna rotulo="Dias" bind:valor={filtroProgramacao.dias} />
                            <th scope="col"><span class="sr-only">Sem filtro em ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        {#if programacoesPagina.length === 0}
                            <tr>
                                <td colspan="6" class="sys-muted gs-filtro-vazio">
                                    Nenhuma programação encontrada com os filtros.
                                </td>
                            </tr>
                        {/if}
                        {#each programacoesPagina as programacao (programacao.id)}
                            <TableBodyRow>
                                <td><SelecaoCaixa id={programacao.id} rotulo={programacao.agendacode || String(programacao.id)} bind:selecionados /></td>
                                <td><code title="Use Nome#id no CSV para desambiguar">{programacao.id}</code></td>
                                <td>{textoAgenda(programacao)}</td>
                                <td>{programacao.modalidadecode || programacao.modalidadenome || SEM_DATA}</td>
                                <td>{programacao.totaldias}</td>
                                <td class="gs-acoes">
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                        onclick={() => aoEditar(programacao)}>
                                        Editar<span class="sr-only"> {programacao.agendacode}</span>
                                    </button>
                                    {#if config.podeGerir === true}
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                        onclick={(e) => aoDetalhar(programacao, e.currentTarget as HTMLElement)}>
                                        Detalhes<span class="sr-only"> {programacao.agendacode}</span>
                                    </button>
                                    {/if}
                                    {#if config.podeGerir === true}
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-xs"
                                        onclick={() => (paraExcluir = programacao)}>
                                        Excluir<span class="sr-only"> {programacao.agendacode}</span>
                                    </button>
                                    {/if}
                                </td>
                            </TableBodyRow>
                        {/each}
                    </tbody>
                </Table>
            </div>
            <Paginacao pagina={paginaMostrada} paginas={paginas} rotulo="programações"
                aoMudar={(nova) => (pagina = nova)} />
        {/if}
    {/if}
</div>

<DialogoConfirmacao
    aberto={paraExcluir !== null}
    titulo={paraExcluir ? `Excluir ${ROTULO[paraExcluir.entidade].toLowerCase()}` : 'Excluir registro'}
    mensagem={paraExcluir
        ? `Excluir "${paraExcluir.name}"? A ação será registrada no histórico de auditoria e não pode ser desfeita.`
        : ''}
    textoConfirmar="Excluir"
    aoConfirmar={excluir}
    aoCancelar={() => (paraExcluir = null)}
/>
