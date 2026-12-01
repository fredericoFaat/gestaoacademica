<script lang="ts" module>
    import type { ColunaCurricular, CurricularesPergunta, RelacaoPerguntaForm, TipoPergunta } from './PerguntasModalidade.svelte';

    /**
     * Pergunta do envio (modal "Nova enquete"), com a `ordem` do campo no snapshot
     * do formulário: é por ela que o servidor aplica os relacionamentos
     * (`informes::aplicar_relacionamentos()`).
     */
    export type PerguntaRelacionavel = {
        ordem: number;
        pagina: number;
        tipo: TipoPergunta;
        enunciado: string;
        alternativas: string[];
        relacao?: RelacaoPerguntaForm | null;
        avaliadoids?: number[];
        curriculares?: CurricularesPergunta;
    };

    /** Payload `relacionamentos` de `informe_salvar`, um item por pergunta com resposta. */
    export function payloadRelacionamentos(perguntas: PerguntaRelacionavel[]): {
        ordem: number;
        relacao: RelacaoPerguntaForm | null;
        avaliadoids: number[];
        curriculares: CurricularesPergunta;
    }[] {
        return perguntas
            .filter((p) => p.tipo !== 'rotulo')
            .map((p) => ({
                ordem: p.ordem,
                relacao: p.relacao && p.relacao.id ? { tipo: p.relacao.tipo, id: p.relacao.id } : null,
                avaliadoids: [...(p.avaliadoids ?? [])],
                curriculares: Object.fromEntries(Object.entries(p.curriculares ?? {})
                    .filter(([, ids]) => (ids ?? []).length > 0)) as CurricularesPergunta,
            }));
    }

    /** Colunas de lista do "Relacionar com" (curriculares e competências), na ordem da tela. */
    export const COLUNAS_RELACIONAVEIS: ColunaCurricular[] = ['cursoids', 'unidadeids', 'ementaids', 'conteudoids', 'competenciaids'];
</script>

