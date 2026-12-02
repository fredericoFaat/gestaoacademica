/**
 * Cores dos gráficos em ECharts (AGENTS.md §6).
 *
 * O canvas do ECharts não entende `var(--token)` nem `color-mix()`: os
 * componentes montavam a paleta com essas expressões, que só funcionam em CSS.
 * Aqui os tokens do tema são lidos uma vez e as misturas são resolvidas em
 * valores RGB concretos — as telas continuam sem hex solto.
 */

export interface TemaGrafico {
    brand: string;
    brandDarker: string;
    acento: string;
    texto: string;
    muted: string;
    superficie: string;
    borda: string;
    grade: string;
    /** Paleta das fatias/barras, na mesma ordem que os componentes usavam. */
    paleta: string[];
}

type RGB = [number, number, number];

let cache: TemaGrafico | null = null;

/** Valor do token do tema, com o padrão quando ele não estiver definido. */
function token(nome: string, padrao: string): string {
    const valor = getComputedStyle(document.documentElement).getPropertyValue(nome).trim();
    return valor || padrao;
}

function rgbDe(cor: string): RGB | null {
    const valor = cor.trim().toLowerCase();
    if (valor === 'white') {
        return [255, 255, 255];
    }
    if (valor === 'black') {
        return [0, 0, 0];
    }
    if (valor === 'transparent') {
        return [0, 0, 0];
    }
    const curto = /^#([0-9a-f]{3})$/.exec(valor);
    if (curto) {
        const digitos = curto[1];
        return [
            parseInt(digitos[0] + digitos[0], 16),
            parseInt(digitos[1] + digitos[1], 16),
            parseInt(digitos[2] + digitos[2], 16),
        ];
    }
    const longo = /^#([0-9a-f]{6})$/.exec(valor);
    if (longo) {
        const hex = longo[1];
        return [
            parseInt(hex.slice(0, 2), 16),
            parseInt(hex.slice(2, 4), 16),
            parseInt(hex.slice(4, 6), 16),
        ];
    }
    const funcional = /^rgba?\(([^)]+)\)$/.exec(valor);
    if (funcional) {
        const partes = funcional[1].split(',').map((parte) => Number.parseFloat(parte.trim()));
        if (partes.length >= 3) {
            return [partes[0], partes[1], partes[2]];
        }
    }
    return null;
}

function hexDe(rgb: RGB): string {
    return `#${rgb
        .map((canal) => Math.round(Math.min(255, Math.max(0, canal))).toString(16).padStart(2, '0'))
        .join('')}`;
}

/** Mistura `cor` com `com`; `peso` é a proporção da primeira (0 a 1). */
export function misturar(cor: string, com: string, peso: number): string {
    const a = rgbDe(cor);
    const b = rgbDe(com);
    if (!a || !b) {
        return cor;
    }
    const p = Math.min(1, Math.max(0, peso));
    return hexDe([
        a[0] + (b[0] - a[0]) * p,
        a[1] + (b[1] - a[1]) * p,
        a[2] + (b[2] - a[2]) * p,
    ]);
}

/** A mesma cor com transparência (rodapé de área, grades). */
export function comAlfa(cor: string, alfa: number): string {
    const rgb = rgbDe(cor);
    if (!rgb) {
        return cor;
    }
    return `rgba(${rgb[0]}, ${rgb[1]}, ${rgb[2]}, ${alfa})`;
}

/** Divide os argumentos de uma função CSS respeitando os parênteses internos. */
function argumentos(valor: string): string[] {
    const partes: string[] = [];
    let profundidade = 0;
    let atual = '';
    for (const caractere of valor) {
        if (caractere === '(') {
            profundidade++;
        } else if (caractere === ')') {
            profundidade--;
        }
        if (caractere === ',' && profundidade === 0) {
            partes.push(atual);
            atual = '';
            continue;
        }
        atual += caractere;
    }
    partes.push(atual);
    return partes;
}

/** Resolve `var(--token)`, `color-mix(...)` e nomes de cor em um valor concreto. */
function resolver(valor: string): string {
    const alvo = valor.trim();
    const variavel = /^var\((--[\w-]+)\)$/.exec(alvo);
    if (variavel) {
        return token(variavel[1], alvo);
    }
    if (alvo.startsWith('color-mix(')) {
        const interno = alvo.slice('color-mix('.length, -1);
        const partes = argumentos(interno);
        const primeira = (partes[1] ?? '').trim();
        const segunda = (partes[2] ?? '').trim();
        const separada = /^(.*?)\s+(\d+(?:\.\d+)?)%$/.exec(primeira);
        const base = separada ? separada[1] : primeira;
        const peso = separada ? Number.parseFloat(separada[2]) / 100 : 0.5;
        const outra = /^(.*?)\s+(\d+(?:\.\d+)?)%$/.exec(segunda)?.[1] ?? segunda;
        return misturar(resolver(base), resolver(outra), peso);
    }
    if (alvo === 'transparent') {
        return 'rgba(0, 0, 0, 0)';
    }
    return alvo;
}

/** Cor de uma fatia/barra: aceita token, `color-mix` e hex já pronto. */
export function resolverCor(valor: string | null | undefined, padrao: string): string {
    return resolver(valor ?? padrao);
}

/** Tokens do kit em valores de canvas (memoizado por página). */
export function tema(): TemaGrafico {
    if (cache) {
        return cache;
    }
    const brand = token('--sys-brand', '#003a79');
    const brandDarker = token('--sys-brand-darker', '#002d5e');
    const acento = token('--sys-acento', '#83a9e6');
    const texto = token('--sys-texto', '#22343a');
    const muted = token('--sys-muted', '#647487');
    const superficie = token('--sys-superficie', '#ffffff');
    const borda = token('--color-base-300', '#bfd0e1');
    const grade = comAlfa(texto, 0.14);
    const branco = superficie;
    cache = {
        brand,
        brandDarker,
        acento,
        texto,
        muted,
        superficie,
        borda,
        grade,
        paleta: [
            brand,
            acento,
            misturar(brand, branco, 0.62),
            misturar(acento, brand, 0.62),
            misturar(brand, branco, 0.32),
            misturar(acento, branco, 0.32),
        ],
    };
    return cache;
}

/** Paleta das séries de linha: os tons de estado do tema depois do azul. */
export function paletaSeries(): string[] {
    const sucesso = token('--color-success', '#599c7b');
    const aviso = token('--color-warning', '#a8834c');
    const erro = token('--color-error', '#d6554b');
    const info = token('--color-info', '#80a4e8');
    const t = tema();
    return [
        t.brand,
        sucesso,
        aviso,
        erro,
        info,
        misturar(t.brand, t.acento, 0.55),
        misturar(sucesso, t.brand, 0.6),
        misturar(aviso, t.brand, 0.65),
    ];
}

/**
 * Paleta dos gráficos de fatia/barra: os dois tons do kit e as misturas que
 * separam as séries sem sair do tema (mesma ordem em todos os relatórios).
 */
export const PALETA_GRAFICO = [
    'var(--sys-brand)',
    'var(--sys-acento)',
    'color-mix(in oklab, var(--sys-brand) 62%, white)',
    'color-mix(in oklab, var(--sys-acento) 62%, var(--sys-brand))',
    'color-mix(in oklab, var(--sys-brand) 32%, white)',
    'color-mix(in oklab, var(--sys-acento) 32%, white)',
];
