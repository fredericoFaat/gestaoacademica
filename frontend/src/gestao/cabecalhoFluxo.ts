/**
 * Cabeçalho do fluxo da Gestão aberto na página (padrão do formato de curso
 * Moderno, gs-md-*): o formulário de cadastro mostra o título e o **Voltar** no
 * próprio cabeçalho, e o `App` deixa de imprimir o `div.sys-painel-cabecalho`.
 *
 * O `App` fornece o contexto; a casca (`CadastroModerno`) e o formulário de
 * grupo/turma/subturma se registram ao montar, com o id do título. Enquanto há
 * registro, o `App` esconde o cabeçalho dele e usa esse id como rótulo do
 * contêiner. Sem o contexto (outra página) ou fora da página (drawer fixo),
 * `voltar` é nulo, nada se registra e o cabeçalho do fluxo continua.
 */
import { getContext, setContext, untrack } from 'svelte';

export type CabecalhoFluxo = {
    /** Ação do Voltar; nula quando o fluxo não está aberto na página. */
    readonly voltar: (() => void) | null;
    /** Registra o id do título do formulário; devolve a função que desfaz o registro. */
    registrar(idTitulo: string): () => void;
};

const CHAVE = Symbol('gs-cabecalho-fluxo');

export function fornecerCabecalhoFluxo(cabecalho: CabecalhoFluxo): void {
    setContext(CHAVE, cabecalho);
}

export function usarCabecalhoFluxo(): CabecalhoFluxo | undefined {
    return getContext<CabecalhoFluxo | undefined>(CHAVE);
}

/**
 * Para usar dentro de um `$effect` do formulário: registra o título enquanto o
 * fluxo está na página e devolve a limpeza (ou nada, fora da página).
 *
 * Tudo roda em `untrack`: o `registrar` do App **lê e grava** `titulosFormulario`
 * (o `$state` da pilha de títulos). Sem o untrack, o efeito do formulário passaria
 * a depender do estado que ele mesmo escreve, se reexecutaria a cada gravação e
 * estouraria `effect_update_depth_exceeded` ao abrir o fluxo na página. A
 * limpeza devolvida ao efeito desfaz o registro quando o formulário sai.
 */
export function registrarTitulo(cabecalho: CabecalhoFluxo | undefined, idTitulo: string): (() => void) | undefined {
    return untrack(() => {
        if (!cabecalho || !cabecalho.voltar) return undefined;
        return cabecalho.registrar(idTitulo);
    });
}
