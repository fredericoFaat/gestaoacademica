<script lang="ts">
    import Selo from '../lib/ui/Selo.svelte';
    /**
     * Explorador de formação (atalho do cartão de Relatório), no drawer do
     * assistente, aberto pelo canto esquerdo (§12).
     *
     * O grafo é expansível: começa nos cursos acadêmicos e cada nó busca os
     * vizinhos no backend (`explorador_expandir`). O app guarda as posições, o
     * modo Lista e o painel do nó selecionado — o canvas é o Svelte Flow.
     */
    import { onMount, tick } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import { aprisionarFoco } from '../lib/foco';
    import { SEM_DATA } from '../lib/datas';
    import CanvasExplorador from './explorador/CanvasExplorador.svelte';
    import type { ArestaExplorador, NoExplorador, NoGrafo } from './explorador/types';
    import Alerta from '../lib/ui/Alerta.svelte';

    let { config, naPagina = false, aoFechar = () => {} }: {
        config: ConfigApp;
        /**
         * Na página do Relatório detalhado: sem drawer, fundo, Fechar nem foco
         * preso — a navegação da página continua disponível.
         */
        naPagina?: boolean;
        aoFechar?: () => void;
    } = $props();

    /** Distância horizontal entre o nó e os filhos. */
    const COLUNA = 320;
    /** Altura de um card + respiro, no empilhamento dos filhos. */
    const LINHA = 104;

    let painel = $state<HTMLElement>();
    let canvas = $state<CanvasExplorador>();
    let nos = $state<NoExplorador[]>([]);
    let arestas = $state<ArestaExplorador[]>([]);
    let selecionado = $state<string | null>(null);
    let expandindo = $state<string | null>(null);
    let modo = $state<'mapa' | 'lista'>('mapa');
    let carregando = $state(true);
    let erro = $state('');
    let busca = $state('');
    let buscando = $state(false);
    let resultados = $state<NoGrafo[]>([]);

    let noSelecionado = $derived(nos.find((no) => no.chave === selecionado) ?? null);

    /** Lista em profundidade do grafo carregado, para o modo Lista. */
    let arvoreLista = $derived.by(() => {
        const porChave = new Map(nos.map((no) => [no.chave, no]));
        const filhos = new Map<string, string[]>();
        const comEntrada = new Set<string>();
        for (const aresta of arestas) {
            if (!porChave.has(aresta.de) || !porChave.has(aresta.para)) {
                continue;
            }
            comEntrada.add(aresta.para);
            const lista = filhos.get(aresta.de) ?? [];
            if (!lista.includes(aresta.para)) {
                lista.push(aresta.para);
            }
            filhos.set(aresta.de, lista);
        }
        let raizes = nos.filter((no) => !comEntrada.has(no.chave)).map((no) => no.chave);
        if (raizes.length === 0) {
            raizes = nos.map((no) => no.chave);
        }
        const saida: { no: NoExplorador; nivel: number }[] = [];
        const vistos = new Set<string>();
        const visitar = (chave: string, nivel: number): void => {
            if (vistos.has(chave)) return;
            const no = porChave.get(chave);
            if (!no) return;
            vistos.add(chave);
            saida.push({ no, nivel });
            for (const filho of filhos.get(chave) ?? []) {
                visitar(filho, nivel + 1);
            }
        };
        for (const raiz of raizes) {
            visitar(raiz, 0);
        }
        // Nó carregado pela busca que ainda não tem aresta também aparece.
        for (const no of nos) {
            visitar(no.chave, 0);
        }
        return saida;
    });

    /** Primeiro carregamento: os cursos acadêmicos são os pontos de partida. */
    async function iniciar(): Promise<void> {
        carregando = true;
        erro = '';
        const resposta = await operationApi<{ nos: NoGrafo[] }>(
            config.apiUrl, config.sesskey, 'explorador_iniciar');
        carregando = false;
        if (!resposta.ok) {
            erro = resposta.error;
            return;
        }
        nos = [];
        arestas = [];
        selecionado = null;
        adicionar(resposta.nos ?? [], null);
        await tick();
        canvas?.ajustar();
    }

    onMount(() => {
        void iniciar();
        if (!naPagina) {
            void tick().then(() => painel?.focus());
        }
    });

    /**
     * Acrescenta nós e arestas ao grafo, sem duplicar.
     *
     * Filhos entram à direita do pai, empilhados sem sobrepor o que já está na
     * coluna — o explorador não reorganiza o que o usuário já está lendo.
     */
    function adicionar(novos: NoGrafo[], pai: NoExplorador | null): void {
        const existentes = new Set(nos.map((no) => no.chave));
        const ocupados = new Map<number, number[]>();
        for (const no of nos) {
            const coluna = ocupados.get(no.x) ?? [];
            coluna.push(no.y);
            ocupados.set(no.x, coluna);
        }

        if (!pai) {
            // Raízes entram em uma coluna à esquerda, na ordem recebida.
            const raizes = novos.filter((no) => !existentes.has(no.chave));
            const x = 0;
            let y = 0;
            const usados = ocupados.get(x) ?? [];
            for (const no of raizes) {
                while (usados.some((valor) => Math.abs(valor - y) < LINHA)) {
                    y += LINHA;
                }
                nos.push({ ...no, x, y, expandido: false });
                usados.push(y);
                existentes.add(no.chave);
                y += LINHA;
            }
            return;
        }

        const x = pai.x + COLUNA;
        const usados = ocupados.get(x) ?? [];
        let y = pai.y;
        for (const no of novos) {
            if (!existentes.has(no.chave)) {
                while (usados.some((valor) => Math.abs(valor - y) < LINHA)) {
                    y += LINHA;
                }
                nos.push({ ...no, x, y, expandido: false });
                usados.push(y);
                existentes.add(no.chave);
                y += LINHA;
            }
            const chave = no.chave;
            if (!arestas.some((aresta) => aresta.de === pai.chave && aresta.para === chave)) {
                arestas.push({ de: pai.chave, para: chave, rotulo: '' });
            }
        }
    }

    /** Busca os vizinhos do nó e acrescenta ao grafo. */
    async function expandir(no: NoExplorador): Promise<void> {
        if (expandindo) return;
        expandindo = no.chave;
        erro = '';
        const resposta = await operationApi<{ nos: NoGrafo[]; arestas: ArestaExplorador[] }>(
            config.apiUrl, config.sesskey, 'explorador_expandir', { tipo: no.tipo, id: no.id });
        expandindo = null;
        if (!resposta.ok) {
            erro = resposta.error;
            return;
        }
        adicionar(resposta.nos ?? [], no);
        // O rótulo do vínculo vem do backend: as arestas novas entram com ele.
        for (const aresta of resposta.arestas ?? []) {
            const existente = arestas.find((item) => item.de === aresta.de && item.para === aresta.para);
            if (existente) {
                existente.rotulo = aresta.rotulo;
            }
        }
        no.expandido = true;
        selecionado = no.chave;
        await tick();
        canvas?.ajustar();
    }

    /** Busca por nome nos cadastros que iniciam o grafo. */
    async function pesquisar(evento: SubmitEvent): Promise<void> {
        evento.preventDefault();
        const termo = busca.trim();
        resultados = [];
        if (termo.length < 2) {
            erro = 'Digite ao menos duas letras para buscar.';
            return;
        }
        erro = '';
        buscando = true;
        const resposta = await operationApi<{ nos: NoGrafo[] }>(
            config.apiUrl, config.sesskey, 'explorador_buscar', { termo });
        buscando = false;
        if (!resposta.ok) {
            erro = resposta.error;
            return;
        }
        resultados = resposta.nos ?? [];
        if (resultados.length === 0) {
            erro = 'Nenhum cadastro encontrado com esse nome.';
        }
    }

    /** Coloca um resultado da busca como raiz do grafo. */
    function usarResultado(no: NoGrafo): void {
        resultados = [];
        busca = '';
        erro = '';
        adicionar([no], null);
        selecionado = no.chave;
        void tick().then(() => canvas?.ajustar());
    }

    function selecionar(chave: string): void {
        selecionado = chave === '' ? null : chave;
    }

    function fechar(): void {
        aoFechar();
    }

    function aoTeclar(evento: KeyboardEvent): void {
        // Na página não há camada a fechar nem foco a prender.
        if (naPagina) {
            return;
        }
        if (evento.key === 'Tab') {
            aprisionarFoco(evento, [painel], painel);
            return;
        }
        if (evento.key !== 'Escape') {
            return;
        }
        evento.preventDefault();
        fechar();
    }
