/**
 * Texto da reprogramação de um evento (unidade didática escolhida na lista de
 * presença). Compartilhado pelo componente `ReprogramacaoEvento.svelte` e pelos
 * textos/CSV dos relatórios, para todas as telas dizerem a mesma coisa.
 */

import type { Reprogramacao } from './types';

/** `Reprogramado para A, B` (unidades distintas) ou vazio sem reprogramação. */
export function textoReprogramacao(reprogramacoes: Reprogramacao[] | undefined): string {
    const unidades = [...new Set((reprogramacoes ?? [])
        .map((item) => item.unidade || (item.unidadeid > 0 ? `#${item.unidadeid}` : ''))
        .filter((nome) => nome !== ''))];
    return unidades.length > 0 ? `Reprogramado para ${unidades.join(', ')}` : '';
}
