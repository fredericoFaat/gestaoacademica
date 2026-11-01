<script lang="ts">
    // Duração padrão fixa, não alterar por tela (AGENTS.md §7).
    const DURACAO_TOAST_MS = 8000;

    import Alerta from '../lib/ui/Alerta.svelte';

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

<!-- Camada mais alta do plugin (AGENTS.md §7): acima do fundo do drawer (1040),
     do drawer (1050) e do detalhe/resposta (1070). Montado no root do app. -->
<div class="sys-avisos" role="status" aria-live="polite">
    {#each avisos as aviso (aviso.id)}
        <Alerta tom={aviso.tipo === 'success' ? 'sucesso' : 'erro'} aoFechar={() => fechar(aviso.id)}>
            {aviso.texto}
        </Alerta>
    {/each}
</div>
