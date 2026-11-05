/**
 * Tipos do bloco **Questionários** do Diagnóstico discente.
 *
 * O antigo Relatório de questionários virou um bloco da seção Diagnóstico
 * discente (AGENTS.md §16): os tipos ficam à parte do componente para o
 * diagnóstico e o conteúdo compartilharem o mesmo contrato de
 * `questionarios::resultados()`.
 */

/** Questão de uma tentativa, com o acerto. */
export interface QuestaoQuestionario {
    id: number;
    nome: string;
    percentual: number;
    nota: number;
    maximo: number;
}

/** Tentativa finalizada de um questionário. */
export interface TentativaQuestionario {
    id: number;
    numero: number;
    nota: number | null;
    inicio: number;
    fim: number;
    questoes: QuestaoQuestionario[];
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

/** Payload de `questionarios_relatorio`. */
export interface RelatorioQuestionarios {
    usuario: { id: number; nome: string; username: string };
    cursos: CursoQuestionario[];
}
