export type RespostaApi<T = Record<string, unknown>> =
    | ({ ok: true } & T)
    | { ok: false; error: string };

/** Prazo padrão de uma chamada assíncrona (ms). */
export const TEMPO_LIMITE_MS = 60000;

/** Prazo das operações pesadas: calibração da TRI e importação em massa. */
export const TEMPO_LIMITE_LONGO_MS = 180000;

const ERRO_PRAZO = 'O servidor demorou para responder. Tente novamente.';
const ERRO_REDE = 'Não foi possível falar com o servidor. Verifique a conexão e tente novamente.';

type FalhaTransporte = 'prazo' | 'rede';

/**
 * `fetch` com prazo. Sem ele, uma requisição travada deixava a tela em
 * "carregando" até o navegador desistir sozinho (§14).
 */
async function buscar(url: string, opcoes: RequestInit, tempoLimite: number): Promise<Response> {
    const controlador = new AbortController();
    const prazo = setTimeout(() => controlador.abort(), tempoLimite);
    try {
        return await fetch(url, { ...opcoes, signal: controlador.signal });
    } finally {
        clearTimeout(prazo);
    }
}

/** Separa o prazo estourado de uma falha de rede, para a tela dizer o que houve. */
function falhaDeTransporte(erro: unknown): FalhaTransporte {
    const nome = (erro as { name?: string } | null)?.name;
    return nome === 'AbortError' ? 'prazo' : 'rede';
}

/** Mensagem com o status HTTP: resposta fora do contrato não pode esconder a causa. */
function comStatus(mensagem: string, status: number): string {
    return `${mensagem.replace(/\.$/, '')} (HTTP ${status}).`;
}

/**
 * Envia uma operação para `<secao>/ajax/api.php` no formato do AGENTS.md §14:
 * POST com credentials same-origin e corpo {sesskey, action, payload}.
 *
 * Operações pesadas (calibração da TRI, importação de CSV) podem passar um
 * `tempoLimite` maior; o padrão é `TEMPO_LIMITE_MS`.
 */
export async function operationApi<T = Record<string, unknown>>(
    apiUrl: string,
    sesskey: string,
    action: string,
    payload: Record<string, unknown> = {},
    tempoLimite = TEMPO_LIMITE_MS,
): Promise<RespostaApi<T>> {
    let resposta: Response;
    try {
        resposta = await buscar(apiUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ sesskey, action, payload }),
        }, tempoLimite);
    } catch (erro) {
        const falha = falhaDeTransporte(erro);
        return { ok: false, error: falha === 'prazo' ? ERRO_PRAZO : ERRO_REDE };
    }

    try {
        return (await resposta.json()) as RespostaApi<T>;
    } catch {
        return { ok: false, error: comStatus('Resposta inválida do servidor.', resposta.status) };
    }
}

/**
 * Envia um arquivo por `multipart/form-data` para o endpoint próprio ao lado da
 * API (`ajax/upload.php`, `ajax/arquivo.php`, `ajax/ical.php`): `sesskey` +
 * `arquivo`, credentials same-origin (AGENTS.md §6/§14).
 *
 * `mensagem` é a falha de domínio da tela ("Não foi possível enviar o anexo."),
 * usada na falha de rede e na resposta fora do contrato; o erro devolvido pelo
 * endpoint tem prioridade.
 */
/**
 * Endpoint de arquivo ao lado da API (`ajax/upload.php`, `ajax/ical.php`,
 * `ajax/arquivo.php`): deriva a URL do `apiUrl` passado pela página, no padrão
 * de rota irmã do mesmo diretório.
 */
export function urlArquivo(config: { apiUrl: string }, endpoint: string): string {
    return config.apiUrl.replace(/api\.php$/, endpoint);
}

export async function enviarArquivo<T = Record<string, unknown>>(
    url: string,
    sesskey: string,
    arquivo: File,
    mensagem: string,
    opcoes: { campo?: string; tempoLimite?: number } = {},
): Promise<RespostaApi<T>> {
    const corpo = new FormData();
    corpo.append('sesskey', sesskey);
    corpo.append(opcoes.campo ?? 'arquivo', arquivo);

    let resposta: Response;
    try {
        resposta = await buscar(url, {
            method: 'POST',
            credentials: 'same-origin',
            body: corpo,
        }, opcoes.tempoLimite ?? TEMPO_LIMITE_MS);
    } catch (erro) {
        const falha = falhaDeTransporte(erro);
        return { ok: false, error: falha === 'prazo' ? ERRO_PRAZO : mensagem };
    }

    let dados: RespostaApi<T> | null = null;
    try {
        dados = (await resposta.json()) as RespostaApi<T>;
    } catch {
        dados = null;
    }
    // Resposta fora do contrato (HTML de erro, redirecionamento): o status fica
    // na mensagem, senão a tela mostra só "não foi possível" sem a causa.
    if (!dados || typeof dados.ok !== 'boolean') {
        return { ok: false, error: comStatus(mensagem, resposta.status) };
    }
    return dados;
}
