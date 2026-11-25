/** Tipos compartilhados dos gráficos padronizados (Apache ECharts). */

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

export interface PontoLinha {
    /** Timestamp (segundos) do dia do resultado. */
    data: number;
    /** Percentual de 0 a 100. */
    valor: number;
    /** Linha extra do tooltip (ex.: número de questões). */
    nota?: string;
}

export interface SerieLinha {
    id?: string | number;
    rotulo: string;
    cor?: string;
    /** Linha tracejada: usada pela faixa de erro-padrão ao lado da série principal. */
    tracejada?: boolean;
    /** Só os marcadores, sem a linha (pontos em destaque, como os episódios). */
    somentePontos?: boolean;
    pontos: PontoLinha[];
}

/** Subconjunto do parâmetro de clique do ECharts usado pelos adaptadores. */
export interface CliqueGrafico {
    componentType?: string;
    seriesName?: string;
    name?: string;
    dataIndex?: number;
    value?: unknown;
}
