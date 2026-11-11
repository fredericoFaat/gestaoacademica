/**
 * Booleano "Arquivado" dos cadastros (padrão: não).
 *
 * Os serviços que formatam o registro devolvem `true`/`false`, mas os que
 * devolvem o registro cru do banco mandam `"0"`/`"1"` — e `"0"` é verdadeiro em
 * JavaScript. Toda tela lê o campo por aqui, nunca por `registro.arquivado ?`.
 */
export function estaArquivado(valor: unknown): boolean {
    return valor === true || valor === 1 || valor === '1' || valor === 'true';
}

/** Texto da coluna e do detalhe: "Sim" ou "Não". */
export function textoArquivado(valor: unknown): string {
    return estaArquivado(valor) ? 'Sim' : 'Não';
}
