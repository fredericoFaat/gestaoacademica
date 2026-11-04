<script lang="ts">
    /**
     * Relatório de neuroaprendizagem (atalho do cartão de Relatório), no drawer
     * do assistente, aberto pelo canto esquerdo (§12).
     *
     * O relatório tem **três camadas**, na ordem em que a leitura precisa ser
     * feita: desenvolvimento cognitivo (tendência por função), desempenho nas
     * avaliações (o que cada tentativa mostrou, inclusive as questões ainda não
     * classificadas) e condições contextuais (fatos observados e metodologias
     * dos diários de instrução). A comparação estatística entre com/sem marcador
     * continua no Painel cognitivo integrado — aqui só se diz em que condições
     * a ocasião aconteceu.
     *
     * As funções cognitivas vêm do Classificador de itens avaliativos (a
     * relação questão → função) e o parecer usa a capability de escrita do
     * plugin (`manage`), gravado em `local_gestaoacademica_neuro_parecer` — não
     * existe papel "specialist" aqui.
     */
    import { onMount, tick } from 'svelte';
    import { operationApi, TEMPO_LIMITE_LONGO_MS } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import { aprisionarFoco } from '../lib/foco';
    import { SEM_DATA, dataCurta, dataHora, hojeInputData } from '../lib/datas';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import Alerta from '../lib/ui/Alerta.svelte';
    import Selo from '../lib/ui/Selo.svelte';
    import LineChart from '../lib/graficos/LineChart.svelte';
    // Calibração dos itens (Rasch): era uma seção própria da sidebar do Relatório;
    // agora mora só aqui, porque o ajuste deste relatório usa os b calibrados.
    import RadarChart from '../lib/graficos/RadarChart.svelte';
    import type { SerieLinha, SerieRadar } from '../lib/graficos/types';

    let {
        config,
        podeGerir,
        naPagina = false,
        aoFechar = () => {},
        alvoEvidencia = null,
        aoConsumirAlvo = () => {},
    }: {
        config: ConfigApp;
        podeGerir: boolean;
        /**
         * Na página do Relatório detalhado: sem drawer, fundo, Fechar nem foco
         * preso — a navegação da página continua disponível.
         */
        naPagina?: boolean;
        aoFechar?: () => void;
        /**
         * Estudante + função pedidos pelo card de indício do Painel cognitivo:
         * o relatório monta neles e abre o drill-down de evidências.
         */
        alvoEvidencia?: { userid: number; funcaoid: number } | null;
        /** Consome o alvo, para reabrir a seção não repetir o drill-down. */
        aoConsumirAlvo?: () => void;
    } = $props();

    interface Usuario {
        id: number;
        nome: string;
        username: string;
    }

    /** Rótulo da tendência: indício, nunca diagnóstico. */
    type RotuloTendencia = 'alta' | 'queda' | 'estavel' | 'sem-tendencia';

    interface Tendencia {
        delta: number | null;
        inclinacao: number | null;
        pontos: number;
        valido: boolean;
        rotulo: RotuloTendencia;
        /** Base da leitura: resíduo Rasch (ajustado) ou acerto bruto. */
        base: 'ajustado' | 'bruto';
        itensajustados: number;
    }

    /** Ponto do histórico da função: uma tentativa. */
    interface PontoFuncao {
        tentativa: number;
        quiz: string;
        time: number;
        percentual: number;
        /** Resíduo Rasch em p.p. (null quando a tentativa não tem θ). */
        ajustado: number | null;
        /** Erro-padrão do resíduo médio, em p.p. (null sem ajuste). */
        erropadrao: number | null;
        itensajustados: number;
        questoes: number;
    }

    /**
     * Covariável contextual sobre o resíduo Rasch: quanto o acerto fica abaixo do
     * que o θ da tentativa e o b do item previam, com e sem o marcador.
     */
    interface ComparacaoResiduo {
        chave: string;
        rotulo: string;
        tipo: 'fato' | 'metodologia';
        com: number | null;
        sem: number | null;
        ncom: number;
        nsem: number;
        delta: number | null;
        erropadrao: number | null;
        banda: number | null;
        significativo: boolean;
        valido: boolean;
    }

    /** Marcador contextual com as funções em que o resíduo difere com ele. */
    interface MarcadorResiduo {
        chave: string;
        tipo: 'fato' | 'metodologia';
        rotulo: string;
        ocasioes: number;
        funcoes: (ComparacaoResiduo & { id: number; nome: string; sigla: string })[];
    }

    interface Residuos {
        modelo: string;
        janela: number;
        minrespostas: number;
        ocasioes: number;
        ocasioescomcontexto: number;
        funcoes: number;
        marcadores: MarcadorResiduo[];
    }

    /** Covariável do modelo com o contexto dentro (β em logits). */
    interface CovariavelModelo {
        chave: string;
        rotulo: string;
        tipo: 'fato' | 'metodologia';
        beta: number;
        efeitopp: number;
        erropadrao: number | null;
        banda: number | null;
        significativo: boolean;
        ridge: number;
        ocasioes: number;
    }

    /** Modelo Rasch com tendência do aluno e deslocamento por marcador. */
    interface Modelo {
        nome: string;
        estimacao: string;
        identificavel: boolean;
        ciclos: number;
        convergiu: boolean;
        ocasioes: number;
        ocasioescomtheta: number;
        respostas: number;
        nivel: number;
        tendencia: number;
        referencia: number;
        /** Ridge escolhido por validação cruzada sobre as ocasiões. */
        validacao: { ridge: number; dobras: number; candidatos: number[];
            perdas: Record<string, number>; perda: number | null;
            noborda: boolean; motivo: string };
        marcadores: CovariavelModelo[];
    }

    interface Funcao {
        id: number;
        nome: string;
        codigo: string;
        sigla: string;
        percentual: number;
        questoes: number;
        /** Falso quando nenhuma questão classificada mobiliza a função. */
        medida: boolean;
        /** Tentativas com resíduo ajustado pela dificuldade. */
        ajustados: number;
        tendencia: Tendencia;
        serie: PontoFuncao[];
        /** Covariáveis contextuais do resíduo desta função. */
        residuos: ComparacaoResiduo[];
        /** Modelo de estado-traço: τ, crescimento e efeito de cada marcador. */
        traco: Traco;
    }

    /** Traço (camada estável) × estado (deslocamento momentâneo) de uma função. */
    interface Traco {
        modelo: string;
        estimacao: string;
        minocasioes: number;
        mincrescimento: number;
        ocasioes: number;
        crescimento: boolean;
        valido: boolean;
        motivo: string;
        ridge: number | null;
        ridgefator: number | null;
        dobras: number;
        perdas: Record<string, number>;
        perda: number | null;
        noborda: boolean;
        tau: number | null;
        tau_ep: number | null;
        tau_banda: number | null;
        tendencia: number | null;
        tendencia_ep: number | null;
        tendencia_banda: number | null;
        r2: number | null;
        marcadores: {
            chave: string;
            rotulo: string;
            efeito: number;
            ep: number | null;
            banda: number | null;
            significativo: boolean;
            ocasioes: number;
        }[];
    }

    type TipoIndicioCognitivo = 'persistente' | 'situacional' | 'sem-indicio' | 'sem-dados';

    /** Evidências do parecer: o snapshot que o professor viu (nível 0/1). */
    interface EvidenciasCognitivas {
        escopo: 'funcao' | 'geral';
        estudante: { id: number; nome: string; username: string };
        resumo_funcao: {
            nome: string;
            sigla: string;
            percentual: number | null;
            respostas: number;
            ocasioes: number;
            percentual_global_estudante: number | null;
            tendencia: Tendencia;
        } | null;
        resumo_geral: {
            percentual: number | null;
            tentativas: number;
            respostas: number;
            funcoesmedidas: number;
            indicios: number;
        } | null;
        indicio: {
            tipo: TipoIndicioCognitivo;
            marcador: string | null;
            com: number | null;
            sem: number | null;
            ncom: number;
            nsem: number;
            delta: number | null;
            erropadrao: number | null;
            referencia: number | null;
            limiar: number;
            minfuncao: number;
            minrespostaslado: number;
            minocasioes: number;
        };
        comparacoes_contextuais: {
            chave: string;
            rotulo: string;
            tipo: string;
            com: number | null;
            sem: number | null;
            ncom: number;
            nsem: number;
            delta: number | null;
            erropadrao: number | null;
            banda: number | null;
            significativo: boolean;
            valido: boolean;
        }[];
        itens_destaque: {
            questionid: number;
            nome: string;
            b: number | null;
            percentual: number | null;
            ocasioes: number;
        }[];
        modelo: {
            versao_painel: string;
            fonte_theta: string;
            ajustado_por_dificuldade: boolean;
            estado_traco: {
                valido: boolean;
                ocasioes: number;
                tau: number | null;
                tau_banda: number | null;
                tendencia: number | null;
                tendencia_banda: number | null;
                ridgefator: number | null;
                noborda: boolean;
            } | null;
        };
    }

    /** Parecer cognitivo: o texto é do professor, as evidências são do sistema. */
    interface ParecerCognitivo {
        id: number;
        funcaoid: number;
        funcaonome: string;
        funcaosigla: string;
        tipoindicio: TipoIndicioCognitivo;
        marcador: string;
        interpretacao: string;
        encaminhamentos: string[];
        encaminhamentooutro: string;
        status: 'rascunho' | 'publicado' | 'arquivado';
        autor: string;
        autorid: number;
        janeladias: number;
        periodoinicio: number;
        periodofim: number;
        timecreated: number;
        timemodified: number;
    }

    interface ResultadoQuestao {
        questionid: number;
        questionname: string;
        curso: string;
        quiz: string;
        funcoes: string;
        percentual: number;
    }

    /** Questão da tentativa que ainda não tem função cognitiva no Classificador. */
    interface QuestaoSemFuncao {
        questionid: number;
        questionname: string;
        maxmark: number;
        percentual: number;
    }

    interface Tentativa {
        id: number;
        quiz: string;
        quizid: number;
        /** Área da atividade especializada em que o questionário foi escolhido. */
        area: string;
        curso: string;
        cursoid: number;
        inicio: number;
        fim: number;
        nota: number | null;
        resultados: ResultadoQuestao[];
        naoclassificadas: QuestaoSemFuncao[];
    }

    interface PontoSerie {
        tentativa: number;
        quiz: string;
        area: string;
        time: number;
        funcoes: { id: number; codigo: string; percentual: number; questoes: number }[];
    }

    /** Ponto da evolução: um dia (data de término da tentativa) por vínculo. */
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

    /** Condição contextual registrada nos diários de instrução das ocasiões. */
    interface Marcador {
        chave: string;
        tipo: 'fato' | 'metodologia';
        rotulo: string;
        ocasioes: number;
        dias: number[];
    }

    interface Contexto {
        janela: number;
        ocasioes: number;
        ocasioescomcontexto: number;
        marcadores: Marcador[];
    }

    interface Opcao {
        id: number;
        nome: string;
    }

    interface Filtros {
        cursos: Opcao[];
        questionarios: { id: number; nome: string; cursoid: number }[];
        cursoid: number;
        quizid: number;
    }

    /** Registro do diário de instrução que dá contexto à ocasião. */
    interface EvidenciaDiario {
        id: number;
        titulo: string;
        observacao: string;
        fatos: string[];
        metodologias: string[];
    }

    /** Uma resposta a um item, numa tentativa concreta (drill-down). */
    interface Evidencia {
        tentativa: number;
        time: number;
        quiz: string;
        quizid: number;
        questionid: number;
        nome: string;
        funcoes: { id: number; codigo: string }[];
        /** Falso nos itens da mesma tentativa que não mobilizam a função. */
        nafuncao: boolean;
        acerto: number;
        dicotomico: number;
        maxmark: number;
        ganhos: number;
        theta: number | null;
        dificuldade: number | null;
        /** Acerto esperado pelo Rasch, em % (null sem b ou θ). */
        esperado: number | null;
        /** Acerto observado − esperado, em p.p. (negativo = pior que o previsto). */
        residual: number | null;
        temcontexto: boolean;
        semmarcador: boolean;
        marcadores: string[];
        diario: EvidenciaDiario[];
    }

    interface Evidencias {
        funcao: { id: number; nome: string; codigo: string; sigla: string; percentual: number; questoes: number };
        resumo: {
            tentativas: number;
            respostas: number;
            erros: number;
            acertos: number;
            ocasioescomdiario: number;
            marcadores: string[];
            janela: number;
        };
        evidencias: Evidencia[];
    }

    /** Alternativa do item, com o percentual de pontuação e o gabarito. */
    interface AlternativaItem {
        id: number;
        text: string;
        percent: number;
        correct: boolean;
    }

    /** Enunciado e alternativas do item, carregados sob demanda (`neuro_item`). */
    interface QuestaoItem {
        id: number;
        name: string;
        qtype: string;
        qtypename: string;
        categoryname: string;
        questiontext: string;
        /** Chave da API é `answers` (`classificador::questao()`). */
        answers: AlternativaItem[];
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
        resumo: {
            tentativas: number;
            funcoes: number;
            funcoesmedidas: number;
            questoesclassificadas: number;
            questoesnaoclassificadas: number;
            dias: number;
            ocasioescomcontexto: number;
            marcadores: number;
        };
        funcoes: Funcao[];
        tendencia: { minpontos: number; limiar: number };
        /** Como a série longitudinal foi ajustada (Rasch) e quantos itens têm b. */
        ajuste: {
            modelo: string;
            itenscalibrados: number;
            tentativasajustadas: number;
            corte: number;
        };
        tentativas: Tentativa[];
        serie: PontoSerie[];
        /** Evolução por função cognitiva (gráfico de linhas). */
        evolucaoFuncoes: { dias: number[]; series: SerieEvolucao[] };
        contexto: Contexto;
        /** Covariáveis contextuais na TRI (resíduo por marcador). */
        residuos: Residuos;
        /** Modelo com o contexto dentro (β por marcador, com EP e banda). */
        modelo: Modelo;
        /** Mínimos do modelo de estado-traço (traço × estado). */
        traco: { modelo: string; minocasioes: number; mincrescimento: number;
            funcoes: number };
        filtros: Filtros;
        pareceres: Parecer[];
    }

    /** Questionário com tentativa finalizada, para o seletor da calibração. */
    interface QuestionarioTri {
        id: number;
        name: string;
        curso: string;
        tentativas: number;
    }

    /** Prévia da matriz da TRI: só as contagens, o corpo fica no servidor. */
    interface PreviaTri {
        n_pessoas: number;
        n_itens: number;
        n_respostas: number;
    }

    /** Resumo da calibração gravada (`_tri_item`, `_tri_pessoa` e `_tri_medida`). */
    interface CalibracaoTri {
        gravado: { itens: number; pessoas: number };
        medidas: { medidas: number; tentativas: number; semtheta?: number };
        iteracoes: number;
        convergiu: boolean;
    }

    let painel = $state<HTMLElement>();
    let usuarios = $state<Usuario[]>([]);
    let carregandoUsuarios = $state(true);
    let usuarioId = $state(0);
    let relatorio = $state<Relatorio | null>(null);
    let carregando = $state(false);
    let erro = $state('');

    /** Filtros do relatório: recortam as tentativas das três camadas. */
    let cursoId = $state(0);
    let quizId = $state(0);

    /** Função escolhida na camada de desenvolvimento (0 = a primeira medida). */
    let funcaoId = $state(0);

    /** Base do histórico: resíduo ajustado pela dificuldade ou acerto bruto. */
    let baseGrafico = $state<'ajustado' | 'bruto'>('ajustado');

    /** Drill-down de evidências: função aberta, filtros e estado da leitura. */
    let evidencias = $state<Evidencias | null>(null);
    let carregandoEvidencias = $state(false);
    let erroEvidencias = $state('');
    let modoEvidencia = $state<'todas' | 'semmarcador' | 'erros' | 'acertos'>('semmarcador');
    let marcadorEvidencia = $state('');
    let somenteFuncao = $state(true);
    let tentativaEvidencia = $state(0);
    let secaoEvidencias = $state<HTMLElement>();

    /** Item aberto no drill-down: só um por vez, carregado sob demanda. */
    let itemAberto = $state(0);
    let detalheItem = $state<QuestaoItem | null>(null);
    let carregandoItem = $state(false);
    let erroItem = $state('');

    /** Parecer: texto e dia, sempre do usuário da sessão (§9). */
    let textoParecer = $state('');
    let diaParecer = $state(hojeInputData());
    let confirmandoParecer = $state(false);
    let salvandoParecer = $state(false);
    let avisoParecer = $state('');
    let erroParecer = $state('');

    /**
     * Calibração da TRI: era um painel próprio da sidebar e virou uma entrada
     * deste relatório, porque é o ajuste da série que lê os b calibrados.
     * Calibrar exige `manage`; a prévia da matriz é leitura.
     */
    let questionariosTri = $state<QuestionarioTri[]>([]);
    let quizTri = $state(0);
    let previaTri = $state<PreviaTri | null>(null);
    let carregandoPreviaTri = $state(false);
    let calibrandoTri = $state(false);
    let confirmandoTri = $state(false);
    let resultadoTri = $state<CalibracaoTri | null>(null);
    let avisoTri = $state('');
    let erroTri = $state('');

    /** Nome do conjunto escolhido, para a pergunta da confirmação. */
    const nomeConjuntoTri = $derived(
        quizTri > 0
            ? (questionariosTri.find((questionario) => questionario.id === quizTri)?.name
                ?? `o questionário #${quizTri}`)
            : 'o conjunto global',
    );

    /** Nível 1: rótulo curto do indício — linguagem fixa, nunca diagnóstico. */
    const ROTULOS_INDICIO: Record<TipoIndicioCognitivo, string> = {
        persistente: 'Indício persistente',
        situacional: 'Indício situacional',
        'sem-indicio': 'Sem indício',
        'sem-dados': 'Sem dados suficientes',
    };

    /** Encaminhamentos possíveis: todos de investigação/monitoramento. */
    const ROTULOS_ENCAMINHAMENTO: Record<string, string> = {
        investigar: 'Aprofundar investigação da função',
        monitorar: 'Monitorar nas próximas avaliações',
        revisar_condicoes: 'Revisar condições de aplicação (sono, horário, etc.)',
        manter: 'Manter estratégia atual',
        outro: 'Outro',
    };

    let funcaoParecer = $state(0);
    let evidenciasCognitivas = $state<EvidenciasCognitivas | null>(null);
    let carregandoEvidenciasParecer = $state(false);
    let pareceresCognitivos = $state<ParecerCognitivo[]>([]);
    let interpretacaoParecer = $state('');
    let encaminhamentosParecer = $state<string[]>([]);
    let outroParecer = $state('');
    let statusParecer = $state<'rascunho' | 'publicado'>('publicado');
    let editandoParecer = $state(0);
    let erroParecerCognitivo = $state('');
    let avisoParecerCognitivo = $state('');
    let salvandoParecerCognitivo = $state(false);
    let confirmandoCognitivo = $state(false);
    let acaoParecer = $state<'salvar' | 'publicar' | 'arquivar' | 'excluir'>('salvar');
    let alvoParecer = $state<ParecerCognitivo | null>(null);

    // Evidências e pareceres acompanham o estudante escolhido no relatório.
    $effect(() => {
        const estudante = relatorio?.usuario.id ?? 0;
        if (estudante > 0) {
            void carregarPareceresCognitivos();
        }
    });

    /** Número em p.p. com uma casa e vírgula (padrão do plugin). */
    function formatarParecer(valor: number | null | undefined): string {
        return valor === null || valor === undefined ? SEM_DATA : `${valor.toFixed(1).replace('.', ',')} %`;
    }

    async function carregarEvidenciasCognitivas(): Promise<void> {
        const estudante = relatorio?.usuario.id ?? 0;
        if (!estudante) {
            return;
        }
        carregandoEvidenciasParecer = true;
        const resposta = await operationApi<{ evidencias: EvidenciasCognitivas }>(
            config.apiUrl, config.sesskey, 'cognitivo_parecer_evidencias',
            { userid: estudante, funcaoid: funcaoParecer });
        carregandoEvidenciasParecer = false;
        if (!resposta.ok) {
            erroParecerCognitivo = resposta.error;
            return;
        }
        evidenciasCognitivas = resposta.evidencias;
    }

    async function carregarPareceresCognitivos(): Promise<void> {
        const estudante = relatorio?.usuario.id ?? 0;
        if (!estudante) {
            return;
        }
        const resposta = await operationApi<{ pareceres: ParecerCognitivo[] }>(
            config.apiUrl, config.sesskey, 'cognitivo_parecer_listar', { userid: estudante });
        if (!resposta.ok) {
            erroParecerCognitivo = resposta.error;
            return;
        }
        pareceresCognitivos = resposta.pareceres ?? [];
    }

    function alternarEncaminhamento(codigo: string, marcado: boolean): void {
        encaminhamentosParecer = marcado
            ? [...encaminhamentosParecer, codigo]
            : encaminhamentosParecer.filter((item) => item !== codigo);
    }

    function limparParecerCognitivo(): void {
        interpretacaoParecer = '';
        encaminhamentosParecer = [];
        outroParecer = '';
        statusParecer = 'publicado';
        editandoParecer = 0;
        erroParecerCognitivo = '';
        avisoParecerCognitivo = '';
    }

    function editarParecerCognitivo(parecer: ParecerCognitivo): void {
        editandoParecer = parecer.id;
        interpretacaoParecer = parecer.interpretacao;
        encaminhamentosParecer = [...parecer.encaminhamentos];
        outroParecer = parecer.encaminhamentooutro;
        statusParecer = parecer.status === 'rascunho' ? 'rascunho' : 'publicado';
        erroParecerCognitivo = '';
        avisoParecerCognitivo = '';
    }

    function pedirSalvarParecerCognitivo(evento: SubmitEvent): void {
        evento.preventDefault();
        erroParecerCognitivo = '';
        avisoParecerCognitivo = '';
        if (!interpretacaoParecer.trim()) {
            erroParecerCognitivo = 'Escreva a interpretação antes de salvar.';
            return;
        }
        acaoParecer = 'salvar';
        alvoParecer = null;
        confirmandoCognitivo = true;
    }

    function pedirAcaoParecer(parecer: ParecerCognitivo, acao: 'publicar' | 'arquivar' | 'excluir'): void {
        acaoParecer = acao;
        alvoParecer = parecer;
        confirmandoCognitivo = true;
    }

    async function confirmarAcaoParecer(): Promise<void> {
        confirmandoCognitivo = false;
        const estudante = relatorio?.usuario.id ?? 0;
        if (!estudante) {
            return;
        }
        salvandoParecerCognitivo = true;
        if (acaoParecer === 'salvar') {
            const resposta = await operationApi<{ pareceres: ParecerCognitivo[] }>(
                config.apiUrl, config.sesskey, 'cognitivo_parecer_salvar', {
                    id: editandoParecer,
                    userid: estudante,
                    funcaoid: funcaoParecer,
                    interpretacao: interpretacaoParecer.trim(),
                    encaminhamentos: encaminhamentosParecer,
                    encaminhamentooutro: outroParecer.trim(),
                    status: statusParecer,
                });
            salvandoParecerCognitivo = false;
            if (!resposta.ok) {
                erroParecerCognitivo = resposta.error;
                return;
            }
            pareceresCognitivos = resposta.pareceres ?? pareceresCognitivos;
            limparParecerCognitivo();
            avisoParecerCognitivo = 'Parecer cognitivo registrado.';
            return;
        }
        const parecer = alvoParecer;
        if (!parecer) {
            salvandoParecerCognitivo = false;
            return;
        }
        const resposta = await operationApi<{ pareceres: ParecerCognitivo[] }>(
            config.apiUrl,
            config.sesskey,
            acaoParecer === 'excluir' ? 'cognitivo_parecer_excluir' : 'cognitivo_parecer_status',
            acaoParecer === 'excluir' ? { id: parecer.id } : { id: parecer.id, acao: acaoParecer });
        salvandoParecerCognitivo = false;
        if (!resposta.ok) {
            erroParecerCognitivo = resposta.error;
            return;
        }
        pareceresCognitivos = resposta.pareceres ?? [];
        avisoParecerCognitivo = acaoParecer === 'excluir'
            ? 'Parecer excluído.'
            : acaoParecer === 'publicar' ? 'Parecer publicado.' : 'Parecer arquivado.';
        alvoParecer = null;
    }

    let medidas = $derived((relatorio?.funcoes ?? []).filter((funcao) => funcao.medida));
    let totalQuestoes = $derived(relatorio ? relatorio.funcoes.reduce((soma, funcao) => soma + funcao.questoes, 0) : 0);

    /** A função do gráfico: a escolhida ou, sem escolha, a primeira com medida. */
    let funcaoAtual = $derived<Funcao | null>(
        relatorio && (relatorio.funcoes.find((funcao) => funcao.id === funcaoId && funcao.medida)
            ?? medidas[0])
            || null,
    );

    /** Questões sem função cognitiva, sem repetir a mesma questão entre tentativas. */
    interface SemFuncao {
        questionid: number;
        questionname: string;
        quiz: string;
        percentual: number;
        time: number;
    }

    let questoesSemFuncao = $derived.by<SemFuncao[]>(() => {
        if (!relatorio) {
            return [];
        }
        const vistas = new Set<number>();
        const saida: SemFuncao[] = [];
        for (const tentativa of relatorio.tentativas) {
            for (const questao of tentativa.naoclassificadas) {
                if (vistas.has(questao.questionid)) {
                    continue;
                }
                vistas.add(questao.questionid);
                saida.push({
                    questionid: questao.questionid,
                    questionname: questao.questionname,
                    quiz: tentativa.quiz,
                    percentual: questao.percentual,
                    time: tentativa.fim,
                });
            }
        }
        return saida;
    });

    /** Linhas da tabela de covariáveis: um marcador × função por linha. */
    let linhasResiduo = $derived.by(() =>
        (relatorio?.residuos.marcadores ?? []).flatMap((marcador) =>
            marcador.funcoes.map((funcao) => ({ marcador, funcao })),
        ),
    );

    /** Evidências com os filtros atuais (chips + tentativa). */
    let evidenciasFiltradas = $derived.by<Evidencia[]>(() => {
        let lista = evidencias?.evidencias ?? [];
        if (tentativaEvidencia) {
            lista = lista.filter((linha) => linha.tentativa === tentativaEvidencia);
        }
        if (somenteFuncao) {
            lista = lista.filter((linha) => linha.nafuncao);
        }
        if (modoEvidencia === 'semmarcador') {
            lista = lista.filter((linha) => linha.semmarcador);
        } else if (modoEvidencia === 'erros') {
            lista = lista.filter((linha) => linha.dicotomico === 0);
        } else if (modoEvidencia === 'acertos') {
            lista = lista.filter((linha) => linha.dicotomico === 1);
        }
        if (marcadorEvidencia) {
            lista = lista.filter((linha) => linha.marcadores.includes(marcadorEvidencia));
        }
        return lista;
    });

    /** Contadores do rodapé, sempre do filtro atual (nada fixo da lista inteira). */
    let resumoEvidencias = $derived.by(() => {
        const lista = evidenciasFiltradas;
        const erros = lista.filter((linha) => linha.dicotomico === 0);
        const ocasioes = new Set(lista.map((linha) => linha.tentativa));
        const limpas = new Set(erros
            .filter((linha) => linha.semmarcador)
            .map((linha) => linha.tentativa));
        const contagem = new Map<string, number>();
        for (const linha of erros) {
            contagem.set(linha.nome, (contagem.get(linha.nome) ?? 0) + 1);
        }
        const recorrentes = [...contagem.entries()]
            .sort((a, b) => b[1] - a[1])
            .slice(0, 3)
            .map(([nome, total]) => ({ nome, total }));
        return {
            respostas: lista.length,
            erros: erros.length,
            acertos: lista.length - erros.length,
            ocasioes: ocasioes.size,
            ocasioeslimpascomerro: limpas.size,
            recorrentes,
        };
    });

    /** Tentativa do filtro atual, para o chip mostrar qual ocasião está aberta. */
    let tentativaAtual = $derived(
        evidencias?.evidencias.find((linha) => linha.tentativa === tentativaEvidencia) ?? null,
    );

    /** Questionários do curso escolhido (o filtro não cruza curso e questionário). */
    let questionariosFiltro = $derived(
        (relatorio?.filtros.questionarios ?? []).filter(
            (questionario) => !cursoId || questionario.cursoid === cursoId,
        ),
    );

    // Gráfico de linhas da função escolhida: % de acerto por tentativa (é sobre
    // essa série que a tendência é lida).
    /**
     * Valor do ponto na base escolhida. O ajustado é o resíduo Rasch em p.p.
     * (acerto observado menos o esperado para a habilidade da tentativa); quando
     * a tentativa não tem θ, o ponto cai no acerto bruto e o tooltip avisa.
     */
    function valorPonto(ponto: PontoFuncao): number {
        return baseGrafico === 'ajustado' && ponto.ajustado !== null
            ? ponto.ajustado
            : ponto.percentual;
    }

    /**
     * Séries do histórico: a série da função e, no ajuste, a linha tracejada do
     * erro-padrão do resíduo de cada tentativa (é ela que diz se dois pontos
     * estão de fato separados, e não só oscilando dentro do ruído).
     */
    let seriesFuncao = $derived.by<SerieLinha[]>(() => {
        if (!funcaoAtual) {
            return [];
        }
        const principal: SerieLinha = {
            id: funcaoAtual.id,
            rotulo: funcaoAtual.codigo,
            pontos: funcaoAtual.serie.map((ponto) => ({
                data: ponto.time,
                valor: valorPonto(ponto),
                nota: `${ponto.quiz} · ${ponto.percentual}% bruto`
                    + (ponto.ajustado !== null
                        ? ` · ${ponto.ajustado > 0 ? '+' : ''}${ponto.ajustado} p.p. ajustado`
                            + (ponto.erropadrao !== null ? ` (±${ponto.erropadrao} p.p.)` : '')
                        : ' · sem ajuste'),
            })),
        };
        if (baseGrafico !== 'ajustado') {
            return [principal];
        }
        const compontos = funcaoAtual.serie.filter((ponto) => ponto.erropadrao !== null);
        if (compontos.length === 0) {
            return [principal];
        }
        return [
            principal,
            {
                id: `${funcaoAtual.id}-ep`,
                rotulo: 'Erro-padrão do resíduo',
                tracejada: true,
                pontos: compontos.map((ponto) => ({
                    data: ponto.time,
                    valor: ponto.erropadrao as number,
                    nota: `${ponto.quiz} · ±${ponto.erropadrao} p.p.`,
                })),
            },
        ];
    });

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

    /** Radar do acerto acumulado de cada função cognitiva medida. */
    let serieRadarFuncoes = $derived<SerieRadar[]>(
        medidas.length
            ? [
                  {
                      id: 'funcoes',
                      rotulo: 'Funções cognitivas',
                      pontos: medidas.map((funcao) => ({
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
    let temRadarFuncoes = $derived(medidas.length >= 3);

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

    /** Questionários que podem entrar na calibração (vínculo com avaliação). */
    async function carregarQuestionariosTri(): Promise<void> {
        const resposta = await operationApi<{ questionarios: QuestionarioTri[] }>(
            config.apiUrl, config.sesskey, 'tri_questionarios');
        if (!resposta.ok) {
            erroTri = resposta.error;
            return;
        }
        questionariosTri = resposta.questionarios ?? [];
    }

    /** Quantas pessoas, itens e respostas o conjunto tem antes de calibrar. */
    async function previaMatrizTri(): Promise<void> {
        erroTri = '';
        avisoTri = '';
        previaTri = null;
        carregandoPreviaTri = true;
        const resposta = await operationApi<{ matriz: PreviaTri }>(
            config.apiUrl, config.sesskey, 'tri_matriz', {
                quizids: quizTri > 0 ? [quizTri] : [],
            });
        carregandoPreviaTri = false;
        if (!resposta.ok) {
            erroTri = resposta.error;
            return;
        }
        previaTri = resposta.matriz;
    }

    /** Confirmação antes de gravar (§9) — a calibração altera o ajuste da série. */
    function pedirCalibracaoTri(): void {
        erroTri = '';
        avisoTri = '';
        confirmandoTri = true;
    }

    async function calibrarTri(): Promise<void> {
        confirmandoTri = false;
        calibrandoTri = true;
        erroTri = '';
        avisoTri = '';
        resultadoTri = null;
        const resposta = await operationApi<CalibracaoTri>(
            config.apiUrl, config.sesskey, 'tri_calibrar', { quizid: quizTri }, TEMPO_LIMITE_LONGO_MS);
        calibrandoTri = false;
        if (!resposta.ok) {
            erroTri = resposta.error;
            return;
        }
        resultadoTri = {
            gravado: resposta.gravado ?? { itens: 0, pessoas: 0 },
            medidas: resposta.medidas ?? { medidas: 0, tentativas: 0 },
            iteracoes: Number(resposta.iteracoes ?? 0),
            convergiu: Boolean(resposta.convergiu),
        };
        previaTri = null;
        avisoTri = 'Calibração gravada: a série ajustada passou a usar estes b.';
        // Recarrega o relatório para o ajuste, o EP e a série refletirem os novos b.
        await carregar();
    }

    async function carregar(): Promise<void> {
        erro = '';
        avisoParecer = '';
        erroParecer = '';
        relatorio = null;
        evidencias = null;
        erroEvidencias = '';
        itemAberto = 0;
        detalheItem = null;
        erroItem = '';
        if (!usuarioId) {
            return;
        }
        carregando = true;
        const resposta = await operationApi<{ relatorio: Relatorio }>(
            config.apiUrl, config.sesskey, 'neuro_relatorio', {
                userid: usuarioId,
                cursoid: cursoId,
                quizid: quizId,
            });
        carregando = false;
        if (!resposta.ok) {
            erro = resposta.error;
            return;
        }
        relatorio = resposta.relatorio;
        // O Painel cognitivo lista os estudantes em subturma e a neuro lista os
        // de turma: quem chega pelo card de indício pode não estar no seletor.
        // Acrescenta o estudante do relatório para o seletor não aparecer vazio.
        if (relatorio && !usuarios.some((usuario) => usuario.id === relatorio?.usuario.id)) {
            usuarios = [...usuarios, relatorio.usuario];
        }
        // O servidor devolve o filtro que conseguiu aplicar (um valor que não
        // existe nas tentativas do estudante volta para "todos").
        cursoId = relatorio.filtros.cursoid;
        quizId = relatorio.filtros.quizid;
        funcaoId = 0;
        baseGrafico = 'ajustado';
    }

    function escolherUsuario(evento: Event): void {
        usuarioId = Number((evento.currentTarget as HTMLSelectElement).value);
        cursoId = 0;
        quizId = 0;
        void carregar();
    }

    function escolherCurso(evento: Event): void {
        cursoId = Number((evento.currentTarget as HTMLSelectElement).value);
        // Trocar o curso zera o questionário: um quiz de outro curso não faz sentido.
        quizId = 0;
        void carregar();
    }

    function escolherQuestionario(evento: Event): void {
        quizId = Number((evento.currentTarget as HTMLSelectElement).value);
        void carregar();
    }

    /**
     * Abre o drill-down de evidências de uma função.
     *
     * O filtro inicial é **só ocasiões sem fatores desfavoráveis**: é o que
     * separa dificuldade da função de condição da aula. Nada é gravado.
     *
     * @param funcaoid função cognitiva
     * @param tentativa tentativa específica (clique num ponto da série)
     */
    async function abrirEvidencias(funcaoid: number, tentativa = 0): Promise<void> {
        evidencias = null;
        erroEvidencias = '';
        carregandoEvidencias = true;
        modoEvidencia = 'semmarcador';
        marcadorEvidencia = '';
        somenteFuncao = true;
        tentativaEvidencia = tentativa;
        itemAberto = 0;
        detalheItem = null;
        erroItem = '';
        const resposta = await operationApi<{ evidencias: Evidencias }>(
            config.apiUrl, config.sesskey, 'neuro_evidencias', { userid: usuarioId, funcaoid });
        carregandoEvidencias = false;
        if (!resposta.ok) {
            erroEvidencias = resposta.error;
            return;
        }
        evidencias = resposta.evidencias;
        await tick();
        secaoEvidencias?.focus();
    }

    /** Clique num ponto da série: evidências daquela tentativa. */
    function clicarPonto(ponto: { indice: number }): void {
        if (!funcaoAtual) {
            return;
        }
        const alvo = funcaoAtual.serie[ponto.indice];
        if (!alvo) {
            return;
        }
        void abrirEvidencias(funcaoAtual.id, alvo.tentativa);
    }

    /**
     * Abre (ou fecha) o enunciado e as alternativas do item clicado na tabela
     * de evidências. A leitura é sob demanda: a lista não carrega o texto de
     * todas as questões de uma vez.
     *
     * @param questionid questão do banco do Moodle
     */
    async function abrirItem(questionid: number): Promise<void> {
        if (itemAberto === questionid) {
            itemAberto = 0;
            detalheItem = null;
            return;
        }
        itemAberto = questionid;
        detalheItem = null;
        erroItem = '';
        carregandoItem = true;
        const resposta = await operationApi<{ questao: QuestaoItem }>(
            config.apiUrl, config.sesskey, 'neuro_item', { userid: usuarioId, questionid });
        carregandoItem = false;
        if (!resposta.ok) {
            erroItem = resposta.error;
            return;
        }
        // O usuário pode ter clicado em outro item enquanto a resposta vinha.
        if (itemAberto === questionid) {
            detalheItem = resposta.questao;
        }
    }

    function rotuloTendencia(tendencia: Tendencia): string {
        switch (tendencia.rotulo) {
            case 'alta':
                return 'Em alta';
            case 'queda':
                return 'Em queda';
            case 'estavel':
                return 'Estável';
            default:
                return 'Sem tendência';
        }
    }

    /** Tom do selo da tendência: a tela não monta classe de variante (§6). */
    function tomTendencia(tendencia: Tendencia): 'sucesso' | 'aviso' | 'neutro' {
        switch (tendencia.rotulo) {
            case 'alta':
                return 'sucesso';
            case 'queda':
                return 'aviso';
            default:
                return 'neutro';
        }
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
        if (podeGerir) {
            void carregarQuestionariosTri();
        }
        // Alvo vindo do card de indício do Painel cognitivo: abre direto no
        // estudante e nas evidências da função, sem o professor refazer o caminho.
        const pedido = alvoEvidencia;
        if (pedido && pedido.userid > 0) {
            usuarioId = pedido.userid;
            cursoId = 0;
            quizId = 0;
            void carregar().then(async () => {
                if (pedido.funcaoid > 0) {
                    await abrirEvidencias(pedido.funcaoid);
                }
                aoConsumirAlvo();
            });
        }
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
            <section class="sys-cartao" aria-labelledby="gs-neuro-filtros">
                <div class="sys-cartao-corpo">
                    <h3 class="sys-cartao-titulo" id="gs-neuro-filtros">Filtros do relatório</h3>
                    <p class="sys-muted gs-neuro-nota">
                        O recorte vale para as três camadas: desenvolvimento, desempenho e condições contextuais.
                    </p>
                    <div class="gs-neuro-filtros">
                        <label class="gs-filtro">
                            <span>Curso</span>
                            <select class="sys-selecao sys-selecao-sm" value={cursoId} onchange={escolherCurso}
                                aria-label="Curso do relatório">
                                <option value={0}>Todos os cursos</option>
                                {#each relatorio.filtros.cursos as curso (curso.id)}
                                    <option value={curso.id}>{curso.nome}</option>
                                {/each}
                            </select>
                        </label>
                        <label class="gs-filtro">
                            <span>Questionário</span>
                            <select class="sys-selecao sys-selecao-sm" value={quizId} onchange={escolherQuestionario}
                                aria-label="Questionário do relatório">
                                <option value={0}>Todos os questionários</option>
                                {#each questionariosFiltro as questionario (questionario.id)}
                                    <option value={questionario.id}>{questionario.nome}</option>
                                {/each}
                            </select>
                        </label>
                    </div>
                    <p class="sys-muted gs-neuro-nota" role="status">
                        {relatorio.resumo.tentativas} tentativa(s) no recorte ·
                        {relatorio.resumo.funcoesmedidas} de {relatorio.resumo.funcoes} função(ões) com dados ·
                        {relatorio.resumo.questoesnaoclassificadas} questão(ões) sem função cognitiva
                    </p>
                </div>
            </section>

            {#if podeGerir}
                <section class="sys-cartao" aria-labelledby="gs-neuro-calibracao">
                    <div class="sys-cartao-corpo">
                        <h3 class="sys-cartao-titulo" id="gs-neuro-calibracao">
                            Calibração dos itens (TRI)
                        </h3>
                        <p class="sys-muted gs-neuro-nota">
                            O ajuste pela dificuldade lê o <em>b</em> de cada item já gravado pela TRI —
                            o do questionário da tentativa, com o conjunto global como reserva. Sem item
                            calibrado, a série cai no acerto bruto. Calibrar regrava o <em>b</em> dos itens
                            e o θ de cada tentativa concluída do conjunto: é essa medida repetida que a
                            série ajustada e o Painel cognitivo leem.
                        </p>
                        <p class="sys-muted gs-neuro-nota" role="status">
                            {relatorio.ajuste.itenscalibrados} item(ns) com <em>b</em> calibrado ·
                            {relatorio.ajuste.tentativasajustadas} tentativa(s) ajustada(s) neste recorte ·
                            modelo {relatorio.ajuste.modelo}
                        </p>
                        <div class="gs-neuro-filtros">
                            <label class="gs-filtro">
                                <span>Conjunto da calibração</span>
                                <select class="sys-selecao sys-selecao-sm" value={quizTri}
                                    aria-label="Conjunto da calibração"
                                    disabled={calibrandoTri || carregandoPreviaTri}
                                    onchange={(evento) => {
                                        quizTri = Number(evento.currentTarget.value);
                                        previaTri = null;
                                        resultadoTri = null;
                                        avisoTri = '';
                                        erroTri = '';
                                    }}>
                                    <option value={0}>Conjunto global (todos os questionários)</option>
                                    {#each questionariosTri as questionario (questionario.id)}
                                        <option value={questionario.id}>
                                            {questionario.name} — {questionario.curso}
                                            ({questionario.tentativas} tentativa(s))
                                        </option>
                                    {/each}
                                </select>
                            </label>
                        </div>
                        <div class="gs-neuro-acoes">
                            <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm"
                                disabled={carregandoPreviaTri || calibrandoTri}
                                onclick={() => void previaMatrizTri()}>
                                {carregandoPreviaTri ? 'Lendo a matriz…' : 'Prévia da matriz'}
                            </button>
                            <button type="button" class="sys-botao sys-botao-primario sys-botao-sm"
                                disabled={calibrandoTri} onclick={pedirCalibracaoTri}>
                                {calibrandoTri ? 'Calibrando…' : 'Calibrar'}
                            </button>
                        </div>
                        {#if previaTri}
                            <p class="sys-muted gs-neuro-nota" role="status">
                                Matriz do conjunto: {previaTri.n_pessoas} estudante(s) ·
                                {previaTri.n_itens} item(ns) · {previaTri.n_respostas} resposta(s).
                            </p>
                        {/if}
                        {#if resultadoTri}
                            <p class="sys-muted gs-neuro-nota" role="status">
                                Calibração gravada: {resultadoTri.gravado.itens} item(ns) e
                                {resultadoTri.gravado.pessoas} habilidade(s) ·
                                θ de {resultadoTri.medidas.medidas} de
                                {resultadoTri.medidas.tentativas} tentativa(s) ·
                                {resultadoTri.iteracoes} ciclo(s) ·
                                {resultadoTri.convergiu ? 'convergiu' : 'não convergiu'}.
                            </p>
                        {/if}
                        {#if avisoTri}
                            <Alerta tom="sucesso" papel="status">{avisoTri}</Alerta>
                        {/if}
                        {#if erroTri}
                            <Alerta tom="erro" papel="alert">{erroTri}</Alerta>
                        {/if}
                    </div>
                </section>
            {/if}

            <section class="sys-cartao" aria-labelledby="gs-neuro-desenvolvimento">
                <div class="sys-cartao-corpo">
                    <h3 class="sys-cartao-titulo" id="gs-neuro-desenvolvimento">
                        1. Desenvolvimento cognitivo
                    </h3>
                    <p class="sys-muted gs-neuro-nota">
                        Acerto acumulado e tendência por tentativa de cada função cognitiva.
                        A tendência precisa de ao menos {relatorio.tendencia.minpontos} tentativas com a
                        função; o rótulo usa ±{relatorio.tendencia.limiar} ponto(s) percentual(is) por
                        tentativa. É indício para investigação, não diagnóstico: uma queda pontual não
                        conclui nada sobre o desenvolvimento da função.
                    </p>
                    <p class="sys-muted gs-neuro-nota">
                        <strong>Ajuste pela dificuldade dos itens</strong>: a série é lida no
                        <strong>resíduo Rasch</strong> — acerto observado menos o esperado para a habilidade
                        daquela tentativa, com os <em>b</em> calibrados na TRI. Assim, uma sequência de
                        provas mais fáceis não vira falsa evolução. Quando a tentativa não tem θ (itens sem
                        calibração ou resultado extremo), o ponto aparece no acerto bruto.
                    </p>
                    {#if relatorio.ajuste.itenscalibrados === 0}
                        <Alerta tom="aviso" papel="status">
                            Nenhum item calibrado na TRI no recorte: a série sai no acerto bruto. Com os
                            itens calibrados, o ajuste Rasch passa a valer para as tentativas com θ.
                        </Alerta>
                    {:else if relatorio.ajuste.tentativasajustadas < relatorio.resumo.tentativas}
                        <Alerta tom="info" papel="status">
                            {relatorio.ajuste.tentativasajustadas} de {relatorio.resumo.tentativas}
                            tentativa(s) têm θ e entram ajustadas; as demais (sem itens calibrados ou com
                            resultado extremo) ficam no acerto bruto.
                        </Alerta>
                    {/if}
                    {#if relatorio.funcoes.length === 0}
                        <p class="sys-vazio">
                            Nenhuma função cognitiva cadastrada. Cadastre-as em Gestão › Competências,
                            perfis e funções cognitivas.
                        </p>
                    {:else}
                        <div class="overflow-x-auto">
                            <table class="sys-tabela">
                                <thead>
                                    <tr>
                                        <th>Função cognitiva</th>
                                        <th>Acerto</th>
                                        <th>Questões</th>
                                        <th>Tendência</th>
                                        <th>Histórico</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {#each relatorio.funcoes as funcao (funcao.id)}
                                        <tr>
                                            <td>
                                                <span class="gs-neuro-rotulo" title={funcao.nome}>{funcao.codigo}</span>
                                                {#if funcao.sigla}
                                                    <Selo tom="neutro">{funcao.sigla}</Selo>
                                                {/if}
                                            </td>
                                            <td>{funcao.medida ? `${funcao.percentual}%` : SEM_DATA}</td>
                                            <td>{funcao.medida ? funcao.questoes : SEM_DATA}</td>
                                            <td>
                                                {#if !funcao.medida}
                                                    <span class="sys-muted">Sem questão classificada</span>
                                                {:else}
                                                    <Selo tom={tomTendencia(funcao.tendencia)}>
                                                        {rotuloTendencia(funcao.tendencia)}
                                                    </Selo>
                                                    {#if funcao.tendencia.delta !== null}
                                                        <span class="sys-muted gs-neuro-tendencia-numero">
                                                            Δ {funcao.tendencia.delta > 0 ? '+' : ''}{funcao.tendencia.delta} p.p.
                                                            {#if funcao.tendencia.inclinacao !== null && funcao.tendencia.valido}
                                                                · {funcao.tendencia.inclinacao > 0 ? '+' : ''}{funcao.tendencia.inclinacao} p.p./tentativa
                                                            {/if}
                                                            · {funcao.tendencia.pontos} tentativa(s)
                                                            · {funcao.tendencia.base === 'ajustado' ? 'ajustado (Rasch)' : 'bruto'}
                                                        </span>
                                                    {:else}
                                                        <span class="sys-muted gs-neuro-tendencia-numero">1 tentativa</span>
                                                    {/if}
                                                {/if}
                                            </td>
                                            <td>
                                                {#if funcao.medida}
                                                    <div class="gs-neuro-acoes">
                                                        <button type="button"
                                                            class="sys-botao sys-botao-fantasma sys-botao-xs"
                                                            aria-pressed={funcaoAtual?.id === funcao.id}
                                                            onclick={() => (funcaoId = funcao.id)}>
                                                            Histórico
                                                        </button>
                                                        <button type="button"
                                                            class="sys-botao sys-botao-fantasma sys-botao-xs"
                                                            onclick={() => abrirEvidencias(funcao.id)}>
                                                            Evidências
                                                        </button>
                                                    </div>
                                                {/if}
                                            </td>
                                        </tr>
                                    {/each}
                                </tbody>
                            </table>
                        </div>

                        {#if funcaoAtual}
                            <h4 class="gs-neuro-subtitulo">Histórico da função: {funcaoAtual.codigo}</h4>
                            <p class="sys-muted gs-neuro-nota">
                                {funcaoAtual.questoes} questão(ões) classificada(s) em {funcaoAtual.serie.length} tentativa(s);
                                {funcaoAtual.ajustados} com ajuste pela dificuldade.
                            </p>
                            {#if funcaoAtual.serie.length === 0}
                                <p class="sys-vazio">A função ainda não foi mobilizada em nenhuma tentativa do recorte.</p>
                            {:else}
                                <div class="gs-neuro-toggle" role="group" aria-label="Base do histórico da função">
                                    <button type="button" class="sys-botao sys-botao-fantasma sys-botao-xs"
                                        aria-pressed={baseGrafico === 'ajustado'}
                                        onclick={() => (baseGrafico = 'ajustado')}>
                                        Ajustado pela dificuldade
                                    </button>
                                    <button type="button" class="sys-botao sys-botao-fantasma sys-botao-xs"
                                        aria-pressed={baseGrafico === 'bruto'}
                                        onclick={() => (baseGrafico = 'bruto')}>
                                        Acerto bruto
                                    </button>
                                </div>
                                <LineChart
                                    series={seriesFuncao}
                                    aoClicarPonto={clicarPonto}
                                    sufixo={baseGrafico === 'ajustado' ? ' p.p.' : '%'}
                                    min={baseGrafico === 'ajustado' ? null : 0}
                                    max={baseGrafico === 'ajustado' ? null : 100}
                                    ariaLabel={`${baseGrafico === 'ajustado' ? 'Resíduo ajustado pela dificuldade, com a linha do erro-padrão' : 'Acerto bruto'} da função ${funcaoAtual.codigo} por tentativa`}
                                />
                                {#if baseGrafico === 'ajustado'}
                                    <p class="sys-muted gs-neuro-nota">
                                        A linha tracejada é o <strong>erro-padrão do resíduo</strong> de cada
                                        tentativa: diferenças entre pontos menores que essa faixa não
                                        sustentam leitura de mudança. Passe o mouse no ponto para ver o
                                        acerto bruto, o resíduo e o EP.
                                    </p>
                                {/if}
                            {/if}
                        {/if}
                    {/if}
                </div>
            </section>

            {#if carregandoEvidencias || erroEvidencias || evidencias}
                <section class="sys-cartao" aria-labelledby="gs-neuro-evidencias" tabindex="-1"
                    bind:this={secaoEvidencias}>
                    <div class="sys-cartao-corpo">
                        <h3 class="sys-cartao-titulo" id="gs-neuro-evidencias">
                            Evidências{evidencias ? ` — ${evidencias.funcao.codigo}` : ''}
                        </h3>
                        {#if carregandoEvidencias}
                            <p class="sys-muted" role="status" aria-busy="true">Carregando as evidências…</p>
                        {:else if erroEvidencias}
                            <Alerta tom="erro" papel="alert">{erroEvidencias}</Alerta>
                        {:else if evidencias}
                            <p class="sys-muted gs-neuro-nota">
                                Função: <strong>{evidencias.funcao.codigo}</strong>
                                {#if evidencias.funcao.sigla}· {evidencias.funcao.sigla}{/if}
                                · acerto acumulado {evidencias.funcao.percentual}% em
                                {evidencias.funcao.questoes} resposta(s) ·
                                {evidencias.resumo.tentativas} ocasião(ões) ·
                                {evidencias.resumo.erros} erro(s) no total
                            </p>
                            <p class="sys-muted gs-neuro-nota">
                                A ocasião é a tentativa com o diário de instrução do dia ou do dia
                                anterior ({evidencias.resumo.janela} dia de janela):
                                {evidencias.resumo.ocasioescomdiario} de
                                {evidencias.resumo.tentativas} têm diário. “Sem registro no dia”
                                não é “sem condição”.
                            </p>
                            <Alerta tom="info" papel="status">
                                Isto é um indício para investigação. Não constitui diagnóstico da
                                função cognitiva.
                            </Alerta>
                            <div class="gs-neuro-chips" role="group" aria-label="Filtros das evidências">
                                <button type="button" class="sys-botao sys-botao-fantasma sys-botao-xs"
                                    aria-pressed={modoEvidencia === 'todas'}
                                    onclick={() => (modoEvidencia = 'todas')}>Todas as ocasiões</button>
                                <button type="button" class="sys-botao sys-botao-fantasma sys-botao-xs"
                                    aria-pressed={modoEvidencia === 'semmarcador'}
                                    onclick={() => (modoEvidencia = 'semmarcador')}>
                                    Só sem fatores desfavoráveis
                                </button>
                                <button type="button" class="sys-botao sys-botao-fantasma sys-botao-xs"
                                    aria-pressed={modoEvidencia === 'erros'}
                                    onclick={() => (modoEvidencia = 'erros')}>Só erros</button>
                                <button type="button" class="sys-botao sys-botao-fantasma sys-botao-xs"
                                    aria-pressed={modoEvidencia === 'acertos'}
                                    onclick={() => (modoEvidencia = 'acertos')}>Só acertos</button>
                                <button type="button" class="sys-botao sys-botao-fantasma sys-botao-xs"
                                    aria-pressed={somenteFuncao}
                                    onclick={() => (somenteFuncao = !somenteFuncao)}>Só itens desta função</button>
                                {#if tentativaEvidencia}
                                    <button type="button" class="sys-botao sys-botao-fantasma sys-botao-xs"
                                        onclick={() => (tentativaEvidencia = 0)}>
                                        Tentativa {tentativaAtual ? dataCurta(tentativaAtual.time) : `#${tentativaEvidencia}`}
                                        {tentativaAtual ? `· ${tentativaAtual.quiz}` : ''} — limpar
                                    </button>
                                {/if}
                                {#each evidencias.resumo.marcadores as marcador (marcador)}
                                    <button type="button" class="sys-botao sys-botao-fantasma sys-botao-xs"
                                        aria-pressed={marcadorEvidencia === marcador}
                                        onclick={() => {
                                            marcadorEvidencia = marcadorEvidencia === marcador ? '' : marcador;
                                            modoEvidencia = 'todas';
                                        }}>
                                        {marcador}
                                    </button>
                                {/each}
                            </div>
                            <ul class="gs-neuro-resumo-evidencias" role="status">
                                <li><strong>{resumoEvidencias.respostas}</strong> resposta(s)</li>
                                <li><strong>{resumoEvidencias.erros}</strong> erro(s)</li>
                                <li><strong>{resumoEvidencias.acertos}</strong> acerto(s)</li>
                                <li><strong>{resumoEvidencias.ocasioes}</strong> ocasião(ões)</li>
                                <li>
                                    <strong>{resumoEvidencias.ocasioeslimpascomerro}</strong>
                                    ocasião(ões) sem marcador com erro
                                </li>
                            </ul>
                            {#if resumoEvidencias.recorrentes.length > 0}
                                <p class="sys-muted gs-neuro-nota">
                                    Itens mais recorrentes no erro:
                                    {resumoEvidencias.recorrentes
                                        .map((item) => `${item.nome} (${item.total}×)`)
                                        .join(' · ')}
                                </p>
                            {/if}
                            {#if evidenciasFiltradas.length === 0}
                                <p class="sys-vazio">Nenhuma evidência com os filtros atuais.</p>
                            {:else}
                                <div class="overflow-x-auto">
                                    <table class="sys-tabela">
                                        <thead>
                                            <tr>
                                                <th>Data</th>
                                                <th>Questionário</th>
                                                <th>Item</th>
                                                <th>Funções do item</th>
                                                <th>Acerto</th>
                                                <th>θ da tentativa</th>
                                                <th>Dificuldade (b)</th>
                                                <th>Resíduo (Rasch)</th>
                                                <th>Contexto da aula</th>
                                                <th>Diário</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {#each evidenciasFiltradas as linha (`${linha.tentativa}-${linha.questionid}`)}
                                                <tr class:gs-neuro-nucleo={linha.dicotomico === 0 && linha.semmarcador}>
                                                    <td class="gs-neuro-agora">{dataHora(linha.time)}</td>
                                                    <td>{linha.quiz}</td>
                                                    <td>
                                                        <button type="button" class="gs-neuro-item-botao"
                                                            aria-expanded={itemAberto === linha.questionid}
                                                            onclick={() => abrirItem(linha.questionid)}>
                                                            {linha.nome}
                                                        </button>
                                                        {#if !linha.nafuncao}
                                                            <Selo tom="neutro">fora da função</Selo>
                                                        {/if}
                                                    </td>
                                                    <td>{linha.funcoes.map((funcao) => funcao.codigo).join(' · ') || SEM_DATA}</td>
                                                    <td>
                                                        {linha.acerto}%
                                                        {#if linha.dicotomico === 0}
                                                            <Selo tom="erro">erro</Selo>
                                                        {:else}
                                                            <Selo tom="sucesso">acerto</Selo>
                                                        {/if}
                                                    </td>
                                                    <td>{linha.theta === null ? SEM_DATA : linha.theta.toFixed(2)}</td>
                                                    <td>{linha.dificuldade === null ? SEM_DATA : linha.dificuldade.toFixed(2)}</td>
                                                    <td>
                                                        {#if linha.residual === null}
                                                            {SEM_DATA}
                                                        {:else}
                                                            <span title={`Esperado pelo Rasch: ${linha.esperado}%`}>
                                                                {linha.residual > 0 ? '+' : ''}{linha.residual} p.p.
                                                            </span>
                                                        {/if}
                                                    </td>
                                                    <td>
                                                        {#if linha.marcadores.length > 0}
                                                            <ul class="gs-neuro-serie">
                                                                {#each linha.marcadores as marcador (marcador)}
                                                                    <li>{marcador}</li>
                                                                {/each}
                                                            </ul>
                                                        {:else if linha.temcontexto}
                                                            <span class="sys-muted">Sem marcador</span>
                                                        {:else}
                                                            <span class="sys-muted">Sem registro no dia</span>
                                                        {/if}
                                                    </td>
                                                    <td>
                                                        {#if linha.diario.length > 0}
                                                            <details class="gs-neuro-diario">
                                                                <summary>Ver</summary>
                                                                {#each linha.diario as diario (diario.id)}
                                                                    <p class="gs-neuro-diario-titulo">
                                                                        {diario.titulo || 'Diário de instrução'}
                                                                    </p>
                                                                    {#if diario.fatos.length > 0}
                                                                        <p>Fatos: {diario.fatos.join(', ')}</p>
                                                                    {/if}
                                                                    {#if diario.metodologias.length > 0}
                                                                        <p>Metodologias: {diario.metodologias.join(', ')}</p>
                                                                    {/if}
                                                                    {#if diario.observacao}
                                                                        <p class="sys-muted">{diario.observacao}</p>
                                                                    {/if}
                                                                {/each}
                                                            </details>
                                                        {:else}
                                                            <span class="sys-muted">{SEM_DATA}</span>
                                                        {/if}
                                                    </td>
                                                </tr>
                                                {#if itemAberto === linha.questionid}
                                                    <tr class="gs-neuro-item-linha">
                                                        <td colspan="10">
                                                            {#if carregandoItem}
                                                                <p class="sys-muted" role="status" aria-busy="true">
                                                                    Carregando o item…
                                                                </p>
                                                            {:else if erroItem}
                                                                <Alerta tom="erro" papel="alert">{erroItem}</Alerta>
                                                            {:else if detalheItem}
                                                                <p class="sys-muted gs-neuro-nota">
                                                                    {detalheItem.qtypename}
                                                                    {#if detalheItem.categoryname}· {detalheItem.categoryname}{/if}
                                                                </p>
                                                                <div class="gs-neuro-enunciado">
                                                                    {@html detalheItem.questiontext}
                                                                </div>
                                                                {#if detalheItem.answers.length > 0}
                                                                    <ul class="gs-neuro-alternativas">
                                                                        {#each detalheItem.answers as alternativa (alternativa.id)}
                                                                            <li class:gs-neuro-alternativa-correta={alternativa.correct}>
                                                                                <span class="gs-neuro-alternativa-texto">
                                                                                    {@html alternativa.text}
                                                                                </span>
                                                                                <span class="sys-muted gs-neuro-alternativa-peso">
                                                                                    {alternativa.percent}%
                                                                                    {#if alternativa.correct}· gabarito{/if}
                                                                                </span>
                                                                            </li>
                                                                        {/each}
                                                                    </ul>
                                                                {:else}
                                                                    <p class="sys-muted">
                                                                        Item sem alternativas cadastradas (resposta aberta).
                                                                    </p>
                                                                {/if}
                                                            {/if}
                                                        </td>
                                                    </tr>
                                                {/if}
                                            {/each}
                                        </tbody>
                                    </table>
                                </div>
                            {/if}
                            <div class="gs-rodape">
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm"
                                    onclick={() => (evidencias = null)}>Fechar evidências</button>
                            </div>
                        {/if}
                    </div>
                </section>
            {/if}

            <section class="sys-cartao" aria-labelledby="gs-neuro-desempenho">
                <div class="sys-cartao-corpo">
                    <h3 class="sys-cartao-titulo" id="gs-neuro-desempenho">
                        2. Desempenho nas avaliações
                    </h3>
                    <p class="sys-muted gs-neuro-nota">
                        {relatorio.usuario.nome} ({relatorio.usuario.username}) · {relatorio.tentativas.length} tentativa(s)
                        · {totalQuestoes} questão(ões) classificada(s)
                    </p>
                    {#if medidas.length === 0}
                        <p class="sys-vazio">
                            Nenhuma questão das tentativas está relacionada a uma função cognitiva no Classificador.
                        </p>
                    {:else}
                        <ul class="gs-neuro-barras">
                            {#each medidas as funcao (funcao.id)}
                                <li>
                                    <span class="gs-neuro-rotulo" title={funcao.nome}>{funcao.codigo}</span>
                                    <span class="gs-neuro-trilho" aria-hidden="true">
                                        <span class="gs-neuro-preenchida" style:width={`${funcao.percentual}%`}></span>
                                    </span>
                                    <span class="gs-neuro-valor">{funcao.percentual}%</span>
                                    <span class="sys-muted gs-neuro-questoes">{funcao.questoes} questão(ões)</span>
                                </li>
                            {/each}
                        </ul>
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

            <section class="sys-cartao" aria-labelledby="gs-neuro-evolucao-funcoes">
                <div class="sys-cartao-corpo">
                    <h3 class="sys-cartao-titulo" id="gs-neuro-evolucao-funcoes">
                        Acerto por função cognitiva ao longo do tempo
                    </h3>
                    <p class="sys-muted gs-neuro-nota">
                        Percentual de acerto de cada função cognitiva na data de término das                                        tentativas, dia a dia.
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

            <section class="sys-cartao" aria-labelledby="gs-neuro-sem-funcao">
                <div class="sys-cartao-corpo">
                    <h3 class="sys-cartao-titulo" id="gs-neuro-sem-funcao">
                        Questões ainda não classificadas por função cognitiva
                    </h3>
                    <p class="sys-muted gs-neuro-nota">
                        Estas questões foram respondidas, mas ainda não têm função cognitiva no
                        Classificador. Elas <strong>não</strong> entram nos percentuais por função —
                        classifique-as em Gestão › Itens avaliativos e atividades para
                        neuroaprendizagem para que apareçam nas camadas de desenvolvimento e contexto.
                    </p>
                    {#if questoesSemFuncao.length === 0}
                        <p class="sys-vazio">Todas as questões das tentativas do recorte estão classificadas por função cognitiva.</p>
                    {:else}
                        <div class="overflow-x-auto">
                            <table class="sys-tabela">
                                <thead>
                                    <tr><th>Questão</th><th>Tentativa</th><th>Acerto</th></tr>
                                </thead>
                                <tbody>
                                    {#each questoesSemFuncao as questao (questao.questionid)}
                                        <tr>
                                            <td>{questao.questionname}</td>
                                            <td>{questao.quiz} · {dataCurta(questao.time)}</td>
                                            <td>{questao.percentual}%</td>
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
                        <p class="sys-vazio">Nenhuma tentativa finalizada para este discente no recorte.</p>
                    {:else}
                        {#each relatorio.tentativas as tentativa (tentativa.id)}
                            <details class="gs-neuro-tentativa">
                                <summary>
                                    <span>{tentativa.quiz}</span>
                                    <span class="sys-muted gs-neuro-resumo">
                                        {tentativa.curso} · {dataCurta(tentativa.fim)}
                                        {#if tentativa.area} · {tentativa.area}{/if}
                                        {#if tentativa.nota !== null} · nota {tentativa.nota.toFixed(2)}{/if}
                                        {#if tentativa.naoclassificadas.length > 0}
                                            · {tentativa.naoclassificadas.length} sem função
                                        {/if}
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
                                {#if tentativa.naoclassificadas.length > 0}
                                    <h4 class="gs-neuro-subtitulo">Sem função cognitiva nesta tentativa</h4>
                                    <ul class="gs-neuro-sem-funcao">
                                        {#each tentativa.naoclassificadas as questao (questao.questionid)}
                                            <li>
                                                <span>{questao.questionname}</span>
                                                <span class="sys-muted">{questao.percentual}% · {questao.maxmark} ponto(s)</span>
                                            </li>
                                        {/each}
                                    </ul>
                                {/if}
                            </details>
                        {/each}
                    {/if}
                </div>
            </section>

            <section class="sys-cartao" aria-labelledby="gs-neuro-traco">
                <div class="sys-cartao-corpo">
                    <h3 class="sys-cartao-titulo" id="gs-neuro-traco">
                        Camada estável × camada momentânea: modelo de estado-traço
                    </h3>
                    <p class="sys-muted gs-neuro-nota">
                        O resíduo Rasch da função (em p.p.) é ajustado por
                        <strong>τ + γ·t + Σβ·marcador</strong>, ponderado pelo EP de cada
                        ocasião: <strong>τ</strong> é o nível estável da função (o que sobra
                        quando o dia ruim não contamina a leitura), <strong>γ</strong> a
                        evolução por ocasião e <strong>β</strong> o deslocamento momentâneo de
                        cada condição da aula. O ridge dos marcadores é escolhido por
                        validação cruzada sobre as ocasiões. Mínimos:
                        {relatorio.traco.minocasioes} ocasião(ões) com resíduo e EP para
                        estimar e {relatorio.traco.mincrescimento} para o termo de
                        crescimento. Tudo com banda de 95% — indício, não diagnóstico.
                    </p>
                    {#if !relatorio.funcoes.some((funcao) => funcao.traco?.valido)}
                        <p class="sys-vazio">
                            Nenhuma função tem {relatorio.traco.minocasioes} ocasiões com
                            resíduo ajustado e EP para separar traço e estado.
                        </p>
                    {:else}
                        <div class="overflow-x-auto">
                            <table class="sys-tabela">
                                <thead>
                                    <tr>
                                        <th>Função</th>
                                        <th class="gs-numero">τ (traço)</th>
                                        <th class="gs-numero">EP</th>
                                        <th class="gs-numero">Banda 95%</th>
                                        <th class="gs-numero">Crescimento</th>
                                        <th class="gs-numero">R²</th>
                                        <th class="gs-numero">Ocasiões</th>
                                        <th class="gs-numero">Ridge</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {#each relatorio.funcoes.filter((funcao) => funcao.traco?.valido) as funcao (funcao.id)}
                                        <tr>
                                            <td>{funcao.codigo} · {funcao.nome}</td>
                                            <td class="gs-numero">
                                                {funcao.traco.tau === null
                                                    ? SEM_DATA
                                                    : `${funcao.traco.tau > 0 ? '+' : ''}${funcao.traco.tau}`}
                                            </td>
                                            <td class="gs-numero">{funcao.traco.tau_ep ?? SEM_DATA}</td>
                                            <td class="gs-numero">
                                                {funcao.traco.tau_banda === null
                                                    ? SEM_DATA
                                                    : `±${funcao.traco.tau_banda}`}
                                            </td>
                                            <td class="gs-numero">
                                                {#if !funcao.traco.crescimento}
                                                    <span class="sys-muted">
                                                        sem termo (menos de {funcao.traco.mincrescimento})
                                                    </span>
                                                {:else if funcao.traco.tendencia === null}
                                                    {SEM_DATA}
                                                {:else}
                                                    {funcao.traco.tendencia > 0 ? '+' : ''}{funcao.traco.tendencia} p.p./ocasião
                                                    <span class="sys-muted">
                                                        (±{funcao.traco.tendencia_banda ?? SEM_DATA})
                                                    </span>
                                                {/if}
                                            </td>
                                            <td class="gs-numero">{funcao.traco.r2 ?? SEM_DATA}</td>
                                            <td class="gs-numero">{funcao.traco.ocasioes}</td>
                                            <td class="gs-numero">
                                                {funcao.traco.ridgefator === null
                                                    ? SEM_DATA
                                                    : `${funcao.traco.ridgefator}×`}
                                            </td>
                                        </tr>
                                    {/each}
                                </tbody>
                            </table>
                        </div>
                        {#if relatorio.funcoes.some((funcao) => funcao.traco?.marcadores.length)}
                            <h4 class="gs-passo-subtitulo">
                                Estado: efeito de cada condição, controlado o traço
                            </h4>
                            <div class="overflow-x-auto">
                                <table class="sys-tabela">
                                    <thead>
                                        <tr>
                                            <th>Função</th>
                                            <th>Marcador</th>
                                            <th class="gs-numero">β (p.p.)</th>
                                            <th class="gs-numero">EP</th>
                                            <th class="gs-numero">Banda 95%</th>
                                            <th class="gs-numero">Ocasiões</th>
                                            <th>Leitura</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {#each relatorio.funcoes.filter((funcao) => funcao.traco?.marcadores.length) as funcao (funcao.id)}
                                            {#each funcao.traco.marcadores as marcador (marcador.chave)}
                                                <tr>
                                                    <td>{funcao.sigla || funcao.codigo}</td>
                                                    <td>{marcador.rotulo}</td>
                                                    <td class="gs-numero">
                                                        {marcador.efeito > 0 ? '+' : ''}{marcador.efeito}
                                                    </td>
                                                    <td class="gs-numero">{marcador.ep ?? SEM_DATA}</td>
                                                    <td class="gs-numero">
                                                        {marcador.banda === null ? SEM_DATA : `±${marcador.banda}`}
                                                    </td>
                                                    <td class="gs-numero">{marcador.ocasioes}</td>
                                                    <td>
                                                        {#if marcador.significativo}
                                                            <Selo tom="erro">fora da banda</Selo>
                                                        {:else}
                                                            <Selo tom="neutro">dentro do ruído</Selo>
                                                        {/if}
                                                    </td>
                                                </tr>
                                            {/each}
                                        {/each}
                                    </tbody>
                                </table>
                            </div>
                            <p class="sys-muted gs-neuro-nota">
                                β negativo = a função rende menos do que o próprio traço prevê
                                naquela condição; positivo = a condição ajuda. O traço τ não é
                                recalculado por marcador: ele já é a leitura sem o efeito do
                                dia — por isso um erro num dia de sonolência não vira
                                conclusão sobre a função.
                            </p>
                        {/if}
                    {/if}
                </div>
            </section>

            <section class="sys-cartao" aria-labelledby="gs-neuro-contexto">
                <div class="sys-cartao-corpo">
                    <h3 class="sys-cartao-titulo" id="gs-neuro-contexto">
                        3. Condições contextuais
                    </h3>
                    <p class="sys-muted gs-neuro-nota">
                        Fatos observados e metodologias didáticas registrados nos diários de instrução
                        das ocasiões. A tentativa conta com o diário do próprio dia ou do dia anterior
                        ({relatorio.contexto.janela} dia(s) de janela).
                        {relatorio.contexto.ocasioescomcontexto} de {relatorio.contexto.ocasioes} ocasião(ões)
                        têm diário registrado — ocasião sem diário não é “sem condição”, é sem registro.
                    </p>
                    {#if relatorio.contexto.marcadores.length === 0}
                        <p class="sys-vazio">
                            Nenhum fato observado ou metodologia registrado nas ocasiões deste recorte.
                        </p>
                    {:else}
                        <div class="overflow-x-auto">
                            <table class="sys-tabela">
                                <thead>
                                    <tr><th>Tipo</th><th>Marcador</th><th>Ocasiões</th><th>Datas</th></tr>
                                </thead>
                                <tbody>
                                    {#each relatorio.contexto.marcadores as marcador (marcador.chave)}
                                        <tr>
                                            <td>
                                                <Selo tom="neutro">
                                                    {marcador.tipo === 'metodologia' ? 'Metodologia' : 'Fato observado'}
                                                </Selo>
                                            </td>
                                            <td>{marcador.rotulo}</td>
                                            <td>{marcador.ocasioes}</td>
                                            <td class="gs-neuro-agora">
                                                {marcador.dias.map((dia) => dataCurta(dia)).join(', ') || SEM_DATA}
                                            </td>
                                        </tr>
                                    {/each}
                                </tbody>
                            </table>
                        </div>
                        <p class="sys-muted gs-neuro-nota">
                        A comparação de acerto com e sem cada marcador, com o tamanho da amostra e a
                        banda de 95%, fica no <strong>Painel cognitivo integrado</strong> e, no
                        resíduo ajustado, na camada 4 abaixo: aqui a leitura é só das condições em
                        que a ocasião aconteceu.
                        </p>
                    {/if}
                </div>
            </section>

            <section class="sys-cartao" aria-labelledby="gs-neuro-residuos">
                <div class="sys-cartao-corpo">
                    <h3 class="sys-cartao-titulo" id="gs-neuro-residuos">
                        4. Camada momentânea: covariáveis contextuais (resíduo Rasch)
                    </h3>
                    <p class="sys-muted gs-neuro-nota">
                        O resíduo é o acerto observado menos o que o modelo previa para o θ da
                        tentativa e o b do item: controla a dificuldade da prova e a habilidade do
                        dia. Δ positivo = resíduo <strong>pior</strong> nas ocasiões com o marcador
                        (mais abaixo do esperado). Só entram ocasiões com diário registrado
                        ({relatorio.residuos.ocasioescomcontexto} de {relatorio.residuos.ocasioes}) —
                        ocasião sem diário não é “sem condição”. Cada lado precisa de
                        {relatorio.residuos.minrespostas} respostas; com o resíduo não há
                        recalibração (o modelo continua Rasch).
                    </p>
                    {#if linhasResiduo.length === 0}
                        <p class="sys-vazio">
                            Sem covarável comparável neste recorte: faltam ocasiões com diário ou
                            itens com b calibrado dos dois lados.
                        </p>
                    {:else}
                        <div class="overflow-x-auto">
                            <table class="sys-tabela">
                                <thead>
                                    <tr>
                                        <th>Marcador</th>
                                        <th>Função</th>
                                        <th class="gs-numero">Resíduo com</th>
                                        <th class="gs-numero">Resíduo sem</th>
                                        <th class="gs-numero">Δ</th>
                                        <th class="gs-numero">N com</th>
                                        <th class="gs-numero">N sem</th>
                                        <th class="gs-numero">EP</th>
                                        <th class="gs-numero">Banda 95%</th>
                                        <th>Leitura</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {#each linhasResiduo as linha (`${linha.marcador.chave}-${linha.funcao.id}`)}
                                        <tr>
                                            <td>
                                                <Selo tom="neutro">
                                                    {linha.marcador.tipo === 'metodologia' ? 'Metodologia' : 'Fato'}
                                                </Selo>
                                                {linha.marcador.rotulo}
                                            </td>
                                            <td>{linha.funcao.sigla || linha.funcao.nome}</td>
                                            <td class="gs-numero">
                                                {linha.funcao.com === null ? SEM_DATA : `${linha.funcao.com} p.p.`}
                                            </td>
                                            <td class="gs-numero">
                                                {linha.funcao.sem === null ? SEM_DATA : `${linha.funcao.sem} p.p.`}
                                            </td>
                                            <td class="gs-numero">
                                                {linha.funcao.delta === null
                                                    ? SEM_DATA
                                                    : `${linha.funcao.delta > 0 ? '+' : ''}${linha.funcao.delta} p.p.`}
                                            </td>
                                            <td class="gs-numero">{linha.funcao.ncom}</td>
                                            <td class="gs-numero">{linha.funcao.nsem}</td>
                                            <td class="gs-numero">{linha.funcao.erropadrao ?? SEM_DATA}</td>
                                            <td class="gs-numero">{linha.funcao.banda ?? SEM_DATA}</td>
                                            <td>
                                                {#if !linha.funcao.valido}
                                                    <span class="sys-muted">Amostra insuficiente</span>
                                                {:else if linha.funcao.significativo}
                                                    <Selo tom="erro">fora da banda</Selo>
                                                {:else}
                                                    <Selo tom="neutro">dentro do ruído</Selo>
                                                {/if}
                                            </td>
                                        </tr>
                                    {/each}
                                </tbody>
                            </table>
                        </div>
                        <p class="sys-muted gs-neuro-nota">
                            Isto é indício para investigação, não diagnóstico da função cognitiva.
                            Resíduo que persiste mesmo sem marcador desfavorável aponta para a
                            função; resíduo que só aparece com o marcador aponta para a condição da
                            aula. O detalhamento item a item fica no drill-down de evidências
                            (coluna <strong>Resíduo</strong>).
                        </p>
                    {/if}
                </div>
            </section>

            <section class="sys-cartao" aria-labelledby="gs-neuro-modelo">
                <div class="sys-cartao-corpo">
                    <h3 class="sys-cartao-titulo" id="gs-neuro-modelo">
                        5. Modelo com o contexto dentro (β por marcador)
                    </h3>
                    <p class="sys-muted gs-neuro-nota">
                        Rasch com a tendência do aluno na série (γ) e um deslocamento por marcador
                        (Σβ): o efeito de cada condição da aula em logits, com o <code>b</code> do
                        item como offset. β negativo = a condição puxa o desempenho para baixo. O EP
                        vem da inversa da informação (com o ridge de cada marcador) e a banda de
                        95% diz se o efeito passa do ruído amostral.
                    </p>
                    {#if !relatorio.modelo.identificavel}
                        <Alerta tom="aviso" papel="status">
                            Sem variação na composição dos marcadores entre as
                            {relatorio.modelo.ocasioes} ocasião(ões): o efeito de cada marcador
                            fica confundido com o nível do aluno e não é identificável.
                        </Alerta>
                    {:else}
                        <p class="sys-muted gs-neuro-nota">
                            {relatorio.modelo.ciclos} ciclo(s)
                            {relatorio.modelo.convergiu ? ', convergiu' : ', sem convergência'} ·
                            nível τ {relatorio.modelo.nivel} · tendência
                            {relatorio.modelo.tendencia} por série ·
                            {relatorio.modelo.respostas} resposta(s) no ajuste.
                        </p>
                        <p class="sys-muted gs-neuro-nota">
                            Ridge {relatorio.modelo.validacao.ridge.toFixed(2)}
                            {#if relatorio.modelo.validacao.dobras > 0}
                                escolhido por {relatorio.modelo.validacao.dobras} dobra(s) de
                                validação cruzada sobre as ocasiões
                                {#if relatorio.modelo.validacao.perda !== null}
                                    (log-loss {relatorio.modelo.validacao.perda.toFixed(2)})
                                {/if}
                            {:else}
                                padrão: poucas ocasiões para validar em dobras
                            {/if}. Mesma pena para todos os marcadores.
                            {#if relatorio.modelo.validacao.noborda}
                                Ridge na ponta da grade: efeito ainda instável, β como direção.
                            {/if}
                        </p>
                        {#if relatorio.modelo.marcadores.length === 0}
                            <p class="sys-vazio">Nenhum marcador contextual no recorte.</p>
                        {:else}
                            <div class="overflow-x-auto">
                                <table class="sys-tabela">
                                    <thead>
                                        <tr>
                                            <th>Marcador</th>
                                            <th>Origem</th>
                                            <th class="gs-numero">β (logits)</th>
                                            <th class="gs-numero">EP</th>
                                            <th class="gs-numero">Banda 95%</th>
                                            <th class="gs-numero">Efeito</th>
                                            <th class="gs-numero">Ocasiões</th>
                                            <th>Leitura</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {#each relatorio.modelo.marcadores as marcador (marcador.chave)}
                                            <tr>
                                                <td>{marcador.rotulo}</td>
                                                <td>
                                                    <Selo tom="neutro">
                                                        {marcador.tipo === 'metodologia' ? 'Metodologia' : 'Fato'}
                                                    </Selo>
                                                </td>
                                                <td class="gs-numero">{marcador.beta}</td>
                                                <td class="gs-numero">{marcador.erropadrao ?? SEM_DATA}</td>
                                                <td class="gs-numero">{marcador.banda ?? SEM_DATA}</td>
                                                <td class="gs-numero">
                                                    {marcador.efeitopp > 0 ? '+' : ''}{marcador.efeitopp} p.p.
                                                </td>
                                                <td class="gs-numero">{marcador.ocasioes}</td>
                                                <td>
                                                    {#if marcador.erropadrao === null}
                                                        <span class="sys-muted">Sem EP</span>
                                                    {:else if marcador.significativo}
                                                        <Selo tom="erro">fora da banda</Selo>
                                                    {:else}
                                                        <Selo tom="neutro">dentro do ruído</Selo>
                                                    {/if}
                                                </td>
                                            </tr>
                                        {/each}
                                    </tbody>
                                </table>
                            </div>
                        {/if}
                    {/if}
                </div>
            </section>

            <section class="sys-cartao" aria-labelledby="gs-neuro-parecer-cognitivo">
                <div class="sys-cartao-corpo">
                    <h3 class="sys-cartao-titulo" id="gs-neuro-parecer-cognitivo">
                        Parecer cognitivo (indício + leitura do professor)
                    </h3>
                    <p class="sys-muted gs-neuro-nota">
                        O sistema preenche as evidências e o tipo de indício; a interpretação é
                        sempre do professor. Isto é um indício para investigação — não constitui
                        diagnóstico da função cognitiva, e nenhum rótulo de déficit é emitido.
                    </p>
                    <label class="gs-campo">
                        <span class="sys-label">Função ou visão geral</span>
                        <select class="sys-selecao" bind:value={funcaoParecer}
                            onchange={carregarEvidenciasCognitivas}>
                            <option value={0}>Visão geral do estudante</option>
                            {#each relatorio.funcoes as funcao (funcao.id)}
                                <option value={funcao.id}>{funcao.codigo} · {funcao.nome}</option>
                            {/each}
                        </select>
                    </label>

                    {#if carregandoEvidenciasParecer}
                        <p class="sys-muted" role="status" aria-busy="true">Carregando as evidências…</p>
                    {:else if !evidenciasCognitivas}
                        <p class="sys-vazio">
                            Escolha a função para ver as evidências que sustentam o parecer.
                        </p>
                    {:else}
                        <p class="gs-neuro-parecer-topo">
                            <Selo
                                tom={evidenciasCognitivas.indicio.tipo === 'persistente' ? 'erro' : 'neutro'}
                            >
                                {evidenciasCognitivas.escopo === 'geral'
                                    ? 'Visão geral'
                                    : ROTULOS_INDICIO[evidenciasCognitivas.indicio.tipo]}
                            </Selo>
                            <span class="sys-muted">Evidências do painel cognitivo</span>
                        </p>

                        {#if evidenciasCognitivas.escopo === 'geral' && evidenciasCognitivas.resumo_geral}
                            <h4 class="gs-passo-subtitulo">Visão geral do estudante</h4>
                            <p>
                                {evidenciasCognitivas.resumo_geral.tentativas} tentativa(s), acerto
                                geral de {formatarParecer(evidenciasCognitivas.resumo_geral.percentual)},
                                {evidenciasCognitivas.resumo_geral.funcoesmedidas} função(ões)
                                medida(s) e {evidenciasCognitivas.resumo_geral.indicios}
                                indício(s) no painel.
                            </p>
                        {:else if evidenciasCognitivas.resumo_funcao}
                            {@const funcao = evidenciasCognitivas.resumo_funcao}
                            {@const indicio = evidenciasCognitivas.indicio}
                            {#if indicio.tipo === 'persistente'}
                                <h4 class="gs-passo-subtitulo">
                                    Função {funcao.sigla} com indício persistente
                                </h4>
                                <p>
                                    O acerto em {funcao.nome} ficou em
                                    {formatarParecer(funcao.percentual)}, abaixo da média geral do
                                    estudante ({formatarParecer(funcao.percentual_global_estudante)}),
                                    mesmo em ocasiões sem marcadores desfavoráveis registrados
                                    (N = {indicio.nsem} respostas em {funcao.ocasioes} ocasiões).
                                    {#if funcao.tendencia.delta !== null && funcao.tendencia.delta < 0 && funcao.tendencia.valido}
                                        A série apresenta tendência de queda
                                        ({funcao.tendencia.delta.toFixed(1).replace('.', ',')} p.p.).
                                    {/if}
                                </p>
                            {:else if indicio.tipo === 'situacional'}
                                <h4 class="gs-passo-subtitulo">
                                    Influência de {indicio.marcador} em {funcao.sigla}
                                </h4>
                                <p>
                                    O acerto em {funcao.nome} foi
                                    {(indicio.delta ?? 0).toFixed(1).replace('.', ',')} p.p. menor
                                    nas ocasiões com {indicio.marcador}
                                    ({formatarParecer(indicio.com)}, N = {indicio.ncom}) do que nas
                                    ocasiões sem esse marcador ({formatarParecer(indicio.sem)},
                                    N = {indicio.nsem}). A diferença supera o limiar e a banda de
                                    incerteza da amostra.
                                </p>
                            {:else if indicio.tipo === 'sem-dados'}
                                <h4 class="gs-passo-subtitulo">
                                    Dados insuficientes em {funcao.sigla}
                                </h4>
                                <p>
                                    Ainda não há respostas suficientes para avaliar {funcao.nome}
                                    (mínimo: {indicio.minfuncao} respostas por função; para
                                    comparação contextual: {indicio.minrespostaslado} por lado e
                                    {indicio.minocasioes} ocasiões sem marcador).
                                </p>
                            {:else}
                                <h4 class="gs-passo-subtitulo">Sem indício em {funcao.sigla}</h4>
                                <p>
                                    A função {funcao.nome} não apresenta diferença relevante em
                                    relação à média do estudante nem associação significativa com os
                                    marcadores de contexto registrados (amostra dentro dos mínimos).
                                </p>
                            {/if}
                            <p class="sys-muted gs-neuro-nota">
                                Indício baseado em N = {indicio.nsem} resposta(s); diferenças dentro
                                da banda de 95% são tratadas como ruído da amostra. Ocorrência sem
                                diário de instrução não entra na comparação e não é lida como “sem
                                sonolência”.
                            </p>

                            {#if evidenciasCognitivas.modelo.estado_traco?.valido}
                                {@const traco = evidenciasCognitivas.modelo.estado_traco}
                                <p class="sys-muted gs-neuro-nota">
                                    Traço estimado (τ): {formatarParecer(traco.tau)} ±
                                    {formatarParecer(traco.tau_banda)} em
                                    {traco.ocasioes} ocasião(ões) com diário
                                    {#if traco.tendencia !== null}
                                        · crescimento {traco.tendencia.toFixed(1).replace('.', ',')} p.p. por
                                        ocasião (±{formatarParecer(traco.tendencia_banda)})
                                    {/if}.
                                </p>
                            {/if}

                            {#if evidenciasCognitivas.comparacoes_contextuais.length > 0}
                                <div class="overflow-x-auto">
                                    <table class="sys-tabela">
                                        <thead>
                                            <tr>
                                                <th>Marcador</th>
                                                <th class="gs-numero">Com</th>
                                                <th class="gs-numero">Sem</th>
                                                <th class="gs-numero">Δ</th>
                                                <th class="gs-numero">N com</th>
                                                <th class="gs-numero">N sem</th>
                                                <th class="gs-numero">Banda 95%</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {#each evidenciasCognitivas.comparacoes_contextuais as comparacao (comparacao.chave)}
                                                <tr>
                                                    <td>{comparacao.rotulo}</td>
                                                    <td class="gs-numero">{formatarParecer(comparacao.com)}</td>
                                                    <td class="gs-numero">{formatarParecer(comparacao.sem)}</td>
                                                    <td class="gs-numero">
                                                        {comparacao.delta === null
                                                            ? SEM_DATA
                                                            : `${comparacao.delta > 0 ? '+' : ''}${comparacao.delta} p.p.`}
                                                    </td>
                                                    <td class="gs-numero">{comparacao.ncom}</td>
                                                    <td class="gs-numero">{comparacao.nsem}</td>
                                                    <td class="gs-numero">
                                                        {comparacao.banda === null ? SEM_DATA : `±${comparacao.banda}`}
                                                    </td>
                                                </tr>
                                            {/each}
                                        </tbody>
                                    </table>
                                </div>
                            {/if}
                        {/if}

                        {#if podeGerir}
                            <form class="gs-campos" onsubmit={pedirSalvarParecerCognitivo}>
                                <label class="gs-campo">
                                    <span class="sys-label">Interpretação do professor (obrigatória)</span>
                                    <textarea class="sys-area-texto" rows="5"
                                        bind:value={interpretacaoParecer}
                                        placeholder="Escreva a leitura do professor — nunca um diagnóstico."
                                    ></textarea>
                                </label>
                                <fieldset class="gs-campos">
                                    <legend class="sys-label">
                                        Encaminhamento sugerido (opcional, editável)
                                    </legend>
                                    {#each Object.entries(ROTULOS_ENCAMINHAMENTO) as [codigo, rotulo] (codigo)}
                                        <label class="gs-neuro-check">
                                            <input type="checkbox" value={codigo}
                                                checked={encaminhamentosParecer.includes(codigo)}
                                                onchange={(evento) => alternarEncaminhamento(codigo, evento.currentTarget.checked)} />
                                            <span>{rotulo}</span>
                                        </label>
                                    {/each}
                                    {#if encaminhamentosParecer.includes('outro')}
                                        <input type="text" class="sys-campo" maxlength="255"
                                            bind:value={outroParecer}
                                            placeholder="Descreva o outro encaminhamento" />
                                    {/if}
                                </fieldset>
                                <label class="gs-campo">
                                    <span class="sys-label">Registrar como</span>
                                    <select class="sys-selecao" bind:value={statusParecer}>
                                        <option value="publicado">Publicado (entra no histórico do discente)</option>
                                        <option value="rascunho">Rascunho (só você vê)</option>
                                    </select>
                                </label>
                                {#if erroParecerCognitivo}
                                    <Alerta tom="erro" papel="alert">{erroParecerCognitivo}</Alerta>
                                {/if}
                                {#if avisoParecerCognitivo}
                                    <Alerta tom="sucesso" papel="status">{avisoParecerCognitivo}</Alerta>
                                {/if}
                                <div class="gs-rodape">
                                    {#if editandoParecer}
                                        <button type="button" class="sys-botao sys-botao-fantasma"
                                            onclick={limparParecerCognitivo}>Cancelar edição</button>
                                    {/if}
                                    <button type="submit" class="sys-botao sys-botao-primario"
                                        disabled={salvandoParecerCognitivo}
                                        aria-busy={salvandoParecerCognitivo}>
                                        {salvandoParecerCognitivo ? 'Salvando…' : 'Salvar parecer'}
                                    </button>
                                </div>
                            </form>
                        {/if}
                    {/if}

                    {#if pareceresCognitivos.length === 0}
                        <p class="sys-vazio">
                            Nenhum parecer cognitivo registrado para este discente.
                        </p>
                    {:else}
                        <ul class="gs-neuro-parecer-lista">
                            {#each pareceresCognitivos as parecer (parecer.id)}
                                <li class="sys-cartao">
                                    <div class="sys-cartao-corpo">
                                        <p class="gs-neuro-parecer-topo">
                                            <Selo tom="neutro">
                                                {ROTULOS_INDICIO[parecer.tipoindicio] ?? parecer.tipoindicio}
                                            </Selo>
                                            <strong>
                                                {parecer.funcaoid === 0
                                                    ? 'Visão geral'
                                                    : `${parecer.funcaosigla} · ${parecer.funcaonome}`}
                                            </strong>
                                            <span class="sys-muted">{parecer.status}</span>
                                            <span class="sys-muted">
                                                {parecer.autor} ·
                                                {parecer.timemodified ? dataCurta(parecer.timemodified) : SEM_DATA}
                                            </span>
                                        </p>
                                        <p class="gs-neuro-parecer-texto">{parecer.interpretacao}</p>
                                        {#if parecer.encaminhamentos.length > 0}
                                            <p class="sys-muted">
                                                Encaminhamento:
                                                {parecer.encaminhamentos
                                                    .map((codigo) => ROTULOS_ENCAMINHAMENTO[codigo] ?? codigo)
                                                    .join('; ')}{parecer.encaminhamentooutro
                                                    ? ` — ${parecer.encaminhamentooutro}`
                                                    : ''}
                                            </p>
                                        {/if}
                                        {#if podeGerir}
                                            <div class="gs-neuro-acoes">
                                                <button type="button"
                                                    class="sys-botao sys-botao-fantasma sys-botao-sm"
                                                    onclick={() => editarParecerCognitivo(parecer)}>Editar</button>
                                                {#if parecer.status !== 'publicado'}
                                                    <button type="button"
                                                        class="sys-botao sys-botao-fantasma sys-botao-sm"
                                                        onclick={() => pedirAcaoParecer(parecer, 'publicar')}>Publicar</button>
                                                {/if}
                                                <button type="button"
                                                    class="sys-botao sys-botao-fantasma sys-botao-sm"
                                                    onclick={() => pedirAcaoParecer(parecer, 'arquivar')}>Arquivar</button>
                                                <button type="button"
                                                    class="sys-botao sys-botao-fantasma sys-botao-sm"
                                                    onclick={() => pedirAcaoParecer(parecer, 'excluir')}>Excluir</button>
                                            </div>
                                        {/if}
                                    </div>
                                </li>
                            {/each}
                        </ul>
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
            <p class="sys-muted">Desenvolvimento cognitivo, desempenho nas avaliações e condições contextuais.</p>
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
                <p class="sys-muted">Desenvolvimento cognitivo, desempenho nas avaliações e condições contextuais.</p>
            </div>
            <button type="button" class="sys-botao sys-botao-fantasma sys-botao-sm" onclick={fechar}>Fechar</button>
        </div>
        <div class="sys-painel-corpo gs-relatorio">
            {@render corpo()}
        </div>
    </div>
{/if}

<DialogoConfirmacao
    aberto={confirmandoTri}
    titulo="Calibrar os itens (TRI)"
    mensagem={`Recalibrar ${nomeConjuntoTri} regrava o b dos itens e o θ das tentativas concluídas do conjunto, e o ajuste desta série passa a usá-los. A ação entra na trilha de auditoria.`}
    textoConfirmar="Calibrar"
    aoConfirmar={calibrarTri}
    aoCancelar={() => (confirmandoTri = false)}
/>

<DialogoConfirmacao
    aberto={confirmandoParecer}
    titulo="Salvar parecer"
    mensagem={`Confirmar o parecer de "${relatorio?.usuario.nome ?? ''}"? A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={salvarParecer}
    aoCancelar={() => (confirmandoParecer = false)}
/>

<DialogoConfirmacao
    aberto={confirmandoCognitivo}
    titulo={acaoParecer === 'salvar'
        ? 'Salvar parecer cognitivo'
        : acaoParecer === 'publicar'
            ? 'Publicar parecer cognitivo'
            : acaoParecer === 'arquivar'
                ? 'Arquivar parecer cognitivo'
                : 'Excluir parecer cognitivo'}
    mensagem={acaoParecer === 'excluir'
        ? 'O parecer e as revisões dele serão apagados. A exclusão entra na trilha de auditoria.'
        : acaoParecer === 'arquivar'
            ? 'O parecer sai das listagens ativas e fica na trilha de auditoria.'
            : 'A interpretação é do professor e a gravação entra na trilha de auditoria.'}
    textoConfirmar={acaoParecer === 'salvar'
        ? 'Salvar'
        : acaoParecer === 'publicar'
            ? 'Publicar'
            : acaoParecer === 'arquivar'
                ? 'Arquivar'
                : 'Excluir'}
    aoConfirmar={confirmarAcaoParecer}
    aoCancelar={() => (confirmandoCognitivo = false)}
/>

<style>
    .gs-neuro-acoes {
        display: flex;
        flex-wrap: wrap;
        gap: 0.25rem;
    }

    .gs-neuro-item-botao {
        padding: 0;
        border: 0;
        background: none;
        font: inherit;
        color: var(--sys-brand);
        text-align: left;
        text-decoration: underline;
        cursor: pointer;
    }

    .gs-neuro-item-botao:focus-visible {
        outline: 2px solid var(--sys-acento);
        outline-offset: 2px;
    }

    .gs-neuro-item-linha > td {
        background: var(--color-base-200);
    }

    .gs-neuro-enunciado {
        margin: 0.25rem 0 0.5rem;
        font-size: 0.85rem;
    }

    .gs-neuro-enunciado :global(p) {
        margin: 0 0 0.35rem;
    }

    .gs-neuro-alternativas {
        display: flex;
        flex-direction: column;
        gap: 0.25rem;
        list-style: none;
        margin: 0;
        padding: 0;
        font-size: 0.82rem;
    }

    .gs-neuro-alternativas li {
        display: flex;
        flex-wrap: wrap;
        justify-content: space-between;
        gap: 0.35rem 0.75rem;
        padding: 0.25rem 0.5rem;
        border-left: 3px solid var(--color-base-300);
    }

    .gs-neuro-alternativa-correta {
        border-left-color: var(--color-success);
        background: color-mix(in oklab, var(--color-success) 8%, transparent);
    }

    .gs-neuro-alternativa-peso {
        font-size: 0.75rem;
        white-space: nowrap;
    }

    .gs-neuro-chips {
        display: flex;
        flex-wrap: wrap;
        gap: 0.35rem;
        margin: 0.5rem 0;
    }

    .gs-neuro-resumo-evidencias {
        display: flex;
        flex-wrap: wrap;
        gap: 0.35rem 1.1rem;
        list-style: none;
        margin: 0.5rem 0;
        padding: 0;
        font-size: 0.82rem;
    }

    /* Núcleo da persistência: erro numa ocasião com diário e sem marcador. */
    .gs-neuro-nucleo {
        background: color-mix(in oklab, var(--color-error) 8%, transparent);
        box-shadow: inset 3px 0 0 var(--color-error);
    }

    .gs-neuro-diario summary {
        cursor: pointer;
        font-weight: 650;
        color: var(--sys-texto);
    }

    .gs-neuro-diario p {
        margin: 0.25rem 0 0;
        font-size: 0.78rem;
    }

    .gs-neuro-diario-titulo {
        font-weight: 650;
    }

    .gs-neuro-toggle {
        display: flex;
        flex-wrap: wrap;
        gap: 0.35rem;
        margin: 0 0 0.5rem;
    }

    .gs-neuro-filtros {
        display: flex;
        flex-wrap: wrap;
        gap: 0.6rem 1rem;
        margin-bottom: 0.5rem;
    }

    .gs-neuro-nota {
        margin: 0 0 0.6rem;
        font-size: 0.82rem;
    }

    .gs-neuro-subtitulo {
        margin: 1rem 0 0.35rem;
        font-size: 0.9rem;
        font-weight: 650;
        color: var(--sys-texto);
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

    .gs-neuro-tendencia-numero {
        font-size: 0.72rem;
        white-space: nowrap;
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

    .gs-neuro-sem-funcao {
        display: flex;
        flex-direction: column;
        gap: 0.3rem;
        list-style: none;
        margin: 0.35rem 0 0;
        padding: 0;
        font-size: 0.8rem;
    }

    .gs-neuro-sem-funcao li {
        display: flex;
        flex-wrap: wrap;
        justify-content: space-between;
        gap: 0.35rem 0.75rem;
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
