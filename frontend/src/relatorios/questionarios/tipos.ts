/**
 * Tipos do bloco **Questionários** do Diagnóstico discente.
 *
 * O antigo Relatório de questionários virou um bloco da seção Diagnóstico
 * discente (AGENTS.md §16): os tipos ficam à parte do componente para o
 * diagnóstico e o conteúdo compartilharem o mesmo contrato de
 * `questionarios::resultados()`.
 */

/** Questão de uma tentativa, com o acerto e os conteúdos do Classificador. */
export interface QuestaoQuestionario {
    id: number;
    nome: string;
    percentual: number;
    nota: number;
    maximo: number;
    conteudos: string[];
}

/** Conteúdo curricular e as competências dele ligadas às questões. */
export interface ConteudoQuestionario {
    id: number;
    nome: string;
    percentual: number;
    questoes: number;
    competencias: string[];
}

/** Tentativa finalizada de um questionário. */
export interface TentativaQuestionario {
    id: number;
    numero: number;
    nota: number | null;
    inicio: number;
    fim: number;
    questoes: QuestaoQuestionario[];
    conteudos: ConteudoQuestionario[];
}

/** Questionário com as tentativas do estudante. */
export interface QuizQuestionario {
    id: number;
    nome: string;
    tentativas: TentativaQuestionario[];
}

/** Curso do Moodle com matrícula ativa do estudante. */
export interface CursoQuestionario {
    id: number;
    nome: string;
    quizzes: QuizQuestionario[];
    concluidos: number;
}

/** Ponto da evolução diária do acerto de um conteúdo. */
export interface PontoEvolucaoQuestionario {
    data: number;
    percentual: number;
    questoes: number;
}

/** Série de um conteúdo na evolução diária. */
export interface SerieEvolucaoQuestionario {
    id: number;
    nome: string;
    pontos: PontoEvolucaoQuestionario[];
}

/** Payload de `questionarios_relatorio`. */
export interface RelatorioQuestionarios {
    usuario: { id: number; nome: string; username: string };
    cursos: CursoQuestionario[];
    /** Acerto por conteúdo curricular em todas as tentativas do discente. */
    conteudos: ConteudoQuestionario[];
    /** Evolução diária do acerto por conteúdo, na data dos resultados. */
    evolucao: { dias: number[]; series: SerieEvolucaoQuestionario[] };
}
