import type { Component } from 'svelte';
import { BookOutline, CalendarEditOutline, ClipboardCheckOutline } from 'flowbite-svelte-icons';

/**
 * Os cadastros de modalidade de registro (§16) — diário de rotina, diário de
 * instrução e lista de presença — têm a mesma tela; muda só a ação da API, o
 * catálogo das modalidades de fluxo, o nome e o ícone. Fonte única de
 * `ModalidadeDiarioForm` e `ListaModalidadesDiario`.
 */
export type TipoDiario = 'rotina' | 'instrucao' | 'lista';

export interface DefinicaoModalidadeDiario {
    /** Prefixo das ações (`<acao>_listar`, `_salvar`...) e entidade de CSV/lote. */
    acao: 'rotina_modalidade' | 'diario_modalidade' | 'lista_modalidade';
    /** Ação que devolve as modalidades de fluxo (`tipos`) do registro. */
    dados: 'rotina_dados' | 'diario_cursos' | 'lista_presenca_listar';
    /** Nome do registro no texto da tela. */
    nome: string;
    /** O nome com o artigo ("o diário de rotina", "a lista de presença"). */
    comArtigo: string;
    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    icone: Component<any>;
}

export const MODALIDADES_DIARIO: Record<TipoDiario, DefinicaoModalidadeDiario> = {
    rotina: {
        acao: 'rotina_modalidade', dados: 'rotina_dados', nome: 'diário de rotina',
        comArtigo: 'o diário de rotina', icone: CalendarEditOutline,
    },
    instrucao: {
        acao: 'diario_modalidade', dados: 'diario_cursos', nome: 'diário de instrução',
        comArtigo: 'o diário de instrução', icone: BookOutline,
    },
    lista: {
        acao: 'lista_modalidade', dados: 'lista_presenca_listar', nome: 'lista de presença',
        comArtigo: 'a lista de presença', icone: ClipboardCheckOutline,
    },
};
