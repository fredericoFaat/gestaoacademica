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
 * Data de um dia da programação (dd/mm/aaaa) pela data do calendário
 * (`aaaa-mm-dd`, no fuso do site). O dia é gravado como a meia-noite do site
 * (Europe/London): formatar o timestamp no navegador em UTC−3 mostraria o dia
 * anterior. Sem a data do calendário, cai no timestamp.
 */
export function dataDoCalendario(iso?: string | null, ts?: number | null): string {
    const alvo = iso || (ts ? isoNoFusoSite(ts) : '');
    const partes = /^(\d{4})-(\d{2})-(\d{2})$/.exec(alvo);
    return partes ? `${partes[3]}/${partes[2]}/${partes[1]}` : dataCurta(ts);
}

/** Data (dd/mm/aaaa) de um dia da programação dado só pelo timestamp (meia-noite do site). */
export function dataDoDia(ts?: number | null): string {
    return dataDoCalendario(null, ts);
}

// Fuso do site (config `fusoSite`, definido por `montarApp`). Sem ele, o do navegador.
let fusoSite: string | null = null;

/** Registra o fuso do site; fuso inválido é ignorado (vale o do navegador). */
export function definirFusoSite(fuso: string | null): void {
    if (!fuso) {
        fusoSite = null;
        return;
    }
    try {
        new Intl.DateTimeFormat('en-CA', { timeZone: fuso });
        fusoSite = fuso;
    } catch {
        fusoSite = null;
    }
}

/**
 * Data `aaaa-mm-dd` de um instante no fuso do site: é o dia da programação
 * gravado como meia-noite do site, que no fuso do navegador pode ser o anterior.
 */
export function isoNoFusoSite(ts: number): string {
    const data = new Date(ts * 1000);
    if (fusoSite) {
        // en-CA formata como aaaa-mm-dd.
        return new Intl.DateTimeFormat('en-CA', {
            timeZone: fusoSite, year: 'numeric', month: '2-digit', day: '2-digit',
        }).format(data);
    }
    const mes = String(data.getMonth() + 1).padStart(2, '0');
    const dia = String(data.getDate()).padStart(2, '0');
    return `${data.getFullYear()}-${mes}-${dia}`;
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
