<script lang="ts">
    /**
     * Relatório de questionários (atalho do cartão de Relatório), no drawer do
     * assistente, aberto pelo canto esquerdo (§12).
     *
     * Relatório de tentativas em questionários na modalidade deste plugin: os
     * conteúdos curriculares e as competências de
     * cada questão vêm do Classificador de itens avaliativos, não de tabelas
     * paralelas.
     */
    import { onMount, tick } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import { aprisionarFoco } from '../lib/foco';
    import { dataCurta, dataHora, SEM_DATA } from '../lib/datas';
    import Alerta from '../lib/ui/Alerta.svelte';

    let { config, naPagina = false, aoFechar = () => {} }: {
        config: ConfigApp;
        /**
         * Na página do Relatório detalhado: sem drawer, fundo, Fechar nem foco
         * preso — a navegação da página continua disponível.
         */
        naPagina?: boolean;
        aoFechar?: () => void;
    } = $props();

    interface Usuario {
        id: number;
        nome: string;
        username: string;
    }

    interface Questao {
        id: number;
        nome: string;
        percentual: number;
        nota: number;
        maximo: number;
        conteudos: string[];
    }

    interface Conteudo {
        id: number;
        nome: string;
        percentual: number;
        questoes: number;
        competencias: string[];
    }

    interface Tentativa {
        id: number;
        numero: number;
        nota: number | null;
        inicio: number;
        fim: number;
        questoes: Questao[];
        conteudos: Conteudo[];
    }

    interface Quiz {
        id: number;
        nome: string;
        tentativas: Tentativa[];
    }

    interface Curso {
        id: number;
        nome: string;
        quizzes: Quiz[];
        concluidos: number;
    }

    interface PontoEvolucao {
        data: number;
        percentual: number;
        questoes: number;
    }

    interface SerieEvolucao {
        id: number;
        nome: string;
        pontos: PontoEvolucao[];
    }

    interface Relatorio {
        usuario: { id: number; nome: string; username: string };
        cursos: Curso[];
        /** Acerto por conteúdo curricular em todas as tentativas do discente. */
        conteudos: Conteudo[];
        /** Evolução diária do acerto por conteúdo, na data dos resultados. */
        evolucao: { dias: number[]; series: SerieEvolucao[] };
    }

    let painel = $state<HTMLElement>();
    let usuarios = $state<Usuario[]>([]);
    let carregandoUsuarios = $state(true);
    let usuarioId = $state(0);
    let relatorio = $state<Relatorio | null>(null);
    let carregando = $state(false);
    let erro = $state('');

    let cursosComTentativas = $derived(relatorio ? relatorio.cursos.filter((curso) => curso.quizzes.length > 0) : []);
    let totalTentativas = $derived(cursosComTentativas.reduce((soma, curso) => soma
        + curso.quizzes.reduce((parcial, quiz) => parcial + quiz.tentativas.length, 0), 0));

    // Gráfico de linhas: % de acerto de cada conteúdo na data dos resultados.
    const LARGURA_GRAFICO = 720;
    const ALTURA_GRAFICO = 300;
    const MARGEM_GRAFICO = { topo: 12, direita: 16, base: 40, esquerda: 44 };
    const LARGURA_AREA = LARGURA_GRAFICO - MARGEM_GRAFICO.esquerda - MARGEM_GRAFICO.direita;
    const ALTURA_AREA = ALTURA_GRAFICO - MARGEM_GRAFICO.topo - MARGEM_GRAFICO.base;

    let evolucao = $derived(relatorio
        ? relatorio.evolucao
        : { dias: [] as number[], series: [] as SerieEvolucao[] });
    let temEvolucao = $derived(evolucao.series.some((serie) => serie.pontos.length > 0));

    function posicaoX(indice: number): number {
        if (evolucao.dias.length <= 1) {
            return MARGEM_GRAFICO.esquerda + LARGURA_AREA / 2;
        }
        return MARGEM_GRAFICO.esquerda + (indice / (evolucao.dias.length - 1)) * LARGURA_AREA;
    }

    function posicaoY(percentual: number): number {
        const valor = Math.max(0, Math.min(100, percentual));
        return MARGEM_GRAFICO.topo + (1 - valor / 100) * ALTURA_AREA;
    }

    let linhasEvolucao = $derived.by(() => {
        const indices = new Map(evolucao.dias.map((dia, indice) => [dia, indice]));
        return evolucao.series
            .filter((serie) => serie.pontos.length > 0)
            .map((serie, indice) => ({
                ...serie,
                classe: `gs-serie-${indice % 8}`,
                pontos: serie.pontos.map((ponto) => ({
                    ...ponto,
                    x: posicaoX(indices.get(ponto.data) ?? 0),
                    y: posicaoY(ponto.percentual),
                })),
            }));
    });

    let rotulosX = $derived.by(() => {
        const total = evolucao.dias.length;
        if (total === 0) {
            return [];
        }
        const passo = Math.max(1, Math.ceil(total / 6));
        const indices: number[] = [];
        for (let i = 0; i < total; i += passo) {
            indices.push(i);
        }
        if (indices[indices.length - 1] !== total - 1) {
            indices.push(total - 1);
        }
        return indices.map((i) => ({
            x: posicaoX(i),
            texto: dataCurta(evolucao.dias[i]),
            ancora: i === 0 ? 'start' : i === total - 1 ? 'end' : 'middle',
        }));
    });

    async function carregarUsuarios(): Promise<void> {
        carregandoUsuarios = true;
        const resposta = await operationApi<{ usuarios: Usuario[] }>(
            config.apiUrl, config.sesskey, 'questionarios_usuarios');
        carregandoUsuarios = false;
        if (!resposta.ok) {
            erro = resposta.error;
            return;
        }
        usuarios = resposta.usuarios ?? [];
    }

    async function carregar(): Promise<void> {
        erro = '';
        relatorio = null;
        if (!usuarioId) {
            return;
        }
        carregando = true;
        const resposta = await operationApi<{ relatorio: Relatorio }>(
            config.apiUrl, config.sesskey, 'questionarios_relatorio', { userid: usuarioId });
        carregando = false;
        if (!resposta.ok) {
            erro = resposta.error;
            return;
        }
        relatorio = resposta.relatorio;
    }

    function escolherUsuario(evento: Event): void {
        usuarioId = Number((evento.currentTarget as HTMLSelectElement).value);
        void carregar();
    }

    function fechar(): void {
        aoFechar();
    }

    function aoTeclar(evento: KeyboardEvent): void {
        // Na página não há camada a fechar nem foco a prender.
        if (naPagina) {
            return;
        }
        // O <dialog> de confirmação tem o próprio Esc/foco (§17).
        if (document.querySelector('dialog[open]')) {
            return;
        }
        if (evento.key === 'Tab') {
            aprisionarFoco(evento, [painel], painel);
            return;
        }
        if (evento.key !== 'Escape') {
            return;
        }
        evento.preventDefault();
        fechar();
    }

    onMount(() => {
        void carregarUsuarios();
        if (!naPagina) {
            void tick().then(() => painel?.focus());
        }
    });
