/**
 * Move o elemento para o fim do `<body>` enquanto ele estiver montado.
 *
 * Usado pelo documento de impressão que precisa sair **sozinho** no PDF: fora da
 * árvore da página do Moodle, a regra de impressão pode tirar todo o resto com
 * `display: none` (sem ocupar altura nem repetir blocos), em vez de só
 * escondê-lo com `visibility`.
 */
export function portal(elemento: HTMLElement): { destroy: () => void } {
    document.body.appendChild(elemento);
    return {
        destroy(): void {
            elemento.remove();
        },
    };
}
