<script lang="ts" module>
    /** Item ordenável com nível: unidade, ementa ou conteúdo curricular. */
    export interface ItemNivel {
        id: number;
        title: string;
        sigla?: string;
        /** 1 a 5; 0 = ainda sem nível. */
        nivel: number;
        /** Lista do nível abaixo aberta (só nos itens expansíveis). */
        aberto?: boolean;
    }
</script>

<script lang="ts" generics="T extends ItemNivel">
    /**
     * Lista ordenada com nível de 1 a 5 por item — o desenho único do Nível de
     * complexidade, usado para as unidades didáticas, as ementas da unidade e os
     * conteúdos curriculares da ementa (um dentro do outro).
     *
     * A ordem muda por Subir/Descer (caminho de teclado) ou arrastando a linha.
     * Com `expansivel`, o nome do item é um botão (`aria-expanded`) que abre o
     * snippet `filho` logo abaixo da linha. Os handlers de arraste param a
     * propagação só quando o arraste é desta lista: a lista de dentro fica num
     * `<li draggable>` da lista de fora e, sem isso, mover uma ementa moveria a
     * unidade.
     */
    import { tick, type Snippet } from 'svelte';
    import Selo from '../lib/ui/Selo.svelte';
    import {
        ArrowDownOutline,
        ArrowUpOutline,
        ChevronDownOutline,
        ChevronRightOutline,
        DotsVerticalOutline,
    } from 'flowbite-svelte-icons';

    let {
        itens = $bindable(),
        prefixo,
        rotulo,
        descricao,
        obrigatorio = false,
        expansivel = false,
        rotuloExpandir,
        aoExpandir,
        filho,
        selos,
    }: {
        itens: T[];
        /** Prefixo dos ids dos botões (único por lista). */
        prefixo: string;
        /** Nome do tipo de item, para o rótulo acessível ("Ementas de …"). */
        rotulo: string;
        /** Id do texto de ajuda da lista (`aria-describedby`). */
        descricao?: string;
        /** Item sem nível recebe o selo de aviso (unidade); senão, neutro. */
        obrigatorio?: boolean;
        expansivel?: boolean;
        /** Texto acessível do botão de expandir ("Mostrar ementas de …"). */
        rotuloExpandir?: (item: T) => string;
        /** Chamado ao abrir o item (carga sob demanda). */
        aoExpandir?: (item: T) => void | Promise<void>;
        filho?: Snippet<[T]>;
        /** Selos extras ao lado do nome (ex.: quantos itens de dentro estão sem nível). */
        selos?: Snippet<[T]>;
    } = $props();

    /** Os cinco níveis aceitos pelo serviço (`niveis_complexidade::NIVEIS`). */
    const NIVEIS = [1, 2, 3, 4, 5];

    let anuncio = $state('');
    let arrastando = $state<number | null>(null);
    let alvoArraste = $state<number | null>(null);

    /** Troca a linha de posição e devolve o foco ao botão usado (ou ao irmão). */
    async function mover(de: number, para: number, botao?: 'cima' | 'baixo'): Promise<void> {
        if (para < 0 || para >= itens.length || de === para) {
            return;
        }
        const copia = [...itens];
        const [item] = copia.splice(de, 1);
        copia.splice(para, 0, item);
        itens = copia;
        anuncio = `${item.title} na posição ${para + 1} de ${itens.length}.`;
        if (!botao) {
            return;
        }
        await tick();
        // Na borda o botão usado fica desabilitado: o foco vai para o outro.
        const preferido = document.getElementById(`${prefixo}-${item.id}-${botao}`) as HTMLButtonElement | null;
        const outro = document.getElementById(
            `${prefixo}-${item.id}-${botao === 'cima' ? 'baixo' : 'cima'}`) as HTMLButtonElement | null;
        (preferido && !preferido.disabled ? preferido : outro)?.focus();
    }

    function iniciarArraste(evento: DragEvent, indice: number): void {
        evento.stopPropagation();
        arrastando = indice;
        evento.dataTransfer?.setData('text/plain', String(indice));
        if (evento.dataTransfer) {
            evento.dataTransfer.effectAllowed = 'move';
        }
    }

    function sobre(evento: DragEvent, indice: number): void {
        if (arrastando === null) {
            return;
        }
        evento.preventDefault();
        evento.stopPropagation();
        alvoArraste = indice;
    }

    function soltar(evento: DragEvent, indice: number): void {
        if (arrastando === null) {
            return;
        }
        evento.preventDefault();
        evento.stopPropagation();
        void mover(arrastando, indice);
        encerrarArraste();
    }

    function encerrarArraste(): void {
        arrastando = null;
        alvoArraste = null;
    }

    async function alternar(item: T): Promise<void> {
        item.aberto = !item.aberto;
        if (item.aberto) {
            await aoExpandir?.(item);
        }
    }
</script>

