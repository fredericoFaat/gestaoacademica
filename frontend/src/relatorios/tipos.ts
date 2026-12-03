/**
 * Tipos das linhas dos relatórios por modalidade (AGENTS.md §1).
 *
 * Ficam fora do `RelatoriosPainel.svelte` porque os painéis por modalidade são
 * componentes próprios: a lista e o detalhe precisam falar o mesmo formato.
 */

import type { ItemChecklistInforme, RegistroRotina } from '../lib/types';

/** Parecer de análise exibido no detalhe do registro. */
export interface Parecer {
    usuario: string;
    parecer: string;
    timemodified: number;
}

/** Etapa do fluxo do registro, no mesmo formato usado pelo Mapa do fluxo. */
export interface EtapaInforme {
    id: number;
    ordem: number;
    tipo: 'analise' | 'arquivamento';
    userid: number;
    usuario: string;
    situacao: 'pendente' | 'concluida';
    timeconcluida: number;
}

/** Linha do relatório de informes: sem respostas, com a etapa atual do fluxo. */
export interface ResumoInforme {
    id: number;
    name: string;
    title: string;
    tipo: string;
    /** Perfis que podem selecionar a modalidade de informe na escolha (vazio = todos). */
    modalidadeperfis?: string[];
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
    /** Modalidade de informe (campos) e modalidade de check-list escolhidas. */
    modalidade?: string;
    /** Id da modalidade de formulário (filtro do Relatório de enquetes). */
    modalidadetextoid?: number;
    checklistmodalidade?: string;
    /** Campos do informe preenchidos, como na etapa Informe. */
    campos?: {
        ordem: number;
        nome: string;
        tipo?: string;
        valor: string;
        /** Coluna da modalidade e linha da grade em que o campo fica. */
        coluna?: string;
        linha?: number;
        sigla?: string;
        /** Arquivo enviado no campo de upload. */
        arquivo?: { nome: string; tamanho?: number; url: string } | null;
        /** Quem preencheu o campo (acompanhante ou quem encaminhou o informe). */
        preenchidopor?: string;
    }[];
    /** Formulário com informações pessoais e os perfis que leem o conteúdo (snapshot do envio). */
    pessoal?: boolean;
    pessoalperfis?: string[];
    /** O usuário logado não lê o conteúdo (informações pessoais): campos e respostas vêm vazios. */
    conteudorestrito?: boolean;
    /** Informações acrescentadas ao informe durante a análise (§11). */
    informacoes?: number;
    /** Tipo da modalidade: na Enquete, destinatários, respostas e período. */
    natureza?: 'formulario' | 'enquete';
    destinatarios?: number;
    respondidos?: number;
    /** Respostas de cada destinatário (só na Enquete), para o CSV do relatório. */
    respostas?: {
        id: number;
        usuario: string;
        timecreated: number;
        itens: { ordem: number; tipo: string; enunciado: string; resposta: string; peso?: number; avaliados?: string[] }[];
    }[];
    /**
     * Relacionamentos do "Relacionar com" das perguntas (só na Enquete), do snapshot
     * do envio: tipo, id, rótulo e as ordens das perguntas que citam cada um.
     */
    relacionamentos?: RelacionamentoPergunta[];
    datainicio?: number;
    datafim?: number;
    /** Etapa atual que é do usuário logado (`analise`/`arquivamento`). */
    minhaetapa?: string;
}

/** Tipo de relacionamento do "Relacionar com" de uma pergunta de Enquete. */
export type TipoRelacionamento = 'caracteristica' | 'funcao' | 'legenda' | 'usuario' | 'curso' | 'unidade'
    | 'ementa' | 'conteudo' | 'competencia';

/** Relacionamento de perguntas de uma Enquete (Relatório de enquetes). */
export interface RelacionamentoPergunta {
    tipo: TipoRelacionamento;
    id: number;
    rotulo: string;
    /** Ordens das perguntas que citam o relacionamento. */
    ordens: number[];
}

/** Linha do relatório de enquetes: janela, respostas e etapa atual do fluxo. */
export interface ResumoEnquete {
    id: number;
    name: string;
    title: string;
    anonima: boolean;
    tipo: string;
    modalidadeid: number;
    modalidade: string;
    /** Perfis que podem selecionar a modalidade na escolha (vazio = todos). */
    modalidadeperfis?: string[];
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
    /** Perguntas respondíveis da modalidade e subturmas de destino. */
    perguntas: number;
    subturmas: string[];
    /**
     * Etapa atual que é do usuário logado (`analise`/`arquivamento`): a lista do
     * Relatório de enquetes destaca essas linhas. Vazio quando não há tarefa dele.
     */
    minhaetapa?: string;
    pareceres?: Parecer[];
    podeparecer: boolean;
}