</script>

<svelte:window onkeydown={aoTeclar} />

{#snippet corpo()}
        <label class="gs-filtro">
            <span>Discente</span>
            <select class="sys-selecao sys-selecao-sm" value={usuarioId} onchange={escolherUsuario}
                disabled={carregandoUsuarios || carregando} aria-label="Discente do relatório">
                <option value={0}>Selecione um discente</option>
                {#each usuarios as usuario (usuario.id)}
                    <option value={usuario.id}>{usuario.nome} ({usuario.username})</option>
                {/each}
            </select>
        </label>

        {#if carregandoUsuarios}
            <p class="sys-muted" role="status" aria-busy="true">Carregando discentes…</p>
        {:else if usuarios.length === 0}
            <p class="sys-vazio">Nenhum discente com tentativa finalizada de questionário.</p>
        {/if}

        {#if erro}
            <Alerta tom="erro" papel="alert">{erro}</Alerta>
        {/if}

        {#if carregando}
            <p class="sys-muted" role="status" aria-busy="true">Carregando o relatório…</p>
        {:else if relatorio}
            <p class="sys-muted gs-questionarios-nota">
                {relatorio.usuario.nome} ({relatorio.usuario.username}) · {cursosComTentativas.length} curso(s)
                com tentativas · {totalTentativas} tentativa(s)
            </p>

            {#if cursosComTentativas.length === 0}
                <p class="sys-vazio">Nenhuma tentativa finalizada nos cursos com matrícula ativa.</p>
            {:else}
                <section class="sys-cartao" aria-labelledby="gs-questionarios-conteudos">
                    <div class="sys-cartao-corpo">
                        <h3 class="sys-cartao-titulo" id="gs-questionarios-conteudos">
                            Acerto por conteúdo curricular
                        </h3>
                        <p class="sys-muted gs-questionarios-nota">
                            Percentual ponderado pela nota de cada questão, em todas as tentativas do discente.
                        </p>
                        {#if relatorio.conteudos.length === 0}
                            <p class="sys-vazio">
                                Nenhuma questão das tentativas está relacionada a um conteúdo curricular no Classificador.
                            </p>
                        {:else}
                            <ul class="gs-questionarios-barras">
                                {#each relatorio.conteudos as conteudo (conteudo.id)}
                                    <li>
                                        <span class="gs-questionarios-rotulo" title={conteudo.nome}>{conteudo.nome}</span>
                                        <span class="gs-questionarios-trilho" aria-hidden="true">
                                            <span class="gs-questionarios-preenchida"
                                                style:width={`${conteudo.percentual}%`}></span>
                                        </span>
                                        <span class="gs-questionarios-valor">{conteudo.percentual}%</span>
                                        <span class="sys-muted gs-questionarios-questoes">{conteudo.questoes} questão(ões)</span>
                                    </li>
                                {/each}
                            </ul>
                        {/if}
                    </div>
                </section>

                <section class="sys-cartao" aria-labelledby="gs-questionarios-evolucao">
                    <div class="sys-cartao-corpo">
                        <h3 class="sys-cartao-titulo" id="gs-questionarios-evolucao">
                            Evolução do acerto por conteúdo
                        </h3>
                        <p class="sys-muted gs-questionarios-nota">
                            Percentual de acerto de cada conteúdo curricular na data dos resultados, dia a dia.
                        </p>
                        {#if !temEvolucao}
                            <p class="sys-vazio">Nenhum resultado com data para mostrar a evolução.</p>
                        {:else}
                            <div class="gs-evolucao-rolagem">
                                <svg class="gs-evolucao-grafico" viewBox={`0 0 ${LARGURA_GRAFICO} ${ALTURA_GRAFICO}`}
                                    role="img" aria-labelledby="gs-evolucao-titulo gs-evolucao-desc">
                                    <title id="gs-evolucao-titulo">Evolução do acerto por conteúdo curricular</title>
                                    <desc id="gs-evolucao-desc">
                                        Percentual de acerto de cada conteúdo curricular ao longo do tempo,
                                        com um ponto por dia de resultado.
                                    </desc>

                                    {#each [0, 25, 50, 75, 100] as valor}
                                        <line class="gs-evolucao-grade"
                                            x1={MARGEM_GRAFICO.esquerda} x2={LARGURA_GRAFICO - MARGEM_GRAFICO.direita}
                                            y1={posicaoY(valor)} y2={posicaoY(valor)} />
                                        <text class="gs-evolucao-eixo"
                                            x={MARGEM_GRAFICO.esquerda - 8} y={posicaoY(valor) + 4}
                                            text-anchor="end">{valor}%</text>
                                    {/each}

                                    {#each rotulosX as rotulo}
                                        <text class="gs-evolucao-eixo" x={rotulo.x}
                                            y={ALTURA_GRAFICO - 14} text-anchor={rotulo.ancora}>{rotulo.texto}</text>
                                    {/each}

                                    {#each linhasEvolucao as linha (linha.id)}
                                        {#if linha.pontos.length > 1}
                                            <polyline class={`gs-evolucao-linha ${linha.classe}`}
                                                points={linha.pontos.map((ponto) => `${ponto.x},${ponto.y}`).join(' ')} />
                                        {/if}
                                        {#each linha.pontos as ponto (ponto.data)}
                                            <circle class={`gs-evolucao-ponto ${linha.classe}`}
                                                cx={ponto.x} cy={ponto.y} r="3">
                                                <title>{linha.nome}: {ponto.percentual}% em {dataCurta(ponto.data)}</title>
                                            </circle>
                                        {/each}
                                    {/each}
                                </svg>
                            </div>

                            <ul class="gs-evolucao-legenda" aria-label="Conteúdos do gráfico">
                                {#each linhasEvolucao as linha (linha.id)}
                                    <li>
                                        <span class={`gs-evolucao-cor ${linha.classe}`} aria-hidden="true"></span>
                                        <span>{linha.nome}</span>
                                    </li>
                                {/each}
                            </ul>
                        {/if}
                    </div>
                </section>

                {#each cursosComTentativas as curso (curso.id)}
                    <section class="sys-cartao" aria-labelledby={`gs-questionarios-curso-${curso.id}`}>
                        <div class="sys-cartao-corpo">
                            <h3 class="sys-cartao-titulo" id={`gs-questionarios-curso-${curso.id}`}>{curso.nome}</h3>
                            {#each curso.quizzes as quiz (quiz.id)}
                                <div class="gs-questionarios-quiz">
                                    <h4>{quiz.nome}</h4>
                                    {#each quiz.tentativas as tentativa (tentativa.id)}
                                        <details class="gs-questionarios-tentativa">
                                            <summary>
                                                <span>Tentativa {tentativa.numero}</span>
                                                <span class="sys-muted gs-questionarios-resumo">
                                                    {dataCurta(tentativa.fim)}
                                                    {#if tentativa.nota !== null} · nota {tentativa.nota.toFixed(2)}{/if}
                                                </span>
                                            </summary>
                                            <p class="sys-muted gs-questionarios-nota">
                                                Início {dataHora(tentativa.inicio)} · Fim {dataHora(tentativa.fim)}
                                            </p>

                                            {#if tentativa.questoes.length === 0}
                                                <p class="sys-vazio">Nenhuma questão registrada nesta tentativa.</p>
                                            {:else}
                                                <div class="overflow-x-auto">
                                                    <table class="sys-tabela">
                                                        <thead>
                                                            <tr><th>Questão</th><th>Acerto</th><th>Conteúdos</th></tr>
                                                        </thead>
                                                        <tbody>
                                                            {#each tentativa.questoes as questao (questao.id)}
                                                                <tr>
                                                                    <td>{questao.nome}</td>
                                                                    <td>{questao.percentual}%</td>
                                                                    <td>
                                                                        {questao.conteudos.length > 0
                                                                            ? questao.conteudos.join(' · ')
                                                                            : SEM_DATA}
                                                                    </td>
                                                                </tr>
                                                            {/each}
                                                        </tbody>
                                                    </table>
                                                </div>
                                            {/if}

                                            {#if tentativa.conteudos.length > 0}
                                                <h5 class="gs-questionarios-subtitulo">Conteúdos e competências</h5>
                                                <ul class="gs-questionarios-conteudos">
                                                    {#each tentativa.conteudos as conteudo (conteudo.id)}
                                                        <li>
                                                            <span class="gs-questionarios-conteudo">
                                                                <strong>{conteudo.nome}</strong>
                                                                <span class="sys-muted">· {conteudo.percentual}% em {conteudo.questoes} questão(ões)</span>
                                                            </span>
                                                            {#if conteudo.competencias.length > 0}
                                                                <span class="sys-muted gs-questionarios-competencias">
                                                                    {conteudo.competencias.join(' · ')}
                                                                </span>
                                                            {/if}
                                                        </li>
                                                    {/each}
                                                </ul>
                                            {/if}
                                        </details>
                                    {/each}
                                </div>
                            {/each}
                        </div>
                    </section>
                {/each}
            {/if}
        {/if}
{/snippet}

{#if naPagina}
    <!-- Seção do Relatório detalhado: o relatório abre no painel da página, sem
         drawer e sem camada (§1). -->
    <section class="gs-painel-relatorio" aria-labelledby="gs-questionarios-titulo">
        <div class="sys-faixa-escura">
            <h2 id="gs-questionarios-titulo">Relatório de questionários</h2>
            <p class="sys-muted">Cursos, questionários e tentativas finalizadas do discente.</p>
        </div>
        <div class="gs-conteudo gs-relatorio">
            {@render corpo()}
        </div>
    </section>
{:else}
    <div class="sys-painel-fundo" onclick={fechar} aria-hidden="true"></div>
    <div class="sys-painel" role="dialog" aria-modal="true" aria-labelledby="gs-questionarios-titulo" tabindex="-1" bind:this={painel}>
        <div class="sys-painel-cabecalho">
            <div class="sys-faixa-escura">
                <h2 id="gs-questionarios-titulo">Relatório de questionários</h2>
                <p class="sys-muted">Cursos, questionários e tentativas finalizadas do discente.</p>
            </div>
            <button type="button" class="sys-botao sys-botao-fantasma sys-botao-sm" onclick={fechar}>Fechar</button>
        </div>
        <div class="sys-painel-corpo gs-relatorio">
            {@render corpo()}
        </div>
    </div>
{/if}

<style>
    .gs-questionarios-nota {
        margin: 0 0 0.6rem;
        font-size: 0.82rem;
    }

    .gs-questionarios-barras {
        display: flex;
        flex-direction: column;
        gap: 0.45rem;
        list-style: none;
        margin: 0;
        padding: 0;
    }

    .gs-questionarios-barras li {
        display: grid;
        grid-template-columns: minmax(6rem, 12rem) minmax(0, 1fr) auto auto;
        align-items: center;
        gap: 0.5rem;
        font-size: 0.8rem;
    }

    .gs-questionarios-rotulo {
        font-weight: 650;
        color: var(--sys-texto);
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .gs-questionarios-trilho {
        height: 0.55rem;
        border-radius: 0.3rem;
        background: color-mix(in oklab, var(--sys-brand) 10%, transparent);
        overflow: hidden;
    }

    .gs-questionarios-preenchida {
        display: block;
        height: 100%;
        border-radius: 0.3rem;
        background: var(--sys-brand);
    }

    .gs-questionarios-valor {
        font-weight: 650;
        color: var(--sys-texto);
    }

    .gs-questionarios-questoes {
        font-size: 0.72rem;
        white-space: nowrap;
    }

    .gs-questionarios-quiz {
        margin-top: 0.75rem;
    }

    .gs-questionarios-quiz h4 {
        margin: 0 0 0.35rem;
        font-size: 0.88rem;
        font-weight: 650;
        color: var(--sys-texto);
    }

    .gs-questionarios-tentativa {
        border-top: 1px solid var(--color-base-300);
        padding: 0.55rem 0;
    }

    .gs-questionarios-tentativa summary {
        cursor: pointer;
        display: flex;
        flex-wrap: wrap;
        gap: 0.35rem 0.6rem;
        align-items: baseline;
        font-weight: 650;
        font-size: 0.85rem;
        color: var(--sys-texto);
    }

    .gs-questionarios-tentativa summary:focus-visible {
        outline: 2px solid var(--sys-acento);
        outline-offset: 2px;
    }

    .gs-questionarios-resumo {
        font-weight: 400;
        font-size: 0.78rem;
    }

    .gs-questionarios-subtitulo {
        margin: 0.6rem 0 0.35rem;
        font-size: 0.82rem;
        font-weight: 650;
        color: var(--sys-texto);
    }

    .gs-questionarios-conteudos {
        display: flex;
        flex-direction: column;
        gap: 0.3rem;
        list-style: none;
        margin: 0;
        padding: 0;
        font-size: 0.8rem;
    }

    .gs-questionarios-conteudos li {
        display: flex;
        flex-direction: column;
        gap: 0.1rem;
        padding: 0.35rem 0;
        border-top: 1px dashed var(--color-base-300);
    }

    .gs-questionarios-conteudo {
        display: flex;
        flex-wrap: wrap;
        gap: 0.1rem 0.35rem;
        align-items: baseline;
    }

    .gs-questionarios-competencias {
        font-size: 0.75rem;
    }

    /* Gráfico de linhas: evolução do acerto por conteúdo (§16, Relatório de
       questionários). Cores só pelos tokens do kit — nada de hex solto. */
    .gs-evolucao-rolagem {
        overflow-x: auto;
        padding-bottom: 0.25rem;
    }

    .gs-evolucao-grafico {
        display: block;
        width: 100%;
        min-width: 32rem;
        height: auto;
    }

    .gs-evolucao-grade {
        stroke: color-mix(in oklab, var(--sys-brand) 14%, transparent);
        stroke-width: 1;
    }

    .gs-evolucao-eixo {
        fill: var(--sys-muted);
        font-size: 11px;
    }

    .gs-evolucao-linha {
        fill: none;
        stroke: var(--gs-serie-cor);
        stroke-width: 2.2;
        stroke-linecap: round;
        stroke-linejoin: round;
    }

    .gs-evolucao-ponto {
        fill: var(--gs-serie-cor);
        stroke: var(--sys-superficie);
        stroke-width: 1.5;
    }

    .gs-evolucao-legenda {
        display: flex;
        flex-wrap: wrap;
        gap: 0.3rem 0.9rem;
        list-style: none;
        margin: 0.5rem 0 0;
        padding: 0;
        font-size: 0.78rem;
        color: var(--sys-texto);
    }

    .gs-evolucao-legenda li {
        display: flex;
        align-items: center;
        gap: 0.35rem;
    }

    .gs-evolucao-cor {
        width: 0.7rem;
        height: 0.2rem;
        border-radius: 999px;
        background: var(--gs-serie-cor);
    }

    .gs-serie-0 { --gs-serie-cor: var(--sys-brand); }
    .gs-serie-1 { --gs-serie-cor: var(--color-success); }
    .gs-serie-2 { --gs-serie-cor: var(--color-warning); }
    .gs-serie-3 { --gs-serie-cor: var(--color-error); }
    .gs-serie-4 { --gs-serie-cor: var(--color-info); }
    .gs-serie-5 { --gs-serie-cor: color-mix(in oklab, var(--sys-brand) 55%, var(--sys-acento)); }
    .gs-serie-6 { --gs-serie-cor: color-mix(in oklab, var(--color-success) 60%, var(--sys-brand)); }
    .gs-serie-7 { --gs-serie-cor: color-mix(in oklab, var(--color-warning) 65%, var(--sys-brand)); }
</style>
