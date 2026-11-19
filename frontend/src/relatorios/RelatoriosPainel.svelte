<script lang="ts">
    import { BottomNav, BottomNavItem, Table, TableBodyRow } from 'flowbite-svelte';
    import ReprogramacaoEvento from '../lib/ReprogramacaoEvento.svelte';
    import { ArchiveOutline, UserOutline, FilePdfOutline, BookOutline, BrainOutline, BullhornOutline, CalendarWeekOutline, ClipboardCheckOutline, ClipboardListOutline, FileLinesOutline, GraduationCapOutline, GridOutline, ListOutline, SchoolOutline, ShareNodesOutline, UserGraduateOutline } from 'flowbite-svelte-icons';
    /**
     * Relatório da gestão acadêmica (somente leitura).
     *
     * A tela cobre a modalidade de enquetes do gestaoacademica: filtro por
     * situação, estatísticas, gráfico
     * por tipo de questão, respostas de texto, pareceres, exportação CSV,
     * impressão/PDF e trilha de auditoria. Arquivar e excluir continuam nas seções
     * próprias (Arquivo e Gestão de serviços).
     */
    import { onMount, tick, untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import { baixarCsv } from '../lib/csv';
    import { dica } from '../lib/dica';
    import IconeInforme from '../lib/IconeInforme.svelte';
    import IconePublicacao from '../lib/IconePublicacao.svelte';
    import { passosDoFluxo, rotuloSituacaoEtapa, rotuloTipoEtapa } from '../lib/fluxo';
    import ToastStack from '../lib/ToastStack.svelte';
    import TarefasAviso from './paineis/TarefasAviso.svelte';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    // Análise e Arquivo moram no Relatório: os atalhos abrem os mesmos apps das
    // seções antigas, embutidos nesta página (§1).
    import AnalisesEnquete from '../analises/AnalisesEnquete.svelte';
    import ArquivoEnquete from '../arquivo/ArquivoEnquete.svelte';
    import ChecklistInforme from '../lib/ChecklistInforme.svelte';
    import { linhaSecundaria } from '../lib/registros';
    // Filtro por coluna: a mesma comparação (sem acento e sem caixa) das listas
    // de cadastrados da Gestão.
    import { casaFiltro } from '../lib/filtros';
    // Rótulo dos perfis que veem o aviso no Avisos (mesma regra da Gestão).
    import { rotuloPerfis } from '../lib/publicacao';
    import type { ItemChecklistInforme, Reprogramacao } from '../lib/types';
    import { SEM_DATA, dataCurta, dataHora as data, horaCurta, mesAno } from '../lib/datas';
    import CalendarioMes from '../lib/CalendarioMes.svelte';
    // Cálculos de período e de tempo decorrido dos relatórios (compartilhados
    // com os painéis por modalidade).
    import { DIA_SEGUNDOS, MESES_CURTOS, diasEntre, fimDoDia, inicioDoDia,
        media, nomeEtapa, percentualConcluido, rotuloDias, rotuloVinculo, textoSemTags,
        tomVinculo } from './comum';
    // Tipo das linhas e os painéis por modalidade (§1): a lista de cada
    // modalidade é um componente próprio, não um bloco deste arquivo.
    import type { CursoListas, EtapaInforme, FiltroPdfListas, Parecer, ResumoCurso, ResumoDiario,
        ResumoEnquete, ResumoInforme, ResumoLista, ResumoProgramacao, ResumoPublicacao, SituacaoVinculo } from './tipos';
    import RelatorioPdfListas from './paineis/RelatorioPdfListas.svelte';
    import RelatorioDiscenteListas from './paineis/RelatorioDiscenteListas.svelte';
    import RelatorioUnidadeListas from './paineis/RelatorioUnidadeListas.svelte';
    import FichaPresencaPdf from './paineis/FichaPresencaPdf.svelte';
    import FichaDiarioPdf from './paineis/FichaDiarioPdf.svelte';
    import { montarFichasDiario } from './paineis/fichaDiario';
    import { montarFichas } from './paineis/fichaPresenca';
    import { antesDoCabecalho, portal } from '../lib/portal';
    import PainelEnquetes from './paineis/PainelEnquetes.svelte';
    import PainelProgramacao from './paineis/PainelProgramacao.svelte';
    import PainelCursos from './paineis/PainelCursos.svelte';
    import PainelInformes from './paineis/PainelInformes.svelte';
    import PainelPublicacoes from './paineis/PainelPublicacoes.svelte';
    import PainelListas from './paineis/PainelListas.svelte';
    import PainelDiarios from './paineis/PainelDiarios.svelte';
    import PainelRotinas from './paineis/PainelRotinas.svelte';
    import type { ResumoRotina } from './tipos';
    // Casca do cartão do Relatório: as listas de cada modalidade usam o mesmo
    // card com accordion dos demais cartões da página (§6).
    import Cartao from './paineis/Cartao.svelte';
    // KPIs e gráficos de cada modalidade (extraídos do bloco inline da vista
    // detalhada): o pai passa as contagens do filtro e recebe o clique do
    // gráfico pelo `abrirDetalheGrafico`.
    import KpisEnquetes from './paineis/KpisEnquetes.svelte';
    import KpisInformes from './paineis/KpisInformes.svelte';
    import KpisPublicacoes from './paineis/KpisPublicacoes.svelte';
    import KpisListas from './paineis/KpisListas.svelte';
    import KpisDiarios from './paineis/KpisDiarios.svelte';
    import KpisProgramacao from './paineis/KpisProgramacao.svelte';
    import KpisCursos from './paineis/KpisCursos.svelte';
    import Kpi from './paineis/Kpi.svelte';
    import AlertasGerenciais from './paineis/AlertasGerenciais.svelte';
    import IntegracaoProgramacaoDiario from './paineis/IntegracaoProgramacaoDiario.svelte';
    import PareceresFluxo from '../lib/detalhe/PareceresFluxo.svelte';
    import DetalheFluxo from '../lib/detalhe/DetalheFluxo.svelte';
    import DetalheEnquete from './paineis/DetalheEnquete.svelte';
    // O Painel cognitivo agora é embutido pelo Diagnóstico discente (um só item).
    // desempenho por função (neuro), a dificuldade dos itens (TRI) e o contexto
    // registrado no diário de instrução — AGENTS.md §16.
    // O Dashboard saiu da seção própria e virou card desta página, abaixo do
    // divisor que separa os atalhos (acima) do painel (abaixo) — AGENTS.md §1.
    import DashboardPainel from './dashboard/App.svelte';
    // Relatórios por estudante: cada atalho abre o seu drawer do assistente,
    // pelo canto esquerdo (§12).
    import NeuroRelatorio from './NeuroRelatorio.svelte';
    import HistoricoDiscente from './HistoricoDiscente.svelte';
    // Relatório docente: seção própria do Relatório detalhado (§1).
    import HistoricoDocente from './HistoricoDocente.svelte';
    // Diagnóstico discente: seção própria do Relatório detalhado (AGENTS.md §16).
    // Explorador de formação: atalho do cartão, no mesmo drawer do assistente.
    import ExploradorFormacao from './ExploradorFormacao.svelte';
import PieChart from '../lib/graficos/PieChart.svelte';
import BarChart from '../lib/graficos/BarChart.svelte';
import RadarChart from '../lib/graficos/RadarChart.svelte';
import DetalheGrafico from '../lib/graficos/DetalheGrafico.svelte';
import type { Fatia as FatiaPadrao, Barra as BarraPadrao, SerieRadar } from '../lib/graficos/types';
    import Selo from '../lib/ui/Selo.svelte';
    import { DIAS_SEMANA, chave, inicioDoMes, mesAnterior as mesAnteriorDe, mesSeguinte as mesSeguinteDe, montarCalendario, type Celula } from '../lib/calendario';
    import Alerta from '../lib/ui/Alerta.svelte';
    import PerfilAcesso from '../lib/PerfilAcesso.svelte';

    let { config }: { config: ConfigApp } = $props();

    // A Análise de itens (TRI) não tem painel nem item de sidebar: o modelo Rasch
    // é o motor do Perfil cognitivo, onde o ajuste depende dos b.
    type Secao = 'relatorios' | 'neuro' | 'explorador' | 'historico'
        | 'docente';
    type Filtro = 'todas' | 'ativas' | 'arquivadas';
    /** Cada atalho do cartão abre o relatório de uma modalidade. */
    type Modo = 'enquete' | 'informe' | 'lista_presenca' | 'diario' | 'rotina' | 'publicacao' | 'programacao' | 'curso';
    /** Modalidades com tela de Análise e de Arquivo. */
    type Modalidade = 'enquete' | 'informe' | 'publicacao' | 'lista_presenca' | 'diario';
    /** Seções internas do detalhe do curso acadêmico. */
    type SecaoCurso = 'resumo' | 'projeto' | 'curriculo' | 'unidades' | 'ementas' | 'avaliacoes'
        | 'perfil' | 'mapa';

    interface ItemResposta {
        ordem: number;
        tipo: string;
        enunciado: string;
        resposta: string;
        /** Peso do rótulo no Likert (5 = concordo totalmente). */
        peso?: number;
    }

    interface Resposta {
        id: number;
        enquete: { id: number; name: string; title: string };
        tipo: string;
        modalidade: string;
        /** Perfis que veem a modalidade na escolha (vazio = todos). */
        modalidadeperfis?: string[];
        anonima: boolean;
        usuario: string;
        timecreated: number;
        itens: ItemResposta[];
    }

    interface Distribuicao {
        rotulo: string;
        total: number;
        /** Peso do rótulo no Likert (5 = concordo totalmente, 1 = discordo totalmente). */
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
            title: string;
            anonima: boolean;
            tipo: string;
            modalidade: string;
            /** Perfis que veem a modalidade na escolha (vazio = todos). */
            modalidadeperfis?: string[];
            datainicio: number;
            datafim: number;
            timecreated: number;
            arquivadaem: number;
            arquivada: boolean;
            /** Quem encaminhou, no cabeçalho da impressão/PDF. */
            criadopor?: string;
            /** Subturmas de destino do encaminhamento. */
            subturmas?: string[];
        };
        estatisticas: { enviados: number; respondidos: number; pendentes: number; taxa: number };
        perguntas: PerguntaResultado[];
        /** Respostas individuais: o detalhe e a impressão mostram por respondente. */
        respostas?: {
            id: number;
            usuario: string;
            timecreated: number;
            itens: { ordem: number; tipo: string; enunciado: string; resposta: string }[];
        }[];
        pareceres: Parecer[];
        /** Quem arquivou, no card "Arquivada por" do detalhe de fluxo (§12). */
        arquivadapor?: string;
        /** Trilha de movimentações: o mesmo bloco da Análise, do Arquivo e da Caixa. */
        movimentos?: { id: number; origem: string | null; destino: string; timecreated: number }[];
    }

    /** Detalhe somente leitura da lista de presença ou do aviso. */
    interface RegistroRelatorio {
        enquete: {
            id: number;
            name: string;
            title: string;
            modalidade: 'lista_presenca' | 'diario' | 'publicacao';
            timecreated: number;
            arquivada: boolean;
            /** Data do arquivamento e quem arquivou (card "Arquivada por", §12). */
            arquivadaem?: number;
            arquivadapor?: string;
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
                /** Quem informa os motivos de ausência (a primeira tarefa do fluxo). */
                responsavelnome?: string;
                /** Docente designado que assina a lista e quem a encaminhou primeiro. */
                docentenome?: string;
                docenteausente?: number;
                acessoirregular?: number;
                presencadeturma?: number;
                /** Reprogramação: presença registrada para outra unidade do currículo. */
                reprogramacao?: number;
                unidadereprogramadanome?: string;
                encaminhadornome?: string;
                /** Assinatura: parecer da etapa do docente e data da conclusão. */
                assinatura?: {
                    docenteid: number;
                    docentenome: string;
                    docenteausente: number;
                    acessoirregular: number;
                    encaminhadorid: number;
                    encaminhadornome: string;
                    parecer: string;
                    data: number;
                };
                /** Turmas e subturmas dos discentes (ficha de faltas impressa). */
                turmas?: string[];
                subturmas?: string[];
                /** Diário de instrução: a mesma modalidade da lista, sem presença. */
                diario?: boolean;
                fatos?: { id: number; legendaid: number; name: string; sigla: string; title: string }[];
                /** Diário: ementas, conteúdos curriculares e metodologias escolhidos. */
                ementas?: { id: number; nome: string }[];
                conteudos?: { id: number; nome: string }[];
                metodologias?: { id: number; nome: string; sigla?: string }[];
            } | null;
            eventos: {
                id: number;
                nome: string;
                data: number;
                starttime: string;
                endtime: string;
                /** Unidades didáticas do evento (ids), resolvidas em `unidades`. */
                unidadeids?: number[];
                /** Diário: reprogramações das listas de presença no evento. */
                reprogramacoes?: Reprogramacao[];
            }[];
            alunos: {
                userid: number; nome: string; email: string; presenca: string; motivo: string;
                /** Sigla da legenda marcada como motivo de ausência. */
                motivosigla: string;
                /** Diário: observação do docente e fatos observados do discente. */
                observacao?: string;
                fatolegendaids?: number[];
                fatos?: string[];
                /** Siglas das legendas dos fatos observados, na ordem de `fatos`. */
                fatosiglas?: string[];
            }[];
        } | null;
        etapas: EtapaInforme[];
        etapaatual: EtapaInforme | null;
        pareceres: Parecer[];
        /** Check-list do aviso (modalidade do informe), somente leitura aqui. */
        checklist?: ItemChecklistInforme[];
        /** Modalidade de aviso e perfis que veem o post no Avisos (vazio = todos). */
        modalidadeaviso?: string;
        /** Perfis que veem a modalidade de aviso na escolha (vazio = todos). */
        modalidadeperfis?: string[];
        perfis?: string[];
        /** Unidades didáticas dos eventos da lista, pelo nome (impressão/PDF). */
        unidades?: { id: number; nome: string }[];
    }

    /** Resultado consolidado de um informe no drawer da direita. */
    interface RelatorioInforme {
        id: number;
        name: string;
        title: string;
        tipo: string;
        /** Encaminhado "Fora do fluxo": sem etapas, com acompanhante (§11). */
        semfluxo?: boolean;
        acompanhante?: string;
        arquivado: boolean;
        timecreated: number;
        arquivadaem?: number;
        arquivadapor?: string;
        criadopor?: string;
        etapas: EtapaInforme[];
        etapaatual: EtapaInforme | null;
        pareceres: Parecer[];
        arquivo?: { nome: string; tamanho: number; url: string } | null;
        /** Modalidade escolhida e check-list do snapshot (somente leitura no relatório). */
        modalidadenome?: string;
        checklist?: ItemChecklistInforme[];
        /** Modalidade de informe e áreas de texto preenchidas. */
        modalidadetextonome?: string;
        /** Perfis que veem a modalidade de informe na escolha (vazio = todos). */
        modalidadeperfis?: string[];
        campos?: {
            ordem: number;
            nome: string;
            valor: string;
            /** Quem preencheu o campo (acompanhante ou quem encaminhou). */
            preenchidopor?: string;
        }[];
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
        /** Reprogramações das listas de presença no evento. */
        reprogramacoes?: Reprogramacao[];
    }

    /** Detalhe da programação: dias com eventos, unidades e métricas. */
    interface DetalheProgramacaoRelatorio {
        id: number;
        agenda: { id: number; name: string; title: string };
        modalidade: { id: number; name: string; title: string };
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

    /** Ementa com a descrição, como na etapa Ementa. */
    interface EmentaDoCurso {
        id: number;
        title: string;
        description: string;
    }

    /** Conteúdo curricular com Te/Pr, tipos fixos e competências. */
    interface ConteudoDoCurso {
        id: number;
        title: string;
        description: string;
        teoria: boolean;
        pratica: boolean;
        tiposconteudo: string[];
        competencias: string[];
    }

    /** Unidade didática dentro do currículo do curso, com o detalhe pedagógico. */
    interface UnidadeDoCurso {
        id: number;
        unidadecurricularid: number;
        unidadecurricularnome: string;
        unidadecode: string;
        unidadesigla: string;
        unidadedescricao: string;
        campoid: number;
        campo: string;
        tiponome: string;
        cargahoraria: number;
        modulonome: string;
        periodonome: string;
        courseids: number[];
        cursos: string[];
        prerequisitoids: number[];
        prerequisitos: string[];
        ementas: string[];
        ementasdetalhe: EmentaDoCurso[];
        conteudos: string[];
        conteudosdetalhe: ConteudoDoCurso[];
        competencias: string[];
    }

    /** Avaliação ligada às unidades do currículo. */
    interface AvaliacaoDoCurso {
        id: number;
        name: string;
        title: string;
        sigla: string;
        description: string;
        tipos: string[];
        unidades: string[];
        ementas: string[];
        quizzes: string[];
        courseids: number[];
    }

    /** Detalhe somente leitura do curso acadêmico. */
    interface DetalheCursoRelatorio {
        id: number;
        name: string;
        title: string;
        tiponome: string;
        timecreated: number;
        timemodified: number;
        totalvinculos: number;
        situacaovinculo: SituacaoVinculo;
        projeto: {
            id: number;
            name: string;
            title: string;
            description: string;
            sigla: string;
            frequencia: number;
            regranota: { tipoid: number; peso: number; nome: string }[];
            curriculoid: number;
            curriculonome: string;
            perfilid: number;
            perfilnome: string;
            timecreated: number;
            timemodified: number;
        } | null;
        curriculo: {
            id: number;
            name: string;
            title: string;
            description: string;
            datainicio: number;
        } | null;
        perfil: { id: number; name: string; title: string } | null;
        turmas: string[];
        especialidades: string[];
        vinculosuc: UnidadeDoCurso[];
        avaliacoes: AvaliacaoDoCurso[];
        totalunidades: number;
        cargahorariatotal: number;
        totalavaliacoes: number;
        /** Percentual dos conteúdos do currículo por natureza e por tipo. */
        percentuais: {
            total: number;
            teoricos: number;
            praticos: number;
            teoricospraticos: number;
            semnatureza: number;
            conceituais: number;
            procedimentais: number;
            atitudinais: number;
            semtipo: number;
            teoricospercentual: number;
            praticospercentual: number;
            teoricospraticospercentual: number;
            semnaturezapercentual: number;
            conceituaispercentual: number;
            procedimentaispercentual: number;
            atitudinaispercentual: number;
            semtipopercentual: number;
        };
    }

    interface RegistroAuditoria {
        id: number;
        action: string;
        /** Texto do registro da trilha (§10). */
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

    let secaoAtiva = $state<Secao>(
        untrack(() => (podeChaveReport('rel_dashboard') ? 'relatorios' : 'historico')),
    );
    /**
     * Estudante + função que o card de indício do Painel cognitivo mandou
     * investigar: o Perfil cognitivo monta já neles e abre o
     * drill-down de evidências.
     */
    // Página do Relatório: duas vistas no mesmo endereço — o Dashboard (padrão) e
    // o Relatório detalhado, com a sidebar das seções (§1). O `?modo=...` do
    // atalho abre direto no detalhado.
    let vista = $state<'dashboard' | 'detalhado'>(
        untrack(() => (config.modoInicial || !podeChaveReport('rel_dashboard') ? 'detalhado' : 'dashboard')),
    );
    // App de Análise/Arquivo embutido na página: `null` quando não é a vez dele.
    let analiseAlvo = $state<Modalidade | null>(null);
    let arquivoAlvo = $state<Modalidade | null>(null);
    // O diário de instrução usa a modalidade da lista de presença: estas marcas
    // separam as seções próprias dele das da lista na mesma modalidade (§1).
    let analiseDiario = $state(false);
    let arquivoDiario = $state(false);
    // Diário de rotina: a Análise/Arquivo abre como a do diário, na variante `rotina`.
    let analiseRotina = $state(false);
    let arquivoRotina = $state(false);
    let rotinas = $state<ResumoRotina[]>([]);
    let erro = $state('');

    /** Refresco automático enquanto o relatório estiver aberto e a aba visível. */
    const INTERVALO_ATUALIZACAO = 10000;
    let atualizandoAutomatico = false;

    let respostas = $state<Resposta[]>([]);
    let resumo = $state<ResumoEnquete[]>([]);
    let informes = $state<ResumoInforme[]>([]);
    let listas = $state<ResumoLista[]>([]);
    let diarios = $state<ResumoDiario[]>([]);
    let publicacoes = $state<ResumoPublicacao[]>([]);
    let programacoes = $state<ResumoProgramacao[]>([]);
    let cursos = $state<ResumoCurso[]>([]);
    let filtro = $state<Filtro>('todas');
    /** Tipo do registro dentro do modo ativo (enquete, informe, lista ou aviso). */
    let filtroTipo = $state('todos');
    /** Filtros próprios do relatório de informe: período, anexo, etapa e busca. */
    let filtroDataInicio = $state('');
    let filtroDataFim = $state('');
    let filtroAnexo = $state<'todos' | 'com' | 'sem'>('todos');
    let filtroEtapa = $state('todas');
    let buscaInforme = $state('');
    /** Filtros próprios do relatório de avisos: período, texto, etapa e busca. */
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
    /**
     * Filtros por coluna da tabela "Listas de presença cadastradas".
     *
     * Ficam no pai porque a lista filtrada alimenta os KPIs, os gráficos, o CSV
     * e o PDF: filtrar só no painel deixaria esses números sobre outro conjunto.
     */
    let filtroColunasListas = $state({
        lista: '',
        curso: '',
        criada: '',
        eventos: '',
        discentes: '',
        progresso: '',
        tempo: '',
        situacao: '',
    });
    let buscaLista = $state('');
    /** Filtros próprios do relatório de diários: período, mínimos, etapa e busca. */
    let filtroDiarioInicio = $state('');
    let filtroDiarioFim = $state('');
    let filtroDiarioEtapa = $state('todas');
    let filtroDiarioEstudantes = $state(0);
    let filtroDiarioEventos = $state(0);
    let buscaDiario = $state('');
    /** Filtro de presença e busca dos discentes no detalhe da lista. */
    let filtroPresenca = $state<'todos' | 'presente' | 'ausente' | 'motivo'>('todos');
    let buscaAluno = $state('');
    /** Filtros próprios do relatório de programação: agenda, modalidade, período e busca. */
    let filtroProgramacaoAgenda = $state(0);
    let filtroProgramacaoModalidade = $state(0);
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
    /** Unidade didática expandida na seção Unidades. */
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
    /** Relatório de enquetes: só as enquetes cuja etapa atual é tarefa do usuário. */
    let filtroMinhaTarefa = $state<'todas' | 'minha'>('todas');
    /** Modalidade da enquete: o CSV de várias enquetes só funciona com a mesma modalidade. */
    let filtroEnqueteModalidade = $state(0);
    let buscaEnquete = $state('');
    /** Enquetes marcadas para a exportação em CSV (mesma modalidade). */
    let enquetesSelecionadas = $state<number[]>([]);
    /** Seleção de linhas dos relatórios de modalidade: o CSV leva o que está marcado. */
    let informesSelecionados = $state<number[]>([]);
    let listasSelecionadas = $state<number[]>([]);
    let diariosSelecionados = $state<number[]>([]);
    let publicacoesSelecionadas = $state<number[]>([]);
    let programacoesSelecionadas = $state<number[]>([]);
    /**
     * Atalho que abriu o drawer: cada modalidade tem o seu relatório.
     *
     * O Dashboard chega com ?modo=... na página, e a primeira renderização já
     * abre a modalidade pedida (o valor vem validado pelo PHP).
     */
    let modo = $state<Modo>(untrack(() => (config.modoInicial as Modo) ?? 'enquete'));

    // Cards do Relatório de enquetes — Análise, Arquivo, Indicadores (filtros,
    // KPIs e gráficos) e Cadastrados — abrem logo abaixo do cabeçalho, **um de
    // cada vez**: clicar num botão abre o card dele e fecha o que estava aberto;
    // clicar de novo no botão marcado fecha o card (§1). O botão do card aberto
    // fica marcado (variante primária + `aria-pressed`).
    type CardEnquete = 'analise' | 'arquivo' | 'tarefas' | 'indicadores' | 'cadastrados' | 'pdf';
    let cardEnquete = $state<CardEnquete | null>(null);
    let analiseEnqueteAberta = $derived(cardEnquete === 'analise');
    let arquivoEnqueteAberto = $derived(cardEnquete === 'arquivo');
    let indicadoresAbertos = $derived(cardEnquete === 'indicadores');
    let cadastradosAbertos = $derived(cardEnquete === 'cadastrados');
    // Relatório de avisos: Análise e Arquivo numa tabela só, com filtro de situação.
    let tarefasAbertas = $derived(cardEnquete === 'tarefas');
    // "Relatório em PDF" (lista de presença e diário), depois de Cadastrados.
    let pdfAberto = $derived(cardEnquete === 'pdf');
    // O accordion interno dos indicadores abre junto, para o clique no botão já
    // revelar os filtros, os KPIs e os gráficos.
    let acordeaoIndicadores = $state(false);
    // Registro em que a Análise/o Arquivo abrem (0 = lista do app).
    let analiseEnqueteRegistro = $state(0);
    let arquivoEnqueteRegistro = $state(0);

    // O mesmo comportamento vale para o Relatório de informes; trocar de
    // modalidade fecha o card aberto.
    const MODOS_CARDS: Modo[] = ['enquete', 'informe', 'publicacao', 'diario', 'curso', 'lista_presenca', 'programacao'];
    let modoComCards = $derived(MODOS_CARDS.includes(modo));
    // Relatórios sem o card do cabeçalho (título da modalidade): só a bottom
    // navigation fica, sem a moldura do card.
    const MODOS_SEM_CABECALHO: Modo[] = ['enquete', 'informe', 'diario', 'curso', 'programacao', 'publicacao',
        'lista_presenca'];
    let semCartaoCabecalho = $derived(MODOS_SEM_CABECALHO.includes(modo));
    $effect(() => {
        void modo;
        untrack(() => {
            cardEnquete = null;
        });
    });

    // Colunas da bottom navigation: uma por item visível. Nomes literais para
    // o Tailwind gerar as classes.
    const COLUNAS_BOTTOM_NAV = ['grid-cols-2', 'grid-cols-3', 'grid-cols-4', 'grid-cols-5', 'grid-cols-6'];
    // No relatório de avisos a Análise e o Arquivo são um item só (a tabela única).
    let colunasBottomNav = $derived(
        COLUNAS_BOTTOM_NAV[modo === 'publicacao'
            ? (podeAnalisar || podeArquivar ? 1 : 0)
            : (podeAnalisar ? 1 : 0) + (podeArquivar ? 1 : 0)
                + (modo === 'lista_presenca' || modo === 'diario' ? 1 : 0)]);

    function alternarCardEnquete(card: CardEnquete): void {
        cardEnquete = cardEnquete === card ? null : card;
        if (cardEnquete === 'indicadores') {
            acordeaoIndicadores = true;
        }
        if (cardEnquete === 'analise') {
            analiseEnqueteRegistro = 0;
        }
        if (cardEnquete === 'arquivo') {
            arquivoEnqueteRegistro = 0;
        }
    }

    function alternarIndicadores(): void {
        alternarCardEnquete('indicadores');
    }

    function alternarAnaliseEnquete(): void {
        alternarCardEnquete('analise');
    }

    function alternarArquivoEnquete(): void {
        alternarCardEnquete('arquivo');
    }

    function alternarTarefas(): void {
        alternarCardEnquete('tarefas');
    }

    function alternarCadastrados(): void {
        alternarCardEnquete('cadastrados');
    }

    function alternarPdf(): void {
        alternarCardEnquete('pdf');
    }

    // Card Relatório em PDF da lista de presença: "Relatório por dia" (fichas de
    // presença à instrução, o formulário de sempre) ou "Relatório por discente".
    let tipoPdfLista = $state<'dia' | 'discente' | 'unidade' | 'docente'>('dia');

    /** Analisar/Arquivar da linha: abre o card já no registro (fecha os demais). */
    async function abrirAnaliseEnqueteNoRelatorio(enqueteid: number): Promise<void> {
        analiseEnqueteRegistro = enqueteid;
        cardEnquete = 'analise';
        await tick();
        document.getElementById('gs-enquete-analise')?.scrollIntoView({ block: 'start' });
    }

    async function abrirArquivoEnqueteNoRelatorio(enqueteid: number): Promise<void> {
        arquivoEnqueteRegistro = enqueteid;
        cardEnquete = 'arquivo';
        await tick();
        document.getElementById('gs-enquete-arquivo')?.scrollIntoView({ block: 'start' });
    }

    let enqueteAbertaId = $state<number | null>(null);
    let relatorio = $state<Relatorio | null>(null);
    let carregandoRelatorio = $state(false);
    let erroRelatorio = $state('');
    // Detalhe do informe: mesma coluna da direita, com os dados do informe_detalhar.
    let informeAbertoId = $state<number | null>(null);
    let relatorioInforme = $state<RelatorioInforme | null>(null);
    let carregandoInforme = $state(false);
    let erroInforme = $state('');
    // Lista de presença e aviso: detalhe pelo relatorio_registro.
    let registroAbertoId = $state<number | null>(null);
    let registro = $state<RegistroRelatorio | null>(null);
    let carregandoRegistro = $state(false);
    let erroRegistro = $state('');
    // PDF único das listas de presença (§1): o documento com as listas marcadas,
    // montado antes de abrir a caixa de impressão e descartado no `afterprint`.
    let listasImpressao = $state<RegistroRelatorio[]>([]);
    let preparandoImpressao = $state(false);
    let erroImpressao = $state('');
    // Card "Relatório em PDF": catálogo curso → unidades e o que foi escolhido
    // nele, repetido no cabeçalho do documento (nulo no Imprimir/PDF da lista).
    let listasCursos = $state<CursoListas[]>([]);
    // Mesmo catálogo para o "Relatório em PDF" dos diários de instrução.
    let diariosCursos = $state<CursoListas[]>([]);
    let filtroImpressao = $state<FiltroPdfListas | null>(null);
    // O "Relatório em PDF" em curso é o dos diários (modelo diarioInstrucaoPDF.odt)?
    let impressaoDiarios = $state(false);
    // Fichas de presença do "Relatório em PDF" (modelo listaPresencaPDF.odt):
    // uma por dia e agenda, montadas dos detalhes das listas escolhidas.
    let siglasUnidades = $derived(new Map([...listasCursos, ...diariosCursos].flatMap((curso) =>
        curso.unidades.map((unidade) => [unidade.id, unidade.sigla || unidade.nome] as [number, string]))));
    let fichasPdf = $derived(filtroImpressao && !impressaoDiarios
        ? montarFichas(listasImpressao, listas, siglasUnidades) : []);
    // Fichas do diário de instrução (modelo diarioInstrucaoPDF.odt), da mesma escolha.
    let fichasDiarioPdf = $derived(filtroImpressao && impressaoDiarios
        ? montarFichasDiario(listasImpressao, diarios, siglasUnidades) : []);
    let auditoria = $state<RegistroAuditoria[]>([]);
    let carregandoAuditoria = $state(false);

    let textoParecer = $state('');
    let salvandoParecer = $state(false);
    let erroParecer = $state('');

    let detalheId = $state<number | null>(null);
    let painelDetalhe = $state<HTMLElement>();
    /** Detalhes abertos na própria página (o Relatório não usa o drawer para eles). */
    // O componente declara `elemento` com fallback null e é bindável: iniciar
    // em undefined causa `props_invalid_value` ao montar o detalhe em Svelte 5.
    let painelEnqueteDetalhe = $state<HTMLElement | null>(null);
    let painelInformeDetalhe = $state<HTMLElement>();
    let painelRegistroDetalhe = $state<HTMLElement>();
    let painelCursoDetalhe = $state<HTMLElement | null>(null);
    let gatilho = $state<HTMLElement>();
    let detalheGatilho = $state<HTMLElement>();
    let toasts = $state<ReturnType<typeof ToastStack>>();
    // Perfis de acesso do usuário (§15): o card do topo mostra todos eles.
    let perfisAcesso = $derived(
        Array.isArray((config as unknown as { perfisAcesso?: string[] }).perfisAcesso)
            ? ((config as unknown as { perfisAcesso: string[] }).perfisAcesso)
            : [],
    );
    /** Gravar o parecer pede confirmação antes da chamada à API (AGENTS.md §9). */
    let confirmandoParecer = $state(false);

    /** Situação e tipo aplicados à lista de cada modalidade. */
    function passaNosFiltros(item: { arquivada: boolean; tipo: string }): boolean {
        const situacao = filtro === 'todas' ? true : filtro === 'arquivadas' ? item.arquivada : !item.arquivada;
        return situacao && (filtroTipo === 'todos' || item.tipo === filtroTipo);
    }

    /** Item da sidebar do Relatório detalhado: relatório de modalidade (`modo`) ou
     *  seção da página (`secao`). `separador` desenha o divisor do Dashboard antes
     *  do item. */
    type ItemSidebar = { rotulo: string; modo?: Modo; secao?: Secao; separador?: boolean };

    /** Ordem da sidebar (§1): relatórios de modalidade, programação e cursos,
     *  relatórios por estudante e os painéis de análise, cada bloco depois do
     *  mesmo divisor que separa o Dashboard dos relatórios. */
    const SIDEBAR_RELATORIO: ItemSidebar[] = [
        { modo: 'enquete', rotulo: 'Relatório de enquetes' },
        { modo: 'informe', rotulo: 'Relatório de formulários' },
        { modo: 'publicacao', rotulo: 'Relatório de avisos' },
        { modo: 'lista_presenca', rotulo: 'Relatório de listas de presença' },
        { modo: 'diario', rotulo: 'Relatório de diários de instrução' },
        { modo: 'rotina', rotulo: 'Relatório de diários de rotina' },
        { modo: 'programacao', rotulo: 'Relatório de programação', separador: true },
        { modo: 'curso', rotulo: 'Relatório de cursos' },
        { secao: 'historico', rotulo: 'Relatório discente', separador: true },
        { secao: 'docente', rotulo: 'Relatório docente' },
        { secao: 'explorador', rotulo: 'Explorador de formação' },
        { secao: 'neuro', rotulo: 'Perfil cognitivo', separador: true },
    ];

    // Contas de período e de tempo decorrido vêm de `relatorios/comum.ts`, as
    // mesmas dos painéis por modalidade.
    /** Identificador da etapa atual, usado pelos filtros de etapa. */
    function chaveEtapa(item: { etapaatual: EtapaInforme | null }): string {
        return item.etapaatual ? `etapa-${item.etapaatual.ordem}-${item.etapaatual.tipo}` : 'concluido';
    }

    /**
     * Janela de período dos relatórios: `de`/`até` vazios desligam o lado.
     * `exigirValor` reproduz a regra da enquete — sem a data do registro, ele não
     * entra quando a janela está preenchida.
     */
    function dentroDoPeriodo(ts: number, de: string, ate: string, exigirValor = false): boolean {
        const inicio = inicioDoDia(de);
        const fim = fimDoDia(ate);
        if (inicio !== null && ((exigirValor && !ts) || ts < inicio)) {
            return false;
        }
        if (fim !== null && ((exigirValor && !ts) || ts > fim)) {
            return false;
        }
        return true;
    }

    /** Busca única dos relatórios: termo vazio não filtra; senão procura no texto. */
    function contemTermo(termo: string, ...campos: (string | number | null | undefined)[]): boolean {
        const alvo = termo.trim().toLowerCase();
        return !alvo || campos.join(' ').toLowerCase().includes(alvo);
    }

    // Nome da etapa, percentual do fluxo e prévia do texto vêm de `comum.ts`,
    // compartilhados com os painéis por modalidade.

    /** Filtros do relatório de informe: período, anexo, etapa atual e busca. */
    function passaFiltrosInforme(informe: ResumoInforme, ignorarPeriodo = false): boolean {
        if (!passaNosFiltros(informe)) {
            return false;
        }
        if (!ignorarPeriodo && !dentroDoPeriodo(informe.timecreated, filtroDataInicio, filtroDataFim)) {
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
        return contemTermo(buscaInforme, informe.name, informe.title, informe.tipo);
    }

    /** Filtros do relatório de enquetes: janela, modalidade, anônima, taxa mínima e busca. */
    function passaFiltrosEnquete(enquete: ResumoEnquete, ignorarPeriodo = false): boolean {
        if (!passaNosFiltros(enquete)) {
            return false;
        }
        if (filtroEnqueteModalidade > 0 && enquete.modalidadeid !== filtroEnqueteModalidade) {
            return false;
        }
        // O período filtra pela janela da enquete (datainicio); enquete sem janela
        // não entra quando o filtro está preenchido.
        if (!ignorarPeriodo
                && !dentroDoPeriodo(enquete.datainicio, filtroEnqueteInicio, filtroEnqueteFim, true)) {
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
        // Filtro de tarefa: só as enquetes cuja etapa atual é do usuário logado.
        if (filtroMinhaTarefa === 'minha' && !enquete.minhaetapa) {
            return false;
        }
        return contemTermo(buscaEnquete, enquete.name, enquete.title, enquete.modalidade, enquete.tipo);
    }

    /**
     * Texto do aviso sem marcação, para a busca e a prévia da tabela.
     *
    /** Filtros do relatório de avisos: período, texto preenchido, etapa e busca. */
    function passaFiltrosPublicacao(publicacao: ResumoPublicacao, ignorarPeriodo = false): boolean {
        if (!passaNosFiltros(publicacao)) {
            return false;
        }
        if (!ignorarPeriodo
                && !dentroDoPeriodo(publicacao.timecreated, filtroPublicacaoInicio, filtroPublicacaoFim)) {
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
        return contemTermo(buscaPublicacao, publicacao.name, publicacao.title,
            publicacao.tipo, textoSemTags(publicacao.texto));
    }

    /** Filtros do relatório de listas: período, mínimos de discentes/eventos, etapa e busca. */
    function passaFiltrosLista(lista: ResumoLista, ignorarPeriodo = false): boolean {
        if (!passaNosFiltros(lista)) {
            return false;
        }
        if (!ignorarPeriodo && !dentroDoPeriodo(lista.timecreated, filtroListaInicio, filtroListaFim)) {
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
        if (!passaFiltrosColunasLista(lista)) {
            return false;
        }
        return contemTermo(buscaLista, lista.name, lista.title, lista.tipo);
    }

    /** Texto da coluna Lista de presença, o mesmo desenhado na célula. */
    function textoColunaLista(lista: ResumoLista): string {
        return [
            lista.name,
            lista.name !== lista.title ? lista.title : '',
            lista.tipo,
            lista.projeto,
            lista.responsavel ? `Docente designado: ${lista.responsavel}` : '',
        ].filter(Boolean).join(' · ');
    }

    /** Texto da coluna Progresso do fluxo, o mesmo desenhado na célula. */
    function textoColunaProgressoLista(lista: ResumoLista): string {
        return [
            nomeEtapa(lista.etapaatual),
            `${percentualConcluido(lista)}%`,
            `${lista.etapasconcluidas} de ${lista.etapastotal} etapas concluídas`,
            lista.etapaatual
                ? `com ${lista.etapaatual.usuario || `Usuário #${lista.etapaatual.userid}`}`
                : '',
        ].filter(Boolean).join(' · ');
    }

    /** Texto da coluna Tempo na etapa, o mesmo desenhado na célula. */
    function textoColunaTempoLista(lista: ResumoLista): string {
        if (lista.arquivada || lista.etapaatual === null) {
            return SEM_DATA;
        }
        return rotuloDias(diasEntre(lista.etapaemt, Math.floor(Date.now() / 1000)));
    }

    /** Filtros por coluna da tabela de listas de presença: casa com o texto da célula. */
    function passaFiltrosColunasLista(lista: ResumoLista): boolean {
        return casaFiltro(textoColunaLista(lista), filtroColunasListas.lista)
            && casaFiltro(lista.curso ?? '', filtroColunasListas.curso)
            && casaFiltro(data(lista.timecreated), filtroColunasListas.criada)
            && casaFiltro(String(lista.eventos), filtroColunasListas.eventos)
            && casaFiltro(String(lista.estudantes), filtroColunasListas.discentes)
            && casaFiltro(textoColunaProgressoLista(lista), filtroColunasListas.progresso)
            && casaFiltro(textoColunaTempoLista(lista), filtroColunasListas.tempo)
            && casaFiltro(lista.arquivada ? 'Arquivada' : 'Em andamento',
                filtroColunasListas.situacao);
    }

    /** Filtros do relatório de diários: período, mínimos de estudantes/eventos, etapa e busca. */
    function passaFiltrosDiario(diario: ResumoDiario, ignorarPeriodo = false): boolean {
        if (!passaNosFiltros(diario)) {
            return false;
        }
        if (!ignorarPeriodo && !dentroDoPeriodo(diario.timecreated, filtroDiarioInicio, filtroDiarioFim)) {
            return false;
        }
        if ((filtroDiarioEstudantes ?? 0) > 0 && diario.estudantes < filtroDiarioEstudantes) {
            return false;
        }
        if ((filtroDiarioEventos ?? 0) > 0 && diario.eventos < filtroDiarioEventos) {
            return false;
        }
        if (filtroDiarioEtapa !== 'todas' && chaveEtapa(diario) !== filtroDiarioEtapa) {
            return false;
        }
        return contemTermo(buscaDiario, diario.name, diario.title, diario.tipo);
    }

    // O `filter` passa o índice como segundo argumento; o wrapper evita que ele
    // caia no parâmetro `ignorarPeriodo` (que só a base de comparação usa).
    let filtradasEnquetes = $derived(resumo.filter((item) => passaFiltrosEnquete(item)));
    let filtradasInformes = $derived(informes.filter((item) => passaFiltrosInforme(item)));
    let filtradasListas = $derived(listas.filter((item) => passaFiltrosLista(item)));
    let filtradasDiarios = $derived(diarios.filter((item) => passaFiltrosDiario(item)));
    let filtradasPublicacoes = $derived(publicacoes.filter((item) => passaFiltrosPublicacao(item)));
    let filtradasProgramacoes = $derived(programacoes.filter((item) => passaFiltrosProgramacao(item)));
    let filtradasCursos = $derived(cursos.filter(passaFiltrosCurso));

    // Bases de comparação: preservam situação, tipo, busca e demais filtros,
    // mas removem apenas a janela temporal já existente em cada relatório.
    let baseComparacaoEnquetes = $derived(resumo.filter((item) => passaFiltrosEnquete(item, true)));
    let baseComparacaoInformes = $derived(informes.filter((item) => passaFiltrosInforme(item, true)));
    let baseComparacaoAvisos = $derived(publicacoes.filter((item) => passaFiltrosPublicacao(item, true)));
    let baseComparacaoListas = $derived(listas.filter((item) => passaFiltrosLista(item, true)));
    let baseComparacaoDiarios = $derived(diarios.filter((item) => passaFiltrosDiario(item, true)));
    let baseComparacaoProgramacao = $derived(programacoes.filter((item) => passaFiltrosProgramacao(item, true)));
    let baseComparacaoCursos = $derived(filtradasCursos);

    type AlertaGerencialItem = {
        id: string;
        titulo: string;
        descricao: string;
        severidade: 'critico' | 'atencao' | 'info';
        quantidade?: number;
        itens?: { nome: string; etapa: string; dias: number }[];
    };
    type GargaloGerencialItem = {
        etapa: string;
        quantidade: number;
        idadeMediaDias: number;
        maisAntigoDias: number;
    };

    /** Alertas explicáveis, derivados dos dados já carregados (sem alterar registros). */
    let analiseGerencial = $derived.by(() => {
        const agora = Math.floor(Date.now() / 1000);
        const alertas: AlertaGerencialItem[] = [];
        const gargalosMapa = new Map<string, number[]>();
        let registrosFluxo: Array<{
            id: number; name?: string; title?: string; arquivada?: boolean;
            timecreated?: number; etapaemt?: number;
            etapaatual?: EtapaInforme | null;
        }> = [];

        if (modo === 'enquete') registrosFluxo = filtradasEnquetes;
        else if (modo === 'informe') registrosFluxo = filtradasInformes;
        else if (modo === 'publicacao') registrosFluxo = filtradasPublicacoes;
        else if (modo === 'lista_presenca') registrosFluxo = filtradasListas;
        else if (modo === 'diario') registrosFluxo = filtradasDiarios;

        const pendentes = registrosFluxo.filter((item) => !item.arquivada && item.etapaatual !== null && item.etapaatual !== undefined);
        const idades = pendentes.map((item) => ({
            item,
            dias: Math.max(0, Math.floor((agora - (item.etapaemt || item.timecreated || agora)) / DIA_SEGUNDOS)),
        }));
        const criticos = idades.filter((item) => item.dias >= 14);
        const atencao = idades.filter((item) => item.dias >= 7 && item.dias < 14);
        if (criticos.length) {
            alertas.push({
                id: 'fluxo-critico', titulo: 'Pendências há 14 dias ou mais',
                descricao: `${criticos.length} registro(s) permanecem na etapa atual por pelo menos 14 dias. Priorize a verificação dos responsáveis e dos prazos aplicáveis.`,
                severidade: 'critico', quantidade: criticos.length,
                itens: [...criticos].sort((a, b) => b.dias - a.dias).slice(0, 5).map(({ item, dias }) => ({
                    nome: item.title || item.name || `Registro #${item.id}`,
                    etapa: item.etapaatual?.tipo === 'arquivamento' ? 'Arquivamento' : 'Análise', dias,
                })),
            });
        }
        if (atencao.length) {
            alertas.push({
                id: 'fluxo-atencao', titulo: 'Pendências entre 7 e 13 dias',
                descricao: `${atencao.length} registro(s) estão há pelo menos 7 dias na etapa atual.`,
                severidade: 'atencao', quantidade: atencao.length,
                itens: [...atencao].sort((a, b) => b.dias - a.dias).slice(0, 5).map(({ item, dias }) => ({
                    nome: item.title || item.name || `Registro #${item.id}`,
                    etapa: item.etapaatual?.tipo === 'arquivamento' ? 'Arquivamento' : 'Análise', dias,
                })),
            });
        }
        for (const registro of idades) {
            const etapa = registro.item.etapaatual?.tipo === 'arquivamento' ? 'Arquivamento' : 'Análise';
            const lista = gargalosMapa.get(etapa) ?? [];
            lista.push(registro.dias);
            gargalosMapa.set(etapa, lista);
        }
        const gargalos: GargaloGerencialItem[] = [...gargalosMapa.entries()]
            .map(([etapa, valores]) => ({
                etapa,
                quantidade: valores.length,
                idadeMediaDias: Math.round(valores.reduce((soma, valor) => soma + valor, 0) / valores.length),
                maisAntigoDias: Math.max(...valores),
            }))
            .sort((a, b) => b.quantidade - a.quantidade || b.idadeMediaDias - a.idadeMediaDias);

        if (modo === 'enquete') {
            const vencidas = filtradasEnquetes.filter((item) => item.datafim > 0 && item.datafim < agora && item.pendentes > 0);
            if (vencidas.length) alertas.push({
                id: 'enquetes-vencidas', titulo: 'Enquetes encerradas com respostas pendentes',
                descricao: `${vencidas.length} enquete(s) ultrapassaram a data final e ainda possuem participantes pendentes.`,
                severidade: 'atencao', quantidade: vencidas.length,
            });
        } else if (modo === 'programacao') {
            const integracoes = filtradasProgramacoes.map((item) => item.integracao).filter((item) => item !== null && item !== undefined);
            if (integracoes.length) {
                const semVinculo = integracoes.reduce((soma, item) => soma + item.eventossemvinculo, 0);
                if (semVinculo) alertas.push({
                    id: 'programacao-sem-diario', titulo: 'Eventos sem vínculo com diário',
                    descricao: `${semVinculo} evento(s) programado(s) não possuem vínculo localizado em diário no recorte selecionado.`,
                    severidade: 'atencao', quantidade: semVinculo,
                });
            } else if (filtradasProgramacoes.length) {
                alertas.push({
                    id: 'integracao-sem-permissao-diario', titulo: 'Cruzamento com diários indisponível',
                    descricao: 'Para avaliar a cobertura dos vínculos, o perfil precisa ter também a permissão de relatório de diários.',
                    severidade: 'info',
                });
            }
        } else if (modo === 'diario') {
            const integracoes = programacoes.map((item) => item.integracao).filter((item) => item !== null && item !== undefined);
            if (integracoes.length) {
                const semVinculo = integracoes.reduce((soma, item) => soma + item.eventossemvinculo, 0);
                if (semVinculo) alertas.push({
                    id: 'diario-programacao-pendente', titulo: 'Programação sem registro associado em diário',
                    descricao: `${semVinculo} evento(s) da programação não possuem associação localizada com diário. O cruzamento considera todas as programações autorizadas.`,
                    severidade: 'atencao', quantidade: semVinculo,
                });
            } else if (filtradasDiarios.length) {
                alertas.push({
                    id: 'integracao-sem-permissao-programacao', titulo: 'Cruzamento com programação indisponível',
                    descricao: 'Para avaliar a cobertura dos vínculos, o perfil precisa ter também a permissão de relatório de programação.',
                    severidade: 'info',
                });
            }
        } else if (modo === 'curso') {
            const incompletos = filtradasCursos.filter((item) => item.situacaovinculo !== 'completo');
            if (incompletos.length) alertas.push({
                id: 'cursos-vinculos-incompletos', titulo: 'Cursos com estrutura curricular incompleta',
                descricao: `${incompletos.length} curso(s) estão com vínculo parcial ou sem vínculo curricular resolvido.`,
                severidade: 'atencao', quantidade: incompletos.length,
            });
        }

        if (!alertas.length && modo !== 'programacao' && modo !== 'diario' && modo !== 'curso') {
            alertas.push({ id: 'sem-alertas', titulo: 'Nenhuma pendência crítica identificada',
                descricao: 'Não há registros que atinjam os limiares de atenção definidos para este recorte.', severidade: 'info' });
        }
        return { alertas, gargalos };
    });

    /** Soma apenas os indicadores autorizados do cruzamento programação–diário. */
    let integracaoProgramacaoDiario = $derived.by(() => {
        const fonte = modo === 'programacao' ? filtradasProgramacoes : programacoes;
        const integracoes = fonte.map((item) => item.integracao).filter((item) => item !== null && item !== undefined);
        if (!integracoes.length) return null;
        const eventostotais = integracoes.reduce((soma, item) => soma + item.eventostotais, 0);
        const eventosvinculados = integracoes.reduce((soma, item) => soma + item.eventosvinculados, 0);
        const eventossemvinculo = integracoes.reduce((soma, item) => soma + item.eventossemvinculo, 0);
        const diariosvinculados = integracoes.reduce((soma, item) => soma + item.diariosvinculados, 0);
        return {
            eventostotais, eventosvinculados, eventossemvinculo, diariosvinculados,
            percentualvinculado: eventostotais > 0 ? Math.round((eventosvinculados / eventostotais) * 1000) / 10 : 0,
        };
    });

    /**
     * Seleção de linhas dos relatórios de modalidade.
     *
     * Sem marcação o CSV leva a lista filtrada (o comportamento anterior); com
     * marcação, só as linhas marcadas. A seleção é só de exportação: não altera
     * KPIs, gráficos nem o detalhe.
     */
    function selecionarTodas<T extends { id: number }>(lista: T[], selecionadas: number[]): number[] {
        const ids = lista.map((item) => item.id);
        return ids.length > 0 && ids.every((id) => selecionadas.includes(id)) ? [] : ids;
    }

    function linhasDaExportacao<T extends { id: number }>(lista: T[], selecionadas: number[]): T[] {
        return selecionadas.length > 0
            ? lista.filter((item) => selecionadas.includes(item.id))
            : lista;
    }

    function todasMarcadas<T extends { id: number }>(lista: T[], selecionadas: number[]): boolean {
        return lista.length > 0 && lista.every((item) => selecionadas.includes(item.id));
    }

    /** Alterna uma linha na seleção do relatório ativo. */
    function alternarSelecionado(selecionadas: number[], id: number): number[] {
        return selecionadas.includes(id)
            ? selecionadas.filter((item) => item !== id)
            : [...selecionadas, id];
    }

    /** Alterna a página visível (ids) na seleção do relatório ativo. */
    function alternarLote(selecionadas: number[], ids: number[]): number[] {
        const todas = ids.length > 0 && ids.every((id) => selecionadas.includes(id));
        return todas
            ? selecionadas.filter((id) => !ids.includes(id))
            : [...new Set([...selecionadas, ...ids])];
    }

    let informesDaExportacao = $derived(linhasDaExportacao(filtradasInformes, informesSelecionados));
    let listasDaExportacao = $derived(linhasDaExportacao(filtradasListas, listasSelecionadas));
    let diariosDaExportacao = $derived(linhasDaExportacao(filtradasDiarios, diariosSelecionados));
    let publicacoesDaExportacao = $derived(linhasDaExportacao(filtradasPublicacoes, publicacoesSelecionadas));

    let programacoesDaExportacao = $derived(linhasDaExportacao(filtradasProgramacoes, programacoesSelecionadas));
    let todasProgramacoesMarcadas = $derived(todasMarcadas(filtradasProgramacoes, programacoesSelecionadas));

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
        return contemTermo(buscaCurso, curso.name, curso.title, curso.tiponome,
            curso.projetonome, curso.curriculonome, ...curso.turmas, ...curso.especialidades);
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
     * Filtros do relatório de programação: agenda, modalidade, período coberto e
     * busca (agenda, modalidade ou unidade didática).
     *
     * O período compara a cobertura da programação (primeiro → último dia);
     * sem dias gravados, vale a data de criação.
     */
    function passaFiltrosProgramacao(programacao: ResumoProgramacao, ignorarPeriodo = false): boolean {
        if (filtroProgramacaoAgenda > 0 && programacao.agendaid !== filtroProgramacaoAgenda) {
            return false;
        }
        if (filtroProgramacaoModalidade > 0 && programacao.modalidadeid !== filtroProgramacaoModalidade) {
            return false;
        }
        if (!ignorarPeriodo) {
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
        }
        return contemTermo(buscaProgramacao, programacao.agendanome, programacao.agendacode,
            programacao.modalidadenome, programacao.modalidadecode, ...programacao.unidades);
    }

    /** Agendas e modalidades para os dropdowns do relatório de programação. */
    let agendasDaProgramacao = $derived.by(() => {
        const mapa = new Map<number, string>();
        for (const programacao of programacoes) {
            mapa.set(programacao.agendaid, programacao.agendanome);
        }
        return [...mapa.entries()]
            .map(([id, nome]) => ({ id, nome }))
            .sort((a, b) => a.nome.localeCompare(b.nome, 'pt-BR'));
    });
    let modalidadesDaProgramacao = $derived.by(() => {
        const mapa = new Map<number, string>();
        for (const programacao of programacoes) {
            mapa.set(programacao.modalidadeid, programacao.modalidadenome);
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
                    : modo === 'diario' ? diarios
                        : modo === 'publicacao' ? publicacoes
                        : modo === 'programacao' ? []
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
    let etapasDosDiarios = $derived(etapasDisponiveis(diarios));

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

    /** Progresso médio do fluxo por modalidade de fluxo. */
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

    /** Indicadores do relatório de diários de instrução, sobre a lista filtrada. */
    let kpisDiario = $derived.by(() => {
        const lista = filtradasDiarios;
        const arquivados = lista.filter((item) => item.arquivada).length;
        return {
            total: lista.length,
            andamento: lista.length - arquivados,
            arquivados,
            estudantes: lista.reduce((soma, item) => soma + item.estudantes, 0),
            eventos: lista.reduce((soma, item) => soma + item.eventos, 0),
            progresso: lista.length
                ? Math.round(lista.reduce((soma, item) => soma + percentualConcluido(item), 0) / lista.length)
                : 0,
        };
    });

    let fatiasTipoDiario = $derived.by((): FatiaGrafico[] => {
        const mapa = new Map<string, number>();
        for (const diario of filtradasDiarios) {
            const rotulo = diario.tipo || 'Sem tipo';
            mapa.set(rotulo, (mapa.get(rotulo) ?? 0) + 1);
        }
        return [...mapa.entries()]
            .sort((a, b) => b[1] - a[1] || a[0].localeCompare(b[0], 'pt-BR'))
            .map(([rotulo, total], indice) => ({ rotulo, total, cor: PALETA_GRAFICO[indice % PALETA_GRAFICO.length] }));
    });

    let fatiasSituacaoDiario = $derived.by((): FatiaGrafico[] => [
        { rotulo: 'Em andamento', total: kpisDiario.andamento, cor: PALETA_GRAFICO[0] },
        { rotulo: 'Arquivados', total: kpisDiario.arquivados, cor: PALETA_GRAFICO[1] },
    ].filter((fatia) => fatia.total > 0));

    /** Diários criados nos seis últimos meses. */
    let volumeDiarios = $derived.by(() => {
        const hoje = new Date();
        const meses: { rotulo: string; total: number }[] = [];
        for (let deslocamento = 5; deslocamento >= 0; deslocamento--) {
            const referencia = new Date(hoje.getFullYear(), hoje.getMonth() - deslocamento, 1);
            const inicio = Math.floor(referencia.getTime() / 1000);
            const seguinte = new Date(referencia.getFullYear(), referencia.getMonth() + 1, 1);
            const fim = Math.floor(seguinte.getTime() / 1000);
            meses.push({
                rotulo: MESES_CURTOS[referencia.getMonth()],
                total: filtradasDiarios.filter((diario) =>
                    diario.timecreated >= inicio && diario.timecreated < fim).length,
            });
        }
        return meses;
    });

    /** Progresso médio do fluxo por tipo de diário. */
    let progressoPorTipoDiario = $derived.by(() => {
        const mapa = new Map<string, { soma: number; total: number }>();
        for (const diario of filtradasDiarios) {
            const chave = diario.tipo || 'Sem tipo';
            const atual = mapa.get(chave) ?? { soma: 0, total: 0 };
            mapa.set(chave, { soma: atual.soma + percentualConcluido(diario), total: atual.total + 1 });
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
            modalidades: new Set(lista.map((item) => item.modalidadeid)).size,
            dias: lista.reduce((soma, item) => soma + item.totaldias, 0),
            eventos: lista.reduce((soma, item) => soma + item.totaleventos, 0),
            unidades: new Set(lista.flatMap((item) => item.unidades)).size,
        };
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

    /** Unidades didáticas mais usadas nas programações filtradas. */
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
        filtroProgramacaoAgenda > 0 || filtroProgramacaoModalidade > 0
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

    // Rótulo e classe da situação do vínculo do curso vêm de `comum.ts` (a
    // tabela é do `PainelCursos` e o detalhe continua aqui).
    /** Nomes distintos, sem vazios, na ordem em que aparecem. */
    function unicos(valores: string[]): string[] {
        return [...new Set(valores.filter((valor) => valor !== ''))];
    }
    /** Percentuais dos conteúdos do curso, na ordem de leitura da tabela. */
    let percentuaisCurso = $derived.by(() => {
        const p = cursoDetalhe?.percentuais;
        if (!p) {
            return [];
        }
        return [
            { grupo: 'Natureza', rotulo: 'Teóricos (Te)', quantidade: p.teoricos, percentual: p.teoricospercentual },
            { grupo: 'Natureza', rotulo: 'Práticos (Pr)', quantidade: p.praticos, percentual: p.praticospercentual },
            { grupo: 'Natureza', rotulo: 'Teórico-práticos (Te/Pr)', quantidade: p.teoricospraticos, percentual: p.teoricospraticospercentual },
            { grupo: 'Natureza', rotulo: 'Sem natureza', quantidade: p.semnatureza, percentual: p.semnaturezapercentual },
            { grupo: 'Tipo', rotulo: 'Conceituais', quantidade: p.conceituais, percentual: p.conceituaispercentual },
            { grupo: 'Tipo', rotulo: 'Procedimentais', quantidade: p.procedimentais, percentual: p.procedimentaispercentual },
            { grupo: 'Tipo', rotulo: 'Atitudinais', quantidade: p.atitudinais, percentual: p.atitudinaispercentual },
            { grupo: 'Tipo', rotulo: 'Sem tipo', quantidade: p.semtipo, percentual: p.semtipopercentual },
        ];
    });

    /** Seções internas do detalhe do curso, na ordem de leitura. */
    const SECOES_CURSO: { valor: SecaoCurso; rotulo: string }[] = [
        { valor: 'resumo', rotulo: 'Resumo' },
        { valor: 'projeto', rotulo: 'Projeto' },
        { valor: 'curriculo', rotulo: 'Currículo' },
        { valor: 'ementas', rotulo: 'Ementas' },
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

    /** Abre o detalhe do curso na própria página, na seção Resumo. */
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
        painelCursoDetalhe?.focus();
    }

    /** Exporta o resumo filtrado dos cursos, com o mesmo recorte da tabela. */
    function exportarCursosCsv(): void {
        const linhas: string[][] = [[
            'Curso acadêmico', 'Título', 'Tipo', 'Projeto pedagógico', 'Currículo',
            'Início do currículo', 'Unidades', 'Carga horária', 'Turmas', 'Especialidades',
            'Situação do vínculo', 'Vínculos', 'Criado em',
        ]];
        for (const curso of filtradasCursos) {
            linhas.push([
                curso.name,
                curso.title,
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
        const natureza = (conteudo: { teoria: boolean; pratica: boolean }): string =>
            conteudo.teoria && conteudo.pratica
                ? 'Te/Pr'
                : conteudo.teoria
                    ? 'Te'
                    : conteudo.pratica ? 'Pr' : '';
        const linhas: string[][] = [[
            'Unidade didática', 'Título', 'Sigla', 'Tipo', 'Campo curricular', 'Descrição',
            'Módulo', 'Período', 'Carga horária', 'Pré-requisitos', 'Cursos Moodle',
            'Ementas', 'Conteúdos', 'Natureza (Te/Pr)', 'Tipos de conteúdo', 'Competências',
        ]];
        for (const unidade of cursoDetalhe.vinculosuc) {
            linhas.push([
                unidade.unidadecurricularnome,
                unidade.unidadecode,
                unidade.unidadesigla,
                unidade.tiponome,
                unidade.campo,
                unidade.unidadedescricao,
                unidade.modulonome,
                unidade.periodonome,
                String(unidade.cargahoraria),
                unidade.prerequisitos.join(' | '),
                unidade.cursos.join(' | '),
                unidade.ementasdetalhe
                    .map((ementa) => (ementa.description
                        ? `${ementa.title} — ${ementa.description}`
                        : ementa.title))
                    .join(' | '),
                unidade.conteudosdetalhe.map((conteudo) => conteudo.title).join(' | '),
                unidade.conteudosdetalhe.map(natureza).filter((valor) => valor !== '').join(' | '),
                unidade.conteudosdetalhe
                    .map((conteudo) => conteudo.tiposconteudo.join(', '))
                    .join(' | '),
                unidade.competencias.join(' | '),
            ]);
        }
        // Uma linha por percentual do currículo, como no cartão do Resumo.
        linhas.push([], ['Percentual', 'Quantidade', 'Total', 'Percentual']);
        for (const item of percentuaisCurso) {
            linhas.push([item.rotulo, String(item.quantidade),
                String(cursoDetalhe.percentuais.total), `${item.percentual}%`]);
        }
        baixarCsv(`relatorio-curso-${cursoDetalhe.title.toLowerCase()}.csv`, linhas);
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
            'Programação', 'Título da agenda', 'Modalidade', 'Título da modalidade',
            'Dias programados', 'Eventos', 'Unidades', 'Primeiro dia', 'Último dia', 'Criada em',
            'Unidades didáticas',
        ]];
        for (const programacao of programacoesDaExportacao) {
            linhas.push([
                programacao.agendanome,
                programacao.agendacode,
                programacao.modalidadenome,
                programacao.modalidadecode,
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
        const linhas: string[][] = [['Data', 'Início', 'Término', 'Evento', 'Unidades didáticas']];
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
        baixarCsv(`relatorio-programacao-${programacaoDetalhe.agenda.title.toLowerCase()}.csv`, linhas);
    }

    /** Filtros da lista que mudam a mensagem de lista vazia. */
    let filtrosListaAtivos = $derived(
        filtro !== 'todas' || filtroTipo !== 'todos' || filtroListaInicio !== '' || filtroListaFim !== ''
            || filtroListaEtapa !== 'todas' || (filtroListaEstudantes ?? 0) > 0
            || (filtroListaEventos ?? 0) > 0 || buscaLista.trim() !== ''
            || Object.values(filtroColunasListas).some((valor) => valor.trim() !== ''),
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

    /** Filtros do diário que mudam a mensagem de lista vazia. */
    let filtrosDiarioAtivos = $derived(
        filtro !== 'todas' || filtroTipo !== 'todos' || filtroDiarioInicio !== '' || filtroDiarioFim !== ''
            || filtroDiarioEtapa !== 'todas' || (filtroDiarioEstudantes ?? 0) > 0
            || (filtroDiarioEventos ?? 0) > 0 || buscaDiario.trim() !== '',
    );

    let textoVazioDiarios = $derived(
        filtrosDiarioAtivos
            ? 'Nenhum diário de instrução com os filtros selecionados.'
            : filtro === 'arquivadas'
              ? 'Nenhum diário de instrução arquivado.'
              : filtro === 'ativas'
                ? 'Nenhum diário de instrução em andamento.'
                : 'Nenhum diário de instrução cadastrado.',
    );

    /** Indicadores do relatório de avisos, sempre sobre a lista filtrada. */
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

    /** Avisos criados nos seis últimos meses. */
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

    /** Tempo médio até o arquivamento por tipo (só avisos arquivados). */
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

    /** Filtros do aviso que mudam a mensagem de lista vazia. */
    let filtrosPublicacaoAtivos = $derived(
        filtro !== 'todas' || filtroTipo !== 'todos' || filtroPublicacaoInicio !== '' || filtroPublicacaoFim !== ''
            || filtroPublicacaoTexto !== 'todos' || filtroPublicacaoEtapa !== 'todas' || buscaPublicacao.trim() !== '',
    );

    let textoVazioPublicacoes = $derived(
        filtrosPublicacaoAtivos
            ? 'Nenhumo aviso com os filtros selecionados.'
            : filtro === 'arquivadas'
              ? 'Nenhumo aviso arquivado.'
              : filtro === 'ativas'
                ? 'Nenhumo aviso em andamento.'
                : 'Nenhumo aviso cadastrado.',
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
            ? 'sys-botao sys-botao-xs sys-botao-primario'
            : 'sys-botao sys-botao-xs sys-botao-contorno';
    }

    /**
     * Presença da lista aberta. A modalidade só grava presente/ausente; o motivo é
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
            || filtroEnqueteModalidade > 0 || filtroAnonima !== 'todas' || filtroTaxaMin > 0
            || buscaEnquete.trim() !== '',
    );

    /** Modalidades das enquetes carregadas, para o filtro de modalidade. */
    let modalidadesDasEnquetes = $derived.by(() => {
        const mapa = new Map<number, string>();
        for (const enquete of resumo) {
            if (enquete.modalidadeid > 0) {
                mapa.set(enquete.modalidadeid, enquete.modalidade);
            }
        }
        return [...mapa.entries()]
            .map(([id, nome]) => ({ id, nome }))
            .sort((a, b) => a.nome.localeCompare(b.nome, 'pt-BR'));
    });

    /** Modalidade da seleção: depois da primeira marca, só entra enquete da mesma modalidade. */
    let modalidadeDaSelecao = $derived(
        resumo.find((enquete) => enquete.id === enquetesSelecionadas[0])?.modalidadeid ?? 0,
    );

    /** Marca ou desmarca uma enquete; trocar de modalidade recomeça a seleção. */
    function alternarEnquete(id: number): void {
        if (enquetesSelecionadas.includes(id)) {
            enquetesSelecionadas = enquetesSelecionadas.filter((item) => item !== id);
            return;
        }
        const alvo = resumo.find((enquete) => enquete.id === id);
        if (!alvo) {
            return;
        }
        if (modalidadeDaSelecao > 0 && alvo.modalidadeid !== modalidadeDaSelecao) {
            enquetesSelecionadas = [id];
            return;
        }
        enquetesSelecionadas = [...enquetesSelecionadas, id];
    }

    /**
     * Marca todas as enquetes filtradas (da mesma modalidade) ou limpa a seleção.
     *
     * "Todas" respeita a modalidade da seleção atual (ou o da primeira enquete
     * filtrada), porque o CSV matriz só fecha com enquetes de uma modalidade.
     */
    let enquetesMarcaTodas = $derived.by(() => {
        const modalidade = modalidadeDaSelecao || (filtradasEnquetes[0]?.modalidadeid ?? 0);
        return filtradasEnquetes.filter((enquete) => modalidade === 0 || enquete.modalidadeid === modalidade);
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
        // A matriz do CSV exige uma modalidade só: a primeira enquete define as colunas.
        const modalidade = base[0]?.modalidadeid ?? 0;
        return modalidade === 0 ? base : base.filter((enquete) => enquete.modalidadeid === modalidade);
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
    /**
     * Faixas da distribuição de uma pergunta, para o donut do detalhe.
     *
     * No Likert o rótulo sai com o peso ao lado ("Concordo totalmente (peso 5)"),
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

    /** Métricas de tempo do fluxo da lista de presença/aviso aberto. */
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
            ? 'Nenhum formulário com os filtros selecionados.'
            : filtro === 'arquivadas'
              ? 'Nenhum formulário arquivado.'
              : filtro === 'ativas'
                ? 'Nenhum formulário em andamento.'
                : 'Nenhum formulário cadastrado.',
    );
    /** Cabeçalho do drawer: cada atalho abre a sua modalidade. */
    let tituloDoModo = $derived(modo === 'informe' ? 'Relatório de formulário'
        : modo === 'lista_presenca' ? 'Relatório de lista de presença'
            : modo === 'diario' ? 'Relatório de diário de instrução'
                : modo === 'publicacao' ? 'Relatório de aviso'
                    : modo === 'programacao' ? 'Relatório de programação'
                        : modo === 'curso' ? 'Relatório de cursos'
                            : 'Relatório de enquetes');
    let descricaoDoModo = $derived(modo === 'informe'
        ? 'Formulários existentes, fluxo e pareceres registrados.'
        : modo === 'lista_presenca'
            ? 'Listas de presença, eventos, discentes e pareceres registrados.'
            : modo === 'diario'
                ? 'Diários de instrução, eventos, discentes, fatos observados e pareceres registrados.'
                : modo === 'publicacao'
                ? 'Avisos, texto renderizado, fluxo e pareceres registrados.'
                : modo === 'programacao'
                    ? 'Programações, agendas, modalidades, dias e eventos com as unidades didáticas.'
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
    /** Mesmo mapa do fluxo para a lista de presença e o aviso. */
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
                listascursos?: CursoListas[];
                diarios: ResumoDiario[];
                diarioscursos?: CursoListas[];
                rotinas?: ResumoRotina[];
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
            const novosDiarios = resposta.diarios ?? [];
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
            const novosCursosListas = resposta.listascursos ?? [];
            if (JSON.stringify(novosCursosListas) !== JSON.stringify(listasCursos)) {
                listasCursos = novosCursosListas;
            }
            if (JSON.stringify(novosDiarios) !== JSON.stringify(diarios)) {
                diarios = novosDiarios;
            }
            const novosCursosDiarios = resposta.diarioscursos ?? [];
            if (JSON.stringify(novosCursosDiarios) !== JSON.stringify(diariosCursos)) {
                diariosCursos = novosCursosDiarios;
            }
            if (JSON.stringify(novasPublicacoes) !== JSON.stringify(publicacoes)) {
                publicacoes = novasPublicacoes;
            }
            const novasRotinas = resposta.rotinas ?? [];
            if (JSON.stringify(novasRotinas) !== JSON.stringify(rotinas)) {
                rotinas = novasRotinas;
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
            if (registroAbertoId !== null && ![...novasListas, ...novosDiarios, ...novasPublicacoes]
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
                        modo === 'lista_presenca' ? 'lista_presenca'
                            : modo === 'diario' ? 'diario' : 'publicacao'),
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

    // O documento do PDF único das listas vive só durante a impressão dele (§1):
    // fechada a caixa de impressão, o bloco sai da página.
    onMount(() => {
        const encerrarImpressao = (): void => {
            listasImpressao = [];
            filtroImpressao = null;
            impressaoDiarios = false;
            document.body.classList.remove('gs-imprimindo-fichas');
        };
        window.addEventListener('afterprint', encerrarImpressao);
        return () => window.removeEventListener('afterprint', encerrarImpressao);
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
        // O detalhe aberto na modalidade anterior fica na página (o de enquete é
        // um cartão acima da lista): trocar de relatório fecha o que estava aberto,
        // senão o informe aparece com o detalhe de uma enquete no meio dele.
        fecharDetalhes();
        filtroTipo = 'todos';
        enquetesSelecionadas = [];
        informesSelecionados = [];
        listasSelecionadas = [];
        listasImpressao = [];
        diariosSelecionados = [];
        publicacoesSelecionadas = [];
        programacoesSelecionadas = [];
        secaoAtiva = 'relatorios';
        analiseAlvo = null;
        arquivoAlvo = null;
        analiseDiario = false;
        analiseRotina = false;
        arquivoDiario = false;
        arquivoRotina = false;
        vista = 'detalhado';
        void carregar();
    }

    /**
     * Fecha os detalhes abertos na página (enquete, informe, lista/aviso/diário,
     * programação e curso) e o card do gráfico clicado. Chamado ao trocar de
     * relatório, para nenhum detalhe sobreviver à modalidade que o abriu.
     */
    function fecharDetalhes(): void {
        enqueteAbertaId = null;
        informeAbertoId = null;
        registroAbertoId = null;
        programacaoAbertaId = null;
        cursoAbertoId = null;
        detalheId = null;
        detalheGrafico = null;
    }

    /** Volta do Relatório detalhado para o Dashboard (§1). */
    function voltarAoDashboard(): void {
        analiseAlvo = null;
        arquivoAlvo = null;
        analiseDiario = false;
        analiseRotina = false;
        arquivoDiario = false;
        arquivoRotina = false;
        vista = 'dashboard';
    }

    /** Recarrega o relatório por trás da sidebar depois de uma etapa concluída. */
    function atualizarRelatorios(): void {
        void carregar();
    }

    /**
     * Volta do app de Análise/Arquivo para o relatório da modalidade aberta.
     *
     * O app abre no lugar do relatório (`analiseAlvo`/`arquivoAlvo`) e só voltava
     * pela sidebar; o botão de dentro dele devolve a página à lista, recarregando
     * o relatório porque a etapa pode ter sido concluída ali mesmo.
     */
    function voltarAoRelatorio(): void {
        analiseAlvo = null;
        arquivoAlvo = null;
        analiseDiario = false;
        analiseRotina = false;
        arquivoDiario = false;
        arquivoRotina = false;
        secaoAtiva = 'relatorios';
        vista = 'detalhado';
        fecharDetalhes();
        void carregar();
    }

    /** Item ativo da sidebar na seção Relatórios. */
    function relatorioAtivo(alvo: Modo): boolean {
        return vista === 'detalhado' && !analiseAlvo && !arquivoAlvo
            && modo === alvo && secaoAtiva === 'relatorios';
    }

    /** Item ativo da sidebar: a modalidade aberta ou a seção da página. */
    /**
     * Autorizações (§15): item liberado para o perfil do usuário. Sem a lista na
     * configuração, tudo fica liberado (mesmo padrão do servidor).
     */
    function podeChaveReport(chave: string): boolean {
        const liberados = (config as unknown as { autorizacoes?: { chaves?: string[] } })
            .autorizacoes?.chaves;
        if (!Array.isArray(liberados)) {
            return true;
        }
        return liberados.map(String).includes(chave);
    }

    /** Item da sidebar liberado: a chave é `rel_` + o modo/seção do item. */
    function itemPermitido(item: ItemSidebar): boolean {
        return podeChaveReport(`rel_${item.modo ?? item.secao}`);
    }

    // Itens visíveis da sidebar; o divisor do primeiro item não aparece sozinho.
    const itensSidebar = $derived.by(() => SIDEBAR_RELATORIO
        .filter(itemPermitido)
        .map((item, indice) => (indice === 0 && item.separador ? { ...item, separador: false } : item)));

    // Relatório aberto que o perfil não vê (item desmarcado em Autorizações): a
    // tela troca para o primeiro item liberado, em vez de mostrar conteúdo fora
    // do menu.
    $effect(() => {
        if (vista !== 'detalhado' || itensSidebar.length === 0) {
            return;
        }
        if (itensSidebar.some((item) => itemSidebarAtivo(item))) {
            return;
        }
        const primeiro = itensSidebar[0];
        if (primeiro.modo) {
            modo = primeiro.modo;
            secaoAtiva = 'relatorios';
            fecharDetalhes();
        } else if (primeiro.secao) {
            secaoAtiva = primeiro.secao;
        }
    });

    function itemSidebarAtivo(item: ItemSidebar): boolean {
        return vista === 'detalhado' && !analiseAlvo && !arquivoAlvo
            && (item.modo ? relatorioAtivo(item.modo) : secaoAtiva === item.secao);
    }

    /** Clique da sidebar: relatório de modalidade ou a seção da página. */
    function abrirItemSidebar(evento: MouseEvent, item: ItemSidebar): void {
        if (item.modo) {
            abrirRelatorio(evento, item.modo);
            return;
        }
        switch (item.secao) {
            case 'neuro':
                abrirNeuroPagina(evento);
                break;
            case 'explorador':
                abrirExploradorPagina(evento);
                break;
            case 'historico':
                abrirHistoricoPagina(evento);
                break;
            case 'docente':
                abrirDocentePagina(evento);
                break;
        }
    }

    /** Registro aberto direto da linha do Relatório de enquetes (0 = lista). */
    let analiseRegistro = $state(0);
    /** Arquivo aberto direto da linha do Relatório de enquetes (0 = lista). */
    let arquivoRegistro = $state(0);

    /**
     * Atalho de Análise: monta o app da seção embutido, já na modalidade.
     *
     * É a mesma tela do antigo atalho "Análise de ...", sem trocar de página.
     */
    function abrirAnalise(evento: MouseEvent, modalidade: Modalidade, enqueteid = 0): void {
        gatilho = evento.currentTarget as HTMLElement;
        // A linha do Relatório de enquetes abre a Análise já no registro (0 = lista).
        analiseRegistro = enqueteid;
        analiseAlvo = modalidade;
        analiseDiario = false;
        analiseRotina = false;
        arquivoAlvo = null;
        arquivoDiario = false;
        arquivoRotina = false;
        vista = 'detalhado';
    }

    /** Atalho de Arquivo: mesmo app da seção, embutido na modalidade. */
    function abrirArquivo(evento: MouseEvent, modalidade: Modalidade, enqueteid = 0): void {
        gatilho = evento.currentTarget as HTMLElement;
        arquivoRegistro = enqueteid;
        arquivoAlvo = modalidade;
        arquivoDiario = false;
        arquivoRotina = false;
        analiseAlvo = null;
        analiseDiario = false;
        analiseRotina = false;
        vista = 'detalhado';
    }

    /**
     * Análise do diário de instrução: mesmo app, na modalidade da lista, com o
     * filtro `diario` ligado — a lista de presença e o diário não se misturam.
     */
    function abrirAnaliseDiario(evento: MouseEvent): void {
        gatilho = evento.currentTarget as HTMLElement;
        analiseAlvo = 'lista_presenca';
        analiseDiario = true;
        arquivoAlvo = null;
        arquivoDiario = false;
        arquivoRotina = false;
        vista = 'detalhado';
    }

    /** Análise do diário de rotina: o mesmo app, na variante `rotina`. */
    function abrirAnaliseRotina(evento: MouseEvent): void {
        abrirAnaliseDiario(evento);
        analiseDiario = false;
        analiseRotina = true;
    }

    /** Arquivo do diário de rotina: o mesmo app, na variante `rotina`. */
    function abrirArquivoRotina(evento: MouseEvent): void {
        abrirArquivoDiario(evento);
        arquivoDiario = false;
        arquivoRotina = true;
    }

    /** Arquivo do diário de instrução: arquivo próprio, separado do da lista. */
    function abrirArquivoDiario(evento: MouseEvent): void {
        gatilho = evento.currentTarget as HTMLElement;
        arquivoAlvo = 'lista_presenca';
        arquivoDiario = true;
        analiseAlvo = null;
        analiseDiario = false;
        analiseRotina = false;
        vista = 'detalhado';
    }

    /**
     * Perfil cognitivo na página: seção própria do Relatório
     * detalhado, aberta pelo botão do Dashboard — sem drawer (§1).
     */
    function abrirNeuroPagina(evento?: MouseEvent): void {
        gatilho = evento?.currentTarget as HTMLElement | undefined;
        secaoAtiva = 'neuro';
        analiseAlvo = null;
        arquivoAlvo = null;
        analiseDiario = false;
        analiseRotina = false;
        arquivoDiario = false;
        arquivoRotina = false;
        vista = 'detalhado';
    }

    /**
     * Explorador de formação na página: seção própria do Relatório detalhado,
     * aberta pelo botão do Dashboard — sem drawer (§1).
     */
    function abrirExploradorPagina(evento?: MouseEvent): void {
        gatilho = evento?.currentTarget as HTMLElement | undefined;
        secaoAtiva = 'explorador';
        analiseAlvo = null;
        arquivoAlvo = null;
        analiseDiario = false;
        analiseRotina = false;
        arquivoDiario = false;
        arquivoRotina = false;
        vista = 'detalhado';
    }

    /**
     * Relatório discente na página: seção própria do Relatório
     * detalhado, aberta pelo botão do Dashboard — sem drawer (§1).
     */
    function abrirHistoricoPagina(evento?: MouseEvent): void {
        gatilho = evento?.currentTarget as HTMLElement | undefined;
        secaoAtiva = 'historico';
        analiseAlvo = null;
        arquivoAlvo = null;
        analiseDiario = false;
        analiseRotina = false;
        arquivoDiario = false;
        arquivoRotina = false;
        vista = 'detalhado';
    }

    /**
     * Relatório docente na página: seção própria do Relatório
     * detalhado, aberta pela sidebar — sem drawer (§1).
     */
    function abrirDocentePagina(evento?: MouseEvent): void {
        gatilho = evento?.currentTarget as HTMLElement | undefined;
        secaoAtiva = 'docente';
        analiseAlvo = null;
        arquivoAlvo = null;
        analiseDiario = false;
        analiseRotina = false;
        arquivoDiario = false;
        arquivoRotina = false;
        vista = 'detalhado';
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
            // O detalhe aberto define a trilha ativa: informe, lista/aviso ou enquete.
            const ativo = entidade === 'informe' ? informeAbertoId === itemid
                : (entidade === 'lista_presenca' || entidade === 'diario' || entidade === 'publicacao')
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
        // O PDF único não sobrevive à troca de registro aberto.
        listasImpressao = [];
        erroImpressao = '';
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
     * Abre os resultados da enquete na própria página, acima da lista
     * (AGENTS.md §12): a enquete não usa o drawer da direita.
     */
    async function abrirResultados(enqueteid: number, evento: MouseEvent): Promise<void> {
        detalheGatilho = evento.currentTarget as HTMLElement;
        detalheId = null;
        enqueteAbertaId = enqueteid;
        limparResultados();
        await Promise.all([carregarResultado(enqueteid), carregarAuditoria(enqueteid)]);
        await tick();
        // O detalhe abre na própria página: o foco vai para o cartão dele.
        painelEnqueteDetalhe?.focus();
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
                erroInforme = 'Não foi possível carregar o formulário.';
            }
        } finally {
            if (!silencioso) {
                carregandoInforme = false;
            }
        }
    }

    /**
     * Carrega o detalhe de uma lista de presença ou de umo aviso.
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

    /** Abre o detalhe da lista de presença ou do aviso no drawer da direita. */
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
                modo === 'lista_presenca' ? 'lista_presenca'
                    : modo === 'diario' ? 'diario' : 'publicacao'),
        ]);
        await tick();
        // O detalhe abre na própria página: o foco vai para o cartão dele.
        painelRegistroDetalhe?.focus();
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
        // O detalhe abre na própria página: o foco vai para o cartão dele.
        painelInformeDetalhe?.focus();
    }

    /** Exporta o resultado do informe aberto em CSV. */
    /**
     * Célula da coluna Perfis da modalidade no CSV: os mesmos tokens do CSV da
     * etapa, separados por `|`; célula vazia = todos os perfis, como no cadastro.
     */
    function celulaPerfis(perfis: string[] | undefined): string {
        return (perfis ?? []).join('|');
    }

    /** Célula da check-list no CSV: "N de M" ou vazio quando não há itens. */
    function celulaChecklist(itens: ItemChecklistInforme[] | undefined): string {
        if (!itens?.length) {
            return '';
        }
        return `${itens.filter((item) => item.cumprido).length} de ${itens.length}`;
    }

    /** Valores de fluxo compartilhados pelos CSVs (cada relatório compõe a ordem). */
    function valoresFluxo(
        item: {
            arquivada: boolean;
            etapaatual: EtapaInforme | null;
            etapasconcluidas: number;
            etapastotal: number;
            etapaemt: number;
        },
        agora: number,
        situacaoArquivada: string,
    ): { etapa: string; concluidas: string; total: string; progresso: string; tempo: string; situacao: string } {
        return {
            etapa: nomeEtapa(item.etapaatual),
            concluidas: String(item.etapasconcluidas),
            total: String(item.etapastotal),
            progresso: String(percentualConcluido(item)),
            tempo: item.arquivada || item.etapaatual === null ? '' : String(diasEntre(item.etapaemt, agora)),
            situacao: item.arquivada ? situacaoArquivada : 'Em andamento',
        };
    }

    /** Bloco de pareceres do CSV (cabeçalho, linhas e separador). */
    function linhasPareceresCsv(pareceres: Parecer[]): string[][] {
        if (!pareceres.length) {
            return [];
        }
        return [['Pareceres'], ...pareceres.map((parecer) =>
            [parecer.usuario, data(parecer.timemodified), parecer.parecer]), []];
    }

    /** Bloco das etapas do fluxo no CSV (mesmas colunas em todas as modalidades). */
    function linhasEtapasCsv(etapas: EtapaInforme[]): string[][] {
        return [
            ['Etapa', 'Tipo', 'Responsável', 'Situação'],
            ...etapas.map((etapa) => [
                String(etapa.ordem),
                rotuloTipoEtapa(etapa.tipo),
                etapa.usuario,
                etapa.situacao === 'concluida' ? `Concluída em ${data(etapa.timeconcluida)}` : 'Pendente',
            ]),
        ];
    }

    function exportarInformeCsv(): void {
        if (!relatorioInforme) {
            return;
        }
        const linhas: string[][] = [
            ['Formulário', relatorioInforme.name],
            ['Título', relatorioInforme.title],
            ['Tipo', relatorioInforme.tipo],
            ['Perfis da modalidade', celulaPerfis(relatorioInforme.modalidadeperfis)],
            ['Recebido em', data(relatorioInforme.timecreated)],
            ['Criado por', relatorioInforme.criadopor || SEM_DATA],
            ['Situação', relatorioInforme.arquivado ? 'Arquivado' : 'Em andamento'],
        ];
        if (relatorioInforme.arquivo) {
            linhas.push(['Anexo', relatorioInforme.arquivo.nome]);
        }
        // Check-list do informe: uma linha por item, com o cumprido em S/N (§16).
        if ((relatorioInforme.checklist ?? []).length > 0) {
            linhas.push(['Modalidade de check-list', relatorioInforme.modalidadenome || SEM_DATA]);
            linhas.push(['Item', 'Cumprido (S/N)']);
            for (const item of relatorioInforme.checklist ?? []) {
                linhas.push([item.texto, item.cumprido ? 'S' : 'N']);
            }
            linhas.push([]);
        }

        linhas.push(...linhasPareceresCsv(relatorioInforme.pareceres));
        linhas.push(...linhasEtapasCsv(relatorioInforme.etapas));

        baixarCsv(`relatorio-${relatorioInforme.title.toLowerCase()}.csv`, linhas);
    }

    /** Exporta o registro aberto (lista de presença ou aviso) em CSV. */
    function exportarRegistroCsv(): void {
        if (!registro) {
            return;
        }
        const linhas: string[][] = [
            ['Registro', registro.enquete.name],
            ['Título', registro.enquete.title],
            ['Tipo', registro.tipo],
            ['Criada em', data(registro.enquete.timecreated)],
            ['Criada por', registro.enquete.criadopor || SEM_DATA],
            ['Situação', registro.enquete.arquivada ? 'Arquivada' : 'Em andamento'],
        ];
        if (registro.enquete.modalidade === 'publicacao') {
            // Perfis da modalidade de aviso na escolha, depois do Tipo (vazio = todos).
            linhas.splice(3, 0, ['Perfis da modalidade', celulaPerfis(registro.modalidadeperfis)]);
        }
        if (registro.texto) {
            linhas.push(['Texto', registro.texto]);
        }
        for (const campo of registro.campos) {
            linhas.push([campo.rotulo, campo.valor]);
        }
        linhas.push([]);

        if (registro.lista) {
            const diario = registro.lista.lista?.diario === true;
            linhas.push(['Eventos']);
            for (const evento of registro.lista.eventos) {
                linhas.push([evento.nome, dataCurta(evento.data), evento.starttime, evento.endtime]);
            }
            linhas.push([]);
            if (diario) {
                // O diário não tem presença: as colunas são a observação e os fatos.
                linhas.push(['Fatos observados']);
                for (const fato of registro.lista.lista?.fatos ?? []) {
                    linhas.push([fato.sigla, fato.name, fato.title]);
                }
                linhas.push([]);
                linhas.push(['Discente', 'E-mail', 'Observação', 'Fatos observados']);
                for (const aluno of registro.lista.alunos) {
                    linhas.push([aluno.nome, aluno.email, aluno.observacao ?? '', (aluno.fatos ?? []).join(' | ')]);
                }
            } else {
                linhas.push(['Discente', 'E-mail', 'Presença', 'Sigla do motivo', 'Motivo', 'Observação']);
                for (const aluno of registro.lista.alunos) {
                    linhas.push([aluno.nome, aluno.email, aluno.presenca === 'P' ? 'Presente' : 'Ausente',
                        aluno.motivosigla, aluno.motivo, aluno.observacao ?? '']);
                }
            }
            linhas.push([]);
        }

        linhas.push(...linhasPareceresCsv(registro.pareceres));
        linhas.push(...linhasEtapasCsv(registro.etapas));

        baixarCsv(`relatorio-${registro.enquete.title.toLowerCase()}.csv`, linhas);
    }

    /**
     * Exporta as enquetes selecionadas (ou a lista filtrada) numa matriz CSV:
     * **uma coluna por pergunta e uma linha por resposta**.
     *
     * A matriz só fecha com enquetes da mesma modalidade, por isso a seleção trava
     * na modalidade da primeira marca. As respostas vêm da API sem o limite da tela:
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
        // Colunas na ordem das perguntas da modalidade (a primeira resposta já traz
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
        // Sem a coluna Título (a enquete é identificada na primeira coluna): a
        // data e a hora da resposta ficam em colunas próprias.
        const linhas: string[][] = [[
            'Enquete', 'Modalidade', 'Perfis da modalidade', 'Respondente', 'Data', 'hora',
            ...ordens.map((ordem) => `${ordem}. ${colunas.get(ordem) ?? ''}`),
        ]];
        for (const item of respostasExportar) {
            const porOrdem = new Map(item.itens.map((pergunta) => [pergunta.ordem, pergunta.resposta]));
            linhas.push([
                item.enquete.name,
                item.modalidade,
                celulaPerfis(item.modalidadeperfis),
                item.anonima ? 'Anônima' : item.usuario,
                dataCurta(item.timecreated),
                horaCurta(item.timecreated),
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
            'Formulário', 'Título', 'Tipo', 'Perfis da modalidade', 'Recebido em', 'Descrição', 'Etapa atual', 'Etapas concluídas',
            'Total de etapas', 'Progresso (%)', 'Check-list', 'Tempo na etapa (dias)', 'Situação', 'Pareceres', 'Anexo',
        ]];
        const agora = Math.floor(Date.now() / 1000);
        for (const informe of informesDaExportacao) {
            const fluxo = valoresFluxo(informe, agora, 'Arquivado');
            linhas.push([
                informe.name,
                informe.title,
                informe.tipo,
                celulaPerfis(informe.modalidadeperfis),
                data(informe.timecreated),
                fluxo.etapa,
                fluxo.concluidas,
                fluxo.total,
                fluxo.progresso,
                celulaChecklist(informe.checklist),
                fluxo.tempo,
                fluxo.situacao,
                String((informe.pareceres ?? []).length),
                informe.arquivo?.nome ?? '',
            ]);
        }
        baixarCsv('relatorio-informes.csv', linhas);
    }

    /**
     * Exporta as listas de presença selecionadas (ou a lista filtrada) em CSV.
     *
     * As colunas repetem a tabela: código, período, eventos, discentes e o
     * andamento do fluxo com os mesmos helpers da tela.
     */
    function exportarListasCsv(): void {
        const linhas: string[][] = [[
            'Lista de presença', 'Título', 'Tipo', 'Criada em', 'Eventos', 'Discentes', 'Etapa atual',
            'Etapas concluídas', 'Total de etapas', 'Progresso (%)', 'Tempo na etapa (dias)', 'Situação',
        ]];
        const agora = Math.floor(Date.now() / 1000);
        for (const lista of listasDaExportacao) {
            const fluxo = valoresFluxo(lista, agora, 'Arquivada');
            linhas.push([
                lista.name,
                lista.title,
                lista.tipo,
                data(lista.timecreated),
                String(lista.eventos),
                String(lista.estudantes),
                fluxo.etapa,
                fluxo.concluidas,
                fluxo.total,
                fluxo.progresso,
                fluxo.tempo,
                fluxo.situacao,
            ]);
        }
        baixarCsv('relatorio-listas-presenca.csv', linhas);
    }

    /**
     * Exporta os diários de instrução selecionados (ou a lista filtrada) em CSV.
     *
     * As colunas repetem a tabela; estudantes, ementas e fatos observados ficam
     * no detalhe de cada diário.
     */
    function exportarDiariosCsv(): void {
        const linhas: string[][] = [[
            'Diário de instrução', 'Título', 'Tipo', 'Criado em', 'Eventos', 'Discentes', 'Etapa atual',
            'Etapas concluídas', 'Total de etapas', 'Progresso (%)', 'Tempo na etapa (dias)', 'Situação',
        ]];
        const agora = Math.floor(Date.now() / 1000);
        for (const diario of diariosDaExportacao) {
            const fluxo = valoresFluxo(diario, agora, 'Arquivado');
            linhas.push([
                diario.name,
                diario.title,
                diario.tipo,
                data(diario.timecreated),
                String(diario.eventos),
                String(diario.estudantes),
                fluxo.etapa,
                fluxo.concluidas,
                fluxo.total,
                fluxo.progresso,
                fluxo.tempo,
                fluxo.situacao,
            ]);
        }
        baixarCsv('relatorio-diarios.csv', linhas);
    }

    /**
     * Exporta em CSV só os estudantes visíveis no detalhe (filtro de presença e
     * busca), para a planilha bater com a tabela da tela.
     */
    function exportarEstudantesCsv(): void {
        if (!registro?.lista) {
            return;
        }
        const linhas: string[][] = [['Discente', 'E-mail', 'Presença', 'Sigla do motivo', 'Motivo', 'Observação']];
        for (const aluno of alunosFiltrados) {
            linhas.push([aluno.nome, aluno.email, aluno.presenca === 'P' ? 'Presente' : 'Ausente',
                aluno.motivosigla, aluno.motivo, aluno.observacao ?? '']);
        }
        baixarCsv(`lista-presenca-${registro.enquete.title.toLowerCase()}-discentes.csv`, linhas);
    }

    /**
     * Exporta a lista filtrada de avisos em CSV.
     *
     * As colunas repetem a tabela do relatório (inclusive progresso e tempo na
     * etapa) e o texto vai sem marcação, para a planilha não quebrar em várias
     * linhas. A exportação respeita o filtro da tela: o que está na tabela é o
     * que sai no arquivo.
     */
    function exportarPublicacoesCsv(): void {
        const linhas: string[][] = [[
            'Aviso', 'Título', 'Tipo', 'Perfis da modalidade', 'Criada em', 'Etapa atual', 'Etapas concluídas',
            'Total de etapas', 'Progresso (%)', 'Check-list', 'Tempo na etapa (dias)', 'Situação', 'Pareceres', 'Texto',
        ]];
        const agora = Math.floor(Date.now() / 1000);
        for (const publicacao of publicacoesDaExportacao) {
            const fluxo = valoresFluxo(publicacao, agora, 'Arquivada');
            linhas.push([
                publicacao.name,
                publicacao.title,
                publicacao.tipo,
                celulaPerfis(publicacao.modalidadeperfis),
                data(publicacao.timecreated),
                fluxo.etapa,
                fluxo.concluidas,
                fluxo.total,
                fluxo.progresso,
                celulaChecklist(publicacao.checklist),
                fluxo.tempo,
                fluxo.situacao,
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
            ['Título', relatorio.enquete.title],
            ['Tipo', relatorio.enquete.tipo],
            ['Modalidade', relatorio.enquete.modalidade],
            ['Perfis da modalidade', celulaPerfis(relatorio.enquete.modalidadeperfis)],
            ['Anônima', relatorio.enquete.anonima ? 'Sim' : 'Não'],
            ['Período', `${dataCurta(relatorio.enquete.datainicio)} a ${dataCurta(relatorio.enquete.datafim)}`],
            ['Encaminhados', String(relatorio.estatisticas.enviados)],
            ['Respondidos', String(relatorio.estatisticas.respondidos)],
            ['Pendentes', String(relatorio.estatisticas.pendentes)],
            ['Taxa de resposta', `${relatorio.estatisticas.taxa}%`],
            [],
        ];

        linhas.push(...linhasPareceresCsv(relatorio.pareceres));

        linhas.push(['Pergunta', 'Tipo', 'Resposta', 'Respondente ou total']);
        // A lista já vem sem os rótulos: a numeração é a posição da pergunta respondível.
        relatorio.perguntas.forEach((pergunta, indice) => {
            const titulo = `${indice + 1}. ${pergunta.enunciado}`;
            if (pergunta.tipo === 'curta' || pergunta.tipo === 'longa') {
                if (!pergunta.textos.length) {
                    linhas.push([titulo, rotuloTipo(pergunta.tipo), 'Sem respostas', '0']);
                }
                for (const texto of pergunta.textos) {
                    linhas.push([titulo, rotuloTipo(pergunta.tipo), texto.resposta, texto.respondente]);
                }
                return;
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
        });

        baixarCsv(`relatorio-${relatorio.enquete.title.toLowerCase()}.csv`, linhas);
    }

    /** Abre a caixa de impressão do navegador (Imprimir/PDF). */
    function imprimir(): void {
        window.print();
    }

    /**
     * "Relatório em PDF" das listas de presença (card do relatório).
     *
     * Carrega o detalhe de cada lista escolhida no card, monta as fichas de
     * presença à instrução (modelo listaPresencaPDF.odt, uma por dia e agenda) e
     * abre a caixa de impressão. O bloco é descartado no `afterprint`, para a
     * impressão seguinte não herdar as listas desta.
     *
     * Com `diarios`, é o "Relatório em PDF" dos diários de instrução: os mesmos
     * passos, com as fichas do modelo diarioInstrucaoPDF.odt.
     */
    async function imprimirListas(origem: ResumoLista[], filtro: FiltroPdfListas, diarios = false): Promise<void> {
        if (!origem.length) {
            return;
        }
        preparandoImpressao = true;
        erroImpressao = '';
        impressaoDiarios = diarios;
        // Curso escolhido no card: vai para o "Nome do curso" da ficha.
        filtroImpressao = filtro;
        try {
            const detalhes = await Promise.all(origem.map(async (lista) => {
                const resposta = await operationApi<{ registro: RegistroRelatorio }>(
                    config.apiUrl,
                    config.sesskey,
                    'relatorio_registro',
                    { enqueteid: lista.id },
                );
                if (!resposta.ok) {
                    throw new Error(resposta.error);
                }
                return resposta.registro;
            }));
            listasImpressao = detalhes.filter((detalhe) => detalhe.lista !== null);
            if (!listasImpressao.length) {
                erroImpressao = diarios
                    ? 'Nenhum dos diários selecionados tem dados para imprimir.'
                    : 'Nenhuma das listas selecionadas tem dados para imprimir.';
                return;
            }
            await tick();
            // Só as fichas vão para o PDF: o resto da página sai com display: none
            // enquanto a marca estiver no <body> (tirada no `afterprint`).
            document.body.classList.add('gs-imprimindo-fichas');
            window.print();
        } catch (erro) {
            document.body.classList.remove('gs-imprimindo-fichas');
            erroImpressao = erro instanceof Error && erro.message
                ? erro.message
                : (diarios
                    ? 'Não foi possível preparar os diários para impressão.'
                    : 'Não foi possível preparar as listas para impressão.');
        } finally {
            preparandoImpressao = false;
        }
    }

    /** Detalhe de fluxo compartilhado (§12) do informe do Relatório. */
    let resultadoInforme = $derived(relatorioInforme ? {
        enquete: {
            id: relatorioInforme.id,
            name: relatorioInforme.name,
            title: relatorioInforme.title,
            modalidade: 'informe',
            timecreated: relatorioInforme.timecreated,
            arquivadaem: relatorioInforme.arquivadaem ?? 0,
            arquivadapor: relatorioInforme.arquivadapor ?? '',
            criadopor: relatorioInforme.criadopor ?? '',
            semfluxo: relatorioInforme.semfluxo ?? false,
            acompanhante: relatorioInforme.acompanhante ?? '',
        },
        arquivo: relatorioInforme.arquivo ?? null,
        checklist: relatorioInforme.checklist ?? [],
        informecampos: relatorioInforme.campos ?? [],
        etapas: relatorioInforme.etapas,
        etapaatual: relatorioInforme.etapaatual,
        pareceres: relatorioInforme.pareceres,
    } : null);

    /** Detalhe de fluxo compartilhado (§12) da lista, do diário e do aviso. */
    let resultadoRegistro = $derived(registro ? {
        enquete: {
            id: registro.enquete.id,
            name: registro.enquete.name,
            title: registro.enquete.title,
            modalidade: registro.enquete.modalidade,
            timecreated: registro.enquete.timecreated,
            arquivadaem: registro.enquete.arquivadaem ?? 0,
            arquivadapor: registro.enquete.arquivadapor ?? '',
            criadopor: registro.enquete.criadopor,
        },
        texto: registro.texto,
        // O detalhe compartilhado mostra rótulo e valor; o tipo do slot é texto livre.
        campos: (registro.campos ?? []).map((campo) => ({ ...campo, tipo: 'texto' })),
        checklist: registro.checklist ?? [],
        // `undefined` (e não `null`) é o contrato do detalhe compartilhado, que usa
        // `id` no discente e a presença como `P`/`A` (§12).
        lista: registro.lista ? {
            lista: registro.lista.lista,
            eventos: registro.lista.eventos,
            alunos: registro.lista.alunos.map((aluno) => ({
                id: aluno.userid,
                nome: aluno.nome,
                presenca: aluno.presenca === 'P' ? 'P' as const
                    : aluno.presenca === 'A' ? 'A' as const : undefined,
                motivo: aluno.motivo,
                observacao: aluno.observacao,
                fatos: aluno.fatos,
            })),
        } : undefined,
        etapas: registro.etapas,
        etapaatual: registro.etapaatual,
        pareceres: registro.pareceres,
    } : null);
</script>

<!-- Perfil de acesso acima do cabeçalho "Relatório" (impresso pelo PHP): um só,
     nas duas vistas (Dashboard e Relatório detalhado). -->
<div class="gs-perfil-topo" use:antesDoCabecalho>
    <PerfilAcesso perfis={perfisAcesso} />
</div>


{#snippet icone(nome: string)}
    {#if nome === 'enquete'}
        <ClipboardListOutline />
    {:else if nome === 'diario'}
        <BookOutline />
    {:else if nome === 'informe'}
        <FileLinesOutline />
    {:else if nome === 'lista_presenca'}
        <ClipboardCheckOutline />
    {:else if nome === 'publicacao'}
        <BullhornOutline />
    {:else if nome === 'programacao'}
        <CalendarWeekOutline />
    {:else if nome === 'curso'}
        <SchoolOutline />
    {:else if nome === 'neuro'}
        <BrainOutline />
    {:else if nome === 'explorador'}
        <ShareNodesOutline />
    {:else if nome === 'dashboard'}
        <GridOutline />
    {:else if nome === 'historico'}
        <GraduationCapOutline />
    {:else if nome === 'docente'}
        <UserGraduateOutline />
    {:else}
        <ArchiveOutline />
    {/if}
{/snippet}

{#snippet menuRelatorios()}
    <!-- Sidebar das seções: aparece no Dashboard e no Relatório detalhado (§1).
         O Dashboard é o primeiro item, destacado dos relatórios pelo divisor. -->
    <nav class="gs-menu gs-detalhado-menu" aria-label="Seções do relatório">
        {#if podeChaveReport('rel_dashboard')}
        <button type="button" class="sys-botao sys-btn-quadrado gs-menu-item" use:dica
            class:gs-menu-ativo={vista === 'dashboard'}
            aria-label="Dashboard" data-dica="Dashboard"
            aria-current={vista === 'dashboard' ? 'page' : undefined}
            onclick={voltarAoDashboard}>
            {@render icone('dashboard')}
        </button>
        {/if}
        <hr class="gs-detalhado-divisor" />
        <div class="gs-menu-grupo" role="group" aria-label="Relatórios">
            {#each itensSidebar as item (item.modo ?? item.secao)}
                {#if item.separador}
                    <hr class="gs-detalhado-divisor" />
                {/if}
                <button type="button" class="sys-botao sys-btn-quadrado gs-menu-item" use:dica
                    class:gs-menu-ativo={itemSidebarAtivo(item)}
                    aria-label={item.rotulo} data-dica={item.rotulo}
                    aria-current={itemSidebarAtivo(item) ? 'page' : undefined}
                    onclick={(evento) => abrirItemSidebar(evento, item)}>
                    {@render icone(item.modo ?? item.secao ?? '')}
                </button>
            {/each}
        </div>

        <!-- Análise e Arquivo não têm mais itens na sidebar: cada modalidade abre
             os seus no próprio relatório, logo abaixo do cabeçalho (§1). -->
    </nav>
{/snippet}

{#if vista === 'dashboard' && podeChaveReport('rel_dashboard')}
<section class="gs-app">
    <!-- Sem view não há Dashboard: os atalhos das telas por estudante saíram do
         cartão (abrem pelos botões do Dashboard) e sobram os quatro de Análise
         e os quatro de Arquivo, separados por divisor (§6). -->
    {#if !podeVer}
    <div class="sys-cartao-atalho gs-atalhos gs-atalhos-grupos">
        {#if podeAnalisar}
            <div class="gs-atalhos-grupo">
                <button type="button" class="sys-botao sys-btn-quadrado-rotulo" aria-haspopup="dialog"
                    onclick={(evento) => abrirAnalise(evento, 'enquete')}>
                    <ClipboardListOutline />
                    <span>Análise de enquete</span>
                </button>
                <button type="button" class="sys-botao sys-btn-quadrado-rotulo" aria-haspopup="dialog"
                    onclick={(evento) => abrirAnalise(evento, 'informe')}>
                    <IconeInforme />
                    <span>Análise de formulário</span>
                </button>
                <button type="button" class="sys-botao sys-btn-quadrado-rotulo" aria-haspopup="dialog"
                    onclick={(evento) => abrirAnalise(evento, 'publicacao')}>
                    <IconePublicacao />
                    <span>Análise de aviso</span>
                </button>
                <button type="button" class="sys-botao sys-btn-quadrado-rotulo" aria-haspopup="dialog"
                    onclick={(evento) => abrirAnalise(evento, 'lista_presenca')}>
                    <ClipboardCheckOutline />
                    <span>Análise de lista de presença</span>
                </button>
            </div>
        {/if}

        {#if !podeVer && podeArquivar}
            <div class="gs-atalhos-grupo">
                <button type="button" class="sys-botao sys-btn-quadrado-rotulo" aria-haspopup="dialog"
                    onclick={(evento) => abrirArquivo(evento, 'enquete')}>
                    <ClipboardListOutline />
                    <span>Arquivo de enquete</span>
                </button>
                <button type="button" class="sys-botao sys-btn-quadrado-rotulo" aria-haspopup="dialog"
                    onclick={(evento) => abrirArquivo(evento, 'informe')}>
                    <IconeInforme />
                    <span>Arquivo de formulário</span>
                </button>
                <button type="button" class="sys-botao sys-btn-quadrado-rotulo" aria-haspopup="dialog"
                    onclick={(evento) => abrirArquivo(evento, 'publicacao')}>
                    <IconePublicacao />
                    <span>Arquivo de aviso</span>
                </button>
                <button type="button" class="sys-botao sys-btn-quadrado-rotulo" aria-haspopup="dialog"
                    onclick={(evento) => abrirArquivo(evento, 'lista_presenca')}>
                    <ClipboardCheckOutline />
                    <span>Arquivo de lista de presença</span>
                </button>
            </div>
        {/if}
    </div>
    {/if}

    <!-- O Dashboard abre a vista e os botões dele levam às telas por estudante e
         ao Relatório detalhado. Quem só tem tarefa de análise/arquivamento não
         tem view e não o vê. -->
    {#if podeVer}
        <div class="gs-detalhado">
            {@render menuRelatorios()}
            <div class="gs-detalhado-corpo">
        <!-- Sem a faixa do título "Dashboard": o nome fica só no `aria-label`. -->
        <section class="sys-cartao" aria-label="Dashboard">
            <div class="sys-cartao-corpo">
                <!-- As telas por estudante e o Relatório detalhado abrem pela
                     sidebar; o card não repete os botões (§1). -->
                <DashboardPainel config={{
                    section: config.section,
                    sesskey: config.sesskey,
                    apiUrl: config.apiUrl,
                    relatoriosUrl,
                }} />
            </div>
        </section>
            </div>
        </div>
    {/if}
</section>
{/if}

{#if vista === 'detalhado'}
    <section class="gs-detalhado" aria-label="Relatório detalhado">
        {#if podeVer}
            <!-- Sidebar das seções: relatórios, Análise e Arquivo (§1). Trocar de item
                 não sai da página nem abre camada: a vista muda no lugar. -->
            {@render menuRelatorios()}
        {/if}

        <div class="gs-detalhado-corpo">
            {#if analiseAlvo}
                <!-- A Análise abre em card próprio, como o relatório da
                     modalidade: o app fica dentro do corpo do cartão, com a
                     faixa escura do título dele (§1). -->
                <section class="sys-cartao" aria-label="Análise de enquete">
                    <div class="sys-cartao-corpo">
                        <AnalisesEnquete
                            config={{ section: config.section, sesskey: config.sesskey, apiUrl: config.apiUrl,
                                podeGerir: config.podeGerir }}
                            naPagina
                            modoInicial={analiseAlvo === 'diario' ? 'lista_presenca' : analiseAlvo}
                            registroInicial={analiseRegistro}
                            diario={analiseDiario}
                            rotina={analiseRotina}
                            aoAtualizar={atualizarRelatorios}
                            aoAbrirRelatorio={voltarAoRelatorio} />
                    </div>
                </section>
            {:else if arquivoAlvo}
                <!-- O Arquivo abre em card próprio, como a Análise e o
                     relatório da modalidade (§1). -->
                <section class="sys-cartao" aria-label="Arquivo de enquete">
                    <div class="sys-cartao-corpo">
                        <ArquivoEnquete
                            config={{ section: config.section, sesskey: config.sesskey, apiUrl: config.apiUrl,
                                podeGerir: config.podeGerir }}
                            naPagina
                            modoInicial={arquivoAlvo === 'diario' ? 'lista_presenca' : arquivoAlvo}
                            registroInicial={arquivoRegistro}
                            diario={arquivoDiario}
                            rotina={arquivoRotina}
                            aoAtualizar={atualizarRelatorios}
                            aoAbrirRelatorio={voltarAoRelatorio} />
                    </div>
                </section>
            {:else if secaoAtiva === 'neuro'}
                <NeuroRelatorio
                    config={{ section: config.section, sesskey: config.sesskey, apiUrl: config.apiUrl }}
                    podeGerir={config.podeGerir === true}
                    naPagina />
            {:else if secaoAtiva === 'explorador'}
                <ExploradorFormacao
                    config={{ section: config.section, sesskey: config.sesskey, apiUrl: config.apiUrl }}
                    naPagina />
            {:else if secaoAtiva === 'historico'}
                <HistoricoDiscente
                    config={{ section: config.section, sesskey: config.sesskey, apiUrl: config.apiUrl }}
                    podeGerir={config.podeGerir === true}
                    mostrarDiagnostico={podeChaveReport('rel_neuro')}
                    naPagina />
            {:else if secaoAtiva === 'docente'}
                <HistoricoDocente
                    config={{ section: config.section, sesskey: config.sesskey, apiUrl: config.apiUrl }} />
            {:else if modo === 'rotina'}
                <!-- Diário de rotina: painel próprio, com os atalhos de Análise e
                     Arquivo da modalidade e os registros de cada diário. -->
                <PainelRotinas {rotinas} {podeAnalisar} {podeArquivar}
                    aoAnalisar={abrirAnaliseRotina} aoArquivar={abrirArquivoRotina} />
            {:else}
                <!-- Cabeçalho da modalidade (§6). No Relatório de enquetes ele é
                     impresso dentro do card dos filtros, junto dos botões de
                     Análise/Arquivo de enquete. -->
                {#snippet cabecalhoRelatorio()}
                    <div class="sys-faixa-escura">
                        <h2 id="gs-relatorio-titulo">{tituloDoModo}</h2>
                        <p class="sys-muted">{descricaoDoModo}</p>
                    </div>
                {/snippet}
                <div class="gs-painel-relatorio">
                    <div class="gs-conteudo gs-relatorio">
                {#if secaoAtiva === 'relatorios'}
                    <!-- Cabeçalho da modalidade e botões de Análise/Arquivo no card
                         do relatório. No relatório de enquetes o accordion de
                         filtros, KPIs e gráficos fica em card próprio, separado
                         deste cabeçalho (§1). -->
                    <!-- No Relatório de enquetes o card do cabeçalho não aparece: só
                         a bottom navigation (fixa) segue no lugar, sem a moldura. -->
                    <section class="sys-cartao" class:gs-sem-cartao={semCartaoCabecalho}
                        aria-labelledby={semCartaoCabecalho ? undefined : 'gs-relatorio-titulo'}>
                        <div class="sys-cartao-corpo gs-cartao-cabecalho" class:gs-sem-cartao={semCartaoCabecalho}>
                            {#if !semCartaoCabecalho}
                                {@render cabecalhoRelatorio()}
                            {/if}
                            {#if modo === 'enquete'}
                                <!-- Ações do Relatório de enquetes na bottom navigation do
                                     Flowbite Svelte, fixa no rodapé da tela: um card de cada
                                     vez abaixo do cabeçalho, com o item ativo marcado (§1). -->
                                <BottomNav position="fixed" class="gs-bottom-nav"
                                    classes={{ inner: colunasBottomNav }}
                                    aria-label="Ações do relatório de enquetes">
                                    {#if podeAnalisar}
                                        <BottomNavItem btnName="Análise de enquete" active={analiseEnqueteAberta}
                                            aria-pressed={analiseEnqueteAberta} aria-controls="gs-enquete-analise"
                                            onclick={alternarAnaliseEnquete}>
                                            <ClipboardListOutline />
                                            <span class="gs-bn-rotulo">Análise de enquete</span>
                                        </BottomNavItem>
                                    {/if}
                                    {#if podeArquivar}
                                        <BottomNavItem btnName="Arquivo de enquete" active={arquivoEnqueteAberto}
                                            aria-pressed={arquivoEnqueteAberto} aria-controls="gs-enquete-arquivo"
                                            onclick={alternarArquivoEnquete}>
                                            <ArchiveOutline />
                                            <span class="gs-bn-rotulo">Arquivo de enquete</span>
                                        </BottomNavItem>
                                    {/if}
                                    <BottomNavItem btnName="Indicadores" active={indicadoresAbertos}
                                        aria-pressed={indicadoresAbertos} onclick={alternarIndicadores}>
                                        <GridOutline />
                                        <span class="gs-bn-rotulo">Indicadores</span>
                                    </BottomNavItem>
                                    <BottomNavItem btnName="Cadastrados" active={cadastradosAbertos}
                                        aria-pressed={cadastradosAbertos} onclick={alternarCadastrados}>
                                        <ListOutline />
                                        <span class="gs-bn-rotulo">Cadastrados</span>
                                    </BottomNavItem>
                                </BottomNav>
                            {/if}
                    {#if modo === 'informe'}
                        <!-- Mesma bottom navigation do Relatório de enquetes (Flowbite
                             Svelte, fixa no rodapé): um card de cada vez, item ativo marcado. -->
                        <BottomNav position="fixed" class="gs-bottom-nav"
                            classes={{ inner: colunasBottomNav }}
                            aria-label="Ações do relatório de formulários">
                            {#if podeAnalisar}
                                <BottomNavItem btnName="Análise de formulário" active={analiseEnqueteAberta}
                                    aria-pressed={analiseEnqueteAberta} aria-controls="gs-enquete-analise"
                                    onclick={alternarAnaliseEnquete}>
                                    <IconeInforme />
                                    <span class="gs-bn-rotulo">Análise de formulário</span>
                                </BottomNavItem>
                            {/if}
                            {#if podeArquivar}
                                <BottomNavItem btnName="Arquivo de formulário" active={arquivoEnqueteAberto}
                                    aria-pressed={arquivoEnqueteAberto} aria-controls="gs-enquete-arquivo"
                                    onclick={alternarArquivoEnquete}>
                                    <ArchiveOutline />
                                    <span class="gs-bn-rotulo">Arquivo de formulário</span>
                                </BottomNavItem>
                            {/if}
                            <BottomNavItem btnName="Indicadores" active={indicadoresAbertos}
                                aria-pressed={indicadoresAbertos} onclick={alternarIndicadores}>
                                <GridOutline />
                                <span class="gs-bn-rotulo">Indicadores</span>
                            </BottomNavItem>
                            <BottomNavItem btnName="Cadastrados" active={cadastradosAbertos}
                                aria-pressed={cadastradosAbertos} onclick={alternarCadastrados}>
                                <ListOutline />
                                <span class="gs-bn-rotulo">Cadastrados</span>
                            </BottomNavItem>
                        </BottomNav>
                    {/if}
                    {#if modo === 'publicacao'}
                        <!-- Mesma bottom navigation do Relatório de enquetes (Flowbite
                             Svelte, fixa no rodapé): um card de cada vez, item ativo marcado. -->
                        <BottomNav position="fixed" class="gs-bottom-nav"
                            classes={{ inner: colunasBottomNav }}
                            aria-label="Ações do relatório de avisos">
                            <!-- Análise e Arquivo num item só: a tabela única com o filtro
                                 de situação (Em análise, Analisada, Pendente, Arquivada). -->
                            {#if podeAnalisar || podeArquivar}
                                <BottomNavItem btnName="Análise e arquivo" active={tarefasAbertas}
                                    aria-pressed={tarefasAbertas} aria-controls="gs-aviso-tarefas"
                                    onclick={alternarTarefas}>
                                    <IconePublicacao />
                                    <span class="gs-bn-rotulo">Análise e arquivo</span>
                                </BottomNavItem>
                            {/if}
                            <BottomNavItem btnName="Indicadores" active={indicadoresAbertos}
                                aria-pressed={indicadoresAbertos} onclick={alternarIndicadores}>
                                <GridOutline />
                                <span class="gs-bn-rotulo">Indicadores</span>
                            </BottomNavItem>
                            <BottomNavItem btnName="Cadastrados" active={cadastradosAbertos}
                                aria-pressed={cadastradosAbertos} onclick={alternarCadastrados}>
                                <ListOutline />
                                <span class="gs-bn-rotulo">Cadastrados</span>
                            </BottomNavItem>
                        </BottomNav>
                    {/if}
                    {#if modo === 'lista_presenca'}
                        <!-- Mesma bottom navigation do Relatório de enquetes (Flowbite
                             Svelte, fixa no rodapé), com o Relatório em PDF depois de
                             Cadastrados: um card de cada vez, item ativo marcado. -->
                        <BottomNav position="fixed" class="gs-bottom-nav"
                            classes={{ inner: colunasBottomNav }}
                            aria-label="Ações do relatório de listas de presença">
                            {#if podeAnalisar}
                                <BottomNavItem btnName="Análise de lista de presença" active={analiseEnqueteAberta}
                                    aria-pressed={analiseEnqueteAberta} aria-controls="gs-enquete-analise"
                                    onclick={alternarAnaliseEnquete}>
                                    <ClipboardCheckOutline />
                                    <span class="gs-bn-rotulo">Análise de lista de presença</span>
                                </BottomNavItem>
                            {/if}
                            {#if podeArquivar}
                                <BottomNavItem btnName="Arquivo de lista de presença" active={arquivoEnqueteAberto}
                                    aria-pressed={arquivoEnqueteAberto} aria-controls="gs-enquete-arquivo"
                                    onclick={alternarArquivoEnquete}>
                                    <ArchiveOutline />
                                    <span class="gs-bn-rotulo">Arquivo de lista de presença</span>
                                </BottomNavItem>
                            {/if}
                            <BottomNavItem btnName="Indicadores" active={indicadoresAbertos}
                                aria-pressed={indicadoresAbertos} onclick={alternarIndicadores}>
                                <GridOutline />
                                <span class="gs-bn-rotulo">Indicadores</span>
                            </BottomNavItem>
                            <BottomNavItem btnName="Cadastrados" active={cadastradosAbertos}
                                aria-pressed={cadastradosAbertos} onclick={alternarCadastrados}>
                                <ListOutline />
                                <span class="gs-bn-rotulo">Cadastrados</span>
                            </BottomNavItem>
                            <BottomNavItem btnName="Relatório em PDF" active={pdfAberto}
                                aria-pressed={pdfAberto} aria-controls="gs-lista-pdf" onclick={alternarPdf}>
                                <FilePdfOutline />
                                <span class="gs-bn-rotulo">Relatório em PDF</span>
                            </BottomNavItem>
                        </BottomNav>
                    {/if}
                    {#if modo === 'diario'}
                        <!-- Mesma bottom navigation do Relatório de enquetes (Flowbite
                             Svelte, fixa no rodapé), com o Relatório em PDF depois de
                             Cadastrados: um card de cada vez, item ativo marcado. -->
                        <BottomNav position="fixed" class="gs-bottom-nav"
                            classes={{ inner: colunasBottomNav }}
                            aria-label="Ações do relatório de diários de instrução">
                            {#if podeAnalisar}
                                <BottomNavItem btnName="Análise de diário de instrução" active={analiseEnqueteAberta}
                                    aria-pressed={analiseEnqueteAberta} aria-controls="gs-enquete-analise"
                                    onclick={alternarAnaliseEnquete}>
                                    <BookOutline />
                                    <span class="gs-bn-rotulo">Análise de diário de instrução</span>
                                </BottomNavItem>
                            {/if}
                            {#if podeArquivar}
                                <BottomNavItem btnName="Arquivo de diário de instrução" active={arquivoEnqueteAberto}
                                    aria-pressed={arquivoEnqueteAberto} aria-controls="gs-enquete-arquivo"
                                    onclick={alternarArquivoEnquete}>
                                    <ArchiveOutline />
                                    <span class="gs-bn-rotulo">Arquivo de diário de instrução</span>
                                </BottomNavItem>
                            {/if}
                            <BottomNavItem btnName="Indicadores" active={indicadoresAbertos}
                                aria-pressed={indicadoresAbertos} onclick={alternarIndicadores}>
                                <GridOutline />
                                <span class="gs-bn-rotulo">Indicadores</span>
                            </BottomNavItem>
                            <BottomNavItem btnName="Cadastrados" active={cadastradosAbertos}
                                aria-pressed={cadastradosAbertos} onclick={alternarCadastrados}>
                                <ListOutline />
                                <span class="gs-bn-rotulo">Cadastrados</span>
                            </BottomNavItem>
                            <BottomNavItem btnName="Relatório em PDF" active={pdfAberto}
                                aria-pressed={pdfAberto} aria-controls="gs-diario-pdf" onclick={alternarPdf}>
                                <FilePdfOutline />
                                <span class="gs-bn-rotulo">Relatório em PDF</span>
                            </BottomNavItem>
                        </BottomNav>
                    {/if}
                    {#if modo === 'programacao'}
                        <!-- Mesma bottom navigation do Relatório de enquetes (Flowbite
                             Svelte, fixa no rodapé). A programação não tem Análise nem
                             Arquivo: só Indicadores e Cadastrados. -->
                        <BottomNav position="fixed" class="gs-bottom-nav"
                            classes={{ inner: 'grid-cols-2' }}
                            aria-label="Ações do relatório de programação">
                            <BottomNavItem btnName="Indicadores" active={indicadoresAbertos}
                                aria-pressed={indicadoresAbertos} onclick={alternarIndicadores}>
                                <GridOutline />
                                <span class="gs-bn-rotulo">Indicadores</span>
                            </BottomNavItem>
                            <BottomNavItem btnName="Cadastrados" active={cadastradosAbertos}
                                aria-pressed={cadastradosAbertos} onclick={alternarCadastrados}>
                                <ListOutline />
                                <span class="gs-bn-rotulo">Cadastrados</span>
                            </BottomNavItem>
                        </BottomNav>
                    {/if}
                    {#if modo === 'curso'}
                        <!-- Mesma bottom navigation do Relatório de enquetes (Flowbite
                             Svelte, fixa no rodapé). Cursos não têm Análise nem Arquivo:
                             só Indicadores e Cadastrados. -->
                        <BottomNav position="fixed" class="gs-bottom-nav"
                            classes={{ inner: 'grid-cols-2' }}
                            aria-label="Ações do relatório de cursos">
                            <BottomNavItem btnName="Indicadores" active={indicadoresAbertos}
                                aria-pressed={indicadoresAbertos} onclick={alternarIndicadores}>
                                <GridOutline />
                                <span class="gs-bn-rotulo">Indicadores</span>
                            </BottomNavItem>
                            <BottomNavItem btnName="Cadastrados" active={cadastradosAbertos}
                                aria-pressed={cadastradosAbertos} onclick={alternarCadastrados}>
                                <ListOutline />
                                <span class="gs-bn-rotulo">Cadastrados</span>
                            </BottomNavItem>
                        </BottomNav>
                    {/if}
                        </div>

                        {#if !modoComCards}
                            {@render filtrosIndicadores()}
                        {/if}
                    </section>

                    {#if modoComCards && analiseEnqueteAberta && podeAnalisar}
                        <!-- Análise de enquete no mesmo lugar do card de filtros,
                             indicadores e gráficos: o relatório continua na página. -->
                        <section id="gs-enquete-analise" class="sys-cartao gs-cartao-filtros"
                            aria-label={modo === 'informe' ? 'Análise de formulário' : modo === 'lista_presenca' ? 'Análise de lista de presença' : modo === 'publicacao' ? 'Análise de aviso' : modo === 'diario' ? 'Análise de diário de instrução' : 'Análise de enquete'}>
                            <div class="sys-cartao-corpo">
                                {#key `${modo}-${analiseEnqueteRegistro}`}
                                    <AnalisesEnquete
                                        config={{ section: config.section, sesskey: config.sesskey, apiUrl: config.apiUrl,
                                            podeGerir: config.podeGerir }}
                                        naPagina
                                        semCabecalho
                                        modoInicial={modo === 'informe' || modo === 'publicacao' || modo === 'lista_presenca' ? modo : modo === 'diario' ? 'lista_presenca' : 'enquete'}
                                        registroInicial={analiseEnqueteRegistro}
                                        diario={modo === 'diario'}
                                        aoAtualizar={atualizarRelatorios} />
                                {/key}
                            </div>
                        </section>
                    {/if}

                    {#if modoComCards && arquivoEnqueteAberto && podeArquivar}
                        <!-- Arquivo de enquete no mesmo lugar do card de filtros,
                             indicadores e gráficos: o relatório continua na página. -->
                        <section id="gs-enquete-arquivo" class="sys-cartao gs-cartao-filtros"
                            aria-label={modo === 'informe' ? 'Arquivo de formulário' : modo === 'lista_presenca' ? 'Arquivo de lista de presença' : modo === 'publicacao' ? 'Arquivo de aviso' : modo === 'diario' ? 'Arquivo de diário de instrução' : 'Arquivo de enquete'}>
                            <div class="sys-cartao-corpo">
                                {#key `${modo}-${arquivoEnqueteRegistro}`}
                                    <ArquivoEnquete
                                        config={{ section: config.section, sesskey: config.sesskey, apiUrl: config.apiUrl,
                                            podeGerir: config.podeGerir }}
                                        naPagina
                                        semCabecalho
                                        modoInicial={modo === 'informe' || modo === 'publicacao' || modo === 'lista_presenca' ? modo : modo === 'diario' ? 'lista_presenca' : 'enquete'}
                                        registroInicial={arquivoEnqueteRegistro}
                                        diario={modo === 'diario'}
                                        aoAtualizar={atualizarRelatorios} />
                                {/key}
                            </div>
                        </section>
                    {/if}

                    {#if modo === 'publicacao' && tarefasAbertas && (podeAnalisar || podeArquivar)}
                        <!-- Relatório de avisos: Análise e Arquivo numa tabela única. -->
                        <section id="gs-aviso-tarefas" class="sys-cartao gs-cartao-filtros"
                            aria-label="Análise e arquivo dos avisos">
                            <div class="sys-cartao-corpo">
                                <TarefasAviso {config}
                                    aoAviso={(tipo, texto) => toasts?.mostrar(tipo, texto)}
                                    aoAtualizar={atualizarRelatorios} />
                            </div>
                        </section>
                    {/if}

                    {#if modoComCards && indicadoresAbertos}
                        <!-- Filtros, indicadores e gráficos em card próprio, separado
                             do cabeçalho do Relatório de enquetes e mostrado pelo botão
                             Indicadores (§1). -->
                        <!-- Card simples, sem accordion nem título: o botão Indicadores
                             já mostra e esconde o conteúdo. -->
                        <section id="gs-enquete-indicadores" class="sys-cartao gs-cartao-filtros"
                            aria-label="Filtros, indicadores e gráficos">
                            <div class="sys-cartao-corpo gs-acordeao-corpo">
                                {@render conteudoIndicadores()}
                            </div>
                        </section>
                    {/if}

                        <!-- A barra de filtros é a mesma em todas as modalidades e entra
                             dentro do card do accordion, junto dos KPIs e dos gráficos
                             (§1). -->
                        {#snippet barraFiltros()}
                    <div class="gs-barra"
                        class:gs-barra-ampla={modo === 'informe' || modo === 'enquete'
                            || modo === 'publicacao' || modo === 'lista_presenca'
                            || modo === 'diario' || modo === 'programacao'
                            || modo === 'curso'}>
                        {#if modo !== 'programacao'}
                            <label class="gs-filtro">
                                <span>{modo === 'curso' ? 'Modalidade de curso' : 'Tipo'}</span>
                                <select class="sys-selecao sys-selecao-sm" bind:value={filtroTipo}>
                                    <option value="todos">Todos os tipos</option>
                                    {#each tiposDoModo as tipo (tipo)}
                                        <option value={tipo}>{tipo}</option>
                                    {/each}
                                </select>
                            </label>
                        {/if}
                        {#if modo !== 'programacao' && modo !== 'curso'}
                            <label class="gs-filtro">
                                <span>Situação</span>
                                <select class="sys-selecao sys-selecao-sm" bind:value={filtro}>
                                    <option value="todas">Todas</option>
                                    <option value="ativas">Ativas</option>
                                    <option value="arquivadas">Arquivadas</option>
                                </select>
                            </label>
                        {/if}
                        {#if modo === 'programacao'}
                            <label class="gs-filtro">
                                <span>Agenda</span>
                                <select class="sys-selecao sys-selecao-sm" bind:value={filtroProgramacaoAgenda}>
                                    <option value={0}>Todas</option>
                                    {#each agendasDaProgramacao as agenda (agenda.id)}
                                        <option value={agenda.id}>{agenda.nome}</option>
                                    {/each}
                                </select>
                            </label>
                            <label class="gs-filtro">
                                <span>Modalidade</span>
                                <select class="sys-selecao sys-selecao-sm" bind:value={filtroProgramacaoModalidade}>
                                    <option value={0}>Todos</option>
                                    {#each modalidadesDaProgramacao as modalidade (modalidade.id)}
                                        <option value={modalidade.id}>{modalidade.nome}</option>
                                    {/each}
                                </select>
                            </label>
                            <label class="gs-filtro">
                                <span>Período</span>
                                <span class="gs-barra-datas">
                                    <input type="date" class="sys-campo sys-campo-sm" aria-label="Programado a partir de"
                                        bind:value={filtroProgramacaoInicio} />
                                    <input type="date" class="sys-campo sys-campo-sm" aria-label="Programado até"
                                        bind:value={filtroProgramacaoFim} />
                                </span>
                            </label>
                            <label class="gs-filtro gs-filtro-busca">
                                <span>Buscar</span>
                                <input type="search" class="sys-campo sys-campo-sm"
                                    placeholder="Agenda, modalidade ou unidade" bind:value={buscaProgramacao} />
                            </label>
                        {/if}
                        {#if modo === 'curso'}
                            <label class="gs-filtro">
                                <span>Vínculo</span>
                                <select class="sys-selecao sys-selecao-sm" bind:value={filtroCursoVinculo}>
                                    <option value="todos">Todos</option>
                                    <option value="completo">Com vínculo completo</option>
                                    <option value="parcial">Vínculo parcial</option>
                                    <option value="sem">Sem vínculo</option>
                                </select>
                            </label>
                            <label class="gs-filtro">
                                <span>Projeto pedagógico</span>
                                <select class="sys-selecao sys-selecao-sm" bind:value={filtroCursoProjeto}>
                                    <option value={0}>Todos</option>
                                    {#each projetosDosCursos as projeto (projeto.id)}
                                        <option value={projeto.id}>{projeto.nome}</option>
                                    {/each}
                                </select>
                            </label>
                            <label class="gs-filtro">
                                <span>Currículo</span>
                                <select class="sys-selecao sys-selecao-sm" bind:value={filtroCursoCurriculo}>
                                    <option value={0}>Todos</option>
                                    {#each curriculosDosCursos as curriculo (curriculo.id)}
                                        <option value={curriculo.id}>{curriculo.nome}</option>
                                    {/each}
                                </select>
                            </label>
                            <label class="gs-filtro gs-filtro-busca">
                                <span>Buscar</span>
                                <input type="search" class="sys-campo sys-campo-sm"
                                    placeholder="Título, turma ou especialidade"
                                    bind:value={buscaCurso} />
                            </label>
                        {/if}
                        {#if modo === 'enquete'}
                            <label class="gs-filtro">
                                <span>Período</span>
                                <span class="gs-barra-datas">
                                    <input type="date" class="sys-campo sys-campo-sm" aria-label="Iniciadas a partir de"
                                        bind:value={filtroEnqueteInicio} />
                                    <input type="date" class="sys-campo sys-campo-sm" aria-label="Iniciadas até"
                                        bind:value={filtroEnqueteFim} />
                                </span>
                            </label>
                            <label class="gs-filtro">
                                <span>Modalidade</span>
                                <select class="sys-selecao sys-selecao-sm" bind:value={filtroEnqueteModalidade}>
                                    <option value={0}>Todos</option>
                                    {#each modalidadesDasEnquetes as modalidade (modalidade.id)}
                                        <option value={modalidade.id}>{modalidade.nome}</option>
                                    {/each}
                                </select>
                            </label>
                            <label class="gs-filtro">
                                <span>Tarefa</span>
                                <select class="sys-selecao sys-selecao-sm" bind:value={filtroMinhaTarefa}>
                                    <option value="todas">Todas</option>
                                    <option value="minha">Com tarefa minha</option>
                                </select>
                            </label>
                            <label class="gs-filtro">
                                <span>Anônima</span>
                                <select class="sys-selecao sys-selecao-sm" bind:value={filtroAnonima}>
                                    <option value="todas">Todas</option>
                                    <option value="sim">Sim</option>
                                    <option value="nao">Não</option>
                                </select>
                            </label>
                            <label class="gs-filtro">
                                <span>Taxa mínima</span>
                                <select class="sys-selecao sys-selecao-sm" bind:value={filtroTaxaMin}>
                                    <option value={0}>Qualquer</option>
                                    <option value={25}>≥ 25%</option>
                                    <option value={50}>≥ 50%</option>
                                    <option value={75}>≥ 75%</option>
                                </select>
                            </label>
                            <label class="gs-filtro gs-filtro-busca">
                                <span>Buscar</span>
                                <input type="search" class="sys-campo sys-campo-sm"
                                    placeholder="Título ou modalidade" bind:value={buscaEnquete} />
                            </label>
                        {/if}
                        {#if modo === 'informe'}
                            <label class="gs-filtro">
                                <span>Período</span>
                                <span class="gs-barra-datas">
                                    <input type="date" class="sys-campo sys-campo-sm" aria-label="Recebidos a partir de"
                                        bind:value={filtroDataInicio} />
                                    <input type="date" class="sys-campo sys-campo-sm" aria-label="Recebidos até"
                                        bind:value={filtroDataFim} />
                                </span>
                            </label>
                            <label class="gs-filtro">
                                <span>Anexo</span>
                                <select class="sys-selecao sys-selecao-sm" bind:value={filtroAnexo}>
                                    <option value="todos">Todos</option>
                                    <option value="com">Com anexo</option>
                                    <option value="sem">Sem anexo</option>
                                </select>
                            </label>
                            <label class="gs-filtro">
                                <span>Etapa atual</span>
                                <select class="sys-selecao sys-selecao-sm" bind:value={filtroEtapa}>
                                    <option value="todas">Todas as etapas</option>
                                    {#each etapasDosInformes as etapa (etapa.valor)}
                                        <option value={etapa.valor}>{etapa.rotulo}</option>
                                    {/each}
                                </select>
                            </label>
                            <label class="gs-filtro gs-filtro-busca">
                                <span>Buscar</span>
                                <input type="search" class="sys-campo sys-campo-sm"
                                    placeholder="Título ou descrição" bind:value={buscaInforme} />
                            </label>
                        {/if}
                        {#if modo === 'publicacao'}
                            <label class="gs-filtro">
                                <span>Período</span>
                                <span class="gs-barra-datas">
                                    <input type="date" class="sys-campo sys-campo-sm" aria-label="Criadas a partir de"
                                        bind:value={filtroPublicacaoInicio} />
                                    <input type="date" class="sys-campo sys-campo-sm" aria-label="Criadas até"
                                        bind:value={filtroPublicacaoFim} />
                                </span>
                            </label>
                            <label class="gs-filtro">
                                <span>Texto</span>
                                <select class="sys-selecao sys-selecao-sm" bind:value={filtroPublicacaoTexto}>
                                    <option value="todos">Todas</option>
                                    <option value="com">Com texto</option>
                                    <option value="sem">Sem texto</option>
                                </select>
                            </label>
                            <label class="gs-filtro">
                                <span>Etapa atual</span>
                                <select class="sys-selecao sys-selecao-sm" bind:value={filtroPublicacaoEtapa}>
                                    <option value="todas">Todas as etapas</option>
                                    {#each etapasDasPublicacoes as etapa (etapa.valor)}
                                        <option value={etapa.valor}>{etapa.rotulo}</option>
                                    {/each}
                                </select>
                            </label>
                            <label class="gs-filtro gs-filtro-busca">
                                <span>Buscar</span>
                                <input type="search" class="sys-campo sys-campo-sm"
                                    placeholder="Título ou trecho do texto" bind:value={buscaPublicacao} />
                            </label>
                        {/if}
                        {#if modo === 'lista_presenca'}
                            <label class="gs-filtro">
                                <span>Período</span>
                                <span class="gs-barra-datas">
                                    <input type="date" class="sys-campo sys-campo-sm" aria-label="Criadas a partir de"
                                        bind:value={filtroListaInicio} />
                                    <input type="date" class="sys-campo sys-campo-sm" aria-label="Criadas até"
                                        bind:value={filtroListaFim} />
                                </span>
                            </label>
                            <label class="gs-filtro">
                                <span>Etapa atual</span>
                                <select class="sys-selecao sys-selecao-sm" bind:value={filtroListaEtapa}>
                                    <option value="todas">Todas as etapas</option>
                                    {#each etapasDasListas as etapa (etapa.valor)}
                                        <option value={etapa.valor}>{etapa.rotulo}</option>
                                    {/each}
                                </select>
                            </label>
                            <label class="gs-filtro gs-filtro-numero">
                                <span>Discentes (mín.)</span>
                                <input type="number" min="0" step="1" class="sys-campo sys-campo-sm"
                                    aria-label="Mínimo de discentes" bind:value={filtroListaEstudantes} />
                            </label>
                            <label class="gs-filtro gs-filtro-numero">
                                <span>Eventos (mín.)</span>
                                <input type="number" min="0" step="1" class="sys-campo sys-campo-sm"
                                    aria-label="Mínimo de eventos" bind:value={filtroListaEventos} />
                            </label>
                            <label class="gs-filtro gs-filtro-busca">
                                <span>Buscar</span>
                                <input type="search" class="sys-campo sys-campo-sm"
                                    placeholder="Título ou descrição" bind:value={buscaLista} />
                            </label>
                        {/if}
                        {#if modo === 'diario'}
                            <label class="gs-filtro">
                                <span>Período</span>
                                <span class="gs-barra-datas">
                                    <input type="date" class="sys-campo sys-campo-sm" aria-label="Criados a partir de"
                                        bind:value={filtroDiarioInicio} />
                                    <input type="date" class="sys-campo sys-campo-sm" aria-label="Criados até"
                                        bind:value={filtroDiarioFim} />
                                </span>
                            </label>
                            <label class="gs-filtro">
                                <span>Etapa atual</span>
                                <select class="sys-selecao sys-selecao-sm" bind:value={filtroDiarioEtapa}>
                                    <option value="todas">Todas as etapas</option>
                                    {#each etapasDosDiarios as etapa (etapa.valor)}
                                        <option value={etapa.valor}>{etapa.rotulo}</option>
                                    {/each}
                                </select>
                            </label>
                            <label class="gs-filtro gs-filtro-numero">
                                <span>Discentes (mín.)</span>
                                <input type="number" min="0" step="1" class="sys-campo sys-campo-sm"
                                    aria-label="Mínimo de discentes" bind:value={filtroDiarioEstudantes} />
                            </label>
                            <label class="gs-filtro gs-filtro-numero">
                                <span>Eventos (mín.)</span>
                                <input type="number" min="0" step="1" class="sys-campo sys-campo-sm"
                                    aria-label="Mínimo de eventos" bind:value={filtroDiarioEventos} />
                            </label>
                            <label class="gs-filtro gs-filtro-busca">
                                <span>Buscar</span>
                                <input type="search" class="sys-campo sys-campo-sm"
                                    placeholder="Título ou descrição" bind:value={buscaDiario} />
                            </label>
                        {/if}
                    </div>
                    {/snippet}

                    <!-- Filtros, indicadores e gráficos da modalidade, recolhível pelo
                         accordion (§1). Cada relatório mostra só os indicadores e os
                         gráficos da própria modalidade: os painéis das demais não são
                         montados (não ficam ocultos na página). Fechado por padrão,
                         como os demais accordions dos relatórios. -->
                    {#snippet filtrosIndicadores()}
                        <details class="gs-acordeao" bind:open={acordeaoIndicadores}>
                            <summary class="gs-acordeao-resumo">
                                Filtros, indicadores e gráficos
                            </summary>
                            <div class="sys-cartao-corpo gs-acordeao-corpo">
                                {@render conteudoIndicadores()}
                            </div>
                        </details>
                    {/snippet}

                    <!-- Conteúdo do card de filtros, KPIs e gráficos: o mesmo no
                         accordion das modalidades e no Cartao do Relatório de enquetes. -->
                    {#snippet conteudoIndicadores()}
                                {@render barraFiltros()}
                                {#if erro}
                                    <Alerta tom="erro" papel="alert">{erro}</Alerta>
                                {/if}
                                {#if modo === 'enquete'}
                                    <KpisEnquetes kpis={kpisEnquete} taxa={taxaPorEnquete} fatiasTipo={fatiasTipoEnquete} fatiasSituacao={fatiasSituacaoEnquete} volume={volumeRespostas} registrosComparacao={baseComparacaoEnquetes.map((item) => ({ timestamp: item.timecreated, valor: 1 }))} rotuloComparacao="enquetes" aoDetalhe={abrirDetalheGrafico} />
                                {:else if modo === 'informe'}
                                    <KpisInformes kpis={kpisInforme} fatiasTipo={fatiasPorTipo} fatiasSituacao={fatiasPorSituacao} volume={volumeMensal} progresso={progressoPorTipo} registrosComparacao={baseComparacaoInformes.map((item) => ({ timestamp: item.timecreated, valor: 1 }))} rotuloComparacao="informes" aoDetalhe={abrirDetalheGrafico} />
                                {:else if modo === 'publicacao'}
                                    <KpisPublicacoes kpis={kpisPublicacao} fatiasTipo={fatiasTipoPublicacao} fatiasSituacao={fatiasSituacaoPublicacao} volume={volumePublicacoes} tempo={tempoPorTipoPublicacao} registrosComparacao={baseComparacaoAvisos.map((item) => ({ timestamp: item.timecreated, valor: 1 }))} rotuloComparacao="avisos" aoDetalhe={abrirDetalheGrafico} />
                                {:else if modo === 'lista_presenca'}
                                    <KpisListas kpis={kpisLista} fatiasTipo={fatiasTipoLista} fatiasSituacao={fatiasSituacaoLista} volume={volumeListas} progresso={progressoPorTipoLista} registrosComparacao={baseComparacaoListas.map((item) => ({ timestamp: item.timecreated, valor: item.eventos }))} rotuloComparacao="eventos" aoDetalhe={abrirDetalheGrafico} />
                                {:else if modo === 'diario'}
                                    <KpisDiarios kpis={kpisDiario} fatiasTipo={fatiasTipoDiario} fatiasSituacao={fatiasSituacaoDiario} volume={volumeDiarios} progresso={progressoPorTipoDiario} registrosComparacao={baseComparacaoDiarios.map((item) => ({ timestamp: item.timecreated, valor: item.eventos }))} rotuloComparacao="eventos de instrução" aoDetalhe={abrirDetalheGrafico} />
                                {:else if modo === 'programacao'}
                                    <KpisProgramacao kpis={kpisProgramacao} volume={volumeProgramacao} diaSemana={eventosPorDiaSemana} unidades={unidadesMaisProgramadas} registrosComparacao={baseComparacaoProgramacao.flatMap((item) => item.dias.map((dia) => ({ timestamp: dia.data, valor: dia.eventos })))} rotuloComparacao="eventos programados" aoDetalhe={abrirDetalheGrafico} />
                                {:else if modo === 'curso'}
                                    <KpisCursos kpis={kpisCurso} fatiasTipo={fatiasTipoCurso} fatiasVinculo={fatiasVinculoCurso} carga={cargaPorCurso} registrosComparacao={baseComparacaoCursos.map((item) => ({ timestamp: item.timecreated, valor: item.cargahorariatotal }))} rotuloComparacao="horas de carga cadastrada" aoDetalhe={abrirDetalheGrafico} />
                                {/if}
                                <AlertasGerenciais alertas={analiseGerencial.alertas} gargalos={analiseGerencial.gargalos} />
                                {#if (modo === 'programacao' || modo === 'diario') && integracaoProgramacaoDiario}
                                    <IntegracaoProgramacaoDiario dados={integracaoProgramacaoDiario}
                                        escopo={modo === 'programacao' ? 'programações filtradas' : 'todas as programações autorizadas'} />
                                {/if}
                    {/snippet}

                    {#if cursoAbertoId !== null}
                        <!-- O detalhe do curso abre na própria página, como o da
                             enquete (§12): cartão acima da lista, com Fechar. -->
                        <section class="sys-cartao gs-detalhe-pagina"
                            aria-labelledby="gs-relatorio-curso-detalhe-titulo"
                            tabindex="-1" bind:this={painelCursoDetalhe}>
                            <div class="sys-cartao-corpo">
                                <div class="gs-detalhe-pagina-cabecalho">
                                    <h3 id="gs-relatorio-curso-detalhe-titulo">
                                        {cursoDetalhe?.name ?? 'Curso acadêmico'}
                                    </h3>
                                    <button type="button"
                                        class="sys-botao sys-botao-contorno sys-botao-sm"
                                        onclick={fecharDetalhe}>Fechar</button>
                                </div>
                                {#if cursoDetalhe}
                                    <p class="sys-muted">
                                        {cursoDetalhe.title}
                                        {#if cursoDetalhe.tiponome}· {cursoDetalhe.tiponome}{/if}
                                        {#if cursoDetalhe.curriculo}· {cursoDetalhe.curriculo.name}{/if}
                                    </p>
                                {/if}
                        <section class="gs-resultados gs-relatorio-impressao" aria-live="polite">
                            {#if carregandoCurso}
                                <p class="sys-muted" role="status" aria-busy="true">Carregando curso…</p>
                            {:else if erroCurso}
                                <Alerta tom="erro" papel="alert">{erroCurso}</Alerta>
                            {:else if cursoDetalhe}
                                <div class="gs-acoes gs-acoes-impressao">
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm"
                                        onclick={exportarCursoDetalheCsv}>
                                        Exportar CSV
                                    </button>
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" onclick={imprimir}>
                                        Imprimir/PDF
                                    </button>
                                </div>

                                <nav class="gs-secoes" aria-label="Seções do curso">
                                    {#each SECOES_CURSO as secao (secao.valor)}
                                        <button type="button"
                                            class="sys-botao sys-botao-contorno sys-botao-sm gs-secao"
                                            class:gs-secao-ativa={secaoCurso === secao.valor}
                                            aria-current={secaoCurso === secao.valor ? 'page' : undefined}
                                            onclick={() => (secaoCurso = secao.valor)}>
                                            {secao.rotulo}
                                        </button>
                                    {/each}
                                </nav>

                                {#if secaoCurso === 'resumo'}
                                    <section class="gs-kpis" aria-label="Indicadores do curso">
                                        <Kpi rotulo="Unidades" nota="No currículo">{cursoDetalhe.totalunidades}</Kpi>
                                        <Kpi rotulo="Carga horária" nota="Soma dos vínculos">
                                            {cursoDetalhe.cargahorariatotal} h</Kpi>
                                        <Kpi rotulo="Avaliações" nota="Ligadas às unidades">
                                            {cursoDetalhe.totalavaliacoes}</Kpi>
                                        <Kpi rotulo="Turmas" nota="No vínculo do curso">{cursoDetalhe.turmas.length}</Kpi>
                                    </section>

                                    <dl class="gs-informe-dados">
                                        <div>
                                            <dt>Título</dt>
                                            <dd>{cursoDetalhe.title}</dd>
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
                                            <dt>Perfil por competências</dt>
                                            <dd>{cursoDetalhe.perfil?.name || SEM_DATA}</dd>
                                        </div>
                                        <div>
                                            <dt>Situação do vínculo</dt>
                                            <dd>
                                                <Selo tom={tomVinculo(cursoDetalhe.situacaovinculo)}>
                                                    {rotuloVinculo(cursoDetalhe.situacaovinculo)}
                                                </Selo>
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

                                    <section class="gs-bloco">
                                        <h4>Conteúdos curriculares</h4>
                                        <p class="sys-muted">
                                            Percentual sobre {cursoDetalhe.percentuais.total} conteúdo(s)
                                            do currículo.
                                        </p>
                                        <div class="gs-relatorio-tabela">
                                            <Table hoverable={true} striped={true} border={false}
                                                class="sys-tabela">
                                                <thead>
                                                    <tr>
                                                        <th scope="col">Grupo</th>
                                                        <th scope="col">Situação</th>
                                                        <th scope="col" class="gs-numero">Conteúdos</th>
                                                        <th scope="col" class="gs-numero">Percentual</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    {#each percentuaisCurso as item (item.grupo + item.rotulo)}
                                                        <TableBodyRow>
                                                            <td>{item.grupo}</td>
                                                            <td>{item.rotulo}</td>
                                                            <td class="gs-numero">{item.quantidade}</td>
                                                            <td class="gs-numero">{item.percentual}%</td>
                                                        </TableBodyRow>
                                                    {/each}
                                                </tbody>
                                            </Table>
                                        </div>
                                    </section>

                                {:else if secaoCurso === 'projeto'}
                                    <section class="gs-bloco">
                                        <h4>Projeto pedagógico de curso</h4>
                                        {#if cursoDetalhe.projeto}
                                            <dl class="gs-informe-dados">
                                                <div>
                                                    <dt>Título</dt>
                                                    <dd>{cursoDetalhe.projeto.title}</dd>
                                                </div>
                                                <div>
                                                    <dt>Sigla</dt>
                                                    <dd>{cursoDetalhe.projeto.sigla || SEM_DATA}</dd>
                                                </div>
                                                <div>
                                                    <dt>Descrição</dt>
                                                    <dd>{cursoDetalhe.projeto.description || SEM_DATA}</dd>
                                                </div>
                                                <div>
                                                    <dt>Frequência de referência</dt>
                                                    <dd>{cursoDetalhe.projeto.frequencia > 0
                                                        ? `${cursoDetalhe.projeto.frequencia}%`
                                                        : 'Sem regra'}</dd>
                                                </div>
                                                <div>
                                                    <dt>Currículo herdado</dt>
                                                    <dd>{cursoDetalhe.projeto.curriculonome || SEM_DATA}</dd>
                                                </div>
                                                <div>
                                                    <dt>Perfil por competências herdado</dt>
                                                    <dd>{cursoDetalhe.projeto.perfilnome || SEM_DATA}</dd>
                                                </div>
                                                <div>
                                                    <dt>Criado em</dt>
                                                    <dd>{data(cursoDetalhe.projeto.timecreated)}</dd>
                                                </div>
                                                <div>
                                                    <dt>Alterado em</dt>
                                                    <dd>{data(cursoDetalhe.projeto.timemodified)}</dd>
                                                </div>
                                            </dl>
                                            <p class="gs-curso-rotulo">Regra da nota da unidade</p>
                                            {#if cursoDetalhe.projeto.regranota.length}
                                                <ul class="gs-curso-lista">
                                                    {#each cursoDetalhe.projeto.regranota as regra (regra.tipoid)}
                                                        <li>
                                                            {regra.nome || 'Modalidade removida'} — peso {regra.peso}
                                                        </li>
                                                    {/each}
                                                </ul>
                                            {:else}
                                                <p class="sys-muted">Sem regra de nota: a nota da unidade é lançada no livro.</p>
                                            {/if}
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
                                                    <dt>Título</dt>
                                                    <dd>{cursoDetalhe.curriculo.title}</dd>
                                                </div>
                                                <div>
                                                    <dt>Descrição</dt>
                                                    <dd>{cursoDetalhe.curriculo.description || SEM_DATA}</dd>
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

                                        {:else}
                                            <p class="sys-vazio">Nenhum currículo vinculado ao curso.</p>
                                        {/if}
                                    </section>
                                {:else if secaoCurso === 'unidades'}
                                    <section class="gs-bloco">
                                        <h4>Unidades didáticas do currículo</h4>
                                        {#if !cursoDetalhe.vinculosuc.length}
                                            <p class="sys-vazio">Nenhuma unidade didática no currículo.</p>
                                        {:else}
                                            <div class="gs-relatorio-tabela">
                                                <Table hoverable={true} striped={true} border={false} class="sys-tabela">
                                                    <thead>
                                                        <tr>
                                                            <th scope="col">Unidade didática</th>
                                                            <th scope="col">Módulo</th>
                                                            <th scope="col">Período</th>
                                                            <th scope="col" class="gs-numero">Carga</th>
                                                            <th scope="col">Pré-requisitos</th>
                                                            <th scope="col"><span class="gs-oculto">Detalhes</span></th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        {#each cursoDetalhe.vinculosuc as unidade (unidade.id)}
                                                            <TableBodyRow>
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
                                                                                <Selo tom="neutro">{prerequisito}</Selo>
                                                                            {/each}
                                                                        </div>
                                                                    {:else}
                                                                        <span class="sys-muted">—</span>
                                                                    {/if}
                                                                </td>
                                                                <td>
                                                                    <button type="button"
                                                                        class="sys-botao sys-botao-contorno sys-botao-xs"
                                                                        aria-expanded={unidadeCursoAberta === unidade.id}
                                                                        onclick={() => (unidadeCursoAberta = unidadeCursoAberta === unidade.id
                                                                            ? null
                                                                            : unidade.id)}>
                                                                        {unidadeCursoAberta === unidade.id ? 'Ocultar' : 'Detalhes'}
                                                                    </button>
                                                                </td>
                                                            </TableBodyRow>
                                                            {#if unidadeCursoAberta === unidade.id}
                                                                <TableBodyRow>
                                                                    <td colspan="6">
                                                                        <div class="gs-curso-unidade">
                                                                            <h5>Detalhes da unidade</h5>
                                                                            <dl class="gs-informe-dados">
                                                                                <div>
                                                                                    <dt>Título</dt>
                                                                                    <dd>{unidade.unidadecurricularnome}</dd>
                                                                                </div>
                                                                                <div>
                                                                                    <dt>Sigla</dt>
                                                                                    <dd>{unidade.unidadesigla || SEM_DATA}</dd>
                                                                                </div>
                                                                                <div>
                                                                                    <dt>Tipo</dt>
                                                                                    <dd>{unidade.tiponome || SEM_DATA}</dd>
                                                                                </div>
                                                                                <div>
                                                                                    <dt>Campo curricular</dt>
                                                                                    <dd>{unidade.campo || SEM_DATA}</dd>
                                                                                </div>
                                                                                <div>
                                                                                    <dt>Carga horária</dt>
                                                                                    <dd>{unidade.cargahoraria} h</dd>
                                                                                </div>
                                                                                <div>
                                                                                    <dt>Cursos Moodle</dt>
                                                                                    <dd>{unidade.cursos.join(', ') || SEM_DATA}</dd>
                                                                                </div>
                                                                            </dl>
                                                                            {#if unidade.unidadedescricao}
                                                                                <p class="gs-curso-linha">{unidade.unidadedescricao}</p>
                                                                            {/if}
                                                                            {#if unidade.ementasdetalhe.length}
                                                                                <p class="gs-curso-rotulo">Ementas</p>
                                                                                {#each unidade.ementasdetalhe as ementa (ementa.id)}
                                                                                    <div class="gs-curso-ementa">
                                                                                        <strong>{ementa.title}</strong>
                                                                                        {#if ementa.description}
                                                                                            <p class="gs-curso-linha">{ementa.description}</p>
                                                                                        {/if}
                                                                                    </div>
                                                                                {/each}
                                                                            {/if}
                                                                            {#if unidade.conteudosdetalhe.length}
                                                                                <p class="gs-curso-rotulo">Conteúdos curriculares</p>
                                                                                <ul class="gs-curso-lista">
                                                                                    {#each unidade.conteudosdetalhe as conteudo (conteudo.id)}
                                                                                        <li>
                                                                                            <strong>{conteudo.title}</strong>
                                                                                            <span class="gs-relatorio-meta">
                                                                                                <span>{conteudo.teoria && conteudo.pratica
                                                                                                    ? 'Te/Pr'
                                                                                                    : conteudo.teoria
                                                                                                        ? 'Te'
                                                                                                        : conteudo.pratica ? 'Pr' : 'Sem natureza'}</span>
                                                                                                <span>{conteudo.tiposconteudo.join(', ') || 'Sem tipo'}</span>
                                                                                                {#if conteudo.competencias.length}
                                                                                                    <span>Competências: {conteudo.competencias.join(', ')}</span>
                                                                                                {/if}
                                                                                            </span>
                                                                                            {#if conteudo.description}
                                                                                                <span class="gs-curso-linha">{conteudo.description}</span>
                                                                                            {/if}
                                                                                        </li>
                                                                                    {/each}
                                                                                </ul>
                                                                            {/if}
                                                                            {#if unidade.competencias.length}
                                                                                <p class="gs-curso-rotulo">Competências</p>
                                                                                <div class="gs-curso-vinculos">
                                                                                    {#each unidade.competencias as competencia (competencia)}
                                                                                        <Selo tom="neutro">{competencia}</Selo>
                                                                                    {/each}
                                                                                </div>
                                                                            {/if}
                                                                        </div>
                                                                    </td>
                                                                </TableBodyRow>
                                                            {/if}
                                                        {/each}
                                                    </tbody>
                                                </Table>
                                            </div>
                                        {/if}
                                    </section>
                                {:else if secaoCurso === 'ementas'}
                                    <section class="gs-bloco">
                                        <h4>Ementas e conteúdos curriculares</h4>
                                        {#if !cursoDetalhe.vinculosuc.length}
                                            <p class="sys-vazio">Nenhuma unidade didática no currículo.</p>
                                        {:else}
                                            {#each cursoDetalhe.vinculosuc as unidade (unidade.id)}
                                                <article class="sys-cartao gs-curso-avaliacao">
                                                    <div class="sys-cartao-corpo">
                                                        <h5>{unidade.unidadecurricularnome}</h5>
                                                        <p class="gs-relatorio-meta">
                                                            <span>{unidade.unidadesigla || 'Sem sigla'}</span>
                                                            <span>{unidade.tiponome || 'Sem tipo'}</span>
                                                            <span>{unidade.campo || 'Sem campo curricular'}</span>
                                                        </p>
                                                        {#if unidade.unidadedescricao}
                                                            <p class="gs-curso-linha">{unidade.unidadedescricao}</p>
                                                        {/if}
                                                        {#if unidade.ementasdetalhe.length}
                                                            {#each unidade.ementasdetalhe as ementa (ementa.id)}
                                                                <div class="gs-curso-ementa">
                                                                    <strong>{ementa.title}</strong>
                                                                    {#if ementa.description}
                                                                        <p class="gs-curso-linha">{ementa.description}</p>
                                                                    {/if}
                                                                </div>
                                                            {/each}
                                                        {:else}
                                                            <p class="sys-muted">Nenhuma ementa vinculada.</p>
                                                        {/if}
                                                        {#if unidade.conteudosdetalhe.length}
                                                            <p class="gs-curso-rotulo">Conteúdos curriculares</p>
                                                            <div class="gs-relatorio-tabela">
                                                                <Table hoverable={true} striped={true} border={false}
                                                                    class="sys-tabela">
                                                                    <thead>
                                                                        <tr>
                                                                            <th scope="col">Conteúdo</th>
                                                                            <th scope="col">Natureza</th>
                                                                            <th scope="col">Tipo</th>
                                                                            <th scope="col">Competências</th>
                                                                        </tr>
                                                                    </thead>
                                                                    <tbody>
                                                                        {#each unidade.conteudosdetalhe as conteudo (conteudo.id)}
                                                                            <TableBodyRow>
                                                                                <td>
                                                                                    <strong>{conteudo.title}</strong>
                                                                                    {#if conteudo.description}
                                                                                        <div class="gs-relatorio-meta">
                                                                                            <span>{conteudo.description}</span>
                                                                                        </div>
                                                                                    {/if}
                                                                                </td>
                                                                                <td>{conteudo.teoria && conteudo.pratica
                                                                                    ? 'Te/Pr'
                                                                                    : conteudo.teoria
                                                                                        ? 'Te'
                                                                                        : conteudo.pratica ? 'Pr' : SEM_DATA}</td>
                                                                                <td>{conteudo.tiposconteudo.join(', ') || SEM_DATA}</td>
                                                                                <td>{conteudo.competencias.join(', ') || SEM_DATA}</td>
                                                                            </TableBodyRow>
                                                                        {/each}
                                                                    </tbody>
                                                                </Table>
                                                            </div>
                                                        {:else}
                                                            <p class="sys-muted">Nenhum conteúdo curricular vinculado.</p>
                                                        {/if}
                                                    </div>
                                                </article>
                                            {/each}
                                        {/if}
                                    </section>
                                {:else if secaoCurso === 'avaliacoes'}
                                    <section class="gs-bloco">
                                        <h4>Avaliações da aprendizagem do currículo</h4>
                                        {#if !cursoDetalhe.avaliacoes.length}
                                            <p class="sys-vazio">Nenhuma avaliação ligada às unidades do currículo.</p>
                                        {:else}
                                            {#each cursoDetalhe.avaliacoes as avaliacao (avaliacao.id)}
                                                <article class="sys-cartao gs-curso-avaliacao">
                                                    <div class="sys-cartao-corpo">
                                                        <h5>{avaliacao.name}</h5>
                                                        <p class="gs-relatorio-meta">
                                                            <span>{avaliacao.title}</span>
                                                            <span>{avaliacao.sigla || 'Sem sigla'}</span>
                                                            <span>{avaliacao.tipos.join(', ') || 'Sem tipo'}</span>
                                                        </p>
                                                        {#if avaliacao.description}
                                                            <p class="gs-curso-linha">{avaliacao.description}</p>
                                                        {/if}
                                                        <p class="gs-curso-linha">
                                                            <strong>Unidades:</strong>
                                                            {avaliacao.unidades.join(', ') || SEM_DATA}
                                                        </p>
                                                        <p class="gs-curso-linha">
                                                            <strong>Ementas:</strong>
                                                            {avaliacao.ementas.join(', ') || SEM_DATA}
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
                                        <h4>Perfil por competências</h4>
                                        {#if cursoDetalhe.perfil}
                                            <dl class="gs-informe-dados">
                                                <div>
                                                    <dt>Título</dt>
                                                    <dd>{cursoDetalhe.perfil.title}</dd>
                                                </div>
                                                <div>
                                                </div>
                                            </dl>
                                        {:else}
                                            <p class="sys-vazio">Nenhum perfil por competências vinculado.</p>
                                        {/if}
                                    </section>

                                    <section class="gs-bloco">
                                        <h4>Turmas</h4>
                                        {#if cursoDetalhe.turmas.length}
                                            <div class="gs-curso-vinculos">
                                                {#each cursoDetalhe.turmas as turma (turma)}
                                                    <Selo tom="info">{turma}</Selo>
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
                                                    <Selo tom="neutro">{especialidade}</Selo>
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
                                            Cada unidade didática do currículo e as unidades que precisam ser
                                            cumpridas antes dela.
                                        </p>
                                        {#if !cursoDetalhe.vinculosuc.length}
                                            <p class="sys-vazio">Nenhuma unidade didática no currículo.</p>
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
                                                                    <Selo tom="neutro">{prerequisito}</Selo>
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
                            </div>
                        </section>
                    {/if}

                    {#if registroAbertoId !== null}
                        <!-- Aviso, lista de presença e diário abrem o detalhe na própria página (§12). -->
                        <section class="sys-cartao gs-detalhe-pagina"
                            aria-labelledby="gs-relatorio-registro-detalhe-titulo"
                            tabindex="-1" bind:this={painelRegistroDetalhe}>
                            <div class="sys-cartao-corpo">
                                <div class="gs-detalhe-pagina-cabecalho">
                                    <h3 id="gs-relatorio-registro-detalhe-titulo">
                                        {modo === 'publicacao'
                                            ? 'Detalhes do aviso'
                                            : modo === 'diario'
                                                ? 'Detalhes do diário de instrução'
                                                : 'Detalhes da lista de presença'}
                                    </h3>
                                    <button type="button"
                                        class="sys-botao sys-botao-contorno sys-botao-sm"
                                        onclick={fecharDetalhe}>Fechar</button>
                                </div>
                                <DetalheFluxo {config} resultado={resultadoRegistro}
                                    situacao={registro?.enquete.arquivada ? 'Arquivado' : 'Em andamento'}
                                    carregando={carregandoRegistro}
                                    auditoria={auditoria} carregandoAuditoria={carregandoAuditoria}
                                    acoes={acoesRegistro} topo={topoRegistro} extras={extrasRegistro} embutido
                                    resumoNoTopo={modo === 'lista_presenca' && !!registro?.lista && !listasImpressao.length} />
                                {#if modo === 'publicacao' && registro}
                                    {@const aviso = registro}
                                    <!-- Impressão/PDF do aviso (§1): todas as informações do registro. -->
                                    <section class="gs-relatorio-impressao gs-impressao-aviso"
                                        aria-label="Aviso para impressão">
                                        <header class="gs-impressao-cabecalho">
                                            <h3>{aviso.enquete.title || aviso.enquete.name}</h3>
                                            <p class="sys-muted">Aviso · {aviso.tipo}</p>
                                        </header>

                                        <dl class="gs-informe-dados">
                                            <div>
                                                <dt>Título</dt>
                                                <dd>{aviso.enquete.title || aviso.enquete.name}</dd>
                                            </div>
                                            <div>
                                                <dt>Modalidade de fluxo</dt>
                                                <dd>{aviso.tipo || SEM_DATA}</dd>
                                            </div>
                                            <div>
                                                <dt>Modalidade de aviso</dt>
                                                <dd>{aviso.modalidadeaviso || SEM_DATA}</dd>
                                            </div>
                                            <div>
                                                <dt>Visível para</dt>
                                                <dd>{rotuloPerfis(aviso.perfis)}</dd>
                                            </div>
                                            <div>
                                                <dt>Enviado por</dt>
                                                <dd>{aviso.enquete.criadopor || SEM_DATA}</dd>
                                            </div>
                                            <div>
                                                <dt>Enviado em</dt>
                                                <dd>{data(aviso.enquete.timecreated)}</dd>
                                            </div>
                                            <div>
                                                <dt>Situação</dt>
                                                <dd>{aviso.enquete.arquivada ? 'Arquivada' : 'Em andamento'}</dd>
                                            </div>
                                            {#if aviso.enquete.arquivadaem}
                                                <div>
                                                    <dt>Arquivada em</dt>
                                                    <dd>{data(aviso.enquete.arquivadaem)}</dd>
                                                </div>
                                            {/if}
                                        </dl>

                                        <h4>Conteúdo</h4>
                                        {#if aviso.texto}
                                            <p class="gs-impressao-texto">{aviso.texto}</p>
                                        {:else}
                                            <p class="sys-muted">Sem texto.</p>
                                        {/if}

                                        <h4>Slots do aviso</h4>
                                        {#if (aviso.campos ?? []).length === 0}
                                            <p class="sys-muted">Nenhum slot preenchido.</p>
                                        {:else}
                                            <dl class="gs-relatorio-respostas">
                                                {#each aviso.campos ?? [] as campo (campo.indice)}
                                                    <dt>{campo.rotulo}</dt>
                                                    <dd>{campo.valor || SEM_DATA}</dd>
                                                {/each}
                                            </dl>
                                        {/if}

                                        <h4>Check-list</h4>
                                        {#if (aviso.checklist ?? []).length === 0}
                                            <p class="sys-muted">Sem check-list.</p>
                                        {:else}
                                            <ul class="gs-impressao-lista">
                                                {#each aviso.checklist ?? [] as item (item.ordem)}
                                                    <li>{item.cumprido ? 'Cumprido' : 'Pendente'} · {item.texto}</li>
                                                {/each}
                                            </ul>
                                        {/if}

                                        <h4>Pareceres</h4>
                                        {#if aviso.pareceres.length === 0}
                                            <p class="sys-muted">Nenhum parecer registrado.</p>
                                        {:else}
                                            <ul class="gs-lista-pareceres">
                                                {#each aviso.pareceres as parecer, indice (indice)}
                                                    <li>
                                                        <p>{parecer.parecer}</p>
                                                        <p class="sys-muted">
                                                            {parecer.usuario || SEM_DATA} · {data(parecer.timemodified)}
                                                        </p>
                                                    </li>
                                                {/each}
                                            </ul>
                                        {/if}
                                    </section>
                                {/if}
                                {#if modo === 'diario' && registro?.lista}
                                    {@const dados = registro.lista}
                                    {@const cabecalho = dados.lista}
                                    <!-- Impressão/PDF do diário de instrução (§1): tudo o que o registro tem. -->
                                    <section class="gs-relatorio-impressao gs-impressao-diario"
                                        aria-label="Diário de instrução para impressão">
                                        <header class="gs-impressao-cabecalho">
                                            <h3>{registro.enquete.title || registro.enquete.name}</h3>
                                            <p class="sys-muted">Diário de instrução · {registro.tipo}</p>
                                        </header>

                                        <dl class="gs-informe-dados">
                                            <div>
                                                <dt>Título</dt>
                                                <dd>{registro.enquete.title || registro.enquete.name}</dd>
                                            </div>
                                            <div>
                                                <dt>Modalidade de fluxo</dt>
                                                <dd>{registro.tipo || SEM_DATA}</dd>
                                            </div>
                                            <div>
                                                <dt>Criado por</dt>
                                                <dd>{registro.enquete.criadopor || SEM_DATA}</dd>
                                            </div>
                                            <div>
                                                <dt>Criado em</dt>
                                                <dd>{data(registro.enquete.timecreated)}</dd>
                                            </div>
                                            <div>
                                                <dt>Situação</dt>
                                                <dd>{registro.enquete.arquivada ? 'Arquivado' : 'Em andamento'}</dd>
                                            </div>
                                            {#if registro.enquete.arquivadaem}
                                                <div>
                                                    <dt>Arquivado em</dt>
                                                    <dd>{data(registro.enquete.arquivadaem)}</dd>
                                                </div>
                                            {/if}
                                            <div>
                                                <dt>Curso</dt>
                                                <dd>{cabecalho?.cursonome || SEM_DATA}</dd>
                                            </div>
                                            <div>
                                                <dt>Observações</dt>
                                                <dd>{cabecalho?.observacoes || SEM_DATA}</dd>
                                            </div>
                                            {#if cabecalho?.assinatura}
                                                <!-- Assinatura do diário: o responsável pela 1.ª etapa. -->
                                                <div>
                                                    <dt>Assinatura (1.ª etapa)</dt>
                                                    <dd>{cabecalho.assinatura.docentenome || SEM_DATA}</dd>
                                                </div>
                                                {#if cabecalho.assinatura.parecer}
                                                    <div>
                                                        <dt>Parecer da assinatura</dt>
                                                        <dd>{cabecalho.assinatura.parecer}</dd>
                                                    </div>
                                                {/if}
                                                {#if cabecalho.assinatura.data}
                                                    <div>
                                                        <dt>Assinado em</dt>
                                                        <dd>{data(cabecalho.assinatura.data)}</dd>
                                                    </div>
                                                {/if}
                                            {/if}
                                        </dl>

                                        <h4>Eventos</h4>
                                        {#if dados.eventos.length === 0}
                                            <p class="sys-muted">Nenhum evento no diário.</p>
                                        {:else}
                                            <ul class="gs-impressao-lista">
                                                {#each dados.eventos as evento (evento.id)}
                                                    <li>{dataCurta(evento.data)} · {evento.starttime}–{evento.endtime} ·
                                                        {evento.nome}
                                                        <ReprogramacaoEvento reprogramacoes={evento.reprogramacoes} /></li>
                                                {/each}
                                            </ul>
                                        {/if}

                                        <h4>Ementas</h4>
                                        {#if (cabecalho?.ementas ?? []).length === 0}
                                            <p class="sys-muted">Nenhuma ementa registrada.</p>
                                        {:else}
                                            <ul class="gs-impressao-lista">
                                                {#each cabecalho?.ementas ?? [] as ementa (ementa.id)}
                                                    <li>{ementa.nome}</li>
                                                {/each}
                                            </ul>
                                        {/if}

                                        <h4>Conteúdos curriculares</h4>
                                        {#if (cabecalho?.conteudos ?? []).length === 0}
                                            <p class="sys-muted">Nenhum conteúdo curricular registrado.</p>
                                        {:else}
                                            <ul class="gs-impressao-lista">
                                                {#each cabecalho?.conteudos ?? [] as conteudo (conteudo.id)}
                                                    <li>{conteudo.nome}</li>
                                                {/each}
                                            </ul>
                                        {/if}

                                        <h4>Metodologias didáticas</h4>
                                        {#if (cabecalho?.metodologias ?? []).length === 0}
                                            <p class="sys-muted">Nenhuma metodologia registrada.</p>
                                        {:else}
                                            <ul class="gs-impressao-lista">
                                                {#each cabecalho?.metodologias ?? [] as metodologia (metodologia.id)}
                                                    <li>{metodologia.nome}{metodologia.sigla
                                                        ? ` (${metodologia.sigla})` : ''}</li>
                                                {/each}
                                            </ul>
                                        {/if}

                                        <h4>Fatos observados</h4>
                                        {#if (cabecalho?.fatos ?? []).length === 0}
                                            <p class="sys-muted">Nenhum fato observado registrado.</p>
                                        {:else}
                                            <ul class="gs-impressao-lista">
                                                {#each cabecalho?.fatos ?? [] as fato (fato.id)}
                                                    <li>{fato.sigla ? `${fato.sigla} · ` : ''}{fato.name}</li>
                                                {/each}
                                            </ul>
                                        {/if}

                                        <h4>Discentes</h4>
                                        {#if dados.alunos.length === 0}
                                            <p class="sys-muted">Nenhum discente no diário.</p>
                                        {:else}
                                            <Table hoverable={true} striped={true} border={false} class="sys-tabela">
                                                <thead>
                                                    <tr>
                                                        <th scope="col">Discente</th>
                                                        <th scope="col">Observação</th>
                                                        <th scope="col">Fatos observados</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    {#each dados.alunos as aluno (aluno.userid)}
                                                        <TableBodyRow>
                                                            <td>{aluno.nome}</td>
                                                            <td>{aluno.observacao || SEM_DATA}</td>
                                                            <td>
                                                                {(aluno.fatos ?? [])
                                                                    .map((fato, indice) => aluno.fatosiglas?.[indice]
                                                                        ? `${fato} (${aluno.fatosiglas?.[indice]})`
                                                                        : fato)
                                                                    .join(' · ') || SEM_DATA}
                                                            </td>
                                                        </TableBodyRow>
                                                    {/each}
                                                </tbody>
                                            </Table>
                                        {/if}

                                        <h4>Pareceres</h4>
                                        {#if registro.pareceres.length === 0}
                                            <p class="sys-muted">Nenhum parecer registrado.</p>
                                        {:else}
                                            <ul class="gs-lista-pareceres">
                                                {#each registro.pareceres as parecer, indice (indice)}
                                                    <li>
                                                        <p>{parecer.parecer}</p>
                                                        <p class="sys-muted">
                                                            {parecer.usuario || SEM_DATA} · {data(parecer.timemodified)}
                                                        </p>
                                                    </li>
                                                {/each}
                                            </ul>
                                        {/if}
                                    </section>
                                {/if}
                            </div>
                        </section>
                    {/if}
                    {#if modo === 'enquete'}
                        {#if enqueteAbertaId !== null}
                            <!-- O detalhe da enquete abre na própria página (§12), acima da
                                 lista, sem o drawer da direita dos outros registros. -->
                            <DetalheEnquete {config} relatorio={relatorio}
                                carregando={carregandoRelatorio}
                                auditoria={auditoria} {carregandoAuditoria}
                                acoes={acoesEnquete} rodape={parecerEnquete}
                                aoFechar={fecharDetalhe}
                                bind:elemento={painelEnqueteDetalhe}>
                                    {#if relatorio}
                                        {@const enquete = relatorio.enquete}
                                        {@const estatisticas = relatorio.estatisticas}
                                        <!-- Impressão/PDF da enquete (§1): todas as informações do registro. -->
                                        <section class="gs-relatorio-impressao gs-impressao-enquete"
                                            aria-label="Enquete para impressão">
                                            <header class="gs-impressao-cabecalho">
                                                <h3>{enquete.title || enquete.name}</h3>
                                                <p class="sys-muted">Enquete · {enquete.modalidade}</p>
                                            </header>

                                            <dl class="gs-informe-dados">
                                                <div>
                                                    <dt>Título</dt>
                                                    <dd>{enquete.title || enquete.name}</dd>
                                                </div>
                                                <div>
                                                    <dt>Criada por</dt>
                                                    <dd>{enquete.criadopor || SEM_DATA}</dd>
                                                </div>
                                                <div>
                                                    <dt>Criada em</dt>
                                                    <dd>{data(enquete.timecreated)}</dd>
                                                </div>
                                                <div>
                                                    <dt>Período</dt>
                                                    <dd>{dataCurta(enquete.datainicio)} a {dataCurta(enquete.datafim)}</dd>
                                                </div>
                                                <div>
                                                    <dt>Modo</dt>
                                                    <dd>{enquete.anonima ? 'Anônima' : 'Identificada'}</dd>
                                                </div>
                                                <div>
                                                    <dt>Subturmas</dt>
                                                    <dd>
                                                        {(enquete.subturmas ?? []).join(' · ')
                                                            || SEM_DATA}
                                                    </dd>
                                                </div>
                                                <div>
                                                    <dt>Situação</dt>
                                                    <dd>{enquete.arquivada ? 'Arquivada' : 'Em andamento'}</dd>
                                                </div>
                                                {#if enquete.arquivadaem}
                                                    <div>
                                                        <dt>Arquivada em</dt>
                                                        <dd>{data(enquete.arquivadaem)}</dd>
                                                    </div>
                                                {/if}
                                            </dl>

                                            <h4>Estatísticas</h4>
                                            <dl class="gs-estatisticas">
                                                <div>
                                                    <dt>Encaminhados</dt>
                                                    <dd>{estatisticas.enviados}</dd>
                                                </div>
                                                <div>
                                                    <dt>Respondidos</dt>
                                                    <dd>{estatisticas.respondidos}</dd>
                                                </div>
                                                <div>
                                                    <dt>Pendentes</dt>
                                                    <dd>{estatisticas.pendentes}</dd>
                                                </div>
                                                <div>
                                                    <dt>Taxa de resposta</dt>
                                                    <dd>{estatisticas.taxa}%</dd>
                                                </div>
                                            </dl>

                                            <h4>Respostas por pergunta</h4>
                                            {#if (relatorio.perguntas ?? []).length === 0}
                                                <p class="sys-muted">Nenhuma pergunta na modalidade.</p>
                                            {:else}
                                                {#each relatorio.perguntas ?? [] as pergunta, indice (pergunta.ordem)}
                                                    <article class="gs-impressao-pergunta">
                                                        <h5>{indice + 1}. {pergunta.enunciado}</h5>
                                                        <p class="sys-muted">
                                                            {pergunta.total} resposta(s)
                                                            {#if pergunta.media !== null}· média {pergunta.media}{/if}
                                                        </p>
                                                        {#if (pergunta.distribuicao ?? []).length > 0}
                                                            <ul>
                                                                {#each pergunta.distribuicao as item (item.rotulo)}
                                                                    <li>
                                                                        {item.rotulo}{#if item.peso}
                                                                            (peso {item.peso}){/if}: {item.total}
                                                                    </li>
                                                                {/each}
                                                            </ul>
                                                        {/if}
                                                        {#if (pergunta.textos ?? []).length > 0}
                                                            <ul>
                                                                {#each pergunta.textos as texto, indice (indice)}
                                                                    <li>
                                                                        {texto.resposta}{#if texto.respondente}
                                                                            — {texto.respondente}{/if}
                                                                    </li>
                                                                {/each}
                                                            </ul>
                                                        {/if}
                                                    </article>
                                                {/each}
                                            {/if}

                                            <h4>Respostas</h4>
                                            {#if enquete.anonima}
                                                <!-- Anônima: as respostas aparecem, sem o respondente (§10). -->
                                                <p class="sys-muted">
                                                    Enquete anônima: as respostas aparecem sem identificar o respondente.
                                                </p>
                                            {/if}
                                            {#if (relatorio.respostas ?? []).length === 0}
                                                <p class="sys-muted">Nenhuma resposta registrada.</p>
                                            {:else}
                                                {#each relatorio.respostas ?? [] as resposta (resposta.id)}
                                                    <article class="gs-impressao-pergunta">
                                                        <h5>{enquete.anonima
                                                            ? 'Respondente anônimo'
                                                            : (resposta.usuario || SEM_DATA)}</h5>
                                                        <p class="sys-muted">{data(resposta.timecreated)}</p>
                                                        <dl class="gs-relatorio-respostas">
                                                            {#each resposta.itens as item (item.ordem)}
                                                                <dt>{item.enunciado}</dt>
                                                                <dd>{item.resposta || SEM_DATA}</dd>
                                                            {/each}
                                                        </dl>
                                                    </article>
                                                {/each}
                                            {/if}

                                            <h4>Pareceres</h4>
                                            {#if relatorio.pareceres.length === 0}
                                                <p class="sys-muted">Nenhum parecer registrado.</p>
                                            {:else}
                                                <ul class="gs-lista-pareceres">
                                                    {#each relatorio.pareceres as parecer, indice (indice)}
                                                        <li>
                                                            <p>{parecer.parecer}</p>
                                                            <p class="sys-muted">
                                                                {parecer.usuario || SEM_DATA}
                                                                · {data(parecer.timemodified)}
                                                            </p>
                                                        </li>
                                                    {/each}
                                                </ul>
                                            {/if}
                                        </section>
                                    {/if}
                            </DetalheEnquete>
                        {/if}
                        <!-- A lista de enquetes cadastradas só aparece quando o botão
                             Cadastrados é acionado (§1). -->
                        {#if cadastradosAbertos}
                            <!-- Card simples, sem accordion nem título: o botão
                                 Cadastrados já mostra e esconde a lista. -->
                            <section id="gs-lista-enquetes" class="sys-cartao"
                                aria-label="Enquetes cadastradas">
                                <div class="sys-cartao-corpo">
                                <PainelEnquetes enquetes={filtradasEnquetes} abertaId={enqueteAbertaId}
                                    textoVazio={textoVazioEnquetes} selecionadas={enquetesSelecionadas}
                                    todasMarcadas={todasEnquetesMarcadas}
                                    marcaTodas={enquetesMarcaTodas.length} modalidadeSelecao={modalidadeDaSelecao}
                                    contagemExportacao={enquetesDaExportacao.length}
                                    aoAlternarTodas={alternarTodasEnquetes} aoAlternar={alternarEnquete}
                                    aoExportar={exportarEnquetesCsv} aoDetalhar={abrirResultados}
                                    aoAnalisar={(id) => void abrirAnaliseEnqueteNoRelatorio(id)}
                                    aoArquivar={(id) => void abrirArquivoEnqueteNoRelatorio(id)} />
                                </div>
                            </section>
                        {/if}
                    {:else if modo === 'informe'}
                        {#if informeAbertoId !== null}
                            <!-- O detalhe do informe abre na própria página (§12), acima da
                                 lista, sem o drawer da direita dos demais registros. -->
                            <section class="sys-cartao gs-detalhe-pagina"
                                aria-labelledby="gs-relatorio-informe-detalhe-titulo"
                                tabindex="-1" bind:this={painelInformeDetalhe}>
                                <div class="sys-cartao-corpo">
                                    <div class="gs-detalhe-pagina-cabecalho">
                                        <h3 id="gs-relatorio-informe-detalhe-titulo">
                                            Detalhes do formulário
                                        </h3>
                                        <button type="button"
                                            class="sys-botao sys-botao-contorno sys-botao-sm"
                                            onclick={fecharDetalhe}>Fechar</button>
                                    </div>
                                    <DetalheFluxo {config} resultado={resultadoInforme}
                                        situacao={relatorioInforme?.arquivado ? 'Arquivado' : 'Em andamento'}
                                        carregando={carregandoInforme}
                                        auditoria={auditoria} carregandoAuditoria={carregandoAuditoria}
                                        acoes={acoesInforme} extras={extrasInforme} embutido />
                                    {#if relatorioInforme}
                                        {@const informe = relatorioInforme}
                                        <!-- Impressão/PDF do informe (§1): tudo o que o registro tem. -->
                                        <section class="gs-relatorio-impressao gs-impressao-informe"
                                            aria-label="Formulário para impressão">
                                            <header class="gs-impressao-cabecalho">
                                                <h3>{informe.title || informe.name}</h3>
                                                <p class="sys-muted">Formulário · {informe.tipo}</p>
                                            </header>

                                            <dl class="gs-informe-dados">
                                                <div>
                                                    <dt>Título</dt>
                                                    <dd>{informe.title || informe.name}</dd>
                                                </div>
                                                <div>
                                                    <dt>Modalidade de fluxo</dt>
                                                    <dd>{informe.tipo || SEM_DATA}</dd>
                                                </div>
                                                <div>
                                                    <dt>Modalidade de formulário</dt>
                                                    <dd>{informe.modalidadetextonome || SEM_DATA}</dd>
                                                </div>
                                                <div>
                                                    <dt>Enviado por</dt>
                                                    <dd>{informe.criadopor || SEM_DATA}</dd>
                                                </div>
                                                <div>
                                                    <dt>Enviado em</dt>
                                                    <dd>{data(informe.timecreated)}</dd>
                                                </div>
                                                <div>
                                                    <dt>Situação</dt>
                                                    <dd>{informe.arquivado ? 'Arquivado' : 'Em andamento'}</dd>
                                                </div>
                                                {#if informe.arquivadaem}
                                                    <div>
                                                        <dt>Arquivado em</dt>
                                                        <dd>{data(informe.arquivadaem)}</dd>
                                                    </div>
                                                {/if}
                                            </dl>

                                            <h4>Campos do formulário</h4>
                                            {#if (informe.campos ?? []).length === 0}
                                                <p class="sys-muted">Nenhum campo preenchido.</p>
                                            {:else}
                                                <dl class="gs-relatorio-respostas">
                                                    {#each informe.campos ?? [] as campo (campo.ordem)}
                                                        <dt>{campo.nome}{#if campo.preenchidopor} <span class="sys-muted">· preenchido por {campo.preenchidopor}</span>{/if}</dt>
                                                        <dd>{campo.valor || SEM_DATA}</dd>
                                                    {/each}
                                                </dl>
                                            {/if}

                                            <h4>Anexo</h4>
                                            <p>
                                                {informe.arquivo
                                                    ? `${informe.arquivo.nome} (${informe.arquivo.tamanho} bytes)`
                                                    : 'Sem anexo.'}
                                            </p>

                                            <h4>Check-list</h4>
                                            {#if (informe.checklist ?? []).length === 0}
                                                <p class="sys-muted">Sem check-list.</p>
                                            {:else}
                                                <ul class="gs-impressao-lista">
                                                    {#each informe.checklist ?? [] as item (item.ordem)}
                                                        <li>{item.cumprido ? 'Cumprido' : 'Pendente'} · {item.texto}</li>
                                                    {/each}
                                                </ul>
                                            {/if}

                                            <h4>Etapas do fluxo</h4>
                                            {#if informe.etapas.length === 0}
                                                <p class="sys-muted">Nenhuma etapa no fluxo.</p>
                                            {:else}
                                                <Table hoverable={true} striped={true} border={false} class="sys-tabela">
                                                    <thead>
                                                        <tr>
                                                            <th scope="col">Ordem</th>
                                                            <th scope="col">Tarefa</th>
                                                            <th scope="col">Responsável</th>
                                                            <th scope="col">Situação</th>
                                                            <th scope="col">Concluída em</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        {#each informe.etapas as etapa (etapa.id)}
                                                            <TableBodyRow>
                                                                <td>{etapa.ordem}</td>
                                                                <td>{rotuloTipoEtapa(etapa.tipo)}</td>
                                                                <td>{etapa.usuario || SEM_DATA}</td>                                                                 <td>{rotuloSituacaoEtapa(etapa.situacao)}</td>
                                                                <td>{etapa.timeconcluida
                                                                    ? data(etapa.timeconcluida)
                                                                    : SEM_DATA}</td>
                                                            </TableBodyRow>
                                                        {/each}
                                                    </tbody>
                                                </Table>
                                            {/if}

                                            <h4>Pareceres</h4>
                                            {#if informe.pareceres.length === 0}
                                                <p class="sys-muted">Nenhum parecer registrado.</p>
                                            {:else}
                                                <ul class="gs-lista-pareceres">
                                                    {#each informe.pareceres as parecer, indice (indice)}
                                                        <li>
                                                            <p>{parecer.parecer}</p>
                                                            <p class="sys-muted">
                                                                {parecer.usuario || SEM_DATA} · {data(parecer.timemodified)}
                                                            </p>
                                                        </li>
                                                    {/each}
                                                </ul>
                                            {/if}
                                        </section>
                                    {/if}
                                </div>
                            </section>
                        {/if}
                        {#if cadastradosAbertos}
                        <!-- Card simples, sem accordion nem título, como o de enquetes:
                             o botão Cadastrados mostra e esconde a lista. -->
                        <section id="gs-lista-informes" class="sys-cartao" aria-label="Formulários cadastrados">
                            <div class="sys-cartao-corpo">
                            <PainelInformes informes={filtradasInformes} abertaId={informeAbertoId}
                                textoVazio={textoVazioInformes} selecionadas={informesSelecionados}
                                contagemExportacao={informesDaExportacao.length}
                                aoAlternarTodas={(ids) => { informesSelecionados = alternarLote(informesSelecionados, ids); }}
                                aoAlternar={(id) => { informesSelecionados = alternarSelecionado(informesSelecionados, id); }}
                                aoExportar={exportarInformesCsv} aoDetalhar={abrirInforme} />
                            </div>
                        </section>
                        {/if}
                    {:else if modo === 'lista_presenca'}
                        {#if erroImpressao}
                            <Alerta tom="erro" papel="alert">{erroImpressao}</Alerta>
                        {/if}
                        {#if listasImpressao.length && filtroImpressao && !impressaoDiarios}
                            <!-- "Relatório em PDF": só as fichas de presença à instrução do
                                 modelo listaPresencaPDF.odt (uma por dia e agenda). -->
                            <!-- `use:portal`: o bloco vai para o fim do <body> e a impressão
                                 tira todo o resto da página com display: none — sem páginas
                                 em branco nem blocos repetidos (`gs-imprimindo-fichas`). -->
                            <section class="gs-relatorio-impressao gs-impressao-fichas" use:portal
                                aria-label="Fichas de presença à instrução para impressão">
                                <FichaPresencaPdf fichas={fichasPdf} curso={filtroImpressao.curso} turma={filtroImpressao.turma} />
                            </section>
                        {/if}
                        <!-- Relatório em PDF: curso → unidades didáticas → listas, no mesmo
                             documento do Imprimir/PDF, com a escolha no cabeçalho. -->
                        {#if pdfAberto}
                        <!-- Card simples, aberto pelo item Relatório em PDF da bottom navigation. -->
                        <section id="gs-lista-pdf" class="sys-cartao" aria-label="Relatório em PDF">
                            <div class="sys-cartao-corpo">
                                <!-- Dois relatórios no mesmo card: o botão marcado diz qual
                                     está aberto (o padrão dos botões do relatório). -->
                                <div class="gs-pdf-tipos" role="group" aria-label="Tipo de relatório">
                                    <button type="button" class="sys-botao sys-botao-sm"
                                        class:sys-botao-contorno={tipoPdfLista !== 'dia'}
                                        class:sys-botao-primario={tipoPdfLista === 'dia'}
                                        aria-pressed={tipoPdfLista === 'dia'}
                                        onclick={() => (tipoPdfLista = 'dia')}>
                                        <CalendarWeekOutline />
                                        Relatório por dia
                                    </button>
                                    <button type="button" class="sys-botao sys-botao-sm"
                                        class:sys-botao-contorno={tipoPdfLista !== 'discente'}
                                        class:sys-botao-primario={tipoPdfLista === 'discente'}
                                        aria-pressed={tipoPdfLista === 'discente'}
                                        onclick={() => (tipoPdfLista = 'discente')}>
                                        <UserGraduateOutline />
                                        Relatório por discente
                                    </button>
                                    <button type="button" class="sys-botao sys-botao-sm"
                                        class:sys-botao-contorno={tipoPdfLista !== 'unidade'}
                                        class:sys-botao-primario={tipoPdfLista === 'unidade'}
                                        aria-pressed={tipoPdfLista === 'unidade'}
                                        onclick={() => (tipoPdfLista = 'unidade')}>
                                        <BookOutline />
                                        Relatório por unidade didática
                                    </button>
                                    <button type="button" class="sys-botao sys-botao-sm"
                                        class:sys-botao-contorno={tipoPdfLista !== 'docente'}
                                        class:sys-botao-primario={tipoPdfLista === 'docente'}
                                        aria-pressed={tipoPdfLista === 'docente'}
                                        onclick={() => (tipoPdfLista = 'docente')}>
                                        <UserOutline />
                                        Relatório por docente designado
                                    </button>
                                </div>
                                {#if tipoPdfLista === 'dia'}
                                    <RelatorioPdfListas cursos={listasCursos} {listas} gerando={preparandoImpressao}
                                        aoGerar={(escolhidas, filtro) => void imprimirListas(escolhidas, filtro)} />
                                {:else if tipoPdfLista === 'discente'}
                                    <RelatorioDiscenteListas {config} cursos={listasCursos} podeGerir={config.podeGerir === true} />
                                {:else if tipoPdfLista === 'unidade'}
                                    <RelatorioUnidadeListas {config} cursos={listasCursos} />
                                {:else}
                                    {#key 'docente'}
                                        <RelatorioUnidadeListas {config} cursos={listasCursos} modo="docente" />
                                    {/key}
                                {/if}
                            </div>
                        </section>
                        {/if}
                        {#if cadastradosAbertos}
                        <section id="gs-lista-listas" class="sys-cartao" aria-label="Listas de presença cadastradas">
                            <div class="sys-cartao-corpo">
                            <PainelListas listas={filtradasListas} abertaId={registroAbertoId}
                                textoVazio={textoVazioListas} selecionadas={listasSelecionadas}
                                bind:filtro={filtroColunasListas}
                                contagemExportacao={listasDaExportacao.length}
                                aoAlternarTodas={(ids) => { listasSelecionadas = alternarLote(listasSelecionadas, ids); }}
                                aoAlternar={(id) => { listasSelecionadas = alternarSelecionado(listasSelecionadas, id); }}
                                aoExportar={exportarListasCsv} aoDetalhar={abrirRegistro} />
                            </div>
                        </section>
                        {/if}
                    {:else if modo === 'diario'}
                        {#if erroImpressao}
                            <Alerta tom="erro" papel="alert">{erroImpressao}</Alerta>
                        {/if}
                        {#if listasImpressao.length && filtroImpressao && impressaoDiarios}
                            <!-- "Relatório em PDF" dos diários: só as fichas do modelo
                                 diarioInstrucaoPDF.odt, impressas sozinhas (`use:portal`). -->
                            <section class="gs-relatorio-impressao gs-impressao-fichas" use:portal
                                aria-label="Diários de instrução para impressão">
                                <FichaDiarioPdf fichas={fichasDiarioPdf} curso={filtroImpressao.curso} />
                            </section>
                        {/if}
                        <!-- Relatório em PDF: o mesmo card das listas de presença
                             (curso → unidades → data do evento → diários). -->
                        {#if pdfAberto}
                        <!-- Card simples, aberto pelo item Relatório em PDF da bottom navigation. -->
                        <section id="gs-diario-pdf" class="sys-cartao" aria-label="Relatório em PDF">
                            <div class="sys-cartao-corpo">
                            <RelatorioPdfListas cursos={diariosCursos} listas={diarios} gerando={preparandoImpressao}
                                rotuloItens="Diários de instrução" nomeItens="diário(s) de instrução"
                                nenhum="Nenhum diário de instrução" idBase="gs-pdf-diario"
                                aoGerar={(escolhidos, filtro) => void imprimirListas(escolhidos, filtro, true)} />
                            </div>
                        </section>
                        {/if}
                        {#if cadastradosAbertos}
                        <!-- Card simples, sem accordion nem título, como o de enquetes. -->
                        <section id="gs-lista-diarios" class="sys-cartao" aria-label="Diários de instrução cadastrados">
                            <div class="sys-cartao-corpo">
                            <PainelDiarios diarios={filtradasDiarios} abertaId={registroAbertoId}
                                textoVazio={textoVazioDiarios} selecionadas={diariosSelecionados}
                                contagemExportacao={diariosDaExportacao.length}
                                aoAlternarTodas={(ids) => { diariosSelecionados = alternarLote(diariosSelecionados, ids); }}
                                aoAlternar={(id) => { diariosSelecionados = alternarSelecionado(diariosSelecionados, id); }}
                                aoExportar={exportarDiariosCsv} aoDetalhar={abrirRegistro} />
                            </div>
                        </section>
                        {/if}
                    {:else if modo === 'programacao'}
                        {#if cadastradosAbertos}
                        <!-- Card simples, sem accordion nem título, como o de enquetes. -->
                        <section id="gs-lista-programacao" class="sys-cartao" aria-label="Programações cadastradas">
                            <div class="sys-cartao-corpo">
                            <PainelProgramacao programacoes={filtradasProgramacoes}
                                abertaId={programacaoAbertaId} podeGerir={config.podeGerir === true}
                                textoVazio={textoVazioProgramacao}
                                selecionadas={programacoesSelecionadas}
                                todasMarcadas={todasProgramacoesMarcadas}
                                contagemExportacao={programacoesDaExportacao.length}
                                aoAlternarTodas={() => { programacoesSelecionadas = alternarLote(programacoesSelecionadas, filtradasProgramacoes.map((item) => item.id)); }}
                                aoAlternar={(id) => { programacoesSelecionadas = alternarSelecionado(programacoesSelecionadas, id); }}
                                aoExportar={exportarProgramacoesCsv} aoDetalhar={abrirProgramacao} />
                            </div>
                        </section>
                        {/if}
                    {:else if modo === 'curso'}
                        {#if cadastradosAbertos}
                        <!-- Card simples, sem accordion nem título, como o de enquetes. -->
                        <section id="gs-lista-cursos" class="sys-cartao" aria-label="Cursos cadastrados">
                            <div class="sys-cartao-corpo">
                                <PainelCursos cursos={filtradasCursos} abertaId={cursoAbertoId}
                                    podeGerir={config.podeGerir === true} textoVazio={textoVazioCurso}
                                    aoExportar={exportarCursosCsv} aoDetalhar={abrirCurso} />
                            </div>
                        </section>
                        {/if}
                    {:else}
                        {#if cadastradosAbertos}
                        <!-- Card simples, sem accordion nem título, como o de enquetes. -->
                        <section id="gs-lista-publicacoes" class="sys-cartao" aria-label="Avisos cadastrados">
                            <div class="sys-cartao-corpo">
                            <PainelPublicacoes publicacoes={filtradasPublicacoes}
                                abertaId={registroAbertoId} textoVazio={textoVazioPublicacoes}
                                selecionadas={publicacoesSelecionadas}
                                contagemExportacao={publicacoesDaExportacao.length}
                                aoAlternarTodas={(ids) => { publicacoesSelecionadas = alternarLote(publicacoesSelecionadas, ids); }}
                                aoAlternar={(id) => { publicacoesSelecionadas = alternarSelecionado(publicacoesSelecionadas, id); }}
                                aoExportar={exportarPublicacoesCsv} aoDetalhar={abrirRegistro} />
                            </div>
                        </section>
                        {/if}
                    {/if}
                {:else}
                    {#if erro}
                        <Alerta tom="erro" papel="alert">{erro}</Alerta>
                    {/if}

                    {#if !respostas.length}
                        <p class="sys-vazio">{textoVazio}</p>
                    {:else}
                        <div class="gs-lista-tabela">
                            <Table hoverable={true} striped={true} border={false} class="sys-tabela">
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
                                        <TableBodyRow>
                                            <td>
                                                <strong class="gs-lista-nome">{resposta.enquete.name}</strong>
                                                <div class="gs-lista-meta">
                                                    <span>{resposta.enquete.title}</span>
                                                    <span>{resposta.tipo}</span>
                                                    <span>{resposta.modalidade}</span>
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
                                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                                    onclick={(evento) => abrirDetalhe(resposta.id, evento)}>
                                                    Detalhes<span class="gs-oculto"> resposta de {resposta.anonima
                                                        ? 'enquete anônima' : resposta.usuario}</span>
                                                </button>
                                            </td>
                                        </TableBodyRow>
                                    {/each}
                                </tbody>
                            </Table>
                        </div>
                    {/if}
                {/if}
            </div>
        </div>
            {/if}
        </div>
    </section>
{/if}

{#snippet acoesEnquete()}
    <div class="gs-acoes gs-acoes-impressao">
        <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" onclick={exportarCsv}>
            Exportar CSV
        </button>
        <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" onclick={imprimir}>
            Imprimir/PDF
        </button>
    </div>
{/snippet}

{#snippet parecerEnquete()}
    {#if enqueteSelecionada?.podeparecer}
        <form class="gs-parecer-form" onsubmit={pedirParecer}>
            <label class="gs-campo" for="gs-parecer-texto">
                <span>Seu parecer</span>
                <textarea id="gs-parecer-texto" class="sys-area-texto" rows="4"
                    bind:value={textoParecer}
                    placeholder="Registre a análise da enquete."></textarea>
            </label>
            {#if erroParecer}
                <Alerta tom="erro" papel="alert">{erroParecer}</Alerta>
            {/if}
            <button type="submit" class="sys-botao sys-botao-primario sys-botao-sm"
                disabled={salvandoParecer || !textoParecer.trim()}>
                {salvandoParecer ? 'Salvando…' : 'Salvar parecer'}
            </button>
        </form>
    {/if}
{/snippet}

<!-- O detalhe de enquete, informe e registro do Relatório é o MESMO `DetalheFluxo`
     da Análise, do Arquivo e da Caixa (§12): mesmo cabeçalho (título + Fechar),
     mesmos blocos e os snippets próprios do Relatório (CSV, KPIs e parecer). -->
{#snippet acoesInforme()}
    <div class="gs-acoes gs-acoes-impressao">
        <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm"
            onclick={exportarInformeCsv}>Exportar CSV</button>
        <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm"
            onclick={imprimir}>Imprimir/PDF</button>
    </div>
{/snippet}

<!-- Detalhe da lista de presença (§1): o card da tela é o `conteudoLista`;
     o documento de impressão é a ficha de faltas, escondida fora da impressão. -->
{#snippet topoRegistro()}
    {#if modo === 'lista_presenca' && registro?.lista && !listasImpressao.length}
        <section class="gs-detalhe-lista-tela" aria-label="Detalhes da lista de presença">
            {@render conteudoLista(registro)}
        </section>
        <section class="gs-relatorio-impressao gs-ficha-impressao"
            aria-label="Ficha de faltas para impressão">
            {@render fichaListaPresenca(registro)}
        </section>
    {/if}
{/snippet}

{#snippet acoesRegistro()}
    <div class="gs-acoes gs-acoes-impressao">
        <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm"
            onclick={exportarRegistroCsv}>Exportar CSV</button>
        <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm"
            onclick={imprimir}>Imprimir/PDF</button>
    </div>
{/snippet}

    <!--
     * Conteúdo da lista de presença para impressão/PDF (§1).
     *
     * É o card da tela (detalhe aberto). O PDF — de uma lista ou o único das
     * listas marcadas — usa a `fichaListaPresenca`, no desenho do modelo
     * `listaPresencaPDF.odt`.
     -->
    {#snippet conteudoLista(registro: RegistroRelatorio)}
        {#if registro.lista}
            {@const dados = registro.lista}
            {@const cabecalho = dados.lista}
            {@const presentes = dados.alunos.filter((aluno) => aluno.presenca === 'P').length}
            {@const ausentes = dados.alunos.filter((aluno) => aluno.presenca === 'A').length}
            {@const unidadesPorId = new Map(
                (registro.unidades ?? []).map((unidade) => [unidade.id, unidade.nome]),
            )}
            <header class="gs-impressao-cabecalho">
                <h3>{registro.enquete.title || registro.enquete.name}</h3>
                <p class="sys-muted">Lista de presença · {registro.tipo}</p>
            </header>

            <Table hoverable={true} striped={true} border={false} class="sys-tabela">
                <thead>
                    <tr>
                        <th scope="col">Informação</th>
                        <th scope="col">Valor</th>
                    </tr>
                </thead>
                <tbody>
                    <TableBodyRow>
                        <td>Criada por</td>
                        <td>{registro.enquete.criadopor || SEM_DATA}</td>
                    </TableBodyRow>
                    <TableBodyRow>
                        <td>Criada em</td>
                        <td>{data(registro.enquete.timecreated)}</td>
                    </TableBodyRow>
                    <TableBodyRow>
                        <td>Situação</td>
                        <td>{registro.enquete.arquivada ? 'Arquivada' : 'Em andamento'}</td>
                    </TableBodyRow>
                    <TableBodyRow>
                        <td>Projeto pedagógico</td>
                        <td>{cabecalho?.projetonome || SEM_DATA}</td>
                    </TableBodyRow>
                    <TableBodyRow>
                        <td>Unidades didáticas</td>
                        <td>
                            {(registro.unidades ?? []).map((unidade) => unidade.nome).join(' · ')
                                || SEM_DATA}
                        </td>
                    </TableBodyRow>
                    <TableBodyRow>
                        <td>Curso</td>
                        <td>{cabecalho?.cursonome || SEM_DATA}</td>
                    </TableBodyRow>
                    <TableBodyRow>
                        <td>Observações</td>
                        <td>{cabecalho?.observacoes || SEM_DATA}</td>
                    </TableBodyRow>
                    <TableBodyRow>
                        <td>Tempo limite</td>
                        <td>{cabecalho?.tempo_limite ? `${cabecalho.tempo_limite} min` : SEM_DATA}</td>
                    </TableBodyRow>
                    <TableBodyRow>
                        <td>Docente designado (assinatura)</td>
                        <td>
                            {cabecalho?.docenteausente
                                ? 'Docente ausente'
                                : (cabecalho?.docentenome || SEM_DATA)}
                        </td>
                    </TableBodyRow>
                    <TableBodyRow>
                        <td>Acesso irregular (fora do prazo)</td>
                        <td>{cabecalho?.acessoirregular ? 'Sim' : 'Não'}</td>
                    </TableBodyRow>
                    <TableBodyRow>
                        <td>Presença de turma (sem subturma)</td>
                        <td>{cabecalho?.presencadeturma ? 'Sim' : 'Não'}</td>
                    </TableBodyRow>
                    <TableBodyRow>
                        <td>Reprogramação</td>
                        <td>{cabecalho?.reprogramacao
                            ? `Sim — ${cabecalho?.unidadereprogramadanome || SEM_DATA}`
                            : 'Não'}</td>
                    </TableBodyRow>
                    <TableBodyRow>
                        <td>Primeiro encaminhamento</td>
                        <td>{cabecalho?.encaminhadornome || SEM_DATA}</td>
                    </TableBodyRow>
                    <TableBodyRow>
                        <td>Parecer da assinatura</td>
                        <td>{cabecalho?.assinatura?.parecer || SEM_DATA}</td>
                    </TableBodyRow>
                    <TableBodyRow>
                        <td>Assinado em</td>
                        <td>{cabecalho?.assinatura?.data ? data(cabecalho.assinatura.data) : SEM_DATA}</td>
                    </TableBodyRow>
                </tbody>
            </Table>

            <h4>Eventos</h4>
            {#if dados.eventos.length === 0}
                <p class="sys-muted">Nenhum evento na lista.</p>
            {:else}
                <Table hoverable={true} striped={true} border={false} class="sys-tabela">
                    <thead>
                        <tr>
                            <th scope="col">Data</th>
                            <th scope="col">Início</th>
                            <th scope="col">Término</th>
                            <th scope="col">Evento</th>
                            <th scope="col">Unidade didática</th>
                        </tr>
                    </thead>
                    <tbody>
                        {#each dados.eventos as evento (evento.id)}
                            <TableBodyRow>
                                <td>{dataCurta(evento.data)}</td>
                                <td>{evento.starttime}</td>
                                <td>{evento.endtime}</td>
                                <td>{evento.nome}</td>
                                <td>
                                    {(evento.unidadeids ?? [])
                                        .map((id) => unidadesPorId.get(id) ?? SEM_DATA)
                                        .join(' · ') || SEM_DATA}
                                </td>
                            </TableBodyRow>
                        {/each}
                    </tbody>
                </Table>
            {/if}

            <h4>Presenças</h4>
            <p class="sys-muted">
                {presentes} presente(s) · {ausentes} ausente(s)
                de {dados.alunos.length} discente(s)
            </p>
            {#if dados.alunos.length === 0}
                <p class="sys-muted">Nenhum discente na lista.</p>
            {:else}
                <Table hoverable={true} striped={true} border={false} class="sys-tabela">
                    <thead>
                        <tr>
                            <th scope="col">Discente</th>
                            <th scope="col">Presença</th>
                            <th scope="col">Motivo da ausência</th>
                            <th scope="col">Observação</th>
                        </tr>
                    </thead>
                    <tbody>
                        {#each dados.alunos as aluno (aluno.userid)}
                            <TableBodyRow>
                                <td>{aluno.nome}</td>
                                <td>
                                    {aluno.presenca === 'P'
                                        ? 'Presente (P)'
                                        : aluno.presenca === 'A' ? 'Ausente (A)' : SEM_DATA}
                                </td>
                                <!-- Só a sigla do motivo, como nas demais telas da lista. -->
                                <td>{aluno.motivosigla || aluno.motivo || SEM_DATA}</td>
                                <td>{aluno.observacao || SEM_DATA}</td>
                            </TableBodyRow>
                        {/each}
                    </tbody>
                </Table>
            {/if}

            <section class="gs-bloco">
                <h4>Presença</h4>
                <dl class="gs-estatisticas">
                    <div>
                        <dt>Discentes</dt>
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

            <h4>Pareceres</h4>
            {#if registro.pareceres.length === 0}
                <p class="sys-muted">Nenhum parecer registrado.</p>
            {:else}
                <ul class="gs-lista-pareceres">
                    {#each registro.pareceres as parecer, indice (indice)}
                        <li>
                            <p>{parecer.parecer}</p>
                            <p class="sys-muted">
                                {parecer.usuario || SEM_DATA} · {data(parecer.timemodified)}
                            </p>
                        </li>
                    {/each}
                </ul>
            {/if}
        {/if}
    {/snippet}

{#snippet extrasInforme()}
    {#if relatorioInforme && metricasInforme}
        {@const informe = relatorioInforme}
        {@const metricas = metricasInforme}
        {#if informe && metricas}
                <section class="gs-bloco">
                    <h4>Métricas do fluxo</h4>
                    <dl class="gs-estatisticas">
                        <div>
                            <dt>{informe.arquivado
                                ? 'Tempo até o arquivamento'
                                : 'Tempo em andamento'}</dt>
                            <dd>{rotuloDias(metricas.totaldias)}</dd>
                        </div>
                        <div>
                            <dt>Tempo médio por etapa</dt>
                            <dd>{metricas.mediaEtapa === null
                                ? SEM_DATA
                                : rotuloDias(metricas.mediaEtapa)}</dd>
                        </div>
                        <div>
                            <dt>Etapa mais demorada</dt>
                            <dd class="gs-metrica-texto">
                                {#if metricas.maisDemorada}
                                    {metricas.maisDemorada.rotulo}
                                    · {rotuloDias(metricas.maisDemorada.dias)}
                                {:else}
                                    {SEM_DATA}
                                {/if}
                            </dd>
                        </div>
                        <div>
                            <dt>Progresso</dt>
                            <dd>{metricas.progresso}%</dd>
                        </div>
                    </dl>
                    <ul class="gs-barras">
                        {#each metricas.linhas as linha (linha.ordem)}
                            <li>
                                <span class="gs-barra-rotulo">{linha.rotulo}</span>
                                <span class="gs-barra-trilho" aria-hidden="true">
                                    <span class="gs-barra-preenchida"
                                        style:width={`${Math.round((linha.dias / metricas.maiorDia) * 100)}%`}>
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
    {/if}
{/snippet}    <!--
     * Ficha de faltas do PDF (§1), no desenho do modelo `listaPresencaPDF.odt`:
     * identificação da turma e do docente, um tempo de instrução por evento da
     * lista, total de faltas por discente e parecer do docente.
     -->
    {#snippet fichaListaPresenca(registro: RegistroRelatorio)}
        {#if registro.lista}
            {@const dados = registro.lista}
            {@const cabecalho = dados.lista}
            {@const datas = [...new Set(dados.eventos.map((evento) => dataCurta(evento.data)))]}
            {@const ano = dados.eventos.length
                ? new Date(dados.eventos[0].data * 1000).getFullYear()
                : new Date().getFullYear()}
            {@const esquadrao = [...(cabecalho?.turmas ?? []), ...(cabecalho?.subturmas ?? [])]
                .filter((nome, indice, lista) => lista.indexOf(nome) === indice)
                .join(' · ')}
            <article class="gs-ficha">
                <header class="gs-ficha-cabecalho">
                    <p>Academia da Força Aérea</p>
                    <p>Divisão de Ensino</p>
                    <h3>Ficha de faltas à instrução {ano}</h3>
                </header>

                <table class="gs-ficha-identificacao">
                    <tbody>
                        <tr>
                            <th scope="row">Chefe de turma:</th>
                            <td>{cabecalho?.encaminhadornome || SEM_DATA}</td>
                            <th scope="row">Efetivo:</th>
                            <td>{dados.alunos.length}</td>
                        </tr>
                        <tr>
                            <th scope="row">Esquadrão / Esquadrilha:</th>
                            <td colspan="3">{esquadrao || SEM_DATA}</td>
                        </tr>
                        <tr>
                            <th scope="row">Data:</th>
                            <td>{datas.join(' · ') || SEM_DATA}</td>
                            <th scope="row">Nome do docente:</th>
                            <td>{cabecalho?.docenteausente
                                ? 'Docente ausente'
                                : (cabecalho?.docentenome || SEM_DATA)}</td>
                        </tr>
                        <tr>
                            <th scope="row">Docente ausente?</th>
                            <td colspan="3">
                                <span class="gs-ficha-opcao">
                                    ({cabecalho?.docenteausente ? ' X ' : '   '}) Sim
                                </span>
                                <span class="gs-ficha-opcao">
                                    ({cabecalho?.docenteausente ? '   ' : ' X '}) Não
                                </span>
                            </td>
                        </tr>
                    </tbody>
                </table>

                <table class="gs-ficha-faltas">
                    <thead>
                        <tr>
                            <th scope="col">Nº</th>
                            <th scope="col">Nome</th>
                            {#each dados.eventos as evento, indice (evento.id)}
                                <th scope="col">
                                    {indice + 1}º tempo
                                    <small>{evento.starttime}–{evento.endtime}</small>
                                </th>
                            {/each}
                            <th scope="col">Total de faltas</th>
                        </tr>
                    </thead>
                    <tbody>
                        {#each dados.alunos as aluno, indice (aluno.userid)}
                            {@const ausente = aluno.presenca === 'A'}
                            <tr>
                                <td>{indice + 1}</td>
                                <td>
                                    {aluno.nome}
                                    {#if ausente && (aluno.motivosigla || aluno.motivo)}
                                        <small>Motivo: {aluno.motivosigla || aluno.motivo}</small>
                                    {/if}
                                </td>
                                {#each dados.eventos as evento (evento.id)}
                                    <td class="gs-ficha-marca">{ausente ? 'F' : ''}</td>
                                {/each}
                                <td class="gs-ficha-total">{ausente ? dados.eventos.length : 0}</td>
                            </tr>
                        {/each}
                        {#if dados.alunos.length === 0}
                            <tr>
                                <td colspan={3 + dados.eventos.length} class="sys-muted">
                                    Nenhum discente na lista.
                                </td>
                            </tr>
                        {/if}
                    </tbody>
                </table>

                <div class="gs-ficha-parecer">
                    <h4>Parecer do docente</h4>
                    <p>{cabecalho?.assinatura?.parecer || SEM_DATA}</p>
                </div>
            </article>
        {/if}
    {/snippet}

    {#snippet extrasRegistro()}
    {#if registro}
        {@const dados = registro}
        {@const metricas = metricasRegistro}
        {#if metricas && dados.etapas.length}
                <section class="gs-bloco">
                    <h4>Métricas do fluxo</h4>
                    <dl class="gs-estatisticas">
                        <div>
                            <dt>{dados.enquete.arquivada
                                ? 'Tempo até o arquivamento'
                                : 'Tempo em andamento'}</dt>
                            <dd>{rotuloDias(metricas.totaldias)}</dd>
                        </div>
                        <div>
                            <dt>Tempo médio por etapa</dt>
                            <dd>{metricas.mediaEtapa === null
                                ? SEM_DATA
                                : rotuloDias(metricas.mediaEtapa)}</dd>
                        </div>
                        <div>
                            <dt>Etapas concluídas</dt>
                            <dd>
                                {dados.etapas.filter((etapa) => etapa.timeconcluida > 0).length}
                                de {dados.etapas.length}
                            </dd>
                        </div>
                        <div>
                            <dt>Tempo na etapa atual</dt>
                            <dd>{metricas.diasEtapaAtual === null
                                ? SEM_DATA
                                : rotuloDias(metricas.diasEtapaAtual)}</dd>
                        </div>
                    </dl>
                    <ul class="gs-barras">
                        {#each metricas.linhas as linha (linha.ordem)}
                            <li>
                                <span class="gs-barra-rotulo">{linha.rotulo}</span>
                                <span class="gs-barra-trilho" aria-hidden="true">
                                    <span class="gs-barra-preenchida"
                                        style:width={`${Math.round((linha.dias / metricas.maiorDia) * 100)}%`}>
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
    {/if}
{/snippet}

{#if detalhe || programacaoAbertaId !== null}
        <div class="sys-painel-direita" role="dialog"
                aria-labelledby={detalhe ? 'gs-relatorio-resposta-titulo' : 'gs-relatorio-detalhe-titulo'}
                tabindex="-1" bind:this={painelDetalhe}>
                <div class="sys-painel-cabecalho">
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
                                    {programacaoDetalhe.agenda.title}
                                    · {programacaoDetalhe.modalidade.name}
                                {:else}
                                    Detalhes da programação.
                                {/if}
                            </p>
                        {/if}
                    </div>
                    <button type="button" class="sys-botao sys-botao-fantasma sys-botao-sm" onclick={fecharDetalhe}>
                        Fechar
                    </button>
                </div>

                <div class="sys-painel-corpo gs-relatorio">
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
                                <Alerta tom="erro" papel="alert">{erroProgramacao}</Alerta>
                            {:else if programacaoDetalhe}
                                <div class="gs-acoes gs-acoes-impressao">
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm"
                                        onclick={exportarProgramacaoDetalheCsv}>
                                        Exportar CSV
                                    </button>
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" onclick={imprimir}>
                                        Imprimir/PDF
                                    </button>
                                </div>

                                <section class="gs-kpis" aria-label="Indicadores da programação">
                                    <Kpi rotulo="Dias programados" nota="No período coberto">
                                        {programacaoDetalhe.metricas.dias}</Kpi>
                                    <Kpi rotulo="Eventos" nota="Somados nos dias">
                                        {programacaoDetalhe.metricas.eventos}</Kpi>
                                    <Kpi rotulo="Unidades" nota="Distintas nos eventos">
                                        {programacaoDetalhe.metricas.unidades}</Kpi>
                                    <Kpi rotulo="Carga horária" nota="Soma das durações">
                                        {programacaoDetalhe.metricas.cargahoras} h</Kpi>
                                    <Kpi rotulo="Média por dia" nota="Eventos por dia programado">
                                        {programacaoDetalhe.metricas.mediaeventos}</Kpi>
                                </section>

                                <dl class="gs-informe-dados">
                                    <div>
                                        <dt>Agenda</dt>
                                        <dd>{programacaoDetalhe.agenda.name}
                                            <span class="sys-muted">{programacaoDetalhe.agenda.title}</span></dd>
                                    </div>
                                    <div>
                                        <dt>Modalidade de horário</dt>
                                        <dd>{programacaoDetalhe.modalidade.name}
                                            <span class="sys-muted">{programacaoDetalhe.modalidade.title}</span></dd>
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


                                <section class="gs-bloco">
                                    <h4>Calendário</h4>
                                    <CalendarioMes titulo="Dias programados" rotulo={rotuloMesProgramacao}
                                        celulas={celulasProgramacao} aoAnterior={mesAnteriorProgramacao}
                                        aoSeguinte={mesSeguinteProgramacao} aoDia={alternarDiaProgramacao}
                                        rotuloDia={rotuloDiaProgramacao}
                                        selecionado={(data) => diaProgramacao === data}
                                        contagem={(data: number) => (diasProgramacaoPorData.get(data)?.eventos.length ?? 0)} />
                                    <p class="sys-muted">
                                        Clique em um dia para ver só os eventos dele.
                                        {#if diaProgramacao !== null}
                                            <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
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
                                                    <Selo tom="neutro">
                                                        {dia.eventos.length} evento(s)
                                                    </Selo>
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
                                                                            : 'Sem unidade didática'}
                                                                    </span>
                                                                    <ReprogramacaoEvento reprogramacoes={evento.reprogramacoes} bloco />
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
                                    <h4>Unidades didáticas</h4>
                                    {#if programacaoDetalhe.unidades.length === 0}
                                        <p class="sys-muted">Nenhuma unidade didática vinculada aos eventos.</p>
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
                                        <p class="sys-muted gs-grafico-nota">Eventos por unidade didática. Clique para detalhe.</p>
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
    /* Página de Relatório detalhado (§1): a sidebar das seções fica à esquerda e o
       conteúdo à direita, na mesma página do Dashboard — sem camada nem fundo. */
    /* Sidebar só de ícones (§12): a coluna fica na largura do botão de
       2,25rem e o tooltip do `data-dica` abre à direita, sobre o conteúdo. */
    .gs-detalhado {
        display: grid;
        grid-template-columns: 3.5rem minmax(0, 1fr);
        gap: 1rem;
        align-items: start;
    }

    .gs-detalhado-menu {
        gap: 0.6rem;
    }

    /* O grupo ocupa a coluna da sidebar para o divisor de dentro dele
       (diário → programação) ter a mesma largura do divisor do Dashboard, que é
       filho direto do nav. Os botões seguem centralizados. */
    .gs-detalhado-menu .gs-menu-grupo {
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 0.35rem;
        width: 100%;
    }


    .gs-detalhado-divisor {
        width: 100%;
        margin: 0;
        border: 0;
        border-top: 1px solid var(--color-base-300);
    }

    .gs-detalhado-corpo {
        display: grid;
        gap: 0.75rem;
        min-width: 0;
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

        /* No mobile a sidebar vira uma linha de ícones acima do conteúdo. */
        .gs-detalhado-menu,
        .gs-detalhado-menu .gs-menu-grupo {
            flex-direction: row;
            flex-wrap: wrap;
            justify-content: flex-start;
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

    /* As modalidades têm muitos filtros: alinhar à esquerda. */
    .gs-barra-ampla {
        justify-content: flex-start;
    }

    /* Accordion dos relatórios: filtros, KPIs e gráficos no mesmo card (§6).
       O resumo é o cabeçalho do card e o corpo segue o do `.sys-cartao`. */
    /* Relatórios de modalidade: o título e os botões de Análise/Arquivo ocupam
       o topo do card do accordion, separados da barra de filtros (§1). */
    .gs-cartao-cabecalho {
        padding-bottom: 0.85rem;
        border-bottom: 1px solid var(--color-base-300);
    }

    .gs-acordeao-resumo {
        padding: 0.85rem 1.25rem;
        font-size: 1rem;
        font-weight: 650;
        color: var(--sys-texto);
        border-bottom: 1px solid var(--color-base-300);
        cursor: pointer;
    }

    .gs-acordeao-resumo:focus-visible {
        outline: 2px solid var(--sys-acento);
        outline-offset: -2px;
    }

    .gs-acordeao:not([open]) > .gs-acordeao-resumo {
        border-bottom: 0;
    }

    .gs-acordeao-corpo {
        gap: 0.85rem;
    }

    .gs-barra-datas {
        display: flex;
        gap: 0.35rem;
    }

    .gs-barra-datas .sys-campo {
        width: 9.5rem;
    }

    .gs-filtro-busca {
        flex: 1 1 14rem;
        min-width: 12rem;
    }

    .gs-filtro-numero .sys-campo {
        width: 7rem;
    }

    .gs-filtro-busca .sys-campo {
        width: 100%;
    }

    /* KPIs e gráficos dos painéis por modalidade: as classes agora estilizam
       os componentes `paineis/Kpis*.svelte`, por isso ficam global. */
    :global(.gs-kpis) {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(11rem, 1fr));
        gap: 0.75rem;
    }

    :global(.gs-kpis .sys-cartao-corpo) {
        display: flex;
        flex-direction: column;
        gap: 0.15rem;
    }

    :global(.gs-kpi-rotulo) {
        margin: 0;
        font-size: 0.78rem;
        color: var(--sys-muted);
    }

    :global(.gs-kpi-valor) {
        margin: 0;
        font-size: 1.6rem;
        font-weight: 700;
        font-variant-numeric: tabular-nums;
        color: var(--sys-texto);
        line-height: 1.1;
    }

    :global(.gs-kpi-nota) {
        margin: 0;
        font-size: 0.72rem;
    }

    :global(.gs-graficos) {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(15rem, 1fr));
        gap: 0.75rem;
    }

    :global(.gs-grafico-titulo) {
        margin: 0 0 0.6rem;
        font-size: 0.9rem;
        font-weight: 650;
        color: var(--sys-texto);
    }

    :global(.gs-grafico-nota) {
        margin: 0.5rem 0 0;
        font-size: 0.72rem;
    }

    /* A faixa semafórica da taxa de resposta mora em `styles/theme.css`: a
       mesma classe colore a tabela (PainelEnquetes) e os KPIs daqui. */

    /* Indicadores da enquete: cards um pouco mais compactos. As classes são as
       do `Kpi` (filho), então a regra é global como as demais dos KPIs. */
    :global(.gs-kpis-enquete .gs-kpi-valor) {
        font-size: 1.35rem;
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

    /* Texto só para o leitor de tela ("Detalhes <título>" lido inteiro, "Detalhes"
       na tela). Global: os painéis (`paineis/*.svelte`) usam a classe e o estilo
       local deste componente não chegava a eles — o título aparecia no botão. */
    :global(.gs-oculto) {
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

    .gs-parecer-form {
        display: flex;
        flex-direction: column;
        gap: 0.5rem;
    }




    .gs-barras {
        list-style: none;
        margin: 0;
        padding: 0;
        display: flex;
        flex-direction: column;
        gap: 0.35rem;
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

    /* A seção ativa vence as variantes do botão do kit pelo próprio seletor. */
    .gs-secao-ativa {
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

    .gs-curso-ementa {
        margin: 0.35rem 0 0;
        padding-left: 0.15rem;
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

    /* Fichas de presença do "Relatório em PDF": só existem na impressão — na
       tela não ocupam espaço nem duplicam o detalhe aberto. */
    .gs-impressao-fichas {
        display: none;
    }

    /* Ficha de faltas do PDF (§1): o modelo `listaPresencaPDF.odt`. Na tela o
       card de detalhes continua sendo o `conteudoLista`. */
    .gs-ficha-impressao {
        display: none;
    }

    .gs-ficha {
        color: var(--sys-texto);
        font-size: 0.82rem;
    }

    .gs-ficha-cabecalho {
        margin-bottom: 0.75rem;
        text-align: center;
    }

    .gs-ficha-cabecalho p {
        margin: 0;
        font-size: 0.7rem;
        letter-spacing: 0.04em;
        text-transform: uppercase;
    }

    .gs-ficha-cabecalho h3 {
        margin: 0.2rem 0 0;
        font-size: 0.95rem;
        text-transform: uppercase;
    }

    .gs-ficha-identificacao,
    .gs-ficha-faltas {
        width: 100%;
        margin-bottom: 0.75rem;
        border-collapse: collapse;
    }

    .gs-ficha-identificacao th,
    .gs-ficha-identificacao td,
    .gs-ficha-faltas th,
    .gs-ficha-faltas td {
        padding: 0.25rem 0.4rem;
        border: 1px solid var(--sys-texto);
        text-align: left;
        vertical-align: middle;
    }

    .gs-ficha-identificacao th {
        white-space: nowrap;
        font-size: 0.7rem;
        text-transform: uppercase;
    }

    .gs-ficha-faltas thead th {
        font-size: 0.7rem;
        text-align: center;
    }

    .gs-ficha-faltas td small,
    .gs-ficha-faltas thead th small {
        display: block;
        color: var(--sys-muted);
        font-size: 0.62rem;
        font-weight: 400;
    }

    .gs-ficha-faltas .gs-ficha-marca,
    .gs-ficha-faltas .gs-ficha-total {
        text-align: center;
        font-weight: 700;
    }

    .gs-ficha-parecer {
        min-height: 3.5rem;
        padding: 0.4rem 0.5rem;
        border: 1px solid var(--sys-texto);
    }

    .gs-ficha-parecer h4 {
        margin: 0 0 0.25rem;
        font-size: 0.7rem;
        text-transform: uppercase;
    }

    .gs-ficha-parecer p {
        margin: 0;
        white-space: pre-wrap;
    }

    .gs-ficha-opcao {
        margin-right: 1.25rem;
        white-space: nowrap;
    }

    @media print {
        :global(body *) {
            visibility: hidden;
        }

        .gs-impressao-fichas {
            display: block;
        }

        .gs-ficha-impressao {
            display: block;
        }

        /* "Relatório em PDF": as fichas estão no fim do <body> (`use:portal`) e
           saem sozinhas — o resto da página não é só escondido, sai do fluxo, para
           não deixar páginas em branco nem repetir os outros blocos de impressão. */
        :global(body.gs-imprimindo-fichas > *:not(.gs-impressao-fichas)) {
            display: none !important;
        }
        :global(body.gs-imprimindo-fichas) {
            margin: 0 !important;
            padding: 0 !important;
        }
        :global(body.gs-imprimindo-fichas > .gs-impressao-fichas) {
            position: static !important;
            display: block !important;
            width: 100% !important;
        }

        /* `:global(*)`: o documento impresso pode ser de outro componente (as
           fichas do "Relatório em PDF" são do FichaPresencaPdf). Com o `*`
           escopado, só os elementos deste componente voltavam a aparecer e a
           página saía em branco. */
        .gs-relatorio-impressao,
        .gs-relatorio-impressao :global(*) {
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

        .sys-painel-direita,
        .sys-painel-corpo {
            position: static;
            display: block;
            width: auto;
            max-height: none;
            overflow: visible;
            padding: 0;
            box-shadow: none;
        }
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
    .gs-estatisticas dd.gs-metrica-texto {
        font-size: 0.9rem;
        line-height: 1.3;
    }
    .gs-barras li {
        display: grid;
        grid-template-columns: minmax(6rem, 12rem) minmax(0, 1fr) auto;
        gap: 0.5rem;
        align-items: center;
        font-size: 0.82rem;
    }
    /* Impressão/PDF da lista de presença: cabeçalho e pareceres do bloco isolado. */
    .gs-impressao-cabecalho h3 {
        margin: 0 0 0.15rem;
        color: var(--sys-texto);
    }
    .gs-impressao-cabecalho p {
        margin: 0 0 0.6rem;
    }
    .gs-lista-pareceres {
        list-style: none;
        margin: 0;
        padding: 0;
        display: grid;
        gap: 0.6rem;
    }
    .gs-lista-pareceres p {
        margin: 0;
    }
    .gs-impressao-lista {
        margin: 0;
        padding-left: 1.1rem;
        display: grid;
        gap: 0.15rem;
    }
    .gs-impressao-texto {
        margin: 0;
        white-space: pre-wrap;
    }
    .gs-impressao-pergunta {
        margin: 0 0 0.75rem;
    }
    .gs-impressao-pergunta h5 {
        margin: 0 0 0.2rem;
    }
    .gs-impressao-pergunta ul {
        margin: 0.2rem 0 0;
        padding-left: 1.1rem;
    }
    /* Detalhe da enquete na própria página: cartão com título e Fechar.
       O fundo é o suave dos cartões de apoio. */
    .gs-detalhe-pagina {
        margin-bottom: 0.9rem;
        background: var(--sys-fundo-subtil);
    }
    .gs-detalhe-pagina-cabecalho {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.6rem;
        margin-bottom: 0.75rem;
    }
    .gs-detalhe-pagina-cabecalho h3 {
        margin: 0;
        color: var(--sys-texto);
        font-size: 1rem;
    }
    /* Bottom navigation do Relatório de enquetes (Flowbite Svelte): fixa no
       rodapé, acima do conteúdo do Moodle, com as cores do kit (§6). */
    :global(.gs-bottom-nav) {
        z-index: 1030;
        background: var(--sys-superficie);
        box-shadow: var(--sys-sombra-card);
    }
    /* Barra mais larga que o `max-w-lg` (32rem) do Flowbite e itens em colunas
       iguais, ícone e rótulo centralizados no mesmo eixo. */
    :global(.gs-bottom-nav > div) {
        max-width: 48rem;
        width: 100%;
        align-items: stretch;
        justify-items: stretch;
    }
    :global(.gs-bottom-nav button) {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        gap: 0.25rem;
        width: 100%;
        height: 100%;
        min-width: 0;
        margin: 0;
        padding: 0 0.5rem;
        border: 0;
        background: transparent;
        color: var(--sys-muted);
        font-size: 0.75rem;
        line-height: 1.2;
        text-align: center;
    }
    /* O BottomNavItem já imprime o `btnName` num span `text-sm`: fica só o
       rótulo menor (`.gs-bn-rotulo`); o nome acessível continua no aria-label. */
    :global(.gs-bottom-nav button span:not(.gs-bn-rotulo)) {
        display: none;
    }
    :global(.gs-bottom-nav button .gs-bn-rotulo) {
        display: block;
        max-width: 100%;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
    :global(.gs-bottom-nav button:hover) {
        background: var(--sys-fundo-subtil);
        color: var(--sys-dark);
    }
    :global(.gs-bottom-nav button[aria-pressed='true']) {
        color: var(--sys-dark);
        font-weight: 650;
        box-shadow: inset 0 3px 0 var(--sys-acento);
    }
    :global(.gs-bottom-nav svg) {
        width: 1.25rem;
        height: 1.25rem;
    }
    /* Espaço no fim da página para a barra fixa não cobrir o conteúdo. */
    :global(body:has(.gs-bottom-nav) #page) {
        padding-bottom: 4.5rem;
    }
    /* Botões Relatório por dia / por discente no topo do card do PDF. */
    .gs-pdf-tipos {
        display: flex;
        flex-wrap: wrap;
        gap: 0.5rem;
        margin-bottom: 0.85rem;
    }
    /* Card do cabeçalho sem moldura (Relatório de enquetes): os filhos sobem
       para o fluxo da página e a bottom navigation fixa continua montada. */
    .gs-sem-cartao {
        display: contents;
    }
    /* Fora do app, antes do cabeçalho: o espaço até a faixa escura. */
    :global(.gs-perfil-topo) {
        margin-bottom: 0.75rem;
    }
</style>
