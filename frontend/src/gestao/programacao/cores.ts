/**
 * Cor das unidades didáticas nos cards da matriz agenda × evento.
 *
 * A paleta é do tema (`--gs-cor-*`) e pode mudar sem tocar na tela: a cor é
 * lida do CSS computado e a fonte escolhe o token claro ou o escuro, em vez de
 * um hex fixo no componente (§6). Compartilhado pela matriz da Programação e
 * pela matriz de seleção da lista de presença, para as duas não divergirem.
 */

// O cache evita reler o tema a cada card desenhado.
const coresFonte = new Map<string, string>();

/** Token de fonte com contraste sobre a cor da unidade (`chave` da paleta). */
export function corDaFonte(chave: string): string {
    if (chave === '') return 'inherit';
    const emcache = coresFonte.get(chave);
    if (emcache) return emcache;
    const bruto = getComputedStyle(document.documentElement)
        .getPropertyValue(`--gs-cor-${chave}`).trim().replace('#', '');
    const hex = bruto.length === 3
        ? bruto.split('').map((digito) => digito + digito).join('')
        : bruto;
    const numero = Number.parseInt(hex, 16);
    const luminancia = Number.isNaN(numero)
        ? 0
        : (0.299 * ((numero >> 16) & 255)
            + 0.587 * ((numero >> 8) & 255)
            + 0.114 * (numero & 255)) / 255;
    const cor = luminancia > 0.55 ? 'var(--sys-texto)' : 'var(--color-primary-content)';
    coresFonte.set(chave, cor);
    return cor;
}

/** Estilo inline (variáveis do tema) do fundo da unidade; vazio = sem cor. */
export function estiloCor(chave: string): string | undefined {
    return chave !== ''
        ? `--gs-cor-unidade: var(--gs-cor-${chave}); --gs-cor-fonte: ${corDaFonte(chave)}`
        : undefined;
}
