<script lang="ts">
    /**
     * Botão do kit sobre o `Button` do Flowbite Svelte (AGENTS.md §6).
     *
     * A API é a do plugin — `variante` e `tamanho` —, para a migração trocar a
     * biblioteca sem espalhar classes do Flowbite pelas telas. O texto e o
     * ícone vão no conteúdo (snippet `children`).
     */
    import { Button } from 'flowbite-svelte';
    import type { Snippet } from 'svelte';

    let {
        variante = 'primario',
        tamanho = 'sm',
        type = 'button',
        disabled = false,
        titulo,
        rotulo,
        children,
        onclick,
    }: {
        /** primario: ação principal · contorno: secundária · perigo: destrutiva · fantasma: cabeçalho. */
        variante?: 'primario' | 'contorno' | 'perigo' | 'fantasma';
        tamanho?: 'xs' | 'sm' | 'md';
        type?: 'button' | 'submit' | 'reset';
        disabled?: boolean;
        /** Dica do `title`. */
        titulo?: string;
        /** Nome acessível quando o texto visível não basta. */
        rotulo?: string;
        children: Snippet;
        onclick?: (evento: MouseEvent) => void;
    } = $props();
</script>

{#if variante === 'primario'}
    <Button color="primary" size={tamanho} {type} {disabled} title={titulo} aria-label={rotulo}
        {onclick}>{@render children()}</Button>
{:else if variante === 'contorno'}
    <Button outline color="primary" size={tamanho} {type} {disabled} title={titulo} aria-label={rotulo}
        {onclick}>{@render children()}</Button>
{:else if variante === 'perigo'}
    <Button outline color="red" size={tamanho} {type} {disabled} title={titulo} aria-label={rotulo}
        {onclick}>{@render children()}</Button>
{:else}
    <Button color="alternative" size={tamanho} {type} {disabled} title={titulo} aria-label={rotulo}
        class="border-0 bg-transparent text-primary-700 hover:bg-primary-50 dark:text-primary-300 dark:hover:bg-primary-900"
        {onclick}>{@render children()}</Button>
{/if}
