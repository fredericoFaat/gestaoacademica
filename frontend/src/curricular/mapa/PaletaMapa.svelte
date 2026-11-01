<script lang="ts">
    // Paleta do mapa: busca sem acento, atalho para criar cada tipo de nó e a
    // lista dos registros já existentes (arrastar para o canvas posiciona,
    // soltar sobre um nó cria o vínculo).
    import type { NoMapaBase } from './tipos';

    let {
        nos,
        ordem,
        rotulos,
        criaveis,
        dica,
        aoFocar,
        aoCriar,
    }: {
        nos: NoMapaBase[];
        /** Ordem dos grupos na paleta. */
        ordem: string[];
        /** Rótulo de cada entidade. */
        rotulos: Record<string, string>;
        /** Entidades com atalho `+ Novo` (as demais vêm de outro fluxo). */
        criaveis: string[];
        /** Dica fixa no rodapé da paleta. */
        dica: string;
        aoFocar: (chave: string) => void;
        aoCriar: (entidade: string) => void;
    } = $props();

    let filtro = $state('');

    function normalizar(texto: string): string {
        return texto.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
    }

    let grupos = $derived.by(() => {
        const busca = normalizar(filtro.trim());
        return ordem.map((entidade) => ({
            entidade,
            itens: nos
                .filter((no) => no.entidade === entidade
                    && (busca === '' || normalizar(`${no.nome} ${no.codigo}`).includes(busca)))
                .sort((a, b) => a.nome.localeCompare(b.nome, 'pt-BR')),
        }));
    });

    function iniciarArraste(evento: DragEvent, chave: string): void {
        if (!evento.dataTransfer) return;
        evento.dataTransfer.setData('application/json', JSON.stringify({ chave }));
        evento.dataTransfer.setData('text/plain', chave);
        evento.dataTransfer.effectAllowed = 'copy';
    }
</script>

<div class="gs-paleta">
    <h3 class="gs-paleta-titulo">Paleta</h3>
    <input type="search" class="sys-campo" placeholder="Buscar nome ou título…"
        aria-label="Buscar no mapa" bind:value={filtro} />

    {#each grupos as grupo (grupo.entidade)}
        <section class="gs-paleta-grupo" aria-labelledby={`gs-paleta-${grupo.entidade}`}>
            <div class="gs-paleta-cabecalho">
                <h4 class="gs-paleta-rotulo" id={`gs-paleta-${grupo.entidade}`}>
                    {rotulos[grupo.entidade]}
                </h4>
                {#if criaveis.includes(grupo.entidade)}
                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                        aria-label={`Novo ${rotulos[grupo.entidade].toLowerCase()}`}
                        onclick={() => aoCriar(grupo.entidade)}>+ Novo</button>
                {/if}
            </div>

            {#if grupo.itens.length === 0}
                <p class="sys-muted gs-paleta-vazio">
                    {filtro.trim() ? 'Nenhum resultado.' : 'Nada cadastrado ainda.'}
                </p>
            {:else}
                <ul class="gs-paleta-lista">
                    {#each grupo.itens as no (no.chave)}
                        <li>
                            <button type="button" class="gs-paleta-item" draggable="true"
                                ondragstart={(evento) => iniciarArraste(evento, no.chave)}
                                onclick={() => aoFocar(no.chave)}>
                                <span class="gs-paleta-nome">{no.nome || 'Sem nome'}</span>
                                <span class="gs-paleta-codigo">{no.codigo || 'rascunho'}</span>
                            </button>
                        </li>
                    {/each}
                </ul>
            {/if}
        </section>
    {/each}

    <p class="sys-muted gs-paleta-dica">{dica}</p>
</div>

<style>
    .gs-paleta {
        display: grid;
        gap: 0.5rem;
        align-content: start;
        min-width: 0;
        max-height: 34rem;
        overflow: auto;
        padding: 0.6rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio-card);
        background: var(--sys-superficie);
    }
    .gs-paleta-titulo {
        font-size: 0.95rem;
        font-weight: 700;
        color: var(--sys-dark);
        margin: 0;
    }
    .gs-paleta-grupo {
        display: grid;
        gap: 0.3rem;
    }
    .gs-paleta-cabecalho {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.35rem;
    }
    .gs-paleta-rotulo {
        font-size: 0.68rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: var(--sys-muted);
        margin: 0;
    }
    .gs-paleta-lista {
        display: grid;
        gap: 0.25rem;
        margin: 0;
        padding: 0;
        list-style: none;
    }
    .gs-paleta-item {
        display: grid;
        width: 100%;
        gap: 0.05rem;
        padding: 0.3rem 0.45rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-fundo-subtil);
        color: inherit;
        font: inherit;
        text-align: left;
        cursor: grab;
    }
    .gs-paleta-item:active {
        cursor: grabbing;
    }
    .gs-paleta-item:focus-visible {
        outline: 2px solid var(--color-primary);
        outline-offset: 1px;
    }
    .gs-paleta-nome {
        font-size: 0.8rem;
        font-weight: 600;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
    .gs-paleta-codigo {
        font-size: 0.66rem;
        color: var(--sys-muted);
    }
    .gs-paleta-vazio,
    .gs-paleta-dica {
        margin: 0;
        font-size: 0.7rem;
    }
    @media (max-width: 1100px) {
        .gs-paleta {
            max-height: 14rem;
        }
    }
</style>
