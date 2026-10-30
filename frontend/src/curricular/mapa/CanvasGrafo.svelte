<script lang="ts">
    // Canvas do mapa curricular com o Svelte Flow: nós, arestas, arraste,
    // conexões, pan/zoom e mini-mapa vêm da biblioteca. O painel continua dono do
    // modalidade (`nos`/`arestas`) e das regras de cardinalidade; aqui só traduzimos
    // o grafo para os nós/arestas do Svelte Flow e devolvemos as interações.
    import {
        Background,
        BackgroundVariant,
        Controls,
        MarkerType,
        MiniMap,
        SvelteFlow,
        type Connection,
        type DefaultEdgeOptions,
        type Edge,
        type Node,
        type NodeTypes,
    } from '@xyflow/svelte';
    import '@xyflow/svelte/dist/base.css';
    import ControleFluxo from './ControleFluxo.svelte';
    import {
        ALTURA_NO,
        LARGURA_NO,
        type ArestaMapa,
        type MarcadorMapa,
        type NoMapaBase,
        type SelecaoMapa,
    } from './tipos';

    let {
        nos,
        arestas,
        selecao,
        recusados = [],
        tiposNo,
        validarConexao,
        rotulo,
        descricaoId,
        vazio,
        aoSelecionar,
        aoMoverNo,
        aoLigar,
        aoSoltarItem,
    }: {
        nos: NoMapaBase[];
        arestas: ArestaMapa[];
        selecao: SelecaoMapa | null;
        recusados?: string[];
        /** Card do nó: cada mapa (unidade/currículo) traz o seu, na chave `curriculo`. */
        tiposNo: NodeTypes;
        /** Aresta canônica do par, ou nulo quando o vínculo não existe na modalidade. */
        validarConexao: (de: string, para: string) => ArestaMapa | null;
        /** Nome acessível do mapa. */
        rotulo: string;
        /** Id do texto de ajuda do mapa (aria-describedby). */
        descricaoId?: string;
        /** Texto do estado vazio. */
        vazio: string;
        aoSelecionar: (selecao: SelecaoMapa | null) => void;
        aoMoverNo: (chave: string, x: number, y: number) => void;
        aoLigar: (de: string, para: string) => void;
        aoSoltarItem: (chave: string, x: number, y: number, alvo: string | null) => void;
    } = $props();

    /** Métodos do ControleFluxo expostos ao painel. */
    type Controle = {
        ajustar: () => void;
        focar: (chave: string) => void;
        mover: (chave: string, x: number, y: number) => void;
        paraFluxo: (clienteX: number, clienteY: number) => { x: number; y: number };
    };

    const MARCADOR: Edge['markerEnd'] = {
        type: MarkerType.ArrowClosed,
        color: 'var(--sys-muted)',
        width: 14,
        height: 14,
    };
    const ARESTA_PADRAO: DefaultEdgeOptions = {
        type: 'smoothstep',
        markerEnd: MARCADOR,
        interactionWidth: 20,
    };
    // Rótulos em português para os controles nativos (o padrão é inglês).
    const ROTULOS = {
        'controls.ariaLabel': 'Controles do mapa',
        'controls.zoomIn.ariaLabel': 'Aproximar',
        'controls.zoomOut.ariaLabel': 'Afastar',
        'controls.fitView.ariaLabel': 'Ajustar à tela',
        'controls.interactive.ariaLabel': 'Travar ou liberar a edição do mapa',
    };

    let area: HTMLDivElement | undefined = $state();
    let controle: Controle | undefined = $state();

    // Marcador compartilhado com os cards: seleção e recusa mudam sem
    // reconstruir a lista de nós do grafo.
    const marcador: MarcadorMapa = $state({ chave: '', recusados: [] });

    let nosFlow = $state.raw<Node[]>([]);
    let nosVistos: NoMapaBase[] | null = null;

    $effect(() => {
        marcador.chave = selecao?.tipo === 'no' ? selecao.chave : '';
    });
    $effect(() => {
        marcador.recusados = recusados;
    });

    // Reconstrói os nós quando o painel troca a lista (carregar, organizar,
    // rascunho novo). Editar nome/descrição e arrastar não reconstroem: o card lê
    // o nó do painel por referência e o Svelte Flow guarda a posição do arraste.
    $effect(() => {
        const lista = nos;
        if (lista === nosVistos) return;
        nosVistos = lista;
        nosFlow = lista.map((no) => ({
            id: no.chave,
            type: 'curriculo',
            position: { x: no.x, y: no.y },
            data: { no, marcador },
        }));
    });

    let arestasFlow = $derived.by((): Edge[] => arestas.map((aresta) => ({
        id: `${aresta.de}>${aresta.para}`,
        source: aresta.de,
        target: aresta.para,
        type: 'smoothstep',
        markerEnd: MARCADOR,
        interactionWidth: 20,
        selected: selecao?.tipo === 'aresta'
            && selecao.de === aresta.de && selecao.para === aresta.para,
    })));

    /** Bloqueia vínculos inválidos antes de o Svelte Flow desenhar a aresta. */
    function antesDeConectar(conexao: Connection): Edge | null {
        const par = validarConexao(conexao.source, conexao.target);
        if (!par) return null;
        return {
            id: `${par.de}>${par.para}`,
            source: par.de,
            target: par.para,
            type: 'smoothstep',
            markerEnd: MARCADOR,
            interactionWidth: 20,
        };
    }

    // --- API usada pela barra de ferramentas do painel -----------------------

    export function centralizar(): void {
        controle?.ajustar();
    }

    export function focar(chave: string): void {
        controle?.focar(chave);
    }

    /** Ponto central da área visível, em coordenadas do grafo (novo nó). */
    export function centroMundo(): { x: number; y: number } {
        if (!area) return { x: 40, y: 40 };
        const caixa = area.getBoundingClientRect();
        const ponto = controle?.paraFluxo(caixa.left + caixa.width / 2, caixa.top + caixa.height / 2);
        if (!ponto) return { x: 40, y: 40 };
        return {
            x: Math.max(0, Math.round(ponto.x - LARGURA_NO / 2)),
            y: Math.max(0, Math.round(ponto.y - ALTURA_NO / 2)),
        };
    }

    // --- Drag and drop da paleta --------------------------------------------

    function permitirSoltar(evento: DragEvent): void {
        evento.preventDefault();
        if (evento.dataTransfer) evento.dataTransfer.dropEffect = 'copy';
    }

    function soltarItem(evento: DragEvent): void {
        evento.preventDefault();
        const bruto = evento.dataTransfer?.getData('application/json');
        if (!bruto) return;
        let chave = '';
        try {
            chave = (JSON.parse(bruto) as { chave?: string }).chave ?? '';
        } catch {
            return;
        }
        if (!chave) return;
        const alvo = (evento.target as Element | null)?.closest?.('.svelte-flow__node')
            ?.getAttribute('data-id') ?? null;
        const ponto = controle?.paraFluxo(evento.clientX, evento.clientY) ?? { x: 40, y: 40 };
        const x = Math.max(0, Math.round(ponto.x - LARGURA_NO / 2));
        const y = Math.max(0, Math.round(ponto.y - ALTURA_NO / 2));
        // O Svelte Flow guarda a posição do nó: mover só na modalidade não o move na tela.
        if (!alvo) controle?.mover(chave, x, y);
        aoSoltarItem(chave, x, y, alvo);
    }
