<script lang="ts">
    import Selo from '../lib/ui/Selo.svelte';
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import { SEM_DATA } from '../lib/datas';
    import type { ConfigApp } from '../lib/mount';
    import BotaoExportar from '../lib/BotaoExportar.svelte';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import Alerta from '../lib/ui/Alerta.svelte';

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
        conteudos: string[];
        pendente: boolean;
    }
    interface Alternativa {
        id: number;
        text: string;
        percent: number;
        correct: boolean;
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
    let conteudos = $state<Relacao[]>([]);
    // Filtro do catálogo de conteúdos: por unidade didática e por ementa.
    let unidades = $state<Relacao[]>([]);
    let ementas = $state<Relacao[]>([]);
    let unidadeFiltro = $state(0);
    let ementaFiltro = $state(0);
    // Catálogo completo (sem filtro) para rotular as relações já gravadas.
    let catalogoConteudos = $state<Record<number, Relacao>>({});

    let categoriaId = $state(0);
    let questaoId = $state(0);
    let filtro = $state<Filtro>('todas');
    let carregandoQuestoes = $state(false);
    let carregandoQuestao = $state(false);
    let salvando = $state(false);
    let confirmando = $state(false);

    let funcoesSelecionadas = $state<number[]>([]);
    let conteudosSelecionadas = $state<number[]>([]);
    let maxFuncoes = $state(4);
    let maxConteudos = $state(4);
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
    let funcoesRelacionadas = $derived(funcoesSelecionadas.map((id) =>
        funcoes.find((funcao) => funcao.id === id) ?? { id, name: `Função #${id}`, title: '', sigla: '' }));
    let conteudosRelacionados = $derived(conteudosSelecionadas.map((id) =>
        catalogoConteudos[id] ?? conteudos.find((conteudo) => conteudo.id === id)
            ?? { id, name: `Conteúdo #${id}`, title: '' }));

    onMount(async () => {
        await Promise.all([
            carregarCategorias(),
            carregarFuncoes(),
            carregarUnidades(),
            carregarConteudos(),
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
        const r = await operationApi<{ funcoes: Relacao[]; max: number }>(
            config.apiUrl, config.sesskey, 'classificador_funcoes');
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        funcoes = r.funcoes ?? [];
        maxFuncoes = r.max ?? 4;
    }

    async function carregarConteudos(): Promise<void> {
        const r = await operationApi<{ conteudos: Relacao[]; max: number }>(
            config.apiUrl, config.sesskey, 'classificador_conteudos',
            { unidadeid: unidadeFiltro, ementaid: ementaFiltro });
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        conteudos = r.conteudos ?? [];
        maxConteudos = r.max ?? 4;
        // O catálogo completo rotula as relações já gravadas, mesmo as que o
        // filtro atual esconde do seletor.
        if (unidadeFiltro === 0 && ementaFiltro === 0) {
            const mapa: Record<number, Relacao> = {};
            for (const conteudo of conteudos) {
                mapa[conteudo.id] = conteudo;
            }
            catalogoConteudos = { ...catalogoConteudos, ...mapa };
        }
    }

    async function carregarUnidades(): Promise<void> {
        const r = await operationApi<{ unidades: Relacao[] }>(
            config.apiUrl, config.sesskey, 'classificador_unidades');
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        unidades = r.unidades ?? [];
    }

    /** Ementas da unidade escolhida (todas quando não há filtro). */
    async function carregarEmentas(): Promise<void> {
        const r = await operationApi<{ ementas: Relacao[] }>(
            config.apiUrl, config.sesskey, 'classificador_ementas', { unidadeid: unidadeFiltro });
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        ementas = r.ementas ?? [];
    }

    /** Troca a unidade: recarrega as ementas dela e o catálogo de conteúdos. */
    async function trocarUnidade(): Promise<void> {
        ementaFiltro = 0;
        await carregarEmentas();
        await trocarFiltroConteudos();
    }

    async function trocarEmenta(): Promise<void> {
        await trocarFiltroConteudos();
    }

    /** Recarrega o catálogo com o filtro atual e descarta a seleção que saiu dele. */
    async function trocarFiltroConteudos(): Promise<void> {
        await carregarConteudos();
        const visiveis = new Set(conteudos.map((conteudo) => conteudo.id));
        conteudosSelecionadas = conteudosSelecionadas.filter((id) => visiveis.has(id));
        aviso = '';
    }

    /** Troca a categoria: limpa a questão aberta e recarrega a lista. */
    function trocarCategoria(): void {
        detalhe = null;
        questaoId = 0;
        questoes = [];
        funcoesSelecionadas = [];
        conteudosSelecionadas = [];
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
        conteudosSelecionadas = [];
        aviso = '';
        if (id <= 0) {
            return;
        }
        carregandoQuestao = true;
        const [rDetalhe, rRelacoes] = await Promise.all([
            operationApi<{ questao: Detalhe }>(
                config.apiUrl, config.sesskey, 'classificador_questao', { questionid: id }),
            operationApi<{ funcaoids: number[]; conteudoids: number[] }>(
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
            conteudosSelecionadas = rRelacoes.conteudoids ?? [];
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

    function alternarConteudo(id: number): void {
        aviso = '';
        if (conteudosSelecionadas.includes(id)) {
            conteudosSelecionadas = conteudosSelecionadas.filter((item) => item !== id);
            return;
        }
        if (conteudosSelecionadas.length >= maxConteudos) {
            aviso = `É permitido relacionar no máximo ${maxConteudos} conteúdos curriculares por questão.`;
            return;
        }
        conteudosSelecionadas = [...conteudosSelecionadas, id];
    }

    /** Grava as duas relações na mesma chamada (a tela confirma antes, §9). */
    async function salvarRelacoes(): Promise<void> {
        confirmando = false;
        if (!detalhe) {
            return;
        }
        salvando = true;
        aviso = '';
        const r = await operationApi<{ funcaoids: number[]; conteudoids: number[] }>(
            config.apiUrl, config.sesskey, 'classificador_relacionar', {
                questionid: detalhe.id,
                funcaoids: funcoesSelecionadas,
                conteudoids: conteudosSelecionadas,
            });
        salvando = false;
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        funcoesSelecionadas = r.funcaoids ?? [];
        conteudosSelecionadas = r.conteudoids ?? [];
        await recarregarQuestoes();
        aoSucesso('Relações salvas.');
    }

    function formatarPercentual(percent: number): string {
        const valor = Number(percent);
        return `${Number.isInteger(valor) ? valor : valor.toFixed(2).replace(/0+$/, '').replace(/\.$/, '')}%`;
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
                        <!-- Exportação de leitura: questões da categoria e as duas relações. -->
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
                                                <Selo tom="neutro">{questao.conteudos.length} conteúdo(s)</Selo>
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
                                            <code>{conteudo.title || SEM_DATA}</code>{conteudo.name}
                                        </li>
                                    {/each}
                                </ul>
                            {/if}
                        </fieldset>

                        <fieldset class="gs-fluxo">
                            <legend>Enunciado</legend>
                            <div class="gs-classificador-conteudo">{@html detalhe.questiontext}</div>
                        </fieldset>

                        <fieldset class="gs-fluxo">
                            <legend>Alternativas</legend>
                            {#if detalhe.answers.length === 0}
                                <p class="gs-classificador-item-meta">Esta questão não possui alternativas.</p>
                            {:else}
                                <ul class="gs-classificador-alternativas">
                                    {#each detalhe.answers as alternativa (alternativa.id)}
                                        <li class="gs-classificador-alternativa">
                                            <span class="gs-classificador-percentual"
                                                class:positivo={alternativa.percent > 0}
                                                class:negativo={alternativa.percent < 0}>
                                                {formatarPercentual(alternativa.percent)}
                                            </span>
                                            <span class="gs-classificador-alternativa-texto">{@html alternativa.text}</span>
                                            {#if alternativa.correct}
                                                <span class="gs-classificador-gabarito">gabarito</span>
                                            {/if}
                                        </li>
                                    {/each}
                                </ul>
                                {#if detalhe.qtype === 'truefalse'}
                                    <p class="gs-classificador-item-meta">
                                        Em questões de verdadeiro/falso o gabarito vale sempre 100% e a outra alternativa 0%.
                                    </p>
                                {/if}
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
                                        <p class="gs-classificador-item-meta">
                                            Selecione até {maxFuncoes} funções cognitivas.
                                        </p>
                                        <ul class="gs-classificador-opcoes gs-classificador-opcoes-funcoes">
                                            {#each funcoes as funcao (funcao.id)}
                                                {@const marcada = funcoesSelecionadas.includes(funcao.id)}
                                                {@const bloqueada = !marcada && funcoesSelecionadas.length >= maxFuncoes}
                                                <li>
                                                    <label class="gs-classificador-opcao" class:bloqueada>
                                                        <input type="checkbox" class="sys-caixa-selecao"
                                                            checked={marcada} disabled={bloqueada}
                                                            onchange={() => alternarFuncao(funcao.id)} />
                                                        <span class="gs-classificador-codigo">{funcao.sigla || SEM_DATA}</span>
                                                        <span>{funcao.name}</span>
                                                    </label>
                                                </li>
                                            {/each}
                                        </ul>
                                    {/if}
                                </div>
                            </section>

                            <section class="sys-cartao">
                                <div class="sys-cartao-corpo">
                                    <div class="gs-classificador-cabecalho">
                                        <h4 class="sys-cartao-titulo">Conteúdos curriculares</h4>
                                        <span class="gs-classificador-item-meta">
                                            {conteudosSelecionadas.length}/{maxConteudos} selecionado(s)
                                        </span>
                                    </div>
                                    {#if podeGerir && (unidades.length > 0 || ementas.length > 0)}
                                        <div class="gs-classificador-filtros-conteudo">
                                            <div class="gs-classificador-campo">
                                                <label class="sys-label" for="gs-conteudo-unidade">Unidade curricular</label>
                                                <select id="gs-conteudo-unidade" class="sys-selecao"
                                                    bind:value={unidadeFiltro} onchange={trocarUnidade}>
                                                    <option value={0}>Todas as unidades</option>
                                                    {#each unidades as unidade (unidade.id)}
                                                        <option value={unidade.id}>{unidade.title || unidade.name}</option>
                                                    {/each}
                                                </select>
                                            </div>
                                            <div class="gs-classificador-campo">
                                                <label class="sys-label" for="gs-conteudo-ementa">Ementa</label>
                                                <select id="gs-conteudo-ementa" class="sys-selecao"
                                                    bind:value={ementaFiltro} onchange={trocarEmenta}>
                                                    <option value={0}>Todas as ementas</option>
                                                    {#each ementas as ementa (ementa.id)}
                                                        <option value={ementa.id}>{ementa.title || ementa.name}</option>
                                                    {/each}
                                                </select>
                                            </div>
                                        </div>
                                    {/if}
                                    {#if !podeGerir}
                                        <p class="sys-muted">Você não tem permissão para alterar as relações desta questão.</p>
                                    {:else if conteudos.length === 0}
                                        <p class="sys-muted">
                                            Nenhum conteúdo curricular cadastrado. Cadastre em Gestão curricular ›
                                            Unidade didática › Conteúdo curricular.
                                        </p>
                                    {:else}
                                        <p class="gs-classificador-item-meta">
                                            Selecione até {maxConteudos} conteúdos curriculares.
                                        </p>
                                        <ul class="gs-classificador-opcoes">
                                            {#each conteudos as conteudo (conteudo.id)}
                                                {@const marcada = conteudosSelecionadas.includes(conteudo.id)}
                                                {@const bloqueada = !marcada && conteudosSelecionadas.length >= maxConteudos}
                                                <li>
                                                    <label class="gs-classificador-opcao" class:bloqueada>
                                                        <input type="checkbox" class="sys-caixa-selecao"
                                                            checked={marcada} disabled={bloqueada}
                                                            onchange={() => alternarConteudo(conteudo.id)} />
                                                        <!-- O Título (código) é o rótulo do conteúdo curricular; o
                                                             `name` nasce igual a ele, então repetir aqui duplicaria
                                                             o mesmo texto (§6). -->
                                                        <span class="gs-classificador-codigo">{conteudo.title || conteudo.name || SEM_DATA}</span>
                                                    </label>
                                                </li>
                                            {/each}
                                        </ul>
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
                    {:else}
                        <p class="sys-vazio">
                            {categoriaId > 0
                                ? 'Selecione uma questão para analisar o enunciado, as alternativas e as relações.'
                                : 'Selecione um banco e uma categoria para ver as questões.'}
                        </p>
                    {/if}
                </div>
            </div>
</div>

<DialogoConfirmacao aberto={confirmando}
    titulo="Salvar relações"
    mensagem={`Relacionar ${funcoesSelecionadas.length} função(ões) cognitiva(s) e ${conteudosSelecionadas.length} conteúdo(s) curricular(es) à questão “${detalhe?.name ?? ''}”?`}
    textoConfirmar="Salvar relações"
    aoConfirmar={salvarRelacoes}
    aoCancelar={() => (confirmando = false)} />

<style>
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

    .gs-classificador-percentual {
        min-width: 3.5rem;
        text-align: center;
        font-size: 0.75rem;
        font-weight: 650;
        padding: 0.2rem 0.35rem;
        border-radius: var(--sys-raio);
        border: 1px solid var(--color-base-300);
        color: var(--sys-muted);
    }

    .gs-classificador-percentual.positivo {
        color: var(--color-success);
        border-color: var(--color-success);
    }

    .gs-classificador-percentual.negativo {
        color: var(--color-error);
        border-color: var(--color-error);
    }

    .gs-classificador-gabarito {
        font-size: 0.72rem;
        font-weight: 650;
        color: var(--color-success);
        white-space: nowrap;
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

    /* Funções cognitivas: a lista cresce até o fim do cartão. A grade dos
       editores iguala a altura dos dois cartões, então o cartão curto acompanha
       o de conteúdos e a lista ocupa o espaço que sobra. O limite maior evita
       uma lista sem fim quando há muitas funções cadastradas. */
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
