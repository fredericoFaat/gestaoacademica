/**
 * O que é novo no formulário desde a última visita do usuário (§11).
 *
 * O servidor devolve, junto com o modal (Análise e Verificar), o que o usuário
 * já tinha visto antes desta leitura (`vistoanterior`): a última informação
 * acrescentada lida (`ultimoreenvioid`) e quando ele viu o formulário (`vistoem`).
 * Campos e itens de check-list trazem `alteradoem` (quando mudaram) e as
 * informações acrescentadas, o `reenvioid`. Sem `vistoanterior` nada é marcado.
 */
export type VistoAnterior = { vistoem: number; ultimoreenvioid: number } | null | undefined;

/** Campo ou item alterado (ou informação acrescentada) depois da última visita. */
export function ehNovo(
    item: { alteradoem?: number; reenvioid?: number },
    visto: VistoAnterior,
): boolean {
    if (!visto) {
        return false;
    }
    if ((item.reenvioid ?? 0) > 0) {
        return (item.reenvioid ?? 0) > visto.ultimoreenvioid;
    }
    return (item.alteradoem ?? 0) > visto.vistoem;
}
