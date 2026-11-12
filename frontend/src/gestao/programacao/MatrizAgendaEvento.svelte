<script lang="ts">
    /**
     * Matriz agenda × evento — o bloco inteiro, compartilhado por Programação,
     * lista de presença e diário de instrução.
     *
     * Título com o dia e o resumo, modalidade de horário herdada da agenda,
     * campo **Dia**, ações opcionais e a tabela (`TabelaMatriz`). Quem monta
     * decide o que o card faz:
     *
     * - **Programação**: ações Detalhes/Novo evento/Replicar e card que abre o
     *   evento para edição/exclusão;
     * - **lista de presença e diário**: só seleção dos eventos já criados
     *   (`MatrizSelecaoEventos`), sem criar, editar ou excluir.
     *
     * O componente não lê a API: as linhas e os tempos chegam prontos.
     */
    import type { Snippet } from 'svelte';
    import { untrack } from 'svelte';
    import { dataCurta } from '../../lib/datas';
    import { chaveDoDia } from '../../lib/calendario';
    import Alerta from '../../lib/ui/Alerta.svelte';
    import TabelaMatriz from './TabelaMatriz.svelte';
    import { resumoDasLinhas, textoResumo } from './matriz';
    import type { EventoMatriz, LinhaMatriz, SlotMatriz } from './tipos';

    let {
        id,
        numero,
        dia = $bindable(),
        rotuloDia = '',
        aoAbrirDia,
        modalidades,
        descricao,
        slots,
        linhas,
        carregando = false,
        erro = '',
        aviso = '',
        nota = '',
        vazio,
        acoes,
        conteudo,
        card,
        children,
    }: {
        /** Prefixo dos ids do bloco (título e campo Dia). */
        id: string;
        /** Número do bloco no formulário (`gs-acesso-numero`), quando houver. */
        numero?: number;
        /** Dia da matriz em `aaaa-mm-dd`. */
        dia: string;
        /** Rótulo do dia no título; vazio = `dd/mm/aaaa` do campo Dia. */
        rotuloDia?: string;
        /** Com ele, o dia do título vira botão (Programação: abre o modal do dia). */
        aoAbrirDia?: () => void;
        /** Modalidades de horário herdadas pelas agendas (só leitura). */
        modalidades: string[];
        /** Texto de apoio sob o título; vazio, a matriz não o mostra. */
        descricao?: string;
        slots: SlotMatriz[];
        linhas: LinhaMatriz[];
        carregando?: boolean;
        erro?: string;
        /** Mensagem no lugar da tabela (ex.: modalidade sem tempos). */
        aviso?: string;
        /** Observação acima da tabela (ex.: dia sem evento nas agendas). */
        nota?: string;
        /** Mensagem quando não há linha no dia. */
        vazio: string;
        /** Botões à direita do campo Dia (Programação). */
        acoes?: Snippet;
        /**
         * Substitui a tabela de um dia pelas matrizes da semana, um dia embaixo do
         * outro (`GradeSemana`: Programação, lista de presença e diário). Sem ele,
         * a tabela do dia escolhido.
         */
        conteudo?: Snippet;
        card: Snippet<[LinhaMatriz, EventoMatriz]>;
        /** Conteúdo depois da tabela (eventos selecionados, opções...). */
        children?: Snippet;
    } = $props();

    // A contagem da linha filtra a tabela pela agenda; outro dia (ou a agenda
    // que saiu das linhas) tira o filtro.
    let agendaFiltrada = $state<number | null>(null);
    $effect(() => {
        dia;
        untrack(() => (agendaFiltrada = null));
    });
    // Filtro só vale enquanto a agenda está nas linhas lidas.
    let filtro = $derived(agendaFiltrada !== null && linhas.some((linha) => linha.agendaid === agendaFiltrada)
        ? agendaFiltrada
        : null);

    let rotulo = $derived(rotuloDia || (chaveDoDia(dia) > 0 ? dataCurta(chaveDoDia(dia)) : 'sem dia escolhido'));
    let resumo = $derived(linhas.length > 0 ? textoResumo(resumoDasLinhas(linhas)) : '');
</script>

<fieldset class="gs-acesso-bloco gs-matriz-bloco" aria-labelledby={`${id}-titulo`}>
    <legend class="gs-acesso-legenda" id={`${id}-titulo`}>
        {#if numero}
            <span class="gs-acesso-numero" aria-hidden="true">{numero}</span>
        {/if}
        Matriz agenda × evento
        {#if aoAbrirDia}
            <button type="button" class="sys-botao sys-botao-fantasma sys-botao-sm"
                disabled={carregando} title="Abrir o dia" onclick={aoAbrirDia}>
                {rotulo}
            </button>
        {:else}
            <strong class="gs-matriz-dia">{rotulo}</strong>
        {/if}
        {#if resumo}
            <span class="sys-muted">· {resumo}</span>
        {/if}
    </legend>
    {#if descricao}
        <p class="sys-muted">{descricao}</p>
    {/if}

    <div class="gs-matriz-filtros">
        <div>
            <span class="sys-label">Modalidade de horário (herdada da agenda)</span>
            <p class="gs-matriz-modalidade">
                <strong>{modalidades.length > 0 ? modalidades.join(', ') : 'Nenhuma'}</strong>
            </p>
        </div>
        <div>
            <label class="sys-label" for={`${id}-data`}>Dia</label>
            <input id={`${id}-data`} class="sys-campo" type="date" bind:value={dia} />
        </div>
        {@render acoes?.()}
    </div>

    {#if erro}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {/if}

    {#if conteudo}
        {@render conteudo()}
    {:else if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando a matriz…</p>
    {:else if aviso}
        <p class="sys-vazio">{aviso}</p>
    {:else if linhas.length === 0}
        {#if !erro}
            <p class="sys-vazio">{vazio}</p>
        {/if}
    {:else}
        {#if nota}
            <p class="sys-muted" role="status">{nota}</p>
        {/if}
        <TabelaMatriz {slots} {linhas} {card} agendaFiltrada={filtro}
            rotulo={`Matriz agenda × evento em ${rotulo}`}
            aoFiltrar={(agendaid) => (agendaFiltrada = agendaid)} />
    {/if}

    {@render children?.()}
</fieldset>

<style>
    .gs-matriz-dia {
        margin-left: 0.35rem;
    }
</style>
