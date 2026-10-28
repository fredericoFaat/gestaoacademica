import type { EntidadeCsv } from '../gestao/types';

/** Etapas do fluxo de unidades curriculares. */
export type EntidadeUnidade = 'tipo_uc' | 'unidade' | 'ementa' | 'tipo_conteudo' | 'elemento';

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
    | 'curriculo'
    | 'vinculo'
    | 'prerequisito'
    | 'avaliacao_tipo'
    | 'avaliacao';

/** Tipo de unidade curricular (TUCR + 4 dígitos). */
export interface TipoUnidadeCurricular {
    id: number;
    entidade: 'tipo_uc';
    name: string;
    code: string;
    description: string;
    timecreated: number;
    timemodified: number;
}

/** Unidade curricular (UCLR + 4 dígitos), ligada a um único tipo. */
export interface UnidadeCurricular {
    id: number;
    entidade: 'unidade';
    name: string;
    code: string;
    description: string;
    tipoid: number;
    tiponome: string;
    timecreated: number;
    timemodified: number;
}

/** Ementa (EMTA + 4 dígitos), com as unidades curriculares escolhidas. */
export interface Ementa {
    id: number;
    entidade: 'ementa';
    name: string;
    code: string;
    description: string;
    unidadecurricularids: number[];
    unidades: string[];
    /** Ids dos conteúdos de aprendizagem que usam esta ementa. */
    elementosids: number[];
    /** Conteúdos de aprendizagem que usam esta ementa, na mesma ordem dos ids. */
    elementos: string[];
    timecreated: number;
    timemodified: number;
}

/** Tipo de conteúdo de aprendizagem (TCAP + 4 dígitos), que classifica o conteúdo. */
export interface TipoConteudoAprendizagem {
    id: number;
    entidade: 'tipo_conteudo';
    name: string;
    code: string;
    description: string;
    timecreated: number;
    timemodified: number;
}

/**
 * Conteúdo de aprendizagem (ELCR + 4 dígitos), com ementas, competências e
 * tipos de conteúdo.
 */
export interface ElementoCurricular {
    id: number;
    entidade: 'elemento';
    name: string;
    code: string;
    description: string;
    ementaids: number[];
    ementas: string[];
    competenciaids: number[];
    competencias: string[];
    tipoconteudoids: number[];
    tiposconteudo: string[];
    /** Te: conteúdo teórico (ao menos Te ou Pr precisa estar marcado). */
    teoria: boolean;
    /** Pr: conteúdo prático. */
    pratica: boolean;
    timecreated: number;
    timemodified: number;
}

/** Registro de qualquer uma das etapas de unidades curriculares. */
export type RegistroUnidade =
    | TipoUnidadeCurricular
    | UnidadeCurricular
    | Ementa
    | TipoConteudoAprendizagem
    | ElementoCurricular;

/** Tipo de módulo do currículo (TMOD + 4 dígitos). */
export interface TipoModuloCurriculo {
    id: number;
    entidade: 'modulo';
    name: string;
    code: string;
    description: string;
    timecreated: number;
    timemodified: number;
}

/** Tipo de período do currículo (TPER + 4 dígitos). */
export interface TipoPeriodoCurriculo {
    id: number;
    entidade: 'periodo';
    name: string;
    code: string;
    description: string;
    timecreated: number;
    timemodified: number;
}

/** Currículo (CCLO + 4 dígitos), com a data de início. */
export interface Curriculo {
    id: number;
    entidade: 'curriculo';
    name: string;
    code: string;
    description: string;
    datainicio: number;
    timecreated: number;
    timemodified: number;
}

/** Vínculo entre currículo e unidade curricular, com carga horária, módulo, período, cursos e pré-requisitos. */
export interface VinculoCurriculo {
    id: number;
    entidade: 'vinculo';
    curriculoid: number;
    curriculonome: string;
    unidadecurricularid: number;
    unidadecurricularnome: string;
    cargahoraria: number;
    modulotipoid: number;
    modulonome: string;
    periodotipoid: number;
    periodonome: string;
    courseids: number[];
    cursos: string[];
    prerequisitoids: number[];
    prerequisitos: string[];
    timecreated: number;
    timemodified: number;
}

/** Tipo de avaliação do currículo (TAVA + 4 dígitos). */
export interface TipoAvaliacaoCurriculo {
    id: number;
    entidade: 'avaliacao_tipo';
    name: string;
    code: string;
    description: string;
    timecreated: number;
    timemodified: number;
}

