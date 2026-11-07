import katex from 'katex';

/**
 * Fórmulas em TeX (LaTeX) nas telas do plugin.
 *
 * O enunciado e as alternativas vêm do banco de questões do Moodle já como HTML
 * (`format_text`). As fórmulas continuam no texto entre os delimitadores do
 * TeX — `\(...\)` e `\[...\]` (a convenção do Moodle) e `$$...$$` —, porque o
 * filtro do MathJax só configura a página e não tipografa conteúdo injetado
 * depois pelo painel Svelte.
 *
 * A conversão é feita aqui, no navegador, pelo KaTeX com **saída MathML**
 * (`output: 'mathml'`): o navegador desenha a fórmula com as fontes de
 * matemática dele, então não há CSS nem fontes do KaTeX no bundle.
 *
 * Regras:
 * - só o texto dos nós é tocado; tags, atributos e imagens do HTML ficam como
 *   estão (`script`, `style`, `code`, `pre` e `textarea` são ignorados);
 * - `$` sozinho **não** é delimitador (em português "R$ 10,00" viraria
 *   fórmula); só `$$...$$` conta como bloco;
 * - fórmula inválida é mantida como veio, com os delimitadores visíveis, em vez
 *   de virar um erro do KaTeX na tela;
 * - `trust: false` mantém o TeX como texto (sem `\href`, `\htmlClass` etc.).
 */

/** `\[...\]` e `$$...$$` são bloco; `\(...\)` é em linha. */
const PADRAO = /\\\[([\s\S]+?)\\\]|\\\(([\s\S]+?)\\\)|\$\$([\s\S]+?)\$\$/;

/** Tags cujo conteúdo não é texto de leitura: nada de fórmula dentro delas. */
const IGNORAR = new Set(['SCRIPT', 'STYLE', 'CODE', 'PRE', 'TEXTAREA']);

/** Cache do HTML já convertido: a tela redesenha a cada clique nas funções. */
const CACHE = new Map<string, string>();
const CACHE_MAX = 100;

type Parte =
    | { texto: string }
    | { tex: string; bloco: boolean; original: string };

/**
 * Converte as fórmulas TeX de um trecho de HTML em MathML.
 *
 * @param html HTML já formatado (o mesmo que vai para `{@html}`)
 * @return HTML com as fórmulas renderizadas
 */
export function renderizarTex(html: string): string {
    if (!html || (!html.includes('\\') && !html.includes('$$'))) {
        return html;
    }
    const emCache = CACHE.get(html);
    if (emCache !== undefined) {
        return emCache;
    }
    const saida = substituir(html);
    if (CACHE.size >= CACHE_MAX) {
        CACHE.clear();
    }
    CACHE.set(html, saida);
    return saida;
}

/**
 * Percorre os nós de texto do HTML e troca os delimitadores pela fórmula.
 *
 * @param html
 * @return string
 */
function substituir(html: string): string {
    if (typeof DOMParser === 'undefined') {
        return html;
    }
    const documento = new DOMParser().parseFromString(
        `<body><div data-tex-raiz>${html}</div></body>`,
        'text/html');
    const raiz = documento.querySelector('[data-tex-raiz]');
    if (!raiz) {
        return html;
    }

    // Coleta antes de trocar: mexer na árvore durante o TreeWalker pularia nós.
    const nos: Text[] = [];
    const caminhante = documento.createTreeWalker(raiz, NodeFilter.SHOW_TEXT);
    for (let no = caminhante.nextNode(); no; no = caminhante.nextNode()) {
        const pai = (no.parentElement?.tagName ?? '').toUpperCase();
        if (IGNORAR.has(pai)) {
            continue;
        }
        if (!PADRAO.test(no.nodeValue ?? '')) {
            continue;
        }
        nos.push(no as Text);
    }
    for (const no of nos) {
        desenhar(no, documento);
    }
    return raiz.innerHTML;
}

/**
 * Substitui o nó de texto pelas partes (texto e fórmulas) já renderizadas.
 *
 * @param no nó de texto com pelo menos uma fórmula
 * @param documento documento do parser (dono dos nós novos)
 */
function desenhar(no: Text, documento: Document): void {
    const partes = dividir(no.nodeValue ?? '');
    const fragmento = documento.createDocumentFragment();
    let mudou = false;
    for (const parte of partes) {
        if (!('tex' in parte)) {
            fragmento.append(documento.createTextNode(parte.texto));
            continue;
        }
        const markup = renderizar(parte.tex, parte.bloco);
        if (markup === null) {
            // TeX inválido (ou vazio): fica exatamente como o autor escreveu.
            fragmento.append(documento.createTextNode(parte.original));
            continue;
        }
        const caixa = documento.createElement(parte.bloco ? 'div' : 'span');
        caixa.className = parte.bloco ? 'gs-tex-bloco' : 'gs-tex';
        caixa.innerHTML = markup;
        fragmento.append(caixa);
        mudou = true;
    }
    if (mudou) {
        no.replaceWith(fragmento);
    }
}

/**
 * Divide o texto nos delimitadores do TeX, mantendo o original de cada fórmula.
 *
 * @param texto
 * @return Parte[]
 */
function dividir(texto: string): Parte[] {
    const partes: Parte[] = [];
    let resto = texto;
    while (resto.length > 0) {
        const achado = PADRAO.exec(resto);
        if (!achado || achado.index === undefined) {
            partes.push({ texto: resto });
            break;
        }
        if (achado.index > 0) {
            partes.push({ texto: resto.slice(0, achado.index) });
        }
        const bloco = achado[1] !== undefined || achado[3] !== undefined;
        const tex = (achado[1] ?? achado[2] ?? achado[3] ?? '').trim();
        partes.push({ tex, bloco, original: achado[0] });
        resto = resto.slice(achado.index + achado[0].length);
    }
    return partes;
}

/**
 * Renderiza uma fórmula em MathML.
 *
 * @param tex expressão TeX
 * @param bloco verdadeiro para `\[...\]`/`$$...$$` (fórmula em bloco)
 * @return string|null null quando o TeX não é válido
 */
function renderizar(tex: string, bloco: boolean): string | null {
    if (tex === '') {
        return null;
    }
    try {
        return katex.renderToString(tex, {
            displayMode: bloco,
            output: 'mathml',
            throwOnError: true,
            strict: false,
            trust: false,
        });
    } catch {
        return null;
    }
}
