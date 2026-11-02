/**
 * Download de arquivos gerados no servidor (CSV, iCal...).
 *
 * O mesmo bloco de Blob + link + revoke estava copiado em quatro componentes, e
 * dois deles nem anexavam o link ao documento — o Firefox ignora o clique de um
 * <a> fora da árvore. A implementação única fica aqui (AGENTS.md §6).
 *
 * @package    local_gestaoacademica
 */

/** Tipo MIME das exportações em CSV (o BOM vem do conteúdo). */
export const TIPO_CSV = 'text/csv;charset=utf-8';

/** Tipo MIME da exportação da programação. */
export const TIPO_ICAL = 'text/calendar;charset=utf-8';

/**
 * Baixa `conteudo` como o arquivo `nome`.
 *
 * O link é anexado ao documento, clicado e removido, e só então a URL do blob
 * é revogada: revogar antes do clique cancela o download em alguns navegadores.
 */
export function baixarArquivo(nome: string, conteudo: string, tipo: string): void {
    const url = URL.createObjectURL(new Blob([conteudo], { type: tipo }));
    const link = document.createElement('a');
    link.href = url;
    link.download = nome;
    document.body.appendChild(link);
    link.click();
    link.remove();
    URL.revokeObjectURL(url);
}
