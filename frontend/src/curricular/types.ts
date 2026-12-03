import type { Competencia, EntidadeCsv } from '../lib/types';

/** Etapas do fluxo de unidades didáticas. */
export type EntidadeUnidade = 'unidade' | 'ementa' | 'elemento';

/**
 * Etapas do fluxo do currículo.
 *
 * Vínculo e pré-requisito não têm tabela própria de cadastro: o vínculo vive na
 * tabela de vínculos do currículo e o pré-requisito é uma lista JSON no próprio
 * currículo, mas ambos aparecem como etapa do fluxo (AGENTS.md §16).
 */
export type EntidadeCurriculo =
    | 'modulo'
    | 'periodo'
    | 'campo_curricular'
    | 'curriculo'
    | 'vinculo'
    | 'avaliacao_tipo'
    | 'avaliacao';

/** Tipo de unidade didática (Tipo_de_unidade_ + 4 dígitos). */
export interface TipoUnidadeCurricular {
    id: number;
    entidade: 'tipo_uc';
    name: string;
    title: string;
    /** Descrição opcional do cadastro. */
    description?: string;
    timecreated: number;
    timemodified: number;
}

/** Atividade de uma etapa do planejamento do projeto didático. */
export interface ProjetoAtividade {
    /** Título da atividade; o projeto não tem etapas nem local. */
    titulo: string;
}

/** Unidade didática (`Unidade_didática_` + 4 dígitos), ligada a um único tipo. */
export interface UnidadeCurricular {
    /** Registro arquivado (padrão: não); ler por `estaArquivado()`. */
    arquivado?: boolean | string | number;
    id: number;
    entidade: 'unidade';
    name: string;
    title: string;
    tipoid: number;
    tiponome: string;
    /** Sigla opcional da unidade didática (até 8 caracteres). */
    sigla: string;
    /** Cor da unidade na matriz da programação (chave da paleta). */
    cor?: string;
    /**
     * Textos da ficha do projeto didático, por chave de `PROJETO_CAMPOS` do serviço:
     * a caracterização e o campo único `recursos` das atividades.
     */
    projetocampos?: Record<string, string>;
    /** Atividades do projeto didático (só o título). */
    projetoatividades?: ProjetoAtividade[];
    /** Descrição opcional do cadastro. */
    description?: string;
    timecreated: number;
    timemodified: number;
}

/** Ementa (Ementa_ + 4 dígitos), com as unidades didáticas escolhidas. */
export interface Ementa {
    /** Registro arquivado (padrão: não); ler por `estaArquivado()`. */
    arquivado?: boolean | string | number;
    id: number;
    entidade: 'ementa';
    name: string;
    title: string;
    unidadecurricularids: number[];
    unidades: string[];
    /** Ids dos conteúdos curriculares que usam esta ementa. */
    elementosids: number[];
    /** Conteúdos curriculares que usam esta ementa, na mesma ordem dos ids. */
    elementos: string[];
    /** Descrição opcional do cadastro. */
    description?: string;
    timecreated: number;
    timemodified: number;
}

/**
 * Conteúdo curricular (Conteúdo_curricular_ + 4 dígitos), com ementas, competências e
 * tipos de conteúdo.
 */
export interface ElementoCurricular {
    /** Registro arquivado (padrão: não); ler por `estaArquivado()`. */
    arquivado?: boolean | string | number;
    id: number;
    entidade: 'elemento';
    name: string;
    title: string;
    ementaids: number[];
    ementas: string[];
    /** Contextos ocupacionais do conteúdo (a relação gravada). */
    contextoids: number[];
    contextos: string[];
    /** Competências herdadas dos contextos ocupacionais (só leitura). */
    competenciaids: number[];
    competencias: string[];
    tipoconteudoids: number[];
    tiposconteudo: string[];
    /** Te: conteúdo teórico (ao menos Te ou Pr precisa estar marcado). */
    teoria: boolean;
    /** Pr: conteúdo prático. */
    pratica: boolean;
    /** Descrição opcional do cadastro. */
    description?: string;
    timecreated: number;
    timemodified: number;
}

/** Registro de qualquer uma das etapas de unidades didáticas. */
export type RegistroUnidade =
    | TipoUnidadeCurricular
    | UnidadeCurricular
    | Ementa
    | ElementoCurricular;

