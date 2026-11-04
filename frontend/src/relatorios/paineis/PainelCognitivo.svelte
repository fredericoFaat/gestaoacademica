<script lang="ts">
    /**
     * Painel cognitivo integrado — seção do Relatório detalhado (AGENTS.md §16).
     *
     * Três blocos, dois recortes:
     *
     * 1. desenvolvimento: o acerto por função cognitiva ao longo das tentativas,
     *    com tendência e contagem de respostas;
     * 2. exigências dos itens: o que cada questão mobiliza e a dificuldade (b)
     *    já calibrada pela TRI;
     * 3. condições contextuais: os fatos observados do diário e a metodologia
     *    da aula, comparados com as ocasiões em que não foram registrados.
     *
     * O painel não emite diagnóstico: cada indício sai com o N dos dois lados e
     * a ressalva de que é indício. Toda a regra de mínimos vem do serviço; a
     * tela só apresenta.
     */
    import { onMount } from 'svelte';
    import { operationApi } from '../../lib/api';
    import type { ConfigApp } from '../../lib/mount';
    import { baixarCsv } from '../../lib/csv';
    import { SEM_DATA, dataCurta, dataHora } from '../../lib/datas';
    import Alerta from '../../lib/ui/Alerta.svelte';
    import Botao from '../../lib/ui/Botao.svelte';
    import Kpi from './Kpi.svelte';
    import Selo from '../../lib/ui/Selo.svelte';
    import EChart from '../../lib/graficos/EChart.svelte';
    import { comAlfa, paletaSeries, tema } from '../../lib/graficos/tema';
    import type { EChartsOption } from 'echarts';

    /** Estudante do seletor. */
    type Estudante = { id: number; nome: string; username: string };
    /** Recorte de acerto (com marcador, sem marcador ou por marcador). */
    type Bucket = { respostas: number; ocasioes: number; percentual: number | null };
    /** Comparação da função em um marcador contextual. */
    type Comparacao = { chave: string; rotulo: string; tipo: string; com: number | null;
        sem: number | null; ncom: number; nsem: number; delta: number | null;
        /** Erro-padrão da diferença, em pontos percentuais. */
        erropadrao: number | null;
        /** ±1,96 EP: a diferença abaixo disto cabe no ruído da amostra. */
        banda: number | null;
        significativo: boolean; valido: boolean };
    /** Resíduo médio da função (acerto observado − esperado pelo Rasch). */
    type ResiduoFuncao = { media: number | null; n: number; erropadrao: number | null };
    /** Covariável contextual do modelo (logits e efeito em p.p.). */
    type Covariavel = { chave: string; rotulo: string; tipo: string; beta: number;
        efeitopp: number; erropadrao: number | null; banda: number | null;
        significativo: boolean; ridge: number; ocasioes: number };
    /** Modelo com o contexto dentro: θ ajustado e deslocamentos. */
    type Modelo = { nome: string; identificavel: boolean; ciclos: number; convergiu: boolean;
        ocasioes: number; ocasioescomtheta: number; respostas: number; referencia: number;
        /** Nível do aluno (τ) e tendência da série (γ). */
        nivel: number; tendencia: number;
        /** Ridge escolhido por validação cruzada sobre as ocasiões. */
        validacao: { ridge: number; dobras: number; candidatos: number[];
            perdas: Record<string, number>; perda: number | null;
            noborda: boolean; motivo: string };
        marcadores: Covariavel[] };
    /** Ponto da série da função (uma tentativa). */
    type Ponto = { tentativa: number; quiz: string; curso: string; time: number;
        percentual: number | null; respostas: number; theta: number | null;
        comcontexto: boolean; marcadores: string[];
        /** Resíduo médio da função na ocasião (p.p.) e o EP dele. */
        residuo: number | null; residuoep: number | null;
        /** θ com o deslocamento contextual (modelo) e o deslocamento em logits. */
        thetaajustado: number | null; efeito: number | null };
    /** Tendência do percentual por tentativa. */
    type Tendencia = { delta: number | null; inclinacao: number | null; pontos: number; valido: boolean };
    /** Uma das funções do catálogo, com ou sem medida. */
    type Funcao = { id: number; nome: string; sigla: string; respostas: number; ocasioes: number;
        percentual: number | null; ultima: { percentual: number | null; time: number } | null;
        tendencia: Tendencia; semmarcador: Bucket; commarcador: Bucket;
        indicio: 'persistente' | 'situacional' | 'sem-dados' | 'sem-indicio';
        serie: Ponto[]; marcadores: Comparacao[];
        /** Resíduo por marcador e o resíduo geral da função. */
        residuos: Comparacao[]; residuo: ResiduoFuncao };
    /** Questão respondida pelo estudante, com as funções e a dificuldade calibrada. */
    type Item = { questionid: number; nome: string; b: number | null; respostas: number;
        ocasioes: number; percentual: number | null;
        funcoes: { id: number; nome: string; sigla: string }[] };
    /** Marcador contextual agregado (fato observado ou metodologia). */
    type Marcador = { chave: string; tipo: string; rotulo: string; ocasioes: number;
        funcoes: { id: number; nome: string; sigla: string; com: number | null; sem: number | null;
            ncom: number; nsem: number; delta: number | null; erropadrao: number | null;
            banda: number | null; significativo: boolean; valido: boolean }[] };
    /** Indício pronto para investigação. */
    type Indicio = { tipo: 'persistente' | 'situacional'; funcaoid: number; nome: string; sigla: string;
        marcador: string; com: number | null; sem: number | null; ncom: number; nsem: number;
        delta: number | null; erropadrao: number | null; referencia: number | null;
        /** Efeito residual da mesma condição (controle de item e θ). */
        residual: Comparacao | null;
        /** Resíduo geral da função (indício persistente). */
        residuofuncao: ResiduoFuncao | null };
    /** Resumo do topo. */
    type Resumo = { tentativas: number; tentativascomcontexto: number; tentativassemcontexto: number;
        respostas: number; percentual: number | null; funcoes: number; funcoesmedidas: number;
        itens: number; itenscalibrados: number; indicios: number; janela: number;
        minrespostas: number; minfuncao: number; minocasioes: number; limiar: number };
    /** Payload da ação `cognitivo_painel`. */
    type Painel = { usuario: { id: number; nome: string; username: string }; resumo: Resumo;
        funcoes: Funcao[]; itens: Item[];
        contexto: { janela: number; marcadores: Marcador[] }; indicios: Indicio[];
        /** Modelo com o contexto dentro (θ ajustado + β por marcador). */
        modelo: Modelo;
        residuos: { janela: number; minrespostas: number; ocasioescomcontexto: number } };

    let {
        config,
        aoInvestigar,
        userid: useridProp = 0,
        embutido = false,
    }: {
        config: ConfigApp;
        /**
         * Abre o drill-down de evidências da função no Relatório de
         * neuroaprendizagem (a página troca de seção e leva o estudante e a
         * função). Sem o callback, o botão não aparece.
         */
        aoInvestigar?: (funcaoid: number, userid: number) => void;
        /**
         * Estudante vindo do seletor da seção que embute o painel (Diagnóstico
         * discente). Com ele o painel não carrega a lista nem mostra o seletor
         * próprio: o estudante é o mesmo da seção, que já tem o seu.
         */
        userid?: number;
        /** Embutido no Diagnóstico discente: sem a faixa e o seletor próprios. */
        embutido?: boolean;
    } = $props();

    let usuarios = $state<Estudante[]>([]);
    let userid = $state(0);
    let carregandoUsuarios = $state(true);
    let carregando = $state(false);
    let erro = $state('');
    let painel = $state<Painel | null>(null);
    let funcaoSelecionadaId = $state(0);

    /** Função cuja série está no gráfico. */
    const funcaoSelecionada = $derived(
        painel?.funcoes.find((funcao) => funcao.id === funcaoSelecionadaId) ?? null,
    );

    /** Título do estudante escolhido (o seletor manda no cabeçalho do bloco). */
    const estudante = $derived(usuarios.find((usuario) => usuario.id === userid) ?? null);

    /** Número com uma casa e vírgula, ou o marcador de ausência. */
    function formatar(valor: number | null | undefined): string {
        if (valor === null || valor === undefined) {
            return SEM_DATA;
        }
        return Number.isInteger(valor) ? String(valor) : valor.toFixed(1).replace('.', ',');
    }

    /** Percentual com o sufixo; a ausência de denominador é o `SEM_DATA`. */
    function pct(valor: number | null | undefined): string {
        return valor === null || valor === undefined ? SEM_DATA : `${formatar(valor)}%`;
    }

    /** Delta em pontos percentuais, com o sinal. */
    function delta(valor: number | null | undefined): string {
        if (valor === null || valor === undefined) {
            return SEM_DATA;
        }
        return `${valor > 0 ? '+' : ''}${formatar(valor)} p.p.`;
    }

    /** Valor em pontos percentuais (erro-padrão e banda da diferença). */
    function pontos(valor: number | null | undefined): string {
        return valor === null || valor === undefined ? SEM_DATA : `${formatar(valor)} p.p.`;
    }

    /** Dificuldade (b) com duas casas. */
    function dificuldade(valor: number | null | undefined): string {
        return valor === null || valor === undefined ? SEM_DATA : valor.toFixed(2).replace('.', ',');
    }

    /** Rótulo e tom do selo do indício. */
    function seloIndicio(indicio: Funcao['indicio']): { texto: string; tom: 'neutro' | 'aviso' | 'erro' | 'sucesso' } {
        switch (indicio) {
            case 'persistente':
                return { texto: 'Indício persistente', tom: 'erro' };
            case 'situacional':
                return { texto: 'Indício contextual', tom: 'aviso' };
            case 'sem-dados':
                return { texto: 'Sem dados', tom: 'neutro' };
            default:
                return { texto: 'Sem indício', tom: 'sucesso' };
        }
    }

    /**
     * Tooltip do eixo: percentual da função, θ ajustado e o contexto da ocasião.
     *
     * As duas séries vivem em eixos diferentes (percentual × logits), então o
     * sufixo "%" não pode ser fixo: cada linha é formatada pelo que ela é.
     */
    function formatarTooltip(parametros: unknown): string {
        const lista = (Array.isArray(parametros) ? parametros : [parametros]) as {
            marker?: string;
            seriesName?: string;
            value?: unknown;
            dataIndex?: unknown;
        }[];
        const indice = Number(lista[0]?.dataIndex ?? -1);
        const ponto = funcaoSelecionada?.serie[indice];
        if (!ponto) {
            return '';
        }
        const linhas = lista
            .map((item) => {
                const valor = Number(item.value);
                if (!Number.isFinite(valor)) {
                    return '';
                }
                const rotulo = item.seriesName === 'θ ajustado'
                    ? formatar(valor)
                    : `${formatar(valor)}%`;
                return `<li>${item.marker ?? ''}${item.seriesName ?? ''}: <strong>${rotulo}</strong></li>`;
            })
            .filter(Boolean)
            .join('');
        const contexto = ponto.marcadores.length
            ? ponto.marcadores.join(' · ')
            : (ponto.comcontexto ? 'Sem marcador' : 'Sem registro no dia');
        const efeito = ponto.efeito === null ? '' : `<br>Efeito contextual: ${delta(ponto.efeito)} logits`;
        const residuo = ponto.residuo === null ? '' : `<br>Resíduo da função: ${delta(ponto.residuo)}`;
        return `<div class="gc-tooltip"><strong>${ponto.quiz} · ${dataCurta(ponto.time)}</strong>`
            + `<ul>${linhas}</ul><span class="gc-tooltip-nota">${contexto}${efeito}${residuo}</span></div>`;
    }

    /**
     * Opção do gráfico da função: acerto por tentativa, na ordem das tentativas.
     *
     * A linha é o percentual ponderado da função naquela tentativa; o ponto com
     * contexto registrado é o único que entra nas comparações do bloco 3.
     */
    let opcaoSerie = $derived.by((): EChartsOption => {
        const funcao = funcaoSelecionada;
        if (!funcao || funcao.serie.length === 0) {
            return {};
        }
        const t = tema();
        return {
            animation: false,
            grid: { left: 8, right: 20, top: 28, bottom: 8, containLabel: true },
            tooltip: { trigger: 'axis', confine: true, formatter: formatarTooltip },
            xAxis: {
                type: 'category',
                data: funcao.serie.map((ponto) => dataCurta(ponto.time)),
                axisLabel: { color: t.muted },
                axisLine: { lineStyle: { color: t.borda } },
            },
            yAxis: [
                {
                    type: 'value',
                    min: 0,
                    max: 100,
                    axisLabel: { color: t.muted, formatter: '{value}%' },
                    splitLine: { lineStyle: { color: t.grade } },
                },
                {
                    // θ ajustado (logits): eixo próprio, senão a escala de 0–100
                    // achata a série e ela some do gráfico.
                    type: 'value',
                    scale: true,
                    position: 'right',
                    axisLabel: { color: t.muted },
                    splitLine: { show: false },
                },
            ],
            series: [{
                type: 'line',
                name: funcao.sigla || funcao.nome,
                // Três leituras por ponto: efeito contextual negativo (vermelho cheio),
                // ocasião **sem diário registrado** (círculo vazado — não há contexto
                // para comparar) e o ponto normal (azul do tema).
                data: funcao.serie.map((ponto) => {
                    if (ponto.efeito !== null && ponto.efeito < 0) {
                        return {
                            value: ponto.percentual,
                            symbolSize: 10,
                            itemStyle: {
                                color: paletaSeries()[3],
                                borderColor: t.superficie,
                                borderWidth: 2,
                            },
                        };
                    }
                    if (!ponto.comcontexto) {
                        return {
                            value: ponto.percentual,
                            symbol: 'emptyCircle',
                            symbolSize: 9,
                            itemStyle: {
                                color: t.superficie,
                                borderColor: t.muted,
                                borderWidth: 2,
                            },
                        };
                    }
                    return { value: ponto.percentual, symbolSize: 7, itemStyle: { color: t.brand } };
                }),
                symbolSize: 7,
                lineStyle: { color: t.brand, width: 2 },
                itemStyle: { color: t.brand },
                areaStyle: { color: comAlfa(t.brand, 0.1) },
            },
            // θ ajustado pelo contexto, no eixo da direita (logits). O tracejado
            // distingue da medida bruta, que é a série principal.
            ...(funcao.serie.some((ponto) => ponto.thetaajustado !== null)
                ? [{
                    type: 'line' as const,
                    name: 'θ ajustado',
                    yAxisIndex: 1,
                    symbol: 'diamond',
                    symbolSize: 6,
                    connectNulls: false,
                    lineStyle: { color: paletaSeries()[1], width: 1.5, type: 'dashed' as const },
                    itemStyle: { color: paletaSeries()[1] },
                    data: funcao.serie.map((ponto) => ponto.thetaajustado),
                }]
                : []),
            ],
        };
    });

    /** Carrega o seletor de estudantes (mesma lista do Diagnóstico discente). */
    async function carregar(): Promise<void> {
        carregandoUsuarios = true;
        erro = '';
        const resposta = await operationApi<{ usuarios: Estudante[] }>(
            config.apiUrl, config.sesskey, 'cognitivo_usuarios');
        carregandoUsuarios = false;
        if (!resposta.ok) {
            erro = resposta.error;
            return;
        }
        usuarios = resposta.usuarios;
    }

    /** Carrega o painel do estudante escolhido. */
    async function carregarPainel(): Promise<void> {
        if (userid <= 0) {
            painel = null;
            return;
        }
        carregando = true;
        erro = '';
        const resposta = await operationApi<{ painel: Painel }>(
            config.apiUrl, config.sesskey, 'cognitivo_painel', { userid });
        carregando = false;
        if (!resposta.ok) {
            erro = resposta.error;
            painel = null;
            return;
        }
        painel = resposta.painel;
        // Abre no primeiro conjunto com medida — as funções sem item respondido
        // continuam na tabela, mas não fazem um gráfico vazio.
        const comMedida = painel.funcoes.find((funcao) => funcao.serie.length > 0);
        funcaoSelecionadaId = comMedida?.id ?? painel.funcoes[0]?.id ?? 0;
    }

    /** Troca de estudante: limpa o painel anterior e recarrega. */
    function trocarEstudante(): void {
        painel = null;
        funcaoSelecionadaId = 0;
        void carregarPainel();
    }

    /** CSV do quadro de funções (relatório, não cadastro: §16). */
    function exportarCsv(): void {
        if (!painel) {
            return;
        }
        const linhas: string[][] = [
            ['Função cognitiva', 'Sigla', 'Respostas', 'Ocasiões', 'Acerto (%)',
                'Tendência (p.p.)', 'Sem marcador (%)', 'Sem marcador (N)',
                'Com marcador (%)', 'Com marcador (N)', 'Indício'],
        ];
        for (const funcao of painel.funcoes) {
            linhas.push([
                funcao.nome,
                funcao.sigla,
                String(funcao.respostas),
                String(funcao.ocasioes),
                formatar(funcao.percentual),
                formatar(funcao.tendencia.delta),
                formatar(funcao.semmarcador.percentual),
                String(funcao.semmarcador.respostas),
                formatar(funcao.commarcador.percentual),
                String(funcao.commarcador.respostas),
                seloIndicio(funcao.indicio).texto,
            ]);
        }
        baixarCsv(`painel-cognitivo-${painel.usuario.id}.csv`, linhas);
    }

    onMount(() => {
        // Embutido, a lista de estudantes é a da seção (o Diagnóstico já carrega).
        if (!embutido) {
            void carregar();
        }
    });

    // Embutido no Diagnóstico discente: trocar o estudante na seção troca o painel
    // junto (não há seletor próprio para disparar a carga).
    $effect(() => {
        if (useridProp <= 0 || useridProp === userid) {
            return;
        }
        userid = useridProp;
        painel = null;
        funcaoSelecionadaId = 0;
        void carregarPainel();
    });
