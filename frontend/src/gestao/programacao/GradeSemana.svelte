<script lang="ts">
    /**
     * Desenho da matriz agenda × evento da semana (segunda a domingo), um dia
     * embaixo do outro — compartilhado pela Programação (`MatrizSemana`) e pela
     * lista de presença e pelo diário de instrução (`MatrizSelecaoEventos`).
     *
     * Não lê a API: cada dia chega com os tempos e as linhas prontos. Quem monta
     * decide o card (editar o evento na Programação, selecionar na lista) e se os
     * dias podem ser marcados (`marcavel`, a replicação da modalidade, só da
     * Programação). As setas trocam a semana movendo o `dia`; o nome do dia
     * escolhe o dia da matriz (realçado).
     */
    import type { Snippet } from 'svelte';
    import { DIAS_SEMANA_COMPLETOS, chaveDoDia, semanaDoDia, somarDias } from '../../lib/calendario';
    import { dataCurta } from '../../lib/datas';
    import Alerta from '../../lib/ui/Alerta.svelte';
    import TabelaMatriz from './TabelaMatriz.svelte';
    import { resumoDasLinhas, textoResumo } from './matriz';
    import type { DiaGrade, EventoMatriz, LinhaMatriz } from './tipos';

    let {
        dia = $bindable(),
        dias,
        carregando = false,
        erro = '',
        aviso = '',
        marcavel = false,
        marcados = $bindable([]),
        tituloDia = 'Escolher este dia para as ações da matriz',
        motivoMarca = 'para replicar a modalidade',
        card,
    }: {
        /** Dia da matriz (`aaaa-mm-dd`): define a semana mostrada. */
        dia: string;
        /** Os dias lidos, por data (dia ausente = sem tempos). */
        dias: DiaGrade[];
        carregando?: boolean;
        erro?: string;
        /** Mensagem no lugar dos dias (ex.: sem modalidade de horário). */
        aviso?: string;
        /** Caixa por dia para marcar vários dias (replicação da Programação). */
        marcavel?: boolean;
        marcados?: string[];
        /** Dica do botão com o nome do dia. */
        tituloDia?: string;
        /** Fim do nome acessível da caixa do dia ("Marcar segunda, 01/03 …"). */
        motivoMarca?: string;
        /** Card do evento (linha, evento e a data do dia em `aaaa-mm-dd`). */
        card: Snippet<[LinhaMatriz, EventoMatriz, string]>;
    } = $props();

    // O snippet da tabela também se chama `card`: este nome dá acesso ao de fora.
    let cardExterno = $derived(card);
    let semana = $derived(semanaDoDia(dia));
    let diaPorData = $derived(new Map(dias.map((item) => [item.data, item])));
    // Filtro pela contagem da linha: vale para os sete dias da semana.
    let agendaFiltrada = $state<number | null>(null);

    let rotuloSemana = $derived(semana.length === 7
        ? `${dataCurta(chaveDoDia(semana[0]))} a ${dataCurta(chaveDoDia(semana[6]))}`
        : '');
</script>

