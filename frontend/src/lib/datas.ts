/**
 * Formatação de datas do plugin (AGENTS.md §6).
 *
 * Os serviços devolvem timestamps Unix em segundos; as telas sempre exibem em
 * pt-BR e usam o mesmo marcador para “sem data”. Não duplicar
 * `toLocaleDateString`/`toLocaleString` nos componentes.
 */

/** Marcador exibido quando o registro não tem data. */
export const SEM_DATA = '—';

/** Data sem hora (dd/mm/aaaa). */
export function dataCurta(ts?: number | null): string {
    return ts ? new Date(ts * 1000).toLocaleDateString('pt-BR') : SEM_DATA;
}

/** Data e hora (dd/mm/aaaa hh:mm:ss). */
export function dataHora(ts?: number | null): string {
    return ts ? new Date(ts * 1000).toLocaleString('pt-BR') : SEM_DATA;
}
