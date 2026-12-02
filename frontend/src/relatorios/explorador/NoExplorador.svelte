<script lang="ts">
    import Selo from '../../lib/ui/Selo.svelte';
    // Card de um nó do Explorador de competências (Svelte Flow). Somente leitura:
    // o clique seleciona o nó no painel e o botão Expandir pede os vizinhos ao
    // backend. O card segue o desenho dos nós do Design de unidade didática
    // (borda lateral pela cor do tipo), com o selo Te/Pr e o código.
    import { Handle, Position, type NodeProps } from '@xyflow/svelte';
    import type { NoExploradorFlow } from './types';

    let { data }: NodeProps<NoExploradorFlow> = $props();

    let no = $derived(data.no);
</script>

<div class="gs-explorador-no {`gs-explorador-no-${no.tipo}`}"
    class:gs-explorador-no-ativo={data.selecionado}>
    <!-- Alças dos dois lados: a aresta usa a da direita na origem e a da
         esquerda no destino quando o destino está à direita, e o inverso quando
         está à esquerda (o Explorador tem ligações nos dois sentidos). -->
    <Handle type="target" id="te" position={Position.Left} class="gs-explorador-alca" />
    <Handle type="source" id="se" position={Position.Left} class="gs-explorador-alca" />

    <button type="button" class="gs-explorador-titulo" onclick={() => data.aoSelecionar(no.chave)}>
        <span class="gs-explorador-tipo">{no.rotulo}</span>
        <strong>{no.nome || 'Sem nome'}</strong>
        <span class="gs-explorador-meta">
            {no.codigo || 'sem título'}{no.meta ? ` · ${no.meta}` : ''}
        </span>
        {#if no.selos.length > 0}
            <span class="gs-explorador-selos">
                {#each no.selos as selo (selo)}
                    <Selo tom="neutro" classe="gs-explorador-selo">{selo}</Selo>
                {/each}
            </span>
        {/if}
    </button>

    {#if no.expansivel && !no.expandido}
        <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs gs-explorador-expandir"
            onclick={() => data.aoExpandir(no)} disabled={data.expandindo}
            aria-label={`Expandir ${no.nome}`}>
            {data.expandindo ? 'Abrindo…' : 'Expandir'}
        </button>
    {/if}

    <Handle type="source" id="sd" position={Position.Right} class="gs-explorador-alca" />
    <Handle type="target" id="td" position={Position.Right} class="gs-explorador-alca" />
</div>

<style>
    .gs-explorador-no {
        position: relative;
        box-sizing: border-box;
        width: 210px;
        padding: 0.45rem 0.55rem 0.5rem;
        border: 1px solid var(--color-base-300);
        border-left: 4px solid var(--gs-explorador-cor, var(--color-base-300));
        border-radius: var(--sys-raio);
        background: var(--sys-superficie);
        box-shadow: var(--sys-sombra-card);
    }
    .gs-explorador-no-curso {
        --gs-explorador-cor: var(--sys-brand);
    }
    .gs-explorador-no-curriculo {
        --gs-explorador-cor: var(--color-info);
    }
    .gs-explorador-no-unidade {
        --gs-explorador-cor: var(--color-primary);
    }
    .gs-explorador-no-ementa {
        --gs-explorador-cor: var(--color-accent);
    }
    .gs-explorador-no-conteudo {
        --gs-explorador-cor: var(--color-warning);
    }
    .gs-explorador-no-competencia {
        --gs-explorador-cor: var(--color-success);
    }
    .gs-explorador-no-perfil {
        /* O tema não define `--color-secondary`: o token do kit mantém a cor do
           nó do perfil em vez de cair no neutro do fallback. */
        --gs-explorador-cor: var(--sys-brand-darker);
    }
    .gs-explorador-no-contexto,
    .gs-explorador-no-ocupacao {
        --gs-explorador-cor: var(--sys-muted);
    }
    .gs-explorador-no-certificacao {
        --gs-explorador-cor: var(--color-base-content);
    }
    .gs-explorador-no-ativo {
        outline: 2px solid var(--color-accent);
        outline-offset: 2px;
    }
    .gs-explorador-titulo {
        display: grid;
        gap: 0.12rem;
        width: 100%;
        padding: 0;
        border: 0;
        background: none;
        color: inherit;
        font: inherit;
        text-align: left;
        cursor: pointer;
    }
    .gs-explorador-titulo:focus-visible {
        outline: 2px solid var(--color-primary);
        outline-offset: 2px;
        border-radius: 2px;
    }
    .gs-explorador-tipo {
        font-size: 0.6rem;
        font-weight: 700;
        letter-spacing: 0.02em;
        text-transform: uppercase;
        color: var(--sys-muted);
    }
    .gs-explorador-titulo strong {
        font-size: 0.8rem;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
    .gs-explorador-meta {
        font-size: 0.68rem;
        color: var(--sys-muted);
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
    .gs-explorador-selos {
        display: flex;
        flex-wrap: wrap;
        gap: 0.25rem;
        margin-top: 0.15rem;
    }
    :global(.gs-explorador-selo) {
        /* Fonte do selo vem do tema (`.sys-etiqueta`): tamanho e família únicos. */
        padding: 0.05rem 0.35rem;
    }
    .gs-explorador-expandir {
        margin-top: 0.4rem;
    }
    /* A alça é renderizada pelo Svelte Flow (fora do escopo do componente). */
    :global(.gs-explorador-alca) {
        width: 10px;
        height: 10px;
        border: 2px solid var(--sys-superficie);
        border-radius: 50%;
        background: var(--gs-explorador-cor, var(--sys-muted));
    }
</style>
