<script lang="ts">
    /**
     * Aviso do evento cuja unidade didática ainda não tem cronograma de aprendizagem,
     * com o atalho para o serviço **Cronograma de aprendizagem** já aberto na unidade.
     *
     * Componente único do aviso: a lista de presença, o diário de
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
        /**
         * Eventos da programação que o atalho leva ao plano: a Edição abre no dia
         * deles, com os eventos já marcados (vazio = só a unidade).
         */
        eventoids?: number[];
        /**
         * Só o botão "Montar plano" (card compacto da Programação): o motivo vai
         * para a dica do botão, sem o selo.
         */
        compacto?: boolean;
    }

    let { unidadeid = 0, motivo = 'unidade', eventoids = [], compacto = false }: Props = $props();

    let semplano = $derived(motivo === 'unidade');
    let href = $derived.by(() => {
        if (unidadeid <= 0) return '?abrir=plano';
        const ids = eventoids.map(Number).filter((id) => id > 0);
        return `?abrir=plano&unidadeid=${unidadeid}` + (ids.length ? `&eventoids=${ids.join(',')}` : '');
    });
</script>

{#if compacto}
    <a class="gs-plano-aviso-botao" {href}
        title={semplano
            ? 'Sem cronograma de aprendizagem: a unidade didática do evento ainda não tem plano montado'
            : 'Sem cronograma de aprendizagem: o plano da unidade não cita este evento'}>Montar plano</a>
{:else}
<span class="gs-plano-aviso">
    <Selo tom="aviso" tamanho="sm" titulo={semplano
        ? 'A unidade didática do evento ainda não tem cronograma de aprendizagem montado'
        : 'A unidade didática do evento tem cronograma de aprendizagem, mas nenhum tópico do plano trabalha este evento'}>
        Sem cronograma de aprendizagem
    </Selo>
    {#if !semplano}
        <!-- Só quando a unidade tem plano: aí o selo sozinho não explica o aviso. -->
        <span class="gs-plano-aviso-texto">O plano da unidade não cita este evento.</span>
    {/if}
    <a class="gs-plano-aviso-atalho"
        {href}
        title="Abrir o Cronograma de aprendizagem da unidade didática do evento">Montar plano</a>
</span>
{/if}

<style>
    /* Botão compacto (contorno) do card da Programação. */
    .gs-plano-aviso-botao {
        display: block;
        padding: 0.1rem 0.4rem;
        border: 1px solid var(--sys-brand);
        border-radius: calc(var(--sys-raio) / 2);
        background: var(--sys-superficie);
        color: var(--sys-brand);
        font-size: 0.72rem;
        font-weight: 650;
        text-align: center;
        text-decoration: none;
    }
    .gs-plano-aviso-botao:hover,
    .gs-plano-aviso-botao:focus-visible {
        background: var(--sys-brand);
        color: var(--sys-superficie);
    }
    .gs-plano-aviso {
        display: inline-flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.3rem;
        min-width: 0;
        max-width: 100%;
        font-size: 0.72rem;
        line-height: 1.25;
        color: var(--sys-muted);
    }
    /* O selo do kit não quebra (`nowrap`, `flex-shrink: 0`): na coluna estreita
       de um tempo da matriz "Sem cronograma de aprendizagem" passava da borda do card.
       Aqui ele encolhe e quebra linha. `:global` porque o selo é o componente Selo. */
    .gs-plano-aviso :global(.sys-etiqueta) {
        flex-shrink: 1;
        max-width: 100%;
        white-space: normal;
        overflow-wrap: anywhere;
        text-align: left;
        border-radius: var(--sys-raio);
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
