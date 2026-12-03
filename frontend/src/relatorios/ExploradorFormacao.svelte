<script lang="ts">
    import Selo from '../lib/ui/Selo.svelte';
    /**
     * Explorador de competências (atalho do cartão de Relatório), no drawer do
     * assistente, aberto pelo canto esquerdo (§12).
     *
     * O grafo é expansível: começa nos cursos acadêmicos e cada nó busca os
     * vizinhos no backend (`explorador_expandir`). O app guarda as posições, o
     * modo Lista e o painel do nó selecionado — o canvas é o Svelte Flow.
     */
    import { onMount, tick, untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import { aprisionarFoco } from '../lib/foco';
    import { SEM_DATA } from '../lib/datas';
    import CanvasExplorador from './explorador/CanvasExplorador.svelte';
    import type { ArestaExplorador, NoExplorador, NoGrafo } from './explorador/types';
    import Alerta from '../lib/ui/Alerta.svelte';
    import MultiSelect from '../lib/MultiSelect.svelte';
    import type { Opcao } from '../lib/types';
    import { TelaCheia } from './explorador/telaCheia.svelte';
    import { CompressOutline, ExpandOutline } from 'flowbite-svelte-icons';

    let { config, naPagina = false, aoFechar = () => {}, filtrosIniciais = null }: {
        config: ConfigApp;
        /**
         * Filtros pré-marcados na primeira carga (o Cronograma de aprendizagem abre o
         * Explorador já no curso, currículo, unidade e competências da unidade). Só os
         * ids que existem no grafo entram.
         */
        filtrosIniciais?: Partial<Record<string, number[]>> | null;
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
    /** Aviso da expansão completa interrompida pelo teto do servidor. */
    let aviso = $state('');
    let noSelecionado = $derived(nos.find((no) => no.chave === selecionado) ?? null);

    /**
     * Filtros da formação, na ordem da cadeia. Cada filtro mostra o **caminho**
     * do cadastro escolhido: subindo até o curso e descendo até os contextos
     * ocupacionais (e daí às competências, perfis e ocupações) — só por ligações que andam na
     * direção da cadeia (`NIVEL`). Sem essa regra o grafo expandido, que tem
     * ligações de volta (competência → perfil → curso), alcançaria tudo.
     */
    type TipoFiltroExplorador = 'ocupacao' | 'contexto' | 'perfil' | 'competencia'
        | 'curso' | 'curriculo' | 'unidade' | 'ementa' | 'conteudo';
    // Na ordem das colunas do mapa (esquerda → direita).
    const FILTROS: { tipo: TipoFiltroExplorador; rotulo: string }[] = [
        { tipo: 'curso', rotulo: 'Curso' },
        { tipo: 'curriculo', rotulo: 'Currículo' },
        { tipo: 'unidade', rotulo: 'Unidade didática' },
        { tipo: 'ementa', rotulo: 'Ementa' },
        { tipo: 'conteudo', rotulo: 'Conteúdo curricular' },
        { tipo: 'contexto', rotulo: 'Contexto ocupacional' },
        { tipo: 'competencia', rotulo: 'Competência' },
        { tipo: 'perfil', rotulo: 'Perfil por competências' },
        { tipo: 'ocupacao', rotulo: 'Ocupação' },
    ];
    /**
     * Posição de cada tipo na cadeia da formação: o conteúdo curricular se liga
     * ao contexto ocupacional, que leva às competências (e daí aos perfis) e às
     * ocupações (e daí às certificações).
     */
    const NIVEL: Record<string, number> = {
        curso: 0, curriculo: 1, unidade: 2, ementa: 3, conteudo: 4, contexto: 5,
        competencia: 6, ocupacao: 6, perfil: 7, certificacao: 7,
    };
    /**
     * Multisseleção por tipo (ids do cadastro; a chave do nó é `tipo:id`). Os
     * itens marcados no mesmo filtro **somam** os caminhos (OU); filtros de
     * tipos diferentes continuam se cruzando (E).
     */
    let filtros = $state<Record<TipoFiltroExplorador, number[]>>({
        ocupacao: [], contexto: [], perfil: [], competencia: [],
        curso: [], curriculo: [], unidade: [], ementa: [], conteudo: [],
    });
    let algumFiltro = $derived(FILTROS.some(({ tipo }) => filtros[tipo].length > 0));
    /** Nome de cada id por tipo, para as etiquetas do multisseletor. */
    let nomesPorTipo = $derived.by(() => {
        const saida = {} as Record<TipoFiltroExplorador, Record<number, string>>;
        for (const { tipo } of FILTROS) saida[tipo] = {};
        for (const no of nos) {
            const tipo = no.tipo as TipoFiltroExplorador;
            if (saida[tipo]) saida[tipo][no.id] = no.nome || 'Sem nome';
        }
        return saida;
    });

    /** Vizinhos de cada nó, nos dois sentidos da aresta. */
    let vizinhos = $derived.by(() => {
        const mapa = new Map<string, Set<string>>();
        const ligar = (de: string, para: string): void => {
            const lista = mapa.get(de) ?? new Set<string>();
            lista.add(para);
            mapa.set(de, lista);
        };
        for (const aresta of arestas) {
            ligar(aresta.de, aresta.para);
            ligar(aresta.para, aresta.de);
        }
        return mapa;
    });
    let tipoPorChave = $derived(new Map(nos.map((no) => [no.chave, no.tipo])));

    /** Caminho do cadastro: sobe pelos níveis menores e desce pelos maiores. */
    function caminho(origem: string): Set<string> {
        const conjunto = new Set<string>([origem]);
        const nivel = (chave: string): number => NIVEL[tipoPorChave.get(chave) ?? ''] ?? 99;
        for (const sentido of [-1, 1]) {
            const fila = [origem];
            const vistos = new Set<string>(fila);
            while (fila.length > 0) {
                const atual = fila.shift()!;
                for (const chave of vizinhos.get(atual) ?? []) {
                    if (vistos.has(chave)) continue;
                    if (Math.sign(nivel(chave) - nivel(atual)) !== sentido) continue;
                    vistos.add(chave);
                    conjunto.add(chave);
                    fila.push(chave);
                }
            }
        }
        return conjunto;
    }

    let recortes = $derived.by(() => {
        const saida = {} as Record<TipoFiltroExplorador, Set<string> | null>;
        for (const { tipo } of FILTROS) {
            if (filtros[tipo].length === 0) {
                saida[tipo] = null;
                continue;
            }
            // União dos caminhos dos itens marcados neste filtro.
            const uniao = new Set<string>();
            for (const id of filtros[tipo]) {
                for (const chave of caminho(`${tipo}:${id}`)) uniao.add(chave);
            }
            saida[tipo] = uniao;
        }
        return saida;
    });

    /** Chaves que passam por todos os recortes, menos o do tipo `exceto`. */
    function interseccao(exceto: TipoFiltroExplorador | null): Set<string> {
        let chaves = nos.map((no) => no.chave);
        for (const { tipo } of FILTROS) {
            const recorte = recortes[tipo];
            if (tipo !== exceto && recorte) chaves = chaves.filter((chave) => recorte.has(chave));
        }
        return new Set(chaves);
    }

    let visiveis = $derived(interseccao(null));
    let nosVisiveis = $derived(algumFiltro ? nos.filter((no) => visiveis.has(no.chave)) : nos);
    let arestasVisiveis = $derived(algumFiltro
        ? arestas.filter((aresta) => visiveis.has(aresta.de) && visiveis.has(aresta.para))
        : arestas);

    /**
     * Destaque do nó clicado: o caminho dele na cadeia da formação (a mesma
     * regra dos filtros), dentro do que está visível; o resto do mapa esmaece,
     * com as linhas e os rótulos. Sem seleção, nada é esmaecido.
     */
    let destacados = $derived.by<Set<string> | null>(() => {
        if (!selecionado || !visiveis.has(selecionado)) return null;
        const conjunto = caminho(selecionado);
        for (const chave of conjunto) {
            if (!visiveis.has(chave)) conjunto.delete(chave);
        }
        return conjunto;
    });

    /**
     * Opções de cada filtro: os cadastros do tipo que cabem nos outros filtros,
     * mais os já marcados nele (senão a marcação sumiria da lista ao cruzar).
     */
    let opcoes = $derived.by(() => {
        const saida = {} as Record<TipoFiltroExplorador, Opcao[]>;
        for (const { tipo } of FILTROS) {
            const cabem = interseccao(tipo);
            const marcados = new Set(filtros[tipo]);
            saida[tipo] = nos
                .filter((no) => no.tipo === tipo && (cabem.has(no.chave) || marcados.has(no.id)))
                .sort((a, b) => a.nome.localeCompare(b.nome))
                .map((no) => ({ id: no.id, nome: no.nome || 'Sem nome' }));
        }
        return saida;
    });

    // O mapa se reenquadra quando o recorte muda (o MultiSelect só faz bind).
    let assinaturaFiltros = $derived(FILTROS.map(({ tipo }) => filtros[tipo].join(',')).join('|'));
    let primeiraAssinatura = true;
    $effect(() => {
        void assinaturaFiltros;
        if (primeiraAssinatura) {
            primeiraAssinatura = false;
            return;
        }
        // O nó destacado que saiu do recorte deixa de valer. `untrack`: clicar em
        // um nó não pode disparar o reenquadramento.
        untrack(() => {
            if (selecionado && !visiveis.has(selecionado)) selecionado = null;
        });
        void tick().then(() => canvas?.ajustar());
    });

    function limparFiltros(): void {
        for (const { tipo } of FILTROS) filtros[tipo] = [];
        selecionado = null;
    }

    /** Lista em profundidade do grafo carregado, para o modo Lista. */
    let arvoreLista = $derived.by(() => {
        const nos = nosVisiveis;
        const arestas = arestasVisiveis;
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
        // Nó solto (sem aresta) também aparece.
        for (const no of nos) {
            visitar(no.chave, 0);
        }
        return saida;
    });

    /**
     * Primeiro carregamento: o grafo inteiro já expandido (`explorador_tudo`),
     * a partir dos cursos acadêmicos. As arestas chegam na ordem da expansão e
     * a origem de cada uma é o nó que a expandiu: os filhos entram à direita do
     * pai pela mesma `adicionar()` do Expandir manual. Acima do teto do
     * servidor (`truncado`), os nós ainda não expandidos mantêm o Expandir.
     */
    async function iniciar(): Promise<void> {
        carregando = true;
        erro = '';
        aviso = '';
        for (const { tipo } of FILTROS) filtros[tipo] = [];
        const resposta = await operationApi<{
            nos: NoGrafo[];
            arestas: ArestaExplorador[];
            raizes: string[];
            expandidos: string[];
            truncado: boolean;
        }>(config.apiUrl, config.sesskey, 'explorador_tudo');
        carregando = false;
        if (!resposta.ok) {
            erro = resposta.error;
            return;
        }
        nos = [];
        arestas = [];
        selecionado = null;
        const porChave = new Map((resposta.nos ?? []).map((no) => [no.chave, no]));
        const raizes = new Set(resposta.raizes ?? []);
        adicionar((resposta.nos ?? []).filter((no) => raizes.has(no.chave)), null);

        // Filhos de cada nó expandido, na ordem em que o servidor expandiu.
        const filhos = new Map<string, NoGrafo[]>();
        for (const aresta of resposta.arestas ?? []) {
            const filho = porChave.get(aresta.para);
            if (!filho) continue;
            filhos.set(aresta.de, [...(filhos.get(aresta.de) ?? []), filho]);
        }
        for (const [chavePai, lista] of filhos) {
            const pai = nos.find((no) => no.chave === chavePai);
            if (pai) adicionar(lista, pai);
        }
        // Rótulo de cada vínculo, como no Expandir manual.
        for (const aresta of resposta.arestas ?? []) {
            const existente = arestas.find((item) => item.de === aresta.de && item.para === aresta.para);
            if (existente) existente.rotulo = aresta.rotulo;
        }
        const expandidos = new Set(resposta.expandidos ?? []);
        for (const no of nos) {
            no.expandido = expandidos.has(no.chave);
        }
        organizar();
        if (resposta.truncado) {
            aviso = 'O currículo é grande: parte dos nós ficou recolhida. Use Expandir neles para continuar.';
        }
        await tick();
        canvas?.ajustar();
    }

    /**
     * Tela cheia do explorador (filtros, modos, canvas e painel do nó), pelo
     * controle de `explorador/telaCheia.svelte.ts`.
     */
    let areaTela = $state<HTMLElement>();
    const tela = new TelaCheia(() => void tick().then(() => canvas?.ajustar()));

    onMount(() => {
        void iniciar().then(() => {
            if (!filtrosIniciais) return;
            for (const { tipo } of FILTROS) {
                const existentes = new Set(nos.filter((no) => no.tipo === tipo).map((no) => no.id));
                filtros[tipo] = (filtrosIniciais[tipo] ?? []).map(Number).filter((id) => existentes.has(id));
            }
        });
        if (!naPagina) {
            void tick().then(() => painel?.focus());
        }
        return () => tela.destruir();
    });

    /**
     * Coluna de cada tipo, da esquerda para a direita, na ordem da cadeia: curso,
     * currículo, unidade didática, ementa, conteúdo curricular, contexto
     * ocupacional, competência, perfil por competências e ocupação. A
     * certificação, quando aparece, fica com a ocupação.
     */
    const COLUNA_DO_TIPO: Record<string, number> = {
        curso: 0, curriculo: 1, unidade: 2, ementa: 3, conteudo: 4,
        contexto: 5, competencia: 6, perfil: 7, ocupacao: 8, certificacao: 8,
    };
    /**
     * Ordem de montagem das colunas: do curso para a direita, para cada coluna se
     * ordenar pelos vizinhos já posicionados.
     */
    const ORDEM_COLUNAS = [0, 1, 2, 3, 4, 5, 6, 7, 8];

    /**
     * Organiza o mapa nas colunas por tipo: cada coluna centrada no eixo e
     * ordenada pela altura média dos vizinhos já posicionados (baricentro), para
     * as linhas cruzarem o mínimo. Refeito ao carregar (e no Recomeçar) e ao
     * expandir; o arraste depois disso fica onde o usuário soltou.
     */
    function organizar(): void {
        const ligados = new Map<string, string[]>();
        for (const aresta of arestas) {
            ligados.set(aresta.de, [...(ligados.get(aresta.de) ?? []), aresta.para]);
            ligados.set(aresta.para, [...(ligados.get(aresta.para) ?? []), aresta.de]);
        }
        const posicao = new Map<string, number>();
        for (const coluna of ORDEM_COLUNAS) {
            const daColuna = nos.filter((no) => (COLUNA_DO_TIPO[no.tipo] ?? 8) === coluna);
            const media = (no: NoExplorador): number | null => {
                const ys = (ligados.get(no.chave) ?? [])
                    .map((chave) => posicao.get(chave))
                    .filter((y): y is number => y !== undefined);
                return ys.length ? ys.reduce((a, b) => a + b, 0) / ys.length : null;
            };
            const ordenados = [...daColuna].sort((a, b) => {
                const ma = media(a);
                const mb = media(b);
                if (ma !== null && mb !== null && ma !== mb) return ma - mb;
                if (ma === null && mb !== null) return 1;
                if (mb === null && ma !== null) return -1;
                return a.nome.localeCompare(b.nome);
            });
            const inicio = -((ordenados.length - 1) * LINHA) / 2;
            ordenados.forEach((no, indice) => {
                const y = inicio + indice * LINHA;
                posicao.set(no.chave, y);
                no.x = coluna * COLUNA;
                no.y = y;
            });
        }
    }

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
        organizar();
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

    /**
     * Arraste liberado por padrão: a posição solta fica no nó, para o próximo
     * redesenho (selecionar, expandir) não devolvê-lo ao lugar do layout. Os
     * filhos de um nó expandido depois entram à direita da posição nova.
     */
    function mover(chave: string, x: number, y: number): void {
        const no = nos.find((item) => item.chave === chave);
        if (no) {
            no.x = x;
            no.y = y;
        }
    }

    function selecionar(chave: string): void {
        selecionado = chave === '' ? null : chave;
    }

    function fechar(): void {
        aoFechar();
    }

    function aoTeclar(evento: KeyboardEvent): void {
        // O Esc sai primeiro da tela cheia (camada de reserva), sem fechar o drawer.
        if (tela.aoTeclar(evento)) {
            return;
        }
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
<svelte:document onfullscreenchange={() => tela.aoMudarDocumento()} />

{#snippet corpo()}
    <div class="gs-explorador-area" class:gs-explorador-tela-cheia={tela.ativa}
        class:gs-explorador-tela-cheia-reserva={tela.ativa && !tela.nativa} bind:this={areaTela}>
        {#if tela.ativa}
            <p class="gs-explorador-tela-cheia-titulo">Explorador de competências</p>
        {/if}
        <div class="gs-explorador-barra">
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
                <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm gs-explorador-botao-tela"
                    aria-pressed={tela.ativa} onclick={() => void tela.alternar(areaTela)}>
                    {#if tela.ativa}
                        <CompressOutline /> Sair da tela cheia
                    {:else}
                        <ExpandOutline /> Tela cheia
                    {/if}
                </button>
            </div>
        </div>

        {#if erro}
            <Alerta tom="erro" papel="alert">{erro}</Alerta>
        {/if}
        {#if aviso}
            <Alerta tom="aviso" papel="status">{aviso}</Alerta>
        {/if}

        {#if carregando}
            <p class="sys-muted" role="status" aria-busy="true">Carregando o currículo…</p>
        {:else if nos.length === 0}
            <p class="sys-vazio">
                Nenhum curso cadastrado. Cadastre um curso e o vínculo dele com currículo
                e perfil por competências para navegar a formação.
            </p>
        {:else}
            <div class="gs-explorador-grade">
                <div class="gs-explorador-visao">
                    {#if modo === 'mapa'}
                        <CanvasExplorador bind:this={canvas} nos={nosVisiveis} arestas={arestasVisiveis}
                            {selecionado} {destacados}
                            {expandindo} arrastavel aoMover={mover} rotulo="Explorador de competências"
                            vazio="Nenhum cadastro com os filtros escolhidos."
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

                <!-- Coluna da direita: o card do nó (compacto) e, embaixo dele, os
                     filtros empilhados. -->
                <div class="gs-explorador-lateral">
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
                                Clique em um nó para ver os detalhes e o caminho dele. Use os filtros
                                abaixo para recortar a formação.
                            </p>
                        {/if}
                    </div>
                </aside>
                    <div class="gs-explorador-filtros">
                        {#each FILTROS as item (item.tipo)}
                            <div class="gs-explorador-filtro">
                                <MultiSelect rotulo={item.rotulo} opcoes={opcoes[item.tipo]}
                                    bind:selecionados={filtros[item.tipo]}
                                    nomes={nomesPorTipo[item.tipo]}
                                    textoVazio={`Nenhum cadastro de ${item.rotulo.toLowerCase()} no recorte.`}
                                    desabilitado={carregando} />
                            </div>
                        {/each}
                        {#if algumFiltro}
                            <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm gs-explorador-limpar"
                                onclick={limparFiltros}>Limpar filtros</button>
                        {/if}
                    </div>
                </div>
            </div>
        {/if}
    </div>
{/snippet}

{#if naPagina}
    <!-- Seção do Relatório detalhado: o explorador abre no painel da página,
         sem drawer e sem camada (§1). -->
    <!-- Sem o card do título: o nome da seção fica só no `aria-label`. -->
    <section class="gs-painel-relatorio" aria-label="Explorador de competências">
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
                <h2 id="gs-explorador-titulo">Explorador de competências</h2>
                <p class="sys-muted">
                    Do curso ao conteúdo curricular e às competências — expanda os nós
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
    /* Coluna da direita: card compacto do nó e os filtros empilhados embaixo. */
    .gs-explorador-lateral {
        position: sticky;
        top: 0;
        display: grid;
        gap: 0.75rem;
        min-width: 0;
    }
    .gs-explorador-filtros {
        display: grid;
        gap: 0.5rem;
    }
    .gs-explorador-filtro {
        display: grid;
        gap: 0.2rem;
        min-width: 0;
    }
    .gs-explorador-filtro :global(.sys-label) {
        font-size: 0.78rem;
    }
    .gs-explorador-limpar {
        justify-self: start;
    }
    .gs-explorador-area {
        display: grid;
        gap: 0.9rem;
    }
    .gs-explorador-botao-tela :global(svg) {
        width: 1rem;
        height: 1rem;
    }
    .gs-explorador-tela-cheia-titulo {
        margin: 0;
        color: var(--sys-dark);
        font-weight: 650;
    }
    /* Tela cheia: a área ocupa a tela e o canvas (ou a lista) cresce até o rodapé. */
    .gs-explorador-tela-cheia {
        display: flex;
        flex-direction: column;
        box-sizing: border-box;
        width: 100%;
        height: 100%;
        padding: 1rem;
        overflow: auto;
        background: var(--sys-superficie);
    }
    /* Reserva sem Fullscreen API: camada fixa acima da bottom navigation. */
    .gs-explorador-tela-cheia-reserva {
        position: fixed;
        inset: 0;
        z-index: 1060;
        height: 100vh;
        height: 100dvh;
    }
    .gs-explorador-tela-cheia .gs-explorador-grade {
        flex: 1 1 auto;
        min-height: 0;
        align-items: stretch;
    }
    .gs-explorador-tela-cheia .gs-explorador-visao {
        min-height: 0;
    }
    .gs-explorador-tela-cheia .gs-explorador-visao :global(.gs-explorador-canvas) {
        height: 100%;
        min-height: 20rem;
    }
    .gs-explorador-tela-cheia .gs-explorador-lista {
        height: 100%;
        max-height: none;
    }
    .gs-explorador-tela-cheia .gs-explorador-lateral {
        max-height: 100%;
        overflow: auto;
    }
    .gs-explorador-barra {
        display: flex;
        flex-wrap: wrap;
        align-items: end;
        justify-content: flex-end;
        gap: 0.75rem;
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
    .gs-explorador-grade {
        display: grid;
        grid-template-columns: minmax(0, 1fr) 16rem;
        gap: 1rem;
        align-items: start;
    }
    .gs-explorador-visao {
        min-width: 0;
    }
    /* Card do nó compacto: faixa, corpo e textos menores que o cartão padrão. */
    .gs-explorador-painel .sys-cartao-corpo {
        padding: 0.6rem 0.7rem;
    }
    .gs-explorador-painel .sys-faixa-escura {
        padding: 0.4rem 0.75rem;
        margin-bottom: 0.4rem;
    }
    .gs-explorador-painel .sys-faixa-escura h3 {
        margin: 0;
        font-size: 0.9rem;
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
        .gs-explorador-lateral {
            position: static;
        }
    }
</style>
