/**
 * Filtro do passo a passo em HTML da metodologia didática (§16).
 *
 * É o espelho da allow-list de `metodologias::sanitizar_passos()` no
 * servidor: a prévia e o detalhe mostram exatamente o que fica gravado. Tags
 * desconhecidas são desembrulhadas (o texto fica) e as perigosas
 * (script, style, iframe, svg...) saem inteiras; de atributo só ficam `href` e
 * `title` do link, e o `href` ainda passa pela checagem de esquema.
 */

/** Tags aceitas no passo a passo: formatação de texto, listas e links. */
const TAGS_PERMITIDAS = new Set([
    'p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'ol', 'ul', 'li',
    'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote', 'pre', 'code', 'a', 'hr', 'span',
]);

/** Tags descartadas com o conteúdo: não há nada delas para manter com segurança. */
const TAGS_DESCARTADAS = new Set([
    'script', 'style', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet',
    'svg', 'math', 'form', 'input', 'button', 'textarea', 'select', 'option', 'link',
    'meta', 'base', 'template', 'audio', 'video', 'source', 'canvas', 'noscript',
]);

/** Atributos aceitos por tag (as demais ficam de fora, inclusive eventos `on*`). */
const ATRIBUTOS_PERMITIDOS: Record<string, string[]> = { a: ['href', 'title'] };

/** Esquemas de link aceitos; `javascript:`, `data:` e `vbscript:` saem. */
const ESQUEMAS_PERMITIDOS = new Set(['http', 'https', 'mailto']);

export type ResultadoHtmlSeguro = {
    /** HTML já filtrado, pronto para {@html}. */
    html: string;
    /** O que saiu, para a tela avisar (ex.: `script`, `a[onclick]`). */
    removidos: string[];
};

/**
 * Diz se o endereço de um link pode ser mantido.
 *
 * Espaços e caracteres de controle são ignorados antes de olhar o esquema:
 * `java\tscript:` é javascript no navegador.
 *
 * @param url endereço do link
 */
function urlSegura(url: string): boolean {
    const limpa = url.replace(/[\x00-\x20]+/g, '');
    if (limpa === '') return false;
    if (limpa.startsWith('#')) return true;
    // Protocolo relativo (`//host`): aponta para fora e não é âncora nem caminho.
    if (limpa.startsWith('//')) return false;
    if (limpa.startsWith('/')) return true;
    const esquema = /^([a-z][a-z0-9+.-]*):/i.exec(limpa);
    if (esquema) return ESQUEMAS_PERMITIDOS.has(esquema[1].toLowerCase());
    // Caminho relativo (pagina.html): aceito.
    return true;
}

/**
 * Limpa um nó e os descendentes, movendo o conteúdo das tags desconhecidas.
 *
 * @param pai nó a percorrer
 * @param removidos conjunto que recebe o que foi removido
 */
function limpar(pai: Node, removidos: Set<string>): void {
    // Cópia da lista: os nós são movidos/removidos durante o laço.
    for (const filho of Array.from(pai.childNodes)) {
        if (filho.nodeType === Node.COMMENT_NODE) {
            pai.removeChild(filho);
            continue;
        }
        if (filho.nodeType !== Node.ELEMENT_NODE) continue;
        const elemento = filho as Element;
        const tag = elemento.tagName.toLowerCase();
        if (TAGS_DESCARTADAS.has(tag)) {
            removidos.add(tag);
            pai.removeChild(elemento);
            continue;
        }
        limpar(elemento, removidos);
        if (!TAGS_PERMITIDAS.has(tag)) {
            // Tag desconhecida: mantém o conteúdo e tira só a marcação.
            while (elemento.firstChild) {
                pai.insertBefore(elemento.firstChild, elemento);
            }
            pai.removeChild(elemento);
            continue;
        }
        const permitidos = ATRIBUTOS_PERMITIDOS[tag] ?? [];
        for (const atributo of Array.from(elemento.attributes)) {
            const nome = atributo.name.toLowerCase();
            const manter = permitidos.includes(nome)
                && (nome !== 'href' || urlSegura(atributo.value));
            if (!manter) {
                removidos.add(`${tag}[${nome}]`);
                elemento.removeAttribute(atributo.name);
            }
        }
    }
}

/**
 * Filtra o passo a passo em HTML pela mesma allow-list do servidor.
 *
 * @param entrada HTML digitado na tela
 */
export function sanitizarHtml(entrada: string): ResultadoHtmlSeguro {
    if (!entrada.trim()) return { html: '', removidos: [] };
    // Documento inerte: o script não executa no parse e não carrega recursos.
    const documento = new DOMParser().parseFromString(
        `<div id="gs-html-seguro">${entrada}</div>`, 'text/html',
    );
    const raiz = documento.getElementById('gs-html-seguro');
    if (!raiz) return { html: '', removidos: [] };
    const removidos = new Set<string>();
    limpar(raiz, removidos);
    return { html: raiz.innerHTML, removidos: [...removidos].sort() };
}