/** Módulo do currículo (Módulo_ + 4 dígitos). */
export interface TipoModuloCurriculo {
    /** Registro arquivado (padrão: não); ler por `estaArquivado()`. */
    arquivado?: boolean | string | number;
    id: number;
    entidade: 'modulo';
    name: string;
    title: string;
    /** Descrição opcional do cadastro. */
    description?: string;
    timecreated: number;
    timemodified: number;
}

/** Período do currículo (Período_ + 4 dígitos). */
export interface TipoPeriodoCurriculo {
    /** Registro arquivado (padrão: não); ler por `estaArquivado()`. */
    arquivado?: boolean | string | number;
    id: number;
    entidade: 'periodo';
    name: string;
    title: string;
    /** Descrição opcional do cadastro. */
    description?: string;
    timecreated: number;
    timemodified: number;
}

/** Campo curricular (Campo_curricular_ + 4 dígitos), escolhido no vínculo. */
export interface CampoCurricular {
    /** Registro arquivado (padrão: não); ler por `estaArquivado()`. */
    arquivado?: boolean | string | number;
    id: number;
    entidade: 'campo_curricular';
    name: string;
    title: string;
    /** Descrição opcional do cadastro. */
    description?: string;
    timecreated: number;
    timemodified: number;
}

/** Currículo (Currículo_ + 4 dígitos), com a data de início. */
export interface Curriculo {
    /** Registro arquivado (padrão: não); ler por `estaArquivado()`. */
    arquivado?: boolean | string | number;
    id: number;
    entidade: 'curriculo';
    name: string;
    title: string;
    datainicio: number;
    /** Descrição opcional do cadastro. */
    description?: string;
    timecreated: number;
    timemodified: number;
}

/** Vínculo entre currículo e unidade didática, com carga horária, módulo, período, cursos e pré-requisitos. */
/** Avaliação da unidade didática dentro do vínculo do currículo. */
export interface AvaliacaoVinculo {
    id: number;
    title: string;
    sigla: string;
    /** Uma modalidade de avaliação (Modalidade_de_avaliação_). */
    avaliacaotipoid: number;
    /** Ementas da própria unidade didática. */
    ementaids: number[];
    /** Quizzes dos cursos do Moodle escolhidos no vínculo. */
    quizids: number[];
}

export interface VinculoCurriculo {
    id: number;
    entidade: 'vinculo';
    /** Posição da unidade didática no currículo (reposicionada no formulário). */
    sortorder?: number;
    /** Ordem das ementas da unidade e dos conteúdos de cada ementa neste currículo. */
    ordemementas?: OrdemEmenta[];
    curriculoid: number;
    curriculonome: string;
    unidadecurricularid: number;
    unidadecurricularnome: string;
    cargahoraria: number;
    /** Campo curricular escolhido (0 nos vínculos antigos sem backfill). */
    campoid: number;
    /** Título do campo curricular; nos vínculos antigos, o rótulo legado. */
    camponome: string;
    /** Valor legado do campo (profissional, militar ou geral). */
    campo: string;
    modulotipoid: number;
    modulonome: string;
    periodotipoid: number;
    periodonome: string;
    courseids: number[];
    cursos: string[];
    prerequisitoids: number[];
    prerequisitos: string[];
    /** Ocupações da unidade didática neste currículo (opcional): perfis e certificações vêm delas. */
    ocupacaoids?: number[];
    ocupacoes?: string[];
    /** Perfis por competências herdados das ocupações. */
    perfilids?: number[];
    perfis?: string[];
    /** Certificações herdadas das ocupações. */
    certificacaoids?: number[];
    certificacoes?: string[];
    /** Avaliações criadas dentro desta unidade didática vinculada. */
    avaliacoes: AvaliacaoVinculo[];
    timecreated: number;
    timemodified: number;
}

/** Modalidade de avaliação do currículo (Modalidade_de_avaliação_ + 4 dígitos). */
export interface TipoAvaliacaoCurriculo {
    /** Registro arquivado (padrão: não); ler por `estaArquivado()`. */
    arquivado?: boolean | string | number;
    id: number;
    entidade: 'avaliacao_tipo';
    name: string;
    title: string;
    /** Descrição opcional do cadastro. */
    description?: string;
    timecreated: number;
    timemodified: number;
}

/**
 * Avaliação (Avaliação_ + 4 dígitos), com ementas, unidades, tipos e quizzes do
 * Moodle. A nota é por unidade didática e por ementa.
 */
