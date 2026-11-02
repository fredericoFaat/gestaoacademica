/**
 * Texto das buscas e filtros do plugin.
 *
 * A comparação é sempre sem diferenciar maiúsculas e acentos: o usuário digita
 * "calculo" e acha "Cálculo I". O helper é único porque os seletores
 * (`MultiSelect`, `SeletorUnico`) e a paleta do mapa repetiam a mesma
 * expressão, com o risco de uma delas divergir.
 */

/** Normaliza um texto para comparação: minúsculas e sem acentos. */
export function normalizarBusca(texto: string): string {
    return texto
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase();
}
