<script lang="ts">
    /**
     * Card do evento na matriz agenda × evento.
     *
     * Um desenho só para as duas matrizes: na **Programação** o card é o botão
     * que abre o evento para edição (`aoAbrir`); na **lista de presença** ele só
     * seleciona o evento já criado (`selecao`, com checkbox) — a matriz da lista
     * não cria, edita nem exclui eventos. A cor vem da unidade didática (§6).
     */
    import type { Snippet } from 'svelte';
    import ReprogramacaoEvento from '../../lib/ReprogramacaoEvento.svelte';
    import { estiloCor } from './cores';
    import type { EventoMatriz } from './tipos';

    interface Selecao {
        marcado: boolean;
        bloqueado: boolean;
        /** Nome acessível do checkbox (o card inteiro é o rótulo dele). */
        rotulo: string;
        aoAlternar: (campo: HTMLInputElement) => void;
    }

    let {
        evento,
        aoAbrir,
        titulo = '',
        selecao,
        selos,
    }: {
        evento: EventoMatriz;
        aoAbrir?: () => void;
        titulo?: string;
        selecao?: Selecao;
        /** Selos extras (listas já registradas, designação...) no rodapé do card. */
        selos?: Snippet;
    } = $props();

    let unica = $derived(evento.unidadesinfo.length === 1 ? evento.unidadesinfo[0] : null);
    let colorido = $derived(unica !== null && unica.cor !== '');
    let estilo = $derived(unica !== null ? estiloCor(unica.cor) : undefined);
</script>

{#snippet conteudo()}
    {#if unica}
        <strong>{unica.nome || evento.name}</strong>
    {:else if evento.unidadesinfo.length > 1}
        <span class="gs-matriz-unidades">
            {#each evento.unidadesinfo as unidade (unidade.id)}
                <span class="gs-matriz-unidade" class:gs-matriz-unidade-cor={unidade.cor !== ''}
                    style={estiloCor(unidade.cor)}>
                    {unidade.nome || `#${unidade.id}`}
                </span>
            {/each}
        </span>
    {:else}
        <strong>{evento.name}</strong>
    {/if}
    {#if evento.ordem > 0}
        <span class="gs-matriz-numero">Instrução {evento.ordem}/{evento.total}</span>
    {/if}
    {#if evento.docentes.length > 0}
        <span class="sys-muted">{evento.docentes.join(', ')}</span>
    {/if}
    {#if evento.subturmas.length > 0}
        <span class="sys-muted">Subturmas: {evento.subturmas.join(', ')}</span>
    {/if}
    <!-- Reprogramação lançada por lista de presença (unidade didática escolhida). -->
    <ReprogramacaoEvento reprogramacoes={evento.reprogramacoes} bloco />
    {#if selos}
        <span class="gs-matriz-selos">{@render selos()}</span>
    {/if}
{/snippet}

{#if selecao}
    <label class="gs-matriz-card gs-matriz-card-selecao" class:gs-matriz-card-cor={colorido}
        class:gs-matriz-card-marcado={selecao.marcado}
        class:gs-matriz-card-bloqueado={selecao.bloqueado}
        style={estilo} title={titulo || undefined}>
        <input type="checkbox" class="gs-matriz-marca" checked={selecao.marcado}
            disabled={selecao.bloqueado} aria-label={selecao.rotulo}
            onchange={(e) => selecao.aoAlternar(e.currentTarget)} />
        {@render conteudo()}
    </label>
{:else}
    <button type="button" class="gs-matriz-card" class:gs-matriz-card-cor={colorido}
        style={estilo} title={titulo || undefined} onclick={() => aoAbrir?.()}>
        {@render conteudo()}
    </button>
{/if}

<style>
    /* Card do evento: a cor da unidade vem do cadastro como chave da paleta — a
       tela só aplica a variável do tema (§6). */
    .gs-matriz-card {
        position: relative;
        display: grid;
        gap: 0.15rem;
        width: 100%;
        padding: 0.4rem 0.5rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-superficie);
        color: inherit;
        font: inherit;
        font-size: 0.85rem;
        text-align: left;
        cursor: pointer;
    }
    .gs-matriz-card:hover,
    .gs-matriz-card:focus-visible,
    .gs-matriz-card:focus-within {
        border-color: var(--sys-acento);
    }
    .gs-matriz-card-cor {
        background: var(--gs-cor-unidade);
        border-color: transparent;
        color: var(--gs-cor-fonte, var(--color-primary-content));
    }
    /* Seleção (lista de presença): o checkbox fica no canto e o texto reserva o
       espaço dele; o card marcado ganha o anel azul-claro do kit. */
    .gs-matriz-card-selecao {
        padding-right: 1.9rem;
    }
    .gs-matriz-marca {
        position: absolute;
        top: 0.4rem;
        right: 0.45rem;
        width: 1rem;
        height: 1rem;
        margin: 0;
        accent-color: var(--sys-brand);
    }
    .gs-matriz-card-marcado {
        box-shadow: 0 0 0 3px var(--sys-acento);
    }
    .gs-matriz-card-bloqueado {
        cursor: not-allowed;
        opacity: 0.6;
    }
    /* Evento com mais de uma unidade (dados anteriores ao modal de unidade única):
       cada unidade é uma faixa com a sua cor e a fonte ajustada ao contraste. */
    .gs-matriz-unidades {
        display: grid;
        gap: 0.15rem;
    }
    .gs-matriz-unidade {
        display: block;
        padding: 0.05rem 0.3rem;
        border-radius: calc(var(--sys-raio) / 2);
        background: var(--sys-fundo-subtil);
        color: var(--sys-texto);
        font-weight: 600;
    }
    .gs-matriz-unidade-cor {
        background: var(--gs-cor-unidade);
        color: var(--gs-cor-fonte, var(--color-primary-content));
    }
    /* Sobre a cor da unidade o texto de apoio herda a cor: o cinza do .sys-muted
       ficaria ilegível no card colorido. */
    .gs-matriz-card-cor .sys-muted {
        color: inherit;
        opacity: 0.85;
    }
    .gs-matriz-numero {
        font-size: 0.75rem;
        font-weight: 600;
    }
    .gs-matriz-selos {
        display: flex;
        flex-wrap: wrap;
        gap: 0.25rem;
        margin-top: 0.15rem;
    }
</style>
