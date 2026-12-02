<script lang="ts">
    /**
     * Desenho da matriz agenda × evento da semana (segunda a domingo), um dia
     * embaixo do outro — compartilhado pela Programação (`MatrizSemana`) e pela
     * lista de presença e pelo diário de instrução (`MatrizSelecaoEventos`).
     *
     * Desenho do `Painel de Programação.png`: barra com as ferramentas de quem
     * monta (o filtro da Programação) à esquerda, o período da semana no centro
     * (setas e o seletor de data) e Semana anterior/Próxima semana à direita; cada
     * dia é um cartão **recolhível** com o nome, a data e as contagens — com
     * `recolhidos` (todas as telas hoje) todos começam fechados; sem ele, o dia com evento abre. O dia vazio mostra "Nenhum evento
     * programado".
     *
     * Não lê a API: cada dia chega com os tempos e as linhas prontos. Quem monta
     * decide o card (editar o evento na Programação, selecionar na lista), se os
     * dias podem ser marcados (`marcavel`, a replicação da modalidade) e as ações
     * de cada dia (`acoesDia`). Abrir um dia também o escolhe (`dia`, realçado).
     */
    import type { Snippet } from 'svelte';
    import {
        CalendarMonthOutline, CalendarWeekOutline, ChevronDownOutline, ChevronLeftOutline,
        ChevronRightOutline, BookOpenOutline,
    } from 'flowbite-svelte-icons';
    import { DIAS_SEMANA_COMPLETOS, chaveDoDia, semanaDoDia, somarDias } from '../../lib/calendario';
    import { dataCurta } from '../../lib/datas';
    import Alerta from '../../lib/ui/Alerta.svelte';
    import TabelaMatriz from './TabelaMatriz.svelte';
    import { resumoDasLinhas, rotuloPeriodo } from './matriz';
    import type { DiaGrade, EventoMatriz, LinhaMatriz } from './tipos';

    let {
        dia = $bindable(),
        dias,
        carregando = false,
        erro = '',
        aviso = '',
        marcavel = false,
        recolhidos = false,
        marcados = $bindable([]),
        bloqueados = [],
        motivoBloqueio = '',
        tituloDia = 'Abrir ou recolher o dia (escolhe o dia das ações da matriz)',
        motivoMarca = 'para replicar a modalidade',
        ferramentas,
        acoesDia,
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
        /** Todos os dias começam recolhidos, mesmo com evento (Programação, lista de presença e diários). */
        recolhidos?: boolean;
        marcados?: string[];
        /** Dias que não podem ser marcados (ex.: já com diário de rotina), com o motivo. */
        bloqueados?: string[];
        motivoBloqueio?: string;
        /** Dica do botão com o nome do dia. */
        tituloDia?: string;
        /** Fim do nome acessível da caixa do dia ("Marcar segunda, 01/03 …"). */
        motivoMarca?: string;
        /** Controles à esquerda do período (o filtro da Programação). */
        ferramentas?: Snippet;
        /** Ações à direita do cabeçalho de cada dia (`aaaa-mm-dd`). */
        acoesDia?: Snippet<[string]>;
        /** Card do evento (linha, evento e a data do dia em `aaaa-mm-dd`). */
        card: Snippet<[LinhaMatriz, EventoMatriz, string]>;
    } = $props();

    // O snippet da tabela também se chama `card`: este nome dá acesso ao de fora.
    let cardExterno = $derived(card);
    let semana = $derived(semanaDoDia(dia));
    let diaPorData = $derived(new Map(dias.map((item) => [item.data, item])));
    // Filtro pela contagem da linha: vale para os sete dias da semana.
    let agendaFiltrada = $state<number | null>(null);
    // Dias abertos ou recolhidos pelo usuário; sem escolha, o dia com evento abre.
    let abertos = $state<Record<string, boolean>>({});
    let seletorData = $state<HTMLInputElement | undefined>();

    let periodo = $derived(rotuloPeriodo(semana));

    function aberto(data: string, temEventos: boolean): boolean {
        return abertos[data] ?? (!recolhidos && temEventos);
    }

    function alternar(data: string, temEventos: boolean): void {
        abertos = { ...abertos, [data]: !aberto(data, temEventos) };
        dia = data;
    }

    function abrirSeletor(): void {
        try {
            seletorData?.showPicker();
        } catch {
            seletorData?.focus();
        }
    }
</script>

