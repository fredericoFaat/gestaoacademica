/**
 * Rótulo de uma legenda nas telas: a **sigla e o título** ("SIGLA — Título").
 *
 * É o formato único dos motivos de ausência da lista de presença e dos fatos
 * observados do diário de instrução. Sem sigla, só o título; sem título, só a
 * sigla; sem os dois, texto vazio (a tela decide o marcador de ausência).
 */
export function rotuloLegenda(sigla?: string | null, titulo?: string | null): string {
    const s = (sigla ?? '').trim();
    const t = (titulo ?? '').trim();
    if (s && t && s !== t) {
        return `${s} — ${t}`;
    }
    return s || t;
}
