<script lang="ts">
    import { Table, TableBodyRow } from 'flowbite-svelte';
    /**
     * Grade curricular do curso acadêmico.
     *
     * O curso escolhe os projetos pedagógicos do seu vínculo; o projeto escolhe
     * os currículos herdados dele. A grade é somente leitura e usa os períodos
     * como colunas, com uma linha por campo. O módulo não é coluna: cada unidade
     * leva o selo e a cor de fundo do seu módulo (paleta `--gs-cor-*` do tema, na
     * ordem do id do módulo). Cada unidade mostra sigla, módulo, carga horária e
     * pré-requisitos (§16).
     */
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import Alerta from '../lib/ui/Alerta.svelte';
    import Selo from '../lib/ui/Selo.svelte';
    import { corDaFonte } from '../gestao/programacao/cores';
    import type {
        GradeCampo,
        GradeCurricularResposta,
        GradeOpcao,
        GradeUnidade,
    } from './types';

    let { config }: { config: ConfigApp } = $props();

    let cursos = $state<GradeOpcao[]>([]);
    let curso = $state<GradeOpcao | null>(null);
    let projetos = $state<GradeOpcao[]>([]);
    let projeto = $state<GradeOpcao | null>(null);
    let curriculos = $state<GradeOpcao[]>([]);
    let curriculo = $state<GradeOpcao | null>(null);
    let periodos = $state<GradeOpcao[]>([]);
    let modulos = $state<GradeOpcao[]>([]);
    let campos = $state<GradeCampo[]>([]);
    let unidades = $state<GradeUnidade[]>([]);

    let cursoid = $state(0);
    let projetoid = $state(0);
    let curriculoid = $state(0);
    let carregando = $state(true);
    let erro = $state('');
    // Cada troca de seletor dispara uma leitura: a resposta atrasada de uma
    // seleção anterior não pode sobrescrever a atual.
    let geracao = 0;

    onMount(() => {
        void carregar(0, 0, 0);
    });

    /** Lê a grade do curso/projeto/currículo escolhidos; o servidor resolve os herdados. */
    async function carregar(novoCurso: number, novoProjeto: number, novoCurriculo: number): Promise<void> {
        const minha = ++geracao;
        carregando = true;
        erro = '';
        const r = await operationApi<GradeCurricularResposta>(
            config.apiUrl, config.sesskey, 'curso_grade', {
                cursoid: novoCurso,
                projetoid: novoProjeto,
                curriculoid: novoCurriculo,
            },
        );
        if (minha !== geracao) {
            return;
        }
        carregando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        cursos = r.cursos ?? [];
        curso = r.curso ?? null;
        cursoid = curso?.id ?? 0;
        projetos = r.projetos ?? [];
        projeto = r.projeto ?? null;
        projetoid = projeto?.id ?? 0;
        curriculos = r.curriculos ?? [];
        curriculo = r.curriculo ?? null;
        curriculoid = curriculo?.id ?? 0;
        periodos = r.periodos ?? [];
        modulos = r.modulos ?? [];
        campos = r.campos ?? [];
        unidades = r.unidades ?? [];
    }

    function mudarCurso(): void {
        void carregar(cursoid, 0, 0);
    }

    function mudarProjeto(): void {
        void carregar(cursoid, projetoid, 0);
    }

    function mudarCurriculo(): void {
        void carregar(cursoid, projetoid, curriculoid);
    }

    /** Curso com a sigla entre parênteses, quando houver. */
    function rotuloCurso(opcao: GradeOpcao): string {
        return opcao.sigla ? `${opcao.title} (${opcao.sigla})` : opcao.title;
    }

    function formatarCarga(valor: number): string {
        return Number.isInteger(valor) ? String(valor) : valor.toFixed(1).replace('.', ',');
    }

    // Paleta do tema (`--gs-cor-*` de styles/theme.css), na ordem em que os
    // módulos recebem cor. O cinza fica reservado à unidade sem módulo.
    const PALETA_MODULO = ['azul', 'verde', 'ambar', 'vermelho', 'roxo', 'turquesa', 'rosa'];
    const COR_SEM_MODULO = 'cinza';

    interface ModuloLegenda {
        id: number;
        nome: string;
        cor: string;
    }

    /**
     * Módulos presentes na grade, ordenados pelo id: o menor id recebe a 1ª cor
     * da paleta, o seguinte a 2ª, e assim por diante (recomeça depois da 7ª).
     */
    let legendaModulos = $derived.by((): ModuloLegenda[] => {
        const nomes = new Map<number, string>();
        for (const modulo of modulos) {
            nomes.set(modulo.id, modulo.title);
        }
        for (const unidade of unidades) {
            if (!nomes.has(unidade.moduloid)) {
                nomes.set(unidade.moduloid, unidade.modulonome);
            }
        }
        const presentes = new Set(unidades.map((unidade) => unidade.moduloid));
        const ids = [...presentes].filter((id) => id > 0).sort((a, b) => a - b);
        const legenda = ids.map((id, indice) => ({
            id,
            nome: nomes.get(id) || 'Módulo',
            cor: PALETA_MODULO[indice % PALETA_MODULO.length],
        }));
        if (presentes.has(0)) {
            legenda.push({ id: 0, nome: nomes.get(0) || 'Sem módulo', cor: COR_SEM_MODULO });
        }
        return legenda;
    });

    let corPorModulo = $derived(new Map(legendaModulos.map((m) => [m.id, m.cor] as const)));
    let ordemModulo = $derived(new Map(legendaModulos.map((m, indice) => [m.id, indice] as const)));

    /** Variáveis do tema com a cor do módulo (borda, fundo claro e selo). */
    function estiloModulo(moduloid: number): string {
        const chave = corPorModulo.get(moduloid) ?? COR_SEM_MODULO;
        return `--gs-cor-modulo: var(--gs-cor-${chave}); --gs-cor-modulo-fonte: ${corDaFonte(chave)}`;
    }

    interface LinhaGrade {
        chave: string;
        campo: string;
        camponome: string;
        /** Unidades por período (id do período, 0 quando o vínculo não tem período). */
        celulas: Record<number, GradeUnidade[]>;
        total: number;
    }

    // Uma linha por campo: o módulo deixou de ser coluna e vai na própria unidade.
    let linhas = $derived.by((): LinhaGrade[] => {
        const porChave = new Map<string, LinhaGrade>();
        for (const unidade of unidades) {
            const chave = unidade.campo;
            let linha = porChave.get(chave);
            if (!linha) {
                linha = {
                    chave,
                    campo: unidade.campo,
                    camponome: unidade.camponome,
                    celulas: {},
                    total: 0,
                };
                porChave.set(chave, linha);
            }
            (linha.celulas[unidade.periodoid] ??= []).push(unidade);
            linha.total += Number(unidade.carga) || 0;
        }

        // Dentro da célula, as unidades seguem a ordem dos módulos (a das cores).
        for (const linha of porChave.values()) {
            for (const lista of Object.values(linha.celulas)) {
                lista.sort((a, b) =>
                    (ordemModulo.get(a.moduloid) ?? 9999) - (ordemModulo.get(b.moduloid) ?? 9999));
            }
        }
        const ordemCampo = new Map(campos.map((campo, indice) => [campo.valor, indice] as const));
        return [...porChave.values()].sort((a, b) =>
            (ordemCampo.get(a.campo) ?? 9999) - (ordemCampo.get(b.campo) ?? 9999));
    });

    let totalGeral = $derived(linhas.reduce((soma, linha) => soma + linha.total, 0));

    function totalPeriodo(periodoid: number): number {
        return linhas.reduce((soma, linha) =>
            soma + (linha.celulas[periodoid] ?? []).reduce(
                (subtotal, unidade) => subtotal + (Number(unidade.carga) || 0), 0,
            ), 0);
    }
