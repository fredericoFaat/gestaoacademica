<script lang="ts">
    import { onMount, tick, untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import { SEM_DATA, paraInputData } from '../lib/datas';
    import type { ConfigApp } from '../lib/mount';
    import CampoArquivado from '../lib/CampoArquivado.svelte';
    import { estaArquivado } from '../lib/arquivado';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import CampoTitulo from '../lib/CampoTitulo.svelte';
    import CadastroModerno from '../gestao/CadastroModerno.svelte';
    import { registrarTitulo, usarCabecalhoFluxo } from '../gestao/cabecalhoFluxo';
    import MultiSelect from '../lib/MultiSelect.svelte';
    import SeletorUnico from '../gestao/SeletorUnico.svelte';
    import ListaCurriculos from './ListaCurriculos.svelte';
    import {
        BadgeCheckOutline,
        BookOpenOutline,
        CheckCircleOutline,
        ChevronDownOutline,
        ChevronRightOutline,
        ClockOutline,
        CogOutline,
        DrawSquareOutline,
        HomeOutline,
        LayersOutline,
        LinkOutline,
        ListOutline,
        ArrowDownOutline,
        ArrowLeftOutline,
        ArrowUpOutline,
        DotsVerticalOutline,
        PlusOutline,
        StarOutline,
        UserOutline,
    } from 'flowbite-svelte-icons';
    import Selo from '../lib/ui/Selo.svelte';
    import { focarMover, moverItem } from '../lib/ordenavel';
    import type { Opcao } from '../lib/types';
    import Alerta from '../lib/ui/Alerta.svelte';
    import AvisoEdicao from '../lib/AvisoEdicao.svelte';
    import type {
        CampoCurricular,
        Curriculo,
        CursoMoodle,
        ElementoCurricular,
        EntidadeCurriculo,
        OrdemEmenta,
        QuizMoodle,
        RegistroCurriculo,
        TipoAvaliacaoCurriculo,
        TipoModuloCurriculo,
        TipoPeriodoCurriculo,
        UnidadeCurricular,
        VinculoCurriculo,
    } from './types';

    let {
        config,
        entidade,
        registro = null,
        versao = 0,
        aoSalvo,
        aoCancelar,
        aoEditar,
        aoDetalhar,
        aoErro,
        embutirLista = false,
    }: {
        config: ConfigApp;
        entidade: EntidadeCurriculo;
        /** Registro em edição; nulo cria um novo. */
        registro?: RegistroCurriculo | Curriculo | null;
        /** Muda a cada gravação para a lista embutida recarregar. */
        versao?: number;
        aoSalvo: (mensagem: string) => void;
        aoCancelar?: () => void;
        aoEditar: (registro: RegistroCurriculo, etapa?: EntidadeCurriculo) => void;
        aoDetalhar: (registro: RegistroCurriculo, gatilho: HTMLElement) => void;
        aoErro: (mensagem: string) => void;
        /** Atalhos de etapa única: a lista fica no fim do formulário, como nos grupos. */
        embutirLista?: boolean;
    } = $props();

    const PREFIXO: Record<string, string> = {
        modulo: 'Módulo_',
        periodo: 'Período_',
        campo_curricular: 'Campo_curricular_',
        curriculo: 'Currículo_',
        avaliacao_tipo: 'Modalidade_de_avaliação_',
        avaliacao: 'Avaliação_',
    };
    const ROTULO: Record<EntidadeCurriculo, string> = {
        modulo: 'Módulo',
        periodo: 'Período',
        campo_curricular: 'Campo curricular',
        curriculo: 'Currículo',
        vinculo: 'Vínculos do currículo',
        avaliacao_tipo: 'Modalidade de avaliação',
        avaliacao: 'Avaliação da aprendizagem',
    };
    const ARTIGO: Record<EntidadeCurriculo, string> = {
        modulo: 'o módulo',
        periodo: 'o tipo de período',
        campo_curricular: 'o campo curricular',
        curriculo: 'o currículo',
        vinculo: 'os vínculos do currículo',
        avaliacao_tipo: 'a modalidade de avaliação',
        avaliacao: 'a avaliação da aprendizagem',
    };
    // Título da lista embutida nos atalhos de etapa única (Módulo, Período...).
    const LISTA: Record<EntidadeCurriculo, string> = {
        modulo: 'Módulos cadastrados',
        periodo: 'Períodos cadastrados',
        campo_curricular: 'Campos curriculares cadastrados',
        curriculo: 'Currículos cadastrados',
        vinculo: 'Vínculos do currículo cadastrados',
        avaliacao_tipo: 'Modalidades de avaliação cadastradas',
        avaliacao: 'Avaliações da aprendizagem cadastradas',
    };

    /** Projeto pedagógico com os currículos que o vínculo do curso herda dele. */
    type ProjetoAvaliacao = { id: number; name: string; title: string; curriculoids: number[] };
    /** Ementa das unidades escolhidas na avaliação (a nota é por unidade e por ementa). */
    type EmentaUnidade = { id: number; name: string; title: string };

    /** Avaliação de uma unidade vinculada, no contrato de `curriculo_vinculos_salvar`. */
    type LinhaAvaliacao = {
        chave: number;
        id?: number;
        sigla: string;
        avaliacaotipoid: number;
        ementaids: number[];
        quizids: number[];
    };

    /** Linha do editor de vínculos; `chave` só identifica a linha na tela. */
    type LinhaVinculo = {
        chave: number;
        id?: number;
        unidadecurricularid: number;
        cargahoraria: string;
        /** Campo curricular escolhido no dropdown dos campos cadastrados. */
        campoid: number;
        modulotipoid: number;
        periodotipoid: number;
        courseids: number[];
        avaliacoes: LinhaAvaliacao[];
        /** Ordem das ementas da unidade e dos conteúdos de cada ementa (só deste currículo). */
        ordemementas: OrdemEmenta[];
        /** Pré-requisitos: ids das outras unidades didáticas deste currículo que esta exige. */
        prerequisitoids: number[];
        /** Ocupações da unidade neste currículo; perfis e certificações são herdados delas. */
        ocupacaoids: number[];
    };

    let nome = $state('');
    let codigo = $state('');
    let descricao = $state('');
    // Booleano dos cadastros simples do currículo, padrão Não (false).
    let arquivado = $state(false);
    let sigla = $state('');
    let datainicio = $state('');
    // Ocupações de cada unidade didática no currículo (opcionais, por linha). Os
    // perfis por competências e as certificações não são escolhidos: vêm das
    // ocupações (o serviço grava a união no vínculo).
    type OcupacaoCurriculo = Opcao & { perfis: Opcao[]; certificacoes: Opcao[] };
    let ocupacoes = $state<OcupacaoCurriculo[]>([]);
    /** Herdados das ocupações da linha: união sem repetição, na ordem das ocupações. */
    function herdadosDaLinha(linha: { ocupacaoids: number[] }, chave: 'perfis' | 'certificacoes'): Opcao[] {
        const vistos = new Map<number, Opcao>();
        for (const id of linha.ocupacaoids) {
            for (const item of ocupacoes.find((o) => o.id === id)?.[chave] ?? []) {
                if (!vistos.has(item.id)) vistos.set(item.id, item);
            }
        }
        return [...vistos.values()];
    }
    let curriculoid = $state(0);
    let unidadecurricularids = $state<number[]>([]);
    let avaliacaotipoids = $state<number[]>([]);
    let quizids = $state<number[]>([]);
    // Cascata da Nova avaliação da aprendizagem: projeto → currículo (do vínculo do
    // curso) filtram as unidades didáticas; a ementa é só contexto.
    let projetoAvaliacaoId = $state(0);
    let curriculoAvaliacaoId = $state(0);
    let ementaids = $state<number[]>([]);
    let projetosAvaliacao = $state<ProjetoAvaliacao[]>([]);
    let ementasAvaliacao = $state<EmentaUnidade[]>([]);

    let modulos = $state<TipoModuloCurriculo[]>([]);
    let periodos = $state<TipoPeriodoCurriculo[]>([]);
    let campos = $state<CampoCurricular[]>([]);
    let curriculos = $state<Curriculo[]>([]);
    let vinculos = $state<VinculoCurriculo[]>([]);
    let avaliacaotipos = $state<TipoAvaliacaoCurriculo[]>([]);
    let unidades = $state<UnidadeCurricular[]>([]);
    let cursos = $state<CursoMoodle[]>([]);
    let quizzes = $state<QuizMoodle[]>([]);
    // Opções das avaliações por unidade: ementas da unidade e quizzes dos cursos
    // do Moodle do vínculo, carregados sob demanda e uma vez por unidade.
    let ementasUnidade = $state<Record<number, Opcao[]>>({});
    let quizzesUnidade = $state<Record<number, QuizMoodle[]>>({});
    const unidadesComOpcoes = new Set<number>();

    let carregando = $state(true);
    let erro = $state('');
    let salvando = $state(false);
    let confirmar = $state(false);
    let linhas = $state<LinhaVinculo[]>([]);
    let proximaChave = 1;
    let geracaoQuizzes = 0;
    let geracaoEmentas = 0;

    // Editor de vínculos no padrão do cronograma de aprendizagem (mestre-detalhe):
    // à esquerda o currículo e a lista das unidades vinculadas; à direita o
    // detalhe da unidade escolhida, em abas. A escolha é guardada pela `chave`
    // da linha, então sobrevive a acrescentar/remover outras linhas.
    type AbaVinculo = 'vinculo' | 'avaliacoes' | 'ementas';
    const ABAS_VINCULO: { valor: AbaVinculo; rotulo: string }[] = [
        { valor: 'vinculo', rotulo: 'Vínculo' },
        { valor: 'avaliacoes', rotulo: 'Avaliações' },
        { valor: 'ementas', rotulo: 'Ementas' },
    ];
    /** Rótulo plural do filtro por tipo de unidade (as categorias fixas do cadastro). */
    const PLURAIS: Record<string, string> = {
        Disciplina: 'Disciplinas',
        'Estágio supervisionado': 'Estágios',
        'Atividade complementar': 'Atividades complementares',
        'Projeto didático': 'Projetos',
    };
    let linhaAtivaChave = $state(0);
    // Conteúdos curriculares de cada ementa, mostrados na aba Ementas do
    // currículo (título, Te/Pr, tipo, competências e descrição). Vêm de
    // `unidade_listar`, lido uma vez só nas telas de currículo/vínculo.
    let elementos = $state<ElementoCurricular[]>([]);
    let carregandoConteudos = $state(false);
    let abaVinculo = $state<AbaVinculo>('vinculo');
    let filtroTipo = $state('');
    let botoesAba: HTMLButtonElement[] = $state([]);

    let ehSimples = $derived(
        entidade === 'modulo' || entidade === 'periodo' || entidade === 'campo_curricular'
        || entidade === 'curriculo' || entidade === 'avaliacao_tipo',
    );
    let ehCurriculo = $derived(entidade === 'curriculo');
    let ehVinculo = $derived(entidade === 'vinculo');
    let ehAvaliacao = $derived(entidade === 'avaliacao');
    // Módulo, período, currículo e modalidade de avaliação não têm campo Nome: o Título é o rótulo.
    let semNome = $derived(entidade === 'modulo' || entidade === 'periodo'
        || entidade === 'campo_curricular' || entidade === 'curriculo'
        || entidade === 'avaliacao_tipo' || entidade === 'avaliacao');
    let editando = $derived(registro !== null && registro.entidade === entidade);

    let opcoesCursos = $derived<Opcao[]>(
        cursos.map((curso) => ({ id: curso.id, nome: `${curso.name} · ${curso.title}` })),
    );
    let opcoesAvaliacaoTipos = $derived<Opcao[]>(
        avaliacaotipos.map((tipo) => ({ id: tipo.id, nome: tipo.title || tipo.name })),
    );
    let opcoesQuizzes = $derived<Opcao[]>(
        quizzes.map((quiz) => ({ id: quiz.id, nome: `${quiz.cursonome} · ${quiz.name}` })),
    );
    let opcoesProjetosAvaliacao = $derived<Opcao[]>(
        projetosAvaliacao.map((projeto) => ({ id: projeto.id, nome: projeto.title || projeto.name })),
    );
    let opcoesCurriculosAvaliacao = $derived.by<Opcao[]>(() => {
        const projeto = projetosAvaliacao.find((item) => item.id === projetoAvaliacaoId);
        if (!projeto) {
            return [];
        }
        const ids = new Set(projeto.curriculoids);
        return curriculos
            .filter((curriculo) => ids.has(curriculo.id))
            .map((curriculo) => ({ id: curriculo.id, nome: curriculo.title }));
    });
    // Unidades herdadas pelo currículo escolhido. As já selecionadas continuam na
    // lista mesmo fora dele, para a edição de uma avaliação antiga não perder
    // (nem mostrar o id cru) uma unidade de outro currículo.
    let opcoesUnidadesAvaliacao = $derived.by<Opcao[]>(() => {
        const doCurriculo = new Set(
            vinculos
                .filter((vinculo) => vinculo.curriculoid === curriculoAvaliacaoId)
                .map((vinculo) => vinculo.unidadecurricularid),
        );
        return unidades
            .filter((unidade) => doCurriculo.has(unidade.id) || unidadecurricularids.includes(unidade.id))
            .map((unidade) => ({ id: unidade.id, nome: unidade.title }));
    });
    let opcoesEmentasAvaliacao = $derived<Opcao[]>(
        ementasAvaliacao.map((ementa) => ({ id: ementa.id, nome: ementa.title || ementa.name })),
    );

    let unidadesPorId = $derived(new Map(unidades.map((unidade) => [unidade.id, unidade])));
    let conteudosPorEmenta = $derived.by(() => {
        const mapa = new Map<number, ElementoCurricular[]>();
        for (const elemento of elementos) {
            for (const ementaid of elemento.ementaids ?? []) {
                const lista = mapa.get(Number(ementaid)) ?? [];
                lista.push(elemento);
                mapa.set(Number(ementaid), lista);
            }
        }
        for (const lista of mapa.values()) {
            lista.sort((a, b) => (a.title || a.name).localeCompare(b.title || b.name, 'pt-BR'));
        }
        return mapa;
    });
    let linhaAtiva = $derived(linhas.find((linha) => linha.chave === linhaAtivaChave) ?? linhas[0] ?? null);
    let tiposLinhas = $derived.by(() => {
        const contagem = new Map<string, number>();
        for (const linha of linhas) {
            const tipo = tipoDaLinha(linha);
            contagem.set(tipo, (contagem.get(tipo) ?? 0) + 1);
        }
        return [...contagem.entries()];
    });
    let linhasVisiveis = $derived(linhas.filter((linha) => filtroTipo === '' || tipoDaLinha(linha) === filtroTipo));
    let cargaTotal = $derived(linhas.reduce((soma, linha) => soma + (Number(linha.cargahoraria) || 0), 0));
    let linhasCompletas = $derived(linhas.filter((linha) => pendencias(linha).length === 0).length);
    let progressoVinculos = $derived(percentual(linhasCompletas, linhas.length));
    let avaliacoesTotal = $derived(linhas.reduce((soma, linha) => soma + linha.avaliacoes.length, 0));

    // Cadastros simples e pré-requisito no padrão do formato Moderno (CadastroModerno):
    // "Usado por" = vínculos do currículo que citam o registro em edição.
    let idEditado = $derived(editando && registro ? Number(registro.id) : 0);
    let usadoPorSimples = $derived.by<string[]>(() => {
        if (idEditado <= 0) return [];
        const rotulo = (v: VinculoCurriculo) => `${v.curriculonome} — ${v.unidadecurricularnome}`;
        if (entidade === 'modulo') return vinculos.filter((v) => v.modulotipoid === idEditado).map(rotulo);
        if (entidade === 'periodo') return vinculos.filter((v) => v.periodotipoid === idEditado).map(rotulo);
        if (entidade === 'campo_curricular') return vinculos.filter((v) => v.campoid === idEditado).map(rotulo);
        if (entidade === 'avaliacao_tipo') {
            return vinculos.flatMap((v) => (v.avaliacoes ?? [])
                .filter((a) => a.avaliacaotipoid === idEditado)
                .map((a) => `${rotulo(v)} — ${a.sigla || a.title}`));
        }
        return [];
    });
    let camposSimples = $derived(
        ehAvaliacao
            ? [sigla.trim() !== '', avaliacaotipoids.length > 0, unidadecurricularids.length > 0].filter(Boolean).length
            : (descricao.trim() !== '' ? 1 : 0),
    );
    let totalSimples = $derived(ehAvaliacao ? 3 : 1);

    // Sem a base da etapa não há como cadastrar o próximo nível do currículo.
    let semBase = $derived(
        (ehVinculo && (curriculos.length === 0 || unidades.length === 0 || modulos.length === 0
            || periodos.length === 0 || campos.length === 0))
        || (ehAvaliacao && (unidades.length === 0 || avaliacaotipos.length === 0)),
    );

    /** Converte o timestamp do registro para o valor de <input type="date">. */
    /** Carrega tudo o que o fluxo do currículo usa de uma vez. */
    onMount(async () => {
        const lista = await operationApi<{
            modulos: TipoModuloCurriculo[];
            periodos: TipoPeriodoCurriculo[];
            campos: CampoCurricular[];
            curriculos: Curriculo[];
            vinculos: VinculoCurriculo[];
            avaliacaotipos: TipoAvaliacaoCurriculo[];
            unidades: UnidadeCurricular[];
            cursos: CursoMoodle[];
        }>(config.apiUrl, config.sesskey, 'curriculo_listar');
        if (!lista.ok) {
            carregando = false;
            erro = lista.error;
            return;
        }
        modulos = lista.modulos;
        if (entidade === 'curriculo' || entidade === 'vinculo') {
            void carregarConteudos();
        }
        periodos = lista.periodos;
        campos = lista.campos;
        curriculos = lista.curriculos;
        vinculos = lista.vinculos;
        avaliacaotipos = lista.avaliacaotipos;
        unidades = lista.unidades;
        cursos = lista.cursos;
        // Ocupações para as unidades do currículo, com os perfis e as certificações
        // de cada uma (o que a unidade herda no currículo).
        if (entidade === 'curriculo' || entidade === 'vinculo') {
            type Linha = { id: number; title: string; perfilids?: number[]; perfis?: string[];
                certificacaoids?: number[]; certificacoes?: string[] };
            const listaEstrutura = await operationApi<{ ocupacoes: Linha[] }>(
                config.apiUrl, config.sesskey, 'estrutura_listar');
            if (listaEstrutura.ok) {
                const pares = (ids: number[] = [], nomes: string[] = []): Opcao[] =>
                    ids.map((id, i) => ({ id: Number(id), nome: nomes[i] ?? `#${id}` }));
                ocupacoes = (listaEstrutura.ocupacoes ?? []).map((o) => ({
                    id: Number(o.id),
                    nome: o.title,
                    perfis: pares(o.perfilids, o.perfis),
                    certificacoes: pares(o.certificacaoids, o.certificacoes),
                }));
            } else {
                erro = listaEstrutura.error;
            }
        }
        if (entidade === 'avaliacao') {
            const respostaProjetos = await operationApi<{ projetos: ProjetoAvaliacao[] }>(
                config.apiUrl, config.sesskey, 'curriculo_avaliacao_projetos',
            );
            if (respostaProjetos.ok) {
                projetosAvaliacao = respostaProjetos.projetos;
            } else {
                erro = respostaProjetos.error;
            }
        }
        carregando = false;

        if (registro) {
            if (registro.entidade !== 'vinculo' && registro.entidade === entidade) {
                nome = registro.name;
                codigo = registro.title;
                descricao = (registro as { description?: string }).description ?? '';
                arquivado = estaArquivado((registro as { arquivado?: unknown }).arquivado);
                if (registro.entidade === 'curriculo') {
                    datainicio = paraInputData(registro.datainicio);
                    // Os vínculos do currículo são editados no próprio formulário.
                    carregarLinhas(registro.id);
                }
            }
            if (ehVinculo && registro.entidade === 'vinculo') {
                curriculoid = registro.curriculoid;
                carregarLinhas(registro.curriculoid);
            }
            if (ehAvaliacao && registro.entidade === 'avaliacao') {
            sigla = registro.sigla;
                unidadecurricularids = [...registro.unidadecurricularids];
                ementaids = [...((registro as { ementaids?: number[] }).ementaids ?? [])];
                avaliacaotipoids = [...registro.avaliacaotipoids];
                quizids = registro.quizids.slice(0, 1); // um quiz por avaliação
                derivarCascataAvaliacao();
            }
            return;
        }
        if (PREFIXO[entidade]) {
            await atualizarCodigo();
        }
        if (ehVinculo) {
            carregarLinhas(curriculoid);
        }
    });

    /** Quizzes dos cursos vinculados às unidades escolhidas (etapa da avaliação). */
    $effect(() => {
        const escolhidas = unidadecurricularids;
        if (entidade !== 'avaliacao') return;
        void carregarQuizzes(escolhidas);
    });

    async function carregarQuizzes(ids: number[]): Promise<void> {
        const minha = ++geracaoQuizzes;
        if (ids.length === 0) {
            quizzes = [];
            quizids = [];
            return;
        }
        const r = await operationApi<{ quizzes: QuizMoodle[] }>(
            config.apiUrl, config.sesskey, 'curriculo_quizzes', { unidadecurricularids: ids },
        );
        if (minha !== geracaoQuizzes) return;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        quizzes = r.quizzes;
        // Um quiz fora dos cursos vinculados deixa de ser uma opção válida.
        const disponiveis = new Set(quizzes.map((quiz) => quiz.id));
        untrack(() => {
            quizids = quizids.filter((id) => disponiveis.has(id));
        });
    }

    /**
     * Abre a edição na cascata da primeira unidade salva: o projeto e o currículo
     * vêm do vínculo dela. Não limpa a seleção — as demais unidades continuam
     * válidas mesmo que sejam de outro currículo.
     */
    function derivarCascataAvaliacao(): void {
        const primeira = unidadecurricularids[0];
        if (!primeira) {
            return;
        }
        const vinculo = vinculos.find((item) => item.unidadecurricularid === primeira);
        if (!vinculo) {
            return;
        }
        curriculoAvaliacaoId = vinculo.curriculoid;
        const projeto = projetosAvaliacao.find((item) => item.curriculoids.includes(vinculo.curriculoid));
        projetoAvaliacaoId = projeto?.id ?? 0;
    }

    /** Troca o projeto na cascata da avaliação: currículo, unidades e ementa saem. */
    function trocarProjetoAvaliacao(id: number): void {
        projetoAvaliacaoId = id;
        trocarCurriculoAvaliacao(0);
    }

    /** Troca o currículo: as unidades de outro currículo e a ementa saem. */
    function trocarCurriculoAvaliacao(id: number): void {
        curriculoAvaliacaoId = id;
        unidadecurricularids = [];
        ementasAvaliacao = [];
        ementaids = [];
    }

    // Ementas das unidades escolhidas: só contexto da avaliação (§16).
    $effect(() => {
        const escolhidas = unidadecurricularids;
        if (entidade !== 'avaliacao') return;
        void carregarEmentas(escolhidas);
    });

    async function carregarEmentas(ids: number[]): Promise<void> {
        const minha = ++geracaoEmentas;
        if (ids.length === 0) {
            ementasAvaliacao = [];
            ementaids = [];
            return;
        }
        const r = await operationApi<{ ementas: EmentaUnidade[] }>(
            config.apiUrl, config.sesskey, 'curriculo_ementas_unidades', { unidadecurricularids: ids },
        );
        if (minha !== geracaoEmentas) return;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        ementasAvaliacao = r.ementas;
        // Ementa que deixou de citar as unidades escolhidas não fica selecionada.
        untrack(() => {
            if (ementaids.length > 0) {
                const disponiveis = new Set(ementasAvaliacao.map((ementa) => ementa.id));
                ementaids = ementaids.filter((id) => disponiveis.has(id));
            }
        });
    }

    /** Código automático da etapa ativa (Módulo_/Período_/Currículo_/Modalidade_de_avaliação_/Avaliação_ + 4 números). */
    async function atualizarCodigo(): Promise<void> {
        const r = await operationApi<{ codigo: string }>(
            config.apiUrl, config.sesskey, 'curriculo_proximo_codigo', { campo: entidade },
        );
        if (r.ok) {
            codigo = r.codigo;
        } else {
            codigo = '';
            erro = r.error;
        }
    }

    /** Carrega as linhas do currículo escolhido, preservando o que já está gravado. */
    function carregarLinhas(curriculoidEscolhido: number): void {
        linhas = vinculos
            .filter((vinculo) => vinculo.curriculoid === curriculoidEscolhido)
            .map((vinculo) => ({
                chave: proximaChave++,
                id: vinculo.id,
                unidadecurricularid: vinculo.unidadecurricularid,
                cargahoraria: String(vinculo.cargahoraria),
                campoid: vinculo.campoid || 0,
                modulotipoid: vinculo.modulotipoid,
                periodotipoid: vinculo.periodotipoid,
                courseids: [...vinculo.courseids],
                ordemementas: (vinculo.ordemementas ?? []).map((item) => ({
                    ementaid: Number(item.ementaid),
                    conteudoids: (item.conteudoids ?? []).map(Number),
                })),
                prerequisitoids: (vinculo.prerequisitoids ?? []).map(Number),
                ocupacaoids: (vinculo.ocupacaoids ?? []).map(Number),
                avaliacoes: (vinculo.avaliacoes ?? []).map((avaliacao) => ({
                    chave: proximaChave++,
                    id: avaliacao.id,
                    sigla: avaliacao.sigla,
                    avaliacaotipoid: avaliacao.avaliacaotipoid,
                    ementaids: [...avaliacao.ementaids],
                    quizids: avaliacao.quizids.slice(0, 1), // um quiz por avaliação
                })),
            }));
        for (const linha of linhas) {
            void garantirOpcoes(linha.unidadecurricularid);
        }
    }

    /** Lê os conteúdos curriculares para a aba Ementas (falha não bloqueia o currículo). */
    async function carregarConteudos(): Promise<void> {
        carregandoConteudos = true;
        const r = await operationApi<{ elementos: ElementoCurricular[] }>(
            config.apiUrl, config.sesskey, 'unidade_listar');
        carregandoConteudos = false;
        if (r.ok) {
            elementos = r.elementos ?? [];
        }
    }

    /** Reordena pela lista de ids: os citados primeiro, os demais na ordem que já tinham. */
    function ordenarPelos<T extends { id: number }>(itens: T[], ids: number[]): T[] {
        if (ids.length === 0) return itens;
        const posicao = new Map(ids.map((id, indice) => [id, indice]));
        return itens
            .map((item, indice) => ({ item, indice }))
            .sort((a, b) => (posicao.get(a.item.id) ?? Infinity) - (posicao.get(b.item.id) ?? Infinity)
                || a.indice - b.indice)
            .map(({ item }) => item);
    }

    /** Ementas da unidade da linha na ordem do currículo. */
    function ementasOrdenadas(linha: LinhaVinculo): Opcao[] {
        return ordenarPelos(opcoesEmentasDaLinha(linha), linha.ordemementas.map((item) => item.ementaid));
    }

    /** Conteúdos curriculares de uma ementa na ordem do currículo. */
    function conteudosOrdenados(linha: LinhaVinculo, ementaid: number): ElementoCurricular[] {
        const ordem = linha.ordemementas.find((item) => item.ementaid === ementaid)?.conteudoids ?? [];
        return ordenarPelos(conteudosPorEmenta.get(ementaid) ?? [], ordem);
    }

    // Reposicionar (Subir/Descer e arraste): a mesma troca serve às três listas;
    // o anúncio vai para o `role="status"` e o foco segue o item movido.
    let anuncioOrdem = $state('');
    type Arraste = { tipo: 'unidade' } | { tipo: 'ementa'; linha: number } | { tipo: 'conteudo'; linha: number; ementa: number };
    let arraste = $state<(Arraste & { de: number }) | null>(null);
    let alvoArraste = $state<string>('');

    async function moverUnidade(de: number, para: number, botao?: 'cima' | 'baixo'): Promise<void> {
        const nova = moverItem(linhas, de, para);
        if (nova === linhas) return;
        linhas = nova;
        anuncioOrdem = `${nomeDaLinha(linhas[para])}: posição ${para + 1} de ${linhas.length} no currículo.`;
        if (botao) await focarMover(`ccr-mover-u-${linhas[para].chave}`, botao);
    }

    async function moverEmenta(linha: LinhaVinculo, de: number, para: number, botao?: 'cima' | 'baixo'): Promise<void> {
        const atual = ementasOrdenadas(linha);
        const nova = moverItem(atual, de, para);
        if (nova === atual) return;
        linha.ordemementas = nova.map((ementa) => ({
            ementaid: ementa.id,
            conteudoids: conteudosOrdenados(linha, ementa.id).map((conteudo) => conteudo.id),
        }));
        anuncioOrdem = `${nova[para].nome}: posição ${para + 1} de ${nova.length} na unidade.`;
        if (botao) await focarMover(`ccr-mover-e-${linha.chave}-${nova[para].id}`, botao);
    }

    async function moverConteudo(linha: LinhaVinculo, ementaid: number, de: number, para: number,
        botao?: 'cima' | 'baixo'): Promise<void> {
        const atual = conteudosOrdenados(linha, ementaid);
        const nova = moverItem(atual, de, para);
        if (nova === atual) return;
        const ementas = ementasOrdenadas(linha);
        linha.ordemementas = ementas.map((ementa) => ({
            ementaid: ementa.id,
            conteudoids: ementa.id === ementaid
                ? nova.map((conteudo) => conteudo.id)
                : conteudosOrdenados(linha, ementa.id).map((conteudo) => conteudo.id),
        }));
        anuncioOrdem = `${nova[para].title || nova[para].name}: posição ${para + 1} de ${nova.length} na ementa.`;
        if (botao) await focarMover(`ccr-mover-c-${linha.chave}-${ementaid}-${nova[para].id}`, botao);
    }

    /** Chave do item sob o ponteiro durante o arraste (realce do alvo). */
    function chaveArraste(alvo: Arraste, indice: number): string {
        return alvo.tipo === 'unidade' ? `u:${indice}`
            : alvo.tipo === 'ementa' ? `e:${alvo.linha}:${indice}` : `c:${alvo.linha}:${alvo.ementa}:${indice}`;
    }

    function mesmoGrupo(a: Arraste, b: Arraste): boolean {
        if (a.tipo !== b.tipo) return false;
        if (a.tipo === 'unidade') return true;
        if (a.tipo === 'ementa' && b.tipo === 'ementa') return a.linha === b.linha;
        return a.tipo === 'conteudo' && b.tipo === 'conteudo' && a.linha === b.linha && a.ementa === b.ementa;
    }

    function iniciarArraste(evento: DragEvent, alvo: Arraste, indice: number): void {
        // A lista de dentro não move a de fora (conteúdo dentro de ementa).
        evento.stopPropagation();
        arraste = { ...alvo, de: indice };
        evento.dataTransfer?.setData('text/plain', chaveArraste(alvo, indice));
        if (evento.dataTransfer) evento.dataTransfer.effectAllowed = 'move';
    }

    function sobreArraste(evento: DragEvent, alvo: Arraste, indice: number): void {
        if (!arraste || !mesmoGrupo(arraste, alvo)) return;
        evento.preventDefault();
        evento.stopPropagation();
        alvoArraste = chaveArraste(alvo, indice);
    }

    function soltarArraste(evento: DragEvent, alvo: Arraste, indice: number): void {
        if (!arraste || !mesmoGrupo(arraste, alvo)) return;
        evento.preventDefault();
        evento.stopPropagation();
        const de = arraste.de;
        encerrarArraste();
        if (alvo.tipo === 'unidade') {
            void moverUnidade(de, indice);
            return;
        }
        const linha = linhas.find((item) => item.chave === alvo.linha);
        if (!linha) return;
        if (alvo.tipo === 'ementa') {
            void moverEmenta(linha, de, indice);
        } else {
            void moverConteudo(linha, alvo.ementa, de, indice);
        }
    }

    function encerrarArraste(): void {
        arraste = null;
        alvoArraste = '';
    }

    /** Abordagem do conteúdo: Te, Pr, Te/Pr ou vazio. */
    function abordagem(elemento: ElementoCurricular): string {
        return elemento.teoria && elemento.pratica ? 'Te/Pr' : elemento.teoria ? 'Te' : elemento.pratica ? 'Pr' : '';
    }

    function adicionarLinha(): void {
        const chave = proximaChave++;
        // Filtro ativo esconderia a linha nova (ainda sem tipo): volta a "Todas".
        filtroTipo = '';
        linhaAtivaChave = chave;
        abaVinculo = 'vinculo';
        linhas = [...linhas, {
            chave,
            unidadecurricularid: 0,
            cargahoraria: '',
            campoid: 0,
            modulotipoid: 0,
            periodotipoid: 0,
            courseids: [],
            avaliacoes: [],
            ordemementas: [],
            prerequisitoids: [],
            ocupacaoids: [],
        }];
    }

    function removerLinha(chave: number): void {
        const indice = linhas.findIndex((linha) => linha.chave === chave);
        const saiu = linhas[indice]?.unidadecurricularid ?? 0;
        linhas = linhas.filter((linha) => linha.chave !== chave);
        // A unidade que sai do currículo deixa de ser pré-requisito das demais.
        if (saiu > 0) {
            for (const linha of linhas) {
                linha.prerequisitoids = linha.prerequisitoids.filter((id) => id !== saiu);
            }
        }
        // A seleção passa para a vizinha, para o detalhe não ficar vazio.
        linhaAtivaChave = linhas[Math.min(indice, linhas.length - 1)]?.chave ?? 0;
    }

    /**
     * Opções de pré-requisito da linha: as outras unidades vinculadas ao currículo,
     * sem a própria e sem as que já a exigem (direta ou indiretamente) — escolhê-las
     * fecharia um ciclo, que o serviço também recusa (erro_curriculo_prerequisito_ciclo).
     */
    function opcoesPrerequisitosDaLinha(linha: LinhaVinculo): Opcao[] {
        const alvo = linha.unidadecurricularid;
        if (alvo <= 0) return [];
        const dependentes = new Set<number>();
        let mudou = true;
        while (mudou) {
            mudou = false;
            for (const outra of linhas) {
                const id = outra.unidadecurricularid;
                if (id <= 0 || id === alvo || dependentes.has(id)) continue;
                if (outra.prerequisitoids.includes(alvo) || outra.prerequisitoids.some((x) => dependentes.has(x))) {
                    dependentes.add(id);
                    mudou = true;
                }
            }
        }
        return linhas
            .filter((outra) => outra.unidadecurricularid > 0 && outra.unidadecurricularid !== alvo
                && !dependentes.has(outra.unidadecurricularid))
            .map((outra) => ({
                id: outra.unidadecurricularid,
                nome: unidadesPorId.get(outra.unidadecurricularid)?.title ?? `#${outra.unidadecurricularid}`,
            }));
    }

    /** Unidades do currículo em edição que exigem a unidade da linha. */
    function exigidaPelaLinha(linha: LinhaVinculo): string[] {
        const alvo = linha.unidadecurricularid;
        if (alvo <= 0) return [];
        return linhas
            .filter((outra) => outra.chave !== linha.chave && outra.prerequisitoids.includes(alvo))
            .map((outra) => unidadesPorId.get(outra.unidadecurricularid)?.title ?? `#${outra.unidadecurricularid}`);
    }

    function escolherLinha(chave: number): void {
        linhaAtivaChave = chave;
    }

    /** Tipo da unidade didática da linha (categoria fixa do cadastro). */
    function tipoDaLinha(linha: LinhaVinculo): string {
        return unidadesPorId.get(linha.unidadecurricularid)?.tiponome ?? '';
    }

    /** Rótulo da unidade: "SIGLA – Título" quando a sigla é própria. */
    function nomeDaLinha(linha: LinhaVinculo): string {
        const unidade = unidadesPorId.get(linha.unidadecurricularid);
        if (!unidade) {
            return 'Unidade didática não escolhida';
        }
        return unidade.sigla && unidade.sigla !== unidade.title ? `${unidade.sigla} – ${unidade.title}` : unidade.title;
    }

    function nomeDe(lista: { id: number; title: string; name?: string }[], id: number): string {
        const item = lista.find((registro) => registro.id === id);
        return item ? item.title || item.name || '' : '';
    }

    /** Resumo da linha: módulo · período · carga horária. */
    function resumoDaLinha(linha: LinhaVinculo): string {
        return [
            nomeDe(modulos, linha.modulotipoid),
            nomeDe(periodos, linha.periodotipoid),
            linha.cargahoraria ? `${Number(linha.cargahoraria).toLocaleString('pt-BR')} h` : '',
        ].filter(Boolean).join(' · ');
    }

    /** O que falta na linha para gravar — a mesma regra de `pedirConfirmacao()`. */
    function pendencias(linha: LinhaVinculo): string[] {
        const faltam: string[] = [];
        if (!linha.unidadecurricularid) faltam.push('unidade didática');
        if (!/^\d+$/.test(linha.cargahoraria)) faltam.push('carga horária');
        if (!linha.campoid) faltam.push('campo curricular');
        if (!linha.modulotipoid) faltam.push('módulo');
        if (!linha.periodotipoid) faltam.push('período');
        if (linha.avaliacoes.some((avaliacao) => !avaliacao.avaliacaotipoid)) faltam.push('modalidade de avaliação');
        return faltam;
    }

    /** Campos obrigatórios do vínculo preenchidos (os cinco da aba Vínculo). */
    function camposPreenchidos(linha: LinhaVinculo): number {
        return [linha.unidadecurricularid > 0, /^\d+$/.test(linha.cargahoraria), linha.campoid > 0,
            linha.modulotipoid > 0, linha.periodotipoid > 0].filter(Boolean).length;
    }

    /** Ementas da unidade cobertas por ao menos uma avaliação da linha. */
    function ementasAvaliadas(linha: LinhaVinculo): Set<number> {
        return new Set(linha.avaliacoes.flatMap((avaliacao) => avaliacao.ementaids));
    }

    function percentual(parte: number, total: number): number | null {
        return total > 0 ? Math.round((parte * 100) / total) : null;
    }

    function textoPercentual(valor: number | null): string {
        return valor === null ? SEM_DATA : `${valor}%`;
    }

    /** Abas com setas, Home e End (padrão WAI-ARIA de tabs, como no plano). */
    async function teclarAba(evento: KeyboardEvent, indice: number): Promise<void> {
        const total = ABAS_VINCULO.length;
        const destino = evento.key === 'ArrowRight' ? (indice + 1) % total
            : evento.key === 'ArrowLeft' ? (indice - 1 + total) % total
                : evento.key === 'Home' ? 0
                    : evento.key === 'End' ? total - 1 : -1;
        if (destino < 0) {
            return;
        }
        evento.preventDefault();
        abaVinculo = ABAS_VINCULO[destino].valor;
        await tick();
        botoesAba[destino]?.focus();
    }

    /** Carrega as ementas e os quizzes de uma unidade didática, uma vez só. */
    async function garantirOpcoes(unidadeid: number): Promise<void> {
        if (unidadeid <= 0 || unidadesComOpcoes.has(unidadeid)) return;
        unidadesComOpcoes.add(unidadeid);
        const [re, rq] = await Promise.all([
            operationApi<{ ementas: EmentaUnidade[] }>(config.apiUrl, config.sesskey,
                'curriculo_ementas_unidades', { unidadecurricularids: [unidadeid] }),
            operationApi<{ quizzes: QuizMoodle[] }>(config.apiUrl, config.sesskey,
                'curriculo_quizzes', { unidadecurricularids: [unidadeid] }),
        ]);
        if (re.ok) {
            ementasUnidade = {
                ...ementasUnidade,
                [unidadeid]: re.ementas.map((ementa) => ({ id: ementa.id, nome: ementa.title || ementa.name })),
            };
        }
        if (rq.ok) {
            quizzesUnidade = { ...quizzesUnidade, [unidadeid]: rq.quizzes };
        }
        const falha = re.ok ? rq : re;
        if (!falha.ok) {
            erro = falha.error;
        }
    }

    /** Ementas da unidade didática da linha (a avaliação só usa as da própria unidade). */
    function opcoesEmentasDaLinha(linha: LinhaVinculo): Opcao[] {
        return ementasUnidade[linha.unidadecurricularid] ?? [];
    }

    /** Só os quizzes dos cursos do Moodle escolhidos no próprio vínculo. */
    function opcoesQuizzesDaLinha(linha: LinhaVinculo): Opcao[] {
        const dosCursos = new Set(linha.courseids);
        return (quizzesUnidade[linha.unidadecurricularid] ?? [])
            .filter((quiz) => dosCursos.has(quiz.courseid))
            .map((quiz) => ({ id: quiz.id, nome: `${quiz.cursonome} · ${quiz.name}` }));
    }

    function adicionarAvaliacao(linha: LinhaVinculo): void {
        void garantirOpcoes(linha.unidadecurricularid);
        linha.avaliacoes = [...linha.avaliacoes, {
            chave: proximaChave++,
            sigla: '',
            avaliacaotipoid: 0,
            ementaids: [],
            quizids: [],
        }];
    }

    function removerAvaliacao(linha: LinhaVinculo, chave: number): void {
        linha.avaliacoes = linha.avaliacoes.filter((avaliacao) => avaliacao.chave !== chave);
    }

    /** Trocar a unidade recarrega as opções e mantém só o que ainda pertence a ela. */
    function trocarUnidadeLinha(linha: LinhaVinculo): void {
        void garantirOpcoes(linha.unidadecurricularid);
        // A ordem é das ementas da unidade: trocar a unidade recomeça a ordem.
        linha.ordemementas = [];
        const ementas = new Set((ementasUnidade[linha.unidadecurricularid] ?? []).map((ementa) => ementa.id));
        const quizzes = new Set((quizzesUnidade[linha.unidadecurricularid] ?? []).map((quiz) => quiz.id));
        for (const avaliacao of linha.avaliacoes) {
            avaliacao.ementaids = avaliacao.ementaids.filter((id) => ementas.has(id));
            avaliacao.quizids = avaliacao.quizids.filter((id) => quizzes.has(id));
        }
    }

    /** Linhas no contrato de `curriculo_vinculos_salvar`, com as avaliações da unidade. */
    function payloadLinhas(): Record<string, unknown>[] {
        return linhas.map((linha, posicao) => ({
            id: linha.id ?? 0,
            // Posição da unidade no currículo e a ordem visível das ementas e dos
            // conteúdos (inclui os que nunca foram movidos, para a ordem gravada
            // ser a que a tela mostra).
            sortorder: posicao,
            ordemementas: ementasOrdenadas(linha).map((ementa) => ({
                ementaid: ementa.id,
                conteudoids: conteudosOrdenados(linha, ementa.id).map((conteudo) => conteudo.id),
            })),
            unidadecurricularid: linha.unidadecurricularid,
            // Só as unidades que continuam no currículo (a troca de unidade numa
            // linha pode ter deixado um id que não está mais no envio).
            prerequisitoids: linha.prerequisitoids.filter((id) => id !== linha.unidadecurricularid
                && linhas.some((outra) => outra.unidadecurricularid === id)),
            ocupacaoids: linha.ocupacaoids,
            cargahoraria: linha.cargahoraria,
            campoid: linha.campoid,
            modulotipoid: linha.modulotipoid,
            periodotipoid: linha.periodotipoid,
            courseids: linha.courseids,
            avaliacoes: linha.avaliacoes.map((avaliacao) => ({
                id: avaliacao.id ?? 0,
                sigla: avaliacao.sigla,
                avaliacaotipoid: avaliacao.avaliacaotipoid,
                ementaids: avaliacao.ementaids,
                quizids: avaliacao.quizids,
            })),
        }));
    }

    /** Trocar o currículo recarrega os vínculos dele ou limpa a unidade escolhida. */
    function trocarCurriculo(): void {
        erro = '';
        if (ehVinculo) {
            carregarLinhas(curriculoid);
        }
    }

    /** Carga horária aceita somente números (§16). */
    function somenteNumeros(valor: string): string {
        return valor.replace(/\D/g, '');
    }

    /** Recarrega a base de vínculos depois de gravar, para a edição seguinte. */
    async function recarregar(): Promise<void> {
        const lista = await operationApi<{ curriculos: Curriculo[]; vinculos: VinculoCurriculo[] }>(
            config.apiUrl, config.sesskey, 'curriculo_listar',
        );
        if (!lista.ok) return;
        curriculos = lista.curriculos;
        vinculos = lista.vinculos;
    }

    /** Valida os campos e abre a confirmação de gravação/auditoria. */
    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        if (salvando) return;
        erro = '';
        // O Título fica no formulário e vazio é aceito: o serviço gera o próximo (§6).
        if (ehCurriculo && !datainicio) {
            erro = 'Selecione a data de início.';
            return;
        }
        if (ehVinculo) {
            if (!curriculoid) {
                erro = 'Selecione o currículo.';
                return;
            }
        }
        // No currículo os vínculos são opcionais: o currículo pode nascer vazio e
        // receber as unidades depois pelo Design ou pela edição.
        if (ehVinculo || (ehCurriculo && linhas.length > 0)) {
            if (linhas.length === 0) {
                erro = 'Adicione ao menos uma unidade didática ao currículo.';
                return;
            }
            const vistas = new Set<number>();
            // Cada erro abre a unidade e a aba em que ele está.
            const apontar = (linha: LinhaVinculo, aba: AbaVinculo): void => {
                filtroTipo = '';
                linhaAtivaChave = linha.chave;
                abaVinculo = aba;
            };
            for (const linha of linhas) {
                if (!linha.unidadecurricularid) {
                    apontar(linha, 'vinculo');
                    erro = 'Selecione a unidade didática de cada vínculo.';
                    return;
                }
                if (vistas.has(linha.unidadecurricularid)) {
                    apontar(linha, 'vinculo');
                    erro = 'A mesma unidade didática não pode ser vinculada duas vezes.';
                    return;
                }
                vistas.add(linha.unidadecurricularid);
                if (!/^\d+$/.test(linha.cargahoraria)) {
                    apontar(linha, 'vinculo');
                    erro = 'Informe a carga horária de cada vínculo, somente com números.';
                    return;
                }
                if (!linha.campoid) {
                    apontar(linha, 'vinculo');
                    erro = 'Selecione o campo curricular de cada vínculo.';
                    return;
                }
                if (!linha.modulotipoid) {
                    apontar(linha, 'vinculo');
                    erro = 'Selecione o módulo de cada vínculo.';
                    return;
                }
                if (!linha.periodotipoid) {
                    apontar(linha, 'vinculo');
                    erro = 'Selecione o tipo de período de cada vínculo.';
                    return;
                }
                for (const avaliacao of linha.avaliacoes) {
                    if (!avaliacao.avaliacaotipoid) {
                        apontar(linha, 'avaliacoes');
                        erro = 'Selecione a modalidade de avaliação de cada avaliação da unidade.';
                        return;
                    }
                }
            }
        }
        if (ehAvaliacao) {
            if (unidadecurricularids.length === 0) {
                erro = 'Selecione ao menos uma unidade didática.';
                return;
            }
            if (avaliacaotipoids.length === 0) {
                erro = 'Selecione ao menos uma modalidade de avaliação.';
                return;
            }
        }
        confirmar = true;
    }

    /** Grava a etapa depois do aceite; a API escolhe o código e valida as referências. */
    async function salvar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const eraEdicao = editando;

        if (ehVinculo) {
            const r = await operationApi(config.apiUrl, config.sesskey, 'curriculo_vinculos_salvar', {
                curriculoid,
                vinculos: payloadLinhas(),
            });
            salvando = false;
            if (!r.ok) {
                erro = r.error;
                return;
            }
            await recarregar();
            carregarLinhas(curriculoid);
            aoSalvo(eraEdicao ? 'Vínculos do currículo atualizados.' : 'Vínculos do currículo salvos.');
            return;
        }

        const dados: Record<string, unknown> = {
            // Nos tipos sem Nome o servidor grava o código como rótulo.
            name: semNome ? '' : nome.trim(),
            title: codigo.trim(),
            description: descricao.trim(),
            entidade,
        };
        if (ehCurriculo) {
            dados.datainicio = datainicio;
        }
        if (ehSimples) {
            dados.arquivado = arquivado;
        }
        if (ehAvaliacao) {
            dados.sigla = sigla;
            dados.unidadecurricularids = unidadecurricularids;
            dados.ementaids = ementaids;
            dados.avaliacaotipoids = avaliacaotipoids;
            dados.quizids = quizids;
        }
        if (registro?.entidade === entidade) {
            dados.id = registro.id;
        }

        const r = await operationApi(config.apiUrl, config.sesskey, 'curriculo_salvar', dados);
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        // O currículo em criação é o dono dos vínculos: a lista da tela é gravada
        // nele logo depois de o currículo existir (§16).
        if (ehCurriculo) {
            const curriculoidSalvo = Number((r as { id?: number }).id ?? registro?.id ?? 0);
            if (curriculoidSalvo > 0 && linhas.length > 0) {
                const rv = await operationApi(config.apiUrl, config.sesskey, 'curriculo_vinculos_salvar', {
                    curriculoid: curriculoidSalvo,
                    vinculos: payloadLinhas(),
                });
                if (!rv.ok) {
                    erro = rv.error;
                    return;
                }
                await recarregar();
            }
        }
        aoSalvo(`${ROTULO[entidade]} ${eraEdicao ? 'atualizado' : 'salvo'}.`);
        if (!eraEdicao) {
            nome = '';
            descricao = '';
            arquivado = false;
            sigla = '';
            datainicio = '';
            linhas = [];
            unidadecurricularids = [];
            ementaids = [];
            avaliacaotipoids = [];
            quizids = [];
            quizzes = [];
            await atualizarCodigo();
        }
    }

    /** Limpa a etapa e volta ao cadastro novo. */
    function limpar(): void {
        nome = '';
        codigo = '';
        descricao = '';
        arquivado = false;
        sigla = '';
        datainicio = '';
        unidadecurricularids = [];
        ementaids = [];
        avaliacaotipoids = [];
        quizids = [];
        linhas = [];
        erro = '';
        if (PREFIXO[entidade]) {
            void atualizarCodigo();
        }
    }

    /** Cancela a edição: limpa a etapa e devolve o controle ao App. */
    function cancelar(): void {
        limpar();
        aoCancelar?.();
    }

    // Na página, o título e o Voltar ficam no cabeçalho do formulário e o App não
    // imprime o cabeçalho do fluxo (cabecalhoFluxo.ts). Só o currículo/vínculos;
    // as demais etapas usam a casca CadastroModerno, que se registra sozinha.
    const cabecalhoFluxo = usarCabecalhoFluxo();
    $effect(() => {
        if (!(ehCurriculo || ehVinculo)) return;
        return registrarTitulo(cabecalhoFluxo, 'ccr-titulo');
    });
