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

/**
 * Coloca o elemento logo **antes** do cabeçalho da página (`header.sys-page-heading`,
 * impresso pelo PHP antes do painel do app), enquanto ele estiver montado.
 *
 * O cabeçalho fica fora do bundle (§5), então a única forma de um card do app
 * aparecer acima dele é mover o nó. Sem cabeçalho na página, o elemento fica onde
 * foi montado.
 */
export function antesDoCabecalho(elemento: HTMLElement): { destroy: () => void } {
    const cabecalho = document.querySelector('header.sys-page-heading');
    cabecalho?.before(elemento);
    return {
        destroy(): void {
            if (cabecalho) {
                elemento.remove();
            }
        },
    };
}

/**
 * Coloca o elemento logo **antes** do menu de seções (`nav.gs-home-menu`, o
 * Caixas / Gestão / Relatórios impresso pelo PHP antes do painel do app),
 * enquanto ele estiver montado.
 *
 * Como o cabeçalho, o menu fica fora do bundle (§4/§5): para um card do app
 * aparecer acima dele é preciso mover o nó. Sem o menu na página, o elemento
 * fica onde foi montado.
 */
export function antesDoMenu(elemento: HTMLElement): { destroy: () => void } {
    const menu = document.querySelector('nav.gs-home-menu');
    menu?.before(elemento);
    return {
        destroy(): void {
            if (menu) {
                elemento.remove();
            }
        },
    };
}
