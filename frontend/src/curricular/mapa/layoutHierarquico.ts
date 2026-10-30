import { ESPACO_COLUNA, ESPACO_LINHA, MARGEM_MAPA } from './tipos';

export interface Posicao {
    x: number;
    y: number;
}

/**
 * Layout hierárquico do mapa: cada entidade ocupa a coluna do seu nível e os
 * nós do mesmo nível são empilhados na ordem do nome. Os níveis vêm da modalidade
 * do mapa (unidade didática ou currículo), porque as colunas mudam.
 *
 * @param nos nós com chave, entidade e nome
 * @param niveis coluna de cada entidade
 * @returns posição de cada nó, por chave
 */
export function layoutHierarquico(
    nos: { chave: string; entidade: string; nome: string }[],
    niveis: Record<string, number>,
): Map<string, Posicao> {
    const colunas = new Map<number, { chave: string; nome: string }[]>();
    for (const no of nos) {
        const nivel = niveis[no.entidade] ?? 0;
        const lista = colunas.get(nivel) ?? [];
        lista.push({ chave: no.chave, nome: no.nome });
        colunas.set(nivel, lista);
    }

    const posicoes = new Map<string, Posicao>();
    for (const [nivel, lista] of colunas) {
        lista.sort((a, b) => a.nome.localeCompare(b.nome, 'pt-BR'));
        lista.forEach((no, indice) => posicoes.set(no.chave, {
            x: MARGEM_MAPA + nivel * ESPACO_COLUNA,
            y: MARGEM_MAPA + indice * ESPACO_LINHA,
        }));
    }
    return posicoes;
}
