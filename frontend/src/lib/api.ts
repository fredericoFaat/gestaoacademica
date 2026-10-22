export type RespostaApi<T = Record<string, unknown>> =
    | ({ ok: true } & T)
    | { ok: false; error: string };

/**
 * Envia uma operação para `<secao>/ajax/api.php` no formato do AGENTS.md §14:
 * POST com credentials same-origin e corpo {sesskey, action, payload}.
 */
export async function operationApi<T = Record<string, unknown>>(
    apiUrl: string,
    sesskey: string,
    action: string,
    payload: Record<string, unknown> = {},
): Promise<RespostaApi<T>> {
    const resposta = await fetch(apiUrl, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ sesskey, action, payload }),
    });

    let dados: RespostaApi<T>;
    try {
        dados = (await resposta.json()) as RespostaApi<T>;
    } catch {
        return { ok: false, error: 'Resposta inválida do servidor.' };
    }
    return dados;
}
