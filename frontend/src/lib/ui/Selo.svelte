<script lang="ts">
    /**
     * Selo do kit (AGENTS.md §6). O desenho é o de `.sys-etiqueta` em
     * `styles/theme.css` — a mesma pílula em todas as telas —, e a API fala só
     * a severidade do conteúdo (`tom`): a tela não repete classe de variante
     * nem de tamanho no markup. `classe` existe para o extra local da tela
     * (`gs-selo`, `gs-dia-badge`) e `como="button"` para o selo que é ação
     * (Analisada/Arquivada na Caixa).
     */
    import type { Snippet } from 'svelte';

    let {
        tom = 'neutro',
        tamanho = 'md',
        como = 'span',
        titulo,
        rotulo,
        classe = '',
        oculto = false,
        icone,
        children,
        onclick,
    }: {
        tom?: 'neutro' | 'info' | 'sucesso' | 'aviso' | 'erro';
        tamanho?: 'md' | 'sm';
        como?: 'span' | 'button';
        /** Dica do `title`. */
        titulo?: string;
        /** Nome acessível quando o selo é botão. */
        rotulo?: string;
        /** Classes extras da tela, somadas às do kit. */
        classe?: string;
        /** Selo decorativo (contador no calendário): sai do nome acessível. */
        oculto?: boolean;
        icone?: Snippet;
        children: Snippet;
        onclick?: (evento: MouseEvent) => void;
    } = $props();

    const tons = {
        neutro: 'sys-etiqueta-neutra',
        info: 'sys-etiqueta-info',
        sucesso: 'sys-etiqueta-sucesso',
        aviso: 'sys-etiqueta-aviso',
        erro: 'sys-etiqueta-erro',
    } as const;

    const classes = $derived(
        [
            'sys-etiqueta',
            tons[tom],
            tamanho === 'sm' ? 'sys-etiqueta-sm' : '',
            classe,
        ].filter(Boolean).join(' '),
    );
</script>

<svelte:element this={como} type={como === 'button' ? 'button' : undefined}
    class={classes} title={titulo} aria-label={rotulo}
    aria-hidden={oculto ? 'true' : undefined} {onclick}>
    {@render icone?.()}
    {@render children()}
</svelte:element>
