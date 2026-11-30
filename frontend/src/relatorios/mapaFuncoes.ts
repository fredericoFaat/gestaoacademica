/**
 * Mapa das funções cognitivas (Perfil cognitivo, fase 1): a habilidade do
 * discente em cada função na régua da TRI — `perfil_cognitivo::mapa()`.
 */

/** Faixa da escala 0–100 (hipotética, não é nível oficial de Feuerstein). */
export type FaixaMapa = 'inicial' | 'desenvolvimento' | 'consolidado' | 'avancado';

/** Posição da função em relação à habilidade do próprio discente sem ela. */
export type ClasseRelativa = 'forte' | 'desenvolver' | 'media';

/** θ convertido para 0–100: chance de acerto num item de dificuldade média. */
export interface EscalaMapa {
    medida: number;
    inferior: number;
    superior: number;
}

export interface PontoEvolucao extends EscalaMapa {
    /** Segunda-feira da semana (timestamp). */
    data: number;
    respostas: number;
}

export interface FuncaoMapa {
    id: number;
    nome: string;
    sigla: string;
    /** Função arquivada que ainda tem respostas (questões não reclassificadas). */
    arquivado: boolean;
    respostas: number;
    /** Respostas suficientes para faixa e comparação. */
    suficiente: boolean;
    theta: number | null;
    ep: number | null;
    escala: EscalaMapa | null;
    faixa: { valor: FaixaMapa; inferior: FaixaMapa; superior: FaixaMapa; firme: boolean } | null;
    relativo: {
        referencia: EscalaMapa | null;
        /** Medida da função − medida sem a função, em pontos da escala. */
        diferenca: number;
        z: number;
        classe: ClasseRelativa;
    } | null;
    /** Acerto bruto (%), só para referência. */
    bruto: number | null;
    evolucao: PontoEvolucao[];
}

export interface MapaFuncoes {
    faixas: Record<FaixaMapa, number>;
    minrespostas: number;
    zcritico: number;
    comparadas: number;
    geral: EscalaMapa | null;
    funcoes: FuncaoMapa[];
}

export const ROTULOS_FAIXA: Record<FaixaMapa, string> = {
    inicial: 'Inicial',
    desenvolvimento: 'Em desenvolvimento',
    consolidado: 'Consolidado',
    avancado: 'Avançado',
};

export const TONS_FAIXA: Record<FaixaMapa, 'erro' | 'aviso' | 'info' | 'sucesso'> = {
    inicial: 'erro',
    desenvolvimento: 'aviso',
    consolidado: 'info',
    avancado: 'sucesso',
};

export const ROTULOS_RELATIVO: Record<ClasseRelativa, string> = {
    forte: 'Mais desenvolvida',
    desenvolver: 'A desenvolver',
    media: 'Na média do discente',
};

export const TONS_RELATIVO: Record<ClasseRelativa, 'sucesso' | 'aviso' | 'neutro'> = {
    forte: 'sucesso',
    desenvolver: 'aviso',
    media: 'neutro',
};

/** Função de uma configuração, com a medida dela no mapa (null sem medida suficiente). */
export interface FuncaoCompatibilidade {
    funcaoid: number;
    title: string;
    sigla: string;
    peso: number;
    /** Parte do peso no total da configuração (%). */
    parte: number;
    medida: number | null;
    faixa: FaixaMapa | null;
    respostas: number;
}

/** Compatibilidade do discente com uma configuração cognitiva (fase 3). */
export interface ConfiguracaoCompatibilidade {
    id: number;
    title: string;
    sigla: string;
    description: string;
    /** Parte do peso com medida (0–1). */
    cobertura: number;
    funcoesmedidas: number;
    valida: boolean;
    motivo: '' | 'sem-medida' | 'cobertura';
    medida: number | null;
    inferior: number | null;
    superior: number | null;
    ep: number | null;
    /** Pontuação − habilidade geral, em pontos da escala. */
    relativa: number | null;
    /**
     * Formato (critério principal): correlação entre as medidas do discente e os
     * pesos da configuração, com o intervalo de 95% dos sorteios.
     */
    formato: {
        r: number | null;
        inferior: number | null;
        superior: number | null;
        valido: boolean;
        motivo: string;
    };
    predominante: boolean;
    funcoes: FuncaoCompatibilidade[];
}

