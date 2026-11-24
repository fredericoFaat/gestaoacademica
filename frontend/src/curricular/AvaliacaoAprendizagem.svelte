<script lang="ts">
    import { Table, TableBodyRow } from 'flowbite-svelte';
    // Livro de notas (Gestão curricular, fluxo `avaliacao`): a tela única abre na
    // sidebar do drawer em Novo e Upload em massa. A cascata é curso → projeto
    // pedagógico → currículo → unidade didática; os discentes vêm da turma do
    // vínculo e as colunas são as avaliações da unidade. As células já vêm com a
    // nota dos quizzes relacionados e o botão grava o livro inteiro
    // (AGENTS.md §6, §9 e §14).
    import { onMount } from 'svelte';
    import { ChevronDownOutline, DrawSquareOutline } from 'flowbite-svelte-icons';
    import CadastroPlano from '../gestao/CadastroPlano.svelte';
    import Selo from '../lib/ui/Selo.svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import type { Opcao } from '../lib/types';
    import { dataHora, SEM_DATA } from '../lib/datas';
    import SeletorUnico from '../gestao/SeletorUnico.svelte';
    import type { RegraNotaProjeto } from './types';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import BotaoExportar from '../lib/BotaoExportar.svelte';
    import Paginacao from '../lib/Paginacao.svelte';
    import { paginar, totalPaginas } from '../lib/paginar';
    import Alerta from '../lib/ui/Alerta.svelte';

    let { config, aoErro, aoSucesso }: {
        config: ConfigApp;
        aoErro: (mensagem: string) => void;
        aoSucesso: (mensagem: string) => void;
    } = $props();

    type OpcaoApi = { id: number; name?: string; title?: string; nome?: string };
    type Aluno = { id: number; nome: string; email: string };
    type Avaliacao = {
        id: number;
        title: string;
        sigla: string;
        /** Modalidade de avaliação: é ela que a regra do projeto pondera. */
        avaliacaotipoid: number;
        modalidade: string;
        quizids: number[];
        quizzes: string[];
        /** Conteúdos curriculares da avaliação: das ementas dela e/ou das questões dos quizzes. */
        conteudos?: ConteudoAvaliacao[];
    };
    type ConteudoAvaliacao = {
        id: number;
        title: string;
        teoria: boolean;
        pratica: boolean;
        /** De onde o conteúdo vem: ementa da avaliação, questão do quiz ou os dois. */
        origem: 'ementa' | 'quiz' | 'ambos';
    };
    const ORIGEM: Record<ConteudoAvaliacao['origem'], string> = {
        ementa: 'Ementa',
        quiz: 'Questão do quiz',
        ambos: 'Ementa e quiz',
    };
    const abordagem = (c: ConteudoAvaliacao): string =>
        c.teoria && c.pratica ? 'Te/Pr' : c.teoria ? 'Te' : c.pratica ? 'Pr' : '';
    /** Livro já criado: unidade com campos de nota, com o contexto do vínculo. */
    type LivroResumo = {
        id: number;
        unidadeid: number;
        unidadenome: string;
        unidadesigla: string;
        cursoid: number;
        cursonome: string;
        projetoid: number;
        projetonome: string;
        curriculoid: number;
        curriculonome: string;
        discentes: number;
        notas: number;
        campos: number;
        avaliacoes: number;
        timemodified: number;
        vinculado: boolean;
    };

    let cursos = $state<OpcaoApi[]>([]);
    let projetos = $state<OpcaoApi[]>([]);
    let curriculos = $state<OpcaoApi[]>([]);
    let unidades = $state<OpcaoApi[]>([]);
    let alunos = $state<Aluno[]>([]);
    let avaliacoes = $state<Avaliacao[]>([]);
    /** Notas digitadas, por `avaliacaoid:userid`. */
    let valores = $state<Record<string, string>>({});
    /** Notas que os quizzes dão a cada célula (para reaplicar). */
    let sugeridas = $state<Record<string, Record<string, number | null>>>({});
    /** Nota da própria unidade didática, por discente (coluna fixa). */
    let notaUnidade = $state<Record<string, string>>({});
    /** Regra do projeto: com ela a nota da unidade é calculada, não digitada. */
    let notagerada = $state(false);
    let regraNota = $state<RegraNotaProjeto[]>([]);
    /** Livros cadastrados (unidades com campos de nota criados). */
    let livros = $state<LivroResumo[]>([]);
    let pagina = $state(1);
    /** Livros marcados para exclusão; "Selecionar todas" marca só a página visível. */
    let selecionados = $state<number[]>([]);
    let excluindo = $state(false);
    let exclusao = $state<{ ids: number[]; rotulo: string } | null>(null);
    let paginas = $derived(totalPaginas(livros));
    let paginaMostrada = $derived(Math.min(pagina, paginas));
    let livrosPagina = $derived(paginar<LivroResumo>(livros, pagina));

    let cursoId = $state(0);
    let projetoId = $state(0);
    let curriculoId = $state(0);
    let unidadeId = $state(0);

    let carregando = $state(false);
    let carregandoLivros = $state(false);
    let abrindo = $state(false);
    let salvando = $state(false);
    let confirmar = $state(false);
    let erro = $state('');

    let tokenLivro = 0;
    let tokenProjetos = 0;
    let tokenCurriculos = 0;
    let tokenUnidades = 0;

    function comoOpcoes(itens: OpcaoApi[]): Opcao[] {
        return itens.map((item) => ({ id: item.id, nome: item.title || item.name || item.nome || '' }));
    }
    const opcoesCursos = $derived<Opcao[]>(comoOpcoes(cursos));
    const opcoesProjetos = $derived<Opcao[]>(comoOpcoes(projetos));
    const opcoesCurriculos = $derived<Opcao[]>(comoOpcoes(curriculos));
    const opcoesUnidades = $derived<Opcao[]>(comoOpcoes(unidades));
    const preenchidas = $derived(
        Object.values(notaUnidade).filter((valor) => valor.trim() !== '').length
        + Object.values(valores).filter((valor) => valor.trim() !== '').length,
    );
    // Padrão do plano de aprendizagem (CadastroPlano): a cascata à esquerda, o
    // resumo da unidade e os indicadores à direita e a matriz na largura toda.
    const nomeDe = (opcoes: Opcao[], id: number): string => opcoes.find((o) => o.id === id)?.nome ?? '';
    const nivelCascata = $derived([cursoId > 0, projetoId > 0, curriculoId > 0, unidadeId > 0].filter(Boolean).length);
    const celulas = $derived(alunos.length * (avaliacoes.length + 1));

    const mensagemVazia = $derived(
        cursoId <= 0
            ? 'Selecione o curso para carregar os projetos pedagógicos do vínculo.'
            : projetoId <= 0
                ? 'Selecione o projeto pedagógico para carregar os currículos herdados.'
                : curriculoId <= 0
                    ? 'Selecione o currículo para carregar as unidades didáticas herdadas.'
                    : unidadeId <= 0
                        ? 'Selecione a unidade didática para montar o livro de notas.'
                        : avaliacoes.length === 0
                            ? 'Esta unidade didática ainda não tem avaliações. Cadastre-as no formulário do currículo (Vínculos).'
                            : 'A turma do vínculo não tem discentes.',
    );

    const chave = (avaliacaoid: number, userid: number): string => `${avaliacaoid}:${userid}`;

    /** Nota digitada → número (vírgula ou ponto, até duas casas); vazio/inválido = sem nota. */
    function numeroDaNota(texto: string | undefined): number | null {
        const limpo = (texto ?? '').trim().replace(',', '.');
        return /^\d+(\.\d{1,2})?$/.test(limpo) ? Number(limpo) : null;
    }

    /**
     * Nota da unidade pela regra do projeto, calculada sobre o que está nas
     * células agora — inclusive as notas sugeridas pelos quizzes e o que acabou
     * de ser digitado, ainda não gravados. É o espelho de
     * `avaliacao_aprendizagem::calcular_nota_unidade()`: média das avaliações de
     * cada modalidade da regra × peso, dividido pela soma dos pesos das
     * modalidades em que o discente tem nota; sem nenhuma, fica sem nota. Antes
     * a coluna mostrava só o cálculo do servidor sobre as notas **gravadas**, e
     * ficava vazia (ou desatualizada) até salvar o livro.
     */
    const notaUnidadeCalculada = $derived.by<Record<string, number | null>>(() => {
        const saida: Record<string, number | null> = {};
        if (!notagerada) {
            return saida;
        }
        for (const aluno of alunos) {
            let soma = 0;
            let pesos = 0;
            for (const item of regraNota) {
                const notas = avaliacoes
                    .filter((avaliacao) => Number(avaliacao.avaliacaotipoid) === Number(item.tipoid))
                    .map((avaliacao) => numeroDaNota(valores[chave(avaliacao.id, aluno.id)]))
                    .filter((nota): nota is number => nota !== null);
                if (notas.length === 0) {
                    continue;
                }
                const peso = Number(item.peso);
                soma += (notas.reduce((a, b) => a + b, 0) / notas.length) * peso;
                pesos += peso;
            }
            saida[String(aluno.id)] = pesos > 0 ? Math.round((soma / pesos) * 100) / 100 : null;
        }
        return saida;
    });

    function textoNotaCalculada(userid: number): string {
        const nota = notaUnidadeCalculada[String(userid)];
        return nota === null || nota === undefined ? SEM_DATA : nota.toLocaleString('pt-BR', { maximumFractionDigits: 2 });
    }

    function normalizarMatriz(bruto: unknown): Record<string, Record<string, number | null>> {
        const saida: Record<string, Record<string, number | null>> = {};
        if (bruto && typeof bruto === 'object') {
            for (const [avaliacaoid, coluna] of Object.entries(bruto as Record<string, unknown>)) {
                const interna: Record<string, number | null> = {};
                if (coluna && typeof coluna === 'object') {
                    for (const [userid, valor] of Object.entries(coluna as Record<string, unknown>)) {
                        interna[userid] = valor === null || valor === '' ? null : Number(valor);
                    }
                }
                saida[avaliacaoid] = interna;
            }
        }
        return saida;
    }

    /** Converte uma coluna simples (userid => nota) em números anuláveis. */
    function normalizarColuna(bruto: unknown): Record<string, number | null> {
        const saida: Record<string, number | null> = {};
        if (bruto && typeof bruto === 'object') {
            for (const [userid, valor] of Object.entries(bruto as Record<string, unknown>)) {
                saida[userid] = valor === null || valor === '' ? null : Number(valor);
            }
        }
        return saida;
    }

    /** Limpa a matriz sem tocar na cascata (o nível escolhido é preservado). */
    function limparLivro(): void {
        alunos = [];
        avaliacoes = [];
        valores = {};
        sugeridas = {};
        notaUnidade = {};
        notagerada = false;
        regraNota = [];
        carregando = false;
        erro = '';
    }

    async function carregarCursos(): Promise<void> {
        const r = await operationApi<{ cursos: OpcaoApi[] }>(config.apiUrl, config.sesskey,
            'avaliacao_aprendizagem_cursos');
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        cursos = r.cursos;
    }

    /** Livros já criados, para a lista embutida no fim do formulário Novo. */
    async function carregarLivros(): Promise<void> {
        carregandoLivros = true;
        const r = await operationApi<{ livros: LivroResumo[] }>(config.apiUrl, config.sesskey,
            'avaliacao_aprendizagem_livros');
        carregandoLivros = false;
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        livros = r.livros;
    }

    function alternarSelecao(id: number): void {
        selecionados = selecionados.includes(id)
            ? selecionados.filter((item) => item !== id)
            : [...selecionados, id];
    }

    function selecionarPagina(): void {
        const ids = livrosPagina.map((livro) => livro.unidadeid);
        selecionados = [...new Set([...selecionados, ...ids])];
    }

    function limparSelecao(): void {
        selecionados = [];
    }

    /** Abre a confirmação do §8; a exclusão só acontece no aceite. */
    function pedirExclusao(livrosAlvo: LivroResumo[]): void {
        const ids = livrosAlvo.map((livro) => livro.unidadeid);
        if (ids.length === 0) {
            return;
        }
        exclusao = {
            ids,
            rotulo: ids.length === 1 ? livrosAlvo[0].unidadenome : `${ids.length} livros`,
        };
    }

    /** Exclui as notas dos livros escolhidos e recarrega a lista. */
    async function excluirLivros(): Promise<void> {
        const alvo = exclusao;
        exclusao = null;
        if (!alvo || excluindo) {
            return;
        }
        excluindo = true;
        const r = await operationApi<{ livros: number; notas: number }>(config.apiUrl,
            config.sesskey, 'avaliacao_aprendizagem_livro_excluir', { ids: alvo.ids });
        excluindo = false;
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        selecionados = selecionados.filter((id) => !alvo.ids.includes(id));
        // O livro aberto pode ter sido excluído: a matriz não pode continuar com
        // notas de uma unidade que não existe mais.
        if (alvo.ids.includes(unidadeId)) {
            unidadeId = 0;
            limparLivro();
        }
        await carregarLivros();
        aoSucesso(`${r.livros} livro(s) excluído(s): ${r.notas} nota(s) removida(s).`);
    }

    async function carregarProjetos(id: number): Promise<boolean> {
        const token = ++tokenProjetos;
        projetos = [];
        if (id <= 0) return false;
        const r = await operationApi<{ projetos: OpcaoApi[] }>(config.apiUrl, config.sesskey,
            'avaliacao_aprendizagem_projetos', { cursoid: id });
        if (token !== tokenProjetos) return false;
        if (!r.ok) {
            aoErro(r.error);
            return false;
        }
        projetos = r.projetos;
        return true;
    }

    async function carregarCurriculos(): Promise<boolean> {
        const token = ++tokenCurriculos;
        curriculos = [];
        if (cursoId <= 0 || projetoId <= 0) return false;
        const r = await operationApi<{ curriculos: OpcaoApi[] }>(config.apiUrl, config.sesskey,
            'avaliacao_aprendizagem_curriculos', { cursoid: cursoId, projetoid: projetoId });
        if (token !== tokenCurriculos) return false;
        if (!r.ok) {
            aoErro(r.error);
            return false;
        }
        curriculos = r.curriculos;
        return true;
    }

    async function carregarUnidades(id: number): Promise<boolean> {
        const token = ++tokenUnidades;
        unidades = [];
        if (id <= 0) return false;
        const r = await operationApi<{ unidades: OpcaoApi[] }>(config.apiUrl, config.sesskey,
            'avaliacao_aprendizagem_unidades', { curriculoid: id });
        if (token !== tokenUnidades) return false;
        if (!r.ok) {
            aoErro(r.error);
            return false;
        }
        unidades = r.unidades;
        return true;
    }

    /**
     * A cascata usa `aoEscolher` do seletor, sem `$effect`: abrir um livro da
     * lista define os quatro níveis de uma vez e não pode disparar limpezas no
     * meio da carga.
     */
    async function escolherCurso(id: number): Promise<void> {
        tokenProjetos++;
        tokenCurriculos++;
        tokenUnidades++;
        tokenLivro++;
        cursoId = id;
        projetoId = 0;
        curriculoId = 0;
        unidadeId = 0;
        projetos = [];
        curriculos = [];
        unidades = [];
        limparLivro();
        if (id <= 0) return;
        if (!(await carregarProjetos(id))) return;
        if (projetos.length === 1) {
            await escolherProjeto(projetos[0].id);
        }
    }

    async function escolherProjeto(id: number): Promise<void> {
        tokenCurriculos++;
        tokenUnidades++;
        tokenLivro++;
        projetoId = id;
        curriculoId = 0;
        unidadeId = 0;
        curriculos = [];
        unidades = [];
        limparLivro();
        if (id <= 0) return;
        if (!(await carregarCurriculos())) return;
        if (curriculos.length === 1) {
            await escolherCurriculo(curriculos[0].id);
        }
    }

    async function escolherCurriculo(id: number): Promise<void> {
        tokenUnidades++;
        tokenLivro++;
        curriculoId = id;
        unidadeId = 0;
        unidades = [];
        limparLivro();
        if (id <= 0) return;
        if (!(await carregarUnidades(id))) return;
        if (unidades.length === 1) {
            await escolherUnidade(unidades[0].id);
        }
    }

    async function escolherUnidade(id: number): Promise<void> {
        tokenLivro++;
        unidadeId = id;
        limparLivro();
        if (id > 0) {
            await carregarLivro();
        }
    }

    /** Monta a matriz; a nota gravada tem prioridade sobre a sugerida pelo quiz. */
    async function carregarLivro(): Promise<void> {
        const token = ++tokenLivro;
        alunos = [];
        avaliacoes = [];
        valores = {};
        sugeridas = {};
        notaUnidade = {};
        notagerada = false;
        regraNota = [];
        erro = '';
        if (cursoId <= 0 || projetoId <= 0 || curriculoId <= 0 || unidadeId <= 0) {
            return;
        }
        carregando = true;
        const r = await operationApi<{
            alunos: Aluno[];
            avaliacoes: Avaliacao[];
            notas: unknown;
            notaunidade: unknown;
            sugeridas: unknown;
            notagerada?: boolean;
            regranota?: RegraNotaProjeto[];
        }>(config.apiUrl, config.sesskey, 'avaliacao_aprendizagem_livro', {
            cursoid: cursoId,
            projetoid: projetoId,
            curriculoid: curriculoId,
            unidadecurricularid: unidadeId,
        });
        if (token !== tokenLivro) return;
        carregando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        alunos = r.alunos;
        avaliacoes = r.avaliacoes;
        const persistidas = normalizarMatriz(r.notas);
        sugeridas = normalizarMatriz(r.sugeridas);
        const unidade = normalizarColuna(r.notaunidade);
        const notasUnidade: Record<string, string> = {};
        for (const aluno of alunos) {
            const valor = unidade[String(aluno.id)];
            notasUnidade[String(aluno.id)] = valor === null || valor === undefined ? '' : String(valor);
        }
        notaUnidade = notasUnidade;
        notagerada = r.notagerada === true;
        regraNota = r.regranota ?? [];
        const proximo: Record<string, string> = {};
        for (const avaliacao of avaliacoes) {
            for (const aluno of alunos) {
                const gravada = persistidas[String(avaliacao.id)]?.[String(aluno.id)];
                const sugerida = sugeridas[String(avaliacao.id)]?.[String(aluno.id)];
                const valor = gravada ?? sugerida ?? null;
                proximo[chave(avaliacao.id, aluno.id)] = valor === null ? '' : String(valor);
            }
        }
        valores = proximo;
    }

    /** Abre um livro da lista com o contexto inteiro e a mesma matriz da tela. */
    async function abrirLivro(livro: LivroResumo): Promise<void> {
        if (abrindo) return;
        abrindo = true;
        tokenProjetos++;
        tokenCurriculos++;
        tokenUnidades++;
        tokenLivro++;
        cursoId = livro.cursoid;
        projetoId = livro.projetoid;
        curriculoId = livro.curriculoid;
        unidadeId = livro.unidadeid;
        projetos = [];
        curriculos = [];
        unidades = [];
        limparLivro();
        try {
            if (!livro.vinculado || livro.cursoid <= 0 || livro.projetoid <= 0
                || livro.curriculoid <= 0 || livro.unidadeid <= 0) {
                erro = 'Este livro não está mais vinculado a um curso, projeto e currículo.';
                return;
            }
            if (!(await carregarProjetos(livro.cursoid))) return;
            if (!(await carregarCurriculos())) return;
            if (!(await carregarUnidades(livro.curriculoid))) return;
            await carregarLivro();
        } finally {
            abrindo = false;
        }
    }

    function valorDe(avaliacaoid: number, userid: number): string {
        return valores[chave(avaliacaoid, userid)] ?? '';
    }

    function definirValor(avaliacaoid: number, userid: number, evento: Event): void {
        const alvo = evento.currentTarget as HTMLInputElement;
        valores = { ...valores, [chave(avaliacaoid, userid)]: alvo.value };
    }

    function definirNotaUnidade(userid: number, evento: Event): void {
        const alvo = evento.currentTarget as HTMLInputElement;
        notaUnidade = { ...notaUnidade, [String(userid)]: alvo.value };
    }

    /** Reaplica as notas dos quizzes nas células (antes de gravar). */
    function preencherDosQuizzes(): void {
        const proximo: Record<string, string> = {};
        for (const avaliacao of avaliacoes) {
            for (const aluno of alunos) {
                const valor = sugeridas[String(avaliacao.id)]?.[String(aluno.id)];
                proximo[chave(avaliacao.id, aluno.id)] = valor === null || valor === undefined ? '' : String(valor);
            }
        }
        valores = proximo;
        aoSucesso('Campos preenchidos com as notas dos quizzes relacionados.');
    }

    function pedirSalvar(): void {
        erro = '';
        confirmar = true;
    }

    async function gravar(): Promise<void> {
        const linhas = [];
        // Com regra no projeto, a nota da unidade é calculada pelo servidor a
        // partir das avaliações: não vai linha da coluna fixa (seria sobrescrita).
        if (!notagerada) {
            for (const aluno of alunos) {
                linhas.push({ avaliacaoid: 0, userid: aluno.id, nota: notaUnidade[String(aluno.id)] ?? '' });
            }
        }
        for (const avaliacao of avaliacoes) {
            for (const aluno of alunos) {
                linhas.push({
                    avaliacaoid: avaliacao.id,
                    userid: aluno.id,
                    nota: valores[chave(avaliacao.id, aluno.id)] ?? '',
                });
            }
        }
        salvando = true;
        const r = await operationApi<{ gravadas: number; alunos: number; avaliacoes: number }>(
            config.apiUrl, config.sesskey, 'avaliacao_aprendizagem_livro_salvar', {
                cursoid: cursoId,
                projetoid: projetoId,
                curriculoid: curriculoId,
                unidadecurricularid: unidadeId,
                linhas,
            });
        salvando = false;
        confirmar = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        const resumo = r.avaliacoes > 0
            ? ` — nota da unidade e ${r.avaliacoes} avaliação(ões)`
            : ' — nota da unidade';
        aoSucesso(`Livro de notas salvo: ${r.gravadas} nota(s)${resumo}.`);
        await carregarLivro();
        pagina = 1;
        await carregarLivros();
    }

    onMount(() => {
        void carregarCursos();
        void carregarLivros();
    });
