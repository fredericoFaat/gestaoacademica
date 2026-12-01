<script lang="ts">
    import { onDestroy } from 'svelte';
    import Selo from './ui/Selo.svelte';
    import { normalizarBusca } from './texto';
    import type { Opcao } from './types';

    let {
        rotulo,
        opcoes,
        selecionados = $bindable([]),
        textoVazio = 'Nenhuma opção disponível.',
        desabilitado = false,
        nomes = {},
        aoBuscar,
    }: {
        rotulo: string;
        opcoes: Opcao[];
        selecionados: number[];
        textoVazio?: string;
        /** Trava a seleção (usado ao editar uma enquete já encaminhada). */
        desabilitado?: boolean;
        /**
         * Busca remota: quando informada, o seletor pede as opções ao servidor a
         * cada termo (com espera curta) em vez de filtrar `opcoes`. É o que
         * mantém as bases grandes usáveis sem despejar a lista inteira na tela
         * (GA-03, `usuarios_buscar`).
         */
        aoBuscar?: (termo: string) => Promise<Opcao[]>;
        /**
         * Nomes já conhecidos por id, usados quando a opção ainda não chegou da API.
         * Evita mostrar ids crus nas etiquetas ao abrir a edição de um vínculo.
         */
        nomes?: Record<number, string>;
    } = $props();

    let aberto = $state(false);
    let filtro = $state('');
    // Resultado da busca remota; `null` mantém a lista recebida por prop.
    let remotas = $state<Opcao[] | null>(null);
    let buscando = $state(false);
    // Opções já vistas: a página devolvida pela busca pode não conter um id
    // selecionado, e a etiqueta não pode voltar a mostrar o número cru.
    const conhecidas = new Map<number, Opcao>();
    let espera: ReturnType<typeof setTimeout> | undefined;

    onDestroy(() => clearTimeout(espera));

    // Opções visíveis: na busca remota o servidor já filtrou; sem ela o filtro
    // compara sem diferenciar maiúsculas e acentos.
    let opcoesFiltradas = $derived(
        aoBuscar
            ? (remotas ?? opcoes)
            : filtro.trim() === ''
                ? opcoes
                : opcoes.filter((o) => normalizarBusca(o.nome).includes(normalizarBusca(filtro.trim()))),
    );

    /** Pede as opções ao servidor e guarda o que veio para os rótulos. */
    async function buscarRemoto(termo: string): Promise<void> {
        if (!aoBuscar) {
            return;
        }
        buscando = true;
        try {
            const lista = await aoBuscar(termo);
            remotas = lista;
            lista.forEach((opcao) => conhecidas.set(Number(opcao.id), opcao));
        } finally {
            buscando = false;
        }
    }

    /** Texto digitado: sem busca remota filtra na hora; com ela, espera 300ms. */
    function aoFiltrar(valor: string): void {
        filtro = valor;
        if (!aoBuscar) {
            return;
        }
        clearTimeout(espera);
        espera = setTimeout(() => void buscarRemoto(valor.trim()), 300);
    }

    function alternarLista(): void {
        aberto = !aberto;
        if (aberto && aoBuscar) {
            // Abrir já mostra a primeira página, para o campo não nascer vazio.
            void buscarRemoto(filtro.trim());
        }
    }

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
        return opcoes.find((o) => mesmoId(o.id, id))?.nome
            ?? conhecidas.get(Number(id))?.nome
            ?? nomes[id]
            ?? String(id);
    }
</script>

<div class="gs-multi">
    <span class="sys-label">{rotulo}</span>
    <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" aria-haspopup="listbox" aria-expanded={aberto}
        disabled={desabilitado} onclick={alternarLista}>
        {selecionados.length} selecionado(s)
    </button>

    {#if aberto}
        <input type="search" class="sys-campo" aria-label={`Filtrar ${rotulo}`} placeholder="Filtrar…"
            value={filtro} oninput={(evento) => aoFiltrar(evento.currentTarget.value)} />
        <ul class="gs-multi-lista" role="listbox" aria-label={rotulo} aria-multiselectable="true">
            {#if buscando && opcoesFiltradas.length === 0}
                <li class="sys-muted" role="status">Buscando…</li>
            {:else if opcoes.length === 0}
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
    /* Coluna em `minmax(0, 1fr)`: opção ou selo longo quebra linha em vez de
       alargar o seletor para fora do card. */
    .gs-multi {
        display: grid;
        grid-template-columns: minmax(0, 1fr);
        gap: 0.35rem;
        min-width: 0;
    }
    .gs-multi > :global(*) {
        min-width: 0;
    }
    .gs-multi-lista label {
        display: flex;
        align-items: flex-start;
        gap: 0.4rem;
        overflow-wrap: anywhere;
    }
    .gs-multi-lista input[type='checkbox'] {
        flex-shrink: 0;
        margin-top: 0.2rem;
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
    .gs-tags li {
        min-width: 0;
        max-width: 100%;
    }
    /* O selo do kit não quebra (`nowrap`, `flex-shrink: 0`): aqui ele quebra,
       senão o nome longo da agenda passa da borda. `:global` porque é o Selo. */
    .gs-tags :global(.sys-etiqueta) {
        flex-shrink: 1;
        max-width: 100%;
        white-space: normal;
        overflow-wrap: anywhere;
        text-align: left;
        border-radius: var(--sys-raio);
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
