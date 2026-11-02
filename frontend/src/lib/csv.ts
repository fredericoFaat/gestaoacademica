/**
 * Exportação CSV compatível com o Excel pt-BR: BOM UTF-8, separador ';' e
 * células neutralizadas contra injeção de fórmula (mesmo critério da leitura
 * em `ListaCadastrados`).
 */

import { baixarArquivo, TIPO_CSV } from './arquivo';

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
    // O BOM faz o Excel pt-BR abrir os acentos corretamente.
    baixarArquivo(nome, '\ufeff' + conteudo, TIPO_CSV);
}
