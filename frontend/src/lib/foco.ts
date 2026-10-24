/**
 * Focus trap dos drawers (AGENTS.md §12 e §17).
 *
 * O Tab circula apenas pelos controles das camadas abertas — o drawer e o
 * detalhe da direita, quando houver — sem escapar para a página atrás.
 */

/** Controles que recebem foco dentro do drawer. */
export const SELETOR_FOCAVEIS =
    'a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

/**
 * Prende o Tab nas camadas abertas.
 *
 * @param evento tecla pressionada (só Tab)
 * @param raizes painéis das camadas abertas (as ausentes são ignoradas)
 * @param reserva painel que recebe o foco quando não há controle focável
 */
export function aprisionarFoco(
    evento: KeyboardEvent,
    raizes: (HTMLElement | null | undefined)[],
    reserva: HTMLElement | null | undefined,
): void {
    const paineis = raizes.filter((raiz): raiz is HTMLElement => Boolean(raiz));
    const focaveis = paineis
        .flatMap((raiz) => Array.from(raiz.querySelectorAll<HTMLElement>(SELETOR_FOCAVEIS)))
        .filter((el) => el.getClientRects().length > 0);
    if (focaveis.length === 0) {
        evento.preventDefault();
        reserva?.focus();
        return;
    }
    const primeiro = focaveis[0];
    const ultimo = focaveis[focaveis.length - 1];
    const ativo = document.activeElement as HTMLElement | null;
    const dentro = ativo !== null && focaveis.includes(ativo);
    if (evento.shiftKey) {
        if (!dentro || ativo === primeiro) {
            evento.preventDefault();
            ultimo.focus();
        }
    } else if (!dentro || ativo === ultimo) {
        evento.preventDefault();
        primeiro.focus();
    }
}
