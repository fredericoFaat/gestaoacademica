<script lang="ts">
    /**
     * Dias da semana (segunda a domingo) do dia da matriz, para escolher o dia.
     *
     * Cada dia é um botão com a data e a quantidade de eventos; o escolhido fica
     * marcado (`aria-pressed`) e é o dia que a matriz mostra. As setas trocam a
     * semana mantendo o mesmo dia da semana. Usado pela matriz de seleção da
     * lista de presença e do diário de instrução.
     */
    import { DIAS_SEMANA_COMPLETOS, semanaDoDia, somarDias, chaveDoDia } from '../../lib/calendario';
    import { dataCurta, hojeInputData } from '../../lib/datas';

    let {
        dia = $bindable(),
        contagem,
        desabilitado = false,
    }: {
        /** Dia escolhido (`aaaa-mm-dd`). */
        dia: string;
        /** Eventos do dia (`aaaa-mm-dd`) nas agendas escolhidas. */
        contagem: (data: string) => number;
        desabilitado?: boolean;
    } = $props();

    let semana = $derived(semanaDoDia(dia));
    let hoje = hojeInputData();
    // Abreviação do dia: as três primeiras letras do nome completo.
    const curto = (indice: number) => DIAS_SEMANA_COMPLETOS[indice].slice(0, 3);
</script>

<div class="gs-semana" role="group" aria-label="Dias da semana da matriz">
    <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm gs-semana-seta"
        disabled={desabilitado} aria-label="Semana anterior" onclick={() => (dia = somarDias(dia, -7))}>
        ‹
    </button>
    <ul class="gs-semana-dias">
        {#each semana as data, indice (data)}
            {@const total = contagem(data)}
            <li>
                <button type="button" class="gs-semana-dia" class:gs-semana-dia-ativo={data === dia}
                    class:gs-semana-dia-hoje={data === hoje} class:gs-semana-dia-vazio={total === 0}
                    aria-pressed={data === dia} disabled={desabilitado}
                    aria-label={`${DIAS_SEMANA_COMPLETOS[indice]}, ${dataCurta(chaveDoDia(data))}, ${total} evento(s)${data === hoje ? ', hoje' : ''}`}
                    onclick={() => (dia = data)}>
                    <span class="gs-semana-nome">{curto(indice)}</span>
                    <span class="gs-semana-data">{dataCurta(chaveDoDia(data)).slice(0, 5)}</span>
                    <span class="gs-semana-total">{total} evento(s)</span>
                </button>
            </li>
        {/each}
    </ul>
    <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm gs-semana-seta"
        disabled={desabilitado} aria-label="Próxima semana" onclick={() => (dia = somarDias(dia, 7))}>
        ›
    </button>
</div>

<style>
    .gs-semana {
        display: flex;
        align-items: stretch;
        gap: 0.4rem;
        margin-bottom: 0.4rem;
    }
    .gs-semana-seta {
        align-self: center;
    }
    .gs-semana-dias {
        display: grid;
        grid-template-columns: repeat(7, minmax(4.5rem, 1fr));
        flex: 1;
        gap: 0.35rem;
        margin: 0;
        padding: 0;
        list-style: none;
        overflow-x: auto;
    }
    .gs-semana-dia {
        display: grid;
        justify-items: center;
        gap: 0.05rem;
        width: 100%;
        padding: 0.35rem 0.25rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-superficie);
        color: var(--sys-texto);
        font: inherit;
        cursor: pointer;
    }
    .gs-semana-dia:hover,
    .gs-semana-dia:focus-visible {
        border-color: var(--sys-acento);
    }
    /* Dia escolhido: o azul-marinho do kit, com texto claro (§6). */
    .gs-semana-dia-ativo {
        background: var(--sys-dark);
        border-color: var(--sys-dark);
        color: var(--color-primary-content);
    }
    /* Hoje ganha o anel azul-claro, como no calendário do mês. */
    .gs-semana-dia-hoje {
        box-shadow: 0 0 0 2px var(--sys-acento);
    }
    .gs-semana-dia-vazio:not(.gs-semana-dia-ativo) {
        color: var(--sys-muted);
    }
    .gs-semana-nome {
        font-size: 0.8rem;
        font-weight: 650;
    }
    .gs-semana-data {
        font-size: 0.85rem;
    }
    .gs-semana-total {
        font-size: 0.7rem;
        opacity: 0.85;
    }
</style>
