/**
 * Filtro por coluna das tabelas de cadastrados.
 *
 * A comparação ignora maiúsculas e acentos e procura o trecho em qualquer
 * posição do texto da célula. Fica em `lib/` porque o filtro é o mesmo em todas
 * as listas — duplicar a normalização em cada componente já divergiu antes.
 */

/** Texto comparável: sem acentos e sem caixa. */
export function normalizarFiltro(valor: string): string {
    return valor.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
}

/** O filtro vazio aceita tudo; o preenchido procura o trecho na coluna. */
export function casaFiltro(valor: string, filtro: string): boolean {
    const alvo = filtro.trim();
    return alvo === '' || normalizarFiltro(valor).includes(normalizarFiltro(alvo));
}
