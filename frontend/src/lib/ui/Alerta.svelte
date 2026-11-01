<script lang="ts">
    /**
     * Caixa de alerta do kit sobre o `Alert` do Flowbite Svelte (AGENTS.md §8).
     *
     * `tom` é a severidade; o `papel` ARIA acompanha: `alert` para erro que
     * interrompe a ação, `status` para mensagem de sistema.
     */
    import { Alert } from 'flowbite-svelte';
    import type { Snippet } from 'svelte';

    let {
        tom = 'info',
        papel = 'status',
        aoFechar,
        rotuloFechar = 'Fechar aviso',
        children,
    }: {
        tom?: 'info' | 'sucesso' | 'aviso' | 'erro';
        papel?: 'alert' | 'status' | 'note';
        /**
         * Opcional: com um fechar, o alerta mostra o botão de dispensar e avisa o
         * chamador, que é quem guarda a lista (o toast do §7). Sem ele, o alerta
         * é só informativo e o `Alert` não desenha o botão.
         */
        aoFechar?: () => void;
        /** Nome acessível do botão de dispensar. */
        rotuloFechar?: string;
        children: Snippet;
    } = $props();

    const cores = { info: 'blue', sucesso: 'green', aviso: 'yellow', erro: 'red' } as const;
</script>

<!-- O `Alert` do Flowbite avisa o fechamento pelo evento `close` do próprio div;
     como os `restProps` caem nele, `onclose` é o gancho do adaptador. -->
<Alert color={cores[tom]} role={papel} dismissable={!!aoFechar} closeAriaLabel={rotuloFechar}
    onclose={aoFechar}>{@render children()}</Alert>
