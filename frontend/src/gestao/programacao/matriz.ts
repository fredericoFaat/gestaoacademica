/**
 * Cálculos puros da matriz agenda × evento e dos resumos do dia/rascunho.
 *
 * Nada aqui toca em estado ou na API: as funções recebem as linhas/dias e
 * devolvem as contagens, o que permite reutilizar a mesma regra no título da
 * matriz, no modal do dia e na confirmação de gravação.
 */

import type { EventoMatriz, EventoRascunho, LinhaMatriz } from './tipos';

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


/** Subturmas citadas pelos eventos da linha (sem repetir, em ordem alfabética). */
export function subturmasDaLinha(linha: LinhaMatriz): string[] {
    const nomes = new Set<string>();
    for (const evento of eventosDaLinha(linha)) {
        for (const nome of evento.subturmas) {
            if (nome) nomes.add(nome);
        }
    }
    return [...nomes].sort((a, b) => a.localeCompare(b));
}

function semAcento(texto: string): string {
    return texto.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
}

/**
 * Recorta as linhas pelo texto do filtro: ficam os eventos cujo nome, unidade,
 * docente, subturma ou projeto contém o texto (ou a agenda inteira, quando o
 * texto casa com o nome dela). Sem texto, as linhas voltam como estão.
 */
export function filtrarLinhas(linhas: LinhaMatriz[], texto: string): LinhaMatriz[] {
    const termo = semAcento(texto.trim());
    if (termo === '') return linhas;
    const casa = (evento: EventoMatriz) => semAcento([
        evento.name, evento.projetonome, ...evento.unidades, ...evento.docentes, ...evento.subturmas,
        ...evento.unidadesinfo.map((unidade) => unidade.nome),
    ].join(' ')).includes(termo);
    return linhas.map((linha) => {
        if (semAcento(`${linha.agendanome} ${linha.cursonome}`).includes(termo)) return linha;
        return {
            ...linha,
            avulsos: linha.avulsos.filter(casa),
            celulas: linha.celulas.map((celula) => ({ ...celula, eventos: celula.eventos.filter(casa) })),
        };
    });
}

const MESES_CURTOS = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];

/** Período da semana no cabeçalho da matriz: "23 – 29 nov 2026" (ou "30 nov – 6 dez 2026"). */
export function rotuloPeriodo(semana: string[]): string {
    if (semana.length === 0) return '';
    const [a1, m1, d1] = semana[0].split('-').map(Number);
    const [a2, m2, d2] = semana[semana.length - 1].split('-').map(Number);
    const fim = `${d2} ${MESES_CURTOS[m2 - 1]} ${a2}`;
    if (a1 !== a2) return `${d1} ${MESES_CURTOS[m1 - 1]} ${a1} – ${fim}`;
    if (m1 !== m2) return `${d1} ${MESES_CURTOS[m1 - 1]} – ${fim}`;
    return `${d1} – ${fim}`;
}
