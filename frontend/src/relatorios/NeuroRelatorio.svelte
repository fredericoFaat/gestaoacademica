<script lang="ts">
    import { Table, TableBodyRow } from 'flowbite-svelte';
    /**
     * Perfil cognitivo do discente: leitura **estado × traço** por função.
     *
     * A tela responde a uma pergunta por função cognitiva: a dificuldade é
     * **prolongada** (traço), **momentânea** (estado), **inconclusiva**, **sem
     * dificuldade** ou faltam dados? A conta é de `perfil_cognitivo` (servidor):
     *
     * - a régua é a TRI (Rasch), com o `b` calibrado de cada item — a calibração
     *   fica no cartão próprio, para quem tem `manage`;
     * - a referência da função é a habilidade geral do discente **sem** os itens
     *   dela (θ₋f); o resíduo de cada ocasião é o acerto observado menos o
     *   esperado para essa habilidade;
     * - o modelo de estado-traço separa o **traço** (nível estável, tendência e
     *   nível atual) do **estado** (desvio de cada ocasião), com episódio pelo
     *   teste exato e Bonferroni;
     * - os fatos observados e as metodologias didáticas dos diários de instrução e
     *   as legendas dos registros dos diários de rotina que alcançam o estudante
     *   entram como condições da aula sobre o estado (ocasião sem diário fica fora
     *   dos dois lados).
     *
     * O drill-down abre resposta a resposta com o mesmo esperado da leitura. Os
     * pareceres são do professor (`cognitivo_parecer` e `_neuro_parecer`); nada
     * aqui é diagnóstico clínico.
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
    // O drill-down mostra o mesmo item do classificador: as fórmulas em TeX do
    // banco de questões viram MathML antes de entrar na tela (lib/tex).
    import { renderizarTex } from '../lib/tex';
    import type { SerieLinha } from '../lib/graficos/types';
    import CartaoPainel from './dashboard/CartaoPainel.svelte';
    import MapaFuncoesCognitivas from './MapaFuncoesCognitivas.svelte';
    import CompatibilidadeConfiguracoes from './CompatibilidadeConfiguracoes.svelte';
    import OrientacaoPedagogica from './OrientacaoPedagogica.svelte';
    import AvaliacoesFormularioCard from './AvaliacoesFormulario.svelte';
    import RadarChart from '../lib/graficos/RadarChart.svelte';
    import type { SerieRadar } from '../lib/graficos/types';
    import {
        AwardOutline, BookOpenOutline, BrainOutline, CalendarMonthOutline, ChartLineUpOutline, CheckCircleOutline,
        CheckOutline, ChevronRightOutline, DownloadOutline, ExclamationCircleOutline, FileLinesOutline, HomeOutline,
        LayersOutline, PenOutline, QuestionCircleOutline, UserCircleOutline, UsersGroupOutline, UsersOutline,
    } from 'flowbite-svelte-icons';
    import {
        ROTULOS_FAIXA, TONS_FAIXA,
        type AvaliacoesFormulario, type Compatibilidade, type ConfiguracaoCompatibilidade, type MapaFuncoes,
        type Orientacao,
    } from './mapaFuncoes';

    let {
        config,
        podeGerir,
        naPagina = false,
        aoFechar = () => {},
        alvoEvidencia = null,
        aoConsumirAlvo = () => {},
        somenteVisaoGeral = false,
        courseid = 0,
        proprio = 0,
    }: {
        config: ConfigApp;
        podeGerir: boolean;
        /**
         * Na página do Relatório detalhado: sem drawer, fundo, Fechar nem foco
         * preso — a navegação da página continua disponível.
         */
        naPagina?: boolean;
        aoFechar?: () => void;
        /** Estudante + função pedidos de fora: abre a análise e o drill-down. */
        alvoEvidencia?: { userid: number; funcaoid: number } | null;
        /** Consome o alvo, para reabrir a seção não repetir o drill-down. */
        aoConsumirAlvo?: () => void;
        /** Só a aba Visão geral, sem as outras abas nem os links para elas (`PerfilEmbutido`). */
        somenteVisaoGeral?: boolean;
        /** Curso do Moodle: o seletor lista só os discentes matriculados nele. */
        courseid?: number;
        /** Perfil do próprio usuário (discente): sem seletor, abre direto nele. */
        proprio?: number;
    } = $props();

    // ---------------------------------------------------------------- tipos

    type Categoria = 'prolongada' | 'momentanea' | 'inconclusiva' | 'sem-dificuldade' | 'insuficiente';
    type TipoIndicioCognitivo = 'persistente' | 'situacional' | 'sem-indicio' | 'sem-dados';

    interface Usuario {
        id: number;
        nome: string;
        username: string;
    }

    interface Nivel {
        valor: number;
        ep: number;
        banda: number;
        superior: number;
        inferior: number;
    }

    interface Criterio {
        chave: 'nivel' | 'banda' | 'persistencia' | 'episodios' | 'condicoes' | 'descartada';
        atendido: boolean;
        valor: number;
    }

    /** Ponto da série: uma ocasião (tentativa) em que a função apareceu. */
    interface Ponto {
        tentativa: number;
        time: number;
        quiz: string;
        bruto: number | null;
        itens: number;
        residuo: number | null;
        ep: number | null;
        n: number;
        registro: boolean;
        rotulos: string[];
        quedageral: boolean;
        traco: number | null;
        estado: number | null;
        z: number | null;
        p: number | null;
        episodio: boolean;
    }

    interface Episodio {
        tentativa: number;
        time: number;
        quiz: string;
        residuo: number;
        estado: number;
        ep: number;
        p: number;
        registro: boolean;
        rotulos: string[];
        quedageral: boolean;
    }

    /** Condição da aula: contraste do estado com e sem o marcador. */
    interface Condicao {
        chave: string;
        rotulo: string;
        tipo: 'fato' | 'metodologia' | 'rotina';
        efeito: number | null;
        ep: number | null;
        banda: number | null;
        p: number | null;
        com: number;
        sem: number;
        valido: boolean;
        significativo: boolean;
        desfavoravel: boolean;
        favoravel: boolean;
    }

    interface Funcao {
        id: number;
        nome: string;
        sigla: string;
        categoria: Categoria;
        /** Função arquivada que ainda tem respostas (questões não reclassificadas). */
        arquivado?: boolean;
        recuperacao: boolean;
        motivo: '' | 'sem-itens' | 'sem-calibracao' | 'amostra-curta' | 'ajuste-singular';
        respostas: number;
        respostascomb: number;
        ocasioes: number;
        bruto: number | null;
        referencia: { theta: number; ep: number; itens: number } | null;
        nivel: Nivel | null;
        atual: { valor: number; ep: number; superior: number } | null;
        tendencia: { valor: number; banda: number; significativa: boolean } | null;
        persistencia: number | null;
        heterogeneidade: { q: number; gl: number; p: number | null; alemdoruido: boolean } | null;
        episodios: Episodio[];
        condicoes: Condicao[];
        condicoesvalidas: boolean;
        condicoesmotivo: string;
        condicoesalfa: number | null;
        episodiosalfa: number | null;
        criterios: Criterio[];
        serie: Ponto[];
    }

    interface Ocasiao {
        tentativa: number;
        time: number;
        quiz: string;
        curso: string;
        bruto: number | null;
        itens: number;
        itenscomb: number;
        theta: number | null;
        geral: { residuo: number; ep: number; n: number } | null;
        quedageral: boolean;
        registro: boolean;
        diadiario: number;
        marcadores: string[];
    }

    interface Criterios {
        limiar: number;
        minocasioes: number;
        minrespostas: number;
        minocasioeslado: number;
        persistencia: number;
        z: number;
        corte: number;
    }

    interface Parecer {
        id: number;
        parecer: string;
        data: number;
        timecreated: number;
        autor: string;
    }

    interface Relatorio {
        usuario: Usuario;
        filtros: {
            cursos: { id: number; nome: string }[];
            questionarios: { id: number; nome: string; cursoid: number }[];
            cursoid: number;
            quizid: number;
        };
        resumo: {
            tentativas: number;
            respostas: number;
            respostascomb: number;
            itenscalibrados: number;
            naoclassificadas: number;
            ocasioescomregistro: number;
            theta: number | null;
            thetaep: number | null;
            categorias: Record<Categoria, number>;
            janela: number;
        };
        criterios: Criterios;
        funcoes: Funcao[];
        /** Mapa das funções: a habilidade em cada função na régua da TRI. */
        mapa: MapaFuncoes;
        /** Compatibilidade com as configurações cognitivas (arquétipos), sobre o mapa. */
        compatibilidade: Compatibilidade;
        /** Orientação pedagógica: funções a priorizar e pontos de apoio. */
        orientacao: Orientacao;
        /** Notas dos itens avaliados por formulários do tipo Enquete (autoavaliação). */
        formularios: AvaliacoesFormulario;
        /** Perfis sociais sugeridos (mesmo formato da compatibilidade cognitiva). */
        perfissociais: Compatibilidade;
        ocasioes: Ocasiao[];
        pareceres: Parecer[];
    }

    /** Registro do diário (de instrução ou de rotina) que dá contexto à ocasião. */
    interface EvidenciaDiario {
        id: number;
        /** `instrucao` (fatos e metodologias) ou `rotina` (legendas dos registros). */
        fonte?: 'instrucao' | 'rotina';
        titulo: string;
        observacao: string;
        fatos: string[];
        metodologias: string[];
        rotinas?: string[];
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
        /** Acerto esperado para θ₋f, em % (null sem b). */
        esperado: number | null;
        /** Acerto observado − esperado, em p.p. (negativo = abaixo do previsto). */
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
            theta: number | null;
        };
        evidencias: Evidencia[];
    }

    /** Alternativa do item, com o percentual de pontuação e o gabarito. */
    interface AlternativaItem {
        id: number;
        text: string;
        percent: number | null;
        correct: boolean | null;
    }

    /** Enunciado e alternativas do item, carregados sob demanda (`neuro_item`). */
    interface QuestaoItem {
        id: number;
        name: string;
        qtype: string;
        qtypename: string;
        categoryname: string;
        questiontext: string;
        answers: AlternativaItem[];
    }

    /** Snapshot do parecer cognitivo: a mesma leitura do perfil, congelada. */
    interface EvidenciasCognitivas {
        versao?: string;
        escopo: 'geral' | 'funcao';
        categoria: Categoria | '';
        recuperacao: boolean;
        indicio: { tipo: TipoIndicioCognitivo; marcador: string | null };
        criterios: Criterios;
        resumo_geral: {
            tentativas: number;
            respostas: number;
            theta: number | null;
            thetaep: number | null;
            categorias: Record<Categoria, number>;
        };
        funcoes: { id: number; nome: string; sigla: string; categoria: Categoria; recuperacao: boolean }[];
        resumo_funcao: (Pick<Funcao, 'nome' | 'sigla' | 'motivo' | 'bruto' | 'ocasioes' | 'referencia'
            | 'nivel' | 'atual' | 'tendencia' | 'persistencia' | 'heterogeneidade' | 'criterios'
            | 'episodios' | 'condicoes'> & { respostas: number }) | null;
        serie_resumida: { time: number }[];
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
        timecreated: number;
        timemodified: number;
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

    // ---------------------------------------------------------------- rótulos

    const ROTULOS_CATEGORIA: Record<Categoria, string> = {
        prolongada: 'Dificuldade prolongada',
        momentanea: 'Dificuldade momentânea',
        inconclusiva: 'Inconclusiva',
        'sem-dificuldade': 'Sem dificuldade',
        insuficiente: 'Dados insuficientes',
    };

    const TONS_CATEGORIA: Record<Categoria, 'erro' | 'aviso' | 'info' | 'sucesso' | 'neutro'> = {
        prolongada: 'erro',
        momentanea: 'aviso',
        inconclusiva: 'info',
        'sem-dificuldade': 'sucesso',
        insuficiente: 'neutro',
    };

    /** O que cada categoria quer dizer, em uma linha (legenda do cartão). */
    const SIGNIFICADO_CATEGORIA: Record<Categoria, string> = {
        prolongada: 'o traço da função fica estável abaixo do esperado para a habilidade geral do discente',
        momentanea: 'o traço está na margem, mas há ocasiões ou condições da aula que derrubam a função',
        inconclusiva: 'a amostra ainda não permite afirmar nem descartar dificuldade',
        'sem-dificuldade': 'a dificuldade relevante está descartada pela banda de 95%',
        insuficiente: 'faltam ocasiões, respostas ou a calibração dos itens',
    };

    const ROTULOS_INDICIO: Record<TipoIndicioCognitivo, string> = {
        persistente: 'Dificuldade prolongada',
        situacional: 'Dificuldade momentânea',
        'sem-indicio': 'Sem dificuldade',
        'sem-dados': 'Inconclusiva ou sem dados',
    };

    /** Encaminhamentos possíveis: todos de investigação/monitoramento. */
    const ROTULOS_ENCAMINHAMENTO: Record<string, string> = {
        investigar: 'Aprofundar investigação da função',
        monitorar: 'Monitorar nas próximas avaliações',
        revisar_condicoes: 'Revisar condições de aplicação (sono, horário, etc.)',
        manter: 'Manter estratégia atual',
        outro: 'Outro',
    };

    // ---------------------------------------------------------------- abas

    /**
     * Abas do perfil (desenho de perfilDiscente.png): a Visão geral resume o
     * discente; as demais trazem os cartões completos de cada leitura.
     */
    type Aba = 'geral' | 'funcoes' | 'perfis' | 'sociais' | 'analises' | 'parecer';
    const ABAS: { chave: Aba; rotulo: string }[] = [
        { chave: 'geral', rotulo: 'Visão geral' },
        { chave: 'funcoes', rotulo: 'Funções cognitivas' },
        { chave: 'perfis', rotulo: 'Perfis cognitivos' },
        { chave: 'sociais', rotulo: 'Características sociais' },
        { chave: 'analises', rotulo: 'Análises detalhadas' },
        { chave: 'parecer', rotulo: 'Parecer' },
    ];

    /** Ordem de gravidade da leitura (a tabela resumida começa pelas dificuldades). */
    const ORDEM_CATEGORIA: Record<Categoria, number> = {
        prolongada: 0, momentanea: 1, inconclusiva: 2, 'sem-dificuldade': 3, insuficiente: 4,
    };

    /** Encaminhamentos do parecer rápido da Visão geral (os demais ficam na aba Parecer). */
    const ENCAMINHAMENTOS_RAPIDOS = ['investigar', 'monitorar', 'revisar_condicoes'];

    // ---------------------------------------------------------------- estado

    let aba = $state<Aba>('geral');
    let imprimindo = $state(false);

    let painel = $state<HTMLElement>();
    let usuarios = $state<Usuario[]>([]);
    let carregandoUsuarios = $state(true);
    let usuarioId = $state(0);
    let relatorio = $state<Relatorio | null>(null);
    let carregando = $state(false);
    let erro = $state('');
    let cursoId = $state(0);
    let quizId = $state(0);

    /** Função aberta na análise (0 = a primeira da lista). */
    let funcaoId = $state(0);
    let secaoAnalise = $state<HTMLElement>();

    /** Drill-down de evidências: função aberta, filtros e estado da leitura. */
    let evidencias = $state<Evidencias | null>(null);
    let carregandoEvidencias = $state(false);
    let erroEvidencias = $state('');
    let modoEvidencia = $state<'todas' | 'semmarcador' | 'erros' | 'acertos'>('todas');
    let marcadorEvidencia = $state('');
    let somenteFuncao = $state(true);
    let tentativaEvidencia = $state(0);
    let secaoEvidencias = $state<HTMLElement>();

    /** Item aberto no drill-down: só um por vez, carregado sob demanda. */
    let itemAberto = $state(0);
    let detalheItem = $state<QuestaoItem | null>(null);
    let carregandoItem = $state(false);
    let erroItem = $state('');

    /** Calibração da TRI (`manage`): a régua da leitura inteira. */
    let questionariosTri = $state<QuestionarioTri[]>([]);
    let quizTri = $state(0);
    let previaTri = $state<PreviaTri | null>(null);
    let carregandoPreviaTri = $state(false);
    let calibrandoTri = $state(false);
    let confirmandoTri = $state(false);
    let resultadoTri = $state<CalibracaoTri | null>(null);
    let avisoTri = $state('');
    let erroTri = $state('');

    const nomeConjuntoTri = $derived(
        quizTri > 0
            ? (questionariosTri.find((questionario) => questionario.id === quizTri)?.name
                ?? `o questionário #${quizTri}`)
            : 'o conjunto global',
    );

    /** Parecer cognitivo (snapshot da leitura + texto do professor). */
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

    /** Parecer livre do perfil (`_neuro_parecer`). */
    let textoParecer = $state('');
    let diaParecer = $state(hojeInputData());
    let confirmandoParecer = $state(false);
    let salvandoParecer = $state(false);
    let avisoParecer = $state('');
    let erroParecer = $state('');

    // ---------------------------------------------------------------- derivados

    let funcaoAtual = $derived<Funcao | null>(
        relatorio
            ? (relatorio.funcoes.find((funcao) => funcao.id === funcaoId) ?? relatorio.funcoes[0] ?? null)
            : null,
    );

    let questionariosFiltro = $derived(
        (relatorio?.filtros.questionarios ?? []).filter(
            (questionario) => !cursoId || questionario.cursoid === cursoId,
        ),
    );

    /** Ocasiões da função atual que entram no gráfico (com resíduo). */
    let pontosAtual = $derived((funcaoAtual?.serie ?? []).filter((ponto) => ponto.residuo !== null));

    /**
     * Séries do gráfico da função: o resíduo de cada ocasião, o traço do modelo
     * de estado-traço, a margem (−limiar) e os episódios em destaque.
     */
    let seriesAtual = $derived.by<SerieLinha[]>(() => {
        if (!funcaoAtual || !relatorio || pontosAtual.length === 0) {
            return [];
        }
        const limiar = relatorio.criterios.limiar;
        const series: SerieLinha[] = [
            {
                id: 'residuo',
                rotulo: 'Resíduo da ocasião',
                cor: 'var(--sys-brand)',
                pontos: pontosAtual.map((ponto) => ({
                    data: ponto.time,
                    valor: ponto.residuo as number,
                    nota: `${ponto.quiz} · ±${numero(ponto.ep)} p.p. · ${ponto.n} item(ns)`
                        + (ponto.registro ? (ponto.rotulos.length ? ` · ${ponto.rotulos.join(', ')}` : ' · sem marcador')
                            : ' · sem registro de diário'),
                })),
            },
        ];
        if (pontosAtual.some((ponto) => ponto.traco !== null)) {
            series.push({
                id: 'traco',
                rotulo: 'Traço (estado-traço)',
                cor: 'var(--color-success)',
                pontos: pontosAtual.filter((ponto) => ponto.traco !== null).map((ponto) => ({
                    data: ponto.time,
                    valor: ponto.traco as number,
                    nota: 'nível estável da função',
                })),
            });
        }
        series.push({
            id: 'margem',
            rotulo: `Margem (−${numero(limiar)} p.p.)`,
            cor: 'var(--sys-muted)',
            tracejada: true,
            pontos: pontosAtual.map((ponto) => ({ data: ponto.time, valor: -limiar, nota: '' })),
        });
        const episodios = pontosAtual.filter((ponto) => ponto.episodio);
        if (episodios.length > 0) {
            series.push({
                id: 'episodio',
                rotulo: 'Episódio',
                cor: 'var(--color-error)',
                somentePontos: true,
                pontos: episodios.map((ponto) => ({
                    data: ponto.time,
                    valor: ponto.residuo as number,
                    nota: `estado ${sinal(ponto.estado)} p.p. · p exato ${numero(ponto.p, 4)}`,
                })),
            });
        }
        return series;
    });

    /** Condições comparáveis da função atual (com ocasiões dos dois lados). */
    let condicoesAtual = $derived((funcaoAtual?.condicoes ?? []).filter((condicao) => condicao.valido));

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

    let resumoEvidencias = $derived.by(() => {
        const lista = evidenciasFiltradas;
        const erros = lista.filter((linha) => linha.dicotomico === 0);
        const contagem = new Map<string, number>();
        for (const linha of erros) {
            contagem.set(linha.nome, (contagem.get(linha.nome) ?? 0) + 1);
        }
        return {
            respostas: lista.length,
            erros: erros.length,
            acertos: lista.length - erros.length,
            ocasioes: new Set(lista.map((linha) => linha.tentativa)).size,
            recorrentes: [...contagem.entries()]
                .sort((a, b) => b[1] - a[1])
                .slice(0, 3)
                .map(([nome, total]) => ({ nome, total })),
        };
    });

    let tentativaAtual = $derived(
        evidencias?.evidencias.find((linha) => linha.tentativa === tentativaEvidencia) ?? null,
    );

    /** Data da tentativa mais recente do recorte (a "última avaliação"). */
    let ultimaAvaliacao = $derived(
        relatorio && relatorio.ocasioes.length > 0 ? Math.max(...relatorio.ocasioes.map((ocasiao) => ocasiao.time)) : 0,
    );

    /** Funções com dificuldade (prolongada ou momentânea), para o primeiro indicador. */
    let comDificuldade = $derived(
        (relatorio?.resumo.categorias.prolongada ?? 0) + (relatorio?.resumo.categorias.momentanea ?? 0),
    );

    /**
     * Tabela resumida da Visão geral: a leitura (estado × traço) com a medida do
     * mapa (0–100, ±95%) e a posição em relação ao próprio discente.
     */
    let funcoesResumo = $derived.by(() => {
        if (!relatorio) {
            return [];
        }
        const mapa = new Map(relatorio.mapa.funcoes.map((funcao) => [funcao.id, funcao]));
        return relatorio.funcoes
            .map((funcao) => ({ funcao, mapa: mapa.get(funcao.id) ?? null }))
            .sort((a, b) => ORDEM_CATEGORIA[a.funcao.categoria] - ORDEM_CATEGORIA[b.funcao.categoria]
                || (a.mapa?.relativo?.diferenca ?? 0) - (b.mapa?.relativo?.diferenca ?? 0));
    });

    /** Radar da Visão geral: a medida de cada função e a habilidade geral. */
    let radarResumo = $derived.by<SerieRadar[]>(() => {
        const funcoes = (relatorio?.mapa.funcoes ?? []).filter((funcao) => funcao.escala !== null);
        if (!relatorio || funcoes.length < 3) {
            return [];
        }
        const eixo = (funcao: (typeof funcoes)[number]) => funcao.sigla || funcao.nome;
        const series: SerieRadar[] = [{
            id: 'funcoes',
            rotulo: 'Medida na função',
            cor: 'var(--sys-brand)',
            pontos: funcoes.map((funcao) => ({ eixo: eixo(funcao), valor: funcao.escala?.medida ?? 0, max: 100 })),
        }];
        const geral = relatorio.mapa.geral;
        if (geral) {
            series.push({
                id: 'geral',
                rotulo: 'Habilidade geral',
                cor: 'var(--sys-muted)',
                pontos: funcoes.map((funcao) => ({ eixo: eixo(funcao), valor: geral.medida, max: 100 })),
            });
        }
        return series;
    });

    /**
     * Perfis com formato (o critério principal), do mais compatível ao menos: a
     * Visão geral mostra os primeiros; a aba Perfis cognitivos traz todos.
     */
    function perfisOrdenados(compatibilidade: Compatibilidade | undefined): ConfiguracaoCompatibilidade[] {
        return (compatibilidade?.configuracoes ?? [])
            .filter((configuracao) => configuracao.valida && configuracao.formato.valido && configuracao.formato.r !== null)
            .sort((a, b) => (b.formato.r ?? 0) - (a.formato.r ?? 0));
    }

    let perfisCognitivosResumo = $derived(perfisOrdenados(relatorio?.compatibilidade).slice(0, 3));

    /** Características sociais com nota, da maior para a menor. */
    let caracteristicasResumo = $derived(
        [...(relatorio?.formularios.caracteristicas ?? [])].sort((a, b) => b.valor - a.valor).slice(0, 6),
    );

    /** Perfis sociais: a leitura predominante (ou combinada) e o formato do primeiro. */
    let perfisSociaisResumo = $derived.by(() => {
        const compatibilidade = relatorio?.perfissociais;
        if (!compatibilidade || compatibilidade.predominante.tipo === 'nenhuma') {
            return null;
        }
        const porId = new Map(compatibilidade.configuracoes.map((configuracao) => [configuracao.id, configuracao]));
        const perfis = compatibilidade.predominante.ids
            .map((id) => porId.get(id))
            .filter((perfil): perfil is ConfiguracaoCompatibilidade => perfil !== undefined);
        if (perfis.length === 0) {
            return null;
        }
        return {
            tipo: compatibilidade.predominante.tipo,
            rotulo: perfis.map((perfil) => perfil.sigla || perfil.title).join(' / '),
            formato: perfis[0].formato.r,
            // Descrição de cada perfil sugerido (a combinada traz uma por perfil).
            descricoes: perfis
                .filter((perfil) => perfil.description)
                .map((perfil) => ({ id: perfil.id, rotulo: perfil.sigla || perfil.title, texto: perfil.description })),
        };
    });

    /** Metodologias indicadas nas funções a priorizar, sem repetir. */
    let metodologiasResumo = $derived.by(() => {
        const vistas = new Map<number, string>();
        for (const prioridade of relatorio?.orientacao.prioridades ?? []) {
            for (const metodologia of prioridade.metodologias) {
                vistas.set(metodologia.id, metodologia.title);
            }
        }
        return [...vistas.values()];
    });

    /** Parecer cognitivo publicado mais recente (leitura de quem não grava). */
    let ultimoParecerPublicado = $derived(
        pareceresCognitivos.find((parecer) => parecer.status === 'publicado') ?? null,
    );

    // Pareceres acompanham o estudante escolhido.
    $effect(() => {
        const estudante = relatorio?.usuario.id ?? 0;
        if (estudante > 0) {
            void carregarPareceresCognitivos();
        }
    });

    // ---------------------------------------------------------------- texto

    /** Número com vírgula decimal (padrão do plugin). */
    function numero(valor: number | null | undefined, casas = 1): string {
        return valor === null || valor === undefined ? SEM_DATA : valor.toFixed(casas).replace('.', ',');
    }

    /** Número com sinal explícito. */
    function sinal(valor: number | null | undefined, casas = 1): string {
        if (valor === null || valor === undefined) {
            return SEM_DATA;
        }
        return `${valor > 0 ? '+' : ''}${numero(valor, casas)}`;
    }

    function rotuloFuncao(funcao: { nome: string; sigla: string }): string {
        return funcao.sigla ? `${funcao.sigla} · ${funcao.nome}` : funcao.nome;
    }

    /** Por que a função não tem leitura. */
    function textoMotivo(motivo: string, criterios: Criterios): string {
        switch (motivo) {
            case 'sem-itens':
                return 'Nenhuma questão respondida está classificada nesta função.';
            case 'sem-calibracao':
                return 'Os itens desta função ainda não têm dificuldade calibrada pela TRI: calibre os itens para a régua existir.';
            case 'amostra-curta':
                return `Menos de ${criterios.minocasioes} ocasiões ou ${criterios.minrespostas} respostas com item calibrado.`;
            case 'ajuste-singular':
                return 'A série não permite estimar o traço (ocasiões sem variação suficiente).';
            default:
                return '';
        }
    }

    /** Rótulo e regra de cada critério, com o valor que a função teve. */
    function textoCriterio(criterio: Criterio, criterios: Criterios): { regra: string; valor: string } {
        const limiar = numero(criterios.limiar, 0);
        switch (criterio.chave) {
            case 'nivel':
                return { regra: `Traço τ igual ou abaixo de −${limiar} p.p.`, valor: `${sinal(criterio.valor)} p.p.` };
            case 'banda':
                return { regra: 'Banda de 95% do traço inteira abaixo de zero', valor: `limite superior ${sinal(criterio.valor)} p.p.` };
            case 'persistencia':
                return {
                    regra: `Função abaixo do esperado em pelo menos ${Math.round(criterios.persistencia * 100)}% das ocasiões`,
                    valor: `${criterio.valor}% das ocasiões`,
                };
            case 'episodios':
                return { regra: 'Episódio: ocasião abaixo do traço além do ruído (teste exato, Bonferroni)', valor: `${criterio.valor} episódio(s)` };
            case 'condicoes':
                return {
                    regra: `Condição da aula que derruba a função em ${limiar} p.p. ou mais (Bonferroni)`,
                    valor: `${criterio.valor} condição(ões)`,
                };
            default:
                return { regra: `Dificuldade descartada: limite inferior do traço acima de −${limiar} p.p.`, valor: `limite inferior ${sinal(criterio.valor)} p.p.` };
        }
    }

    /**
     * Leitura em frase da função — o que o professor lê primeiro. Sai só dos
     * números do servidor (categoria, traço, episódios e condições).
     */
    function veredito(
        funcao: Pick<Funcao, 'nome' | 'motivo' | 'nivel' | 'atual' | 'persistencia' | 'episodios' | 'condicoes'>
            & { categoria: Categoria; recuperacao: boolean },
        criterios: Criterios,
    ): string {
        const limiar = numero(criterios.limiar, 0);
        const desfavoraveis = funcao.condicoes.filter((condicao) => condicao.desfavoravel).map((condicao) => condicao.rotulo);
        const nivel = funcao.nivel;
        switch (funcao.categoria) {
            case 'prolongada': {
                let texto = `${funcao.nome} fica, de forma estável, ${numero(Math.abs(nivel?.valor ?? 0))} p.p. abaixo do que a `
                    + `habilidade geral do discente prevê (banda ±${numero(nivel?.banda)}), abaixo do esperado em `
                    + `${Math.round((funcao.persistencia ?? 0) * 100)}% das ocasiões.`;
                texto += funcao.recuperacao
                    ? ` A série sobe de forma significativa e o nível no fim já está dentro da margem de −${limiar} p.p.: em recuperação.`
                    : ` No fim da série o nível continua em ${sinal(funcao.atual?.valor)} p.p.`;
                if (desfavoraveis.length > 0) {
                    texto += ` Além do traço, piora com: ${desfavoraveis.join(', ')}.`;
                }
                return texto;
            }
            case 'momentanea': {
                const partes: string[] = [];
                if (funcao.episodios.length > 0) {
                    const gerais = funcao.episodios.filter((episodio) => episodio.quedageral).length;
                    const comcondicao = funcao.episodios.filter((episodio) => episodio.rotulos.length > 0).length;
                    let trecho = `${funcao.episodios.length} ocasião(ões) caíram além do ruído`;
                    if (gerais > 0) {
                        trecho += ` (${gerais} acompanhando queda geral do discente na ocasião)`;
                    }
                    if (comcondicao === 0) {
                        trecho += ', sem condição registrada no diário que explique';
                    }
                    partes.push(trecho);
                }
                if (desfavoraveis.length > 0) {
                    partes.push(`a função piora de forma consistente com ${desfavoraveis.join(', ')}`);
                }
                return `O traço de ${funcao.nome} está dentro da margem (${sinal(nivel?.valor)} ± ${numero(nivel?.banda)} p.p.), `
                    + `mas ${partes.join('; e ')}. Dificuldade ligada ao momento, não ao nível estável da função.`;
            }
            case 'inconclusiva':
                return `Nem é possível afirmar nem descartar dificuldade: o traço (${sinal(nivel?.valor)} ± ${numero(nivel?.banda)} p.p.) `
                    + `cruza a margem de −${limiar} p.p. Mais ocasiões com itens da função estreitam a banda.`;
            case 'sem-dificuldade':
                return `Dificuldade relevante descartada: mesmo no limite inferior da banda o traço fica em `
                    + `${sinal(nivel?.inferior)} p.p., acima de −${limiar} p.p., sem episódios nem condições desfavoráveis.`;
            default:
                return textoMotivo(funcao.motivo, criterios);
        }
    }

    // ---------------------------------------------------------------- carga

    async function carregarUsuarios(): Promise<void> {
        carregandoUsuarios = true;
        const resposta = await operationApi<{ usuarios: Usuario[] }>(config.apiUrl, config.sesskey, 'neuro_usuarios',
            courseid > 0 ? { courseid } : {});
        carregandoUsuarios = false;
        if (!resposta.ok) {
            erro = resposta.error;
            return;
        }
        usuarios = [...(resposta.usuarios ?? [])].sort((a, b) => a.nome.localeCompare(b.nome, 'pt-BR'));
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
        evidenciasCognitivas = null;
        funcaoParecer = 0;
        if (!usuarioId) {
            return;
        }
        carregando = true;
        const resposta = await operationApi<{ relatorio: Relatorio }>(
            config.apiUrl, config.sesskey, 'neuro_relatorio', { userid: usuarioId, cursoid: cursoId, quizid: quizId });
        carregando = false;
        if (!resposta.ok) {
            erro = resposta.error;
            return;
        }
        relatorio = resposta.relatorio;
        if (relatorio && !usuarios.some((usuario) => usuario.id === relatorio?.usuario.id)) {
            usuarios = [...usuarios, relatorio.usuario];
        }
        cursoId = relatorio.filtros.cursoid;
        quizId = relatorio.filtros.quizid;
        funcaoId = relatorio.funcoes[0]?.id ?? 0;
    }

    function escolherUsuario(evento: Event): void {
        usuarioId = Number((evento.currentTarget as HTMLSelectElement).value);
        cursoId = 0;
        quizId = 0;
        void carregar();
    }

    function escolherCurso(evento: Event): void {
        cursoId = Number((evento.currentTarget as HTMLSelectElement).value);
        quizId = 0;
        void carregar();
    }

    function escolherQuestionario(evento: Event): void {
        quizId = Number((evento.currentTarget as HTMLSelectElement).value);
        void carregar();
    }

    /** Abre a análise da função (e rola até ela). */
    async function analisar(funcaoid: number): Promise<void> {
        funcaoId = funcaoid;
        evidencias = null;
        aba = 'analises';
        await tick();
        secaoAnalise?.focus();
    }

    // ---------------------------------------------------------------- TRI

    async function carregarQuestionariosTri(): Promise<void> {
        const resposta = await operationApi<{ questionarios: QuestionarioTri[] }>(
            config.apiUrl, config.sesskey, 'tri_questionarios');
        if (!resposta.ok) {
            erroTri = resposta.error;
            return;
        }
        questionariosTri = resposta.questionarios ?? [];
    }

    async function previaMatrizTri(): Promise<void> {
        erroTri = '';
        avisoTri = '';
        previaTri = null;
        carregandoPreviaTri = true;
        const resposta = await operationApi<{ matriz: PreviaTri }>(
            config.apiUrl, config.sesskey, 'tri_matriz', { quizids: quizTri > 0 ? [quizTri] : [] });
        carregandoPreviaTri = false;
        if (!resposta.ok) {
            erroTri = resposta.error;
            return;
        }
        previaTri = resposta.matriz;
    }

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
        avisoTri = 'Calibração gravada: a leitura do perfil passou a usar estes b.';
        await carregar();
    }

    // ---------------------------------------------------------------- drill-down

    /**
     * Abre o drill-down de evidências de uma função. Nada é gravado.
     *
     * @param funcaoid função cognitiva
     * @param tentativa tentativa específica (clique num ponto da série)
     */
    async function abrirEvidencias(funcaoid: number, tentativa = 0): Promise<void> {
        aba = 'analises';
        evidencias = null;
        erroEvidencias = '';
        carregandoEvidencias = true;
        modoEvidencia = 'todas';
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

    /** Clique num ponto do gráfico: evidências daquela ocasião. */
    function clicarPonto(ponto: { serie: string; indice: number }): void {
        if (!funcaoAtual) {
            return;
        }
        const fonte = ponto.serie === 'Episódio' ? pontosAtual.filter((item) => item.episodio) : pontosAtual;
        const alvo = fonte[ponto.indice];
        if (alvo) {
            void abrirEvidencias(funcaoAtual.id, alvo.tentativa);
        }
    }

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
        if (itemAberto === questionid) {
            detalheItem = resposta.questao;
        }
    }

    // ---------------------------------------------------------------- pareceres

    async function carregarEvidenciasCognitivas(): Promise<void> {
        const estudante = relatorio?.usuario.id ?? 0;
        if (!estudante) {
            return;
        }
        carregandoEvidenciasParecer = true;
        erroParecerCognitivo = '';
        const resposta = await operationApi<{ evidencias: EvidenciasCognitivas }>(
            config.apiUrl, config.sesskey, 'cognitivo_parecer_evidencias', { userid: estudante, funcaoid: funcaoParecer });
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

    /** Leva a função da análise para o parecer, já com o snapshot. */
    function redigirParecer(funcaoid: number): void {
        funcaoParecer = funcaoid;
        aba = 'parecer';
        void carregarEvidenciasCognitivas().then(async () => {
            await tick();
            document.getElementById('gs-neuro-parecer-cognitivo')?.scrollIntoView({ block: 'start' });
        });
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
        funcaoParecer = parecer.funcaoid;
        erroParecerCognitivo = '';
        avisoParecerCognitivo = '';
        void carregarEvidenciasCognitivas();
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

    // ---------------------------------------------------------------- visão geral

    /** Troca de aba pelo teclado (setas, Home e End), como o padrão de abas da WAI. */
    function teclarAba(evento: KeyboardEvent, indice: number): void {
        const teclas: Record<string, number> = {
            ArrowRight: (indice + 1) % ABAS.length,
            ArrowLeft: (indice - 1 + ABAS.length) % ABAS.length,
            Home: 0,
            End: ABAS.length - 1,
        };
        const alvo = teclas[evento.key];
        if (alvo === undefined) {
            return;
        }
        evento.preventDefault();
        aba = ABAS[alvo].chave;
        void tick().then(() => document.getElementById(`gs-pd-aba-${ABAS[alvo].chave}`)?.focus());
    }

    /** "Editar parecer": leva à aba Parecer, no campo da interpretação. */
    async function irParaParecer(): Promise<void> {
        aba = 'parecer';
        await tick();
        document.getElementById('gs-neuro-interpretacao')?.focus();
    }

    /** O parecer rápido da Visão geral é da visão geral do discente (sem função). */
    function pedirSalvarParecerGeral(evento: SubmitEvent): void {
        if (!editandoParecer) {
            funcaoParecer = 0;
        }
        pedirSalvarParecerCognitivo(evento);
    }

    /**
     * "Baixar relatório (PDF)": imprime a Visão geral sozinha — a caixa do
     * navegador oferece "Salvar como PDF". Com a marca no `<body>`, o CSS de
     * impressão esconde o resto da página; ela sai no `afterprint`.
     */
    async function imprimirPerfil(): Promise<void> {
        aba = 'geral';
        imprimindo = true;
        await tick();
        // Um quadro para os gráficos (canvas) terminarem de desenhar na aba aberta.
        await new Promise<void>((resolver) => requestAnimationFrame(() => requestAnimationFrame(() => resolver())));
        document.body.classList.add('gs-imprimindo-perfil');
        const limpar = (): void => {
            document.body.classList.remove('gs-imprimindo-perfil');
            imprimindo = false;
            window.removeEventListener('afterprint', limpar);
        };
        window.addEventListener('afterprint', limpar);
        window.print();
    }

    // ---------------------------------------------------------------- casca

    function fechar(): void {
        aoFechar();
    }

    function aoTeclar(evento: KeyboardEvent): void {
        if (naPagina) {
            return;
        }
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
        // O próprio perfil (discente): sem lista de discentes, abre direto nele.
        if (proprio > 0) {
            usuarioId = proprio;
            void carregar();
            return;
        }
        void carregarUsuarios();
        if (podeGerir) {
            void carregarQuestionariosTri();
        }
        const pedido = alvoEvidencia;
        if (pedido && pedido.userid > 0) {
            usuarioId = pedido.userid;
            void carregar().then(async () => {
                if (pedido.funcaoid > 0) {
                    funcaoId = pedido.funcaoid;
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
        {#if !proprio}
        <label class="gs-filtro gs-pd-sem-impressao">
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
        {/if}

        {#if erro}
            <Alerta tom="erro" papel="alert">{erro}</Alerta>
        {/if}

        {#if carregando}
            <p class="sys-muted" role="status" aria-busy="true">Carregando o perfil…</p>
        {:else if relatorio}
            {@const criterios = relatorio.criterios}
            <div class="gs-pd" aria-busy={imprimindo}>
                <!-- Cabeçalho do discente: nome, recorte, última avaliação e ações. -->
                <header class="sys-cartao gs-pd-cabecalho">
                    <span class="gs-pd-avatar" aria-hidden="true"><UserCircleOutline /></span>
                    <div class="gs-pd-identificacao">
                        <h2 class="gs-pd-nome">{relatorio.usuario.nome}</h2>
                        <div class="gs-pd-recorte">
                            <label class="gs-pd-recorte-campo">
                                <span>Curso:</span>
                                <select class="sys-selecao sys-selecao-sm" value={cursoId} onchange={escolherCurso}
                                    aria-label="Curso do relatório">
                                    <option value={0}>Todos os cursos</option>
                                    {#each relatorio.filtros.cursos as curso (curso.id)}
                                        <option value={curso.id}>{curso.nome}</option>
                                    {/each}
                                </select>
                            </label>
                            <label class="gs-pd-recorte-campo">
                                <span>Questionários:</span>
                                <select class="sys-selecao sys-selecao-sm" value={quizId} onchange={escolherQuestionario}
                                    aria-label="Questionário do relatório">
                                    <option value={0}>Todos os questionários</option>
                                    {#each questionariosFiltro as questionario (questionario.id)}
                                        <option value={questionario.id}>{questionario.nome}</option>
                                    {/each}
                                </select>
                            </label>
                        </div>
                    </div>
                    <div class="gs-pd-acoes-topo">
                        <span class="gs-pd-ultima">
                            <CalendarMonthOutline />
                            Última avaliação: {ultimaAvaliacao ? dataCurta(ultimaAvaliacao) : SEM_DATA}
                        </span>
                        <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm gs-pd-sem-impressao"
                            onclick={() => void imprimirPerfil()}>
                            <DownloadOutline /> Baixar relatório (PDF)
                        </button>
                        {#if podeGerir}
                            <button type="button" class="sys-botao sys-botao-primario sys-botao-sm gs-pd-sem-impressao"
                                onclick={() => void irParaParecer()}>
                                <PenOutline /> Editar parecer
                            </button>
                        {/if}
                    </div>
                </header>

                <!-- Abas: a Visão geral resume; as outras trazem cada leitura completa. -->
                {#if !somenteVisaoGeral}
                <div class="sys-cartao gs-pd-abas gs-pd-sem-impressao" role="tablist" aria-label="Seções do perfil discente">
                    {#each ABAS as item, indice (item.chave)}
                        <button type="button" role="tab" id={`gs-pd-aba-${item.chave}`}
                            class="gs-pd-aba" class:gs-pd-aba-ativa={aba === item.chave}
                            aria-selected={aba === item.chave} aria-controls="gs-pd-painel"
                            tabindex={aba === item.chave ? 0 : -1}
                            onclick={() => (aba = item.chave)} onkeydown={(evento) => teclarAba(evento, indice)}>
                            {#if item.chave === 'geral'}<HomeOutline />
                            {:else if item.chave === 'funcoes'}<BrainOutline />
                            {:else if item.chave === 'perfis'}<LayersOutline />
                            {:else if item.chave === 'sociais'}<UsersOutline />
                            {:else if item.chave === 'analises'}<ChartLineUpOutline />
                            {:else}<FileLinesOutline />{/if}
                            {item.rotulo}
                        </button>
                    {/each}
                </div>
                {/if}

                <div id="gs-pd-painel" class="gs-pd-painel" role="tabpanel" aria-labelledby={`gs-pd-aba-${aba}`}>
                    {#if aba === 'geral'}
                        {@render visaoGeral()}
                    {:else if aba === 'funcoes'}
            <!-- 1. Leitura por função: a resposta do relatório, numa tabela só. -->
            <CartaoPainel titulo="Leitura por função cognitiva" id="gs-neuro-leitura">

                <ul class="gs-neuro-categorias" aria-label="Funções por leitura">
                    {#each Object.keys(ROTULOS_CATEGORIA) as categoria (categoria)}
                        {@const chave = categoria as Categoria}
                        <li>
                            <Selo tom={TONS_CATEGORIA[chave]}>
                                {relatorio.resumo.categorias[chave] ?? 0} · {ROTULOS_CATEGORIA[chave]}
                            </Selo>
                            <span class="sys-muted">{SIGNIFICADO_CATEGORIA[chave]}</span>
                        </li>
                    {/each}
                </ul>

                <p class="sys-muted gs-neuro-nota" role="status">
                    {relatorio.resumo.tentativas} tentativa(s) · {relatorio.resumo.respostascomb} de
                    {relatorio.resumo.respostas} resposta(s) com item calibrado ·
                    habilidade geral θ {numero(relatorio.resumo.theta, 2)} (±{numero(relatorio.resumo.thetaep, 2)}) ·
                    {relatorio.resumo.ocasioescomregistro} ocasião(ões) com diário de aprendizagem ou de rotina
                    {#if relatorio.resumo.naoclassificadas > 0}
                        · {relatorio.resumo.naoclassificadas} questão(ões) sem função cognitiva (fora da leitura)
                    {/if}
                </p>

                {#if relatorio.resumo.itenscalibrados === 0}
                    <Alerta tom="aviso" papel="status">
                        Nenhum item tem dificuldade calibrada pela TRI: sem a régua não há leitura de
                        traço nem de estado.{podeGerir ? ' A calibração fica na aba Análises detalhadas.' : ''}
                    </Alerta>
                {/if}

                <div class="overflow-x-auto">
                    <Table hoverable={true} striped={true} border={false} class="sys-tabela">
                        <thead>
                            <tr>
                                <th>Função cognitiva</th>
                                <th>Leitura</th>
                                <th class="gs-numero">Traço τ (±95%)</th>
                                <th class="gs-numero">Nível atual</th>
                                <th class="gs-numero">Ocasiões abaixo</th>
                                <th class="gs-numero">Episódios</th>
                                <th>Condições desfavoráveis</th>
                                <th class="gs-numero">Ocasiões · respostas</th>
                                <th><span class="gs-oculto">Ações</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            {#each relatorio.funcoes as funcao (funcao.id)}
                                <TableBodyRow class={funcaoAtual?.id === funcao.id ? 'gs-linha-ativa' : ''}>
                                    <td>
                                        <strong>{rotuloFuncao(funcao)}</strong>
                                        {#if funcao.arquivado}
                                            <Selo tom="neutro" tamanho="sm">arquivada</Selo>
                                        {/if}
                                    </td>
                                    <td>
                                        <Selo tom={TONS_CATEGORIA[funcao.categoria]}>{ROTULOS_CATEGORIA[funcao.categoria]}</Selo>
                                        {#if funcao.recuperacao}
                                            <Selo tom="sucesso" tamanho="sm">em recuperação</Selo>
                                        {/if}
                                    </td>
                                    <td class="gs-numero">
                                        {funcao.nivel ? `${sinal(funcao.nivel.valor)} ±${numero(funcao.nivel.banda)} p.p.` : SEM_DATA}
                                    </td>
                                    <td class="gs-numero">{funcao.atual ? `${sinal(funcao.atual.valor)} p.p.` : SEM_DATA}</td>
                                    <td class="gs-numero">
                                        {funcao.persistencia === null ? SEM_DATA : `${Math.round(funcao.persistencia * 100)}%`}
                                    </td>
                                    <td class="gs-numero">{funcao.nivel ? funcao.episodios.length : SEM_DATA}</td>
                                    <td>
                                        {#if funcao.condicoes.some((condicao) => condicao.desfavoravel)}
                                            {funcao.condicoes.filter((condicao) => condicao.desfavoravel).map((condicao) => condicao.rotulo).join(', ')}
                                        {:else}
                                            <span class="sys-muted">{SEM_DATA}</span>
                                        {/if}
                                    </td>
                                    <td class="gs-numero">{funcao.ocasioes} · {funcao.respostascomb}</td>
                                    <td class="gs-neuro-acoes">
                                        <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                            aria-pressed={funcaoAtual?.id === funcao.id}
                                            onclick={() => void analisar(funcao.id)}>
                                            Análise<span class="gs-oculto"> de {funcao.nome}</span>
                                        </button>
                                        {#if funcao.respostas > 0}
                                            <button type="button" class="sys-botao sys-botao-fantasma sys-botao-xs"
                                                onclick={() => void abrirEvidencias(funcao.id)}>
                                                Evidências<span class="gs-oculto"> de {funcao.nome}</span>
                                            </button>
                                        {/if}
                                    </td>
                                </TableBodyRow>
                            {/each}
                        </tbody>
                    </Table>
                </div>

                <details class="gs-neuro-metodo">
                    <summary>Como a leitura é feita</summary>
                    <ol>
                        <li>
                            <strong>Régua (TRI, Rasch):</strong> cada item tem a dificuldade <em>b</em> calibrada;
                            a resposta conta como acerto a partir de {Math.round(criterios.corte * 100)}% da nota.
                        </li>
                        <li>
                            <strong>Referência da função:</strong> a habilidade geral do próprio discente sem os itens
                            da função (θ₋f). O resíduo da ocasião é o acerto observado menos o esperado para essa
                            habilidade — comparação com o próprio discente, não com a turma.
                        </li>
                        <li>
                            <strong>Traço (estado-traço):</strong> o nível estável τ da série, a tendência e o nível
                            no fim, com banda de 95%. <strong>Prolongada</strong>: τ até −{numero(criterios.limiar, 0)} p.p.,
                            banda inteira abaixo de zero e a função abaixo do esperado em pelo menos
                            {Math.round(criterios.persistencia * 100)}% das ocasiões.
                        </li>
                        <li>
                            <strong>Estado:</strong> o desvio de cada ocasião em relação ao traço. É
                            <strong>episódio</strong> quando o número de acertos fica abaixo do esperado pelo teste exato
                            (Poisson-binomial), com Bonferroni pelo número de ocasiões, e o desvio passa de
                            −{numero(criterios.limiar, 0)} p.p.
                        </li>
                        <li>
                            <strong>Condições da aula:</strong> fatos observados e metodologias didáticas do diário de
                            aprendizagem e legendas dos registros do diário de rotina (os da turma ou das subturmas do
                            discente) do dia mais próximo (o dia da tentativa ou até {relatorio.resumo.janela} dias antes),
                            comparando o estado com e sem cada marcador ({criterios.minocasioeslado}+ ocasiões de cada
                            lado, Bonferroni). Ocasião sem diário fica fora dos dois lados: ausência de registro não é
                            ausência da condição.
                        </li>
                        <li>
                            <strong>Sem dificuldade</strong> só quando a banda descarta a dificuldade (limite inferior
                            acima de −{numero(criterios.limiar, 0)} p.p.); senão a leitura é <strong>inconclusiva</strong>.
                            Abaixo de {criterios.minocasioes} ocasiões ou {criterios.minrespostas} respostas, dados
                            insuficientes.
                        </li>
                    </ol>
                    <p class="sys-muted">
                        Leitura para investigação pedagógica, não diagnóstico clínico. Um item pode mobilizar mais de
                        uma função; as funções vêm do Classificador de itens avaliativos.
                    </p>
                </details>
            </CartaoPainel>

            <!-- Mapa das funções: medida de cada função na régua da TRI, faixa e evolução. -->
            <MapaFuncoesCognitivas mapa={relatorio.mapa} />

                    {:else if aba === 'perfis'}
            <!-- Compatibilidade com as configurações cognitivas: pontuação, margem e predominante. -->
            <CompatibilidadeConfiguracoes compatibilidade={relatorio.compatibilidade} />

            <!-- Orientação pedagógica: funções a priorizar, metodologias e pontos de apoio. -->
            <OrientacaoPedagogica orientacao={relatorio.orientacao} {podeGerir} />

                    {:else if aba === 'sociais'}
            <!-- Avaliações por formulário: características sociais, funções e legendas. -->
            <AvaliacoesFormularioCard avaliacoes={relatorio.formularios} />

            <!-- Perfis sociais sugeridos: as notas das características no mesmo motor de formato. -->
            <CompatibilidadeConfiguracoes compatibilidade={relatorio.perfissociais} mostrarDescricao textos={{
                titulo: 'Perfis sociais sugeridos',
                id: 'gs-neuro-perfis-sociais',
                apoio: 'Pelas características sociais avaliadas por formulário',
                vazio: 'Nenhum perfil social ativo. Cadastre os perfis em Gestão › Cadastros › Perfil social.',
                itens: 'características',
                item: 'característica',
                perfil: 'perfil',
                Perfil: 'Perfil',
                origem: 'nota 0–100 das avaliações por formulário, autoavaliação',
                margem: 'com o erro de cada nota (vêm de perguntas distintas, sem covariância entre características)',
                semDado: 'sem resposta',
            }} />

                    {:else if aba === 'analises'}
            <!-- 2. Análise da função escolhida: veredito, critérios, série e condições. -->
            {#if funcaoAtual}
                {@const funcao = funcaoAtual}
                <section class="sys-cartao gs-neuro-analise" aria-labelledby="gs-neuro-analise-titulo" tabindex="-1"
                    bind:this={secaoAnalise}>
                    <div class="sys-cartao-corpo">
                        <div class="gs-neuro-analise-topo">
                            <h3 id="gs-neuro-analise-titulo">{rotuloFuncao(funcao)}</h3>
                            <Selo tom={TONS_CATEGORIA[funcao.categoria]}>{ROTULOS_CATEGORIA[funcao.categoria]}</Selo>
                            {#if funcao.recuperacao}
                                <Selo tom="sucesso">em recuperação</Selo>
                            {/if}
                        </div>
                        <p class="gs-neuro-veredito">{veredito(funcao, criterios)}</p>

                        {#if funcao.nivel}
                            <ul class="gs-neuro-numeros">
                                <li>
                                    <span class="sys-muted">Traço τ</span>
                                    <strong>{sinal(funcao.nivel.valor)} p.p.</strong>
                                    <span class="sys-muted">banda {sinal(funcao.nivel.inferior)} a {sinal(funcao.nivel.superior)}</span>
                                </li>
                                <li>
                                    <span class="sys-muted">Nível no fim da série</span>
                                    <strong>{sinal(funcao.atual?.valor)} p.p.</strong>
                                    <span class="sys-muted">limite superior {sinal(funcao.atual?.superior)}</span>
                                </li>
                                <li>
                                    <span class="sys-muted">Tendência</span>
                                    <strong>{funcao.tendencia ? `${sinal(funcao.tendencia.valor)} p.p.` : SEM_DATA}</strong>
                                    <span class="sys-muted">
                                        {funcao.tendencia
                                            ? (funcao.tendencia.significativa ? 'além do ruído' : `±${numero(funcao.tendencia.banda)} (dentro do ruído)`)
                                            : `a partir de 8 ocasiões`}
                                    </span>
                                </li>
                                <li>
                                    <span class="sys-muted">Variação entre ocasiões</span>
                                    <strong>{funcao.heterogeneidade?.alemdoruido ? 'Além do ruído' : 'Dentro do ruído'}</strong>
                                    <span class="sys-muted">
                                        Q {numero(funcao.heterogeneidade?.q)} · gl {funcao.heterogeneidade?.gl} ·
                                        p {numero(funcao.heterogeneidade?.p, 3)}
                                    </span>
                                </li>
                                <li>
                                    <span class="sys-muted">Referência θ₋f</span>
                                    <strong>{numero(funcao.referencia?.theta, 2)}</strong>
                                    <span class="sys-muted">±{numero(funcao.referencia?.ep, 2)} · acerto bruto {numero(funcao.bruto)}%</span>
                                </li>
                            </ul>

                            <h4 class="gs-neuro-subtitulo">Critérios da leitura</h4>
                            <ul class="gs-neuro-criterios">
                                {#each funcao.criterios as criterio (criterio.chave)}
                                    {@const texto = textoCriterio(criterio, criterios)}
                                    <li class:gs-neuro-criterio-ok={criterio.atendido}>
                                        <span class="gs-neuro-criterio-marca" aria-hidden="true">{criterio.atendido ? '✓' : '—'}</span>
                                        <span>{texto.regra}</span>
                                        <span class="sys-muted">{texto.valor}</span>
                                        <span class="gs-oculto">{criterio.atendido ? 'atendido' : 'não atendido'}</span>
                                    </li>
                                {/each}
                            </ul>
                        {/if}

                        {#if seriesAtual.length > 0}
                            <h4 class="gs-neuro-subtitulo">Série da função (resíduo × traço)</h4>
                            <p class="sys-muted gs-neuro-nota">
                                Cada ponto é uma ocasião: zero é o esperado para a habilidade geral do discente; abaixo da
                                margem tracejada a diferença já importa. A linha verde é o traço; o ponto vermelho é episódio.
                                Clique num ponto para abrir as respostas daquela ocasião.
                            </p>
                            <LineChart series={seriesAtual} sufixo=" p.p." min={null} max={null} altura="20rem"
                                ariaLabel={`Resíduo e traço de ${funcao.nome} por ocasião`} aoClicarPonto={clicarPonto} />

                            <details class="gs-neuro-metodo">
                                <summary>Ocasiões ({pontosAtual.length})</summary>
                                <div class="overflow-x-auto">
                                    <Table hoverable={true} striped={true} border={false} class="sys-tabela">
                                        <thead>
                                            <tr>
                                                <th>Data</th>
                                                <th>Questionário</th>
                                                <th class="gs-numero">Acerto bruto</th>
                                                <th class="gs-numero">Resíduo (±EP)</th>
                                                <th class="gs-numero">Traço</th>
                                                <th class="gs-numero">Estado</th>
                                                <th class="gs-numero">p exato</th>
                                                <th>Contexto da aula</th>
                                                <th><span class="gs-oculto">Ações</span></th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {#each funcao.serie as ponto (ponto.tentativa)}
                                                <TableBodyRow class={ponto.episodio ? 'gs-neuro-nucleo' : ''}>
                                                    <td class="gs-neuro-agora">{dataCurta(ponto.time)}</td>
                                                    <td>{ponto.quiz}</td>
                                                    <td class="gs-numero">{ponto.bruto === null ? SEM_DATA : `${numero(ponto.bruto)}%`}</td>
                                                    <td class="gs-numero">
                                                        {ponto.residuo === null ? SEM_DATA : `${sinal(ponto.residuo)} ±${numero(ponto.ep)}`}
                                                    </td>
                                                    <td class="gs-numero">{sinal(ponto.traco)}</td>
                                                    <td class="gs-numero">
                                                        {sinal(ponto.estado)}
                                                        {#if ponto.episodio}<Selo tom="erro" tamanho="sm">episódio</Selo>{/if}
                                                    </td>
                                                    <td class="gs-numero">{numero(ponto.p, 4)}</td>
                                                    <td>
                                                        {#if !ponto.registro}
                                                            <span class="sys-muted">Sem registro de diário</span>
                                                        {:else if ponto.rotulos.length === 0}
                                                            <span class="sys-muted">Diário sem marcador</span>
                                                        {:else}
                                                            {ponto.rotulos.join(', ')}
                                                        {/if}
                                                        {#if ponto.quedageral}
                                                            <Selo tom="aviso" tamanho="sm">queda geral na ocasião</Selo>
                                                        {/if}
                                                    </td>
                                                    <td>
                                                        <button type="button" class="sys-botao sys-botao-fantasma sys-botao-xs"
                                                            onclick={() => void abrirEvidencias(funcao.id, ponto.tentativa)}>
                                                            Respostas<span class="gs-oculto"> de {dataCurta(ponto.time)}</span>
                                                        </button>
                                                    </td>
                                                </TableBodyRow>
                                            {/each}
                                        </tbody>
                                    </Table>
                                </div>
                            </details>
                        {/if}

                        {#if funcao.nivel}
                            <h4 class="gs-neuro-subtitulo">Condições da aula (efeito momentâneo)</h4>
                            {#if condicoesAtual.length === 0}
                                <p class="sys-vazio">
                                    {funcao.condicoesmotivo === 'poucas-ocasioes-com-diario'
                                        ? `Menos de ${criterios.minocasioeslado * 2} ocasiões com diário de aprendizagem ou de rotina: sem como comparar condições.`
                                        : 'Nenhum fato observado, metodologia ou registro de rotina aparece e falta em ocasiões suficientes para comparar.'}
                                </p>
                            {:else}
                                <p class="sys-muted gs-neuro-nota">
                                    Efeito = estado médio com o marcador − sem ele (negativo: a função cai quando a condição
                                    aparece). Significância com Bonferroni (α {numero(funcao.condicoesalfa, 4)}).
                                </p>
                                <div class="overflow-x-auto">
                                    <Table hoverable={true} striped={true} border={false} class="sys-tabela">
                                        <thead>
                                            <tr>
                                                <th>Condição</th>
                                                <th class="gs-numero">Efeito (±95%)</th>
                                                <th class="gs-numero">Ocasiões com · sem</th>
                                                <th class="gs-numero">p</th>
                                                <th>Leitura</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {#each condicoesAtual as condicao (condicao.chave)}
                                                <TableBodyRow>
                                                    <td>
                                                        <Selo tom="neutro" tamanho="sm">
                                                            {condicao.tipo === 'metodologia' ? 'Metodologia'
                                                                : condicao.tipo === 'rotina' ? 'Registro de rotina' : 'Fato'}
                                                        </Selo>
                                                        {condicao.rotulo}
                                                    </td>
                                                    <td class="gs-numero">{sinal(condicao.efeito)} ±{numero(condicao.banda)} p.p.</td>
                                                    <td class="gs-numero">{condicao.com} · {condicao.sem}</td>
                                                    <td class="gs-numero">{numero(condicao.p, 4)}</td>
                                                    <td>
                                                        {#if condicao.desfavoravel}
                                                            <Selo tom="erro" tamanho="sm">desfavorável</Selo>
                                                        {:else if condicao.favoravel}
                                                            <Selo tom="sucesso" tamanho="sm">favorável</Selo>
                                                        {:else if condicao.significativo}
                                                            <Selo tom="neutro" tamanho="sm">além do ruído, abaixo da margem</Selo>
                                                        {:else}
                                                            <Selo tom="neutro" tamanho="sm">dentro do ruído</Selo>
                                                        {/if}
                                                    </td>
                                                </TableBodyRow>
                                            {/each}
                                        </tbody>
                                    </Table>
                                </div>
                            {/if}
                        {/if}

                        <div class="gs-rodape">
                            {#if funcao.respostas > 0}
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm"
                                    onclick={() => void abrirEvidencias(funcao.id)}>Ver as respostas (drill-down)</button>
                            {/if}
                            {#if podeGerir}
                                <button type="button" class="sys-botao sys-botao-primario sys-botao-sm"
                                    onclick={() => redigirParecer(funcao.id)}>Redigir parecer desta função</button>
                            {/if}
                        </div>
                    </div>
                </section>
            {/if}

            <!-- 3. Drill-down: resposta a resposta, com o mesmo esperado da leitura. -->
            {#if carregandoEvidencias || erroEvidencias || evidencias}
                <section class="sys-cartao" aria-labelledby="gs-neuro-evidencias" tabindex="-1"
                    bind:this={secaoEvidencias}>
                    <div class="sys-cartao-corpo">
                        <div class="sys-faixa-escura">
                            <h3 id="gs-neuro-evidencias">
                                Respostas{evidencias ? ` — ${evidencias.funcao.codigo}` : ''}
                            </h3>
                        </div>
                        {#if carregandoEvidencias}
                            <p class="sys-muted" role="status" aria-busy="true">Carregando as respostas…</p>
                        {:else if erroEvidencias}
                            <Alerta tom="erro" papel="alert">{erroEvidencias}</Alerta>
                        {:else if evidencias}
                            <p class="sys-muted gs-neuro-nota">
                                {evidencias.resumo.respostas} resposta(s) da função em {evidencias.resumo.tentativas}
                                ocasião(ões) · acerto bruto {evidencias.funcao.percentual}% · esperado calculado para θ₋f
                                {numero(evidencias.resumo.theta, 2)} (habilidade geral sem a função) ·
                                {evidencias.resumo.ocasioescomdiario} ocasião(ões) com diário (do dia ou até
                                {evidencias.resumo.janela} dias antes).
                            </p>
                            <div class="gs-neuro-chips" role="group" aria-label="Filtros das respostas">
                                <button type="button" class="sys-botao sys-botao-fantasma sys-botao-xs"
                                    aria-pressed={modoEvidencia === 'todas'}
                                    onclick={() => (modoEvidencia = 'todas')}>Todas</button>
                                <button type="button" class="sys-botao sys-botao-fantasma sys-botao-xs"
                                    aria-pressed={modoEvidencia === 'semmarcador'}
                                    onclick={() => (modoEvidencia = 'semmarcador')}>Diário sem marcador</button>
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
                                        Ocasião {tentativaAtual ? dataCurta(tentativaAtual.time) : `#${tentativaEvidencia}`}
                                        {tentativaAtual ? `· ${tentativaAtual.quiz}` : ''} — limpar
                                    </button>
                                {/if}
                                {#each evidencias.resumo.marcadores as marcador (marcador)}
                                    <button type="button" class="sys-botao sys-botao-fantasma sys-botao-xs"
                                        aria-pressed={marcadorEvidencia === marcador}
                                        onclick={() => { marcadorEvidencia = marcadorEvidencia === marcador ? '' : marcador; }}>
                                        {marcador}
                                    </button>
                                {/each}
                            </div>
                            <ul class="gs-neuro-resumo-evidencias" role="status">
                                <li><strong>{resumoEvidencias.respostas}</strong> resposta(s)</li>
                                <li><strong>{resumoEvidencias.erros}</strong> erro(s)</li>
                                <li><strong>{resumoEvidencias.acertos}</strong> acerto(s)</li>
                                <li><strong>{resumoEvidencias.ocasioes}</strong> ocasião(ões)</li>
                            </ul>
                            {#if resumoEvidencias.recorrentes.length > 0}
                                <p class="sys-muted gs-neuro-nota">
                                    Itens mais recorrentes no erro:
                                    {resumoEvidencias.recorrentes.map((item) => `${item.nome} (${item.total}×)`).join(' · ')}
                                </p>
                            {/if}
                            {#if evidenciasFiltradas.length === 0}
                                <p class="sys-vazio">Nenhuma resposta com os filtros atuais.</p>
                            {:else}
                                <div class="overflow-x-auto">
                                    <Table hoverable={true} striped={true} border={false} class="sys-tabela">
                                        <thead>
                                            <tr>
                                                <th>Data</th>
                                                <th>Questionário</th>
                                                <th>Item</th>
                                                <th>Funções do item</th>
                                                <th>Acerto</th>
                                                <th class="gs-numero">Dificuldade (b)</th>
                                                <th class="gs-numero">Esperado</th>
                                                <th class="gs-numero">Resíduo</th>
                                                <th>Contexto da aula</th>
                                                <th>Diário</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {#each evidenciasFiltradas as linha (`${linha.tentativa}-${linha.questionid}`)}
                                                <TableBodyRow class={linha.dicotomico === 0 && linha.semmarcador ? 'gs-neuro-nucleo' : ''}>
                                                    <td class="gs-neuro-agora">{dataHora(linha.time)}</td>
                                                    <td>{linha.quiz}</td>
                                                    <td>
                                                        <button type="button" class="gs-neuro-item-botao"
                                                            aria-expanded={itemAberto === linha.questionid}
                                                            onclick={() => abrirItem(linha.questionid)}>
                                                            {linha.nome}
                                                        </button>
                                                        {#if !linha.nafuncao}
                                                            <Selo tom="neutro" tamanho="sm">fora da função</Selo>
                                                        {/if}
                                                    </td>
                                                    <td>{linha.funcoes.map((item) => item.codigo).join(' · ') || SEM_DATA}</td>
                                                    <td>
                                                        {linha.acerto}%
                                                        {#if linha.dicotomico === 0}
                                                            <Selo tom="erro" tamanho="sm">erro</Selo>
                                                        {:else}
                                                            <Selo tom="sucesso" tamanho="sm">acerto</Selo>
                                                        {/if}
                                                    </td>
                                                    <td class="gs-numero">{numero(linha.dificuldade, 2)}</td>
                                                    <td class="gs-numero">{linha.esperado === null ? SEM_DATA : `${linha.esperado}%`}</td>
                                                    <td class="gs-numero">{linha.residual === null ? SEM_DATA : `${sinal(linha.residual)} p.p.`}</td>
                                                    <td>
                                                        {#if linha.marcadores.length > 0}
                                                            <ul class="gs-neuro-serie">
                                                                {#each linha.marcadores as marcador (marcador)}
                                                                    <li>{marcador}</li>
                                                                {/each}
                                                            </ul>
                                                        {:else if linha.temcontexto}
                                                            <span class="sys-muted">Diário sem marcador</span>
                                                        {:else}
                                                            <span class="sys-muted">Sem registro de diário</span>
                                                        {/if}
                                                    </td>
                                                    <td>
                                                        {#if linha.diario.length > 0}
                                                            <details class="gs-neuro-diario">
                                                                <summary>Ver</summary>
                                                                {#each linha.diario as diario (`${diario.fonte ?? 'instrucao'}-${diario.id}`)}
                                                                    <p class="gs-neuro-diario-titulo">{diario.titulo
                                                                        || (diario.fonte === 'rotina' ? 'Diário de rotina' : 'Cronograma de aprendizagem')}</p>
                                                                    {#if diario.fatos.length > 0}<p>Fatos: {diario.fatos.join(', ')}</p>{/if}
                                                                    {#if diario.metodologias.length > 0}
                                                                        <p>Metodologias: {diario.metodologias.join(', ')}</p>
                                                                    {/if}
                                                                    {#if (diario.rotinas ?? []).length > 0}
                                                                        <p>Registros de rotina: {(diario.rotinas ?? []).join(', ')}</p>
                                                                    {/if}
                                                                    {#if diario.observacao}<p class="sys-muted">{diario.observacao}</p>{/if}
                                                                {/each}
                                                            </details>
                                                        {:else}
                                                            <span class="sys-muted">{SEM_DATA}</span>
                                                        {/if}
                                                    </td>
                                                </TableBodyRow>
                                                {#if itemAberto === linha.questionid}
                                                    <TableBodyRow class="gs-neuro-item-linha">
                                                        <td colspan="10">
                                                            {#if carregandoItem}
                                                                <p class="sys-muted" role="status" aria-busy="true">Carregando o item…</p>
                                                            {:else if erroItem}
                                                                <Alerta tom="erro" papel="alert">{erroItem}</Alerta>
                                                            {:else if detalheItem}
                                                                <p class="sys-muted gs-neuro-nota">
                                                                    {detalheItem.qtypename}
                                                                    {#if detalheItem.categoryname}· {detalheItem.categoryname}{/if}
                                                                </p>
                                                                <div class="gs-neuro-enunciado">
                                                                    {@html renderizarTex(detalheItem.questiontext)}
                                                                </div>
                                                                {#if detalheItem.answers.length > 0}
                                                                    <ul class="gs-neuro-alternativas">
                                                                        {#each detalheItem.answers as alternativa (alternativa.id)}
                                                                            <li class:gs-neuro-alternativa-correta={alternativa.correct}>
                                                                                <span class="gs-neuro-alternativa-texto">
                                                                                    {@html renderizarTex(alternativa.text)}
                                                                                </span>
                                                                                <span class="sys-muted gs-neuro-alternativa-peso">
                                                                                    {#if alternativa.percent !== null}
                                                                                        {alternativa.percent}%{#if alternativa.correct} · gabarito{/if}
                                                                                    {/if}
                                                                                </span>
                                                                            </li>
                                                                        {/each}
                                                                    </ul>
                                                                {:else}
                                                                    <p class="sys-muted">Item sem alternativas cadastradas (resposta aberta).</p>
                                                                {/if}
                                                            {/if}
                                                        </td>
                                                    </TableBodyRow>
                                                {/if}
                                            {/each}
                                        </tbody>
                                    </Table>
                                </div>
                            {/if}
                            <div class="gs-rodape">
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm"
                                    onclick={() => (evidencias = null)}>Fechar respostas</button>
                            </div>
                        {/if}
                    </div>
                </section>
            {/if}

            <!-- 4. Calibração dos itens: a régua da leitura (só a gestão grava). -->
            {#if podeGerir}
                <CartaoPainel titulo="Calibração dos itens (TRI)" id="gs-neuro-calibracao">
                    <p class="sys-muted gs-neuro-nota">
                        A leitura usa o <em>b</em> de cada item gravado pela TRI (Rasch) — o do questionário da
                        tentativa, com o conjunto global como reserva. Calibrar regrava os <em>b</em> e o θ das
                        tentativas do conjunto; o perfil é relido em seguida.
                        {relatorio.resumo.itenscalibrados} item(ns) com <em>b</em> neste recorte.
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
                                        {questionario.name} — {questionario.curso} ({questionario.tentativas} tentativa(s))
                                    </option>
                                {/each}
                            </select>
                        </label>
                    </div>
                    <div class="gs-neuro-acoes">
                        <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm"
                            disabled={carregandoPreviaTri || calibrandoTri} onclick={() => void previaMatrizTri()}>
                            {carregandoPreviaTri ? 'Lendo a matriz…' : 'Prévia da matriz'}
                        </button>
                        <button type="button" class="sys-botao sys-botao-primario sys-botao-sm"
                            disabled={calibrandoTri} onclick={pedirCalibracaoTri}>
                            {calibrandoTri ? 'Calibrando…' : 'Calibrar'}
                        </button>
                    </div>
                    {#if previaTri}
                        <p class="sys-muted gs-neuro-nota" role="status">
                            Matriz do conjunto: {previaTri.n_pessoas} estudante(s) · {previaTri.n_itens} item(ns) ·
                            {previaTri.n_respostas} resposta(s).
                        </p>
                    {/if}
                    {#if resultadoTri}
                        <p class="sys-muted gs-neuro-nota" role="status">
                            Calibração gravada: {resultadoTri.gravado.itens} item(ns) e {resultadoTri.gravado.pessoas}
                            habilidade(s) · θ de {resultadoTri.medidas.medidas} de {resultadoTri.medidas.tentativas}
                            tentativa(s) · {resultadoTri.iteracoes} ciclo(s) ·
                            {resultadoTri.convergiu ? 'convergiu' : 'não convergiu'}.
                        </p>
                    {/if}
                    {#if avisoTri}
                        <Alerta tom="sucesso" papel="status">{avisoTri}</Alerta>
                    {/if}
                    {#if erroTri}
                        <Alerta tom="erro" papel="alert">{erroTri}</Alerta>
                    {/if}
                </CartaoPainel>
            {/if}

                    {:else}
            <!-- 5. Parecer cognitivo: a leitura congelada + a interpretação do professor. -->
            <CartaoPainel titulo="Parecer cognitivo" id="gs-neuro-parecer-cognitivo">
                <p class="sys-muted gs-neuro-nota">
                    O sistema congela a leitura do perfil (categoria, traço, episódios e condições), o mapa das
                    funções, a compatibilidade com os perfis cognitivos e a orientação pedagógica no momento da
                    gravação; a interpretação e o encaminhamento são sempre do professor.
                </p>
                <label class="gs-campo">
                    <span class="sys-label">Função ou visão geral</span>
                    <select class="sys-selecao" bind:value={funcaoParecer} onchange={carregarEvidenciasCognitivas}>
                        <option value={0}>Visão geral do discente</option>
                        {#each relatorio.funcoes as funcao (funcao.id)}
                            <option value={funcao.id}>{rotuloFuncao(funcao)}</option>
                        {/each}
                    </select>
                </label>

                {#if carregandoEvidenciasParecer}
                    <p class="sys-muted" role="status" aria-busy="true">Carregando a leitura…</p>
                {:else if evidenciasCognitivas}
                    {#if evidenciasCognitivas.escopo === 'geral'}
                        <ul class="gs-neuro-serie">
                            {#each evidenciasCognitivas.funcoes as funcao (funcao.id)}
                                <li>
                                    <Selo tom={TONS_CATEGORIA[funcao.categoria]} tamanho="sm">
                                        {funcao.sigla || funcao.nome}: {ROTULOS_CATEGORIA[funcao.categoria]}
                                    </Selo>
                                </li>
                            {/each}
                        </ul>
                    {:else if evidenciasCognitivas.resumo_funcao && evidenciasCognitivas.categoria}
                        <p class="gs-neuro-parecer-topo">
                            <Selo tom={TONS_CATEGORIA[evidenciasCognitivas.categoria]}>
                                {ROTULOS_CATEGORIA[evidenciasCognitivas.categoria]}
                            </Selo>
                        </p>
                        <p class="gs-neuro-veredito">
                            {veredito({
                                ...evidenciasCognitivas.resumo_funcao,
                                categoria: evidenciasCognitivas.categoria,
                                recuperacao: evidenciasCognitivas.recuperacao,
                            }, evidenciasCognitivas.criterios)}
                        </p>
                    {/if}
                {/if}

                {#if podeGerir}
                    <form class="gs-campos" onsubmit={pedirSalvarParecerCognitivo}>
                        <label class="gs-campo">
                            <span class="sys-label">Interpretação do professor (obrigatória)</span>
                            <textarea id="gs-neuro-interpretacao" class="sys-area-texto" rows="5" bind:value={interpretacaoParecer}
                                placeholder="Escreva a leitura pedagógica — nunca um diagnóstico clínico."></textarea>
                        </label>
                        <fieldset class="gs-campos">
                            <legend class="sys-label">Encaminhamento sugerido (opcional)</legend>
                            {#each Object.entries(ROTULOS_ENCAMINHAMENTO) as [codigo, rotulo] (codigo)}
                                <label class="gs-neuro-check">
                                    <input type="checkbox" value={codigo}
                                        checked={encaminhamentosParecer.includes(codigo)}
                                        onchange={(evento) => alternarEncaminhamento(codigo, evento.currentTarget.checked)} />
                                    <span>{rotulo}</span>
                                </label>
                            {/each}
                            {#if encaminhamentosParecer.includes('outro')}
                                <input type="text" class="sys-campo" maxlength="255" bind:value={outroParecer}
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
                                <button type="button" class="sys-botao sys-botao-contorno"
                                    onclick={limparParecerCognitivo}>Cancelar edição</button>
                            {/if}
                            <button type="submit" class="sys-botao sys-botao-primario"
                                disabled={salvandoParecerCognitivo} aria-busy={salvandoParecerCognitivo}>
                                {salvandoParecerCognitivo ? 'Salvando…' : 'Salvar parecer'}
                            </button>
                        </div>
                    </form>
                {/if}

                {#if pareceresCognitivos.length === 0}
                    <p class="sys-vazio">Nenhum parecer cognitivo registrado para este discente.</p>
                {:else}
                    <ul class="gs-neuro-parecer-lista">
                        {#each pareceresCognitivos as parecer (parecer.id)}
                            <li class="sys-cartao">
                                <div class="sys-cartao-corpo">
                                    <p class="gs-neuro-parecer-topo">
                                        <Selo tom="neutro">{ROTULOS_INDICIO[parecer.tipoindicio] ?? parecer.tipoindicio}</Selo>
                                        <strong>
                                            {parecer.funcaoid === 0 ? 'Visão geral' : `${parecer.funcaosigla} · ${parecer.funcaonome}`}
                                        </strong>
                                        <span class="sys-muted">{parecer.status}</span>
                                        <span class="sys-muted">
                                            {parecer.autor} · {parecer.timemodified ? dataCurta(parecer.timemodified) : SEM_DATA}
                                        </span>
                                    </p>
                                    <p class="gs-neuro-parecer-texto">{parecer.interpretacao}</p>
                                    {#if parecer.encaminhamentos.length > 0}
                                        <p class="sys-muted">
                                            Encaminhamento:
                                            {parecer.encaminhamentos.map((codigo) => ROTULOS_ENCAMINHAMENTO[codigo] ?? codigo).join('; ')}{parecer.encaminhamentooutro
                                                ? ` — ${parecer.encaminhamentooutro}` : ''}
                                        </p>
                                    {/if}
                                    {#if podeGerir}
                                        <div class="gs-neuro-acoes">
                                            <button type="button" class="sys-botao sys-botao-fantasma sys-botao-sm"
                                                onclick={() => editarParecerCognitivo(parecer)}>Editar</button>
                                            {#if parecer.status !== 'publicado'}
                                                <button type="button" class="sys-botao sys-botao-fantasma sys-botao-sm"
                                                    onclick={() => pedirAcaoParecer(parecer, 'publicar')}>Publicar</button>
                                            {/if}
                                            <button type="button" class="sys-botao sys-botao-fantasma sys-botao-sm"
                                                onclick={() => pedirAcaoParecer(parecer, 'arquivar')}>Arquivar</button>
                                            <button type="button" class="sys-botao sys-botao-fantasma sys-botao-sm"
                                                onclick={() => pedirAcaoParecer(parecer, 'excluir')}>Excluir</button>
                                        </div>
                                    {/if}
                                </div>
                            </li>
                        {/each}
                    </ul>
                {/if}
            </CartaoPainel>

            <!-- 6. Parecer livre do perfil. -->
            <CartaoPainel titulo="Pareceres" id="gs-neuro-pareceres">
                <p class="sys-muted gs-neuro-nota">
                    O parecer fica a cargo do usuário da sessão e entra na trilha de auditoria do plugin.
                </p>
                {#if podeGerir}
                    <form class="gs-campos" onsubmit={pedirParecer}>
                        <label class="gs-campo">
                            <span class="sys-label">Parecer</span>
                            <textarea class="sys-area-texto" rows="6" bind:value={textoParecer}
                                placeholder="Descreva a leitura do perfil discente."></textarea>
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
            </CartaoPainel>
                    {/if}
                </div>
            </div>
        {/if}
{/snippet}

<!-- Visão geral (perfilDiscente.png): indicadores, mapa, funções, perfis, evolução,
     orientação e parecer — cada bloco resume uma aba e leva a ela. -->
{#snippet visaoGeral()}
    {#if relatorio}
        {@const geral = relatorio.mapa.geral}
        <ul class="gs-pd-kpis" aria-label="Indicadores do perfil">
            <li class="gs-pd-kpi gs-pd-kpi-marca">
                <span class="gs-pd-kpi-icone" aria-hidden="true"><BrainOutline /></span>
                <span class="gs-pd-kpi-texto">
                    <span class="gs-pd-kpi-rotulo">Habilidade geral</span>
                    <strong class="gs-pd-kpi-valor">{geral ? numero(geral.medida) : SEM_DATA}</strong>
                    {#if geral}<span class="gs-pd-kpi-faixa">({numero(geral.inferior)} – {numero(geral.superior)})</span>{/if}
                </span>
            </li>
            <li class="gs-pd-kpi gs-pd-kpi-erro">
                <span class="gs-pd-kpi-icone" aria-hidden="true"><ExclamationCircleOutline /></span>
                <span class="gs-pd-kpi-texto">
                    <strong class="gs-pd-kpi-valor">{comDificuldade}</strong>
                    <span class="gs-pd-kpi-rotulo">Funções com dificuldade</span>
                </span>
            </li>
            <li class="gs-pd-kpi gs-pd-kpi-info">
                <span class="gs-pd-kpi-icone" aria-hidden="true"><QuestionCircleOutline /></span>
                <span class="gs-pd-kpi-texto">
                    <strong class="gs-pd-kpi-valor">{relatorio.resumo.categorias.inconclusiva ?? 0}</strong>
                    <span class="gs-pd-kpi-rotulo">Inconclusivas</span>
                </span>
            </li>
            <li class="gs-pd-kpi gs-pd-kpi-sucesso">
                <span class="gs-pd-kpi-icone" aria-hidden="true"><CheckCircleOutline /></span>
                <span class="gs-pd-kpi-texto">
                    <strong class="gs-pd-kpi-valor">{relatorio.resumo.categorias['sem-dificuldade'] ?? 0}</strong>
                    <span class="gs-pd-kpi-rotulo">Sem dificuldade</span>
                </span>
            </li>
            <li class="gs-pd-kpi gs-pd-kpi-neutro">
                <span class="gs-pd-kpi-icone" aria-hidden="true"><LayersOutline /></span>
                <span class="gs-pd-kpi-texto">
                    <strong class="gs-pd-kpi-valor">{relatorio.resumo.categorias.insuficiente ?? 0}</strong>
                    <span class="gs-pd-kpi-rotulo">Dados insuficientes</span>
                </span>
            </li>
        </ul>

        {#if relatorio.resumo.itenscalibrados === 0}
            <Alerta tom="aviso" papel="status">
                Nenhum item tem dificuldade calibrada pela TRI: sem a régua não há leitura de traço nem de
                estado.{podeGerir ? ' A calibração fica na aba Análises detalhadas.' : ''}
            </Alerta>
        {/if}

        <div class="gs-pd-grade">
            <!-- Mapa das funções cognitivas (radar). -->
            <section class="sys-cartao gs-pd-bloco gs-pd-area-mapa" aria-labelledby="gs-pd-mapa-titulo">
                <h3 class="gs-pd-titulo" id="gs-pd-mapa-titulo">Mapa das funções cognitivas</h3>
                {#if radarResumo.length > 0}
                    <RadarChart series={radarResumo}
                        ariaLabel="Medida do discente em cada função cognitiva, com a habilidade geral como referência" />
                {:else}
                    <p class="sys-vazio">São precisas ao menos três funções com medida para desenhar o mapa.</p>
                {/if}
            </section>

            <!-- Funções cognitivas: leitura, medida e posição relativa. -->
            <section class="sys-cartao gs-pd-bloco gs-pd-area-funcoes" aria-labelledby="gs-pd-funcoes-titulo">
                <div class="gs-pd-titulo-linha">
                    <h3 class="gs-pd-titulo" id="gs-pd-funcoes-titulo">Funções cognitivas ({relatorio.funcoes.length})</h3>
                    {#if !somenteVisaoGeral}
                    <button type="button" class="gs-pd-link" onclick={() => (aba = 'funcoes')}>
                        Ver todas <ChevronRightOutline />
                    </button>
                    {/if}
                </div>
                {#if funcoesResumo.length === 0}
                    <p class="sys-vazio">Nenhuma função cognitiva nas respostas do recorte.</p>
                {:else}
                    <div class="overflow-x-auto">
                        <Table hoverable={true} striped={false} border={false} class="sys-tabela gs-pd-tabela">
                            <thead>
                                <tr>
                                    <th>Função</th>
                                    <th>Leitura</th>
                                    <th class="gs-numero">Medida (95%)</th>
                                    <th class="gs-numero">Em relação ao discente</th>
                                </tr>
                            </thead>
                            <tbody>
                                {#each funcoesResumo.slice(0, 5) as { funcao, mapa } (funcao.id)}
                                    <TableBodyRow>
                                        <td>
                                            {#if somenteVisaoGeral}
                                                {#if funcao.sigla}<strong>{funcao.sigla}</strong> · {/if}{funcao.nome}
                                            {:else}
                                            <button type="button" class="gs-pd-funcao" onclick={() => void analisar(funcao.id)}>
                                                {#if funcao.sigla}<strong>{funcao.sigla}</strong> · {/if}{funcao.nome}
                                                <span class="gs-oculto"> — abrir a análise</span>
                                            </button>
                                            {/if}
                                        </td>
                                        <td><Selo tom={TONS_CATEGORIA[funcao.categoria]} tamanho="sm">{ROTULOS_CATEGORIA[funcao.categoria]}</Selo></td>
                                        <td class="gs-numero">
                                            {#if mapa?.escala}
                                                <strong>{numero(mapa.escala.medida)}</strong>
                                                <span class="gs-pd-intervalo">({numero(mapa.escala.inferior)} – {numero(mapa.escala.superior)})</span>
                                            {:else}
                                                <span class="sys-muted">{SEM_DATA}</span>
                                            {/if}
                                        </td>
                                        <td class="gs-numero">
                                            {#if mapa?.relativo}
                                                <span class="gs-pd-diferenca"
                                                    class:gs-pd-diferenca-negativa={mapa.relativo.diferenca < 0}
                                                    class:gs-pd-diferenca-positiva={mapa.relativo.diferenca > 0}>
                                                    {sinal(mapa.relativo.diferenca)} p.p.
                                                </span>
                                            {:else}
                                                <span class="sys-muted">{SEM_DATA}</span>
                                            {/if}
                                        </td>
                                    </TableBodyRow>
                                {/each}
                            </tbody>
                        </Table>
                    </div>
                {/if}
            </section>

            <!-- Coluna lateral: compatibilidade, características e perfis sociais. -->
            <div class="gs-pd-area-lateral">
                <section class="sys-cartao gs-pd-bloco" aria-labelledby="gs-pd-compat-titulo">
                    <h3 class="gs-pd-titulo" id="gs-pd-compat-titulo">Compatibilidade com perfis cognitivos</h3>
                    {#if perfisCognitivosResumo.length === 0}
                        <p class="sys-vazio">Sem formato calculado: faltam perfis cognitivos ativos ou medidas suficientes.</p>
                    {:else}
                        <ul class="gs-pd-perfis">
                            {#each perfisCognitivosResumo as perfil (perfil.id)}
                                {@const percentual = Math.max(0, Math.round((perfil.formato.r ?? 0) * 100))}
                                <li>
                                    <span class="gs-pd-perfil-icone" aria-hidden="true"><AwardOutline /></span>
                                    <span class="gs-pd-perfil-nome">
                                        {#if perfil.sigla}<strong>{perfil.sigla}</strong> — {/if}{perfil.title}
                                        {#if perfil.predominante}
                                            <Selo tom="info" tamanho="sm">
                                                {relatorio.compatibilidade.predominante.tipo === 'unica' ? 'predominante' : 'combinada'}
                                            </Selo>
                                        {/if}
                                    </span>
                                    <span class="gs-pd-barra" aria-hidden="true"><span style:width={`${percentual}%`}></span></span>
                                    <span class="gs-pd-perfil-valor">
                                        {percentual}%<span class="gs-oculto"> de formato (correlação {numero(perfil.formato.r, 2)})</span>
                                    </span>
                                </li>
                            {/each}
                        </ul>
                    {/if}
                    {#if !somenteVisaoGeral}
                    <button type="button" class="gs-pd-link gs-pd-link-fim" onclick={() => (aba = 'perfis')}>
                        Ver todos os perfis <ChevronRightOutline />
                    </button>
                    {/if}
                </section>

                <section class="sys-cartao gs-pd-bloco" aria-labelledby="gs-pd-carac-titulo">
                    <h3 class="gs-pd-titulo" id="gs-pd-carac-titulo">Características sociais</h3>
                    {#if caracteristicasResumo.length === 0}
                        <p class="sys-vazio">Nenhuma característica social avaliada por formulário.</p>
                    {:else}
                        <ul class="gs-pd-caracteristicas">
                            {#each caracteristicasResumo as item (item.id)}
                                <li>
                                    <span class="gs-pd-carac-nome">
                                        {#if item.sigla}<strong>{item.sigla}</strong> · {/if}{item.title}
                                    </span>
                                    <span class="gs-pd-barra" aria-hidden="true"><span style:width={`${Math.max(0, Math.min(100, item.valor))}%`}></span></span>
                                    <span class="gs-pd-carac-valor">
                                        {numero(item.valor)}
                                        {#if !item.suficiente}<span class="gs-oculto"> (preliminar)</span>{/if}
                                    </span>
                                </li>
                            {/each}
                        </ul>
                    {/if}
                    {#if !somenteVisaoGeral}
                    <button type="button" class="gs-pd-link gs-pd-link-fim" onclick={() => (aba = 'sociais')}>
                        Ver as avaliações <ChevronRightOutline />
                    </button>
                    {/if}
                </section>

                <section class="sys-cartao gs-pd-bloco" aria-labelledby="gs-pd-psoc-titulo">
                    <h3 class="gs-pd-titulo" id="gs-pd-psoc-titulo">Perfis sociais sugeridos</h3>
                    {#if perfisSociaisResumo}
                        <div class="gs-pd-psoc">
                            <span class="gs-pd-psoc-icone" aria-hidden="true"><UsersGroupOutline /></span>
                            <span class="gs-pd-psoc-nome">
                                <strong>{perfisSociaisResumo.rotulo}</strong>
                                <span class="sys-muted">{perfisSociaisResumo.tipo === 'unica' ? 'predominante' : 'leitura combinada'}</span>
                            </span>
                            {#if perfisSociaisResumo.formato !== null}
                                <span class="gs-pd-psoc-valor">
                                    <strong>{Math.max(0, Math.round(perfisSociaisResumo.formato * 100))}%</strong>
                                    <span>de compatibilidade</span>
                                </span>
                            {/if}
                        </div>
                        {#if perfisSociaisResumo.descricoes.length > 0}
                            <ul class="gs-pd-psoc-descricoes">
                                {#each perfisSociaisResumo.descricoes as descricao (descricao.id)}
                                    <li>
                                        {#if perfisSociaisResumo.descricoes.length > 1}<strong>{descricao.rotulo}:</strong>{/if}
                                        {descricao.texto}
                                    </li>
                                {/each}
                            </ul>
                        {/if}
                    {:else}
                        <p class="sys-vazio">Sem perfil social sugerido: faltam perfis ativos ou notas suficientes.</p>
                    {/if}
                </section>
            </div>

            <!-- Evolução da função: resíduo da ocasião × traço, com a margem. -->
            <section class="sys-cartao gs-pd-bloco gs-pd-area-evolucao" aria-labelledby="gs-pd-evolucao-titulo">
                <h3 class="gs-pd-titulo" id="gs-pd-evolucao-titulo">Evolução da função</h3>
                <div class="gs-pd-evolucao">
                    <label class="gs-campo gs-pd-evolucao-filtro">
                        <span class="sys-label">Função</span>
                        <select class="sys-selecao sys-selecao-sm" bind:value={funcaoId}>
                            {#each relatorio.funcoes as funcao (funcao.id)}
                                <option value={funcao.id}>{rotuloFuncao(funcao)}</option>
                            {/each}
                        </select>
                    </label>
                    <div class="gs-pd-evolucao-grafico">
                        {#if seriesAtual.length > 0 && funcaoAtual}
                            <LineChart series={seriesAtual} sufixo=" p.p." min={null} max={null} altura="15rem"
                                ariaLabel={`Resíduo e traço de ${funcaoAtual.nome} por ocasião`} aoClicarPonto={clicarPonto} />
                        {:else}
                            <p class="sys-vazio">A função escolhida ainda não tem ocasiões com item calibrado.</p>
                        {/if}
                    </div>
                </div>
            </section>
        </div>

        <div class="gs-pd-rodape">
            <!-- Orientação pedagógica: funções a priorizar e metodologias indicadas. -->
            <section class="sys-cartao gs-pd-bloco" aria-labelledby="gs-pd-orientacao-titulo">
                <h3 class="gs-pd-titulo" id="gs-pd-orientacao-titulo">
                    <BookOpenOutline /> Orientação pedagógica
                </h3>
                <div class="gs-pd-orientacao">
                    <div class="gs-pd-prioridades">
                        <p class="gs-pd-subtitulo">Funções a priorizar ({relatorio.orientacao.prioridades.length})</p>
                        {#if relatorio.orientacao.prioridades.length === 0}
                            <p class="sys-muted">Nenhuma função a priorizar no recorte.</p>
                        {:else}
                            <ul>
                                {#each relatorio.orientacao.prioridades.slice(0, 4) as prioridade (prioridade.funcaoid)}
                                    <li>
                                        <span>{#if prioridade.sigla}<strong>{prioridade.sigla}</strong> · {/if}{prioridade.nome}</span>
                                        {#if prioridade.faixa}
                                            <Selo tom={TONS_FAIXA[prioridade.faixa]} tamanho="sm">{ROTULOS_FAIXA[prioridade.faixa]}</Selo>
                                        {/if}
                                    </li>
                                {/each}
                            </ul>
                        {/if}
                    </div>
                    <div class="gs-pd-metodologias">
                        <p class="gs-pd-subtitulo">Metodologias indicadas</p>
                        {#if metodologiasResumo.length === 0}
                            <p class="sys-muted">Nenhuma metodologia indicada nas funções a priorizar.</p>
                        {:else}
                            <ul>
                                {#each metodologiasResumo as metodologia (metodologia)}
                                    <li><CheckOutline /> {metodologia}</li>
                                {/each}
                            </ul>
                        {/if}
                    </div>
                </div>
                {#if !somenteVisaoGeral}
                <button type="button" class="gs-pd-link gs-pd-link-fim" onclick={() => (aba = 'perfis')}>
                    Ver a orientação completa <ChevronRightOutline />
                </button>
                {/if}
            </section>

            <!-- Parecer cognitivo: o rápido da visão geral (a interpretação é do professor). -->
            <section class="sys-cartao gs-pd-bloco" aria-labelledby="gs-pd-parecer-titulo">
                <h3 class="gs-pd-titulo" id="gs-pd-parecer-titulo"><FileLinesOutline /> Parecer cognitivo</h3>
                {#if podeGerir}
                    <form class="gs-pd-parecer" onsubmit={pedirSalvarParecerGeral}>
                        <label class="gs-campo">
                            <span class="gs-oculto">Interpretação do professor (visão geral)</span>
                            <textarea class="sys-area-texto" rows="4" bind:value={interpretacaoParecer}
                                placeholder="Escreva a leitura pedagógica — nunca um diagnóstico clínico."></textarea>
                        </label>
                        <fieldset class="gs-pd-encaminhamento">
                            <legend><BookOpenOutline /> Encaminhamento (opcional)</legend>
                            {#each ENCAMINHAMENTOS_RAPIDOS as codigo (codigo)}
                                <label class="gs-neuro-check">
                                    <input type="checkbox" value={codigo}
                                        checked={encaminhamentosParecer.includes(codigo)}
                                        onchange={(evento) => alternarEncaminhamento(codigo, evento.currentTarget.checked)} />
                                    <span>{codigo === 'revisar_condicoes' ? 'Revisar condições de aplicação' : ROTULOS_ENCAMINHAMENTO[codigo]}</span>
                                </label>
                            {/each}
                        </fieldset>
                        {#if erroParecerCognitivo}
                            <Alerta tom="erro" papel="alert">{erroParecerCognitivo}</Alerta>
                        {/if}
                        {#if avisoParecerCognitivo}
                            <Alerta tom="sucesso" papel="status">{avisoParecerCognitivo}</Alerta>
                        {/if}
                        <div class="gs-pd-parecer-acoes gs-pd-sem-impressao">
                            <button type="button" class="gs-pd-link" onclick={() => void irParaParecer()}>
                                Mais opções na aba Parecer <ChevronRightOutline />
                            </button>
                            <button type="submit" class="sys-botao sys-botao-primario sys-botao-sm"
                                disabled={salvandoParecerCognitivo} aria-busy={salvandoParecerCognitivo}>
                                {salvandoParecerCognitivo ? 'Salvando…' : 'Salvar parecer'}
                            </button>
                        </div>
                    </form>
                {:else if ultimoParecerPublicado}
                    <p class="gs-neuro-parecer-texto">{ultimoParecerPublicado.interpretacao}</p>
                    <p class="sys-muted">
                        {ultimoParecerPublicado.autor} ·
                        {ultimoParecerPublicado.timemodified ? dataCurta(ultimoParecerPublicado.timemodified) : SEM_DATA}
                    </p>
                {:else}
                    <p class="sys-vazio">Nenhum parecer cognitivo publicado para este discente.</p>
                {/if}
            </section>
        </div>
    {/if}
{/snippet}

{#if naPagina}
    <!-- Seção do Relatório detalhado: o relatório abre no painel da página, sem
         drawer e sem camada (§1). Sem o card do título: o nome fica no `aria-label`. -->
    <section class="gs-painel-relatorio" aria-label="Perfil discente">
        <div class="gs-conteudo gs-relatorio">
            {@render corpo()}
        </div>
    </section>
{:else}
    <div class="sys-painel-fundo" onclick={fechar} aria-hidden="true"></div>
    <div class="sys-painel" role="dialog" aria-modal="true" aria-labelledby="gs-neuro-titulo" tabindex="-1" bind:this={painel}>
        <div class="sys-painel-cabecalho">
            <div class="sys-faixa-escura">
                <h2 id="gs-neuro-titulo">Perfil discente</h2>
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
    mensagem={`Recalibrar ${nomeConjuntoTri} regrava o b dos itens e o θ das tentativas concluídas do conjunto, e a leitura do perfil passa a usá-los. A ação entra na trilha de auditoria.`}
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
    .gs-neuro-filtros {
        display: flex;
        flex-wrap: wrap;
        gap: 0.6rem 1rem;
        margin-bottom: 0.6rem;
    }

    .gs-neuro-nota {
        margin: 0 0 0.6rem;
        font-size: 0.82rem;
    }

    .gs-neuro-categorias {
        display: flex;
        flex-direction: column;
        gap: 0.3rem;
        list-style: none;
        margin: 0 0 0.6rem;
        padding: 0;
        font-size: 0.8rem;
    }

    .gs-neuro-categorias li {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.5rem;
    }

    .gs-neuro-acoes {
        display: flex;
        flex-wrap: wrap;
        gap: 0.25rem;
    }

    .gs-neuro-metodo {
        margin-top: 0.75rem;
        font-size: 0.82rem;
    }

    .gs-neuro-metodo summary {
        cursor: pointer;
        font-weight: 650;
        color: var(--sys-texto);
    }

    .gs-neuro-metodo summary:focus-visible {
        outline: 2px solid var(--sys-acento);
        outline-offset: 2px;
    }

    .gs-neuro-metodo ol {
        display: grid;
        gap: 0.35rem;
        margin: 0.5rem 0;
        padding-left: 1.2rem;
    }

    .gs-neuro-analise:focus {
        outline: none;
    }

    .gs-neuro-analise-topo {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.5rem;
        margin-bottom: 0.5rem;
    }

    .gs-neuro-analise-topo h3 {
        margin: 0;
        font-size: 1.05rem;
        color: var(--sys-texto);
    }

    .gs-neuro-veredito {
        margin: 0 0 0.75rem;
        padding: 0.6rem 0.75rem;
        border-left: 4px solid var(--sys-acento);
        border-radius: var(--sys-raio);
        background: var(--sys-fundo-subtil);
        font-size: 0.9rem;
        line-height: 1.5;
    }

    .gs-neuro-numeros {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(11rem, 1fr));
        gap: 0.5rem;
        list-style: none;
        margin: 0 0 0.75rem;
        padding: 0;
    }

    .gs-neuro-numeros li {
        display: grid;
        gap: 0.1rem;
        padding: 0.45rem 0.6rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        font-size: 0.78rem;
    }

    .gs-neuro-numeros strong {
        font-size: 1rem;
        color: var(--sys-texto);
    }

    .gs-neuro-subtitulo {
        margin: 1rem 0 0.35rem;
        font-size: 0.9rem;
        font-weight: 650;
        color: var(--sys-texto);
    }

    .gs-neuro-criterios {
        display: grid;
        gap: 0.25rem;
        list-style: none;
        margin: 0;
        padding: 0;
        font-size: 0.82rem;
    }

    .gs-neuro-criterios li {
        display: grid;
        grid-template-columns: 1.25rem minmax(0, 1fr) auto;
        gap: 0.5rem;
        align-items: baseline;
        padding: 0.2rem 0.4rem;
        border-left: 3px solid var(--color-base-300);
    }

    .gs-neuro-criterios li.gs-neuro-criterio-ok {
        border-left-color: var(--sys-brand);
        background: var(--sys-fundo-subtil);
    }

    .gs-neuro-criterio-marca {
        font-weight: 700;
        color: var(--sys-brand);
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

    :global(.gs-neuro-item-linha > td) {
        background: var(--color-base-200);
    }

    .gs-neuro-enunciado {
        margin: 0.25rem 0 0.5rem;
        font-size: 0.85rem;
    }

    .gs-neuro-enunciado :global(p) {
        margin: 0 0 0.35rem;
    }

    /* Fórmulas do TeX: bloco rola na horizontal em vez de estourar a tabela. */
    .gs-neuro-enunciado :global(.gs-tex-bloco),
    .gs-neuro-alternativa-texto :global(.gs-tex-bloco) {
        display: block;
        margin: 0.3rem 0;
        overflow-x: auto;
    }

    .gs-neuro-enunciado :global(math),
    .gs-neuro-alternativa-texto :global(math) {
        font-size: 1.05em;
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

    .gs-neuro-alternativas li.gs-neuro-alternativa-correta {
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

    /* Ocasião em destaque: episódio na série, ou erro em aula com diário sem marcador. */
    :global(.gs-neuro-nucleo) {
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

    .gs-neuro-check {
        display: flex;
        align-items: center;
        gap: 0.4rem;
        font-size: 0.85rem;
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
        flex-wrap: wrap;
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

    /* ------------------------------------------------ Perfil discente (perfilDiscente.png) */

    .gs-pd {
        display: grid;
        gap: 0.9rem;
        min-width: 0;
    }

    .gs-pd :global(svg) {
        width: 1.1rem;
        height: 1.1rem;
        flex: none;
    }

    .gs-pd-cabecalho {
        display: grid;
        grid-template-columns: auto minmax(0, 1fr) auto;
        align-items: center;
        gap: 0.9rem;
        padding: 0.85rem 1.1rem;
    }

    .gs-pd-avatar {
        display: grid;
        place-items: center;
        width: 3.4rem;
        height: 3.4rem;
        border-radius: 50%;
        background: var(--color-primary-50);
        color: var(--sys-brand);
    }

    .gs-pd .gs-pd-avatar :global(svg) {
        width: 2.2rem;
        height: 2.2rem;
    }

    .gs-pd-nome {
        margin: 0 0 0.25rem;
        font-size: 1.35rem;
        font-weight: 700;
        color: var(--sys-texto);
    }

    .gs-pd-recorte {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.4rem 1rem;
        font-size: 0.85rem;
        color: var(--sys-muted);
    }

    .gs-pd-recorte-campo {
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
        margin: 0;
    }

    .gs-pd-recorte-campo + .gs-pd-recorte-campo {
        padding-left: 1rem;
        border-left: 1px solid var(--color-base-300);
    }

    .gs-pd-acoes-topo {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: flex-end;
        gap: 0.5rem;
    }

    .gs-pd-acoes-topo :global(.sys-botao) {
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
    }

    .gs-pd-ultima {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        padding: 0.35rem 0.7rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        font-size: 0.82rem;
        color: var(--sys-texto);
    }

    .gs-pd-abas {
        display: grid;
        grid-template-columns: repeat(6, minmax(0, 1fr));
        gap: 0.25rem;
        padding: 0.35rem;
    }

    .gs-pd-aba {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.45rem;
        padding: 0.6rem 0.5rem;
        border: 0;
        border-radius: var(--sys-raio);
        background: transparent;
        font: inherit;
        font-size: 0.88rem;
        font-weight: 600;
        color: var(--sys-texto);
        cursor: pointer;
    }

    .gs-pd-aba:hover {
        background: var(--sys-fundo-subtil);
    }

    .gs-pd-aba:focus-visible {
        outline: 2px solid var(--sys-acento);
        outline-offset: 2px;
    }

    .gs-pd-aba.gs-pd-aba-ativa {
        background: var(--sys-brand);
        color: #fff;
    }

    .gs-pd-painel {
        display: grid;
        gap: 0.9rem;
        min-width: 0;
    }

    .gs-pd-kpis {
        display: grid;
        grid-template-columns: repeat(5, minmax(0, 1fr));
        gap: 0.75rem;
        list-style: none;
        margin: 0;
        padding: 0;
    }

    .gs-pd-kpi {
        --gs-pd-tom: var(--sys-brand);
        display: flex;
        align-items: center;
        gap: 0.75rem;
        padding: 0.8rem 0.9rem;
        border: 1px solid color-mix(in oklab, var(--gs-pd-tom) 22%, transparent);
        border-radius: var(--sys-raio-card);
        background: color-mix(in oklab, var(--gs-pd-tom) 7%, var(--sys-superficie));
        box-shadow: var(--sys-sombra-card);
    }

    .gs-pd-kpi-erro { --gs-pd-tom: var(--color-error); }
    .gs-pd-kpi-info { --gs-pd-tom: var(--color-info); }
    .gs-pd-kpi-sucesso { --gs-pd-tom: var(--color-success); }
    .gs-pd-kpi-neutro { --gs-pd-tom: var(--sys-muted); }

    .gs-pd-kpi-icone {
        display: grid;
        place-items: center;
        width: 2.6rem;
        height: 2.6rem;
        border-radius: 50%;
        background: color-mix(in oklab, var(--gs-pd-tom) 15%, var(--sys-superficie));
        color: var(--gs-pd-tom);
    }

    .gs-pd .gs-pd-kpi-icone :global(svg) {
        width: 1.5rem;
        height: 1.5rem;
    }

    .gs-pd-kpi-texto {
        display: flex;
        flex-wrap: wrap;
        align-items: baseline;
        gap: 0.1rem 0.5rem;
        min-width: 0;
    }

    .gs-pd-kpi-valor {
        font-size: 1.6rem;
        line-height: 1.1;
        color: var(--gs-pd-tom);
    }

    .gs-pd-kpi-marca .gs-pd-kpi-valor {
        color: var(--sys-texto);
    }

    .gs-pd-kpi-rotulo {
        flex-basis: 100%;
        font-size: 0.85rem;
        color: var(--sys-texto);
    }

    .gs-pd-kpi-marca .gs-pd-kpi-rotulo {
        font-weight: 650;
    }

    .gs-pd-kpi-faixa {
        font-size: 0.78rem;
        color: var(--sys-muted);
    }

    .gs-pd-grade {
        display: grid;
        grid-template-columns: minmax(0, 1fr) minmax(0, 1.55fr) minmax(0, 1.1fr);
        grid-template-areas:
            "mapa funcoes lateral"
            "evolucao evolucao lateral";
        gap: 0.9rem;
        align-items: start;
    }

    .gs-pd-area-mapa { grid-area: mapa; }
    .gs-pd-area-funcoes { grid-area: funcoes; }
    .gs-pd-area-evolucao { grid-area: evolucao; }

    .gs-pd-area-lateral {
        grid-area: lateral;
        display: grid;
        gap: 0.9rem;
        min-width: 0;
    }

    .gs-pd-bloco {
        display: grid;
        align-content: start;
        gap: 0.6rem;
        min-width: 0;
        padding: 0.9rem 1rem;
    }

    .gs-pd-titulo {
        display: flex;
        align-items: center;
        gap: 0.45rem;
        margin: 0;
        font-size: 1rem;
        font-weight: 700;
        color: var(--sys-texto);
    }

    .gs-pd-titulo-linha {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.5rem;
    }

    .gs-pd-link {
        display: inline-flex;
        align-items: center;
        gap: 0.15rem;
        padding: 0;
        border: 0;
        background: none;
        font: inherit;
        font-size: 0.82rem;
        font-weight: 600;
        color: var(--sys-brand);
        cursor: pointer;
    }

    .gs-pd-link:hover {
        text-decoration: underline;
    }

    .gs-pd-link:focus-visible,
    .gs-pd-funcao:focus-visible {
        outline: 2px solid var(--sys-acento);
        outline-offset: 2px;
    }

    .gs-pd-link-fim {
        justify-self: end;
    }

    .gs-pd-funcao {
        padding: 0;
        border: 0;
        background: none;
        font: inherit;
        font-size: 0.85rem;
        color: var(--sys-texto);
        text-align: left;
        cursor: pointer;
    }

    .gs-pd-funcao:hover {
        color: var(--sys-brand);
        text-decoration: underline;
    }

    .gs-pd-intervalo {
        display: block;
        font-size: 0.75rem;
        color: var(--sys-muted);
    }

    .gs-pd-diferenca {
        display: inline-block;
        padding: 0.15rem 0.45rem;
        border-radius: var(--sys-raio);
        background: var(--color-base-200);
        font-size: 0.8rem;
        font-weight: 650;
        white-space: nowrap;
    }

    .gs-pd-diferenca.gs-pd-diferenca-negativa {
        background: color-mix(in oklab, var(--color-error) 12%, transparent);
        color: var(--color-error);
    }

    .gs-pd-diferenca.gs-pd-diferenca-positiva {
        background: color-mix(in oklab, var(--color-success) 14%, transparent);
        color: var(--color-success);
    }

    .gs-pd-perfis,
    .gs-pd-caracteristicas {
        display: grid;
        gap: 0.55rem;
        list-style: none;
        margin: 0;
        padding: 0;
    }

    .gs-pd-perfis li {
        display: grid;
        grid-template-columns: auto minmax(0, 1fr) auto;
        grid-template-areas:
            "icone nome valor"
            "icone barra valor";
        align-items: center;
        gap: 0.2rem 0.6rem;
        font-size: 0.85rem;
    }

    .gs-pd-perfil-icone {
        grid-area: icone;
        color: var(--sys-laranja);
    }

    .gs-pd .gs-pd-perfil-icone :global(svg) {
        width: 1.5rem;
        height: 1.5rem;
    }

    .gs-pd-perfil-nome {
        grid-area: nome;
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.35rem;
    }

    .gs-pd-perfis .gs-pd-barra {
        grid-area: barra;
    }

    .gs-pd-perfil-valor {
        grid-area: valor;
        font-weight: 700;
        color: var(--sys-texto);
    }

    .gs-pd-barra {
        display: block;
        height: 0.5rem;
        border-radius: 999px;
        background: var(--color-base-200);
        overflow: hidden;
    }

    .gs-pd-barra > span {
        display: block;
        height: 100%;
        border-radius: inherit;
        background: var(--sys-brand);
    }

    .gs-pd-caracteristicas li {
        display: grid;
        grid-template-columns: minmax(0, 1.3fr) minmax(0, 1fr) 2.6rem;
        align-items: center;
        gap: 0.6rem;
        font-size: 0.82rem;
    }

    .gs-pd-carac-valor {
        font-weight: 700;
        text-align: right;
        color: var(--sys-texto);
    }

    .gs-pd-psoc {
        display: grid;
        grid-template-columns: auto minmax(0, 1fr) auto;
        align-items: center;
        gap: 0.7rem;
        padding: 0.6rem 0.7rem;
        border-radius: var(--sys-raio);
        background: var(--sys-fundo-subtil);
    }

    .gs-pd-psoc-icone {
        color: var(--sys-brand);
    }

    .gs-pd .gs-pd-psoc-icone :global(svg) {
        width: 1.6rem;
        height: 1.6rem;
    }

    .gs-pd-psoc-nome {
        display: grid;
        gap: 0.1rem;
        min-width: 0;
        overflow-wrap: anywhere;
        font-size: 0.9rem;
    }

    /* Descrição do(s) perfil(is) social(is) sugerido(s), abaixo do nome. */
    .gs-pd-psoc-descricoes {
        display: grid;
        gap: 0.3rem;
        margin: 0.5rem 0 0;
        padding: 0;
        list-style: none;
        font-size: 0.82rem;
        line-height: 1.4;
        color: var(--sys-muted);
    }

    .gs-pd-psoc-valor {
        display: grid;
        justify-items: center;
        padding: 0.4rem 0.7rem;
        border-radius: var(--sys-raio);
        background: var(--sys-brand);
        color: #fff;
        font-size: 0.7rem;
        text-align: center;
    }

    .gs-pd-psoc-valor strong {
        font-size: 1.1rem;
    }

    .gs-pd-evolucao {
        display: grid;
        grid-template-columns: minmax(10rem, 13rem) minmax(0, 1fr);
        gap: 0.9rem;
        align-items: start;
    }

    .gs-pd-evolucao-filtro {
        margin: 0;
    }

    .gs-pd-evolucao-grafico {
        min-width: 0;
    }

    .gs-pd-rodape {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 0.9rem;
        align-items: start;
    }

    .gs-pd-orientacao {
        display: grid;
        grid-template-columns: minmax(0, 1.2fr) minmax(0, 1fr);
        gap: 0.9rem;
    }

    .gs-pd-prioridades {
        padding: 0.7rem 0.8rem;
        border-radius: var(--sys-raio);
        background: var(--sys-fundo-subtil);
    }

    .gs-pd-subtitulo {
        margin: 0 0 0.4rem;
        font-size: 0.88rem;
        font-weight: 700;
        color: var(--sys-brand);
    }

    .gs-pd-prioridades ul,
    .gs-pd-metodologias ul {
        display: grid;
        gap: 0.35rem;
        list-style: none;
        margin: 0;
        padding: 0;
        font-size: 0.85rem;
    }

    .gs-pd-prioridades li {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.35rem;
    }

    .gs-pd-metodologias li {
        display: flex;
        align-items: center;
        gap: 0.35rem;
    }

    .gs-pd-metodologias :global(svg) {
        color: var(--color-success);
    }

    .gs-pd-parecer {
        display: grid;
        grid-template-columns: minmax(0, 1.4fr) minmax(0, 1fr);
        gap: 0.6rem 0.9rem;
    }

    .gs-pd-parecer > :global(.gs-campo) {
        margin: 0;
    }

    .gs-pd-encaminhamento {
        display: grid;
        align-content: start;
        gap: 0.35rem;
        margin: 0;
        padding: 0;
        border: 0;
    }

    .gs-pd-encaminhamento legend {
        display: flex;
        align-items: center;
        gap: 0.35rem;
        margin-bottom: 0.35rem;
        font-size: 0.85rem;
        font-weight: 650;
        color: var(--sys-texto);
    }

    .gs-pd-parecer > :global(.sys-alerta),
    .gs-pd-parecer-acoes {
        grid-column: 1 / -1;
    }

    .gs-pd-parecer-acoes {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.6rem;
    }

    @media (max-width: 1280px) {
        .gs-pd-kpis {
            grid-template-columns: repeat(3, minmax(0, 1fr));
        }

        .gs-pd-grade {
            grid-template-columns: minmax(0, 1fr) minmax(0, 1.5fr);
            grid-template-areas:
                "mapa funcoes"
                "evolucao evolucao"
                "lateral lateral";
        }

        .gs-pd-area-lateral {
            grid-template-columns: repeat(auto-fit, minmax(16rem, 1fr));
        }
    }

    @media (max-width: 900px) {
        .gs-pd-cabecalho {
            grid-template-columns: auto minmax(0, 1fr);
        }

        .gs-pd-acoes-topo {
            grid-column: 1 / -1;
            justify-content: flex-start;
        }

        .gs-pd-abas {
            grid-template-columns: repeat(3, minmax(0, 1fr));
        }

        .gs-pd-kpis {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }

        .gs-pd-grade {
            grid-template-columns: minmax(0, 1fr);
            grid-template-areas: "mapa" "funcoes" "evolucao" "lateral";
        }

        .gs-pd-rodape,
        .gs-pd-orientacao,
        .gs-pd-parecer,
        .gs-pd-evolucao {
            grid-template-columns: minmax(0, 1fr);
        }
    }

    /*
     * "Baixar relatório (PDF)": só a Visão geral sai na impressão. A marca vem do
     * próprio componente (`imprimirPerfil()`), e as regras usam :global porque os
     * elementos de fora são do Moodle e dos outros componentes (§21).
     */
    @media print {
        :global(body.gs-imprimindo-perfil *) {
            visibility: hidden;
        }

        :global(body.gs-imprimindo-perfil .gs-pd),
        :global(body.gs-imprimindo-perfil .gs-pd *) {
            visibility: visible;
        }

        :global(body.gs-imprimindo-perfil .gs-pd) {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
        }

        :global(body.gs-imprimindo-perfil .gs-pd-sem-impressao) {
            display: none !important;
        }

        :global(body.gs-imprimindo-perfil .gs-pd .sys-cartao),
        :global(body.gs-imprimindo-perfil .gs-pd-kpi) {
            box-shadow: none;
            break-inside: avoid;
        }
    }
</style>
