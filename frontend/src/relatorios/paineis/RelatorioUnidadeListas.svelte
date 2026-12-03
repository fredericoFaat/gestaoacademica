<script lang="ts">
    /**
     * "Relatório por unidade didática" e "Relatório por docente designado" do card
     * Relatório em PDF das listas — a mesma tabela, com o segundo seletor pelo
     * `modo`:
     *
     * - `unidade`: curso acadêmico → unidade didática (as do currículo do vínculo
     *   do curso, catálogo `listascursos`) → listas cujos eventos citam a unidade;
     * - `docente`: curso acadêmico → docente com designação em alguma unidade do
     *   curso (`relatorio_lista_docentes`) → listas em que ele é o docente designado.
     *
     * Somente leitura (sem auditoria, §10); o CSV é de relatório (`lib/csv.ts`).
     */
    import { Table, TableBodyRow } from 'flowbite-svelte';
    import { operationApi } from '../../lib/api';
    import type { ConfigApp } from '../../lib/mount';
    import { baixarCsv } from '../../lib/csv';
    import { dataDoDia, SEM_DATA, dataCurta } from '../../lib/datas';
    import Alerta from '../../lib/ui/Alerta.svelte';
    import Selo from '../../lib/ui/Selo.svelte';
    import FiltroColuna from '../../lib/FiltroColuna.svelte';
    import { casaFiltro } from '../../lib/filtros';
    import BarChart from '../../lib/graficos/BarChart.svelte';
    import type { Barra } from '../../lib/graficos/types';
    import type { CursoListas } from '../tipos';

    interface LinhaUnidade {
        enqueteid: number;
        title: string;
        data: number;
        eventos: { data: number; nome: string; starttime: string; endtime: string }[];
        /** Siglas das unidades didáticas dos eventos. */
        unidades: string[];
        discentes: number;
        presentes: number;
        ausentes: number;
        motivos: { rotulo: string; quantidade: number }[];
        observacoes: string;
        docente: string;
        docenteausente: boolean;
        encaminhador: string;
        reprogramacao: boolean;
        unidadereprogramada: string;
        acessoirregular: boolean;
        presencadeturma: boolean;
        projeto: string;
        tipo: string;
        arquivado: boolean;
        etapa: string;
    }

    /** Frequência da turma numa unidade didática, pela carga horária. */
    interface FrequenciaTurma {
        id: number;
        nome: string;
        listas: number;
        discentes: number;
        presencas: number;
        ausencias: number;
        horasregistradas: number;
        horasausentes: number;
        cargahoraria: number;
        percentual: number | null;
        base: 'carga' | 'listas';
        /** Horas dos encontros registrados ÷ carga horária (%). */
        execucao: number | null;
    }

    interface RelatorioUnidade {
        unidades?: FrequenciaTurma[];
        /** O escolhido no segundo seletor: `unidade` ou `docente`, conforme o modo. */
        unidade?: { id: number; nome: string };
        docente?: { id: number; nome: string };
        resumo: { listas: number; presencas: number; ausencias: number; percentual: number | null };
        listas: LinhaUnidade[];
    }

    let { config, cursos, modo = 'unidade' }: {
        config: ConfigApp;
        cursos: CursoListas[];
        modo?: 'unidade' | 'docente';
    } = $props();

    let cursoid = $state(0);
    // Unidade didática ou docente escolhido, conforme o modo.
    let unidadeid = $state(0);
    let docentes = $state<{ id: number; nome: string }[]>([]);
    let carregandoDocentes = $state(false);
    let rotuloAlvo = $derived(modo === 'docente' ? 'Docente designado' : 'Unidade didática');
    let relatorio = $state<RelatorioUnidade | null>(null);
    let nomeAlvo = $derived(relatorio?.unidade?.nome ?? relatorio?.docente?.nome ?? '');
    let carregando = $state(false);
    let erro = $state('');
    let unidades = $derived(modo === 'docente'
        ? docentes
        : cursos.find((curso) => curso.id === cursoid)?.unidades ?? []);
    // Contador de geração: resposta atrasada de uma escolha anterior é descartada.
    let geracao = 0;

    async function aoTrocarCurso(): Promise<void> {
        const minha = ++geracao;
        unidadeid = 0;
        relatorio = null;
        erro = '';
        carregando = false;
        docentes = [];
        if (modo !== 'docente' || !cursoid) {
            return;
        }
        carregandoDocentes = true;
        const r = await operationApi<{ docentes: { id: number; nome: string }[] }>(config.apiUrl, config.sesskey,
            'relatorio_lista_docentes', { cursoid });
        if (minha !== geracao) {
            return;
        }
        carregandoDocentes = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        docentes = r.docentes;
    }

    async function carregar(): Promise<void> {
        const minha = ++geracao;
        relatorio = null;
        erro = '';
        if (!cursoid || !unidadeid) {
            carregando = false;
            return;
        }
        carregando = true;
        const r = await operationApi<{ relatorio: RelatorioUnidade }>(config.apiUrl, config.sesskey,
            modo === 'docente' ? 'relatorio_lista_docente' : 'relatorio_lista_unidade',
            modo === 'docente' ? { cursoid, docenteid: unidadeid } : { cursoid, unidadeid });
        if (minha !== geracao) {
            return;
        }
        carregando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        relatorio = r.relatorio;
    }

    // Painel do relatório por docente: presença da turma em cada unidade pela
    // carga horária e execução da carga (horas registradas ÷ carga).
    let unidadesPainel = $derived(modo === 'docente' ? relatorio?.unidades ?? [] : []);
    let barrasPainel = $derived<Barra[]>(unidadesPainel
        .filter((unidade) => unidade.percentual !== null)
        .map((unidade) => ({ id: unidade.id, rotulo: unidade.nome, valor: unidade.percentual ?? 0, max: 100 })));

    function numero(valor: number | null, sufixo: string): string {
        return valor === null ? SEM_DATA : `${String(Math.round(valor * 100) / 100).replace('.', ',')}${sufixo}`;
    }

    function simNao(valor: boolean): string {
        return valor ? 'Sim' : 'Não';
    }

    function textoEventos(linha: LinhaUnidade): string {
        return linha.eventos.map((evento) =>
            `${dataDoDia(evento.data)} ${evento.starttime}–${evento.endtime} ${evento.nome}`).join(' / ') || SEM_DATA;
    }

    function textoMotivos(linha: LinhaUnidade): string {
        return linha.motivos.map((motivo) => `${motivo.rotulo} (${motivo.quantidade})`).join(', ') || SEM_DATA;
    }

    function textoDocente(linha: LinhaUnidade): string {
        return linha.docenteausente ? 'Docente ausente' : linha.docente || SEM_DATA;
    }

    function textoReprogramacao(linha: LinhaUnidade): string {
        return linha.reprogramacao ? `Sim — ${linha.unidadereprogramada || SEM_DATA}` : 'Não';
    }

    function textoSituacao(linha: LinhaUnidade): string {
        if (linha.arquivado) {
            return 'Arquivada';
        }
        return linha.etapa === 'arquivamento' ? 'Em arquivamento' : 'Em análise';
    }

    function percentualLista(linha: LinhaUnidade): string {
        return linha.discentes > 0 ? `${Math.round((linha.presentes * 1000) / linha.discentes) / 10}%` : SEM_DATA;
    }

    /**
     * Colunas da tabela: o texto de cada uma é o que a célula mostra, e é nele
     * que o filtro da coluna procura (sem acento e sem caixa, `lib/filtros.ts`).
     */
    const COLUNAS: { chave: string; rotulo: string; texto: (linha: LinhaUnidade) => string }[] = [
        { chave: 'lista', rotulo: 'Lista', texto: (l) => l.title },
        { chave: 'eventos', rotulo: 'Eventos', texto: textoEventos },
        { chave: 'unidades', rotulo: 'Unidades didáticas', texto: (l) => (l.unidades ?? []).join(', ') || SEM_DATA },
        { chave: 'discentes', rotulo: 'Discentes', texto: (l) => String(l.discentes) },
        { chave: 'presentes', rotulo: 'Presentes', texto: (l) => String(l.presentes) },
        { chave: 'ausentes', rotulo: 'Ausentes', texto: (l) => String(l.ausentes) },
        { chave: 'frequencia', rotulo: 'Frequência', texto: percentualLista },
        { chave: 'motivos', rotulo: 'Motivos de ausência', texto: textoMotivos },
        { chave: 'observacoes', rotulo: 'Observações', texto: (l) => l.observacoes || SEM_DATA },
        { chave: 'docente', rotulo: 'Docente designado', texto: textoDocente },
        { chave: 'encaminhador', rotulo: 'Encaminhada por', texto: (l) => l.encaminhador || SEM_DATA },
        { chave: 'reprogramacao', rotulo: 'Reprogramação', texto: textoReprogramacao },
        { chave: 'acesso', rotulo: 'Acesso irregular', texto: (l) => simNao(l.acessoirregular) },
        { chave: 'turma', rotulo: 'Presença de turma', texto: (l) => simNao(l.presencadeturma) },
        { chave: 'projeto', rotulo: 'Projeto pedagógico', texto: (l) => l.projeto || SEM_DATA },
        { chave: 'tipo', rotulo: 'Modalidade de fluxo', texto: (l) => l.tipo || SEM_DATA },
        { chave: 'situacao', rotulo: 'Situação', texto: textoSituacao },
    ];

    let filtro = $state<Record<string, string>>(Object.fromEntries(COLUNAS.map((coluna) => [coluna.chave, ''])));
    let filtroAtivo = $derived(Object.values(filtro).some((valor) => valor.trim() !== ''));
    let linhasFiltradas = $derived((relatorio?.listas ?? []).filter((linha) =>
        COLUNAS.every((coluna) => casaFiltro(coluna.texto(linha), filtro[coluna.chave] ?? ''))));

    function limparFiltros(): void {
        filtro = Object.fromEntries(COLUNAS.map((coluna) => [coluna.chave, '']));
    }

    function exportarCsv(): void {
        if (!relatorio) {
            return;
        }
        const linhas: string[][] = [[
            'Lista', 'Data', 'Eventos', 'Unidades didáticas', 'Discentes', 'Presentes', 'Ausentes', 'Frequência', 'Motivos de ausência',
            'Observações', 'Docente designado', 'Encaminhada por', 'Reprogramação', 'Acesso irregular',
            'Presença de turma', 'Projeto pedagógico', 'Modalidade de fluxo', 'Situação',
        ]];
        // Sai o que a tabela mostra: com filtro de coluna, só as linhas filtradas.
        for (const linha of linhasFiltradas) {
            linhas.push([
                linha.title, dataCurta(linha.data), textoEventos(linha), (linha.unidades ?? []).join(' | '),
                String(linha.discentes),
                String(linha.presentes), String(linha.ausentes), percentualLista(linha), textoMotivos(linha),
                linha.observacoes, textoDocente(linha), linha.encaminhador, textoReprogramacao(linha),
                simNao(linha.acessoirregular), simNao(linha.presencadeturma), linha.projeto, linha.tipo,
                textoSituacao(linha),
            ]);
        }
        baixarCsv(`presenca-${modo}-${nomeAlvo.toLowerCase().replace(/\s+/g, '-')}.csv`, linhas);
    }
