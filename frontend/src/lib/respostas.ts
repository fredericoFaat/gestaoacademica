/**
 * Rótulo de uma resposta de formulário do tipo Enquete nas telas de leitura
 * (Análise, Arquivo, Verificar e Detalhes) — fonte única, para as quatro telas não
 * divergirem.
 *
 * No formulário com **avaliados** (turma + usuários escolhidos no envio) cada
 * destinatário responde as perguntas sobre cada avaliado: a resposta diz quem
 * respondeu **e sobre quem** (`avaliado`). Sem avaliado, só o respondente.
 */
export interface RespostaComAvaliado {
    usuario: string;
    /** Nome do avaliado; vazio quando o formulário não tem avaliados. */
    avaliado?: string;
}

/**
 * "Fulano · sobre Beltrano" (ou só "Fulano"); anônima esconde o respondente, mas
 * mantém sobre quem é a resposta.
 */
export function rotuloResposta(resposta: RespostaComAvaliado, anonima = false): string {
    const respondente = anonima ? 'Respondente anônimo' : resposta.usuario;
    return resposta.avaliado ? `${respondente} · sobre ${resposta.avaliado}` : respondente;
}
