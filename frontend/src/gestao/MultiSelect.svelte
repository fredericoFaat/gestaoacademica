<script lang="ts">
    import Selo from '../lib/ui/Selo.svelte';
    import { normalizarBusca } from '../lib/texto';
    import type { Opcao } from './types';

    let {
        rotulo,
        opcoes,
        selecionados = $bindable([]),
        textoVazio = 'Nenhuma opção disponível.',
        desabilitado = false,
        nomes = {},
    }: {
        rotulo: string;
        opcoes: Opcao[];
        selecionados: number[];
        textoVazio?: string;
        /** Trava a seleção (usado ao editar uma enquete já encaminhada). */
        desabilitado?: boolean;
        /**
         * Nomes já conhecidos por id, usados quando a opção ainda não chegou da API.
         * Evita mostrar ids crus nas etiquetas ao abrir a edição de um vínculo.
         */
        nomes?: Record<number, string>;
    } = $props();

    let aberto = $state(false);
    let filtro = $state('');

    // Opções visíveis: o filtro compara sem diferenciar maiúsculas e acentos.
    let opcoesFiltradas = $derived(
        filtro.trim() === ''
            ? opcoes
            : opcoes.filter((o) => normalizarBusca(o.nome).includes(normalizarBusca(filtro.trim()))),
    );

    /**
     * Os ids do PHP chegam como string no JSON: comparar por número evita a
     * etiqueta cair no fallback do id cru (caso da subturma, que mostrava “34” no
     * lugar do Título da turma) e o checkbox aparecer desmarcado no cadastro novo.
     */
    function mesmoId(a: number, b: number): boolean {
        return Number(a) === Number(b);
    }

    function alternar(id: number): void {
        selecionados = selecionados.some((x) => mesmoId(x, id))
            ? selecionados.filter((x) => !mesmoId(x, id))
            : [...selecionados, Number(id)];
    }

    function nomeDe(id: number): string {
        return opcoes.find((o) => mesmoId(o.id, id))?.nome ?? nomes[id] ?? String(id);
    }
</script>

<div class="gs-multi">
    <span class="sys-label">{rotulo}</span>
    <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" aria-haspopup="listbox" aria-expanded={aberto}
        disabled={desabilitado} onclick={() => (aberto = !aberto)}>
        {selecionados.length} selecionado(s)
    </button>

    {#if aberto}
        <input type="search" class="sys-campo" aria-label={`Filtrar ${rotulo}`} placeholder="Filtrar…"
            bind:value={filtro} />
        <ul class="gs-multi-lista" role="listbox" aria-label={rotulo} aria-multiselectable="true">
            {#if opcoes.length === 0}
                <li class="sys-muted">{textoVazio}</li>
            {:else if opcoesFiltradas.length === 0}
                <li class="sys-muted">Nenhum resultado para “{filtro}”.</li>
            {/if}
            {#each opcoesFiltradas as opcao (opcao.id)}
                <li>
                    <label>
                        <input type="checkbox" checked={selecionados.some((x) => mesmoId(x, opcao.id))}
                            onchange={() => alternar(opcao.id)} />
                        {opcao.nome}
                    </label>
                </li>
            {/each}
        </ul>
    {/if}

    {#if selecionados.length > 0}
        <ul class="gs-tags" aria-label="Selecionados">
            {#each selecionados as id (id)}
                <li>
                    <Selo tom="neutro">
                        {nomeDe(id)}
                        <button type="button" class="gs-tag-remover" aria-label={`Remover ${nomeDe(id)}`}
                            disabled={desabilitado} onclick={() => alternar(id)}>×</button>
                    </Selo>
                </li>
            {/each}
        </ul>
    {/if}
</div>

<style>
    .gs-multi {
        display: grid;
        gap: 0.35rem;
    }
    .gs-multi-lista {
        max-height: 14rem;
        overflow: auto;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        padding: 0.4rem;
        display: grid;
        gap: 0.2rem;
        background: var(--sys-superficie);
    }
    .gs-tags {
        display: flex;
        flex-wrap: wrap;
        gap: 0.35rem;
        list-style: none;
        padding: 0;
        margin: 0;
    }
    .gs-tag-remover {
        margin-left: 0.25rem;
        background: none;
        border: none;
        cursor: pointer;
        color: inherit;
    }
    @media (prefers-reduced-motion: reduce) {
        .gs-multi-lista {
            transition: none;
        }
    }
</style>