</script>

<section class="gs-painel-relatorio gs-cognitivo" aria-label="Perfil cognitivo">
    {#if embutido}
        <div>
            <h3 id="gs-cognitivo-titulo">Perfil cognitivo</h3>
            <p class="sys-muted">
                Desenvolvimento da função cognitiva e mobilização momentânea do mesmo estudante,
                com as condições da aula lado a lado. São indícios com contagem de respostas —
                não é diagnóstico.
            </p>
        </div>
    {:else}
        <div class="sys-faixa-escura">
            <h2 id="gs-cognitivo-titulo">Painel cognitivo</h2>
            <p class="sys-muted">
                Desenvolvimento da função cognitiva e mobilização momentânea, com o desempenho nas
                avaliações e as condições da aula lado a lado. O painel apresenta indícios com
                contagem de respostas — não emite diagnóstico.
            </p>
        </div>
    {/if}

    <div class="gs-conteudo">
        <div class="gs-barra">
            {#if !embutido}
                <label class="gs-filtro">
                    <span>Discente</span>
                    <select class="sys-selecao sys-selecao-sm" bind:value={userid}
                        onchange={trocarEstudante} disabled={carregandoUsuarios}>
                        <option value={0}>Selecione o discente</option>
                        {#each usuarios as usuario (usuario.id)}
                            <option value={usuario.id}>{usuario.nome}</option>
                        {/each}
                    </select>
                </label>
            {/if}
            <Botao variante="contorno" tamanho="sm" onclick={exportarCsv} disabled={!painel}>
                Exportar CSV
            </Botao>
        </div>

        {#if erro}
            <Alerta tom="erro" papel="alert">{erro}</Alerta>
        {/if}

        {#if usuarios.length === 0 && !carregandoUsuarios}
            <Alerta tom="info" papel="status">
                Nenhum estudante está em subturma, então não há painel a montar.
            </Alerta>
        {/if}

        {#if carregando}
            <p class="sys-muted" role="status" aria-busy="true">Carregando o painel…</p>
        {/if}

        {#if !painel && !carregando && userid === 0}
            <p class="sys-vazio">
                Escolha o discente para ver as duas camadas: o desenvolvimento das funções ao
                longo das tentativas e o efeito das condições registradas em cada aula.
            </p>
        {/if}

        {#if painel}
            <section class="gs-kpis" aria-label="Resumo do painel">
                <Kpi rotulo="Tentativas" nota={`${painel.resumo.tentativascomcontexto} com contexto registrado`}>
                    {painel.resumo.tentativas}</Kpi>
                <Kpi rotulo="Acerto ponderado" nota={`${painel.resumo.respostas} respostas de item`}>
                    {pct(painel.resumo.percentual)}</Kpi>
                <Kpi rotulo="Funções medidas" nota="Funções do catálogo com item respondido">
                    {painel.resumo.funcoesmedidas}/{painel.resumo.funcoes}</Kpi>
                <Kpi rotulo="Itens calibrados" nota="Com dificuldade (b) na TRI">
                    {painel.resumo.itenscalibrados}/{painel.resumo.itens}</Kpi>
            </section>

            <Alerta tom="info" papel="status">
                A comparação contextual só usa tentativas com diário de instrução no dia (ou no dia
                anterior, janela de {painel.resumo.janela} dia). Tentativa sem registro fica fora
                dos dois lados: ausência de registro não é ausência da condição.
            </Alerta>

            <!-- 1. Desenvolvimento cognitivo: o que persiste entre tentativas. -->
            <section class="gs-bloco" aria-labelledby="gs-cognitivo-desenvolvimento">
                <h4 id="gs-cognitivo-desenvolvimento">Desenvolvimento cognitivo</h4>
                <p class="sys-muted">
                    Acerto ponderado pela nota máxima de cada item, por função do catálogo.
                    A tendência é o delta entre a primeira e a última tentativa com a função.
                </p>

                <div class="gs-relatorio-tabela">
                    <table class="sys-tabela">
                        <thead>
                            <tr>
                                <th scope="col">Função</th>
                                <th scope="col" class="gs-numero">Respostas</th>
                                <th scope="col" class="gs-numero">Acerto</th>
                                <th scope="col" class="gs-numero">Tendência</th>
                                <th scope="col">Indício</th>
                                <th scope="col">Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            {#each painel.funcoes as funcao (funcao.id)}
                                <tr>
                                    <td>
                                        {#if funcao.sigla}
                                            <strong>{funcao.sigla}</strong> · {funcao.nome}
                                        {:else}
                                            {funcao.nome}
                                        {/if}
                                    </td>
                                    <td class="gs-numero">{funcao.respostas}</td>
                                    <td class="gs-numero">{pct(funcao.percentual)}</td>
                                    <td class="gs-numero">
                                        {delta(funcao.tendencia.delta)}
                                        {#if funcao.tendencia.pontos > 0}
                                            <span class="sys-muted">({funcao.tendencia.pontos})</span>
                                        {/if}
                                    </td>
                                    <td>
                                        <Selo tom={seloIndicio(funcao.indicio).tom}
                                            tamanho="sm">{seloIndicio(funcao.indicio).texto}</Selo>
                                    </td>
                                    <td>
                                        <div class="gs-cognitivo-acoes">
                                            <button type="button"
                                                class="sys-botao sys-botao-contorno sys-botao-xs"
                                                aria-pressed={funcaoSelecionadaId === funcao.id}
                                                disabled={funcao.serie.length === 0}
                                                onclick={() => (funcaoSelecionadaId = funcao.id)}>
                                                Ver
                                            </button>
                                            {#if aoInvestigar && userid > 0 && funcao.respostas > 0}
                                                <button type="button"
                                                    class="sys-botao sys-botao-contorno sys-botao-xs"
                                                    onclick={() => aoInvestigar?.(funcao.id, userid)}>
                                                    Evidências
                                                </button>
                                            {/if}
                                        </div>
                                    </td>
                                </tr>
                            {/each}
                        </tbody>
                    </table>
                </div>

                {#if funcaoSelecionada && funcaoSelecionada.serie.length > 0}
                    <h4 class="gs-passo-subtitulo">
                        {funcaoSelecionada.sigla || funcaoSelecionada.nome} por tentativa
                    </h4>
                    <div class="gs-cognitivo-grafico">
                        <EChart option={opcaoSerie} altura="14rem"
                            ariaLabel={`Acerto da função ${funcaoSelecionada.nome} em cada tentativa do discente.`} />
                    </div>
                    <p class="sys-muted gs-grafico-nota">
                        Inclinação estimada: {delta(funcaoSelecionada.tendencia.inclinacao)} por
                        tentativa{funcaoSelecionada.tendencia.valido ? '' : ' (amostra curta: leia como indício)'}.
                        Ponto <strong>em vermelho</strong>: ocasião com efeito contextual negativo
                        (Σβ &lt; 0) — a condição da aula deslocou o desempenho para baixo.
                        Ponto <strong>vazado</strong>: ocasião sem diário de instrução no dia (ou no
                        anterior), então sem contexto para comparar — ausência de registro não é
                        ausência de condição.
                        Linha <strong>tracejada (eixo da direita)</strong>: θ ajustado pelo contexto,
                        em logits — a camada estável estimada pelo modelo, sem o efeito da condição
                        daquela aula.
                    </p>

                    <div class="gs-relatorio-tabela">
                        <table class="sys-tabela">
                            <thead>
                                <tr>
                                    <th scope="col">Tentativa</th>
                                    <th scope="col">Questionário</th>
                                    <th scope="col" class="gs-numero">Acerto</th>
                                    <th scope="col" class="gs-numero">Itens</th>
                                    <th scope="col" class="gs-numero">θ</th>
                                    <th scope="col" class="gs-numero">θ ajustado</th>
                                    <th scope="col" class="gs-numero">Resíduo da função</th>
                                    <th scope="col">Contexto da aula</th>
                                </tr>
                            </thead>
                            <tbody>
                                {#each funcaoSelecionada.serie as ponto (ponto.tentativa)}
                                    <tr>
                                        <td>{dataHora(ponto.time)}</td>
                                        <td>{ponto.quiz}</td>
                                        <td class="gs-numero">{pct(ponto.percentual)}</td>
                                        <td class="gs-numero">{ponto.respostas}</td>
                                        <td class="gs-numero">{formatar(ponto.theta)}</td>
                                        <td class="gs-numero">
                                            {formatar(ponto.thetaajustado)}
                                            {#if ponto.efeito !== null}
                                                <span class="sys-muted gs-cognitivo-nota">
                                                    ({delta(ponto.efeito)} logits)
                                                </span>
                                            {/if}
                                        </td>
                                        <td class="gs-numero">
                                            {delta(ponto.residuo)}
                                            {#if ponto.residuoep !== null}
                                                <span class="sys-muted gs-cognitivo-nota">
                                                    ±{formatar(ponto.residuoep)} p.p.
                                                </span>
                                            {/if}
                                        </td>
                                        <td>
                                            {#if ponto.marcadores.length}
                                                {ponto.marcadores.join(' · ')}
                                            {:else if ponto.comcontexto}
                                                Sem marcador registrado
                                            {:else}
                                                <span class="sys-muted">Sem registro no dia</span>
                                            {/if}
                                        </td>
                                    </tr>
                                {/each}
                            </tbody>
                        </table>
                    </div>
                {/if}
            </section>

            <!-- 2. Exigências dos itens: o que a questão mobiliza e o quanto ela cobra. -->
            <section class="gs-bloco" aria-labelledby="gs-cognitivo-itens">
                <h4 id="gs-cognitivo-itens">Exigências dos itens</h4>
                <p class="sys-muted">
                    Cada questão respondida pelo discente, com as funções cognitivas que mobiliza
                    e a dificuldade calibrada (b) no conjunto do questionário ou global.
                </p>
                {#if painel.itens.length === 0}
                    <p class="sys-vazio">O discente ainda não tem questão respondida com pontuação.</p>
                {:else}
                    <div class="gs-relatorio-tabela">
                        <table class="sys-tabela">
                            <thead>
                                <tr>
                                    <th scope="col">Questão</th>
                                    <th scope="col">Funções cognitivas</th>
                                    <th scope="col" class="gs-numero">Dificuldade (b)</th>
                                    <th scope="col" class="gs-numero">Acerto do discente</th>
                                    <th scope="col" class="gs-numero">Respostas na TRI</th>
                                </tr>
                            </thead>
                            <tbody>
                                {#each painel.itens as item (item.questionid)}
                                    <tr>
                                        <td>{item.nome}</td>
                                        <td>
                                            {#if item.funcoes.length}
                                                {item.funcoes.map((funcao) => funcao.sigla || funcao.nome).join(' · ')}
                                            {:else}
                                                <span class="sys-muted">{SEM_DATA}</span>
                                            {/if}
                                        </td>
                                        <td class="gs-numero">{dificuldade(item.b)}</td>
                                        <td class="gs-numero">{pct(item.percentual)}</td>
                                        <td class="gs-numero">{item.respostas}</td>
                                    </tr>
                                {/each}
                            </tbody>
                        </table>
                    </div>
                {/if}
            </section>

            <!-- 3. Condições contextuais: fatos observados e metodologia da aula. -->
            <section class="gs-bloco" aria-labelledby="gs-cognitivo-contexto">
                <h4 id="gs-cognitivo-contexto">Condições contextuais</h4>
                <p class="sys-muted">
                    Fatos observados e metodologias registrados no diário de instrução das aulas
                    em que o discente respondeu. A diferença é "sem o marcador" menos "com o
                    marcador": positiva significa pior desempenho quando ele aparece.
                </p>
                {#if painel.contexto.marcadores.length === 0}
                    <p class="sys-vazio">
                        Nenhum marcador contextual nas tentativas do discente. O diário de instrução
                        é a origem dos fatos observados e da metodologia.
                    </p>
                {:else}
                    <div class="gs-relatorio-tabela">
                        <table class="sys-tabela">
                            <thead>
                                <tr>
                                    <th scope="col">Marcador</th>
                                    <th scope="col">Origem</th>
                                    <th scope="col" class="gs-numero">Ocasiões</th>
                                </tr>
                            </thead>
                            <tbody>
                                {#each painel.contexto.marcadores as marcador (marcador.chave)}
                                    <tr>
                                        <td>{marcador.rotulo}</td>
                                        <td>
                                            {marcador.tipo === 'metodologia' ? 'Metodologia didática' : 'Fato observado'}
                                        </td>
                                        <td class="gs-numero">{marcador.ocasioes}</td>
                                    </tr>
                                {/each}
                            </tbody>
                        </table>
                    </div>

                    <h4 class="gs-passo-subtitulo">Ns e erro-padrão por comparação</h4>
                    <p class="sys-muted">
                        Cada linha é uma função comparada em um marcador. O erro-padrão é o da
                        diferença entre as duas proporções: a diferença só passa do ruído quando
                        fica fora da banda de 95% (±1,96 EP). O indício contextual exige as duas
                        condições — diferença acima do limiar **e** acima da banda.
                    </p>
                    <div class="gs-relatorio-tabela">
                        <table class="sys-tabela">
                            <thead>
                                <tr>
                                    <th scope="col">Função</th>
                                    <th scope="col">Marcador</th>
                                    <th scope="col" class="gs-numero">Com</th>
                                    <th scope="col" class="gs-numero">N</th>
                                    <th scope="col" class="gs-numero">Sem</th>
                                    <th scope="col" class="gs-numero">N</th>
                                    <th scope="col" class="gs-numero">Diferença</th>
                                    <th scope="col" class="gs-numero">Erro-padrão</th>
                                    <th scope="col" class="gs-numero">Banda (±)</th>
                                    <th scope="col">Leitura</th>
                                </tr>
                            </thead>
                            <tbody>
                                {#each painel.contexto.marcadores as marcador (marcador.chave)}
                                    {#each marcador.funcoes as comparacao (comparacao.id)}
                                        <tr>
                                            <td>{comparacao.sigla || comparacao.nome}</td>
                                            <td>{marcador.rotulo}</td>
                                            <td class="gs-numero">{pct(comparacao.com)}</td>
                                            <td class="gs-numero">{comparacao.ncom}</td>
                                            <td class="gs-numero">{pct(comparacao.sem)}</td>
                                            <td class="gs-numero">{comparacao.nsem}</td>
                                            <td class="gs-numero">{delta(comparacao.delta)}</td>
                                            <td class="gs-numero">{pontos(comparacao.erropadrao)}</td>
                                            <td class="gs-numero">{pontos(comparacao.banda)}</td>
                                            <td>
                                                {#if !comparacao.valido}
                                                    <Selo tom="neutro" tamanho="sm">
                                                        Amostra insuficiente
                                                    </Selo>
                                                {:else if comparacao.significativo}
                                                    <Selo tom="aviso" tamanho="sm">
                                                        Diferença acima do ruído
                                                    </Selo>
                                                {:else}
                                                    <Selo tom="neutro" tamanho="sm">
                                                        Cabe no ruído
                                                    </Selo>
                                                {/if}
                                            </td>
                                        </tr>
                                    {/each}
                                {/each}
                            </tbody>
                        </table>
                    </div>

                    <h4 class="gs-passo-subtitulo">θ ajustado pelo contexto (covariável no modelo)</h4>
                    <p class="sys-muted">
                        O modelo mantém o Rasch e acrescenta dois termos: a tendência do aluno ao
                        longo da série (γ·t) e o deslocamento de cada marcador presente na
                        ocasião (Σβ). O <strong>θ ajustado</strong> é τ + γ·t — o que o aluno
                        rende naquela altura sem o efeito da condição da aula — e o
                        <strong>efeito</strong> é o deslocamento daquela aula. O θ ajustado é uma
                        estimativa do modelo (escala dos logits com o b como offset): compare-o
                        com ele mesmo ao longo do tempo, não com o θ da TRI.
                    </p>
                    {#if !painel.modelo.identificavel}
                        <Alerta tom="aviso" papel="status">
                            Sem variação na composição dos marcadores entre as
                            {painel.modelo.ocasioes} ocasião(ões): o efeito de cada marcador fica
                            confundido com o θ da tentativa e não é identificável. Mantenha a
                            leitura pelas comparações de resíduo e de acerto.
                        </Alerta>
                    {:else if !painel.modelo.convergiu}
                        <Alerta tom="aviso" papel="status">
                            O modelo não estimou o θ de ocasião suficiente
                            ({painel.modelo.ocasioescomtheta} de {painel.modelo.ocasioes}):
                            tentativa com acerto total ou nulo não identifica habilidade. Leia o
                            efeito pelos resíduos e pelas comparações de acerto.
                        </Alerta>
                    {:else}
                        <p class="sys-muted">
                            {painel.modelo.ciclos} ciclo(s)
                            {painel.modelo.convergiu ? ', convergiu' : ', sem convergência'} ·
                            nível τ {formatar(painel.modelo.nivel)} · tendência
                            {formatar(painel.modelo.tendencia)} por série ·
                            {painel.modelo.respostas} resposta(s) no ajuste.
                        </p>
                        <p class="sys-muted">
                            Ridge {formatar(painel.modelo.validacao.ridge)}
                            {#if painel.modelo.validacao.dobras > 0}
                                escolhido por {painel.modelo.validacao.dobras} dobra(s) de
                                validação cruzada sobre as ocasiões
                                {#if painel.modelo.validacao.perda !== null}
                                    (log-loss {formatar(painel.modelo.validacao.perda)})
                                {/if}
                            {:else}
                                padrão: poucas ocasiões para validar em dobras
                            {/if}. A mesma pena vale para todos os marcadores; nível e
                            tendência continuam livres.
                        </p>
                        {#if painel.modelo.validacao.noborda}
                            <Alerta tom="aviso" papel="status">
                                O ridge vencedor está na ponta da grade testada: com estas
                                ocasiões o efeito de cada marcador ainda não é estável. Leia β
                                como direção, não como tamanho.
                            </Alerta>
                        {/if}
                        <div class="gs-relatorio-tabela">
                            <table class="sys-tabela">
                                <thead>
                                    <tr>
                                        <th scope="col">Marcador</th>
                                        <th scope="col">Origem</th>
                                        <th scope="col" class="gs-numero">β (logits)</th>
                                        <th scope="col" class="gs-numero">EP</th>
                                        <th scope="col" class="gs-numero">Banda 95%</th>
                                        <th scope="col" class="gs-numero">Efeito</th>
                                        <th scope="col" class="gs-numero">Ocasiões</th>
                                        <th scope="col">Leitura</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {#each painel.modelo.marcadores as marcador (marcador.chave)}
                                        <tr>
                                            <td>{marcador.rotulo}</td>
                                            <td>
                                                {marcador.tipo === 'metodologia' ? 'Metodologia' : 'Fato observado'}
                                            </td>
                                            <td class="gs-numero">{formatar(marcador.beta)}</td>
                                            <td class="gs-numero">{formatar(marcador.erropadrao)}</td>
                                            <td class="gs-numero">{formatar(marcador.banda)}</td>
                                            <td class="gs-numero">{delta(marcador.efeitopp)}</td>
                                            <td class="gs-numero">{marcador.ocasioes}</td>
                                            <td>
                                                {#if marcador.erropadrao === null}
                                                    <span class="sys-muted">Sem EP</span>
                                                {:else if marcador.significativo}
                                                    <Selo tom="aviso" tamanho="sm">fora da banda</Selo>
                                                {:else}
                                                    <span class="sys-muted">dentro do ruído</span>
                                                {/if}
                                            </td>
                                        </tr>
                                    {/each}
                                </tbody>
                            </table>
                        </div>
                    {/if}
                {/if}
            </section>

            <!-- 4. Indícios: o que investigar, com o N de cada lado. -->
            <section class="gs-bloco" aria-labelledby="gs-cognitivo-indicios">
                <h4 id="gs-cognitivo-indicios">Indícios para investigar</h4>
                <p class="sys-muted">
                    Mínimos aplicados: {painel.resumo.minrespostas} respostas em cada lado da
                    comparação, {painel.resumo.minfuncao} na função e
                    {painel.resumo.minocasioes} ocasiões com a função. O indício contextual também
                    precisa de diferença fora da banda de 95%. Abaixo disso, "sem dados".
                </p>
                {#if painel.indicios.length === 0}
                    <p class="sys-vazio">
                        Nenhum indício atinge os mínimos de amostra. Isso não confirma desenvolvimento
                        estável: só diz que os dados atuais não sustentam uma leitura.
                    </p>
                {:else}
                    <ul class="gs-cognitivo-indicios">
                        {#each painel.indicios as indicio, indice (indice)}
                            <li class="sys-cartao">
                                <div class="sys-cartao-corpo gs-cognitivo-indicio">
                                    <Selo tom={indicio.tipo === 'persistente' ? 'erro' : 'aviso'}
                                        tamanho="sm">
                                        {indicio.tipo === 'persistente'
                                            ? 'Persistente mesmo sem marcador'
                                            : 'Ligado à condição da aula'}
                                    </Selo>
                                    <p class="sys-cartao-titulo">
                                        {indicio.sigla || indicio.nome}
                                    </p>
                                    {#if indicio.tipo === 'persistente'}
                                        <p class="sys-cartao-texto">
                                            Acerto de {pct(indicio.sem)} nas {indicio.nsem} respostas
                                            da função, com erro-padrão de
                                            {pontos(indicio.erropadrao)}, contra
                                            {pct(indicio.referencia)} no conjunto do discente.
                                            Investigar a função cognitiva — o erro não acompanha
                                            a condição da aula.
                                        </p>
                                    {:else}
                                        <p class="sys-cartao-texto">
                                            Com <strong>{indicio.marcador}</strong>:
                                            {pct(indicio.com)} (N {indicio.ncom}); sem ele:
                                            {pct(indicio.sem)} (N {indicio.nsem}) — diferença de
                                            {delta(indicio.delta)}, com erro-padrão de
                                            {pontos(indicio.erropadrao)}.                                            Investigar a condição
                                            de aprendizagem daquele encontro.
                                        </p>
                                    {/if}
                                    {#if indicio.tipo === 'persistente' && indicio.residuofuncao
                                            && indicio.residuofuncao.media !== null}
                                        <p class="sys-cartao-texto">
                                            Ajustado por item e habilidade (Rasch): resíduo médio de
                                            {delta(indicio.residuofuncao.media)} em
                                            {indicio.residuofuncao.n} resposta(s)
                                            {#if indicio.residuofuncao.erropadrao !== null}
                                                (EP {pontos(indicio.residuofuncao.erropadrao)})
                                            {/if}
                                            — abaixo do previsto mesmo tirando a dificuldade da
                                            prova e o θ da tentativa.
                                        </p>
                                    {/if}
                                    {#if indicio.residual}
                                        <p class="sys-cartao-texto">
                                            Ajustado por item e habilidade: resíduo
                                            {delta(indicio.residual.delta)} com o marcador
                                            {#if indicio.residual.valido}
                                                (EP {pontos(indicio.residual.erropadrao)}, banda
                                                {pontos(indicio.residual.banda)};
                                                {indicio.residual.significativo
                                                    ? 'fora do ruído'
                                                    : 'dentro do ruído amostral'})
                                            {:else}
                                                — amostra insuficiente para a leitura ajustada
                                            {/if}.
                                        </p>
                                    {/if}
                                    {#if aoInvestigar && userid > 0}
                                        <div class="gs-cognitivo-indicio-acoes">
                                            <button type="button"
                                                class="sys-botao sys-botao-contorno sys-botao-xs"
                                                onclick={() => aoInvestigar?.(indicio.funcaoid, userid)}>
                                                Investigar evidências
                                            </button>
                                        </div>
                                    {/if}
                                </div>
                            </li>
                        {/each}
                    </ul>
                {/if}
            </section>

            <p class="sys-muted gs-grafico-nota">
                Painel de leitura: não é diagnóstico nem avaliação fechada da função. O erro em um
                item mobiliza mais de uma função e uma tentativa isolada não descreve
                desenvolvimento. O parecer do acompanhamento continua no Relatório de
                neuroaprendizagem.
            </p>
        {/if}
    </div>
</section>

<style>
    /* Moldura do gráfico: o desenho é do ECharts. */
    .gs-cognitivo-grafico {
        margin-top: 0.5rem;
        background: var(--sys-superficie);
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio-card);
    }

    .gs-cognitivo-indicios {
        list-style: none;
        margin: 0;
        padding: 0;
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(18rem, 1fr));
        gap: 1rem;
    }

    .gs-cognitivo-indicio {
        display: grid;
        gap: 0.35rem;
        align-content: start;
    }

    .gs-cognitivo-indicio-acoes {
        display: flex;
        justify-content: flex-end;
    }

    .gs-cognitivo-acoes {
        display: flex;
        flex-wrap: wrap;
        gap: 0.25rem;
    }

    .gs-cognitivo-nota {
        display: block;
        font-size: 0.85em;
    }
</style>
