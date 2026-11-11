<script lang="ts">
    /**
     * Matrizes agenda × evento da semana (segunda a domingo) do dia da matriz,
     * um dia embaixo do outro.
     *
     * Uma tabela por dia, com a leitura `programacao_matriz` e a grade
     * `TabelaMatriz`. É o conteúdo da matriz agenda × evento da Programação: o
     * card de qualquer dia vem de quem monta (`card`, que abre o evento naquele
     * dia) e o nome do dia escolhe o dia das ações da matriz.
     * As setas trocam a semana movendo o campo Dia.
     */
    import type { Snippet } from 'svelte';
    import { untrack } from 'svelte';
    import { operationApi } from '../../lib/api';
    import { chaveDoDia, DIAS_SEMANA_COMPLETOS, semanaDoDia, somarDias } from '../../lib/calendario';
    import { dataCurta } from '../../lib/datas';
    import type { ConfigApp } from '../../lib/mount';
    import Alerta from '../../lib/ui/Alerta.svelte';
    import TabelaMatriz from './TabelaMatriz.svelte';
    import { resumoDasLinhas, textoResumo } from './matriz';
    import type { EventoMatriz, LinhaMatriz, MatrizProgramacao } from './tipos';

    let {
        config,
        modalidadeid,
        agendaids,
        dia = $bindable(),
        versao = 0,
        card,
        marcados = $bindable([]),
    }: {
        config: ConfigApp;
        /** Modalidade de horário herdada pelas agendas (as colunas). */
        modalidadeid: number;
        /** Agendas selecionadas na Programação: as linhas. */
        agendaids: number[];
        /** Dia da matriz (`aaaa-mm-dd`): define a semana mostrada. */
        dia: string;
        /** Muda quando a programação é gravada: relê a semana. */
        versao?: number;
        /** Card do evento (linha, evento e a data do dia em `aaaa-mm-dd`). */
        card: Snippet<[LinhaMatriz, EventoMatriz, string]>;
        /**
         * Dias marcados (`aaaa-mm-dd`) para a replicação da modalidade: a
         * multiseleção vale entre semanas (o dia de outra semana continua marcado).
         */
        marcados?: string[];
    } = $props();

    // O snippet da tabela também se chama `card` e esconderia a prop: este nome
    // dá acesso ao card de quem monta dentro dele.
    let cardExterno = $derived(card);
    let semana = $derived(semanaDoDia(dia));
    // Chave da semana: trocar o dia dentro da mesma semana não relê os sete dias.
    let chaveSemana = $derived(semana.join(','));
    let matrizes = $state<(MatrizProgramacao | null)[]>([]);
    let carregando = $state(false);
    let erro = $state('');
    let requisicao = 0;
    // Filtro pela contagem da linha: vale para os sete dias da semana.
    let agendaFiltrada = $state<number | null>(null);

    // Só as agendas selecionadas: o serviço recorta as linhas (`agendaids`).
    function linhasDe(matriz: MatrizProgramacao | null): LinhaMatriz[] {
        return (matriz?.linhas ?? []).filter((linha) => agendaids.includes(linha.agendaid));
    }

    async function carregar(datas: string[], modalidade: number, ids: number[]): Promise<void> {
        const pedido = ++requisicao;
        erro = '';
        if (modalidade <= 0 || datas.length === 0 || ids.length === 0) {
            matrizes = [];
            carregando = false;
            return;
        }
        carregando = true;
        const respostas = await Promise.all(datas.map((data) =>
            operationApi<MatrizProgramacao>(config.apiUrl, config.sesskey, 'programacao_matriz',
                { modalidadeid: modalidade, data, agendaids: ids })));
        if (pedido !== requisicao) return;
        carregando = false;
        const falha = respostas.find((resposta) => !resposta.ok);
        if (falha && !falha.ok) {
            erro = falha.error;
        }
        matrizes = respostas.map((resposta) => (resposta.ok ? resposta : null));
    }

    $effect(() => {
        // Semana, modalidade, agendas ou gravação nova: relê os sete dias.
        const datas = chaveSemana === '' ? [] : chaveSemana.split(',');
        const modalidade = modalidadeid;
        const ids = agendaids.join(',');
        versao;
        untrack(() => void carregar(datas, modalidade, ids === '' ? [] : ids.split(',').map(Number)));
    });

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
        <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" disabled={carregando}
            onclick={() => (dia = somarDias(dia, 7))}>
            Próxima semana
        </button>
    </div>

    {#if erro}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {/if}

    {#if modalidadeid <= 0}
        <p class="sys-vazio">Defina a modalidade de horário das agendas para ver as matrizes da semana.</p>
    {:else if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando as matrizes da semana…</p>
    {:else}
        <div class="gs-matriz-semana-dias">
            {#each semana as data, indice (data)}
                {@const matriz = matrizes[indice] ?? null}
                {@const linhas = linhasDe(matriz)}
                {@const total = linhas.length > 0 ? resumoDasLinhas(linhas) : null}
                <section class="gs-matriz-semana-dia" class:gs-matriz-semana-atual={data === dia}
                    aria-labelledby={`gs-matriz-semana-${data}`}>
                    <h4 id={`gs-matriz-semana-${data}`} class="gs-matriz-semana-cabecalho">
                        <!-- Marca o dia para "Replicar modalidade" (vários dias de uma vez). -->
                        <input type="checkbox" class="gs-matriz-semana-marca" checked={marcados.includes(data)}
                            aria-label={`Marcar ${DIAS_SEMANA_COMPLETOS[indice]}, ${dataCurta(chaveDoDia(data))} para replicar a modalidade`}
                            onchange={(e) => (marcados = e.currentTarget.checked
                                ? [...marcados, data].sort()
                                : marcados.filter((item) => item !== data))} />
                        <button type="button" class="gs-matriz-semana-dia-botao" title="Escolher este dia para as ações da matriz"
                            aria-current={data === dia ? 'date' : undefined}
                            onclick={() => (dia = data)}>
                            {DIAS_SEMANA_COMPLETOS[indice]}, {dataCurta(chaveDoDia(data))}
                        </button>
                        {#if total}
                            <span class="sys-muted">· {textoResumo(total)}</span>
                        {/if}
                    </h4>
                    {#if !matriz || (matriz.slots.length === 0 && linhas.every((linha) => linha.avulsos.length === 0))}
                        <p class="sys-vazio">Sem tempos cadastrados na modalidade.</p>
                    {:else if !total || total.eventos === 0}
                        <p class="sys-muted">Nenhum evento das agendas selecionadas neste dia.</p>
                    {:else}
                        <TabelaMatriz slots={matriz.slots} {linhas} {agendaFiltrada}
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
    /* O dia aberto na matriz de cima ganha o realce do acento do kit. */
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
    /* O nome do dia é o botão que leva a matriz de cima para a data. */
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
