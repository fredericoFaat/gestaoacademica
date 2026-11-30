<script lang="ts" module>
    /** Tipos de pergunta do questionário (os mesmos de `enquetes::TIPOS_PERGUNTA`). */
    export type TipoPergunta = 'curta' | 'longa' | 'alternativas5' | 'numerica' | 'escala10' | 'likert5' | 'rotulo';
    /** O que uma pergunta de escala avalia (característica social, função cognitiva ou legenda). */
    export type RelacaoPerguntaForm = { tipo: 'caracteristica' | 'funcao' | 'legenda'; id: number };
    /** Metadados curriculares da pergunta: as mesmas colunas dos metadados da modalidade. */
    export type ColunaCurricular = 'cursoids' | 'unidadeids' | 'ementaids' | 'conteudoids';
    export type CurricularesPergunta = Partial<Record<ColunaCurricular, number[]>>;
    export const ROTULOS_CURRICULAR: Record<ColunaCurricular, string> = {
        cursoids: 'Curso acadêmico',
        unidadeids: 'Unidade didática',
        ementaids: 'Ementa',
        conteudoids: 'Conteúdo curricular',
    };
    /** Pergunta em edição: a página é a posição dela no questionário. */
    export type PerguntaModalidadeForm = {
        tipo: TipoPergunta;
        enunciado: string;
        alternativas: string[];
        pagina: number;
        /** Todos os tipos menos o rótulo; null = sem relação (só a escala gera nota). */
        relacao?: RelacaoPerguntaForm | null;
        /** Todos os tipos menos o rótulo: ids dos usuários avaliados (metadado opcional). */
        avaliadoids?: number[];
        /** Nomes resolvidos vindos da leitura da modalidade (apenas exibição). */
        avaliados?: { id: number; nome: string }[];
        /** Metadados curriculares relacionados à pergunta (curso, unidade, ementa e conteúdo). */
        curriculares?: CurricularesPergunta;
    };
    /** Tipos de pergunta que podem se relacionar com um item avaliado. */
    /**
     * A relação e os avaliados valem para **todas** as perguntas que têm resposta
     * (o rótulo é texto de apoio). Só as de escala (`TIPOS_COM_NOTA`) viram nota do
     * item no Perfil discente; nas demais ficam como metadado da pergunta.
     */
    export function aceitaRelacao(tipo: TipoPergunta): boolean {
        return tipo !== 'rotulo';
    }
    /** Perguntas cuja resposta vira nota 0–100 do item relacionado (`enquetes::TIPOS_COM_NOTA`). */
    export const TIPOS_COM_NOTA: TipoPergunta[] = ['likert5', 'escala10'];
    export const ROTULOS_RELACAO: Record<RelacaoPerguntaForm['tipo'], string> = {
        caracteristica: 'Característica social',
        funcao: 'Função cognitiva',
        legenda: 'Legenda',
    };
    export const ROTULOS_PERGUNTA: Record<TipoPergunta, string> = {
        curta: 'Resposta curta',
        longa: 'Resposta longa',
        alternativas5: '5 alternativas',
        numerica: 'Entrada numérica',
        escala10: 'Pontuação de 1 a 10',
        likert5: 'Likert 5',
        rotulo: 'Rótulo',
    };

    /**
     * Confere as perguntas antes da confirmação da gravação; devolve a mensagem de
     * erro ou '' quando está tudo preenchido. O servidor revalida pela mesma regra
     * (`enquetes::validar_perguntas()`).
     */
    export function validarPerguntas(perguntas: PerguntaModalidadeForm[], totalPaginas: number): string {
        if (totalPaginas === 0) {
            return 'Crie ao menos uma página e insira as perguntas nela.';
        }
        if (perguntas.length === 0) {
            return 'Adicione ao menos uma pergunta à modalidade.';
        }
        if (perguntas.some((p) => !p.enunciado.trim())) {
            return 'Preencha o enunciado de todas as perguntas.';
        }
        if (perguntas.some((p) => p.tipo === 'alternativas5' && p.alternativas.some((a) => !a.trim()))) {
            return 'Preencha as 5 alternativas de cada pergunta de 5 alternativas.';
        }
        if (perguntas.some((p) => aceitaRelacao(p.tipo) && p.relacao && !p.relacao.id)) {
            return 'Escolha o item de cada pergunta relacionada (ou volte para "Sem relação").';
        }
        return '';
    }
</script>