export interface Compatibilidade {
    geral: EscalaMapa | null;
    z: number;
    coberturamin: number;
    minrespostas: number;
    /** Proporção de sorteios em que o primeiro precisa superar o segundo. */
    confianca: number;
    sorteios: number;
    /** Funções com medida usadas no formato. */
    caracteristicas: number;
    predominante: {
        tipo: 'unica' | 'combinada' | 'nenhuma';
        ids: number[];
        /** Proporção dos sorteios em que o primeiro supera o segundo. */
        probabilidade: number | null;
        motivo: '' | 'sem-configuracao-valida' | 'um-perfil' | 'sem-formato';
    };
    configuracoes: ConfiguracaoCompatibilidade[];
}

/** Motivo que torna a função prioridade (ou ponto de apoio) na orientação pedagógica. */
export type MotivoOrientacao = 'abaixo-do-discente' | 'faixa-inicial' | 'prolongada' | 'momentanea'
    | 'acima-do-discente' | 'faixa-alta';

export interface FuncaoOrientacao {
    funcaoid: number;
    nome: string;
    sigla: string;
    medida: number;
    faixa: FaixaMapa | null;
    motivos: MotivoOrientacao[];
}

export interface PrioridadeOrientacao extends FuncaoOrientacao {
    /** Metodologias indicadas no cadastro da função cognitiva. */
    metodologias: { id: number; title: string }[];
    /** Metodologias com efeito positivo significativo para este discente (diários). */
    favoraveis: { rotulo: string; efeito: number | null }[];
    /** Condições da aula com efeito negativo significativo (a rever). */
    desfavoraveis: { rotulo: string; tipo: string; efeito: number | null }[];
}

/** Orientação pedagógica (fase 4): funções a priorizar e pontos de apoio. */
export interface Orientacao {
    prioridades: PrioridadeOrientacao[];
    apoios: FuncaoOrientacao[];
    /** Prioridades sem metodologia indicada no cadastro. */
    semindicacao: number;
}

export const ROTULOS_MOTIVO: Record<MotivoOrientacao, string> = {
    'abaixo-do-discente': 'abaixo da habilidade do próprio discente',
    'faixa-inicial': 'faixa inicial (o intervalo inteiro)',
    prolongada: 'dificuldade prolongada (traço)',
    momentanea: 'dificuldade momentânea (estado)',
    'acima-do-discente': 'acima da habilidade do próprio discente',
    'faixa-alta': 'consolidada ou avançada (o intervalo inteiro)',
};

/** Nota consolidada de um item avaliado por formulários do tipo Enquete. */
export interface ItemAvaliadoFormulario {
    id: number;
    title: string;
    sigla: string;
    arquivado: boolean;
    /** Nota 0–100 (média ponderada dos instrumentos). */
    valor: number;
    inferior: number;
    superior: number;
    ep: number;
    respostas: number;
    suficiente: boolean;
    /** origem: autoavaliação (uto) ou avaliação por pares (pares, formulário com avaliados). */
    instrumentos: { id: number; title: string; origem?: 'auto' | 'pares'; peso: number; media: number; respostas: number }[];
}

/** Avaliações por formulário do discente (autoavaliação), por tipo de item. */
export interface AvaliacoesFormulario {
    caracteristicas: ItemAvaliadoFormulario[];
    funcoes: ItemAvaliadoFormulario[];
    legendas: ItemAvaliadoFormulario[];
    /** Formulários respondidos com ao menos uma pergunta relacionada. */
    formularios: number;
    minrespostas: number;
}