</script>

<div class="gs-grade">
    {#if erro}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {/if}

    <section class="sys-cartao" aria-labelledby="gs-grade-filtros-titulo">
        <div class="sys-cartao-corpo gs-grade-filtros">
            <h3 class="sys-cartao-titulo" id="gs-grade-filtros-titulo">Grade curricular</h3>
            <p class="sys-muted gs-grade-ajuda">
                O projeto pedagógico e o currículo são herdados do vínculo do curso selecionado.
            </p>
            <div class="gs-grade-campos">
                <div class="gs-grade-campo-filtro">
                    <label class="sys-label" for="gs-grade-curso">Curso</label>
                    <select id="gs-grade-curso" class="sys-selecao" bind:value={cursoid}
                        onchange={mudarCurso} disabled={cursos.length === 0}>
                        <option value={0}>Selecione o curso…</option>
                        {#each cursos as opcao (opcao.id)}
                            <option value={opcao.id}>{rotuloCurso(opcao)}</option>
                        {/each}
                    </select>
                </div>

                <div class="gs-grade-campo-filtro">
                    <label class="sys-label" for="gs-grade-projeto">Projeto pedagógico herdado</label>
                    <select id="gs-grade-projeto" class="sys-selecao" bind:value={projetoid}
                        onchange={mudarProjeto} disabled={projetos.length === 0}>
                        <option value={0}>Selecione o projeto pedagógico…</option>
                        {#each projetos as opcao (opcao.id)}
                            <option value={opcao.id}>{opcao.title}</option>
                        {/each}
                    </select>
                </div>

                <div class="gs-grade-campo-filtro">
                    <label class="sys-label" for="gs-grade-curriculo">Currículo herdado</label>
                    <select id="gs-grade-curriculo" class="sys-selecao" bind:value={curriculoid}
                        onchange={mudarCurriculo} disabled={curriculos.length === 0}>
                        <option value={0}>Selecione o currículo…</option>
                        {#each curriculos as opcao (opcao.id)}
                            <option value={opcao.id}>{opcao.title}</option>
                        {/each}
                    </select>
                </div>
            </div>
        </div>
    </section>

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando a grade curricular…</p>
    {:else if cursos.length === 0}
        <p class="sys-vazio">
            Nenhum curso acadêmico cadastrado. Cadastre o curso e o vínculo com projeto
            pedagógico e currículo para montar a grade.
        </p>
    {:else if !curso}
        <p class="sys-vazio">Selecione um curso para ver a grade curricular herdada.</p>
    {:else if projetos.length === 0}
        <p class="sys-vazio">
            O curso selecionado ainda não tem projeto pedagógico no vínculo do curso.
            Cadastre o vínculo do curso para montar a grade.
        </p>
    {:else if curriculos.length === 0}
        <p class="sys-vazio">
            O projeto selecionado não tem currículo no vínculo deste curso.
        </p>
    {:else if unidades.length === 0}
        <p class="sys-vazio">
            O currículo selecionado ainda não tem unidades vinculadas a módulos e períodos.
        </p>
    {:else}
        <section class="sys-cartao" aria-labelledby="gs-grade-resumo-titulo">
            <div class="sys-cartao-corpo gs-grade-resumo">
                <h3 class="sys-cartao-titulo" id="gs-grade-resumo-titulo">Resumo da grade</h3>
                <div class="gs-grade-resumo-itens">
                    <div class="gs-grade-resumo-item">
                        <span>Curso</span>
                        <strong>{curso.title}</strong>
                        {#if curso.sigla}
                            <Selo tom="info" tamanho="sm">{curso.sigla}</Selo>
                        {/if}
                    </div>
                    <div class="gs-grade-resumo-item">
                        <span>Projeto pedagógico</span>
                        <strong>{projeto?.title}</strong>
                    </div>
                    <div class="gs-grade-resumo-item">
                        <span>Currículo</span>
                        <strong>{curriculo?.title}</strong>
                    </div>
                    <div class="gs-grade-resumo-item">
                        <span>Unidades</span>
                        <strong>{unidades.length}</strong>
                    </div>
                    <div class="gs-grade-resumo-item">
                        <span>Carga horária</span>
                        <strong>{formatarCarga(totalGeral)} h</strong>
                    </div>
                </div>
            </div>
        </section>

        {#if legendaModulos.length > 0}
            <ul class="gs-grade-modulos" aria-label="Cores dos módulos">
                {#each legendaModulos as modulo (modulo.id)}
                    <li class="gs-grade-modulo-legenda" style={estiloModulo(modulo.id)}>
                        <span class="gs-grade-modulo-cor" aria-hidden="true"></span>
                        {modulo.nome}
                    </li>
                {/each}
            </ul>
        {/if}

        <!-- svelte-ignore a11y_no_noninteractive_tabindex -->
        <div class="gs-grade-tabela-area" role="region" aria-label="Grade curricular por período"
            tabindex="0">
            <Table hoverable={true} striped={true} border={false} class="sys-tabela gs-grade-tabela">
                <caption class="gs-grade-legenda">
                    Grade curricular de {curso.title}
                    {#if projeto}, {projeto.title}{/if}
                    {#if curriculo}, {curriculo.title}{/if}
                </caption>
                <thead>
                    <tr>
                        <th scope="col">Campo</th>
                        {#each periodos as periodo (periodo.id)}
                            <th scope="col">{periodo.title}</th>
                        {/each}
                        <th scope="col">Total</th>
                    </tr>
                </thead>
                <tbody>
                    {#each linhas as linha (linha.chave)}
                            <TableBodyRow>
                                <th scope="row" class="gs-grade-campo">{linha.camponome}</th>
                                {#each periodos as periodo (periodo.id)}
                                    <td>
                                        {#if (linha.celulas[periodo.id] ?? []).length > 0}
                                            <ul class="gs-grade-unidades">
                                                {#each linha.celulas[periodo.id] ?? [] as unidade (unidade.id)}
                                                    <li class="gs-grade-unidade"
                                                        style={estiloModulo(unidade.moduloid)}>
                                                        <div class="gs-grade-unidade-cabecalho">
                                                            {#if unidade.sigla}
                                                                <Selo tom="info" tamanho="sm"
                                                                    classe="gs-grade-sigla">{unidade.sigla}</Selo>
                                                            {/if}
                                                            <span class="gs-grade-unidade-nome">{unidade.nome}</span>
                                                        </div>
                                                        <span class="gs-grade-unidade-modulo">
                                                            <span class="gs-oculto-leitor">Módulo: </span>{unidade.modulonome || 'Sem módulo'}
                                                        </span>
                                                        <span class="gs-grade-carga">
                                                            {formatarCarga(unidade.carga)} h
                                                        </span>
                                                        {#if unidade.prerequisitos.length > 0}
                                                            <p class="gs-grade-prerequisito">
                                                                <span class="gs-grade-prerequisito-rotulo">
                                                                    Pré-requisito:
                                                                </span>
                                                                {#each unidade.prerequisitos as prerequisito, i (prerequisito.id)}
                                                                    {#if i > 0}<span aria-hidden="true">, </span>{/if}
                                                                    <span title={prerequisito.nome}>
                                                                        {prerequisito.sigla || prerequisito.nome}
                                                                    </span>
                                                                {/each}
                                                            </p>
                                                        {/if}
                                                    </li>
                                                {/each}
                                            </ul>
                                        {:else}
                                            <span class="sys-muted">—</span>
                                        {/if}
                                    </td>
                                {/each}
                                <td class="gs-grade-total">{formatarCarga(linha.total)} h</td>
                            </TableBodyRow>
                    {/each}
                </tbody>
                <tfoot>
                    <tr>
                        <th scope="row">Carga horária</th>
                        {#each periodos as periodo (periodo.id)}
                            <td>{formatarCarga(totalPeriodo(periodo.id))} h</td>
                        {/each}
                        <td>{formatarCarga(totalGeral)} h</td>
                    </tr>
                </tfoot>
            </Table>
        </div>

        <p class="sys-muted gs-grade-nota">
            Cada unidade mostra a sigla, o módulo (também pela cor), a carga horária e os
            pré-requisitos. A edição dos
            vínculos e das cargas continua no Design do currículo.
        </p>
    {/if}
</div>

<style>
    .gs-grade {
        display: grid;
        gap: 1rem;
        min-width: 0;
    }
    .gs-grade-filtros {
        display: grid;
        gap: 0.55rem;
    }
    .gs-grade-ajuda {
        margin: 0;
        font-size: 0.82rem;
    }
    .gs-grade-campos {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 0.75rem;
    }
    .gs-grade-campo-filtro {
        display: grid;
        gap: 0.25rem;
        min-width: 0;
    }
    .gs-grade-resumo {
        display: grid;
        gap: 0.6rem;
    }
    .gs-grade-resumo-itens {
        display: flex;
        flex-wrap: wrap;
        gap: 0.75rem 1.5rem;
    }
    .gs-grade-resumo-item {
        display: grid;
        gap: 0.1rem;
        align-content: start;
        min-width: 9rem;
    }
    .gs-grade-resumo-item > span {
        font-size: 0.72rem;
        font-weight: 650;
        letter-spacing: 0.03em;
        text-transform: uppercase;
        color: var(--sys-muted);
    }
    .gs-grade-resumo-item > strong {
        color: var(--sys-texto);
        font-size: 1rem;
        overflow-wrap: anywhere;
    }
    .gs-grade-tabela-area {
        max-width: 100%;
        overflow: auto;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-superficie);
    }
    :global(.gs-grade-tabela) {
        width: 100%;
        min-width: 64rem;
        border-collapse: separate;
        border-spacing: 0;
        table-layout: fixed;
    }
    .gs-grade-legenda {
        caption-side: top;
        padding: 0.6rem 0.65rem;
        text-align: left;
        font-weight: 650;
        font-size: 0.85rem;
        color: var(--sys-texto);
        background: var(--sys-fundo-subtil);
    }
    :global(.gs-grade-tabela) th,
    :global(.gs-grade-tabela) td {
        vertical-align: top;
        text-align: left;
        padding: 0.5rem 0.55rem;
    }
    :global(.gs-grade-tabela) thead th {
        position: sticky;
        top: 0;
        z-index: 1;
        font-size: 0.76rem;
        background: var(--sys-fundo-subtil);
        border-bottom: 2px solid var(--color-base-300);
        white-space: nowrap;
    }
    :global(.gs-grade-tabela) tbody th,
    :global(.gs-grade-tabela) tbody td {
        border-top: 1px solid var(--color-base-300);
        border-right: 1px solid var(--color-base-300);
    }
    .gs-grade-modulos {
        list-style: none;
        margin: 0;
        padding: 0;
        display: flex;
        flex-wrap: wrap;
        gap: 0.4rem 1rem;
        font-size: 0.78rem;
        color: var(--sys-texto);
    }
    .gs-grade-modulo-legenda {
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
    }
    .gs-grade-modulo-cor {
        width: 0.85rem;
        height: 0.85rem;
        border-radius: 2px;
        border: 1px solid var(--gs-cor-modulo);
        background: color-mix(in srgb, var(--gs-cor-modulo) 18%, var(--sys-superficie));
        print-color-adjust: exact;
        -webkit-print-color-adjust: exact;
    }
    .gs-grade-campo {
        width: 7.5rem;
        font-size: 0.72rem;
        font-weight: 650;
        color: var(--sys-muted);
        background: var(--sys-fundo-subtil);
    }
    :global(.gs-grade-tabela) tbody td {
        font-size: 0.78rem;
    }
    :global(.gs-grade-tabela tbody tr:first-child th),
    :global(.gs-grade-tabela tbody tr:first-child td) {
        border-top: 0;
    }
    .gs-grade-unidades {
        list-style: none;
        margin: 0;
        padding: 0;
        display: flex;
        flex-direction: column;
        gap: 0.4rem;
    }
    .gs-grade-unidade {
        display: grid;
        gap: 0.15rem;
        padding: 0.45rem 0.5rem;
        border: 1px solid var(--color-base-300);
        border-left: 4px solid var(--gs-cor-modulo, var(--sys-acento));
        border-radius: var(--sys-raio);
        /* Fundo claro na cor do módulo: o texto do kit continua legível. */
        background: color-mix(in srgb, var(--gs-cor-modulo, var(--sys-acento)) 14%, var(--sys-superficie));
        print-color-adjust: exact;
        -webkit-print-color-adjust: exact;
    }
    .gs-grade-unidade-modulo {
        justify-self: start;
        padding: 0.05rem 0.4rem;
        border-radius: var(--sys-raio);
        font-size: 0.65rem;
        font-weight: 650;
        background: var(--gs-cor-modulo, var(--sys-acento));
        color: var(--gs-cor-modulo-fonte, var(--color-primary-content));
        overflow-wrap: anywhere;
        print-color-adjust: exact;
        -webkit-print-color-adjust: exact;
    }
    .gs-oculto-leitor {
        position: absolute;
        width: 1px;
        height: 1px;
        overflow: hidden;
        clip: rect(0 0 0 0);
        white-space: nowrap;
    }
    .gs-grade-unidade-cabecalho {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.3rem;
    }
    .gs-grade-unidade-nome {
        font-weight: 600;
        color: var(--sys-texto);
        overflow-wrap: anywhere;
    }
    :global(.gs-grade-sigla) {
        /* Fonte do selo vem do tema (`.sys-etiqueta`): tamanho e família únicos. */
        flex-shrink: 0;
    }
    .gs-grade-carga {
        font-size: 0.7rem;
        color: var(--sys-muted);
    }
    .gs-grade-prerequisito {
        margin: 0;
        font-size: 0.7rem;
        color: var(--sys-muted);
        overflow-wrap: anywhere;
    }
    .gs-grade-prerequisito-rotulo {
        font-weight: 650;
        color: var(--sys-texto);
    }
    .gs-grade-total {
        text-align: right !important;
        font-weight: 650;
        white-space: nowrap;
    }
    :global(.gs-grade-tabela) tfoot th,
    :global(.gs-grade-tabela) tfoot td {
        border-top: 2px solid var(--color-base-300);
        font-size: 0.75rem;
        font-weight: 650;
        background: var(--sys-fundo-subtil);
    }
    .gs-grade-nota {
        margin: 0;
        font-size: 0.8rem;
    }

    @media (max-width: 900px) {
        .gs-grade-campos {
            grid-template-columns: minmax(0, 1fr);
        }
    }

    @media print {
        .gs-grade {
            gap: 0.5rem;
        }
        .gs-grade-filtros,
        .gs-grade-nota {
            display: none;
        }
        .gs-grade-tabela-area {
            overflow: visible;
            border: 0;
        }
        :global(.gs-grade-tabela) {
            min-width: 0;
            font-size: 8pt;
        }
        :global(.gs-grade-tabela) thead th {
            position: static;
        }
        :global(.gs-grade-tabela) tr {
            break-inside: avoid;
        }
    }
</style>