</script>

{#snippet barra(valor: number | null, rotulo: string)}
    <span class="gs-pa-trilho" role="progressbar" aria-label={rotulo}
        aria-valuemin="0" aria-valuemax="100" aria-valuenow={valor ?? undefined}
        aria-valuetext={textoPercentual(valor)}>
        <span class="gs-pa-barra" style:width={`${valor ?? 0}%`}></span>
    </span>
{/snippet}

{#snippet anel(valor: number | null, rotulo: string)}
    <span class="gs-pa-anel" role="img" aria-label={`${rotulo}: ${textoPercentual(valor)}`}
        style:--gs-pa-valor={`${valor ?? 0}`}>
        <span aria-hidden="true">{textoPercentual(valor)}</span>
    </span>
{/snippet}

{#snippet iconeTipo(tipo: string)}
    {#if tipo.startsWith('Estágio')}
        <UserOutline />
    {:else if tipo.startsWith('Projeto')}
        <CogOutline />
    {:else if tipo.startsWith('Atividade')}
        <StarOutline />
    {:else}
        <BookOpenOutline />
    {/if}
{/snippet}

<div class="gs-acesso">
{#if ehCurriculo || ehVinculo}
    <!-- Currículo no padrão do cronograma de aprendizagem (gs-pa-*, gestao/app.css):
         à esquerda o currículo e as unidades vinculadas, à direita o detalhe
         da unidade escolhida em abas, com os indicadores em anel. -->
    <!-- Moldura do formato de curso Moderno (gs-md-*): cabeçalho azul-marinho com
         o título e o Voltar; o mestre-detalhe do currículo (gs-pa-*) fica dentro. -->
    <form class="gs-md" aria-labelledby="ccr-titulo" onsubmit={pedirConfirmacao}>
        <header class="gs-md-cabecalho">
            <span class="gs-md-cabecalho-icone" aria-hidden="true">
                {#if ehVinculo}<LinkOutline />{:else}<BookOpenOutline />{/if}
            </span>
            <div class="gs-md-cabecalho-texto">
                <span class="gs-md-sobrelinha">Currículo</span>
                <h3 id="ccr-titulo">
                    {ehVinculo ? 'Vínculos do currículo' : editando ? `Currículo: ${codigo}` : 'Novo currículo'}
                </h3>
            </div>
            <span class="gs-md-contagens">
                <span class="gs-md-contagem">{linhas.length} unidades didáticas</span>
                <span class="gs-md-contagem">{cargaTotal.toLocaleString('pt-BR')} h</span>
            </span>
            {#if cabecalhoFluxo?.voltar}
                <button type="button" class="gs-md-voltar" onclick={() => cabecalhoFluxo?.voltar?.()}>
                    <ArrowLeftOutline /> Voltar
                </button>
            {/if}
        </header>
        <div class="gs-pa ccr-moldura">
        {#if erro}
            <Alerta tom="erro" papel="alert">{erro}</Alerta>
        {/if}
        {#if registro}
            <AvisoEdicao {registro} />
        {/if}

        {#if carregando}
            <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
        {:else if semBase}
            <p class="sys-vazio">
                Cadastre um módulo, um tipo de período, um campo curricular, um currículo e uma
                unidade didática para poder criar vínculos.
            </p>
        {:else}
            <div class="gs-pa-grade">
                <div class="gs-pa-coluna">
                    <section class="gs-pa-cartao gs-pa-curso" aria-labelledby="ccr-titulo-cartao">
                        <span class="gs-pa-tile gs-pa-tile-grande" aria-hidden="true">
                            {#if ehVinculo}<LinkOutline />{:else}<BookOpenOutline />{/if}
                        </span>
                        <div class="gs-pa-curso-corpo">
                            <h3 id="ccr-titulo-cartao">
                                {ehVinculo ? 'Vínculos do currículo' : editando ? `Currículo: ${codigo}` : 'Novo currículo'}
                            </h3>
                            <div class="gs-pa-linha-progresso">
                                <span>Vínculos completos</span>
                                <strong>{textoPercentual(progressoVinculos)}</strong>
                            </div>
                            {@render barra(progressoVinculos, 'Vínculos completos do currículo')}
                            <span class="sys-muted gs-pa-nota">
                                {linhasCompletas} de {linhas.length} unidades didáticas prontas para gravar
                                · {cargaTotal.toLocaleString('pt-BR')} h no total
                            </span>
                        </div>
                        <div class="ccr-dados">
                            {#if ehVinculo}
                                <label class="sys-label" for="ccr-curriculo">Currículo</label>
                                <select id="ccr-curriculo" class="sys-selecao" required bind:value={curriculoid}
                                    onchange={trocarCurriculo}>
                                    <option value={0}>Selecione o currículo…</option>
                                    {#each curriculos as curriculo (curriculo.id)}
                                        <option value={curriculo.id}>{curriculo.title}</option>
                                    {/each}
                                </select>
                            {:else}
                                <!-- Título no próprio formulário (exceção ao §6). -->
                                <CampoTitulo id="ccr-titulo-campo" bind:valor={codigo} prefixo={PREFIXO.curriculo} ajuda={false} />
                                <label class="sys-label" for="ccr-data-inicio">Data de início</label>
                                <input id="ccr-data-inicio" class="sys-campo" type="date" required bind:value={datainicio} />
                                <label class="sys-label" for="ccr-descricao">Descrição</label>
                                <textarea id="ccr-descricao" class="sys-area-texto" rows="3"
                                    bind:value={descricao}></textarea>
                                <CampoArquivado id="ccr-arquivado" bind:arquivado />
                            {/if}
                        </div>
                    </section>

                    <section class="gs-pa-cartao" aria-labelledby="ccr-unidades-titulo">
                        <h3 class="gs-pa-cartao-titulo" id="ccr-unidades-titulo">
                            <ListOutline /> Unidades Didáticas ({linhas.length})
                        </h3>
                        {#if tiposLinhas.length > 1}
                            <div class="gs-pa-filtros" role="group" aria-label="Filtrar unidades didáticas por tipo">
                                <button type="button" class="gs-pa-chip" aria-pressed={filtroTipo === ''}
                                    onclick={() => (filtroTipo = '')}>Todas ({linhas.length})</button>
                                {#each tiposLinhas as [tipo, total] (tipo)}
                                    <button type="button" class="gs-pa-chip" aria-pressed={filtroTipo === tipo}
                                        onclick={() => (filtroTipo = tipo)}>{PLURAIS[tipo] ?? (tipo || 'Sem unidade')} ({total})</button>
                                {/each}
                            </div>
                        {/if}
                        {#if linhas.length > 0}
                            <ul class="gs-pa-unidades" aria-label="Unidades didáticas vinculadas">
                                {#each linhasVisiveis as linha (linha.chave)}
                                    {@const faltam = pendencias(linha)}
                                    {@const ativa = linhaAtiva?.chave === linha.chave}
                                    {@const posicao = linhas.indexOf(linha)}
                                    <!-- Reposicionar: arraste pela alça ou Subir/Descer (teclado). Com o
                                         filtro por tipo a ordem fica travada: a posição é na lista inteira. -->
                                    <li class="ccr-unidade-item"
                                        class:gs-ordenavel-arrastando={arraste?.tipo === 'unidade' && arraste.de === posicao}
                                        class:gs-ordenavel-alvo={alvoArraste === `u:${posicao}`}
                                        draggable={filtroTipo === ''}
                                        ondragstart={(evento) => iniciarArraste(evento, { tipo: 'unidade' }, posicao)}
                                        ondragover={(evento) => sobreArraste(evento, { tipo: 'unidade' }, posicao)}
                                        ondrop={(evento) => soltarArraste(evento, { tipo: 'unidade' }, posicao)}
                                        ondragend={encerrarArraste}>
                                        <span class="gs-ordenavel-alca" aria-hidden="true"><DotsVerticalOutline /></span>
                                        <button type="button" class="gs-pa-unidade ccr-unidade" class:gs-pa-unidade-ativa={ativa}
                                            aria-current={ativa ? 'true' : undefined} onclick={() => escolherLinha(linha.chave)}>
                                            <span class="gs-pa-icone-tipo" aria-hidden="true">{@render iconeTipo(tipoDaLinha(linha))}</span>
                                            <span class="gs-pa-unidade-nome">
                                                <strong>{nomeDaLinha(linha)}</strong>
                                                <span class="sys-muted">{resumoDaLinha(linha) || tipoDaLinha(linha) || 'Vínculo a preencher'}</span>
                                                <!-- A posição no currículo é o nível de complexidade (§16). -->
                                                <span class="ccr-nivel"><Selo tom="info" tamanho="sm">Nível {posicao + 1}</Selo></span>
                                            </span>
                                            {#if faltam.length === 0}
                                                <span class="gs-pa-marca gs-pa-marca-ok" title="Vínculo completo"><CheckCircleOutline /></span>
                                            {:else}
                                                <span class="gs-pa-marca gs-pa-marca-andamento" title={`Falta: ${faltam.join(', ')}`}><ClockOutline /></span>
                                            {/if}
                                            <span class="gs-pa-seta" aria-hidden="true"><ChevronRightOutline /></span>
                                        </button>
                                        <span class="gs-ordenavel-mover ccr-mover">
                                            <button type="button" id={`ccr-mover-u-${linha.chave}-cima`}
                                                class="sys-botao sys-botao-contorno sys-botao-xs"
                                                aria-label={`Subir ${nomeDaLinha(linha)} no currículo`}
                                                disabled={filtroTipo !== '' || posicao === 0}
                                                onclick={() => void moverUnidade(posicao, posicao - 1, 'cima')}>
                                                <ArrowUpOutline />
                                            </button>
                                            <button type="button" id={`ccr-mover-u-${linha.chave}-baixo`}
                                                class="sys-botao sys-botao-contorno sys-botao-xs"
                                                aria-label={`Descer ${nomeDaLinha(linha)} no currículo`}
                                                disabled={filtroTipo !== '' || posicao === linhas.length - 1}
                                                onclick={() => void moverUnidade(posicao, posicao + 1, 'baixo')}>
                                                <ArrowDownOutline />
                                            </button>
                                        </span>
                                    </li>
                                {/each}
                            </ul>
                            {#if filtroTipo !== '' && linhas.length > 1}
                                <p class="sys-muted gs-pa-nota">Para reposicionar as unidades, mostre todas (filtro “Todas”).</p>
                            {/if}
                        {/if}
                        <p class="sr-only" role="status" aria-live="polite">{anuncioOrdem}</p>
                        <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm ccr-adicionar" onclick={adicionarLinha}>
                            <PlusOutline /> Adicionar unidade didática
                        </button>
                    </section>
                </div>

                <div class="gs-pa-coluna gs-pa-detalhe">
                    <nav class="gs-pa-trilha" aria-label="Você está em">
                        <span class="gs-pa-trilha-raiz"><HomeOutline /> Currículo</span>
                        <span aria-hidden="true"><ChevronRightOutline /></span>
                        <span aria-current="page">Unidade Didática</span>
                    </nav>

                    {#if linhaAtiva}
                        {@const linha = linhaAtiva}
                        {@const faltam = pendencias(linha)}
                        {@const ementas = opcoesEmentasDaLinha(linha)}
                        {@const avaliadas = ementasAvaliadas(linha)}
                        <section class="gs-pa-cartao" aria-labelledby="ccr-unidade-titulo">
                            <div class="gs-pa-cabecalho">
                                <span class="gs-pa-tile" aria-hidden="true">{@render iconeTipo(tipoDaLinha(linha))}</span>
                                <div class="gs-pa-cabecalho-texto">
                                    <h3 id="ccr-unidade-titulo">{nomeDaLinha(linha)}</h3>
                                    <span class="gs-pa-selos">
                                        {#if tipoDaLinha(linha)}<Selo tom="info">{tipoDaLinha(linha)}</Selo>{/if}
                                        {#if faltam.length === 0}
                                            <Selo tom="sucesso">Completo</Selo>
                                        {:else}
                                            <Selo tom="aviso">Falta: {faltam.join(', ')}</Selo>
                                        {/if}
                                    </span>
                                    {#if resumoDaLinha(linha)}
                                        <span class="sys-muted gs-pa-nota">{resumoDaLinha(linha)}</span>
                                    {/if}
                                </div>
                                <div class="gs-pa-cabecalho-progresso">
                                    <span class="gs-pa-linha-progresso">
                                        <span>Vínculo preenchido</span>
                                        <strong>{textoPercentual(percentual(camposPreenchidos(linha), 5))}</strong>
                                    </span>
                                    {@render barra(percentual(camposPreenchidos(linha), 5), 'Campos do vínculo preenchidos')}
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-xs ccr-remover"
                                        onclick={() => removerLinha(linha.chave)}>
                                        Remover<span class="sr-only"> vínculo de {nomeDaLinha(linha)}</span>
                                    </button>
                                </div>
                            </div>
                        </section>

                        <section class="gs-pa-cartao gs-pa-abas-cartao">
                            <div class="gs-pa-abas" role="tablist" aria-label="Detalhes da unidade didática vinculada">
                                {#each ABAS_VINCULO as item, indice (item.valor)}
                                    <button type="button" role="tab" id={`ccr-aba-${item.valor}`}
                                        aria-controls={`ccr-painel-${item.valor}`} aria-selected={abaVinculo === item.valor}
                                        tabindex={abaVinculo === item.valor ? 0 : -1} class="gs-pa-aba"
                                        bind:this={botoesAba[indice]}
                                        onclick={() => (abaVinculo = item.valor)} onkeydown={(evento) => teclarAba(evento, indice)}>
                                        {#if item.valor === 'vinculo'}<LinkOutline />
                                        {:else if item.valor === 'avaliacoes'}<DrawSquareOutline />
                                        {:else}<BookOpenOutline />{/if}
                                        {item.rotulo}{#if item.valor === 'avaliacoes'} ({linha.avaliacoes.length}){:else if item.valor === 'ementas'} ({ementas.length}){/if}
                                    </button>
                                {/each}
                            </div>

                            <div class="gs-pa-painel" role="tabpanel" id={`ccr-painel-${abaVinculo}`} aria-labelledby={`ccr-aba-${abaVinculo}`}>
                                {#if abaVinculo === 'vinculo'}
                                    <div class="ccr-campos">
                                        <div class="ccr-campo-largo">
                                            <label class="sys-label" for={`ccr-vinculo-unidade-${linha.chave}`}>Unidade didática</label>
                                            <select id={`ccr-vinculo-unidade-${linha.chave}`} class="sys-selecao" required
                                                bind:value={linha.unidadecurricularid} onchange={() => trocarUnidadeLinha(linha)}>
                                                <option value={0}>Selecione a unidade didática…</option>
                                                {#each unidades as unidade (unidade.id)}
                                                    <option value={unidade.id}>{unidade.title}</option>
                                                {/each}
                                            </select>
                                        </div>
                                        <div>
                                            <label class="sys-label" for={`ccr-vinculo-carga-${linha.chave}`}>Carga horária</label>
                                            <input id={`ccr-vinculo-carga-${linha.chave}`} class="sys-campo" type="text"
                                                inputmode="numeric" required maxlength="6" value={linha.cargahoraria}
                                                oninput={(evento) => (linha.cargahoraria = somenteNumeros(evento.currentTarget.value))} />
                                        </div>
                                        <div>
                                            <label class="sys-label" for={`ccr-vinculo-campo-${linha.chave}`}>Campo curricular</label>
                                            <select id={`ccr-vinculo-campo-${linha.chave}`} class="sys-selecao" required
                                                bind:value={linha.campoid}>
                                                <option value={0}>Selecione o campo curricular…</option>
                                                {#each campos as campo (campo.id)}
                                                    <option value={campo.id}>{campo.title}</option>
                                                {/each}
                                            </select>
                                        </div>
                                        <div>
                                            <label class="sys-label" for={`ccr-vinculo-modulo-${linha.chave}`}>Módulo</label>
                                            <select id={`ccr-vinculo-modulo-${linha.chave}`} class="sys-selecao" required
                                                bind:value={linha.modulotipoid}>
                                                <option value={0}>Selecione o módulo…</option>
                                                {#each modulos as modulo (modulo.id)}
                                                    <option value={modulo.id}>{modulo.title || modulo.name}</option>
                                                {/each}
                                            </select>
                                        </div>
                                        <div>
                                            <label class="sys-label" for={`ccr-vinculo-periodo-${linha.chave}`}>Período</label>
                                            <select id={`ccr-vinculo-periodo-${linha.chave}`} class="sys-selecao" required
                                                bind:value={linha.periodotipoid}>
                                                <option value={0}>Selecione o período…</option>
                                                {#each periodos as periodo (periodo.id)}
                                                    <option value={periodo.id}>{periodo.title || periodo.name}</option>
                                                {/each}
                                            </select>
                                        </div>
                                        <div class="ccr-campo-largo">
                                            <MultiSelect rotulo="Cursos do Moodle (opcional)" opcoes={opcoesCursos}
                                                bind:selecionados={linha.courseids} textoVazio="Nenhum curso cadastrado no Moodle." />
                                        </div>
                                        <div class="ccr-campo-largo">
                                            {#if opcoesPrerequisitosDaLinha(linha).length > 0 || linha.prerequisitoids.length > 0}
                                                <MultiSelect rotulo="Pré-requisitos (opcional)" opcoes={opcoesPrerequisitosDaLinha(linha)}
                                                    bind:selecionados={linha.prerequisitoids}
                                                    textoVazio="Nenhuma outra unidade didática disponível." />
                                            {/if}
                                            {#if exigidaPelaLinha(linha).length > 0}
                                                <p class="sys-muted">É pré-requisito de: {exigidaPelaLinha(linha).join(', ')}.</p>
                                            {/if}
                                        </div>
                                        <div class="ccr-campo-largo">
                                            <MultiSelect rotulo="Ocupações (opcional)" opcoes={ocupacoes}
                                                bind:selecionados={linha.ocupacaoids} textoVazio="Nenhuma ocupação cadastrada." />
                                        </div>
                                        <!-- Herdados das ocupações da unidade: só leitura. -->
                                        <div class="ccr-campo-largo ccr-herdados">
                                            <span class="sys-label">Perfis por competências (herdados)</span>
                                            {#if herdadosDaLinha(linha, 'perfis').length === 0}
                                                <span class="sys-muted">{SEM_DATA}</span>
                                            {:else}
                                                <span class="ccr-herdados-lista">
                                                    {#each herdadosDaLinha(linha, 'perfis') as perfil (perfil.id)}
                                                        <Selo tom="neutro" tamanho="sm">{perfil.nome}</Selo>
                                                    {/each}
                                                </span>
                                            {/if}
                                            <span class="sys-label">Certificações (herdadas)</span>
                                            {#if herdadosDaLinha(linha, 'certificacoes').length === 0}
                                                <span class="sys-muted">{SEM_DATA}</span>
                                            {:else}
                                                <span class="ccr-herdados-lista">
                                                    {#each herdadosDaLinha(linha, 'certificacoes') as certificacao (certificacao.id)}
                                                        <Selo tom="neutro" tamanho="sm">{certificacao.nome}</Selo>
                                                    {/each}
                                                </span>
                                            {/if}
                                        </div>
                                    </div>
                                {:else if abaVinculo === 'avaliacoes'}
                                    <div class="gs-pa-quadro">
                                        <div class="gs-pa-quadro-cabecalho">
                                            <h5><DrawSquareOutline /> Avaliações da unidade didática</h5>
                                            <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                                onclick={() => adicionarAvaliacao(linha)}
                                                disabled={linha.unidadecurricularid <= 0}>
                                                Adicionar avaliação
                                            </button>
                                        </div>
                                        {#if linha.unidadecurricularid <= 0}
                                            <p class="sys-muted">Escolha a unidade didática na aba Vínculo para acrescentar avaliações.</p>
                                        {:else if linha.avaliacoes.length === 0}
                                            <p class="sys-muted">Nenhuma avaliação nesta unidade didática.</p>
                                        {:else}
                                            <ul class="ccr-avaliacoes" aria-label="Avaliações da unidade didática">
                                                {#each linha.avaliacoes as avaliacao, indice (avaliacao.chave)}
                                                    <li class="ccr-avaliacao">
                                                        <div class="ccr-avaliacao-topo">
                                                            <strong>Avaliação {indice + 1}</strong>
                                                            {#if avaliacao.avaliacaotipoid}
                                                                <Selo tom="info">{nomeDe(avaliacaotipos, avaliacao.avaliacaotipoid)}</Selo>
                                                            {:else}
                                                                <Selo tom="aviso">Sem modalidade</Selo>
                                                            {/if}
                                                            <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-xs"
                                                                onclick={() => removerAvaliacao(linha, avaliacao.chave)}>
                                                                Remover<span class="sr-only"> avaliação {indice + 1}</span>
                                                            </button>
                                                        </div>
                                                        <div class="ccr-campos">
                                                            <div>
                                                                <label class="sys-label" for={`ccr-avaliacao-tipo-${avaliacao.chave}`}>Modalidade de avaliação</label>
                                                                <select id={`ccr-avaliacao-tipo-${avaliacao.chave}`} class="sys-selecao" required
                                                                    bind:value={avaliacao.avaliacaotipoid}>
                                                                    <option value={0}>Selecione a modalidade…</option>
                                                                    {#each avaliacaotipos as tipo (tipo.id)}
                                                                        <option value={tipo.id}>{tipo.title || tipo.name}</option>
                                                                    {/each}
                                                                </select>
                                                            </div>
                                                            <div>
                                                                <label class="sys-label" for={`ccr-avaliacao-sigla-${avaliacao.chave}`}>Sigla</label>
                                                                <input id={`ccr-avaliacao-sigla-${avaliacao.chave}`} class="sys-campo" type="text"
                                                                    maxlength="8" bind:value={avaliacao.sigla} />
                                                            </div>
                                                            <div class="ccr-campo-largo">
                                                                <MultiSelect rotulo="Ementas da unidade" opcoes={ementas}
                                                                    bind:selecionados={avaliacao.ementaids}
                                                                    textoVazio="Nenhuma ementa cadastrada para esta unidade didática." />
                                                            </div>
                                                            <div class="ccr-campo-largo">
                                                                <!-- Um quiz só por avaliação: seleção única (o servidor
                                                                     continua guardando a lista `quizids`). -->
                                                                <label class="sys-label" for={`ccr-avaliacao-quiz-${avaliacao.chave}`}>Quiz do Moodle</label>
                                                                <select id={`ccr-avaliacao-quiz-${avaliacao.chave}`} class="sys-selecao"
                                                                    value={avaliacao.quizids[0] ?? 0}
                                                                    disabled={opcoesQuizzesDaLinha(linha).length === 0}
                                                                    onchange={(evento) => {
                                                                        const id = Number(evento.currentTarget.value);
                                                                        avaliacao.quizids = id > 0 ? [id] : [];
                                                                    }}>
                                                                    <option value={0}>{opcoesQuizzesDaLinha(linha).length
                                                                        ? 'Nenhum quiz' : 'Nenhum quiz nos cursos do Moodle deste vínculo'}</option>
                                                                    {#each opcoesQuizzesDaLinha(linha) as opcao (opcao.id)}
                                                                        <option value={opcao.id}>{opcao.nome}</option>
                                                                    {/each}
                                                                </select>
                                                            </div>
                                                        </div>
                                                    </li>
                                                {/each}
                                            </ul>
                                        {/if}
                                    </div>
                                {:else}
                                    <div class="gs-pa-quadro">
                                        <div class="gs-pa-quadro-cabecalho">
                                            <h5><ListOutline /> Ementas da unidade didática</h5>
                                            <span class="sys-muted">Avaliada</span>
                                        </div>
                                        {#if linha.unidadecurricularid <= 0}
                                            <p class="sys-muted">Escolha a unidade didática na aba Vínculo para ver as ementas.</p>
                                        {:else if ementas.length === 0}
                                            <p class="sys-muted">Nenhuma ementa cadastrada para esta unidade didática.</p>
                                        {:else}
                                            <ul class="ccr-ementas" aria-label="Ementas da unidade didática">
                                                {#each ementasOrdenadas(linha) as item, indice (item.id)}
                                                    {@const conteudos = conteudosOrdenados(linha, item.id)}
                                                    {@const totalEmentas = ementas.length}
                                                    <li class="ccr-ementa"
                                                        class:gs-ordenavel-arrastando={arraste?.tipo === 'ementa' && arraste.linha === linha.chave && arraste.de === indice}
                                                        class:gs-ordenavel-alvo={alvoArraste === `e:${linha.chave}:${indice}`}
                                                        draggable="true"
                                                        ondragstart={(evento) => iniciarArraste(evento, { tipo: 'ementa', linha: linha.chave }, indice)}
                                                        ondragover={(evento) => sobreArraste(evento, { tipo: 'ementa', linha: linha.chave }, indice)}
                                                        ondrop={(evento) => soltarArraste(evento, { tipo: 'ementa', linha: linha.chave }, indice)}
                                                        ondragend={encerrarArraste}>
                                                        <!-- Os botões de posição ficam fora do <summary> (controle
                                                             dentro dele não é permitido). -->
                                                        <span class="ccr-ementa-controles">
                                                            <span class="gs-ordenavel-alca" aria-hidden="true"><DotsVerticalOutline /></span>
                                                            <span class="gs-ordenavel-mover">
                                                                <button type="button" id={`ccr-mover-e-${linha.chave}-${item.id}-cima`}
                                                                    class="sys-botao sys-botao-contorno sys-botao-xs"
                                                                    aria-label={`Subir a ementa ${item.nome}`}
                                                                    disabled={indice === 0}
                                                                    onclick={() => void moverEmenta(linha, indice, indice - 1, 'cima')}>
                                                                    <ArrowUpOutline />
                                                                </button>
                                                                <button type="button" id={`ccr-mover-e-${linha.chave}-${item.id}-baixo`}
                                                                    class="sys-botao sys-botao-contorno sys-botao-xs"
                                                                    aria-label={`Descer a ementa ${item.nome}`}
                                                                    disabled={indice === totalEmentas - 1}
                                                                    onclick={() => void moverEmenta(linha, indice, indice + 1, 'baixo')}>
                                                                    <ArrowDownOutline />
                                                                </button>
                                                            </span>
                                                        </span>
                                                        <!-- Cada ementa abre os seus conteúdos curriculares (aberta por padrão). -->
                                                        <details open>
                                                            <summary class="ccr-ementa-resumo">
                                                                {#if avaliadas.has(item.id)}
                                                                    <span class="gs-pa-marca gs-pa-marca-ok" title="Ementa com avaliação"><CheckCircleOutline /></span>
                                                                {:else}
                                                                    <span class="gs-pa-marca gs-pa-marca-vazia" title="Ementa sem avaliação"></span>
                                                                {/if}
                                                                <span class="gs-pa-linha-texto">
                                                                    <span><strong>Ementa {indice + 1}</strong> – {item.nome}</span>
                                                                    <span class="sys-muted gs-pa-nota">
                                                                        Nível {indice + 1} ·
                                                                        {conteudos.length} {conteudos.length === 1 ? 'conteúdo curricular' : 'conteúdos curriculares'}
                                                                        · {avaliadas.has(item.id) ? 'com avaliação' : 'sem avaliação'}
                                                                    </span>
                                                                </span>
                                                                <span class="ccr-ementa-seta" aria-hidden="true"><ChevronDownOutline /></span>
                                                            </summary>
                                                            {#if carregandoConteudos}
                                                                <p class="sys-muted ccr-conteudos-vazio" role="status" aria-busy="true">Carregando os conteúdos curriculares…</p>
                                                            {:else if conteudos.length === 0}
                                                                <p class="sys-muted ccr-conteudos-vazio">Nenhum conteúdo curricular nesta ementa.</p>
                                                            {:else}
                                                                <ol class="ccr-conteudos" aria-label={`Conteúdos curriculares de ${item.nome}`}>
                                                                    {#each conteudos as conteudo, posicao (conteudo.id)}
                                                                        <li class="ccr-conteudo"
                                                                            class:gs-ordenavel-arrastando={arraste?.tipo === 'conteudo' && arraste.linha === linha.chave && arraste.ementa === item.id && arraste.de === posicao}
                                                                            class:gs-ordenavel-alvo={alvoArraste === `c:${linha.chave}:${item.id}:${posicao}`}
                                                                            draggable="true"
                                                                            ondragstart={(evento) => iniciarArraste(evento, { tipo: 'conteudo', linha: linha.chave, ementa: item.id }, posicao)}
                                                                            ondragover={(evento) => sobreArraste(evento, { tipo: 'conteudo', linha: linha.chave, ementa: item.id }, posicao)}
                                                                            ondrop={(evento) => soltarArraste(evento, { tipo: 'conteudo', linha: linha.chave, ementa: item.id }, posicao)}
                                                                            ondragend={encerrarArraste}>
                                                                            <div class="ccr-conteudo-topo">
                                                                                <span class="gs-ordenavel-alca" aria-hidden="true"><DotsVerticalOutline /></span>
                                                                                <span class="ccr-conteudo-numero" aria-hidden="true">{indice + 1}.{posicao + 1}</span>
                                                                                <strong>{conteudo.title || conteudo.name}</strong>
                                                                                <span class="gs-pa-selos">
                                                                                    <Selo tom="neutro" tamanho="sm">Nível {posicao + 1}</Selo>
                                                                                    {#if abordagem(conteudo)}<Selo tom="info" tamanho="sm">{abordagem(conteudo)}</Selo>{/if}
                                                                                    {#each conteudo.tiposconteudo ?? [] as tipo (tipo)}
                                                                                        <Selo tom="neutro" tamanho="sm">{tipo}</Selo>
                                                                                    {/each}
                                                                                    {#if estaArquivado(conteudo.arquivado)}<Selo tom="aviso" tamanho="sm">Arquivado</Selo>{/if}
                                                                                </span>
                                                                                <span class="gs-ordenavel-mover ccr-conteudo-mover">
                                                                                    <button type="button" id={`ccr-mover-c-${linha.chave}-${item.id}-${conteudo.id}-cima`}
                                                                                        class="sys-botao sys-botao-contorno sys-botao-xs"
                                                                                        aria-label={`Subir o conteúdo ${conteudo.title || conteudo.name}`}
                                                                                        disabled={posicao === 0}
                                                                                        onclick={() => void moverConteudo(linha, item.id, posicao, posicao - 1, 'cima')}>
                                                                                        <ArrowUpOutline />
                                                                                    </button>
                                                                                    <button type="button" id={`ccr-mover-c-${linha.chave}-${item.id}-${conteudo.id}-baixo`}
                                                                                        class="sys-botao sys-botao-contorno sys-botao-xs"
                                                                                        aria-label={`Descer o conteúdo ${conteudo.title || conteudo.name}`}
                                                                                        disabled={posicao === conteudos.length - 1}
                                                                                        onclick={() => void moverConteudo(linha, item.id, posicao, posicao + 1, 'baixo')}>
                                                                                        <ArrowDownOutline />
                                                                                    </button>
                                                                                </span>
                                                                            </div>
                                                                            {#if conteudo.description}
                                                                                <p class="sys-muted ccr-conteudo-descricao">{conteudo.description}</p>
                                                                            {/if}
                                                                            <p class="ccr-conteudo-competencias">
                                                                                <span class="sys-muted">Contextos ocupacionais:</span>
                                                                                {#if (conteudo.contextos ?? []).length === 0}
                                                                                    <span class="sys-muted">{SEM_DATA}</span>
                                                                                {:else}
                                                                                    {#each conteudo.contextos as contexto (contexto)}
                                                                                        <Selo tom="info" tamanho="sm">{contexto}</Selo>
                                                                                    {/each}
                                                                                {/if}
                                                                            </p>
                                                                            <p class="ccr-conteudo-competencias">
                                                                                <span class="sys-muted">Competências (herdadas):</span>
                                                                                {#if (conteudo.competencias ?? []).length === 0}
                                                                                    <span class="sys-muted">{SEM_DATA}</span>
                                                                                {:else}
                                                                                    {#each conteudo.competencias as competencia (competencia)}
                                                                                        <Selo tom="sucesso" tamanho="sm">{competencia}</Selo>
                                                                                    {/each}
                                                                                {/if}
                                                                            </p>
                                                                        </li>
                                                                    {/each}
                                                                </ol>
                                                            {/if}
                                                        </details>
                                                    </li>
                                                {/each}
                                            </ul>
                                        {/if}
                                    </div>
                                {/if}
                            </div>
                        </section>

                        <div class="gs-pa-indicadores">
                            <div class="gs-pa-cartao gs-pa-indicador">
                                <span class="gs-pa-indicador-icone" aria-hidden="true"><LinkOutline /></span>
                                <span class="gs-pa-indicador-texto"><strong>Vínculo</strong> {camposPreenchidos(linha)} / 5 campos</span>
                                {@render anel(percentual(camposPreenchidos(linha), 5), 'Campos do vínculo preenchidos')}
                            </div>
                            <div class="gs-pa-cartao gs-pa-indicador">
                                <span class="gs-pa-indicador-icone" aria-hidden="true"><DrawSquareOutline /></span>
                                <span class="gs-pa-indicador-texto"><strong>Avaliações</strong>
                                    {linha.avaliacoes.filter((a) => a.avaliacaotipoid > 0).length} / {linha.avaliacoes.length} com modalidade</span>
                                {@render anel(percentual(linha.avaliacoes.filter((a) => a.avaliacaotipoid > 0).length, linha.avaliacoes.length), 'Avaliações com modalidade')}
                            </div>
                            <div class="gs-pa-cartao gs-pa-indicador">
                                <span class="gs-pa-indicador-icone" aria-hidden="true"><BadgeCheckOutline /></span>
                                <span class="gs-pa-indicador-texto"><strong>Ementas</strong>
                                    {ementas.filter((e) => avaliadas.has(e.id)).length} / {ementas.length} avaliadas</span>
                                {@render anel(percentual(ementas.filter((e) => avaliadas.has(e.id)).length, ementas.length), 'Ementas com avaliação')}
                            </div>
                        </div>
                    {/if}
                </div>
            </div>

            <div class="gs-acesso-acoes">
                <span class="sys-muted gs-pa-nota ccr-total">
                    {linhas.length} unidades · {avaliacoesTotal} avaliações · {cargaTotal.toLocaleString('pt-BR')} h
                </span>
                {#if editando}
                    <button type="button" class="sys-botao sys-botao-contorno" onclick={cancelar}>Cancelar</button>
                {:else}
                    <button type="button" class="sys-botao sys-botao-contorno" onclick={limpar}>Limpar</button>
                {/if}
                <button type="submit" class="sys-botao sys-botao-primario" disabled={salvando} aria-busy={salvando}>
                    Salvar
                </button>
            </div>
        {/if}
        </div>
    </form>
{:else if carregando}
    <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
{:else if semBase}
    {#if erro}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {/if}
    <p class="sys-vazio">
        Cadastre uma unidade didática e uma modalidade de avaliação para poder criar uma avaliação.
    </p>
{:else}
    <!-- Módulo, período, campo curricular, modalidade de avaliação e avaliação no
         padrão do formato de curso Moderno: casca CadastroModerno. -->
    <CadastroModerno idTitulo="ccr-titulo"
        titulo={editando
            ? `Editar ${ROTULO[entidade].toLowerCase()}${PREFIXO[entidade] ? `: ${codigo}` : ''}`
            : entidade === 'avaliacao'
                ? 'Nova avaliação da aprendizagem'
                : entidade === 'avaliacao_tipo'
                    ? 'Nova modalidade de avaliação'
                    : `Novo ${ROTULO[entidade].toLowerCase()}`}
        raiz={ROTULO[entidade]} icone={iconeEtapa}
        selos={[
            { texto: editando ? 'Em edição' : 'Novo cadastro', tom: editando ? 'aviso' : 'info' },
            { texto: arquivado ? 'Arquivado' : 'Ativo', tom: arquivado ? 'neutro' as const : 'sucesso' as const },
        ]}
        nota={descricao.trim()}
        preenchidos={camposSimples} campos={totalSimples}
        relacoes={ehAvaliacao ? [
            { titulo: 'Unidades didáticas', itens: opcoesUnidadesAvaliacao.filter((o) => unidadecurricularids.includes(o.id)),
                vazio: 'Nenhuma unidade didática escolhida.',
                aoRemover: (id: number) => (unidadecurricularids = unidadecurricularids.filter((x) => x !== id)) },
            { titulo: 'Ementas', itens: opcoesEmentasAvaliacao.filter((o) => ementaids.includes(o.id)), vazio: '', ocultarVazia: true,
                aoRemover: (id: number) => (ementaids = ementaids.filter((x) => x !== id)) },
            { titulo: 'Quizzes', itens: opcoesQuizzes.filter((o) => quizids.includes(o.id)), vazio: '', ocultarVazia: true,
                aoRemover: (id: number) => (quizids = quizids.filter((x) => x !== id)) },
        ] : []}
        seletor={ehAvaliacao ? seletorAvaliacao : undefined}
        tituloSeletor="Modalidades, unidades, ementas e quizzes"
        usadoPor={ehSimples ? {
            titulo: 'Vínculos do currículo que usam o cadastro',
            itens: usadoPorSimples,
            vazio: editando ? 'Nenhum vínculo de currículo usa este cadastro.' : '',
        } : null}
        indicadores={ehAvaliacao ? [
            { rotulo: 'Unidades', texto: String(unidadecurricularids.length) },
            { rotulo: 'Quizzes', texto: String(quizids.length) },
        ] : [
            { rotulo: 'Vínculos', texto: String(usadoPorSimples.length) },
            { rotulo: 'Campos', texto: `${camposSimples} / ${totalSimples}`,
                percentual: Math.round((camposSimples * 100) / totalSimples) },
        ]}
        topo={topoSimples} acoes={acoesSimples} aoEnviar={pedirConfirmacao}>
        {#snippet dados()}
            {#if PREFIXO[entidade]}
                <!-- Título no próprio formulário (exceção ao §6). -->
                <CampoTitulo id="ccr-titulo-campo" bind:valor={codigo} prefixo={PREFIXO[entidade]} ajuda={false} />
            {/if}
            {#if ehAvaliacao}
                <label class="sys-label" for="ccr-sigla">Sigla</label>
                <input id="ccr-sigla" class="sys-campo" type="text" maxlength="8" bind:value={sigla}
                    placeholder="Até 8 caracteres" />
            {/if}
            <label class="sys-label" for="ccr-descricao">Descrição</label>
            <textarea id="ccr-descricao" class="sys-area-texto" rows="3"
                bind:value={descricao}></textarea>
            {#if ehSimples}
                <!-- Módulo, período, campo curricular e modalidade de avaliação. -->
                <CampoArquivado id="ccr-arquivado" bind:arquivado />
            {/if}
        {/snippet}
    </CadastroModerno>
{/if}

{#snippet iconeEtapa()}
    {#if entidade === 'modulo'}
        <LayersOutline />
    {:else if entidade === 'periodo'}
        <ClockOutline />
    {:else if entidade === 'avaliacao' || entidade === 'avaliacao_tipo'}
        <DrawSquareOutline />
    {:else}
        <BookOpenOutline />
    {/if}
{/snippet}

{#snippet topoSimples()}
    {#if erro}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {/if}
    {#if registro}
        <!-- O formulário do Novo e o de edição são o mesmo: a faixa vermelha
             avisa que o Salvar substitui o cadastro em edição. -->
        <AvisoEdicao {registro} />
    {/if}
{/snippet}

{#snippet seletorAvaliacao()}
    <MultiSelect rotulo="Modalidades de avaliação" opcoes={opcoesAvaliacaoTipos}
        bind:selecionados={avaliacaotipoids} textoVazio="Nenhuma modalidade de avaliação cadastrada." />
    <SeletorUnico rotulo="Projeto pedagógico" opcoes={opcoesProjetosAvaliacao}
        bind:selecionado={projetoAvaliacaoId} aoEscolher={trocarProjetoAvaliacao}
        placeholder="Selecione o projeto pedagógico"
        textoVazio="Nenhum projeto pedagógico com currículo no vínculo do curso." />
    <SeletorUnico rotulo="Currículo" opcoes={opcoesCurriculosAvaliacao}
        bind:selecionado={curriculoAvaliacaoId} aoEscolher={trocarCurriculoAvaliacao}
        placeholder="Selecione o currículo"
        textoVazio="Nenhum currículo herdado pelo projeto escolhido."
        desabilitado={projetoAvaliacaoId <= 0} />
    <MultiSelect rotulo="Unidades didáticas" opcoes={opcoesUnidadesAvaliacao}
        bind:selecionados={unidadecurricularids}
        desabilitado={curriculoAvaliacaoId <= 0}
        textoVazio={curriculoAvaliacaoId <= 0
            ? 'Selecione o projeto e o currículo para listar as unidades didáticas herdadas.'
            : 'Nenhuma unidade didática vinculada a este currículo.'} />
    <MultiSelect rotulo="Ementas" opcoes={opcoesEmentasAvaliacao}
        bind:selecionados={ementaids}
        textoVazio="Nenhuma ementa cadastrada para as unidades escolhidas."
        desabilitado={unidadecurricularids.length === 0} />
    <!-- Um quiz só por avaliação: seleção única (o servidor guarda a lista `quizids`). -->
    <label class="sys-label" for="ccr-avaliacao-quiz">Quiz dos cursos vinculados (opcional)</label>
    <select id="ccr-avaliacao-quiz" class="sys-selecao" value={quizids[0] ?? 0}
        disabled={opcoesQuizzes.length === 0}
        onchange={(evento) => {
            const id = Number(evento.currentTarget.value);
            quizids = id > 0 ? [id] : [];
        }}>
        <option value={0}>{opcoesQuizzes.length
            ? 'Nenhum quiz' : 'Nenhum quiz nos cursos vinculados às unidades escolhidas'}</option>
        {#each opcoesQuizzes as opcao (opcao.id)}
            <option value={opcao.id}>{opcao.nome}</option>
        {/each}
    </select>
{/snippet}

{#snippet acoesSimples()}
    {#if editando}
        <button type="button" class="sys-botao sys-botao-contorno" onclick={cancelar}>Cancelar</button>
    {:else}
        <button type="button" class="sys-botao sys-botao-contorno" onclick={limpar}>Limpar</button>
    {/if}
    <button type="submit" class="sys-botao sys-botao-primario" disabled={salvando} aria-busy={salvando}>
        Salvar
    </button>
{/snippet}

    <!-- Atalhos de etapa única: a lista da etapa fica no fim do próprio
         formulário, como no Novo grupo (§13), em card com accordion. -->
    {#if embutirLista}
        <details class="sys-cartao gs-novo-card">
            <summary class="gs-novo-resumo gs-lista-resumo">
                <h4 class="gs-passo-subtitulo">{LISTA[entidade]}</h4>
                <span class="gs-novo-seta" aria-hidden="true"><ChevronDownOutline /></span>
            </summary>
            <div class="sys-cartao-corpo gs-lista-corpo">
                <ListaCurriculos {config} {entidade} {versao}
                    aoEditar={aoEditar} aoErro={aoErro} aoSucesso={aoSalvo} {aoDetalhar} />
            </div>
        </details>
    {/if}

</div>

<DialogoConfirmacao
    aberto={confirmar}
    titulo={editando ? 'Salvar alterações' : `Salvar ${ROTULO[entidade].toLowerCase()}`}
    mensagem={editando
        ? 'Confirmar as alterações? A gravação será registrada no histórico de auditoria.'
        : `Confirmar o cadastro de ${ARTIGO[entidade]}${PREFIXO[entidade] ? ` "${codigo.trim() || `${PREFIXO[entidade]} (próximo número)`}"` : ''}? A gravação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={salvar}
    aoCancelar={() => (confirmar = false)}
/>

<style>
    /* O mestre-detalhe do currículo dentro da moldura gs-md. */
    .ccr-moldura {
        padding: 1rem 1.25rem 1.25rem;
    }
    /* Só o que é desta tela; o padrão gs-pa-* vem de gestao/app.css. */
    .ccr-dados {
        grid-column: 1 / -1;
        display: grid;
        gap: 0.4rem;
    }
    .ccr-unidade {
        grid-template-columns: auto minmax(0, 1fr) auto auto;
    }
    .ccr-adicionar {
        justify-self: start;
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
    }
    .ccr-remover {
        justify-self: end;
    }
    .ccr-campos {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 0.6rem 0.9rem;
    }
    .ccr-campos > div {
        display: grid;
        gap: 0.3rem;
        min-width: 0;
    }
    .ccr-campo-largo {
        grid-column: 1 / -1;
    }
    .ccr-avaliacoes {
        margin: 0;
        padding: 0;
        list-style: none;
    }
    .ccr-avaliacao {
        display: grid;
        gap: 0.6rem;
        padding: 0.8rem;
        border-top: 1px solid var(--color-base-300);
    }
    .ccr-avaliacao:first-child {
        border-top: 0;
    }
    .ccr-avaliacao-topo {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.5rem;
    }
    .ccr-avaliacao-topo > :last-child {
        margin-left: auto;
    }
    /* Aba Ementas: cada ementa abre os seus conteúdos curriculares. */
    .ccr-ementas,
    .ccr-conteudos {
        margin: 0;
        padding: 0;
        list-style: none;
    }
    .ccr-ementa {
        display: grid;
        grid-template-columns: auto minmax(0, 1fr);
        align-items: start;
        gap: 0 0.25rem;
        padding-left: 0.4rem;
        border-top: 1px solid var(--color-base-300);
    }
    /* Alça + Subir/Descer da ementa, ao lado do resumo dela. */
    .ccr-ementa-controles {
        display: flex;
        align-items: center;
        gap: 0.2rem;
        padding-top: 0.55rem;
    }
    /* Unidade: alça, o botão da unidade e Subir/Descer na mesma linha. */
    .ccr-unidade-item {
        display: grid;
        grid-template-columns: auto minmax(0, 1fr) auto;
        align-items: center;
        gap: 0.35rem;
        border-radius: var(--sys-raio);
    }
    .ccr-mover {
        flex-direction: column;
    }
    .ccr-nivel {
        justify-self: start;
    }
    .ccr-conteudo-mover {
        margin-left: auto;
    }
    .ccr-ementa:first-child {
        border-top: 0;
    }
    .ccr-ementa-resumo {
        display: grid;
        grid-template-columns: auto minmax(0, 1fr) auto;
        align-items: center;
        gap: 0.6rem;
        padding: 0.6rem 0.8rem;
        cursor: pointer;
        list-style: none;
    }
    .ccr-ementa-resumo::-webkit-details-marker {
        display: none;
    }
    .ccr-ementa-resumo:focus-visible {
        outline: 2px solid var(--sys-acento);
        outline-offset: -2px;
    }
    .ccr-ementa-seta {
        color: var(--sys-muted);
        transition: transform 0.18s ease;
    }
    details[open] > .ccr-ementa-resumo .ccr-ementa-seta {
        transform: rotate(180deg);
    }
    .ccr-conteudos-vazio {
        margin: 0;
        padding: 0 0.8rem 0.7rem 1.5rem;
    }
    .ccr-conteudos {
        display: grid;
        gap: 0.5rem;
        padding: 0 0.8rem 0.8rem 1.5rem;
    }
    .ccr-conteudo {
        display: grid;
        gap: 0.3rem;
        padding: 0.55rem 0.7rem;
        border: 1px solid color-mix(in srgb, var(--sys-acento) 35%, transparent);
        border-radius: var(--sys-raio);
        background: var(--sys-fundo-subtil);
    }
    .ccr-conteudo-topo {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.4rem 0.6rem;
    }
    .ccr-conteudo-numero {
        font-size: 0.82rem;
        font-weight: 700;
        color: var(--sys-brand);
    }
    .ccr-conteudo-descricao,
    .ccr-conteudo-competencias {
        margin: 0;
        font-size: 0.88rem;
    }
    .ccr-conteudo-competencias {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.3rem;
    }
    @media (prefers-reduced-motion: reduce) {
        .ccr-ementa-seta {
            transition: none;
        }
    }
    .ccr-total {
        margin-right: auto;
        align-self: center;
    }
    @media (max-width: 760px) {
        .ccr-campos {
            grid-template-columns: minmax(0, 1fr);
        }
    }
    /* Perfis e certificações herdados das ocupações da unidade (só leitura). */
    .ccr-herdados {
        display: grid;
        gap: 0.3rem;
    }
    .ccr-herdados-lista {
        display: flex;
        flex-wrap: wrap;
        gap: 0.3rem;
    }
</style>
