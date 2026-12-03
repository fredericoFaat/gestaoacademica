<script lang="ts">
    import { Table, TableBodyRow } from 'flowbite-svelte';
    import {
        BookOpenOutline,
        CalendarMonthOutline,
        CalendarWeekOutline,
        ChartMixedOutline,
        CheckCircleOutline,
        ChevronLeftOutline,
        ChevronRightOutline,
        ClipboardCheckOutline,
        ClipboardListOutline,
        CloseOutline,
        EditOutline,
        ExclamationCircleOutline,
        GraduationCapOutline,
        HomeOutline,
        LayersOutline,
        QuestionCircleOutline,
        UserGraduateOutline,
        UserOutline,
        UsersGroupOutline,
    } from 'flowbite-svelte-icons';
    import type { EChartsOption } from 'echarts';
    import { onMount, tick } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import { aprisionarFoco } from '../lib/foco';
    import { dataCurta, dataDoCalendario, dataHora, isoNoFusoSite, SEM_DATA } from '../lib/datas';
    import { paginaEfetiva, paginar, POR_PAGINA, totalPaginas } from '../lib/paginar';
    import Alerta from '../lib/ui/Alerta.svelte';
    import Selo from '../lib/ui/Selo.svelte';
    import Paginacao from '../lib/Paginacao.svelte';
    import EChart from '../lib/graficos/EChart.svelte';
    import { tema } from '../lib/graficos/tema';
    import PainelFrequenciaDiscente from './paineis/PainelFrequenciaDiscente.svelte';
    import type { FrequenciaUnidade, RegraFrequencia } from './paineis/PainelFrequenciaDiscente.svelte';
    import RelatorioDiscenteListas from './paineis/RelatorioDiscenteListas.svelte';
    import type { LinhaPresencaDiscente, ResumoPresencaDiscente } from './paineis/RelatorioDiscenteListas.svelte';
    import type { RelatorioQuestionarios } from './questionarios/tipos';

    /**
     * Relatório discente (§1): visão consolidada por discente, curso acadêmico e
     * unidade didática no padrão de UI Moderno adotado nos itens de Gestão
     * (`gs-md-*` de `styles/theme.css`: cabeçalho azul-marinho, coluna lateral
     * cinza com filtros e dados do discente, abas quadradas e painéis planos),
     * organizada em Visão Geral e seções dedicadas (Frequência, Presença por
     * discente, Programação, Plano de Aprendizagem, Ementas e Conteúdos, Diários
     * de Aprendizagem, Diários de Rotina, Questionários e Avaliações e Notas).
     */
    let {
        config,
        podeGerir = false,
        naPagina = false,
        embutido = false,
        aoFechar = () => {},
    }: {
        config: ConfigApp;
        podeGerir?: boolean;
        mostrarDiagnostico?: boolean;
        naPagina?: boolean;
        /** Embutido no Relatório geral: omite a casca `.gs-md` e o cabeçalho azul-marinho externos. */
        embutido?: boolean;
        aoFechar?: () => void;
    } = $props();

    type Situacao = 'concluido' | 'nao_concluido' | 'em_andamento';
    type SecaoRelatorio =
        | 'geral'
        | 'frequencia'
        | 'presenca_discente'
        | 'programacao'
        | 'plano'
        | 'ementas'
        | 'diarios'
        | 'rotinas'
        | 'questionarios'
        | 'avaliacoes';

    const SECOES: { chave: SecaoRelatorio; rotulo: string }[] = [
        { chave: 'geral', rotulo: 'Visão Geral' },
        { chave: 'frequencia', rotulo: 'Frequência' },
        { chave: 'presenca_discente', rotulo: 'Presença por discente' },
        { chave: 'programacao', rotulo: 'Programação' },
        { chave: 'plano', rotulo: 'Plano de Aprendizagem' },
        { chave: 'ementas', rotulo: 'Ementas e Conteúdos' },
        { chave: 'diarios', rotulo: 'Diários de Aprendizagem' },
        { chave: 'rotinas', rotulo: 'Diários de Rotina' },
        { chave: 'questionarios', rotulo: 'Questionários' },
        { chave: 'avaliacoes', rotulo: 'Avaliações e Notas' },
    ];

    interface Usuario {
        id: number;
        nome: string;
        username: string;
    }

    interface Conteudo {
        id: number;
        nome: string;
        codigo: string;
        descricao?: string;
        teoria?: boolean;
        pratica?: boolean;
        situacao: Situacao;
    }

    interface Ementa {
        id: number;
        nome: string;
        codigo: string;
        descricao?: string;
        situacao: Situacao;
        conteudos: Conteudo[];
    }

    interface Unidade {
        id: number;
        nome: string;
        codigo: string;
        cargahoraria: number;
        descricao?: string;
        tipo?: string;
        tiponome?: string;
        modulo?: string;
        periodo?: string;
        campo?: string;
        prerequisitos?: number[];
        courseids?: number[];
        situacao: Situacao;
        nota: number | null;
        conteudos: Conteudo[];
        ementas: Ementa[];
    }

    interface AvaliacaoCurricular {
        id: number;
        nome: string;
        descricao: string;
        sigla: string;
        unidadeids: number[];
        unidades: string[];
        ementaids: number[];
        ementas: string[];
        tipos: string[];
        quizids: number[];
        quizzes?: { id: number; nome: string; courseid: number }[];
    }

    interface VinculoPedagogico {
        id: number;
        nome: string;
        projeto: { id: number; nome: string; sigla: string; descricao: string; frequencia: number } | null;
        curriculo: { id: number; nome: string; descricao: string; datainicio: number; unidades: Unidade[] } | null;
        avaliacoes_curriculares: AvaliacaoCurricular[];
        perfilid: number;
        especialidadeids: number[];
    }

    interface CursoAcademico {
        id: number;
        nome: string;
        codigo: string;
        courseids?: number[];
        vinculos: VinculoPedagogico[];
        unidades: Unidade[];
    }

    interface UnidadeRef {
        id: number;
        nome: string;
        sigla?: string;
    }

    interface ProgramacaoEvento {
        id: number;
        programacaoid: number;
        agendaid: number;
        agenda: string;
        modalidade: string;
        cursoid: number;
        projetoid: number;
        projeto: string;
        data: number;
        datacalendario: string;
        starttime: string;
        endtime: string;
        nome: string;
        unidadeids: number[];
        unidades: UnidadeRef[];
        reprogramadopara: UnidadeRef[];
        unidadesefetivas: number[];
        subturmas: string[];
        docentes: string[];
        temlista: boolean;
        temdiario: boolean;
    }

    interface EventoLista {
        id: number;
        eventoid?: number;
        data: number;
        datacalendario?: string;
        nome: string;
        starttime: string;
        endtime: string;
        unidadeids?: number[];
        unidades?: UnidadeRef[];
    }

    interface ParecerItem {
        usuario: string;
        parecer: string;
        timemodified: number;
    }

    interface EtapaAtual {
        ordem: number;
        tipo: string;
        usuario?: string;
        situacao?: string;
    }

    interface ListaPresenca {
        id: number;
        listaid: number;
        enqueteid: number;
        titulo: string;
        tipo?: string;
        cursoid: number;
        curso: string;
        projetoid?: number;
        projeto: string;
        arquivada: boolean;
        etapaatual?: EtapaAtual | null;
        data: number;
        presenca: string;
        motivo: string;
        motivosigla: string;
        observacoes: string;
        observacao: string;
        retificada: boolean;
        presencaoriginal: string;
        docente: string;
        docenteausente?: boolean;
        encaminhador?: string;
        responsavel?: string;
        unidadereprogramadaid?: number;
        reprogramacao: string;
        acessoirregular: boolean;
        presencadeturma: boolean;
        tempolimite?: number;
        eventos: EventoLista[];
        pareceres?: ParecerItem[];
    }

    interface FrequenciaCurso {
        cursoid: number;
        curso: string;
        unidades: FrequenciaUnidade[];
        projetos: RegraFrequencia[];
        resumo: ResumoPresencaDiscente;
        listas: LinhaPresencaDiscente[];
    }

    interface ItemRotulo {
        id: number;
        titulo?: string;
        title?: string;
        sigla?: string;
    }

    interface PlanoItem {
        id: number;
        cursoid: number;
        unidadeid: number;
        courseid: number;
        curso: string;
        sectionid: number;
        topiconumero: number;
        topico: string;
        eventoid: number;
        evento: string;
        data: number;
        datacalendario: string;
        starttime: string;
        endtime: string;
        agenda: string;
        metodologias: ItemRotulo[];
        ementas: ItemRotulo[];
        conteudos: ItemRotulo[];
        avaliacao: { id: number; titulo: string; sigla: string } | null;
        presenca: string;
        temdiario: boolean;
    }

    interface PlanosPayload {
        itens: PlanoItem[];
        progresso: Record<number, Record<number, { feitos: number; total: number }>>;
        competencias: Record<number, { id: number; titulo: string; sigla: string }[]>;
        /** Contextos ocupacionais de cada conteúdo curricular (a relação gravada). */
        contextos?: Record<number, { id: number; titulo: string; sigla: string }[]>;
    }

    interface Diario {
        id: number;
        diarioid: number;
        titulo: string;
        cursoid: number;
        curso: string;
        cursoprogramacaoid?: number;
        data: number;
        dataevento?: number;
        datacalendario?: string;
        starttime?: string;
        endtime?: string;
        agenda?: string;
        registradopor: string;
        semdesignacao?: boolean;
        docentenome?: string;
        observacao: string;
        unidadeids?: number[];
        unidades?: ItemRotulo[];
        fatos: string[];
        fatosiglas: string[];
        fatosdetalhe?: ItemRotulo[];
        eventos: EventoLista[];
        ementas: string[];
        conteudos: string[];
        metodologias: string[];
        metodologiasdetalhe?: ItemRotulo[];
    }

    interface RegistroRotina {
        id: number;
        data: number;
        datacalendario: string;
        descricao: string;
        legendas: ItemRotulo[];
        turmaid: number;
        turma: string;
        subturmas: string[];
        unidadeids: number[];
        unidades: UnidadeRef[];
    }

    interface DiarioRotina {
        id: number;
        rotinaid: number;
        title: string;
        modalidadenome: string;
        tiponome: string;
        cursoid: number;
        curso: string;
        dias: string[];
        criadopor: string;
        timecreated: number;
        arquivada: boolean;
        arquivadaem: number;
        etapaatual: EtapaAtual | null;
        etapasconcluidas: number;
        etapastotal: number;
        pareceres: ParecerItem[];
        registros: RegistroRotina[];
    }

    interface AvaliacaoNota {
        id: number;
        unidadeid: number;
        unidade: string;
        ementaid: number;
        ementa: string;
        avaliacaoid: number;
        avaliacao: string;
        sigla?: string;
        quizid?: number;
        quiz?: string;
        timemodified?: number;
        nota: number | null;
    }

    interface Relatorio {
        usuario: Usuario;
        cursos: CursoAcademico[];
        avaliacoes: AvaliacaoNota[];
        listas_presenca: ListaPresenca[];
        frequencia?: FrequenciaCurso[];
        diarios: Diario[];
        programacao?: ProgramacaoEvento[];
        planos?: PlanosPayload;
        rotinas?: DiarioRotina[];
        questionarios?: RelatorioQuestionarios;
    }

    const ROTULOS_SITUACAO: Record<Situacao, string> = {
        concluido: 'Concluído',
        em_andamento: 'Em andamento',
        nao_concluido: 'Não concluído',
    };

    const hojeIso = isoNoFusoSite(Math.floor(Date.now() / 1000));

    let painel = $state<HTMLElement>();
    let secao = $state<SecaoRelatorio>('geral');
    let botoesAba = $state<HTMLButtonElement[]>([]);
    let usuarios = $state<Usuario[]>([]);
    let carregandoUsuarios = $state(true);
    let usuarioId = $state(0);
    let relatorio = $state<Relatorio | null>(null);
    let carregando = $state(false);
    let erro = $state('');

    // Filtros principais: curso acadêmico e unidade didática.
    let cursoFiltro = $state(0);
    let unidadeFiltro = $state(0);
    let incluirRotinasGerais = $state(false);

    // Toggle da tabela de programação na Visão Geral e na aba Programação.
    let preferenciaEventos = $state<'auto' | 'proximos' | 'todos'>('auto');

    // Paginação das listas longas (5 itens por página, §6/§16).
    let paginaResumoEventos = $state(1);
    let paginaProgramacao = $state(1);
    let paginaListas = $state(1);
    let paginaDiarios = $state(1);
    let paginaRotinas = $state(1);

    let assinaturaRelatorio = $state('');
    $effect(() => {
        const assinatura = relatorio ? String(relatorio.usuario.id) : '';
        if (assinatura !== assinaturaRelatorio) {
            assinaturaRelatorio = assinatura;
            cursoFiltro = 0;
            unidadeFiltro = 0;
            incluirRotinasGerais = false;
            preferenciaEventos = 'auto';
            resetarPaginas();
        }
    });

    function resetarPaginas(): void {
        paginaResumoEventos = 1;
        paginaProgramacao = 1;
        paginaListas = 1;
        paginaDiarios = 1;
        paginaRotinas = 1;
    }

    // ---- Recorte por curso e unidade didática ----

    let cursosVisiveis = $derived(
        (relatorio?.cursos ?? []).filter((curso) => !cursoFiltro || curso.id === cursoFiltro),
    );

    /** Unidades disponíveis no seletor, conforme o curso escolhido. */
    let unidadesDisponiveis = $derived.by(() => {
        const mapa = new Map<number, Unidade>();
        for (const curso of cursosVisiveis) {
            for (const unidade of curso.unidades) {
                if (!mapa.has(unidade.id)) {
                    mapa.set(unidade.id, unidade);
                }
            }
        }
        return [...mapa.values()];
    });

    let unidadePorId = $derived(new Map(unidadesDisponiveis.map((u) => [u.id, u])));

    /** Unidades efetivamente no recorte (com o curso de origem). */
    let unidadesRecorte = $derived.by(() => {
        const lista: { curso: CursoAcademico; unidade: Unidade }[] = [];
        const vistas = new Set<number>();
        for (const curso of cursosVisiveis) {
            for (const unidade of curso.unidades) {
                if (unidadeFiltro && unidade.id !== unidadeFiltro) {
                    continue;
                }
                if (!cursoFiltro && vistas.has(unidade.id)) {
                    continue;
                }
                vistas.add(unidade.id);
                lista.push({ curso, unidade });
            }
        }
        return lista;
    });

    let unidadesIdsRecorte = $derived(new Set(unidadesRecorte.map((item) => item.unidade.id)));

    let projetosDoFiltro = $derived(new Set(
        cursosVisiveis.flatMap((curso) =>
            curso.vinculos.map((v) => v.projeto?.id ?? 0).filter((id) => id > 0),
        ),
    ));

    let cursosMoodleDoFiltro = $derived(new Set(
        cursosVisiveis.flatMap((curso) => curso.courseids ?? []),
    ));

    let nomeCursoFiltro = $derived(
        (relatorio?.cursos ?? []).find((c) => c.id === cursoFiltro)?.nome ?? '',
    );
    let nomeUnidadeFiltro = $derived(
        unidadesDisponiveis.find((u) => u.id === unidadeFiltro)?.nome ?? '',
    );

    // ---- 1. Programação da unidade didática com os eventos ----

    let programacaoFiltrada = $derived((relatorio?.programacao ?? []).filter((ev) => {
        if (cursoFiltro > 0 && ev.cursoid > 0 && ev.cursoid !== cursoFiltro) {
            return false;
        }
        if (unidadeFiltro > 0) {
            return ev.unidadesefetivas.includes(unidadeFiltro);
        }
        return ev.unidadesefetivas.some((uid) => unidadesIdsRecorte.has(uid));
    }));

    function isoDoEvento(ev: { datacalendario?: string; data: number }): string {
        return ev.datacalendario || (ev.data > 0 ? isoNoFusoSite(ev.data) : '');
    }

    let proximosEventos = $derived(
        programacaoFiltrada.filter((ev) => {
            const iso = isoDoEvento(ev);
            return iso !== '' && iso >= hojeIso;
        }),
    );

    let modoEventosEfetivo = $derived<'proximos' | 'todos'>(
        preferenciaEventos === 'auto'
            ? (proximosEventos.length > 0 ? 'proximos' : 'todos')
            : preferenciaEventos,
    );

    let programacaoResumoLista = $derived(
        modoEventosEfetivo === 'proximos' ? proximosEventos : programacaoFiltrada,
    );
    let totalPagResumoEventos = $derived(totalPaginas(programacaoResumoLista));
    let paginaAtualResumoEventos = $derived(paginaEfetiva(paginaResumoEventos, totalPagResumoEventos));
    let programacaoResumoVisivel = $derived(paginar(programacaoResumoLista, paginaAtualResumoEventos));

    let totalPagProgramacao = $derived(totalPaginas(programacaoFiltrada));
    let paginaAtualProgramacao = $derived(paginaEfetiva(paginaProgramacao, totalPagProgramacao));
    let programacaoVisivel = $derived(paginar(programacaoFiltrada, paginaAtualProgramacao));

    // ---- 2. Frequência da unidade didática e listas de presença ----

    let frequenciasFiltradas = $derived.by(() => {
        const base = (relatorio?.frequencia ?? []).filter((item) => !cursoFiltro || item.cursoid === cursoFiltro);
        if (!unidadeFiltro) {
            return base;
        }
        return base
            .map((item) => {
                const unidades = item.unidades.filter((u) => u.id === unidadeFiltro);
                const listas = item.listas.filter((l) => (l.unidadeids ?? []).includes(unidadeFiltro));
                const presencas = listas.filter((l) => l.presenca === 'P').length;
                const ausencias = listas.filter((l) => l.presenca === 'A').length;
                return {
                    ...item,
                    unidades,
                    listas,
                    resumo: {
                        listas: listas.length,
                        presencas,
                        ausencias,
                        percentual: unidades[0]?.percentual ?? null,
                    },
                };
            })
            .filter((item) => item.unidades.length > 0);
    });

    /** Unidades consolidadas para o card de barras da Visão Geral. */
    let frequenciaUnidadesResumo = $derived.by(() => {
        const mapa = new Map<number, {
            id: number;
            rotulo: string;
            percentual: number | null;
            situacao: FrequenciaUnidade['situacao'];
        }>();
        for (const item of frequenciasFiltradas) {
            for (const u of item.unidades) {
                const codigo = unidadePorId.get(u.id)?.codigo ?? '';
                const rotulo = codigo && codigo !== u.nome ? `${u.nome} (${codigo})` : u.nome;
                if (!mapa.has(u.id)) {
                    mapa.set(u.id, {
                        id: u.id,
                        rotulo,
                        percentual: u.percentual,
                        situacao: u.situacao,
                    });
                }
            }
        }
        return [...mapa.values()];
    });

    /** Ausências por motivo agregadas no recorte atual para o donut da Visão Geral. */
    interface MotivoAusenciaResumo {
        chave: string;
        sigla: string;
        nome: string;
        rotulo: string;
        quantidade: number;
        percentual: number;
        cor: string;
    }

    let ausenciasMotivosResumo = $derived.by((): MotivoAusenciaResumo[] => {
        const listas = frequenciasFiltradas.flatMap((f) => f.listas);
        const ausentes = listas.filter((l) => l.presenca === 'A');
        const mapa = new Map<string, { sigla: string; nome: string; rotulo: string; quantidade: number }>();
        for (const linha of ausentes) {
            const chave = linha.motivo || linha.motivosigla || '';
            const sigla = linha.motivosigla || '';
            const nome = linha.motivo || 'Sem motivo informado';
            const rotulo = sigla && linha.motivo ? `${sigla} · ${linha.motivo}` : nome;
            const atual = mapa.get(chave) ?? { sigla, nome, rotulo, quantidade: 0 };
            atual.quantidade++;
            mapa.set(chave, atual);
        }
        const total = ausentes.length;
        const paleta = tema().paleta;
        return [...mapa.entries()]
            .map(([chave, item], idx) => ({
                chave: chave || 'sem-motivo',
                sigla: item.sigla,
                nome: item.nome,
                rotulo: item.rotulo,
                quantidade: item.quantidade,
                percentual: total ? Math.round((item.quantidade * 1000) / total) / 10 : 0,
                cor: paleta[idx % paleta.length],
            }))
            .sort((a, b) => b.quantidade - a.quantidade || a.rotulo.localeCompare(b.rotulo));
    });

    let totalAusenciasResumo = $derived(
        ausenciasMotivosResumo.reduce((soma, item) => soma + item.quantidade, 0),
    );

    let opcaoDonutAusencias = $derived.by((): EChartsOption => {
        const t = tema();
        return {
            animation: false,
            aria: { enabled: true },
            tooltip: { trigger: 'item', confine: true, formatter: '{b}: {c} ({d}%)' },
            series: [
                {
                    type: 'pie',
                    radius: ['62%', '90%'],
                    center: ['50%', '50%'],
                    avoidLabelOverlap: true,
                    label: { show: false },
                    labelLine: { show: false },
                    itemStyle: { borderColor: t.superficie, borderWidth: 2 },
                    emphasis: { scale: true, scaleSize: 3 },
                    data: ausenciasMotivosResumo.map((item) => ({
                        name: item.rotulo,
                        value: item.quantidade,
                        itemStyle: { color: item.cor },
                    })),
                },
            ],
        };
    });

    function listaPertenceAoRecorte(lista: ListaPresenca): boolean {
        if (cursoFiltro > 0) {
            const matchCurso = cursosMoodleDoFiltro.has(lista.cursoid)
                || ((lista.projetoid ?? 0) > 0 && projetosDoFiltro.has(lista.projetoid ?? 0));
            if (!matchCurso) {
                return false;
            }
        }
        if (unidadeFiltro > 0) {
            const nosEventos = lista.eventos.some((ev) => (ev.unidadeids ?? []).includes(unidadeFiltro));
            return nosEventos || lista.unidadereprogramadaid === unidadeFiltro;
        }
        if (cursoFiltro > 0) {
            const temAlgumaUnidade = lista.eventos.some((ev) =>
                (ev.unidadeids ?? []).some((uid) => unidadesIdsRecorte.has(uid)));
            return temAlgumaUnidade || cursosMoodleDoFiltro.has(lista.cursoid);
        }
        return true;
    }

    let listasFiltradas = $derived((relatorio?.listas_presenca ?? []).filter(listaPertenceAoRecorte));
    let totalPagListas = $derived(totalPaginas(listasFiltradas));
    let paginaAtualListas = $derived(paginaEfetiva(paginaListas, totalPagListas));
    let listasVisiveis = $derived(paginar(listasFiltradas, paginaAtualListas));

    // ---- 3. Plano de aprendizagem, diários de aprendizagem e diários de rotina ----

    let planosFiltrados = $derived((relatorio?.planos?.itens ?? []).filter((item) => {
        if (cursoFiltro > 0 && item.cursoid !== cursoFiltro) {
            return false;
        }
        if (unidadeFiltro > 0) {
            return item.unidadeid === unidadeFiltro;
        }
        return unidadesIdsRecorte.has(item.unidadeid);
    }));

    function planosDaUnidade(cursoid: number, unidadeid: number): PlanoItem[] {
        return planosFiltrados.filter((item) => item.unidadeid === unidadeid && (!cursoFiltro || item.cursoid === cursoid));
    }

    let diariosFiltrados = $derived((relatorio?.diarios ?? []).filter((diario) => {
        if (cursoFiltro > 0) {
            const matchCurso = cursosMoodleDoFiltro.has(diario.cursoid)
                || ((diario.cursoprogramacaoid ?? 0) > 0 && diario.cursoprogramacaoid === cursoFiltro);
            if (!matchCurso) {
                return false;
            }
        }
        if (unidadeFiltro > 0) {
            return (diario.unidadeids ?? []).includes(unidadeFiltro);
        }
        if (cursoFiltro > 0 && (diario.unidadeids ?? []).length > 0) {
            return (diario.unidadeids ?? []).some((uid) => unidadesIdsRecorte.has(uid));
        }
        return true;
    }));

    let totalPagDiarios = $derived(totalPaginas(diariosFiltrados));
    let paginaAtualDiarios = $derived(paginaEfetiva(paginaDiarios, totalPagDiarios));
    let diariosVisiveis = $derived(paginar(diariosFiltrados, paginaAtualDiarios));

    let existemRotinasGeraisSemUnidade = $derived(
        unidadeFiltro > 0 && (relatorio?.rotinas ?? []).some((r) =>
            (!cursoFiltro || r.cursoid === cursoFiltro)
            && r.registros.some((reg) => reg.unidadeids.length === 0)),
    );

    let rotinasFiltradas = $derived.by(() => {
        const base = (relatorio?.rotinas ?? []).filter((r) => !cursoFiltro || r.cursoid === cursoFiltro);
        if (!unidadeFiltro) {
            return base;
        }
        return base
            .map((r) => ({
                ...r,
                registros: r.registros.filter((reg) =>
                    reg.unidadeids.includes(unidadeFiltro)
                    || (incluirRotinasGerais && reg.unidadeids.length === 0)),
            }))
            .filter((r) => r.registros.length > 0);
    });

    let totalRegistrosRotinaFiltrados = $derived(
        rotinasFiltradas.reduce((soma, r) => soma + r.registros.length, 0),
    );
    let totalPagRotinas = $derived(totalPaginas(rotinasFiltradas));
    let paginaAtualRotinas = $derived(paginaEfetiva(paginaRotinas, totalPagRotinas));
    let rotinasVisiveis = $derived(paginar(rotinasFiltradas, paginaAtualRotinas));

    // ---- 4. Questionários com tentativas e acertos nas questões ----

    /** Mapa dos quizzes vinculados às unidades do estudante pelas avaliações do currículo. */
    let quizIdsPorUnidade = $derived.by(() => {
        const mapa = new Map<number, Set<number>>();
        for (const curso of relatorio?.cursos ?? []) {
            for (const vinculo of curso.vinculos) {
                for (const av of vinculo.avaliacoes_curriculares) {
                    for (const uid of av.unidadeids) {
                        const atual = mapa.get(uid) ?? new Set<number>();
                        for (const qid of av.quizids) {
                            atual.add(qid);
                        }
                        mapa.set(uid, atual);
                    }
                }
            }
        }
        return mapa;
    });

    let cursosQuestionariosFiltrados = $derived.by(() => {
        const cursosMoodle = (relatorio?.questionarios?.cursos ?? []).filter((c) => c.quizzes.length > 0);
        if (!cursoFiltro && !unidadeFiltro) {
            return cursosMoodle;
        }
        const quizIdsDaUnidade = new Set<number>();
        const quizIdsDeOutrasUnidades = new Set<number>();
        const courseIdsDaUnidade = new Set<number>();

        if (unidadeFiltro > 0) {
            for (const item of unidadesRecorte) {
                for (const cid of item.unidade.courseids ?? []) {
                    courseIdsDaUnidade.add(cid);
                }
            }
            for (const qid of quizIdsPorUnidade.get(unidadeFiltro) ?? []) {
                quizIdsDaUnidade.add(qid);
            }
            for (const [uid, qids] of quizIdsPorUnidade.entries()) {
                if (uid !== unidadeFiltro) {
                    for (const qid of qids) {
                        if (!quizIdsDaUnidade.has(qid)) {
                            quizIdsDeOutrasUnidades.add(qid);
                        }
                    }
                }
            }
        } else if (cursoFiltro > 0) {
            for (const item of unidadesRecorte) {
                for (const qid of quizIdsPorUnidade.get(item.unidade.id) ?? []) {
                    quizIdsDaUnidade.add(qid);
                }
            }
        }

        return cursosMoodle
            .map((curso) => ({
                ...curso,
                quizzes: curso.quizzes.filter((quiz) => {
                    if (unidadeFiltro > 0) {
                        if (quizIdsDaUnidade.has(quiz.id)) {
                            return true;
                        }
                        return courseIdsDaUnidade.has(curso.id) && !quizIdsDeOutrasUnidades.has(quiz.id);
                    }
                    return quizIdsDaUnidade.has(quiz.id) || cursosMoodleDoFiltro.has(curso.id);
                }),
            }))
            .filter((curso) => curso.quizzes.length > 0);
    });

    let totalQuizzesFiltrados = $derived(
        cursosQuestionariosFiltrados.reduce((soma, c) => soma + c.quizzes.length, 0),
    );
    let totalTentativasFiltradas = $derived(
        cursosQuestionariosFiltrados.reduce(
            (soma, c) => soma + c.quizzes.reduce((parcial, q) => parcial + q.tentativas.length, 0),
            0,
        ),
    );

    // ---- 5. Avaliações da unidade didática com notas obtidas ----

    interface LinhaAvaliacao {
        chave: string;
        unidadeid: number;
        unidade: string;
        unidadeCodigo: string;
        avaliacaoid: number;
        avaliacao: string;
        sigla: string;
        descricao: string;
        tipos: string[];
        ementa: string;
        quizzes: string[];
        nota: number | null;
        isNotaUnidade: boolean;
    }

    let linhasAvaliacoes = $derived.by((): LinhaAvaliacao[] => {
        if (!relatorio) {
            return [];
        }
        const notasPorChave = new Map<string, AvaliacaoNota[]>();
        for (const av of relatorio.avaliacoes) {
            if (!unidadesIdsRecorte.has(av.unidadeid)) {
                continue;
            }
            const chave = `${av.unidadeid}:${av.avaliacaoid}`;
            const atual = notasPorChave.get(chave) ?? [];
            atual.push(av);
            notasPorChave.set(chave, atual);
        }

        const linhas: LinhaAvaliacao[] = [];
        const usadas = new Set<number>();

        for (const { curso, unidade } of unidadesRecorte) {
            // 1. Nota geral da própria unidade (avaliacaoid = 0).
            const chaveUnidade = `${unidade.id}:0`;
            const notasUnidade = notasPorChave.get(chaveUnidade) ?? [];
            const notaGeralUnidade = notasUnidade.find((n) => n.ementaid === 0) ?? null;
            if (notaGeralUnidade) {
                usadas.add(notaGeralUnidade.id);
            }
            linhas.push({
                chave: `u-${unidade.id}-0`,
                unidadeid: unidade.id,
                unidade: unidade.nome,
                unidadeCodigo: unidade.codigo,
                avaliacaoid: 0,
                avaliacao: 'Nota da unidade didática',
                sigla: '',
                descricao: '',
                tipos: [],
                ementa: '',
                quizzes: [],
                nota: notaGeralUnidade?.nota ?? unidade.nota,
                isNotaUnidade: true,
            });
            for (const n of notasUnidade) {
                if (n.ementaid > 0) {
                    usadas.add(n.id);
                    linhas.push({
                        chave: `n-${n.id}`,
                        unidadeid: unidade.id,
                        unidade: unidade.nome,
                        unidadeCodigo: unidade.codigo,
                        avaliacaoid: 0,
                        avaliacao: n.avaliacao,
                        sigla: '',
                        descricao: '',
                        tipos: [],
                        ementa: n.ementa,
                        quizzes: n.quiz ? [n.quiz] : [],
                        nota: n.nota,
                        isNotaUnidade: true,
                    });
                }
            }

            // 2. Avaliações previstas nos vínculos do curso para esta unidade.
            const definidas = new Map<number, AvaliacaoCurricular>();
            for (const vinculo of curso.vinculos) {
                for (const av of vinculo.avaliacoes_curriculares) {
                    if (av.unidadeids.includes(unidade.id) && !definidas.has(av.id)) {
                        definidas.set(av.id, av);
                    }
                }
            }
            for (const av of definidas.values()) {
                const notas = notasPorChave.get(`${unidade.id}:${av.id}`) ?? [];
                const quizzes = (av.quizzes?.map((q) => q.nome) ?? []).filter(Boolean);
                if (notas.length === 0) {
                    linhas.push({
                        chave: `def-${unidade.id}-${av.id}`,
                        unidadeid: unidade.id,
                        unidade: unidade.nome,
                        unidadeCodigo: unidade.codigo,
                        avaliacaoid: av.id,
                        avaliacao: av.nome,
                        sigla: av.sigla,
                        descricao: av.descricao,
                        tipos: av.tipos,
                        ementa: av.ementas.join(', '),
                        quizzes,
                        nota: null,
                        isNotaUnidade: false,
                    });
                } else {
                    for (const n of notas) {
                        usadas.add(n.id);
                        const quizzesLinha = n.quiz && !quizzes.includes(n.quiz)
                            ? [...quizzes, n.quiz]
                            : quizzes;
                        linhas.push({
                            chave: `n-${n.id}`,
                            unidadeid: unidade.id,
                            unidade: unidade.nome,
                            unidadeCodigo: unidade.codigo,
                            avaliacaoid: av.id,
                            avaliacao: av.nome,
                            sigla: av.sigla,
                            descricao: av.descricao,
                            tipos: av.tipos,
                            ementa: n.ementa || av.ementas.join(', '),
                            quizzes: quizzesLinha,
                            nota: n.nota,
                            isNotaUnidade: false,
                        });
                    }
                }
            }
        }

        // 3. Notas lançadas fora dos vínculos atuais (histórico/legado).
        for (const n of relatorio.avaliacoes) {
            if (!unidadesIdsRecorte.has(n.unidadeid) || usadas.has(n.id)) {
                continue;
            }
            const unidadeInfo = unidadesRecorte.find((u) => u.unidade.id === n.unidadeid)?.unidade;
            linhas.push({
                chave: `extra-${n.id}`,
                unidadeid: n.unidadeid,
                unidade: n.unidade,
                unidadeCodigo: unidadeInfo?.codigo ?? '',
                avaliacaoid: n.avaliacaoid,
                avaliacao: n.avaliacao,
                sigla: n.sigla ?? '',
                descricao: '',
                tipos: [],
                ementa: n.ementa,
                quizzes: n.quiz ? [n.quiz] : [],
                nota: n.nota,
                isNotaUnidade: n.avaliacaoid === 0,
            });
        }

        return linhas;
    });

    /** Resumo compacto para o card lateral "Avaliações e notas" da Visão Geral. */
    let avaliacoesResumo = $derived.by(() => {
        if (unidadeFiltro > 0) {
            return linhasAvaliacoes
                .slice()
                .sort((a, b) => Number(b.nota !== null) - Number(a.nota !== null))
                .slice(0, 5)
                .map((l) => ({
                    chave: l.chave,
                    rotulo: l.sigla ? `${l.avaliacao} (${l.sigla})` : l.avaliacao,
                    nota: l.nota,
                }));
        }
        const notasUnidades = linhasAvaliacoes.filter((l) => l.isNotaUnidade && !l.ementa);
        const unidadesComNota = notasUnidades.filter((l) => l.nota !== null);
        if (unidadesComNota.length > 0) {
            return unidadesComNota.slice(0, 5).map((l) => ({
                chave: l.chave,
                rotulo: l.unidadeCodigo && l.unidadeCodigo !== l.unidade
                    ? `${l.unidade} (${l.unidadeCodigo})`
                    : l.unidade,
                nota: l.nota,
            }));
        }
        const avaliacoesComNota = linhasAvaliacoes.filter((l) => !l.isNotaUnidade && l.nota !== null);
        if (avaliacoesComNota.length > 0) {
            return avaliacoesComNota.slice(0, 5).map((l) => ({
                chave: l.chave,
                rotulo: l.sigla ? `${l.avaliacao} (${l.sigla})` : l.avaliacao,
                nota: l.nota,
            }));
        }
        return notasUnidades.slice(0, 5).map((l) => ({
            chave: l.chave,
            rotulo: l.unidadeCodigo && l.unidadeCodigo !== l.unidade
                ? `${l.unidade} (${l.unidadeCodigo})`
                : l.unidade,
            nota: l.nota,
        }));
    });

    // ---- KPIs e período do recorte ----

    let resumoFrequenciaNumero = $derived.by((): number | null => {
        if (frequenciasFiltradas.length === 0) {
            return null;
        }
        if (unidadeFiltro > 0) {
            const itens = frequenciasFiltradas.flatMap((f) => f.unidades).filter((u) => u.percentual !== null);
            if (itens.length === 0) {
                return null;
            }
            const media = itens.reduce((s, u) => s + (u.percentual ?? 0), 0) / itens.length;
            return Math.round(media * 10) / 10;
        }
        const comPct = frequenciasFiltradas.filter((f) => f.resumo.percentual !== null);
        if (comPct.length === 0) {
            return null;
        }
        const media = comPct.reduce((s, f) => s + (f.resumo.percentual ?? 0), 0) / comPct.length;
        return Math.round(media * 10) / 10;
    });

    let resumoFrequenciaTexto = $derived(
        resumoFrequenciaNumero === null ? SEM_DATA : `${String(resumoFrequenciaNumero).replace('.', ',')}%`,
    );

    let frequenciaEmAlerta = $derived(
        frequenciasFiltradas.some((f) => f.unidades.some((u) => u.situacao === 'abaixo' || u.situacao === 'alerta')),
    );

    function contagemSecao(chave: SecaoRelatorio): number | null {
        if (!relatorio) return null;
        if (chave === 'presenca_discente') {
            return frequenciasFiltradas.reduce((soma, item) => soma + item.listas.length, 0);
        }
        if (chave === 'programacao') return programacaoFiltrada.length;
        if (chave === 'diarios') return diariosFiltrados.length;
        if (chave === 'rotinas') return totalRegistrosRotinaFiltrados;
        if (chave === 'questionarios') return totalTentativasFiltradas;
        if (chave === 'avaliacoes') return linhasAvaliacoes.length;
        return null;
    }

    let avaliacoesComNotaCount = $derived(
        linhasAvaliacoes.filter((l) => !l.isNotaUnidade && l.nota !== null).length,
    );

    let kpiNotaUnidade = $derived.by(() => {
        if (unidadeFiltro > 0 && unidadesRecorte.length === 1) {
            const linha = linhasAvaliacoes.find((l) => l.isNotaUnidade && l.unidadeid === unidadeFiltro && !l.ementa);
            return linha?.nota ?? unidadesRecorte[0].unidade.nota;
        }
        return null;
    });

    let periodoRecorteTexto = $derived.by(() => {
        const datas: string[] = [];
        for (const ev of programacaoFiltrada) {
            const iso = isoDoEvento(ev);
            if (iso) datas.push(iso);
        }
        for (const lista of listasFiltradas) {
            for (const ev of lista.eventos) {
                const iso = isoDoEvento(ev);
                if (iso) datas.push(iso);
            }
            if (lista.eventos.length === 0 && lista.data > 0) {
                datas.push(isoNoFusoSite(lista.data));
            }
        }
        for (const diario of diariosFiltrados) {
            const iso = diario.datacalendario || ((diario.dataevento ?? diario.data) > 0 ? isoNoFusoSite(diario.dataevento ?? diario.data) : '');
            if (iso) datas.push(iso);
        }
        if (datas.length === 0) {
            return '';
        }
        datas.sort();
        const inicio = dataDoCalendario(datas[0], null);
        const fim = dataDoCalendario(datas[datas.length - 1], null);
        return inicio === fim ? inicio : `${inicio} – ${fim}`;
    });

    // ---- API ----

    async function carregarUsuarios(): Promise<void> {
        carregandoUsuarios = true;
        const resposta = await operationApi<{ usuarios: Usuario[] }>(
            config.apiUrl,
            config.sesskey,
            'historico_usuarios',
        );
        carregandoUsuarios = false;
        if (!resposta.ok) {
            erro = resposta.error;
            return;
        }
        usuarios = resposta.usuarios ?? [];
        if (usuarios.length === 1) {
            usuarioId = usuarios[0].id;
            void carregar();
        }
    }

    async function carregar(): Promise<void> {
        erro = '';
        relatorio = null;
        if (!usuarioId) {
            return;
        }
        carregando = true;
        const resposta = await operationApi<{ relatorio: Relatorio }>(
            config.apiUrl,
            config.sesskey,
            'historico_relatorio',
            { userid: usuarioId },
        );
        carregando = false;
        if (!resposta.ok) {
            erro = resposta.error;
            return;
        }
        relatorio = resposta.relatorio;
    }

    /** Recarrega o relatório do mesmo discente sem limpar filtros nem desmontar a aba ativa. */
    async function recarregarSilencioso(): Promise<void> {
        const alvo = usuarioId;
        if (!alvo) {
            return;
        }
        const resposta = await operationApi<{ relatorio: Relatorio }>(
            config.apiUrl,
            config.sesskey,
            'historico_relatorio',
            { userid: alvo },
        );
        if (alvo !== usuarioId) {
            return;
        }
        if (!resposta.ok) {
            erro = resposta.error;
            return;
        }
        relatorio = resposta.relatorio;
    }

    function escolherUsuario(evento: Event): void {
        usuarioId = Number((evento.currentTarget as HTMLSelectElement).value);
        void carregar();
    }

    function escolherCursoFiltro(evento: Event): void {
        cursoFiltro = Number((evento.currentTarget as HTMLSelectElement).value);
        if (unidadeFiltro > 0) {
            const curso = (relatorio?.cursos ?? []).find((c) => c.id === cursoFiltro);
            if (cursoFiltro > 0 && (!curso || !curso.unidades.some((u) => u.id === unidadeFiltro))) {
                unidadeFiltro = 0;
            }
        }
        resetarPaginas();
    }

    function escolherUnidadeFiltro(evento: Event): void {
        unidadeFiltro = Number((evento.currentTarget as HTMLSelectElement).value);
        resetarPaginas();
    }

    function limparFiltros(): void {
        cursoFiltro = 0;
        unidadeFiltro = 0;
        incluirRotinasGerais = false;
        resetarPaginas();
    }

    /** Abas com setas, Home e End (padrão WAI-ARIA de tablist da Gestão, §17). */
    async function teclarAba(evento: KeyboardEvent, indice: number): Promise<void> {
        const total = SECOES.length;
        const proximo = evento.key === 'ArrowRight' ? (indice + 1) % total
            : evento.key === 'ArrowLeft' ? (indice - 1 + total) % total
                : evento.key === 'Home' ? 0
                    : evento.key === 'End' ? total - 1 : -1;
        if (proximo < 0) return;
        evento.preventDefault();
        secao = SECOES[proximo].chave;
        await tick();
        botoesAba[proximo]?.focus();
    }

    // ---- Formatadores auxiliares ----

    function tomSituacao(situacao: Situacao): 'sucesso' | 'aviso' | 'neutro' {
        if (situacao === 'concluido') {
            return 'sucesso';
        }
        return situacao === 'em_andamento' ? 'aviso' : 'neutro';
    }

    function tomAcerto(percentual: number): 'sucesso' | 'aviso' | 'erro' {
        if (percentual >= 100) {
            return 'sucesso';
        }
        return percentual > 0 ? 'aviso' : 'erro';
    }

    function rotuloItemComSigla(item: ItemRotulo): string {
        const nome = item.titulo ?? item.title ?? '';
        return item.sigla ? `${item.sigla} — ${nome}` : nome;
    }

    function rotuloUnidadeRef(u: UnidadeRef): string {
        return u.sigla && u.sigla !== u.nome ? `${u.sigla} — ${u.nome}` : u.nome;
    }

    function formatarNota(nota: number | null | undefined): string {
        if (nota === null || nota === undefined) {
            return SEM_DATA;
        }
        return String(Math.round(nota * 100) / 100).replace('.', ',');
    }

    function formatarPercentual(valor: number | null | undefined): string {
        if (valor === null || valor === undefined) {
            return SEM_DATA;
        }
        return `${String(Math.round(valor * 10) / 10).replace('.', ',')}%`;
    }

    function formatarEtapaFluxo(arquivada: boolean, etapa: EtapaAtual | null | undefined): string {
        if (arquivada) {
            return 'Arquivado';
        }
        if (!etapa) {
            return 'Em andamento';
        }
        const tipo = etapa.tipo === 'arquivamento' ? 'Arquivamento' : 'Análise';
        return etapa.usuario ? `${tipo} (${etapa.usuario})` : tipo;
    }

    function formatarDiasMatriz(dias: string[]): string {
        if (!dias.length) {
            return SEM_DATA;
        }
        return dias.map((d) => dataDoCalendario(d, null)).join(', ');
    }

    function resumoTentativa(tentativa: { questoes: { percentual: number }[] }): string {
        const total = tentativa.questoes.length;
        if (total === 0) {
            return 'Sem questões';
        }
        const certas = tentativa.questoes.filter((q) => q.percentual >= 100).length;
        const parciais = tentativa.questoes.filter((q) => q.percentual > 0 && q.percentual < 100).length;
        const base = `${certas}/${total} acerto(s)`;
        return parciais > 0 ? `${base} · ${parciais} parcial(is)` : base;
    }

    /** Páginas com reticências para o rodapé da tabela da Visão Geral. */
    function paginasNumeradas(atual: number, total: number): (number | 'reticencias')[] {
        if (total <= 5) {
            return Array.from({ length: total }, (_, idx) => idx + 1);
        }
        const itens: (number | 'reticencias')[] = [1];
        const inicio = Math.max(2, atual - 1);
        const fim = Math.min(total - 1, atual + 1);
        if (inicio > 2) {
            itens.push('reticencias');
        }
        for (let p = inicio; p <= fim; p++) {
            itens.push(p);
        }
        if (fim < total - 1) {
            itens.push('reticencias');
        }
        itens.push(total);
        return itens;
    }

    function classeBarraFrequencia(situacao: FrequenciaUnidade['situacao']): string {
        if (situacao === 'abaixo') return 'gs-hd-barra-erro';
        if (situacao === 'alerta') return 'gs-hd-barra-aviso';
        if (situacao === 'sem-regra') return 'gs-hd-barra-info';
        return situacao === 'sem-dados' ? 'gs-hd-barra-vazia' : 'gs-hd-barra-sucesso';
    }

    function trocarSecao(nova: SecaoRelatorio): void {
        secao = nova;
    }

    function fechar(): void {
        aoFechar();
    }

    function aoTeclar(evento: KeyboardEvent): void {
        if (naPagina || document.querySelector('dialog[open]')) {
            return;
        }
        if (evento.key === 'Tab') {
            aprisionarFoco(evento, [painel], painel);
            return;
        }
        if (evento.key === 'Escape') {
            evento.preventDefault();
            fechar();
        }
    }

    onMount(() => {
        void carregarUsuarios();
        if (!naPagina) {
            void tick().then(() => painel?.focus());
        }
    });
