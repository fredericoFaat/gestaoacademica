<script lang="ts">
    /**
     * Casca única do cartão do Relatório: `section.sys-cartao > .sys-cartao-corpo`
     * com o cabeçalho na faixa escura (`sys-faixa-escura` + `h3`) e o conteúdo
     * por slot (§6).
     *
     * O cartão do Relatório se repetia à mão em cada tela (diagnóstico, históricos,
     * neuroaprendizagem, exploração), e a casca divergia sem querer. Aqui a seção
     * recebe o `aria-labelledby` do próprio título, então a tela só passa o texto e
     * o id — o resto (corpo, título e o texto de apoio opcional) vem do componente.
     *
     * Com `acordeao`, o mesmo cartão vira um `<details>` (fechado por padrão nos
     * relatórios): o título é o
     * `summary` (com a seta que gira) e o conteúdo abre/fecha no clique do
     * cabeçalho, como os cards da Caixa. O Perfil cognitivo e os históricos
     * discente e docente têm muitos cards e usam o modo recolhível; as demais
     * telas seguem iguais.
     *
     * Com `leve`, o cabeçalho deixa a faixa escura e usa o resumo claro das
     * listas de cadastrados da Gestão (título pequeno + seta sobre o fundo
     * suave), como o card “Grupos cadastrados”. É o pedido da lista de enquetes
     * cadastradas do Relatório.
     */
    import type { Snippet } from 'svelte';
    import { ChevronDownOutline } from 'flowbite-svelte-icons';

    let {
        titulo,
        id,
        texto = '',
        acordeao = false,
        aberto = false,
        leve = false,
        children,
    }: {
        titulo: string;
        /** Id do `h3`, usado no `aria-labelledby` da seção. */
        id: string;
        /** Texto de apoio abaixo do título (`p.sys-cartao-texto`), quando houver. */
        texto?: string;
        /** Card recolhível: o cabeçalho é o `summary`. */
        acordeao?: boolean;
        /** Card recolhível começa fechado (padrão dos relatórios); `true` abre aberto. */
        aberto?: boolean;
        /** Cabeçalho claro (sem a faixa escura), como o card dos grupos cadastrados. */
        leve?: boolean;
        children: Snippet;
    } = $props();
</script>

{#if acordeao}
    <section class="sys-cartao" class:gs-cartao-leve={leve} aria-labelledby={id}>
        <details class="gs-cartao-acordeao" class:gs-cartao-leve={leve} open={aberto}>
            <summary class="gs-cartao-resumo" class:gs-cartao-resumo-leve={leve}>
                {#if leve}
                    <h3 id={id} class="gs-passo-subtitulo">{titulo}</h3>
                    <span class="gs-cartao-seta" aria-hidden="true"><ChevronDownOutline /></span>
                {:else}
                    <div class="sys-faixa-escura gs-cartao-faixa">
                        <h3 id={id}>{titulo}</h3>
                        <ChevronDownOutline />
                    </div>
                {/if}
            </summary>
            <div class="sys-cartao-corpo gs-cartao-corpo" class:gs-cartao-corpo-leve={leve}>
                {#if texto}
                    <p class="sys-cartao-texto">{texto}</p>
                {/if}
                {@render children()}
            </div>
        </details>
    </section>
{:else}
    <section class="sys-cartao" aria-labelledby={id}>
        <div class="sys-cartao-corpo">
            <div class="sys-faixa-escura">
                <h3 id={id}>{titulo}</h3>
            </div>
            {#if texto}
                <p class="sys-cartao-texto">{texto}</p>
            {/if}
            {@render children()}
        </div>
    </section>
{/if}

<style>
    /* Acordeão do cartão: o resumo é o cabeçalho (título + seta) e o corpo é o
       mesmo `.sys-cartao-corpo`, sem a folga de cima que o resumo já dá. */
    .gs-cartao-resumo {
        display: block;
        padding: 0;
        list-style: none;
        cursor: pointer;
    }

    .gs-cartao-resumo::-webkit-details-marker {
        display: none;
    }

    /* A faixa escura é o cabeçalho do cartão também no modo acordeão: o
       título e a seta ficam sobre o azul-marinho (§6). */
    .gs-cartao-faixa {
        flex-direction: row;
        align-items: center;
        justify-content: space-between;
        gap: 0.75rem;
    }

    .gs-cartao-faixa :global(svg) {
        flex: none;
        width: 1.1rem;
        height: 1.1rem;
        color: inherit;
        transition: transform 0.15s ease;
    }

    .gs-cartao-acordeao[open] > .gs-cartao-resumo :global(svg) {
        transform: rotate(180deg);
    }

    .gs-cartao-corpo {
        padding-top: 0;
    }

    /* Cabeçalho claro do card de lista: o mesmo desenho do card dos grupos
       cadastrados da Gestão (resumo suave, título pequeno e seta à direita). */
    .gs-cartao-leve {
        overflow: clip;
    }

    .gs-cartao-resumo-leve {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.75rem;
        padding: 1rem 1.25rem;
        background: var(--sys-fundo-subtil);
        border: 0;
        border-radius: 0;
    }

    .gs-cartao-seta {
        display: grid;
        flex: 0 0 auto;
        place-items: center;
        color: var(--sys-muted);
    }

    .gs-cartao-seta :global(svg) {
        width: 1.15rem;
        height: 1.15rem;
        fill: none;
        stroke: currentColor;
        stroke-width: 2;
        stroke-linecap: round;
        stroke-linejoin: round;
    }

    .gs-cartao-corpo-leve {
        padding-top: 1rem;
    }

    @media (prefers-reduced-motion: reduce) {
        .gs-cartao-resumo :global(svg) {
            transition: none;
        }
    }
</style>
