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
    import { CheckOutline, UsersGroupOutline } from 'flowbite-svelte-icons';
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
        compacto = false,
    }: {
        evento: EventoMatriz;
        aoAbrir?: () => void;
        titulo?: string;
        selecao?: Selecao;
        /** Selos extras (listas já registradas, designação...) no rodapé do card. */
        selos?: Snippet;
        /**
         * Desenho compacto do `Painel de Programação.png` (Programação): fundo
         * claro com a faixa da cor da unidade à esquerda, a unidade, as subturmas
         * e a posição do encontro em selo; os docentes vão para a dica do card.
         */
        compacto?: boolean;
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

{#snippet conteudoCompacto()}
    <strong class="gs-matriz-compacto-nome">
        {unica ? (unica.nome || evento.name)
            : evento.unidadesinfo.length > 1
                ? evento.unidadesinfo.map((unidade) => unidade.nome || `#${unidade.id}`).join(' / ')
                : evento.name}
    </strong>
    {#if evento.subturmas.length > 0}
        <span class="gs-matriz-compacto-subturmas">
            <UsersGroupOutline /> {evento.subturmas.join(', ')}
        </span>
    {/if}
    {#if evento.ordem > 0}
        <span class="gs-matriz-compacto-ordem" title="Instrução {evento.ordem} de {evento.total} da unidade na agenda">
            {evento.ordem}/{evento.total}
        </span>
    {/if}
    <ReprogramacaoEvento reprogramacoes={evento.reprogramacoes} bloco />
    {#if selos}
        <span class="gs-matriz-selos">{@render selos()}</span>
    {/if}
{/snippet}

{#if compacto && !selecao}
    <button type="button" class="gs-matriz-compacto" class:gs-matriz-compacto-cor={unica !== null && unica.cor !== ''}
        style={estilo}
        title={[titulo, evento.docentes.length ? `Docentes: ${evento.docentes.join(', ')}` : ''].filter(Boolean).join(' — ') || undefined}
        onclick={() => aoAbrir?.()}>
        {@render conteudoCompacto()}
    </button>
{:else if selecao}
    <label class="gs-matriz-card gs-matriz-card-selecao" class:gs-matriz-card-cor={colorido && !compacto}
        class:gs-matriz-card-compacto={compacto}
        class:gs-matriz-compacto-cor={compacto && colorido}
        class:gs-matriz-card-marcado={selecao.marcado}
        class:gs-matriz-card-bloqueado={selecao.bloqueado}
        style={estilo} title={titulo || undefined}>
        <!-- O checkbox nativo fica transparente por cima da caixa desenhada (mantém
             teclado, foco e leitor de tela); a caixa mostra o estado: vazia ou
             preenchida em azul-marinho com o check branco. -->
        <input type="checkbox" class="gs-matriz-marca" checked={selecao.marcado}
            disabled={selecao.bloqueado} aria-label={selecao.rotulo}
            onchange={(e) => selecao.aoAlternar(e.currentTarget)} />
        <span class="gs-matriz-marca-caixa" class:gs-matriz-marca-caixa-marcada={selecao.marcado}
            aria-hidden="true">
            {#if selecao.marcado}
                <CheckOutline />
            {/if}
        </span>
        {#if compacto}
            {@render conteudoCompacto()}
        {:else}
            {@render conteudo()}
        {/if}
    </label>
{:else}
    <button type="button" class="gs-matriz-card" class:gs-matriz-card-cor={colorido}
        style={estilo} title={titulo || undefined} onclick={() => aoAbrir?.()}>
        {@render conteudo()}
    </button>
{/if}

<style>
    /* Card compacto da Programação: fundo claro, faixa da unidade à esquerda. */
    .gs-matriz-compacto {
        display: grid;
        justify-items: start;
        gap: 0.2rem;
        width: 100%;
        padding: 0.3rem 0.35rem 0.3rem 0.55rem;
        border: 0;
        border-left: 4px solid var(--color-base-300);
        border-radius: calc(var(--sys-raio) / 2);
        background: none;
        color: var(--sys-texto);
        font: inherit;
        font-size: 0.78rem;
        line-height: 1.25;
        text-align: left;
        cursor: pointer;
    }
    .gs-matriz-compacto-cor {
        border-left-color: var(--gs-cor-unidade);
    }
    /* Seleção (lista de presença e diário) no desenho compacto: a moldura do
       card com a faixa da unidade à esquerda e a caixa de marcação no canto. */
    .gs-matriz-card.gs-matriz-compacto-cor {
        border-left-color: var(--gs-cor-unidade);
    }
    .gs-matriz-card.gs-matriz-card-compacto {
        justify-items: start;
        gap: 0.2rem;
        padding: 0.35rem 2.1rem 0.35rem 0.55rem;
        border-left-width: 4px;
        font-size: 0.78rem;
        line-height: 1.25;
    }
    .gs-matriz-compacto:hover,
    .gs-matriz-compacto:focus-visible {
        background: var(--sys-fundo-subtil);
        outline: none;
    }
    .gs-matriz-compacto:focus-visible {
        box-shadow: 0 0 0 2px var(--sys-acento);
    }
    .gs-matriz-compacto-nome {
        font-weight: 650;
    }
    .gs-matriz-compacto-subturmas {
        display: inline-flex;
        align-items: center;
        gap: 0.25rem;
        color: var(--sys-muted);
    }
    .gs-matriz-compacto-subturmas :global(svg) {
        width: 0.85rem;
        height: 0.85rem;
        flex-shrink: 0;
    }
    /* Posição do encontro (N/M) em selo verde, como no modelo. */
    .gs-matriz-compacto-ordem {
        padding: 0.05rem 0.5rem;
        border-radius: 999px;
        background: color-mix(in srgb, var(--color-success) 22%, var(--sys-superficie));
        color: var(--sys-texto);
        font-size: 0.72rem;
        font-weight: 700;
    }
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
        padding-right: 2.1rem;
    }
    /* Checkbox nativo: mesmo lugar e tamanho da caixa desenhada, transparente
       e acima dela, para o clique, o teclado e o leitor de tela. */
    .gs-matriz-marca {
        position: absolute;
        top: 0.35rem;
        right: 0.4rem;
        z-index: 1;
        width: 1.25rem;
        height: 1.25rem;
        margin: 0;
        opacity: 0;
        cursor: inherit;
    }
    /* Caixa de marcação visível: legível também sobre a cor da unidade. */
    .gs-matriz-marca-caixa {
        position: absolute;
        top: 0.35rem;
        right: 0.4rem;
        display: grid;
        place-items: center;
        width: 1.25rem;
        height: 1.25rem;
        border: 2px solid var(--sys-brand);
        border-radius: calc(var(--sys-raio) / 2);
        background: var(--sys-superficie);
        color: var(--sys-superficie);
        box-shadow: 0 0 0 1px var(--sys-superficie);
        pointer-events: none;
    }
    .gs-matriz-marca-caixa :global(svg) {
        width: 0.9rem;
        height: 0.9rem;
        stroke-width: 3;
    }
    /* Marcado: preenchida em azul-marinho com o check branco. */
    .gs-matriz-marca-caixa-marcada {
        background: var(--sys-brand);
    }
    /* Foco pelo teclado no checkbox transparente: o anel aparece na caixa. */
    .gs-matriz-marca:focus-visible + .gs-matriz-marca-caixa {
        outline: 2px solid var(--sys-acento);
        outline-offset: 2px;
    }
    /* Card marcado: anel duplo (azul-marinho + azul-claro), visível em qualquer cor de unidade. */
    .gs-matriz-card-marcado {
        box-shadow: 0 0 0 2px var(--sys-brand), 0 0 0 5px var(--sys-acento);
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
        min-width: 0;
        margin-top: 0.15rem;
    }
    /* O selo do kit não quebra (`nowrap`, `flex-shrink: 0`): dentro do card ele
       quebra linha, senão um selo longo alarga a coluna do tempo e a tabela do
       dia ganha rolagem horizontal. `:global` porque o selo é o componente Selo. */
    .gs-matriz-selos :global(.sys-etiqueta) {
        flex-shrink: 1;
        max-width: 100%;
        white-space: normal;
        text-align: left;
        border-radius: var(--sys-raio);
    }
</style>