</script>

{#snippet icone()}<DrawSquareOutline />{/snippet}

<div class="gs-form">
    <!-- Padrão do plano de aprendizagem: casca CadastroPlano (gs-pa-*). O livro
         não tem Título: é a unidade didática do vínculo do curso. -->
    <CadastroPlano idTitulo="ga-livro-titulo" titulo="Novo livro de notas" raiz="Livro de notas" {icone}
        rotuloPreenchimento="Cascata do livro"
        selos={[
            unidadeId > 0 ? { texto: nomeDe(opcoesUnidades, unidadeId), tom: 'info' } : { texto: 'Escolha a unidade didática', tom: 'aviso' },
            ...(cursoId > 0 ? [{ texto: nomeDe(opcoesCursos, cursoId), tom: 'neutro' as const }] : []),
            ...(unidadeId > 0
                ? [notagerada
                    ? { texto: 'Nota da unidade pela regra do projeto', tom: 'sucesso' as const }
                    : { texto: 'Nota da unidade lançada à mão', tom: 'neutro' as const }]
                : []),
        ]}
        nota={notagerada
            ? `Regra: ${regraNota.map((item) => `${item.nome || `#${item.tipoid}`} (peso ${item.peso})`).join(' · ')}`
            : ''}
        preenchidos={nivelCascata} campos={4}
        quadros={unidadeId > 0 && alunos.length
            ? [{ titulo: 'Avaliações e conteúdos curriculares', conteudo: conteudosDasAvaliacoes }]
            : []}
        indicadores={unidadeId > 0 && alunos.length ? [
            { rotulo: 'Discentes', texto: String(alunos.length) },
            { rotulo: 'Avaliações', texto: String(avaliacoes.length) },
            { rotulo: 'Notas', texto: `${preenchidas} / ${celulas}`,
                percentual: celulas > 0 ? Math.round((preenchidas * 100) / celulas) : null },
        ] : []}
        topo={topoLivro} {largo} acoes={acoesLivro}
        aoEnviar={(evento) => { evento.preventDefault(); if (unidadeId > 0 && alunos.length) pedirSalvar(); }}>
        {#snippet dados()}
            <SeletorUnico rotulo="Curso" opcoes={opcoesCursos} bind:selecionado={cursoId}
                aoEscolher={escolherCurso}
                placeholder="Selecione o curso" textoVazio="Nenhum curso com currículo vinculado." />
            <SeletorUnico rotulo="Projeto pedagógico" opcoes={opcoesProjetos} bind:selecionado={projetoId}
                aoEscolher={escolherProjeto}
                placeholder="Selecione o projeto pedagógico"
                textoVazio="Nenhum projeto pedagógico no vínculo do curso."
                desabilitado={cursoId <= 0} />
            <SeletorUnico rotulo="Currículo" opcoes={opcoesCurriculos} bind:selecionado={curriculoId}
                aoEscolher={escolherCurriculo}
                placeholder="Selecione o currículo"
                textoVazio="Nenhum currículo herdado pelo projeto escolhido."
                desabilitado={projetoId <= 0} />
            <SeletorUnico rotulo="Unidade didática" opcoes={opcoesUnidades} bind:selecionado={unidadeId}
                aoEscolher={escolherUnidade}
                placeholder="Selecione a unidade"
                textoVazio="Nenhuma unidade didática herdada pelo currículo escolhido."
                desabilitado={curriculoId <= 0} />
        {/snippet}
    </CadastroPlano>

    <details class="sys-cartao gs-novo-card">
        <summary class="gs-novo-resumo gs-lista-resumo">
            <h4 class="gs-passo-subtitulo">Livros de notas cadastrados</h4>
            <span class="gs-novo-seta" aria-hidden="true"><ChevronDownOutline /></span>
        </summary>
        <div class="sys-cartao-corpo gs-lista-corpo">
            <BotaoExportar {config} entidade="livro_notas" arquivo="livros_de_notas.csv"
                aoErro={aoErro} />

            {#if carregandoLivros}
                <p class="sys-muted" role="status" aria-busy="true">Carregando os livros cadastrados…</p>
            {:else if !livros.length}
                <p class="sys-vazio">Nenhum livro de notas cadastrado. Monte a matriz e clique em Salvar livro de notas.</p>
            {:else}
                <div class="ga-livro-barra">
                    <div class="ga-livro-acoes">
                        <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                            disabled={livrosPagina.length === 0} onclick={selecionarPagina}>
                            Selecionar todas
                        </button>
                        <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                            disabled={selecionados.length === 0} onclick={limparSelecao}>
                            Limpar
                        </button>
                        <button type="button" class="sys-botao sys-botao-perigo sys-botao-xs"
                            disabled={selecionados.length === 0 || excluindo}
                            onclick={() => pedirExclusao(livros.filter((livro) => selecionados.includes(livro.unidadeid)))}>
                            Excluir selecionadas ({selecionados.length})
                        </button>
                    </div>
                </div>
                <div class="ga-tabela-rolavel">
                    <Table hoverable={true} striped={true} border={false} class="sys-tabela">
                        <thead>
                            <tr>
                                <th scope="col"><span class="sr-only">Seleção</span></th>
                                <th scope="col">Curso</th>
                                <th scope="col">Projeto pedagógico</th>
                                <th scope="col">Currículo</th>
                                <th scope="col">Unidade didática</th>
                                <th scope="col">Discentes</th>
                                <th scope="col">Notas</th>
                                <th scope="col">Avaliações</th>
                                <th scope="col">Atualizado</th>
                                <th scope="col">Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            {#each livrosPagina as livro (livro.id)}
                                <TableBodyRow>
                                    <td class="ga-selecao">
                                        <input class="sys-caixa-selecao" type="checkbox"
                                            aria-label={`Selecionar livro de ${livro.unidadenome}`}
                                            checked={selecionados.includes(livro.unidadeid)}
                                            onchange={() => alternarSelecao(livro.unidadeid)} />
                                    </td>
                                    <td>{livro.cursonome || SEM_DATA}</td>
                                    <td>{livro.projetonome || SEM_DATA}</td>
                                    <td>{livro.curriculonome || SEM_DATA}</td>
                                    <td>
                                        <span class="ga-discente">{livro.unidadenome}</span>
                                        {#if livro.unidadesigla}
                                            <span class="sys-muted ga-avaliacao-meta">{livro.unidadesigla}</span>
                                        {/if}
                                    </td>
                                    <td>{livro.discentes}</td>
                                    <td>{livro.notas} de {livro.campos}</td>
                                    <td>{livro.avaliacoes}</td>
                                    <td>{dataHora(livro.timemodified)}</td>
                                    <td>
                                        <div class="ga-livro-acoes">
                                            <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                                aria-label={`Editar livro de notas de ${livro.unidadenome}`}
                                                disabled={abrindo || !livro.vinculado}
                                                onclick={() => void abrirLivro(livro)}>
                                                Editar
                                            </button>
                                            <button type="button" class="sys-botao sys-botao-perigo sys-botao-xs"
                                                aria-label={`Excluir livro de notas de ${livro.unidadenome}`}
                                                disabled={excluindo}
                                                onclick={() => pedirExclusao([livro])}>
                                                Excluir
                                            </button>
                                        </div>
                                    </td>
                                </TableBodyRow>
                            {/each}
                        </tbody>
                    </Table>
                </div>
                <Paginacao pagina={paginaMostrada} paginas={paginas} rotulo="livros de notas"
                    aoMudar={(nova) => (pagina = nova)} />
            {/if}
        </div>
    </details>
</div>

{#snippet conteudosDasAvaliacoes()}
    {#if avaliacoes.length === 0}
        <p class="sys-muted">Esta unidade didática ainda não tem avaliações; a coluna Nota da unidade continua disponível.</p>
    {:else}
        <ul class="ga-avaliacoes-conteudos" aria-label="Conteúdos curriculares de cada avaliação">
            {#each avaliacoes as avaliacao (avaliacao.id)}
                {@const conteudos = avaliacao.conteudos ?? []}
                <li>
                    <!-- Aberto por padrão: é a informação que o pedido quer à vista. -->
                    <details open>
                        <summary class="ga-avaliacao-resumo">
                            <span class="ga-avaliacao-titulo">
                                {avaliacao.sigla ? `${avaliacao.sigla} · ${avaliacao.title}` : avaliacao.title}
                            </span>
                            <span class="sys-muted ga-avaliacao-meta">
                                {[avaliacao.modalidade, avaliacao.quizzes.join(' · '),
                                    `${conteudos.length} ${conteudos.length === 1 ? 'conteúdo curricular' : 'conteúdos curriculares'}`]
                                    .filter(Boolean).join(' — ')}
                            </span>
                        </summary>
                        {#if conteudos.length === 0}
                            <p class="sys-muted ga-conteudos-vazio">
                                Sem conteúdos: a avaliação não escolheu ementa e as questões dos quizzes não têm
                                conteúdo relacionado no classificador.
                            </p>
                        {:else}
                            <ul class="ga-conteudos" aria-label={`Conteúdos curriculares de ${avaliacao.title}`}>
                                {#each conteudos as conteudo (conteudo.id)}
                                    <li>
                                        <span>{conteudo.title}</span>
                                        <span class="gs-pa-selos">
                                            {#if abordagem(conteudo)}<Selo tom="info" tamanho="sm">{abordagem(conteudo)}</Selo>{/if}
                                            <Selo tom={conteudo.origem === 'quiz' ? 'aviso' : conteudo.origem === 'ambos' ? 'sucesso' : 'neutro'}
                                                tamanho="sm">{ORIGEM[conteudo.origem]}</Selo>
                                        </span>
                                    </li>
                                {/each}
                            </ul>
                        {/if}
                    </details>
                </li>
            {/each}
        </ul>
    {/if}
{/snippet}

{#snippet topoLivro()}
    {#if erro}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {/if}
{/snippet}

{#snippet largo()}
    {#if unidadeId <= 0}
        <p class="sys-muted">Escolha curso, projeto, currículo e unidade didática para montar a matriz de notas.</p>
    {:else if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando o livro de notas…</p>
    {:else if !alunos.length}
        <p class="sys-vazio">{mensagemVazia}</p>
    {:else}
        <div class="gs-pa-quadro-cabecalho ga-matriz-cabecalho">
            <h5>Livro de notas da unidade</h5>
            <span class="sys-muted">
                {alunos.length} discente(s) × {avaliacoes.length} avaliação(ões) — {preenchidas} nota(s) preenchida(s)
            </span>
        </div>
        {#if notagerada}
            <p class="sys-muted">
                A nota da unidade é gerada pela regra do projeto pedagógico:
                {regraNota.map((item) => `${item.nome || `#${item.tipoid}`} (peso ${item.peso})`).join(' · ')}.
                A coluna acompanha as notas da tela e é gravada ao salvar o livro.
            </p>
        {/if}
        <div class="ga-tabela-rolavel">
            <Table hoverable={true} striped={true} border={false} class="sys-tabela">
                <thead>
                    <tr>
                        <th scope="col">Discente</th>
                        <th scope="col">
                            <span class="ga-avaliacao-titulo">Nota da unidade</span>
                            <span class="sys-muted ga-avaliacao-meta">Nota da própria unidade didática</span>
                        </th>
                        {#each avaliacoes as avaliacao (avaliacao.id)}
                            <th scope="col">
                                <span class="ga-avaliacao-titulo">
                                    {avaliacao.sigla ? `${avaliacao.sigla} · ${avaliacao.title}` : avaliacao.title}
                                </span>
                                {#if avaliacao.modalidade}
                                    <span class="sys-muted ga-avaliacao-meta">{avaliacao.modalidade}</span>
                                {/if}
                                {#if avaliacao.quizzes.length}
                                    <span class="sys-muted ga-avaliacao-meta">
                                        {avaliacao.quizzes.join(' · ')}
                                    </span>
                                {/if}
                                {#if (avaliacao.conteudos ?? []).length}
                                    <span class="sys-muted ga-avaliacao-meta"
                                        title={(avaliacao.conteudos ?? []).map((c) => c.title).join('\n')}>
                                        {(avaliacao.conteudos ?? []).length} conteúdo(s) curricular(es)
                                    </span>
                                {/if}
                            </th>
                        {/each}
                    </tr>
                </thead>
                <tbody>
                    {#each alunos as aluno (aluno.id)}
                        <TableBodyRow>
                            <td>
                                <span class="ga-discente">{aluno.nome}</span><br />
                                <span class="sys-muted">{aluno.email}</span>
                            </td>
                            <td>
                                {#if notagerada}
                                    <span class="ga-nota-calculada">
                                        {textoNotaCalculada(aluno.id)}
                                    </span>
                                {:else}
                                    <input class="sys-campo ga-nota" type="text" inputmode="decimal"
                                        maxlength="8"
                                        aria-label={`Nota da unidade de ${aluno.nome}`}
                                        value={notaUnidade[String(aluno.id)] ?? ''}
                                        oninput={(evento) => definirNotaUnidade(aluno.id, evento)} />
                                {/if}
                            </td>
                            {#each avaliacoes as avaliacao (avaliacao.id)}
                                <td>
                                    <input class="sys-campo ga-nota" type="text" inputmode="decimal"
                                        maxlength="8"
                                        aria-label={`Nota de ${aluno.nome} em ${avaliacao.title}`}
                                        value={valorDe(avaliacao.id, aluno.id)}
                                        oninput={(evento) => definirValor(avaliacao.id, aluno.id, evento)} />
                                </td>
                            {/each}
                        </TableBodyRow>
                    {/each}
                </tbody>
            </Table>
        </div>
    {/if}
{/snippet}

{#snippet acoesLivro()}
    {#if unidadeId > 0 && alunos.length && !carregando}
        {#if avaliacoes.length > 0}
            <button type="button" class="sys-botao sys-botao-contorno"
                onclick={preencherDosQuizzes}>
                Preencher com os quizzes
            </button>
        {/if}
        <button type="submit" class="sys-botao sys-botao-primario" disabled={salvando}>
            Salvar livro de notas
        </button>
    {/if}
{/snippet}

<DialogoConfirmacao aberto={exclusao !== null} titulo="Excluir livro de notas"
    mensagem={exclusao
        ? `Excluir ${exclusao.rotulo}? As notas lançadas serão removidas e a ação será registrada no histórico de auditoria.`
        : ''}
    textoConfirmar="Excluir" aoConfirmar={excluirLivros} aoCancelar={() => (exclusao = null)} />

<DialogoConfirmacao aberto={confirmar} titulo="Salvar livro de notas"
    mensagem={`Serão gravadas ${preenchidas} nota(s) de ${alunos.length} discente(s): a nota da unidade${avaliacoes.length > 0 ? ` e as ${avaliacoes.length} avaliação(ões) da unidade` : ''}. Campo vazio limpa a nota do discente.`}
    textoConfirmar="Salvar livro de notas" aoConfirmar={gravar} aoCancelar={() => (confirmar = false)} />

<style>
    /* Quadro "Avaliações e conteúdos curriculares" (coluna da direita). */
    .ga-avaliacoes-conteudos,
    .ga-conteudos {
        margin: 0;
        padding: 0;
        list-style: none;
        display: grid;
        gap: 0.5rem;
    }
    .ga-avaliacao-resumo {
        display: grid;
        gap: 0.1rem;
        cursor: pointer;
    }
    .ga-avaliacao-resumo:focus-visible {
        outline: 2px solid var(--sys-acento);
        outline-offset: 2px;
    }
    .ga-conteudos {
        gap: 0.3rem;
        margin: 0.4rem 0 0 0.75rem;
    }
    .ga-conteudos > li {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.3rem 0.6rem;
        padding: 0.35rem 0.55rem;
        border-radius: var(--sys-raio);
        background: var(--sys-fundo-subtil);
        font-size: 0.9rem;
    }
    .ga-conteudos-vazio {
        margin: 0.35rem 0 0 0.75rem;
        font-size: 0.88rem;
    }
    .ga-livro-barra {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.6rem;
    }
    .ga-livro-acoes {
        display: flex;
        flex-wrap: wrap;
        gap: 0.5rem;
    }
    /* Ações do livro (preencher e salvar) ficam abaixo da matriz, à direita. */
    .ga-tabela-rolavel {
        overflow-x: auto;
    }
    .ga-nota {
        width: 6.5rem;
        text-align: right;
    }
    /* Nota da unidade calculada pela regra do projeto: leitura, sem campo. */
    .ga-nota-calculada {
        display: inline-block;
        min-width: 6.5rem;
        text-align: right;
        font-weight: 650;
    }
    .ga-selecao {
        width: 2.5rem;
    }
    .ga-avaliacao-titulo {
        display: block;
        font-weight: 650;
    }
    .ga-avaliacao-meta {
        display: block;
        font-weight: 400;
        font-size: 0.78rem;
    }
    .ga-discente {
        font-weight: 600;
    }
</style>
