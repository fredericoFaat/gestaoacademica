<script lang="ts">
    /**
     * Relatório da gestão acadêmica (somente leitura).
     *
     * A tela segue a experiência completa do divisaodeensino, adaptada ao modelo
     * de enquetes do gestaoacademica: filtro por situação, estatísticas, gráfico
     * por tipo de questão, respostas de texto, pareceres, exportação CSV,
     * impressão/PDF e trilha de auditoria. Arquivar e excluir continuam nas seções
     * próprias (Arquivo e Gestão de serviços).
     */
    import { onMount, tick, untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import { baixarCsv } from '../lib/csv';
    import IconeInforme from '../lib/IconeInforme.svelte';
    import IconePublicacao from '../lib/IconePublicacao.svelte';
    import MapaFluxo from '../lib/MapaFluxo.svelte';
    import { passosDoFluxo } from '../lib/fluxo';
    import ToastStack from '../gestao/ToastStack.svelte';
    import DialogoConfirmacao from '../gestao/DialogoConfirmacao.svelte';
    // Análise e Arquivo moram no Relatório: os atalhos abrem os mesmos apps das
    // seções antigas, embutidos nesta página (§1).
    import AnalisesEnquete from '../analises/AnalisesEnquete.svelte';
    import ArquivoEnquete from '../arquivo/ArquivoEnquete.svelte';
    import ChecklistInforme from '../gestao/ChecklistInforme.svelte';
    import { linhaSecundaria } from '../lib/registros';
    import type { ItemChecklistInforme } from '../gestao/types';
    import { SEM_DATA, dataCurta, dataHora as data, mesAno } from '../lib/datas';
    import CalendarioMes from '../lib/CalendarioMes.svelte';
    // O Dashboard saiu da seção própria e virou card desta página, abaixo do
    // divisor que separa os atalhos (acima) do painel (abaixo) — AGENTS.md §1.
    import DashboardPainel from './dashboard/App.svelte';
    // Relatórios por estudante: cada atalho abre o seu drawer do assistente,
    // pelo canto esquerdo (§12).
    import NeuroRelatorio from './NeuroRelatorio.svelte';
    // Explorador de formação: atalho do cartão, no mesmo drawer do assistente.
    import ExploradorFormacao from './ExploradorFormacao.svelte';
import PieChart from '../lib/graficos/PieChart.svelte';
import BarChart from '../lib/graficos/BarChart.svelte';
import RadarChart from '../lib/graficos/RadarChart.svelte';
import DetalheGrafico from '../lib/graficos/DetalheGrafico.svelte';
import type { Fatia as FatiaPadrao, Barra as BarraPadrao, SerieRadar } from '../lib/graficos/types';
    import QuestionariosRelatorio from './QuestionariosRelatorio.svelte';
    import { DIAS_SEMANA, chave, inicioDoMes, mesAnterior as mesAnteriorDe, mesSeguinte as mesSeguinteDe, montarCalendario, type Celula } from '../lib/calendario';

    let { config }: { config: ConfigApp } = $props();

    type Secao = 'relatorios' | 'respostas';
    type Filtro = 'todas' | 'ativas' | 'arquivadas';
    /** Cada atalho do cartão abre o relatório de uma modalidade. */
    type Modo = 'enquete' | 'informe' | 'lista_presenca' | 'publicacao' | 'programacao' | 'curso';
    /** Modalidades com tela de Análise e de Arquivo. */
    type Modalidade = 'enquete' | 'informe' | 'publicacao' | 'lista_presenca';
    /** Seções internas do detalhe do curso acadêmico. */
    type SecaoCurso = 'resumo' | 'projeto' | 'curriculo' | 'unidades' | 'avaliacoes' | 'perfil' | 'mapa';

    interface ItemResposta {
        ordem: number;
        tipo: string;
        enunciado: string;
        resposta: string;
        /** Peso do rótulo no Likert (5 = discordo totalmente). */
        peso?: number;
    }

    interface Resposta {
        id: number;
        enquete: { id: number; name: string; code: string };
        tipo: string;
        modelo: string;
        anonima: boolean;
        usuario: string;
        timecreated: number;
        itens: ItemResposta[];
    }

    interface Parecer {
        usuario: string;
        parecer: string;
        timemodified: number;
    }

    interface ResumoEnquete {
        id: number;
        name: string;
        code: string;
        anonima: boolean;
        tipo: string;
        modeloid: number;
        modelo: string;
        datainicio: number;
        datafim: number;
        /** Data de criação: base dos KPIs e do volume mensal de respostas. */
        timecreated: number;
        /** Data do arquivamento (0 enquanto o fluxo não termina). */
        arquivadaem: number;
        arquivada: boolean;
        /** Fim do fluxo e início da etapa atual, para o tempo na etapa da tabela. */
        timeconcluido: number;
        etapaemt: number;
        etapaatual: EtapaInforme | null;
        etapastotal: number;
        etapasconcluidas: number;
        enviados: number;
        respondidos: number;
        pendentes: number;
        taxa: number;
        pareceres?: Parecer[];
        podeparecer: boolean;
    }

    interface Distribuicao {
        rotulo: string;
        total: number;
        /** Peso do rótulo no Likert (5 = discordo totalmente, 1 = concordo totalmente). */
        peso?: number;
    }

    interface TextoResposta {
        resposta: string;
        respondente: string;
        timecreated: number;
    }

    interface PerguntaResultado {
        ordem: number;
        tipo: string;
        enunciado: string;
        alternativas: string[];
        total: number;
        distribuicao: Distribuicao[];
        textos: TextoResposta[];
        media: number | null;
    }

    interface Relatorio {
        enquete: {
            id: number;
            name: string;
            code: string;
            anonima: boolean;
            tipo: string;
            modelo: string;
            datainicio: number;
            datafim: number;
            timecreated: number;
            arquivadaem: number;
            arquivada: boolean;
        };
        estatisticas: { enviados: number; respondidos: number; pendentes: number; taxa: number };
        perguntas: PerguntaResultado[];
        pareceres: Parecer[];
    }

    /** Etapa do fluxo do informe, no mesmo formato usado pelo Mapa do fluxo. */
    interface EtapaInforme {
        id: number;
        ordem: number;
        tipo: 'analise' | 'arquivamento';
        userid: number;
        usuario: string;
        situacao: 'pendente' | 'concluida';
        timeconcluida: number;
    }

    /** Linha do relatório de informes: sem respostas, com a etapa atual do fluxo. */
    interface ResumoInforme {
        id: number;
        name: string;
        code: string;
        description: string;
        tipo: string;
        timecreated: number;
        arquivada: boolean;
        /** Data do arquivamento (0 enquanto o fluxo não termina). */
        arquivadaem: number;
        /** Início da etapa atual: quando o registro entrou na etapa que o detém. */
        etapaemt: number;
        /** Última conclusão registrada no fluxo (arquivamento, quando houver). */
        timeconcluido: number;
        etapaatual: EtapaInforme | null;
        etapastotal: number;
        etapasconcluidas: number;
        pareceres?: Parecer[];
        arquivo?: { nome: string; tamanho: number; url: string } | null;
        /** Check-list do informe: itens do snapshot, com o cumprido de cada um. */
        checklist?: ItemChecklistInforme[];
    }

    /** Linha do relatório de listas de presença: eventos, estudantes e fluxo. */
    interface ResumoLista {
        id: number;
        name: string;
        code: string;
        description: string;
        tipo: string;
        timecreated: number;
        arquivada: boolean;
        /** Fim do fluxo (arquivamento ou última conclusão) e início da etapa atual. */
        arquivadaem: number;
        etapaemt: number;
        timeconcluido: number;
        eventos: number;
        estudantes: number;
        etapaatual: EtapaInforme | null;
        etapastotal: number;
        etapasconcluidas: number;
        pareceres?: Parecer[];
    }

    /** Linha do relatório de publicações: texto renderizado, fluxo e situação. */
    interface ResumoPublicacao {
        id: number;
        name: string;
        code: string;
        description: string;
        tipo: string;
        texto: string;
        timecreated: number;
        arquivada: boolean;
        /** Fim do fluxo (arquivamento ou última conclusão) e início da etapa atual. */
        arquivadaem: number;
        etapaemt: number;
        timeconcluido: number;
        etapaatual: EtapaInforme | null;
        etapastotal: number;
        etapasconcluidas: number;
        pareceres?: Parecer[];
        /** Check-list do snapshot: a publicação reusa o modelo do informe (§11). */
        checklist?: ItemChecklistInforme[];
    }

    /** Detalhe somente leitura da lista de presença ou da publicação. */
    interface RegistroRelatorio {
        enquete: {
            id: number;
            name: string;
            code: string;
            modalidade: 'lista_presenca' | 'publicacao';
            description: string;
            timecreated: number;
            arquivada: boolean;
            criadopor: string;
        };
        tipo: string;
        texto: string;
        campos: { indice: number; rotulo: string; valor: string }[];
        lista: {
            lista: {
                tempo_limite: number;
                projetonome: string;
                projetocode: string;
                cursonome: string;
                observacoes: string;
            } | null;
            eventos: { id: number; nome: string; data: number; starttime: string; endtime: string }[];
            alunos: { userid: number; nome: string; email: string; presenca: string; motivo: string }[];
        } | null;
        etapas: EtapaInforme[];
        etapaatual: EtapaInforme | null;
        pareceres: Parecer[];
        /** Check-list da publicação (modelo do informe), somente leitura aqui. */
        checklist?: ItemChecklistInforme[];
    }

    /** Resultado consolidado de um informe no drawer da direita. */
    interface RelatorioInforme {
        id: number;
        name: string;
        code: string;
        description: string;
        tipo: string;
        arquivado: boolean;
        timecreated: number;
        arquivadaem?: number;
        criadopor?: string;
        etapas: EtapaInforme[];
        etapaatual: EtapaInforme | null;
        pareceres: Parecer[];
        arquivo?: { nome: string; tamanho: number; url: string } | null;
        /** Modelo escolhido e check-list do snapshot (somente leitura no relatório). */
        modelonome?: string;
        checklist?: ItemChecklistInforme[];
        /** Modelo de informe e áreas de texto preenchidas. */
        modelotextonome?: string;
        campos?: { ordem: number; nome: string; valor: string }[];
    }

    /** Linha do relatório de programação: a entidade final, com agenda, modelo, dias e eventos. */
    interface ResumoProgramacao {
        id: number;
        agendaid: number;
        agendanome: string;
        agendacode: string;
        tipoid: number;
        tiponome: string;
        modeloid: number;
        modelonome: string;
        modelocode: string;
        timecreated: number;
        timemodified: number;
        totaldias: number;
        totaleventos: number;
        totalunidades: number;
        /** Nomes distintos das unidades curriculares usadas nos eventos. */
        unidades: string[];
        primeirodia: number;
        ultimodia: number;
        /** Dias programados com a quantidade de eventos, para os gráficos. */
        dias: { data: number; eventos: number }[];
    }

    /** Evento de um dia da programação no detalhe (somente leitura). */
    interface EventoProgramacaoRelatorio {
        id: number;
        data: number;
        name: string;
        starttime: string;
        endtime: string;
        unidadeids: number[];
        unidades: string[];
    }

    /** Detalhe da programação: dias com eventos, unidades e métricas. */
    interface DetalheProgramacaoRelatorio {
        id: number;
        agenda: { id: number; name: string; code: string; tipo: string };
        modelo: { id: number; name: string; code: string };
        timecreated: number;
        timemodified: number;
        dias: { data: number; eventos: EventoProgramacaoRelatorio[] }[];
        unidades: { id: number; nome: string; eventos: number }[];
        metricas: {
            dias: number;
            eventos: number;
            unidades: number;
            cargahoras: number;
            mediaeventos: number;
        };
    }

    /** Situação do vínculo do curso na lista: completo, parcial ou sem vínculo. */
    type SituacaoVinculo = 'completo' | 'parcial' | 'sem';

    /** Linha do relatório de cursos: o curso com o vínculo mais recente resolvido. */
    interface ResumoCurso {
        id: number;
        name: string;
        code: string;
        description: string;
        tipoid: number;
        tiponome: string;
        timecreated: number;
        timemodified: number;
        vinculoid: number;
        /** Quantos vínculos o curso tem; a lista usa o mais recente. */
        totalvinculos: number;
        projetoid: number;
        projetonome: string;
        curriculoid: number;
        curriculonome: string;
        curriculodatainicio: number;
        perfilid: number;
        perfilnome: string;
        turmaids: number[];
        turmas: string[];
        especialidadeids: number[];
        especialidades: string[];
        totalunidades: number;
        cargahorariatotal: number;
        situacaovinculo: SituacaoVinculo;
    }

    /** Unidade curricular dentro do currículo do curso, com o detalhe pedagógico. */
    interface UnidadeDoCurso {
        id: number;
        unidadecurricularid: number;
        unidadecurricularnome: string;
        unidadecode: string;
        tiponome: string;
        cargahoraria: number;
        modulonome: string;
        periodonome: string;
        courseids: number[];
        cursos: string[];
        prerequisitoids: number[];
        prerequisitos: string[];
        ementas: string[];
        conteudos: string[];
        competencias: string[];
    }

    /** Avaliação ligada às unidades do currículo. */
    interface AvaliacaoDoCurso {
        id: number;
        name: string;
        code: string;
        description: string;
        tipos: string[];
        unidades: string[];
        quizzes: string[];
        courseids: number[];
    }

    /** Detalhe somente leitura do curso acadêmico. */
    interface DetalheCursoRelatorio {
        id: number;
        name: string;
        code: string;
        description: string;
        tiponome: string;
        timecreated: number;
        timemodified: number;
        totalvinculos: number;
        situacaovinculo: SituacaoVinculo;
        projeto: { id: number; name: string; code: string; description: string } | null;
        curriculo: { id: number; name: string; code: string; description: string; datainicio: number } | null;
        perfil: { id: number; name: string; code: string; description: string } | null;
        turmas: string[];
        especialidades: string[];
        vinculosuc: UnidadeDoCurso[];
        avaliacoes: AvaliacaoDoCurso[];
        totalunidades: number;
        cargahorariatotal: number;
        totalavaliacoes: number;
    }

    interface RegistroAuditoria {
        id: number;
        action: string;
        description: string;
        timecreated: number;
        hash: string;
        hashanterior: string;
        usuario: string;
    }

    const TIPOS: Record<string, string> = {
        curta: 'Resposta curta',
        longa: 'Resposta longa',
        alternativas5: '5 alternativas',
        numerica: 'Numérica',
        escala10: 'Escala de 1 a 10',
        likert5: 'Likert de 5 pontos',
    };

    let textoVazio = $derived(String(config.textoVazio ?? ''));
    // URL da própria página: os atalhos do Dashboard abrem a modalidade com
    // ?modo=..., que o PHP valida antes de entregar a configuração.
    let relatoriosUrl = $derived(String(config.relatoriosUrl ?? ''));

    // Quem vê o Relatório também vê as telas de Análise e Arquivo (vazias sem
    // tarefa); quem só tem tarefa em um dos fluxos vê apenas o seu grupo, sem os
    // relatórios de leitura, que exigem view. O PHP manda a decisão pronto (§15).
    let podeVer = $derived(Boolean(config.podeVer));
    let podeAnalisar = $derived(Boolean(config.podeAnalisar));
    let podeArquivar = $derived(Boolean(config.podeArquivar));

    let secaoAtiva = $state<Secao>('relatorios');
    // Página do Relatório: duas vistas no mesmo endereço — o Dashboard (padrão) e
    // o Relatório detalhado, com a sidebar das seções (§1). O `?modo=...` do
    // atalho abre direto no detalhado.
    let vista = $state<'dashboard' | 'detalhado'>(
        untrack(() => (config.modoInicial ? 'detalhado' : 'dashboard')),
    );
    // App de Análise/Arquivo embutido na página: `null` quando não é a vez dele.
    let analiseAlvo = $state<Modalidade | null>(null);
    let arquivoAlvo = $state<Modalidade | null>(null);
    let erro = $state('');

    /** Refresco automático enquanto o relatório estiver aberto e a aba visível. */
    const INTERVALO_ATUALIZACAO = 10000;
    let atualizandoAutomatico = false;

    let respostas = $state<Resposta[]>([]);
    let resumo = $state<ResumoEnquete[]>([]);
    let informes = $state<ResumoInforme[]>([]);
    let listas = $state<ResumoLista[]>([]);
    let publicacoes = $state<ResumoPublicacao[]>([]);
    let programacoes = $state<ResumoProgramacao[]>([]);
    let cursos = $state<ResumoCurso[]>([]);
    let filtro = $state<Filtro>('todas');
    /** Tipo do registro dentro do modo ativo (enquete, informe, lista ou publicação). */
    let filtroTipo = $state('todos');
    /** Filtros próprios do relatório de informe: período, anexo, etapa e busca. */
    let filtroDataInicio = $state('');
    let filtroDataFim = $state('');
    let filtroAnexo = $state<'todos' | 'com' | 'sem'>('todos');
    let filtroEtapa = $state('todas');
    let buscaInforme = $state('');
    /** Filtros próprios do relatório de publicações: período, texto, etapa e busca. */
    let filtroPublicacaoInicio = $state('');
    let filtroPublicacaoFim = $state('');
    let filtroPublicacaoTexto = $state<'todos' | 'com' | 'sem'>('todos');
    let filtroPublicacaoEtapa = $state('todas');
    let buscaPublicacao = $state('');
    /** Filtros próprios do relatório de listas de presença: período, mínimos, etapa e busca. */
    let filtroListaInicio = $state('');
    let filtroListaFim = $state('');
    let filtroListaEtapa = $state('todas');
    let filtroListaEstudantes = $state(0);
    let filtroListaEventos = $state(0);
    let buscaLista = $state('');
    /** Filtro de presença e busca dos estudantes no detalhe da lista. */
    let filtroPresenca = $state<'todos' | 'presente' | 'ausente' | 'motivo'>('todos');
    let buscaAluno = $state('');
    /** Filtros próprios do relatório de programação: agenda, modelo, período e busca. */
    let filtroProgramacaoAgenda = $state(0);
    let filtroProgramacaoModelo = $state(0);
    let filtroProgramacaoInicio = $state('');
    let filtroProgramacaoFim = $state('');
    let buscaProgramacao = $state('');
    /** Filtros próprios do relatório de cursos: tipo, vínculo, projeto, currículo e busca. */
    let filtroCursoVinculo = $state<'todos' | SituacaoVinculo>('todos');
    let filtroCursoProjeto = $state(0);
    let filtroCursoCurriculo = $state(0);
    let buscaCurso = $state('');
    /** Detalhe do curso no drawer da direita e a seção interna aberta. */
    let cursoAbertoId = $state<number | null>(null);
    let cursoDetalhe = $state<DetalheCursoRelatorio | null>(null);
    let carregandoCurso = $state(false);
    let erroCurso = $state('');
    let secaoCurso = $state<SecaoCurso>('resumo');
    /** Unidade curricular expandida na seção Unidades. */
    let unidadeCursoAberta = $state<number | null>(null);
    /** Detalhe da programação no drawer da direita. */
    let programacaoAbertaId = $state<number | null>(null);
    let programacaoDetalhe = $state<DetalheProgramacaoRelatorio | null>(null);
    let carregandoProgramacao = $state(false);
    let erroProgramacao = $state('');
    /** Mês visível no calendário do detalhe e dia escolhido nele. */
    let referenciaProgramacao = $state<Date>(inicioDoMes(new Date()));
    let diaProgramacao = $state<number | null>(null);
    /** Filtros próprios do relatório de enquetes: janela, anônima, taxa e busca. */
    let filtroEnqueteInicio = $state('');
    let filtroEnqueteFim = $state('');
    let filtroAnonima = $state<'todas' | 'sim' | 'nao'>('todas');
    let filtroTaxaMin = $state(0);
    /** Modelo da enquete: o CSV de várias enquetes só funciona com o mesmo modelo. */
    let filtroEnqueteModelo = $state(0);
    let buscaEnquete = $state('');
    /** Enquetes marcadas para a exportação em CSV (mesmo modelo). */
    let enquetesSelecionadas = $state<number[]>([]);
    /**
     * Atalho que abriu o drawer: cada modalidade tem o seu relatório.
     *
     * O Dashboard chega com ?modo=... na página, e a primeira renderização já
     * abre a modalidade pedida (o valor vem validado pelo PHP).
     */
    let modo = $state<Modo>(untrack(() => (config.modoInicial as Modo) ?? 'enquete'));

    /** Relatórios por estudante: drawer próprio, aberto pelo canto esquerdo. */
    let neuroAberto = $state(false);
    let neuroGatilho = $state<HTMLElement>();
    let questionariosAberto = $state(false);
    let questionariosGatilho = $state<HTMLElement>();
    let exploradorAberto = $state(false);
    let exploradorGatilho = $state<HTMLElement>();

    let enqueteAbertaId = $state<number | null>(null);
    let relatorio = $state<Relatorio | null>(null);
    let carregandoRelatorio = $state(false);
    let erroRelatorio = $state('');
    // Detalhe do informe: mesma coluna da direita, com os dados do informe_detalhar.
    let informeAbertoId = $state<number | null>(null);
    let relatorioInforme = $state<RelatorioInforme | null>(null);
    let carregandoInforme = $state(false);
    let erroInforme = $state('');
    // Lista de presença e publicação: detalhe pelo relatorio_registro.
    let registroAbertoId = $state<number | null>(null);
    let registro = $state<RegistroRelatorio | null>(null);
    let carregandoRegistro = $state(false);
    let erroRegistro = $state('');
    let auditoria = $state<RegistroAuditoria[]>([]);
    let carregandoAuditoria = $state(false);

    let textoParecer = $state('');
    let salvandoParecer = $state(false);
    let erroParecer = $state('');

    let detalheId = $state<number | null>(null);
    let painelDetalhe = $state<HTMLElement>();
    let gatilho = $state<HTMLElement>();
    let detalheGatilho = $state<HTMLElement>();
    let toasts = $state<ReturnType<typeof ToastStack>>();
    /** Gravar o parecer pede confirmação antes da chamada à API (AGENTS.md §9). */
    let confirmandoParecer = $state(false);

    /** Situação e tipo aplicados à lista de cada modalidade. */
    function passaNosFiltros(item: { arquivada: boolean; tipo: string }): boolean {
        const situacao = filtro === 'todas' ? true : filtro === 'arquivadas' ? item.arquivada : !item.arquivada;
        return situacao && (filtroTipo === 'todos' || item.tipo === filtroTipo);
    }

    /** Seções da sidebar do Relatório detalhado: um item por relatório de modalidade. */
    const RELATORIOS_DETALHADOS: { modo: Modo; rotulo: string }[] = [
        { modo: 'enquete', rotulo: 'Relatório de enquetes' },
        { modo: 'informe', rotulo: 'Relatório de informes' },
        { modo: 'publicacao', rotulo: 'Relatório de publicações' },
        { modo: 'lista_presenca', rotulo: 'Relatório de listas de presença' },
        { modo: 'programacao', rotulo: 'Relatório de programação' },
        { modo: 'curso', rotulo: 'Relatório de cursos' },
    ];

    /** Seções de Análise e de Arquivo da sidebar, uma por modalidade. */
    const MODALIDADES_RELATORIO: { valor: Modalidade; rotulo: string }[] = [
        { valor: 'enquete', rotulo: 'Enquete' },
        { valor: 'informe', rotulo: 'Informe' },
        { valor: 'publicacao', rotulo: 'Publicação' },
        { valor: 'lista_presenca', rotulo: 'Lista de presença' },
    ];

    const DIA_SEGUNDOS = 86400;
    const MESES_CURTOS = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];

    /** Dias inteiros entre dois timestamps; 0 quando o intervalo não fecha. */
    function diasEntre(inicio: number, fim: number): number {
        if (!inicio || !fim || fim <= inicio) {
            return 0;
        }
        return Math.floor((fim - inicio) / DIA_SEGUNDOS);
    }

    /** Rótulo curto do tempo decorrido, no mesmo tom das listas do plugin. */
    function rotuloDias(dias: number): string {
        if (dias <= 0) {
            return 'Menos de 1 dia';
        }
        return dias === 1 ? '1 dia' : `${dias} dias`;
    }

    function media(valores: number[]): number | null {
        if (!valores.length) {
            return null;
        }
        return valores.reduce((soma, valor) => soma + valor, 0) / valores.length;
    }

    /** Início do dia (aaaa-mm-dd do input) no fuso do navegador. */
    function inicioDoDia(valor: string): number | null {
        const partes = valor.split('-').map(Number);
        if (partes.length !== 3 || partes.some((parte) => !Number.isFinite(parte))) {
            return null;
        }
        return Math.floor(new Date(partes[0], partes[1] - 1, partes[2], 0, 0, 0).getTime() / 1000);
    }

    /** Fim do dia do input, para o período incluir a data final. */
    function fimDoDia(valor: string): number | null {
        const inicio = inicioDoDia(valor);
        return inicio === null ? null : inicio + DIA_SEGUNDOS - 1;
    }

    /** Identificador da etapa atual, usado pelos filtros de etapa. */
    function chaveEtapa(item: { etapaatual: EtapaInforme | null }): string {
        return item.etapaatual ? `etapa-${item.etapaatual.ordem}-${item.etapaatual.tipo}` : 'concluido';
    }

    /** Nome legível da etapa do fluxo. */
    function nomeEtapa(etapa: EtapaInforme | null): string {
        if (!etapa) {
            return 'Fluxo concluído';
        }
        return `Etapa ${etapa.ordem} · ${etapa.tipo === 'analise' ? 'Análise' : 'Arquivamento'}`;
    }

    /** Percentual de etapas concluídas no fluxo do registro. */
    function percentualConcluido(item: { etapastotal: number; etapasconcluidas: number }): number {
        if (!item.etapastotal) {
            return 0;
        }
        return Math.min(100, Math.round((item.etapasconcluidas / item.etapastotal) * 100));
    }

    /** Filtros do relatório de informe: período, anexo, etapa atual e busca. */
    function passaFiltrosInforme(informe: ResumoInforme): boolean {
        if (!passaNosFiltros(informe)) {
            return false;
        }
        const inicio = inicioDoDia(filtroDataInicio);
        const fim = fimDoDia(filtroDataFim);
        if (inicio !== null && informe.timecreated < inicio) {
            return false;
        }
        if (fim !== null && informe.timecreated > fim) {
            return false;
        }
        if (filtroAnexo === 'com' && !informe.arquivo) {
            return false;
        }
        if (filtroAnexo === 'sem' && informe.arquivo) {
            return false;
        }
        if (filtroEtapa !== 'todas' && chaveEtapa(informe) !== filtroEtapa) {
            return false;
        }
        const termo = buscaInforme.trim().toLowerCase();
        if (termo) {
            const alvo = [informe.name, informe.code, informe.description, informe.tipo].join(' ').toLowerCase();
            if (!alvo.includes(termo)) {
                return false;
            }
        }
        return true;
    }

    /** Filtros do relatório de enquetes: janela, modelo, anônima, taxa mínima e busca. */
    function passaFiltrosEnquete(enquete: ResumoEnquete): boolean {
        if (!passaNosFiltros(enquete)) {
            return false;
        }
        if (filtroEnqueteModelo > 0 && enquete.modeloid !== filtroEnqueteModelo) {
            return false;
        }
        // O período filtra pela janela da enquete (datainicio); enquete sem janela
        // não entra quando o filtro está preenchido.
        const inicio = inicioDoDia(filtroEnqueteInicio);
        const fim = fimDoDia(filtroEnqueteFim);
        if (inicio !== null && (!enquete.datainicio || enquete.datainicio < inicio)) {
            return false;
        }
        if (fim !== null && (!enquete.datainicio || enquete.datainicio > fim)) {
            return false;
        }
        if (filtroAnonima === 'sim' && !enquete.anonima) {
            return false;
        }
        if (filtroAnonima === 'nao' && enquete.anonima) {
            return false;
        }
        if (filtroTaxaMin > 0 && enquete.taxa < filtroTaxaMin) {
            return false;
        }
        const termo = buscaEnquete.trim().toLowerCase();
        if (termo) {
            const alvo = [enquete.name, enquete.code, enquete.modelo, enquete.tipo].join(' ').toLowerCase();
            if (!alvo.includes(termo)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Texto da publicação sem marcação, para a busca e a prévia da tabela.
     *
     * O texto gravado é o template renderizado (texto puro, sem HTML), mas a
     * normalização evita linhas gigantes na tabela quando houver quebras.
     */
    function textoSemTags(texto: string): string {
        return texto.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim();
    }

    /** Filtros do relatório de publicações: período, texto preenchido, etapa e busca. */
    function passaFiltrosPublicacao(publicacao: ResumoPublicacao): boolean {
        if (!passaNosFiltros(publicacao)) {
            return false;
        }
        const inicio = inicioDoDia(filtroPublicacaoInicio);
        const fim = fimDoDia(filtroPublicacaoFim);
        if (inicio !== null && publicacao.timecreated < inicio) {
            return false;
        }
        if (fim !== null && publicacao.timecreated > fim) {
            return false;
        }
        const temTexto = textoSemTags(publicacao.texto) !== '';
        if (filtroPublicacaoTexto === 'com' && !temTexto) {
            return false;
        }
        if (filtroPublicacaoTexto === 'sem' && temTexto) {
            return false;
        }
        if (filtroPublicacaoEtapa !== 'todas' && chaveEtapa(publicacao) !== filtroPublicacaoEtapa) {
            return false;
        }
        const termo = buscaPublicacao.trim().toLowerCase();
        if (termo) {
            const alvo = [publicacao.name, publicacao.code, publicacao.description,
                publicacao.tipo, textoSemTags(publicacao.texto)].join(' ').toLowerCase();
            if (!alvo.includes(termo)) {
                return false;
            }
        }
        return true;
    }

    /** Filtros do relatório de listas: período, mínimos de estudantes/eventos, etapa e busca. */
    function passaFiltrosLista(lista: ResumoLista): boolean {
        if (!passaNosFiltros(lista)) {
            return false;
        }
        const inicio = inicioDoDia(filtroListaInicio);
        const fim = fimDoDia(filtroListaFim);
        if (inicio !== null && lista.timecreated < inicio) {
            return false;
        }
        if (fim !== null && lista.timecreated > fim) {
            return false;
        }
        if ((filtroListaEstudantes ?? 0) > 0 && lista.estudantes < filtroListaEstudantes) {
            return false;
        }
        if ((filtroListaEventos ?? 0) > 0 && lista.eventos < filtroListaEventos) {
            return false;
        }
        if (filtroListaEtapa !== 'todas' && chaveEtapa(lista) !== filtroListaEtapa) {
            return false;
        }
        const termo = buscaLista.trim().toLowerCase();
        if (termo) {
            const alvo = [lista.name, lista.code, lista.description, lista.tipo].join(' ').toLowerCase();
            if (!alvo.includes(termo)) {
                return false;
            }
        }
        return true;
    }

    let filtradasEnquetes = $derived(resumo.filter(passaFiltrosEnquete));
    let filtradasInformes = $derived(informes.filter(passaFiltrosInforme));
    let filtradasListas = $derived(listas.filter(passaFiltrosLista));
    let filtradasPublicacoes = $derived(publicacoes.filter(passaFiltrosPublicacao));
    let filtradasProgramacoes = $derived(programacoes.filter(passaFiltrosProgramacao));
    let filtradasCursos = $derived(cursos.filter(passaFiltrosCurso));

    /**
     * Filtros do relatório de cursos: tipo (compartilhado com os outros modos),
     * situação do vínculo, projeto pedagógico, currículo e busca por nome,
     * código, turma ou especialidade.
     */
    function passaFiltrosCurso(curso: ResumoCurso): boolean {
        if (filtroTipo !== 'todos' && curso.tiponome !== filtroTipo) {
            return false;
        }
        if (filtroCursoVinculo !== 'todos' && curso.situacaovinculo !== filtroCursoVinculo) {
            return false;
        }
        if (filtroCursoProjeto > 0 && curso.projetoid !== filtroCursoProjeto) {
            return false;
        }
        if (filtroCursoCurriculo > 0 && curso.curriculoid !== filtroCursoCurriculo) {
            return false;
        }
        const termo = buscaCurso.trim().toLowerCase();
        if (termo) {
            const alvo = [
                curso.name,
                curso.code,
                curso.tiponome,
                curso.projetonome,
                curso.curriculonome,
                ...curso.turmas,
                ...curso.especialidades,
            ].join(' ').toLowerCase();
            if (!alvo.includes(termo)) {
                return false;
            }
        }
        return true;
    }

    /** Projetos e currículos presentes na lista, para os dropdowns do relatório de cursos. */
    let projetosDosCursos = $derived.by(() => {
        const mapa = new Map<number, string>();
        for (const curso of cursos) {
            if (curso.projetoid > 0) {
                mapa.set(curso.projetoid, curso.projetonome);
            }
        }
        return [...mapa.entries()]
            .map(([id, nome]) => ({ id, nome }))
            .sort((a, b) => a.nome.localeCompare(b.nome, 'pt-BR'));
    });
    let curriculosDosCursos = $derived.by(() => {
        const mapa = new Map<number, string>();
        for (const curso of cursos) {
            if (curso.curriculoid > 0) {
                mapa.set(curso.curriculoid, curso.curriculonome);
            }
        }
        return [...mapa.entries()]
            .map(([id, nome]) => ({ id, nome }))
            .sort((a, b) => a.nome.localeCompare(b.nome, 'pt-BR'));
    });

    /**
     * Filtros do relatório de programação: tipo de agenda, agenda, modelo,
     * período coberto e busca (agenda, modelo ou unidade curricular).
     *
     * O período compara a cobertura da programação (primeiro → último dia);
     * sem dias gravados, vale a data de criação.
     */
    function passaFiltrosProgramacao(programacao: ResumoProgramacao): boolean {
        if (filtroTipo !== 'todos' && programacao.tiponome !== filtroTipo) {
            return false;
        }
        if (filtroProgramacaoAgenda > 0 && programacao.agendaid !== filtroProgramacaoAgenda) {
            return false;
        }
        if (filtroProgramacaoModelo > 0 && programacao.modeloid !== filtroProgramacaoModelo) {
            return false;
        }
        const inicio = inicioDoDia(filtroProgramacaoInicio);
        const fim = fimDoDia(filtroProgramacaoFim);
        if (inicio !== null || fim !== null) {
            const primeiro = programacao.primeirodia || programacao.timecreated;
            const ultimo = programacao.ultimodia || programacao.timecreated;
            if (inicio !== null && ultimo < inicio) {
                return false;
            }
            if (fim !== null && primeiro > fim) {
                return false;
            }
        }
        const termo = buscaProgramacao.trim().toLowerCase();
        if (termo) {
            const alvo = [
                programacao.agendanome,
                programacao.agendacode,
                programacao.tiponome,
                programacao.modelonome,
                programacao.modelocode,
                ...programacao.unidades,
            ].join(' ').toLowerCase();
            if (!alvo.includes(termo)) {
                return false;
            }
        }
        return true;
    }

    /** Agendas e modelos para os dropdowns do relatório de programação. */
    let agendasDaProgramacao = $derived.by(() => {
        const mapa = new Map<number, string>();
        for (const programacao of programacoes) {
            mapa.set(programacao.agendaid, programacao.agendanome);
        }
        return [...mapa.entries()]
            .map(([id, nome]) => ({ id, nome }))
            .sort((a, b) => a.nome.localeCompare(b.nome, 'pt-BR'));
    });
    let modelosDaProgramacao = $derived.by(() => {
        const mapa = new Map<number, string>();
        for (const programacao of programacoes) {
            mapa.set(programacao.modeloid, programacao.modelonome);
        }
        return [...mapa.entries()]
            .map(([id, nome]) => ({ id, nome }))
            .sort((a, b) => a.nome.localeCompare(b.nome, 'pt-BR'));
    });

    /** Tipos disponíveis no modo ativo, para o filtro de tipo. */
    let tiposDoModo = $derived.by(() => {
        const itens = modo === 'enquete' ? resumo
            : modo === 'informe' ? informes
                : modo === 'lista_presenca' ? listas
                    : modo === 'publicacao' ? publicacoes
                        : modo === 'programacao' ? programacoes.map((item) => ({ ...item, tipo: item.tiponome }))
                            : cursos.map((item) => ({ ...item, tipo: item.tiponome }));
        return [...new Set(itens.map((item) => item.tipo).filter(Boolean))].sort();
    });
    /** Etapas presentes numa lista, para o filtro de etapa atual. */
    function etapasDisponiveis(itens: { etapaatual: EtapaInforme | null }[]): { valor: string; rotulo: string }[] {
        const mapa = new Map<string, string>();
        for (const item of itens) {
            const chave = chaveEtapa(item);
            if (!mapa.has(chave)) {
                mapa.set(chave, nomeEtapa(item.etapaatual));
            }
        }
        return [...mapa.entries()]
            .map(([valor, rotulo]) => ({ valor, rotulo }))
            .sort((a, b) => a.rotulo.localeCompare(b.rotulo, 'pt-BR'));
    }
    let etapasDosInformes = $derived(etapasDisponiveis(informes));
    let etapasDasPublicacoes = $derived(etapasDisponiveis(publicacoes));
    let etapasDasListas = $derived(etapasDisponiveis(listas));

    /** Paleta dos gráficos: só tokens do tema, sem hex solto no componente. */
    const PALETA_GRAFICO = [
        'var(--sys-brand)',
        'var(--sys-acento)',
        'color-mix(in oklab, var(--sys-brand) 62%, white)',
        'color-mix(in oklab, var(--sys-acento) 62%, var(--sys-brand))',
        'color-mix(in oklab, var(--sys-brand) 32%, white)',
        'color-mix(in oklab, var(--sys-acento) 32%, white)',
    ];

    interface FatiaGrafico {
        rotulo: string;
        total: number;
        cor: string;
    }

    /** Conic-gradient do donut montado a partir das fatias, sem biblioteca. */
    function gradiente(fatias: FatiaGrafico[]): string {
        const total = fatias.reduce((soma, fatia) => soma + fatia.total, 0);
        if (!total) {
            return 'color-mix(in oklab, var(--sys-dark) 12%, transparent)';
        }
        let acumulado = 0;
        const partes = fatias
            .filter((fatia) => fatia.total > 0)
            .map((fatia) => {
                const inicio = (acumulado / total) * 100;
                acumulado += fatia.total;
                const fim = (acumulado / total) * 100;
                return `${fatia.cor} ${inicio}% ${fim}%`;
            });
        return `conic-gradient(${partes.join(', ')})`;
    }


    /** Painel de detalhe compartilhado dos gráficos padronizados (clique). */
    type DetalheGraficoEstado = {
        titulo: string;
        itens: { rotulo: string; valor: string | number | null }[];
    } | null;
    let detalheGrafico = $state<DetalheGraficoEstado>(null);

    function abrirDetalheGrafico(titulo: string, dados?: Record<string, string | number | null> | null) {
        if (!dados) {
            detalheGrafico = { titulo, itens: [] };
            return;
        }
        detalheGrafico = {
            titulo,
            itens: Object.entries(dados).map(([rotulo, valor]) => ({ rotulo, valor })),
        };
    }

    function fecharDetalheGrafico() {
        detalheGrafico = null;
    }

    /** Indicadores do relatório de informe, sempre sobre a lista filtrada. */
    let kpisInforme = $derived.by(() => {
        const lista = filtradasInformes;
        const arquivados = lista.filter((informe) => informe.arquivada);
        const tempos = lista
            .filter((informe) => informe.arquivada || informe.timeconcluido > 0)
            .map((informe) => diasEntre(informe.timecreated,
                informe.arquivada ? informe.arquivadaem : informe.timeconcluido));
        const mediatempo = media(tempos);
        return {
            total: lista.length,
            andamento: lista.length - arquivados.length,
            arquivados: arquivados.length,
            tempoMedio: mediatempo === null ? null : Math.round(mediatempo),
            progresso: lista.length
                ? Math.round(lista.reduce((soma, informe) => soma + percentualConcluido(informe), 0) / lista.length)
                : 0,
        };
    });

    let fatiasPorTipo = $derived.by((): FatiaGrafico[] => {
        const mapa = new Map<string, number>();
        for (const informe of filtradasInformes) {
            const rotulo = informe.tipo || 'Sem tipo';
            mapa.set(rotulo, (mapa.get(rotulo) ?? 0) + 1);
        }
        return [...mapa.entries()]
            .sort((a, b) => b[1] - a[1] || a[0].localeCompare(b[0], 'pt-BR'))
            .map(([rotulo, total], indice) => ({ rotulo, total, cor: PALETA_GRAFICO[indice % PALETA_GRAFICO.length] }));
    });

    let fatiasPorSituacao = $derived.by((): FatiaGrafico[] => {
        const arquivados = filtradasInformes.filter((informe) => informe.arquivada).length;
        return [
            { rotulo: 'Em andamento', total: filtradasInformes.length - arquivados, cor: PALETA_GRAFICO[0] },
            { rotulo: 'Arquivados', total: arquivados, cor: PALETA_GRAFICO[1] },
        ].filter((fatia) => fatia.total > 0);
    });

    /** Volume de informes recebidos nos seis últimos meses. */
    let volumeMensal = $derived.by(() => {
        const hoje = new Date();
        const meses: { rotulo: string; total: number }[] = [];
        for (let deslocamento = 5; deslocamento >= 0; deslocamento--) {
            const referencia = new Date(hoje.getFullYear(), hoje.getMonth() - deslocamento, 1);
            const inicio = Math.floor(referencia.getTime() / 1000);
            const seguinte = new Date(referencia.getFullYear(), referencia.getMonth() + 1, 1);
            const fim = Math.floor(seguinte.getTime() / 1000);
            meses.push({
                rotulo: MESES_CURTOS[referencia.getMonth()],
                total: filtradasInformes.filter((informe) => informe.timecreated >= inicio && informe.timecreated < fim).length,
            });
        }
        return meses;
    });
    let maiorVolume = $derived(Math.max(1, ...volumeMensal.map((mes) => mes.total)));

    /** Progresso médio do fluxo por tipo de fluxo. */
    let progressoPorTipo = $derived.by(() => {
        const mapa = new Map<string, { soma: number; total: number }>();
        for (const informe of filtradasInformes) {
            const chave = informe.tipo || 'Sem tipo';
            const atual = mapa.get(chave) ?? { soma: 0, total: 0 };
            mapa.set(chave, { soma: atual.soma + percentualConcluido(informe), total: atual.total + 1 });
        }
        return [...mapa.entries()]
            .map(([rotulo, dados]) => ({ rotulo, valor: Math.round(dados.soma / dados.total) }))
            .sort((a, b) => b.valor - a.valor || a.rotulo.localeCompare(b.rotulo, 'pt-BR'));
    });

    /** Indicadores do relatório de listas de presença, sobre a lista filtrada. */
    let kpisLista = $derived.by(() => {
        const lista = filtradasListas;
        const arquivadas = lista.filter((item) => item.arquivada).length;
        return {
            total: lista.length,
            andamento: lista.length - arquivadas,
            arquivadas,
            estudantes: lista.reduce((soma, item) => soma + item.estudantes, 0),
            eventos: lista.reduce((soma, item) => soma + item.eventos, 0),
            progresso: lista.length
                ? Math.round(lista.reduce((soma, item) => soma + percentualConcluido(item), 0) / lista.length)
                : 0,
        };
    });

    let fatiasTipoLista = $derived.by((): FatiaGrafico[] => {
        const mapa = new Map<string, number>();
        for (const lista of filtradasListas) {
            const rotulo = lista.tipo || 'Sem tipo';
            mapa.set(rotulo, (mapa.get(rotulo) ?? 0) + 1);
        }
        return [...mapa.entries()]
            .sort((a, b) => b[1] - a[1] || a[0].localeCompare(b[0], 'pt-BR'))
            .map(([rotulo, total], indice) => ({ rotulo, total, cor: PALETA_GRAFICO[indice % PALETA_GRAFICO.length] }));
    });

    let fatiasSituacaoLista = $derived.by((): FatiaGrafico[] => [
        { rotulo: 'Em andamento', total: kpisLista.andamento, cor: PALETA_GRAFICO[0] },
        { rotulo: 'Arquivadas', total: kpisLista.arquivadas, cor: PALETA_GRAFICO[1] },
    ].filter((fatia) => fatia.total > 0));

    /** Listas criadas nos seis últimos meses. */
    let volumeListas = $derived.by(() => {
        const hoje = new Date();
        const meses: { rotulo: string; total: number }[] = [];
        for (let deslocamento = 5; deslocamento >= 0; deslocamento--) {
            const referencia = new Date(hoje.getFullYear(), hoje.getMonth() - deslocamento, 1);
            const inicio = Math.floor(referencia.getTime() / 1000);
            const seguinte = new Date(referencia.getFullYear(), referencia.getMonth() + 1, 1);
            const fim = Math.floor(seguinte.getTime() / 1000);
            meses.push({
                rotulo: MESES_CURTOS[referencia.getMonth()],
                total: filtradasListas.filter((lista) =>
                    lista.timecreated >= inicio && lista.timecreated < fim).length,
            });
        }
        return meses;
    });
    let maiorVolumeListas = $derived(Math.max(1, ...volumeListas.map((mes) => mes.total)));

    /** Progresso médio do fluxo por tipo de lista. */
    let progressoPorTipoLista = $derived.by(() => {
        const mapa = new Map<string, { soma: number; total: number }>();
        for (const lista of filtradasListas) {
            const chave = lista.tipo || 'Sem tipo';
            const atual = mapa.get(chave) ?? { soma: 0, total: 0 };
            mapa.set(chave, { soma: atual.soma + percentualConcluido(lista), total: atual.total + 1 });
        }
        return [...mapa.entries()]
            .map(([rotulo, dados]) => ({ rotulo, valor: Math.round(dados.soma / dados.total) }))
            .sort((a, b) => b.valor - a.valor || a.rotulo.localeCompare(b.rotulo, 'pt-BR'));
    });

    /** Indicadores do relatório de programação, sempre sobre a lista filtrada. */
    let kpisProgramacao = $derived.by(() => {
        const lista = filtradasProgramacoes;
        return {
            programacoes: lista.length,
            agendas: new Set(lista.map((item) => item.agendaid)).size,
            modelos: new Set(lista.map((item) => item.modeloid)).size,
            dias: lista.reduce((soma, item) => soma + item.totaldias, 0),
            eventos: lista.reduce((soma, item) => soma + item.totaleventos, 0),
            unidades: new Set(lista.flatMap((item) => item.unidades)).size,
        };
    });

    let fatiasTipoProgramacao = $derived.by((): FatiaGrafico[] => {
        const mapa = new Map<string, number>();
        for (const programacao of filtradasProgramacoes) {
            const rotulo = programacao.tiponome || 'Sem tipo';
            mapa.set(rotulo, (mapa.get(rotulo) ?? 0) + 1);
        }
        return [...mapa.entries()]
            .sort((a, b) => b[1] - a[1] || a[0].localeCompare(b[0], 'pt-BR'))
            .map(([rotulo, total], indice) => ({ rotulo, total, cor: PALETA_GRAFICO[indice % PALETA_GRAFICO.length] }));
    });

    /** Dias programados nos seis últimos meses (a data de cada dia da programação). */
    let volumeProgramacao = $derived.by(() => {
        const hoje = new Date();
        const meses: { rotulo: string; total: number }[] = [];
        for (let deslocamento = 5; deslocamento >= 0; deslocamento--) {
            const referencia = new Date(hoje.getFullYear(), hoje.getMonth() - deslocamento, 1);
            const inicio = Math.floor(referencia.getTime() / 1000);
            const seguinte = new Date(referencia.getFullYear(), referencia.getMonth() + 1, 1);
            const fim = Math.floor(seguinte.getTime() / 1000);
            let total = 0;
            for (const programacao of filtradasProgramacoes) {
                for (const dia of programacao.dias) {
                    if (dia.data >= inicio && dia.data < fim) {
                        total++;
                    }
                }
            }
            meses.push({ rotulo: MESES_CURTOS[referencia.getMonth()], total });
        }
        return meses;
    });
    let maiorVolumeProgramacao = $derived(Math.max(1, ...volumeProgramacao.map((mes) => mes.total)));

    /** Eventos por dia da semana, somando os eventos de cada dia programado. */
    let eventosPorDiaSemana = $derived.by(() => {
        const total = DIAS_SEMANA.map((rotulo) => ({ rotulo, total: 0 }));
        for (const programacao of filtradasProgramacoes) {
            for (const dia of programacao.dias) {
                const indice = new Date(dia.data * 1000).getDay();
                total[indice].total += dia.eventos;
            }
        }
        return total;
    });
    let maiorDiaSemana = $derived(Math.max(1, ...eventosPorDiaSemana.map((dia) => dia.total)));

    /** Unidades curriculares mais usadas nas programações filtradas. */
    let unidadesMaisProgramadas = $derived.by(() => {
        const mapa = new Map<string, number>();
        for (const programacao of filtradasProgramacoes) {
            for (const unidade of programacao.unidades) {
                mapa.set(unidade, (mapa.get(unidade) ?? 0) + 1);
            }
        }
        return [...mapa.entries()]
            .map(([rotulo, total]) => ({ rotulo, total }))
            .sort((a, b) => b.total - a.total || a.rotulo.localeCompare(b.rotulo, 'pt-BR'))
            .slice(0, 8);
    });
    let maiorUnidadeProgramada = $derived(Math.max(1, ...unidadesMaisProgramadas.map((item) => item.total)));

    /** Filtros da programação que mudam a mensagem de lista vazia. */
    let filtrosProgramacaoAtivos = $derived(
        filtroTipo !== 'todos' || filtroProgramacaoAgenda > 0 || filtroProgramacaoModelo > 0
            || filtroProgramacaoInicio !== '' || filtroProgramacaoFim !== '' || buscaProgramacao.trim() !== '',
    );
    let textoVazioProgramacao = $derived(
        filtrosProgramacaoAtivos
            ? 'Nenhuma programação com os filtros selecionados.'
            : 'Nenhuma programação cadastrada.',
    );

    /** Calendário e dias do detalhe da programação. */
    let celulasProgramacao = $derived(montarCalendario(referenciaProgramacao));
    let rotuloMesProgramacao = $derived(mesAno(referenciaProgramacao));
    let diasProgramacaoPorData = $derived.by(() => {
        const mapa = new Map<number, { data: number; eventos: EventoProgramacaoRelatorio[] }>();
        for (const dia of programacaoDetalhe?.dias ?? []) {
            mapa.set(dia.data, dia);
        }
        return mapa;
    });
    let diasDetalheProgramacao = $derived(
        diaProgramacao === null
            ? (programacaoDetalhe?.dias ?? [])
            : (programacaoDetalhe?.dias ?? []).filter((dia) => dia.data === diaProgramacao),
    );
    let maiorUnidadeDetalhe = $derived(
        Math.max(1, ...(programacaoDetalhe?.unidades ?? []).map((unidade) => unidade.eventos)),
    );

    /** Indicadores do relatório de cursos, sempre sobre a lista filtrada. */
    let kpisCurso = $derived.by(() => {
        const lista = filtradasCursos;
        return {
            cursos: lista.length,
            comVinculo: lista.filter((item) => item.situacaovinculo === 'completo').length,
            projetos: new Set(lista.filter((item) => item.projetoid > 0).map((item) => item.projetoid)).size,
            curriculos: new Set(lista.filter((item) => item.curriculoid > 0).map((item) => item.curriculoid)).size,
            unidades: lista.reduce((soma, item) => soma + item.totalunidades, 0),
            carga: lista.reduce((soma, item) => soma + item.cargahorariatotal, 0),
        };
    });

    let fatiasTipoCurso = $derived.by((): FatiaGrafico[] => {
        const mapa = new Map<string, number>();
        for (const curso of filtradasCursos) {
            const rotulo = curso.tiponome || 'Sem tipo';
            mapa.set(rotulo, (mapa.get(rotulo) ?? 0) + 1);
        }
        return [...mapa.entries()]
            .sort((a, b) => b[1] - a[1] || a[0].localeCompare(b[0], 'pt-BR'))
            .map(([rotulo, total], indice) => ({ rotulo, total, cor: PALETA_GRAFICO[indice % PALETA_GRAFICO.length] }));
    });

    /** Cobertura do vínculo: completo, parcial ou sem vínculo. */
    let fatiasVinculoCurso = $derived.by((): FatiaGrafico[] => {
        const contar = (situacao: SituacaoVinculo): number =>
            filtradasCursos.filter((curso) => curso.situacaovinculo === situacao).length;
        return [
            { rotulo: 'Completo', total: contar('completo'), cor: PALETA_GRAFICO[0] },
            { rotulo: 'Parcial', total: contar('parcial'), cor: PALETA_GRAFICO[1] },
            { rotulo: 'Sem vínculo', total: contar('sem'), cor: PALETA_GRAFICO[2] },
        ].filter((fatia) => fatia.total > 0);
    });

    /** Carga horária total dos currículos, do maior para o menor (top 8). */
    let cargaPorCurso = $derived.by(() => [...filtradasCursos]
        .filter((curso) => curso.cargahorariatotal > 0)
        .sort((a, b) => b.cargahorariatotal - a.cargahorariatotal
            || a.name.localeCompare(b.name, 'pt-BR'))
        .slice(0, 8)
        .map((curso) => ({ rotulo: curso.name, total: curso.cargahorariatotal })));
    let maiorCargaCurso = $derived(Math.max(1, ...cargaPorCurso.map((curso) => curso.total)));

    /** Filtros do curso que mudam a mensagem de lista vazia. */
    let filtrosCursoAtivos = $derived(
        filtroTipo !== 'todos' || filtroCursoVinculo !== 'todos' || filtroCursoProjeto > 0
            || filtroCursoCurriculo > 0 || buscaCurso.trim() !== '',
    );
    let textoVazioCurso = $derived(
        filtrosCursoAtivos
            ? 'Nenhum curso com os filtros selecionados.'
            : 'Nenhum curso acadêmico cadastrado.',
    );

    /** Rótulo e classe da situação do vínculo, usados na tabela e no detalhe. */
    function rotuloVinculo(situacao: SituacaoVinculo): string {
        return situacao === 'completo' ? 'Completo' : situacao === 'parcial' ? 'Parcial' : 'Sem vínculo';
    }
    /** Nomes distintos, sem vazios, na ordem em que aparecem. */
    function unicos(valores: string[]): string[] {
        return [...new Set(valores.filter((valor) => valor !== ''))];
    }
    function classeVinculo(situacao: SituacaoVinculo): string {
        return situacao === 'completo'
            ? 'sys-badge sys-badge-success'
            : situacao === 'parcial'
                ? 'sys-badge sys-badge-warning'
                : 'sys-badge sys-badge-ghost';
    }

    /** Seções internas do detalhe do curso, na ordem de leitura. */
    const SECOES_CURSO: { valor: SecaoCurso; rotulo: string }[] = [
        { valor: 'resumo', rotulo: 'Resumo' },
        { valor: 'projeto', rotulo: 'Projeto' },
        { valor: 'curriculo', rotulo: 'Currículo' },
        { valor: 'unidades', rotulo: 'Unidades' },
        { valor: 'avaliacoes', rotulo: 'Avaliações' },
        { valor: 'perfil', rotulo: 'Perfil e vínculos' },
        { valor: 'mapa', rotulo: 'Mapa curricular' },
    ];

    /**
     * Carrega o detalhe somente leitura de um curso acadêmico.
     *
     * @param cursoid
     * @param silencioso atualização automática: sem estado de carregamento nem erro
     */
    async function carregarCursoDetalhe(cursoid: number, silencioso = false): Promise<void> {
        if (!silencioso) {
            carregandoCurso = true;
            erroCurso = '';
        }
        try {
            const resposta = await operationApi<{ curso: DetalheCursoRelatorio }>(
                config.apiUrl,
                config.sesskey,
                'relatorio_curso',
                { cursoid },
            );
            if (!resposta.ok) {
                if (!silencioso) {
                    erroCurso = resposta.error;
                }
                return;
            }
            if (cursoAbertoId === cursoid) {
                cursoDetalhe = resposta.curso;
            }
        } catch {
            if (!silencioso) {
                erroCurso = 'Não foi possível carregar o detalhe do curso.';
            }
        } finally {
            if (!silencioso) {
                carregandoCurso = false;
            }
        }
    }

    /** Abre o detalhe do curso no drawer da direita, na seção Resumo. */
    async function abrirCurso(cursoid: number, evento: MouseEvent): Promise<void> {
        detalheGatilho = evento.currentTarget as HTMLElement;
        detalheId = null;
        enqueteAbertaId = null;
        informeAbertoId = null;
        registroAbertoId = null;
        programacaoAbertaId = null;
        cursoAbertoId = cursoid;
        cursoDetalhe = null;
        secaoCurso = 'resumo';
        unidadeCursoAberta = null;
        await carregarCursoDetalhe(cursoid);
        await tick();
        painelDetalhe?.focus();
    }

    /** Exporta o resumo filtrado dos cursos, com o mesmo recorte da tabela. */
    function exportarCursosCsv(): void {
        const linhas: string[][] = [[
            'Curso acadêmico', 'Código', 'Tipo', 'Projeto pedagógico', 'Currículo',
            'Início do currículo', 'Unidades', 'Carga horária', 'Turmas', 'Especialidades',
            'Situação do vínculo', 'Vínculos', 'Criado em',
        ]];
        for (const curso of filtradasCursos) {
            linhas.push([
                curso.name,
                curso.code,
                curso.tiponome,
                curso.projetonome,
                curso.curriculonome,
                curso.curriculodatainicio ? dataCurta(curso.curriculodatainicio) : '',
                String(curso.totalunidades),
                String(curso.cargahorariatotal),
                curso.turmas.join(' | '),
                curso.especialidades.join(' | '),
                rotuloVinculo(curso.situacaovinculo),
                String(curso.totalvinculos),
                data(curso.timecreated),
            ]);
        }
        baixarCsv('relatorio-cursos.csv', linhas);
    }

    /** Exporta o currículo aberto: uma unidade por linha, com as listas associadas. */
    function exportarCursoDetalheCsv(): void {
        if (!cursoDetalhe) {
            return;
        }
        const linhas: string[][] = [[
            'Unidade curricular', 'Código', 'Tipo', 'Módulo', 'Período', 'Carga horária',
            'Pré-requisitos', 'Cursos Moodle', 'Ementas', 'Conteúdos', 'Competências',
        ]];
        for (const unidade of cursoDetalhe.vinculosuc) {
            linhas.push([
                unidade.unidadecurricularnome,
                unidade.unidadecode,
                unidade.tiponome,
                unidade.modulonome,
                unidade.periodonome,
                String(unidade.cargahoraria),
                unidade.prerequisitos.join(' | '),
                unidade.cursos.join(' | '),
                unidade.ementas.join(' | '),
                unidade.conteudos.join(' | '),
                unidade.competencias.join(' | '),
            ]);
        }
        baixarCsv(`relatorio-curso-${cursoDetalhe.code.toLowerCase()}.csv`, linhas);
    }

    function mesAnteriorProgramacao(): void {
        referenciaProgramacao = mesAnteriorDe(referenciaProgramacao);
    }

    function mesSeguinteProgramacao(): void {
        referenciaProgramacao = mesSeguinteDe(referenciaProgramacao);
    }

    /** Clique no dia do calendário filtra a lista de dias; clicar de novo limpa. */
    function alternarDiaProgramacao(data: number): void {
        diaProgramacao = diaProgramacao === data ? null : data;
    }

    /** Nome acessível do dia: data e eventos programados. */
    function rotuloDiaProgramacao(celula: Celula): string {
        const dia = diasProgramacaoPorData.get(celula.data);
        return `${dataCurta(celula.data)}${dia ? `, ${dia.eventos.length} evento(s)` : ''}`;
    }

    /**
     * Carrega o detalhe somente leitura de uma programação.
     *
     * @param programacaoid
     * @param silencioso atualização automática: sem estado de carregamento nem erro
     */
    async function carregarProgramacaoDetalhe(programacaoid: number, silencioso = false): Promise<void> {
        if (!silencioso) {
            carregandoProgramacao = true;
            erroProgramacao = '';
        }
        try {
            const resposta = await operationApi<{ programacao: DetalheProgramacaoRelatorio }>(
                config.apiUrl,
                config.sesskey,
                'relatorio_programacao',
                { programacaoid },
            );
            if (!resposta.ok) {
                if (!silencioso) {
                    erroProgramacao = resposta.error;
                }
                return;
            }
            if (programacaoAbertaId === programacaoid) {
                programacaoDetalhe = resposta.programacao;
            }
        } catch {
            if (!silencioso) {
                erroProgramacao = 'Não foi possível carregar o detalhe da programação.';
            }
        } finally {
            if (!silencioso) {
                carregandoProgramacao = false;
            }
        }
    }

    /** Abre o detalhe da programação no drawer da direita. */
    async function abrirProgramacao(programacaoid: number, evento: MouseEvent): Promise<void> {
        detalheGatilho = evento.currentTarget as HTMLElement;
        detalheId = null;
        enqueteAbertaId = null;
        informeAbertoId = null;
        registroAbertoId = null;
        programacaoAbertaId = programacaoid;
        programacaoDetalhe = null;
        diaProgramacao = null;
        await carregarProgramacaoDetalhe(programacaoid);
        // O await recarrega o estado: o cast mantém o tipo do detalhe já carregado.
        const carregado = programacaoDetalhe as DetalheProgramacaoRelatorio | null;
        const primeiro = carregado?.dias[0]?.data;
        referenciaProgramacao = inicioDoMes(new Date((primeiro ?? Math.floor(Date.now() / 1000)) * 1000));
        await tick();
        painelDetalhe?.focus();
    }

    /** Exporta a lista filtrada de programações, com o mesmo recorte da tabela. */
    function exportarProgramacoesCsv(): void {
        const linhas: string[][] = [[
            'Programação', 'Código da agenda', 'Tipo de agenda', 'Modelo', 'Código do modelo',
            'Dias programados', 'Eventos', 'Unidades', 'Primeiro dia', 'Último dia', 'Criada em',
            'Unidades curriculares',
        ]];
        for (const programacao of filtradasProgramacoes) {
            linhas.push([
                programacao.agendanome,
                programacao.agendacode,
                programacao.tiponome,
                programacao.modelonome,
                programacao.modelocode,
                String(programacao.totaldias),
                String(programacao.totaleventos),
                String(programacao.totalunidades),
                programacao.primeirodia ? dataCurta(programacao.primeirodia) : '',
                programacao.ultimodia ? dataCurta(programacao.ultimodia) : '',
                data(programacao.timecreated),
                programacao.unidades.join(' | '),
            ]);
        }
        baixarCsv('relatorio-programacoes.csv', linhas);
    }

    /** Exporta o detalhe aberto em CSV: um evento por linha, com data e unidades. */
    function exportarProgramacaoDetalheCsv(): void {
        if (!programacaoDetalhe) {
            return;
        }
        const linhas: string[][] = [['Data', 'Início', 'Término', 'Evento', 'Unidades curriculares']];
        for (const dia of programacaoDetalhe.dias) {
            for (const evento of dia.eventos) {
                linhas.push([
                    dataCurta(dia.data),
                    evento.starttime,
                    evento.endtime,
                    evento.name,
                    evento.unidades.join(' | '),
                ]);
            }
        }
        baixarCsv(`relatorio-programacao-${programacaoDetalhe.agenda.code.toLowerCase()}.csv`, linhas);
    }

    /** Filtros da lista que mudam a mensagem de lista vazia. */
    let filtrosListaAtivos = $derived(
        filtro !== 'todas' || filtroTipo !== 'todos' || filtroListaInicio !== '' || filtroListaFim !== ''
            || filtroListaEtapa !== 'todas' || (filtroListaEstudantes ?? 0) > 0
            || (filtroListaEventos ?? 0) > 0 || buscaLista.trim() !== '',
    );

    let textoVazioListas = $derived(
        filtrosListaAtivos
            ? 'Nenhuma lista de presença com os filtros selecionados.'
            : filtro === 'arquivadas'
              ? 'Nenhuma lista de presença arquivada.'
              : filtro === 'ativas'
                ? 'Nenhuma lista de presença em andamento.'
                : 'Nenhuma lista de presença cadastrada.',
    );

    /** Indicadores do relatório de publicações, sempre sobre a lista filtrada. */
    let kpisPublicacao = $derived.by(() => {
        const lista = filtradasPublicacoes;
        const arquivadas = lista.filter((publicacao) => publicacao.arquivada);
        const totalPareceres = lista.reduce((soma, publicacao) => soma + (publicacao.pareceres ?? []).length, 0);
        const tempos = lista
            .filter((publicacao) => publicacao.arquivada || publicacao.timeconcluido > 0)
            .map((publicacao) => diasEntre(publicacao.timecreated,
                publicacao.arquivada ? publicacao.arquivadaem : publicacao.timeconcluido));
        const mediatempo = media(tempos);
        return {
            total: lista.length,
            andamento: lista.length - arquivadas.length,
            arquivadas: arquivadas.length,
            // Pareceres médios: uma casa decimal, como o pedido do relatório.
            pareceresMedios: lista.length ? Math.round((totalPareceres / lista.length) * 10) / 10 : 0,
            tempoMedio: mediatempo === null ? null : Math.round(mediatempo),
            progresso: lista.length
                ? Math.round(lista.reduce((soma, publicacao) => soma + percentualConcluido(publicacao), 0) / lista.length)
                : 0,
        };
    });

    let fatiasTipoPublicacao = $derived.by((): FatiaGrafico[] => {
        const mapa = new Map<string, number>();
        for (const publicacao of filtradasPublicacoes) {
            const rotulo = publicacao.tipo || 'Sem tipo';
            mapa.set(rotulo, (mapa.get(rotulo) ?? 0) + 1);
        }
        return [...mapa.entries()]
            .sort((a, b) => b[1] - a[1] || a[0].localeCompare(b[0], 'pt-BR'))
            .map(([rotulo, total], indice) => ({ rotulo, total, cor: PALETA_GRAFICO[indice % PALETA_GRAFICO.length] }));
    });

    let fatiasSituacaoPublicacao = $derived.by((): FatiaGrafico[] => [
        { rotulo: 'Em andamento', total: kpisPublicacao.andamento, cor: PALETA_GRAFICO[0] },
        { rotulo: 'Arquivadas', total: kpisPublicacao.arquivadas, cor: PALETA_GRAFICO[1] },
    ].filter((fatia) => fatia.total > 0));

    /** Publicações criadas nos seis últimos meses. */
    let volumePublicacoes = $derived.by(() => {
        const hoje = new Date();
        const meses: { rotulo: string; total: number }[] = [];
        for (let deslocamento = 5; deslocamento >= 0; deslocamento--) {
            const referencia = new Date(hoje.getFullYear(), hoje.getMonth() - deslocamento, 1);
            const inicio = Math.floor(referencia.getTime() / 1000);
            const seguinte = new Date(referencia.getFullYear(), referencia.getMonth() + 1, 1);
            const fim = Math.floor(seguinte.getTime() / 1000);
            meses.push({
                rotulo: MESES_CURTOS[referencia.getMonth()],
                total: filtradasPublicacoes.filter((publicacao) =>
                    publicacao.timecreated >= inicio && publicacao.timecreated < fim).length,
            });
        }
        return meses;
    });
    let maiorVolumePublicacoes = $derived(Math.max(1, ...volumePublicacoes.map((mes) => mes.total)));

    /** Tempo médio até o arquivamento por tipo (só publicações arquivadas). */
    let tempoPorTipoPublicacao = $derived.by(() => {
        const mapa = new Map<string, number[]>();
        for (const publicacao of filtradasPublicacoes.filter((item) => item.arquivada)) {
            const chave = publicacao.tipo || 'Sem tipo';
            mapa.set(chave, [...(mapa.get(chave) ?? []), diasEntre(publicacao.timecreated, publicacao.arquivadaem)]);
        }
        return [...mapa.entries()]
            .map(([rotulo, dias]) => ({ rotulo, valor: Math.round(media(dias) ?? 0) }))
            .sort((a, b) => b.valor - a.valor || a.rotulo.localeCompare(b.rotulo, 'pt-BR'));
    });
    let maiorTempoPublicacao = $derived(Math.max(1, ...tempoPorTipoPublicacao.map((item) => item.valor)));

    /** Filtros da publicação que mudam a mensagem de lista vazia. */
    let filtrosPublicacaoAtivos = $derived(
        filtro !== 'todas' || filtroTipo !== 'todos' || filtroPublicacaoInicio !== '' || filtroPublicacaoFim !== ''
            || filtroPublicacaoTexto !== 'todos' || filtroPublicacaoEtapa !== 'todas' || buscaPublicacao.trim() !== '',
    );

    let textoVazioPublicacoes = $derived(
        filtrosPublicacaoAtivos
            ? 'Nenhuma publicação com os filtros selecionados.'
            : filtro === 'arquivadas'
              ? 'Nenhuma publicação arquivada.'
              : filtro === 'ativas'
                ? 'Nenhuma publicação em andamento.'
                : 'Nenhuma publicação cadastrada.',
    );

    /** Estudantes da lista aberta após o filtro de presença e a busca. */
    let alunosFiltrados = $derived.by(() => {
        const alunos = registro?.lista?.alunos ?? [];
        const termo = buscaAluno.trim().toLowerCase();
        return alunos.filter((aluno) => {
            const presente = aluno.presenca === 'P';
            if (filtroPresenca === 'presente' && !presente) {
                return false;
            }
            if (filtroPresenca === 'ausente' && presente) {
                return false;
            }
            if (filtroPresenca === 'motivo' && (presente || aluno.motivo.trim() === '')) {
                return false;
            }
            if (!termo) {
                return true;
            }
            return `${aluno.nome} ${aluno.email}`.toLowerCase().includes(termo);
        });
    });

    /** Estilo dos botões de filtro de presença (ativo em azul, inativo em contorno). */
    function classeFiltroPresenca(valor: typeof filtroPresenca): string {
        return filtroPresenca === valor
            ? 'sys-btn sys-btn-xs sys-btn-primary'
            : 'sys-btn sys-btn-xs sys-btn-outline';
    }

    /**
     * Presença da lista aberta. O modelo só grava presente/ausente; o motivo é
     * a justificativa da ausência, então "com motivo" é o recorte que a tela
     * chama de justificado.
     */
    let statsPresenca = $derived.by(() => {
        const alunos = registro?.lista?.alunos ?? [];
        const presentes = alunos.filter((aluno) => aluno.presenca === 'P').length;
        const ausentes = alunos.filter((aluno) => aluno.presenca !== 'P');
        const comMotivo = ausentes.filter((aluno) => aluno.motivo.trim() !== '').length;
        return {
            total: alunos.length,
            presentes,
            ausentes: ausentes.length,
            comMotivo,
            semMotivo: ausentes.length - comMotivo,
            taxa: alunos.length ? Math.round((presentes / alunos.length) * 100) : 0,
        };
    });

    let fatiasPresenca = $derived.by((): FatiaGrafico[] => [
        { rotulo: 'Presentes', total: statsPresenca.presentes, cor: PALETA_GRAFICO[0] },
        { rotulo: 'Ausentes com motivo', total: statsPresenca.comMotivo, cor: PALETA_GRAFICO[1] },
        { rotulo: 'Ausentes sem motivo', total: statsPresenca.semMotivo, cor: PALETA_GRAFICO[2] },
    ].filter((fatia) => fatia.total > 0));

    /** Indicadores do relatório de enquetes, sempre sobre a lista filtrada. */
    let kpisEnquete = $derived.by(() => {
        const lista = filtradasEnquetes;
        const arquivadas = lista.filter((enquete) => enquete.arquivada).length;
        const respondidos = lista.reduce((soma, enquete) => soma + enquete.respondidos, 0);
        const enviados = lista.reduce((soma, enquete) => soma + enquete.enviados, 0);
        // Tempo no fluxo: da criação ao arquivamento, como nos outros relatórios.
        const tempos = lista
            .filter((enquete) => enquete.arquivada && enquete.arquivadaem > 0)
            .map((enquete) => diasEntre(enquete.timecreated, enquete.arquivadaem));
        const mediatempo = media(tempos);
        return {
            total: lista.length,
            andamento: lista.length - arquivadas,
            arquivadas,
            // Taxa média: média simples das enquetes, como no KPI do informe.
            taxaMedia: lista.length
                ? Math.round(lista.reduce((soma, enquete) => soma + enquete.taxa, 0) / lista.length)
                : 0,
            // Taxa consolidada: todas as respostas sobre todos os encaminhamentos.
            taxaGeral: enviados ? Math.round((respondidos / enviados) * 100) : 0,
            respondidos,
            enviados,
            tempoMedio: mediatempo === null ? null : Math.round(mediatempo),
        };
    });

    /** Taxa de resposta de cada enquete, da maior para a menor (até oito no gráfico). */
    let taxaPorEnquete = $derived.by((): BarraPadrao[] => [...filtradasEnquetes]
        .sort((a, b) => b.taxa - a.taxa || a.name.localeCompare(b.name, 'pt-BR'))
        .slice(0, 8)
        .map((enquete) => ({
            id: enquete.id,
            rotulo: enquete.name,
            valor: enquete.taxa,
            max: 100,
            detalhe: {
                Enquete: enquete.name,
                Taxa: `${enquete.taxa}%`,
                Respondidos: enquete.respondidos,
                Encaminhados: enquete.enviados,
            },
        })));

    let fatiasTipoEnquete = $derived.by((): FatiaGrafico[] => {
        const mapa = new Map<string, number>();
        for (const enquete of filtradasEnquetes) {
            const rotulo = enquete.tipo || 'Sem tipo';
            mapa.set(rotulo, (mapa.get(rotulo) ?? 0) + 1);
        }
        return [...mapa.entries()]
            .sort((a, b) => b[1] - a[1] || a[0].localeCompare(b[0], 'pt-BR'))
            .map(([rotulo, total], indice) => ({ rotulo, total, cor: PALETA_GRAFICO[indice % PALETA_GRAFICO.length] }));
    });

    let fatiasSituacaoEnquete = $derived.by((): FatiaGrafico[] => [
        { rotulo: 'Em andamento', total: kpisEnquete.andamento, cor: PALETA_GRAFICO[0] },
        { rotulo: 'Arquivadas', total: kpisEnquete.arquivadas, cor: PALETA_GRAFICO[1] },
    ].filter((fatia) => fatia.total > 0));

    /** Respostas recebidas nos seis últimos meses, nas enquetes do filtro. */
    let volumeRespostas = $derived.by(() => {
        const ids = new Set(filtradasEnquetes.map((enquete) => enquete.id));
        const hoje = new Date();
        const meses: { rotulo: string; total: number }[] = [];
        for (let deslocamento = 5; deslocamento >= 0; deslocamento--) {
            const referencia = new Date(hoje.getFullYear(), hoje.getMonth() - deslocamento, 1);
            const inicio = Math.floor(referencia.getTime() / 1000);
            const seguinte = new Date(referencia.getFullYear(), referencia.getMonth() + 1, 1);
            const fim = Math.floor(seguinte.getTime() / 1000);
            meses.push({
                rotulo: MESES_CURTOS[referencia.getMonth()],
                total: respostas.filter((resposta) => ids.has(resposta.enquete.id)
                    && resposta.timecreated >= inicio && resposta.timecreated < fim).length,
            });
        }
        return meses;
    });
    let maiorVolumeRespostas = $derived(Math.max(1, ...volumeRespostas.map((mes) => mes.total)));

    /** Filtros da enquete que mudam a mensagem de lista vazia. */
    let filtrosEnqueteAtivos = $derived(
        filtro !== 'todas' || filtroTipo !== 'todos' || filtroEnqueteInicio !== '' || filtroEnqueteFim !== ''
            || filtroEnqueteModelo > 0 || filtroAnonima !== 'todas' || filtroTaxaMin > 0
            || buscaEnquete.trim() !== '',
    );

    /** Modelos das enquetes carregadas, para o filtro de modelo. */
    let modelosDasEnquetes = $derived.by(() => {
        const mapa = new Map<number, string>();
        for (const enquete of resumo) {
            if (enquete.modeloid > 0) {
                mapa.set(enquete.modeloid, enquete.modelo);
            }
        }
        return [...mapa.entries()]
            .map(([id, nome]) => ({ id, nome }))
            .sort((a, b) => a.nome.localeCompare(b.nome, 'pt-BR'));
    });

    /** Modelo da seleção: depois da primeira marca, só entra enquete do mesmo modelo. */
    let modeloDaSelecao = $derived(
        resumo.find((enquete) => enquete.id === enquetesSelecionadas[0])?.modeloid ?? 0,
    );

    /** Marca ou desmarca uma enquete; trocar de modelo recomeça a seleção. */
    function alternarEnquete(id: number): void {
        if (enquetesSelecionadas.includes(id)) {
            enquetesSelecionadas = enquetesSelecionadas.filter((item) => item !== id);
            return;
        }
        const alvo = resumo.find((enquete) => enquete.id === id);
        if (!alvo) {
            return;
        }
        if (modeloDaSelecao > 0 && alvo.modeloid !== modeloDaSelecao) {
            enquetesSelecionadas = [id];
            return;
        }
        enquetesSelecionadas = [...enquetesSelecionadas, id];
    }

    /**
     * Marca todas as enquetes filtradas (do mesmo modelo) ou limpa a seleção.
     *
     * "Todas" respeita o modelo da seleção atual (ou o da primeira enquete
     * filtrada), porque o CSV matriz só fecha com enquetes de um modelo.
     */
    let enquetesMarcaTodas = $derived.by(() => {
        const modelo = modeloDaSelecao || (filtradasEnquetes[0]?.modeloid ?? 0);
        return filtradasEnquetes.filter((enquete) => modelo === 0 || enquete.modeloid === modelo);
    });

    function alternarTodasEnquetes(): void {
        const ids = enquetesMarcaTodas.map((enquete) => enquete.id);
        const todasMarcadas = ids.length > 0 && ids.every((id) => enquetesSelecionadas.includes(id));
        enquetesSelecionadas = todasMarcadas ? [] : ids;
    }

    let todasEnquetesMarcadas = $derived(
        enquetesMarcaTodas.length > 0
            && enquetesMarcaTodas.every((enquete) => enquetesSelecionadas.includes(enquete.id)),
    );
    let enquetesDaExportacao = $derived.by(() => {
        const base = enquetesSelecionadas.length > 0
            ? resumo.filter((enquete) => enquetesSelecionadas.includes(enquete.id))
            : filtradasEnquetes;
        // A matriz do CSV exige um modelo só: a primeira enquete define as colunas.
        const modelo = base[0]?.modeloid ?? 0;
        return modelo === 0 ? base : base.filter((enquete) => enquete.modeloid === modelo);
    });

    let textoVazioEnquetes = $derived(
        filtrosEnqueteAtivos
            ? 'Nenhuma enquete com os filtros selecionados.'
            : filtro === 'arquivadas'
              ? 'Nenhuma enquete arquivada.'
              : filtro === 'ativas'
                ? 'Nenhuma enquete em andamento.'
                : 'Nenhuma enquete cadastrada.',
    );

    /** Faixa semafórica da taxa de resposta (verde ≥70%, amarelo 40–69%, vermelho <40%). */
    function classeTaxa(taxa: number): string {
        if (taxa >= 70) {
            return 'gs-taxa-alta';
        }
        return taxa >= 40 ? 'gs-taxa-media' : 'gs-taxa-baixa';
    }

    /**
     * Faixas da distribuição de uma pergunta, para o donut do detalhe.
     *
     * No Likert o rótulo sai com o peso ao lado ("Concordo totalmente (peso 1)"),
     * para o gráfico mostrar a mesma nota que o CSV exporta.
     */
    function fatiasDaPergunta(pergunta: PerguntaResultado): FatiaGrafico[] {
        return pergunta.distribuicao
            .filter((item) => item.total > 0)
            .map((item, indice) => ({
                rotulo: pergunta.tipo === 'likert5' && item.peso
                    ? `${item.rotulo} (peso ${item.peso})`
                    : item.rotulo,
                total: item.total,
                cor: PALETA_GRAFICO[indice % PALETA_GRAFICO.length],
                // O peso vai no detalhe da fatia: o donut mostra rótulo + total e o
                // painel de detalhe confirma a nota do Likert.
                detalhe: item.peso ? { Peso: item.peso } : undefined,
            }));
    }

    /**
     * Métricas de tempo de um fluxo: dias por etapa, etapa mais demorada e total.
     *
     * Quando o registro está arquivado sem data de arquivamento disponível, o
     * fim do fluxo é a última conclusão das etapas.
     */
    function metricasDoFluxo(dados: {
        timecreated: number;
        arquivada: boolean;
        arquivadaem?: number;
        etapas: EtapaInforme[];
    }) {
        let anterior = dados.timecreated;
        const linhas = dados.etapas.map((etapa) => {
            const concluida = etapa.timeconcluida > 0;
            const fim = concluida ? etapa.timeconcluida : Math.floor(Date.now() / 1000);
            const dias = diasEntre(anterior, fim);
            anterior = fim;
            return { ordem: etapa.ordem, rotulo: nomeEtapa(etapa), usuario: etapa.usuario, dias, concluida };
        });
        const concluidas = linhas.filter((linha) => linha.concluida);
        // Só a última etapa pode estar aberta: é ela que conta o tempo em curso.
        const emCurso = [...linhas].reverse().find((linha) => !linha.concluida) ?? null;
        const maisDemorada = concluidas.length
            ? concluidas.reduce((maior, linha) => (linha.dias > maior.dias ? linha : maior))
            : null;
        const mediatetapa = media(concluidas.map((linha) => linha.dias));
        const maiorDia = Math.max(1, ...linhas.map((linha) => linha.dias));
        const ultimaconclusao = dados.etapas.reduce((maior, etapa) => Math.max(maior, etapa.timeconcluida), 0);
        const fim = dados.arquivadaem && dados.arquivadaem > 0
            ? dados.arquivadaem
            : dados.arquivada && ultimaconclusao > 0 ? ultimaconclusao : Math.floor(Date.now() / 1000);
        const totaldias = diasEntre(dados.timecreated, fim);
        return {
            linhas,
            maiorDia,
            totaldias,
            maisDemorada,
            mediaEtapa: mediatetapa === null ? null : Math.round(mediatetapa),
            diasEtapaAtual: emCurso ? emCurso.dias : null,
            progresso: dados.etapas.length
                ? Math.round((concluidas.length / dados.etapas.length) * 100)
                : 0,
        };
    }

    /** Métricas de tempo do fluxo do informe aberto no detalhe. */
    let metricasInforme = $derived(relatorioInforme
        ? metricasDoFluxo({
            timecreated: relatorioInforme.timecreated,
            arquivada: relatorioInforme.arquivado,
            arquivadaem: relatorioInforme.arquivadaem,
            etapas: relatorioInforme.etapas,
        })
        : null);

    /** Métricas de tempo do fluxo da lista de presença/publicação aberta. */
    let metricasRegistro = $derived(registro
        ? metricasDoFluxo({
            timecreated: registro.enquete.timecreated,
            arquivada: registro.enquete.arquivada,
            etapas: registro.etapas,
        })
        : null);

    /** Filtros do informe que mudam a mensagem de lista vazia. */
    let filtrosInformeAtivos = $derived(
        filtro !== 'todas' || filtroTipo !== 'todos' || filtroDataInicio !== '' || filtroDataFim !== ''
            || filtroAnexo !== 'todos' || filtroEtapa !== 'todas' || buscaInforme.trim() !== '',
    );

    let textoVazioInformes = $derived(
        filtrosInformeAtivos
            ? 'Nenhum informe com os filtros selecionados.'
            : filtro === 'arquivadas'
              ? 'Nenhum informe arquivado.'
              : filtro === 'ativas'
                ? 'Nenhum informe em andamento.'
                : 'Nenhum informe cadastrado.',
    );
    /** Cabeçalho do drawer: cada atalho abre a sua modalidade. */
    let tituloDoModo = $derived(modo === 'informe' ? 'Relatório de informe'
        : modo === 'lista_presenca' ? 'Relatório de lista de presença'
            : modo === 'publicacao' ? 'Relatório de publicação'
                : modo === 'programacao' ? 'Relatório de programação'
                    : modo === 'curso' ? 'Relatório de cursos'
                        : 'Relatório de enquetes');
    let descricaoDoModo = $derived(modo === 'informe'
        ? 'Informes existentes, fluxo e pareceres registrados.'
        : modo === 'lista_presenca'
            ? 'Listas de presença, eventos, estudantes e pareceres registrados.'
            : modo === 'publicacao'
                ? 'Publicações, texto renderizado, fluxo e pareceres registrados.'
                : modo === 'programacao'
                    ? 'Programações, agendas, modelos, dias e eventos com as unidades curriculares.'
                    : modo === 'curso'
                        ? 'Cursos acadêmicos, projeto pedagógico, currículo, unidades e avaliações.'
                        : 'Respostas consolidadas, gráficos e pareceres das enquetes.');
    let enqueteSelecionada = $derived(resumo.find((item) => item.id === enqueteAbertaId) ?? null);
    let detalhe = $derived(respostas.find((item) => item.id === detalheId) ?? null);
    let passosInforme = $derived(relatorioInforme
        ? passosDoFluxo({
            timecreated: relatorioInforme.timecreated,
            criadopor: relatorioInforme.criadopor,
            etapas: relatorioInforme.etapas,
            etapaatual: relatorioInforme.etapaatual,
        })
        : []);
    /** Mesmo mapa do fluxo para a lista de presença e a publicação. */
    let passosRegistro = $derived(registro
        ? passosDoFluxo({
            timecreated: registro.enquete.timecreated,
            criadopor: registro.enquete.criadopor,
            etapas: registro.etapas,
            etapaatual: registro.etapaatual,
        })
        : []);

    /** Rótulo legível do tipo de pergunta. */
    function rotuloTipo(tipo: string): string {
        return TIPOS[tipo] ?? tipo;
    }

    /** Largura da barra em relação à maior contagem do gráfico. */
    function largura(total: number, maximo: number): string {
        return `${maximo > 0 ? Math.round((total / maximo) * 100) : 0}%`;
    }

    /** Maior contagem da distribuição, para escalar as barras. */
    function maximo(pergunta: PerguntaResultado): number {
        return pergunta.distribuicao.reduce((maior, item) => Math.max(maior, item.total), 0);
    }

    /** Percentual de uma alternativa dentro das respostas da pergunta. */
    function percentual(total: number, respostasPergunta: number): string {
        return respostasPergunta ? `${Math.round((total / respostasPergunta) * 100)}%` : '0%';
    }

    /**
     * Carrega o resumo e a lista de respostas.
     *
     * @param silencioso atualização automática: não mostra erro nem recria arrays iguais
     */
    async function carregar(silencioso = false): Promise<void> {
        if (!silencioso) {
            erro = '';
        }
        try {
            const resposta = await operationApi<{
                respostas: Resposta[];
                enquetes: ResumoEnquete[];
                informes: ResumoInforme[];
                listas: ResumoLista[];
                publicacoes: ResumoPublicacao[];
                programacoes: ResumoProgramacao[];
                cursos: ResumoCurso[];
            }>(
                config.apiUrl,
                config.sesskey,
                'relatorio_listar',
            );
            if (!resposta.ok) {
                if (!silencioso) {
                    erro = resposta.error;
                }
                return;
            }
            const novasRespostas = resposta.respostas ?? [];
            const novoResumo = resposta.enquetes ?? [];
            const novosInformes = resposta.informes ?? [];
            const novasListas = resposta.listas ?? [];
            const novasPublicacoes = resposta.publicacoes ?? [];
            const novasProgramacoes = resposta.programacoes ?? [];
            const novosCursos = resposta.cursos ?? [];
            // Só troca o estado quando algo mudou: evita re-render e perda de foco a cada ciclo.
            if (JSON.stringify(novasRespostas) !== JSON.stringify(respostas)) {
                respostas = novasRespostas;
            }
            if (JSON.stringify(novoResumo) !== JSON.stringify(resumo)) {
                resumo = novoResumo;
            }
            if (JSON.stringify(novosInformes) !== JSON.stringify(informes)) {
                informes = novosInformes;
            }
            if (JSON.stringify(novasListas) !== JSON.stringify(listas)) {
                listas = novasListas;
            }
            if (JSON.stringify(novasPublicacoes) !== JSON.stringify(publicacoes)) {
                publicacoes = novasPublicacoes;
            }
            if (JSON.stringify(novasProgramacoes) !== JSON.stringify(programacoes)) {
                programacoes = novasProgramacoes;
            }
            if (JSON.stringify(novosCursos) !== JSON.stringify(cursos)) {
                cursos = novosCursos;
            }
            if (enqueteAbertaId !== null && !novoResumo.some((item) => item.id === enqueteAbertaId)) {
                void fecharDetalhe();
                return;
            }
            if (informeAbertoId !== null && !novosInformes.some((item) => item.id === informeAbertoId)) {
                void fecharDetalhe();
                return;
            }
            if (registroAbertoId !== null && ![...novasListas, ...novasPublicacoes]
                .some((item) => item.id === registroAbertoId)) {
                void fecharDetalhe();
                return;
            }
            if (programacaoAbertaId !== null
                && !novasProgramacoes.some((item) => item.id === programacaoAbertaId)) {
                void fecharDetalhe();
                return;
            }
            if (cursoAbertoId !== null && !novosCursos.some((item) => item.id === cursoAbertoId)) {
                void fecharDetalhe();
                return;
            }
            if (detalheId !== null && !novasRespostas.some((item) => item.id === detalheId)) {
                void fecharDetalhe();
            }
        } catch {
            if (!silencioso) {
                erro = 'Não foi possível carregar o relatório.';
            }
        }
    }

    /**
     * Atualiza sem interação: novas respostas e pareceres chegam pelo servidor.
     * Roda só com o relatório aberto, a aba visível e nenhuma gravação em curso.
     */
    async function atualizarAutomaticamente(): Promise<void> {
        const ativo = vista === 'detalhado' || enqueteAbertaId !== null || informeAbertoId !== null
            || registroAbertoId !== null || programacaoAbertaId !== null || cursoAbertoId !== null;
        if (!ativo || document.visibilityState !== 'visible') {
            return;
        }
        if (atualizandoAutomatico || salvandoParecer || confirmandoParecer) {
            return;
        }
        atualizandoAutomatico = true;
        try {
            await carregar(true);
            const enqueteid = enqueteAbertaId;
            if (enqueteid !== null) {
                await Promise.all([carregarResultado(enqueteid, true), carregarAuditoria(enqueteid, true)]);
            }
            const informeid = informeAbertoId;
            if (informeid !== null) {
                await Promise.all([
                    carregarInforme(informeid, true),
                    carregarAuditoria(informeid, true, 'informe'),
                ]);
            }
            const registroid = registroAbertoId;
            if (registroid !== null) {
                await Promise.all([
                    carregarRegistro(registroid, true),
                    carregarAuditoria(registroid, true,
                        modo === 'lista_presenca' ? 'lista_presenca' : 'publicacao'),
                ]);
            }
            const programacaoid = programacaoAbertaId;
            if (programacaoid !== null) {
                await carregarProgramacaoDetalhe(programacaoid, true);
            }
            const cursoid = cursoAbertoId;
            if (cursoid !== null) {
                await carregarCursoDetalhe(cursoid, true);
            }
        } finally {
            atualizandoAutomatico = false;
        }
    }

    // Refresco reativo: enquanto o relatório ou um resultado estiver aberto, o
    // servidor é consultado periodicamente e ao voltar para a aba. O timer morre
    // com o componente/fechamento, para não consultar a API em segundo plano.
    $effect(() => {
        const ativo = vista === 'detalhado' || enqueteAbertaId !== null || informeAbertoId !== null
            || programacaoAbertaId !== null || cursoAbertoId !== null;
        if (!ativo) {
            return;
        }
        const temporizador = window.setInterval(() => void atualizarAutomaticamente(), INTERVALO_ATUALIZACAO);
        const aoVoltar = (): void => {
            if (document.visibilityState === 'visible') {
                void atualizarAutomaticamente();
            }
        };
        document.addEventListener('visibilitychange', aoVoltar);
        window.addEventListener('focus', aoVoltar);
        return () => {
            window.clearInterval(temporizador);
            document.removeEventListener('visibilitychange', aoVoltar);
            window.removeEventListener('focus', aoVoltar);
        };
    });

    // Atalho do Dashboard (?modo=...): a página já abre no Relatório detalhado,
    // com o relatório da modalidade escolhida, em vez de parar no Dashboard.
    onMount(() => {
        if (!config.modoInicial) {
            return;
        }
        void carregar();
    });

    /**
     * Abre o relatório de uma modalidade na página do Relatório detalhado (§1).
     *
     * O relatório deixou de ser modal: a vista troca na própria página e a
     * sidebar continua disponível — por isso o foco não é preso, só apontado.
     */
    function abrirRelatorio(evento: MouseEvent, modoEscolhido: Modo): void {
        gatilho = evento.currentTarget as HTMLElement;
        modo = modoEscolhido;
        filtroTipo = 'todos';
        enquetesSelecionadas = [];
        secaoAtiva = 'relatorios';
        analiseAlvo = null;
        arquivoAlvo = null;
        vista = 'detalhado';
        void carregar();
    }

    /** Sidebar: Respostas (só o relatório de enquetes tem respostas). */
    function abrirRespostas(evento: MouseEvent): void {
        gatilho = evento.currentTarget as HTMLElement;
        modo = 'enquete';
        secaoAtiva = 'respostas';
        analiseAlvo = null;
        arquivoAlvo = null;
        vista = 'detalhado';
        void carregar();
    }

    /** Abre o Relatório detalhado na seção que já estava ativa (card do Dashboard). */
    function abrirDetalhado(): void {
        vista = 'detalhado';
        void carregar();
    }

    /** Volta do Relatório detalhado para o Dashboard (§1). */
    function voltarAoDashboard(): void {
        analiseAlvo = null;
        arquivoAlvo = null;
        vista = 'dashboard';
    }

    /** Recarrega o relatório por trás da sidebar depois de uma etapa concluída. */
    function atualizarRelatorios(): void {
        void carregar();
    }

    /** Item ativo da sidebar na seção Relatórios. */
    function relatorioAtivo(alvo: Modo): boolean {
        return !analiseAlvo && !arquivoAlvo && modo === alvo && secaoAtiva === 'relatorios';
    }

    /** Item ativo da sidebar nas seções de Análise e de Arquivo. */
    function secaoAtivaDa(secao: 'analise' | 'arquivo', modalidade: Modalidade): boolean {
        return secao === 'analise' ? analiseAlvo === modalidade : arquivoAlvo === modalidade;
    }

    /** Item ativo da sidebar: Respostas (só o relatório de enquetes tem). */
    function respostasAtivo(): boolean {
        return !analiseAlvo && !arquivoAlvo && modo === 'enquete' && secaoAtiva === 'respostas';
    }

    /**
     * Atalho de Análise: monta o app da seção embutido, já na modalidade.
     *
     * É a mesma tela do antigo atalho "Análise de ...", sem trocar de página.
     */
    function abrirAnalise(evento: MouseEvent, modalidade: Modalidade): void {
        gatilho = evento.currentTarget as HTMLElement;
        analiseAlvo = modalidade;
        arquivoAlvo = null;
        vista = 'detalhado';
    }

    /** Atalho de Arquivo: mesmo app da seção, embutido na modalidade. */
    function abrirArquivo(evento: MouseEvent, modalidade: Modalidade): void {
        gatilho = evento.currentTarget as HTMLElement;
        arquivoAlvo = modalidade;
        analiseAlvo = null;
        vista = 'detalhado';
    }

    /** Relatório de neuroaprendizagem: atalho do cartão, drawer do assistente. */
    function abrirNeuro(evento: MouseEvent): void {
        neuroGatilho = evento.currentTarget as HTMLElement;
        neuroAberto = true;
    }

    function fecharNeuro(): void {
        neuroAberto = false;
        void tick().then(() => neuroGatilho?.focus());
    }

    /** Relatório de questionários: atalho do cartão, drawer do assistente. */
    function abrirQuestionarios(evento: MouseEvent): void {
        questionariosGatilho = evento.currentTarget as HTMLElement;
        questionariosAberto = true;
    }

    function fecharQuestionarios(): void {
        questionariosAberto = false;
        void tick().then(() => questionariosGatilho?.focus());
    }

    /** Explorador de formação: atalho do cartão, drawer do assistente. */
    function abrirExplorador(evento: MouseEvent): void {
        exploradorGatilho = evento.currentTarget as HTMLElement;
        exploradorAberto = true;
    }

    function fecharExplorador(): void {
        exploradorAberto = false;
        void tick().then(() => exploradorGatilho?.focus());
    }

    /**
     * Fecha só o detalhe (resposta ou resultados) e devolve o foco ao gatilho.
     * Se a lista já fechou, o botão de origem não existe mais: volta ao atalho.
     */
    async function fecharDetalhe(): Promise<void> {
        const alvo = detalheGatilho;
        detalheId = null;
        enqueteAbertaId = null;
        informeAbertoId = null;
        registroAbertoId = null;
        programacaoAbertaId = null;
        cursoAbertoId = null;
        cursoDetalhe = null;
        secaoCurso = 'resumo';
        unidadeCursoAberta = null;
        limparResultados();
        await tick();
        if (alvo?.isConnected) {
            alvo.focus();
        } else {
            gatilho?.focus();
        }
        detalheGatilho = undefined;
    }

    /**
     * Carrega o resultado consolidado de uma enquete.
     *
     * @param enqueteid
     * @param silencioso atualização automática: sem estado de carregamento nem erro
     */
    async function carregarResultado(enqueteid: number, silencioso = false): Promise<void> {
        if (!silencioso) {
            carregandoRelatorio = true;
            erroRelatorio = '';
        }
        try {
            const resposta = await operationApi<{ relatorio: Relatorio }>(
                config.apiUrl,
                config.sesskey,
                'relatorio_detalhar',
                { enqueteid },
            );
            if (!resposta.ok) {
                if (!silencioso) {
                    erroRelatorio = resposta.error;
                }
                return;
            }
            if (enqueteAbertaId === enqueteid && JSON.stringify(resposta.relatorio) !== JSON.stringify(relatorio)) {
                relatorio = resposta.relatorio;
            }
        } catch {
            if (!silencioso) {
                erroRelatorio = 'Não foi possível carregar os resultados.';
            }
        } finally {
            if (!silencioso) {
                carregandoRelatorio = false;
            }
        }
    }

    /**
     * Carrega a trilha de auditoria do registro selecionado (enquete ou informe).
     *
     * @param itemid id da enquete ou do informe
     * @param silencioso atualização automática: sem estado de carregamento
     * @param entidade entidade gravada na auditoria
     */
    async function carregarAuditoria(itemid: number, silencioso = false, entidade = 'enquete'): Promise<void> {
        if (!silencioso) {
            carregandoAuditoria = true;
            auditoria = [];
        }
        try {
            const resposta = await operationApi<{ registros: RegistroAuditoria[] }>(
                config.apiUrl,
                config.sesskey,
                'auditoria_listar',
                { entidade, itemid },
            );
            // O detalhe aberto define a trilha ativa: informe, lista/publicação ou enquete.
            const ativo = entidade === 'informe' ? informeAbertoId === itemid
                : (entidade === 'lista_presenca' || entidade === 'publicacao')
                    ? registroAbertoId === itemid
                    : enqueteAbertaId === itemid;
            if (resposta.ok && ativo) {
                const novos = resposta.registros ?? [];
                if (JSON.stringify(novos) !== JSON.stringify(auditoria)) {
                    auditoria = novos;
                }
            }
        } finally {
            if (!silencioso) {
                carregandoAuditoria = false;
            }
        }
    }

    /** Limpa o conteúdo do detalhe de resultados. */
    function limparResultados(): void {
        relatorio = null;
        erroRelatorio = '';
        relatorioInforme = null;
        erroInforme = '';
        registro = null;
        erroRegistro = '';
        // O detalhe da programação é independente das outras modalidades.
        programacaoAbertaId = null;
        programacaoDetalhe = null;
        erroProgramacao = '';
        diaProgramacao = null;
        erroParecer = '';
        textoParecer = '';
        auditoria = [];
        confirmandoParecer = false;
        // Filtro de presença e busca são do registro aberto: não vazam para o próximo.
        filtroPresenca = 'todos';
        buscaAluno = '';
    }

    /**
     * Abre os resultados da enquete no drawer da direita, por cima da lista —
     * o mesmo caminho do detalhe do Arquivo (AGENTS.md §12).
     */
    async function abrirResultados(enqueteid: number, evento: MouseEvent): Promise<void> {
        detalheGatilho = evento.currentTarget as HTMLElement;
        detalheId = null;
        enqueteAbertaId = enqueteid;
        limparResultados();
        await Promise.all([carregarResultado(enqueteid), carregarAuditoria(enqueteid)]);
        await tick();
        painelDetalhe?.focus();
    }

    /**
     * Carrega o resultado consolidado de um informe (somente leitura).
     *
     * @param informeid
     * @param silencioso atualização automática: sem estado de carregamento nem erro
     */
    async function carregarInforme(informeid: number, silencioso = false): Promise<void> {
        if (!silencioso) {
            carregandoInforme = true;
            erroInforme = '';
        }
        try {
            const resposta = await operationApi<{ informe: RelatorioInforme }>(
                config.apiUrl,
                config.sesskey,
                'informe_detalhar',
                { id: informeid },
            );
            if (!resposta.ok) {
                if (!silencioso) {
                    erroInforme = resposta.error;
                }
                return;
            }
            if (informeAbertoId === informeid && JSON.stringify(resposta.informe) !== JSON.stringify(relatorioInforme)) {
                relatorioInforme = resposta.informe;
            }
        } catch {
            if (!silencioso) {
                erroInforme = 'Não foi possível carregar o informe.';
            }
        } finally {
            if (!silencioso) {
                carregandoInforme = false;
            }
        }
    }

    /**
     * Carrega o detalhe de uma lista de presença ou de uma publicação.
     *
     * @param enqueteid
     * @param silencioso atualização automática: sem estado de carregamento nem erro
     */
    async function carregarRegistro(enqueteid: number, silencioso = false): Promise<void> {
        if (!silencioso) {
            carregandoRegistro = true;
            erroRegistro = '';
        }
        try {
            const resposta = await operationApi<{ registro: RegistroRelatorio }>(
                config.apiUrl,
                config.sesskey,
                'relatorio_registro',
                { enqueteid },
            );
            if (!resposta.ok) {
                if (!silencioso) {
                    erroRegistro = resposta.error;
                }
                return;
            }
            if (registroAbertoId === enqueteid && JSON.stringify(resposta.registro) !== JSON.stringify(registro)) {
                registro = resposta.registro;
            }
        } catch {
            if (!silencioso) {
                erroRegistro = 'Não foi possível carregar o registro.';
            }
        } finally {
            if (!silencioso) {
                carregandoRegistro = false;
            }
        }
    }

    /** Abre o detalhe da lista de presença ou da publicação no drawer da direita. */
    async function abrirRegistro(enqueteid: number, evento: MouseEvent): Promise<void> {
        detalheGatilho = evento.currentTarget as HTMLElement;
        detalheId = null;
        enqueteAbertaId = null;
        informeAbertoId = null;
        registroAbertoId = enqueteid;
        limparResultados();
        await Promise.all([
            carregarRegistro(enqueteid),
            carregarAuditoria(enqueteid, false,
                modo === 'lista_presenca' ? 'lista_presenca' : 'publicacao'),
        ]);
        await tick();
        painelDetalhe?.focus();
    }

    /** Abre o relatório do informe no drawer da direita, por cima da lista. */
    async function abrirInforme(informeid: number, evento: MouseEvent): Promise<void> {
        detalheGatilho = evento.currentTarget as HTMLElement;
        detalheId = null;
        enqueteAbertaId = null;
        informeAbertoId = informeid;
        limparResultados();
        await Promise.all([carregarInforme(informeid), carregarAuditoria(informeid, false, 'informe')]);
        await tick();
        painelDetalhe?.focus();
    }

    /** Exporta o resultado do informe aberto em CSV. */
    function exportarInformeCsv(): void {
        if (!relatorioInforme) {
            return;
        }
        const linhas: string[][] = [
            ['Informe', relatorioInforme.name],
            ['Código', relatorioInforme.code],
            ['Tipo', relatorioInforme.tipo],
            ['Descrição', relatorioInforme.description],
            ['Recebido em', data(relatorioInforme.timecreated)],
            ['Criado por', relatorioInforme.criadopor || SEM_DATA],
            ['Situação', relatorioInforme.arquivado ? 'Arquivado' : 'Em andamento'],
        ];
        if (relatorioInforme.arquivo) {
            linhas.push(['Anexo', relatorioInforme.arquivo.nome]);
        }
        // Check-list do informe: uma linha por item, com o cumprido em S/N (§16).
        if ((relatorioInforme.checklist ?? []).length > 0) {
            linhas.push(['Modelo de check-list', relatorioInforme.modelonome || SEM_DATA]);
            linhas.push(['Item', 'Cumprido (S/N)']);
            for (const item of relatorioInforme.checklist ?? []) {
                linhas.push([item.texto, item.cumprido ? 'S' : 'N']);
            }
            linhas.push([]);
        }

        if (relatorioInforme.pareceres.length) {
            linhas.push(['Pareceres']);
            for (const parecer of relatorioInforme.pareceres) {
                linhas.push([parecer.usuario, data(parecer.timemodified), parecer.parecer]);
            }
            linhas.push([]);
        }

        linhas.push(['Etapa', 'Tipo', 'Responsável', 'Situação']);
        for (const etapa of relatorioInforme.etapas) {
            linhas.push([
                String(etapa.ordem),
                etapa.tipo === 'analise' ? 'Análise' : 'Arquivamento',
                etapa.usuario,
                etapa.situacao === 'concluida' ? `Concluída em ${data(etapa.timeconcluida)}` : 'Pendente',
            ]);
        }

        baixarCsv(`relatorio-${relatorioInforme.code.toLowerCase()}.csv`, linhas);
    }

    /** Exporta o registro aberto (lista de presença ou publicação) em CSV. */
    function exportarRegistroCsv(): void {
        if (!registro) {
            return;
        }
        const linhas: string[][] = [
            ['Registro', registro.enquete.name],
            ['Código', registro.enquete.code],
            ['Tipo', registro.tipo],
            ['Criada em', data(registro.enquete.timecreated)],
            ['Criada por', registro.enquete.criadopor || SEM_DATA],
            ['Situação', registro.enquete.arquivada ? 'Arquivada' : 'Em andamento'],
        ];
        if (registro.enquete.description) {
            linhas.push(['Descrição', registro.enquete.description]);
        }
        if (registro.texto) {
            linhas.push(['Texto', registro.texto]);
        }
        for (const campo of registro.campos) {
            linhas.push([campo.rotulo, campo.valor]);
        }
        linhas.push([]);

        if (registro.lista) {
            linhas.push(['Eventos']);
            for (const evento of registro.lista.eventos) {
                linhas.push([evento.nome, dataCurta(evento.data), evento.starttime, evento.endtime]);
            }
            linhas.push([]);
            linhas.push(['Estudante', 'E-mail', 'Presença', 'Motivo']);
            for (const aluno of registro.lista.alunos) {
                linhas.push([aluno.nome, aluno.email, aluno.presenca === 'P' ? 'Presente' : 'Ausente', aluno.motivo]);
            }
            linhas.push([]);
        }

        if (registro.pareceres.length) {
            linhas.push(['Pareceres']);
            for (const parecer of registro.pareceres) {
                linhas.push([parecer.usuario, data(parecer.timemodified), parecer.parecer]);
            }
            linhas.push([]);
        }

        linhas.push(['Etapa', 'Tipo', 'Responsável', 'Situação']);
        for (const etapa of registro.etapas) {
            linhas.push([
                String(etapa.ordem),
                etapa.tipo === 'analise' ? 'Análise' : 'Arquivamento',
                etapa.usuario,
                etapa.situacao === 'concluida' ? `Concluída em ${data(etapa.timeconcluida)}` : 'Pendente',
            ]);
        }

        baixarCsv(`relatorio-${registro.enquete.code.toLowerCase()}.csv`, linhas);
    }

    /**
     * Exporta as enquetes selecionadas (ou a lista filtrada) numa matriz CSV:
     * **uma coluna por pergunta e uma linha por resposta**.
     *
     * A matriz só fecha com enquetes do mesmo modelo, por isso a seleção trava
     * no modelo da primeira marca. As respostas vêm da API sem o limite da tela:
     * o arquivo precisa das enquetes inteiras.
     */
    async function exportarEnquetesCsv(): Promise<void> {
        const enquetes = enquetesDaExportacao;
        const ids = enquetes.map((enquete) => enquete.id);
        if (!ids.length) {
            return;
        }
        const resposta = await operationApi<{ respostas: Resposta[] }>(
            config.apiUrl,
            config.sesskey,
            'relatorio_respostas',
            { enqueteids: ids },
        );
        if (!resposta.ok) {
            toasts?.mostrar('error', resposta.error);
            return;
        }
        const respostasExportar = resposta.respostas ?? [];
        // Colunas na ordem das perguntas do modelo (a primeira resposta já traz
        // todos os enunciados; as demais confirmam a mesma ordem).
        const colunas = new Map<number, string>();
        for (const item of respostasExportar) {
            for (const pergunta of item.itens) {
                if (!colunas.has(pergunta.ordem)) {
                    colunas.set(pergunta.ordem, pergunta.enunciado);
                }
            }
        }
        const ordens = [...colunas.keys()].sort((a, b) => a - b);
        const linhas: string[][] = [[
            'Enquete', 'Código', 'Modelo', 'Respondente', 'Data',
            ...ordens.map((ordem) => `${ordem}. ${colunas.get(ordem) ?? ''}`),
        ]];
        for (const item of respostasExportar) {
            const porOrdem = new Map(item.itens.map((pergunta) => [pergunta.ordem, pergunta.resposta]));
            linhas.push([
                item.enquete.name,
                item.enquete.code,
                item.modelo,
                item.anonima ? 'Anônima' : item.usuario,
                data(item.timecreated),
                ...ordens.map((ordem) => porOrdem.get(ordem) ?? ''),
            ]);
        }
        baixarCsv('relatorio-enquetes.csv', linhas);
        toasts?.mostrar('success', `CSV gerado com ${respostasExportar.length} resposta(s) de ${enquetes.length} enquete(s).`);
    }

    /**
     * Exporta a lista filtrada de informes em CSV.
     *
     * Progresso, tempo na etapa e situação usam os mesmos helpers da tabela,
     * para o arquivo não divergir do que o relatório mostra.
     */
    function exportarInformesCsv(): void {
        const linhas: string[][] = [[
            'Informe', 'Código', 'Tipo', 'Recebido em', 'Descrição', 'Etapa atual', 'Etapas concluídas',
            'Total de etapas', 'Progresso (%)', 'Check-list', 'Tempo na etapa (dias)', 'Situação', 'Pareceres', 'Anexo',
        ]];
        const agora = Math.floor(Date.now() / 1000);
        for (const informe of filtradasInformes) {
            linhas.push([
                informe.name,
                informe.code,
                informe.tipo,
                data(informe.timecreated),
                informe.description,
                nomeEtapa(informe.etapaatual),
                String(informe.etapasconcluidas),
                String(informe.etapastotal),
                String(percentualConcluido(informe)),
                (informe.checklist ?? []).length > 0
                    ? `${(informe.checklist ?? []).filter((item) => item.cumprido).length} de ${(informe.checklist ?? []).length}`
                    : '',
                informe.arquivada || informe.etapaatual === null
                    ? ''
                    : String(diasEntre(informe.etapaemt, agora)),
                informe.arquivada ? 'Arquivado' : 'Em andamento',
                String((informe.pareceres ?? []).length),
                informe.arquivo?.nome ?? '',
            ]);
        }
        baixarCsv('relatorio-informes.csv', linhas);
    }

    /**
     * Exporta em CSV só os estudantes visíveis no detalhe (filtro de presença e
     * busca), para a planilha bater com a tabela da tela.
     */
    function exportarEstudantesCsv(): void {
        if (!registro?.lista) {
            return;
        }
        const linhas: string[][] = [['Estudante', 'E-mail', 'Presença', 'Motivo']];
        for (const aluno of alunosFiltrados) {
            linhas.push([aluno.nome, aluno.email, aluno.presenca === 'P' ? 'Presente' : 'Ausente', aluno.motivo]);
        }
        baixarCsv(`lista-presenca-${registro.enquete.code.toLowerCase()}-estudantes.csv`, linhas);
    }

    /**
     * Exporta a lista filtrada de publicações em CSV.
     *
     * As colunas repetem a tabela do relatório (inclusive progresso e tempo na
     * etapa) e o texto vai sem marcação, para a planilha não quebrar em várias
     * linhas. A exportação respeita o filtro da tela: o que está na tabela é o
     * que sai no arquivo.
     */
    function exportarPublicacoesCsv(): void {
        const linhas: string[][] = [[
            'Publicação', 'Código', 'Tipo', 'Criada em', 'Etapa atual', 'Etapas concluídas',
            'Total de etapas', 'Progresso (%)', 'Check-list', 'Tempo na etapa (dias)', 'Situação', 'Pareceres', 'Texto',
        ]];
        const agora = Math.floor(Date.now() / 1000);
        for (const publicacao of filtradasPublicacoes) {
            linhas.push([
                publicacao.name,
                publicacao.code,
                publicacao.tipo,
                data(publicacao.timecreated),
                nomeEtapa(publicacao.etapaatual),
                String(publicacao.etapasconcluidas),
                String(publicacao.etapastotal),
                String(percentualConcluido(publicacao)),
                (publicacao.checklist ?? []).length > 0
                    ? `${(publicacao.checklist ?? []).filter((item) => item.cumprido).length} de ${(publicacao.checklist ?? []).length}`
                    : '',
                publicacao.arquivada || publicacao.etapaatual === null
                    ? ''
                    : String(diasEntre(publicacao.etapaemt, agora)),
                publicacao.arquivada ? 'Arquivada' : 'Em andamento',
                String((publicacao.pareceres ?? []).length),
                textoSemTags(publicacao.texto),
            ]);
        }
        baixarCsv('relatorio-publicacoes.csv', linhas);
    }

    /** Abre o detalhe de uma resposta no mesmo drawer da direita. */
    async function abrirDetalhe(id: number, evento: MouseEvent): Promise<void> {
        detalheGatilho = evento.currentTarget as HTMLElement;
        enqueteAbertaId = null;
        limparResultados();
        detalheId = id;
        await tick();
        painelDetalhe?.focus();
    }

    /** Pede confirmação antes de gravar o parecer (AGENTS.md §8/§9). */
    function pedirParecer(evento: SubmitEvent): void {
        evento.preventDefault();
        if (enqueteAbertaId === null || !textoParecer.trim()) {
            return;
        }
        confirmandoParecer = true;
    }

    /** Salva o parecer do analista sobre a enquete aberta. */
    async function salvarParecer(): Promise<void> {
        confirmandoParecer = false;
        if (enqueteAbertaId === null || !textoParecer.trim()) {
            return;
        }
        // Guarda o id: carregar() pode fechar os resultados se a enquete sair da lista.
        const enqueteid = enqueteAbertaId;
        salvandoParecer = true;
        erroParecer = '';
        try {
            const resposta = await operationApi(config.apiUrl, config.sesskey, 'parecer_salvar', {
                enqueteid,
                parecer: textoParecer.trim(),
            });
            if (!resposta.ok) {
                erroParecer = resposta.error;
                return;
            }
            textoParecer = '';
            await carregar();
            await carregarResultado(enqueteid);
            await carregarAuditoria(enqueteid);
            toasts?.mostrar('success', 'Parecer registrado.');
        } catch {
            erroParecer = 'Não foi possível salvar o parecer.';
        } finally {
            salvandoParecer = false;
        }
    }

    /** Exporta o resultado da enquete aberta em CSV. */
    function exportarCsv(): void {
        if (!relatorio) {
            return;
        }
        const linhas: string[][] = [
            ['Enquete', relatorio.enquete.name],
            ['Código', relatorio.enquete.code],
            ['Tipo', relatorio.enquete.tipo],
            ['Modelo', relatorio.enquete.modelo],
            ['Anônima', relatorio.enquete.anonima ? 'Sim' : 'Não'],
            ['Período', `${dataCurta(relatorio.enquete.datainicio)} a ${dataCurta(relatorio.enquete.datafim)}`],
            ['Encaminhados', String(relatorio.estatisticas.enviados)],
            ['Respondidos', String(relatorio.estatisticas.respondidos)],
            ['Pendentes', String(relatorio.estatisticas.pendentes)],
            ['Taxa de resposta', `${relatorio.estatisticas.taxa}%`],
            [],
        ];

        if (relatorio.pareceres.length) {
            linhas.push(['Pareceres']);
            for (const parecer of relatorio.pareceres) {
                linhas.push([parecer.usuario, data(parecer.timemodified), parecer.parecer]);
            }
            linhas.push([]);
        }

        linhas.push(['Pergunta', 'Tipo', 'Resposta', 'Respondente ou total']);
        for (const pergunta of relatorio.perguntas) {
            const titulo = `${pergunta.ordem}. ${pergunta.enunciado}`;
            if (pergunta.tipo === 'curta' || pergunta.tipo === 'longa') {
                if (!pergunta.textos.length) {
                    linhas.push([titulo, rotuloTipo(pergunta.tipo), 'Sem respostas', '0']);
                }
                for (const texto of pergunta.textos) {
                    linhas.push([titulo, rotuloTipo(pergunta.tipo), texto.resposta, texto.respondente]);
                }
                continue;
            }
            for (const item of pergunta.distribuicao) {
                // No Likert a linha sai com o peso do rótulo, não com o texto da escala.
                const valor = pergunta.tipo === 'likert5' && item.peso
                    ? String(item.peso)
                    : item.rotulo;
                linhas.push([titulo, rotuloTipo(pergunta.tipo), valor, String(item.total)]);
            }
            if (pergunta.media !== null) {
                linhas.push([titulo, rotuloTipo(pergunta.tipo), 'Média', String(pergunta.media)]);
            }
        }

        baixarCsv(`relatorio-${relatorio.enquete.code.toLowerCase()}.csv`, linhas);
    }

    /** Abre a caixa de impressão do navegador (Imprimir/PDF). */
    function imprimir(): void {
        window.print();
    }
</script>


{#if vista === 'dashboard'}
<section class="gs-app">
    <!-- Grupos no mesmo cartão: os relatórios por estudante acima e as telas de
         Análise e de Arquivo abaixo, separadas por divisor (§6). Os relatórios
         de cada modalidade abrem pelo Dashboard. -->
    <div class="sys-card-atalho gs-atalhos gs-atalhos-grupos">
        {#if podeVer}
            <div class="gs-atalhos-grupo">
            <!-- Os relatórios de cada modalidade saem do cartão: eles abrem no
                 Dashboard, em "Relatórios detalhados" (§1). Aqui ficam só os
                 dois relatórios por estudante. -->
            <button type="button" class="sys-btn sys-btn-quadrado-rotulo" aria-haspopup="dialog"
                onclick={abrirNeuro}>
                <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                    <path d="M12 5a3 3 0 1 0-5.997.125 4 4 0 0 0-2.526 5.77 4 4 0 0 0 .556 6.588A4 4 0 1 0 12 18Z" />
                    <path d="M12 5a3 3 0 1 1 5.997.125 4 4 0 0 1 2.526 5.77 4 4 0 0 1-.556 6.588A4 4 0 1 1 12 18Z" />
                    <path d="M15 13a4.5 4.5 0 0 1-3-4 4.5 4.5 0 0 1-3 4" />
                    <path d="M17.599 6.5a3 3 0 0 0 .399-1.375" />
                    <path d="M6.003 5.125A3 3 0 0 0 6.401 6.5" />
                    <path d="M3.477 10.896a4 4 0 0 1 .585-.396" />
                    <path d="M19.938 10.5a4 4 0 0 1 .585.396" />
                    <path d="M6 18a4 4 0 0 1-1.967-.516" />
                    <path d="M19.967 17.484A4 4 0 0 1 18 18" />
                </svg>
                <span>Relatório de neuroaprendizagem</span>
            </button>
            <button type="button" class="sys-btn sys-btn-quadrado-rotulo" aria-haspopup="dialog"
                onclick={abrirQuestionarios}>
                <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                    <path d="m3 17 2 2 4-4" /><path d="m3 7 2 2 4-4" />
                    <path d="M13 6h8" /><path d="M13 12h8" /><path d="M13 18h8" />
                </svg>
                <span>Relatório de questionários</span>
            </button>
            <button type="button" class="sys-btn sys-btn-quadrado-rotulo" aria-haspopup="dialog"
                onclick={abrirExplorador}>
                <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                    <circle cx="18" cy="5" r="3" />
                    <circle cx="6" cy="12" r="3" />
                    <circle cx="18" cy="19" r="3" />
                    <path d="m8.59 13.51 6.83 3.98" />
                    <path d="m15.41 6.51-6.82 3.98" />
                </svg>
                <span>Explorador de formação</span>
            </button>
        </div>

        {/if}

        <!-- Com view, a Análise inteira vive no Dashboard; sem view não há
             Dashboard, então os quatro atalhos continuam no grupo. -->
        {#if !podeVer && podeAnalisar}
            <div class="gs-atalhos-grupo">
                <button type="button" class="sys-btn sys-btn-quadrado-rotulo" aria-haspopup="dialog"
                    onclick={(evento) => abrirAnalise(evento, 'enquete')}>
                    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                        <rect width="8" height="4" x="8" y="2" rx="1" ry="1" />
                        <path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2" />
                        <path d="M12 11h4" /><path d="M12 16h4" />
                        <path d="M8 11h.01" /><path d="M8 16h.01" />
                    </svg>
                    <span>Análise de enquete</span>
                </button>
                <button type="button" class="sys-btn sys-btn-quadrado-rotulo" aria-haspopup="dialog"
                    onclick={(evento) => abrirAnalise(evento, 'informe')}>
                    <IconeInforme />
                    <span>Análise de informe</span>
                </button>
                <button type="button" class="sys-btn sys-btn-quadrado-rotulo" aria-haspopup="dialog"
                    onclick={(evento) => abrirAnalise(evento, 'publicacao')}>
                    <IconePublicacao />
                    <span>Análise de publicação</span>
                </button>
                <button type="button" class="sys-btn sys-btn-quadrado-rotulo" aria-haspopup="dialog"
                    onclick={(evento) => abrirAnalise(evento, 'lista_presenca')}>
                    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                        <rect width="8" height="4" x="8" y="2" rx="1" ry="1" />
                        <path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2" />
                        <path d="m9 14 2 2 4-4" />
                    </svg>
                    <span>Análise de lista de presença</span>
                </button>
            </div>
        {/if}

        {#if !podeVer && podeArquivar}
            <div class="gs-atalhos-grupo">
                <button type="button" class="sys-btn sys-btn-quadrado-rotulo" aria-haspopup="dialog"
                    onclick={(evento) => abrirArquivo(evento, 'enquete')}>
                    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                        <rect width="8" height="4" x="8" y="2" rx="1" ry="1" />
                        <path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2" />
                        <path d="M12 11h4" /><path d="M12 16h4" />
                        <path d="M8 11h.01" /><path d="M8 16h.01" />
                    </svg>
                    <span>Arquivo de enquete</span>
                </button>
                <button type="button" class="sys-btn sys-btn-quadrado-rotulo" aria-haspopup="dialog"
                    onclick={(evento) => abrirArquivo(evento, 'informe')}>
                    <IconeInforme />
                    <span>Arquivo de informe</span>
                </button>
                <button type="button" class="sys-btn sys-btn-quadrado-rotulo" aria-haspopup="dialog"
                    onclick={(evento) => abrirArquivo(evento, 'publicacao')}>
                    <IconePublicacao />
                    <span>Arquivo de publicação</span>
                </button>
                <button type="button" class="sys-btn sys-btn-quadrado-rotulo" aria-haspopup="dialog"
                    onclick={(evento) => abrirArquivo(evento, 'lista_presenca')}>
                    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                        <rect width="8" height="4" x="8" y="2" rx="1" ry="1" />
                        <path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2" />
                        <path d="m9 14 2 2 4-4" />
                    </svg>
                    <span>Arquivo de lista de presença</span>
                </button>
            </div>
        {/if}
    </div>

    <!-- O Dashboard fica abaixo do divisor: os atalhos abrem os relatórios
         detalhados, o card resume os mesmos dados no mesmo lugar. Quem só tem
         tarefa de análise/arquivamento não tem view e não o vê. -->
    {#if podeVer}
        <hr class="gs-divisor" />

        <section class="sys-card" aria-labelledby="gs-dashboard-titulo">
            <div class="sys-card-body">
                <h2 class="sys-card-title" id="gs-dashboard-titulo">Dashboard</h2>
                <p class="sys-card-texto">Painel executivo com indicadores, gráficos, atalhos, fluxos pendentes e alertas.</p>
                <!-- Alterna com a página de Relatório detalhado (§1). -->
                <div class="gs-detalhado-acoes">
                    <button type="button" class="sys-btn sys-btn-outline sys-btn-sm" onclick={abrirDetalhado}>
                        Relatório detalhado
                    </button>
                </div>
                <DashboardPainel config={{
                    section: config.section,
                    sesskey: config.sesskey,
                    apiUrl: config.apiUrl,
                    relatoriosUrl,
                }}
                    aoAbrirRelatorio={(evento, modoEscolhido) => abrirRelatorio(evento, modoEscolhido)} />
            </div>
        </section>
    {/if}
</section>
{/if}

{#if vista === 'detalhado'}
    <section class="gs-detalhado" aria-label="Relatório detalhado">
        {#if podeVer}
            <!-- Sidebar das seções: relatórios, Análise e Arquivo (§1). Trocar de item
                 não sai da página nem abre camada: a vista muda no lugar. -->
            <nav class="gs-detalhado-menu" aria-label="Seções do relatório detalhado">
                <div class="gs-detalhado-grupo" role="group" aria-label="Relatórios">
                    <h3 class="gs-detalhado-titulo">Relatórios</h3>
                    {#each RELATORIOS_DETALHADOS as item (item.modo)}
                        <button type="button" class="sys-btn sys-btn-sm gs-detalhado-item"
                            class:sys-btn-primary={relatorioAtivo(item.modo)}
                            class:sys-btn-outline={!relatorioAtivo(item.modo)}
                            aria-current={relatorioAtivo(item.modo) ? 'page' : undefined}
                            onclick={(evento) => abrirRelatorio(evento, item.modo)}>{item.rotulo}</button>
                    {/each}
                    <button type="button" class="sys-btn sys-btn-sm gs-detalhado-item"
                        class:sys-btn-primary={respostasAtivo()}
                        class:sys-btn-outline={!respostasAtivo()}
                        aria-current={respostasAtivo() ? 'page' : undefined}
                        onclick={(evento) => abrirRespostas(evento)}>Respostas de enquetes</button>
                    <button type="button" class="sys-btn sys-btn-outline sys-btn-sm gs-detalhado-item"
                        onclick={abrirNeuro}>Relatório de neuroaprendizagem</button>
                    <button type="button" class="sys-btn sys-btn-outline sys-btn-sm gs-detalhado-item"
                        onclick={abrirQuestionarios}>Relatório de questionários</button>
                    <button type="button" class="sys-btn sys-btn-outline sys-btn-sm gs-detalhado-item"
                        onclick={abrirExplorador}>Explorador de formação</button>
                </div>

                {#if podeAnalisar}
                    <div class="gs-detalhado-grupo" role="group" aria-label="Análise">
                        <h3 class="gs-detalhado-titulo">Análise</h3>
                        {#each MODALIDADES_RELATORIO as item (item.valor)}
                            <button type="button" class="sys-btn sys-btn-sm gs-detalhado-item"
                                class:sys-btn-primary={secaoAtivaDa('analise', item.valor)}
                                class:sys-btn-outline={!secaoAtivaDa('analise', item.valor)}
                                aria-current={secaoAtivaDa('analise', item.valor) ? 'page' : undefined}
                                onclick={(evento) => abrirAnalise(evento, item.valor)}>
                                Análise de {item.rotulo}
                            </button>
                        {/each}
                    </div>
                {/if}

                {#if podeArquivar}
                    <div class="gs-detalhado-grupo" role="group" aria-label="Arquivo">
                        <h3 class="gs-detalhado-titulo">Arquivo</h3>
                        {#each MODALIDADES_RELATORIO as item (item.valor)}
                            <button type="button" class="sys-btn sys-btn-sm gs-detalhado-item"
                                class:sys-btn-primary={secaoAtivaDa('arquivo', item.valor)}
                                class:sys-btn-outline={!secaoAtivaDa('arquivo', item.valor)}
                                aria-current={secaoAtivaDa('arquivo', item.valor) ? 'page' : undefined}
                                onclick={(evento) => abrirArquivo(evento, item.valor)}>
                                Arquivo de {item.rotulo}
                            </button>
                        {/each}
                    </div>
                {/if}
            </nav>
        {/if}

        <div class="gs-detalhado-corpo">
            <div class="gs-detalhado-acoes">
                <button type="button" class="sys-btn sys-btn-outline sys-btn-sm" onclick={voltarAoDashboard}>
                    Voltar ao Dashboard
                </button>
            </div>

            {#if analiseAlvo}
                <AnalisesEnquete
                    config={{ section: config.section, sesskey: config.sesskey, apiUrl: config.apiUrl,
                        podeGerir: config.podeGerir }}
                    naPagina
                    modoInicial={analiseAlvo}
                    aoAtualizar={atualizarRelatorios} />
            {:else if arquivoAlvo}
                <ArquivoEnquete
                    config={{ section: config.section, sesskey: config.sesskey, apiUrl: config.apiUrl,
                        podeGerir: config.podeGerir }}
                    naPagina
                    modoInicial={arquivoAlvo}
                    aoAtualizar={atualizarRelatorios} />
            {:else}
                <div class="gs-painel-relatorio">
                    <div class="sys-faixa-escura">
                        <h2 id="gs-relatorio-titulo">{tituloDoModo}</h2>
                        <p class="sys-muted">{descricaoDoModo}</p>
                    </div>

                    <div class="gs-conteudo gs-relatorio">
                {#if secaoAtiva === 'relatorios'}
                    <div class="gs-barra"
                        class:gs-barra-ampla={modo === 'informe' || modo === 'enquete'
                            || modo === 'publicacao' || modo === 'lista_presenca'
                            || modo === 'programacao' || modo === 'curso'}>
                        <label class="gs-filtro">
                            <span>{modo === 'curso' ? 'Tipo de curso' : 'Tipo'}</span>
                            <select class="sys-select sys-select-sm" bind:value={filtroTipo}>
                                <option value="todos">Todos os tipos</option>
                                {#each tiposDoModo as tipo (tipo)}
                                    <option value={tipo}>{tipo}</option>
                                {/each}
                            </select>
                        </label>
                        {#if modo !== 'programacao' && modo !== 'curso'}
                            <label class="gs-filtro">
                                <span>Situação</span>
                                <select class="sys-select sys-select-sm" bind:value={filtro}>
                                    <option value="todas">Todas</option>
                                    <option value="ativas">Ativas</option>
                                    <option value="arquivadas">Arquivadas</option>
                                </select>
                            </label>
                        {/if}
                        {#if modo === 'programacao'}
                            <label class="gs-filtro">
                                <span>Agenda</span>
                                <select class="sys-select sys-select-sm" bind:value={filtroProgramacaoAgenda}>
                                    <option value={0}>Todas</option>
                                    {#each agendasDaProgramacao as agenda (agenda.id)}
                                        <option value={agenda.id}>{agenda.nome}</option>
                                    {/each}
                                </select>
                            </label>
                            <label class="gs-filtro">
                                <span>Modelo</span>
                                <select class="sys-select sys-select-sm" bind:value={filtroProgramacaoModelo}>
                                    <option value={0}>Todos</option>
                                    {#each modelosDaProgramacao as modelo (modelo.id)}
                                        <option value={modelo.id}>{modelo.nome}</option>
                                    {/each}
                                </select>
                            </label>
                            <label class="gs-filtro">
                                <span>Período</span>
                                <span class="gs-barra-datas">
                                    <input type="date" class="sys-input sys-input-sm" aria-label="Programado a partir de"
                                        bind:value={filtroProgramacaoInicio} />
                                    <input type="date" class="sys-input sys-input-sm" aria-label="Programado até"
                                        bind:value={filtroProgramacaoFim} />
                                </span>
                            </label>
                            <label class="gs-filtro gs-filtro-busca">
                                <span>Buscar</span>
                                <input type="search" class="sys-input sys-input-sm"
                                    placeholder="Agenda, modelo ou unidade" bind:value={buscaProgramacao} />
                            </label>
                        {/if}
                        {#if modo === 'curso'}
                            <label class="gs-filtro">
                                <span>Vínculo</span>
                                <select class="sys-select sys-select-sm" bind:value={filtroCursoVinculo}>
                                    <option value="todos">Todos</option>
                                    <option value="completo">Com vínculo completo</option>
                                    <option value="parcial">Vínculo parcial</option>
                                    <option value="sem">Sem vínculo</option>
                                </select>
                            </label>
                            <label class="gs-filtro">
                                <span>Projeto pedagógico</span>
                                <select class="sys-select sys-select-sm" bind:value={filtroCursoProjeto}>
                                    <option value={0}>Todos</option>
                                    {#each projetosDosCursos as projeto (projeto.id)}
                                        <option value={projeto.id}>{projeto.nome}</option>
                                    {/each}
                                </select>
                            </label>
                            <label class="gs-filtro">
                                <span>Currículo</span>
                                <select class="sys-select sys-select-sm" bind:value={filtroCursoCurriculo}>
                                    <option value={0}>Todos</option>
                                    {#each curriculosDosCursos as curriculo (curriculo.id)}
                                        <option value={curriculo.id}>{curriculo.nome}</option>
                                    {/each}
                                </select>
                            </label>
                            <label class="gs-filtro gs-filtro-busca">
                                <span>Buscar</span>
                                <input type="search" class="sys-input sys-input-sm"
                                    placeholder="Nome, código, turma ou especialidade"
                                    bind:value={buscaCurso} />
                            </label>
                        {/if}
                        {#if modo === 'enquete'}
                            <label class="gs-filtro">
                                <span>Período</span>
                                <span class="gs-barra-datas">
                                    <input type="date" class="sys-input sys-input-sm" aria-label="Iniciadas a partir de"
                                        bind:value={filtroEnqueteInicio} />
                                    <input type="date" class="sys-input sys-input-sm" aria-label="Iniciadas até"
                                        bind:value={filtroEnqueteFim} />
                                </span>
                            </label>
                            <label class="gs-filtro">
                                <span>Modelo</span>
                                <select class="sys-select sys-select-sm" bind:value={filtroEnqueteModelo}>
                                    <option value={0}>Todos</option>
                                    {#each modelosDasEnquetes as modelo (modelo.id)}
                                        <option value={modelo.id}>{modelo.nome}</option>
                                    {/each}
                                </select>
                            </label>
                            <label class="gs-filtro">
                                <span>Anônima</span>
                                <select class="sys-select sys-select-sm" bind:value={filtroAnonima}>
                                    <option value="todas">Todas</option>
                                    <option value="sim">Sim</option>
                                    <option value="nao">Não</option>
                                </select>
                            </label>
                            <label class="gs-filtro">
                                <span>Taxa mínima</span>
                                <select class="sys-select sys-select-sm" bind:value={filtroTaxaMin}>
                                    <option value={0}>Qualquer</option>
                                    <option value={25}>≥ 25%</option>
                                    <option value={50}>≥ 50%</option>
                                    <option value={75}>≥ 75%</option>
                                </select>
                            </label>
                            <label class="gs-filtro gs-filtro-busca">
                                <span>Buscar</span>
                                <input type="search" class="sys-input sys-input-sm"
                                    placeholder="Nome, código ou modelo" bind:value={buscaEnquete} />
                            </label>
                        {/if}
                        {#if modo === 'informe'}
                            <label class="gs-filtro">
                                <span>Período</span>
                                <span class="gs-barra-datas">
                                    <input type="date" class="sys-input sys-input-sm" aria-label="Recebidos a partir de"
                                        bind:value={filtroDataInicio} />
                                    <input type="date" class="sys-input sys-input-sm" aria-label="Recebidos até"
                                        bind:value={filtroDataFim} />
                                </span>
                            </label>
                            <label class="gs-filtro">
                                <span>Anexo</span>
                                <select class="sys-select sys-select-sm" bind:value={filtroAnexo}>
                                    <option value="todos">Todos</option>
                                    <option value="com">Com anexo</option>
                                    <option value="sem">Sem anexo</option>
                                </select>
                            </label>
                            <label class="gs-filtro">
                                <span>Etapa atual</span>
                                <select class="sys-select sys-select-sm" bind:value={filtroEtapa}>
                                    <option value="todas">Todas as etapas</option>
                                    {#each etapasDosInformes as etapa (etapa.valor)}
                                        <option value={etapa.valor}>{etapa.rotulo}</option>
                                    {/each}
                                </select>
                            </label>
                            <label class="gs-filtro gs-filtro-busca">
                                <span>Buscar</span>
                                <input type="search" class="sys-input sys-input-sm"
                                    placeholder="Nome, código ou descrição" bind:value={buscaInforme} />
                            </label>
                        {/if}
                        {#if modo === 'publicacao'}
                            <label class="gs-filtro">
                                <span>Período</span>
                                <span class="gs-barra-datas">
                                    <input type="date" class="sys-input sys-input-sm" aria-label="Criadas a partir de"
                                        bind:value={filtroPublicacaoInicio} />
                                    <input type="date" class="sys-input sys-input-sm" aria-label="Criadas até"
                                        bind:value={filtroPublicacaoFim} />
                                </span>
                            </label>
                            <label class="gs-filtro">
                                <span>Texto</span>
                                <select class="sys-select sys-select-sm" bind:value={filtroPublicacaoTexto}>
                                    <option value="todos">Todas</option>
                                    <option value="com">Com texto</option>
                                    <option value="sem">Sem texto</option>
                                </select>
                            </label>
                            <label class="gs-filtro">
                                <span>Etapa atual</span>
                                <select class="sys-select sys-select-sm" bind:value={filtroPublicacaoEtapa}>
                                    <option value="todas">Todas as etapas</option>
                                    {#each etapasDasPublicacoes as etapa (etapa.valor)}
                                        <option value={etapa.valor}>{etapa.rotulo}</option>
                                    {/each}
                                </select>
                            </label>
                            <label class="gs-filtro gs-filtro-busca">
                                <span>Buscar</span>
                                <input type="search" class="sys-input sys-input-sm"
                                    placeholder="Nome, código ou trecho do texto" bind:value={buscaPublicacao} />
                            </label>
                        {/if}
                        {#if modo === 'lista_presenca'}
                            <label class="gs-filtro">
                                <span>Período</span>
                                <span class="gs-barra-datas">
                                    <input type="date" class="sys-input sys-input-sm" aria-label="Criadas a partir de"
                                        bind:value={filtroListaInicio} />
                                    <input type="date" class="sys-input sys-input-sm" aria-label="Criadas até"
                                        bind:value={filtroListaFim} />
                                </span>
                            </label>
                            <label class="gs-filtro">
                                <span>Etapa atual</span>
                                <select class="sys-select sys-select-sm" bind:value={filtroListaEtapa}>
                                    <option value="todas">Todas as etapas</option>
                                    {#each etapasDasListas as etapa (etapa.valor)}
                                        <option value={etapa.valor}>{etapa.rotulo}</option>
                                    {/each}
                                </select>
                            </label>
                            <label class="gs-filtro gs-filtro-numero">
                                <span>Estudantes (mín.)</span>
                                <input type="number" min="0" step="1" class="sys-input sys-input-sm"
                                    aria-label="Mínimo de estudantes" bind:value={filtroListaEstudantes} />
                            </label>
                            <label class="gs-filtro gs-filtro-numero">
                                <span>Eventos (mín.)</span>
                                <input type="number" min="0" step="1" class="sys-input sys-input-sm"
                                    aria-label="Mínimo de eventos" bind:value={filtroListaEventos} />
                            </label>
                            <label class="gs-filtro gs-filtro-busca">
                                <span>Buscar</span>
                                <input type="search" class="sys-input sys-input-sm"
                                    placeholder="Nome, código ou descrição" bind:value={buscaLista} />
                            </label>
                        {/if}
                    </div>

                    {#if erro}
                        <div class="sys-alert sys-alert-error" role="alert">{erro}</div>
                    {/if}

                    {#if modo === 'enquete'}
                        <section class="gs-kpis" aria-label="Indicadores das enquetes">
                            <article class="sys-card">
                                <div class="sys-card-body">
                                    <p class="gs-kpi-rotulo">Total de enquetes</p>
                                    <p class="gs-kpi-valor">{kpisEnquete.total}</p>
                                    <p class="sys-muted gs-kpi-nota">{kpisEnquete.andamento} em andamento</p>
                                </div>
                            </article>
                            <article class="sys-card">
                                <div class="sys-card-body">
                                    <p class="gs-kpi-rotulo">Em andamento</p>
                                    <p class="gs-kpi-valor">{kpisEnquete.andamento}</p>
                                    <p class="sys-muted gs-kpi-nota">Fora do arquivamento</p>
                                </div>
                            </article>
                            <article class="sys-card">
                                <div class="sys-card-body">
                                    <p class="gs-kpi-rotulo">Arquivadas</p>
                                    <p class="gs-kpi-valor">{kpisEnquete.arquivadas}</p>
                                    <p class="sys-muted gs-kpi-nota">Fluxo encerrado</p>
                                </div>
                            </article>
                            <article class="sys-card">
                                <div class="sys-card-body">
                                    <p class="gs-kpi-rotulo">Taxa média de resposta</p>
                                    <p class="gs-kpi-valor {classeTaxa(kpisEnquete.taxaMedia)}">
                                        {kpisEnquete.taxaMedia}%
                                    </p>
                                    <p class="sys-muted gs-kpi-nota">Consolidada: {kpisEnquete.taxaGeral}%</p>
                                </div>
                            </article>
                            <article class="sys-card">
                                <div class="sys-card-body">
                                    <p class="gs-kpi-rotulo">Respostas totais</p>
                                    <p class="gs-kpi-valor">{kpisEnquete.respondidos}</p>
                                    <p class="sys-muted gs-kpi-nota">de {kpisEnquete.enviados} encaminhamentos</p>
                                </div>
                            </article>
                            <article class="sys-card">
                                <div class="sys-card-body">
                                    <p class="gs-kpi-rotulo">Tempo médio no fluxo</p>
                                    <p class="gs-kpi-valor">
                                        {kpisEnquete.tempoMedio === null ? SEM_DATA : `${kpisEnquete.tempoMedio} d`}
                                    </p>
                                    <p class="sys-muted gs-kpi-nota">Da criação ao arquivamento</p>
                                </div>
                            </article>
                        </section>

                        <div class="gs-graficos">
                            <section class="sys-card gs-grafico" aria-label="Taxa de resposta por enquete">
                                <div class="sys-card-body">
                                    <h3 class="gs-grafico-titulo">Taxa de resposta por enquete</h3>
                                    <BarChart
                                        barras={taxaPorEnquete}
                                        ariaLabel="Taxa de resposta por enquete"
                                        sufixo="%"
                                        classeValor={classeTaxa}
                                        onselect={(b) => abrirDetalheGrafico(b.rotulo, b.detalhe)}
                                    />
                                    <p class="sys-muted gs-grafico-nota">
                                        Até oito enquetes, da maior para a menor taxa. Clique para detalhe.
                                    </p>
                                </div>
                            </section>

                            <section class="sys-card gs-grafico" aria-label="Enquetes por tipo">
                                <div class="sys-card-body">
                                    <h3 class="gs-grafico-titulo">Enquetes por tipo</h3>
                                    <PieChart
                                        fatias={fatiasTipoEnquete}
                                        centroTitulo={String(kpisEnquete.total)}
                                        centroSubtitulo="enquetes"
                                        ariaLabel="Enquetes por tipo"
                                        onselect={(f) => abrirDetalheGrafico(f.rotulo, { Tipo: f.rotulo, Total: f.total })}
                                    />
                                </div>
                            </section>

                            <section class="sys-card gs-grafico" aria-label="Volume de respostas nos últimos seis meses">
                                <div class="sys-card-body">
                                    <h3 class="gs-grafico-titulo">Volume de respostas</h3>
                                    <BarChart
                                        barras={volumeRespostas.map((mes) => ({
                                            id: mes.rotulo,
                                            rotulo: mes.rotulo,
                                            valor: mes.total,
                                            detalhe: { Mês: mes.rotulo, Respostas: mes.total },
                                        }))}
                                        ariaLabel="Volume de respostas"
                                        onselect={(b) => abrirDetalheGrafico(`Volume · ${b.rotulo}`, b.detalhe)}
                                    />
                                    <p class="sys-muted gs-grafico-nota">Últimos seis meses. Clique para detalhe.</p>
                                </div>
                            </section>

                            <section class="sys-card gs-grafico" aria-label="Distribuição das enquetes por situação">
                                <div class="sys-card-body">
                                    <h3 class="gs-grafico-titulo">Andamento × arquivadas</h3>
                                    <PieChart
                                        fatias={fatiasSituacaoEnquete}
                                        centroTitulo={String(kpisEnquete.total)}
                                        centroSubtitulo="enquetes"
                                        ariaLabel="Andamento versus arquivadas"
                                        onselect={(f) => abrirDetalheGrafico(f.rotulo, { Situação: f.rotulo, Total: f.total })}
                                    />
                                </div>
                            </section>
                        </div>
                    {/if}

                    {#if modo === 'informe'}
                        <section class="gs-kpis" aria-label="Indicadores dos informes">
                            <article class="sys-card">
                                <div class="sys-card-body">
                                    <p class="gs-kpi-rotulo">Total de informes</p>
                                    <p class="gs-kpi-valor">{kpisInforme.total}</p>
                                    <p class="sys-muted gs-kpi-nota">{kpisInforme.progresso}% do fluxo concluído</p>
                                </div>
                            </article>
                            <article class="sys-card">
                                <div class="sys-card-body">
                                    <p class="gs-kpi-rotulo">Em andamento</p>
                                    <p class="gs-kpi-valor">{kpisInforme.andamento}</p>
                                    <p class="sys-muted gs-kpi-nota">Aguardando análise ou arquivamento</p>
                                </div>
                            </article>
                            <article class="sys-card">
                                <div class="sys-card-body">
                                    <p class="gs-kpi-rotulo">Arquivados</p>
                                    <p class="gs-kpi-valor">{kpisInforme.arquivados}</p>
                                    <p class="sys-muted gs-kpi-nota">Fluxo encerrado</p>
                                </div>
                            </article>
                            <article class="sys-card">
                                <div class="sys-card-body">
                                    <p class="gs-kpi-rotulo">Tempo médio no fluxo</p>
                                    <p class="gs-kpi-valor">
                                        {kpisInforme.tempoMedio === null ? SEM_DATA : `${kpisInforme.tempoMedio} d`}
                                    </p>
                                    <p class="sys-muted gs-kpi-nota">Da criação à última conclusão</p>
                                </div>
                            </article>
                        </section>

                        <div class="gs-graficos">
                            <section class="sys-card gs-grafico" aria-label="Informes por tipo">
                                <div class="sys-card-body">
                                    <h3 class="gs-grafico-titulo">Por tipo</h3>
                                    <PieChart
                                        fatias={fatiasPorTipo}
                                        centroTitulo={String(kpisInforme.total)}
                                        centroSubtitulo="informes"
                                        ariaLabel="Informes por tipo"
                                        onselect={(f) => abrirDetalheGrafico(f.rotulo, { Tipo: f.rotulo, Total: f.total })}
                                    />
                                </div>
                            </section>

                            <section class="sys-card gs-grafico" aria-label="Informes por situação">
                                <div class="sys-card-body">
                                    <h3 class="gs-grafico-titulo">Situação</h3>
                                    <PieChart
                                        fatias={fatiasPorSituacao}
                                        centroTitulo={String(kpisInforme.andamento)}
                                        centroSubtitulo="em andamento"
                                        ariaLabel="Informes por situação"
                                        onselect={(f) => abrirDetalheGrafico(f.rotulo, { Situação: f.rotulo, Total: f.total })}
                                    />
                                </div>
                            </section>

                            <section class="sys-card gs-grafico" aria-label="Volume mensal de informes">
                                <div class="sys-card-body">
                                    <h3 class="gs-grafico-titulo">Volume mensal</h3>
                                    <BarChart
                                        barras={volumeMensal.map((mes) => ({
                                            id: mes.rotulo,
                                            rotulo: mes.rotulo,
                                            valor: mes.total,
                                            detalhe: { Mês: mes.rotulo, Informes: mes.total },
                                        }))}
                                        ariaLabel="Volume mensal de informes"
                                        onselect={(b) => abrirDetalheGrafico(`Volume · ${b.rotulo}`, b.detalhe)}
                                    />
                                    <p class="sys-muted gs-grafico-nota">Últimos seis meses. Clique para detalhe.</p>
                                </div>
                            </section>

                            <section class="sys-card gs-grafico" aria-label="Progresso médio do fluxo por tipo">
                                <div class="sys-card-body">
                                    <h3 class="gs-grafico-titulo">Progresso médio do fluxo</h3>
                                    <BarChart
                                        barras={progressoPorTipo.map((item) => ({
                                            id: item.rotulo,
                                            rotulo: item.rotulo,
                                            valor: item.valor,
                                            max: 100,
                                            detalhe: { Tipo: item.rotulo, Progresso: `${item.valor}%` },
                                        }))}
                                        ariaLabel="Progresso médio do fluxo"
                                        sufixo="%"
                                        onselect={(b) => abrirDetalheGrafico(b.rotulo, b.detalhe)}
                                    />
                                    <p class="sys-muted gs-grafico-nota">Etapas concluídas em média, por tipo.</p>
                                </div>
                            </section>
                        </div>
                    {/if}

                    {#if modo === 'publicacao'}
                        <section class="gs-kpis" aria-label="Indicadores das publicações">
                            <article class="sys-card">
                                <div class="sys-card-body">
                                    <p class="gs-kpi-rotulo">Total de publicações</p>
                                    <p class="gs-kpi-valor">{kpisPublicacao.total}</p>
                                    <p class="sys-muted gs-kpi-nota">{kpisPublicacao.progresso}% do fluxo concluído</p>
                                </div>
                            </article>
                            <article class="sys-card">
                                <div class="sys-card-body">
                                    <p class="gs-kpi-rotulo">Em andamento</p>
                                    <p class="gs-kpi-valor">{kpisPublicacao.andamento}</p>
                                    <p class="sys-muted gs-kpi-nota">Aguardando análise ou arquivamento</p>
                                </div>
                            </article>
                            <article class="sys-card">
                                <div class="sys-card-body">
                                    <p class="gs-kpi-rotulo">Arquivadas</p>
                                    <p class="gs-kpi-valor">{kpisPublicacao.arquivadas}</p>
                                    <p class="sys-muted gs-kpi-nota">Fluxo encerrado</p>
                                </div>
                            </article>
                            <article class="sys-card">
                                <div class="sys-card-body">
                                    <p class="gs-kpi-rotulo">Pareceres médios</p>
                                    <p class="gs-kpi-valor">{kpisPublicacao.pareceresMedios}</p>
                                    <p class="sys-muted gs-kpi-nota">Por publicação</p>
                                </div>
                            </article>
                            <article class="sys-card">
                                <div class="sys-card-body">
                                    <p class="gs-kpi-rotulo">Tempo médio no fluxo</p>
                                    <p class="gs-kpi-valor">
                                        {kpisPublicacao.tempoMedio === null ? SEM_DATA : `${kpisPublicacao.tempoMedio} d`}
                                    </p>
                                    <p class="sys-muted gs-kpi-nota">Da criação à última conclusão</p>
                                </div>
                            </article>
                        </section>

                        <div class="gs-graficos">
                            <section class="sys-card gs-grafico" aria-label="Publicações por tipo">
                                <div class="sys-card-body">
                                    <h3 class="gs-grafico-titulo">Por tipo</h3>
                                    <PieChart
                                        fatias={fatiasTipoPublicacao}
                                        centroTitulo={String(fatiasTipoPublicacao.reduce((s, f) => s + f.total, 0))}
                                        centroSubtitulo="publicações"
                                        ariaLabel="Publicações por tipo"
                                        onselect={(f) => abrirDetalheGrafico(f.rotulo, { Tipo: f.rotulo, Total: f.total })}
                                    />
                                </div>
                            </section>

                            <section class="sys-card gs-grafico" aria-label="Publicações por situação">
                                <div class="sys-card-body">
                                    <h3 class="gs-grafico-titulo">Situação</h3>
                                    <PieChart
                                        fatias={fatiasSituacaoPublicacao}
                                        centroTitulo={String(fatiasSituacaoPublicacao.reduce((s, f) => s + f.total, 0))}
                                        centroSubtitulo="publicações"
                                        ariaLabel="Publicações por situação"
                                        onselect={(f) => abrirDetalheGrafico(f.rotulo, { Situação: f.rotulo, Total: f.total })}
                                    />
                                </div>
                            </section>

                            <section class="sys-card gs-grafico" aria-label="Volume mensal de publicações">
                                <div class="sys-card-body">
                                    <h3 class="gs-grafico-titulo">Volume mensal</h3>
                                    <BarChart
                                        barras={volumePublicacoes.map((mes) => ({
                                            id: mes.rotulo,
                                            rotulo: mes.rotulo,
                                            valor: mes.total,
                                            detalhe: { Mês: mes.rotulo, Publicações: mes.total },
                                        }))}
                                        ariaLabel="Volume mensal de publicações"
                                        onselect={(b) => abrirDetalheGrafico(`Volume · ${b.rotulo}`, b.detalhe)}
                                    />
                                    <p class="sys-muted gs-grafico-nota">Últimos seis meses. Clique para detalhe.</p>
                                </div>
                            </section>

                            <section class="sys-card gs-grafico" aria-label="Tempo médio até o arquivamento por tipo">
                                <div class="sys-card-body">
                                    <h3 class="gs-grafico-titulo">Tempo até o arquivamento</h3>
                                    <BarChart
                                        barras={tempoPorTipoPublicacao.map((item) => ({
                                            id: item.rotulo,
                                            rotulo: item.rotulo,
                                            valor: item.valor,
                                            detalhe: { Tipo: item.rotulo, 'Dias médios': item.valor },
                                        }))}
                                        ariaLabel="Tempo até o arquivamento"
                                        sufixo=" d"
                                        onselect={(b) => abrirDetalheGrafico(b.rotulo, b.detalhe)}
                                    />
                                    <p class="sys-muted gs-grafico-nota">Dias médios da criação ao arquivamento.</p>
                                </div>
                            </section>
                        </div>
                    {/if}

                    {#if modo === 'lista_presenca'}
                        <section class="gs-kpis" aria-label="Indicadores das listas de presença">
                            <article class="sys-card">
                                <div class="sys-card-body">
                                    <p class="gs-kpi-rotulo">Total de listas</p>
                                    <p class="gs-kpi-valor">{kpisLista.total}</p>
                                    <p class="sys-muted gs-kpi-nota">{kpisLista.progresso}% do fluxo concluído</p>
                                </div>
                            </article>
                            <article class="sys-card">
                                <div class="sys-card-body">
                                    <p class="gs-kpi-rotulo">Em andamento</p>
                                    <p class="gs-kpi-valor">{kpisLista.andamento}</p>
                                    <p class="sys-muted gs-kpi-nota">Aguardando análise ou arquivamento</p>
                                </div>
                            </article>
                            <article class="sys-card">
                                <div class="sys-card-body">
                                    <p class="gs-kpi-rotulo">Arquivadas</p>
                                    <p class="gs-kpi-valor">{kpisLista.arquivadas}</p>
                                    <p class="sys-muted gs-kpi-nota">Fluxo encerrado</p>
                                </div>
                            </article>
                            <article class="sys-card">
                                <div class="sys-card-body">
                                    <p class="gs-kpi-rotulo">Estudantes</p>
                                    <p class="gs-kpi-valor">{kpisLista.estudantes}</p>
                                    <p class="sys-muted gs-kpi-nota">Somados nas listas do filtro</p>
                                </div>
                            </article>
                            <article class="sys-card">
                                <div class="sys-card-body">
                                    <p class="gs-kpi-rotulo">Eventos</p>
                                    <p class="gs-kpi-valor">{kpisLista.eventos}</p>
                                    <p class="sys-muted gs-kpi-nota">Somados nas listas do filtro</p>
                                </div>
                            </article>
                        </section>

                        <div class="gs-graficos">
                            <section class="sys-card gs-grafico" aria-label="Listas de presença por tipo">
                                <div class="sys-card-body">
                                    <h3 class="gs-grafico-titulo">Por tipo</h3>
                                    <PieChart
                                        fatias={fatiasTipoLista}
                                        centroTitulo={String(fatiasTipoLista.reduce((s, f) => s + f.total, 0))}
                                        centroSubtitulo="listas"
                                        ariaLabel="Listas por tipo"
                                        onselect={(f) => abrirDetalheGrafico(f.rotulo, { Tipo: f.rotulo, Total: f.total })}
                                    />
                                </div>
                            </section>

                            <section class="sys-card gs-grafico" aria-label="Listas de presença por situação">
                                <div class="sys-card-body">
                                    <h3 class="gs-grafico-titulo">Situação</h3>
                                    <PieChart
                                        fatias={fatiasSituacaoLista}
                                        centroTitulo={String(fatiasSituacaoLista.reduce((s, f) => s + f.total, 0))}
                                        centroSubtitulo="listas"
                                        ariaLabel="Listas por situação"
                                        onselect={(f) => abrirDetalheGrafico(f.rotulo, { Situação: f.rotulo, Total: f.total })}
                                    />
                                </div>
                            </section>

                            <section class="sys-card gs-grafico" aria-label="Volume mensal de listas de presença">
                                <div class="sys-card-body">
                                    <h3 class="gs-grafico-titulo">Volume mensal</h3>
                                    <BarChart
                                        barras={volumeListas.map((mes) => ({
                                            id: mes.rotulo,
                                            rotulo: mes.rotulo,
                                            valor: mes.total,
                                            detalhe: { Mês: mes.rotulo, Listas: mes.total },
                                        }))}
                                        ariaLabel="Volume mensal de listas"
                                        onselect={(b) => abrirDetalheGrafico(`Volume · ${b.rotulo}`, b.detalhe)}
                                    />
                                    <p class="sys-muted gs-grafico-nota">Últimos seis meses. Clique para detalhe.</p>
                                </div>
                            </section>

                            <section class="sys-card gs-grafico" aria-label="Progresso médio do fluxo por tipo">
                                <div class="sys-card-body">
                                    <h3 class="gs-grafico-titulo">Progresso médio do fluxo</h3>
                                    <BarChart
                                        barras={progressoPorTipoLista.map((item) => ({
                                            id: item.rotulo,
                                            rotulo: item.rotulo,
                                            valor: item.valor,
                                            max: 100,
                                            detalhe: { Tipo: item.rotulo, Progresso: `${item.valor}%` },
                                        }))}
                                        ariaLabel="Progresso médio do fluxo"
                                        sufixo="%"
                                        onselect={(b) => abrirDetalheGrafico(b.rotulo, b.detalhe)}
                                    />
                                    <p class="sys-muted gs-grafico-nota">Etapas concluídas em média, por tipo.</p>
                                </div>
                            </section>
                        </div>
                    {/if}

                    {#if modo === 'programacao'}
                        <section class="gs-kpis" aria-label="Indicadores das programações">
                            <article class="sys-card">
                                <div class="sys-card-body">
                                    <p class="gs-kpi-rotulo">Programações</p>
                                    <p class="gs-kpi-valor">{kpisProgramacao.programacoes}</p>
                                    <p class="sys-muted gs-kpi-nota">Na seleção filtrada</p>
                                </div>
                            </article>
                            <article class="sys-card">
                                <div class="sys-card-body">
                                    <p class="gs-kpi-rotulo">Agendas</p>
                                    <p class="gs-kpi-valor">{kpisProgramacao.agendas}</p>
                                    <p class="sys-muted gs-kpi-nota">Distintas na seleção</p>
                                </div>
                            </article>
                            <article class="sys-card">
                                <div class="sys-card-body">
                                    <p class="gs-kpi-rotulo">Modelos de horário</p>
                                    <p class="gs-kpi-valor">{kpisProgramacao.modelos}</p>
                                    <p class="sys-muted gs-kpi-nota">Base das programações</p>
                                </div>
                            </article>
                            <article class="sys-card">
                                <div class="sys-card-body">
                                    <p class="gs-kpi-rotulo">Dias programados</p>
                                    <p class="gs-kpi-valor">{kpisProgramacao.dias}</p>
                                    <p class="sys-muted gs-kpi-nota">Somados nas programações</p>
                                </div>
                            </article>
                            <article class="sys-card">
                                <div class="sys-card-body">
                                    <p class="gs-kpi-rotulo">Eventos</p>
                                    <p class="gs-kpi-valor">{kpisProgramacao.eventos}</p>
                                    <p class="sys-muted gs-kpi-nota">Soma em todos os dias</p>
                                </div>
                            </article>
                        </section>

                        <div class="gs-graficos">
                            <section class="sys-card gs-grafico" aria-label="Programações por tipo de agenda">
                                <div class="sys-card-body">
                                    <h3 class="gs-grafico-titulo">Por tipo de agenda</h3>
                                    <PieChart
                                        fatias={fatiasTipoProgramacao}
                                        centroTitulo={String(fatiasTipoProgramacao.reduce((s, f) => s + f.total, 0))}
                                        centroSubtitulo="programações"
                                        ariaLabel="Programações por tipo de agenda"
                                        onselect={(f) => abrirDetalheGrafico(f.rotulo, { Tipo: f.rotulo, Total: f.total })}
                                    />
                                </div>
                            </section>

                            <section class="sys-card gs-grafico" aria-label="Dias programados por mês">
                                <div class="sys-card-body">
                                    <h3 class="gs-grafico-titulo">Dias programados por mês</h3>
                                    <BarChart
                                        barras={volumeProgramacao.map((mes) => ({
                                            id: mes.rotulo,
                                            rotulo: mes.rotulo,
                                            valor: mes.total,
                                            detalhe: { Mês: mes.rotulo, Dias: mes.total },
                                        }))}
                                        ariaLabel="Dias programados por mês"
                                        onselect={(b) => abrirDetalheGrafico(`Dias · ${b.rotulo}`, b.detalhe)}
                                    />
                                    <p class="sys-muted gs-grafico-nota">Últimos seis meses. Clique para detalhe.</p>
                                </div>
                            </section>

                            <section class="sys-card gs-grafico" aria-label="Eventos por dia da semana">
                                <div class="sys-card-body">
                                    <h3 class="gs-grafico-titulo">Eventos por dia da semana</h3>
                                    <BarChart
                                        barras={eventosPorDiaSemana.map((dia) => ({
                                            id: dia.rotulo,
                                            rotulo: dia.rotulo,
                                            valor: dia.total,
                                            detalhe: { Dia: dia.rotulo, Eventos: dia.total },
                                        }))}
                                        ariaLabel="Eventos por dia da semana"
                                        onselect={(b) => abrirDetalheGrafico(b.rotulo, b.detalhe)}
                                    />
                                </div>
                            </section>

                            <section class="sys-card gs-grafico" aria-label="Unidades curriculares mais programadas">
                                <div class="sys-card-body">
                                    <h3 class="gs-grafico-titulo">Unidades mais programadas</h3>
                                    <BarChart
                                        barras={unidadesMaisProgramadas.map((u) => ({
                                            id: u.rotulo,
                                            rotulo: u.rotulo,
                                            valor: u.total,
                                            detalhe: { Unidade: u.rotulo, Programações: u.total },
                                        }))}
                                        ariaLabel="Unidades mais programadas"
                                        onselect={(b) => abrirDetalheGrafico(b.rotulo, b.detalhe)}
                                    />
                                </div>
                            </section>
                        </div>
                    {/if}

                    {#if modo === 'curso'}
                        <section class="gs-kpis" aria-label="Indicadores dos cursos acadêmicos">
                            <article class="sys-card">
                                <div class="sys-card-body">
                                    <p class="gs-kpi-rotulo">Cursos acadêmicos</p>
                                    <p class="gs-kpi-valor">{kpisCurso.cursos}</p>
                                    <p class="sys-muted gs-kpi-nota">Na seleção filtrada</p>
                                </div>
                            </article>
                            <article class="sys-card">
                                <div class="sys-card-body">
                                    <p class="gs-kpi-rotulo">Com vínculo completo</p>
                                    <p class="gs-kpi-valor">{kpisCurso.comVinculo}</p>
                                    <p class="sys-muted gs-kpi-nota">PPC, currículo, perfil e vínculos</p>
                                </div>
                            </article>
                            <article class="sys-card">
                                <div class="sys-card-body">
                                    <p class="gs-kpi-rotulo">Projetos pedagógicos</p>
                                    <p class="gs-kpi-valor">{kpisCurso.projetos}</p>
                                    <p class="sys-muted gs-kpi-nota">Distintos na seleção</p>
                                </div>
                            </article>
                            <article class="sys-card">
                                <div class="sys-card-body">
                                    <p class="gs-kpi-rotulo">Currículos vinculados</p>
                                    <p class="gs-kpi-valor">{kpisCurso.curriculos}</p>
                                    <p class="sys-muted gs-kpi-nota">Um por vínculo do curso</p>
                                </div>
                            </article>
                            <article class="sys-card">
                                <div class="sys-card-body">
                                    <p class="gs-kpi-rotulo">Unidades no total</p>
                                    <p class="gs-kpi-valor">{kpisCurso.unidades}</p>
                                    <p class="sys-muted gs-kpi-nota">{kpisCurso.carga} h somadas</p>
                                </div>
                            </article>
                        </section>

                        <div class="gs-graficos">
                            <section class="sys-card gs-grafico" aria-label="Cursos por tipo">
                                <div class="sys-card-body">
                                    <h3 class="gs-grafico-titulo">Cursos por tipo</h3>
                                    <PieChart
                                        fatias={fatiasTipoCurso}
                                        centroTitulo={String(fatiasTipoCurso.reduce((s, f) => s + f.total, 0))}
                                        centroSubtitulo="cursos"
                                        ariaLabel="Cursos por tipo"
                                        onselect={(f) => abrirDetalheGrafico(f.rotulo, { Tipo: f.rotulo, Total: f.total })}
                                    />
                                </div>
                            </section>

                            <section class="sys-card gs-grafico" aria-label="Cobertura do vínculo do curso">
                                <div class="sys-card-body">
                                    <h3 class="gs-grafico-titulo">Cobertura de vínculo</h3>
                                    <PieChart
                                        fatias={fatiasVinculoCurso}
                                        centroTitulo={String(fatiasVinculoCurso.reduce((s, f) => s + f.total, 0))}
                                        centroSubtitulo="cursos"
                                        ariaLabel="Cobertura de vínculo"
                                        onselect={(f) => abrirDetalheGrafico(f.rotulo, { Vínculo: f.rotulo, Total: f.total })}
                                    />
                                </div>
                            </section>

                            <section class="sys-card gs-grafico" aria-label="Carga horária total por curso">
                                <div class="sys-card-body">
                                    <h3 class="gs-grafico-titulo">Carga horária por curso</h3>
                                    <BarChart
                                        barras={cargaPorCurso.map((c) => ({
                                            id: c.rotulo,
                                            rotulo: c.rotulo,
                                            valor: c.total,
                                            detalhe: { Curso: c.rotulo, 'Carga (h)': c.total },
                                        }))}
                                        ariaLabel="Carga horária por curso"
                                        sufixo=" h"
                                        onselect={(b) => abrirDetalheGrafico(b.rotulo, b.detalhe)}
                                    />
                                </div>
                            </section>
                        </div>
                    {/if}

                    {#if modo === 'enquete'}
                        {#if filtradasEnquetes.length}
                            <div class="gs-acoes gs-acoes-impressao">
                                <button type="button" class="sys-btn sys-btn-outline sys-btn-sm"
                                    onclick={alternarTodasEnquetes}>
                                    {todasEnquetesMarcadas
                                        ? 'Limpar seleção'
                                        : `Selecionar todas (${enquetesMarcaTodas.length})`}
                                </button>
                                <button type="button" class="sys-btn sys-btn-outline sys-btn-sm"
                                    onclick={exportarEnquetesCsv}>
                                    Exportar CSV ({enquetesDaExportacao.length})
                                </button>
                            </div>
                            <p class="sys-muted gs-enquetes-nota">
                                O CSV sai com uma coluna por pergunta e uma linha por resposta. A seleção
                                aceita apenas enquetes do mesmo modelo; sem seleção, exporta a lista filtrada.
                            </p>
                        {/if}
                        {#if !filtradasEnquetes.length}
                            <p class="sys-vazio">{textoVazioEnquetes}</p>
                        {:else}
                            <div class="gs-relatorio-tabela">
                                <table class="sys-table">
                                    <thead>
                                        <tr>
                                            <th scope="col"><span class="gs-oculto">Selecionar</span></th>
                                            <th scope="col">Enquete</th>
                                            <th scope="col">Período</th>
                                            <th scope="col">Respostas</th>
                                            <th scope="col" class="gs-numero">Enviados</th>
                                            <th scope="col" class="gs-numero">Respondidos</th>
                                            <th scope="col" class="gs-numero">Pendentes</th>
                                            <th scope="col" class="gs-numero">Taxa</th>
                                            <th scope="col">Progresso do fluxo</th>
                                            <th scope="col">Tempo na etapa</th>
                                            <th scope="col">Situação</th>
                                            <th scope="col"><span class="gs-oculto">Ações</span></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {#each filtradasEnquetes as enquete (enquete.id)}
                                            <tr class:gs-linha-ativa={enqueteAbertaId === enquete.id}>
                                                <td>
                                                    <input type="checkbox" class="sys-checkbox"
                                                        aria-label={`Selecionar ${enquete.name}`}
                                                        checked={enquetesSelecionadas.includes(enquete.id)}
                                                        disabled={modeloDaSelecao > 0
                                                            && enquete.modeloid !== modeloDaSelecao
                                                            && !enquetesSelecionadas.includes(enquete.id)}
                                                        onchange={() => alternarEnquete(enquete.id)} />
                                                </td>
                                                <td>
                                                    <strong>{enquete.name}</strong>
                                                    <div class="gs-relatorio-meta">
                                                        <span>{enquete.code}</span>
                                                        <span>{enquete.tipo}</span>
                                                        <span>{enquete.modelo}</span>
                                                        {#if enquete.anonima}<span>Anônima</span>{/if}
                                                    </div>
                                                </td>
                                                <td>
                                                    {#if enquete.datainicio || enquete.datafim}
                                                        {dataCurta(enquete.datainicio)} a {dataCurta(enquete.datafim)}
                                                    {:else}
                                                        <span class="sys-muted">Sem janela</span>
                                                    {/if}
                                                    <div class="gs-relatorio-meta">
                                                        <span>Criada em {dataCurta(enquete.timecreated)}</span>
                                                    </div>
                                                </td>
                                                <td>
                                                    <div class="gs-progresso">
                                                        <div class="gs-progresso-topo">
                                                            <span>{enquete.respondidos} de {enquete.enviados}</span>
                                                            <span class={classeTaxa(enquete.taxa)}>{enquete.taxa}%</span>
                                                        </div>
                                                        <span class="gs-barra-trilho" aria-hidden="true">
                                                            <span class="gs-barra-preenchida {classeTaxa(enquete.taxa)}"
                                                                style:width={`${Math.min(100, enquete.taxa)}%`}></span>
                                                        </span>
                                                    </div>
                                                </td>
                                                <td class="gs-numero">{enquete.enviados}</td>
                                                <td class="gs-numero">{enquete.respondidos}</td>
                                                <td class="gs-numero">{enquete.pendentes}</td>
                                                <td class="gs-numero">
                                                    <span class={classeTaxa(enquete.taxa)}>{enquete.taxa}%</span>
                                                </td>
                                                <td>
                                                    <div class="gs-progresso">
                                                        <div class="gs-progresso-topo">
                                                            <span>{nomeEtapa(enquete.etapaatual)}</span>
                                                            <span>{percentualConcluido(enquete)}%</span>
                                                        </div>
                                                        <span class="gs-barra-trilho" aria-hidden="true">
                                                            <span class="gs-barra-preenchida"
                                                                style:width={`${percentualConcluido(enquete)}%`}></span>
                                                        </span>
                                                        <span class="gs-relatorio-meta">
                                                            {enquete.etapasconcluidas} de {enquete.etapastotal} etapas concluídas
                                                            {#if enquete.etapaatual}
                                                                · com {enquete.etapaatual.usuario
                                                                    || `Usuário #${enquete.etapaatual.userid}`}
                                                            {/if}
                                                        </span>
                                                    </div>
                                                </td>
                                                <td>
                                                    {#if enquete.arquivada || enquete.etapaatual === null}
                                                        <span class="sys-muted">{SEM_DATA}</span>
                                                    {:else}
                                                        {rotuloDias(diasEntre(enquete.etapaemt,
                                                            Math.floor(Date.now() / 1000)))}
                                                    {/if}
                                                </td>
                                                <td>
                                                    <span class={enquete.arquivada
                                                        ? 'sys-badge sys-badge-success'
                                                        : 'sys-badge sys-badge-info'}>
                                                        {enquete.arquivada ? 'Arquivada' : 'Em andamento'}
                                                    </span>
                                                </td>
                                                <td>
                                                    <!-- Detalhes é leitura: aparece para todo mundo que vê o relatório. -->
                                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                                        aria-haspopup="dialog"
                                                        onclick={(evento) => abrirResultados(enquete.id, evento)}>
                                                        Detalhes<span class="gs-oculto"> {enquete.name}</span>
                                                    </button>
                                                </td>
                                            </tr>
                                        {/each}
                                    </tbody>
                                </table>
                            </div>
                        {/if}
                    {:else if modo === 'informe'}
                        {#if filtradasInformes.length}
                            <div class="gs-acoes gs-acoes-impressao">
                                <button type="button" class="sys-btn sys-btn-outline sys-btn-sm"
                                    onclick={exportarInformesCsv}>
                                    Exportar CSV ({filtradasInformes.length})
                                </button>
                            </div>
                        {/if}
                        {#if !filtradasInformes.length}
                            <p class="sys-vazio">{textoVazioInformes}</p>
                        {:else}
                            <div class="gs-relatorio-tabela">
                                <table class="sys-table">
                                    <thead>
                                        <tr>
                                            <th scope="col">Informe</th>
                                            <th scope="col">Recebido em</th>
                                            <th scope="col">Progresso do fluxo</th>
                                            <th scope="col" class="gs-numero">Check-list</th>
                                            <th scope="col">Tempo na etapa</th>
                                            <th scope="col">Situação</th>
                                            <th scope="col" class="gs-numero">Pareceres</th>
                                            <th scope="col" class="gs-numero">Anexo</th>
                                            <th scope="col"><span class="gs-oculto">Ações</span></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {#each filtradasInformes as informe (informe.id)}
                                            <tr class:gs-linha-ativa={informeAbertoId === informe.id}>
                                                <td>
                                                    <strong>{informe.name}</strong>
                                                    <div class="gs-relatorio-meta">
                                                        <span>{informe.code}</span>
                                                        <span>{informe.tipo}</span>
                                                    </div>
                                                    {#if informe.description}
                                                        <p class="gs-relatorio-meta">{informe.description}</p>
                                                    {/if}
                                                </td>
                                                <td>{data(informe.timecreated)}</td>
                                                <td>
                                                    <div class="gs-progresso">
                                                        <div class="gs-progresso-topo">
                                                            <span>{nomeEtapa(informe.etapaatual)}</span>
                                                            <span>{percentualConcluido(informe)}%</span>
                                                        </div>
                                                        <span class="gs-barra-trilho" aria-hidden="true">
                                                            <span class="gs-barra-preenchida"
                                                                style:width={`${percentualConcluido(informe)}%`}></span>
                                                        </span>
                                                        <span class="gs-relatorio-meta">
                                                            {informe.etapasconcluidas} de {informe.etapastotal} etapas concluídas
                                                            {#if informe.etapaatual}
                                                                · com {informe.etapaatual.usuario || `Usuário #${informe.etapaatual.userid}`}
                                                            {/if}
                                                        </span>
                                                    </div>
                                                </td>
                                                <td class="gs-numero">
                                                    {#if (informe.checklist ?? []).length > 0}
                                                        {(informe.checklist ?? []).filter((item) => item.cumprido).length} de {(informe.checklist ?? []).length}
                                                    {:else}
                                                        <span class="sys-muted">{SEM_DATA}</span>
                                                    {/if}
                                                </td>
                                                <td>
                                                    {#if informe.arquivada || informe.etapaatual === null}
                                                        <span class="sys-muted">{SEM_DATA}</span>
                                                    {:else}
                                                        {rotuloDias(diasEntre(informe.etapaemt, Math.floor(Date.now() / 1000)))}
                                                    {/if}
                                                </td>
                                                <td>
                                                    <span class={informe.arquivada
                                                        ? 'sys-badge sys-badge-success'
                                                        : 'sys-badge sys-badge-info'}>
                                                        {informe.arquivada ? 'Arquivado' : 'Em andamento'}
                                                    </span>
                                                </td>
                                                <td class="gs-numero">{(informe.pareceres ?? []).length}</td>
                                                <td class="gs-numero">
                                                    {#if informe.arquivo}
                                                        <span class="gs-anexo-selo" title={informe.arquivo.nome}>
                                                            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                                                                <path d="m21.44 11.05-9.19 9.19a6 6 0 0 1-8.49-8.49l8.57-8.57A4 4 0 1 1 18 8.84l-8.59 8.57a2 2 0 0 1-2.83-2.83l8.49-8.48" />
                                                            </svg>
                                                            <span class="gs-oculto">Com anexo</span>
                                                        </span>
                                                    {:else}
                                                        <span class="sys-muted">{SEM_DATA}</span>
                                                    {/if}
                                                </td>
                                                <td>
                                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                                        aria-haspopup="dialog"
                                                        onclick={(evento) => abrirInforme(informe.id, evento)}>
                                                        Detalhes<span class="gs-oculto"> {informe.name}</span>
                                                    </button>
                                                </td>
                                            </tr>
                                        {/each}
                                    </tbody>
                                </table>
                            </div>
                        {/if}
                    {:else if modo === 'lista_presenca'}
                        {#if !filtradasListas.length}
                            <p class="sys-vazio">{textoVazioListas}</p>
                        {:else}
                            <div class="gs-relatorio-tabela">
                                <table class="sys-table">
                                    <thead>
                                        <tr>
                                            <th scope="col">Lista de presença</th>
                                            <th scope="col">Criada em</th>
                                            <th scope="col" class="gs-numero">Eventos</th>
                                            <th scope="col" class="gs-numero">Estudantes</th>
                                            <th scope="col">Progresso do fluxo</th>
                                            <th scope="col">Tempo na etapa</th>
                                            <th scope="col">Situação</th>
                                            <th scope="col"><span class="gs-oculto">Ações</span></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {#each filtradasListas as lista (lista.id)}
                                            <tr class:gs-linha-ativa={registroAbertoId === lista.id}>
                                                <td>
                                                    <strong>{lista.name}</strong>
                                                    <div class="gs-relatorio-meta">
                                                        <!-- A lista de presença tem o código como título: não repetir. -->
                                                        {#if lista.name !== lista.code}
                                                            <span>{lista.code}</span>
                                                        {/if}
                                                        <span>{lista.tipo}</span>
                                                    </div>
                                                    {#if lista.description}
                                                        <p class="gs-relatorio-meta">{lista.description}</p>
                                                    {/if}
                                                </td>
                                                <td>{data(lista.timecreated)}</td>
                                                <td class="gs-numero">{lista.eventos}</td>
                                                <td class="gs-numero">{lista.estudantes}</td>
                                                <td>
                                                    <div class="gs-progresso">
                                                        <div class="gs-progresso-topo">
                                                            <span>{nomeEtapa(lista.etapaatual)}</span>
                                                            <span>{percentualConcluido(lista)}%</span>
                                                        </div>
                                                        <span class="gs-barra-trilho" aria-hidden="true">
                                                            <span class="gs-barra-preenchida"
                                                                style:width={`${percentualConcluido(lista)}%`}></span>
                                                        </span>
                                                        <span class="gs-relatorio-meta">
                                                            {lista.etapasconcluidas} de {lista.etapastotal} etapas concluídas
                                                            {#if lista.etapaatual}
                                                                · com {lista.etapaatual.usuario
                                                                    || `Usuário #${lista.etapaatual.userid}`}
                                                            {/if}
                                                        </span>
                                                    </div>
                                                </td>
                                                <td>
                                                    {#if lista.arquivada || lista.etapaatual === null}
                                                        <span class="sys-muted">{SEM_DATA}</span>
                                                    {:else}
                                                        {rotuloDias(diasEntre(lista.etapaemt,
                                                            Math.floor(Date.now() / 1000)))}
                                                    {/if}
                                                </td>
                                                <td>
                                                    <span class={lista.arquivada
                                                        ? 'sys-badge sys-badge-success'
                                                        : 'sys-badge sys-badge-info'}>
                                                        {lista.arquivada ? 'Arquivada' : 'Em andamento'}
                                                    </span>
                                                </td>
                                                <td>
                                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                                        aria-haspopup="dialog"
                                                        onclick={(evento) => abrirRegistro(lista.id, evento)}>
                                                        Detalhes<span class="gs-oculto"> {lista.name}</span>
                                                    </button>
                                                </td>
                                            </tr>
                                        {/each}
                                    </tbody>
                                </table>
                            </div>
                        {/if}
                    {:else if modo === 'programacao'}
                        {#if filtradasProgramacoes.length}
                            <div class="gs-acoes gs-acoes-impressao">
                                <button type="button" class="sys-btn sys-btn-outline sys-btn-sm"
                                    onclick={exportarProgramacoesCsv}>
                                    Exportar CSV ({filtradasProgramacoes.length})
                                </button>
                            </div>
                        {/if}
                        {#if !filtradasProgramacoes.length}
                            <p class="sys-vazio">{textoVazioProgramacao}</p>
                        {:else}
                            <div class="gs-relatorio-tabela">
                                <table class="sys-table">
                                    <thead>
                                        <tr>
                                            <th scope="col">Programação</th>
                                            <th scope="col">Modelo de horário</th>
                                            <th scope="col" class="gs-numero">Dias</th>
                                            <th scope="col" class="gs-numero">Eventos</th>
                                            <th scope="col" class="gs-numero">Unidades</th>
                                            <th scope="col">Período coberto</th>
                                            <th scope="col">Criada em</th>
                                            <th scope="col"><span class="gs-oculto">Ações</span></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {#each filtradasProgramacoes as programacao (programacao.id)}
                                            <tr class:gs-linha-ativa={programacaoAbertaId === programacao.id}>
                                                <td>
                                                    <strong>{programacao.agendanome}</strong>
                                                    <div class="gs-relatorio-meta">
                                                        <span>{programacao.agendacode}</span>
                                                        <span>{programacao.tiponome || 'Sem tipo'}</span>
                                                    </div>
                                                </td>
                                                <td>
                                                    {programacao.modelonome}
                                                    <div class="gs-relatorio-meta">{programacao.modelocode}</div>
                                                </td>
                                                <td class="gs-numero">{programacao.totaldias}</td>
                                                <td class="gs-numero">{programacao.totaleventos}</td>
                                                <td class="gs-numero">{programacao.totalunidades}</td>
                                                <td>
                                                    {#if programacao.primeirodia && programacao.ultimodia}
                                                        {dataCurta(programacao.primeirodia)} a
                                                        {dataCurta(programacao.ultimodia)}
                                                    {:else}
                                                        <span class="sys-muted">{SEM_DATA}</span>
                                                    {/if}
                                                </td>
                                                <td>{data(programacao.timecreated)}</td>
                                                <td>
                                                    {#if config.podeGerir === true}
                                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                                        aria-haspopup="dialog"
                                                        onclick={(evento) => abrirProgramacao(programacao.id, evento)}>
                                                        Detalhes<span class="gs-oculto"> {programacao.agendanome}</span>
                                                    </button>
                                                    {/if}
                                                </td>
                                            </tr>
                                        {/each}
                                    </tbody>
                                </table>
                            </div>
                        {/if}
                    {:else if modo === 'curso'}
                        {#if filtradasCursos.length}
                            <div class="gs-acoes gs-acoes-impressao">
                                <button type="button" class="sys-btn sys-btn-outline sys-btn-sm"
                                    onclick={exportarCursosCsv}>
                                    Exportar CSV ({filtradasCursos.length})
                                </button>
                            </div>
                        {/if}
                        {#if !filtradasCursos.length}
                            <p class="sys-vazio">{textoVazioCurso}</p>
                        {:else}
                            <div class="gs-relatorio-tabela">
                                <table class="sys-table">
                                    <thead>
                                        <tr>
                                            <th scope="col">Curso acadêmico</th>
                                            <th scope="col">Projeto pedagógico</th>
                                            <th scope="col">Currículo</th>
                                            <th scope="col" class="gs-numero">Unidades</th>
                                            <th scope="col" class="gs-numero">Carga</th>
                                            <th scope="col">Turmas e especialidades</th>
                                            <th scope="col">Vínculo</th>
                                            <th scope="col"><span class="gs-oculto">Ações</span></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {#each filtradasCursos as curso (curso.id)}
                                            <tr class:gs-linha-ativa={cursoAbertoId === curso.id}>
                                                <td>
                                                    <strong>{curso.name}</strong>
                                                    <div class="gs-relatorio-meta">
                                                        <span>{curso.code}</span>
                                                        <span>{curso.tiponome || 'Sem tipo'}</span>
                                                        {#if curso.totalvinculos > 1}
                                                            <span>{curso.totalvinculos} vínculos</span>
                                                        {/if}
                                                    </div>
                                                </td>
                                                <td>
                                                    {#if curso.projetonome}
                                                        {curso.projetonome}
                                                    {:else}
                                                        <span class="sys-muted">—</span>
                                                    {/if}
                                                </td>
                                                <td>
                                                    {#if curso.curriculonome}
                                                        {curso.curriculonome}
                                                        {#if curso.curriculodatainicio}
                                                            <div class="gs-relatorio-meta">
                                                                Início em {dataCurta(curso.curriculodatainicio)}
                                                            </div>
                                                        {/if}
                                                    {:else}
                                                        <span class="sys-muted">—</span>
                                                    {/if}
                                                </td>
                                                <td class="gs-numero">{curso.totalunidades}</td>
                                                <td class="gs-numero">{curso.cargahorariatotal} h</td>
                                                <td>
                                                    <div class="gs-curso-vinculos">
                                                        <span class="sys-badge sys-badge-ghost">
                                                            {curso.turmas.length} turma(s)
                                                        </span>
                                                        <span class="sys-badge sys-badge-ghost">
                                                            {curso.especialidades.length} esp.
                                                        </span>
                                                    </div>
                                                </td>
                                                <td>
                                                    <span class={classeVinculo(curso.situacaovinculo)}>
                                                        {rotuloVinculo(curso.situacaovinculo)}
                                                    </span>
                                                </td>
                                                <td>
                                                    {#if config.podeGerir === true}
                                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                                        aria-haspopup="dialog"
                                                        onclick={(evento) => abrirCurso(curso.id, evento)}>
                                                        Detalhes<span class="gs-oculto"> {curso.name}</span>
                                                    </button>
                                                    {/if}
                                                </td>
                                            </tr>
                                        {/each}
                                    </tbody>
                                </table>
                            </div>
                        {/if}
                    {:else}
                        {#if filtradasPublicacoes.length}
                            <div class="gs-acoes gs-acoes-impressao">
                                <button type="button" class="sys-btn sys-btn-outline sys-btn-sm"
                                    onclick={exportarPublicacoesCsv}>
                                    Exportar CSV ({filtradasPublicacoes.length})
                                </button>
                            </div>
                        {/if}
                        {#if !filtradasPublicacoes.length}
                            <p class="sys-vazio">{textoVazioPublicacoes}</p>
                        {:else}
                            <div class="gs-relatorio-tabela">
                                <table class="sys-table">
                                    <thead>
                                        <tr>
                                            <th scope="col">Publicação</th>
                                            <th scope="col">Criada em</th>
                                            <th scope="col">Progresso do fluxo</th>
                                            <th scope="col" class="gs-numero">Check-list</th>
                                            <th scope="col">Tempo na etapa</th>
                                            <th scope="col">Situação</th>
                                            <th scope="col" class="gs-numero">Pareceres</th>
                                            <th scope="col"><span class="gs-oculto">Ações</span></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {#each filtradasPublicacoes as publicacao (publicacao.id)}
                                            <tr class:gs-linha-ativa={registroAbertoId === publicacao.id}>
                                                <td>
                                                    <strong>{publicacao.tipo || publicacao.name}</strong>
                                                    <div class="gs-relatorio-meta">
                                                        <span>{publicacao.code}</span>
                                                        <span>{publicacao.name}</span>
                                                    </div>
                                                    {#if textoSemTags(publicacao.texto)}
                                                        <p class="gs-relatorio-meta gs-texto-corte">
                                                            {textoSemTags(publicacao.texto)}
                                                        </p>
                                                    {/if}
                                                </td>
                                                <td>{data(publicacao.timecreated)}</td>
                                                <td>
                                                    <div class="gs-progresso">
                                                        <div class="gs-progresso-topo">
                                                            <span>{nomeEtapa(publicacao.etapaatual)}</span>
                                                            <span>{percentualConcluido(publicacao)}%</span>
                                                        </div>
                                                        <span class="gs-barra-trilho" aria-hidden="true">
                                                            <span class="gs-barra-preenchida"
                                                                style:width={`${percentualConcluido(publicacao)}%`}></span>
                                                        </span>
                                                        <span class="gs-relatorio-meta">
                                                            {publicacao.etapasconcluidas} de {publicacao.etapastotal} etapas concluídas
                                                            {#if publicacao.etapaatual}
                                                                · com {publicacao.etapaatual.usuario
                                                                    || `Usuário #${publicacao.etapaatual.userid}`}
                                                            {/if}
                                                        </span>
                                                    </div>
                                                </td>
                                                <td class="gs-numero">
                                                    {#if (publicacao.checklist ?? []).length > 0}
                                                        {(publicacao.checklist ?? []).filter((item) => item.cumprido).length} de {(publicacao.checklist ?? []).length}
                                                    {:else}
                                                        <span class="sys-muted">{SEM_DATA}</span>
                                                    {/if}
                                                </td>
                                                <td>
                                                    {#if publicacao.arquivada || publicacao.etapaatual === null}
                                                        <span class="sys-muted">{SEM_DATA}</span>
                                                    {:else}
                                                        {rotuloDias(diasEntre(publicacao.etapaemt,
                                                            Math.floor(Date.now() / 1000)))}
                                                    {/if}
                                                </td>
                                                <td>
                                                    <span class={publicacao.arquivada
                                                        ? 'sys-badge sys-badge-success'
                                                        : 'sys-badge sys-badge-info'}>
                                                        {publicacao.arquivada ? 'Arquivada' : 'Em andamento'}
                                                    </span>
                                                </td>
                                                <td class="gs-numero">{(publicacao.pareceres ?? []).length}</td>
                                                <td>
                                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                                        aria-haspopup="dialog"
                                                        onclick={(evento) => abrirRegistro(publicacao.id, evento)}>
                                                        Detalhes<span class="gs-oculto"> {publicacao.name}</span>
                                                    </button>
                                                </td>
                                            </tr>
                                        {/each}
                                    </tbody>
                                </table>
                            </div>
                        {/if}
                    {/if}
                {:else}
                    {#if erro}
                        <div class="sys-alert sys-alert-error" role="alert">{erro}</div>
                    {/if}

                    {#if !respostas.length}
                        <p class="sys-vazio">{textoVazio}</p>
                    {:else}
                        <div class="gs-relatorio-tabela">
                            <table class="sys-table">
                                <thead>
                                    <tr>
                                        <th scope="col">Enquete</th>
                                        <th scope="col">Respondente</th>
                                        <th scope="col">Data</th>
                                        <th scope="col" class="gs-numero">Perguntas</th>
                                        <th scope="col"><span class="gs-oculto">Ações</span></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {#each respostas as resposta (resposta.id)}
                                        <tr>
                                            <td>
                                                <strong>{resposta.enquete.name}</strong>
                                                <div class="gs-relatorio-meta">
                                                    <span>{resposta.enquete.code}</span>
                                                    <span>{resposta.tipo}</span>
                                                    <span>{resposta.modelo}</span>
                                                </div>
                                            </td>
                                            <td>
                                                {#if resposta.anonima}
                                                    <span class="sys-muted">Anônima</span>
                                                {:else}
                                                    {resposta.usuario}
                                                {/if}
                                            </td>
                                            <td>{data(resposta.timecreated)}</td>
                                            <td class="gs-numero">{resposta.itens.length}</td>
                                            <td>
                                                <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                                    onclick={(evento) => abrirDetalhe(resposta.id, evento)}>
                                                    Detalhes<span class="gs-oculto"> resposta de {resposta.anonima
                                                        ? 'enquete anônima' : resposta.usuario}</span>
                                                </button>
                                            </td>
                                        </tr>
                                    {/each}
                                </tbody>
                            </table>
                        </div>
                    {/if}
                {/if}
            </div>
        </div>
            {/if}
        </div>
    </section>
{/if}

{#if detalhe || enqueteAbertaId !== null || informeAbertoId !== null || registroAbertoId !== null
    || programacaoAbertaId !== null || cursoAbertoId !== null}
        <div class="sys-drawer-direita" role="dialog"
                aria-labelledby={detalhe ? 'gs-relatorio-resposta-titulo' : 'gs-relatorio-detalhe-titulo'}
                tabindex="-1" bind:this={painelDetalhe}>
                <div class="sys-drawer-cabecalho">
                    <div class="sys-faixa-escura">
                        {#if detalhe}
                            <h2 id="gs-relatorio-resposta-titulo">{detalhe.enquete.name}</h2>
                            <p class="sys-muted">
                                {detalhe.anonima ? 'Anônima' : detalhe.usuario} · {data(detalhe.timecreated)}
                            </p>
                        {:else if programacaoAbertaId !== null}
                            <h2 id="gs-relatorio-detalhe-titulo">{programacaoDetalhe?.agenda.name ?? 'Programação'}</h2>
                            <p class="sys-muted">
                                {#if programacaoDetalhe}
                                    {programacaoDetalhe.agenda.code} · {programacaoDetalhe.agenda.tipo}
                                    · {programacaoDetalhe.modelo.name}
                                {:else}
                                    Detalhes da programação.
                                {/if}
                            </p>
                        {:else if cursoAbertoId !== null}
                            <h2 id="gs-relatorio-detalhe-titulo">{cursoDetalhe?.name ?? 'Curso acadêmico'}</h2>
                            <p class="sys-muted">
                                {#if cursoDetalhe}
                                    {cursoDetalhe.code}
                                    {#if cursoDetalhe.tiponome}· {cursoDetalhe.tiponome}{/if}
                                    {#if cursoDetalhe.curriculo}· {cursoDetalhe.curriculo.name}{/if}
                                {:else}
                                    Detalhes do curso acadêmico.
                                {/if}
                            </p>
                        {:else if registroAbertoId !== null}
                            <h2 id="gs-relatorio-detalhe-titulo">{registro?.enquete.name ?? 'Registro'}</h2>
                            <p class="sys-muted">
                                {#if registro}
                                    {linhaSecundaria(registro.enquete.name, registro.enquete.code,
                                        registro.enquete.modalidade === 'lista_presenca'
                                            ? 'Lista de presença'
                                            : 'Publicação')}
                                    {#if registro.enquete.arquivada}· Arquivada{/if}
                                {:else}
                                    Detalhes do registro.
                                {/if}
                            </p>
                        {:else if informeAbertoId !== null}
                            <h2 id="gs-relatorio-detalhe-titulo">{relatorioInforme?.name ?? 'Relatório do informe'}</h2>
                            <p class="sys-muted">
                                {#if relatorioInforme}
                                    {relatorioInforme.code} · {relatorioInforme.tipo}
                                    {#if relatorioInforme.arquivado}· Arquivado{/if}
                                {:else}
                                    Detalhes do informe.
                                {/if}
                            </p>
                        {:else}
                            <h2 id="gs-relatorio-detalhe-titulo">{relatorio?.enquete.name ?? enqueteSelecionada?.name ?? 'Resultados'}</h2>
                            <p class="sys-muted">
                                {#if relatorio}
                                    {relatorio.enquete.code} · {relatorio.enquete.tipo} · {relatorio.enquete.modelo}
                                    {#if relatorio.enquete.anonima}· Anônima{/if}
                                    {#if relatorio.enquete.arquivada}· Arquivada{/if}
                                {:else}
                                    Resultados consolidados da enquete.
                                {/if}
                            </p>
                        {/if}
                    </div>
                    <button type="button" class="sys-btn sys-btn-ghost sys-btn-sm" onclick={fecharDetalhe}>
                        Fechar
                    </button>
                </div>

                <div class="sys-drawer-corpo gs-relatorio">
                    {#if detalhe}
                        <ol class="gs-detalhe-itens">
                            {#each detalhe.itens as item (item.ordem)}
                                <li>
                                    <p class="gs-detalhe-pergunta">{item.ordem}. {item.enunciado}</p>
                                    <p class="gs-detalhe-resposta">
                                        {item.resposta || SEM_DATA}
                                        {#if item.tipo === 'likert5' && item.peso}
                                            <span class="sys-muted">(peso {item.peso})</span>
                                        {/if}
                                    </p>
                                </li>
                            {/each}
                        </ol>
                    {:else if programacaoAbertaId !== null}
                        <section class="gs-resultados gs-relatorio-impressao" aria-live="polite">
                            {#if carregandoProgramacao}
                                <p class="sys-muted" role="status" aria-busy="true">Carregando programação…</p>
                            {:else if erroProgramacao}
                                <div class="sys-alert sys-alert-error" role="alert">{erroProgramacao}</div>
                            {:else if programacaoDetalhe}
                                <div class="gs-acoes gs-acoes-impressao">
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-sm"
                                        onclick={exportarProgramacaoDetalheCsv}>
                                        Exportar CSV
                                    </button>
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-sm" onclick={imprimir}>
                                        Imprimir/PDF
                                    </button>
                                </div>

                                <section class="gs-kpis" aria-label="Indicadores da programação">
                                    <article class="sys-card">
                                        <div class="sys-card-body">
                                            <p class="gs-kpi-rotulo">Dias programados</p>
                                            <p class="gs-kpi-valor">{programacaoDetalhe.metricas.dias}</p>
                                            <p class="sys-muted gs-kpi-nota">No período coberto</p>
                                        </div>
                                    </article>
                                    <article class="sys-card">
                                        <div class="sys-card-body">
                                            <p class="gs-kpi-rotulo">Eventos</p>
                                            <p class="gs-kpi-valor">{programacaoDetalhe.metricas.eventos}</p>
                                            <p class="sys-muted gs-kpi-nota">Somados nos dias</p>
                                        </div>
                                    </article>
                                    <article class="sys-card">
                                        <div class="sys-card-body">
                                            <p class="gs-kpi-rotulo">Unidades</p>
                                            <p class="gs-kpi-valor">{programacaoDetalhe.metricas.unidades}</p>
                                            <p class="sys-muted gs-kpi-nota">Distintas nos eventos</p>
                                        </div>
                                    </article>
                                    <article class="sys-card">
                                        <div class="sys-card-body">
                                            <p class="gs-kpi-rotulo">Carga horária</p>
                                            <p class="gs-kpi-valor">{programacaoDetalhe.metricas.cargahoras} h</p>
                                            <p class="sys-muted gs-kpi-nota">Soma das durações</p>
                                        </div>
                                    </article>
                                    <article class="sys-card">
                                        <div class="sys-card-body">
                                            <p class="gs-kpi-rotulo">Média por dia</p>
                                            <p class="gs-kpi-valor">{programacaoDetalhe.metricas.mediaeventos}</p>
                                            <p class="sys-muted gs-kpi-nota">Eventos por dia programado</p>
                                        </div>
                                    </article>
                                </section>

                                <dl class="gs-informe-dados">
                                    <div>
                                        <dt>Agenda</dt>
                                        <dd>{programacaoDetalhe.agenda.name}
                                            <span class="sys-muted">{programacaoDetalhe.agenda.code}</span></dd>
                                    </div>
                                    <div>
                                        <dt>Tipo de agenda</dt>
                                        <dd>{programacaoDetalhe.agenda.tipo || SEM_DATA}</dd>
                                    </div>
                                    <div>
                                        <dt>Modelo de horário</dt>
                                        <dd>{programacaoDetalhe.modelo.name}
                                            <span class="sys-muted">{programacaoDetalhe.modelo.code}</span></dd>
                                    </div>
                                    <div>
                                        <dt>Período coberto</dt>
                                        <dd>
                                            {#if programacaoDetalhe.dias.length}
                                                {dataCurta(programacaoDetalhe.dias[0].data)} a
                                                {dataCurta(programacaoDetalhe.dias[programacaoDetalhe.dias.length - 1].data)}
                                            {:else}
                                                {SEM_DATA}
                                            {/if}
                                        </dd>
                                    </div>
                                    <div>
                                        <dt>Criada em</dt>
                                        <dd>{data(programacaoDetalhe.timecreated)}</dd>
                                    </div>
                                    <div>
                                        <dt>Atualizada em</dt>
                                        <dd>{data(programacaoDetalhe.timemodified)}</dd>
                                    </div>
                                </dl>

                                {#snippet conteudoDiaProgramacao(celula: Celula, marcado: boolean)}
                                    {@const dia = diasProgramacaoPorData.get(celula.data)}
                                    {#if dia}
                                        <span class="gs-dia-contagem"
                                            class:gs-dia-contagem-ativa={marcado}
                                            aria-hidden="true">{dia.eventos.length}</span>
                                    {/if}
                                {/snippet}

                                <section class="gs-bloco">
                                    <h4>Calendário</h4>
                                    <CalendarioMes titulo="Dias programados" rotulo={rotuloMesProgramacao}
                                        celulas={celulasProgramacao} aoAnterior={mesAnteriorProgramacao}
                                        aoSeguinte={mesSeguinteProgramacao} aoDia={alternarDiaProgramacao}
                                        rotuloDia={rotuloDiaProgramacao}
                                        selecionado={(data) => diaProgramacao === data}
                                        conteudo={conteudoDiaProgramacao} />
                                    <p class="sys-muted">
                                        Clique em um dia para ver só os eventos dele.
                                        {#if diaProgramacao !== null}
                                            <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                                onclick={() => (diaProgramacao = null)}>
                                                Mostrar todos os dias
                                            </button>
                                        {/if}
                                    </p>
                                </section>

                                <section class="gs-bloco">
                                    <h4>
                                        {diaProgramacao === null
                                            ? 'Dias e eventos'
                                            : `Eventos de ${dataCurta(diaProgramacao)}`}
                                    </h4>
                                    {#if diasDetalheProgramacao.length === 0}
                                        <p class="sys-vazio">Nenhum dia programado nesta seleção.</p>
                                    {:else}
                                        {#each diasDetalheProgramacao as dia (dia.data)}
                                            <article class="gs-programacao-dia">
                                                <header class="gs-programacao-dia-cabecalho">
                                                    <h5>{dataCurta(dia.data)}</h5>
                                                    <span class="sys-badge sys-badge-ghost">
                                                        {dia.eventos.length} evento(s)
                                                    </span>
                                                </header>
                                                {#if dia.eventos.length === 0}
                                                    <p class="sys-muted">Nenhum evento neste dia.</p>
                                                {:else}
                                                    <ul class="gs-programacao-eventos">
                                                        {#each dia.eventos as evento (evento.id)}
                                                            <li>
                                                                <span class="gs-programacao-horario">
                                                                    {evento.starttime}–{evento.endtime}
                                                                </span>
                                                                <span class="gs-programacao-evento">
                                                                    <strong>{evento.name}</strong>
                                                                    <span class="sys-muted">
                                                                        {evento.unidades.length
                                                                            ? evento.unidades.join(' · ')
                                                                            : 'Sem unidade curricular'}
                                                                    </span>
                                                                </span>
                                                            </li>
                                                        {/each}
                                                    </ul>
                                                {/if}
                                            </article>
                                        {/each}
                                    {/if}
                                </section>

                                <section class="gs-bloco">
                                    <h4>Unidades curriculares</h4>
                                    {#if programacaoDetalhe.unidades.length === 0}
                                        <p class="sys-muted">Nenhuma unidade curricular vinculada aos eventos.</p>
                                    {:else}
                                        <BarChart
                                            barras={programacaoDetalhe.unidades.map((u) => ({
                                                id: u.id,
                                                rotulo: u.nome,
                                                valor: u.eventos,
                                                detalhe: { Unidade: u.nome, Eventos: u.eventos },
                                            }))}
                                            ariaLabel="Eventos por unidade"
                                            onselect={(b) => abrirDetalheGrafico(b.rotulo, b.detalhe)}
                                        />
                                        <p class="sys-muted gs-grafico-nota">Eventos por unidade curricular. Clique para detalhe.</p>
                                    {/if}
                                </section>
                            {/if}
                        </section>
                    {:else if cursoAbertoId !== null}
                        <section class="gs-resultados gs-relatorio-impressao" aria-live="polite">
                            {#if carregandoCurso}
                                <p class="sys-muted" role="status" aria-busy="true">Carregando curso…</p>
                            {:else if erroCurso}
                                <div class="sys-alert sys-alert-error" role="alert">{erroCurso}</div>
                            {:else if cursoDetalhe}
                                <div class="gs-acoes gs-acoes-impressao">
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-sm"
                                        onclick={exportarCursoDetalheCsv}>
                                        Exportar CSV
                                    </button>
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-sm" onclick={imprimir}>
                                        Imprimir/PDF
                                    </button>
                                </div>

                                <nav class="gs-secoes" aria-label="Seções do curso">
                                    {#each SECOES_CURSO as secao (secao.valor)}
                                        <button type="button"
                                            class="sys-btn sys-btn-outline sys-btn-sm gs-secao"
                                            class:gs-secao-ativa={secaoCurso === secao.valor}
                                            aria-current={secaoCurso === secao.valor ? 'page' : undefined}
                                            onclick={() => (secaoCurso = secao.valor)}>
                                            {secao.rotulo}
                                        </button>
                                    {/each}
                                </nav>

                                {#if secaoCurso === 'resumo'}
                                    <section class="gs-kpis" aria-label="Indicadores do curso">
                                        <article class="sys-card">
                                            <div class="sys-card-body">
                                                <p class="gs-kpi-rotulo">Unidades</p>
                                                <p class="gs-kpi-valor">{cursoDetalhe.totalunidades}</p>
                                                <p class="sys-muted gs-kpi-nota">No currículo</p>
                                            </div>
                                        </article>
                                        <article class="sys-card">
                                            <div class="sys-card-body">
                                                <p class="gs-kpi-rotulo">Carga horária</p>
                                                <p class="gs-kpi-valor">{cursoDetalhe.cargahorariatotal} h</p>
                                                <p class="sys-muted gs-kpi-nota">Soma dos vínculos</p>
                                            </div>
                                        </article>
                                        <article class="sys-card">
                                            <div class="sys-card-body">
                                                <p class="gs-kpi-rotulo">Avaliações</p>
                                                <p class="gs-kpi-valor">{cursoDetalhe.totalavaliacoes}</p>
                                                <p class="sys-muted gs-kpi-nota">Ligadas às unidades</p>
                                            </div>
                                        </article>
                                        <article class="sys-card">
                                            <div class="sys-card-body">
                                                <p class="gs-kpi-rotulo">Turmas</p>
                                                <p class="gs-kpi-valor">{cursoDetalhe.turmas.length}</p>
                                                <p class="sys-muted gs-kpi-nota">No vínculo do curso</p>
                                            </div>
                                        </article>
                                    </section>

                                    <dl class="gs-informe-dados">
                                        <div>
                                            <dt>Código</dt>
                                            <dd>{cursoDetalhe.code}</dd>
                                        </div>
                                        <div>
                                            <dt>Tipo</dt>
                                            <dd>{cursoDetalhe.tiponome || SEM_DATA}</dd>
                                        </div>
                                        <div>
                                            <dt>Projeto pedagógico</dt>
                                            <dd>{cursoDetalhe.projeto?.name || SEM_DATA}</dd>
                                        </div>
                                        <div>
                                            <dt>Currículo</dt>
                                            <dd>{cursoDetalhe.curriculo?.name || SEM_DATA}</dd>
                                        </div>
                                        <div>
                                            <dt>Perfil de egresso</dt>
                                            <dd>{cursoDetalhe.perfil?.name || SEM_DATA}</dd>
                                        </div>
                                        <div>
                                            <dt>Situação do vínculo</dt>
                                            <dd>
                                                <span class={classeVinculo(cursoDetalhe.situacaovinculo)}>
                                                    {rotuloVinculo(cursoDetalhe.situacaovinculo)}
                                                </span>
                                            </dd>
                                        </div>
                                        <div>
                                            <dt>Vínculos</dt>
                                            <dd>{cursoDetalhe.totalvinculos}</dd>
                                        </div>
                                        <div>
                                            <dt>Criado em</dt>
                                            <dd>{data(cursoDetalhe.timecreated)}</dd>
                                        </div>
                                    </dl>

                                    {#if cursoDetalhe.description}
                                        <section class="gs-bloco">
                                            <h4>Sobre o curso</h4>
                                            <p class="gs-informe-descricao">{cursoDetalhe.description}</p>
                                        </section>
                                    {/if}
                                {:else if secaoCurso === 'projeto'}
                                    <section class="gs-bloco">
                                        <h4>Projeto pedagógico de curso</h4>
                                        {#if cursoDetalhe.projeto}
                                            <dl class="gs-informe-dados">
                                                <div>
                                                    <dt>Nome</dt>
                                                    <dd>{cursoDetalhe.projeto.name}</dd>
                                                </div>
                                                <div>
                                                    <dt>Código</dt>
                                                    <dd>{cursoDetalhe.projeto.code}</dd>
                                                </div>
                                                <div>
                                                    <dt>Descrição</dt>
                                                    <dd>{cursoDetalhe.projeto.description || SEM_DATA}</dd>
                                                </div>
                                            </dl>
                                        {:else}
                                            <p class="sys-vazio">Nenhum projeto pedagógico vinculado.</p>
                                        {/if}
                                    </section>
                                {:else if secaoCurso === 'curriculo'}
                                    <section class="gs-bloco">
                                        <h4>Currículo</h4>
                                        {#if cursoDetalhe.curriculo}
                                            <dl class="gs-informe-dados">
                                                <div>
                                                    <dt>Nome</dt>
                                                    <dd>{cursoDetalhe.curriculo.name}</dd>
                                                </div>
                                                <div>
                                                    <dt>Código</dt>
                                                    <dd>{cursoDetalhe.curriculo.code}</dd>
                                                </div>
                                                <div>
                                                    <dt>Início</dt>
                                                    <dd>{cursoDetalhe.curriculo.datainicio
                                                        ? dataCurta(cursoDetalhe.curriculo.datainicio)
                                                        : SEM_DATA}</dd>
                                                </div>
                                                <div>
                                                    <dt>Unidades</dt>
                                                    <dd>{cursoDetalhe.totalunidades}</dd>
                                                </div>
                                                <div>
                                                    <dt>Carga horária</dt>
                                                    <dd>{cursoDetalhe.cargahorariatotal} h</dd>
                                                </div>
                                            </dl>

                                            <h5 class="gs-curso-subtitulo">Estrutura curricular</h5>
                                            <dl class="gs-informe-dados">
                                                <div>
                                                    <dt>Módulos</dt>
                                                    <dd>{unicos(cursoDetalhe.vinculosuc.map((unidade) =>
                                                        unidade.modulonome)).join(' · ') || SEM_DATA}</dd>
                                                </div>
                                                <div>
                                                    <dt>Períodos</dt>
                                                    <dd>{unicos(cursoDetalhe.vinculosuc.map((unidade) =>
                                                        unidade.periodonome)).join(' · ') || SEM_DATA}</dd>
                                                </div>
                                            </dl>

                                            {#if cursoDetalhe.curriculo.description}
                                                <p class="gs-informe-descricao">{cursoDetalhe.curriculo.description}</p>
                                            {/if}
                                        {:else}
                                            <p class="sys-vazio">Nenhum currículo vinculado ao curso.</p>
                                        {/if}
                                    </section>
                                {:else if secaoCurso === 'unidades'}
                                    <section class="gs-bloco">
                                        <h4>Unidades curriculares do currículo</h4>
                                        {#if !cursoDetalhe.vinculosuc.length}
                                            <p class="sys-vazio">Nenhuma unidade curricular no currículo.</p>
                                        {:else}
                                            <div class="gs-relatorio-tabela">
                                                <table class="sys-table">
                                                    <thead>
                                                        <tr>
                                                            <th scope="col">Unidade curricular</th>
                                                            <th scope="col">Módulo</th>
                                                            <th scope="col">Período</th>
                                                            <th scope="col" class="gs-numero">Carga</th>
                                                            <th scope="col">Pré-requisitos</th>
                                                            <th scope="col"><span class="gs-oculto">Detalhes</span></th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        {#each cursoDetalhe.vinculosuc as unidade (unidade.id)}
                                                            <tr>
                                                                <td>
                                                                    <strong>{unidade.unidadecurricularnome}</strong>
                                                                    <div class="gs-relatorio-meta">
                                                                        <span>{unidade.unidadecode}</span>
                                                                        {#if unidade.tiponome}<span>{unidade.tiponome}</span>{/if}
                                                                    </div>
                                                                </td>
                                                                <td>{unidade.modulonome || SEM_DATA}</td>
                                                                <td>{unidade.periodonome || SEM_DATA}</td>
                                                                <td class="gs-numero">{unidade.cargahoraria} h</td>
                                                                <td>
                                                                    {#if unidade.prerequisitos.length}
                                                                        <div class="gs-curso-vinculos">
                                                                            {#each unidade.prerequisitos as prerequisito (prerequisito)}
                                                                                <span class="sys-badge sys-badge-ghost">{prerequisito}</span>
                                                                            {/each}
                                                                        </div>
                                                                    {:else}
                                                                        <span class="sys-muted">—</span>
                                                                    {/if}
                                                                </td>
                                                                <td>
                                                                    <button type="button"
                                                                        class="sys-btn sys-btn-outline sys-btn-xs"
                                                                        aria-expanded={unidadeCursoAberta === unidade.id}
                                                                        onclick={() => (unidadeCursoAberta = unidadeCursoAberta === unidade.id
                                                                            ? null
                                                                            : unidade.id)}>
                                                                        {unidadeCursoAberta === unidade.id ? 'Ocultar' : 'Detalhes'}
                                                                    </button>
                                                                </td>
                                                            </tr>
                                                            {#if unidadeCursoAberta === unidade.id}
                                                                <tr>
                                                                    <td colspan="6">
                                                                        <div class="gs-curso-unidade">
                                                                            <h5>Detalhes da unidade</h5>
                                                                            <p class="gs-relatorio-meta">
                                                                                <span>Tipo: {unidade.tiponome || SEM_DATA}</span>
                                                                                <span>Cursos Moodle: {unidade.cursos.join(', ') || SEM_DATA}</span>
                                                                            </p>
                                                                            {#if unidade.ementas.length}
                                                                                <p class="gs-curso-rotulo">Ementas</p>
                                                                                <ul class="gs-curso-lista">
                                                                                    {#each unidade.ementas as ementa (ementa)}
                                                                                        <li>{ementa}</li>
                                                                                    {/each}
                                                                                </ul>
                                                                            {/if}
                                                                            {#if unidade.conteudos.length}
                                                                                <p class="gs-curso-rotulo">Conteúdos de aprendizagem</p>
                                                                                <ul class="gs-curso-lista">
                                                                                    {#each unidade.conteudos as conteudo (conteudo)}
                                                                                        <li>{conteudo}</li>
                                                                                    {/each}
                                                                                </ul>
                                                                            {/if}
                                                                            {#if unidade.competencias.length}
                                                                                <p class="gs-curso-rotulo">Competências</p>
                                                                                <div class="gs-curso-vinculos">
                                                                                    {#each unidade.competencias as competencia (competencia)}
                                                                                        <span class="sys-badge sys-badge-ghost">{competencia}</span>
                                                                                    {/each}
                                                                                </div>
                                                                            {/if}
                                                                        </div>
                                                                    </td>
                                                                </tr>
                                                            {/if}
                                                        {/each}
                                                    </tbody>
                                                </table>
                                            </div>
                                        {/if}
                                    </section>
                                {:else if secaoCurso === 'avaliacoes'}
                                    <section class="gs-bloco">
                                        <h4>Avaliações do currículo</h4>
                                        {#if !cursoDetalhe.avaliacoes.length}
                                            <p class="sys-vazio">Nenhuma avaliação ligada às unidades do currículo.</p>
                                        {:else}
                                            {#each cursoDetalhe.avaliacoes as avaliacao (avaliacao.id)}
                                                <article class="sys-card gs-curso-avaliacao">
                                                    <div class="sys-card-body">
                                                        <h5>{avaliacao.name}</h5>
                                                        <p class="gs-relatorio-meta">
                                                            <span>{avaliacao.code}</span>
                                                            <span>{avaliacao.tipos.join(', ') || 'Sem tipo'}</span>
                                                        </p>
                                                        <p class="gs-curso-linha">
                                                            <strong>Unidades:</strong>
                                                            {avaliacao.unidades.join(', ') || SEM_DATA}
                                                        </p>
                                                        <p class="gs-curso-linha">
                                                            <strong>Quizzes:</strong>
                                                            {avaliacao.quizzes.join(', ') || SEM_DATA}
                                                        </p>
                                                    </div>
                                                </article>
                                            {/each}
                                        {/if}
                                    </section>
                                {:else if secaoCurso === 'perfil'}
                                    <section class="gs-bloco">
                                        <h4>Perfil de egresso</h4>
                                        {#if cursoDetalhe.perfil}
                                            <dl class="gs-informe-dados">
                                                <div>
                                                    <dt>Nome</dt>
                                                    <dd>{cursoDetalhe.perfil.name}</dd>
                                                </div>
                                                <div>
                                                    <dt>Código</dt>
                                                    <dd>{cursoDetalhe.perfil.code}</dd>
                                                </div>
                                                <div>
                                                    <dt>Descrição</dt>
                                                    <dd>{cursoDetalhe.perfil.description || SEM_DATA}</dd>
                                                </div>
                                            </dl>
                                        {:else}
                                            <p class="sys-vazio">Nenhum perfil de egresso vinculado.</p>
                                        {/if}
                                    </section>

                                    <section class="gs-bloco">
                                        <h4>Turmas</h4>
                                        {#if cursoDetalhe.turmas.length}
                                            <div class="gs-curso-vinculos">
                                                {#each cursoDetalhe.turmas as turma (turma)}
                                                    <span class="sys-badge sys-badge-info">{turma}</span>
                                                {/each}
                                            </div>
                                        {:else}
                                            <p class="sys-muted">Nenhuma turma no vínculo.</p>
                                        {/if}
                                    </section>

                                    <section class="gs-bloco">
                                        <h4>Especialidades</h4>
                                        {#if cursoDetalhe.especialidades.length}
                                            <div class="gs-curso-vinculos">
                                                {#each cursoDetalhe.especialidades as especialidade (especialidade)}
                                                    <span class="sys-badge sys-badge-ghost">{especialidade}</span>
                                                {/each}
                                            </div>
                                        {:else}
                                            <p class="sys-muted">Nenhuma especialidade no vínculo.</p>
                                        {/if}
                                    </section>
                                {:else}
                                    <section class="gs-bloco">
                                        <h4>Mapa curricular</h4>
                                        <p class="sys-muted">
                                            Cada unidade curricular do currículo e as unidades que precisam ser
                                            cumpridas antes dela.
                                        </p>
                                        {#if !cursoDetalhe.vinculosuc.length}
                                            <p class="sys-vazio">Nenhuma unidade curricular no currículo.</p>
                                        {:else}
                                            <ul class="gs-mapa">
                                                {#each cursoDetalhe.vinculosuc as unidade (unidade.id)}
                                                    <li>
                                                        <span class="gs-mapa-no">
                                                            <strong>{unidade.unidadecurricularnome}</strong>
                                                            <span class="sys-muted">
                                                                {unidade.periodonome || 'Sem período'}
                                                                · {unidade.cargahoraria} h
                                                            </span>
                                                        </span>
                                                        <span class="gs-mapa-seta" aria-hidden="true">→</span>
                                                        <span class="gs-mapa-prerequisitos">
                                                            {#if unidade.prerequisitos.length}
                                                                {#each unidade.prerequisitos as prerequisito (prerequisito)}
                                                                    <span class="sys-badge sys-badge-ghost">{prerequisito}</span>
                                                                {/each}
                                                            {:else}
                                                                <span class="sys-muted">Sem pré-requisito</span>
                                                            {/if}
                                                        </span>
                                                    </li>
                                                {/each}
                                            </ul>
                                        {/if}
                                    </section>
                                {/if}
                            {/if}
                        </section>
                    {:else if registroAbertoId !== null}
                        <section class="gs-resultados gs-relatorio-impressao" aria-live="polite">
                            {#if carregandoRegistro}
                                <p class="sys-muted" role="status" aria-busy="true">Carregando registro…</p>
                            {:else if erroRegistro}
                                <div class="sys-alert sys-alert-error" role="alert">{erroRegistro}</div>
                            {:else if registro}
                                <div class="gs-acoes gs-acoes-impressao">
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-sm" onclick={exportarRegistroCsv}>
                                        Exportar CSV
                                    </button>
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-sm" onclick={imprimir}>
                                        Imprimir/PDF
                                    </button>
                                </div>

                                <dl class="gs-informe-dados">
                                    <div>
                                        <dt>Código</dt>
                                        <dd>{registro.enquete.code}</dd>
                                    </div>
                                    <div>
                                        <dt>Tipo</dt>
                                        <dd>{registro.tipo || SEM_DATA}</dd>
                                    </div>
                                    <div>
                                        <dt>Criada em</dt>
                                        <dd>{data(registro.enquete.timecreated)}</dd>
                                    </div>
                                    <div>
                                        <dt>Criada por</dt>
                                        <dd>{registro.enquete.criadopor || SEM_DATA}</dd>
                                    </div>
                                    <div>
                                        <dt>Situação</dt>
                                        <dd>{registro.enquete.arquivada ? 'Arquivada' : 'Em andamento'}</dd>
                                    </div>
                                </dl>

                                {#if registro.enquete.description}
                                    <section class="gs-bloco">
                                        <h4>Descrição</h4>
                                        <p class="gs-informe-descricao">{registro.enquete.description}</p>
                                    </section>
                                {/if}

                                {#if registro.enquete.modalidade === 'publicacao'}
                                    <section class="gs-bloco">
                                        <h4>Texto da publicação</h4>
                                        <p class="gs-publicacao-texto">{registro.texto || SEM_DATA}</p>
                                    </section>

                                    {#if registro.campos.length}
                                        <section class="gs-bloco">
                                            <h4>Campos do modelo</h4>
                                            <dl class="gs-informe-dados">
                                                {#each registro.campos as campo (campo.indice)}
                                                    <div>
                                                        <dt>{campo.rotulo}</dt>
                                                        <dd>{campo.valor || SEM_DATA}</dd>
                                                    </div>
                                                {/each}
                                            </dl>
                                        </section>
                                    {/if}

                                    {#if (registro.checklist ?? []).length > 0}
                                        <section class="gs-bloco">
                                            <h4>Check-list</h4>
                                            <ChecklistInforme {config} enqueteid={registro.enquete.id}
                                                itens={registro.checklist ?? []} />
                                        </section>
                                    {/if}
                                {:else if registro.lista}
                                    <section class="gs-bloco">
                                        <h4>Dados da lista</h4>
                                        <dl class="gs-informe-dados">
                                            <div>
                                                <dt>Projeto pedagógico</dt>
                                                <dd>{registro.lista.lista?.projetonome || SEM_DATA}</dd>
                                            </div>
                                            <div>
                                                <dt>Curso</dt>
                                                <dd>{registro.lista.lista?.cursonome || SEM_DATA}</dd>
                                            </div>
                                            <div>
                                                <dt>Tempo limite</dt>
                                                <dd>{registro.lista.lista?.tempo_limite ?? 0} minuto(s)</dd>
                                            </div>
                                            <div>
                                                <dt>Observações</dt>
                                                <dd>{registro.lista.lista?.observacoes || SEM_DATA}</dd>
                                            </div>
                                        </dl>
                                    </section>

                                    <section class="gs-bloco">
                                        <h4>Presença</h4>
                                        <dl class="gs-estatisticas">
                                            <div>
                                                <dt>Estudantes</dt>
                                                <dd>{statsPresenca.total}</dd>
                                            </div>
                                            <div>
                                                <dt>Presentes</dt>
                                                <dd>{statsPresenca.presentes}</dd>
                                            </div>
                                            <div>
                                                <dt>Ausentes</dt>
                                                <dd>{statsPresenca.ausentes}</dd>
                                            </div>
                                            <div>
                                                <dt>Ausências com motivo</dt>
                                                <dd>{statsPresenca.comMotivo}</dd>
                                            </div>
                                            <div>
                                                <dt>Eventos</dt>
                                                <dd>{registro.lista.eventos.length}</dd>
                                            </div>
                                            <div>
                                                <dt>Taxa de presença</dt>
                                                <dd>{statsPresenca.taxa}%</dd>
                                            </div>
                                        </dl>
                                        {#if fatiasPresenca.length}
                                            <PieChart
                                                fatias={fatiasPresenca}
                                                centroTitulo={`${statsPresenca.taxa}%`}
                                                centroSubtitulo="presença"
                                                ariaLabel="Distribuição de presença"
                                                onselect={(f) => abrirDetalheGrafico(f.rotulo, { Situação: f.rotulo, Total: f.total })}
                                            />
                                        {/if}
                                    </section>

                                    <section class="gs-bloco">
                                        <h4>Eventos</h4>
                                        {#if registro.lista.eventos.length}
                                            <ul class="gs-lista-eventos">
                                                {#each registro.lista.eventos as evento (evento.id)}
                                                    <li>
                                                        <strong>{evento.nome}</strong>
                                                        <span class="gs-relatorio-meta">
                                                            {dataCurta(evento.data)} · {evento.starttime}–{evento.endtime}
                                                        </span>
                                                    </li>
                                                {/each}
                                            </ul>
                                        {:else}
                                            <p class="sys-muted">Nenhum evento registrado.</p>
                                        {/if}
                                    </section>

                                    <section class="gs-bloco">
                                        <h4>Estudantes</h4>
                                        {#if registro.lista.alunos.length}
                                            <div class="gs-acoes gs-acoes-impressao">
                                                <div class="gs-filtros-presenca" role="group"
                                                    aria-label="Filtrar estudantes por presença">
                                                    <button type="button" class={classeFiltroPresenca('todos')}
                                                        aria-pressed={filtroPresenca === 'todos'}
                                                        onclick={() => (filtroPresenca = 'todos')}>Todos</button>
                                                    <button type="button" class={classeFiltroPresenca('presente')}
                                                        aria-pressed={filtroPresenca === 'presente'}
                                                        onclick={() => (filtroPresenca = 'presente')}>Presentes</button>
                                                    <button type="button" class={classeFiltroPresenca('ausente')}
                                                        aria-pressed={filtroPresenca === 'ausente'}
                                                        onclick={() => (filtroPresenca = 'ausente')}>Ausentes</button>
                                                    <button type="button" class={classeFiltroPresenca('motivo')}
                                                        aria-pressed={filtroPresenca === 'motivo'}
                                                        onclick={() => (filtroPresenca = 'motivo')}>Com motivo</button>
                                                </div>
                                                <input type="search" class="sys-input sys-input-sm"
                                                    placeholder="Buscar estudante ou e-mail"
                                                    aria-label="Buscar estudante ou e-mail" bind:value={buscaAluno} />
                                                <button type="button" class="sys-btn sys-btn-outline sys-btn-sm"
                                                    onclick={exportarEstudantesCsv}>
                                                    Exportar CSV ({alunosFiltrados.length})
                                                </button>
                                            </div>
                                            {#if alunosFiltrados.length}
                                                <div class="gs-relatorio-tabela">
                                                    <table class="sys-table">
                                                        <thead>
                                                            <tr>
                                                                <th scope="col">Estudante</th>
                                                                <th scope="col">E-mail</th>
                                                                <th scope="col">Presença</th>
                                                                <th scope="col">Motivo</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody>
                                                            {#each alunosFiltrados as aluno (aluno.userid)}
                                                                <tr>
                                                                    <td>{aluno.nome}</td>
                                                                    <td>{aluno.email || SEM_DATA}</td>
                                                                    <td>
                                                                        <span class={aluno.presenca === 'P'
                                                                            ? 'sys-badge sys-badge-success'
                                                                            : 'sys-badge sys-badge-warning'}>
                                                                            {aluno.presenca === 'P' ? 'Presente' : 'Ausente'}
                                                                        </span>
                                                                    </td>
                                                                    <td>{aluno.motivo || SEM_DATA}</td>
                                                                </tr>
                                                            {/each}
                                                        </tbody>
                                                    </table>
                                                </div>
                                            {:else}
                                                <p class="sys-muted">Nenhum estudante com o filtro selecionado.</p>
                                            {/if}
                                        {:else}
                                            <p class="sys-muted">Nenhum estudante registrado.</p>
                                        {/if}
                                    </section>
                                {/if}

                                <MapaFluxo id="gs-relatorio-registro-mapa" passos={passosRegistro}
                                    rotuloAria="Etapas do fluxo do registro"
                                    descricao="Da criação às etapas de análise e arquivamento, com o responsável de cada uma."
                                    vazio="O registro ainda não foi encaminhado." />

                                {#if metricasRegistro && registro.etapas.length}
                                    <section class="gs-bloco">
                                        <h4>Métricas do fluxo</h4>
                                        <dl class="gs-estatisticas">
                                            <div>
                                                <dt>{registro.enquete.arquivada
                                                    ? 'Tempo até o arquivamento'
                                                    : 'Tempo em andamento'}</dt>
                                                <dd>{rotuloDias(metricasRegistro.totaldias)}</dd>
                                            </div>
                                            <div>
                                                <dt>Tempo médio por etapa</dt>
                                                <dd>{metricasRegistro.mediaEtapa === null
                                                    ? SEM_DATA
                                                    : rotuloDias(metricasRegistro.mediaEtapa)}</dd>
                                            </div>
                                            <div>
                                                <dt>Etapas concluídas</dt>
                                                <dd>
                                                    {registro.etapas.filter((etapa) => etapa.timeconcluida > 0).length}
                                                    de {registro.etapas.length}
                                                </dd>
                                            </div>
                                            <div>
                                                <dt>Tempo na etapa atual</dt>
                                                <dd>{metricasRegistro.diasEtapaAtual === null
                                                    ? SEM_DATA
                                                    : rotuloDias(metricasRegistro.diasEtapaAtual)}</dd>
                                            </div>
                                        </dl>
                                        <ul class="gs-barras">
                                            {#each metricasRegistro.linhas as linha (linha.ordem)}
                                                <li>
                                                    <span class="gs-barra-rotulo">{linha.rotulo}</span>
                                                    <span class="gs-barra-trilho" aria-hidden="true">
                                                        <span class="gs-barra-preenchida"
                                                            style:width={`${Math.round((linha.dias / metricasRegistro.maiorDia) * 100)}%`}>
                                                        </span>
                                                    </span>
                                                    <span class="gs-barra-total">
                                                        {rotuloDias(linha.dias)}
                                                        {#if !linha.concluida}
                                                            <span class="sys-muted">em curso</span>
                                                        {/if}
                                                    </span>
                                                </li>
                                            {/each}
                                        </ul>
                                    </section>
                                {/if}

                                <section class="gs-bloco">
                                    <h4>Pareceres</h4>
                                    {#if registro.pareceres.length}
                                        {#each registro.pareceres as parecer, indice (indice)}
                                            <article class="gs-parecer">
                                                <p class="gs-parecer-texto">{parecer.parecer}</p>
                                                <p class="gs-relatorio-meta">
                                                    <span>{parecer.usuario}</span>
                                                    <span>{data(parecer.timemodified)}</span>
                                                </p>
                                            </article>
                                        {/each}
                                    {:else}
                                        <p class="sys-muted">Nenhum parecer registrado.</p>
                                    {/if}
                                </section>

                                <section class="gs-bloco">
                                    <h4>Trilha de auditoria</h4>
                                    {#if carregandoAuditoria}
                                        <p class="sys-muted">Carregando histórico…</p>
                                    {:else if !auditoria.length}
                                        <p class="sys-muted">Nenhum registro de auditoria para este item.</p>
                                    {:else}
                                        <ul class="gs-auditoria-lista">
                                            {#each auditoria as item (item.id)}
                                                <li>
                                                    <span class="gs-auditoria-descricao">{item.description}</span>
                                                    <span class="gs-relatorio-meta">
                                                        <span>{item.usuario}</span>
                                                        <span>{data(item.timecreated)}</span>
                                                    </span>
                                                    <code title={item.hash}>{item.hash.slice(0, 12)}…</code>
                                                </li>
                                            {/each}
                                        </ul>
                                        <p class="sys-muted">
                                            Cada registro é encadeado ao anterior por SHA-256.
                                        </p>
                                    {/if}
                                </section>
                            {/if}
                        </section>
                    {:else if informeAbertoId !== null}
                        <section class="gs-resultados gs-relatorio-impressao" aria-live="polite">
                            {#if carregandoInforme}
                                <p class="sys-muted" role="status" aria-busy="true">Carregando informe…</p>
                            {:else if erroInforme}
                                <div class="sys-alert sys-alert-error" role="alert">{erroInforme}</div>
                            {:else if relatorioInforme}
                                <div class="gs-acoes gs-acoes-impressao">
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-sm" onclick={exportarInformeCsv}>
                                        Exportar CSV
                                    </button>
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-sm" onclick={imprimir}>
                                        Imprimir/PDF
                                    </button>
                                </div>

                                <dl class="gs-informe-dados">
                                    <div>
                                        <dt>Código</dt>
                                        <dd>{relatorioInforme.code}</dd>
                                    </div>
                                    <div>
                                        <dt>Tipo</dt>
                                        <dd>{relatorioInforme.tipo || SEM_DATA}</dd>
                                    </div>
                                    <div>
                                        <dt>Recebido em</dt>
                                        <dd>{data(relatorioInforme.timecreated)}</dd>
                                    </div>
                                    <div>
                                        <dt>Situação</dt>
                                        <dd>{relatorioInforme.arquivado ? 'Arquivado' : 'Em andamento'}</dd>
                                    </div>
                                </dl>

                                <section class="gs-bloco">
                                    <h4>Conteúdo do informe</h4>
                                    {#if relatorioInforme.modelotextonome}
                                        <p class="gs-relatorio-meta">Modelo de informe: {relatorioInforme.modelotextonome}</p>
                                    {/if}
                                    {#if (relatorioInforme.campos ?? []).length > 0}
                                        <dl class="gs-relatorio-respostas">
                                            {#each relatorioInforme.campos ?? [] as campo (campo.nome)}
                                                <dt>{campo.nome}</dt>
                                                <dd class="gs-campo-valor">{campo.valor || SEM_DATA}</dd>
                                            {/each}
                                        </dl>
                                    {:else}
                                        <p class="gs-informe-descricao">{relatorioInforme.description || SEM_DATA}</p>
                                    {/if}
                                    {#if relatorioInforme.arquivo}
                                        <p>
                                            <a class="sys-btn sys-btn-outline sys-btn-sm" href={relatorioInforme.arquivo.url}>
                                                Abrir anexo ({relatorioInforme.arquivo.nome})
                                            </a>
                                        </p>
                                    {:else}
                                        <p class="sys-muted">Informe sem anexo.</p>
                                    {/if}
                                </section>

                                <section class="gs-bloco">
                                    <h4>Check-list</h4>
                                    <p class="gs-relatorio-meta">Modelo: {relatorioInforme.modelonome || SEM_DATA}</p>
                                    <!-- Somente leitura: quem marca é o responsável pela etapa atual (§15). -->
                                    <ChecklistInforme {config} enqueteid={relatorioInforme.id}
                                        itens={relatorioInforme.checklist ?? []} />
                                </section>

                                <MapaFluxo id="gs-relatorio-informe-mapa" passos={passosInforme}
                                    rotuloAria="Etapas do fluxo do informe"
                                    descricao="Da criação às etapas de análise e arquivamento, com o responsável de cada uma."
                                    vazio="O informe ainda não foi encaminhado." />

                                {#if metricasInforme}
                                    <section class="gs-bloco">
                                        <h4>Métricas do fluxo</h4>
                                        <dl class="gs-estatisticas">
                                            <div>
                                                <dt>{relatorioInforme.arquivado
                                                    ? 'Tempo até o arquivamento'
                                                    : 'Tempo em andamento'}</dt>
                                                <dd>{rotuloDias(metricasInforme.totaldias)}</dd>
                                            </div>
                                            <div>
                                                <dt>Tempo médio por etapa</dt>
                                                <dd>{metricasInforme.mediaEtapa === null
                                                    ? SEM_DATA
                                                    : rotuloDias(metricasInforme.mediaEtapa)}</dd>
                                            </div>
                                            <div>
                                                <dt>Etapa mais demorada</dt>
                                                <dd class="gs-metrica-texto">
                                                    {#if metricasInforme.maisDemorada}
                                                        {metricasInforme.maisDemorada.rotulo}
                                                        · {rotuloDias(metricasInforme.maisDemorada.dias)}
                                                    {:else}
                                                        {SEM_DATA}
                                                    {/if}
                                                </dd>
                                            </div>
                                            <div>
                                                <dt>Progresso</dt>
                                                <dd>{metricasInforme.progresso}%</dd>
                                            </div>
                                        </dl>
                                        <ul class="gs-barras">
                                            {#each metricasInforme.linhas as linha (linha.ordem)}
                                                <li>
                                                    <span class="gs-barra-rotulo">{linha.rotulo}</span>
                                                    <span class="gs-barra-trilho" aria-hidden="true">
                                                        <span class="gs-barra-preenchida"
                                                            style:width={`${Math.round((linha.dias / metricasInforme.maiorDia) * 100)}%`}>
                                                        </span>
                                                    </span>
                                                    <span class="gs-barra-total">
                                                        {rotuloDias(linha.dias)}
                                                        {#if !linha.concluida}
                                                            <span class="sys-muted">em curso</span>
                                                        {/if}
                                                    </span>
                                                </li>
                                            {/each}
                                        </ul>
                                    </section>
                                {/if}

                                <section class="gs-bloco">
                                    <h4>Pareceres</h4>
                                    {#if relatorioInforme.pareceres.length}
                                        {#each relatorioInforme.pareceres as parecer, indice (indice)}
                                            <article class="gs-parecer">
                                                <p class="gs-parecer-texto">{parecer.parecer}</p>
                                                <p class="gs-relatorio-meta">
                                                    <span>{parecer.usuario}</span>
                                                    <span>{data(parecer.timemodified)}</span>
                                                </p>
                                            </article>
                                        {/each}
                                    {:else}
                                        <p class="sys-muted">Nenhum parecer registrado.</p>
                                    {/if}
                                </section>

                                <section class="gs-bloco">
                                    <h4>Trilha de auditoria</h4>
                                    {#if carregandoAuditoria}
                                        <p class="sys-muted">Carregando histórico…</p>
                                    {:else if !auditoria.length}
                                        <p class="sys-muted">Nenhum registro de auditoria para este informe.</p>
                                    {:else}
                                        <ul class="gs-auditoria-lista">
                                            {#each auditoria as registro (registro.id)}
                                                <li>
                                                    <span class="gs-auditoria-descricao">{registro.description}</span>
                                                    <span class="gs-relatorio-meta">
                                                        <span>{registro.usuario}</span>
                                                        <span>{data(registro.timecreated)}</span>
                                                    </span>
                                                    <code title={registro.hash}>{registro.hash.slice(0, 12)}…</code>
                                                </li>
                                            {/each}
                                        </ul>
                                        <p class="sys-muted">
                                            Cada registro é encadeado ao anterior por SHA-256.
                                        </p>
                                    {/if}
                                </section>
                            {/if}
                        </section>
                    {:else}
                        <section class="gs-resultados gs-relatorio-impressao" aria-live="polite">
                            {#if carregandoRelatorio}
                                <p class="sys-muted" role="status" aria-busy="true">Carregando resultados…</p>
                            {:else if erroRelatorio}
                                <div class="sys-alert sys-alert-error" role="alert">{erroRelatorio}</div>
                            {:else if relatorio}
                                <div class="gs-acoes gs-acoes-impressao">
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-sm" onclick={exportarCsv}>
                                        Exportar CSV
                                    </button>
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-sm" onclick={imprimir}>
                                        Imprimir/PDF
                                    </button>
                                </div>

                                <p class="sys-muted gs-detalhe-enquete">
                                    Criada em {data(relatorio.enquete.timecreated)}
                                    {#if relatorio.enquete.datainicio || relatorio.enquete.datafim}
                                        · Janela {dataCurta(relatorio.enquete.datainicio)} a
                                        {dataCurta(relatorio.enquete.datafim)}
                                    {/if}
                                    {#if relatorio.enquete.arquivadaem}
                                        · Arquivada em {data(relatorio.enquete.arquivadaem)}
                                    {/if}
                                </p>

                                <section class="gs-kpis gs-kpis-enquete" aria-label="Indicadores da enquete">
                                    <article class="sys-card">
                                        <div class="sys-card-body">
                                            <p class="gs-kpi-rotulo">Encaminhados</p>
                                            <p class="gs-kpi-valor">{relatorio.estatisticas.enviados}</p>
                                            <p class="sys-muted gs-kpi-nota">Destinatários dos grupos</p>
                                        </div>
                                    </article>
                                    <article class="sys-card">
                                        <div class="sys-card-body">
                                            <p class="gs-kpi-rotulo">Respondidos</p>
                                            <p class="gs-kpi-valor">{relatorio.estatisticas.respondidos}</p>
                                            <p class="sys-muted gs-kpi-nota">Respostas registradas</p>
                                        </div>
                                    </article>
                                    <article class="sys-card">
                                        <div class="sys-card-body">
                                            <p class="gs-kpi-rotulo">Pendentes</p>
                                            <p class="gs-kpi-valor">{relatorio.estatisticas.pendentes}</p>
                                            <p class="sys-muted gs-kpi-nota">Ainda não responderam</p>
                                        </div>
                                    </article>
                                    <article class="sys-card">
                                        <div class="sys-card-body">
                                            <p class="gs-kpi-rotulo">Taxa de resposta</p>
                                            <p class="gs-kpi-valor {classeTaxa(relatorio.estatisticas.taxa)}">
                                                {relatorio.estatisticas.taxa}%
                                            </p>
                                            <p class="sys-muted gs-kpi-nota">Respondidos ÷ encaminhados</p>
                                        </div>
                                    </article>
                                </section>

                                <section class="gs-bloco">
                                    <h4>Pareceres</h4>
                                    {#if relatorio.pareceres.length}
                                        {#each relatorio.pareceres as parecer, indice (indice)}
                                            <article class="gs-parecer">
                                                <p class="gs-parecer-texto">{parecer.parecer}</p>
                                                <p class="gs-relatorio-meta">
                                                    <span>{parecer.usuario}</span>
                                                    <span>{data(parecer.timemodified)}</span>
                                                </p>
                                            </article>
                                        {/each}
                                    {:else}
                                        <p class="sys-muted">Nenhum parecer registrado.</p>
                                    {/if}

                                    {#if enqueteSelecionada?.podeparecer}
                                        <form class="gs-parecer-form" onsubmit={pedirParecer}>
                                            <label class="gs-campo" for="gs-parecer-texto">
                                                <span>Seu parecer</span>
                                                <textarea id="gs-parecer-texto" class="sys-textarea" rows="4"
                                                    bind:value={textoParecer}
                                                    placeholder="Registre a análise da enquete."></textarea>
                                            </label>
                                            {#if erroParecer}
                                                <div class="sys-alert sys-alert-error" role="alert">{erroParecer}</div>
                                            {/if}
                                            <button type="submit" class="sys-btn sys-btn-primary sys-btn-sm"
                                                disabled={salvandoParecer || !textoParecer.trim()}>
                                                {salvandoParecer ? 'Salvando…' : 'Salvar parecer'}
                                            </button>
                                        </form>
                                    {/if}
                                </section>

                                <section class="gs-bloco">
                                    <h4>Respostas por pergunta</h4>
                                    {#if !relatorio.perguntas.length}
                                        <p class="sys-muted">Esta enquete ainda não tem respostas.</p>
                                    {:else}
                                        {#each relatorio.perguntas as pergunta (pergunta.ordem)}
                                            <article class="gs-pergunta">
                                                <header>
                                                    <h5>{pergunta.ordem}. {pergunta.enunciado}</h5>
                                                    <span class="sys-badge sys-badge-ghost">
                                                        {rotuloTipo(pergunta.tipo)}
                                                    </span>
                                                </header>
                                                <p class="sys-muted">
                                                    {pergunta.total}
                                                    {pergunta.total === 1 ? 'resposta' : 'respostas'}
                                                    {#if pergunta.media !== null}· média {pergunta.media}{/if}
                                                </p>

                                                {#if pergunta.tipo === 'curta' || pergunta.tipo === 'longa'}
                                                    {#if pergunta.textos.length}
                                                        <ul class="gs-textos">
                                                            {#each pergunta.textos as texto, indice (indice)}
                                                                <li>
                                                                    <p>{texto.resposta}</p>
                                                                    <p class="gs-relatorio-meta">
                                                                        {#if texto.respondente}
                                                                            <span>{texto.respondente}</span>
                                                                        {/if}
                                                                        <span>{data(texto.timecreated)}</span>
                                                                    </p>
                                                                </li>
                                                            {/each}
                                                        </ul>
                                                    {:else}
                                                        <p class="sys-muted">Sem respostas para esta pergunta.</p>
                                                    {/if}
                                                {:else if pergunta.tipo === 'alternativas5' || pergunta.tipo === 'likert5'}
                                                    {#if fatiasDaPergunta(pergunta).length}
                                                        <PieChart
                                                            fatias={fatiasDaPergunta(pergunta)}
                                                            centroTitulo={String(pergunta.total)}
                                                            centroSubtitulo="respostas"
                                                            ariaLabel="Distribuição da pergunta"
                                                            onselect={(f) => abrirDetalheGrafico(f.rotulo, {
                                                                Alternativa: f.rotulo,
                                                                ...(f.detalhe ?? {}),
                                                                Total: f.total,
                                                                Percentual: percentual(f.total, pergunta.total),
                                                            })}
                                                        />
                                                    {:else}
                                                        <p class="sys-muted">Sem respostas para esta pergunta.</p>
                                                    {/if}
                                                {:else}
                                                    <BarChart
                                                        barras={pergunta.distribuicao.map((item, indice) => ({
                                                            id: indice,
                                                            rotulo: item.rotulo,
                                                            valor: item.total,
                                                            detalhe: {
                                                                Valor: item.rotulo,
                                                                Total: item.total,
                                                                Percentual: percentual(item.total, pergunta.total),
                                                            },
                                                        }))}
                                                        ariaLabel="Distribuição dos valores"
                                                        onselect={(b) => abrirDetalheGrafico(String(b.rotulo), b.detalhe)}
                                                    />
                                                    <p class="sys-muted gs-grafico-nota">
                                                        Distribuição dos valores respondidos. Clique para detalhe.
                                                    </p>
                                                {/if}
                                            </article>
                                        {/each}
                                    {/if}
                                </section>

                                <section class="gs-bloco">
                                    <h4>Trilha de auditoria</h4>
                                    {#if carregandoAuditoria}
                                        <p class="sys-muted">Carregando histórico…</p>
                                    {:else if !auditoria.length}
                                        <p class="sys-muted">Nenhum registro de auditoria para esta enquete.</p>
                                    {:else}
                                        <ul class="gs-auditoria-lista">
                                            {#each auditoria as registro (registro.id)}
                                                <li>
                                                    <span class="gs-auditoria-descricao">{registro.description}</span>
                                                    <span class="gs-relatorio-meta">
                                                        <span>{registro.usuario}</span>
                                                        <span>{data(registro.timecreated)}</span>
                                                    </span>
                                                    <code title={registro.hash}>{registro.hash.slice(0, 12)}…</code>
                                                </li>
                                            {/each}
                                        </ul>
                                        <p class="sys-muted">
                                            Cada registro é encadeado ao anterior por SHA-256.
                                        </p>
                                    {/if}
                                </section>
                            {/if}
                        </section>
                    {/if}
                    </div>
                </div>
            {/if}

{#if detalheGrafico}
    <DetalheGrafico
        titulo={detalheGrafico.titulo}
        itens={detalheGrafico.itens}
        onfechar={fecharDetalheGrafico}
    />
{/if}

<DialogoConfirmacao
    aberto={confirmandoParecer}
    titulo="Salvar parecer"
    mensagem={`Confirmar o parecer de "${relatorio?.enquete.name ?? ''}"? A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={salvarParecer}
    aoCancelar={() => (confirmandoParecer = false)}
/>

<!-- Os apps de Análise e de Arquivo são montados dentro da página de Relatório
     detalhado (acima), com `naPagina`: sem drawer e com as seções em abas (§1). -->

<!-- Relatórios por estudante: drawer do assistente, aberto pelo canto esquerdo (§12). -->
{#if neuroAberto}
    <NeuroRelatorio
        config={{ section: config.section, sesskey: config.sesskey, apiUrl: config.apiUrl }}
        podeGerir={config.podeGerir === true}
        aoFechar={fecharNeuro} />
{/if}

{#if questionariosAberto}
    <QuestionariosRelatorio
        config={{ section: config.section, sesskey: config.sesskey, apiUrl: config.apiUrl }}
        aoFechar={fecharQuestionarios} />
{/if}

{#if exploradorAberto}
    <ExploradorFormacao
        config={{ section: config.section, sesskey: config.sesskey, apiUrl: config.apiUrl }}
        aoFechar={fecharExplorador} />
{/if}

<ToastStack bind:this={toasts} />

<style>
    /* Atalhos em três grupos: os relatórios de leitura, as telas de Análise e
       as de Arquivo, separados por divisor horizontal (§6). */
    .gs-atalhos-grupos {
        flex-direction: column;
        gap: 1rem;
    }
    .gs-atalhos-grupo {
        display: flex;
        flex-wrap: wrap;
        justify-content: center;
        gap: 1.25rem;
    }
    .gs-atalhos-divisor {
        width: 100%;
        margin: 0;
        border: 0;
        border-top: 1px solid var(--color-base-300);
    }

    /* Divisor entre os atalhos (acima) e o card do Dashboard (abaixo). */
    .gs-divisor {
        width: 100%;
        margin: 0;
        border: 0;
        border-top: 1px solid var(--color-base-300);
    }

    /* Página de Relatório detalhado (§1): a sidebar das seções fica à esquerda e o
       conteúdo à direita, na mesma página do Dashboard — sem camada nem fundo. */
    .gs-detalhado {
        display: grid;
        grid-template-columns: 15rem minmax(0, 1fr);
        gap: 1rem;
        align-items: start;
    }

    .gs-detalhado-menu {
        display: grid;
        gap: 0.75rem;
        min-width: 0;
    }

    .gs-detalhado-grupo {
        display: grid;
        gap: 0.3rem;
        min-width: 0;
    }

    .gs-detalhado-titulo {
        margin: 0;
        font-size: 0.78rem;
        font-weight: 650;
        letter-spacing: 0.03em;
        text-transform: uppercase;
        color: var(--sys-muted);
    }

    /* Item da sidebar: botão de largura inteira, texto à esquerda. */
    .gs-detalhado-item {
        width: 100%;
        justify-content: flex-start;
        text-align: left;
    }

    .gs-detalhado-corpo {
        display: grid;
        gap: 0.75rem;
        min-width: 0;
    }

    .gs-detalhado-acoes {
        display: flex;
        flex-wrap: wrap;
        justify-content: flex-end;
        gap: 0.6rem;
    }

    /* Relatório da modalidade: cabeçalho e conteúdo no lugar do modal antigo. */
    .gs-painel-relatorio {
        display: grid;
        gap: 1rem;
        min-width: 0;
    }

    @media (max-width: 900px) {
        .gs-detalhado {
            grid-template-columns: minmax(0, 1fr);
        }
    }

    .gs-relatorio {
        display: flex;
        flex-direction: column;
        gap: 1rem;
    }

    .gs-barra {
        display: flex;
        align-items: flex-end;
        justify-content: space-between;
        gap: 0.75rem;
        flex-wrap: wrap;
    }

    /* Enquete, informe e publicação têm muitos filtros: alinhar à esquerda. */
    .gs-barra-ampla {
        justify-content: flex-start;
    }

    .gs-barra-datas {
        display: flex;
        gap: 0.35rem;
    }

    .gs-barra-datas .sys-input {
        width: 9.5rem;
    }

    .gs-filtro-busca {
        flex: 1 1 14rem;
        min-width: 12rem;
    }

    .gs-filtro-numero .sys-input {
        width: 7rem;
    }

    .gs-filtro-busca .sys-input {
        width: 100%;
    }

    .gs-kpis {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(11rem, 1fr));
        gap: 0.75rem;
    }

    .gs-kpis .sys-card-body {
        display: flex;
        flex-direction: column;
        gap: 0.15rem;
    }

    .gs-kpi-rotulo {
        margin: 0;
        font-size: 0.78rem;
        color: var(--sys-muted);
    }

    .gs-kpi-valor {
        margin: 0;
        font-size: 1.6rem;
        font-weight: 700;
        font-variant-numeric: tabular-nums;
        color: var(--sys-texto);
        line-height: 1.1;
    }

    .gs-kpi-nota {
        margin: 0;
        font-size: 0.72rem;
    }

    .gs-graficos {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(15rem, 1fr));
        gap: 0.75rem;
    }

    .gs-grafico-titulo {
        margin: 0 0 0.6rem;
        font-size: 0.9rem;
        font-weight: 650;
        color: var(--sys-texto);
    }

    .gs-grafico-nota {
        margin: 0.5rem 0 0;
        font-size: 0.72rem;
    }

    .gs-donut-area {
        display: flex;
        align-items: center;
        gap: 0.9rem;
        flex-wrap: wrap;
    }

    .gs-donut {
        position: relative;
        flex: 0 0 auto;
        width: 6.5rem;
        height: 6.5rem;
        border-radius: 50%;
        display: grid;
        place-items: center;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }

    .gs-donut::after {
        content: '';
        position: absolute;
        inset: 22%;
        border-radius: 50%;
        background: var(--sys-superficie);
    }

    .gs-donut-centro {
        position: relative;
        z-index: 1;
        display: flex;
        flex-direction: column;
        align-items: center;
        line-height: 1.05;
        font-size: 0.68rem;
        text-align: center;
    }

    .gs-legenda {
        list-style: none;
        margin: 0;
        padding: 0;
        flex: 1 1 7rem;
        min-width: 0;
        display: flex;
        flex-direction: column;
        gap: 0.25rem;
        font-size: 0.75rem;
    }

    .gs-legenda-cor {
        width: 0.6rem;
        height: 0.6rem;
        border-radius: 0.15rem;
    }

    .gs-legenda-rotulo {
        overflow-wrap: anywhere;
    }

    .gs-legenda-total {
        font-variant-numeric: tabular-nums;
        color: var(--sys-muted);
    }

    .gs-colunas {
        list-style: none;
        margin: 0;
        padding: 0;
        display: grid;
        grid-auto-flow: column;
        grid-auto-columns: 1fr;
        gap: 0.4rem;
        height: 7rem;
    }

    .gs-coluna-trilho {
        display: flex;
        align-items: flex-end;
        justify-self: stretch;
        height: 100%;
        border-radius: var(--sys-raio);
        background: color-mix(in oklab, var(--sys-dark) 6%, transparent);
    }

    .gs-coluna {
        display: block;
        width: 100%;
        min-height: 0.15rem;
        border-radius: var(--sys-raio);
        background: var(--sys-brand);
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }

    .gs-coluna-total {
        font-weight: 650;
        color: var(--sys-texto);
        font-variant-numeric: tabular-nums;
    }

    .gs-coluna-rotulo {
        text-transform: uppercase;
        letter-spacing: 0.02em;
        font-size: 0.62rem;
    }

    .gs-enquetes-nota {
        margin: -0.25rem 0 0.6rem;
        font-size: 0.78rem;
    }

    .gs-progresso {
        display: flex;
        flex-direction: column;
        gap: 0.2rem;
        min-width: 11rem;
    }

    .gs-progresso-topo {
        display: flex;
        justify-content: space-between;
        gap: 0.5rem;
        font-size: 0.72rem;
        font-weight: 600;
        color: var(--sys-texto);
    }

    /* Faixa semafórica da taxa de resposta: verde, amarelo e vermelho do tema. */
    .gs-taxa-alta {
        color: var(--color-success);
        font-weight: 650;
    }

    .gs-taxa-media {
        color: var(--color-warning);
        font-weight: 650;
    }

    .gs-taxa-baixa {
        color: var(--color-error);
        font-weight: 650;
    }

    /* A mesma faixa colore o preenchimento da barra de progresso. */
    .gs-barra-preenchida.gs-taxa-alta {
        background: var(--color-success);
    }

    .gs-barra-preenchida.gs-taxa-media {
        background: var(--color-warning);
    }

    .gs-barra-preenchida.gs-taxa-baixa {
        background: var(--color-error);
    }

    .gs-detalhe-enquete {
        margin: 0 0 0.75rem;
        font-size: 0.82rem;
    }

    /* Indicadores dentro do drawer: cards um pouco mais compactos. */
    .gs-kpis-enquete .gs-kpi-valor {
        font-size: 1.35rem;
    }

    .gs-donut-pergunta {
        margin-top: 0.5rem;
    }

    .gs-anexo-selo {
        display: inline-flex;
        color: var(--sys-brand);
    }

    .gs-anexo-selo svg {
        width: 1.05rem;
        height: 1.05rem;
        fill: none;
        stroke: currentColor;
        stroke-width: 2;
        stroke-linecap: round;
        stroke-linejoin: round;
    }

    .gs-estatisticas dd.gs-metrica-texto {
        font-size: 0.9rem;
        line-height: 1.3;
    }

    .gs-relatorio-tabela {
        overflow-x: auto;
    }

    .gs-relatorio-meta {
        display: flex;
        flex-wrap: wrap;
        gap: 0.25rem 0.6rem;
        margin: 0.15rem 0 0;
        color: var(--sys-muted);
        font-size: 0.78rem;
    }

    /* Descrição longa dentro da célula: uma linha com reticências, para a
       tabela não esticar a coluna. */
    .gs-texto-corte {
        display: block;
        min-width: 0;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .gs-oculto {
        position: absolute;
        width: 1px;
        height: 1px;
        margin: -1px;
        padding: 0;
        overflow: hidden;
        clip: rect(0 0 0 0);
        white-space: nowrap;
        border: 0;
    }

    .gs-numero {
        text-align: right;
        white-space: nowrap;
    }

    .gs-linha-ativa {
        background: color-mix(in oklab, var(--sys-acento) 8%, transparent);
    }

    .gs-resultados {
        display: flex;
        flex-direction: column;
        gap: 1rem;
    }

    .gs-acoes-impressao {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: flex-end;
        gap: 0.5rem;
    }

    /* Filtro rápido de presença: um grupo de botões à esquerda da busca. */
    .gs-filtros-presenca {
        display: flex;
        flex-wrap: wrap;
        gap: 0.35rem;
        margin-right: auto;
    }

    .gs-estatisticas,
    .gs-informe-dados {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(8rem, 1fr));
        gap: 0.6rem;
        margin: 0;
    }
    .gs-informe-dados > div {
        padding: 0.65rem 0.75rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-superficie);
    }
    .gs-informe-dados dt {
        color: var(--sys-muted);
        font-size: 0.75rem;
    }
    .gs-informe-dados dd {
        margin: 0.15rem 0 0;
        font-weight: 600;
        color: var(--sys-texto);
    }
    .gs-informe-descricao,
    .gs-campo-valor,
    .gs-publicacao-texto {
        margin: 0;
        white-space: pre-wrap;
    }
    .gs-publicacao-texto {
        padding: 0.65rem 0.75rem;
        border: 1px solid var(--color-base-300);
        border-left: 3px solid var(--sys-acento);
        border-radius: var(--sys-raio);
        background: var(--sys-superficie);
    }
    .gs-lista-eventos {
        list-style: none;
        margin: 0;
        padding: 0;
        display: grid;
        gap: 0.4rem;
    }
    .gs-lista-eventos > li {
        display: flex;
        flex-wrap: wrap;
        justify-content: space-between;
        gap: 0.5rem;
        padding: 0.5rem 0.6rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-superficie);
    }

    .gs-estatisticas > div {
        padding: 0.65rem 0.75rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-superficie);
    }

    .gs-estatisticas dt {
        color: var(--sys-muted);
        font-size: 0.75rem;
    }

    .gs-estatisticas dd {
        margin: 0.15rem 0 0;
        font-size: 1.35rem;
        font-weight: 650;
        color: var(--sys-texto);
    }

    .gs-bloco {
        display: flex;
        flex-direction: column;
        gap: 0.6rem;
    }

    .gs-bloco h4 {
        margin: 0;
        font-size: 0.95rem;
        font-weight: 650;
    }

    .gs-parecer {
        padding: 0.65rem 0.75rem;
        border: 1px solid var(--color-base-300);
        border-left: 3px solid var(--sys-acento);
        border-radius: var(--sys-raio);
        background: var(--sys-superficie);
    }

    .gs-parecer-texto {
        margin: 0 0 0.35rem;
        white-space: pre-wrap;
    }

    .gs-parecer-form {
        display: flex;
        flex-direction: column;
        gap: 0.5rem;
    }

    .gs-pergunta {
        padding: 0.75rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-superficie);
        display: flex;
        flex-direction: column;
        gap: 0.5rem;
    }

    .gs-pergunta header {
        display: flex;
        justify-content: space-between;
        gap: 0.5rem;
        align-items: flex-start;
    }

    .gs-pergunta h5 {
        margin: 0;
        font-size: 0.9rem;
        font-weight: 650;
    }

    .gs-pergunta p {
        margin: 0;
    }

    .gs-barras {
        list-style: none;
        margin: 0;
        padding: 0;
        display: flex;
        flex-direction: column;
        gap: 0.35rem;
    }

    .gs-barras li {
        display: grid;
        grid-template-columns: minmax(6rem, 12rem) minmax(0, 1fr) auto;
        gap: 0.5rem;
        align-items: center;
        font-size: 0.82rem;
    }

    .gs-barra-rotulo {
        overflow-wrap: anywhere;
    }

    .gs-barra-trilho {
        display: block;
        height: 0.7rem;
        border-radius: 999px;
        background: color-mix(in oklab, var(--sys-dark) 10%, transparent);
        overflow: hidden;
    }

    .gs-barra-preenchida {
        display: block;
        height: 100%;
        min-width: 0.15rem;
        border-radius: 999px;
        background: var(--sys-acento);
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }

    .gs-barra-total {
        white-space: nowrap;
        font-variant-numeric: tabular-nums;
    }

    /* Contagem de eventos dentro do dia do calendário da programação. */
    .gs-dia-contagem {
        position: absolute;
        top: 0.15rem;
        right: 0.2rem;
        min-width: 0.95rem;
        padding: 0 0.15rem;
        border-radius: 999px;
        background: var(--sys-acento);
        color: var(--sys-texto);
        font-size: 0.62rem;
        font-weight: 700;
        line-height: 0.95rem;
        text-align: center;
    }

    .gs-dia-contagem-ativa {
        background: var(--sys-superficie);
    }

    .gs-programacao-dia {
        padding: 0.7rem 0.8rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-superficie);
        margin-bottom: 0.5rem;
    }

    .gs-programacao-dia-cabecalho {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.5rem;
        margin-bottom: 0.4rem;
    }

    .gs-programacao-dia-cabecalho h5 {
        margin: 0;
        font-size: 0.85rem;
        font-weight: 650;
        color: var(--sys-texto);
    }

    .gs-programacao-eventos {
        list-style: none;
        margin: 0;
        padding: 0;
        display: flex;
        flex-direction: column;
        gap: 0.4rem;
    }

    .gs-programacao-eventos li {
        display: flex;
        gap: 0.6rem;
        align-items: flex-start;
        padding-left: 0.6rem;
        border-left: 3px solid color-mix(in oklab, var(--sys-brand) 40%, transparent);
        font-size: 0.85rem;
    }

    .gs-programacao-horario {
        white-space: nowrap;
        font-variant-numeric: tabular-nums;
        color: var(--sys-muted);
    }

    .gs-programacao-evento {
        display: flex;
        flex-direction: column;
        gap: 0.1rem;
        min-width: 0;
        overflow-wrap: anywhere;
    }

    /* Seções internas do detalhe do curso: navegação sem abas do Moodle. */
    .gs-secoes {
        display: flex;
        flex-wrap: wrap;
        gap: 0.4rem;
    }

    /* Variantes do daisyUI usam as variáveis do botão: mexer nelas evita
       perder a cor ativa para a regra do outline. */
    .gs-secao-ativa {
        --sys-btn-bg: var(--sys-dark);
        --sys-btn-fg: var(--color-primary-content);
        --sys-btn-border: var(--sys-dark);
        background: var(--sys-dark);
        border-color: var(--sys-dark);
        color: var(--color-primary-content);
    }

    .gs-curso-vinculos {
        display: flex;
        flex-wrap: wrap;
        gap: 0.3rem;
    }

    .gs-curso-avaliacao {
        margin-bottom: 0.5rem;
    }

    .gs-curso-avaliacao h5 {
        margin: 0;
        font-size: 0.9rem;
        font-weight: 650;
        color: var(--sys-texto);
    }

    .gs-curso-linha {
        margin: 0.25rem 0 0;
        font-size: 0.85rem;
    }

    .gs-curso-subtitulo {
        margin: 0.9rem 0 0.4rem;
        font-size: 0.85rem;
        font-weight: 650;
        color: var(--sys-texto);
    }

    .gs-curso-unidade {
        display: flex;
        flex-direction: column;
        gap: 0.35rem;
        padding: 0.6rem 0.7rem;
        border-radius: var(--sys-raio);
        background: color-mix(in oklab, var(--sys-dark) 4%, transparent);
    }

    .gs-curso-unidade h5 {
        margin: 0;
        font-size: 0.85rem;
        font-weight: 650;
        color: var(--sys-texto);
    }

    .gs-curso-rotulo {
        margin: 0.3rem 0 0;
        font-size: 0.78rem;
        font-weight: 650;
        color: var(--sys-muted);
    }

    .gs-curso-lista {
        margin: 0;
        padding-left: 1.1rem;
        font-size: 0.83rem;
    }

    /* Mapa curricular: unidade → pré-requisitos, sem grafo externo. */
    .gs-mapa {
        list-style: none;
        margin: 0;
        padding: 0;
        display: flex;
        flex-direction: column;
        gap: 0.4rem;
    }

    .gs-mapa li {
        display: grid;
        grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr);
        gap: 0.5rem;
        align-items: center;
        padding: 0.5rem 0.6rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-superficie);
        font-size: 0.83rem;
    }

    .gs-mapa-no {
        display: flex;
        flex-direction: column;
        gap: 0.1rem;
        min-width: 0;
        overflow-wrap: anywhere;
    }

    .gs-mapa-no .sys-muted {
        font-size: 0.72rem;
    }

    .gs-mapa-seta {
        color: var(--sys-muted);
    }

    .gs-mapa-prerequisitos {
        display: flex;
        flex-wrap: wrap;
        gap: 0.25rem;
        justify-content: flex-end;
    }

    @media (max-width: 600px) {
        .gs-mapa li {
            grid-template-columns: 1fr;
        }

        .gs-mapa-seta {
            display: none;
        }

        .gs-mapa-prerequisitos {
            justify-content: flex-start;
        }
    }

    .gs-textos {
        list-style: none;
        margin: 0;
        padding: 0;
        display: flex;
        flex-direction: column;
        gap: 0.45rem;
    }

    .gs-textos li {
        padding: 0.5rem 0.6rem;
        border-radius: var(--sys-raio);
        background: color-mix(in oklab, var(--sys-dark) 4%, transparent);
        font-size: 0.85rem;
    }

    .gs-textos p {
        margin: 0;
        white-space: pre-wrap;
    }

    .gs-auditoria-lista {
        list-style: none;
        margin: 0;
        padding: 0;
        display: flex;
        flex-direction: column;
        gap: 0.35rem;
        font-size: 0.82rem;
    }

    .gs-auditoria-lista li {
        display: grid;
        grid-template-columns: minmax(0, 1fr) auto;
        gap: 0.25rem 0.5rem;
        padding-bottom: 0.35rem;
        border-bottom: 1px dashed var(--color-base-300);
    }

    .gs-auditoria-descricao {
        grid-column: 1;
    }

    .gs-auditoria-lista code {
        grid-column: 2;
        grid-row: 1 / span 2;
        align-self: center;
        font-size: 0.72rem;
        color: var(--sys-muted);
    }

    .gs-detalhe-itens {
        margin: 0;
        padding-left: 1.1rem;
        display: flex;
        flex-direction: column;
        gap: 0.6rem;
    }

    .gs-detalhe-pergunta {
        margin: 0;
        font-weight: 600;
        font-size: 0.85rem;
    }

    .gs-detalhe-resposta {
        margin: 0.15rem 0 0;
        white-space: pre-wrap;
        color: var(--sys-muted);
        font-size: 0.85rem;
    }

    @media print {
        :global(body *) {
            visibility: hidden;
        }

        .gs-relatorio-impressao,
        .gs-relatorio-impressao * {
            visibility: visible;
        }

        .gs-relatorio-impressao {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            padding: 0;
            border-top: 0;
        }

        .gs-acoes-impressao,
        .gs-parecer-form {
            display: none !important;
        }

        .sys-drawer,
        .sys-drawer-direita,
        .sys-drawer-corpo,
        .gs-drawer-corpo {
            position: static;
            display: block;
            width: auto;
            max-height: none;
            overflow: visible;
            padding: 0;
            box-shadow: none;
        }
    }
</style>