<script lang="ts">
    /**
     * "Relacionar com" das perguntas do formulário do tipo Enquete, no envio (§11).
     *
     * As perguntas da modalidade aparecem por página, cada uma com uma caixa de
     * seleção; o painel aplica às selecionadas um relacionamento por vez —
     * característica social, função cognitiva, legenda, usuários, curso acadêmico,
     * unidade didática, ementa, conteúdo curricular ou competência —, acrescentando
     * ou substituindo as listas. Os relacionamentos da modalidade (anteriores a esta
     * tela) chegam já aplicados e podem ser trocados. Nada é gravado aqui: o
     * formulário dono manda `payloadRelacionamentos()` no envio.
     */
    import { onMount } from 'svelte';
    import MultiSelect from '../lib/MultiSelect.svelte';
    import { operationApi } from '../lib/api';
    import { estaArquivado } from '../lib/arquivado';
    import { numerosDasPerguntas } from '../lib/enquetes';
    import type { ConfigApp } from '../lib/mount';
    import type { Opcao } from '../lib/types';
    import { ROTULOS_CURRICULAR, ROTULOS_PERGUNTA, ROTULOS_RELACAO } from './PerguntasModalidade.svelte';

    let {
        config,
        perguntas = $bindable([]),
        metadados = null,
        idBase = 'gs-rel',
    }: {
        config: ConfigApp;
        perguntas?: PerguntaRelacionavel[];
        /** Metadados curriculares da modalidade: restringem as opções de cada nível. */
        metadados?: Partial<Record<ColunaCurricular, number[]>> | null;
        idBase?: string;
    } = $props();

    type ItemRelacao = { id: number; rotulo: string; arquivado: boolean };
    type TurmaAvaliacao = { id: number; title: string; membros: Opcao[] };
    type SubturmaAvaliacao = { id: number; nome: string; turmaids: number[]; userids: number[] };

    let catalogo = $state<Record<RelacaoPerguntaForm['tipo'], ItemRelacao[]>>({ caracteristica: [], funcao: [], legenda: [] });
    let catalogoListas = $state<Record<ColunaCurricular, Opcao[]>>({
        cursoids: [], unidadeids: [], ementaids: [], conteudoids: [], competenciaids: [],
    });
    let turmas = $state<TurmaAvaliacao[]>([]);
    let subturmas = $state<SubturmaAvaliacao[]>([]);
    let usuarios = $state<Opcao[]>([]);
    /** Nomes dos usuários já relacionados que não estão na primeira página da busca. */
    let nomesExtras = $state<Record<number, string>>({});
    let meuUserid = $derived(Number(config.userid ?? 0));

    let nomesUsuarios = $derived.by(() => {
        const mapa: Record<number, string> = { ...nomesExtras };
        for (const u of usuarios) mapa[Number(u.id)] = u.nome;
        for (const t of turmas) {
            for (const m of t.membros) mapa[Number(m.id)] = m.nome;
        }
        return mapa;
    });

    function idsDoJson(valor?: string): number[] {
        try {
            const lista = JSON.parse(valor ?? '[]');
            return Array.isArray(lista) ? lista.map(Number).filter((n) => n > 0) : [];
        } catch {
            return [];
        }
    }

    onMount(async () => {
        type Registro = { id: number | string; title: string; sigla?: string; arquivado?: unknown };
        type SubturmaBruta = { id: number | string; name?: string; title?: string; turmaids?: string; userids?: string; arquivado?: unknown };
        const rotulo = (r: Registro) => (r.sigla ? `${r.sigla} — ${r.title}` : r.title);
        const item = (r: Registro): ItemRelacao => ({ id: Number(r.id), rotulo: rotulo(r), arquivado: estaArquivado(r.arquivado) });
        const opcao = (r: Registro): Opcao => ({ id: Number(r.id), nome: r.sigla ? `${r.title} (${r.sigla})` : r.title });
        const ativos = (lista: Registro[]) => lista.filter((r) => !estaArquivado(r.arquivado));
        const [caracteristicas, competencias, legendas, rTurmas, rSubturmas, rUsuarios, cursos, unidades] = await Promise.all([
            operationApi<{ registros: Registro[] }>(config.apiUrl, config.sesskey, 'caracteristica_social_listar'),
            operationApi<{ competencias: Registro[]; funcoescognitivas: Registro[] }>(config.apiUrl, config.sesskey, 'competencia_listar'),
            operationApi<{ registros: Registro[] }>(config.apiUrl, config.sesskey, 'legenda_listar'),
            operationApi<{ turmas: TurmaAvaliacao[] }>(config.apiUrl, config.sesskey, 'informe_avaliados_turmas'),
            operationApi<{ registros: SubturmaBruta[] }>(config.apiUrl, config.sesskey, 'listar', { tipo: 'subturma' }),
            // Só a primeira página: o resto vem pela busca remota do seletor (§14).
            operationApi<{ usuarios: Opcao[] }>(config.apiUrl, config.sesskey, 'usuarios_buscar', { limite: 50, pagina: 1 }),
            operationApi<{ cursos: Registro[] }>(config.apiUrl, config.sesskey, 'curso_listar'),
            operationApi<{ unidades: Registro[]; ementas: Registro[]; elementos: Registro[] }>(
                config.apiUrl, config.sesskey, 'unidade_listar'),
        ]);
        catalogo = {
            caracteristica: caracteristicas.ok ? caracteristicas.registros.map(item) : [],
            funcao: competencias.ok ? (competencias.funcoescognitivas ?? []).map(item) : [],
            legenda: legendas.ok ? legendas.registros.map(item) : [],
        };
        catalogoListas = {
            cursoids: cursos.ok ? ativos(cursos.cursos).map(opcao) : [],
            unidadeids: unidades.ok ? ativos(unidades.unidades).map(opcao) : [],
            ementaids: unidades.ok ? ativos(unidades.ementas).map(opcao) : [],
            conteudoids: unidades.ok ? ativos(unidades.elementos).map(opcao) : [],
            competenciaids: competencias.ok ? ativos(competencias.competencias ?? []).map(opcao) : [],
        };
        if (rTurmas.ok) {
            turmas = rTurmas.turmas.map((t) => ({
                id: Number(t.id),
                title: t.title,
                membros: t.membros.map((m) => ({ id: Number(m.id), nome: m.nome })),
            }));
        }
        if (rSubturmas.ok) {
            subturmas = rSubturmas.registros
                .filter((s) => !estaArquivado(s.arquivado))
                .map((s) => ({
                    id: Number(s.id),
                    nome: s.title ?? s.name ?? '',
                    turmaids: idsDoJson(s.turmaids),
                    userids: idsDoJson(s.userids),
                }));
        }
        if (rUsuarios.ok) {
            usuarios = rUsuarios.usuarios.map((u) => ({ id: Number(u.id), nome: u.nome }));
        }
    });

    // ------------------------------------------------------------- perguntas e seleção

    const numeros = $derived(numerosDasPerguntas(perguntas));
    const paginas = $derived([...new Set(perguntas.map((p) => p.pagina))].sort((a, b) => a - b));
    const relacionaveis = $derived(perguntas.filter((p) => p.tipo !== 'rotulo'));

    /** Seleção pela `ordem` da pergunta (estável entre recargas do estado). */
    let selecionadas = $state<number[]>([]);
    const selecao = $derived(perguntas.filter((p) => p.tipo !== 'rotulo' && selecionadas.includes(p.ordem)));

    function alternar(p: PerguntaRelacionavel, marcado: boolean): void {
        selecionadas = marcado
            ? [...new Set([...selecionadas, p.ordem])]
            : selecionadas.filter((ordem) => ordem !== p.ordem);
    }

    function selecionarPagina(pagina: number): void {
        const daPagina = relacionaveis.filter((p) => p.pagina === pagina).map((p) => p.ordem);
        const todas = daPagina.every((ordem) => selecionadas.includes(ordem));
        selecionadas = todas
            ? selecionadas.filter((ordem) => !daPagina.includes(ordem))
            : [...new Set([...selecionadas, ...daPagina])];
    }

    // ------------------------------------------------------------- painel do lote

    type OpcaoLote = '' | RelacaoPerguntaForm['tipo'] | 'usuarios' | ColunaCurricular
        | 'sem-item' | 'sem-usuarios' | 'sem-listas' | 'sem-tudo';
    let loteTipo = $state<OpcaoLote>('');
    let loteItemId = $state(0);
    let loteModo = $state<'substituir' | 'acrescentar'>('acrescentar');
    let loteListaIds = $state<number[]>([]);
    let loteUsuarios = $state<{ turmaid: number; subturmaid: number; ids: number[] }>({ turmaid: 0, subturmaid: 0, ids: [] });
    let aviso = $state('');

    const loteColuna = $derived<ColunaCurricular | null>(
        (COLUNAS_RELACIONAVEIS as string[]).includes(loteTipo) ? (loteTipo as ColunaCurricular) : null,
    );
    const loteItem = $derived<RelacaoPerguntaForm | null>(
        loteTipo === 'caracteristica' || loteTipo === 'funcao' || loteTipo === 'legenda' ? { tipo: loteTipo, id: loteItemId } : null,
    );
    const loteIncompleto = $derived(
        loteTipo === ''
        || (loteItem !== null && !loteItem.id)
        || (loteTipo === 'usuarios' && loteUsuarios.ids.length === 0)
        || (loteColuna !== null && loteListaIds.length === 0),
    );

    function itensDoTipo(tipo: RelacaoPerguntaForm['tipo']): ItemRelacao[] {
        return catalogo[tipo].filter((i) => !i.arquivado);
    }

    /** Opções de um nível de lista: os metadados da modalidade, ou o cadastro inteiro. */
    function opcoesLista(coluna: ColunaCurricular): Opcao[] {
        const escolhidos = metadados?.[coluna] ?? [];
        const todos = catalogoListas[coluna];
        return escolhidos.length > 0 ? todos.filter((o) => escolhidos.includes(Number(o.id))) : todos;
    }

    function subturmasDaTurma(): SubturmaAvaliacao[] {
        return loteUsuarios.turmaid > 0 ? subturmas.filter((s) => s.turmaids.includes(loteUsuarios.turmaid)) : subturmas;
    }

    /** Usuários oferecidos conforme os filtros opcionais de turma e subturma (sem quem envia). */
    function opcoesUsuarios(): Opcao[] {
        let base: Opcao[];
        if (loteUsuarios.subturmaid > 0) {
            const sub = subturmas.find((s) => s.id === loteUsuarios.subturmaid);
            base = (sub?.userids ?? []).map((id) => ({ id, nome: nomesUsuarios[id] ?? `Usuário #${id}` }));
        } else if (loteUsuarios.turmaid > 0) {
            base = turmas.find((t) => t.id === loteUsuarios.turmaid)?.membros ?? [];
        } else {
            base = usuarios;
        }
        return base.filter((u) => Number(u.id) !== meuUserid);
    }

    async function buscarUsuarios(termo: string): Promise<Opcao[]> {
        const r = await operationApi<{ usuarios: Opcao[] }>(config.apiUrl, config.sesskey, 'usuarios_buscar', {
            termo, limite: 50, pagina: 1,
        });
        if (!r.ok) return [];
        const lista = r.usuarios.map((u) => ({ id: Number(u.id), nome: u.nome })).filter((u) => u.id !== meuUserid);
        nomesExtras = { ...nomesExtras, ...Object.fromEntries(lista.map((u) => [u.id, u.nome])) };
        return lista;
    }

    function aplicar(): void {
        for (const p of selecao) {
            if (loteItem) {
                p.relacao = { tipo: loteItem.tipo, id: loteItem.id };
            } else if (loteTipo === 'usuarios') {
                const novos = loteUsuarios.ids.filter((id) => id !== meuUserid);
                p.avaliadoids = loteModo === 'substituir' ? [...novos] : [...new Set([...(p.avaliadoids ?? []), ...novos])];
            } else if (loteColuna) {
                const atuais = p.curriculares?.[loteColuna] ?? [];
                const lista = loteModo === 'substituir' ? [...loteListaIds] : [...new Set([...atuais, ...loteListaIds])];
                p.curriculares = { ...(p.curriculares ?? {}), [loteColuna]: lista };
            } else if (loteTipo === 'sem-item') {
                p.relacao = null;
            } else if (loteTipo === 'sem-usuarios') {
                p.avaliadoids = [];
            } else if (loteTipo === 'sem-listas') {
                p.curriculares = {};
            } else if (loteTipo === 'sem-tudo') {
                p.relacao = null;
                p.avaliadoids = [];
                p.curriculares = {};
            }
        }
        perguntas = [...perguntas];
        aviso = `Aplicado a ${selecao.length} pergunta(s).`;
    }

    // ------------------------------------------------------------- resumo

    function nomesLista(coluna: ColunaCurricular, ids: number[]): string {
        const nomes = new Map(catalogoListas[coluna].map((o) => [Number(o.id), o.nome]));
        return ids.map((id) => nomes.get(id) ?? `#${id}`).join(', ');
    }

    function rotuloRelacao(relacao: RelacaoPerguntaForm): string {
        const item = catalogo[relacao.tipo].find((i) => i.id === relacao.id);
        return `${ROTULOS_RELACAO[relacao.tipo]}: ${item?.rotulo ?? `#${relacao.id}`}`;
    }

    /** Relacionamentos da pergunta, um por linha da lista de resumo. */
    function relacionamentos(p: PerguntaRelacionavel): string[] {
        const partes: string[] = [];
        if (p.relacao && p.relacao.id) partes.push(rotuloRelacao(p.relacao));
        if ((p.avaliadoids?.length ?? 0) > 0) {
            partes.push(`Usuários: ${(p.avaliadoids ?? []).map((id) => nomesUsuarios[id] ?? `Usuário #${id}`).join(', ')}`);
        }
        for (const coluna of COLUNAS_RELACIONAVEIS) {
            const ids = p.curriculares?.[coluna] ?? [];
            if (ids.length > 0) partes.push(`${ROTULOS_CURRICULAR[coluna]}: ${nomesLista(coluna, ids)}`);
        }
        return partes;
    }
</script>

<section class="gs-rel" aria-labelledby={`${idBase}-titulo`}>
    <!-- Coluna da esquerda: o painel "Relacionar com" (fica à vista ao rolar as
         perguntas); coluna da direita: as páginas com as perguntas. -->
    <div class="gs-rel-painel">
    <div class="gs-rel-topo">
        <h4 id={`${idBase}-titulo`}>Relacionar com</h4>
        <span class="sys-muted" role="status">{selecao.length} de {relacionaveis.length} pergunta(s) selecionada(s)</span>
        <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
            disabled={relacionaveis.length === 0}
            onclick={() => (selecionadas = relacionaveis.map((p) => p.ordem))}>Selecionar todas</button>
        <button type="button" class="sys-botao sys-botao-fantasma sys-botao-xs" disabled={selecao.length === 0}
            onclick={() => (selecionadas = [])}>Limpar seleção</button>
    </div>
    <p class="sys-muted">
        Marque as perguntas e escolha o que relacionar a elas. Cada aplicação grava um relacionamento; para ter vários,
        aplique um de cada vez. Só as de escala (Likert 5 e 1 a 10) viram nota no Perfil discente.
    </p>

    <div class="gs-rel-campos">
        <div class="gs-rel-coluna">
            <label class="sys-label" for={`${idBase}-tipo`}>Tipo de relacionamento</label>
            <select id={`${idBase}-tipo`} class="sys-selecao" value={loteTipo}
                onchange={(e) => {
                    loteTipo = (e.currentTarget as HTMLSelectElement).value as OpcaoLote;
                    loteItemId = 0;
                    loteListaIds = [];
                    aviso = '';
                }}>
                <option value="" disabled>Escolha…</option>
                {#each Object.entries(ROTULOS_RELACAO) as [valor, rotulo] (valor)}
                    <option value={valor}>{rotulo}</option>
                {/each}
                <option value="usuarios">Usuários</option>
                <optgroup label="Currículo e competências">
                    {#each COLUNAS_RELACIONAVEIS as coluna (coluna)}
                        <option value={coluna}>{ROTULOS_CURRICULAR[coluna]}</option>
                    {/each}
                </optgroup>
                <optgroup label="Retirar">
                    <option value="sem-item">Retirar a característica, função ou legenda</option>
                    <option value="sem-usuarios">Retirar os usuários</option>
                    <option value="sem-listas">Retirar currículo e competências</option>
                    <option value="sem-tudo">Retirar todos os relacionamentos</option>
                </optgroup>
            </select>
        </div>

        <div class="gs-rel-coluna">
            {#if loteItem}
                <label class="sys-label" for={`${idBase}-item`}>{ROTULOS_RELACAO[loteItem.tipo]}</label>
                <select id={`${idBase}-item`} class="sys-selecao" value={loteItemId || ''}
                    onchange={(e) => (loteItemId = Number((e.currentTarget as HTMLSelectElement).value))}>
                    <option value="" disabled>Escolha…</option>
                    {#each itensDoTipo(loteItem.tipo) as item (item.id)}
                        <option value={item.id}>{item.rotulo}</option>
                    {/each}
                </select>
                {#if itensDoTipo(loteItem.tipo).length === 0}
                    <p class="sys-muted">Nenhum item disponível deste tipo.</p>
                {/if}
            {:else if loteTipo === 'usuarios'}
                <div class="gs-rel-filtros">
                    <label class="sys-label">Turma (opcional)
                        <select class="sys-selecao" value={loteUsuarios.turmaid}
                            onchange={(e) => {
                                loteUsuarios.turmaid = Number((e.currentTarget as HTMLSelectElement).value) || 0;
                                loteUsuarios.subturmaid = 0;
                            }}>
                            <option value={0}>Todas as turmas</option>
                            {#each turmas as turma (turma.id)}
                                <option value={turma.id}>{turma.title} ({turma.membros.length})</option>
                            {/each}
                        </select>
                    </label>
                    <label class="sys-label">Subturma (opcional)
                        <select class="sys-selecao" value={loteUsuarios.subturmaid}
                            onchange={(e) => (loteUsuarios.subturmaid = Number((e.currentTarget as HTMLSelectElement).value) || 0)}>
                            <option value={0}>Todas as subturmas</option>
                            {#each subturmasDaTurma() as subturma (subturma.id)}
                                <option value={subturma.id}>{subturma.nome} ({subturma.userids.length})</option>
                            {/each}
                        </select>
                    </label>
                </div>
                <MultiSelect rotulo="Usuários" opcoes={opcoesUsuarios()}
                    aoBuscar={!loteUsuarios.turmaid && !loteUsuarios.subturmaid ? buscarUsuarios : undefined}
                    nomes={nomesUsuarios} bind:selecionados={loteUsuarios.ids} textoVazio="Nenhum usuário disponível." />
            {:else if loteColuna}
                <MultiSelect rotulo={ROTULOS_CURRICULAR[loteColuna]} opcoes={opcoesLista(loteColuna)}
                    bind:selecionados={loteListaIds} textoVazio="Nenhum item disponível." />
                {#if loteColuna !== 'competenciaids' && (metadados?.[loteColuna] ?? []).length > 0}
                    <p class="sys-muted">Opções: os metadados curriculares da modalidade.</p>
                {/if}
            {:else if loteTipo.startsWith('sem-')}
                <p class="sys-muted">As perguntas selecionadas perdem esses relacionamentos; os demais ficam.</p>
            {:else}
                <p class="sys-muted">Escolha o tipo de relacionamento ao lado.</p>
            {/if}
            {#if loteTipo === 'usuarios' || loteColuna}
                <div class="gs-rel-modo" role="radiogroup" aria-label="Como relacionar a lista">
                    <label><input type="radio" name={`${idBase}-modo`} value="acrescentar" bind:group={loteModo} />
                        Acrescentar aos da pergunta</label>
                    <label><input type="radio" name={`${idBase}-modo`} value="substituir" bind:group={loteModo} />
                        Substituir os da pergunta</label>
                </div>
            {/if}
        </div>
    </div>

    <div class="gs-rel-acoes">
        <button type="button" class="sys-botao sys-botao-primario sys-botao-sm"
            disabled={selecao.length === 0 || loteIncompleto} onclick={aplicar}>
            Aplicar às {selecao.length} selecionada(s)
        </button>
        {#if aviso}
            <span class="sys-muted" role="status">{aviso}</span>
        {/if}
    </div>
    </div>

    <div class="gs-rel-paginas">
    {#each paginas as pagina (pagina)}
        {@const daPagina = perguntas.filter((p) => p.pagina === pagina)}
        <fieldset class="gs-rel-pagina">
            <legend>
                Página {pagina}
                {#if daPagina.some((p) => p.tipo !== 'rotulo')}
                    <button type="button" class="sys-botao sys-botao-fantasma sys-botao-xs"
                        onclick={() => selecionarPagina(pagina)}>Selecionar/desmarcar a página</button>
                {/if}
            </legend>
            <ol class="gs-rel-lista">
                {#each daPagina as p (p.ordem)}
                    {@const indice = perguntas.indexOf(p)}
                    <li class:gs-rel-selecionada={selecionadas.includes(p.ordem) && p.tipo !== 'rotulo'}>
                        {#if p.tipo === 'rotulo'}
                            <p class="sys-muted">{p.enunciado}</p>
                        {:else}
                            <label class="gs-rel-pergunta">
                                <input type="checkbox" checked={selecionadas.includes(p.ordem)}
                                    onchange={(e) => alternar(p, e.currentTarget.checked)} />
                                <span><strong>{numeros[indice]}.</strong> {p.enunciado}
                                    <span class="sys-muted">· {ROTULOS_PERGUNTA[p.tipo] ?? p.tipo}</span></span>
                            </label>
                            {#if p.tipo === 'alternativas5' && p.alternativas.length > 0}
                                <p class="sys-muted gs-rel-alternativas">{p.alternativas.join(' · ')}</p>
                            {/if}
                            {#if relacionamentos(p).length > 0}
                                <ul class="gs-rel-resumo" aria-label="Relacionamentos da pergunta">
                                    {#each relacionamentos(p) as parte (parte)}
                                        <li>{parte}</li>
                                    {/each}
                                </ul>
                            {:else}
                                <p class="sys-muted gs-rel-sem">Sem relacionamento.</p>
                            {/if}
                        {/if}
                    </li>
                {/each}
            </ol>
        </fieldset>
    {/each}
    </div>
</section>

<style>
    /* Duas colunas: o painel "Relacionar com" à esquerda e as páginas à direita. */
    .gs-rel {
        display: grid;
        grid-template-columns: minmax(0, 22rem) minmax(0, 1fr);
        align-items: start;
        gap: 1rem;
        min-width: 0;
    }
    /* O painel acompanha a rolagem do modal enquanto as perguntas descem. */
    .gs-rel-painel {
        position: sticky;
        top: 0;
        display: grid;
        gap: 0.6rem;
        min-width: 0;
        padding: 0.7rem 0.8rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-fundo-subtil);
    }
    .gs-rel-paginas {
        display: grid;
        gap: 0.6rem;
        min-width: 0;
    }
    /*
     * Nada no painel pode passar da largura da coluna. O `.sys-selecao` do tema não
     * tem largura (só `max-width: 100%`), então cada select ficava com a largura da
     * opção mais longa; e as grades sem colunas declaradas usam a trilha implícita
     * `auto`, que não encolhe abaixo do conteúdo mínimo dos filhos (`min-width:
     * auto`). O select largo alargava a coluna inteira, e os filtros, o seletor de
     * usuários e as opções Acrescentar/Substituir vazavam do card. As trilhas viram
     * `minmax(0, 1fr)`, os filhos `min-width: 0` e os campos ocupam a largura toda.
     */
    .gs-rel-painel,
    .gs-rel-campos,
    .gs-rel-coluna,
    .gs-rel-filtros,
    .gs-rel-painel :global(.gs-multi) {
        grid-template-columns: minmax(0, 1fr);
    }
    .gs-rel-painel > *,
    .gs-rel-coluna > *,
    .gs-rel-filtros > *,
    .gs-rel-painel :global(.gs-multi > *) {
        min-width: 0;
    }
    .gs-rel-painel :global(select),
    .gs-rel-painel :global(input[type='search']) {
        width: 100%;
        min-width: 0;
        box-sizing: border-box;
    }
    /* Nomes longos (usuários escolhidos e opções da lista) quebram dentro do card. */
    .gs-rel-painel :global(.gs-tags li),
    .gs-rel-painel :global(.gs-multi-lista label) {
        min-width: 0;
        overflow-wrap: anywhere;
    }
    .gs-rel-topo {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.5rem 0.75rem;
    }
    .gs-rel-topo h4 {
        margin: 0;
        font-size: 0.95rem;
        font-weight: 700;
        color: var(--sys-texto);
    }
    .gs-rel-painel > .sys-muted {
        margin: 0;
        font-size: 0.85rem;
    }
    .gs-rel-campos {
        display: grid;
        gap: 0.75rem;
        min-width: 0;
    }
    .gs-rel-coluna {
        display: grid;
        align-content: start;
        gap: 0.35rem;
        min-width: 0;
    }
    .gs-rel-coluna .sys-muted {
        margin: 0;
        font-size: 0.8rem;
    }
    .gs-rel-filtros {
        display: grid;
        gap: 0.5rem;
    }
    .gs-rel-filtros .sys-label {
        display: grid;
        gap: 0.25rem;
    }
    /* Acrescentar/Substituir um embaixo do outro: o texto quebra dentro do card. */
    .gs-rel-modo {
        display: grid;
        gap: 0.3rem;
        font-size: 0.85rem;
    }
    .gs-rel-modo label {
        display: flex;
        align-items: flex-start;
        gap: 0.35rem;
        min-width: 0;
        margin: 0;
        overflow-wrap: anywhere;
    }
    .gs-rel-modo input {
        flex: none;
        margin-top: 0.2rem;
    }
    .gs-rel-acoes {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.6rem;
    }
    .gs-rel-pagina {
        margin: 0;
        padding: 0.5rem 0.7rem 0.7rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        min-width: 0;
    }
    .gs-rel-pagina legend {
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
        padding: 0 0.35rem;
        font-weight: 650;
    }
    .gs-rel-lista {
        display: grid;
        gap: 0.4rem;
        margin: 0;
        padding: 0;
        list-style: none;
    }
    .gs-rel-lista > li {
        display: grid;
        gap: 0.25rem;
        padding: 0.45rem 0.6rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-superficie);
    }
    .gs-rel-lista > li.gs-rel-selecionada {
        border-color: var(--sys-brand);
        box-shadow: inset 3px 0 0 var(--sys-brand);
    }
    .gs-rel-pergunta {
        display: flex;
        align-items: flex-start;
        gap: 0.5rem;
        margin: 0;
        cursor: pointer;
    }
    .gs-rel-pergunta input {
        margin-top: 0.25rem;
    }
    .gs-rel-pergunta input:focus-visible {
        outline: 2px solid var(--sys-acento);
        outline-offset: 2px;
    }
    .gs-rel-alternativas,
    .gs-rel-sem {
        margin: 0 0 0 1.6rem;
        font-size: 0.8rem;
    }
    .gs-rel-resumo {
        margin: 0 0 0 1.6rem;
        padding: 0.35rem 0.5rem;
        list-style: none;
        font-size: 0.82rem;
        border-left: 3px solid var(--sys-acento);
        background: var(--sys-fundo-subtil);
    }
    /* Tela estreita: o painel em cima, as perguntas embaixo, sem fixar o painel. */
    @media (max-width: 760px) {
        .gs-rel {
            grid-template-columns: minmax(0, 1fr);
        }
        .gs-rel-painel {
            position: static;
        }
    }
</style>
