<script lang="ts">
    import Selo from '../../lib/ui/Selo.svelte';
    /**
     * Análise de itens (TRI) — painel do Relatório detalhado (AGENTS.md §1).
     *
     * Camada de leitura psicométrica sobre o que o plugin já tem: a matriz vem de
     * `tentativas` (uma tentativa por discente e questionário, a mais recente) e
     * a calibração Rasch grava em `_tri_item` / `_tri_pessoa`. Calibrar exige
     * manage; ver a matriz e os parâmetros exige view.
     */
    import { onMount } from 'svelte';
    import { operationApi } from '../../lib/api';
    import type { ConfigApp } from '../../lib/mount';
    import { baixarCsv } from '../../lib/csv';
    import { SEM_DATA, dataHora } from '../../lib/datas';
    import DialogoConfirmacao from '../../gestao/DialogoConfirmacao.svelte';
    import Alerta from '../../lib/ui/Alerta.svelte';
    import EChart from '../../lib/graficos/EChart.svelte';
    import { comAlfa, tema } from '../../lib/graficos/tema';
    import type { EChartsOption } from 'echarts';

    /** Questionário com tentativa finalizada (seletor do conjunto). */
    type Questionario = { id: number; name: string; curso: string; tentativas: number };
    /** Item da matriz, como sai de `tri::matriz()`. */
    type ItemMatriz = { questionid: number; nome: string; respostas: number };
    /** Linha de discente da matriz (a tentativa que entrou na medida). */
    type PessoaMatriz = { userid: number; nome: string; quizid: number; quiz: string;
        timeconcluida: number; respondidos: number };
    /** Item calibrado nesta sessão, com a marca de válido/inválido. */
    type ItemCalibrado = { questionid: number; nome: string; b: number | null;
        erropadrao: number | null; respostas: number; valido: boolean };
    /** Item já gravado em `_tri_item`. */
    type ItemGravado = { questionid: number; nome: string; b: number;
        erropadrao: number | null; respostas: number; calibradoem: number };
    /** Habilidade já gravada em `_tri_pessoa`. */
    type PessoaGravada = { userid: number; nome: string; theta: number;
        erropadrao: number | null; nitens: number; calibradoem: number };
    /** Resumo da matriz (o corpo dela fica no servidor). */
    type Matriz = { n_pessoas: number; n_itens: number; n_respostas: number;
        itens: ItemMatriz[]; pessoas: PessoaMatriz[] };
    /** Resumo da última calibração da sessão. */
    type Resumo = { itens: number; pessoas: number; ignorados: number;
        iteracoes: number; convergiu: boolean };

    let { config }: { config: ConfigApp } = $props();
    let podeGerir = $derived(Boolean(config.podeGerir));

    let questionarios = $state<Questionario[]>([]);
    let quizid = $state(0);
    let carregando = $state(true);
    let calibrando = $state(false);
    let erro = $state('');
    let aviso = $state('');
    let confirmar = $state(false);
    let matriz = $state<Matriz | null>(null);
    let itens = $state<ItemGravado[]>([]);
    let pessoas = $state<PessoaGravada[]>([]);
    let resumo = $state<Resumo | null>(null);
    /** Item cuja curva característica está desenhada. */
    let itemCurvaId = $state(0);

    /** Nome do conjunto: o questionário escolhido ou o global. */
    const nomeConjunto = $derived(
        quizid > 0 ? (questionarios.find((q) => q.id === quizid)?.name ?? `Questionário #${quizid}`) : 'conjunto global',
    );

    /** Item selecionado para a curva (o primeiro quando nenhum foi escolhido). */
    const curva = $derived.by(() => {
        const item = itens.find((candidato) => candidato.questionid === itemCurvaId) ?? itens[0];
        return item ?? null;
    });

    /**
     * Curva característica do item (ICC) no modelo Rasch, em ECharts.
     *
     * P(θ) = 1 / (1 + e^-(θ - b)): a probabilidade de acerto sobe de 0 a 1 com a
     * habilidade e passa por 50% exatamente em θ = b, o ponto marcado no gráfico.
     */
    let opcaoCurva = $derived.by((): EChartsOption => {
        const t = tema();
        if (!curva) {
            return {};
        }
        const pontos: [number, number][] = [];
        for (let passo = 0; passo <= 60; passo++) {
            const theta = -3 + (passo * 6) / 60;
            pontos.push([Number(theta.toFixed(2)), 1 / (1 + Math.exp(-(theta - curva.b)))]);
        }
        // b fora de [-3, 3] fica na borda, para o marcador não sair do desenho.
        const bLimitado = Math.min(3, Math.max(-3, curva.b));
        return {
            animation: false,
            grid: { left: 8, right: 24, top: 24, bottom: 8, containLabel: true },
            tooltip: {
                trigger: 'axis',
                confine: true,
                valueFormatter: (valor) => `${Math.round(Number(valor) * 100)}%`,
            },
            xAxis: {
                type: 'value',
                min: -3,
                max: 3,
                name: 'θ',
                nameTextStyle: { color: t.muted },
                axisLabel: { color: t.muted },
                axisLine: { lineStyle: { color: t.borda } },
                splitLine: { lineStyle: { color: t.grade } },
            },
            yAxis: {
                type: 'value',
                min: 0,
                max: 1,
                axisLabel: { color: t.muted },
                splitLine: { lineStyle: { color: t.grade } },
            },
            series: [
                {
                    type: 'line',
                    name: 'Probabilidade de acerto',
                    data: pontos,
                    symbol: 'none',
                    lineStyle: { color: t.brand, width: 2 },
                    areaStyle: { color: comAlfa(t.brand, 0.12) },
                    markLine: {
                        silent: true,
                        symbol: 'none',
                        label: { formatter: `b = ${numero(curva.b)}`, color: t.muted, position: 'insideEndTop' },
                        lineStyle: { color: t.acento, type: 'dashed' },
                        data: [{ yAxis: 0.5 }, { xAxis: bLimitado }],
                    },
                },
            ],
        };
    });

    /** Número com três casas e o marcador único de ausência. */
    function numero(valor: number | null | undefined): string {
        return valor === null || valor === undefined ? SEM_DATA : valor.toFixed(3);
    }

    /** Carrega o seletor e os parâmetros já gravados do conjunto escolhido. */
    async function carregar(): Promise<void> {
        carregando = true;
        erro = '';
        const lista = await operationApi<{ questionarios: Questionario[] }>(
            config.apiUrl, config.sesskey, 'tri_questionarios');
        if (!lista.ok) {
            carregando = false;
            erro = lista.error;
            return;
        }
        questionarios = lista.questionarios;
        await carregarParametros();
        carregando = false;
    }

    /** Recarrega só os parâmetros gravados (troca de conjunto ou após calibrar). */
    async function carregarParametros(): Promise<void> {
        erro = '';
        const gravados = await operationApi<{ itens: ItemGravado[]; pessoas: PessoaGravada[] }>(
            config.apiUrl, config.sesskey, 'tri_parametros', { quizid });
        if (!gravados.ok) {
            erro = gravados.error;
            return;
        }
        itens = gravados.itens;
        pessoas = gravados.pessoas;
        // Mantém a curva no item escolhido; se ele saiu da lista, vai para o primeiro.
        if (!itens.some((item) => item.questionid === itemCurvaId)) {
            itemCurvaId = itens[0]?.questionid ?? 0;
        }
    }

    /** Prévia do conjunto: quantas pessoas, itens e respostas a matriz tem. */
    async function verMatriz(): Promise<void> {
        erro = '';
        aviso = '';
        matriz = null;
        const resposta = await operationApi<{ matriz: Matriz }>(
            config.apiUrl, config.sesskey, 'tri_matriz', { quizids: quizid > 0 ? [quizid] : [] });
        if (!resposta.ok) {
            erro = resposta.error;
            return;
        }
        matriz = resposta.matriz;
    }

    /** Confirmação da calibração (grava parâmetros, habilidades e auditoria). */
    async function calibrar(): Promise<void> {
        confirmar = false;
        calibrando = true;
        erro = '';
        aviso = '';
        const resposta = await operationApi<{
            itens: ItemCalibrado[];
            iteracoes: number;
            convergiu: boolean;
            n_pessoas: number;
        }>(config.apiUrl, config.sesskey, 'tri_calibrar', { quizid });
        calibrando = false;
        if (!resposta.ok) {
            erro = resposta.error;
            return;
        }
        const validos = resposta.itens.filter((item) => item.valido).length;
        resumo = {
            itens: validos,
            pessoas: resposta.n_pessoas,
            ignorados: resposta.itens.length - validos,
            iteracoes: resposta.iteracoes,
            convergiu: resposta.convergiu,
        };
        aviso = `Calibração ${resposta.convergiu ? 'convergida' : 'interrompida no teto de ciclos'} em `
            + `${resposta.iteracoes} ciclo(s): ${validos} item(ns) e ${resposta.n_pessoas} estudante(s) gravados.`;
        await carregarParametros();
    }

    /** CSV dos parâmetros dos itens (relatório, não cadastro: §16). */
    function exportarItens(): void {
        if (!itens.length) {
            return;
        }
        baixarCsv(`tri-itens-${quizid || 'global'}.csv`, [
            ['Questão', 'Título', 'Dificuldade (b)', 'Erro-padrão', 'Respostas', 'Calibrado em'],
            ...itens.map((item) => [
                String(item.questionid),
                item.nome,
                numero(item.b),
                numero(item.erropadrao),
                String(item.respostas),
                item.calibradoem ? dataHora(item.calibradoem) : SEM_DATA,
            ]),
        ]);
    }

    /** CSV das habilidades estimadas. */
    function exportarPessoas(): void {
        if (!pessoas.length) {
            return;
        }
        baixarCsv(`tri-habilidades-${quizid || 'global'}.csv`, [
            ['Discente', 'Habilidade (θ)', 'Erro-padrão', 'Itens', 'Calibrado em'],
            ...pessoas.map((pessoa) => [
                pessoa.nome,
                numero(pessoa.theta),
                numero(pessoa.erropadrao),
                String(pessoa.nitens),
                pessoa.calibradoem ? dataHora(pessoa.calibradoem) : SEM_DATA,
            ]),
        ]);
    }

    onMount(() => {
        void carregar();
    });
