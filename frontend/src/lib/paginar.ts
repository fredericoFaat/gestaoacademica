/**
 * Paginação das listas de Cadastrados (§6/§16).
 *
 * A regra é uma só em todo o plugin: **5 cadastros por página**, com a barra
 * `Paginacao.svelte`. As listas derivam `paginas` e `visiveis` daqui em vez de
 * repetir o `Math.ceil` e o `slice`, que divergiam entre as telas.
 */

/** Quantidade de cadastros por página nas seções Cadastrados. */
export const POR_PAGINA = 5;

/**
 * Total de páginas de uma lista (mínimo 1, para a barra não sumir na lista vazia).
 *
 * @param itens lista completa
 */
export function totalPaginas(itens: readonly unknown[]): number {
    return Math.max(1, Math.ceil(itens.length / POR_PAGINA));
}

/**
 * Página efetiva: a guardada pode passar do total depois de excluir um registro.
 *
 * @param pagina página guardada no estado
 * @param total total de páginas
 */
export function paginaEfetiva(pagina: number, total: number): number {
    return Math.min(Math.max(1, pagina), total);
}

/**
 * Itens da página pedida, sempre com 5 no máximo.
 *
 * @param itens lista completa
 * @param pagina página guardada no estado
 */
export function paginar<T>(itens: readonly T[], pagina: number): T[] {
    const total = totalPaginas(itens);
    const atual = paginaEfetiva(pagina, total);
    return itens.slice((atual - 1) * POR_PAGINA, atual * POR_PAGINA);
}
