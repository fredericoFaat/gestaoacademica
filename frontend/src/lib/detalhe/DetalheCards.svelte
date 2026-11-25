<script lang="ts">
    /**
     * Cards de identificação e de informações do registro nos drawers de Detalhes
     * e nos modais de Análise, Arquivo e Registrar ciência (AGENTS.md §12).
     *
     * Mesma grade e mesma fonte em todos: rótulo, valor e uma nota curta. A tela só
     * passa os itens; o desenho fica aqui. Opcionais de cada card:
     * - `href` + `textoLink`: o valor vira o botão de abrir um arquivo (anexo e
     *   campos de upload do formulário);
     * - `novo`: o selo laranja "Nova" ao lado do rótulo (o que mudou desde a última
     *   leitura, §11);
     * - `largo`: o card ocupa a linha inteira (textos longos: conteúdo do aviso,
     *   observações, campos de texto do formulário).
     */
    import { SEM_DATA } from '../datas';
    import SeloNovo from '../SeloNovo.svelte';

    type CardDetalhe = {
        rotulo: string;
        valor: string;
        nota?: string;
        href?: string;
        textoLink?: string;
        novo?: boolean;
        largo?: boolean;
    };

    let {
        cards,
    }: {
        cards: CardDetalhe[];
    } = $props();
</script>

{#if cards.length > 0}
    <div class="gs-detalhe-cards">
        {#each cards as card, indice (`${indice}-${card.rotulo}`)}
            <div class="sys-cartao" class:gs-detalhe-card-largo={card.largo}>
                <div class="sys-cartao-corpo">
                    <p class="gs-detalhe-card-rotulo">
                        {card.rotulo}{#if card.novo} <SeloNovo />{/if}
                    </p>
                    {#if card.href}
                        <p class="gs-detalhe-card-valor">
                            <a class="sys-botao sys-botao-contorno sys-botao-sm" href={card.href}>
                                {card.textoLink || 'Abrir'}
                            </a>
                        </p>
                    {:else}
                        <p class="gs-detalhe-card-valor" class:gs-detalhe-card-texto={card.largo}>
                            {card.valor || SEM_DATA}
                        </p>
                    {/if}
                    {#if card.nota}
                        <p class="sys-muted gs-detalhe-card-nota">{card.nota}</p>
                    {/if}
                </div>
            </div>
        {/each}
    </div>
{/if}

<style>
    .gs-detalhe-cards {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(9.5rem, 1fr));
        gap: 0.6rem;
    }

    /* Texto longo: o card ocupa a linha toda. */
    .gs-detalhe-card-largo {
        grid-column: 1 / -1;
    }

    .gs-detalhe-card-rotulo {
        margin: 0;
        font-size: 0.72rem;
        text-transform: uppercase;
        letter-spacing: 0.03em;
        color: var(--sys-muted);
    }

    .gs-detalhe-card-valor {
        margin: 0.15rem 0 0;
        font-size: 0.95rem;
        font-weight: 650;
        color: var(--sys-texto);
        overflow-wrap: anywhere;
    }

    /* No card largo o valor é texto corrido: peso normal e quebras preservadas. */
    .gs-detalhe-card-texto {
        font-weight: 400;
        white-space: pre-wrap;
    }

    .gs-detalhe-card-nota {
        margin: 0.15rem 0 0;
        font-size: 0.75rem;
    }
</style>
