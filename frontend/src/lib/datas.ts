/**
 * Formatação de datas do plugin (AGENTS.md §6).
 *
 * Os serviços devolvem timestamps Unix em segundos; as telas sempre exibem em
 * pt-BR e usam o mesmo marcador para “sem data”. Não duplicar
 * `toLocaleDateString`/`toLocaleString` nos componentes.
 */

/**
 * Marcador único do plugin para conteúdo ausente (§6).
 *
 * Vale para data, hora, código, descrição, e-mail etc.: é o mesmo traço em
 * todas as telas. Componente não escreve `'—'` nem `''` como fallback próprio —
 * importa esta constante, senão o marcador diverge entre as listas.
 */
export const SEM_DATA = '—';

/** Data sem hora (dd/mm/aaaa). */
export function dataCurta(ts?: number | null): string {
    return ts ? new Date(ts * 1000).toLocaleDateString('pt-BR') : SEM_DATA;
}

/** Hora sem data (hh:mm). */
export function horaCurta(ts?: number | null): string {
    return ts
        ? new Date(ts * 1000).toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' })
        : SEM_DATA;
}

/** Data e hora (dd/mm/aaaa hh:mm:ss). */
export function dataHora(ts?: number | null): string {
    return ts ? new Date(ts * 1000).toLocaleString('pt-BR') : SEM_DATA;
}

/**
 * Mês e ano por extenso ("outubro de 2026"), para o cabeçalho dos calendários.
 *
 * Recebe o `Date` (e não timestamp) porque os calendários navegam por mês local
 * sem converter fuso; fica aqui para os componentes não chamarem o locale.
 */
export function mesAno(data: Date): string {
    return data.toLocaleDateString('pt-BR', { month: 'long', year: 'numeric' });
}