<script lang="ts">
    /**
     * Páginas e perguntas de um questionário (§11): o resumo com o botão
     * "Criar páginas e perguntas"/"Gerenciar perguntas" e o modal central em que a
     * página é criada primeiro e as perguntas entram nela (Voltar/Próximo percorrem
     * as páginas). É o construtor da **modalidade de enquete** e da **modalidade de
     * formulário do tipo Enquete** — as duas gravam o mesmo JSON de perguntas.
     */
    import { onMount } from 'svelte';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import MultiSelect from '../lib/MultiSelect.svelte';
    import Alerta from '../lib/ui/Alerta.svelte';
    import { contarPerguntas, ehRotulo } from '../lib/enquetes';
    import { operationApi } from '../lib/api';
    import { estaArquivado } from '../lib/arquivado';
    import type { ConfigApp } from '../lib/mount';
    import type { Opcao } from '../lib/types';

    let {
        perguntas = $bindable([]),
        totalPaginas = $bindable(0),
        idBase = 'enq',
        erro = '',
        config = null,
        metadados = null,
    }: {
        perguntas?: PerguntaModalidadeForm[];
        totalPaginas?: number;
        /** Prefixo dos ids dos campos (dois construtores não podem repetir ids). */
        idBase?: string;
        /** Erro do formulário dono, repetido no modal (o formulário fica atrás dele). */
        erro?: string;
        /**
         * Com a configuração, as perguntas de escala ganham o "Relacionar com"
         * (característica social, função cognitiva ou legenda): a resposta vira a
         * nota do item no Perfil cognitivo. Sem ela, o construtor não relaciona.
         */
        config?: ConfigApp | null;
        /**
         * Metadados curriculares escolhidos na modalidade: são as opções do
         * "Relacionar com" curricular; o nível sem escolha oferece o cadastro inteiro.
         */
        metadados?: Record<ColunaCurricular, number[]> | null;
    } = $props();

    /** Itens que uma pergunta pode avaliar, por tipo de relação. */
    type ItemRelacao = { id: number; rotulo: string; arquivado: boolean };
    type TurmaAvaliacao = { id: number; title: string; membros: Opcao[] };
    type SubturmaAvaliacao = { id: number; nome: string; turmaids: number[]; userids: number[] };

    let catalogo = $state<Record<RelacaoPerguntaForm['tipo'], ItemRelacao[]>>({ caracteristica: [], funcao: [], legenda: [] });
    let turmasAvaliacao = $state<TurmaAvaliacao[]>([]);
    let subturmasAvaliacao = $state<SubturmaAvaliacao[]>([]);
    let usuariosAvaliacao = $state<Opcao[]>([]);
    /** Cadastros curriculares (curso_listar e unidade_listar), para as opções e os nomes. */
    let catalogoCurricular = $state<Record<ColunaCurricular, Opcao[]>>({
        cursoids: [], unidadeids: [], ementaids: [], conteudoids: [],
    });
    let meuUserid = $derived(Number(config?.userid ?? 0));

    /** Nomes conhecidos de usuários (catálogo carregado + avaliados da edição). */
    let nomesUsuarios = $derived.by(() => {
        const mapa: Record<number, string> = {};
        for (const u of usuariosAvaliacao) mapa[Number(u.id)] = u.nome;
        for (const t of turmasAvaliacao) {
            for (const m of t.membros) mapa[Number(m.id)] = m.nome;
        }
        for (const p of perguntas) {
            for (const a of p.avaliados ?? []) mapa[Number(a.id)] = a.nome;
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
        if (!config) return;
        const rotulo = (r: { title: string; sigla?: string }) => (r.sigla ? `${r.sigla} — ${r.title}` : r.title);
        const item = (r: { id: number; title: string; sigla?: string; arquivado?: unknown }): ItemRelacao =>
            ({ id: Number(r.id), rotulo: rotulo(r), arquivado: estaArquivado(r.arquivado) });
        type Registro = { id: number; title: string; sigla?: string; arquivado?: unknown };
        type SubturmaBruta = { id: number | string; name?: string; title?: string; turmaids?: string; userids?: string; arquivado?: unknown };
        const [caracteristicas, competencias, legendas, turmas, subturmas, usuarios] = await Promise.all([
            operationApi<{ registros: Registro[] }>(config.apiUrl, config.sesskey, 'caracteristica_social_listar'),
            operationApi<{ funcoescognitivas: Registro[] }>(config.apiUrl, config.sesskey, 'competencia_listar'),
            operationApi<{ registros: Registro[] }>(config.apiUrl, config.sesskey, 'legenda_listar'),
            operationApi<{ turmas: TurmaAvaliacao[] }>(config.apiUrl, config.sesskey, 'informe_avaliados_turmas'),
            operationApi<{ registros: SubturmaBruta[] }>(config.apiUrl, config.sesskey, 'listar', { tipo: 'subturma' }),
            // Só a primeira página: o resto vem pela busca remota do seletor (§14).
            operationApi<{ usuarios: Opcao[] }>(config.apiUrl, config.sesskey, 'usuarios_buscar', { limite: 50, pagina: 1 }),
        ]);
        type Curricular = { id: number | string; title: string; sigla?: string };
        const [cursos, unidades] = await Promise.all([
            operationApi<{ cursos: Curricular[] }>(config.apiUrl, config.sesskey, 'curso_listar'),
            operationApi<{ unidades: Curricular[]; ementas: Curricular[]; elementos: Curricular[] }>(
                config.apiUrl, config.sesskey, 'unidade_listar'),
        ]);
        const opcao = (r: Curricular): Opcao => ({ id: Number(r.id), nome: r.sigla ? `${r.title} (${r.sigla})` : r.title });
        catalogoCurricular = {
            cursoids: cursos.ok ? cursos.cursos.map(opcao) : [],
            unidadeids: unidades.ok ? unidades.unidades.map(opcao) : [],
            ementaids: unidades.ok ? unidades.ementas.map(opcao) : [],
            conteudoids: unidades.ok ? unidades.elementos.map(opcao) : [],
        };
        catalogo = {
            caracteristica: caracteristicas.ok ? caracteristicas.registros.map(item) : [],
            funcao: competencias.ok ? (competencias.funcoescognitivas ?? []).map(item) : [],
            legenda: legendas.ok ? legendas.registros.map(item) : [],
        };
        if (turmas.ok) {
            turmasAvaliacao = turmas.turmas.map((t) => ({
                id: Number(t.id),
                title: t.title,
                membros: t.membros.map((m) => ({ id: Number(m.id), nome: m.nome })),
            }));
        }
        if (subturmas.ok) {
            subturmasAvaliacao = subturmas.registros
                .filter((s) => !estaArquivado(s.arquivado))
                .map((s) => ({
                    id: Number(s.id),
                    nome: s.title ?? s.name ?? '',
                    turmaids: idsDoJson(s.turmaids),
                    userids: idsDoJson(s.userids),
                }));
        }
        if (usuarios.ok) {
            usuariosAvaliacao = usuarios.usuarios.map((u) => ({ id: Number(u.id), nome: u.nome }));
        }
    });

    /** Filtros de turma/subturma dos avaliados: de uma pergunta ou do painel do lote. */
    type FiltrosAvaliados = { filtroTurmaid?: number; filtroSubturmaid?: number };

    function subturmasParaPergunta(p: FiltrosAvaliados): SubturmaAvaliacao[] {
        const turmaid = Number(p.filtroTurmaid ?? 0);
        if (turmaid <= 0) return subturmasAvaliacao;
        return subturmasAvaliacao.filter((s) => s.turmaids.includes(turmaid));
    }

    function trocarFiltroTurma(p: FiltrosAvaliados, valor: string): void {
        const turmaid = Number(valor) || 0;
        p.filtroTurmaid = turmaid;
        if (turmaid > 0 && p.filtroSubturmaid) {
            const sub = subturmasAvaliacao.find((s) => s.id === p.filtroSubturmaid);
            if (!sub || !sub.turmaids.includes(turmaid)) {
                p.filtroSubturmaid = 0;
            }
        }
        perguntas = [...perguntas];
    }

    function trocarFiltroSubturma(p: FiltrosAvaliados, valor: string): void {
        p.filtroSubturmaid = Number(valor) || 0;
        perguntas = [...perguntas];
    }

    /** Opções elegíveis de avaliados conforme os filtros opcionais de turma e subturma (sem si mesmo). */
    function opcoesAvaliados(p: FiltrosAvaliados): Opcao[] {
        const turmaid = Number(p.filtroTurmaid ?? 0);
        const subturmaid = Number(p.filtroSubturmaid ?? 0);
        let base: Opcao[];
        if (subturmaid > 0) {
            const sub = subturmasAvaliacao.find((s) => s.id === subturmaid);
            const ids = sub?.userids ?? [];
            base = ids.map((id) => ({ id, nome: nomesUsuarios[id] ?? `Usuário #${id}` }));
            if (turmaid > 0) {
                const turma = turmasAvaliacao.find((t) => t.id === turmaid);
                const membros = new Set((turma?.membros ?? []).map((m) => Number(m.id)));
                base = base.filter((u) => membros.has(u.id));
            }
        } else if (turmaid > 0) {
            const turma = turmasAvaliacao.find((t) => t.id === turmaid);
            base = turma?.membros ?? [];
        } else {
            base = usuariosAvaliacao;
        }
        return base.filter((u) => Number(u.id) !== meuUserid);
    }

    async function buscarUsuariosAvaliados(termo: string): Promise<Opcao[]> {
        if (!config) return [];
        const r = await operationApi<{ usuarios: Opcao[] }>(config.apiUrl, config.sesskey, 'usuarios_buscar', {
            termo,
            limite: 50,
            pagina: 1,
        });
        if (!r.ok) return [];
        return r.usuarios
            .map((u) => ({ id: Number(u.id), nome: u.nome }))
            .filter((u) => u.id !== meuUserid);
    }

    /** Itens oferecidos: os ativos e o já escolhido na pergunta (mesmo arquivado). */
    function opcoesRelacao(p: { relacao?: RelacaoPerguntaForm | null }): ItemRelacao[] {
        if (!p.relacao) return [];
        const escolhido = p.relacao.id;
        return catalogo[p.relacao.tipo].filter((i) => !i.arquivado || i.id === escolhido);
    }

    /**
     * Resumo dos relacionamentos da pergunta, como o painel os trata: o item e os
     * usuários juntos ("COMN — Comunicação · Fulano, Beltrano"), ou "nenhum".
     */
    function relacionamentosDaPergunta(p: PerguntaModalidadeForm): string {
        const partes: string[] = [];
        if (p.relacao && p.relacao.id) partes.push(rotuloRelacao(p.relacao));
        if ((p.avaliadoids?.length ?? 0) > 0) partes.push(`Usuários: ${nomesDe(p.avaliadoids ?? [])}`);
        for (const coluna of COLUNAS_CURRICULARES) {
            const ids = p.curriculares?.[coluna] ?? [];
            if (ids.length > 0) partes.push(`${ROTULOS_CURRICULAR[coluna]}: ${nomesCurriculares(coluna, ids)}`);
        }
        return partes.length > 0 ? partes.join(' · ') : 'nenhum';
    }

    const COLUNAS_CURRICULARES = Object.keys(ROTULOS_CURRICULAR) as ColunaCurricular[];

    function nomesCurriculares(coluna: ColunaCurricular, ids: number[]): string {
        const nomes = new Map(catalogoCurricular[coluna].map((o) => [Number(o.id), o.nome]));
        return ids.map((id) => nomes.get(id) ?? `#${id}`).join(', ');
    }

    /**
     * Opções curriculares de um nível: as escolhidas nos metadados da modalidade;
     * sem escolha naquele nível, o cadastro inteiro.
     */
    function opcoesCurriculares(coluna: ColunaCurricular): Opcao[] {
        const escolhidos = metadados?.[coluna] ?? [];
        const todos = catalogoCurricular[coluna];
        return escolhidos.length > 0 ? todos.filter((o) => escolhidos.includes(Number(o.id))) : todos;
    }

    /** Rótulo de uma relação ("Característica social: COMN — Comunicação"). */
    function rotuloRelacao(relacao: RelacaoPerguntaForm | null | undefined): string {
        if (!relacao || !relacao.id) return 'Sem relação';
        const item = catalogo[relacao.tipo].find((i) => i.id === relacao.id);
        return `${ROTULOS_RELACAO[relacao.tipo]}: ${item?.rotulo ?? `#${relacao.id}`}`;
    }

    // ------------------------------------------------ seleção e aplicação em lote

    /**
     * Perguntas selecionadas para receber, de uma vez, o "Relacionar com" e os
     * "Avaliados". A seleção vale **entre páginas** (são as próprias perguntas, por
     * referência) e o que sai do questionário sai da seleção.
     */
    let selecionadas = $state.raw<PerguntaModalidadeForm[]>([]);
    const selecao = $derived(selecionadas.filter((p) => perguntas.includes(p)));
    const paginasDaSelecao = $derived(new Set(selecao.map((p) => p.pagina)).size);

    function alternarSelecao(p: PerguntaModalidadeForm, marcado: boolean): void {
        selecionadas = marcado ? [...selecao.filter((item) => item !== p), p] : selecao.filter((item) => item !== p);
    }

    /** "Selecionar todas da página": as perguntas da página aberta (o rótulo não conta). */
    function selecionarPagina(): void {
        const daPagina = perguntasDaPagina.filter((p) => !ehRotulo(p));
        selecionadas = [...selecao.filter((p) => !daPagina.includes(p)), ...daPagina];
    }

    /**
     * Painel do lote: um campo só, **Relacionar com**, em que os usuários são mais uma
     * opção ao lado da característica social, da função cognitiva e da legenda. Cada
     * aplicação grava **um** relacionamento nas selecionadas (o item, ou os usuários
     * — substituindo ou acrescentando); para ter os dois, aplica-se um e depois o
     * outro. As escolhas **ficam** no painel para outras perguntas.
     */
    type OpcaoRelacionarLote = '' | RelacaoPerguntaForm['tipo'] | 'usuarios' | ColunaCurricular
        | 'sem-item' | 'sem-usuarios' | 'sem-curriculares';
    let loteTipo = $state<OpcaoRelacionarLote>('');
    let loteItemId = $state(0);
    /** Lista (usuários ou metadados curriculares): acrescentar ou substituir os da pergunta. */
    let loteModoUsuarios = $state<'substituir' | 'acrescentar'>('acrescentar');
    let loteCurricularIds = $state<number[]>([]);
    const loteColunaCurricular = $derived<ColunaCurricular | null>(
        (COLUNAS_CURRICULARES as string[]).includes(loteTipo) ? (loteTipo as ColunaCurricular) : null,
    );
    let loteAvaliados = $state<{ filtroTurmaid: number; filtroSubturmaid: number; avaliadoids: number[] }>({
        filtroTurmaid: 0, filtroSubturmaid: 0, avaliadoids: [],
    });
    let avisoLote = $state('');

    /** Item (característica, função ou legenda) escolhido no painel, quando é o caso. */
    const loteItem = $derived<RelacaoPerguntaForm | null>(
        loteTipo === 'caracteristica' || loteTipo === 'funcao' || loteTipo === 'legenda'
            ? { tipo: loteTipo, id: loteItemId }
            : null,
    );

    const loteIncompleto = $derived(
        loteTipo === ''
        || (loteItem !== null && !loteItem.id)
        || (loteTipo === 'usuarios' && loteAvaliados.avaliadoids.length === 0)
        || (loteColunaCurricular !== null && loteCurricularIds.length === 0),
    );

    /**
     * Aplica o relacionamento do painel às perguntas selecionadas. Vale para todas as
     * perguntas com resposta; o rótulo (texto de apoio) fica como está.
     */
    function aplicarLote(): void {
        let aplicadas = 0;
        let puladas = 0;
        for (const p of selecao) {
            if (!aceitaRelacao(p.tipo)) {
                puladas += 1;
                continue;
            }
            if (loteItem) {
                p.relacao = { tipo: loteItem.tipo, id: loteItem.id };
            } else if (loteTipo === 'sem-item') {
                p.relacao = null;
            } else if (loteTipo === 'usuarios') {
                const novos = loteAvaliados.avaliadoids.filter((id) => id !== meuUserid);
                p.avaliadoids = loteModoUsuarios === 'substituir'
                    ? [...novos]
                    : [...new Set([...(p.avaliadoids ?? []), ...novos])];
            } else if (loteTipo === 'sem-usuarios') {
                p.avaliadoids = [];
            } else if (loteColunaCurricular) {
                const atuais = p.curriculares?.[loteColunaCurricular] ?? [];
                const lista = loteModoUsuarios === 'substituir'
                    ? [...loteCurricularIds]
                    : [...new Set([...atuais, ...loteCurricularIds])];
                p.curriculares = { ...(p.curriculares ?? {}), [loteColunaCurricular]: lista };
            } else if (loteTipo === 'sem-curriculares') {
                p.curriculares = {};
            }
            aplicadas += 1;
        }
        perguntas = [...perguntas];
        avisoLote = `Aplicado a ${aplicadas} pergunta(s).`
            + (puladas > 0 ? ` ${puladas} pulada(s): o texto de apoio não recebe relacionamento.` : '');
    }

    /**
     * Relacionamentos já usados nas perguntas da modalidade, um a um (cada item e
     * cada grupo de usuários): clicar carrega o relacionamento no painel.
     */
    type EscolhaUsada =
        | { chave: string; tipo: 'item'; relacao: RelacaoPerguntaForm; total: number }
        | { chave: string; tipo: 'usuarios'; avaliadoids: number[]; total: number }
        | { chave: string; tipo: 'curricular'; coluna: ColunaCurricular; ids: number[]; total: number };
    const escolhasUsadas = $derived.by<EscolhaUsada[]>(() => {
        const mapa = new Map<string, EscolhaUsada>();
        const contar = (chave: string, nova: EscolhaUsada): void => {
            const atual = mapa.get(chave);
            if (atual) {
                atual.total += 1;
            } else {
                mapa.set(chave, nova);
            }
        };
        for (const p of perguntas) {
            if (!aceitaRelacao(p.tipo)) continue;
            if (p.relacao && p.relacao.id) {
                const chave = `item:${p.relacao.tipo}:${p.relacao.id}`;
                contar(chave, { chave, tipo: 'item', relacao: { ...p.relacao }, total: 1 });
            }
            const avaliadoids = [...(p.avaliadoids ?? [])].sort((a, b) => a - b);
            if (avaliadoids.length > 0) {
                const chave = `usuarios:${avaliadoids.join(',')}`;
                contar(chave, { chave, tipo: 'usuarios', avaliadoids, total: 1 });
            }
            for (const coluna of COLUNAS_CURRICULARES) {
                const ids = [...(p.curriculares?.[coluna] ?? [])].sort((a, b) => a - b);
                if (ids.length > 0) {
                    const chave = `${coluna}:${ids.join(',')}`;
                    contar(chave, { chave, tipo: 'curricular', coluna, ids, total: 1 });
                }
            }
        }
        return [...mapa.values()];
    });

    function usarEscolha(escolha: EscolhaUsada): void {
        if (escolha.tipo === 'item') {
            loteTipo = escolha.relacao.tipo;
            loteItemId = escolha.relacao.id;
        } else if (escolha.tipo === 'usuarios') {
            loteTipo = 'usuarios';
            loteModoUsuarios = 'substituir';
            loteAvaliados = { filtroTurmaid: 0, filtroSubturmaid: 0, avaliadoids: [...escolha.avaliadoids] };
        } else {
            loteTipo = escolha.coluna;
            loteModoUsuarios = 'substituir';
            loteCurricularIds = [...escolha.ids];
        }
        avisoLote = 'Relacionamento carregado no painel: selecione as perguntas e aplique.';
    }

    function nomesDe(ids: number[]): string {
        return ids.map((id) => nomesUsuarios[id] ?? `Usuário #${id}`).join(', ');
    }

    /** Página aberta no modal; 0 quando ainda não há página. */
    let paginaAtual = $state(0);
    let aberto = $state(false);
    let dialogo: HTMLDialogElement | undefined = $state();
    let gatilho: HTMLElement | null = null;
    let paginaRemover = $state(0);
    let tipoNova = $state<TipoPergunta>('curta');
    let erroLocal = $state('');

    const perguntasDaPagina = $derived(perguntas.filter((p) => p.pagina === paginaAtual));

    // O formulário dono zera as perguntas (Limpar, gravação): a página aberta acompanha.
    $effect(() => {
        if (totalPaginas === 0) {
            paginaAtual = 0;
        } else if (paginaAtual === 0 || paginaAtual > totalPaginas) {
            paginaAtual = Math.min(Math.max(1, paginaAtual), totalPaginas);
        }
    });

    // O <dialog> nativo é a camada modal: showModal/close seguem o estado.
    $effect(() => {
        if (!dialogo) return;
        if (aberto && !dialogo.open) {
            dialogo.showModal();
        } else if (!aberto && dialogo.open) {
            dialogo.close();
        }
    });

    function abrir(evento: MouseEvent): void {
        gatilho = evento.currentTarget as HTMLElement;
        erroLocal = '';
        aberto = true;
    }

    /** Fecha o modal e devolve o foco ao botão que o abriu (§17). */
    function fechar(): void {
        aberto = false;
        if (dialogo?.open) {
            dialogo.close();
        }
        if (gatilho?.isConnected) {
            gatilho.focus();
        }
    }

    /** Cria a página seguinte: é pré-requisito para inserir perguntas. */
    function novaPagina(): void {
        totalPaginas += 1;
        paginaAtual = totalPaginas;
        erroLocal = '';
    }

    function irParaPagina(pagina: number): void {
        if (totalPaginas === 0) return;
        paginaAtual = Math.min(Math.max(1, pagina), totalPaginas);
    }

    /** Remove a página aberta; com perguntas nela, confirma antes (perde os itens). */
    function pedirRemoverPagina(): void {
        if (totalPaginas === 0) return;
        if (perguntas.some((p) => p.pagina === paginaAtual)) {
            paginaRemover = paginaAtual;
            return;
        }
        removerPagina(paginaAtual);
    }

    function removerPagina(pagina: number): void {
        // As páginas são a ordem do questionário: as seguintes sobem uma posição.
        // Ajuste no lugar: a referência da pergunta é a chave da seleção em lote.
        perguntas = perguntas.filter((p) => p.pagina !== pagina);
        for (const p of perguntas) {
            if (p.pagina > pagina) p.pagina -= 1;
        }
        totalPaginas = Math.max(0, totalPaginas - 1);
        paginaAtual = totalPaginas === 0 ? 0 : Math.min(pagina, totalPaginas);
        paginaRemover = 0;
    }

    function adicionarPergunta(): void {
        if (totalPaginas === 0) {
            erroLocal = 'Crie uma página antes de adicionar perguntas.';
            return;
        }
        erroLocal = '';
        const alternativas = tipoNova === 'alternativas5' ? ['', '', '', '', ''] : [];
        perguntas = [...perguntas, { tipo: tipoNova, enunciado: '', alternativas, pagina: paginaAtual, avaliadoids: [] }];
    }

    /** Vários enunciados de uma vez: uma pergunta do tipo escolhido por linha. */
    let enunciadosLote = $state('');
    const linhasLote = $derived(enunciadosLote.split('\n').map((linha) => linha.trim()).filter((linha) => linha !== ''));

    function adicionarVarias(): void {
        if (totalPaginas === 0) {
            erroLocal = 'Crie uma página antes de adicionar perguntas.';
            return;
        }
        if (linhasLote.length === 0) {
            erroLocal = 'Escreva ao menos um enunciado (um por linha).';
            return;
        }
        erroLocal = '';
        const novas: PerguntaModalidadeForm[] = linhasLote.map((enunciado) => ({
            tipo: tipoNova,
            enunciado,
            alternativas: tipoNova === 'alternativas5' ? ['', '', '', '', ''] : [],
            pagina: paginaAtual,
            avaliadoids: [],
        }));
        perguntas = [...perguntas, ...novas];
        avisoLote = `${novas.length} pergunta(s) de ${ROTULOS_PERGUNTA[tipoNova]} adicionada(s) à página ${paginaAtual}.`;
        enunciadosLote = '';
    }

    function removerPergunta(alvo: PerguntaModalidadeForm): void {
        perguntas = perguntas.filter((p) => p !== alvo);
    }

    /** Numeração como o respondente vê: o rótulo é texto de apoio e não conta. */
    function numeroPergunta(alvo: PerguntaModalidadeForm): number {
        return contarPerguntas(perguntas.slice(0, perguntas.indexOf(alvo) + 1));
    }
</script>

<section class="gs-perguntas-resumo" aria-label="Perguntas da modalidade">
    {#if totalPaginas > 0}
        <p class="sys-muted">
            {totalPaginas} {totalPaginas === 1 ? 'página' : 'páginas'} ·
            {contarPerguntas(perguntas)} {contarPerguntas(perguntas) === 1 ? 'pergunta' : 'perguntas'}
        </p>
    {/if}
    <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" onclick={abrir}>
        {totalPaginas === 0 ? 'Criar páginas e perguntas' : 'Gerenciar perguntas'}
    </button>
</section>

<dialog class="sys-caixa-dialogo gs-modal-perguntas" aria-labelledby={`${idBase}-perguntas-titulo`}
    bind:this={dialogo}
    oncancel={(evento) => {
        evento.preventDefault();
        fechar();
    }}>
    <div class="sys-painel-cabecalho">
        <div class="sys-faixa-escura">
            <h2 id={`${idBase}-perguntas-titulo`}>Perguntas da modalidade</h2>
        </div>
        <button type="button" class="sys-botao sys-botao-fantasma sys-botao-sm" onclick={fechar}>Fechar</button>
    </div>
    <div class="sys-cartao-corpo sys-dialogo-corpo">
        {#if erroLocal || erro}
            <Alerta tom="erro" papel="alert">{erroLocal || erro}</Alerta>
        {/if}

        {#if totalPaginas === 0}
            <div class="sys-dialogo-rodape">
                <button type="button" class="sys-botao sys-botao-primario" onclick={novaPagina}>Nova página</button>
            </div>
        {:else}
            <div class="gs-paginas-nav">
                <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" disabled={paginaAtual <= 1}
                    onclick={() => irParaPagina(paginaAtual - 1)}>Voltar</button>
                <span class="sys-muted" role="status">Página {paginaAtual} de {totalPaginas}</span>
                <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" disabled={paginaAtual >= totalPaginas}
                    onclick={() => irParaPagina(paginaAtual + 1)}>Próximo</button>
                <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" onclick={novaPagina}>Nova página</button>
                <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm sys-botao-perigo"
                    onclick={pedirRemoverPagina}>Remover página</button>
            </div>

            {#if config}
                <!-- Aplicar às selecionadas: o "Relacionar com" (item ou usuários) de uma vez.
                     As escolhas ficam no painel e podem ir para outras perguntas depois. -->
                <section class="gs-lote" aria-labelledby={`${idBase}-lote-titulo`}>
                    <div class="gs-lote-topo">
                        <h3 id={`${idBase}-lote-titulo`}>Aplicar às selecionadas</h3>
                        <span class="sys-muted" role="status">
                            {selecao.length} pergunta(s) selecionada(s){selecao.length > 0 ? ` em ${paginasDaSelecao} página(s)` : ''}
                        </span>
                        <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs" onclick={selecionarPagina}
                            disabled={perguntasDaPagina.every((pergunta) => ehRotulo(pergunta))}>Selecionar todas da página</button>
                        <button type="button" class="sys-botao sys-botao-fantasma sys-botao-xs" onclick={() => (selecionadas = [])}
                            disabled={selecao.length === 0}>Limpar seleção</button>
                    </div>

                    <fieldset class="gs-lote-bloco">
                        <legend>Relacionar com</legend>
                        <div class="gs-lote-campos">
                            <div class="gs-lote-coluna">
                                <label class="sys-label" for={`${idBase}-lote-rel`}>Tipo de relacionamento</label>
                                <select id={`${idBase}-lote-rel`} class="sys-selecao"
                                    value={loteTipo}
                                    onchange={(e) => {
                                        loteTipo = (e.currentTarget as HTMLSelectElement).value as OpcaoRelacionarLote;
                                        loteItemId = 0;
                                        loteCurricularIds = [];
                                    }}>
                                    <option value="" disabled>Escolha…</option>
                                    {#each Object.entries(ROTULOS_RELACAO) as [valor, rotulo] (valor)}
                                        <option value={valor}>{rotulo}</option>
                                    {/each}
                                    <option value="usuarios">Usuários</option>
                                    <optgroup label="Metadados curriculares">
                                        {#each COLUNAS_CURRICULARES as coluna (coluna)}
                                            <option value={coluna}>{ROTULOS_CURRICULAR[coluna]}</option>
                                        {/each}
                                    </optgroup>
                                    <optgroup label="Retirar">
                                        <option value="sem-item">Retirar a característica, função ou legenda</option>
                                        <option value="sem-usuarios">Retirar os usuários</option>
                                        <option value="sem-curriculares">Retirar os metadados curriculares</option>
                                    </optgroup>
                                </select>
                                <p class="sys-muted">
                                    Vale para todas as perguntas; cada aplicação grava um relacionamento (para ter um item,
                                    usuários e metadados curriculares, aplique um de cada vez). Só as de escala (Likert 5 e 1 a 10) viram nota do
                                    item no Perfil discente.
                                </p>
                            </div>

                            <div class="gs-lote-coluna">
                                {#if loteItem}
                                    <label class="sys-label" for={`${idBase}-lote-item`}>{ROTULOS_RELACAO[loteItem.tipo]}</label>
                                    <select id={`${idBase}-lote-item`} class="sys-selecao"
                                        value={loteItemId || ''}
                                        onchange={(e) => (loteItemId = Number((e.currentTarget as HTMLSelectElement).value))}>
                                        <option value="" disabled>Escolha…</option>
                                        {#each opcoesRelacao({ relacao: loteItem }) as item (item.id)}
                                            <option value={item.id}>{item.rotulo}</option>
                                        {/each}
                                    </select>
                                    {#if opcoesRelacao({ relacao: loteItem }).length === 0}
                                        <p class="sys-muted">Nenhum item cadastrado deste tipo.</p>
                                    {/if}
                                {:else if loteTipo === 'usuarios'}
                                    <div class="gs-lote-filtros">
                                        <label class="sys-label" for={`${idBase}-lote-turma`}>Turma (opcional)
                                            <select id={`${idBase}-lote-turma`} class="sys-selecao"
                                                value={loteAvaliados.filtroTurmaid}
                                                onchange={(e) => trocarFiltroTurma(loteAvaliados, (e.currentTarget as HTMLSelectElement).value)}>
                                                <option value={0}>Todas as turmas</option>
                                                {#each turmasAvaliacao as turma (turma.id)}
                                                    <option value={turma.id}>{turma.title} ({turma.membros.length})</option>
                                                {/each}
                                            </select>
                                        </label>
                                        <label class="sys-label" for={`${idBase}-lote-subturma`}>Subturma (opcional)
                                            <select id={`${idBase}-lote-subturma`} class="sys-selecao"
                                                value={loteAvaliados.filtroSubturmaid}
                                                onchange={(e) => trocarFiltroSubturma(loteAvaliados, (e.currentTarget as HTMLSelectElement).value)}>
                                                <option value={0}>Todas as subturmas</option>
                                                {#each subturmasParaPergunta(loteAvaliados) as subturma (subturma.id)}
                                                    <option value={subturma.id}>{subturma.nome} ({subturma.userids.length})</option>
                                                {/each}
                                            </select>
                                        </label>
                                    </div>
                                    <MultiSelect
                                        rotulo="Usuários"
                                        opcoes={opcoesAvaliados(loteAvaliados)}
                                        aoBuscar={!loteAvaliados.filtroTurmaid && !loteAvaliados.filtroSubturmaid ? buscarUsuariosAvaliados : undefined}
                                        nomes={nomesUsuarios}
                                        bind:selecionados={loteAvaliados.avaliadoids}
                                        textoVazio="Nenhum usuário disponível." />
                                    <div class="gs-lote-modo" role="radiogroup" aria-label="Como relacionar os usuários">
                                        <label><input type="radio" name={`${idBase}-lote-modo`} value="acrescentar"
                                            bind:group={loteModoUsuarios} /> Acrescentar aos da pergunta</label>
                                        <label><input type="radio" name={`${idBase}-lote-modo`} value="substituir"
                                            bind:group={loteModoUsuarios} /> Substituir os da pergunta</label>
                                    </div>
                                {:else if loteColunaCurricular}
                                    <MultiSelect
                                        rotulo={ROTULOS_CURRICULAR[loteColunaCurricular]}
                                        opcoes={opcoesCurriculares(loteColunaCurricular)}
                                        bind:selecionados={loteCurricularIds}
                                        textoVazio="Nenhum item disponível." />
                                    <p class="sys-muted">
                                        {(metadados?.[loteColunaCurricular] ?? []).length > 0
                                            ? 'Opções: os metadados curriculares escolhidos na modalidade.'
                                            : 'A modalidade não escolheu este metadado: as opções são o cadastro inteiro.'}
                                    </p>
                                    <div class="gs-lote-modo" role="radiogroup" aria-label="Como relacionar os metadados curriculares">
                                        <label><input type="radio" name={`${idBase}-lote-modo-cur`} value="acrescentar"
                                            bind:group={loteModoUsuarios} /> Acrescentar aos da pergunta</label>
                                        <label><input type="radio" name={`${idBase}-lote-modo-cur`} value="substituir"
                                            bind:group={loteModoUsuarios} /> Substituir os da pergunta</label>
                                    </div>
                                {:else if loteTipo === 'sem-curriculares'}
                                    <p class="sys-muted">As selecionadas perdem os metadados curriculares; os demais relacionamentos ficam.</p>
                                {:else if loteTipo === 'sem-item'}
                                    <p class="sys-muted">As selecionadas perdem a característica, a função ou a legenda; os usuários ficam.</p>
                                {:else if loteTipo === 'sem-usuarios'}
                                    <p class="sys-muted">As selecionadas perdem os usuários; a característica, a função ou a legenda fica.</p>
                                {:else}
                                    <p class="sys-muted">Escolha o tipo de relacionamento ao lado.</p>
                                {/if}
                            </div>
                        </div>
                    </fieldset>

                    <div class="gs-lote-acoes">
                        <button type="button" class="sys-botao sys-botao-primario sys-botao-sm"
                            disabled={selecao.length === 0 || loteIncompleto} onclick={aplicarLote}>
                            Aplicar às {selecao.length} selecionada(s)
                        </button>
                        {#if avisoLote}
                            <span class="sys-muted" role="status">{avisoLote}</span>
                        {/if}
                    </div>

                    {#if escolhasUsadas.length > 0}
                        <div class="gs-lote-usadas">
                            <p class="sys-label">Relacionamentos já usados nesta modalidade</p>
                            <ul>
                                {#each escolhasUsadas as escolha (escolha.chave)}
                                    <li>
                                        <button type="button" class="gs-lote-escolha" onclick={() => usarEscolha(escolha)}>
                                            <span>
                                                {escolha.tipo === 'item'
                                                    ? rotuloRelacao(escolha.relacao)
                                                    : escolha.tipo === 'usuarios'
                                                        ? `Usuários: ${nomesDe(escolha.avaliadoids)}`
                                                        : `${ROTULOS_CURRICULAR[escolha.coluna]}: ${nomesCurriculares(escolha.coluna, escolha.ids)}`}
                                            </span>
                                            <span class="gs-lote-total">{escolha.total} pergunta(s)</span>
                                            <span class="sr-only"> — carregar no painel</span>
                                        </button>
                                    </li>
                                {/each}
                            </ul>
                        </div>
                    {/if}
                </section>
            {/if}

            <div class="gs-perguntas">
                {#if perguntasDaPagina.length === 0}
                    <p class="sys-vazio">Nenhuma pergunta nesta página.</p>
                {/if}
                {#each perguntasDaPagina as p, i (p)}
                    <fieldset class="gs-pergunta" class:gs-pergunta-selecionada={selecao.includes(p)}>
                        <legend>
                            {#if config && !ehRotulo(p)}
                                <label class="gs-pergunta-selecao">
                                    <input type="checkbox" checked={selecao.includes(p)}
                                        onchange={(e) => alternarSelecao(p, e.currentTarget.checked)} />
                                    <span class="sr-only">Selecionar a </span>
                                    Pergunta {numeroPergunta(p)} · {ROTULOS_PERGUNTA[p.tipo]}
                                </label>
                            {:else}
                                {ehRotulo(p)
                                    ? 'Texto de apoio'
                                    : `Pergunta ${numeroPergunta(p)} · ${ROTULOS_PERGUNTA[p.tipo]}`}
                            {/if}
                        </legend>
                        <label class="sys-label" for={`${idBase}-p-${paginaAtual}-${i}`}>Enunciado</label>
                        {#if p.tipo === 'rotulo'}
                            <textarea id={`${idBase}-p-${paginaAtual}-${i}`} class="sys-area-texto" rows="3" required
                                bind:value={p.enunciado}></textarea>
                        {:else}
                            <input id={`${idBase}-p-${paginaAtual}-${i}`} class="sys-campo" type="text" required
                                bind:value={p.enunciado} />
                        {/if}
                        {#if p.tipo === 'alternativas5'}
                            {#each p.alternativas as _, j}
                                <label class="sys-label" for={`${idBase}-p-${paginaAtual}-${i}-${j}`}>Alternativa {j + 1}</label>
                                <input id={`${idBase}-p-${paginaAtual}-${i}-${j}`} class="sys-campo" type="text" required
                                    bind:value={p.alternativas[j]} />
                            {/each}
                        {:else if p.tipo === 'escala10'}
                            <p class="sys-muted">Alternativas: 1, 2, 3, 4, 5, 6, 7, 8, 9, 10 (escolha única).</p>
                        {:else if p.tipo === 'likert5'}
                            <p class="sys-muted">
                                Alternativas (escolha única, com os pesos do relatório): Concordo totalmente (peso 5) ·
                                Concordo parcialmente (peso 4) · Nem concordo nem discordo (peso 3) ·
                                Discordo parcialmente (peso 2) · Discordo totalmente (peso 1).
                            </p>
                        {/if}
                        {#if config && aceitaRelacao(p.tipo)}
                            <!-- Só leitura: os relacionamentos (item e usuários) são escolhidos no
                                 painel "Aplicar às selecionadas" (selecione a pergunta e aplique). -->
                            <p class="gs-pergunta-metadados">
                                <strong>Relacionar com:</strong>
                                {relacionamentosDaPergunta(p)}
                            </p>
                        {/if}
                        <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-sm"
                            onclick={() => removerPergunta(p)}>Remover pergunta</button>
                    </fieldset>
                {/each}
            </div>

            <!-- Inclusão: uma pergunta do tipo escolhido, ou várias (um enunciado por linha). -->
            <div class="gs-adicionar">
                <select class="sys-selecao" aria-label="Tipo da nova pergunta" bind:value={tipoNova}>
                    {#each Object.entries(ROTULOS_PERGUNTA) as [valor, rotulo] (valor)}
                        <option value={valor}>{rotulo}</option>
                    {/each}
                </select>
                <button type="button" class="sys-botao sys-botao-contorno" onclick={adicionarPergunta}>Adicionar pergunta</button>
            </div>
            <!-- Várias perguntas de uma vez: um enunciado por linha, do tipo escolhido acima. -->
            <div class="gs-varias">
                <label class="sys-label" for={`${idBase}-varias`}>Vários enunciados (um por linha)</label>
                <textarea id={`${idBase}-varias`} class="sys-area-texto" rows="4" bind:value={enunciadosLote}
                    placeholder="Colabora com o grupo&#10;Comunica as ideias com clareza&#10;Toma a iniciativa nas tarefas"></textarea>
                <div class="gs-varias-acoes">
                    <button type="button" class="sys-botao sys-botao-contorno" disabled={linhasLote.length === 0}
                        onclick={adicionarVarias}>
                        Adicionar {linhasLote.length || ''} pergunta(s) de {ROTULOS_PERGUNTA[tipoNova]}
                    </button>
                </div>
            </div>
        {/if}
    </div>
</dialog>

<DialogoConfirmacao
    aberto={paginaRemover > 0}
    titulo="Remover página"
    mensagem={`Remover a página ${paginaRemover} da modalidade? As perguntas dessa página também serão removidas.`}
    textoConfirmar="Remover"
    aoConfirmar={() => removerPagina(paginaRemover)}
    aoCancelar={() => (paginaRemover = 0)}
/>

<style>
    .gs-perguntas-resumo {
        display: grid;
        gap: 0.35rem;
        justify-items: start;
    }
    /* Perguntas da modalidade: 1120px de largura (a dos modais grandes do plugin)
       e altura fixa de 92% da tela; o conteúdo maior rola por dentro. */
    .gs-modal-perguntas {
        width: min(1120px, calc(100vw - 2rem));
        height: min(92vh, calc(100vh - 2rem));
        max-height: calc(100vh - 3rem);
        overflow-y: auto;
    }
    .gs-paginas-nav {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.5rem;
        margin: 0.75rem 0;
    }
    .gs-perguntas {
        display: grid;
        gap: 0.6rem;
    }
    .gs-pergunta-metadados {
        display: flex;
        flex-wrap: wrap;
        gap: 0.25rem 1.25rem;
        margin: 0;
        font-size: 0.85rem;
        padding: 0.5rem 0.6rem;
        border-left: 3px solid var(--sys-acento);
        background: var(--sys-fundo-subtil);
    }
    .gs-pergunta {
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        padding: 0.75rem;
        display: grid;
        gap: 0.5rem;
    }
    .gs-pergunta legend {
        font-weight: 650;
        padding: 0 0.35rem;
    }
    .gs-pergunta.gs-pergunta-selecionada {
        border-color: var(--sys-brand);
        box-shadow: inset 3px 0 0 var(--sys-brand);
    }
    .gs-pergunta-selecao {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        margin: 0;
        cursor: pointer;
    }
    .gs-lote {
        display: grid;
        gap: 0.6rem;
        padding: 0.75rem 0.9rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-fundo-subtil);
    }
    .gs-lote-topo {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.5rem 0.75rem;
    }
    .gs-lote-topo h3 {
        margin: 0;
        font-size: 0.95rem;
        font-weight: 700;
        color: var(--sys-texto);
    }
    .gs-lote-campos {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 0.75rem;
    }
    .gs-lote-bloco {
        display: grid;
        align-content: start;
        gap: 0.35rem;
        min-width: 0;
        margin: 0;
        padding: 0.6rem 0.7rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-superficie);
    }
    .gs-lote-bloco legend {
        padding: 0 0.3rem;
        font-weight: 650;
    }
    .gs-lote-bloco .sys-muted {
        margin: 0;
        font-size: 0.8rem;
    }
    .gs-lote-coluna {
        display: grid;
        align-content: start;
        gap: 0.35rem;
        min-width: 0;
    }
    .gs-lote-coluna .sys-muted {
        margin: 0;
        font-size: 0.8rem;
    }
    .gs-lote-filtros {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 0.5rem;
    }
    .gs-lote-filtros .sys-label {
        display: grid;
        gap: 0.25rem;
    }
    .gs-lote-modo {
        display: flex;
        flex-wrap: wrap;
        gap: 0.4rem 1rem;
        font-size: 0.85rem;
    }
    .gs-lote-modo label {
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
    }
    .gs-lote-acoes {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.6rem;
    }
    .gs-lote-usadas ul {
        display: flex;
        flex-wrap: wrap;
        gap: 0.4rem;
        list-style: none;
        margin: 0.3rem 0 0;
        padding: 0;
    }
    .gs-lote-escolha {
        display: inline-flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.35rem;
        padding: 0.3rem 0.6rem;
        border: 1px solid var(--color-base-300);
        border-radius: 999px;
        background: var(--sys-superficie);
        font: inherit;
        font-size: 0.8rem;
        color: var(--sys-texto);
        text-align: left;
        cursor: pointer;
    }
    .gs-lote-escolha:hover {
        border-color: var(--sys-brand);
    }
    .gs-lote-escolha:focus-visible,
    .gs-pergunta-selecao input:focus-visible {
        outline: 2px solid var(--sys-acento);
        outline-offset: 2px;
    }
    .gs-lote-total {
        padding: 0 0.4rem;
        border-radius: 999px;
        background: var(--color-primary-50);
        color: var(--sys-brand);
        font-weight: 650;
    }
    .gs-adicionar {
        display: flex;
        flex-wrap: wrap;
        justify-content: flex-end;
        gap: 0.6rem;
        margin-top: 0.5rem;
    }
    .gs-varias {
        display: grid;
        gap: 0.35rem;
        margin-top: 0.5rem;
    }
    .gs-varias-acoes {
        display: flex;
        justify-content: flex-end;
    }
    @media (max-width: 760px) {
        .gs-lote-campos,
        .gs-lote-filtros {
            grid-template-columns: minmax(0, 1fr);
        }
    }
</style>