<div class="gs-matriz-semana">
    <div class="gs-matriz-semana-navegacao">
        <div class="gs-matriz-semana-ferramentas">
            {@render ferramentas?.()}
        </div>
        <div class="gs-matriz-semana-periodo" role="group" aria-label="Semana da matriz">
            <button type="button" class="gs-matriz-seta" aria-label="Semana anterior" disabled={carregando}
                onclick={() => (dia = somarDias(dia, -7))}>
                <ChevronLeftOutline />
            </button>
            <span class="gs-matriz-periodo-escolha">
                <button type="button" class="gs-matriz-periodo-botao" title="Escolher a data"
                    onclick={abrirSeletor}>
                    <CalendarMonthOutline />
                    <strong>{periodo}</strong>
                    <ChevronDownOutline />
                </button>
                <input bind:this={seletorData} type="date" class="gs-matriz-periodo-data" tabindex="-1"
                    aria-label="Data da semana" bind:value={dia} />
            </span>
            <button type="button" class="gs-matriz-seta" aria-label="Próxima semana" disabled={carregando}
                onclick={() => (dia = somarDias(dia, 7))}>
                <ChevronRightOutline />
            </button>
        </div>
        <div class="gs-matriz-semana-botoes">
            {#if marcavel}
                <button type="button" class="sys-botao sys-botao-fantasma sys-botao-sm" disabled={carregando}
                    onclick={() => (marcados = [...new Set([...marcados, ...semana.filter((d) => !bloqueados.includes(d))])].sort())}>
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
                onclick={() => (dia = somarDias(dia, -7))}>
                Semana anterior
            </button>
            <button type="button" class="sys-botao sys-botao-primario sys-botao-sm" disabled={carregando}
                onclick={() => (dia = somarDias(dia, 7))}>
                Próxima semana
            </button>
        </div>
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
                {@const total = resumoDasLinhas(linhas)}
                {@const semTempos = !doDia || (doDia.slots.length === 0 && linhas.every((linha) => linha.avulsos.length === 0))}
                {@const temEventos = total.eventos > 0}
                {@const estaAberto = aberto(data, temEventos)}
                {@const nomeDia = `${DIAS_SEMANA_COMPLETOS[indice]}, ${dataCurta(chaveDoDia(data))}`}
                <section class="gs-matriz-semana-dia" class:gs-matriz-semana-atual={data === dia}
                    class:gs-matriz-semana-vazio={!temEventos}
                    aria-labelledby={`gs-matriz-semana-${data}`}>
                    <div class="gs-matriz-semana-cabecalho">
                        {#if marcavel}
                            <!-- Marca o dia para "Replicar modalidade" (vários dias de uma vez). -->
                            <input type="checkbox" class="gs-matriz-semana-marca" checked={marcados.includes(data)}
                                disabled={bloqueados.includes(data) && !marcados.includes(data)}
                                title={bloqueados.includes(data) ? motivoBloqueio : undefined}
                                aria-label={`Marcar ${nomeDia} ${motivoMarca}${bloqueados.includes(data) && motivoBloqueio ? ` (${motivoBloqueio})` : ''}`}
                                onchange={(e) => (marcados = e.currentTarget.checked
                                    ? [...marcados, data].sort()
                                    : marcados.filter((item) => item !== data))} />
                        {/if}
                        <h4 class="gs-matriz-semana-titulo">
                            <button type="button" id={`gs-matriz-semana-${data}`} class="gs-matriz-semana-dia-botao"
                                title={tituloDia} aria-expanded={estaAberto}
                                aria-current={data === dia ? 'date' : undefined}
                                onclick={() => alternar(data, temEventos)}>
                                <span class="gs-matriz-semana-seta" class:gs-matriz-semana-seta-aberta={estaAberto}>
                                    <ChevronRightOutline />
                                </span>
                                <span class="gs-matriz-semana-icone"><CalendarWeekOutline /></span>
                                {nomeDia}
                            </button>
                        </h4>
                        <span class="gs-matriz-semana-contagens">
                            <span class="gs-matriz-chip"><CalendarMonthOutline /> {total.eventos} evento(s)</span>
                            <span class="gs-matriz-chip"><BookOpenOutline /> {total.unidades} unidade(s)</span>
                            {#if total.avulsos > 0}
                                <span class="gs-matriz-chip">{total.avulsos} fora da modalidade</span>
                            {/if}
                        </span>
                        <span class="gs-matriz-semana-direita">
                            {#if !temEventos && !estaAberto}
                                <span class="gs-matriz-semana-nenhum">
                                    <CalendarMonthOutline /> Nenhum evento programado
                                </span>
                            {/if}
                            {@render acoesDia?.(data)}
                        </span>
                    </div>
                    {#if estaAberto}
                        {#if semTempos}
                            <p class="sys-vazio">Sem tempos cadastrados na modalidade.</p>
                        {:else if !temEventos}
                            <p class="sys-muted">Nenhum evento das agendas selecionadas neste dia.</p>
                        {:else}
                            <TabelaMatriz slots={doDia?.slots ?? []} {linhas} {agendaFiltrada}
                                rotulo={`Matriz agenda × evento de ${nomeDia}`}
                                aoFiltrar={(agendaid) => (agendaFiltrada = agendaid)}>
                                {#snippet card(linha: LinhaMatriz, evento: EventoMatriz)}
                                    {@render cardExterno(linha, evento, data)}
                                {/snippet}
                            </TabelaMatriz>
                        {/if}
                    {/if}
                </section>
            {/each}
        </div>
    {/if}
</div>

<style>
    .gs-matriz-semana {
        display: grid;
        gap: 0.75rem;
        min-width: 0;
    }
    /* Barra da semana: ferramentas | período | botões (empilha em tela estreita). */
    /* Flex com quebra: na grade de três colunas os botões da direita (com
       "Marcar a semana") não cabiam na coluna e passavam da borda do card. */
    .gs-matriz-semana-navegacao {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.6rem;
        min-width: 0;
    }
    .gs-matriz-semana-ferramentas {
        flex: 1 1 14rem;
        min-width: 0;
    }
    .gs-matriz-semana-ferramentas:empty {
        display: none;
    }
    .gs-matriz-semana-botoes {
        display: flex;
        flex-wrap: wrap;
        justify-content: flex-end;
        gap: 0.5rem;
        min-width: 0;
    }
    .gs-matriz-semana-periodo {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        min-width: 0;
    }
    .gs-matriz-seta {
        display: grid;
        place-items: center;
        width: 2rem;
        height: 2rem;
        padding: 0;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-superficie);
        color: var(--sys-brand);
        cursor: pointer;
    }
    .gs-matriz-seta:disabled {
        cursor: not-allowed;
    }
    .gs-matriz-seta :global(svg),
    .gs-matriz-periodo-botao :global(svg) {
        width: 1.1rem;
        height: 1.1rem;
    }
    .gs-matriz-periodo-escolha {
        position: relative;
    }
    .gs-matriz-periodo-botao {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        padding: 0.25rem 0.4rem;
        border: 0;
        background: none;
        color: var(--sys-texto);
        font: inherit;
        font-size: 1.15rem;
        cursor: pointer;
        white-space: nowrap;
    }
    .gs-matriz-periodo-botao :global(svg:first-child) {
        color: var(--sys-brand);
    }
    /* O campo nativo fica sob o botão: só o calendário dele aparece (showPicker). */
    .gs-matriz-periodo-data {
        position: absolute;
        inset: auto 0 0 0;
        width: 100%;
        height: 1px;
        opacity: 0;
        pointer-events: none;
    }
    .gs-matriz-semana-dias {
        display: grid;
        gap: 0.6rem;
    }
    .gs-matriz-semana-dia {
        display: grid;
        gap: 0.5rem;
        min-width: 0;
        padding: 0.55rem 0.75rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-superficie);
    }
    .gs-matriz-semana-vazio {
        padding-block: 0.35rem;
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
        align-items: center;
        gap: 0.5rem 0.75rem;
    }
    .gs-matriz-semana-titulo {
        margin: 0;
        font-size: 1rem;
    }
    /* O nome do dia abre/recolhe o cartão e escolhe o dia das ações. */
    .gs-matriz-semana-dia-botao {
        display: inline-flex;
        align-items: center;
        gap: 0.45rem;
        padding: 0;
        border: 0;
        background: none;
        color: var(--sys-texto);
        font: inherit;
        font-weight: 700;
        cursor: pointer;
    }
    .gs-matriz-semana-dia-botao:focus-visible {
        outline: 2px solid var(--sys-acento);
        outline-offset: 2px;
    }
    .gs-matriz-semana-seta,
    .gs-matriz-semana-icone {
        display: inline-grid;
        color: var(--sys-brand);
    }
    .gs-matriz-semana-seta :global(svg),
    .gs-matriz-semana-icone :global(svg) {
        width: 1.1rem;
        height: 1.1rem;
    }
    .gs-matriz-semana-seta {
        transition: transform 0.15s ease;
    }
    .gs-matriz-semana-seta-aberta {
        transform: rotate(90deg);
    }
    @media (prefers-reduced-motion: reduce) {
        .gs-matriz-semana-seta {
            transition: none;
        }
    }
    .gs-matriz-semana-contagens {
        display: inline-flex;
        flex-wrap: wrap;
        gap: 0.4rem;
    }
    .gs-matriz-chip {
        display: inline-flex;
        align-items: center;
        gap: 0.3rem;
        padding: 0.15rem 0.55rem;
        border: 1px solid var(--color-base-300);
        border-radius: 999px;
        background: var(--sys-fundo-subtil);
        font-size: 0.78rem;
        color: var(--sys-texto);
    }
    .gs-matriz-chip :global(svg),
    .gs-matriz-semana-nenhum :global(svg) {
        width: 0.9rem;
        height: 0.9rem;
    }
    .gs-matriz-semana-direita {
        display: inline-flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.5rem;
        margin-left: auto;
    }
    .gs-matriz-semana-nenhum {
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
        font-size: 0.82rem;
        color: var(--sys-muted);
    }
    @media (max-width: 900px) {
        .gs-matriz-semana-navegacao {
            justify-content: center;
        }
        .gs-matriz-semana-periodo {
            justify-content: center;
        }
        .gs-matriz-semana-botoes {
            justify-content: center;
        }
    }
</style>
