<script lang="ts">
    /**
     * Aviso do evento cuja unidade didática ainda não tem plano de aprendizagem,
     * com o atalho para o serviço **Plano de aprendizagem** já aberto na unidade.
     *
     * Componente único do aviso: a lista de presença, o diário de plano de
     * aprendizagem (onde o evento sem plano bloqueia a seleção), o diário de rotina
     * e a Programação (card da matriz e detalhe do dia) usam este mesmo bloco.
     *
     * É um `<span>`: na Programação e no diário de rotina ele fica **fora** do card,
     * que é um `<button>` — link dentro de botão seria conteúdo interativo aninhado —
     * e no card da lista/diário ele entra entre os selos, em linha.
     */
    import Selo from '../../lib/ui/Selo.svelte';

    interface Props {
        /** Unidade didática do evento: o atalho abre o plano já nela. */
        unidadeid?: number;
        /**
         * Por que o evento está fora do plano: a unidade não tem plano nenhum
         * (`'unidade'`, o padrão) ou o plano dela não cita o evento (`'evento'`).
         */
        motivo?: 'unidade' | 'evento' | '';
    }

    let { unidadeid = 0, motivo = 'unidade' }: Props = $props();

    let semplano = $derived(motivo === 'unidade');
</script>

<span class="gs-plano-aviso">
    <Selo tom="aviso" tamanho="sm" titulo={semplano
        ? 'A unidade didática do evento ainda não tem plano de aprendizagem montado'
        : 'A unidade didática do evento tem plano de aprendizagem, mas nenhum tópico do plano trabalha este evento'}>
        Sem plano de aprendizagem
    </Selo>
    {#if !semplano}
        <!-- Só quando a unidade tem plano: aí o selo sozinho não explica o aviso. -->
        <span class="gs-plano-aviso-texto">O plano da unidade não cita este evento.</span>
    {/if}
    <a class="gs-plano-aviso-atalho"
        href={unidadeid > 0 ? `?abrir=plano&unidadeid=${unidadeid}` : '?abrir=plano'}
        title="Abrir o Plano de aprendizagem da unidade didática do evento">Montar plano</a>
</span>

<style>
    .gs-plano-aviso {
        display: inline-flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.3rem;
        min-width: 0;
        font-size: 0.72rem;
        line-height: 1.25;
        color: var(--sys-muted);
    }
    /* Dentro do card da matriz o fundo é a cor da unidade: o texto acompanha. */
    :global(.gs-matriz-card-cor) .gs-plano-aviso {
        color: inherit;
        opacity: 0.9;
    }
    .gs-plano-aviso-atalho {
        font-weight: 650;
        color: var(--sys-brand);
        text-decoration: underline;
        justify-self: start;
    }
    .gs-plano-aviso-atalho:hover,
    .gs-plano-aviso-atalho:focus-visible {
        color: var(--sys-brand-darker);
    }
</style>
