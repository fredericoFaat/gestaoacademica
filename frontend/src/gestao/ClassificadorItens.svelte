<script lang="ts">
    import Selo from '../lib/ui/Selo.svelte';
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import { SEM_DATA } from '../lib/datas';
    import type { ConfigApp } from '../lib/mount';
    import BotaoExportar from '../lib/BotaoExportar.svelte';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import Alerta from '../lib/ui/Alerta.svelte';
    // O enunciado e as alternativas trazem TeX do banco de questões: a fórmula
    // vira MathML antes de entrar na tela (AGENTS.md §1, itens avaliativos).
    import { renderizarTex } from '../lib/tex';

    /**
     * Classificador de itens avaliativos (AGENTS.md §1).
     *
     * Seção própria do drawer da Gestão de serviços: o App é quem monta o
     * cabeçalho, o corpo do drawer e o toast; aqui fica só o conteúdo.
     */
    let { config, aoErro, aoSucesso }: {
        config: ConfigApp;
        aoErro: (mensagem: string) => void;
        aoSucesso: (mensagem: string) => void;
    } = $props();
    interface Categoria {
        id: number;
        name: string;
        bank: string | null;
        questioncount: number;
    }
    interface Questao {
        id: number;
        name: string;
        qtypename: string;
        status: string;
        funcoes: string[];
        /** Títulos dos conteúdos curriculares relacionados. */
        conteudos?: string[];
        pendente: boolean;
    }
    interface Alternativa {
        id: number;
        text: string;
    }
    interface Detalhe {
        id: number;
        name: string;
        qtype: string;
        qtypename: string;
        categoryname: string;
        questiontext: string;
        single: boolean | null;
        answers: Alternativa[];
    }
    interface Relacao {
        id: number;
        name: string;
        title: string;
        /** Sigla da função cognitiva: é o rótulo mostrado no classificador. */
        sigla: string;
        /** Função arquivada: só aparece na questão que já a tinha. */
        arquivado?: boolean;
    }
    /** Conteúdo curricular para a relação, com a unidade e a ementa (o Título se repete). */
    interface ConteudoOpcao {
        id: number;
        title: string;
        unidades: string[];
        ementas: string[];
        unidadeids?: number[];
        ementaids?: number[];
        cursoids?: number[];
        teoria: boolean;
        pratica: boolean;
    }
    /** Catálogos do filtro em cascata dos conteúdos: curso → unidade didática → ementa. */
    interface FiltrosConteudo {
        cursos: { id: number; title: string }[];
        unidades: { id: number; title: string; sigla: string; cursoids: number[] }[];
        ementas: { id: number; title: string; unidadeids: number[] }[];
    }
    type Filtro = 'todas' | 'pendentes' | 'classificadas';

    const FILTROS: Array<{ valor: Filtro; rotulo: string }> = [
        { valor: 'todas', rotulo: 'Todas' },
        { valor: 'pendentes', rotulo: 'Pendentes' },
        { valor: 'classificadas', rotulo: 'Classificadas' },
    ];

    let podeGerir = $derived(config.podeGerir === true || config.podeGerir === '1');

    let categorias = $state<Categoria[]>([]);
    let questoes = $state<Questao[]>([]);
    let detalhe = $state<Detalhe | null>(null);
    let funcoes = $state<Relacao[]>([]);

    let categoriaId = $state(0);
    let questaoId = $state(0);
    let filtro = $state<Filtro>('todas');
    let carregandoQuestoes = $state(false);
    let carregandoQuestao = $state(false);
    let salvando = $state(false);
    let confirmando = $state(false);

    let funcoesSelecionadas = $state<number[]>([]);
    /** Funções gravadas na questão aberta: a arquivada só fica visível se estiver aqui. */
    let funcoesGravadas = $state<number[]>([]);
    let maxFuncoes = $state(4);
    // Conteúdos curriculares relacionados à questão (até `maxConteudos`).
    let conteudos = $state<ConteudoOpcao[]>([]);
    let conteudosSelecionados = $state<number[]>([]);
    let maxConteudos = $state(4);
    let buscaConteudo = $state('');
    let filtros = $state<FiltrosConteudo>({ cursos: [], unidades: [], ementas: [] });
    let filtroCurso = $state(0);
    let filtroUnidade = $state(0);
    let filtroEmenta = $state(0);
    // Cascata: o curso recorta as unidades; a unidade (ou, sem ela, as unidades
    // do curso) recorta as ementas.
    let unidadesDoFiltro = $derived(
        filtros.unidades.filter((u) => filtroCurso === 0 || u.cursoids.includes(filtroCurso)),
    );
    let ementasDoFiltro = $derived.by(() => {
        const unidades = filtroUnidade > 0 ? [filtroUnidade] : filtroCurso > 0 ? unidadesDoFiltro.map((u) => u.id) : [];
        return filtros.ementas.filter((e) => unidades.length === 0 || e.unidadeids.some((id) => unidades.includes(id)));
    });
    let filtroAtivo = $derived(filtroCurso > 0 || filtroUnidade > 0 || filtroEmenta > 0 || buscaConteudo.trim() !== '');

    function trocarFiltroCurso(): void {
        if (filtroUnidade > 0 && !unidadesDoFiltro.some((u) => u.id === filtroUnidade)) filtroUnidade = 0;
        trocarFiltroUnidade();
    }

    function trocarFiltroUnidade(): void {
        if (filtroEmenta > 0 && !ementasDoFiltro.some((e) => e.id === filtroEmenta)) filtroEmenta = 0;
    }

    function limparFiltros(): void {
        filtroCurso = 0;
        filtroUnidade = 0;
        filtroEmenta = 0;
        buscaConteudo = '';
    }
    let aviso = $state('');

    let bancos = $derived.by(() => {
        const mapa = new Map<string, Categoria[]>();
        for (const categoria of categorias) {
            const banco = categoria.bank || SEM_DATA;
            const lista = mapa.get(banco) ?? [];
            lista.push(categoria);
            mapa.set(banco, lista);
        }
        return Array.from(mapa.entries());
    });
    let categoriaAtual = $derived(categorias.find((categoria) => categoria.id === categoriaId) ?? null);
    let questoesFiltradas = $derived(questoes.filter((questao) =>
        filtro === 'todas' ? true : filtro === 'pendentes' ? questao.pendente : !questao.pendente));
    let totalPendentes = $derived(questoes.filter((questao) => questao.pendente).length);
    // Resolve os ids relacionados no catálogo, com reserva para o id quando a
    // entidade não está mais na lista carregada.
    /**
     * Funções oferecidas na questão: as ativas e, das arquivadas, só as que a
     * questão já tem gravadas (o servidor recusa relação nova com arquivada).
     */
    let funcoesOpcoes = $derived(funcoes.filter((funcao) =>
        !funcao.arquivado || funcoesGravadas.includes(funcao.id) || funcoesSelecionadas.includes(funcao.id)));

    let funcoesRelacionadas = $derived(funcoesSelecionadas.map((id) =>
        funcoes.find((funcao) => funcao.id === id) ?? { id, name: `Função #${id}`, title: '', sigla: '' }));

    let conteudosRelacionados = $derived(conteudosSelecionados.map((id) =>
        conteudos.find((conteudo) => conteudo.id === id)
            ?? { id, title: `Conteúdo #${id}`, unidades: [], ementas: [], teoria: false, pratica: false }));

    /** Texto de comparação sem acento e minúsculo, para a busca dos conteúdos. */
    function normalizar(texto: string): string {
        return texto.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
    }
    // Filtros (curso, unidade didática, ementa) e busca por Título, unidade ou
    // ementa; os conteúdos já escolhidos ficam sempre na lista.
    let conteudosFiltrados = $derived.by(() => {
        const termo = normalizar(buscaConteudo.trim());
        return conteudos.filter((conteudo) => {
            if (conteudosSelecionados.includes(conteudo.id)) return true;
            if (filtroCurso > 0 && !(conteudo.cursoids ?? []).includes(filtroCurso)) return false;
            if (filtroUnidade > 0 && !(conteudo.unidadeids ?? []).includes(filtroUnidade)) return false;
            if (filtroEmenta > 0 && !(conteudo.ementaids ?? []).includes(filtroEmenta)) return false;
            return termo === ''
                || normalizar([conteudo.title, ...conteudo.unidades, ...conteudo.ementas].join(' ')).includes(termo);
        });
    });

    function abordagem(conteudo: ConteudoOpcao): string {
        return conteudo.teoria && conteudo.pratica ? 'Te/Pr' : conteudo.teoria ? 'Te' : conteudo.pratica ? 'Pr' : '';
    }

    function alternarConteudo(id: number): void {
        aviso = '';
        if (conteudosSelecionados.includes(id)) {
            conteudosSelecionados = conteudosSelecionados.filter((item) => item !== id);
            return;
        }
        if (conteudosSelecionados.length >= maxConteudos) {
            aviso = `É permitido relacionar no máximo ${maxConteudos} conteúdos curriculares por questão.`;
            return;
        }
        conteudosSelecionados = [...conteudosSelecionados, id];
    }

    onMount(async () => {
        await Promise.all([
            carregarCategorias(),
            carregarFuncoes(),
        ]);
    });

    async function carregarCategorias(): Promise<void> {
        const r = await operationApi<{ categorias: Categoria[] }>(
            config.apiUrl, config.sesskey, 'classificador_categorias');
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        categorias = r.categorias ?? [];
    }

    async function carregarFuncoes(): Promise<void> {
        const r = await operationApi<{
            funcoes: Relacao[]; max: number; conteudos?: ConteudoOpcao[]; maxconteudos?: number;
            filtrosconteudo?: FiltrosConteudo;
        }>(
            config.apiUrl, config.sesskey, 'classificador_funcoes');
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        funcoes = r.funcoes ?? [];
        maxFuncoes = r.max ?? 4;
        conteudos = r.conteudos ?? [];
        maxConteudos = r.maxconteudos ?? 4;
        filtros = r.filtrosconteudo ?? { cursos: [], unidades: [], ementas: [] };
    }

    /** Troca a categoria: limpa a questão aberta e recarrega a lista. */
    function trocarCategoria(): void {
        detalhe = null;
        questaoId = 0;
        questoes = [];
        funcoesSelecionadas = [];
        funcoesGravadas = [];
        conteudosSelecionados = [];
        aviso = '';
        void carregarQuestoes();
    }

    async function carregarQuestoes(): Promise<void> {
        if (categoriaId <= 0) {
            return;
        }
        carregandoQuestoes = true;
        const r = await operationApi<{ questoes: Questao[] }>(
            config.apiUrl, config.sesskey, 'classificador_questoes', { categoriaid: categoriaId });
        carregandoQuestoes = false;
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        questoes = r.questoes ?? [];
    }

    /** Só atualiza a lista (depois de salvar), sem apagar a questão aberta. */
    async function recarregarQuestoes(): Promise<void> {
        if (categoriaId <= 0) {
            return;
        }
        const r = await operationApi<{ questoes: Questao[] }>(
            config.apiUrl, config.sesskey, 'classificador_questoes', { categoriaid: categoriaId });
        if (r.ok) {
            questoes = r.questoes ?? [];
        }
    }

    async function carregarQuestao(id: number): Promise<void> {
        questaoId = id;
        detalhe = null;
        funcoesSelecionadas = [];
        funcoesGravadas = [];
        conteudosSelecionados = [];
        buscaConteudo = '';
        aviso = '';
        if (id <= 0) {
            return;
        }
        carregandoQuestao = true;
        const [rDetalhe, rRelacoes] = await Promise.all([
            operationApi<{ questao: Detalhe }>(
                config.apiUrl, config.sesskey, 'classificador_questao', { questionid: id }),
            operationApi<{ funcaoids: number[]; conteudoids?: number[] }>(
                config.apiUrl, config.sesskey, 'classificador_relacoes', { questionid: id }),
        ]);
        carregandoQuestao = false;
        if (!rDetalhe.ok) {
            aoErro(rDetalhe.error);
            return;
        }
        detalhe = rDetalhe.questao;
        if (rRelacoes.ok) {
            funcoesSelecionadas = rRelacoes.funcaoids ?? [];
            funcoesGravadas = [...funcoesSelecionadas];
            conteudosSelecionados = rRelacoes.conteudoids ?? [];
        } else {
            aoErro(rRelacoes.error);
        }
    }

    function alternarFuncao(id: number): void {
        aviso = '';
        if (funcoesSelecionadas.includes(id)) {
            funcoesSelecionadas = funcoesSelecionadas.filter((item) => item !== id);
            return;
        }
        if (funcoesSelecionadas.length >= maxFuncoes) {
            aviso = `É permitido relacionar no máximo ${maxFuncoes} funções cognitivas por questão.`;
            return;
        }
        funcoesSelecionadas = [...funcoesSelecionadas, id];
    }

    /** Grava as relações da questão (a tela confirma antes, §9). */
    async function salvarRelacoes(): Promise<void> {
        confirmando = false;
        if (!detalhe) {
            return;
        }
        salvando = true;
        aviso = '';
        const r = await operationApi<{ funcaoids: number[]; conteudoids?: number[] }>(
            config.apiUrl, config.sesskey, 'classificador_relacionar', {
                questionid: detalhe.id,
                funcaoids: funcoesSelecionadas,
                conteudoids: conteudosSelecionados,
            });
        salvando = false;
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        funcoesSelecionadas = r.funcaoids ?? [];
        funcoesGravadas = [...funcoesSelecionadas];
        conteudosSelecionados = r.conteudoids ?? [];
        await recarregarQuestoes();
        aoSucesso('Relações salvas.');
    }

