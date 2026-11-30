/**
 * Rótulos das respostas de formulário do tipo Enquete nas telas de leitura
 * (Análise, Arquivo, Verificar e Detalhes) — fonte única, para as quatro telas não
 * divergirem.
 *
 * Os **avaliados** são metadado da pergunta (escolhidos na modalidade de
 * formulário): cada destinatário responde uma vez, e a pergunta diz sobre quem ela
 * é. Por isso o respondente fica no cabeçalho da resposta e os avaliados ficam ao
 * lado do enunciado de cada item.
 */
export interface RespostaComRespondente {
    usuario: string;
}

/** Item respondido; `avaliados` são os nomes dos usuários sobre quem a pergunta é. */
export interface ItemComAvaliados {
    enunciado: string;
    avaliados?: string[];
}

/** O respondente da resposta; a anônima não o identifica. */
export function rotuloResposta(resposta: RespostaComRespondente, anonima = false): string {
    return anonima ? 'Respondente anônimo' : resposta.usuario;
}

/** "Enunciado (sobre Fulano, Beltrano)", ou só o enunciado sem avaliados. */
export function enunciadoComAvaliados(item: ItemComAvaliados): string {
    return item.avaliados?.length ? `${item.enunciado} (sobre ${item.avaliados.join(', ')})` : item.enunciado;
}
