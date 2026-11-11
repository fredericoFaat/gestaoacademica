/**
 * Cálculos puros da matriz agenda × evento e dos resumos do dia/rascunho.
 *
 * Nada aqui toca em estado ou na API: as funções recebem as linhas/dias e
 * devolvem as contagens, o que permite reutilizar a mesma regra no título da
 * matriz, no modal do dia e na confirmação de gravação.
 */

import type { EventoRascunho, LinhaMatriz } from './tipos';

export interface ResumoEventos {
    eventos: number;
    avulsos: number;
    unidades: number;
}

interface Tempo {
    starttime: string;
    endtime: string;
}

interface DiaResumivel {
    eventos: Pick<EventoRascunho, 'unidadeids' | 'starttime' | 'endtime'>[];
}

/** Eventos da linha: os das células (tempos da modalidade) e os avulsos. */
function eventosDaLinha(linha: LinhaMatriz) {
    return [...linha.celulas.flatMap((celula) => celula.eventos), ...linha.avulsos];
}

/**
 * Soma as linhas da matriz numa passagem só: eventos do dia (inclusive
 * avulsos), eventos fora dos tempos da modalidade e unidades didáticas
 * distintas entre todas as linhas.
 */
export function resumoDasLinhas(linhas: LinhaMatriz[]): ResumoEventos {
    let eventos = 0;
    let avulsos = 0;
    const unidades = new Set<number>();
    for (const linha of linhas) {
        const doDia = eventosDaLinha(linha);
        eventos += doDia.length;
        avulsos += linha.avulsos.length;
        for (const evento of doDia) {
            for (const unidade of evento.unidadesinfo) {
                unidades.add(unidade.id);
            }
        }
    }
    return { eventos, avulsos, unidades: unidades.size };
}

/** Contagens de uma linha da matriz (mesma regra da soma das linhas). */
export function resumoDaLinha(linha: LinhaMatriz): ResumoEventos {
    return resumoDasLinhas([linha]);
}

/**
 * Texto único do resumo (`N evento(s) · N unidade(s) · N fora da modalidade`):
 * linha da matriz, título da matriz e cabeçalho do modal do dia usam o mesmo.
 */
export function textoResumo(resumo: ResumoEventos): string {
    const partes = [`${resumo.eventos} evento(s)`, `${resumo.unidades} unidade(s)`];
    if (resumo.avulsos > 0) {
        partes.push(`${resumo.avulsos} fora da modalidade`);
    }
    return partes.join(' · ');
}

/** Resumo do cabeçalho da linha da matriz. */
export function textoResumoLinha(linha: LinhaMatriz): string {
    return textoResumo(resumoDaLinha(linha));
}

/**
 * Resumo de um conjunto de dias do rascunho.
 *
 * O evento é “avulso” quando a modalidade tem tempos e nenhum casa com o
 * horário dele — a mesma regra da coluna “Fora da modalidade”.
 */
export function resumoDosDias(dias: DiaResumivel[], tempos: Tempo[]): ResumoEventos {
    const unidades = new Set<number>();
    let eventos = 0;
    let avulsos = 0;
    for (const dia of dias) {
        for (const evento of dia.eventos) {
            eventos++;
            for (const unidadeid of evento.unidadeids) {
                unidades.add(unidadeid);
            }
            const casou = tempos.some((tempo) => tempo.starttime === evento.starttime
                && tempo.endtime === evento.endtime);
            if (tempos.length > 0 && !casou) {
                avulsos++;
            }
        }
    }
    return { eventos, avulsos, unidades: unidades.size };
}

