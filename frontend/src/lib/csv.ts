/**
 * Exportação CSV compatível com o Excel pt-BR: BOM UTF-8, separador ';' e
 * células neutralizadas contra injeção de fórmula (mesmo critério da leitura
 * em `ListaCadastrados`).
 */

/** Escapa uma célula: fórmula vira texto e separadores/quebras ganham aspas. */
function celula(valor: string): string {
    let texto = valor ?? '';
    if (/^[=+\-@\t\r]/.test(texto)) {
        texto = `'${texto}`;
    }
    if (/[";\r\n]/.test(texto)) {
        texto = `"${texto.replaceAll('"', '""')}"`;
    }
    return texto;
}

/** Baixa as linhas como CSV, uma linha por lista de células. */
export function baixarCsv(nome: string, linhas: string[][]): void {
    const conteudo = linhas.map((linha) => linha.map(celula).join(';')).join('\r\n');
    const blob = new Blob(['\ufeff' + conteudo], { type: 'text/csv;charset=utf-8' });
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = nome;
    document.body.appendChild(link);
    link.click();
    link.remove();
    URL.revokeObjectURL(url);
}
