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

/** Timestamp do início do dia no fuso do navegador. */
export function chave(data: Date): number {
    return Math.floor(new Date(data.getFullYear(), data.getMonth(), data.getDate()).getTime() / 1000);
}

/**
 * Chave do dia a partir da data do calendário (`aaaa-mm-dd`).
 *
 * O backend guarda o dia como timestamp no fuso do site; a grade trabalha com
 * a meia-noite local. Quando os fusos diferem, comparar o timestamp bruto
 * esconde o dia (00:00 em Europe/London não é 00:00 em America/Sao_Paulo), por
 * isso a data é convertida para a meia-noite local antes de virar chave.
 */
export function chaveDoDia(data: string): number {
    const [ano, mes, dia] = data.split('-').map(Number);
    if (!ano || !mes || !dia) {
        return 0;
    }
    return chave(new Date(ano, mes - 1, dia));
}

/** Data local no formato `aaaa-mm-dd` (o recorte de mês que o backend espera). */
export function isoDoDia(data: Date): string {
    const mes = String(data.getMonth() + 1).padStart(2, '0');
    const dia = String(data.getDate()).padStart(2, '0');
    return `${data.getFullYear()}-${mes}-${dia}`;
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

/** Nomes completos dos dias, de segunda a domingo (a semana da matriz). */
export const DIAS_SEMANA_COMPLETOS = [
    'Segunda-feira', 'Terça-feira', 'Quarta-feira', 'Quinta-feira', 'Sexta-feira', 'Sábado', 'Domingo',
];

/**
 * Datas (`aaaa-mm-dd`) da semana de segunda a domingo que contém o dia.
 * Conta em datas de calendário locais, sem passar por timestamp do site.
 */
export function semanaDoDia(iso: string): string[] {
    const [ano, mes, dia] = iso.split('-').map(Number);
    if (!ano || !mes || !dia) return [];
    const base = new Date(ano, mes - 1, dia);
    // getDay(): 0 = domingo; a semana da matriz começa na segunda.
    const segunda = new Date(ano, mes - 1, dia - ((base.getDay() + 6) % 7));
    return Array.from({ length: 7 }, (_, indice) =>
        isoDoDia(new Date(segunda.getFullYear(), segunda.getMonth(), segunda.getDate() + indice)));
}

/** O mesmo dia `dias` dias depois (negativo = antes), em `aaaa-mm-dd`. */
export function somarDias(iso: string, dias: number): string {
    const [ano, mes, dia] = iso.split('-').map(Number);
    if (!ano || !mes || !dia) return iso;
    return isoDoDia(new Date(ano, mes - 1, dia + dias));
}