export interface AvaliacaoCurriculo {
    id: number;
    entidade: 'avaliacao';
    /** Vínculo do currículo a que a avaliação pertence (0 = avaliação antiga). */
    vinculoid: number;
    name: string;
    title: string;
    sigla: string;
    ementaids: number[];
    ementas: string[];
    unidadecurricularids: number[];
    unidades: string[];
    avaliacaotipoids: number[];
    tipos: string[];
    quizids: number[];
    quizzes: string[];
    /** Descrição opcional do cadastro. */
    description?: string;
    timecreated: number;
    timemodified: number;
}

/** Registro de qualquer etapa do fluxo do currículo. */
export type RegistroCurriculo =
    | TipoModuloCurriculo
    | TipoPeriodoCurriculo
    | CampoCurricular
    | Curriculo
    | VinculoCurriculo
    | TipoAvaliacaoCurriculo
    | AvaliacaoCurriculo;

/** Quiz do Moodle oferecido na avaliação, com o curso de origem. */
export interface QuizMoodle {
    id: number;
    name: string;
    courseid: number;
    cursonome: string;
}

/** Curso do Moodle oferecido no vínculo da unidade didática. */
export interface CursoMoodle {
    id: number;
    name: string;
    title: string;
}

/** Etapa do fluxo do projeto pedagógico (etapa do fluxo de cursos). */
export type EntidadeProjeto = 'projeto';

/** Regra da nota da unidade didática: modalidade de avaliação e peso. */
export interface RegraNotaProjeto {
    tipoid: number;
    peso: number;
    /** Nome da modalidade resolvido pelo serviço. */
    nome?: string;
}

/** Projeto pedagógico de curso (Projeto_ + 4 dígitos): só o cadastro. */
export interface ProjetoPedagogico {
    /** Registro arquivado (padrão: não); ler por `estaArquivado()`. */
    arquivado?: boolean | string | number;
    id: number;
    entidade: 'projeto';
    name: string;
    title: string;
    sigla: string;
    /** Regra de frequência em instruções: referência em % (0 = sem regra). */
    frequencia: number;
    /** Modalidades e pesos que geram a nota da unidade didática. */
    regranota: RegraNotaProjeto[];
    /** Currículo herdado pelo vínculo do curso. */
    curriculoid: number;
    curriculonome?: string;
    /** Perfil por competências herdado pelo vínculo do curso. */
    perfilid: number;
    perfilnome?: string;
    /** Descrição opcional do cadastro. */
    description?: string;
    timecreated: number;
    timemodified: number;
}

/** Registro de qualquer etapa do fluxo do projeto pedagógico. */
export type RegistroProjeto = ProjetoPedagogico;

/** Etapas do fluxo de cursos e projetos pedagógicos. */
export type EntidadeCursoAcademico = 'curso_tipo' | 'curso' | 'projeto' | 'curso_vinculo';

/** Modalidade de curso (Modalidade_de_curso_ + 4 dígitos). */
export interface TipoCursoAcademico {
    /** Registro arquivado (padrão: não); ler por `estaArquivado()`. */
    arquivado?: boolean | string | number;
    id: number;
    entidade: 'curso_tipo';
    name: string;
    title: string;
    /** Descrição opcional do cadastro. */
    description?: string;
    timecreated: number;
    timemodified: number;
}

/** Curso acadêmico (Curso_ + 4 dígitos), com o tipo escolhido. */
export interface CursoAcademico {
    id: number;
    entidade: 'curso';
    name: string;
    title: string;
    sigla: string;
    tipoid: number;
    tiponome: string;
    /** Início do curso (0 = sem data). */
    datainicio: number;
    /** Término do curso, inclusive até o fim do dia (0 = sem data). */
    datafim: number;
    /** Datas no formato do input type=date (vazio quando não há data). */
    datainicioiso: string;
    datafimiso: string;
    /** Curso arquivado (padrão: não); ler por `estaArquivado()`. */
    arquivado?: boolean | string | number;
    /** Descrição opcional do cadastro. */
    description?: string;
    timecreated: number;
    timemodified: number;
}

/**
 * Vínculo do curso: um curso, um projeto pedagógico, um currículo e
 * um perfil por competências, com turmas e especialidades em multiseleção.
 */
