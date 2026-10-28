/**
 * Tipos do Explorador de formação (atalho do cartão de Relatório).
 *
 * O backend devolve o nó e as arestas do grafo; a posição de cada nó é do
 * frontend, como no Design de unidade curricular (§12). Nada aqui é gravado: o
 * explorador só lê o currículo.
 */
import type { Node } from '@xyflow/svelte';

/** Tipos de nó que o backend conhece (espelha `explorador::ROTULOS`). */
export type TipoNoExplorador =
    | 'curso'
    | 'curriculo'
    | 'unidade'
    | 'ementa'
    | 'conteudo'
    | 'competencia'
    | 'perfil'
    | 'contexto'
    | 'ocupacao'
    | 'perfil_ocupacional'
    | 'certificacao';

/** Nó como o backend descreve (sem posição). */
export interface NoGrafo {
    /** `tipo:id` — único no grafo, mesmo com o registro em dois caminhos. */
    chave: string;
    tipo: TipoNoExplorador;
    /** Nome do tipo ("Unidade curricular", "Competência"...). */
    rotulo: string;
    id: number;
    nome: string;
    codigo: string;
    descricao: string;
    /** Linha curta do card (tipo de curso, carga horária, módulo...). */
    meta: string;
    /** Selos do card: Te/Pr, carga horária. */
    selos: string[];
    expansivel: boolean;
}

/** Nó carregado na tela: o nó do backend mais a posição e o estado de expansão. */
export interface NoExplorador extends NoGrafo {
    x: number;
    y: number;
    /** Já teve os vizinhos carregados (o botão do card deixa de aparecer). */
    expandido: boolean;
}

/** Aresta do grafo, com o rótulo do vínculo. */
export interface ArestaExplorador {
    de: string;
    para: string;
    rotulo: string;
}

/** Dados que o card do nó recebe do Svelte Flow. */
export interface DadosNoExplorador extends Record<string, unknown> {
    no: NoExplorador;
    selecionado: boolean;
    expandindo: boolean;
    aoSelecionar: (chave: string) => void;
    aoExpandir: (no: NoExplorador) => void;
}

/** Nó do Svelte Flow com os dados do Explorador. */
export type NoExploradorFlow = Node<DadosNoExplorador, 'explorador'>;
