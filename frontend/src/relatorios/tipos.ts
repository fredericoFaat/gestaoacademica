/**
 * Tipos das linhas dos relatórios por modalidade (AGENTS.md §1).
 *
 * Ficam fora do `RelatoriosPainel.svelte` porque os painéis por modalidade são
 * componentes próprios: a lista e o detalhe precisam falar o mesmo formato.
 */

import type { ItemChecklistInforme } from '../gestao/types';

/** Parecer de análise exibido no detalhe do registro. */
export interface Parecer {
    usuario: string;
    parecer: string;
    timemodified: number;
}

/** Etapa do fluxo do registro, no mesmo formato usado pelo Mapa do fluxo. */
export interface EtapaInforme {
    id: number;
    ordem: number;
    tipo: 'analise' | 'arquivamento';
    userid: number;
    usuario: string;
    situacao: 'pendente' | 'concluida';
    timeconcluida: number;
}

/** Linha do relatório de informes: sem respostas, com a etapa atual do fluxo. */
export interface ResumoInforme {
    id: number;
    name: string;
    title: string;
    tipo: string;
    timecreated: number;
    arquivada: boolean;
    /** Data do arquivamento (0 enquanto o fluxo não termina). */
    arquivadaem: number;
    /** Início da etapa atual: quando o registro entrou na etapa que o detém. */
    etapaemt: number;
    /** Última conclusão registrada no fluxo (arquivamento, quando houver). */
    timeconcluido: number;
    etapaatual: EtapaInforme | null;
    etapastotal: number;
    etapasconcluidas: number;
    pareceres?: Parecer[];
    arquivo?: { nome: string; tamanho: number; url: string } | null;
    /** Check-list do informe: itens do snapshot, com o cumprido de cada um. */
    checklist?: ItemChecklistInforme[];
    /** Informações acrescentadas ao informe durante a análise (§11). */
    informacoes?: number;
    /** Etapa atual que é do usuário logado (`analise`/`arquivamento`). */
    minhaetapa?: string;
}

/** Linha do relatório de enquetes: janela, respostas e etapa atual do fluxo. */
export interface ResumoEnquete {
    id: number;
    name: string;
    title: string;
    anonima: boolean;
    tipo: string;
    modalidadeid: number;
    modalidade: string;
    datainicio: number;
    datafim: number;
    /** Data de criação: base dos KPIs e do volume mensal de respostas. */
    timecreated: number;
    /** Data do arquivamento (0 enquanto o fluxo não termina). */
    arquivadaem: number;
    arquivada: boolean;
    /** Fim do fluxo e início da etapa atual, para o tempo na etapa da tabela. */
    timeconcluido: number;
    etapaemt: number;
    etapaatual: EtapaInforme | null;
    etapastotal: number;
    etapasconcluidas: number;
    enviados: number;
    respondidos: number;
    pendentes: number;
    taxa: number;
    /**
     * Etapa atual que é do usuário logado (`analise`/`arquivamento`): a lista do
     * Relatório de enquetes destaca essas linhas. Vazio quando não há tarefa dele.
     */
    minhaetapa?: string;
    pareceres?: Parecer[];
    podeparecer: boolean;
}

/** Linha do relatório de listas de presença: eventos, estudantes e fluxo. */
export interface ResumoLista {
    id: number;
    name: string;
    title: string;
    tipo: string;
    timecreated: number;
    arquivada: boolean;
    /** Fim do fluxo (arquivamento ou última conclusão) e início da etapa atual. */
    arquivadaem: number;
    etapaemt: number;
    timeconcluido: number;
    eventos: number;
    estudantes: number;
    etapaatual: EtapaInforme | null;
    etapastotal: number;
    etapasconcluidas: number;
    /** Etapa atual que é do usuário logado (`analise`/`arquivamento`). */
    minhaetapa?: string;
    pareceres?: Parecer[];
}

/**
 * Linha do relatório de diários de instrução: mesma forma da lista de presença
 * (eventos, estudantes e fluxo), mas os estudantes trazem a observação e os
 * fatos observados em vez da presença P/A.
 */
export type ResumoDiario = ResumoLista;

/** Linha do relatório de avisos: texto renderizado, fluxo e situação. */
export interface ResumoPublicacao {
    id: number;
    name: string;
    title: string;
    tipo: string;
    texto: string;
    timecreated: number;
    arquivada: boolean;
    /** Fim do fluxo (arquivamento ou última conclusão) e início da etapa atual. */
    arquivadaem: number;
    etapaemt: number;
    timeconcluido: number;
    etapaatual: EtapaInforme | null;
    etapastotal: number;
    etapasconcluidas: number;
    pareceres?: Parecer[];
    /** Check-list do snapshot: o aviso reusa a modalidade do informe (§11). */
    checklist?: ItemChecklistInforme[];
}

/** Situação do vínculo do curso na lista: completo, parcial ou sem vínculo. */
export type SituacaoVinculo = 'completo' | 'parcial' | 'sem';

/**
 * Linha do relatório de programação: a entidade final, com agenda, modalidade,
 * dias e eventos.
 */
export interface ResumoProgramacao {
    id: number;
    agendaid: number;
    agendanome: string;
    agendacode: string;
    modalidadeid: number;
    modalidadenome: string;
    modalidadecode: string;
    timecreated: number;
    timemodified: number;
    totaldias: number;
    totaleventos: number;
    totalunidades: number;
    /** Nomes distintos das unidades didáticas usadas nos eventos. */
    unidades: string[];
    primeirodia: number;
    ultimodia: number;
    /** Dias programados com a quantidade de eventos, para os gráficos. */
    dias: { data: number; eventos: number }[];
}

/** Linha do relatório de cursos: o curso com o vínculo mais recente resolvido. */
export interface ResumoCurso {
    id: number;
    name: string;
    title: string;
    tipoid: number;
    tiponome: string;
    timecreated: number;
    timemodified: number;
    vinculoid: number;
    /** Quantos vínculos o curso tem; a lista usa o mais recente. */
    totalvinculos: number;
    projetoid: number;
    projetonome: string;
    curriculoid: number;
    curriculonome: string;
    curriculodatainicio: number;
    perfilid: number;
    perfilnome: string;
    turmaids: number[];
    turmas: string[];
    especialidadeids: number[];
    especialidades: string[];
    totalunidades: number;
    cargahorariatotal: number;
    situacaovinculo: SituacaoVinculo;
}
