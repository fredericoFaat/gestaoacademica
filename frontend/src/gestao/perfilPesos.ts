/**
 * Definição dos cadastros de perfil com pesos.
 *
 * A configuração cognitiva (funções cognitivas com peso) e o perfil social
 * (características sociais com peso) são **o mesmo formulário**: Título
 * editável, sigla e descrição opcionais, arquivado e a lista de relações com
 * peso, cada uma com a parte no total. Só mudam os rótulos, a API e o campo da
 * relação — por isso o formulário é um componente único
 * (`CadastroPerfilPesos.svelte`) parametrizado por esta definição.
 */
import type { Component } from 'svelte';

/** Item do catálogo de relações (função cognitiva ou característica social). */
export interface ItemPeso {
    id: number;
    title: string;
    sigla: string;
    arquivado: boolean;
}

/** Relação já gravada no registro (o servidor devolve `peso` já numérico). */
export interface RelacaoGravada {
    id: number;
    peso: number;
}

/** Registro em edição, no formato comum das duas telas. */
export interface RegistroPesos {
    id: number;
    title: string;
    sigla: string;
    description: string;
    arquivado: unknown;
    /** Relações já gravadas (o campo `funcoes` ou `caracteristicas`). */
    relacoes: RelacaoGravada[];
}

/** O que muda de um cadastro para o outro. */
export interface DefinicaoPerfilPesos {
    /** Prefixo dos ids do DOM (`gs-cc`, `gs-ps`). */
    prefixoId: string;
    /** Ação da API sem o sufixo (`configuracao_cognitiva`, `perfil_social`). */
    api: string;
    /** Ação que devolve o catálogo das relações. */
    listaApi: string;
    /** Chave do catálogo na resposta da lista. */
    chaveLista: string;
    /** Chave do id da relação no envio (`funcaoid`, `caracteristicaid`). */
    campo: string;
    /** Mínimo de relações do cadastro. */
    minimo: number;
    /** Prefixo do código automático (`Perfil_cognitivo_`, `Perfil_social_`). */
    prefixoCodigo: string;
    /** Rótulo singular da relação, minúsculo ("função cognitiva"). */
    rotuloItem: string;
    /** Rótulo plural da relação, minúsculo ("funções cognitivas"). */
    rotuloItens: string;
    /** Rótulo capitalizado usado no aviso de peso inválido ("Função"). */
    rotuloItemCapitalizado: string;
    /** Título da faixa de navegação (`Perfil cognitivo`). */
    raiz: string;
    /** Título do cadastro novo. */
    tituloNovo: string;
    /** Título na edição, a partir do código gravado. */
    tituloEdicao: (codigo: string) => string;
    /** Título do diálogo de confirmação e da mensagem de sucesso. */
    tituloConfirmacao: string;
    mensagemSalva: string;
    /** Placeholder da descrição. */
    placeholderDescricao: string;
    /** Título do quadro e a nota de orientação. */
    tituloQuadro: string;
    notaQuadro: string;
    /** Nota das relações arquivadas. */
    notaArquivadas: string;
    /** Ícone do cadastro (componente do flowbite-svelte-icons). */
    icone: Component;
}