</script>

<div class="gs-md-corpo gs-rel-unidade-corpo">
    <aside class="gs-md-lateral" aria-label={`Filtros do relatório por ${rotuloAlvo.toLowerCase()}`}>
        <h4 class="gs-md-secao">Filtros</h4>
        <div class="gs-md-campos gs-rel-unidade-filtros">
            <div class="gs-rel-unidade-campo">
                <label class="sys-label" for={`gs-pdf-${modo}-curso`}>Curso acadêmico</label>
                <select id={`gs-pdf-${modo}-curso`} class="sys-selecao gs-rel-unidade-select" bind:value={cursoid}
                    onchange={() => void aoTrocarCurso()}>
                    <option value={0}>Selecione o curso…</option>
                    {#each cursos as curso (curso.id)}
                        <option value={curso.id}>{curso.nome}</option>
                    {/each}
                </select>
            </div>
            <div class="gs-rel-unidade-campo">
                <label class="sys-label" for={`gs-pdf-${modo}-alvo`}>{rotuloAlvo}</label>
                <select id={`gs-pdf-${modo}-alvo`} class="sys-selecao gs-rel-unidade-select" bind:value={unidadeid}
                    disabled={!cursoid || carregandoDocentes || unidades.length === 0} onchange={() => void carregar()}>
                    <option value={0}>
                        {carregandoDocentes ? 'Carregando docentes…'
                            : cursoid && unidades.length === 0
                                ? (modo === 'docente' ? 'Nenhum docente designado nas unidades do curso'
                                    : 'Nenhuma unidade no currículo do curso')
                                : (modo === 'docente' ? 'Selecione o docente…' : 'Selecione a unidade didática…')}
                    </option>
                    {#each unidades as unidade (unidade.id)}
                        <option value={unidade.id}>{unidade.nome}</option>
                    {/each}
                </select>
            </div>
        </div>

        {#if relatorio}
            <h4 class="gs-md-secao">Resumo do recorte</h4>
            <div class="gs-md-preenchimento">
                <span>Frequência nas listas</span>
                <span class="gs-md-preenchimento-linha">
                    <span class="gs-md-progresso" role="progressbar" aria-label="Frequência nas listas"
                        aria-valuemin={0} aria-valuemax={100}
                        aria-valuenow={relatorio.resumo.percentual ?? undefined}>
                        <span class="gs-md-progresso-barra"
                            style:width={`${Math.min(100, Math.max(0, relatorio.resumo.percentual ?? 0))}%`}></span>
                    </span>
                    <strong>{relatorio.resumo.percentual === null ? SEM_DATA : `${relatorio.resumo.percentual}%`}</strong>
                </span>
            </div>
            <ul class="gs-md-vinculos">
                <li class="gs-md-vinculo">
                    <span class="gs-md-vinculo-nome">
                        <span class="gs-rel-unidade-rotulo">Curso</span>
                        {cursos.find((c) => c.id === cursoid)?.nome ?? SEM_DATA}
                    </span>
                </li>
                <li class="gs-md-vinculo">
                    <span class="gs-md-vinculo-nome">
                        <span class="gs-rel-unidade-rotulo">{rotuloAlvo}</span>
                        {nomeAlvo || SEM_DATA}
                    </span>
                </li>
            </ul>
        {/if}
    </aside>

    <section class="gs-md-conteudo" aria-label={`Relatório de listas por ${rotuloAlvo.toLowerCase()}`}>
        <h4 class="gs-md-secao">
            {modo === 'docente' ? 'Presença por docente designado' : 'Presença por unidade didática'}
        </h4>

        {#if erro}
            <Alerta tom="erro" papel="alert">{erro}</Alerta>
        {/if}

        {#if carregando}
            <div class="gs-md-painel">
                <p class="sys-muted gs-rel-unidade-sem-margem" role="status" aria-busy="true">
                    Carregando listas de presença…
                </p>
            </div>
        {:else if relatorio}
            <dl class="gs-md-indicadores">
                <div class="gs-md-indicador">
                    <dt>Listas</dt>
                    <dd>{relatorio.resumo.listas}</dd>
                </div>
                <div class="gs-md-indicador">
                    <dt>Presenças</dt>
                    <dd>{relatorio.resumo.presencas}</dd>
                </div>
                <div class="gs-md-indicador">
                    <dt>Ausências</dt>
                    <dd>{relatorio.resumo.ausencias}</dd>
                </div>
                <div class="gs-md-indicador">
                    <dt>Frequência</dt>
                    <dd>{relatorio.resumo.percentual === null ? SEM_DATA : `${relatorio.resumo.percentual}%`}</dd>
                </div>
            </dl>

            <div class="gs-rel-unidade-resumo" role="status">
                {#if filtroAtivo}
                    <Selo tom="neutro">{linhasFiltradas.length} de {relatorio.listas.length} no filtro</Selo>
                    <button type="button" class="gs-md-botao gs-md-botao-contorno gs-rel-unidade-btn-sm"
                        onclick={limparFiltros}>Limpar filtros</button>
                {/if}
                <button type="button" class="gs-md-botao gs-md-botao-contorno gs-rel-unidade-btn-sm"
                    disabled={linhasFiltradas.length === 0} onclick={exportarCsv}>Exportar CSV</button>
            </div>

            {#if modo === 'docente' && unidadesPainel.length > 0}
                <!-- Presença da turma nas unidades didáticas do docente, pela carga horária. -->
                <section class="gs-md-painel gs-rel-unidade-painel" aria-labelledby="gs-rel-docente-painel-titulo">
                    <h4 id="gs-rel-docente-painel-titulo" class="gs-passo-subtitulo">
                        Presença nas unidades didáticas (carga horária)
                    </h4>
                    <p class="gs-md-nota gs-rel-unidade-regra">
                        <strong>Como é calculado:</strong> presença = (carga horária × discentes − horas de ausência)
                        ÷ (carga horária × discentes); execução = horas dos encontros registrados ÷ carga horária.
                    </p>
                    {#if barrasPainel.length > 0}
                        <BarChart barras={barrasPainel} sufixo="%"
                            ariaLabel={`Presença por unidade didática nas listas de ${nomeAlvo}`} />
                    {/if}
                    <div class="gs-rel-unidade-tabela">
                        <Table striped={true} border={false} class="sys-tabela"
                            aria-label="Presença por unidade didática pela carga horária">
                            <thead>
                                <tr>
                                    <th scope="col">Unidade didática</th>
                                    <th scope="col">Listas</th>
                                    <th scope="col">Discentes</th>
                                    <th scope="col">Presenças</th>
                                    <th scope="col">Ausências</th>
                                    <th scope="col">Horas de ausência</th>
                                    <th scope="col">Presença (% da carga horária)</th>
                                    <th scope="col">Horas registradas / carga horária</th>
                                    <th scope="col">Execução da carga</th>
                                </tr>
                            </thead>
                            <tbody>
                                {#each unidadesPainel as unidade (unidade.id)}
                                    <TableBodyRow>
                                        <th scope="row">{unidade.nome}</th>
                                        <td>{unidade.listas}</td>
                                        <td>{unidade.discentes}</td>
                                        <td>{unidade.presencas}</td>
                                        <td>{unidade.ausencias}</td>
                                        <td>{numero(unidade.horasausentes, ' h')}</td>
                                        <td>
                                            {numero(unidade.percentual, '%')}
                                            {#if unidade.base === 'listas' && unidade.percentual !== null}
                                                <span class="sys-muted">(sem carga horária: por listas)</span>
                                            {/if}
                                        </td>
                                        <td>
                                            {numero(unidade.horasregistradas, ' h')} /
                                            {unidade.cargahoraria > 0 ? numero(unidade.cargahoraria, ' h') : SEM_DATA}
                                        </td>
                                        <td>{numero(unidade.execucao, '%')}</td>
                                    </TableBodyRow>
                                {/each}
                            </tbody>
                        </Table>
                    </div>
                </section>
            {/if}

            <div class="gs-md-painel">
                {#if relatorio.listas.length === 0}
                    <p class="sys-vazio">Nenhuma lista de presença encontrada para a seleção.</p>
                {:else}
                    <div class="gs-rel-unidade-tabela">
                        <Table striped={true} border={false} class="sys-tabela"
                            aria-label={`Listas de presença de ${nomeAlvo}`}>
                            <thead>
                                <tr>
                                    <th scope="col">Lista</th>
                                    <th scope="col">Eventos</th>
                                    <th scope="col">Unidades didáticas</th>
                                    <th scope="col">Discentes</th>
                                    <th scope="col">Presentes</th>
                                    <th scope="col">Ausentes</th>
                                    <th scope="col">Frequência</th>
                                    <th scope="col">Motivos de ausência</th>
                                    <th scope="col">Observações</th>
                                    <th scope="col">Docente designado</th>
                                    <th scope="col">Encaminhada por</th>
                                    <th scope="col">Reprogramação</th>
                                    <th scope="col">Acesso irregular</th>
                                    <th scope="col">Presença de turma</th>
                                    <th scope="col">Projeto pedagógico</th>
                                    <th scope="col">Modalidade de fluxo</th>
                                    <th scope="col">Situação</th>
                                </tr>
                                <!-- Linha de filtro: um campo por coluna, na ordem do cabeçalho. -->
                                <tr class="gs-filtros">
                                    {#each COLUNAS as coluna (coluna.chave)}
                                        <FiltroColuna rotulo={coluna.rotulo} bind:valor={filtro[coluna.chave]} />
                                    {/each}
                                </tr>
                            </thead>
                            <tbody>
                                {#if linhasFiltradas.length === 0}
                                    <tr>
                                        <td colspan={COLUNAS.length} class="sys-vazio">Nenhuma lista no filtro das colunas.</td>
                                    </tr>
                                {/if}
                                {#each linhasFiltradas as linha (linha.enqueteid)}
                                    <TableBodyRow>
                                        <th scope="row">{linha.title}</th>
                                        <td>{textoEventos(linha)}</td>
                                        <td>{(linha.unidades ?? []).join(', ') || SEM_DATA}</td>
                                        <td>{linha.discentes}</td>
                                        <td>{linha.presentes}</td>
                                        <td>{linha.ausentes}</td>
                                        <td>{percentualLista(linha)}</td>
                                        <td>{textoMotivos(linha)}</td>
                                        <td>{linha.observacoes || SEM_DATA}</td>
                                        <td>{textoDocente(linha)}</td>
                                        <td>{linha.encaminhador || SEM_DATA}</td>
                                        <td>{textoReprogramacao(linha)}</td>
                                        <td>{simNao(linha.acessoirregular)}</td>
                                        <td>{simNao(linha.presencadeturma)}</td>
                                        <td>{linha.projeto || SEM_DATA}</td>
                                        <td>{linha.tipo || SEM_DATA}</td>
                                        <td>{textoSituacao(linha)}</td>
                                    </TableBodyRow>
                                {/each}
                            </tbody>
                        </Table>
                    </div>
                {/if}
            </div>
        {:else}
            <div class="gs-md-painel">
                <p class="gs-md-nota">
                    Selecione um curso acadêmico e {modo === 'docente' ? 'um docente designado' : 'uma unidade didática'} nos filtros ao lado para consultar as listas de presença.
                </p>
            </div>
        {/if}
    </section>
</div>

<style>
    .gs-rel-unidade-corpo {
        grid-template-columns: 20rem minmax(0, 1fr);
    }
    .gs-rel-unidade-campo {
        display: grid;
        gap: 0.15rem;
        min-width: 0;
    }
    .gs-rel-unidade-campo .sys-label {
        margin-bottom: 0.1rem;
        font-size: 0.8rem;
    }
    .gs-rel-unidade-select {
        width: 100%;
        min-width: 0;
        min-height: 2.15rem;
        padding: 0.35rem 0.6rem;
        border-radius: 0;
        font-size: 0.84rem;
    }
    .gs-rel-unidade-rotulo {
        display: block;
        font-size: 0.7rem;
        font-weight: 600;
        letter-spacing: 0.05em;
        text-transform: uppercase;
        color: var(--sys-muted);
    }
    .gs-rel-unidade-sem-margem {
        margin: 0;
    }
    .gs-rel-unidade-btn-sm {
        padding: 0.25rem 0.6rem;
        font-size: 0.78rem;
    }
    .gs-rel-unidade-resumo {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: flex-end;
        gap: 0.5rem;
    }
    .gs-rel-unidade-tabela {
        overflow-x: auto;
    }
    .gs-rel-unidade-painel {
        display: grid;
        gap: 0.6rem;
        background: var(--sys-fundo-subtil);
    }
    .gs-rel-unidade-regra {
        margin: 0;
    }
    @media (max-width: 1024px) {
        .gs-rel-unidade-corpo {
            grid-template-columns: minmax(0, 1fr);
        }
        .gs-rel-unidade-corpo > .gs-md-lateral {
            border-inline-end: 0;
            border-bottom: 1px solid var(--color-base-300);
        }
        .gs-rel-unidade-filtros {
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 0.6rem;
        }
    }
    @media (max-width: 640px) {
        .gs-rel-unidade-filtros {
            grid-template-columns: minmax(0, 1fr);
        }
    }
</style>
