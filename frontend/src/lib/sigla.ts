/**
 * Sigla dos cadastros (AGENTS.md §6).
 *
 * A sigla é opcional em todos os cadastros que a pedem e o limite vem do
 * servidor (`comum::sigla()`, `erro_sigla`). Helper único para as telas não
 * divergirem no limite nem na mensagem — antes cada formulário tinha o bloco
 * próprio (Legendas, Metodologia) ou a checagem solta (Competências, Contexto).
 */

/** Limite de caracteres da sigla, o mesmo de `comum::sigla()` no backend. */
export const MAX_SIGLA = 8;

/** Mensagem de validação, no padrão de erro das telas. */
export const ERRO_SIGLA = `A sigla deve ter no máximo ${MAX_SIGLA} caracteres.`;

/** Valida o valor digitado: devolve null quando cabe (vazio é válido) e a mensagem quando estoura o limite. */
export function validarSigla(valor: string): string | null {
    return valor.trim().length > MAX_SIGLA ? ERRO_SIGLA : null;
}
