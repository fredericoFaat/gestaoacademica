/**
 * Modalidades de uma modalidade de fluxo (AGENTS.md §11).
 *
 * O cadastro do tipo marca em quais fluxos ele pode ser escolhido; o dropdown de
 * cada fluxo (enquete, informe, publicação, lista de presença e diário) recebe só
 * os tipos da sua modalidade. A lista é a mesma do backend (`enquetes::MODALIDADES`).
 */
export interface ModalidadeFluxo {
    /** Código gravado no JSON `modalidades`. */
    valor: string;
    /** Rótulo das caixas de seleção e das listas. */
    rotulo: string;
}

export const MODALIDADES: ModalidadeFluxo[] = [
    { valor: 'enquete', rotulo: 'Enquete' },
    { valor: 'informe', rotulo: 'Informe' },
    { valor: 'publicacao', rotulo: 'Publicação' },
    { valor: 'lista_presenca', rotulo: 'Lista de presença' },
    { valor: 'diario', rotulo: 'Diário de instrução' },
];

/** Texto das modalidades gravadas no tipo, na ordem da tela. */
export function rotulosModalidades(valores: string[] | undefined): string {
    const lista = (valores ?? [])
        .map((valor) => MODALIDADES.find((modalidade) => modalidade.valor === valor)?.rotulo ?? valor);
    return lista.join(', ');
}
