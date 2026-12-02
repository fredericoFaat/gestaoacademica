/**
 * Tipos do fluxo de programação (rascunho, matriz e modais).
 *
 * Ficam fora do componente para os módulos de matriz/gravação e os modais
 * compartilharem o mesmo contrato sem importar o `.svelte`.
 */

import type { Reprogramacao } from '../../lib/types';

export interface EventoRascunho {
    /** Id do evento gravado (0/ausente = evento que só existe no rascunho). */
    id?: number;
    /** Ids do mesmo evento nas agendas de origem (a união pode repetir o evento). */
    ids?: number[];
    name: string;
    starttime: string;
    endtime: string;
    unidadeids: number[];
    /** Curso acadêmico do plugin: o projeto pedagógico é herdado dele. */
    cursoid: number;
    /** Projeto pedagógico herdado do curso: a turma e as subturmas vêm dele. */
    projetoid: number;
    /** Subturmas da turma herdada que continuam valendo no evento. */
    subturmaids: number[];
    /** Docentes com designação na unidade didática, vinculados ao evento. */
    docenteids: number[];
    /** Nomes dos docentes vinculados, para a lista do dia. */
    docentes?: string[];
    /** Reprogramações das listas de presença no evento (só leitura, não é gravado). */
    reprogramacoes?: Reprogramacao[];
    /**
     * Agendas em que o evento está gravado. O rascunho é a união das agendas
     * selecionadas; o mesmo evento em mais de uma soma os ids aqui, e é o que
     * o modal do evento mostra ("Agenda(s) do evento").
     */
    agendas?: number[];
}

export interface DiaRascunho {
    data: number;
    eventos: EventoRascunho[];
}

/** Sobreposição encontrada no mesmo dia, com o intervalo e as agendas envolvidas. */
export interface SobreposicaoEvento {
    data: number;
    inicio: string;
    fim: string;
    nome: string;
    agendas: string;
}

/** Evento da matriz: o que a célula desenha (unidades, docentes e subturmas). */
export interface EventoMatriz {
    id: number;
    name: string;
    starttime: string;
    endtime: string;
    unidades: string[];
    docentes: string[];
    subturmas: string[];
    projetonome: string;
    /** Unidades do evento, cada uma com a sua cor (chave da paleta; vazio = sem cor). */
    unidadesinfo: { id: number; nome: string; cor: string }[];
    /** Posição do encontro na unidade didática da agenda (0 = sem numeração). */
    ordem: number;
    /** Total de encontros daquela unidade didática na agenda. */
    total: number;
    /** Reprogramações registradas por listas de presença no evento. */
    reprogramacoes?: Reprogramacao[];
    /**
     * O evento no cronograma de aprendizagem: `''` quando está (ou o evento não tem
     * unidade), `'unidade'` quando a unidade didática não tem plano nenhum e
     * `'evento'` quando o plano da unidade não cita o evento. O card da matriz
     * avisa e oferece o atalho **Montar plano** no caso `'unidade'`.
     */
    planomotivo?: '' | 'evento' | 'unidade';
}

/** Coluna da matriz: um tempo cadastrado na modalidade de horário. */
export interface SlotMatriz {
    id: number;
    name: string;
    starttime: string;
    endtime: string;
}

/** Linha da matriz: uma agenda cuja programação usa a modalidade. */
export interface LinhaMatriz {
    agendaid: number;
    agendanome: string;
    /** Curso acadêmico da agenda (filtro da lista de agendas). */
    cursoid: number;
    cursonome: string;
    /** Eventos do dia com horário fora dos tempos da modalidade (avulsos). */
    avulsos: EventoMatriz[];
    celulas: { slot: number; eventos: EventoMatriz[] }[];
}

/** Um dia da matriz da semana (`GradeSemana`), já com tempos e linhas. */
export interface DiaGrade {
    /** `aaaa-mm-dd`. */
    data: string;
    slots: SlotMatriz[];
    linhas: LinhaMatriz[];
}

/** Resposta de `programacao_matriz`: a leitura do dia pela modalidade. */
export interface MatrizProgramacao {
    data: string;
    dataformatada: string;
    modalidadeid: number;
    modalidadenome: string;
    slots: SlotMatriz[];
    linhas: LinhaMatriz[];
}