</script>

<div class="gs-mapa-canvas" bind:this={area} role="presentation"
    ondragover={permitirSoltar} ondrop={soltarItem}>
    <SvelteFlow
        nodes={nosFlow}
        edges={arestasFlow}
        nodeTypes={tiposNo}
        defaultEdgeOptions={ARESTA_PADRAO}
        ariaLabelConfig={ROTULOS}
        minZoom={0.25}
        maxZoom={1.75}
        elementsSelectable={false}
        nodesFocusable={false}
        edgesFocusable={false}
        deleteKey={null}
        onbeforeconnect={antesDeConectar}
        onconnect={(conexao) => aoLigar(conexao.source, conexao.target)}
        onnodeclick={({ node }) => aoSelecionar({ tipo: 'no', chave: node.id })}
        onedgeclick={({ edge }) => aoSelecionar({ tipo: 'aresta', de: edge.source, para: edge.target })}
        onpaneclick={() => aoSelecionar(null)}
        onnodedragstop={({ nodes }) => {
            for (const no of nodes) {
                aoMoverNo(no.id, no.position.x, no.position.y);
            }
        }}
        aria-label={rotulo}
        aria-describedby={descricaoId}>
        <Background variant={BackgroundVariant.Dots} gap={18} size={1} />
        <Controls position="bottom-left" showZoom showFitView showLock />
        <MiniMap position="top-right" pannable zoomable
            width={150} height={100} ariaLabel="Mini-mapa do currículo" />
        <ControleFluxo bind:this={controle} />
    </SvelteFlow>

    {#if nos.length === 0}
        <p class="gs-mapa-vazio">{vazio}</p>
    {/if}
</div>

<style>
    .gs-mapa-canvas {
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
    .gs-mapa-canvas :global(.svelte-flow) {
        font-family: inherit;
        font-size: 0.85rem;
        color: var(--sys-texto);
    }
    .gs-mapa-canvas :global(.svelte-flow__edge.selected .svelte-flow__edge-path) {
        stroke: var(--color-primary);
        stroke-width: 2;
    }
    .gs-mapa-canvas :global(.svelte-flow__attribution) {
        padding: 0 0.35rem;
        border-radius: var(--sys-raio) 0 0 0;
        font-size: 0.6rem;
    }
    /* Controles nativos: base.css não traz o visual deles (isso fica no style.css
       da biblioteca), então vestimos pelos tokens do kit. */
    .gs-mapa-canvas :global(.svelte-flow__controls) {
        overflow: hidden;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        box-shadow: 0 1px 3px rgb(0 0 0 / 0.12);
        background: var(--sys-superficie);
    }
    .gs-mapa-canvas :global(.svelte-flow__controls-button) {
        width: 1.9rem;
        height: 1.9rem;
        border: 0;
        border-bottom: 1px solid var(--color-base-300);
        background: transparent;
        color: var(--sys-texto);
        cursor: pointer;
    }
    .gs-mapa-canvas :global(.svelte-flow__controls-button:last-child) {
        border-bottom: 0;
    }
    .gs-mapa-canvas :global(.svelte-flow__controls-button:hover:not(:disabled)) {
        background: var(--sys-fundo-subtil);
        color: var(--color-primary);
    }
    .gs-mapa-canvas :global(.svelte-flow__controls-button:disabled) {
        opacity: 0.45;
        cursor: not-allowed;
    }
    .gs-mapa-canvas :global(.svelte-flow__controls-button:focus-visible) {
        outline: 2px solid var(--color-primary);
        outline-offset: -2px;
    }
    .gs-mapa-vazio {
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
        .gs-mapa-canvas {
            height: 26rem;
        }
    }
</style>
