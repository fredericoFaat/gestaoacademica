<script lang="ts">
    /**
     * Relatório de enquetes do Relatório geral (§1).
     *
     * Lista os **formulários do tipo Enquete** (a Enquete é uma modalidade de
     * formulário com páginas e perguntas, entregue a vários destinatários) a partir
     * das linhas do relatório de formulários (`relatorio_listar` → `informes`, com
     * `natureza = enquete`). O filtro principal é a **modalidade de formulário**;
     * com uma modalidade escolhida, o card de **resultados consolidados** junta as
     * respostas de todas as enquetes filtradas por pergunta (a mesma modalidade tem
     * as mesmas perguntas). O filtro **Relacionar com** usa os relacionamentos que o
     * modal "Nova enquete" gravou nas perguntas (característica social, função
     * cognitiva, legenda, usuários e metadados curriculares): a lista fica com as
     * enquetes que citam o escolhido e o consolidado, só com as perguntas dele.
     * Somente leitura: nada é gravado.
     *
     * Desenho do **Relatório discente** do Relatório geral (`gs-md-*` de
     * `styles/theme.css`): coluna lateral com os filtros e o resumo da seleção e,
     * na coluna de conteúdo, os indicadores (`gs-md-indicadores`), as abas
     * **Enquetes** e **Resultados consolidados** (`gs-md-abas`) e os painéis planos
     * (`gs-md-painel`) com cabeçalho em caixa alta.
     */
    import { Table, TableBodyRow } from 'flowbite-svelte';
    import { tick } from 'svelte';
    import { baixarCsv } from '../../lib/csv';
    import { SEM_DATA, dataCurta, dataHora } from '../../lib/datas';
    import BarChart from '../../lib/graficos/BarChart.svelte';
    import Paginacao from '../../lib/Paginacao.svelte';
    import { paginaEfetiva, paginar, totalPaginas } from '../../lib/paginar';
    import Selo from '../../lib/ui/Selo.svelte';
    import AvisoConteudoRestrito from '../../lib/AvisoConteudoRestrito.svelte';
    import {
        ChartMixedOutline,
        CheckCircleOutline,
        ClipboardListOutline,
        LayersOutline,
        UsersGroupOutline,
    } from 'flowbite-svelte-icons';
    import type { RelacionamentoPergunta, ResumoInforme, TipoRelacionamento } from '../tipos';
    import { CABECALHO_RESPOSTAS_FORMULARIO, linhasRespostasFormulario } from '../tiposPainel';

    let { enquetes }: { enquetes: ResumoInforme[] } = $props();

    type Situacao = 'todas' | 'abertas' | 'encerradas' | 'arquivadas';

    let filtroModalidade = $state(0);
    /** "Relacionar com": tipo do relacionamento ('' = qualquer) e o item (`tipo:id`, '' = qualquer do tipo). */
    let filtroRelacaoTipo = $state<TipoRelacionamento | ''>('');
    let filtroRelacao = $state('');
    let filtroSituacao = $state<Situacao>('todas');
    let inicio = $state('');
    let fim = $state('');
    let busca = $state('');
    let pagina = $state(1);
    let selecionadas = $state<number[]>([]);
    let abertaId = $state<number | null>(null);
    let painelDetalhe = $state<HTMLElement | null>(null);
    let gatilhoDetalhe: HTMLElement | null = null;
    let agora = Math.floor(Date.now() / 1000);

    type Aba = 'enquetes' | 'consolidado';
    let aba = $state<Aba>('enquetes');
    let botoesAba = $state<HTMLButtonElement[]>([]);
    const ABAS: { chave: Aba; rotulo: string }[] = [
        { chave: 'enquetes', rotulo: 'Enquetes' },
        { chave: 'consolidado', rotulo: 'Resultados consolidados' },
    ];

    let algumFiltro = $derived(filtroModalidade > 0 || filtroSituacao !== 'todas' || inicio !== '' || fim !== ''
        || busca.trim() !== '' || filtroRelacaoTipo !== '');

    function limparFiltros(): void {
        filtroModalidade = 0;
        filtroRelacaoTipo = '';
        filtroRelacao = '';
        filtroSituacao = 'todas';
        inicio = '';
        fim = '';
        busca = '';
    }

    /** Abas com setas, Home e End (padrão WAI-ARIA de tablist, §17). */
    async function teclarAba(evento: KeyboardEvent, indice: number): Promise<void> {
        const total = ABAS.length;
        const proximo = evento.key === 'ArrowRight' ? (indice + 1) % total
            : evento.key === 'ArrowLeft' ? (indice - 1 + total) % total
                : evento.key === 'Home' ? 0
                    : evento.key === 'End' ? total - 1 : -1;
        if (proximo < 0) return;
        evento.preventDefault();
        aba = ABAS[proximo].chave;
        await tick();
        botoesAba[proximo]?.focus();
    }

    /** Modalidades de formulário (do tipo Enquete) presentes nas enquetes. */
    let modalidades = $derived([...new Map(enquetes
        .filter((e) => Number(e.modalidadetextoid ?? 0) > 0)
        .map((e) => [Number(e.modalidadetextoid), e.modalidade || `Modalidade ${e.modalidadetextoid}`])).entries()]
        .map(([id, nome]) => ({ id, nome }))
        .sort((a, b) => a.nome.localeCompare(b.nome, 'pt-BR')));
    let nomeModalidade = $derived(modalidades.find((m) => m.id === filtroModalidade)?.nome ?? '');

    /** Rótulos dos tipos do "Relacionar com", na ordem do modal "Nova enquete". */
    const TIPOS_RELACAO: { chave: TipoRelacionamento; rotulo: string }[] = [
        { chave: 'caracteristica', rotulo: 'Característica social' },
        { chave: 'funcao', rotulo: 'Função cognitiva' },
        { chave: 'legenda', rotulo: 'Legenda' },
        { chave: 'usuario', rotulo: 'Usuários' },
        { chave: 'curso', rotulo: 'Curso acadêmico' },
        { chave: 'unidade', rotulo: 'Unidade didática' },
        { chave: 'ementa', rotulo: 'Ementa' },
        { chave: 'conteudo', rotulo: 'Conteúdo curricular' },
        { chave: 'competencia', rotulo: 'Competência' },
    ];
    const ROTULO_TIPO_RELACAO = new Map(TIPOS_RELACAO.map((t) => [t.chave, t.rotulo]));

    function chaveRelacao(item: RelacionamentoPergunta): string {
        return `${item.tipo}:${item.id}`;
    }

    /** Relacionamentos das enquetes da modalidade escolhida (todas, sem modalidade). */
    let relacionamentosDisponiveis = $derived.by(() => {
        const mapa = new Map<string, RelacionamentoPergunta>();
        for (const enquete of enquetes) {
            if (filtroModalidade && Number(enquete.modalidadetextoid ?? 0) !== filtroModalidade) continue;
            for (const item of enquete.relacionamentos ?? []) {
                mapa.set(chaveRelacao(item), item);
            }
        }
        return [...mapa.values()];
    });
    let tiposRelacaoDisponiveis = $derived(TIPOS_RELACAO.filter((t) =>
        relacionamentosDisponiveis.some((item) => item.tipo === t.chave)));
    let itensRelacao = $derived(relacionamentosDisponiveis
        .filter((item) => item.tipo === filtroRelacaoTipo)
        .sort((a, b) => a.rotulo.localeCompare(b.rotulo, 'pt-BR')));
    let rotuloRelacao = $derived.by(() => {
        if (!filtroRelacaoTipo) return '';
        const tipo = ROTULO_TIPO_RELACAO.get(filtroRelacaoTipo) ?? '';
        const item = itensRelacao.find((i) => chaveRelacao(i) === filtroRelacao);
        return item ? `${tipo}: ${item.rotulo}` : `${tipo} (qualquer)`;
    });

    // Trocar a modalidade muda as opções: o tipo e o item que saíram da lista são limpos.
    $effect(() => {
        if (filtroRelacaoTipo && !tiposRelacaoDisponiveis.some((t) => t.chave === filtroRelacaoTipo)) {
            filtroRelacaoTipo = '';
        }
        if (filtroRelacao && !itensRelacao.some((i) => chaveRelacao(i) === filtroRelacao)) {
            filtroRelacao = '';
        }
    });

    /** Relacionamentos da enquete que casam com o filtro "Relacionar com". */
    function relacoesDoFiltro(enquete: ResumoInforme): RelacionamentoPergunta[] {
        if (!filtroRelacaoTipo) return [];
        return (enquete.relacionamentos ?? []).filter((item) => filtroRelacao
            ? chaveRelacao(item) === filtroRelacao
            : item.tipo === filtroRelacaoTipo);
    }

    /** Ordens das perguntas da enquete citadas pelo filtro (null = sem filtro, todas). */
    function ordensDoFiltro(enquete: ResumoInforme): Set<number> | null {
        if (!filtroRelacaoTipo) return null;
        return new Set(relacoesDoFiltro(enquete).flatMap((item) => item.ordens));
    }

    /** Relacionamentos da enquete em texto, agrupados por tipo (CSV). */
    function textoRelacionamentos(enquete: ResumoInforme): string {
        return TIPOS_RELACAO
            .map((t) => {
                const nomes = (enquete.relacionamentos ?? []).filter((i) => i.tipo === t.chave).map((i) => i.rotulo);
                return nomes.length ? `${t.rotulo}: ${nomes.join(', ')}` : '';
            })
            .filter(Boolean)
            .join(' | ');
    }

    function normalizar(texto: string): string {
        return texto.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
    }

    /** Aberta (dentro do período), aguardando, encerrada ou arquivada. */
    function situacao(enquete: ResumoInforme): { texto: string; tom: 'sucesso' | 'info' | 'neutro' | 'aviso' } {
        if (enquete.arquivada) return { texto: 'Arquivada', tom: 'sucesso' };
        const ini = Number(enquete.datainicio ?? 0);
        const fimp = Number(enquete.datafim ?? 0);
        if (fimp > 0 && fimp < agora) return { texto: 'Encerrada', tom: 'neutro' };
        if (ini > agora) return { texto: 'Aguardando abertura', tom: 'aviso' };
        return { texto: 'Aberta', tom: 'info' };
    }

    function taxa(enquete: ResumoInforme): number {
        const total = Number(enquete.destinatarios ?? 0);
        return total > 0 ? Math.round((Number(enquete.respondidos ?? 0) * 100) / total) : 0;
    }

    let filtradas = $derived(enquetes.filter((enquete) => {
        if (filtroModalidade && Number(enquete.modalidadetextoid ?? 0) !== filtroModalidade) return false;
        if (filtroRelacaoTipo && relacoesDoFiltro(enquete).length === 0) return false;
        const sit = situacao(enquete).texto;
        if (filtroSituacao === 'abertas' && sit !== 'Aberta') return false;
        if (filtroSituacao === 'encerradas' && sit !== 'Encerrada') return false;
        if (filtroSituacao === 'arquivadas' && sit !== 'Arquivada') return false;
        // Período pela data de criação do envio (aaaa-mm-dd no fuso do navegador).
        const criada = new Date(enquete.timecreated * 1000).toISOString().slice(0, 10);
        if (inicio && criada < inicio) return false;
        if (fim && criada > fim) return false;
        const termo = normalizar(busca.trim());
        if (termo && !normalizar([enquete.title, enquete.modalidade ?? '', enquete.tipo].join(' ')).includes(termo)) {
            return false;
        }
        return true;
    }));

    // Filtrar volta à primeira página e fecha o detalhe que saiu da lista.
    $effect(() => {
        void [filtroModalidade, filtroSituacao, inicio, fim, busca, filtroRelacaoTipo, filtroRelacao];
        pagina = 1;
    });
    $effect(() => {
        if (abertaId !== null && !filtradas.some((e) => e.id === abertaId)) {
            abertaId = null;
        }
    });

    let paginas = $derived(totalPaginas(filtradas));
    let paginaMostrada = $derived(paginaEfetiva(pagina, paginas));
    let visiveis = $derived(paginar(filtradas, paginaMostrada));
    let todasMarcadas = $derived(visiveis.length > 0 && visiveis.every((e) => selecionadas.includes(e.id)));
    let alvo = $derived(selecionadas.length ? filtradas.filter((e) => selecionadas.includes(e.id)) : filtradas);
    let aberta = $derived(abertaId === null ? null : filtradas.find((e) => e.id === abertaId) ?? null);

    let kpis = $derived.by(() => {
        const destinatarios = filtradas.reduce((s, e) => s + Number(e.destinatarios ?? 0), 0);
        const respondidos = filtradas.reduce((s, e) => s + Number(e.respondidos ?? 0), 0);
        return {
            total: filtradas.length,
            abertas: filtradas.filter((e) => situacao(e).texto === 'Aberta').length,
            destinatarios,
            respondidos,
            taxa: destinatarios > 0 ? Math.round((respondidos * 100) / destinatarios) : 0,
        };
    });

    type ResultadoPergunta = {
        chave: string;
        ordem: number;
        enunciado: string;
        tipo: string;
        total: number;
        /** Respostas de escolha (alternativas, escalas, Likert): rótulo → quantidade. */
        contagem: Map<string, number>;
        /** Respostas abertas (texto) e numéricas. */
        textos: string[];
        numeros: number[];
    };

    const TIPOS_ABERTOS = ['curta', 'longa', 'texto', 'input'];

    /** Respostas agrupadas por pergunta (ordem + enunciado). */
    function consolidar(lista: ResumoInforme[], recortar = false): ResultadoPergunta[] {
        const mapa = new Map<string, ResultadoPergunta>();
        for (const enquete of lista) {
            // Com o "Relacionar com", só as perguntas que citam o relacionamento escolhido.
            const ordens = recortar ? ordensDoFiltro(enquete) : null;
            for (const resposta of enquete.respostas ?? []) {
                for (const item of resposta.itens) {
                    if (item.tipo === 'rotulo') continue;
                    if (ordens && !ordens.has(item.ordem)) continue;
                    const chave = `${item.ordem}::${item.enunciado}`;
                    const atual = mapa.get(chave) ?? {
                        chave, ordem: item.ordem, enunciado: item.enunciado, tipo: item.tipo,
                        total: 0, contagem: new Map<string, number>(), textos: [], numeros: [],
                    };
                    const valor = (item.resposta ?? '').trim();
                    if (valor === '') {
                        mapa.set(chave, atual);
                        continue;
                    }
                    atual.total++;
                    if (item.tipo === 'numerica') {
                        const numero = Number(valor.replace(',', '.'));
                        if (Number.isFinite(numero)) atual.numeros.push(numero);
                    } else if (TIPOS_ABERTOS.includes(item.tipo)) {
                        atual.textos.push(valor);
                    } else {
                        const rotulo = item.tipo === 'likert5' && item.peso ? `${valor} (peso ${item.peso})` : valor;
                        atual.contagem.set(rotulo, (atual.contagem.get(rotulo) ?? 0) + 1);
                    }
                    mapa.set(chave, atual);
                }
            }
        }
        return [...mapa.values()].sort((a, b) => a.ordem - b.ordem || a.enunciado.localeCompare(b.enunciado));
    }

    let consolidado = $derived(filtroModalidade ? consolidar(filtradas, true) : []);
    let resultadosAberta = $derived(aberta ? consolidar([aberta]) : []);

    function barras(pergunta: ResultadoPergunta): { rotulo: string; valor: number }[] {
        return [...pergunta.contagem.entries()]
            .map(([rotulo, valor]) => ({ rotulo, valor }))
            .sort((a, b) => b.valor - a.valor || a.rotulo.localeCompare(b.rotulo));
    }

    function media(numeros: number[]): string {
        if (!numeros.length) return SEM_DATA;
        return (numeros.reduce((s, n) => s + n, 0) / numeros.length).toFixed(1).replace('.', ',');
    }

    function alternar(id: number): void {
        selecionadas = selecionadas.includes(id) ? selecionadas.filter((x) => x !== id) : [...selecionadas, id];
    }

    function selecionarPagina(): void {
        const ids = visiveis.map((e) => e.id);
        selecionadas = todasMarcadas
            ? selecionadas.filter((id) => !ids.includes(id))
            : [...new Set([...selecionadas, ...ids])];
    }

    function periodo(enquete: ResumoInforme): string {
        const ini = Number(enquete.datainicio ?? 0);
        const fimp = Number(enquete.datafim ?? 0);
        if (!ini && !fimp) return SEM_DATA;
        return `${ini ? dataCurta(ini) : SEM_DATA} a ${fimp ? dataCurta(fimp) : SEM_DATA}`;
    }

    /** CSV: uma linha por enquete e, abaixo, uma linha por resposta (peso no Likert). */
    function exportar(): void {
        const linhas: string[][] = [['Enquete', 'Modalidade de formulário', 'Modalidade de fluxo', 'Período',
            'Situação', 'Destinatários', 'Responderam', 'Taxa de resposta (%)', 'Criada em', 'Relacionar com']];
        for (const enquete of alvo) {
            linhas.push([enquete.title, enquete.modalidade ?? '', enquete.tipo, periodo(enquete),
                situacao(enquete).texto, String(enquete.destinatarios ?? 0), String(enquete.respondidos ?? 0),
                String(taxa(enquete)), dataHora(enquete.timecreated), textoRelacionamentos(enquete)]);
        }
        const respostas = alvo.flatMap((enquete) => linhasRespostasFormulario(enquete.title, enquete.respostas ?? []));
        if (respostas.length) {
            linhas.push([], CABECALHO_RESPOSTAS_FORMULARIO, ...respostas);
        }
        const sufixo = nomeModalidade ? `-${nomeModalidade.toLowerCase().replace(/[^a-z0-9]+/gi, '-')}` : '';
        baixarCsv(`relatorio-de-enquetes${sufixo}.csv`, linhas);
    }

    async function abrir(id: number, evento: MouseEvent): Promise<void> {
        gatilhoDetalhe = evento.currentTarget as HTMLElement;
        abertaId = id;
        await tick();
        painelDetalhe?.focus();
        painelDetalhe?.scrollIntoView({ block: 'start', behavior: 'smooth' });
    }

    async function fechar(): Promise<void> {
        abertaId = null;
        await tick();
        gatilhoDetalhe?.focus();
    }
