<script lang="ts">
    import { normalizarBusca } from '../lib/texto';
    import type { Opcao } from '../lib/types';

    let {
        rotulo,
        opcoes,
        selecionado = $bindable(0),
        textoVazio = 'Nenhuma opção disponível.',
        desabilitado = false,
        placeholder = 'Selecione…',
        aoEscolher,
    }: {
        rotulo: string;
        opcoes: Opcao[];
        /** Id da opção escolhida; 0 é "nenhuma". */
        selecionado: number;
        textoVazio?: string;
        desabilitado?: boolean;
        placeholder?: string;
        /**
         * Aviso opcional da escolha: a cascata limpa os níveis abaixo sem
         * depender de `$effect`, que também dispararia ao abrir a edição.
         */
        aoEscolher?: (id: number) => void;
    } = $props();

    let aberto = $state(false);
    let filtro = $state('');

    // A consulta compara sem diferenciar maiúsculas e acentos, como no multiselect.
    let opcoesFiltradas = $derived(
        filtro.trim() === ''
            ? opcoes
            : opcoes.filter((o) => normalizarBusca(o.nome).includes(normalizarBusca(filtro.trim()))),
    );
    let nomeSelecionado = $derived(opcoes.find((o) => o.id === selecionado)?.nome ?? '');

    function escolher(id: number): void {
        selecionado = id;
        aberto = false;
        filtro = '';
        aoEscolher?.(id);
    }
</script>

<div class="gs-unico">
    <span class="sys-label">{rotulo}</span>
    <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" aria-haspopup="listbox" aria-expanded={aberto}
        disabled={desabilitado} onclick={() => (aberto = !aberto)}>
        {nomeSelecionado || placeholder}
    </button>

    {#if aberto}
        <input type="search" class="sys-campo" aria-label={`Filtrar ${rotulo}`} placeholder="Filtrar…"
            bind:value={filtro} />
        <ul class="gs-unico-lista" role="listbox" aria-label={rotulo}>
            {#if opcoes.length === 0}
                <li class="sys-muted">{textoVazio}</li>
            {:else if opcoesFiltradas.length === 0}
                <li class="sys-muted">Nenhum resultado para “{filtro}”.</li>
            {/if}
            {#each opcoesFiltradas as opcao (opcao.id)}
                <li role="none">
                    <button type="button" role="option" aria-selected={selecionado === opcao.id}
                        class="gs-unico-opcao" class:gs-unico-ativa={selecionado === opcao.id}
                        onclick={() => escolher(opcao.id)}>
                        {opcao.nome}
                    </button>
                </li>
            {/each}
        </ul>
    {/if}
</div>

<style>
    .gs-unico {
        display: grid;
        gap: 0.35rem;
    }
    /* Fundo e texto explícitos: dentro do drawer o item herdava a cor da
       superfície e ficava invisível (mesma cor do fundo). As variáveis do kit
       continuam mandando; o token do daisyUI é só a reserva. */
    .gs-unico-lista {
        max-height: 14rem;
        overflow: auto;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        padding: 0.4rem;
        display: grid;
        gap: 0.2rem;
        background: var(--sys-superficie, var(--color-base-100));
        color: var(--sys-texto, var(--color-base-content));
    }
    .gs-unico-opcao {
        width: 100%;
        text-align: left;
        padding: 0.35rem 0.5rem;
        border: none;
        border-radius: var(--sys-raio);
        background: var(--sys-superficie, var(--color-base-100));
        color: var(--sys-texto, var(--color-base-content));
        cursor: pointer;
    }
    .gs-unico-opcao:hover,
    .gs-unico-ativa {
        background: var(--sys-dark, var(--color-primary));
        color: var(--sys-superficie, var(--color-primary-content));
    }
    @media (prefers-reduced-motion: reduce) {
        .gs-unico-lista {
            transition: none;
        }
    }
</style>
