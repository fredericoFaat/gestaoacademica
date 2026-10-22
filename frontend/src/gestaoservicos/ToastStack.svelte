<script lang="ts">
    // Duração padrão fixa, não alterar por tela (AGENTS.md §7).
    const DURACAO_TOAST_MS = 8000;

    type Aviso = { id: number; tipo: 'success' | 'error'; texto: string };

    let avisos = $state<Aviso[]>([]);
    let proximoId = 0;

    /** Acrescenta um aviso e o remove sozinho após a duração padrão. */
    export function mostrar(tipo: 'success' | 'error', texto: string): void {
        const id = ++proximoId;
        avisos = [...avisos, { id, tipo, texto }];
        setTimeout(() => fechar(id), DURACAO_TOAST_MS);
    }

    function fechar(id: number): void {
        avisos = avisos.filter((a) => a.id !== id);
    }
</script>

<div class="sys-toast sys-toast-end" role="status" aria-live="polite">
    {#each avisos as aviso (aviso.id)}
        <button type="button" class="sys-alert sys-alert-{aviso.tipo} sys-toast-item"
            onclick={() => fechar(aviso.id)}>
            {aviso.texto}
        </button>
    {/each}
</div>
