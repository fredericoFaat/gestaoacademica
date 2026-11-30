/**
 * Modalidades de uma modalidade de fluxo (AGENTS.md §11).
 *
 * O cadastro do tipo marca em quais fluxos ele pode ser escolhido; o dropdown de
 * cada fluxo (formulário, aviso, lista de presença e diários) recebe só
 * os tipos da sua modalidade. A lista é a mesma do backend (`enquetes::MODALIDADES`).
 */
export interface ModalidadeFluxo {
    /** Código gravado no JSON `modalidades`. */
    valor: string;
    /** Rótulo das caixas de seleção e das listas. */
    rotulo: string;
}

export const MODALIDADES: ModalidadeFluxo[] = [
    { valor: 'informe', rotulo: 'Formulário' },
    { valor: 'publicacao', rotulo: 'Aviso' },
    { valor: 'lista_presenca', rotulo: 'Lista de presença' },
    { valor: 'rotina', rotulo: 'Diário de rotina' },
];

/**
 * Rótulo de uma modalidade do plugin.
 *
 * É a mesma lista dos checkboxes do tipo e das listas de relatório: valor
 * desconhecido volta como veio, para não inventar nome de modalidade.
 */
export function rotuloModalidade(valor: string): string {
    // O Diário de plano de aprendizagem não é modalidade de fluxo, mas aparece nos
    // volumes do Dashboard com a chave `diario`.
    if (valor === 'diario') return 'Diário de plano de aprendizagem';
    return MODALIDADES.find((modalidade) => modalidade.valor === valor)?.rotulo ?? valor;
}

/** Texto das modalidades gravadas no tipo, na ordem da tela. */
export function rotulosModalidades(valores: string[] | undefined): string {
    const lista = (valores ?? [])
        .map((valor) => MODALIDADES.find((modalidade) => modalidade.valor === valor)?.rotulo ?? valor);
    return lista.join(', ');
}
