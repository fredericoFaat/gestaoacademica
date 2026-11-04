/**
 * Perguntas da modalidade de enquete.
 *
 * O tipo `rotulo` é texto de apoio do questionário: aparece para o
 * respondente, não é respondido e não entrou no relatório (o backend já o
 * ignora em `relatorios`). As telas que mostram a quantidade de perguntas
 * usam `contarPerguntas()` para não contar o rótulo como pergunta.
 */
export type PerguntaContavel = { tipo: string };

/** Um rótulo é texto de apoio: não é uma pergunta respondível. */
export function ehRotulo(pergunta: PerguntaContavel): boolean {
    return pergunta.tipo === 'rotulo';
}

/** Quantidade de perguntas respondíveis da modalidade (sem os rótulos). */
export function contarPerguntas(perguntas: PerguntaContavel[] | null | undefined): number {
    return (perguntas ?? []).filter((pergunta) => !ehRotulo(pergunta)).length;
}

/**
 * Número de cada item na ordem do questionário, na mesma ordem do array. O
 * rótulo fica com 0 e a numeração das perguntas segue sem buraco, para o
 * respondente ler 1, 2, 3 mesmo com textos de apoio no meio.
 */
export function numerosDasPerguntas(perguntas: PerguntaContavel[] | null | undefined): number[] {
    let numero = 0;
    return (perguntas ?? []).map((pergunta) => (ehRotulo(pergunta) ? 0 : (numero += 1)));
}
