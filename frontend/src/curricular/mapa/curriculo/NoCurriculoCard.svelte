<script lang="ts">
    // Card de um nó do mapa do currículo (Svelte Flow). O card é um botão para
    // o teclado selecionar o nó; o arraste é do Svelte Flow (pointer events no
    // wrapper) e continua funcionando a partir do botão. As alças de vínculo só
    // aparecem quando a entidade tem pai ou filha na modalidade.
    import { Handle, Position, type NodeProps } from '@xyflow/svelte';
    import { filhosDe, paisDe, SIGLA_ENTIDADE, type NoCurriculoFlow } from './tipos';

    let { data }: NodeProps<NoCurriculoFlow> = $props();

    let no = $derived(data.no);
    let ativo = $derived(data.marcador.chave === data.no.chave);
    let recusado = $derived(data.marcador.recusados.includes(data.no.chave));
    let temEntrada = $derived(paisDe(no.entidade).length > 0);
    let temSaida = $derived(filhosDe(no.entidade).length > 0);
    // O vínculo mostra a carga horária junto da unidade didática.
    let meta = $derived(
        `${SIGLA_ENTIDADE[no.entidade]} · ${no.codigo || 'rascunho'}`
        + (no.entidade === 'vinculo' && no.cargahoraria ? ` · ${no.cargahoraria}h` : ''),
    );
</script>

<div class="gs-no {`gs-no-${no.entidade}`}"
    class:gs-no-ativo={ativo}
    class:gs-no-recusado={recusado}
    class:gs-no-rascunho={no.id === 0}>
    {#if temEntrada}
        <Handle type="target" position={Position.Left} class="gs-no-alca" />
    {/if}

    <button type="button" class="gs-no-titulo">
        <strong>{no.nome || 'Sem nome'}</strong>
        <span class="gs-no-meta">{meta}</span>
    </button>

    {#if temSaida}
        <Handle type="source" position={Position.Right} class="gs-no-alca" />
    {/if}
</div>

<style>
    .gs-no {
        position: relative;
        box-sizing: border-box;
        width: 180px;
        height: 60px;
        padding: 0.3rem 0.45rem;
        border: 1px solid var(--color-base-300);
        border-left: 4px solid var(--gs-no-cor, var(--color-base-300));
        border-radius: var(--sys-raio);
        background: var(--sys-superficie);
        box-shadow: var(--sys-sombra-card);
    }
    .gs-no-curriculo {
        --gs-no-cor: var(--color-primary);
    }
    .gs-no-vinculo {
        --gs-no-cor: var(--color-info);
    }
    .gs-no-modulo,
    .gs-no-periodo {
        --gs-no-cor: var(--color-accent);
    }
    .gs-no-avaliacao {
        --gs-no-cor: var(--color-warning);
    }
    .gs-no-avaliacao_tipo {
        --gs-no-cor: var(--color-success);
    }
    .gs-no-ativo {
        outline: 2px solid var(--color-accent);
        outline-offset: 2px;
    }
    .gs-no-recusado {
        border-color: var(--color-error);
    }
    .gs-no-rascunho {
        border-top-style: dashed;
        border-right-style: dashed;
        border-bottom-style: dashed;
    }
    .gs-no-titulo {
        display: grid;
        gap: 0.1rem;
        width: 100%;
        padding: 0;
        border: 0;
        background: none;
        color: inherit;
        font: inherit;
        text-align: left;
        cursor: grab;
    }
    .gs-no-titulo:focus-visible {
        outline: 2px solid var(--color-primary);
        outline-offset: 2px;
        border-radius: 2px;
    }
    .gs-no-titulo strong {
        font-size: 0.78rem;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
    .gs-no-meta {
        font-size: 0.66rem;
        color: var(--sys-muted);
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
    /* A alça é renderizada pelo Svelte Flow (fora do escopo do componente). */
    :global(.gs-no-alca) {
        width: 12px;
        height: 12px;
        border: 2px solid var(--sys-superficie);
        border-radius: 50%;
        background: var(--gs-no-cor, var(--sys-muted));
    }
</style>
