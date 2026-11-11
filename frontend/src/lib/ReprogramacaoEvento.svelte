<script lang="ts">
    /**
     * Reprogramação de um evento da programação: a unidade didática para a qual
     * uma lista de presença lançou a presença do evento.
     *
     * A fonte é a lista que registrou a reprogramação
     * (`listas_presenca::reprogramacoes_por_eventos()`): Programação, diário de
     * instrução, Análise, Caixa e relatórios mostram o mesmo texto por este
     * componente. Sem reprogramação, não desenha nada.
     */
    import type { Reprogramacao } from './types';
    import { textoReprogramacao } from './reprogramacao';

    let { reprogramacoes = [], bloco = false }: {
        reprogramacoes?: Reprogramacao[];
        /** Em linha (`· Reprogramado para …`) ou numa linha própria (cards). */
        bloco?: boolean;
    } = $props();

    let texto = $derived(textoReprogramacao(reprogramacoes));
    let titulo = $derived(reprogramacoes.map((item) => item.lista).filter(Boolean).join(', '));
</script>

{#if texto}
    <span class="gs-reprogramacao" class:gs-reprogramacao-bloco={bloco}
        title={titulo ? `Lista(s) de presença: ${titulo}` : undefined}>
        {bloco ? '' : '· '}{texto}
    </span>
{/if}

<style>
    .gs-reprogramacao {
        font-weight: 600;
    }
    .gs-reprogramacao-bloco {
        display: block;
        font-size: 0.75rem;
    }
</style>
