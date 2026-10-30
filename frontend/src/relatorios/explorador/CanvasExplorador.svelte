<script lang="ts">
    // Canvas do Explorador de formação: o Svelte Flow desenha um grafo somente
    // leitura; pan/zoom, controles e mini-mapa são da biblioteca (§12). O app é
    // dono dos nós, das arestas e das posições — aqui só traduzimos a modalidade.
    import {
        Background,
        BackgroundVariant,
        Controls,
        MarkerType,
        MiniMap,
        SvelteFlow,
        type Edge,
        type Node,
        type NodeTypes,
    } from '@xyflow/svelte';
    import '@xyflow/svelte/dist/base.css';
    import NoExplorador from './NoExplorador.svelte';
    import type {
        ArestaExplorador,
        DadosNoExplorador,
        NoExplorador as NoExploradorModalidade,
    } from './types';

    let {
        nos,
        arestas,
        selecionado,
        expandindo,
        rotulo,
        vazio,
        aoSelecionar,
        aoExpandir,
    }: {
        nos: NoExploradorModalidade[];
        arestas: ArestaExplorador[];
        selecionado: string | null;
        /** Chave do nó cujos vizinhos estão sendo buscados. */
        expandindo: string | null;
        rotulo: string;
        vazio: string;
        aoSelecionar: (chave: string) => void;
        aoExpandir: (no: NoExploradorModalidade) => void;
    } = $props();

    /** Tipos de nó aceitos pelo Svelte Flow (um card só para todos). */
    const TIPOS: NodeTypes = { explorador: NoExplorador as unknown as NodeTypes[string] };

    const MARCADOR: Edge['markerEnd'] = {
        type: MarkerType.ArrowClosed,
        color: 'var(--sys-muted)',
        width: 14,
        height: 14,
    };

    // Rótulos em português para os controles nativos (o padrão é inglês).
    const ROTULOS = {
        'controls.ariaLabel': 'Controles do explorador',
        'controls.zoomIn.ariaLabel': 'Aproximar',
        'controls.zoomOut.ariaLabel': 'Afastar',
        'controls.fitView.ariaLabel': 'Ajustar à tela',
        'controls.interactive.ariaLabel': 'Travar ou liberar o arraste do mapa',
    };

    let controle: { fitView: () => Promise<boolean> } | undefined = $state();

    let nosFlow = $derived<Node<DadosNoExplorador, 'explorador'>[]>(nos.map((no) => ({
        id: no.chave,
        type: 'explorador',
        position: { x: no.x, y: no.y },
        data: {
            no,
            selecionado: selecionado === no.chave,
            expandindo: expandindo === no.chave,
            aoSelecionar,
            aoExpandir,
        },
    })));

    let arestasFlow = $derived<Edge[]>(arestas.map((aresta) => ({
        id: `${aresta.de}>${aresta.para}`,
        source: aresta.de,
        target: aresta.para,
        type: 'smoothstep',
        label: aresta.rotulo,
        labelStyle: 'font-size: 0.62rem; fill: var(--sys-muted);',
        markerEnd: MARCADOR,
        interactionWidth: 12,
    })));

    /** Ajusta o grafo à área visível (depois de expandir um nó). */
    export function ajustar(): void {
        void controle?.fitView();
    }
</script>

<div class="gs-explorador-canvas" role="presentation">
    <SvelteFlow
        nodes={nosFlow}
        edges={arestasFlow}
        nodeTypes={TIPOS}
        ariaLabelConfig={ROTULOS}
        minZoom={0.2}
        maxZoom={1.6}
        nodesDraggable={false}
        nodesConnectable={false}
        edgesFocusable={false}
        nodesFocusable={false}
        deleteKey={null}
        onnodeclick={({ node }) => aoSelecionar(node.id)}
        onpaneclick={() => aoSelecionar('')}
        aria-label={rotulo}>
        <Background variant={BackgroundVariant.Dots} gap={18} size={1} />
        <Controls position="bottom-left" showZoom showFitView showLock />
        <MiniMap position="top-right" pannable zoomable width={150} height={100}
            ariaLabel="Mini-mapa do explorador" />
    </SvelteFlow>

    {#if nos.length === 0}
        <p class="gs-explorador-vazio">{vazio}</p>
    {/if}
</div>

<style>
    .gs-explorador-canvas {
        position: relative;
        height: 34rem;
        overflow: hidden;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio-card);
        background: var(--sys-fundo-subtil);
        /* Tema do Svelte Flow com os tokens do kit. */
        --xy-edge-stroke: var(--sys-muted);
        --xy-edge-stroke-width: 1.5;
        --xy-edge-stroke-selected: var(--color-primary);
        --xy-connectionline-stroke: var(--color-accent);
        --xy-connectionline-stroke-width: 2;
        --xy-handle-background-color: var(--sys-muted);
        --xy-background-pattern-dots-color: var(--color-base-300);
        --xy-minimap-background-color: var(--sys-superficie);
        --xy-minimap-node-background-color: var(--color-base-300);
        --xy-minimap-mask-background-color: rgb(0 58 121 / 0.08);
        --xy-minimap-mask-stroke-color: var(--color-primary);
        --xy-minimap-mask-stroke-width: 1.5;
        --xy-attribution-background-color: rgb(255 255 255 / 0.75);
    }
    .gs-explorador-canvas :global(.svelte-flow) {
        font-family: inherit;
        font-size: 0.85rem;
        color: var(--sys-texto);
    }
    .gs-explorador-canvas :global(.svelte-flow__attribution) {
        padding: 0 0.35rem;
        border-radius: var(--sys-raio) 0 0 0;
        font-size: 0.6rem;
    }
    /* Controles nativos: vestidos pelos tokens do kit (base.css não traz o visual). */
    .gs-explorador-canvas :global(.svelte-flow__controls) {
        overflow: hidden;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        box-shadow: 0 1px 3px rgb(0 0 0 / 0.12);
        background: var(--sys-superficie);
    }
    .gs-explorador-canvas :global(.svelte-flow__controls-button) {
        width: 1.9rem;
        height: 1.9rem;
        border: 0;
        border-bottom: 1px solid var(--color-base-300);
        background: transparent;
        color: var(--sys-texto);
        cursor: pointer;
    }
    .gs-explorador-canvas :global(.svelte-flow__controls-button:last-child) {
        border-bottom: 0;
    }
    .gs-explorador-canvas :global(.svelte-flow__controls-button:hover:not(:disabled)) {
        background: var(--sys-fundo-subtil);
        color: var(--color-primary);
    }
    .gs-explorador-canvas :global(.svelte-flow__controls-button:focus-visible) {
        outline: 2px solid var(--color-primary);
        outline-offset: -2px;
    }
    .gs-explorador-vazio {
        position: absolute;
        inset: 0;
        display: grid;
        place-items: center;
        margin: 0;
        padding: 2rem;
        color: var(--sys-muted);
        text-align: center;
        pointer-events: none;
    }
    @media (max-width: 1100px) {
        .gs-explorador-canvas {
            height: 26rem;
        }
    }
</style>