export interface VinculoCurso {
    id: number;
    entidade: 'curso_vinculo';
    /** Título do vínculo (Vínculo_de_curso_ + 4 números). */
    title: string;
    cursoid: number;
    cursonome: string;
    projetoid: number;
    projetonome: string;
    curriculoid: number;
    curriculonome: string;
    perfilid: number;
    perfilnome: string;
    turmaids: number[];
    turmas: string[];
    especialidadeids: number[];
    especialidades: string[];
    timecreated: number;
    timemodified: number;
}

/** Opção de seletor da grade curricular (curso, projeto ou currículo). */
export interface GradeOpcao {
    id: number;
    title: string;
    /** Sigla do curso, quando a opção é um curso acadêmico. */
    sigla?: string;
}

/** Pré-requisito de uma unidade na grade, com a sigla para leitura rápida. */
export interface GradePrerequisito {
    id: number;
    nome: string;
    sigla: string;
}

/** Unidade didática posicionada no período, módulo e campo do currículo. */
export interface GradeUnidade {
    id: number;
    vinculoid: number;
    unidadeid: number;
    nome: string;
    sigla: string;
    carga: number;
    campo: string;
    camponome: string;
    moduloid: number;
    modulonome: string;
    periodoid: number;
    periodonome: string;
    prerequisitos: GradePrerequisito[];
}

/** Campo usado no currículo, na ordem do catálogo do serviço. */
export interface GradeCampo {
    valor: string;
    rotulo: string;
}

/** Resposta de `curso_grade`: curso selecionado, opções herdadas e unidades. */
export interface GradeCurricularResposta {
    cursos: GradeOpcao[];
    curso: GradeOpcao | null;
    projetos: GradeOpcao[];
    projeto: GradeOpcao | null;
    curriculos: GradeOpcao[];
    curriculo: GradeOpcao | null;
    periodos: GradeOpcao[];
    modulos: GradeOpcao[];
    campos: GradeCampo[];
    unidades: GradeUnidade[];
}

/** Registro de qualquer etapa do fluxo de cursos e projetos pedagógicos. */
export type RegistroCursoAcademico =
    | TipoCursoAcademico
    | CursoAcademico
    | ProjetoPedagogico
    | VinculoCurso;

/** Opção (id, nome e código) dos multiselects de vínculo. */
export interface OpcaoVinculo {
    id: number;
    name: string;
    title: string;
    /** Sigla opcional, quando a opção é uma certificação. */
    sigla?: string;
    /** Currículo/perfil herdados, quando a opção é um projeto pedagógico. */
    curriculoid?: number;
    curriculonome?: string;
    perfilid?: number;
    perfilnome?: string;
}

/** Registro de qualquer etapa da Gestão curricular, para edição e detalhe. */
export type RegistroPedagogico =
    | RegistroUnidade
    | RegistroCurriculo
    | RegistroProjeto
    | RegistroCursoAcademico;

/**
 * Importação do documento da unidade didática (tela Arquivo).
 *
 * O documento traz só códigos: `tipocodigo`/`tipoid` identificam o tipo de
 * unidade, e cada conteúdo aponta para o tipo de conteúdo e para as
 * competências (opcionais). `existente` marca o que já está cadastrado e será
 * reaproveitado na gravação.
 */
export interface ConteudoArquivo {
    texto: string;
    tipocodigo: string;
    /** Referência usada na seleção: o código ou o texto quando não há código. */
    tipochave: string;
    /** O tipo do documento foi encontrado (ou relacionado) no cadastro. */
    tiporesolvido: boolean;
    tipoid: number;
    tiponome: string;
    contextoscodigos: string[];
    /** Referências de contexto ocupacional que a análise não encontrou no cadastro. */
    contextosnaoidentificados: string[];
    contextoids: number[];
    contextos: string[];
    /** Te: conteúdo teórico, lido da coluna Te/Pr do documento. */
    teoria: boolean;
    /** Pr: conteúdo prático. */
    pratica: boolean;
    existente: boolean;
}

/** Ementa lida do documento, com os conteúdos curriculares dela. */
export interface EmentaArquivo {
    /** Índice da ementa dentro do plano, usado na seleção da prévia. */
    indice: number;
    nome: string;
    /** Título exatamente como está no documento. */
    nomedocumento: string;
    id: number;
    title: string;
    existente: boolean;
    conteudos: ConteudoArquivo[];
}

