/**
 * Grade do calendário mensal do plugin (AGENTS.md §6 e §16).
 *
 * A programação e a nova lista de presença mostravam o mesmo mês: os mesmos
 * rótulos, o mesmo cálculo de chave do dia e a mesma montagem de células. A
 * implementação única fica aqui; as telas só dizem o que desenhar em cada dia.
 */

/** Rótulos das colunas, de domingo a sábado. */
export const DIAS_SEMANA = ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'];

/** Célula ocupada do mês: `data` é a chave do dia (segundos) e `dia` o número. */
export interface Celula {
    data: number;
    dia: number;
}

/** Primeiro dia do mês, base do calendário. */
export function inicioDoMes(base: Date): Date {
    return new Date(base.getFullYear(), base.getMonth(), 1);
}

/** Timestamp do início do dia no fuso do usuário, igual ao gravado pelo backend. */
export function chave(data: Date): number {
    return Math.floor(new Date(data.getFullYear(), data.getMonth(), data.getDate()).getTime() / 1000);
}

/** Mês anterior ao de `base`, sempre no dia 1. */
export function mesAnterior(base: Date): Date {
    return new Date(base.getFullYear(), base.getMonth() - 1, 1);
}

/** Mês seguinte ao de `base`, sempre no dia 1. */
export function mesSeguinte(base: Date): Date {
    return new Date(base.getFullYear(), base.getMonth() + 1, 1);
}

/** Células do mês, com espaços vazios antes do dia 1 e depois do último dia. */
export function montarCalendario(base: Date): (Celula | null)[] {
    const ano = base.getFullYear();
    const mes = base.getMonth();
    const vazios = new Date(ano, mes, 1).getDay();
    const total = new Date(ano, mes + 1, 0).getDate();
    const lista: (Celula | null)[] = [];
    for (let i = 0; i < vazios; i++) {
        lista.push(null);
    }
    for (let dia = 1; dia <= total; dia++) {
        lista.push({ data: chave(new Date(ano, mes, dia)), dia });
    }
    while (lista.length % 7 !== 0) {
        lista.push(null);
    }
    return lista;
}
