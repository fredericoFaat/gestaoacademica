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

/**
 * Hoje no formato do `<input type="date">` (aaaa-mm-dd), no fuso local.
 *
 * Valor inicial dos campos de data que nascem com o dia atual (ex.: parecer).
 * É o mesmo recorte de `paraInputData` sem converter timestamp: usar
 * `toISOString()` aqui devolveria a data UTC e, perto da meia-noite, o dia
 * errado (§6 — nenhum componente monta data na mão).
 */
export function hojeInputData(): string {
    const agora = new Date();
    const mes = String(agora.getMonth() + 1).padStart(2, '0');
    const dia = String(agora.getDate()).padStart(2, '0');
    return `${agora.getFullYear()}-${mes}-${dia}`;
}

/** Data sem hora (dd/mm/aaaa). */
export function dataCurta(ts?: number | null): string {
    return ts ? new Date(ts * 1000).toLocaleDateString('pt-BR') : SEM_DATA;
}

/**
 * Data por extenso ("Terça-feira, 24 de novembro de 2026"), para o cabeçalho do
 * dia escolhido. A capitalização é feita aqui porque o locale devolve a semana
 * em minúsculas e `text-transform: capitalize` maiusculizaria cada palavra.
 */
export function dataPorExtenso(ts?: number | null): string {
    if (!ts) {
        return SEM_DATA;
    }
    const texto = new Date(ts * 1000).toLocaleDateString('pt-BR', {
        weekday: 'long', day: 'numeric', month: 'long', year: 'numeric',
    });
    return texto.charAt(0).toUpperCase() + texto.slice(1);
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
 * Data no formato do `<input type="date">` (aaaa-mm-dd), no fuso local.
 *
 * Os campos de data dos formulários (enquete, currículo, designação) recebem e
 * devolvem esse formato; sem timestamp o campo nasce vazio (`''`, e não o
 * `SEM_DATA`, que é texto de leitura).
 */
export function paraInputData(ts?: number | null): string {
    if (!ts) {
        return '';
    }
    const data = new Date(ts * 1000);
    const mes = String(data.getMonth() + 1).padStart(2, '0');
    const dia = String(data.getDate()).padStart(2, '0');
    return `${data.getFullYear()}-${mes}-${dia}`;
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
