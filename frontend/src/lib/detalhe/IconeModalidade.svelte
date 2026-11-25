<script lang="ts">
    /**
     * Ícone da modalidade no cabeçalho dos modais de Análise e de Arquivo (desenho
     * do modal de Novo formulário): os mesmos ícones dos atalhos de cada serviço
     * (§6, tabela de ícones).
     */
    import { BookOutline, CalendarEditOutline, ClipboardCheckOutline, ClipboardListOutline } from 'flowbite-svelte-icons';
    import IconeInforme from '../IconeInforme.svelte';
    import IconePublicacao from '../IconePublicacao.svelte';

    let { modalidade = 'enquete', diario = false }: {
        modalidade?: string;
        /** Diário de instrução legado gravado com a modalidade da lista. */
        diario?: boolean;
    } = $props();
</script>

{#if modalidade === 'informe'}
    <IconeInforme />
{:else if modalidade === 'publicacao'}
    <IconePublicacao />
{:else if modalidade === 'rotina'}
    <CalendarEditOutline />
{:else if modalidade === 'diario' || (modalidade === 'lista_presenca' && diario)}
    <BookOutline />
{:else if modalidade === 'lista_presenca'}
    <ClipboardCheckOutline />
{:else}
    <ClipboardListOutline />
{/if}