/** Unidade didática lida do documento. */
export interface PlanoArquivo {
    /**
     * `projeto` quando o documento traz a ficha do projeto didático
     * (Caracterização, Atividades e Recursos) em vez do plano de unidade com ementas.
     */
    tipo?: 'unidade' | 'projeto';
    /** Índice do plano na análise, usado na seleção da prévia. */
    indice: number;
    tipocodigo: string;
    /** Referência de tipo lida do documento (código ou nome). */
    tiporef: string;
    /** Chave da seleção do tipo de unidade. */
    tipochave: string;
    tiporesolvido: boolean;
    tipoid: number;
    tiponome: string;
    /** O documento não traz o tipo: a unidade nova assume a categoria Disciplina. */
    tipopadrao: boolean;
    unidade: string;
    unidadeid: number;
    unidadecode: string;
    unidadeexistente: boolean;
    ementas: EmentaArquivo[];
    /** Textos da ficha (chaves de `unidades::PROJETO_CAMPOS`, com `recursos`); só no projeto. */
    projetocampos?: Record<string, string>;
    /** Atividades da ficha (só o título); só no projeto. */
    projetoatividades?: ProjetoAtividade[];
    /** Projeto já cadastrado cuja ficha a importação vai substituir. */
    fichaatualizavel?: boolean;
}

/** Pendência da análise: `erro` bloqueia a importação; `aviso` só informa. */
export interface PendenciaArquivo {
    tipo: 'erro' | 'aviso';
    /** Chave da string, para a tela distinguir a referência do erro do documento. */
    codigo?: string;
    mensagem: string;
}

/** Resposta da análise do documento (ajax/arquivo.php). */
export interface AnaliseArquivo {
    arquivo: string;
    draftitemid: number;
    planos: PlanoArquivo[];
    pendencias: PendenciaArquivo[];
    bloqueado: boolean;
    /** Há erro que não se resolve por seleção (Te/Pr, unidade sem nome...). */
    estrutural: boolean;
}

/**
 * Relações escolhidas na prévia para as referências que não foram encontradas.
 *
 * O servidor reparseia o arquivo e revalida cada id; o mapa não é uma
 * autorização para gravar referências inexistentes.
 */
export interface MapeamentosArquivo {
    unidades: Record<number, number>;
    ementas: Record<number, Record<number, number>>;
    tipounidade: Record<string, number>;
    tipoconteudo: Record<string, number>;
    /** Referência do documento → id do contexto ocupacional. */
    contexto: Record<string, number>;
}

/** Cadastros que alimentam as seleções da prévia do Arquivo. */
export interface CatalogoArquivo {
    tipos: TipoUnidadeCurricular[];
    tiposconteudo: { id: number; name: string; title: string }[];
    unidades: UnidadeCurricular[];
    ementas: Ementa[];
    /** Contextos ocupacionais (o conteúdo curricular se relaciona com eles). */
    contextos: { id: number; title: string }[];
}

/** Resultado da importação (unidade_arquivo_importar). */
export interface ResultadoArquivo {
    unidades: { id: number; name: string; title: string; novo: boolean }[];
    ementas: number;
    conteudos: number;
    ignorados: number;
}

/**
 * Entidade de CSV de cada etapa do currículo.
 *
 * O nome da etapa do drawer não é o nome da entidade do arquivo (§16): o Upload
 * em massa e o Exportar CSV usam este mapa, para nenhum dos dois divergir do
 * cabeçalho que o backend espera.
 */
export const CSV_CURRICULO: Record<EntidadeCurriculo, EntidadeCsv> = {
    modulo: 'curriculo_modulo_tipo',
    periodo: 'curriculo_periodo_tipo',
    campo_curricular: 'curriculo_campo',
    curriculo: 'curriculo',
    vinculo: 'curriculo_vinculo',
    avaliacao_tipo: 'curriculo_avaliacao_tipo',
    avaliacao: 'curriculo_avaliacao',
};

/** Entidade de CSV de cada etapa de cursos e projetos pedagógicos. */
export const CSV_CURSOS: Record<EntidadeCursoAcademico, EntidadeCsv> = {
    curso_tipo: 'curso_tipo',
    curso: 'curso',
    projeto: 'projeto',
    curso_vinculo: 'curso_vinculo',
};

/** Ordem de uma ementa no vínculo do currículo e dos conteúdos curriculares dela. */
export interface OrdemEmenta {
    ementaid: number;
    conteudoids: number[];
}
