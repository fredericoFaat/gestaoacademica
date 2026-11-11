<script lang="ts">
    import { onMount, untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import { paraInputData } from '../lib/datas';
    import type { ConfigApp } from '../lib/mount';
    import CodigoConfirmacao from '../lib/CodigoConfirmacao.svelte';
    import CampoArquivado from '../lib/CampoArquivado.svelte';
    import { estaArquivado } from '../lib/arquivado';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import MultiSelect from '../lib/MultiSelect.svelte';
    import SeletorUnico from '../gestao/SeletorUnico.svelte';
    import ListaCurriculos from './ListaCurriculos.svelte';
    import { BookOpenOutline, ChevronDownOutline, ClipboardCheckOutline, ClockOutline, DrawSquareOutline, LayersOutline, LinkOutline } from 'flowbite-svelte-icons';
    import type { Opcao } from '../lib/types';
    import Alerta from '../lib/ui/Alerta.svelte';
    import type {
        CampoCurricular,
        Curriculo,
        CursoMoodle,
        EntidadeCurriculo,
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
        prerequisito: 'Pré-requisitos do currículo',
        avaliacao_tipo: 'Modalidade de avaliação',
        avaliacao: 'Avaliação da aprendizagem',
    };
    const ARTIGO: Record<EntidadeCurriculo, string> = {
        modulo: 'o módulo',
        periodo: 'o tipo de período',
        campo_curricular: 'o campo curricular',
        curriculo: 'o currículo',
        vinculo: 'os vínculos do currículo',
        prerequisito: 'os pré-requisitos do currículo',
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
        prerequisito: 'Pré-requisitos cadastrados',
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
    };

    let nome = $state('');
    let codigo = $state('');
    let descricao = $state('');
    // Booleano dos cadastros simples do currículo, padrão Não (false).
    let arquivado = $state(false);
    let sigla = $state('');
    let datainicio = $state('');
    let curriculoid = $state(0);
    let vinculoid = $state(0);
    let prerequisitoids = $state<number[]>([]);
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

    let ehSimples = $derived(
        entidade === 'modulo' || entidade === 'periodo' || entidade === 'campo_curricular'
        || entidade === 'curriculo' || entidade === 'avaliacao_tipo',
    );
    let ehCurriculo = $derived(entidade === 'curriculo');
    let ehVinculo = $derived(entidade === 'vinculo');
    let ehPrerequisito = $derived(entidade === 'prerequisito');
    let ehAvaliacao = $derived(entidade === 'avaliacao');
    // Módulo, período, currículo e modalidade de avaliação não têm campo Nome: o Título é o rótulo.
    let semNome = $derived(entidade === 'modulo' || entidade === 'periodo'
        || entidade === 'campo_curricular' || entidade === 'curriculo'
        || entidade === 'avaliacao_tipo' || entidade === 'avaliacao');
    // O pré-requisito é da unidade didática vinculada: o registro chega como vínculo.
    let editando = $derived(
        registro !== null && (registro.entidade === entidade || (ehPrerequisito && registro.entidade === 'vinculo')),
    );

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
    // No passo dos pré-requisitos, as unidades vêm dos vínculos do currículo escolhido.
    let vinculosDoCurriculo = $derived(vinculos.filter((vinculo) => vinculo.curriculoid === curriculoid));
    let opcoesPrerequisitos = $derived<Opcao[]>(
        vinculosDoCurriculo
            .filter((vinculo) => vinculo.id !== vinculoid)
            .map((vinculo) => ({ id: vinculo.unidadecurricularid, nome: vinculo.unidadecurricularnome })),
    );

    // Sem a base da etapa não há como cadastrar o próximo nível do currículo.
    let semBase = $derived(
        (ehVinculo && (curriculos.length === 0 || unidades.length === 0 || modulos.length === 0
            || periodos.length === 0 || campos.length === 0))
        || (ehPrerequisito && (curriculos.length === 0 || vinculos.length === 0))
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
        periodos = lista.periodos;
        campos = lista.campos;
        curriculos = lista.curriculos;
        vinculos = lista.vinculos;
        avaliacaotipos = lista.avaliacaotipos;
        unidades = lista.unidades;
        cursos = lista.cursos;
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
            if (ehPrerequisito && registro.entidade === 'vinculo') {
                curriculoid = registro.curriculoid;
                vinculoid = registro.id;
                prerequisitoids = [...registro.prerequisitoids];
            }
            if (ehAvaliacao && registro.entidade === 'avaliacao') {
            sigla = registro.sigla;
                unidadecurricularids = [...registro.unidadecurricularids];
                ementaids = [...((registro as { ementaids?: number[] }).ementaids ?? [])];
                avaliacaotipoids = [...registro.avaliacaotipoids];
                quizids = [...registro.quizids];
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
                avaliacoes: (vinculo.avaliacoes ?? []).map((avaliacao) => ({
                    chave: proximaChave++,
                    id: avaliacao.id,
                    sigla: avaliacao.sigla,
                    avaliacaotipoid: avaliacao.avaliacaotipoid,
                    ementaids: [...avaliacao.ementaids],
                    quizids: [...avaliacao.quizids],
                })),
            }));
        for (const linha of linhas) {
            void garantirOpcoes(linha.unidadecurricularid);
        }
    }

    function adicionarLinha(): void {
        linhas = [...linhas, {
            chave: proximaChave++,
            unidadecurricularid: 0,
            cargahoraria: '',
            campoid: 0,
            modulotipoid: 0,
            periodotipoid: 0,
            courseids: [],
            avaliacoes: [],
        }];
    }

    function removerLinha(chave: number): void {
        linhas = linhas.filter((linha) => linha.chave !== chave);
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
        const ementas = new Set((ementasUnidade[linha.unidadecurricularid] ?? []).map((ementa) => ementa.id));
        const quizzes = new Set((quizzesUnidade[linha.unidadecurricularid] ?? []).map((quiz) => quiz.id));
        for (const avaliacao of linha.avaliacoes) {
            avaliacao.ementaids = avaliacao.ementaids.filter((id) => ementas.has(id));
            avaliacao.quizids = avaliacao.quizids.filter((id) => quizzes.has(id));
        }
    }

    /** Linhas no contrato de `curriculo_vinculos_salvar`, com as avaliações da unidade. */
    function payloadLinhas(): Record<string, unknown>[] {
        return linhas.map((linha) => ({
            id: linha.id ?? 0,
            unidadecurricularid: linha.unidadecurricularid,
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
        if (ehPrerequisito) {
            vinculoid = 0;
            prerequisitoids = [];
        }
    }

    /** Trocar a unidade didática carrega os pré-requisitos já gravados nela. */
    function trocarVinculo(): void {
        erro = '';
        const vinculo = vinculosDoCurriculo.find((item) => item.id === vinculoid);
        prerequisitoids = vinculo ? [...vinculo.prerequisitoids] : [];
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
        if (ehSimples || ehAvaliacao) {
            if (!codigo.trim()) {
                erro = 'Preencha o título.';
                return;
            }
        }
        if (ehCurriculo && !datainicio) {
            erro = 'Selecione a data de início.';
            return;
        }
        if (ehVinculo || ehPrerequisito) {
            if (!curriculoid) {
                erro = 'Selecione o currículo.';
                return;
            }
        }
        if (ehPrerequisito && !vinculoid) {
            erro = 'Selecione a unidade didática que vai receber os pré-requisitos.';
            return;
        }
        // No currículo os vínculos são opcionais: o currículo pode nascer vazio e
        // receber as unidades depois pelo Design ou pela edição.
        if (ehVinculo || (ehCurriculo && linhas.length > 0)) {
            if (linhas.length === 0) {
                erro = 'Adicione ao menos uma unidade didática ao currículo.';
                return;
            }
            const vistas = new Set<number>();
            for (const linha of linhas) {
                if (!linha.unidadecurricularid) {
                    erro = 'Selecione a unidade didática de cada vínculo.';
                    return;
                }
                if (vistas.has(linha.unidadecurricularid)) {
                    erro = 'A mesma unidade didática não pode ser vinculada duas vezes.';
                    return;
                }
                vistas.add(linha.unidadecurricularid);
                if (!/^\d+$/.test(linha.cargahoraria)) {
                    erro = 'Informe a carga horária de cada vínculo, somente com números.';
                    return;
                }
                if (!linha.campoid) {
                    erro = 'Selecione o campo curricular de cada vínculo.';
                    return;
                }
                if (!linha.modulotipoid) {
                    erro = 'Selecione o módulo de cada vínculo.';
                    return;
                }
                if (!linha.periodotipoid) {
                    erro = 'Selecione o tipo de período de cada vínculo.';
                    return;
                }
                for (const avaliacao of linha.avaliacoes) {
                    if (!avaliacao.avaliacaotipoid) {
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

        if (ehPrerequisito) {
            const r = await operationApi(config.apiUrl, config.sesskey, 'curriculo_prerequisitos_salvar', {
                vinculoid,
                prerequisitoids,
            });
            salvando = false;
            if (!r.ok) {
                erro = r.error;
                return;
            }
            await recarregar();
            // Mantém a unidade escolhida com o que ficou gravado.
            trocarVinculo();
            aoSalvo('Pré-requisitos da unidade didática salvos.');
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
        vinculoid = 0;
        prerequisitoids = [];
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
</script>

<div class="gs-acesso">
    <details class="sys-cartao gs-novo-card" open>
    <summary class="gs-acesso-hero gs-novo-resumo">
        <span class="gs-acesso-icone" aria-hidden="true">
            {#if entidade === 'modulo'}
                <LayersOutline />
            {:else if entidade === 'periodo'}
                <ClockOutline />
            {:else if entidade === 'vinculo'}
                <LinkOutline />
            {:else if entidade === 'prerequisito'}
                <ClipboardCheckOutline />
            {:else if entidade === 'avaliacao'}
                <DrawSquareOutline />
            {:else if entidade === 'avaliacao_tipo'}
                <DrawSquareOutline />
            {:else}
                <BookOpenOutline />
            {/if}
        </span>
        <div class="gs-acesso-chamada">
            <h3 id="ccr-titulo">
                {editando
                    ? `Editar ${ROTULO[entidade].toLowerCase()}`
                    : entidade === 'avaliacao'
                        ? 'Nova avaliação da aprendizagem'
                        : entidade === 'avaliacao_tipo'
                            ? 'Nova modalidade de avaliação'
                            : entidade === 'vinculo'
                                ? 'Vínculos do currículo'
                                : entidade === 'prerequisito'
                                    ? 'Pré-requisitos do currículo'
                                    : `Novo ${ROTULO[entidade].toLowerCase()}`}
            </h3>
            <p class="sys-muted">
                {#if ehCurriculo}
                    Informe a data de início e as unidades didáticas que entram no currículo.
                {:else if ehPrerequisito}
                    Escolha o currículo e a unidade que vai receber os pré-requisitos.
                {:else if ehVinculo}
                    Monte as unidades didáticas vinculadas ao currículo.
                {:else if ehAvaliacao}
                    Defina a sigla, as unidades e as modalidades da avaliação.
                {:else}
                    Cadastre o Título e, se quiser, uma descrição.
                {/if}
            </p>
        </div>
        <span class="gs-novo-seta" aria-hidden="true"><ChevronDownOutline /></span>
    </summary>

    <div class="sys-cartao-corpo gs-novo-corpo">
    {#if erro}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {/if}

    {#if registro}
        <!-- O formulário do Novo e o de edição são o mesmo: a faixa vermelha
             avisa que o Salvar substitui o cadastro em edição. -->
        <Alerta tom="erro" papel="status">
            <strong>Editando:</strong> as alterações substituem o registro atual.
        </Alerta>
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else if semBase}
        <p class="sys-vazio">
            {#if ehVinculo}
                Cadastre um módulo, um tipo de período, um currículo e uma unidade didática
                para poder criar vínculos.
            {:else if ehPrerequisito}
                Cadastre um currículo com unidades didáticas vinculadas para poder escolher os pré-requisitos.
            {:else}
                Cadastre uma unidade didática e uma modalidade de avaliação para poder criar uma avaliação.
            {/if}
        </p>
    {:else}
        <form class="gs-acesso-form" aria-labelledby="ccr-titulo" onsubmit={pedirConfirmacao}>
            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">1</span>
                    {ehCurriculo ? 'Dados do currículo' : ehPrerequisito ? 'Currículo e unidade didática' : ehVinculo ? 'Vínculos do currículo' : ehAvaliacao ? 'Dados da avaliação' : 'Dados do cadastro'}
                </legend>
            {#if ehVinculo || ehPrerequisito}
                <label class="sys-label" for="ccr-curriculo">Currículo</label>
                <select id="ccr-curriculo" class="sys-selecao" required bind:value={curriculoid}
                    onchange={trocarCurriculo}>
                    <option value={0}>Selecione o currículo…</option>
                    {#each curriculos as curriculo (curriculo.id)}
                        <option value={curriculo.id}>{curriculo.title}</option>
                    {/each}
                </select>
            {/if}

            {#if ehSimples || ehAvaliacao}
                <label class="sys-label" for="ccr-descricao">Descrição</label>
                <textarea id="ccr-descricao" class="sys-area-texto" rows="4"
                    bind:value={descricao}></textarea>
                <p class="sys-muted">Opcional: informações complementares do cadastro.</p>
            {/if}

            {#if ehCurriculo}
                <label class="sys-label" for="ccr-data-inicio">Data de início</label>
                <input id="ccr-data-inicio" class="sys-campo" type="date" required bind:value={datainicio} />
            {/if}

            {#if ehSimples}
                <!-- Módulo, período, campo curricular, modalidade de avaliação e currículo. -->
                <CampoArquivado id="ccr-arquivado" bind:arquivado />
            {/if}

            {#if ehAvaliacao}
                <label class="sys-label" for="ccr-sigla">Sigla</label>
                <input id="ccr-sigla" class="sys-campo" type="text" maxlength="8" bind:value={sigla} />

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
                <p class="sys-muted">
                    As ementas escolhidas viram colunas de nota no Livro de notas: a
                    nota é por unidade didática e por ementa.
                </p>
                <MultiSelect rotulo="Quizzes dos cursos vinculados (opcional)" opcoes={opcoesQuizzes}
                    bind:selecionados={quizids}
                    textoVazio="Nenhum quiz nos cursos vinculados às unidades escolhidas." />
            {/if}

            {#if ehPrerequisito}
                <label class="sys-label" for="ccr-prerequisito-unidade">Unidade didática</label>
                <select id="ccr-prerequisito-unidade" class="sys-selecao" required
                    bind:value={vinculoid} onchange={trocarVinculo}>
                    <option value={0}>Selecione a unidade didática…</option>
                    {#each vinculosDoCurriculo as vinculo (vinculo.id)}
                        <option value={vinculo.id}>{vinculo.unidadecurricularnome}</option>
                    {/each}
                </select>

                {#if curriculoid && vinculosDoCurriculo.length === 0}
                    <p class="sys-vazio">Este currículo ainda não tem unidades didáticas vinculadas.</p>
                {:else if vinculoid}
                    <MultiSelect rotulo="Pré-requisitos (opcional)" opcoes={opcoesPrerequisitos}
                        bind:selecionados={prerequisitoids}
                        textoVazio="Nenhuma outra unidade didática vinculada a este currículo." />
                {:else}
                    <p class="sys-muted">Selecione a unidade didática que vai receber os pré-requisitos.</p>
                {/if}
            {/if}

            {#if ehVinculo || ehCurriculo}
                {#if ehCurriculo}
                    <p class="sys-muted">
                        As unidades didáticas abaixo entram no currículo que está sendo criado.
                    </p>
                {/if}
                <div class="gs-vinculos-cabecalho">
                    <span class="sys-label">Unidades didáticas vinculadas</span>
                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" onclick={adicionarLinha}>
                        Adicionar unidade didática
                    </button>
                </div>

                {#if linhas.length === 0}
                    <p class="sys-vazio">Nenhuma unidade didática vinculada. Use o botão acima para adicionar.</p>
                {/if}

                {#each linhas as linha (linha.chave)}
                    <fieldset class="gs-vinculo">
                        <legend class="sys-muted">Vínculo {linhas.indexOf(linha) + 1}</legend>

                        <label class="sys-label" for={`ccr-vinculo-unidade-${linha.chave}`}>Unidade didática</label>
                        <select id={`ccr-vinculo-unidade-${linha.chave}`} class="sys-selecao" required
                            bind:value={linha.unidadecurricularid} onchange={() => trocarUnidadeLinha(linha)}>
                            <option value={0}>Selecione a unidade didática…</option>
                            {#each unidades as unidade (unidade.id)}
                                <option value={unidade.id}>{unidade.title}</option>
                            {/each}
                        </select>

                        <label class="sys-label" for={`ccr-vinculo-carga-${linha.chave}`}>Carga horária</label>
                        <input id={`ccr-vinculo-carga-${linha.chave}`} class="sys-campo" type="text"
                            inputmode="numeric" required maxlength="6" value={linha.cargahoraria}
                            oninput={(evento) => (linha.cargahoraria = somenteNumeros(evento.currentTarget.value))} />

                        <label class="sys-label" for={`ccr-vinculo-campo-${linha.chave}`}>Campo curricular</label>
                        <select id={`ccr-vinculo-campo-${linha.chave}`} class="sys-selecao" required
                            bind:value={linha.campoid}>
                            <option value={0}>Selecione o campo curricular…</option>
                            {#each campos as campo (campo.id)}
                                <option value={campo.id}>{campo.title}</option>
                            {/each}
                        </select>

                        <label class="sys-label" for={`ccr-vinculo-modulo-${linha.chave}`}>Módulo</label>
                        <select id={`ccr-vinculo-modulo-${linha.chave}`} class="sys-selecao" required
                            bind:value={linha.modulotipoid}>
                            <option value={0}>Selecione o módulo…</option>
                            {#each modulos as modulo (modulo.id)}
                                <option value={modulo.id}>{modulo.title || modulo.name}</option>
                            {/each}
                        </select>

                        <label class="sys-label" for={`ccr-vinculo-periodo-${linha.chave}`}>Período</label>
                        <select id={`ccr-vinculo-periodo-${linha.chave}`} class="sys-selecao" required
                            bind:value={linha.periodotipoid}>
                            <option value={0}>Selecione o período…</option>
                            {#each periodos as periodo (periodo.id)}
                                <option value={periodo.id}>{periodo.title || periodo.name}</option>
                            {/each}
                        </select>

                        <MultiSelect rotulo="Cursos do Moodle (opcional)" opcoes={opcoesCursos}
                            bind:selecionados={linha.courseids} textoVazio="Nenhum curso cadastrado no Moodle." />

                        <div class="gs-vinculo-avaliacoes">
                            <div class="gs-vinculos-cabecalho">
                                <span class="sys-label">Avaliações da unidade didática</span>
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                    onclick={() => adicionarAvaliacao(linha)}
                                    disabled={linha.unidadecurricularid <= 0}>
                                    Adicionar avaliação
                                </button>
                            </div>
                            <p class="sys-muted">
                                Cada avaliação tem uma modalidade, uma sigla opcional e pode ser
                                relacionada com as ementas desta unidade e com os quizzes dos cursos
                                do Moodle escolhidos no vínculo.
                            </p>
                            {#if linha.avaliacoes.length === 0}
                                <p class="sys-muted">Nenhuma avaliação nesta unidade didática.</p>
                            {/if}
                            {#each linha.avaliacoes as avaliacao, indice (avaliacao.chave)}
                                <fieldset class="gs-avaliacao">
                                    <legend class="sys-muted">Avaliação {indice + 1}</legend>

                                    <label class="sys-label" for={`ccr-avaliacao-tipo-${avaliacao.chave}`}>Modalidade de avaliação</label>
                                    <select id={`ccr-avaliacao-tipo-${avaliacao.chave}`} class="sys-selecao" required
                                        bind:value={avaliacao.avaliacaotipoid}>
                                        <option value={0}>Selecione a modalidade…</option>
                                        {#each avaliacaotipos as tipo (tipo.id)}
                                            <option value={tipo.id}>{tipo.title || tipo.name}</option>
                                        {/each}
                                    </select>

                                    <label class="sys-label" for={`ccr-avaliacao-sigla-${avaliacao.chave}`}>Sigla</label>
                                    <input id={`ccr-avaliacao-sigla-${avaliacao.chave}`} class="sys-campo" type="text"
                                        maxlength="8" bind:value={avaliacao.sigla} />
                                    <p class="sys-muted">Opcional, até 8 caracteres.</p>

                                    <MultiSelect rotulo="Ementas da unidade" opcoes={opcoesEmentasDaLinha(linha)}
                                        bind:selecionados={avaliacao.ementaids}
                                        textoVazio="Nenhuma ementa cadastrada para esta unidade didática." />
                                    <MultiSelect rotulo="Quizzes do Moodle" opcoes={opcoesQuizzesDaLinha(linha)}
                                        bind:selecionados={avaliacao.quizids}
                                        textoVazio="Nenhum quiz nos cursos do Moodle deste vínculo." />

                                    <div class="gs-vinculo-acoes">
                                        <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-xs"
                                            onclick={() => removerAvaliacao(linha, avaliacao.chave)}>
                                            Remover<span class="sr-only"> avaliação {indice + 1}</span>
                                        </button>
                                    </div>
                                </fieldset>
                            {/each}
                        </div>

                        <div class="gs-vinculo-acoes">
                            <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-xs"
                                onclick={() => removerLinha(linha.chave)}>
                                Remover<span class="sr-only"> vínculo {linhas.indexOf(linha) + 1}</span>
                            </button>
                        </div>
                    </fieldset>
                {/each}
            {/if}

            </fieldset>

            <div class="gs-acesso-acoes">
                {#if editando}
                    <button type="button" class="sys-botao sys-botao-contorno" onclick={cancelar}>Cancelar</button>
                {:else}
                    <button type="button" class="sys-botao sys-botao-contorno" onclick={limpar}>Limpar</button>
                {/if}
                <button type="submit" class="sys-botao sys-botao-primario" disabled={salvando} aria-busy={salvando}>
                    Salvar
                </button>
            </div>
        </form>
    {/if}
    </div>
    </details>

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
        : `Confirmar o cadastro de ${ARTIGO[entidade]}? A gravação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={salvar}
    aoCancelar={() => (confirmar = false)}
>
    {#snippet detalhe()}
        {#if PREFIXO[entidade]}
            <CodigoConfirmacao id="ccr-codigo-confirmacao" bind:valor={codigo}
                ajuda={`Gerado automaticamente como ${PREFIXO[entidade]} + 4 números.`} />
        {/if}
    {/snippet}
</DialogoConfirmacao>

<style>
    .gs-vinculos-cabecalho {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.6rem;
    }
    .gs-vinculo {
        display: grid;
        gap: 0.4rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        padding: 0.8rem;
        background: var(--sys-superficie);
    }
    .gs-vinculo-acoes {
        display: flex;
        justify-content: flex-end;
    }
    .gs-vinculo-avaliacoes {
        display: grid;
        gap: 0.5rem;
        margin-top: 0.4rem;
    }
    .gs-avaliacao {
        display: grid;
        gap: 0.4rem;
        border: 1px dashed var(--color-base-300);
        border-radius: var(--sys-raio);
        padding: 0.6rem;
    }
</style>
