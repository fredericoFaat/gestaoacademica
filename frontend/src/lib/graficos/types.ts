/** Tipos compartilhados dos gráficos padronizados (sem biblioteca externa). */

export interface Fatia {
    /** Identificador estável para clique e key. */
    id?: string | number;
    rotulo: string;
    total: number;
    cor?: string;
    /** Dados extras para o painel de detalhe. */
    detalhe?: Record<string, string | number | null>;
}

export interface Barra {
    id?: string | number;
    rotulo: string;
    valor: number;
    /** Valor máximo de referência (default: max da série). */
    max?: number;
    cor?: string;
    detalhe?: Record<string, string | number | null>;
}

export interface PontoRadar {
    eixo: string;
    valor: number;
    /** Máximo do eixo (default 100). */
    max?: number;
    detalhe?: Record<string, string | number | null>;
}

export interface SerieRadar {
    id?: string | number;
    rotulo: string;
    cor?: string;
    pontos: PontoRadar[];
    detalhe?: Record<string, string | number | null>;
}
