import { mount, unmount } from 'svelte';
import type { Component } from 'svelte';
import { definirFusoSite } from './datas';

export interface ConfigApp {
    section: string;
    sesskey: string;
    apiUrl: string;
    /** Usuário logado na sessão (usado para impedir seleção de si mesmo como avaliado). */
    userid?: number;
    /** Endpoint do upload do ODT da gestão de conteúdo (irmão de `ajax/api.php`). */
    livroUrl?: string;
    [chave: string]: unknown;
}

/**
 * Monta o componente Svelte dentro do contêiner `#<containerId>`.
 * Retorna uma função que desmonta o app.
 */
export function montarApp(
    componente: Component<{ config: ConfigApp }>,
    containerId: string,
    config: ConfigApp,
): () => void {
    const alvo = document.getElementById(containerId);
    if (!alvo) {
        throw new Error(`Contêiner ${containerId} não encontrado.`);
    }
    // Fuso do site para as datas dos dias da programação (`dataDoCalendario`).
    definirFusoSite(typeof config.fusoSite === 'string' ? config.fusoSite : null);
    const app = mount(componente, { target: alvo, props: { config } });
    return () => {
        void unmount(app);
    };
}