</script>

<div class="gs-classificador-corpo">
            <div class="gs-classificador-grade">
                <div class="gs-classificador-coluna">
                    <div class="gs-classificador-campo">
                        <label class="sys-label" for="gs-classificador-categoria">Banco / categoria</label>
                        <select id="gs-classificador-categoria" class="sys-selecao gs-classificador-select"
                            bind:value={categoriaId} onchange={trocarCategoria}>
                            <option value={0}>Selecione uma categoria</option>
                            {#each bancos as [banco, lista] (banco)}
                                <optgroup label={banco}>
                                    {#each lista as categoria (categoria.id)}
                                        <option value={categoria.id}>{categoria.name} ({categoria.questioncount} questão(ões))</option>
                                    {/each}
                                </optgroup>
                            {/each}
                        </select>
                    </div>

                    {#if categoriaAtual}
                        <p class="gs-classificador-item-meta">
                            Banco: <strong>{categoriaAtual.bank || SEM_DATA}</strong> · {categoriaAtual.questioncount} questão(ões).
                        </p>
                        <!-- Exportação de leitura: questões da categoria e as funções relacionadas. -->
                        <BotaoExportar {config} acao="classificador_exportar"
                            payload={{ categoriaid: categoriaId }}
                            arquivo="itens-avaliativos.csv" {aoErro} />
                    {/if}

                    {#if categoriaId > 0}
                        <div class="gs-classificador-cabecalho">
                            <h3 class="sys-cartao-titulo">Questões</h3>
                            <span class="gs-classificador-item-meta">{totalPendentes} pendente(s) de {questoes.length}</span>
                        </div>
                        <div class="gs-classificador-filtros" role="group" aria-label="Filtrar questões">
                            {#each FILTROS as opcao (opcao.valor)}
                                <button type="button"
                                    class="sys-botao sys-botao-xs"
                                    class:sys-botao-primario={filtro === opcao.valor}
                                    class:sys-botao-contorno={filtro !== opcao.valor}
                                    aria-pressed={filtro === opcao.valor}
                                    onclick={() => (filtro = opcao.valor)}>{opcao.rotulo}</button>
                            {/each}
                        </div>

                        {#if carregandoQuestoes && questoes.length === 0}
                            <p class="sys-muted" role="status">Carregando as questões…</p>
                        {:else if questoes.length === 0}
                            <p class="sys-vazio">Nenhuma questão nesta categoria.</p>
                        {:else if questoesFiltradas.length === 0}
                            <p class="sys-vazio">Nenhuma questão neste filtro.</p>
                        {:else}
                            <ul class="gs-classificador-lista" aria-label="Questões da categoria">
                                {#each questoesFiltradas as questao (questao.id)}
                                    <li>
                                        <button type="button" class="gs-classificador-item"
                                            class:ativo={questao.id === questaoId}
                                            aria-current={questao.id === questaoId ? 'true' : undefined}
                                            onclick={() => carregarQuestao(questao.id)}>
                                            <!-- O rótulo da linha é o nome da questão. O tipo
                                                 ("Múltipla escolha"...) fica no detalhe. -->
                                            <span class="gs-classificador-item-nome">{questao.name}</span>
                                            {#if questao.status !== 'ready'}
                                                <span class="gs-classificador-item-meta">{questao.status}</span>
                                            {/if}
                                            <span class="gs-classificador-marcas">
                                                {#if questao.pendente}
                                                    <Selo tom="aviso">pendente</Selo>
                                                {:else}
                                                    <Selo tom="sucesso">classificada</Selo>
                                                {/if}
                                                {#each questao.funcoes as sigla (sigla)}
                                                    <Selo tom="neutro">{sigla}</Selo>
                                                {/each}
                                            </span>
                                        </button>
                                    </li>
                                {/each}
                            </ul>
                        {/if}
                    {/if}
                </div>

                <div class="gs-classificador-detalhe">
                    {#if carregandoQuestao}
                        <p class="sys-muted" role="status">Carregando a questão…</p>
                    {:else if detalhe}
                        <header>
                            <h3 class="gs-classificador-titulo">{detalhe.name}</h3>
                            <p class="gs-classificador-subtitulo">
                                {detalhe.qtypename}{#if detalhe.single !== null}
                                    · {detalhe.single ? 'Resposta única' : 'Respostas múltiplas'}{/if}
                                {#if detalhe.categoryname} · {detalhe.categoryname}{/if}
                            </p>
                        </header>

                        <fieldset class="gs-fluxo">
                            <legend>Funções cognitivas relacionadas</legend>
                            {#if funcoesRelacionadas.length === 0}
                                <p class="gs-classificador-item-meta">Nenhuma função cognitiva relacionada.</p>
                            {:else}
                                <ul class="gs-classificador-lista-badges">
                                    {#each funcoesRelacionadas as funcao (funcao.id)}
                                        <li class="gs-classificador-badge">
                                            <code>{funcao.sigla || SEM_DATA}</code>{funcao.name}
                                        </li>
                                    {/each}
                                </ul>
                            {/if}
                        </fieldset>

                        <fieldset class="gs-fluxo">
                            <legend>Conteúdos curriculares relacionados</legend>
                            {#if conteudosRelacionados.length === 0}
                                <p class="gs-classificador-item-meta">Nenhum conteúdo curricular relacionado.</p>
                            {:else}
                                <ul class="gs-classificador-lista-badges">
                                    {#each conteudosRelacionados as conteudo (conteudo.id)}
                                        <li class="gs-classificador-badge">
                                            {#if abordagem(conteudo)}<code>{abordagem(conteudo)}</code>{/if}{conteudo.title}
                                        </li>
                                    {/each}
                                </ul>
                            {/if}
                        </fieldset>

                        <fieldset class="gs-fluxo">
                            <legend>Enunciado</legend>
                            <div class="gs-classificador-conteudo">{@html renderizarTex(detalhe.questiontext)}</div>
                        </fieldset>

                        <fieldset class="gs-fluxo">
                            <legend>Alternativas</legend>
                            {#if detalhe.answers.length === 0}
                                <p class="gs-classificador-item-meta">Esta questão não possui alternativas.</p>
                            {:else}
                                <ul class="gs-classificador-alternativas">
                                    {#each detalhe.answers as alternativa (alternativa.id)}
                                        <li class="gs-classificador-alternativa">
                                            <span class="gs-classificador-alternativa-texto">{@html renderizarTex(alternativa.text)}</span>
                                        </li>
                                    {/each}
                                </ul>
                            {/if}
                        </fieldset>

                        <div class="gs-classificador-editores">
                            <section class="sys-cartao gs-classificador-card-funcoes">
                                <div class="sys-cartao-corpo">
                                    <div class="gs-classificador-cabecalho">
                                        <h4 class="sys-cartao-titulo">Funções cognitivas</h4>
                                        <span class="gs-classificador-item-meta">
                                            {funcoesSelecionadas.length}/{maxFuncoes} selecionada(s)
                                        </span>
                                    </div>
                                    {#if !podeGerir}
                                        <p class="sys-muted">Você não tem permissão para alterar as relações desta questão.</p>
                                    {:else if funcoes.length === 0}
                                        <p class="sys-muted">
                                            Nenhuma função cognitiva cadastrada. Cadastre em Gestão de serviços ›
                                            Novas competências, perfis e funções cognitivas.
                                        </p>
                                    {:else}
                                        <ul class="gs-classificador-opcoes gs-classificador-opcoes-funcoes">
                                            {#each funcoesOpcoes as funcao (funcao.id)}
                                                {@const marcada = funcoesSelecionadas.includes(funcao.id)}
                                                {@const bloqueada = !marcada && funcoesSelecionadas.length >= maxFuncoes}
                                                <li>
                                                    <label class="gs-classificador-opcao" class:bloqueada>
                                                        <input type="checkbox" class="sys-caixa-selecao"
                                                            checked={marcada} disabled={bloqueada}
                                                            onchange={() => alternarFuncao(funcao.id)} />
                                                        <span class="gs-classificador-codigo">{funcao.sigla || SEM_DATA}</span>
                                                        <span>{funcao.name}</span>
                                                        {#if funcao.arquivado}
                                                            <Selo tom="neutro" tamanho="sm">arquivada</Selo>
                                                        {/if}
                                                    </label>
                                                </li>
                                            {/each}
                                        </ul>
                                    {/if}
                                </div>
                            </section>

                            <section class="sys-cartao gs-classificador-card-funcoes">
                                <div class="sys-cartao-corpo">
                                    <div class="gs-classificador-cabecalho">
                                        <h4 class="sys-cartao-titulo">Conteúdos curriculares</h4>
                                        <span class="gs-classificador-item-meta">
                                            {conteudosSelecionados.length}/{maxConteudos} selecionado(s)
                                        </span>
                                    </div>
                                    {#if !podeGerir}
                                        <p class="sys-muted">Você não tem permissão para alterar as relações desta questão.</p>
                                    {:else if conteudos.length === 0}
                                        <p class="sys-muted">
                                            Nenhum conteúdo curricular cadastrado. Cadastre em Gestão › Conteúdo curricular.
                                        </p>
                                    {:else}
                                        <div class="gs-classificador-filtros" role="group" aria-label="Filtrar conteúdos curriculares">
                                            <div>
                                                <label class="sys-label" for="gs-classificador-filtro-curso">Curso</label>
                                                <select id="gs-classificador-filtro-curso" class="sys-selecao"
                                                    bind:value={filtroCurso} onchange={trocarFiltroCurso}>
                                                    <option value={0}>Todos os cursos</option>
                                                    {#each filtros.cursos as curso (curso.id)}
                                                        <option value={curso.id}>{curso.title}</option>
                                                    {/each}
                                                </select>
                                            </div>
                                            <div>
                                                <label class="sys-label" for="gs-classificador-filtro-unidade">Unidade didática</label>
                                                <select id="gs-classificador-filtro-unidade" class="sys-selecao"
                                                    bind:value={filtroUnidade} onchange={trocarFiltroUnidade}>
                                                    <option value={0}>Todas as unidades</option>
                                                    {#each unidadesDoFiltro as unidade (unidade.id)}
                                                        <option value={unidade.id}>
                                                            {unidade.sigla && unidade.sigla !== unidade.title ? `${unidade.sigla} – ${unidade.title}` : unidade.title}
                                                        </option>
                                                    {/each}
                                                </select>
                                            </div>
                                            <div>
                                                <label class="sys-label" for="gs-classificador-filtro-ementa">Ementa</label>
                                                <select id="gs-classificador-filtro-ementa" class="sys-selecao"
                                                    bind:value={filtroEmenta}>
                                                    <option value={0}>Todas as ementas</option>
                                                    {#each ementasDoFiltro as ementa (ementa.id)}
                                                        <option value={ementa.id}>{ementa.title}</option>
                                                    {/each}
                                                </select>
                                            </div>
                                            <div class="gs-classificador-filtro-busca">
                                                <label class="sys-label" for="gs-classificador-busca-conteudo">Buscar conteúdo</label>
                                                <input id="gs-classificador-busca-conteudo" class="sys-campo" type="search"
                                                    placeholder="Título, unidade didática ou ementa" bind:value={buscaConteudo} />
                                            </div>
                                        </div>
                                        <p class="gs-classificador-item-meta" role="status" aria-live="polite">
                                            {conteudosFiltrados.length} de {conteudos.length} conteúdo(s) na lista
                                            {#if filtroAtivo}
                                                · <button type="button" class="gs-classificador-limpar" onclick={limparFiltros}>Limpar filtros</button>
                                            {/if}
                                        </p>
                                        {#if conteudosFiltrados.length === 0}
                                            <p class="sys-muted">Nenhum conteúdo curricular com esses filtros.</p>
                                        {:else}
                                            <ul class="gs-classificador-opcoes gs-classificador-opcoes-funcoes">
                                                {#each conteudosFiltrados as conteudo (conteudo.id)}
                                                    {@const marcada = conteudosSelecionados.includes(conteudo.id)}
                                                    {@const bloqueada = !marcada && conteudosSelecionados.length >= maxConteudos}
                                                    <li>
                                                        <label class="gs-classificador-opcao" class:bloqueada>
                                                            <input type="checkbox" class="sys-caixa-selecao"
                                                                checked={marcada} disabled={bloqueada}
                                                                onchange={() => alternarConteudo(conteudo.id)} />
                                                            <span class="gs-classificador-codigo">{abordagem(conteudo) || SEM_DATA}</span>
                                                            <span class="gs-classificador-conteudo-texto">
                                                                <span>{conteudo.title}</span>
                                                                {#if conteudo.unidades.length || conteudo.ementas.length}
                                                                    <span class="gs-classificador-item-meta">
                                                                        {[...conteudo.unidades, ...conteudo.ementas].join(' · ')}
                                                                    </span>
                                                                {/if}
                                                            </span>
                                                        </label>
                                                    </li>
                                                {/each}
                                            </ul>
                                        {/if}
                                    {/if}
                                </div>
                            </section>
                        </div>

                        {#if podeGerir && aviso}
                            <Alerta tom="aviso" papel="status">{aviso}</Alerta>
                        {/if}

                        {#if podeGerir && (funcoes.length > 0 || conteudos.length > 0)}
                            <div class="gs-classificador-acoes">
                                <button type="button" class="sys-botao sys-botao-primario"
                                    disabled={salvando} onclick={() => (confirmando = true)}>
                                    {salvando ? 'Salvando…' : 'Salvar relações'}
                                </button>
                            </div>
                        {/if}
                    {/if}
                </div>
            </div>
</div>

<DialogoConfirmacao aberto={confirmando}
    titulo="Salvar relações"
    mensagem={`Relacionar ${funcoesSelecionadas.length} função(ões) cognitiva(s) e ${conteudosSelecionados.length} conteúdo(s) curricular(es) à questão “${detalhe?.name ?? ''}”?`}
    textoConfirmar="Salvar relações"
    aoConfirmar={salvarRelacoes}
    aoCancelar={() => (confirmando = false)} />

<style>
    /* Filtros dos conteúdos: curso, unidade, ementa e a busca, quebrando linha. */
    .gs-classificador-filtros {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(12rem, 1fr));
        gap: 0.5rem 0.75rem;
    }
    .gs-classificador-filtros > div {
        display: grid;
        gap: 0.25rem;
        min-width: 0;
    }
    .gs-classificador-limpar {
        padding: 0;
        border: 0;
        background: none;
        color: var(--sys-brand);
        font: inherit;
        text-decoration: underline;
        cursor: pointer;
    }
    .gs-classificador-limpar:focus-visible {
        outline: 2px solid var(--sys-acento);
        outline-offset: 2px;
    }
    /* Conteúdo na lista de escolha: Título e, abaixo, a unidade e a ementa. */
    .gs-classificador-conteudo-texto {
        display: grid;
        gap: 0.1rem;
        min-width: 0;
    }
    .gs-classificador-corpo {
        display: grid;
        gap: 1rem;
    }

    .gs-classificador-grade {
        display: grid;
        grid-template-columns: minmax(0, 20rem) minmax(0, 1fr);
        gap: 1.25rem;
        /* A coluna das questões acompanha a altura do detalhe: o fim da lista
           fica alinhado ao fim do card de funções cognitivas (ambos no rodapé
           da coluna da direita). */
        align-items: stretch;
    }

    @media (max-width: 960px) {
        .gs-classificador-grade {
            grid-template-columns: minmax(0, 1fr);
        }
    }

    .gs-classificador-coluna {
        display: flex;
        flex-direction: column;
        gap: 0.75rem;
        min-width: 0;
    }

    .gs-classificador-detalhe {
        display: grid;
        gap: 0.75rem;
        min-width: 0;
    }

    .gs-classificador-campo {
        display: grid;
        gap: 0.35rem;
    }

    .gs-classificador-select {
        width: 100%;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        background-color: var(--sys-superficie);
        color: var(--sys-texto);
        padding: 0.45rem 0.6rem;
    }

    .gs-classificador-select:focus-visible {
        outline: 2px solid var(--sys-dark);
        outline-offset: 1px;
    }

    .gs-classificador-cabecalho {
        display: flex;
        flex-wrap: wrap;
        align-items: baseline;
        justify-content: space-between;
        gap: 0.4rem;
    }

    .gs-classificador-filtros {
        display: flex;
        flex-wrap: wrap;
        gap: 0.35rem;
    }

    /* A lista ocupa o espaço que sobra da coluna (que estica com a grade), em
       vez de parar num limite fixo: o cartão termina junto do card de funções
       cognitivas. O `min-height` garante uma área útil quando o detalhe é curto. */
    .gs-classificador-lista {
        list-style: none;
        margin: 0;
        padding: 0;
        flex: 1 1 auto;
        min-height: 12rem;
        overflow-y: auto;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-superficie);
    }

    .gs-classificador-item {
        display: grid;
        gap: 0.2rem;
        width: 100%;
        padding: 0.55rem 0.7rem;
        text-align: left;
        background: transparent;
        border: 0;
        border-bottom: 1px solid var(--color-base-200);
        color: var(--sys-texto);
        cursor: pointer;
    }

    .gs-classificador-item:last-child {
        border-bottom: 0;
    }

    .gs-classificador-item:hover {
        background: var(--sys-fundo-subtil);
    }

    .gs-classificador-item:focus-visible {
        outline: 2px solid var(--sys-dark);
        outline-offset: -2px;
    }

    .gs-classificador-item.ativo {
        background: var(--color-base-200);
        box-shadow: inset 4px 0 0 var(--sys-dark);
    }

    .gs-classificador-item-nome {
        font-weight: 600;
        font-size: 0.9rem;
    }

    .gs-classificador-item-meta {
        margin: 0;
        font-size: 0.75rem;
        color: var(--sys-muted);
    }

    .gs-classificador-marcas {
        display: flex;
        flex-wrap: wrap;
        gap: 0.25rem;
    }

    .gs-classificador-titulo {
        margin: 0;
        font-size: 1.1rem;
        font-weight: 650;
        color: var(--sys-texto);
    }

    .gs-classificador-subtitulo {
        margin: 0.15rem 0 0;
        font-size: 0.8rem;
        color: var(--sys-muted);
    }

    .gs-classificador-lista-badges {
        list-style: none;
        margin: 0;
        padding: 0;
        display: flex;
        flex-wrap: wrap;
        gap: 0.35rem;
    }

    .gs-classificador-badge {
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        padding: 0.15rem 0.45rem;
        font-size: 0.75rem;
        background: var(--sys-superficie);
        color: var(--sys-texto);
    }

    .gs-classificador-badge code {
        font-size: 0.7rem;
        color: var(--sys-muted);
        margin-right: 0.25rem;
    }

    .gs-classificador-conteudo {
        border: 1px solid var(--color-base-200);
        border-radius: var(--sys-raio);
        background: var(--sys-fundo-subtil);
        padding: 0.75rem;
        font-size: 0.9rem;
        color: var(--sys-texto);
        overflow-x: auto;
    }

    .gs-classificador-conteudo :global(img) {
        max-width: 100%;
        height: auto;
    }

    /* Fórmulas do TeX: bloco rola na horizontal em vez de estourar a coluna. */
    .gs-classificador-conteudo :global(.gs-tex-bloco),
    .gs-classificador-alternativa-texto :global(.gs-tex-bloco) {
        display: block;
        margin: 0.35rem 0;
        overflow-x: auto;
    }

    .gs-classificador-conteudo :global(math),
    .gs-classificador-alternativa-texto :global(math) {
        font-size: 1.05em;
    }

    .gs-classificador-alternativas {
        list-style: none;
        margin: 0;
        padding: 0;
        display: grid;
        gap: 0.45rem;
    }

    .gs-classificador-alternativa {
        display: flex;
        align-items: flex-start;
        gap: 0.7rem;
        border: 1px solid var(--color-base-200);
        border-radius: var(--sys-raio);
        padding: 0.55rem 0.7rem;
        background: var(--sys-superficie);
    }

    .gs-classificador-alternativa-texto {
        flex: 1;
        min-width: 0;
        font-size: 0.9rem;
        color: var(--sys-texto);
    }

    .gs-classificador-editores {
        display: grid;
        gap: 1rem;
        grid-template-columns: repeat(auto-fit, minmax(16rem, 1fr));
    }

    .gs-classificador-opcoes {
        list-style: none;
        margin: 0;
        padding: 0;
        max-height: 16rem;
        overflow-y: auto;
        border: 1px solid var(--color-base-200);
        border-radius: var(--sys-raio);
        background: var(--sys-superficie);
    }

    /* Funções cognitivas: a lista cresce até o fim do cartão e ocupa o espaço
       que sobra da coluna do detalhe. O limite maior evita uma lista sem fim
       quando há muitas funções cadastradas. */
    .gs-classificador-card-funcoes > .sys-cartao-corpo {
        flex: 1;
        min-height: 0;
    }

    .gs-classificador-opcoes-funcoes {
        flex: 1 1 auto;
        max-height: 34rem;
    }

    .gs-classificador-opcao {
        display: flex;
        align-items: center;
        gap: 0.55rem;
        padding: 0.45rem 0.6rem;
        border-bottom: 1px solid var(--color-base-200);
        font-size: 0.85rem;
        color: var(--sys-texto);
        cursor: pointer;
    }

    .gs-classificador-opcao:last-child {
        border-bottom: 0;
    }

    .gs-classificador-opcao:hover {
        background: var(--sys-fundo-subtil);
    }

    .gs-classificador-opcao.bloqueada {
        opacity: 0.55;
        cursor: not-allowed;
    }

    .gs-classificador-codigo {
        font-size: 0.72rem;
        color: var(--sys-muted);
        min-width: 4.5rem;
    }

    .gs-classificador-acoes {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: flex-end;
        gap: 0.6rem;
    }
</style>