</script>

<svelte:window onkeydown={aoTeclar} />

{#snippet corpo()}
        <div class="gs-explorador-barra">
            <form class="gs-explorador-busca" onsubmit={pesquisar} role="search">
                <label class="sys-label" for="gs-explorador-busca">Buscar no currículo</label>
                <div class="gs-explorador-busca-linha">
                    <input id="gs-explorador-busca" class="sys-campo" type="search" bind:value={busca}
                        placeholder="Curso, unidade, conteúdo, competência…" />
                    <button type="submit" class="sys-botao sys-botao-contorno sys-botao-sm"
                        disabled={buscando} aria-busy={buscando}>Buscar</button>
                </div>
            </form>

            <div class="gs-explorador-acoes">
                <div class="gs-explorador-modo" role="group" aria-label="Modo de visualização">
                    <button type="button" class="sys-botao sys-botao-sm"
                        class:sys-botao-primario={modo === 'mapa'} class:sys-botao-contorno={modo !== 'mapa'}
                        aria-pressed={modo === 'mapa'} onclick={() => (modo = 'mapa')}>Mapa</button>
                    <button type="button" class="sys-botao sys-botao-sm"
                        class:sys-botao-primario={modo === 'lista'} class:sys-botao-contorno={modo !== 'lista'}
                        aria-pressed={modo === 'lista'} onclick={() => (modo = 'lista')}>Lista</button>
                </div>
                <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" onclick={() => void iniciar()}>
                    Recomeçar
                </button>
            </div>
        </div>

        {#if resultados.length > 0}
            <ul class="gs-explorador-resultados" aria-label="Resultados da busca">
                {#each resultados as resultado (resultado.chave)}
                    <li>
                        <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm"
                            onclick={() => usarResultado(resultado)}>
                            <span class="gs-explorador-resultado-tipo">{resultado.rotulo}</span>
                            {resultado.nome}
                            {#if resultado.codigo}<span class="sys-muted">· {resultado.codigo}</span>{/if}
                        </button>
                    </li>
                {/each}
            </ul>
        {/if}

        {#if erro}
            <Alerta tom="erro" papel="alert">{erro}</Alerta>
        {/if}

        {#if carregando}
            <p class="sys-muted" role="status" aria-busy="true">Carregando o currículo…</p>
        {:else if nos.length === 0}
            <p class="sys-vazio">
                Nenhum curso acadêmico cadastrado. Cadastre um curso e o vínculo dele com currículo
                e perfil por competências para navegar a formação, ou use a busca acima.
            </p>
        {:else}
            <div class="gs-explorador-grade">
                <div class="gs-explorador-visao">
                    {#if modo === 'mapa'}
                        <CanvasExplorador bind:this={canvas} {nos} {arestas} {selecionado}
                            {expandindo} rotulo="Explorador de formação"
                            vazio="Use a busca para começar por outro cadastro."
                            aoSelecionar={selecionar} aoExpandir={(no) => void expandir(no)} />
                    {:else}
                        <ul class="gs-explorador-lista" aria-label="Grafo do explorador em lista">
                            {#each arvoreLista as item (item.no.chave)}
                                <li style:padding-left={`${item.nivel * 1.1}rem`}
                                    class:gs-explorador-lista-ativa={selecionado === item.no.chave}>
                                    <button type="button" class="gs-explorador-lista-item"
                                        onclick={() => selecionar(item.no.chave)}>
                                        <span class="gs-explorador-lista-tipo">{item.no.rotulo}</span>
                                        <strong>{item.no.nome || 'Sem nome'}</strong>
                                        <span class="sys-muted">
                                            {item.no.codigo || SEM_DATA}{item.no.meta ? ` · ${item.no.meta}` : ''}
                                        </span>
                                        {#each item.no.selos as selo (selo)}
                                            <Selo tom="neutro">{selo}</Selo>
                                        {/each}
                                    </button>
                                    {#if item.no.expansivel && !item.no.expandido}
                                        <button type="button"
                                            class="sys-botao sys-botao-contorno sys-botao-xs"
                                            onclick={() => void expandir(item.no)}
                                            disabled={expandindo === item.no.chave}>
                                            {expandindo === item.no.chave ? 'Abrindo…' : 'Expandir'}
                                        </button>
                                    {/if}
                                </li>
                            {/each}
                        </ul>
                    {/if}
                </div>

                <aside class="sys-cartao gs-explorador-painel" aria-label="Detalhes do nó selecionado">
                    <div class="sys-cartao-corpo">
                        {#if noSelecionado}
                            <div class="sys-faixa-escura">
                                <h3>{noSelecionado.nome || 'Sem nome'}</h3>
                            </div>
                            <p class="sys-muted gs-explorador-painel-tipo">{noSelecionado.rotulo}</p>
                            <dl class="gs-explorador-detalhes">
                                <dt>Título</dt>
                                <dd>{noSelecionado.codigo || SEM_DATA}</dd>
                                {#if noSelecionado.meta}
                                    <dt>Identificação</dt>
                                    <dd>{noSelecionado.meta}</dd>
                                {/if}
                                {#if noSelecionado.selos.length > 0}
                                    <dt>Natureza</dt>
                                    <dd>{noSelecionado.selos.join(' · ')}</dd>
                                {/if}
                                <dt>Descrição</dt>
                                <dd>{noSelecionado.descricao || SEM_DATA}</dd>
                            </dl>
                            {#if noSelecionado.expansivel && !noSelecionado.expandido}
                                <button type="button" class="sys-botao sys-botao-primario sys-botao-sm"
                                    onclick={() => void expandir(noSelecionado!)}
                                    disabled={expandindo === noSelecionado.chave}
                                    aria-busy={expandindo === noSelecionado.chave}>
                                    {expandindo === noSelecionado.chave ? 'Abrindo…' : 'Expandir vizinhos'}
                                </button>
                            {:else if noSelecionado.expandido}
                                <p class="sys-muted gs-explorador-painel-nota">Vizinhos já carregados no grafo.</p>
                            {/if}
                        {:else}
                            <div class="sys-faixa-escura">
                                <h3>Como usar</h3>
                            </div>
                            <p class="sys-muted gs-explorador-painel-nota">
                                Clique em um nó para ver os detalhes e em <strong>Expandir</strong> para
                                carregar o próximo nível da formação. O mapa abre nos cursos acadêmicos;
                                a busca começa por qualquer cadastro do currículo.
                            </p>
                        {/if}
                    </div>
                </aside>
            </div>
        {/if}
{/snippet}

{#if naPagina}
    <!-- Seção do Relatório detalhado: o explorador abre no painel da página,
         sem drawer e sem camada (§1). -->
    <section class="gs-painel-relatorio" aria-labelledby="gs-explorador-titulo">
        <div class="sys-faixa-escura">
            <h2 id="gs-explorador-titulo">Explorador de formação</h2>
            <p class="sys-muted">
                Do curso acadêmico ao conteúdo curricular e às competências — expanda os nós
                para percorrer currículo, ementas, conteúdos, perfis e contextos.
            </p>
        </div>
        <div class="gs-explorador-corpo">
            {@render corpo()}
        </div>
    </section>
{:else}
    <div class="sys-painel-fundo" onclick={fechar} aria-hidden="true"></div>
    <div class="sys-painel gs-drawer-design" role="dialog" aria-modal="true"
        aria-labelledby="gs-explorador-titulo" tabindex="-1" bind:this={painel}>
        <div class="sys-painel-cabecalho">
            <div class="sys-faixa-escura">
                <h2 id="gs-explorador-titulo">Explorador de formação</h2>
                <p class="sys-muted">
                    Do curso acadêmico ao conteúdo curricular e às competências — expanda os nós
                    para percorrer currículo, ementas, conteúdos, perfis e contextos.
                </p>
            </div>
            <button type="button" class="sys-botao sys-botao-fantasma sys-botao-sm" onclick={fechar}>Fechar</button>
        </div>
        <div class="sys-painel-corpo gs-explorador-corpo">
            {@render corpo()}
        </div>
    </div>
{/if}

<style>
    .gs-explorador-corpo {
        display: grid;
        gap: 0.9rem;
    }
    .gs-explorador-barra {
        display: flex;
        flex-wrap: wrap;
        align-items: end;
        justify-content: space-between;
        gap: 0.75rem;
    }
    .gs-explorador-busca {
        flex: 1 1 22rem;
        display: grid;
        gap: 0.3rem;
    }
    .gs-explorador-busca-linha {
        display: flex;
        gap: 0.5rem;
    }
    .gs-explorador-acoes {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.6rem;
    }
    .gs-explorador-modo {
        display: inline-flex;
        gap: 0.35rem;
    }
    .gs-explorador-resultados {
        display: flex;
        flex-wrap: wrap;
        gap: 0.4rem;
        margin: 0;
        padding: 0;
        list-style: none;
    }
    .gs-explorador-resultados .sys-botao {
        justify-content: flex-start;
        gap: 0.35rem;
    }
    .gs-explorador-resultado-tipo {
        font-size: 0.7rem;
        text-transform: uppercase;
        letter-spacing: 0.02em;
        color: var(--sys-muted);
    }
    .gs-explorador-grade {
        display: grid;
        grid-template-columns: minmax(0, 1fr) 20rem;
        gap: 1rem;
        align-items: start;
    }
    .gs-explorador-visao {
        min-width: 0;
    }
    .gs-explorador-painel {
        position: sticky;
        top: 0;
    }
    .gs-explorador-painel-tipo {
        margin: 0 0 0.6rem;
        font-size: 0.8rem;
    }
    .gs-explorador-detalhes {
        display: grid;
        grid-template-columns: auto minmax(0, 1fr);
        gap: 0.25rem 0.6rem;
        margin: 0 0 0.75rem;
        font-size: 0.82rem;
    }
    .gs-explorador-detalhes dt {
        color: var(--sys-muted);
        font-weight: 600;
    }
    .gs-explorador-detalhes dd {
        margin: 0;
        overflow-wrap: anywhere;
    }
    .gs-explorador-painel-nota {
        margin: 0;
        font-size: 0.82rem;
    }
    .gs-explorador-lista {
        display: flex;
        flex-direction: column;
        gap: 0.3rem;
        margin: 0;
        padding: 0;
        list-style: none;
        max-height: 34rem;
        overflow: auto;
    }
    .gs-explorador-lista li {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.5rem;
        padding: 0.25rem 0.4rem;
        border-left: 3px solid var(--color-base-300);
    }
    .gs-explorador-lista-ativa {
        border-left-color: var(--color-accent);
        background: var(--sys-fundo-subtil);
    }
    .gs-explorador-lista-item {
        display: inline-flex;
        flex-wrap: wrap;
        align-items: baseline;
        gap: 0.35rem;
        flex: 1 1 18rem;
        padding: 0;
        border: 0;
        background: none;
        color: inherit;
        font: inherit;
        font-size: 0.85rem;
        text-align: left;
        cursor: pointer;
    }
    .gs-explorador-lista-item:focus-visible {
        outline: 2px solid var(--color-primary);
        outline-offset: 2px;
        border-radius: 2px;
    }
    .gs-explorador-lista-tipo {
        font-size: 0.65rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.02em;
        color: var(--sys-muted);
    }
    @media (max-width: 1000px) {
        .gs-explorador-grade {
            grid-template-columns: minmax(0, 1fr);
        }
        .gs-explorador-painel {
            position: static;
        }
    }
</style>