/** Linha do relatório de listas de presença: eventos, estudantes e fluxo. */
export interface ResumoLista {
    id: number;
    name: string;
    title: string;
    tipo: string;
    timecreated: number;
    arquivada: boolean;
    /** Fim do fluxo (arquivamento ou última conclusão) e início da etapa atual. */
    arquivadaem: number;
    etapaemt: number;
    timeconcluido: number;
    eventos: number;
    estudantes: number;
    /** Campos da etapa: projeto, curso, prazo e responsável pelos motivos. */
    projeto?: string;
    curso?: string;
    /** Lista de presença: projeto (liga ao curso acadêmico) e as unidades dos eventos. */
    projetoid?: number;
    unidadeids?: number[];
    /** Eventos da lista (data `aaaa-mm-dd` e horário), em ordem cronológica. */
    eventosdatas?: { data: string; starttime: string; endtime: string; agendaid?: number; agendanome?: string }[];
    tempo_limite?: number;
    observacoes?: string;
    responsavel?: string;
    /** Diário: ementas e metodologias didáticas escolhidas (quantidade). */
    ementas?: number;
    metodologias?: number;
    etapaatual: EtapaInforme | null;
    etapastotal: number;
    etapasconcluidas: number;
    /** Etapa atual que é do usuário logado (`analise`/`arquivamento`). */
    minhaetapa?: string;
    pareceres?: Parecer[];
}

/**
 * Curso acadêmico das listas de presença (`listascursos` de `relatorio_listar`):
 * catálogo do card "Relatório em PDF", com os projetos do vínculo do curso e as
 * unidades didáticas do currículo dele.
 */
export interface CursoListas {
    id: number;
    nome: string;
    projetoids: number[];
    /** `sigla` é a da unidade (o título quando não há), usada na ficha de presença. */
    unidades: { id: number; nome: string; sigla?: string }[];
    /** Turmas herdadas pelo curso (vínculo do curso): o "Nome da turma" da ficha. */
    turmas?: string[];
}

/** O que foi escolhido no card "Relatório em PDF", repetido no cabeçalho do documento. */
export interface FiltroPdfListas {
    curso: string;
    /** Turmas herdadas pelo curso, juntas por ", ". */
    turma: string;
    unidades: string[];
}

/** Item (id, título e sigla) do cronograma de aprendizagem por evento. */
export interface ItemPlanoEvento {
    id: number;
    title: string;
    sigla?: string;
}

/**
 * Linha do Relatório de diário de aprendizagem (Diário de aprendizagem,
 * `relatorios::resumo_diarios()`): um evento da programação com o plano gravado de
 * cada discente presente.
 */
export interface EventoPlano {
    id: number;
    name: string;
    title: string;
    data: number;
    datacalendario: string;
    starttime: string;
    endtime: string;
    agendaid: number;
    agenda: string;
    courseid: number;
    curso: string;
    unidades: ItemPlanoEvento[];
    registradopor: string;
    timecreated: number;
    timemodified: number;
    discentes: number;
    alunos: {
        userid: number;
        nome: string;
        email: string;
        observacao: string;
        fatos: ItemPlanoEvento[];
        metodologias: ItemPlanoEvento[];
        ementas: ItemPlanoEvento[];
        conteudos: ItemPlanoEvento[];
    }[];
}

export type ResumoDiario = EventoPlano;

/** Linha do relatório de avisos: texto renderizado, fluxo e situação. */
export interface ResumoPublicacao {
    id: number;
    name: string;
    title: string;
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
    /** Check-list do snapshot: o aviso reusa a modalidade do informe (§11). */
    checklist?: ItemChecklistInforme[];
    /** Modalidade de aviso e perfis que veem o post no Avisos (vazio = todos). */
    modalidade?: string;
    /** Perfis que podem selecionar a modalidade de aviso na escolha (vazio = todos). */
    modalidadeperfis?: string[];
    perfis?: string[];
}

/** Situação do vínculo do curso na lista: completo, parcial ou sem vínculo. */
export type SituacaoVinculo = 'completo' | 'parcial' | 'sem';

/**
 * Linha do relatório de programação: a entidade final, com agenda, modalidade,
 * dias e eventos.
 */