<ol class="gs-nivel-lista" aria-describedby={descricao}>
    {#each itens as item, indice (item.id)}
        <li class="gs-nivel-linha" draggable="true"
            class:gs-nivel-arrastando={arrastando === indice}
            class:gs-nivel-alvo={alvoArraste === indice && arrastando !== indice}
            ondragstart={(evento) => iniciarArraste(evento, indice)}
            ondragover={(evento) => sobre(evento, indice)}
            ondrop={(evento) => soltar(evento, indice)}
            ondragend={(evento) => { evento.stopPropagation(); encerrarArraste(); }}>
            <span class="gs-nivel-alca" aria-hidden="true"><DotsVerticalOutline /></span>
            <span class="gs-nivel-posicao" aria-hidden="true">{indice + 1}</span>
            <div class="gs-nivel-unidade">
                {#if expansivel}
                    <button type="button" class="gs-nivel-expandir" aria-expanded={!!item.aberto}
                        aria-controls={`${prefixo}-${item.id}-filho`}
                        aria-label={rotuloExpandir?.(item)}
                        onclick={() => void alternar(item)}>
                        <span class="gs-nivel-seta" aria-hidden="true">
                            {#if item.aberto}<ChevronDownOutline />{:else}<ChevronRightOutline />{/if}
                        </span>
                        <strong>{item.title}</strong>
                    </button>
                {:else}
                    <strong>{item.title}</strong>
                {/if}
                {#if item.sigla}
                    <Selo tom="info" tamanho="sm">{item.sigla}</Selo>
                {/if}
                {#if item.nivel === 0}
                    <Selo tom={obrigatorio ? 'aviso' : 'neutro'} tamanho="sm">Sem nível</Selo>
                {/if}
                {@render selos?.(item)}
            </div>
            <div class="gs-nivel-valores" role="radiogroup"
                aria-label={`Nível de complexidade de ${item.title}`}>
                {#each NIVEIS as valor (valor)}
                    <button type="button" role="radio" aria-checked={item.nivel === valor}
                        class="sys-botao sys-botao-xs gs-nivel-valor"
                        class:sys-botao-primario={item.nivel === valor}
                        class:sys-botao-contorno={item.nivel !== valor}
                        aria-label={`Nível ${valor}`}
                        onclick={() => (item.nivel = valor)}>{valor}</button>
                {/each}
            </div>
            <div class="gs-nivel-mover">
                <button type="button" id={`${prefixo}-${item.id}-cima`}
                    class="sys-botao sys-botao-contorno sys-botao-xs"
                    aria-label={`Subir ${item.title}`} disabled={indice === 0}
                    onclick={() => void mover(indice, indice - 1, 'cima')}>
                    <ArrowUpOutline />
                </button>
                <button type="button" id={`${prefixo}-${item.id}-baixo`}
                    class="sys-botao sys-botao-contorno sys-botao-xs"
                    aria-label={`Descer ${item.title}`} disabled={indice === itens.length - 1}
                    onclick={() => void mover(indice, indice + 1, 'baixo')}>
                    <ArrowDownOutline />
                </button>
            </div>
            {#if expansivel && item.aberto && filho}
                <div class="gs-nivel-filho" id={`${prefixo}-${item.id}-filho`}
                    role="group" aria-label={`${rotulo} de ${item.title}`}>
                    {@render filho(item)}
                </div>
            {/if}
        </li>
    {/each}
</ol>
<p class="sr-only" role="status" aria-live="polite">{anuncio}</p>

<style>
    .gs-nivel-lista {
        list-style: none;
        margin: 0;
        padding: 0;
        display: grid;
        gap: 0.4rem;
    }
    .gs-nivel-linha {
        display: grid;
        grid-template-columns: auto 2rem minmax(0, 1fr) auto auto;
        align-items: center;
        gap: 0.6rem;
        padding: 0.5rem 0.6rem;
        border: 1px solid var(--color-base-300);
        border-radius: 0;
        background: var(--sys-superficie);
        cursor: grab;
    }
    .gs-nivel-arrastando {
        opacity: 0.5;
    }
    .gs-nivel-alvo {
        border-color: var(--sys-acento);
        box-shadow: inset 0 3px 0 var(--sys-acento);
    }
    .gs-nivel-alca {
        display: grid;
        place-items: center;
        color: var(--sys-muted);
    }
    .gs-nivel-alca :global(svg),
    .gs-nivel-mover :global(svg),
    .gs-nivel-seta :global(svg) {
        width: 1rem;
        height: 1rem;
    }
    .gs-nivel-posicao {
        display: grid;
        place-items: center;
        width: 2rem;
        height: 2rem;
        font-weight: 700;
        font-size: 0.85rem;
        color: var(--color-primary-content);
        background: var(--sys-dark);
    }
    .gs-nivel-unidade {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.35rem;
        min-width: 0;
        overflow-wrap: anywhere;
        color: var(--sys-texto);
    }
    .gs-nivel-expandir {
        display: inline-flex;
        align-items: center;
        gap: 0.3rem;
        padding: 0;
        border: 0;
        background: none;
        color: inherit;
        text-align: left;
        cursor: pointer;
        overflow-wrap: anywhere;
    }
    .gs-nivel-expandir:hover strong {
        text-decoration: underline;
    }
    .gs-nivel-expandir:focus-visible {
        outline: 2px solid var(--sys-acento);
        outline-offset: 2px;
    }
    .gs-nivel-seta {
        display: grid;
        place-items: center;
        color: var(--sys-muted);
    }
    .gs-nivel-valores,
    .gs-nivel-mover {
        display: inline-flex;
        gap: 0.25rem;
    }
    /* Botões quadrados do kit (§6): sem cantos arredondados. */
    .gs-nivel-valor,
    .gs-nivel-mover :global(.sys-botao) {
        min-width: 2rem;
        border-radius: 0;
        justify-content: center;
    }
    /* Lista do nível abaixo: linha inteira, recuada sob o nome do item. */
    .gs-nivel-filho {
        grid-column: 3 / -1;
        display: grid;
        gap: 0.4rem;
        padding: 0.5rem 0 0.25rem 0.75rem;
        border-left: 3px solid var(--sys-acento);
        cursor: default;
    }

    @media (max-width: 700px) {
        .gs-nivel-linha {
            grid-template-columns: auto 2rem minmax(0, 1fr);
        }
        .gs-nivel-valores,
        .gs-nivel-mover,
        .gs-nivel-filho {
            grid-column: 2 / -1;
        }
    }

    @media (prefers-reduced-motion: no-preference) {
        .gs-nivel-linha {
            transition: box-shadow 0.12s ease, opacity 0.12s ease;
        }
    }
</style>
