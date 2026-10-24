/** Etapas do fluxo de competências e perfis. */
export type EntidadeCompetencia = 'tipo' | 'competencia' | 'perfil';

/** Etapas do fluxo de funções e contextos. */
export type EntidadeFuncao = 'funcao' | 'contexto';

/** Etapas do fluxo de unidades curriculares. */
export type EntidadeUnidade = 'tipo_uc' | 'unidade' | 'ementa' | 'elemento';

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

/** Tipo de competência (TCMP + 4 dígitos). */
export interface TipoCompetencia {
    id: number;
    entidade: 'tipo';
    name: string;
    code: string;
    description: string;
    timecreated: number;
    timemodified: number;
}

/** Competência (COMP + 4 dígitos), ligada a um único tipo. */
export interface Competencia {
    id: number;
    entidade: 'competencia';
    name: string;
    code: string;
    description: string;
    tipoid: number;
    tiponome: string;
    timecreated: number;
    timemodified: number;
}

/** Perfil (PEFL + 4 dígitos), com as competências escolhidas no multiselect. */
export interface Perfil {
    id: number;
    entidade: 'perfil';
    name: string;
    code: string;
    description: string;
    competenciaids: number[];
    competencias: string[];
    timecreated: number;
    timemodified: number;
}

/** Função operacional (FOOP + 4 dígitos), com as especialidades escolhidas. */
export interface FuncaoOperacional {
    id: number;
    entidade: 'funcao';
    name: string;
    code: string;
    description: string;
    especialidadeids: number[];
    especialidades: string[];
    timecreated: number;
    timemodified: number;
}

/** Contexto de emprego (CXEP + 4 dígitos), com as funções escolhidas. */
export interface ContextoEmprego {
    id: number;
    entidade: 'contexto';
    name: string;
    code: string;
    description: string;
    funcaoids: number[];
    funcoes: string[];
    timecreated: number;
    timemodified: number;
}

/** Registro de qualquer uma das etapas de competências e perfis. */
export type RegistroCompetencia = TipoCompetencia | Competencia | Perfil;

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
    /** Ids dos elementos curriculares que usam esta ementa. */
    elementosids: number[];
    /** Elementos curriculares que usam esta ementa, na mesma ordem dos ids. */
    elementos: string[];
    timecreated: number;
    timemodified: number;
}

/** Elemento curricular (ELCR + 4 dígitos), com ementas e competências. */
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
    timecreated: number;
    timemodified: number;
}

/** Registro de qualquer uma das etapas de funções e contextos. */
export type RegistroFuncao = FuncaoOperacional | ContextoEmprego;

/** Registro de qualquer uma das etapas de unidades curriculares. */
export type RegistroUnidade = TipoUnidadeCurricular | UnidadeCurricular | Ementa | ElementoCurricular;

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

/** Etapas do fluxo do projeto pedagógico. */
export type EntidadeProjeto = 'projeto' | 'projeto_vinculo';

/** Projeto pedagógico de curso (PPCS + 4 dígitos), com currículos, perfis de egresso e cursos acadêmicos. */
export interface ProjetoPedagogico {
    id: number;
    entidade: 'projeto';
    name: string;
    code: string;
    description: string;
    curriculoids: number[];
    curriculos: string[];
    perfilids: number[];
    perfis: string[];
    /** Cursos acadêmicos (CRSO) que apontam para este projeto. */
    cursos: string[];
    timecreated: number;
    timemodified: number;
}

/** Registro de qualquer etapa do fluxo do projeto pedagógico. */
export type RegistroProjeto = ProjetoPedagogico;

/** Etapas do fluxo do curso acadêmico. */
export type EntidadeCursoAcademico = 'curso_tipo' | 'curso' | 'curso_vinculo';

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

/** Curso acadêmico (CRSO + 4 dígitos), com projeto pedagógico, turma e especialidade. */
export interface CursoAcademico {
    id: number;
    entidade: 'curso';
    name: string;
    code: string;
    description: string;
    tipoid: number;
    tiponome: string;
    projetoids: number[];
    projetos: string[];
    turmaids: number[];
    turmas: string[];
    especialidadeids: number[];
    especialidades: string[];
    timecreated: number;
    timemodified: number;
}

/** Registro de qualquer etapa do fluxo do curso acadêmico. */
export type RegistroCursoAcademico = TipoCursoAcademico | CursoAcademico;

/** Opção (id, nome e código) dos multiselects de vínculo. */
export interface OpcaoVinculo {
    id: number;
    name: string;
    code: string;
}

/** Registro de qualquer etapa da Gestão pedagógica, para edição e detalhe. */
export type RegistroPedagogico =
    | RegistroCompetencia
    | RegistroFuncao
    | RegistroUnidade
    | RegistroCurriculo
    | RegistroProjeto
    | RegistroCursoAcademico;