export interface ResumoProgramacao {
    id: number;
    agendaid: number;
    agendanome: string;
    agendacode: string;
    modalidadeid: number;
    modalidadenome: string;
    modalidadecode: string;
    timecreated: number;
    timemodified: number;
    totaldias: number;
    totaleventos: number;
    totalunidades: number;
    /** Nomes distintos das unidades didáticas usadas nos eventos. */
    unidades: string[];
    primeirodia: number;
    ultimodia: number;
    /** Dias programados com a quantidade de eventos, para os gráficos. */
    dias: { data: number; eventos: number }[];
    /** Cruzamento agregado com diário; null quando o usuário não tem ambas as permissões. */
    integracao?: {
        eventostotais: number;
        eventosvinculados: number;
        eventossemvinculo: number;
        diariosvinculados: number;
        percentualvinculado: number;
    } | null;
}

/** Linha do relatório de cursos: o curso com o vínculo mais recente resolvido. */
export interface ResumoCurso {
    id: number;
    name: string;
    title: string;
    tipoid: number;
    tiponome: string;
    /** Sigla do curso acadêmico (opcional na etapa Curso). */
    sigla: string;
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

/** Diário de rotina no Relatório: o resumo com os registros (`relatorios::resumo_rotinas()`). */
export interface ResumoRotina {
    id: number;
    name: string;
    title: string;
    tipo: string;
    curso: string;
    timecreated: number;
    arquivada: boolean;
    arquivadaem: number;
    /** Dias marcados na matriz agenda × evento (`aaaa-mm-dd`). */
    dias?: string[];
    registros: RegistroRotina[];
    totalregistros: number;
    /** Entrada na etapa atual e conclusão (alertas, gargalos e tempo do fluxo). */
    etapaemt?: number;
    timeconcluido?: number;
    etapaatual: EtapaInforme | null;
    minhaetapa: string;
    etapastotal: number;
    etapasconcluidas: number;
    pareceres: Parecer[];
}

/** Item da distribuição de uma pergunta no relatório agregado (valor e porcentagem). */
export interface ItemAgregado {
    rotulo: string;
    total: number;
    /** Porcentagem sobre as respostas da pergunta, com uma casa. */
    percentual: number;
    /** Peso do rótulo nas perguntas Likert. */
    peso?: number;
}

/** Pergunta somada sobre as enquetes de uma modalidade (`relatorio_enquetes_agregado`). */
export interface PerguntaAgregada {
    numero: number;
    tipo: string;
    enunciado: string;
    total: number;
    distribuicao: ItemAgregado[];
    media: number | null;
    /** Respostas abertas (curta/longa), sem o respondente. */
    textos: string[];
}

/** Enquetes da mesma modalidade (mesmas perguntas), somadas num grupo. */
export interface GrupoEnquetesAgregado {
    modalidadeid: number;
    modalidade: string;
    enquetes: {
        id: number;
        title: string;
        datainicio: number;
        datafim: number;
        anonima: boolean;
        enviados: number;
        respondidos: number;
    }[];
    estatisticas: { enviados: number; respondidos: number; pendentes: number; taxa: number };
    perguntas: PerguntaAgregada[];
}

/** Ementa com a descrição, como na etapa Ementa. */
export interface EmentaDoCurso {
    id: number;
    title: string;
    description: string;
}

/** Conteúdo curricular com Te/Pr, tipos fixos, contextos ocupacionais e as competências herdadas deles. */
export interface ConteudoDoCurso {
    id: number;
    title: string;
    description: string;
    teoria: boolean;
    pratica: boolean;
    tiposconteudo: string[];
    /** Contextos ocupacionais do conteúdo (a relação gravada). */
    contextos?: string[];
    contextoids?: number[];
    /** Cada contexto ocupacional com as competências que ele dá ao conteúdo. */
    contextosdetalhe?: { id: number; title: string; competenciaids: number[] }[];
    /** Competências herdadas dos contextos ocupacionais. */
    competencias: string[];
    /** Ementas que usam o conteúdo (desdobramento ementa a ementa). */
    ementaids?: number[];
    /** Competências herdadas dos contextos do conteúdo (ids). */
    competenciaids?: number[];
}

/** Unidade didática dentro do currículo do curso, com o detalhe pedagógico. */
export interface UnidadeDoCurso {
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
export interface AvaliacaoDoCurso {
    id: number;
    name: string;
    title: string;
    sigla: string;
    description: string;
    tipos: string[];
    unidades: string[];
    /** Unidades didáticas da avaliação (ids). */
    unidadeids?: number[];
    /** Ementas vinculadas à avaliação (ids). */
    ementaids?: number[];
    ementas: string[];
    quizzes: string[];
    courseids: number[];
}

/** Detalhe somente leitura do curso acadêmico. */
export interface DetalheCursoRelatorio {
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
    perfil: {
        id: number;
        name: string;
        title: string;
        /** Competências do perfil por competências, na ordem gravada. */
        competencias?: { id: number; title: string; description: string }[];
    } | null;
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
