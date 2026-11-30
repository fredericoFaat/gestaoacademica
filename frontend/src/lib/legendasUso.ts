import type { CategoriaLegenda } from './types';

/**
 * Onde as legendas de uma modalidade (categoria) de legenda são usadas: as duas
 * categorias de sistema alimentam a lista de presença e o diário de instrução;
 * as demais, o formulário (§11, Legendas). Rótulo único para a Legenda e a
 * Modalidade de legenda não divergirem.
 */
export function usoDaCategoria(categoria: Pick<CategoriaLegenda, 'tipo' | 'restrita'> | null): string {
    if (!categoria) {
        return '';
    }
    if (categoria.tipo === 'motivoausencia') {
        return 'Lista de presença (motivo de ausência)';
    }
    if (categoria.tipo === 'fatoobservado') {
        return 'Diário de plano de aprendizagem (fato observado)';
    }
    return categoria.restrita ? 'Formulário (categoria restrita)' : 'Formulário';
}
