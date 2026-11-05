import { operationApi } from './api';
import type { Opcao } from './types';

/**
 * Buscador remoto de pessoas para o `MultiSelect` (AGENTS.md §6 e §14).
 *
 * O servidor devolve apenas id e nome, com escopo para quem não é gestão, e o
 * seletor pede uma página por termo — assim a base grande não precisa chegar
 * inteira ao navegador (GA-03).
 *
 * @param apiUrl URL da API da página
 * @param sesskey sessão do Moodle
 * @param limite tamanho da página pedida ao servidor
 */
export function buscadorUsuarios(
    apiUrl: string,
    sesskey: string,
    limite = 50,
): (termo: string) => Promise<Opcao[]> {
    return async (termo: string): Promise<Opcao[]> => {
        const resposta = await operationApi<{ usuarios: { id: number; nome: string }[] }>(
            apiUrl,
            sesskey,
            'usuarios_buscar',
            { termo, limite },
        );
        if (!resposta.ok) {
            return [];
        }
        return resposta.usuarios.map((usuario) => ({ id: Number(usuario.id), nome: usuario.nome }));
    };
}
