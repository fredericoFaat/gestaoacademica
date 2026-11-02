<script lang="ts">
    /**
     * Relatório de neuroaprendizagem (atalho do cartão de Relatório), no drawer
     * do assistente, aberto pelo canto esquerdo (§12).
     *
     * Relatório de neuroaprendizagem na modalidade deste plugin: as funções
     * cognitivas vêm do Classificador de itens avaliativos (a
     * relação questão → função) e o parecer usa a capability de escrita do
     * plugin (`manage`), gravado em `local_gestaoacademica_neuro_parecer` — não
     * existe papel "specialist" aqui.
     */
    import { onMount, tick } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import { aprisionarFoco } from '../lib/foco';
    import { SEM_DATA, dataCurta, dataHora } from '../lib/datas';
    import DialogoConfirmacao from '../gestao/DialogoConfirmacao.svelte';
    import Alerta from '../lib/ui/Alerta.svelte';
    import LineChart from '../lib/graficos/LineChart.svelte';
    import RadarChart from '../lib/graficos/RadarChart.svelte';
    import type { SerieLinha, SerieRadar } from '../lib/graficos/types';

    let { config, podeGerir, naPagina = false, aoFechar = () => {} }: {
        config: ConfigApp;
        podeGerir: boolean;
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

    interface Funcao {
        id: number;
        nome: string;
        codigo: string;
        percentual: number;
        questoes: number;
    }

    interface ResultadoQuestao {
        questionid: number;
        questionname: string;
        curso: string;
        quiz: string;
        funcoes: string;
        percentual: number;
    }

    interface Tentativa {
        id: number;
        quiz: string;
        /** Área da atividade especializada em que o questionário foi escolhido. */
        area: string;
        curso: string;
        inicio: number;
        fim: number;
        nota: number | null;
        resultados: ResultadoQuestao[];
    }

    interface PontoSerie {
        tentativa: number;
        quiz: string;
        area: string;
        time: number;
        funcoes: { id: number; codigo: string; percentual: number; questoes: number }[];
    }

    /** Ponto da evolução: um dia (data de término da tentativa) por conteúdo. */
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

    interface Parecer {
        id: number;
        parecer: string;
        data: number;
        timecreated: number;
        autor: string;
    }

    interface Relatorio {
        usuario: { id: number; nome: string; username: string };
        funcoes: Funcao[];
        tentativas: Tentativa[];
        serie: PontoSerie[];
        evolucao: { dias: number[]; series: SerieEvolucao[] };
        /** Mesma evolução, por função cognitiva (gráfico de linhas). */
        evolucaoFuncoes: { dias: number[]; series: SerieEvolucao[] };
        pareceres: Parecer[];
    }

    let painel = $state<HTMLElement>();
    let usuarios = $state<Usuario[]>([]);
    let carregandoUsuarios = $state(true);
    let usuarioId = $state(0);
    let relatorio = $state<Relatorio | null>(null);
    let carregando = $state(false);
    let erro = $state('');

    /** Parecer: texto e dia, sempre do usuário da sessão (§9). */
    let textoParecer = $state('');
    let diaParecer = $state(new Date().toISOString().slice(0, 10));
    let confirmandoParecer = $state(false);
    let salvandoParecer = $state(false);
    let avisoParecer = $state('');
    let erroParecer = $state('');

    let totalQuestoes = $derived(relatorio ? relatorio.funcoes.reduce((soma, funcao) => soma + funcao.questoes, 0) : 0);
    let maiorPercentual = $derived(100);

    // Gráfico de linhas: % de acerto de cada conteúdo curricular na data de
    // término da tentativa, agregada por dia (mesma regra de questionarios).
    let evolucao = $derived(relatorio
        ? relatorio.evolucao
        : { dias: [] as number[], series: [] as SerieEvolucao[] });
    let temEvolucao = $derived(evolucao.series.some((serie) => serie.pontos.length > 0));

    /** Evolução por função cognitiva (linhas), no formato de `LineChart`. */
    let seriesEvolucaoFuncoes = $derived<SerieLinha[]>(
        (relatorio?.evolucaoFuncoes.series ?? [])
            .filter((serie) => serie.pontos.length > 0)
            .map((serie) => ({
                id: serie.id,
                rotulo: serie.nome,
                pontos: serie.pontos.map((ponto) => ({
                    data: ponto.data,
                    valor: ponto.percentual,
                    nota: `${ponto.questoes} questão(ões)`,
                })),
            })),
    );
    let temEvolucaoFuncoes = $derived(seriesEvolucaoFuncoes.length > 0);

    /** Radar do acerto acumulado de cada função cognitiva calculada. */
    let serieRadarFuncoes = $derived<SerieRadar[]>(
        relatorio
            ? [
                  {
                      id: 'funcoes',
                      rotulo: 'Funções cognitivas',
                      pontos: relatorio.funcoes.map((funcao) => ({
                          eixo: funcao.codigo,
                          valor: funcao.percentual,
                          max: 100,
                          detalhe: {
                              Função: funcao.nome,
                              Acerto: `${funcao.percentual}%`,
                              Questões: funcao.questoes,
                          },
                      })),
                  },
              ]
            : [],
    );
    let temRadarFuncoes = $derived((relatorio?.funcoes.length ?? 0) >= 3);

    /** Séries do gráfico de linhas (ECharts), já no formato de `LineChart`. */
    let seriesEvolucao = $derived<SerieLinha[]>(
        evolucao.series
            .filter((serie) => serie.pontos.length > 0)
            .map((serie) => ({
                id: serie.id,
                rotulo: serie.nome,
                pontos: serie.pontos.map((ponto) => ({
                    data: ponto.data,
                    valor: ponto.percentual,
                    nota: `${ponto.questoes} questão(ões)`,
                })),
            })),
    );

    async function carregarUsuarios(): Promise<void> {
        carregandoUsuarios = true;
        const resposta = await operationApi<{ usuarios: Usuario[] }>(
            config.apiUrl, config.sesskey, 'neuro_usuarios');
        carregandoUsuarios = false;
        if (!resposta.ok) {
            erro = resposta.error;
            return;
        }
        usuarios = resposta.usuarios ?? [];
    }

    async function carregar(): Promise<void> {
        erro = '';
        avisoParecer = '';
        erroParecer = '';
        relatorio = null;
        if (!usuarioId) {
            return;
        }
        carregando = true;
        const resposta = await operationApi<{ relatorio: Relatorio }>(
            config.apiUrl, config.sesskey, 'neuro_relatorio', { userid: usuarioId });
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

    /** Confirmação antes de gravar (§9) — sem senha. */
    function pedirParecer(evento: SubmitEvent): void {
        evento.preventDefault();
        erroParecer = '';
        avisoParecer = '';
        if (!textoParecer.trim()) {
            erroParecer = 'Escreva o parecer antes de salvar.';
            return;
        }
        confirmandoParecer = true;
    }

    async function salvarParecer(): Promise<void> {
        confirmandoParecer = false;
        salvandoParecer = true;
        const resposta = await operationApi<{ id: number }>(
            config.apiUrl, config.sesskey, 'neuro_parecer_salvar', {
                userid: usuarioId,
                parecer: textoParecer.trim(),
                data: Math.floor(new Date(`${diaParecer}T00:00:00`).getTime() / 1000),
            });
        salvandoParecer = false;
        if (!resposta.ok) {
            erroParecer = resposta.error;
            return;
        }
        textoParecer = '';
        avisoParecer = 'Parecer registrado.';
        await carregar();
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
            <section class="sys-cartao" aria-labelledby="gs-neuro-desempenho">
                <div class="sys-cartao-corpo">
                    <h3 class="sys-cartao-titulo" id="gs-neuro-desempenho">
                        Desempenho por função cognitiva
                    </h3>
                    <p class="sys-muted gs-neuro-nota">
                        {relatorio.usuario.nome} ({relatorio.usuario.username}) · {relatorio.tentativas.length} tentativa(s)
                        · {totalQuestoes} questão(ões) classificada(s)
                    </p>
                    {#if relatorio.funcoes.length === 0}
                        <p class="sys-vazio">
                            Nenhuma questão das tentativas está relacionada a uma função cognitiva no Classificador.
                        </p>
                    {:else}
                        <ul class="gs-neuro-barras">
                            {#each relatorio.funcoes as funcao (funcao.id)}
                                <li>
                                    <span class="gs-neuro-rotulo" title={funcao.nome}>{funcao.codigo}</span>
                                    <span class="gs-neuro-trilho" aria-hidden="true">
                                        <span class="gs-neuro-preenchida"
                                            style:width={`${Math.round((funcao.percentual / maiorPercentual) * 100)}%`}></span>
                                    </span>
                                    <span class="gs-neuro-valor">{funcao.percentual}%</span>
                                    <span class="sys-muted gs-neuro-questoes">{funcao.questoes} questão(ões)</span>
                                </li>
                            {/each}
                        </ul>
                    {/if}
                </div>
            </section>

            <section class="sys-cartao" aria-labelledby="gs-neuro-evolucao-funcoes">
                <div class="sys-cartao-corpo">
                    <h3 class="sys-cartao-titulo" id="gs-neuro-evolucao-funcoes">
                        Acerto por função cognitiva ao longo do tempo
                    </h3>
                    <p class="sys-muted gs-neuro-nota">
                        Percentual de acerto de cada função cognitiva na data de término das
                        tentativas, dia a dia.
                    </p>
                    {#if !temEvolucaoFuncoes}
                        <p class="sys-vazio">
                            Nenhuma questão das tentativas está relacionada a uma função cognitiva no Classificador.
                        </p>
                    {:else}
                        <LineChart
                            series={seriesEvolucaoFuncoes}
                            ariaLabel="Evolução do acerto por função cognitiva, com um ponto por dia de término de tentativa"
                        />
                    {/if}
                </div>
            </section>

            {#if temRadarFuncoes}
                <section class="sys-cartao" aria-labelledby="gs-neuro-radar">
                    <div class="sys-cartao-corpo">
                        <h3 class="sys-cartao-titulo" id="gs-neuro-radar">
                            Funções cognitivas em teia de aranha
                        </h3>
                        <p class="sys-muted gs-neuro-nota">
                            Acerto acumulado de cada função cognitiva calculada nas tentativas do discente.
                        </p>
                        <RadarChart
                            series={serieRadarFuncoes}
                            ariaLabel="Acerto por função cognitiva do discente"
                        />
                    </div>
                </section>
            {/if}

            <section class="sys-cartao" aria-labelledby="gs-neuro-evolucao">
                <div class="sys-cartao-corpo">
                    <h3 class="sys-cartao-titulo" id="gs-neuro-evolucao">
                        Acerto por conteúdo curricular ao longo do tempo
                    </h3>
                    <p class="sys-muted gs-neuro-nota">
                        Percentual de acerto de cada conteúdo curricular na data de término das
                        tentativas, dia a dia.
                    </p>
                    {#if !temEvolucao}
                        <p class="sys-vazio">
                            Nenhuma questão das tentativas está relacionada a um conteúdo curricular no Classificador.
                        </p>
                    {:else}
                        <LineChart
                            series={seriesEvolucao}
                            ariaLabel="Evolução do acerto por conteúdo curricular, com um ponto por dia de término de tentativa"
                        />
                    {/if}
                </div>
            </section>

            <section class="sys-cartao" aria-labelledby="gs-neuro-serie">
                <div class="sys-cartao-corpo">
                    <h3 class="sys-cartao-titulo" id="gs-neuro-serie">Desempenho ao longo do tempo</h3>
                    {#if relatorio.serie.length === 0}
                        <p class="sys-vazio">Não há tentativas com questões classificadas para montar a série.</p>
                    {:else}
                        <div class="overflow-x-auto">
                            <table class="sys-tabela">
                                <thead>
                                    <tr><th>Data</th><th>Questionário</th><th>Área</th><th>Funções</th></tr>
                                </thead>
                                <tbody>
                                    {#each relatorio.serie as ponto (ponto.tentativa)}
                                        <tr>
                                            <td class="gs-neuro-agora">{dataCurta(ponto.time)}</td>
                                            <td>{ponto.quiz}</td>
                                            <td>{ponto.area || SEM_DATA}</td>
                                            <td>
                                                <ul class="gs-neuro-serie">
                                                    {#each ponto.funcoes as funcao (funcao.id)}
                                                        <li><strong>{funcao.codigo}</strong> {funcao.percentual}%</li>
                                                    {/each}
                                                </ul>
                                            </td>
                                        </tr>
                                    {/each}
                                </tbody>
                            </table>
                        </div>
                    {/if}
                </div>
            </section>

            <section class="sys-cartao" aria-labelledby="gs-neuro-tentativas">
                <div class="sys-cartao-corpo">
                    <h3 class="sys-cartao-titulo" id="gs-neuro-tentativas">Tentativas e questões</h3>
                    {#if relatorio.tentativas.length === 0}
                        <p class="sys-vazio">Nenhuma tentativa finalizada para este discente.</p>
                    {:else}
                        {#each relatorio.tentativas as tentativa (tentativa.id)}
                            <details class="gs-neuro-tentativa">
                                <summary>
                                    <span>{tentativa.quiz}</span>
                                    <span class="sys-muted gs-neuro-resumo">
                                        {tentativa.curso} · {dataCurta(tentativa.fim)}
                                        {#if tentativa.area} · {tentativa.area}{/if}
                                        {#if tentativa.nota !== null} · nota {tentativa.nota.toFixed(2)}{/if}
                                    </span>
                                </summary>
                                <p class="sys-muted gs-neuro-nota">
                                    Início {dataHora(tentativa.inicio)} · Fim {tentativa.fim ? dataHora(tentativa.fim) : SEM_DATA}
                                </p>
                                {#if tentativa.resultados.length === 0}
                                    <p class="sys-vazio">Nenhuma questão desta tentativa está classificada por função cognitiva.</p>
                                {:else}
                                    <div class="overflow-x-auto">
                                        <table class="sys-tabela">
                                            <thead>
                                                <tr><th>Questão</th><th>Funções</th><th>Acerto</th></tr>
                                            </thead>
                                            <tbody>
                                                {#each tentativa.resultados as resultado (resultado.questionid)}
                                                    <tr>
                                                        <td>{resultado.questionname}</td>
                                                        <td>{resultado.funcoes}</td>
                                                        <td>{resultado.percentual}%</td>
                                                    </tr>
                                                {/each}
                                            </tbody>
                                        </table>
                                    </div>
                                {/if}
                            </details>
                        {/each}
                    {/if}
                </div>
            </section>

            <section class="sys-cartao" aria-labelledby="gs-neuro-pareceres">
                <div class="sys-cartao-corpo">
                    <h3 class="sys-cartao-titulo" id="gs-neuro-pareceres">Pareceres</h3>
                    <p class="sys-muted gs-neuro-nota">
                        O parecer fica a cargo do usuário da sessão e entra na trilha de auditoria do plugin.
                    </p>

                    {#if podeGerir}
                        <form class="gs-campos" onsubmit={pedirParecer}>
                            <label class="gs-campo">
                                <span class="sys-label">Parecer</span>
                                <textarea class="sys-area-texto" rows="6" bind:value={textoParecer}
                                    placeholder="Descreva a leitura do relatório de neuroaprendizagem."></textarea>
                            </label>
                            <label class="gs-campo">
                                <span class="sys-label">Data do parecer</span>
                                <input type="date" class="sys-campo" bind:value={diaParecer} />
                            </label>
                            {#if erroParecer}
                                <Alerta tom="erro" papel="alert">{erroParecer}</Alerta>
                            {/if}
                            {#if avisoParecer}
                                <Alerta tom="sucesso" papel="status">{avisoParecer}</Alerta>
                            {/if}
                            <div class="gs-rodape">
                                <button type="submit" class="sys-botao sys-botao-primario" disabled={salvandoParecer}
                                    aria-busy={salvandoParecer}>
                                    {salvandoParecer ? 'Salvando…' : 'Salvar parecer'}
                                </button>
                            </div>
                        </form>
                    {/if}

                    {#if relatorio.pareceres.length === 0}
                        <p class="sys-vazio">Nenhum parecer registrado para este discente.</p>
                    {:else}
                        <ul class="gs-neuro-parecer-lista">
                            {#each relatorio.pareceres as parecer (parecer.id)}
                                <li class="sys-cartao">
                                    <div class="sys-cartao-corpo">
                                        <p class="gs-neuro-parecer-topo">
                                            <strong>{parecer.autor}</strong>
                                            <span class="sys-muted">{parecer.data ? dataCurta(parecer.data) : SEM_DATA}</span>
                                        </p>
                                        <p class="gs-neuro-parecer-texto">{parecer.parecer}</p>
                                    </div>
                                </li>
                            {/each}
                        </ul>
                    {/if}
                </div>
            </section>
        {/if}
{/snippet}

{#if naPagina}
    <!-- Seção do Relatório detalhado: o relatório abre no painel da página, sem
         drawer e sem camada (§1). -->
    <section class="gs-painel-relatorio" aria-labelledby="gs-neuro-titulo">
        <div class="sys-faixa-escura">
            <h2 id="gs-neuro-titulo">Relatório de neuroaprendizagem</h2>
            <p class="sys-muted">Desempenho por função cognitiva nas tentativas finalizadas dos questionários.</p>
        </div>
        <div class="gs-conteudo gs-relatorio">
            {@render corpo()}
        </div>
    </section>
{:else}
    <div class="sys-painel-fundo" onclick={fechar} aria-hidden="true"></div>
    <div class="sys-painel" role="dialog" aria-modal="true" aria-labelledby="gs-neuro-titulo" tabindex="-1" bind:this={painel}>
        <div class="sys-painel-cabecalho">
            <div class="sys-faixa-escura">
                <h2 id="gs-neuro-titulo">Relatório de neuroaprendizagem</h2>
                <p class="sys-muted">Desempenho por função cognitiva nas tentativas finalizadas dos questionários.</p>
            </div>
            <button type="button" class="sys-botao sys-botao-fantasma sys-botao-sm" onclick={fechar}>Fechar</button>
        </div>
        <div class="sys-painel-corpo gs-relatorio">
            {@render corpo()}
        </div>
    </div>
{/if}

<DialogoConfirmacao
    aberto={confirmandoParecer}
    titulo="Salvar parecer"
    mensagem={`Confirmar o parecer de "${relatorio?.usuario.nome ?? ''}"? A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={salvarParecer}
    aoCancelar={() => (confirmandoParecer = false)}
/>

<style>
    .gs-neuro-nota {
        margin: 0 0 0.6rem;
        font-size: 0.82rem;
    }

    .gs-neuro-barras {
        display: flex;
        flex-direction: column;
        gap: 0.45rem;
        list-style: none;
        margin: 0;
        padding: 0;
    }

    .gs-neuro-barras li {
        display: grid;
        grid-template-columns: minmax(5rem, 8rem) minmax(0, 1fr) auto auto;
        align-items: center;
        gap: 0.5rem;
        font-size: 0.8rem;
    }

    .gs-neuro-rotulo {
        font-weight: 650;
        color: var(--sys-texto);
    }

    .gs-neuro-trilho {
        height: 0.55rem;
        border-radius: 0.3rem;
        background: color-mix(in oklab, var(--sys-brand) 10%, transparent);
        overflow: hidden;
    }

    .gs-neuro-preenchida {
        display: block;
        height: 100%;
        border-radius: 0.3rem;
        background: var(--sys-brand);
    }

    .gs-neuro-valor {
        font-weight: 650;
        color: var(--sys-texto);
    }

    .gs-neuro-questoes {
        font-size: 0.72rem;
    }

    .gs-neuro-serie {
        display: flex;
        flex-wrap: wrap;
        gap: 0.35rem 0.75rem;
        list-style: none;
        margin: 0;
        padding: 0;
        font-size: 0.78rem;
    }

    .gs-neuro-agora {
        white-space: nowrap;
    }

    .gs-neuro-tentativa {
        border-top: 1px solid var(--color-base-300);
        padding: 0.6rem 0;
    }

    .gs-neuro-tentativa:first-of-type {
        border-top: 0;
    }

    .gs-neuro-tentativa summary {
        cursor: pointer;
        display: flex;
        flex-wrap: wrap;
        gap: 0.35rem 0.6rem;
        align-items: baseline;
        font-weight: 650;
        color: var(--sys-texto);
    }

    .gs-neuro-tentativa summary:focus-visible {
        outline: 2px solid var(--sys-acento);
        outline-offset: 2px;
    }

    .gs-neuro-resumo {
        font-weight: 400;
        font-size: 0.78rem;
    }

    .gs-neuro-parecer-lista {
        display: flex;
        flex-direction: column;
        gap: 0.5rem;
        list-style: none;
        margin: 1rem 0 0;
        padding: 0;
    }

    .gs-neuro-parecer-topo {
        display: flex;
        justify-content: space-between;
        gap: 0.5rem;
        margin: 0 0 0.35rem;
        font-size: 0.82rem;
    }

    .gs-neuro-parecer-texto {
        margin: 0;
        white-space: pre-wrap;
        font-size: 0.85rem;
    }

</style>
