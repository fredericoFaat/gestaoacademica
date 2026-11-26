/**
 * Contrato de `dashboard_resumo` (AGENTS.md §14).
 *
 * A API devolve tudo em uma resposta só: a tela não faz uma chamada por
 * gráfico. As chaves abaixo espelham `servicos\dashboard::resumo()`.
 */

/** Modalidades do plugin, na ordem do gráfico de volume. */
export type Modalidade = 'enquete' | 'informe' | 'publicacao' | 'lista_presenca' | 'diario' | 'rotina';

export interface Kpis {
    enquetesAtivas: number;
    taxaMediaEnquete: number;
    informesAndamento: number;
    publicacoes: number;
    listas: number;
    diarios: number;
    rotinas: number;
    programacoes: number;
    cursosVinculados: number;
    cursosTotal: number;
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
    /** Ausências por motivo (legenda), da maior para a menor. */
    porMotivo?: { id: number; rotulo: string; quantidade: number }[];
    /** Presenças retificadas no Relatório por discente (marcação efetiva já contada). */
    retificadas?: number;
    /** Registros com observação do discente. */
    comObservacao?: number;
}

/** Etapa com maior concentração de fluxos abertos. */
export interface Gargalo {
    modalidade: Modalidade;
    ordem: number;
    tipo: string;
    quantidade: number;
    idadeMediaDias: number;
    maisAntigoDias: number;
}

/** Cruzamento agregado entre eventos programados e diários. */
export interface IntegracaoProgramacaoDiario {
    eventostotais: number;
    eventosvinculados: number;
    eventossemvinculo: number;
    diariosvinculados: number;
    percentualvinculado: number;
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

/** Um cadastro contado no painel: rótulo da tela e total atual. */
export interface CadastroItem {
    chave: string;
    rotulo: string;
    total: number;
}

/** Grupo de cadastros da Gestão (estrutura, competências, currículo...). */
export interface CadastroGrupo {
    chave: string;
    rotulo: string;
    total: number;
    itens: CadastroItem[];
}

export interface CadastrosResumo {
    total: number;
    grupos: CadastroGrupo[];
}

/** Áreas do relatório que o perfil pode ler (chaves `rel_*`). */
export type AreaDashboard = 'enquetes' | 'informes' | 'avisos' | 'listas' | 'diarios' | 'rotinas' | 'programacoes' | 'cursos';

/** Situação acadêmica por status (Relatório discente). */
export interface SituacaoStatus {
    concluido: number;
    em_andamento: number;
    nao_concluido: number;
}

/**
 * Indicadores acadêmicos agregados (só contagens e médias). Cada bloco é
 * `null` quando o perfil não tem a chave de leitura correspondente.
 */
export interface Academico {
    notas: {
        total: number;
        notasUnidade: number;
        discentes: number;
        unidades: number;
        media: number | null;
        mediaUnidade: number | null;
    } | null;
    situacao: Record<'curso' | 'unidade' | 'ementa' | 'conteudo', SituacaoStatus> | null;
    conteudo: {
        livros: number;
        capitulos: number;
        capitulosRelacionados: number;
        selecoes: number;
        relacoes: number;
    } | null;
    cognitivo: {
        questoesClassificadas: number;
        itensCalibrados: number;
        ultimaCalibracao: number;
        pessoasMedidas: number;
        medidas: number;
        pareceres: number;
    } | null;
}

export interface ResumoDashboard {
    areasDisponiveis: Record<AreaDashboard, boolean>;
    academico: Academico | null;
    periodo: Periodo;
    kpis: Kpis;
    cadastros: CadastrosResumo;
    volumeModalidade: VolumeModalidade;
    /** Totais criados no intervalo exato solicitado (inclui meses históricos). */
    volumePeriodo?: Record<string, number>;
    taxaEnqueteSerie: TaxaMes[];
    fluxosPorEtapa: FluxoEtapa[];
    fluxosPendentes: FluxoPendente[];
    gargalos: Gargalo[];
    pendenciasCriticas: number;
    pendenciasAtencao: number;
    cargaCursos: CargaCurso[];
    eventosDiaSemana: EventosDia[];
    presenca: Presenca;
    alertas: Alerta[];
    alertasFrequenciaTotal: number | null;
    /** Dos alertas de frequência, quantos estão abaixo da regra (o resto está próximo). */
    alertasFrequenciaAbaixo: number | null;
    integracaoProgramacaoDiario: IntegracaoProgramacaoDiario | null;
}