</script>

{#snippet resultados(lista: ResultadoPergunta[], idBase: string)}
    {#if lista.length === 0}
        <p class="gs-md-vazio">Nenhuma resposta registrada.</p>
    {:else}
        <ol class="gs-re-perguntas">
            {#each lista as pergunta (pergunta.chave)}
                <li class="gs-re-pergunta">
                    <p class="gs-re-enunciado">
                        <strong>{pergunta.ordem}. {pergunta.enunciado}</strong>
                        <span class="sys-muted">· {pergunta.total} {pergunta.total === 1 ? 'resposta' : 'respostas'}</span>
                    </p>
                    {#if pergunta.contagem.size > 0}
                        <BarChart barras={barras(pergunta)} ariaLabel={`Respostas de ${pergunta.enunciado}`} />
                    {:else if pergunta.numeros.length > 0}
                        <p class="sys-muted gs-re-sem-margem">
                            Média {media(pergunta.numeros)} · mínimo {Math.min(...pergunta.numeros)}
                            · máximo {Math.max(...pergunta.numeros)}
                        </p>
                    {:else if pergunta.textos.length > 0}
                        <details class="gs-re-textos">
                            <summary>Ver as {pergunta.textos.length} respostas abertas</summary>
                            <ul id={`${idBase}-${pergunta.chave}`}>
                                {#each pergunta.textos as texto, indice (indice)}
                                    <li>{texto}</li>
                                {/each}
                            </ul>
                        </details>
                    {:else}
                        <p class="sys-muted gs-re-sem-margem">Sem respostas para esta pergunta.</p>
                    {/if}
                </li>
            {/each}
        </ol>
    {/if}
{/snippet}

<div class="gs-md-corpo gs-re-corpo">
    <aside class="gs-md-lateral" aria-label="Filtros e resumo das enquetes">
        <h4 class="gs-md-secao">Filtros</h4>
        <div class="gs-md-campos gs-re-filtros">
            <div class="gs-re-campo">
                <label class="sys-label" for="gs-re-modalidade">Modalidade de formulário</label>
                <select id="gs-re-modalidade" class="sys-selecao gs-re-select" bind:value={filtroModalidade}>
                    <option value={0}>Todas as modalidades</option>
                    {#each modalidades as modalidade (modalidade.id)}
                        <option value={modalidade.id}>{modalidade.nome}</option>
                    {/each}
                </select>
            </div>
            <div class="gs-re-campo">
                <label class="sys-label" for="gs-re-relacao-tipo">Relacionar com</label>
                <select id="gs-re-relacao-tipo" class="sys-selecao gs-re-select" bind:value={filtroRelacaoTipo}
                    disabled={tiposRelacaoDisponiveis.length === 0}
                    aria-describedby={tiposRelacaoDisponiveis.length === 0 ? 'gs-re-relacao-vazio' : undefined}>
                    <option value="">Qualquer relacionamento</option>
                    {#each tiposRelacaoDisponiveis as tipo (tipo.chave)}
                        <option value={tipo.chave}>{tipo.rotulo}</option>
                    {/each}
                </select>
                {#if tiposRelacaoDisponiveis.length === 0}
                    <p id="gs-re-relacao-vazio" class="sys-muted gs-re-sem-margem">
                        Nenhuma pergunta {filtroModalidade ? 'desta modalidade ' : ''}tem relacionamento.
                    </p>
                {/if}
            </div>
            {#if filtroRelacaoTipo}
                <div class="gs-re-campo">
                    <label class="sys-label" for="gs-re-relacao">
                        {ROTULO_TIPO_RELACAO.get(filtroRelacaoTipo)}
                    </label>
                    <select id="gs-re-relacao" class="sys-selecao gs-re-select" bind:value={filtroRelacao}>
                        <option value="">Qualquer item</option>
                        {#each itensRelacao as item (chaveRelacao(item))}
                            <option value={chaveRelacao(item)}>{item.rotulo}</option>
                        {/each}
                    </select>
                </div>
            {/if}
            <div class="gs-re-campo">
                <label class="sys-label" for="gs-re-situacao">Situação</label>
                <select id="gs-re-situacao" class="sys-selecao gs-re-select" bind:value={filtroSituacao}>
                    <option value="todas">Todas</option>
                    <option value="abertas">Abertas</option>
                    <option value="encerradas">Encerradas</option>
                    <option value="arquivadas">Arquivadas</option>
                </select>
            </div>
            <div class="gs-re-campo">
                <label class="sys-label" for="gs-re-inicio">Criadas de</label>
                <input id="gs-re-inicio" type="date" class="sys-campo gs-re-select" bind:value={inicio} />
            </div>
            <div class="gs-re-campo">
                <label class="sys-label" for="gs-re-fim">Criadas até</label>
                <input id="gs-re-fim" type="date" class="sys-campo gs-re-select" bind:value={fim} />
            </div>
            <div class="gs-re-campo">
                <label class="sys-label" for="gs-re-busca">Buscar</label>
                <input id="gs-re-busca" type="search" class="sys-campo gs-re-select" placeholder="Título ou modalidade"
                    bind:value={busca} />
            </div>
            {#if algumFiltro}
                <div class="gs-re-filtro-acoes">
                    <button type="button" class="gs-md-botao gs-md-botao-contorno gs-re-btn-compacto"
                        onclick={limparFiltros}>
                        Limpar filtros
                    </button>
                </div>
            {/if}
        </div>

        <h4 class="gs-md-secao" id="gs-re-resumo">Resumo da seleção</h4>
        <div class="gs-md-preenchimento">
            <span>Taxa de resposta</span>
            <span class="gs-md-preenchimento-linha">
                <span class="gs-md-progresso" role="progressbar" aria-label="Taxa de resposta"
                    aria-valuemin={0} aria-valuemax={100} aria-valuenow={kpis.taxa}>
                    <span class="gs-md-progresso-barra" style:width={`${kpis.taxa}%`}></span>
                </span>
                <span class="gs-md-progresso-texto">{kpis.taxa}%</span>
            </span>
        </div>
        <ul class="gs-md-vinculos" aria-labelledby="gs-re-resumo">
            <li class="gs-md-vinculo">
                <span class="gs-md-vinculo-icone" aria-hidden="true"><LayersOutline /></span>
                <span class="gs-md-vinculo-nome">
                    <span class="gs-re-vinculo-rotulo">Modalidade</span>
                    {nomeModalidade || 'Todas as modalidades'}
                </span>
            </li>
            {#if rotuloRelacao}
                <li class="gs-md-vinculo">
                    <span class="gs-md-vinculo-icone" aria-hidden="true"><LayersOutline /></span>
                    <span class="gs-md-vinculo-nome">
                        <span class="gs-re-vinculo-rotulo">Relacionar com</span>
                        {rotuloRelacao}
                    </span>
                </li>
            {/if}
            <li class="gs-md-vinculo">
                <span class="gs-md-vinculo-icone" aria-hidden="true"><ClipboardListOutline /></span>
                <span class="gs-md-vinculo-nome">
                    <span class="gs-re-vinculo-rotulo">Enquetes</span>
                    {kpis.total} de {enquetes.length}
                </span>
            </li>
        </ul>
    </aside>

    <section class="gs-md-conteudo" aria-labelledby="gs-re-conteudo-titulo">
        <h4 class="gs-md-secao" id="gs-re-conteudo-titulo">Seções do relatório de enquetes</h4>

        {#if enquetes.length === 0}
            <div class="gs-md-painel gs-re-estado-inicial">
                <span class="gs-re-estado-icone" aria-hidden="true"><ClipboardListOutline /></span>
                <p class="gs-md-nota">
                    Nenhum formulário do tipo Enquete encaminhado (ou o seu perfil não lê o relatório de formulários).
                </p>
            </div>
        {:else}
            <div class="gs-md-indicadores gs-re-indicadores" role="region" aria-label="Indicadores das enquetes">
                <button type="button" class="gs-md-indicador gs-re-indicador-btn" onclick={() => (aba = 'enquetes')}>
                    <span class="gs-re-ind-dt"><ClipboardListOutline /><span>Enquetes</span></span>
                    <span class="gs-re-ind-dd">{kpis.total}</span>
                </button>
                <button type="button" class="gs-md-indicador gs-re-indicador-btn gs-re-ind-sucesso"
                    onclick={() => { filtroSituacao = 'abertas'; aba = 'enquetes'; }}>
                    <span class="gs-re-ind-dt"><CheckCircleOutline /><span>Abertas</span></span>
                    <span class="gs-re-ind-dd">{kpis.abertas}</span>
                </button>
                <button type="button" class="gs-md-indicador gs-re-indicador-btn" onclick={() => (aba = 'enquetes')}>
                    <span class="gs-re-ind-dt"><UsersGroupOutline /><span>Destinatários</span></span>
                    <span class="gs-re-ind-dd">{kpis.destinatarios}</span>
                </button>
                <button type="button" class="gs-md-indicador gs-re-indicador-btn" onclick={() => (aba = 'enquetes')}>
                    <span class="gs-re-ind-dt"><UsersGroupOutline /><span>Responderam</span></span>
                    <span class="gs-re-ind-dd">{kpis.respondidos}</span>
                </button>
                <button type="button" class="gs-md-indicador gs-re-indicador-btn"
                    class:gs-re-ind-aviso={kpis.destinatarios > 0 && kpis.taxa < 50}
                    onclick={() => (aba = 'consolidado')}>
                    <span class="gs-re-ind-dt"><ChartMixedOutline /><span>Taxa de resposta</span></span>
                    <span class="gs-re-ind-dd">{kpis.taxa}%</span>
                </button>
            </div>

            <div class="gs-md-abas" role="tablist" aria-labelledby="gs-re-conteudo-titulo">
                {#each ABAS as item, indice (item.chave)}
                    <button type="button" role="tab" id={`gs-re-aba-${item.chave}`}
                        aria-controls={`gs-re-painel-${item.chave}`}
                        aria-selected={aba === item.chave}
                        tabindex={aba === item.chave ? 0 : -1}
                        class="gs-md-aba"
                        bind:this={botoesAba[indice]}
                        onclick={() => (aba = item.chave)}
                        onkeydown={(evento) => teclarAba(evento, indice)}>
                        {#if item.chave === 'enquetes'}<ClipboardListOutline />{:else}<ChartMixedOutline />{/if}
                        <span>{item.rotulo}{item.chave === 'enquetes' ? ` (${filtradas.length})` : ''}</span>
                    </button>
                {/each}
            </div>

            <div role="tabpanel" id={`gs-re-painel-${aba}`} aria-labelledby={`gs-re-aba-${aba}`} class="gs-re-tabpanel">
                {#if aba === 'enquetes'}
                    <section class="gs-md-painel gs-re-bloco" aria-labelledby="gs-re-lista-titulo">
                        <div class="gs-re-bloco-cabecalho">
                            <h5 id="gs-re-lista-titulo" class="gs-re-bloco-titulo">
                                <span class="gs-re-bloco-icone" aria-hidden="true"><ClipboardListOutline /></span>
                                <span>Enquetes encaminhadas</span>
                            </h5>
                            {#if filtradas.length}
                                <div class="gs-re-bloco-acoes">
                                    <button type="button" class="gs-md-botao gs-md-botao-contorno gs-re-btn-compacto"
                                        onclick={selecionarPagina}>
                                        {todasMarcadas ? 'Limpar seleção' : `Selecionar todas (${visiveis.length})`}
                                    </button>
                                    <button type="button" class="gs-md-botao gs-md-botao-contorno gs-re-btn-compacto"
                                        onclick={exportar}>
                                        Exportar CSV ({alvo.length})
                                    </button>
                                </div>
                            {/if}
                        </div>

                        {#if filtradas.length === 0}
                            <p class="gs-md-vazio">Nenhuma enquete para os filtros escolhidos.</p>
                        {:else}
                            <div class="overflow-x-auto">
                                <Table hoverable={true} striped={false} border={false} class="sys-tabela gs-re-tabela"
                                    aria-label="Enquetes encaminhadas">
                                    <thead>
                                        <tr>
                                            <th scope="col"><span class="sr-only">Selecionar</span></th>
                                            <th scope="col">Enquete / Modalidade</th>
                                            <th scope="col">Período de resposta</th>
                                            <th scope="col">Situação</th>
                                            <th scope="col">Respostas</th>
                                            <th scope="col"><span class="sr-only">Resultados</span></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {#each visiveis as enquete (enquete.id)}
                                            {@const sit = situacao(enquete)}
                                            <TableBodyRow class={abertaId === enquete.id ? 'gs-linha-ativa' : ''}>
                                                <td>
                                                    <input type="checkbox" class="sys-caixa-selecao"
                                                        aria-label={`Selecionar ${enquete.title}`}
                                                        checked={selecionadas.includes(enquete.id)}
                                                        onchange={() => alternar(enquete.id)} />
                                                </td>
                                                <td>
                                                    <strong>{enquete.title}</strong>
                                                    <span class="gs-re-sub">{enquete.modalidade || SEM_DATA} · {enquete.tipo || SEM_DATA}</span>
                                                </td>
                                                <td class="gs-re-nowrap">{periodo(enquete)}</td>
                                                <td><Selo tom={sit.tom} tamanho="sm">{sit.texto}</Selo></td>
                                                <td>
                                                    <span class="gs-re-taxa">
                                                        <span class="gs-md-progresso gs-re-taxa-trilha" aria-hidden="true">
                                                            <span class="gs-md-progresso-barra" style:width={`${taxa(enquete)}%`}></span>
                                                        </span>
                                                        <span class="gs-re-sub">
                                                            {enquete.respondidos ?? 0} de {enquete.destinatarios ?? 0} ({taxa(enquete)}%)
                                                        </span>
                                                    </span>
                                                </td>
                                                <td class="gs-re-col-acao">
                                                    <button type="button" class="gs-md-botao gs-md-botao-contorno gs-re-btn-compacto"
                                                        aria-haspopup="dialog" onclick={(e) => void abrir(enquete.id, e)}>
                                                        Resultados<span class="sr-only"> {enquete.title}</span>
                                                    </button>
                                                </td>
                                            </TableBodyRow>
                                        {/each}
                                    </tbody>
                                </Table>
                            </div>
                            <div class="gs-re-tabela-rodape">
                                <span class="sys-muted gs-re-contagem">
                                    {filtradas.length} {filtradas.length === 1 ? 'enquete' : 'enquetes'}
                                    {selecionadas.length ? ` · ${selecionadas.length} marcada(s)` : ''}
                                </span>
                                <Paginacao pagina={paginaMostrada} {paginas} rotulo="enquetes"
                                    aoMudar={(nova) => (pagina = nova)} />
                            </div>
                        {/if}
                    </section>

                    {#if aberta}
                        <section class="gs-md-painel gs-re-bloco gs-detalhe-pagina" aria-labelledby="gs-re-detalhe-titulo"
                            tabindex="-1" bind:this={painelDetalhe}>
                            <div class="gs-re-bloco-cabecalho">
                                <h5 id="gs-re-detalhe-titulo" class="gs-re-bloco-titulo">
                                    <span class="gs-re-bloco-icone" aria-hidden="true"><ChartMixedOutline /></span>
                                    <span>Resultados · {aberta.title}</span>
                                </h5>
                                <div class="gs-re-bloco-acoes">
                                    <button type="button" class="gs-md-botao gs-md-botao-contorno gs-re-btn-compacto"
                                        onclick={() => void fechar()}>
                                        Fechar
                                    </button>
                                </div>
                            </div>
                            <p class="sys-muted gs-re-sem-margem">
                                {aberta.modalidade || SEM_DATA} · {periodo(aberta)} · {aberta.respondidos ?? 0} de
                                {aberta.destinatarios ?? 0} destinatários responderam ({taxa(aberta)}%)
                            </p>
                            {#if (aberta as { conteudorestrito?: boolean }).conteudorestrito}
                                <AvisoConteudoRestrito />
                            {:else}
                                {@render resultados(resultadosAberta, `gs-re-${aberta.id}`)}
                            {/if}
                        </section>
                    {/if}
                {:else}
                    <section class="gs-md-painel gs-re-bloco" aria-labelledby="gs-re-consolidado-titulo">
                        <div class="gs-re-bloco-cabecalho">
                            <h5 id="gs-re-consolidado-titulo" class="gs-re-bloco-titulo">
                                <span class="gs-re-bloco-icone" aria-hidden="true"><ChartMixedOutline /></span>
                                <span>Resultados consolidados{nomeModalidade ? ` · ${nomeModalidade}` : ''}</span>
                            </h5>
                        </div>
                        {#if !filtroModalidade}
                            <div class="gs-re-estado-inicial">
                                <span class="gs-re-estado-icone" aria-hidden="true"><LayersOutline /></span>
                                <p class="gs-md-nota">
                                    Escolha uma modalidade de formulário nos filtros ao lado: os resultados juntam as
                                    respostas das enquetes da mesma modalidade, que têm as mesmas perguntas.
                                </p>
                            </div>
                        {:else}
                            <p class="sys-muted gs-re-sem-margem">
                                Respostas das {filtradas.length}
                                {filtradas.length === 1 ? 'enquete filtrada' : 'enquetes filtradas'} desta modalidade,
                                por pergunta{rotuloRelacao ? ` — só as perguntas relacionadas a ${rotuloRelacao}` : ''}.
                            </p>
                            {@render resultados(consolidado, 'gs-re-consolidado')}
                        {/if}
                    </section>
                {/if}
            </div>
        {/if}
    </section>
</div>

<style>
    .gs-re-corpo {
        grid-template-columns: 20rem minmax(0, 1fr);
    }
    .gs-re-campo {
        display: grid;
        gap: 0.15rem;
        min-width: 0;
    }
    .gs-re-campo .sys-label {
        margin-bottom: 0.1rem;
        font-size: 0.8rem;
    }
    .gs-re-select {
        width: 100%;
        min-width: 0;
        min-height: 2.15rem;
        padding: 0.35rem 0.6rem;
        border-radius: 0;
        font-size: 0.84rem;
    }
    .gs-re-filtro-acoes {
        display: flex;
        justify-content: flex-start;
        padding-top: 0.25rem;
    }
    .gs-re-vinculo-rotulo {
        display: block;
        font-size: 0.7rem;
        font-weight: 600;
        letter-spacing: 0.05em;
        text-transform: uppercase;
        color: var(--sys-muted);
    }
    .gs-re-estado-inicial {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        gap: 0.6rem;
        padding: 2.25rem 1rem;
        text-align: center;
        background: var(--sys-fundo-subtil);
    }
    .gs-re-estado-icone {
        display: grid;
        place-items: center;
        width: 2.75rem;
        height: 2.75rem;
        border: 1px solid var(--color-primary-200);
        background: var(--color-primary-50);
        color: var(--color-primary-700);
    }
    .gs-re-estado-icone :global(svg) {
        width: 1.4rem;
        height: 1.4rem;
    }
    .gs-re-tabpanel {
        display: grid;
        gap: 0.75rem;
        align-content: start;
        min-width: 0;
    }
    /* Indicadores no desenho .gs-md-indicadores, clicáveis como no Relatório discente. */
    .gs-re-indicadores {
        grid-template-columns: repeat(auto-fit, minmax(9.5rem, 1fr));
    }
    .gs-re-indicador-btn {
        border: 0;
        border-inline-start: 3px solid var(--color-primary-700);
        font: inherit;
        text-align: left;
        cursor: pointer;
        transition: background-color 0.15s ease;
    }
    .gs-re-indicador-btn:hover {
        background: var(--color-primary-50);
    }
    .gs-re-indicador-btn:focus-visible {
        outline: 2px solid var(--color-primary-700);
        outline-offset: 2px;
    }
    .gs-re-indicador-btn.gs-re-ind-sucesso {
        border-inline-start-color: var(--color-success);
    }
    .gs-re-indicador-btn.gs-re-ind-aviso {
        border-inline-start-color: var(--color-warning);
    }
    .gs-re-ind-dt {
        display: flex;
        align-items: center;
        gap: 0.35rem;
        font-size: 0.7rem;
        font-weight: 600;
        letter-spacing: 0.05em;
        text-transform: uppercase;
        color: var(--sys-muted);
    }
    .gs-re-ind-dt :global(svg) {
        width: 0.9rem;
        height: 0.9rem;
        flex: none;
        color: var(--color-primary-700);
    }
    .gs-re-ind-dd {
        font-size: 1.25rem;
        font-weight: 700;
        font-variant-numeric: tabular-nums;
        color: var(--color-primary-800);
        line-height: 1.2;
    }
    /* Painel interno plano (.gs-md-painel) com cabeçalho em caixa alta. */
    .gs-re-bloco {
        display: grid;
        gap: 0.75rem;
        align-content: start;
        background: var(--sys-superficie);
    }
    .gs-re-bloco-cabecalho {
        display: flex;
        flex-wrap: wrap;
        align-items: flex-start;
        justify-content: space-between;
        gap: 0.5rem 0.75rem;
        padding-bottom: 0.5rem;
        border-bottom: 1px solid var(--color-base-200);
    }
    .gs-re-bloco-titulo {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        margin: 0;
        font-size: 0.85rem;
        font-weight: 700;
        letter-spacing: 0.02em;
        text-transform: uppercase;
        color: var(--color-primary-800);
    }
    .gs-re-bloco-icone {
        display: inline-flex;
        color: var(--color-primary-700);
    }
    .gs-re-bloco-icone :global(svg) {
        width: 1rem;
        height: 1rem;
    }
    .gs-re-bloco-acoes {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.4rem;
    }
    .gs-re-btn-compacto {
        padding: 0.25rem 0.6rem;
        font-size: 0.78rem;
    }
    .gs-re-sub {
        display: block;
        font-size: 0.78rem;
        color: var(--sys-muted);
    }
    .gs-re-nowrap {
        white-space: nowrap;
    }
    .gs-re-taxa {
        display: grid;
        gap: 0.25rem;
        min-width: 8rem;
    }
    .gs-re-taxa-trilha {
        display: block;
    }
    .gs-re-col-acao {
        text-align: right;
    }
    .gs-re-tabela-rodape {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.6rem;
        padding-top: 0.5rem;
        border-top: 1px solid var(--color-base-200);
    }
    .gs-re-contagem {
        font-size: 0.78rem;
    }
    .gs-re-sem-margem {
        margin: 0;
    }
    .gs-re-perguntas {
        display: grid;
        gap: 1rem;
        margin: 0;
        padding: 0;
        list-style: none;
    }
    .gs-re-pergunta {
        display: grid;
        gap: 0.4rem;
        padding-bottom: 0.75rem;
        border-bottom: 1px solid var(--color-base-200);
    }
    .gs-re-pergunta:last-child {
        border-bottom: 0;
    }
    .gs-re-enunciado {
        margin: 0;
    }
    .gs-re-textos ul {
        margin: 0.4rem 0 0;
        padding-left: 1.2rem;
    }
    @media (max-width: 900px) {
        .gs-re-corpo {
            grid-template-columns: minmax(0, 1fr);
        }
        .gs-re-corpo > .gs-md-lateral {
            border-inline-end: 0;
            border-bottom: 1px solid var(--color-base-300);
        }
    }
    @media (prefers-reduced-motion: reduce) {
        .gs-re-indicador-btn {
            transition: none;
        }
    }
</style>
