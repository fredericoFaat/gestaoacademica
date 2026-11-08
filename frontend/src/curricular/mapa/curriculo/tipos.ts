import type { Node } from '@xyflow/svelte';
import type { ArestaMapa, MarcadorMapa, NoMapaBase } from '../tipos';

/**
 * Modalidade do mapa do currículo: currículo, vínculo (unidade didática no
 * currículo), módulo, tipo de período, avaliação e modalidade de avaliação.
 *
 * As arestas são os vínculos reais: o currículo recebe os vínculos, cada
 * vínculo chega em um módulo e em um período, a unidade que é pré-requisito
 * aponta para a unidade que o exige, e a avaliação cobre vínculos e tipos de
 * avaliação. As regras ficam aqui para o canvas, a paleta e o painel usarem a
 * mesma definição (AGENTS.md §16).
 */

/** Entidades que viram nó no mapa do currículo. */
export type EntidadeCurriculoMapa =
    | 'curriculo'
    | 'vinculo'
    | 'modulo'
    | 'periodo'
    | 'avaliacao'
    | 'avaliacao_tipo';

/** Nó do mapa do currículo, com os campos próprios de vínculo e avaliação. */
export interface NoCurriculoMapa extends NoMapaBase {
    entidade: EntidadeCurriculoMapa;
    /** Vínculo: unidade didática vinculada (0 enquanto rascunho). */
    unidadecurricularid?: number;
    /** Vínculo: carga horária, somente números. */
    cargahoraria?: string;
    /** Vínculo: campo (profissional, militar ou geral), logo após a carga horária. */
    campo?: string;
    /** Vínculo: cursos do Moodle escolhidos. */
    courseids?: number[];
    /** Currículo: data de início no valor de `<input type="date">`. */
    datainicio?: string;
    /** Avaliação: quizzes do Moodle preservados na edição. */
    quizids?: number[];
    /** Avaliação: unidades que não têm vínculo no mapa e são preservadas. */
    unidadesorfaos?: number[];
}

/** Dados que o card do nó recebe do Svelte Flow. */
export type DadosNoCurriculo = {
    no: NoCurriculoMapa;
    marcador: MarcadorMapa;
};

/** Nó do Svelte Flow desenhado pelo card do mapa do currículo. */
export type NoCurriculoFlow = Node<DadosNoCurriculo, 'curriculo'>;

/** Ordem dos grupos da paleta e da lista alternativa. */
export const ORDEM_ENTIDADES: EntidadeCurriculoMapa[] = [
    'curriculo',
    'vinculo',
    'modulo',
    'periodo',
    'avaliacao',
    'avaliacao_tipo',
];

export const ROTULO_ENTIDADE: Record<EntidadeCurriculoMapa, string> = {
    curriculo: 'Currículo',
    vinculo: 'Unidade didática do currículo',
    modulo: 'Módulo',
    periodo: 'Período',
    avaliacao: 'Avaliação da aprendizagem',
    avaliacao_tipo: 'Modalidade de avaliação',
};

export const SIGLA_ENTIDADE: Record<EntidadeCurriculoMapa, string> = {
    curriculo: 'Currículo',
    vinculo: 'UC',
    modulo: 'Módulo',
    periodo: 'Período',
    avaliacao: 'Avaliação',
    avaliacao_tipo: 'Tipo aval.',
};

export const PREFIXO_CODIGO: Record<EntidadeCurriculoMapa, string> = {
    curriculo: 'Currículo_',
    vinculo: 'Unidade_didática_',
    modulo: 'Módulo_',
    periodo: 'Período_',
    avaliacao: 'Avaliação_',
    avaliacao_tipo: 'Modalidade_de_avaliação_',
};

/** Coluna do layout: profundidade do nó no currículo. */
export const NIVEL: Record<EntidadeCurriculoMapa, number> = {
    curriculo: 0,
    vinculo: 1,
    modulo: 2,
    periodo: 2,
    avaliacao: 2,
    avaliacao_tipo: 3,
};

/** Pares aceitos: a aresta sempre sai do nível maior (pai) para o menor (filho). */
const PARES: { de: EntidadeCurriculoMapa; para: EntidadeCurriculoMapa }[] = [
    { de: 'curriculo', para: 'vinculo' },
    { de: 'vinculo', para: 'modulo' },
    { de: 'vinculo', para: 'periodo' },
    { de: 'vinculo', para: 'vinculo' },
    { de: 'avaliacao', para: 'vinculo' },
    { de: 'avaliacao', para: 'avaliacao_tipo' },
];

/** Vínculos que aceitam um único pai daquela entidade (o novo substitui o anterior). */
const PAI_UNICO: { de: EntidadeCurriculoMapa; para: EntidadeCurriculoMapa }[] = [
    { de: 'curriculo', para: 'vinculo' },
    { de: 'vinculo', para: 'modulo' },
    { de: 'vinculo', para: 'periodo' },
];

/**
 * Aresta canônica do par, aceitando o arraste nos dois sentidos.
 *
 * @param a entidade de um dos nós
 * @param b entidade do outro nó
 * @returns par pai→filho ou nulo quando o vínculo não existe no currículo
 */
export function arestaCanonica(
    a: EntidadeCurriculoMapa,
    b: EntidadeCurriculoMapa,
): { de: EntidadeCurriculoMapa; para: EntidadeCurriculoMapa } | null {
    const par = PARES.find((item) => (item.de === a && item.para === b) || (item.de === b && item.para === a));
    return par ? { de: par.de, para: par.para } : null;
}

/**
 * O pai é único para este par? Quando é, a nova aresta substitui a anterior.
 *
 * @param de entidade pai
 * @param para entidade filha
 * @returns verdadeiro quando só cabe um pai
 */
export function paiUnico(de: EntidadeCurriculoMapa, para: EntidadeCurriculoMapa): boolean {
    return PAI_UNICO.some((item) => item.de === de && item.para === para);
}

/**
 * Entidades que podem receber vínculo a partir de um nó.
 *
 * @param entidade entidade do nó
 * @returns entidades filhas aceitas
 */
export function filhosDe(entidade: EntidadeCurriculoMapa): EntidadeCurriculoMapa[] {
    return PARES.filter((item) => item.de === entidade).map((item) => item.para);
}

/**
 * Entidades das quais um nó pode depender.
 *
 * @param entidade entidade do nó
 * @returns entidades pais aceitas
 */
export function paisDe(entidade: EntidadeCurriculoMapa): EntidadeCurriculoMapa[] {
    return PARES.filter((item) => item.para === entidade).map((item) => item.de);
}

/**
 * Criar a aresta `de → para` fecharia um ciclo no grafo informado?
 *
 * Usado nos pré-requisitos: uma unidade não pode exigir, direta ou
 * indiretamente, ela mesma.
 *
 * @param arestas arestas já existentes no grafo
 * @param de chave da origem
 * @param para chave do destino
 * @returns verdadeiro quando já existe caminho de `para` até `de`
 */
export function criaCiclo(arestas: ArestaMapa[], de: string, para: string): boolean {
    if (de === para) return true;
    const vistos = new Set<string>();
    const fila = [para];
    while (fila.length > 0) {
        const atual = fila.pop() as string;
        if (atual === de) return true;
        if (vistos.has(atual)) continue;
        vistos.add(atual);
        for (const aresta of arestas) {
            if (aresta.de === atual) fila.push(aresta.para);
        }
    }
    return false;
}
