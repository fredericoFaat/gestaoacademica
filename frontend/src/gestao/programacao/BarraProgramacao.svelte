<script lang="ts">
    /**
     * Barra superior das telas com a matriz agenda × evento da semana — o desenho
     * do `Painel de Programação.png`, compartilhado pela **Programação**, pela
     * **lista de presença** e pelo **diário de aprendizagem**: Curso (com ícone),
     * Agendas (seletor múltiplo com os chips das escolhidas), os indicadores da
     * semana (agendas, eventos e unidades) e a ação principal da tela (`acao`,
     * o Novo evento da Programação).
     *
     * Não lê a API: o curso é do formulário (`aoCurso`) e os indicadores chegam
     * prontos da matriz da semana.
     */
    import type { Snippet } from 'svelte';
    import { BuildingOutline, CalendarMonthOutline, LayersOutline, SchoolOutline } from 'flowbite-svelte-icons';
    import MultiSelect from '../../lib/MultiSelect.svelte';
    import type { ResumoEventos } from './matriz';

    let {
        id,
        cursoFiltro,
        cursos,
        aoCurso,
        opcoesAgendas,
        agendaids = $bindable([]),
        rotuloAgendas = 'Agendas',
        resumo,
        acao,
        children,
        ocultarDica = false,
    }: {
        /** Prefixo dos ids (o campo do curso é `${id}-curso`). */
        id: string;
        /** Curso escolhido: 0 = nenhum, -1 = agendas sem curso. */
        cursoFiltro: number;
        cursos: { id: number; nome: string }[];
        aoCurso: (valor: number) => void;
        opcoesAgendas: { id: number; nome: string }[];
        agendaids?: number[];
        rotuloAgendas?: string;
        /** Totais da semana (já com o filtro da matriz). */
        resumo: ResumoEventos;
        /** Ação principal à direita dos indicadores. */
        acao?: Snippet;
        /** Avisos abaixo do curso (ex.: nenhum curso disponível). */
        children?: Snippet;
        /** Esconde "Escolha o curso para ver as agendas." (diário de aprendizagem). */
        ocultarDica?: boolean;
    } = $props();
</script>

<div class="gs-prog-topo">
    <div class="gs-prog-campo">
        <label class="sys-label" for={`${id}-curso`}>Curso</label>
        <span class="gs-prog-campo-icone">
            <SchoolOutline />
            <select id={`${id}-curso`} class="sys-campo" value={cursoFiltro}
                onchange={(evento) => aoCurso(Number(evento.currentTarget.value))}>
                <option value={0}>Selecione o curso…</option>
                <option value={-1}>Sem curso</option>
                {#each cursos as curso (curso.id)}
                    <option value={curso.id}>{curso.nome}</option>
                {/each}
            </select>
        </span>
        {@render children?.()}
    </div>
    <div class="gs-prog-campo">
        {#if cursoFiltro !== 0}
            <MultiSelect rotulo={rotuloAgendas} opcoes={opcoesAgendas}
                bind:selecionados={agendaids} textoVazio="Nenhuma agenda para este curso." />
        {:else}
            <span class="sys-label">{rotuloAgendas}</span>
            {#if !ocultarDica}
                <p class="sys-muted gs-prog-dica">Escolha o curso para ver as agendas.</p>
            {/if}
        {/if}
    </div>
    <div class="gs-prog-lado">
        <ul class="gs-prog-kpis" aria-label="Indicadores da semana">
            <li><CalendarMonthOutline /><span><strong>{agendaids.length}</strong> agendas</span></li>
            <li><LayersOutline /><span><strong>{resumo.eventos}</strong> eventos</span></li>
            <li><BuildingOutline /><span><strong>{resumo.unidades}</strong> unidades</span></li>
        </ul>
        {@render acao?.()}
    </div>
</div>

<style>
    /* Flex com quebra (não grade com coluna `auto`): os indicadores e a ação
       descem de linha em vez de empurrar os campos para fora do card. */
    .gs-prog-topo {
        display: flex;
        flex-wrap: wrap;
        align-items: flex-start;
        gap: 0.75rem 1rem;
        min-width: 0;
    }
    .gs-prog-campo {
        display: grid;
        flex: 1 1 16rem;
        gap: 0.25rem;
        min-width: 0;
    }
    .gs-prog-campo-icone {
        position: relative;
        display: block;
    }
    .gs-prog-campo-icone :global(svg) {
        position: absolute;
        top: 50%;
        left: 0.6rem;
        width: 1.1rem;
        height: 1.1rem;
        color: var(--sys-muted);
        transform: translateY(-50%);
        pointer-events: none;
    }
    .gs-prog-campo-icone select {
        width: 100%;
        padding-left: 2.1rem;
    }
    .gs-prog-dica {
        margin: 0.35rem 0 0;
    }
    .gs-prog-lado {
        display: flex;
        flex: 0 1 auto;
        flex-wrap: wrap;
        align-items: center;
        justify-content: flex-end;
        gap: 0.6rem;
        min-width: 0;
        max-width: 100%;
        padding-left: 1rem;
        border-left: 1px solid var(--color-base-300);
        align-self: stretch;
    }
    .gs-prog-kpis {
        display: flex;
        flex-wrap: wrap;
        gap: 0.5rem;
        margin: 0;
        padding: 0;
        list-style: none;
    }
    .gs-prog-kpis li {
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
        min-width: 0;
        padding: 0.45rem 0.7rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-superficie);
        box-shadow: var(--sys-sombra-card);
    }
    .gs-prog-kpis li :global(svg) {
        width: 1.5rem;
        height: 1.5rem;
        color: var(--sys-brand);
        flex-shrink: 0;
    }
    .gs-prog-kpis span {
        display: grid;
        font-size: 0.78rem;
        line-height: 1.15;
        color: var(--sys-muted);
    }
    .gs-prog-kpis strong {
        font-size: 1.2rem;
        color: var(--sys-texto);
    }
    @media (max-width: 900px) {
        .gs-prog-lado {
            justify-content: flex-start;
            padding-left: 0;
            border-left: 0;
        }
    }
</style>
