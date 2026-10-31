/**
 * Contrato de `dashboard_resumo` (AGENTS.md §14).
 *
 * A API devolve tudo em uma resposta só: a tela não faz uma chamada por
 * gráfico. As chaves abaixo espelham `servicos\dashboard::resumo()`.
 */

/** Modalidades do plugin, na ordem do gráfico de volume. */
export type Modalidade = 'enquete' | 'informe' | 'publicacao' | 'lista_presenca' | 'diario';

export interface Kpis {
    enquetesAtivas: number;
    taxaMediaEnquete: number;
    informesAndamento: number;
    publicacoes: number;
    listas: number;
    diarios: number;
    programacoes: number;
    cursosVinculados: number;
    fluxosPendentes: number;
    pareceresPeriodo: number;
    taxaPresenca: number;
}

export interface Periodo {
    dias: number;
    inicio: number;
    fim: number;
}

/** Um mês das séries temporais, com o início em segundos. */
export interface MesVolume {
    mes: number;
    totais: Record<Modalidade, number>;
}

export interface VolumeModalidade {
    modalidades: Modalidade[];
    meses: MesVolume[];
}

export interface TaxaMes {
    mes: number;
    enviados: number;
    respondidos: number;
}

/** Fluxos abertos por etapa do fluxo. */
export interface FluxoEtapa {
    ordem: number;
    tipo: string;
    total: number;
}

/** Registro aberto no fluxo, já ordenado pelo tempo parado na etapa. */
export interface FluxoPendente {
    id: number;
    nome: string;
    codigo: string;
    modalidade: Modalidade;
    etapaordem: number;
    etapatipo: string;
    responsavel: string;
    etapaemt: number;
    tempo: number;
}

export interface CargaCurso {
    nome: string;
    carga: number;
    unidades: number;
}

export interface EventosDia {
    dia: number;
    total: number;
}

export interface Presenca {
    presentes: number;
    ausentes: number;
    comMotivo: number;
    total: number;
}

/** Alerta estruturado: o texto é montado na tela, a partir de `chave`. */
export interface Alerta {
    nivel: 'alto' | 'medio' | 'baixo';
    chave: 'enquete_taxa' | 'fluxo_parado' | 'lista_ausencias' | 'curso_vinculo' | 'programacao_vazia';
    valor: number;
    referencia?: string;
    taxa?: number;
    dias?: number;
    percentual?: number;
}

/** Último diário listado no cartão do Dashboard. */
export interface DiarioResumo {
    id: number;
    nome: string;
    arquivado: boolean;
    estudantes: number;
    eventos: number;
    timecreated: number;
    etapaatual: { ordem: number; tipo: string; usuario: string } | null;
}

/** Cartão "Diários de instrução" do Dashboard. */
export interface CardDiarios {
    total: number;
    emAndamento: number;
    arquivados: number;
    estudantes: number;
    itens: DiarioResumo[];
}

export interface ResumoDashboard {
    periodo: Periodo;
    kpis: Kpis;
    diarios: CardDiarios;
    volumeModalidade: VolumeModalidade;
    taxaEnqueteSerie: TaxaMes[];
    fluxosPorEtapa: FluxoEtapa[];
    fluxosPendentes: FluxoPendente[];
    cargaCursos: CargaCurso[];
    eventosDiaSemana: EventosDia[];
    presenca: Presenca;
    alertas: Alerta[];
}