<div class="gs-matriz-semana">
    <div class="gs-matriz-semana-navegacao">
        <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" disabled={carregando}
            onclick={() => (dia = somarDias(dia, -7))}>
            Semana anterior
        </button>
        <span class="gs-matriz-semana-periodo">{rotuloSemana}</span>
        {#if marcavel}
            <button type="button" class="sys-botao sys-botao-fantasma sys-botao-sm" disabled={carregando}
                onclick={() => (marcados = [...new Set([...marcados, ...semana])].sort())}>
                Marcar a semana
            </button>
            {#if marcados.length > 0}
                <button type="button" class="sys-botao sys-botao-fantasma sys-botao-sm"
                    onclick={() => (marcados = [])}>
                    Desmarcar {marcados.length} dia(s)
                </button>
            {/if}
        {/if}
        <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" disabled={carregando}
            onclick={() => (dia = somarDias(dia, 7))}>
            Próxima semana
        </button>
    </div>

    {#if erro}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {/if}

    {#if aviso}
        <p class="sys-vazio">{aviso}</p>
    {:else if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando as matrizes da semana…</p>
    {:else}
        <div class="gs-matriz-semana-dias">
            {#each semana as data, indice (data)}
                {@const doDia = diaPorData.get(data)}
                {@const linhas = doDia?.linhas ?? []}
                {@const total = linhas.length > 0 ? resumoDasLinhas(linhas) : null}
                <section class="gs-matriz-semana-dia" class:gs-matriz-semana-atual={data === dia}
                    aria-labelledby={`gs-matriz-semana-${data}`}>
                    <h4 id={`gs-matriz-semana-${data}`} class="gs-matriz-semana-cabecalho">
                        {#if marcavel}
                            <!-- Marca o dia para "Replicar modalidade" (vários dias de uma vez). -->
                            <input type="checkbox" class="gs-matriz-semana-marca" checked={marcados.includes(data)}
                                aria-label={`Marcar ${DIAS_SEMANA_COMPLETOS[indice]}, ${dataCurta(chaveDoDia(data))} ${motivoMarca}`}
                                onchange={(e) => (marcados = e.currentTarget.checked
                                    ? [...marcados, data].sort()
                                    : marcados.filter((item) => item !== data))} />
                        {/if}
                        <button type="button" class="gs-matriz-semana-dia-botao" title={tituloDia}
                            aria-current={data === dia ? 'date' : undefined}
                            onclick={() => (dia = data)}>
                            {DIAS_SEMANA_COMPLETOS[indice]}, {dataCurta(chaveDoDia(data))}
                        </button>
                        {#if total}
                            <span class="sys-muted">· {textoResumo(total)}</span>
                        {/if}
                    </h4>
                    {#if !doDia || (doDia.slots.length === 0 && linhas.every((linha) => linha.avulsos.length === 0))}
                        <p class="sys-vazio">Sem tempos cadastrados na modalidade.</p>
                    {:else if !total || total.eventos === 0}
                        <p class="sys-muted">Nenhum evento das agendas selecionadas neste dia.</p>
                    {:else}
                        <TabelaMatriz slots={doDia.slots} {linhas} {agendaFiltrada}
                            rotulo={`Matriz agenda × evento de ${DIAS_SEMANA_COMPLETOS[indice]}, ${dataCurta(chaveDoDia(data))}`}
                            aoFiltrar={(agendaid) => (agendaFiltrada = agendaid)}>
                            {#snippet card(linha: LinhaMatriz, evento: EventoMatriz)}
                                {@render cardExterno(linha, evento, data)}
                            {/snippet}
                        </TabelaMatriz>
                    {/if}
                </section>
            {/each}
        </div>
    {/if}
</div>

<style>
    .gs-matriz-semana-periodo {
        font-weight: 650;
    }
    .gs-matriz-semana-navegacao {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.6rem;
        margin-bottom: 0.4rem;
    }
    .gs-matriz-semana-dias {
        display: grid;
        gap: 1rem;
    }
    .gs-matriz-semana-dia {
        display: grid;
        gap: 0.4rem;
        padding: 0.6rem 0.75rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-superficie);
    }
    /* O dia escolhido na matriz ganha o realce do acento do kit. */
    .gs-matriz-semana-atual {
        border-color: var(--sys-acento);
        box-shadow: 0 0 0 1px var(--sys-acento);
    }
    .gs-matriz-semana-marca {
        width: 1rem;
        height: 1rem;
        margin: 0;
        accent-color: var(--sys-brand);
    }
    .gs-matriz-semana-cabecalho {
        display: flex;
        flex-wrap: wrap;
        align-items: baseline;
        gap: 0.35rem;
        margin: 0;
        font-size: 0.95rem;
    }
    /* O nome do dia é o botão que leva a matriz para a data. */
    .gs-matriz-semana-dia-botao {
        padding: 0;
        border: 0;
        background: none;
        color: var(--sys-brand);
        font: inherit;
        font-weight: 650;
        cursor: pointer;
        text-decoration: underline dotted;
    }
</style>