</script>

<svelte:window onkeydown={aoTeclar} />

{#snippet iconeSecao(chave: SecaoRelatorio)}
    {#if chave === 'geral'}<HomeOutline />
    {:else if chave === 'frequencia'}<ClipboardCheckOutline />
    {:else if chave === 'presenca_discente'}<UserGraduateOutline />
    {:else if chave === 'programacao'}<CalendarWeekOutline />
    {:else if chave === 'plano'}<BookOpenOutline />
    {:else if chave === 'ementas'}<LayersOutline />
    {:else if chave === 'diarios'}<EditOutline />
    {:else if chave === 'rotinas'}<ClipboardListOutline />
    {:else if chave === 'questionarios'}<QuestionCircleOutline />
    {:else}<ChartMixedOutline />{/if}
{/snippet}

{#snippet visaoGeral()}
    {#if relatorio}
        <!-- 6 KPIs principais no padrão de indicadores da Gestão (.gs-md-indicadores) -->
        <div class="gs-md-indicadores gs-hd-indicadores" role="region" aria-label="Indicadores do discente">
            <button type="button" class="gs-md-indicador gs-hd-indicador-btn"
                onclick={() => trocarSecao('programacao')}>
                <span class="gs-hd-ind-dt">
                    <CalendarWeekOutline />
                    <span>Eventos programados</span>
                </span>
                <span class="gs-hd-ind-dd">{programacaoFiltrada.length}</span>
            </button>

            <button type="button" class="gs-md-indicador gs-hd-indicador-btn"
                class:gs-hd-ind-aviso={frequenciaEmAlerta}
                class:gs-hd-ind-sucesso={!frequenciaEmAlerta && resumoFrequenciaNumero !== null}
                onclick={() => trocarSecao('frequencia')}>
                <span class="gs-hd-ind-dt">
                    <UsersGroupOutline />
                    <span>Frequência</span>
                </span>
                <span class="gs-hd-ind-dd">{resumoFrequenciaTexto}</span>
            </button>

            <button type="button" class="gs-md-indicador gs-hd-indicador-btn"
                onclick={() => trocarSecao('diarios')}>
                <span class="gs-hd-ind-dt">
                    <BookOpenOutline />
                    <span>Diários de aprendizagem</span>
                </span>
                <span class="gs-hd-ind-dd">{diariosFiltrados.length}</span>
            </button>

            <button type="button" class="gs-md-indicador gs-hd-indicador-btn"
                onclick={() => trocarSecao('rotinas')}>
                <span class="gs-hd-ind-dt">
                    <ClipboardListOutline />
                    <span>Registros de rotina</span>
                </span>
                <span class="gs-hd-ind-dd">{totalRegistrosRotinaFiltrados}</span>
            </button>

            <button type="button" class="gs-md-indicador gs-hd-indicador-btn"
                onclick={() => trocarSecao('questionarios')}>
                <span class="gs-hd-ind-dt">
                    <QuestionCircleOutline />
                    <span>Tentativas em questionários</span>
                </span>
                <span class="gs-hd-ind-dd">{totalTentativasFiltradas}</span>
            </button>

            <button type="button" class="gs-md-indicador gs-hd-indicador-btn"
                onclick={() => trocarSecao('avaliacoes')}>
                <span class="gs-hd-ind-dt">
                    <ChartMixedOutline />
                    <span>{unidadeFiltro > 0 ? 'Nota da unidade' : 'Avaliações com nota'}</span>
                </span>
                <span class="gs-hd-ind-dd">
                    {unidadeFiltro > 0 ? formatarNota(kpiNotaUnidade) : avaliacoesComNotaCount}
                </span>
            </button>
        </div>

        <!-- Grade principal: Programação (esquerda) + 3 quadros resumo (direita) -->
        <div class="gs-hd-grade">
            <section class="gs-md-painel gs-hd-bloco gs-hd-area-tabela" aria-labelledby="gs-hd-prog-titulo">
                <div class="gs-hd-bloco-cabecalho">
                    <h5 id="gs-hd-prog-titulo" class="gs-hd-bloco-titulo">
                        <span class="gs-hd-bloco-icone" aria-hidden="true"><CalendarWeekOutline /></span>
                        <span>Programação da unidade didática e eventos</span>
                    </h5>
                    <div class="gs-hd-bloco-acoes">
                        <div class="gs-md-abas gs-hd-toggle" role="group" aria-label="Filtro de período dos eventos">
                            <button type="button"
                                class="gs-md-aba gs-hd-aba-sm"
                                aria-pressed={modoEventosEfetivo === 'proximos'}
                                onclick={() => { preferenciaEventos = 'proximos'; paginaResumoEventos = 1; }}>
                                <CalendarWeekOutline />
                                <span>Próximos eventos</span>
                            </button>
                            <button type="button"
                                class="gs-md-aba gs-hd-aba-sm"
                                aria-pressed={modoEventosEfetivo === 'todos'}
                                onclick={() => { preferenciaEventos = 'todos'; paginaResumoEventos = 1; }}>
                                <CalendarMonthOutline />
                                <span>Todos os eventos</span>
                            </button>
                        </div>
                        <button type="button" class="gs-md-botao gs-md-botao-contorno gs-hd-btn-compacto"
                            onclick={() => trocarSecao('programacao')}>
                            Ver todos
                        </button>
                    </div>
                </div>

                {#if programacaoResumoLista.length === 0}
                    <div class="gs-hd-vazio-acao">
                        <p class="sys-vazio">
                            {modoEventosEfetivo === 'proximos' && programacaoFiltrada.length > 0
                                ? 'Nenhum evento futuro programado para este recorte.'
                                : 'Nenhum evento programado para este recorte.'}
                        </p>
                        {#if modoEventosEfetivo === 'proximos' && programacaoFiltrada.length > 0}
                            <button type="button" class="gs-md-botao gs-md-botao-contorno gs-hd-btn-compacto"
                                onclick={() => { preferenciaEventos = 'todos'; paginaResumoEventos = 1; }}>
                                Mostrar todos os eventos ({programacaoFiltrada.length})
                            </button>
                        {/if}
                    </div>
                {:else}
                    {@const inicioItem = (paginaAtualResumoEventos - 1) * POR_PAGINA + 1}
                    {@const fimItem = Math.min(programacaoResumoLista.length, paginaAtualResumoEventos * POR_PAGINA)}
                    <div class="overflow-x-auto">
                        <Table hoverable={true} striped={false} border={false} class="sys-tabela gs-hd-tabela"
                            aria-label="Resumo da programação da unidade didática">
                            <thead>
                                <tr>
                                    <th scope="col">Data e horário</th>
                                    <th scope="col">Evento / Agenda</th>
                                    <th scope="col">Unidade(s) didática(s)</th>
                                    <th scope="col">Docente(s)</th>
                                    <th scope="col">Registros</th>
                                    <th scope="col"><span class="sr-only">Detalhes</span></th>
                                </tr>
                            </thead>
                            <tbody>
                                {#each programacaoResumoVisivel as ev (ev.id)}
                                    <TableBodyRow>
                                        <td class="gs-historico-nowrap">
                                            <strong>{dataDoCalendario(ev.datacalendario, ev.data)}</strong>
                                            <span class="gs-historico-sub">{ev.starttime} – {ev.endtime}</span>
                                        </td>
                                        <td>
                                            <strong>{ev.agenda || ev.nome}</strong>
                                            <span class="gs-historico-sub">
                                                {ev.agenda ? ev.nome : (ev.modalidade || SEM_DATA)}
                                            </span>
                                        </td>
                                        <td>
                                            <div class="gs-hd-unidades-celula">
                                                {#if ev.unidades.length > 0}
                                                    {#each ev.unidades as u (u.id)}
                                                        <span class="gs-hd-tag-unidade">{rotuloUnidadeRef(u)}</span>
                                                    {/each}
                                                {:else}
                                                    <span class="sys-muted">{SEM_DATA}</span>
                                                {/if}
                                                {#if ev.reprogramadopara.length > 0}
                                                    <Selo tom="aviso" tamanho="sm">
                                                        Reprogramado: {ev.reprogramadopara.map(rotuloUnidadeRef).join(', ')}
                                                    </Selo>
                                                {/if}
                                            </div>
                                        </td>
                                        <td>
                                            <span class="gs-hd-docente">
                                                <UserOutline />
                                                <span>{ev.docentes.length > 0 ? ev.docentes.join(', ') : SEM_DATA}</span>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="gs-hd-registro-tag" class:gs-hd-registro-ok={ev.temlista}>
                                                {#if ev.temlista}
                                                    <CheckCircleOutline />
                                                {/if}
                                                <span>{ev.temlista ? 'Com lista' : 'Sem lista'}</span>
                                            </span>
                                        </td>
                                        <td class="gs-hd-col-seta">
                                            <button type="button" class="gs-hd-row-link"
                                                aria-label={`Ver evento ${ev.nome} na programação`}
                                                onclick={() => trocarSecao('programacao')}>
                                                <ChevronRightOutline />
                                            </button>
                                        </td>
                                    </TableBodyRow>
                                {/each}
                            </tbody>
                        </Table>
                    </div>

                    <div class="gs-hd-tabela-rodape">
                        <span class="sys-muted gs-hd-contagem">
                            Mostrando {inicioItem}–{fimItem} de {programacaoResumoLista.length}
                            {programacaoResumoLista.length === 1 ? 'evento' : 'eventos'}
                        </span>
                        {#if totalPagResumoEventos > 1}
                            <nav class="gs-hd-paginacao" aria-label="Paginação da programação resumida">
                                <button type="button" class="gs-hd-pag-btn"
                                    disabled={paginaAtualResumoEventos <= 1}
                                    onclick={() => (paginaResumoEventos = paginaAtualResumoEventos - 1)}>
                                    <ChevronLeftOutline />
                                    <span>Anterior</span>
                                </button>
                                {#each paginasNumeradas(paginaAtualResumoEventos, totalPagResumoEventos) as item, idx (`${item}-${idx}`)}
                                    {#if item === 'reticencias'}
                                        <span class="gs-hd-pag-reticencias" aria-hidden="true">…</span>
                                    {:else}
                                        <button type="button" class="gs-hd-pag-num"
                                            class:gs-hd-pag-ativa={paginaAtualResumoEventos === item}
                                            aria-current={paginaAtualResumoEventos === item ? 'page' : undefined}
                                            onclick={() => (paginaResumoEventos = item)}>
                                            {item}
                                        </button>
                                    {/if}
                                {/each}
                                <button type="button" class="gs-hd-pag-btn"
                                    disabled={paginaAtualResumoEventos >= totalPagResumoEventos}
                                    onclick={() => (paginaResumoEventos = paginaAtualResumoEventos + 1)}>
                                    <span>Próxima</span>
                                    <ChevronRightOutline />
                                </button>
                            </nav>
                        {/if}
                    </div>
                {/if}
            </section>

            <!-- Coluna resumo à direita -->
            <div class="gs-hd-resumo-col">
                <!-- Quadro: Frequência da unidade didática -->
                <section class="gs-md-painel gs-hd-bloco" aria-labelledby="gs-hd-freq-titulo">
                    <div class="gs-hd-bloco-cabecalho">
                        <h5 id="gs-hd-freq-titulo" class="gs-hd-bloco-titulo">
                            <span class="gs-hd-bloco-icone" aria-hidden="true"><ChartMixedOutline /></span>
                            <span>Frequência da unidade didática</span>
                        </h5>
                        <button type="button" class="gs-hd-link" onclick={() => trocarSecao('frequencia')}>
                            Detalhes <ChevronRightOutline />
                        </button>
                    </div>
                    {#if frequenciaUnidadesResumo.length === 0}
                        <p class="gs-md-vazio">Nenhuma frequência apurada para este recorte.</p>
                    {:else}
                        <ul class="gs-hd-freq-lista">
                            {#each frequenciaUnidadesResumo as item (item.id)}
                                <li>
                                    <div class="gs-hd-freq-linha">
                                        <span class="gs-hd-freq-nome">{item.rotulo}</span>
                                        <strong class="gs-hd-freq-pct">{formatarPercentual(item.percentual)}</strong>
                                    </div>
                                    <div class="gs-md-progresso gs-hd-barra-trilha" role="progressbar"
                                        aria-valuemin="0" aria-valuemax="100"
                                        aria-valuenow={item.percentual ?? 0}
                                        aria-label={`Frequência em ${item.rotulo}`}>
                                        <span class="gs-md-progresso-barra {classeBarraFrequencia(item.situacao)}"
                                            style:width={`${Math.min(100, Math.max(0, item.percentual ?? 0))}%`}></span>
                                    </div>
                                </li>
                            {/each}
                        </ul>
                    {/if}
                </section>

                <!-- Quadro: Ausências por motivo -->
                <section class="gs-md-painel gs-hd-bloco" aria-labelledby="gs-hd-ausencias-titulo">
                    <div class="gs-hd-bloco-cabecalho">
                        <h5 id="gs-hd-ausencias-titulo" class="gs-hd-bloco-titulo">
                            <span class="gs-hd-bloco-icone" aria-hidden="true"><ExclamationCircleOutline /></span>
                            <span>Ausências por motivo</span>
                        </h5>
                    </div>
                    {#if totalAusenciasResumo === 0}
                        <p class="gs-md-vazio">Nenhuma ausência registrada neste recorte.</p>
                    {:else}
                        <div class="gs-hd-ausencias-grid">
                            <div class="gs-hd-donut">
                                <EChart option={opcaoDonutAusencias} altura="8.25rem"
                                    ariaLabel={`Ausências por motivo de ${relatorio.usuario.nome}`} />
                                <div class="gs-hd-donut-centro" aria-hidden="true">
                                    <strong>{totalAusenciasResumo}</strong>
                                    <span>{totalAusenciasResumo === 1 ? 'ausência' : 'ausências'}</span>
                                </div>
                            </div>
                            <ul class="gs-hd-motivos-lista">
                                {#each ausenciasMotivosResumo as motivo (motivo.chave)}
                                    <li>
                                        <span class="gs-hd-motivo-cor" style:background={motivo.cor} aria-hidden="true"></span>
                                        <span class="gs-hd-motivo-rotulo" title={motivo.rotulo}>{motivo.rotulo}</span>
                                        <strong class="gs-hd-motivo-valor">
                                            {motivo.quantidade} ({formatarPercentual(motivo.percentual)})
                                        </strong>
                                    </li>
                                {/each}
                            </ul>
                        </div>
                    {/if}
                </section>

                <!-- Quadro: Avaliações e notas -->
                <section class="gs-md-painel gs-hd-bloco" aria-labelledby="gs-hd-notas-titulo">
                    <div class="gs-hd-bloco-cabecalho">
                        <h5 id="gs-hd-notas-titulo" class="gs-hd-bloco-titulo">
                            <span class="gs-hd-bloco-icone" aria-hidden="true"><ChartMixedOutline /></span>
                            <span>Avaliações e notas</span>
                        </h5>
                        <button type="button" class="gs-hd-link" onclick={() => trocarSecao('avaliacoes')}>
                            Ver todas <ChevronRightOutline />
                        </button>
                    </div>
                    {#if avaliacoesResumo.length === 0}
                        <p class="gs-md-vazio">Nenhuma avaliação ou nota para este recorte.</p>
                    {:else}
                        <ul class="gs-md-usados">
                            {#each avaliacoesResumo as item (item.chave)}
                                <li>
                                    <button type="button" class="gs-hd-nota-item"
                                        class:gs-hd-nota-item-ok={item.nota !== null}
                                        onclick={() => trocarSecao('avaliacoes')}>
                                        <span class="gs-hd-nota-nome">{item.rotulo}</span>
                                        <span class="gs-hd-nota-valor-wrap">
                                            <span class="gs-hd-nota-tag" class:gs-hd-nota-preenchida={item.nota !== null}>
                                                {formatarNota(item.nota)}
                                            </span>
                                            <ChevronRightOutline />
                                        </span>
                                    </button>
                                </li>
                            {/each}
                        </ul>
                    {/if}
                </section>
            </div>
        </div>
    {/if}
{/snippet}

{#snippet secaoFrequencia()}
    {#if relatorio}
        <section class="gs-md-painel gs-hd-bloco" aria-labelledby="gs-historico-frequencia">
            <div class="gs-hd-bloco-cabecalho">
                <div>
                    <h5 id="gs-historico-frequencia" class="gs-hd-bloco-titulo">
                        <span class="gs-hd-bloco-icone" aria-hidden="true"><ClipboardCheckOutline /></span>
                        <span>Frequência da unidade didática</span>
                    </h5>
                </div>
            </div>
            {#if frequenciasFiltradas.length === 0}
                <p class="sys-vazio">Nenhuma frequência apurada para este recorte.</p>
            {:else}
                {#each frequenciasFiltradas as item (item.cursoid)}
                    <h4 class="gs-historico-curso-frequencia">{item.curso}</h4>
                    <PainelFrequenciaDiscente
                        nome={relatorio.usuario.nome}
                        unidades={item.unidades}
                        projetos={item.projetos}
                        listas={item.listas}
                        idBase={`gs-historico-frequencia-${item.cursoid}`} />
                {/each}
            {/if}
        </section>

        <section class="gs-md-painel gs-hd-bloco" aria-labelledby="gs-historico-listas">
            <div class="gs-hd-bloco-cabecalho">
                <div>
                    <h5 id="gs-historico-listas" class="gs-hd-bloco-titulo">
                        <span class="gs-hd-bloco-icone" aria-hidden="true"><ClipboardListOutline /></span>
                        <span>Listas de presença ({listasFiltradas.length})</span>
                    </h5>
                </div>
            </div>
            {#if listasFiltradas.length === 0}
                <p class="sys-vazio">Nenhuma lista de presença para este recorte.</p>
            {:else}
                {#each listasVisiveis as lista (lista.id)}
                    <details class="gs-historico-registro" open>
                        <summary>
                            <span class="gs-historico-nome">{lista.titulo}</span>
                            <Selo tom={lista.presenca === 'P' ? 'sucesso' : 'erro'} tamanho="sm">
                                {lista.presenca === 'P' ? 'Presente' : 'Ausente'}
                            </Selo>
                            {#if lista.retificada}
                                <Selo tom="aviso" tamanho="sm">
                                    Retificada (original: {lista.presencaoriginal === 'P' ? 'Presente' : 'Ausente'})
                                </Selo>
                            {/if}
                            <Selo tom={lista.arquivada ? 'sucesso' : 'info'} tamanho="sm">
                                {formatarEtapaFluxo(lista.arquivada, lista.etapaatual)}
                            </Selo>
                            <span class="sys-muted gs-historico-codigo">
                                {lista.eventos.length > 0
                                    ? dataDoCalendario(lista.eventos[0].datacalendario, lista.eventos[0].data)
                                    : dataCurta(lista.data)}
                            </span>
                        </summary>

                        <dl class="gs-historico-campos">
                            <dt>Curso / Projeto</dt>
                            <dd>{lista.curso || SEM_DATA}{lista.projeto ? ` · ${lista.projeto}` : ''}</dd>
                            <dt>Motivo da ausência</dt>
                            <dd>
                                {#if lista.motivo}
                                    {lista.motivosigla ? `${lista.motivosigla} — ` : ''}{lista.motivo}
                                {:else}
                                    {SEM_DATA}
                                {/if}
                            </dd>
                            <dt>Observação do discente</dt>
                            <dd class="gs-historico-observacao">{lista.observacao || SEM_DATA}</dd>
                            <dt>Eventos</dt>
                            <dd>
                                {#if lista.eventos.length === 0}
                                    {SEM_DATA}
                                {:else}
                                    <ul class="gs-historico-sublista">
                                        {#each lista.eventos as ev (ev.id)}
                                            <li>
                                                <strong>{dataDoCalendario(ev.datacalendario, ev.data)}</strong>
                                                {ev.starttime}–{ev.endtime} · {ev.nome}
                                                {#if ev.unidades?.length}
                                                    <span class="sys-muted">({ev.unidades.map(rotuloUnidadeRef).join(', ')})</span>
                                                {/if}
                                            </li>
                                        {/each}
                                    </ul>
                                {/if}
                            </dd>
                            <dt>Docente designado</dt>
                            <dd>{lista.docente || SEM_DATA}</dd>
                            <dt>Encaminhada por</dt>
                            <dd>{lista.encaminhador || SEM_DATA} em {dataHora(lista.data)}</dd>
                            <dt>Responsável pelos motivos</dt>
                            <dd>{lista.responsavel || SEM_DATA}</dd>
                            <dt>Modalidade de fluxo</dt>
                            <dd>{lista.tipo || SEM_DATA}</dd>
                            <dt>Marcações especiais</dt>
                            <dd>
                                Reprogramação: {lista.reprogramacao ? `Sim (${lista.reprogramacao})` : 'Não'}
                                · Acesso irregular: {lista.acessoirregular ? 'Sim' : 'Não'}
                                · Presença de turma: {lista.presencadeturma ? 'Sim' : 'Não'}
                                {#if (lista.tempolimite ?? 0) > 0}
                                    · Prazo para motivos: {lista.tempolimite} min
                                {/if}
                            </dd>
                            <dt>Observações da lista</dt>
                            <dd class="gs-historico-observacao">{lista.observacoes || SEM_DATA}</dd>
                            {#if lista.pareceres?.length}
                                <dt>Pareceres</dt>
                                <dd>
                                    <ul class="gs-historico-sublista">
                                        {#each lista.pareceres as parecer, idx (idx)}
                                            <li>
                                                <strong>{parecer.usuario}</strong> ({dataHora(parecer.timemodified)}):
                                                {parecer.parecer}
                                            </li>
                                        {/each}
                                    </ul>
                                </dd>
                            {/if}
                        </dl>
                    </details>
                {/each}
                <Paginacao pagina={paginaAtualListas} paginas={totalPagListas} rotulo="listas de presença"
                    aoMudar={(nova) => (paginaListas = nova)} />
            {/if}
        </section>
    {/if}
{/snippet}

{#snippet secaoPresencaDiscente()}
    {#if relatorio}
        <section class="gs-md-painel gs-hd-bloco" aria-labelledby="gs-historico-presenca-discente">
            <div class="gs-hd-bloco-cabecalho">
                <div>
                    <h5 id="gs-historico-presenca-discente" class="gs-hd-bloco-titulo">
                        <span class="gs-hd-bloco-icone" aria-hidden="true"><UserGraduateOutline /></span>
                        <span>Presença por discente</span>
                    </h5>
                </div>
            </div>
            {#if frequenciasFiltradas.length === 0}
                <p class="sys-vazio">Nenhuma presença registrada para este recorte.</p>
            {:else}
                {#each frequenciasFiltradas as item (item.cursoid)}
                    {#key `${relatorio.usuario.id}-${item.cursoid}`}
                        <RelatorioDiscenteListas
                            {config}
                            usuario={relatorio.usuario}
                            cursoNome={frequenciasFiltradas.length > 1 ? item.curso : ''}
                            resumo={item.resumo}
                            listas={item.listas}
                            {podeGerir}
                            idBase={`gs-hd-presenca-discente-${item.cursoid}`}
                            aoRetificar={recarregarSilencioso} />
                    {/key}
                {/each}
            {/if}
        </section>
    {/if}
{/snippet}

{#snippet secaoProgramacao()}
    {#if relatorio}
        <section class="gs-md-painel gs-hd-bloco" aria-labelledby="gs-historico-programacao">
            <div class="gs-hd-bloco-cabecalho">
                <div>
                    <h5 id="gs-historico-programacao" class="gs-hd-bloco-titulo">
                        <span class="gs-hd-bloco-icone" aria-hidden="true"><CalendarWeekOutline /></span>
                        <span>Programação da unidade didática e eventos ({programacaoFiltrada.length})</span>
                    </h5>
                </div>
            </div>
            {#if programacaoFiltrada.length === 0}
                <p class="sys-vazio">Nenhum evento programado para este recorte.</p>
            {:else}
                <div class="overflow-x-auto">
                    <Table hoverable={true} striped={true} border={false} class="sys-tabela"
                        aria-label="Programação da unidade didática">
                        <thead>
                            <tr>
                                <th scope="col">Data e horário</th>
                                <th scope="col">Evento</th>
                                <th scope="col">Agenda / Modalidade</th>
                                <th scope="col">Unidade(s) didática(s)</th>
                                <th scope="col">Subturmas / Projeto</th>
                                <th scope="col">Docentes</th>
                                <th scope="col">Registros</th>
                            </tr>
                        </thead>
                        <tbody>
                            {#each programacaoVisivel as ev (ev.id)}
                                <TableBodyRow>
                                    <td class="gs-historico-nowrap">
                                        <strong>{dataDoCalendario(ev.datacalendario, ev.data)}</strong>
                                        <span class="gs-historico-sub">{ev.starttime}–{ev.endtime}</span>
                                    </td>
                                    <td>{ev.nome}</td>
                                    <td>
                                        {ev.agenda || SEM_DATA}
                                        {#if ev.modalidade}
                                            <span class="gs-historico-sub">{ev.modalidade}</span>
                                        {/if}
                                    </td>
                                    <td>
                                        {ev.unidades.map(rotuloUnidadeRef).join(' · ') || SEM_DATA}
                                        {#if ev.reprogramadopara.length > 0}
                                            <span class="gs-historico-sub">
                                                <Selo tom="aviso" tamanho="sm">
                                                    Reprogramado para {ev.reprogramadopara.map(rotuloUnidadeRef).join(', ')}
                                                </Selo>
                                            </span>
                                        {/if}
                                    </td>
                                    <td>
                                        {ev.subturmas.length > 0 ? ev.subturmas.join(', ') : 'Toda a turma'}
                                        {#if ev.projeto}
                                            <span class="gs-historico-sub">{ev.projeto}</span>
                                        {/if}
                                    </td>
                                    <td>{ev.docentes.length > 0 ? ev.docentes.join(', ') : SEM_DATA}</td>
                                    <td>
                                        <div class="gs-historico-selos">
                                            <Selo tom={ev.temlista ? 'sucesso' : 'neutro'} tamanho="sm">
                                                {ev.temlista ? 'Com lista' : 'Sem lista'}
                                            </Selo>
                                            <Selo tom={ev.temdiario ? 'sucesso' : 'neutro'} tamanho="sm">
                                                {ev.temdiario ? 'Com diário' : 'Sem diário'}
                                            </Selo>
                                        </div>
                                    </td>
                                </TableBodyRow>
                            {/each}
                        </tbody>
                    </Table>
                </div>
                <Paginacao pagina={paginaAtualProgramacao} paginas={totalPagProgramacao}
                    rotulo="eventos da programação" aoMudar={(nova) => (paginaProgramacao = nova)} />
            {/if}
        </section>
    {/if}
{/snippet}

{#snippet secaoPlano()}
    {#if relatorio}
        <section class="gs-md-painel gs-hd-bloco" aria-labelledby="gs-historico-plano">
            <div class="gs-hd-bloco-cabecalho">
                <div>
                    <h5 id="gs-historico-plano" class="gs-hd-bloco-titulo">
                        <span class="gs-hd-bloco-icone" aria-hidden="true"><BookOpenOutline /></span>
                        <span>Plano de aprendizagem da unidade didática</span>
                    </h5>
                </div>
                <button type="button" class="gs-md-botao gs-md-botao-contorno gs-hd-btn-compacto"
                    onclick={() => trocarSecao('ementas')}>
                    Ementas e conteúdos <ChevronRightOutline />
                </button>
            </div>
            {#if unidadesRecorte.length === 0}
                <p class="sys-vazio">Nenhuma unidade didática para este recorte.</p>
            {:else}
                {#each unidadesRecorte as { curso, unidade } (unidade.id)}
                    {@const itensPlano = planosDaUnidade(curso.id, unidade.id)}
                    <div class="gs-historico-bloco-unidade">
                        <div class="gs-historico-unidade-topo">
                            <div>
                                <h4 class="gs-historico-unidade-titulo">
                                    {unidade.nome}
                                    {#if unidade.codigo && unidade.codigo !== unidade.nome}
                                        <span class="sys-muted gs-historico-codigo">({unidade.codigo})</span>
                                    {/if}
                                </h4>
                                <p class="sys-muted gs-historico-meta-linha">
                                    {curso.nome}
                                    · {unidade.cargahoraria > 0 ? `${unidade.cargahoraria} h` : SEM_DATA}
                                    {unidade.tiponome || unidade.tipo ? ` · ${unidade.tiponome || unidade.tipo}` : ''}
                                    {unidade.modulo ? ` · ${unidade.modulo}` : ''}
                                    {unidade.periodo ? ` · ${unidade.periodo}` : ''}
                                </p>
                            </div>
                            <div class="gs-historico-selos">
                                <Selo tom={tomSituacao(unidade.situacao)}>
                                    {ROTULOS_SITUACAO[unidade.situacao]}
                                </Selo>
                                <span class="sys-muted gs-historico-codigo">
                                    Nota: {formatarNota(unidade.nota)}
                                </span>
                            </div>
                        </div>

                        <h5 class="gs-passo-subtitulo">Cronograma de instruções planejadas</h5>
                        {#if itensPlano.length === 0}
                            <p class="sys-muted gs-historico-nota">
                                Nenhum evento planejado no cronograma de aprendizagem desta unidade para o discente.
                            </p>
                        {:else}
                            <div class="overflow-x-auto">
                                <Table hoverable={true} striped={true} border={false} class="sys-tabela"
                                    aria-label={`Cronograma planejado de ${unidade.nome}`}>
                                    <thead>
                                        <tr>
                                            <th scope="col">Data e horário</th>
                                            <th scope="col">Tópico (Moodle)</th>
                                            <th scope="col">Evento</th>
                                            <th scope="col">Metodologias</th>
                                            <th scope="col">Ementas e conteúdos</th>
                                            <th scope="col">Avaliação</th>
                                            <th scope="col">Execução</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {#each itensPlano as item (item.id)}
                                            <TableBodyRow>
                                                <td class="gs-historico-nowrap">
                                                    <strong>{dataDoCalendario(item.datacalendario, item.data)}</strong>
                                                    <span class="gs-historico-sub">{item.starttime}–{item.endtime}</span>
                                                </td>
                                                <td>
                                                    Tópico {String(item.topiconumero).padStart(2, '0')} — {item.topico}
                                                    <span class="gs-historico-sub">{item.curso}</span>
                                                </td>
                                                <td>
                                                    {item.evento}
                                                    {#if item.agenda}
                                                        <span class="gs-historico-sub">{item.agenda}</span>
                                                    {/if}
                                                </td>
                                                <td>
                                                    {item.metodologias.length > 0
                                                        ? item.metodologias.map(rotuloItemComSigla).join(' · ')
                                                        : SEM_DATA}
                                                </td>
                                                <td>
                                                    {#if item.ementas.length > 0}
                                                        <div>
                                                            <strong>Ementas:</strong>
                                                            {item.ementas.map((e) => e.titulo ?? '').join(' · ')}
                                                        </div>
                                                    {/if}
                                                    {#if item.conteudos.length > 0}
                                                        <div>
                                                            <strong>Conteúdos:</strong>
                                                            {item.conteudos.map((c) => c.titulo ?? '').join(' · ')}
                                                        </div>
                                                    {/if}
                                                    {#if item.ementas.length === 0 && item.conteudos.length === 0}
                                                        {SEM_DATA}
                                                    {/if}
                                                </td>
                                                <td>
                                                    {item.avaliacao
                                                        ? (item.avaliacao.sigla ? `${item.avaliacao.sigla} — ${item.avaliacao.titulo}` : item.avaliacao.titulo)
                                                        : SEM_DATA}
                                                </td>
                                                <td>
                                                    <div class="gs-historico-selos">
                                                        <Selo tom={item.temdiario ? 'sucesso' : 'aviso'} tamanho="sm">
                                                            {item.temdiario ? 'Diário registrado' : 'Diário pendente'}
                                                        </Selo>
                                                        {#if item.presenca === 'P'}
                                                            <Selo tom="sucesso" tamanho="sm">Presente</Selo>
                                                        {:else if item.presenca === 'A'}
                                                            <Selo tom="erro" tamanho="sm">Ausente</Selo>
                                                        {/if}
                                                    </div>
                                                </td>
                                            </TableBodyRow>
                                        {/each}
                                    </tbody>
                                </Table>
                            </div>
                        {/if}
                    </div>
                {/each}
            {/if}
        </section>
    {/if}
{/snippet}

{#snippet secaoEmentas()}
    {#if relatorio}
        <section class="gs-md-painel gs-hd-bloco" aria-labelledby="gs-historico-ementas">
            <div class="gs-hd-bloco-cabecalho">
                <div>
                    <h5 id="gs-historico-ementas" class="gs-hd-bloco-titulo">
                        <span class="gs-hd-bloco-icone" aria-hidden="true"><LayersOutline /></span>
                        <span>Ementas e conteúdos curriculares</span>
                    </h5>
                </div>
            </div>
            {#if unidadesRecorte.length === 0}
                <p class="sys-vazio">Nenhuma unidade didática para este recorte.</p>
            {:else}
                {#each unidadesRecorte as { curso, unidade } (unidade.id)}
                    {@const progressoUnidade = relatorio.planos?.progresso?.[unidade.id] ?? {}}
                    <div class="gs-historico-bloco-unidade">
                        <div class="gs-historico-unidade-topo">
                            <div>
                                <h4 class="gs-historico-unidade-titulo">
                                    {unidade.nome}
                                    {#if unidade.codigo && unidade.codigo !== unidade.nome}
                                        <span class="sys-muted gs-historico-codigo">({unidade.codigo})</span>
                                    {/if}
                                </h4>
                                <p class="sys-muted gs-historico-meta-linha">
                                    {curso.nome}
                                    · {unidade.cargahoraria > 0 ? `${unidade.cargahoraria} h` : SEM_DATA}
                                    {unidade.tiponome || unidade.tipo ? ` · ${unidade.tiponome || unidade.tipo}` : ''}
                                </p>
                            </div>
                            <div class="gs-historico-selos">
                                <Selo tom={tomSituacao(unidade.situacao)}>
                                    {ROTULOS_SITUACAO[unidade.situacao]}
                                </Selo>
                                <span class="sys-muted gs-historico-codigo">
                                    {unidade.ementas.length} ementa(s)
                                </span>
                            </div>
                        </div>

                        {#if unidade.ementas.length === 0}
                            <p class="sys-vazio">Sem ementas cadastradas nesta unidade.</p>
                        {:else}
                            {#each unidade.ementas as ementa (ementa.id)}
                                <div class="gs-historico-ementa">
                                    <div class="gs-historico-ementa-topo">
                                        <span class="gs-historico-nome">
                                            {ementa.nome}
                                        </span>
                                        <Selo tom={tomSituacao(ementa.situacao)} tamanho="sm">
                                            {ROTULOS_SITUACAO[ementa.situacao]}
                                        </Selo>
                                    </div>
                                    {#if ementa.conteudos.length === 0}
                                        <p class="sys-vazio">Sem conteúdos curriculares nesta ementa.</p>
                                    {:else}
                                        <div class="overflow-x-auto">
                                            <Table hoverable={true} striped={true} border={false} class="sys-tabela">
                                                <thead>
                                                    <tr>
                                                        <th scope="col">Conteúdo curricular</th>
                                                        <th scope="col">Contextos ocupacionais</th>
                                                        <th scope="col">Progresso</th>
                                                        <th scope="col">Situação</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    {#each ementa.conteudos as conteudo (conteudo.id)}
                                                        {@const prog = progressoUnidade[conteudo.id]}
                                                        {@const ctxs = relatorio.planos?.contextos?.[conteudo.id] ?? []}
                                                        <TableBodyRow>
                                                            <td>
                                                                {conteudo.nome}
                                                                {#if conteudo.descricao}
                                                                    <small class="gs-historico-descricao">{conteudo.descricao}</small>
                                                                {/if}
                                                                {#if conteudo.teoria || conteudo.pratica}
                                                                    <small class="gs-historico-descricao">
                                                                        {[conteudo.teoria ? 'Teórico' : '', conteudo.pratica ? 'Prático' : ''].filter(Boolean).join(' · ')}
                                                                    </small>
                                                                {/if}
                                                            </td>
                                                            <td>
                                                                {ctxs.length > 0
                                                                    ? ctxs.map((c) => c.sigla ? `${c.sigla} — ${c.titulo}` : c.titulo).join(' · ')
                                                                    : SEM_DATA}
                                                            </td>
                                                            <td>
                                                                {prog && prog.total > 0 ? `${prog.feitos}/${prog.total} evento(s)` : SEM_DATA}
                                                            </td>
                                                            <td>
                                                                <Selo tom={tomSituacao(conteudo.situacao)} tamanho="sm">
                                                                    {ROTULOS_SITUACAO[conteudo.situacao]}
                                                                </Selo>
                                                            </td>
                                                        </TableBodyRow>
                                                    {/each}
                                                </tbody>
                                            </Table>
                                        </div>
                                    {/if}
                                </div>
                            {/each}
                        {/if}
                    </div>
                {/each}
            {/if}
        </section>
    {/if}
{/snippet}

{#snippet secaoDiarios()}
    {#if relatorio}
        <section class="gs-md-painel gs-hd-bloco" aria-labelledby="gs-historico-diarios">
            <div class="gs-hd-bloco-cabecalho">
                <div>
                    <h5 id="gs-historico-diarios" class="gs-hd-bloco-titulo">
                        <span class="gs-hd-bloco-icone" aria-hidden="true"><EditOutline /></span>
                        <span>Diários de aprendizagem ({diariosFiltrados.length})</span>
                    </h5>
                </div>
            </div>
            {#if diariosFiltrados.length === 0}
                <p class="sys-vazio">Nenhum diário de aprendizagem para este recorte.</p>
            {:else}
                {#each diariosVisiveis as diario (diario.id)}
                    <details class="gs-historico-registro" open>
                        <summary>
                            <span class="gs-historico-nome">{diario.titulo}</span>
                            <span class="sys-muted gs-historico-codigo">
                                {dataDoCalendario(diario.datacalendario, diario.dataevento ?? diario.data)}
                                {#if diario.starttime && diario.endtime}
                                    · {diario.starttime}–{diario.endtime}
                                {/if}
                            </span>
                            {#if diario.unidades?.length}
                                <span class="sys-muted gs-historico-codigo">
                                    {diario.unidades.map(rotuloItemComSigla).join(' · ')}
                                </span>
                            {/if}
                        </summary>
                        <dl class="gs-historico-campos">
                            <dt>Evento / Agenda</dt>
                            <dd>
                                {diario.eventos.length > 0
                                    ? diario.eventos.map((ev) => `${dataDoCalendario(ev.datacalendario, ev.data)} ${ev.starttime}–${ev.endtime} ${ev.nome}`).join(' · ')
                                    : diario.titulo}
                                {diario.agenda ? ` · ${diario.agenda}` : ''}
                            </dd>
                            <dt>Unidade(s) didática(s)</dt>
                            <dd>
                                {diario.unidades?.length
                                    ? diario.unidades.map(rotuloItemComSigla).join(' · ')
                                    : SEM_DATA}
                            </dd>
                            <dt>Curso (Moodle)</dt>
                            <dd>{diario.curso || SEM_DATA}</dd>
                            <dt>Registrado por</dt>
                            <dd>
                                {#if diario.semdesignacao}
                                    {diario.docentenome || diario.registradopor || SEM_DATA}
                                    <Selo tom="aviso" tamanho="sm">Sem designação vigente</Selo>
                                {:else}
                                    {diario.registradopor || SEM_DATA}
                                {/if}
                                <span class="sys-muted gs-historico-codigo">· atualizado em {dataHora(diario.data)}</span>
                            </dd>
                            <dt>Observação</dt>
                            <dd class="gs-historico-observacao">{diario.observacao || SEM_DATA}</dd>
                            <dt>Fatos observados</dt>
                            <dd>
                                {diario.fatosdetalhe?.length
                                    ? diario.fatosdetalhe.map(rotuloItemComSigla).join(' · ')
                                    : (diario.fatos.length > 0 ? diario.fatos.join(' · ') : SEM_DATA)}
                            </dd>
                            <dt>Metodologias didáticas</dt>
                            <dd>
                                {diario.metodologiasdetalhe?.length
                                    ? diario.metodologiasdetalhe.map(rotuloItemComSigla).join(' · ')
                                    : (diario.metodologias.length > 0 ? diario.metodologias.join(' · ') : SEM_DATA)}
                            </dd>
                            <dt>Ementas</dt>
                            <dd>{diario.ementas.length > 0 ? diario.ementas.join(' · ') : SEM_DATA}</dd>
                            <dt>Conteúdos curriculares</dt>
                            <dd>{diario.conteudos.length > 0 ? diario.conteudos.join(' · ') : SEM_DATA}</dd>
                        </dl>
                    </details>
                {/each}
                <Paginacao pagina={paginaAtualDiarios} paginas={totalPagDiarios}
                    rotulo="diários de aprendizagem" aoMudar={(nova) => (paginaDiarios = nova)} />
            {/if}
        </section>
    {/if}
{/snippet}

{#snippet secaoRotinas()}
    {#if relatorio}
        <section class="gs-md-painel gs-hd-bloco" aria-labelledby="gs-historico-rotinas">
            <div class="gs-hd-bloco-cabecalho">
                <div>
                    <h5 id="gs-historico-rotinas" class="gs-hd-bloco-titulo">
                        <span class="gs-hd-bloco-icone" aria-hidden="true"><ClipboardListOutline /></span>
                        <span>Diários de rotina ({totalRegistrosRotinaFiltrados} registro(s))</span>
                    </h5>
                </div>
            </div>
            {#if existemRotinasGeraisSemUnidade}
                <label class="gs-historico-check">
                    <input type="checkbox" class="sys-caixa-selecao" bind:checked={incluirRotinasGerais}
                        onchange={() => (paginaRotinas = 1)} />
                    <span>Incluir registros gerais do curso (sem unidade didática vinculada)</span>
                </label>
            {/if}

            {#if rotinasFiltradas.length === 0}
                <p class="sys-vazio">Nenhum diário de rotina para este recorte.</p>
            {:else}
                {#each rotinasVisiveis as rotina (rotina.id)}
                    <details class="gs-historico-registro" open>
                        <summary>
                            <span class="gs-historico-nome">{rotina.title}</span>
                            <Selo tom={rotina.arquivada ? 'sucesso' : 'info'} tamanho="sm">
                                {formatarEtapaFluxo(rotina.arquivada, rotina.etapaatual)}
                            </Selo>
                            <span class="sys-muted gs-historico-codigo">
                                {rotina.curso} · {rotina.registros.length} registro(s)
                            </span>
                        </summary>

                        <dl class="gs-historico-campos">
                            <dt>Modalidade</dt>
                            <dd>
                                {rotina.modalidadenome || SEM_DATA}
                                {rotina.tiponome ? ` · Fluxo: ${rotina.tiponome}` : ''}
                            </dd>
                            <dt>Enviado por</dt>
                            <dd>{rotina.criadopor || SEM_DATA} em {dataHora(rotina.timecreated)}</dd>
                            <dt>Progresso do fluxo</dt>
                            <dd>
                                {rotina.etapasconcluidas} de {rotina.etapastotal} etapa(s)
                                {#if rotina.arquivada && rotina.arquivadaem > 0}
                                    · Arquivado em {dataHora(rotina.arquivadaem)}
                                {/if}
                            </dd>
                            <dt>Dias na matriz</dt>
                            <dd>{formatarDiasMatriz(rotina.dias)}</dd>
                            {#if rotina.pareceres.length > 0}
                                <dt>Pareceres</dt>
                                <dd>
                                    <ul class="gs-historico-sublista">
                                        {#each rotina.pareceres as parecer, idx (idx)}
                                            <li>
                                                <strong>{parecer.usuario}</strong> ({dataHora(parecer.timemodified)}):
                                                {parecer.parecer}
                                            </li>
                                        {/each}
                                    </ul>
                                </dd>
                            {/if}
                        </dl>

                        <div class="overflow-x-auto">
                            <Table hoverable={true} striped={true} border={false} class="sys-tabela"
                                aria-label={`Registros de ${rotina.title}`}>
                                <thead>
                                    <tr>
                                        <th scope="col">Data</th>
                                        <th scope="col">Legendas</th>
                                        <th scope="col">Descrição</th>
                                        <th scope="col">Turma / Subturmas</th>
                                        <th scope="col">Unidades didáticas</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {#each rotina.registros as reg (reg.id)}
                                        <TableBodyRow>
                                            <td class="gs-historico-nowrap">{dataDoCalendario(reg.datacalendario, reg.data)}</td>
                                            <td>
                                                {reg.legendas.length > 0
                                                    ? reg.legendas.map(rotuloItemComSigla).join(' · ')
                                                    : SEM_DATA}
                                            </td>
                                            <td class="gs-historico-observacao">{reg.descricao || SEM_DATA}</td>
                                            <td>
                                                {reg.turma || 'Todo o curso'}
                                                {#if reg.subturmas.length > 0}
                                                    <span class="gs-historico-sub">{reg.subturmas.join(', ')}</span>
                                                {/if}
                                            </td>
                                            <td>
                                                {reg.unidades.length > 0
                                                    ? reg.unidades.map(rotuloUnidadeRef).join(' · ')
                                                    : 'Geral do curso'}
                                            </td>
                                        </TableBodyRow>
                                    {/each}
                                </tbody>
                            </Table>
                        </div>
                    </details>
                {/each}
                <Paginacao pagina={paginaAtualRotinas} paginas={totalPagRotinas}
                    rotulo="diários de rotina" aoMudar={(nova) => (paginaRotinas = nova)} />
            {/if}
        </section>
    {/if}
{/snippet}

{#snippet secaoQuestionarios()}
    {#if relatorio}
        <section class="gs-md-painel gs-hd-bloco" aria-labelledby="gs-historico-questionarios">
            <div class="gs-hd-bloco-cabecalho">
                <div>
                    <h5 id="gs-historico-questionarios" class="gs-hd-bloco-titulo">
                        <span class="gs-hd-bloco-icone" aria-hidden="true"><QuestionCircleOutline /></span>
                        <span>Questionários ({totalTentativasFiltradas} tentativa(s))</span>
                    </h5>
                </div>
            </div>
            <p class="sys-muted gs-historico-nota">
                {cursosQuestionariosFiltrados.length} curso(s) do Moodle ·
                {totalQuizzesFiltrados} questionário(s) ·
                {totalTentativasFiltradas} tentativa(s)
            </p>
            {#if cursosQuestionariosFiltrados.length === 0}
                <p class="sys-vazio">Nenhuma tentativa finalizada de questionário para este recorte.</p>
            {:else}
                {#each cursosQuestionariosFiltrados as curso (curso.id)}
                    <div class="gs-historico-questionario-curso">
                        <h4 class="gs-passo-subtitulo">{curso.nome}</h4>
                        {#each curso.quizzes as quiz (quiz.id)}
                            <div class="gs-historico-quiz">
                                <h5>{quiz.nome}</h5>
                                {#each quiz.tentativas as tentativa (tentativa.id)}
                                    <details class="gs-historico-registro" open>
                                        <summary>
                                            <span class="gs-historico-nome">Tentativa {tentativa.numero}</span>
                                            <Selo tom="info" tamanho="sm">{resumoTentativa(tentativa)}</Selo>
                                            {#if tentativa.nota !== null}
                                                <Selo tom="neutro" tamanho="sm">Nota {formatarNota(tentativa.nota)}</Selo>
                                            {/if}
                                            <span class="sys-muted gs-historico-codigo">
                                                Concluída em {dataHora(tentativa.fim)}
                                            </span>
                                        </summary>
                                        <p class="sys-muted gs-historico-nota">
                                            Início: {dataHora(tentativa.inicio)} · Fim: {dataHora(tentativa.fim)}
                                        </p>
                                        {#if tentativa.questoes.length === 0}
                                            <p class="sys-vazio">Nenhuma questão registrada nesta tentativa.</p>
                                        {:else}
                                            <div class="overflow-x-auto">
                                                <Table hoverable={true} striped={true} border={false} class="sys-tabela"
                                                    aria-label={`Questões da tentativa ${tentativa.numero} de ${quiz.nome}`}>
                                                    <thead>
                                                        <tr>
                                                            <th scope="col">Questão</th>
                                                            <th scope="col">Acerto</th>
                                                            <th scope="col">Pontuação</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        {#each tentativa.questoes as questao (questao.id)}
                                                            <TableBodyRow>
                                                                <td>{questao.nome}</td>
                                                                <td>
                                                                    <Selo tom={tomAcerto(questao.percentual)} tamanho="sm">
                                                                        {questao.percentual}%
                                                                    </Selo>
                                                                </td>
                                                                <td>
                                                                    {formatarNota(questao.nota)} / {formatarNota(questao.maximo)}
                                                                </td>
                                                            </TableBodyRow>
                                                        {/each}
                                                    </tbody>
                                                </Table>
                                            </div>
                                        {/if}
                                    </details>
                                {/each}
                            </div>
                        {/each}
                    </div>
                {/each}
            {/if}
        </section>
    {/if}
{/snippet}

{#snippet secaoAvaliacoes()}
    {#if relatorio}
        <section class="gs-md-painel gs-hd-bloco" aria-labelledby="gs-historico-avaliacoes">
            <div class="gs-hd-bloco-cabecalho">
                <div>
                    <h5 id="gs-historico-avaliacoes" class="gs-hd-bloco-titulo">
                        <span class="gs-hd-bloco-icone" aria-hidden="true"><ChartMixedOutline /></span>
                        <span>Avaliações da unidade didática e notas obtidas</span>
                    </h5>
                </div>
            </div>
            {#if linhasAvaliacoes.length === 0}
                <p class="sys-vazio">Nenhuma avaliação ou nota para este recorte.</p>
            {:else}
                <div class="overflow-x-auto">
                    <Table hoverable={true} striped={true} border={false} class="sys-tabela"
                        aria-label="Avaliações da unidade didática">
                        <thead>
                            <tr>
                                {#if !unidadeFiltro}
                                    <th scope="col">Unidade didática</th>
                                {/if}
                                <th scope="col">Avaliação</th>
                                <th scope="col">Modalidades</th>
                                <th scope="col">Ementa</th>
                                <th scope="col">Quizzes vinculados</th>
                                <th scope="col">Nota obtida</th>
                            </tr>
                        </thead>
                        <tbody>
                            {#each linhasAvaliacoes as linha (linha.chave)}
                                <TableBodyRow>
                                    {#if !unidadeFiltro}
                                        <td>
                                            {linha.unidade}
                                            {#if linha.unidadeCodigo && linha.unidadeCodigo !== linha.unidade}
                                                <span class="sys-muted gs-historico-codigo">({linha.unidadeCodigo})</span>
                                            {/if}
                                        </td>
                                    {/if}
                                    <td>
                                        <strong>{linha.avaliacao}</strong>
                                        {#if linha.sigla}
                                            <span class="sys-muted gs-historico-codigo">({linha.sigla})</span>
                                        {/if}
                                        {#if linha.descricao}
                                            <small class="gs-historico-descricao">{linha.descricao}</small>
                                        {/if}
                                    </td>
                                    <td>{linha.tipos.length > 0 ? linha.tipos.join(', ') : SEM_DATA}</td>
                                    <td>{linha.ementa || (linha.isNotaUnidade ? 'Geral da unidade' : 'Sem recorte de ementa')}</td>
                                    <td>{linha.quizzes.length > 0 ? linha.quizzes.join(', ') : SEM_DATA}</td>
                                    <td>
                                        {#if linha.nota !== null}
                                            <span class="gs-hd-nota-tag gs-hd-nota-preenchida">
                                                {formatarNota(linha.nota)}
                                            </span>
                                        {:else}
                                            <span class="sys-muted">{SEM_DATA}</span>
                                        {/if}
                                    </td>
                                </TableBodyRow>
                            {/each}
                        </tbody>
                    </Table>
                </div>
            {/if}
        </section>
    {/if}
{/snippet}

{#snippet miolo()}
    {#if erro}
        <div class="gs-md-avisos">
            <Alerta tom="erro" papel="alert">{erro}</Alerta>
        </div>
    {/if}

    <div class="gs-md-corpo gs-hd-corpo">
        <aside class="gs-md-lateral" aria-label="Filtros e dados do discente">
            <h4 class="gs-md-secao">Filtros</h4>
            <div class="gs-md-campos gs-hd-filtros">
                <div class="gs-hd-campo">
                    <label class="sys-label" for="gs-hd-discente">Discente</label>
                    <select id="gs-hd-discente" class="sys-selecao gs-hd-select" value={usuarioId}
                        onchange={escolherUsuario} disabled={carregandoUsuarios || carregando}
                        aria-label="Discente do relatório">
                        <option value={0}>Selecione um discente</option>
                        {#each usuarios as usuario (usuario.id)}
                            <option value={usuario.id}>{usuario.nome} ({usuario.username})</option>
                        {/each}
                    </select>
                </div>

                <div class="gs-hd-campo">
                    <label class="sys-label" for="gs-hd-curso">Curso acadêmico</label>
                    <select id="gs-hd-curso" class="sys-selecao gs-hd-select" value={cursoFiltro}
                        onchange={escolherCursoFiltro}
                        disabled={!relatorio || (relatorio?.cursos.length ?? 0) === 0}
                        aria-label="Curso acadêmico do discente">
                        <option value={0}>Todos os cursos</option>
                        {#each relatorio?.cursos ?? [] as curso (curso.id)}
                            <option value={curso.id}>{curso.nome}</option>
                        {/each}
                    </select>
                </div>

                <div class="gs-hd-campo">
                    <label class="sys-label" for="gs-hd-unidade">Unidade didática</label>
                    <select id="gs-hd-unidade" class="sys-selecao gs-hd-select" value={unidadeFiltro}
                        onchange={escolherUnidadeFiltro}
                        disabled={!relatorio || unidadesDisponiveis.length === 0}
                        aria-label="Unidade didática do discente">
                        <option value={0}>Todas as unidades didáticas</option>
                        {#each unidadesDisponiveis as unidade (unidade.id)}
                            <option value={unidade.id}>
                                {unidade.nome}{unidade.codigo && unidade.codigo !== unidade.nome ? ` (${unidade.codigo})` : ''}
                            </option>
                        {/each}
                    </select>
                </div>

                {#if cursoFiltro > 0 || unidadeFiltro > 0}
                    <div class="gs-hd-filtro-acoes">
                        <button type="button" class="gs-md-botao gs-md-botao-contorno gs-hd-btn-compacto"
                            onclick={limparFiltros}>
                            Limpar recorte
                        </button>
                    </div>
                {/if}
            </div>

            {#if carregandoUsuarios}
                <p class="gs-md-vazio gs-hd-aviso-lateral" role="status" aria-busy="true">Carregando discentes…</p>
            {:else if usuarios.length === 0}
                <p class="gs-md-vazio gs-hd-aviso-lateral">Nenhum discente cadastrado em subturma.</p>
            {/if}

            {#if relatorio}
                <h4 class="gs-md-secao" id="gs-hd-dados-discente">Dados do discente</h4>
                <div class="gs-md-preenchimento">
                    <span>Frequência no recorte</span>
                    <span class="gs-md-preenchimento-linha">
                        <span class="gs-md-progresso" role="progressbar" aria-label="Frequência no recorte"
                            aria-valuemin={0} aria-valuemax={100}
                            aria-valuenow={resumoFrequenciaNumero ?? undefined}
                            aria-valuetext={resumoFrequenciaTexto}>
                            <span class="gs-md-progresso-barra"
                                class:gs-hd-barra-aviso={frequenciaEmAlerta}
                                class:gs-hd-barra-sucesso={!frequenciaEmAlerta && resumoFrequenciaNumero !== null}
                                style:width={`${Math.min(100, Math.max(0, resumoFrequenciaNumero ?? 0))}%`}></span>
                        </span>
                        <strong>{resumoFrequenciaTexto}</strong>
                    </span>
                </div>

                <ul class="gs-md-vinculos" aria-labelledby="gs-hd-dados-discente">
                    <li class="gs-md-vinculo">
                        <span class="gs-md-vinculo-icone" aria-hidden="true"><UserOutline /></span>
                        <span class="gs-md-vinculo-nome">
                            <span class="gs-hd-vinculo-rotulo">Discente</span>
                            {relatorio.usuario.nome}
                            <span class="gs-hd-vinculo-sub">{relatorio.usuario.username}</span>
                        </span>
                    </li>
                    <li class="gs-md-vinculo">
                        <span class="gs-md-vinculo-icone" aria-hidden="true"><GraduationCapOutline /></span>
                        <span class="gs-md-vinculo-nome">
                            <span class="gs-hd-vinculo-rotulo">Curso acadêmico</span>
                            {nomeCursoFiltro || 'Todos os cursos acadêmicos'}
                        </span>
                    </li>
                    <li class="gs-md-vinculo">
                        <span class="gs-md-vinculo-icone" aria-hidden="true"><LayersOutline /></span>
                        <span class="gs-md-vinculo-nome">
                            <span class="gs-hd-vinculo-rotulo">Unidade didática</span>
                            {nomeUnidadeFiltro || 'Todas as unidades didáticas'}
                        </span>
                    </li>
                    {#if periodoRecorteTexto}
                        <li class="gs-md-vinculo">
                            <span class="gs-md-vinculo-icone" aria-hidden="true"><CalendarMonthOutline /></span>
                            <span class="gs-md-vinculo-nome">
                                <span class="gs-hd-vinculo-rotulo">Período</span>
                                {periodoRecorteTexto}
                            </span>
                        </li>
                    {/if}
                </ul>
            {/if}
        </aside>

        <section class="gs-md-conteudo" aria-labelledby="gs-hd-conteudo-titulo">
            <h4 class="gs-md-secao" id="gs-hd-conteudo-titulo">Seções do relatório discente</h4>

            {#if carregando}
                <div class="gs-md-painel">
                    <p class="sys-muted gs-hd-sem-margem" role="status" aria-busy="true">
                        Carregando o relatório do discente…
                    </p>
                </div>
            {:else if !relatorio}
                {#if !carregandoUsuarios && usuarios.length > 0}
                    <div class="gs-md-painel gs-hd-estado-inicial">
                        <span class="gs-hd-estado-icone" aria-hidden="true"><GraduationCapOutline /></span>
                        <p class="gs-md-nota">
                            Selecione um discente nos filtros ao lado para visualizar o relatório discente.
                        </p>
                    </div>
                {/if}
            {:else}
                <div class="gs-md-abas" role="tablist" aria-labelledby="gs-hd-conteudo-titulo">
                    {#each SECOES as item, indice (item.chave)}
                        {@const qtd = contagemSecao(item.chave)}
                        <button type="button" role="tab" id={`gs-hd-aba-${item.chave}`}
                            aria-controls={`gs-hd-painel-${item.chave}`}
                            aria-selected={secao === item.chave}
                            tabindex={secao === item.chave ? 0 : -1}
                            class="gs-md-aba"
                            bind:this={botoesAba[indice]}
                            onclick={() => trocarSecao(item.chave)}
                            onkeydown={(evento) => teclarAba(evento, indice)}>
                            {@render iconeSecao(item.chave)}
                            <span>{item.rotulo}{qtd !== null ? ` (${qtd})` : ''}</span>
                        </button>
                    {/each}
                </div>

                <div class="gs-hd-tabpanel" role="tabpanel" id={`gs-hd-painel-${secao}`}
                    aria-labelledby={`gs-hd-aba-${secao}`}>
                    {#if secao === 'geral'}
                        {@render visaoGeral()}
                    {:else if secao === 'frequencia'}
                        {@render secaoFrequencia()}
                    {:else if secao === 'presenca_discente'}
                        {@render secaoPresencaDiscente()}
                    {:else if secao === 'programacao'}
                        {@render secaoProgramacao()}
                    {:else if secao === 'plano'}
                        {@render secaoPlano()}
                    {:else if secao === 'ementas'}
                        {@render secaoEmentas()}
                    {:else if secao === 'diarios'}
                        {@render secaoDiarios()}
                    {:else if secao === 'rotinas'}
                        {@render secaoRotinas()}
                    {:else if secao === 'questionarios'}
                        {@render secaoQuestionarios()}
                    {:else}
                        {@render secaoAvaliacoes()}
                    {/if}
                </div>
            {/if}
        </section>
    </div>
{/snippet}

{#snippet corpo()}
    <div class="gs-md gs-hd-md" class:gs-hd-md-drawer={!naPagina}>
        <header class="gs-md-cabecalho">
            <span class="gs-md-cabecalho-icone" aria-hidden="true"><GraduationCapOutline /></span>
            <div class="gs-md-cabecalho-texto">
                <span class="gs-md-sobrelinha">Relatórios · Relatório discente</span>
                <h3 id="gs-historico-titulo">
                    {#if relatorio}
                        {relatorio.usuario.nome} ({relatorio.usuario.username})
                    {:else}
                        Relatório discente
                    {/if}
                </h3>
                {#if relatorio}
                    <p class="gs-md-subtitulo">
                        {nomeCursoFiltro || 'Todos os cursos acadêmicos'} · {nomeUnidadeFiltro || 'Todas as unidades didáticas'}
                    </p>
                {/if}
            </div>
            {#if relatorio}
                <span class="gs-md-contagens">
                    <span class="gs-md-contagem">
                        {programacaoFiltrada.length} {programacaoFiltrada.length === 1 ? 'evento' : 'eventos'}
                    </span>
                    <span class="gs-md-contagem" class:gs-md-contagem-aviso={frequenciaEmAlerta}>
                        Freq. {resumoFrequenciaTexto}
                    </span>
                    {#if periodoRecorteTexto}
                        <span class="gs-md-contagem">{periodoRecorteTexto}</span>
                    {/if}
                </span>
            {/if}
            {#if !naPagina}
                <button type="button" class="gs-md-voltar" onclick={fechar}>
                    <CloseOutline /> Fechar
                </button>
            {/if}
        </header>

        {@render miolo()}
    </div>
{/snippet}

{#if embutido}
    {@render miolo()}
{:else if naPagina}
    <section class="gs-painel-relatorio" aria-label="Relatório discente">
        <div class="gs-conteudo gs-relatorio">
            {@render corpo()}
        </div>
    </section>
{:else}
    <div class="sys-painel-fundo" onclick={fechar} aria-hidden="true"></div>
    <div class="sys-painel gs-hd-drawer" role="dialog" aria-modal="true" aria-labelledby="gs-historico-titulo" tabindex="-1"
        bind:this={painel}>
        {@render corpo()}
    </div>
{/if}

<style>
    /* ------------------------------------------------ Padrão Moderno (gs-md-* da Gestão) */

    .gs-hd-drawer {
        padding: 0;
        gap: 0;
    }

    .gs-hd-md-drawer {
        flex: 1 1 auto;
        min-height: 0;
        border: 0;
        box-shadow: none;
    }

    .gs-hd-corpo {
        grid-template-columns: 20rem minmax(0, 1fr);
    }

    .gs-hd-campo {
        display: grid;
        gap: 0.15rem;
        min-width: 0;
    }

    .gs-hd-campo .sys-label {
        margin-bottom: 0.1rem;
        font-size: 0.8rem;
    }

    .gs-hd-select {
        width: 100%;
        min-width: 0;
        min-height: 2.15rem;
        padding: 0.35rem 0.6rem;
        border-radius: 0;
        font-size: 0.84rem;
    }

    .gs-hd-filtro-acoes {
        display: flex;
        justify-content: flex-start;
        padding-top: 0.25rem;
    }

    .gs-hd-aviso-lateral {
        padding-top: 0.5rem;
    }

    .gs-hd-vinculo-rotulo {
        display: block;
        font-size: 0.7rem;
        font-weight: 600;
        letter-spacing: 0.05em;
        text-transform: uppercase;
        color: var(--sys-muted);
    }

    .gs-hd-vinculo-sub {
        display: block;
        font-size: 0.78rem;
        font-weight: 400;
        color: var(--sys-muted);
    }

    .gs-hd-sem-margem {
        margin: 0;
    }

    .gs-hd-estado-inicial {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        gap: 0.6rem;
        padding: 2.25rem 1rem;
        text-align: center;
        background: var(--sys-fundo-subtil);
    }

    .gs-hd-estado-icone {
        display: grid;
        place-items: center;
        width: 2.75rem;
        height: 2.75rem;
        border: 1px solid var(--color-primary-200);
        background: var(--color-primary-50);
        color: var(--color-primary-700);
    }

    .gs-hd-estado-icone :global(svg) {
        width: 1.4rem;
        height: 1.4rem;
    }

    .gs-hd-tabpanel {
        display: grid;
        gap: 0.75rem;
        align-content: start;
        min-width: 0;
    }

    /* 6 Indicadores (KPIs) no desenho .gs-md-indicadores */
    .gs-hd-indicadores {
        grid-template-columns: repeat(auto-fit, minmax(9.5rem, 1fr));
    }

    .gs-hd-indicador-btn {
        border: 0;
        border-inline-start: 3px solid var(--color-primary-700);
        font: inherit;
        text-align: left;
        cursor: pointer;
        transition: background-color 0.15s ease;
    }

    .gs-hd-indicador-btn:hover {
        background: var(--color-primary-50);
    }

    .gs-hd-indicador-btn:focus-visible {
        outline: 2px solid var(--color-primary-700);
        outline-offset: 2px;
    }

    .gs-hd-indicador-btn.gs-hd-ind-sucesso {
        border-inline-start-color: var(--color-success);
    }

    .gs-hd-indicador-btn.gs-hd-ind-aviso {
        border-inline-start-color: var(--color-warning);
    }

    .gs-hd-ind-dt {
        display: flex;
        align-items: center;
        gap: 0.35rem;
        font-size: 0.7rem;
        font-weight: 600;
        letter-spacing: 0.05em;
        text-transform: uppercase;
        color: var(--sys-muted);
    }

    .gs-hd-ind-dt :global(svg) {
        width: 0.9rem;
        height: 0.9rem;
        flex: none;
        color: var(--color-primary-700);
    }

    .gs-hd-ind-dd {
        font-size: 1.25rem;
        font-weight: 700;
        font-variant-numeric: tabular-nums;
        color: var(--color-primary-800);
        line-height: 1.2;
    }

    /* Grade da Visão Geral */
    .gs-hd-grade {
        display: grid;
        grid-template-columns: minmax(0, 1.75fr) minmax(17rem, 1fr);
        gap: 0.75rem;
        align-items: start;
    }

    .gs-hd-resumo-col {
        display: grid;
        gap: 0.75rem;
        min-width: 0;
    }

    /* Painel interno plano (.gs-md-painel) */
    .gs-hd-bloco {
        display: grid;
        gap: 0.75rem;
        align-content: start;
        background: var(--sys-superficie);
    }

    .gs-hd-bloco-cabecalho {
        display: flex;
        flex-wrap: wrap;
        align-items: flex-start;
        justify-content: space-between;
        gap: 0.5rem 0.75rem;
        padding-bottom: 0.5rem;
        border-bottom: 1px solid var(--color-base-200);
    }

    .gs-hd-bloco-titulo {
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

    .gs-hd-bloco-icone {
        display: inline-flex;
        color: var(--color-primary-700);
    }

    .gs-hd-bloco-icone :global(svg) {
        width: 1rem;
        height: 1rem;
    }

    .gs-hd-bloco-acoes {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.4rem;
    }

    /* Toggle Próximos eventos / Todos os eventos no padrão .gs-md-aba */
    .gs-hd-aba-sm {
        padding: 0.25rem 0.55rem;
        font-size: 0.78rem;
    }

    .gs-hd-aba-sm[aria-pressed='true'] {
        border-color: var(--color-primary-700);
        background: var(--color-primary-700);
        color: var(--color-primary-content);
    }

    .gs-hd-btn-compacto {
        padding: 0.25rem 0.6rem;
        font-size: 0.78rem;
    }

    .gs-hd-btn-compacto :global(svg) {
        width: 0.85rem;
        height: 0.85rem;
    }

    .gs-hd-link {
        display: inline-flex;
        align-items: center;
        gap: 0.15rem;
        padding: 0;
        border: 0;
        background: none;
        font: inherit;
        font-size: 0.78rem;
        font-weight: 600;
        color: var(--color-primary-700);
        cursor: pointer;
    }

    .gs-hd-link:hover {
        text-decoration: underline;
    }

    .gs-hd-link:focus-visible,
    .gs-hd-row-link:focus-visible,
    .gs-hd-nota-item:focus-visible,
    .gs-hd-pag-btn:focus-visible,
    .gs-hd-pag-num:focus-visible {
        outline: 2px solid var(--color-primary-700);
        outline-offset: 2px;
    }

    .gs-hd-link :global(svg) {
        width: 0.85rem;
        height: 0.85rem;
    }

    /* Tabela resumida de Programação */
    .gs-hd-vazio-acao {
        display: grid;
        justify-items: start;
        gap: 0.5rem;
    }

    .gs-hd-unidades-celula {
        display: flex;
        flex-wrap: wrap;
        gap: 0.25rem;
    }

    .gs-hd-tag-unidade {
        display: inline-flex;
        align-items: center;
        padding: 0.15rem 0.45rem;
        border: 1px solid var(--color-primary-200);
        border-inline-start: 3px solid var(--color-primary-700);
        background: var(--color-primary-50);
        color: var(--color-primary-800);
        font-size: 0.75rem;
        font-weight: 600;
    }

    .gs-hd-docente {
        display: inline-flex;
        align-items: center;
        gap: 0.3rem;
        font-size: 0.8rem;
        color: var(--sys-texto);
    }

    .gs-hd-docente :global(svg) {
        width: 0.9rem;
        height: 0.9rem;
        color: var(--sys-muted);
        flex: none;
    }

    .gs-hd-registro-tag {
        display: inline-flex;
        align-items: center;
        gap: 0.25rem;
        padding: 0.15rem 0.45rem;
        border: 1px solid var(--color-base-300);
        background: var(--sys-fundo-subtil);
        color: var(--sys-muted);
        font-size: 0.75rem;
        font-weight: 600;
        white-space: nowrap;
    }

    .gs-hd-registro-tag.gs-hd-registro-ok {
        border-color: var(--color-success);
        background: color-mix(in oklab, var(--color-success) 12%, var(--sys-superficie));
        color: var(--gs-cor-verde);
    }

    .gs-hd-registro-tag :global(svg) {
        width: 0.85rem;
        height: 0.85rem;
    }

    .gs-hd-col-seta {
        width: 1.75rem;
        text-align: right;
    }

    .gs-hd-row-link {
        display: inline-grid;
        place-items: center;
        width: 1.5rem;
        height: 1.5rem;
        padding: 0;
        border: 1px solid transparent;
        background: transparent;
        color: var(--sys-muted);
        cursor: pointer;
    }

    .gs-hd-row-link:hover {
        border-color: var(--color-primary-700);
        background: var(--color-primary-50);
        color: var(--color-primary-700);
    }

    .gs-hd-row-link :global(svg) {
        width: 0.95rem;
        height: 0.95rem;
    }

    /* Rodapé e paginação plana da tabela resumida */
    .gs-hd-tabela-rodape {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.6rem;
        padding-top: 0.5rem;
        border-top: 1px solid var(--color-base-200);
    }

    .gs-hd-contagem {
        font-size: 0.78rem;
    }

    .gs-hd-paginacao {
        display: inline-flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.25rem;
    }

    .gs-hd-pag-btn {
        display: inline-flex;
        align-items: center;
        gap: 0.2rem;
        padding: 0.25rem 0.55rem;
        border: 1px solid var(--color-base-300);
        border-radius: 0;
        background: var(--sys-superficie);
        color: var(--sys-texto);
        font: inherit;
        font-size: 0.76rem;
        font-weight: 500;
        cursor: pointer;
    }

    .gs-hd-pag-btn:hover:not(:disabled) {
        border-color: var(--color-primary-700);
        background: var(--color-primary-50);
    }

    .gs-hd-pag-btn:disabled {
        opacity: 0.5;
        cursor: not-allowed;
    }

    .gs-hd-pag-btn :global(svg) {
        width: 0.8rem;
        height: 0.8rem;
    }

    .gs-hd-pag-num {
        min-width: 1.75rem;
        height: 1.75rem;
        padding: 0 0.35rem;
        border: 1px solid var(--color-base-300);
        border-radius: 0;
        background: var(--sys-superficie);
        color: var(--sys-texto);
        font: inherit;
        font-size: 0.76rem;
        font-weight: 600;
        cursor: pointer;
    }

    .gs-hd-pag-num:hover {
        border-color: var(--color-primary-700);
        background: var(--color-primary-50);
    }

    .gs-hd-pag-num.gs-hd-pag-ativa {
        border-color: var(--color-primary-700);
        background: var(--color-primary-700);
        color: var(--color-primary-content);
    }

    .gs-hd-pag-reticencias {
        padding: 0 0.2rem;
        color: var(--sys-muted);
        font-size: 0.78rem;
    }

    /* Quadro resumo: Frequência da unidade didática */
    .gs-hd-freq-lista {
        display: grid;
        gap: 0.65rem;
        list-style: none;
        margin: 0;
        padding: 0;
    }

    .gs-hd-freq-linha {
        display: flex;
        align-items: baseline;
        justify-content: space-between;
        gap: 0.5rem;
        margin-bottom: 0.25rem;
        font-size: 0.82rem;
    }

    .gs-hd-freq-nome {
        color: var(--sys-texto);
        font-weight: 500;
    }

    .gs-hd-freq-pct {
        color: var(--color-primary-800);
        font-variant-numeric: tabular-nums;
        white-space: nowrap;
    }

    .gs-hd-barra-trilha {
        height: 0.45rem;
    }

    .gs-hd-barra-sucesso { background: var(--color-success); }
    .gs-hd-barra-aviso { background: var(--color-warning); }
    .gs-hd-barra-erro { background: var(--color-error); }
    .gs-hd-barra-info { background: var(--color-info); }
    .gs-hd-barra-vazia { background: var(--color-base-300); }

    /* Quadro resumo: Ausências por motivo (donut + legenda) */
    .gs-hd-ausencias-grid {
        display: grid;
        grid-template-columns: 8.25rem minmax(0, 1fr);
        align-items: center;
        gap: 0.75rem;
    }

    .gs-hd-donut {
        position: relative;
        width: 8.25rem;
        height: 8.25rem;
    }

    .gs-hd-donut-centro {
        position: absolute;
        inset: 0;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        pointer-events: none;
        text-align: center;
    }

    .gs-hd-donut-centro strong {
        font-size: 1.35rem;
        font-weight: 700;
        line-height: 1.05;
        color: var(--color-primary-800);
        font-variant-numeric: tabular-nums;
    }

    .gs-hd-donut-centro span {
        font-size: 0.72rem;
        color: var(--sys-muted);
    }

    .gs-hd-motivos-lista {
        display: grid;
        gap: 0.4rem;
        list-style: none;
        margin: 0;
        padding: 0;
        min-width: 0;
    }

    .gs-hd-motivos-lista li {
        display: grid;
        grid-template-columns: auto minmax(0, 1fr) auto;
        align-items: center;
        gap: 0.45rem;
        font-size: 0.78rem;
    }

    .gs-hd-motivo-cor {
        width: 0.65rem;
        height: 0.65rem;
        flex: none;
    }

    .gs-hd-motivo-rotulo {
        min-width: 0;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
        color: var(--sys-texto);
    }

    .gs-hd-motivo-valor {
        color: var(--sys-texto);
        font-variant-numeric: tabular-nums;
        white-space: nowrap;
    }

    /* Quadro resumo: Avaliações e notas */
    .gs-hd-nota-item {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.5rem;
        width: 100%;
        padding: 0.45rem 0.6rem;
        border: 0;
        border-inline-start: 3px solid var(--color-base-300);
        background: var(--sys-fundo-subtil);
        font: inherit;
        font-size: 0.82rem;
        color: var(--sys-texto);
        text-align: left;
        cursor: pointer;
    }

    .gs-hd-nota-item.gs-hd-nota-item-ok {
        border-inline-start-color: var(--color-primary-700);
    }

    .gs-hd-nota-item:hover {
        background: var(--color-primary-50);
    }

    .gs-hd-nota-nome {
        font-weight: 500;
        min-width: 0;
    }

    .gs-hd-nota-valor-wrap {
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
        flex: none;
        color: var(--sys-muted);
    }

    .gs-hd-nota-valor-wrap :global(svg) {
        width: 0.9rem;
        height: 0.9rem;
    }

    .gs-hd-nota-tag {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 2.25rem;
        padding: 0.15rem 0.45rem;
        border: 1px solid var(--color-base-300);
        background: var(--sys-superficie);
        color: var(--sys-muted);
        font-weight: 700;
        font-variant-numeric: tabular-nums;
    }

    .gs-hd-nota-tag.gs-hd-nota-preenchida {
        border-color: var(--color-success);
        background: color-mix(in oklab, var(--color-success) 14%, var(--sys-superficie));
        color: var(--gs-cor-verde);
    }

    /* ------------------------------------------------ Seções detalhadas (padrão plano da Gestão) */

    .gs-historico-nota {
        margin: 0 0 0.5rem;
        font-size: 0.82rem;
    }

    .gs-historico-codigo {
        font-size: 0.78rem;
        margin-left: 0.35rem;
    }

    .gs-historico-sub {
        display: block;
        font-size: 0.78rem;
        color: var(--sys-muted);
        margin-top: 0.15rem;
    }

    .gs-historico-nowrap {
        white-space: nowrap;
    }

    .gs-historico-selos {
        display: flex;
        flex-wrap: wrap;
        gap: 0.35rem;
        align-items: center;
    }

    .gs-historico-descricao {
        display: block;
        color: var(--sys-muted);
        font-weight: 400;
        margin-top: 0.15rem;
    }

    .gs-historico-curso-frequencia {
        margin: 0.25rem 0 0.5rem;
        font-size: 0.95rem;
        font-weight: 700;
        color: var(--color-primary-800);
    }

    .gs-historico-registro {
        border: 1px solid var(--color-base-300);
        border-inline-start: 3px solid var(--color-primary-700);
        border-radius: 0;
        background: var(--sys-superficie);
        padding: 0.65rem 0.85rem;
        margin-bottom: 0.6rem;
    }

    .gs-historico-registro > summary {
        cursor: pointer;
        display: flex;
        flex-wrap: wrap;
        gap: 0.4rem 0.65rem;
        align-items: center;
        font-weight: 650;
        color: var(--sys-texto);
    }

    .gs-historico-registro > summary:focus-visible {
        outline: 2px solid var(--color-primary-700);
        outline-offset: 2px;
    }

    .gs-historico-campos {
        display: grid;
        grid-template-columns: minmax(9rem, 13rem) minmax(0, 1fr);
        gap: 0.35rem 0.75rem;
        margin: 0.65rem 0 0.25rem;
        padding-top: 0.5rem;
        border-top: 1px solid var(--color-base-200);
        font-size: 0.82rem;
    }

    .gs-historico-campos dt {
        font-size: 0.74rem;
        font-weight: 600;
        letter-spacing: 0.04em;
        text-transform: uppercase;
        color: var(--sys-muted);
    }

    .gs-historico-campos dd {
        margin: 0;
        color: var(--sys-texto);
    }

    .gs-historico-sublista {
        margin: 0;
        padding-left: 1.15rem;
    }

    .gs-historico-observacao {
        white-space: pre-line;
    }

    .gs-historico-bloco-unidade {
        border-top: 1px solid var(--color-base-300);
        padding-top: 0.85rem;
        margin-top: 0.85rem;
    }

    .gs-historico-bloco-unidade:first-of-type {
        border-top: 0;
        padding-top: 0;
        margin-top: 0;
    }

    .gs-historico-unidade-topo {
        display: flex;
        flex-wrap: wrap;
        justify-content: space-between;
        align-items: flex-start;
        gap: 0.5rem 1rem;
        margin-bottom: 0.65rem;
        padding: 0.5rem 0.75rem;
        background: var(--sys-fundo-subtil);
        border-inline-start: 3px solid var(--color-primary-700);
    }

    .gs-historico-unidade-titulo {
        margin: 0;
        font-size: 0.95rem;
        font-weight: 700;
        color: var(--color-primary-800);
    }

    .gs-historico-meta-linha {
        margin: 0.15rem 0 0;
        font-size: 0.8rem;
    }

    .gs-historico-ementa {
        border-top: 1px solid var(--color-base-200);
        padding: 0.65rem 0 0.3rem 0.75rem;
        margin-top: 0.5rem;
    }

    .gs-historico-ementa-topo {
        display: flex;
        flex-wrap: wrap;
        align-items: baseline;
        gap: 0.35rem 0.6rem;
        margin-bottom: 0.35rem;
    }

    .gs-historico-check {
        display: inline-flex;
        align-items: center;
        gap: 0.45rem;
        margin-bottom: 0.25rem;
        font-size: 0.84rem;
        cursor: pointer;
    }

    .gs-historico-questionario-curso {
        margin-top: 0.75rem;
    }

    .gs-historico-questionario-curso:first-of-type {
        margin-top: 0;
    }

    .gs-historico-quiz {
        margin-top: 0.6rem;
    }

    .gs-historico-quiz h5 {
        margin: 0 0 0.45rem;
        font-size: 0.88rem;
        font-weight: 650;
        color: var(--color-primary-800);
    }

    /* ------------------------------------------------ Responsivo */

    @media (max-width: 1280px) {
        .gs-hd-grade {
            grid-template-columns: minmax(0, 1fr);
        }
    }

    @media (max-width: 1024px) {
        .gs-hd-corpo {
            grid-template-columns: minmax(0, 1fr);
        }

        .gs-hd-corpo > .gs-md-lateral {
            border-inline-end: 0;
            border-bottom: 1px solid var(--color-base-300);
        }

        .gs-hd-filtros {
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 0.6rem;
        }

        .gs-hd-filtro-acoes {
            grid-column: 1 / -1;
        }
    }

    @media (prefers-reduced-motion: reduce) {
        .gs-hd-indicador-btn {
            transition: none;
        }
    }

    @media (max-width: 640px) {
        .gs-hd-filtros {
            grid-template-columns: minmax(0, 1fr);
        }

        .gs-hd-ausencias-grid {
            grid-template-columns: minmax(0, 1fr);
            justify-items: center;
        }

        .gs-hd-motivos-lista {
            width: 100%;
        }

        .gs-historico-campos {
            grid-template-columns: minmax(0, 1fr);
        }
    }
</style>
