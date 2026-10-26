<script lang="ts">
    // Ponte entre o painel (fora do Svelte Flow) e a instância do grafo. Os
    // controles nativos (zoom, ajustar, travar) ficam no canvas; aqui expomos só o
    // que a barra e a paleta precisam. Precisa ser renderizado entre os children
    // do <SvelteFlow> para o useSvelteFlow encontrar o store.
    import { useSvelteFlow } from '@xyflow/svelte';

    const { fitView, setCenter, updateNode, getInternalNode, screenToFlowPosition } = useSvelteFlow();

    export function ajustar(): void {
        void fitView({ padding: 0.2, maxZoom: 1, duration: 200 });
    }

    export function focar(id: string): void {
        const interno = getInternalNode(id);
        if (!interno) return;
        const posicao = interno.internals.positionAbsolute;
        const largura = interno.measured.width ?? 180;
        const altura = interno.measured.height ?? 60;
        void setCenter(posicao.x + largura / 2, posicao.y + altura / 2, { zoom: 1, duration: 200 });
    }

    /** Reposiciona um nó do grafo (item da paleta solto no canvas). */
    export function mover(id: string, x: number, y: number): void {
        updateNode(id, { position: { x, y } });
    }

    /** Converte o ponto da tela (drag and drop) para as coordenadas do grafo. */
    export function paraFluxo(clienteX: number, clienteY: number): { x: number; y: number } {
        return screenToFlowPosition({ x: clienteX, y: clienteY }, { snapToGrid: false });
    }
</script>
