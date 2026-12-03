import type { Node } from '@xyflow/svelte';

/**
 * Modalidade do mapa curricular: as cinco entidades do currículo viram nós e os
 * vínculos entre elas viram arestas. As regras de cardinalidade ficam aqui para
 * o canvas, a paleta e o painel de propriedades usarem a mesma definição.
 */

/** Entidades que viram nó no mapa. */
// O conteúdo curricular (elemento) se liga a contextos ocupacionais, não a competências.
export type EntidadeNo = 'tipo_uc' | 'unidade' | 'ementa' | 'elemento' | 'contexto';

/**
 * Campos que qualquer nó do mapa tem. O canvas e a paleta são compartilhados
 * entre o mapa da unidade didática e o do currículo, que acrescentam campos
 * próprios ao nó.
 */
export interface NoMapaBase {
    /** Categoria fixa da unidade didática (só nós de unidade usam). */
    tiponome?: string;
    /** Identidade no grafo: `entidade:id` (ou `rascunho:n` enquanto não salvo). */
    chave: string;
    entidade: string;
    /** 0 enquanto o nó é rascunho e ainda não foi gravado. */
    id: number;
    nome: string;
    codigo: string;
    descricao: string;
    x: number;
    y: number;
}

/** Nó do mapa: entidade, campos editáveis e posição no canvas. */
export interface NoMapa extends NoMapaBase {
    entidade: EntidadeNo;
}

/**
 * Aresta do grafo. A direção é sempre a do currículo: tipo → unidade →
 * ementa → elemento → competência, independente de onde o arraste começou.
 */
export interface ArestaMapa {
    de: string;
    para: string;
}

/** Item selecionado no mapa: um nó ou uma aresta. */
export type SelecaoMapa =
    | { tipo: 'no'; chave: string }
    | { tipo: 'aresta'; de: string; para: string };

/**
 * Marcador compartilhado com os cards do Svelte Flow: a seleção e a recusa de
 * um vínculo mudam sem reconstruir a lista de nós do grafo.
 */
export type MarcadorMapa = {
    /** Chave do nó selecionado ('' quando nada está selecionado). */
    chave: string;
    /** Nós que acabaram de receber um vínculo inválido. */
    recusados: string[];
};

/** Dados que o card do nó recebe do Svelte Flow. */
export type DadosNo = {
    no: NoMapa;
    marcador: MarcadorMapa;
};

/** Nó do Svelte Flow desenhado pelo card do currículo. */
export type NoCurriculoFlow = Node<DadosNo, 'curriculo'>;

/** Ordem das colunas (e dos grupos da paleta) no mapa. */
export const ORDEM_ENTIDADES: EntidadeNo[] = ['tipo_uc', 'unidade', 'ementa', 'elemento', 'contexto'];

/**
 * Ordem de gravação: cada nível só é salvo depois da base que ele referencia.
 * O tipo de unidade não entra: é criado automaticamente pelo serviço ao salvar
 * a unidade com uma das quatro categorias.
 */
export const ORDEM_SALVAR: EntidadeNo[] = ['unidade', 'ementa', 'elemento'];

export const ROTULO_ENTIDADE: Record<EntidadeNo, string> = {
    tipo_uc: 'Tipo de unidade didática',
    unidade: 'Unidade didática',
    ementa: 'Ementa',
    elemento: 'Conteúdo curricular',
    contexto: 'Contexto ocupacional',
};

export const SIGLA_ENTIDADE: Record<EntidadeNo, string> = {
    tipo_uc: 'Tipo',
    unidade: 'UC',
    ementa: 'Ementa',
    elemento: 'Elemento',
    contexto: 'Contexto',
};

export const PREFIXO_CODIGO: Record<EntidadeNo, string> = {
    tipo_uc: 'Tipo_de_unidade_',
    unidade: 'Unidade_didática_',
    ementa: 'Ementa_',
    elemento: 'Conteúdo_curricular_',
    contexto: 'Contexto_ocupacional_',
};

/** Categorias fixas da unidade didática (espelho de `unidades::TIPOS_UNIDADE`). */
export const TIPOS_UNIDADE = [
    'Disciplina',
    'Estágio supervisionado',
    'Atividade complementar',
    'Projeto didático',
];

/** Coluna do layout: profundidade do nó no currículo. */
export const NIVEL: Record<EntidadeNo, number> = {
    tipo_uc: 0,
    unidade: 1,
    ementa: 2,
    elemento: 3,
    contexto: 4,
};

/** Tamanho fixo do card do nó, usado nas arestas e no arraste. */
export const LARGURA_NO = 180;
export const ALTURA_NO = 60;

/** Espaçamento do layout hierárquico. */
export const ESPACO_COLUNA = 250;
export const ESPACO_LINHA = 92;
export const MARGEM_MAPA = 40;

/** Pares aceitos: a aresta sempre sai do nível maior (pai) para o menor (filho). */
const PARES: { de: EntidadeNo; para: EntidadeNo }[] = [
    { de: 'tipo_uc', para: 'unidade' },
    { de: 'unidade', para: 'ementa' },
    { de: 'ementa', para: 'elemento' },
    { de: 'elemento', para: 'contexto' },
];

/**
 * Aresta canônica do par de entidades, aceitando o arraste nos dois sentidos.
 *
 * @param a entidade de um dos nós
 * @param b entidade do outro nó
 * @returns par pai→filho ou nulo quando o vínculo não existe no currículo
 */
export function arestaCanonica(a: EntidadeNo, b: EntidadeNo): { de: EntidadeNo; para: EntidadeNo } | null {
    const par = PARES.find((item) => (item.de === a && item.para === b) || (item.de === b && item.para === a));
    return par ? { de: par.de, para: par.para } : null;
}

/**
 * Entidades que podem receber vínculo a partir de um nó.
 *
 * @param entidade entidade do nó
 * @returns entidades filhas aceitas
 */
export function filhosDe(entidade: EntidadeNo): EntidadeNo[] {
    return PARES.filter((item) => item.de === entidade).map((item) => item.para);
}

/**
 * Entidades das quais um nó pode depender.
 *
 * @param entidade entidade do nó
 * @returns entidades pais aceitas
 */
export function paisDe(entidade: EntidadeNo): EntidadeNo[] {
    return PARES.filter((item) => item.para === entidade).map((item) => item.de);
}