/** Avaliação (AAPR + 4 dígitos), com unidades, tipos e quizzes do Moodle. */
export interface AvaliacaoCurriculo {
    id: number;
    entidade: 'avaliacao';
    name: string;
    code: string;
    description: string;
    unidadecurricularids: number[];
    unidades: string[];
    avaliacaotipoids: number[];
    tipos: string[];
    quizids: number[];
    quizzes: string[];
    timecreated: number;
    timemodified: number;
}

/** Registro de qualquer etapa do fluxo do currículo. */
export type RegistroCurriculo =
    | TipoModuloCurriculo
    | TipoPeriodoCurriculo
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

/** Curso do Moodle oferecido no vínculo da unidade curricular. */
export interface CursoMoodle {
    id: number;
    name: string;
    code: string;
}

/** Etapa do fluxo do projeto pedagógico (etapa do fluxo de cursos). */
export type EntidadeProjeto = 'projeto';

/** Projeto pedagógico de curso (PPCS + 4 dígitos): só o cadastro. */
export interface ProjetoPedagogico {
    id: number;
    entidade: 'projeto';
    name: string;
    code: string;
    description: string;
    timecreated: number;
    timemodified: number;
}

/** Registro de qualquer etapa do fluxo do projeto pedagógico. */
export type RegistroProjeto = ProjetoPedagogico;

/** Etapas do fluxo de cursos e projetos pedagógicos. */
export type EntidadeCursoAcademico = 'curso_tipo' | 'curso' | 'projeto' | 'curso_vinculo';

/** Tipo de curso acadêmico (TCSO + 4 dígitos). */
export interface TipoCursoAcademico {
    id: number;
    entidade: 'curso_tipo';
    name: string;
    code: string;
    description: string;
    timecreated: number;
    timemodified: number;
}

/** Curso acadêmico (CRSO + 4 dígitos), com o tipo escolhido. */
export interface CursoAcademico {
    id: number;
    entidade: 'curso';
    name: string;
    code: string;
    description: string;
    tipoid: number;
    tiponome: string;
    timecreated: number;
    timemodified: number;
}

/**
 * Vínculo do curso acadêmico: um curso, um projeto pedagógico, um currículo e
 * um perfil de egresso, com turmas e especialidades em multiseleção.
 */
export interface VinculoCurso {
    id: number;
    entidade: 'curso_vinculo';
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
    code: string;
}

/** Registro de qualquer etapa da Gestão curricular, para edição e detalhe. */
export type RegistroPedagogico =
    | RegistroUnidade
    | RegistroCurriculo
    | RegistroProjeto
    | RegistroCursoAcademico;

/**
 * Importação do documento da unidade curricular (tela Arquivo).
 *
 * O documento traz só códigos: `tipocodigo`/`tipoid` identificam o tipo de
 * unidade, e cada conteúdo aponta para o tipo de conteúdo e para as
 * competências (opcionais). `existente` marca o que já está cadastrado e será
 * reaproveitado na gravação.
 */
export interface ConteudoArquivo {
    texto: string;
    tipocodigo: string;
    tipoid: number;
    tiponome: string;
    competenciascodigos: string[];
    competenciaids: number[];
    competencias: string[];
    /** Te: conteúdo teórico, lido da coluna Te/Pr do documento. */
    teoria: boolean;
    /** Pr: conteúdo prático. */
    pratica: boolean;
    existente: boolean;
}

/** Ementa lida do documento, com os conteúdos de aprendizagem dela. */
export interface EmentaArquivo {
    nome: string;
    id: number;
    code: string;
    existente: boolean;
    conteudos: ConteudoArquivo[];
}

/** Unidade curricular lida do documento. */
export interface PlanoArquivo {
    tipocodigo: string;
    tipoid: number;
    tiponome: string;
    unidade: string;
    unidadeid: number;
    unidadecode: string;
    unidadeexistente: boolean;
    ementas: EmentaArquivo[];
}

/** Pendência da análise: `erro` bloqueia a importação; `aviso` só informa. */
export interface PendenciaArquivo {
    tipo: 'erro' | 'aviso';
    mensagem: string;
}

/** Resposta da análise do documento (ajax/arquivo.php). */
export interface AnaliseArquivo {
    arquivo: string;
    draftitemid: number;
    planos: PlanoArquivo[];
    pendencias: PendenciaArquivo[];
    bloqueado: boolean;
}

/** Resultado da importação (unidade_arquivo_importar). */
export interface ResultadoArquivo {
    unidades: { id: number; name: string; code: string; novo: boolean }[];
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
    curriculo: 'curriculo',
    vinculo: 'curriculo_vinculo',
    prerequisito: 'curriculo_prerequisito',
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