</script>

<section class="gs-painel-relatorio gs-tri" aria-label="Análise de itens (TRI)">
    <div class="sys-faixa-escura">
        <h2 id="gs-tri-titulo">Análise de itens (TRI)</h2>
        <p class="sys-muted">
            Dificuldade dos itens e habilidade dos discentes pelo modelo Rasch, a partir das tentativas
            finalizadas de questionário — uma tentativa por discente e questionário, a mais recente.
        </p>
    </div>

    <div class="gs-conteudo">
        <div class="gs-barra">
            <label class="gs-filtro">
                <span>Questionário</span>
                <select class="sys-selecao sys-selecao-sm" bind:value={quizid}
                    onchange={() => {
                        matriz = null;
                        resumo = null;
                        aviso = '';
                        void carregarParametros();
                    }}>
                    <option value={0}>Todos (conjunto global)</option>
                    {#each questionarios as questionario (questionario.id)}
                        <option value={questionario.id}>
                            {questionario.name} — {questionario.curso} ({questionario.tentativas})
                        </option>
                    {/each}
                </select>
            </label>
            <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" onclick={verMatriz}
                disabled={calibrando}>
                Prévia da matriz
            </button>
            {#if podeGerir}
                <button type="button" class="sys-botao sys-botao-primario sys-botao-sm" onclick={() => (confirmar = true)}
                    disabled={calibrando} aria-busy={calibrando}>
                    {calibrando ? 'Calibrando…' : 'Calibrar'}
                </button>
            {/if}
        </div>

        {#if erro}
            <Alerta tom="erro" papel="alert">{erro}</Alerta>
        {/if}
        {#if aviso}
            <Alerta tom="sucesso" papel="status">{aviso}</Alerta>
        {/if}
        {#if !podeGerir}
            <p class="sys-muted">
                Você pode consultar a matriz e os parâmetros já calibrados; calibrar exige permissão de gestão.
            </p>
        {/if}

        {#if carregando}
            <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
        {/if}

        {#if matriz}
            <section class="gs-kpis" aria-label="Indicadores da matriz">
                <article class="sys-cartao">
                    <div class="sys-cartao-corpo">
                        <p class="gs-kpi-rotulo">Discentes</p>
                        <p class="gs-kpi-valor">{matriz.n_pessoas}</p>
                        <p class="sys-muted gs-kpi-nota">Tentativas mais recentes</p>
                    </div>
                </article>
                <article class="sys-cartao">
                    <div class="sys-cartao-corpo">
                        <p class="gs-kpi-rotulo">Itens</p>
                        <p class="gs-kpi-valor">{matriz.n_itens}</p>
                        <p class="sys-muted gs-kpi-nota">Questões respondidas</p>
                    </div>
                </article>
                <article class="sys-cartao">
                    <div class="sys-cartao-corpo">
                        <p class="gs-kpi-rotulo">Respostas</p>
                        <p class="gs-kpi-valor">{matriz.n_respostas}</p>
                        <p class="sys-muted gs-kpi-nota">Células preenchidas</p>
                    </div>
                </article>
            </section>

            <section class="gs-bloco">
                <h4>Itens da matriz</h4>
                <div class="gs-relatorio-tabela">
                    <table class="sys-tabela">
                        <thead>
                            <tr>
                                <th scope="col">Questão</th>
                                <th scope="col">Título</th>
                                <th scope="col" class="gs-numero">Respostas</th>
                                <th scope="col">Situação</th>
                            </tr>
                        </thead>
                        <tbody>
                            {#each matriz.itens as item (item.questionid)}
                                <tr>
                                    <td>{item.questionid}</td>
                                    <td>{item.nome}</td>
                                    <td class="gs-numero">{item.respostas}</td>
                                    <td>
                                        {#if item.respostas >= 10}
                                            <Selo tom="sucesso">Amostra suficiente</Selo>
                                        {:else}
                                            <Selo tom="aviso">Amostra pequena</Selo>
                                        {/if}
                                    </td>
                                </tr>
                            {/each}
                        </tbody>
                    </table>
                </div>
            </section>
        {/if}

        {#if resumo}
            <p class="sys-muted">
                Última calibração: {resumo.itens} item(ns) válidos, {resumo.pessoas} estudante(s)
                {#if resumo.ignorados > 0}· {resumo.ignorados} item(ns) sem amostra ou de extremo{/if}.
            </p>
        {/if}

        <section class="gs-bloco">
            <h4>Parâmetros dos itens — {nomeConjunto}</h4>
            {#if itens.length === 0}
                <p class="sys-vazio">Nenhum item calibrado neste conjunto. {podeGerir ? 'Use Calibrar para calcular.' : ''}</p>
            {:else}
                <div class="gs-acoes gs-acoes-impressao">
                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" onclick={exportarItens}>
                        Exportar CSV ({itens.length})
                    </button>
                </div>
                <div class="gs-relatorio-tabela">
                    <table class="sys-tabela">
                        <thead>
                            <tr>
                                <th scope="col">Questão</th>
                                <th scope="col">Título</th>
                                <th scope="col" class="gs-numero">Dificuldade (b)</th>
                                <th scope="col" class="gs-numero">Erro-padrão</th>
                                <th scope="col" class="gs-numero">Respostas</th>
                                <th scope="col">Calibrado em</th>
                            </tr>
                        </thead>
                        <tbody>
                            {#each itens as item (item.questionid)}
                                <tr>
                                    <td>{item.questionid}</td>
                                    <td>{item.nome}</td>
                                    <td class="gs-numero">{numero(item.b)}</td>
                                    <td class="gs-numero">{numero(item.erropadrao)}</td>
                                    <td class="gs-numero">{item.respostas}</td>
                                    <td>{item.calibradoem ? dataHora(item.calibradoem) : SEM_DATA}</td>
                                </tr>
                            {/each}
                        </tbody>
                    </table>
                </div>
            {/if}
        </section>

        {#if itens.length > 0}
            <section class="gs-bloco">
                <h4>Curva característica do item (ICC)</h4>
                <label class="gs-filtro">
                    <span>Item</span>
                    <select class="sys-selecao sys-selecao-sm" bind:value={itemCurvaId}>
                        {#each itens as item (item.questionid)}
                            <option value={item.questionid}>{item.nome} — b = {numero(item.b)}</option>
                        {/each}
                    </select>
                </label>

                {#if curva}
                    <div class="gs-tri-grafico">
                        <EChart
                            option={opcaoCurva}
                            altura="15rem"
                            ariaLabel={`Curva característica do item: probabilidade de acerto em função da habilidade, com dificuldade ${numero(curva.b)} e 50% de acerto nesse ponto.`}
                        />
                    </div>
                    <p class="sys-muted gs-grafico-nota">
                        Probabilidade de acerto do item selecionado, para habilidade de −3 a +3.
                        A linha tracejada marca a dificuldade (b = {numero(curva.b)}), onde a chance de acerto é 50%.
                    </p>
                {/if}
            </section>
        {/if}

        <section class="gs-bloco">
            <h4>Habilidades dos discentes — {nomeConjunto}</h4>
            {#if pessoas.length === 0}
                <p class="sys-vazio">Nenhuma habilidade estimada neste conjunto.</p>
            {:else}
                <div class="gs-acoes gs-acoes-impressao">
                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" onclick={exportarPessoas}>
                        Exportar CSV ({pessoas.length})
                    </button>
                </div>
                <div class="gs-relatorio-tabela">
                    <table class="sys-tabela">
                        <thead>
                            <tr>
                                <th scope="col">Discente</th>
                                <th scope="col" class="gs-numero">Habilidade (θ)</th>
                                <th scope="col" class="gs-numero">Erro-padrão</th>
                                <th scope="col" class="gs-numero">Itens</th>
                                <th scope="col">Calibrado em</th>
                            </tr>
                        </thead>
                        <tbody>
                            {#each pessoas as pessoa (pessoa.userid)}
                                <tr>
                                    <td>{pessoa.nome}</td>
                                    <td class="gs-numero">{numero(pessoa.theta)}</td>
                                    <td class="gs-numero">{numero(pessoa.erropadrao)}</td>
                                    <td class="gs-numero">{pessoa.nitens}</td>
                                    <td>{pessoa.calibradoem ? dataHora(pessoa.calibradoem) : SEM_DATA}</td>
                                </tr>
                            {/each}
                        </tbody>
                    </table>
                </div>
            {/if}
        </section>
    </div>
</section>

<DialogoConfirmacao
    aberto={confirmar}
    titulo="Calibrar itens (TRI)"
    mensagem={`Calibrar os itens de ${nomeConjunto} pelo modelo Rasch? Os parâmetros já gravados desse conjunto serão substituídos e a ação entrará na trilha de auditoria.`}
    textoConfirmar="Calibrar"
    aoConfirmar={calibrar}
    aoCancelar={() => (confirmar = false)}
/>

<style>
    /* A curva é desenhada pelo ECharts: aqui só a moldura do card. */
    .gs-tri-grafico {
        margin-top: 0.5rem;
        background: var(--sys-superficie);
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio-card);
    }
</style>
