<script lang="ts">
    import { Table, TableBodyRow } from 'flowbite-svelte';
    /**
     * Gestão de conteúdo — importação de ODT, visualização completa, seleções de
     * trechos do texto e relação dos capítulos/seleções com os itens curriculares.
     *
     * A relação segue a cascata do currículo: curso acadêmico → projeto pedagógico
     * → unidade didática → ementa → conteúdo curricular, com as avaliações vindo
     * das unidades selecionadas. Curso e projeto são filtros; unidade, ementa,
     * conteúdo e avaliação são as relações gravadas.
     */
    import { onMount, tick } from 'svelte';
    import Selo from '../lib/ui/Selo.svelte';
    import Alerta from '../lib/ui/Alerta.svelte';
    import Botao from '../lib/ui/Botao.svelte';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import { enviarArquivo, operationApi, TEMPO_LIMITE_LONGO_MS, urlArquivo } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import { dataHora } from '../lib/datas';

    type RelacaoRef = { id: number; title: string; sigla?: string };
    type RelacaoTipo = 'conteudos' | 'unidades' | 'ementas' | 'avaliacoes';
    type Relacoes = Record<RelacaoTipo, RelacaoRef[]>;
    type Selecao = {
        id: number;
        livroid: number;
        titulo: string;
        texto: string;
        inicio: number;
        fim: number;
        timecreated: number;
        timemodified: number;
        conteudos: RelacaoRef[];
        unidades: RelacaoRef[];
        ementas: RelacaoRef[];
        avaliacoes: RelacaoRef[];
    };
    type Capitulo = {
        id: number;
        livroid: number;
        titulo: string;
        ordem: number;
        ancora: string;
        conteudos: RelacaoRef[];
        unidades: RelacaoRef[];
        ementas: RelacaoRef[];
        avaliacoes: RelacaoRef[];
    };
    type CursoOpcao = { id: number; title: string; sigla?: string };
    type ProjetoOpcao = CursoOpcao & { cursoids: number[]; unidadeids: number[] };
    type UnidadeOpcao = CursoOpcao & { projetoids: number[] };
    type EmentaOpcao = { id: number; title: string; unidadeids: number[] };
    type ConteudoOpcao = { id: number; title: string; ementaids: number[] };
    type AvaliacaoOpcao = CursoOpcao & { unidadeids: number[] };
    type Catalogo = {
        cursos: CursoOpcao[];
        projetos: ProjetoOpcao[];
        unidades: UnidadeOpcao[];
        ementas: EmentaOpcao[];
        conteudos: ConteudoOpcao[];
        avaliacoes: AvaliacaoOpcao[];
    };
    type AlvoRelacao = { tipo: 'capitulo' | 'selecao'; id: number; titulo: string };
    type SelecaoPendente = { texto: string; inicio: number; fim: number };

    const gruposRelacao: Array<{ tipo: RelacaoTipo; singular: string; vazio: string }> = [
        { tipo: 'conteudos', singular: 'conteúdo curricular', vazio: 'Nenhum conteúdo curricular nesta ementa.' },
        { tipo: 'unidades', singular: 'unidade didática', vazio: 'Nenhuma unidade didática neste projeto.' },
        { tipo: 'ementas', singular: 'ementa', vazio: 'Nenhuma ementa nas unidades selecionadas.' },
        { tipo: 'avaliacoes', singular: 'avaliação', vazio: 'Nenhuma avaliação nas unidades selecionadas.' },
    ];
    const MAX_TEXTO = 20000;
    type LivroResumo = {
        id: number;
        title: string;
        nome: string;
        filename: string;
        filesize: number;
        userid: number;
        usermodified: number;
        timecreated: number;
        timemodified: number;
        capitulos: number;
    };
    type LivroDetalhe = Omit<LivroResumo, 'capitulos'> & {
        htmlcontent: string;
        descricao: string;
        capitulos: Capitulo[];
        selecoes: Selecao[];
        fileurl?: string;
    };

    let {
        config,
        aoSalvo,
    }: {
        config: ConfigApp;
        aoSalvo: (mensagem: string) => void;
    } = $props();

    let carregando = $state(true);
    let erro = $state('');
    let livros = $state<LivroResumo[]>([]);
    let opcoes = $state<Catalogo>({
        cursos: [], projetos: [], unidades: [], ementas: [], conteudos: [], avaliacoes: [],
    });

    // Importação
    let nome = $state('');
    let descricao = $state('');
    let arquivo = $state<File | null>(null);
    let entrada: HTMLInputElement | undefined = $state();
    let importando = $state(false);
    let confirmarImportacao = $state(false);

    // Visualização / detalhe
    let detalhe = $state<LivroDetalhe | null>(null);
    let carregandoDetalhe = $state(false);
    let secao = $state<'lista' | 'importar' | 'ver'>('lista');
    let visualizacao: HTMLDivElement | undefined = $state();

    // Seleções de texto
    let selecaoPendente = $state<SelecaoPendente | null>(null);
    let tituloSelecao = $state('');
    let confirmarSelecao = $state(false);
    let criandoSelecao = $state(false);
    let erroSelecao = $state('');
    let campoTitulo: HTMLInputElement | undefined = $state();
    let excluirSelecaoId = $state<number | null>(null);
    let excluindoSelecao = $state(false);
    let destaqueAtivo = $state<number | null>(null);

    // Relações
    let alvoRelacao = $state<AlvoRelacao | null>(null);
    let selecionados = $state<Record<RelacaoTipo, number[]>>({
        conteudos: [], unidades: [], ementas: [], avaliacoes: [],
    });
    let salvandoRel = $state(false);
    let confirmarRelacoes = $state(false);
    let cursoFiltro = $state(0);
    let projetoFiltro = $state(0);

    // Exclusão do livro
    let excluirId = $state<number | null>(null);
    let excluindo = $state(false);

    onMount(() => {
        void carregar();
    });

    $effect(() => {
        if (confirmarSelecao) {
            void tick().then(() => campoTitulo?.focus());
        }
    });

    // Reaplica os destaques quando a lista de seleções ou o destaque ativo muda.
    const assinaturaDestaques = $derived(
        (detalhe?.selecoes ?? []).map((s) => `${s.id}:${s.inicio}:${s.fim}`).join('|'),
    );
    $effect(() => {
        void assinaturaDestaques;
        void destaqueAtivo;
        if (secao !== 'ver' || !detalhe || !visualizacao) {
            return;
        }
        void tick().then(() => {
            if (visualizacao) aplicarDestaques();
        });
    });

    async function carregar(): Promise<void> {
        carregando = true;
        erro = '';
        try {
            const [rLivros, rCont] = await Promise.all([
                operationApi<{ ok: boolean; livros?: LivroResumo[]; error?: string }>(
                    config.apiUrl, config.sesskey, 'livro_listar', {},
                ),
                operationApi<{ ok: boolean; error?: string } & Partial<Catalogo>>(
                    config.apiUrl, config.sesskey, 'livro_conteudos', {},
                ),
            ]);
            if (!rLivros.ok) {
                erro = rLivros.error || 'Não foi possível listar os conteúdos.';
                return;
            }
            livros = rLivros.livros ?? [];
            if (rCont.ok) {
                opcoes = {
                    cursos: rCont.cursos ?? [],
                    projetos: rCont.projetos ?? [],
                    unidades: rCont.unidades ?? [],
                    ementas: rCont.ementas ?? [],
                    conteudos: rCont.conteudos ?? [],
                    avaliacoes: rCont.avaliacoes ?? [],
                };
            }
        } finally {
            carregando = false;
        }
    }

    function escolher(evento: Event): void {
        const campo = evento.currentTarget as HTMLInputElement;
        arquivo = campo.files?.[0] ?? null;
        erro = '';
    }

    function solicitarImportacao(): void {
        if (!arquivo || importando) return;
        if (!nome.trim()) {
            erro = 'Informe o nome do conteúdo.';
            return;
        }
        erro = '';
        confirmarImportacao = true;
    }

    async function importar(): Promise<void> {
        if (!arquivo || importando) return;
        confirmarImportacao = false;
        importando = true;
        erro = '';
        try {
            const livroUrl = config.livroUrl ?? urlArquivo(config, 'livro.php');
            const up = await enviarArquivo<{ draftitemid?: number }>(
                livroUrl,
                config.sesskey,
                arquivo,
                'Não foi possível enviar o arquivo.',
                { tempoLimite: TEMPO_LIMITE_LONGO_MS },
            );
            if (!up.ok) {
                erro = up.error;
                return;
            }
            const draft = Number(up.draftitemid ?? 0);
            if (!draft) {
                erro = 'Rascunho do arquivo não foi criado.';
                return;
            }
            await gravarImportacao(draft);
        } catch (e) {
            erro = e instanceof Error ? e.message : 'Falha na importação.';
        } finally {
            importando = false;
        }
    }

    async function gravarImportacao(draftitemid: number): Promise<void> {
        const r = await operationApi<{ ok: boolean; livro?: LivroResumo; error?: string }>(
            config.apiUrl,
            config.sesskey,
            'livro_importar',
            {
                draftitemid,
                nome: nome.trim(),
                descricao: descricao.trim(),
            },
            TEMPO_LIMITE_LONGO_MS,
        );
        if (!r.ok || !r.livro) {
            erro = r.error || 'Não foi possível gravar o conteúdo.';
            return;
        }
        aoSalvo('Conteúdo importado.');
        nome = '';
        descricao = '';
        arquivo = null;
        if (entrada) entrada.value = '';
        secao = 'lista';
        await carregar();
        await abrirDetalhe(r.livro.id);
    }

    async function abrirDetalhe(id: number): Promise<void> {
        carregandoDetalhe = true;
        erro = '';
        try {
            const r = await operationApi<{ ok: boolean; livro?: LivroDetalhe; error?: string }>(
                config.apiUrl, config.sesskey, 'livro_detalhar', { id },
            );
            if (!r.ok || !r.livro) {
                erro = r.error || 'Não foi possível abrir o conteúdo.';
                return;
            }
            detalhe = { ...r.livro, selecoes: r.livro.selecoes ?? [] };
            secao = 'ver';
            alvoRelacao = null;
            selecaoPendente = null;
            destaqueAtivo = null;
            cursoFiltro = 0;
            projetoFiltro = 0;
        } finally {
            carregandoDetalhe = false;
        }
    }

    function iniciarRelacao(cap: Capitulo): void {
        alvoRelacao = { tipo: 'capitulo', id: cap.id, titulo: cap.titulo };
        selecionados = {
            conteudos: (cap.conteudos ?? []).map((c) => c.id),
            unidades: (cap.unidades ?? []).map((c) => c.id),
            ementas: (cap.ementas ?? []).map((c) => c.id),
            avaliacoes: (cap.avaliacoes ?? []).map((c) => c.id),
        };
        prepararCascata();
    }

    function iniciarRelacaoSelecao(selecao: Selecao): void {
        alvoRelacao = { tipo: 'selecao', id: selecao.id, titulo: selecao.titulo };
        selecionados = {
            conteudos: (selecao.conteudos ?? []).map((c) => c.id),
            unidades: (selecao.unidades ?? []).map((c) => c.id),
            ementas: (selecao.ementas ?? []).map((c) => c.id),
            avaliacoes: (selecao.avaliacoes ?? []).map((c) => c.id),
        };
        prepararCascata();
    }

    /** Abre a cascata no primeiro caminho das relações já gravadas. */
    function prepararCascata(): void {
        const unidades = new Set<number>(selecionados.unidades);
        for (const ementa of opcoes.ementas) {
            if (selecionados.ementas.includes(ementa.id)) {
                ementa.unidadeids.forEach((id) => unidades.add(id));
            }
        }
        for (const avaliacao of opcoes.avaliacoes) {
            if (selecionados.avaliacoes.includes(avaliacao.id)) {
                avaliacao.unidadeids.forEach((id) => unidades.add(id));
            }
        }
        const unidade = opcoes.unidades.find((item) => unidades.has(item.id));
        projetoFiltro = unidade?.projetoids[0] ?? 0;
        cursoFiltro = opcoes.projetos.find((projeto) => projeto.id === projetoFiltro)?.cursoids[0] ?? 0;
    }

    function alternar(tipo: RelacaoTipo, id: number): void {
        const atuais = selecionados[tipo];
        selecionados = {
            ...selecionados,
            [tipo]: atuais.includes(id) ? atuais.filter((x) => x !== id) : [...atuais, id],
        };
        if (tipo === 'unidades' || tipo === 'ementas') {
            podarRelacoes();
        }
    }

    /**
     * Remove as relações que deixaram de ter pai na cascata. Sem isso, um
     * conteúdo de uma ementa desmarcada continuaria no estado (invisível) e
     * seria gravado ao salvar.
     */
    function podarRelacoes(): void {
        const unidades = selecionados.unidades;
        const ementas = selecionados.ementas.filter((id) => {
            const ementa = opcoes.ementas.find((item) => item.id === id);
            return !ementa || ementa.unidadeids.length === 0
                || ementa.unidadeids.some((unidadeid) => unidades.includes(unidadeid));
        });
        const conteudos = selecionados.conteudos.filter((id) => {
            const conteudo = opcoes.conteudos.find((item) => item.id === id);
            return !conteudo || conteudo.ementaids.length === 0
                || conteudo.ementaids.some((ementaid) => ementas.includes(ementaid));
        });
        const avaliacoes = selecionados.avaliacoes.filter((id) => {
            const avaliacao = opcoes.avaliacoes.find((item) => item.id === id);
            return !avaliacao || avaliacao.unidadeids.length === 0
                || avaliacao.unidadeids.some((unidadeid) => unidades.includes(unidadeid));
        });
        selecionados = { ...selecionados, ementas, conteudos, avaliacoes };
    }

    function projetosVisiveis(): ProjetoOpcao[] {
        if (!cursoFiltro) return [];
        return opcoes.projetos.filter((projeto) => projeto.cursoids.includes(cursoFiltro));
    }

    function unidadesVisiveis(): UnidadeOpcao[] {
        return opcoes.unidades.filter((unidade) =>
            (projetoFiltro > 0 && unidade.projetoids.includes(projetoFiltro))
            || selecionados.unidades.includes(unidade.id),
        );
    }

    function ementasVisiveis(): EmentaOpcao[] {
        if (selecionados.unidades.length === 0) return [];
        return opcoes.ementas.filter((ementa) =>
            ementa.unidadeids.some((id) => selecionados.unidades.includes(id))
            || selecionados.ementas.includes(ementa.id),
        );
    }

    function conteudosVisiveis(): ConteudoOpcao[] {
        if (selecionados.ementas.length === 0) return [];
        return opcoes.conteudos.filter((conteudo) =>
            conteudo.ementaids.some((id) => selecionados.ementas.includes(id))
            || selecionados.conteudos.includes(conteudo.id),
        );
    }

    function avaliacoesVisiveis(): AvaliacaoOpcao[] {
        if (selecionados.unidades.length === 0) return [];
        return opcoes.avaliacoes.filter((avaliacao) =>
            avaliacao.unidadeids.some((id) => selecionados.unidades.includes(id))
            || selecionados.avaliacoes.includes(avaliacao.id),
        );
    }

    function escolherCurso(evento: Event): void {
        cursoFiltro = Number((evento.currentTarget as HTMLSelectElement).value);
        projetoFiltro = 0;
    }

    function escolherProjeto(evento: Event): void {
        projetoFiltro = Number((evento.currentTarget as HTMLSelectElement).value);
    }

    function totalRelacoes(item: Capitulo | Selecao): number {
        return item.conteudos.length + item.unidades.length + item.ementas.length + item.avaliacoes.length;
    }

    function solicitarRelacoes(): void {
        if (!alvoRelacao || salvandoRel) return;
        confirmarRelacoes = true;
    }

    async function salvarRelacoes(): Promise<void> {
        if (!alvoRelacao || salvandoRel) return;
        const alvo = alvoRelacao;
        confirmarRelacoes = false;
        salvandoRel = true;
        erro = '';
        try {
            const r = await operationApi<{
                ok: boolean;
                capitulos?: Capitulo[];
                selecoes?: Selecao[];
                error?: string;
            }>(
                config.apiUrl,
                config.sesskey,
                alvo.tipo === 'capitulo' ? 'livro_relacoes_salvar' : 'livro_selecao_relacoes_salvar',
                alvo.tipo === 'capitulo'
                    ? { capituloid: alvo.id, relacoes: selecionados }
                    : { selecaoid: alvo.id, relacoes: selecionados },
            );
            if (!r.ok) {
                erro = r.error || 'Não foi possível salvar as relações.';
                return;
            }
            if (detalhe && alvo.tipo === 'capitulo' && r.capitulos) {
                detalhe = { ...detalhe, capitulos: r.capitulos };
            }
            if (detalhe && alvo.tipo === 'selecao' && r.selecoes) {
                detalhe = { ...detalhe, selecoes: r.selecoes };
            }
            alvoRelacao = null;
            aoSalvo(alvo.tipo === 'capitulo'
                ? 'Relações do capítulo atualizadas.'
                : 'Relações da seleção atualizadas.');
        } finally {
            salvandoRel = false;
        }
    }

    // --- Seleções de texto -------------------------------------------------

    function deslocamentoDoPonto(raiz: HTMLElement, no: Node, offset: number): number {
        const intervalo = document.createRange();
        intervalo.selectNodeContents(raiz);
        intervalo.setEnd(no, offset);
        return intervalo.toString().length;
    }

    function capturarSelecao(): void {
        if (!visualizacao || !detalhe) return;
        const selecao = window.getSelection();
        if (!selecao || selecao.rangeCount === 0 || selecao.isCollapsed) {
            selecaoPendente = null;
            return;
        }
        const intervalo = selecao.getRangeAt(0);
        if (!visualizacao.contains(intervalo.commonAncestorContainer)) {
            selecaoPendente = null;
            return;
        }
        const bruto = intervalo.toString();
        const texto = bruto.trim();
        if (!texto) {
            selecaoPendente = null;
            return;
        }
        if (texto.length > MAX_TEXTO) {
            erro = `O trecho selecionado passa do limite de ${MAX_TEXTO} caracteres.`;
            selecaoPendente = null;
            return;
        }
        const esquerda = bruto.length - bruto.trimStart().length;
        const direita = bruto.length - bruto.trimEnd().length;
        const inicio = deslocamentoDoPonto(visualizacao, intervalo.startContainer, intervalo.startOffset) + esquerda;
        const fim = deslocamentoDoPonto(visualizacao, intervalo.endContainer, intervalo.endOffset) - direita;
        if (fim <= inicio) {
            selecaoPendente = null;
            return;
        }
        erro = '';
        selecaoPendente = { texto, inicio, fim };
    }

    function abrirDialogoSelecao(): void {
        if (!selecaoPendente || !detalhe) return;
        tituloSelecao = '';
        erroSelecao = '';
        confirmarSelecao = true;
    }

    async function criarSelecao(): Promise<void> {
        if (!selecaoPendente || !detalhe || criandoSelecao) return;
        const titulo = tituloSelecao.trim();
        if (!titulo) {
            erroSelecao = 'Informe o título da seleção.';
            return;
        }
        criandoSelecao = true;
        erroSelecao = '';
        try {
            const r = await operationApi<{ ok: boolean; selecoes?: Selecao[]; error?: string }>(
                config.apiUrl,
                config.sesskey,
                'livro_selecao_salvar',
                {
                    livroid: detalhe.id,
                    titulo,
                    texto: selecaoPendente.texto,
                    inicio: selecaoPendente.inicio,
                    fim: selecaoPendente.fim,
                },
            );
            if (!r.ok) {
                erroSelecao = r.error || 'Não foi possível criar a seleção.';
                return;
            }
            detalhe = { ...detalhe, selecoes: r.selecoes ?? detalhe.selecoes };
            confirmarSelecao = false;
            selecaoPendente = null;
            window.getSelection()?.removeAllRanges();
            aoSalvo('Seleção de texto criada.');
        } finally {
            criandoSelecao = false;
        }
    }

    async function excluirSelecao(): Promise<void> {
        if (excluirSelecaoId === null || !detalhe || excluindoSelecao) return;
        const id = excluirSelecaoId;
        excluirSelecaoId = null;
        excluindoSelecao = true;
        erro = '';
        try {
            const r = await operationApi<{ ok: boolean; selecoes?: Selecao[]; error?: string }>(
                config.apiUrl, config.sesskey, 'livro_selecao_excluir', { id },
            );
            if (!r.ok) {
                erro = r.error || 'Não foi possível excluir a seleção.';
                return;
            }
            detalhe = { ...detalhe, selecoes: r.selecoes ?? detalhe.selecoes.filter((s) => s.id !== id) };
            if (alvoRelacao?.tipo === 'selecao' && alvoRelacao.id === id) {
                alvoRelacao = null;
            }
            if (destaqueAtivo === id) {
                destaqueAtivo = null;
            }
            aoSalvo('Seleção de texto excluída.');
        } finally {
            excluindoSelecao = false;
        }
    }

    function focarSelecao(id: number): void {
        destaqueAtivo = id;
        const marca = visualizacao?.querySelector(`mark[data-selecaoid="${id}"]`);
        marca?.scrollIntoView({ block: 'center', behavior: 'smooth' });
    }

    function cliqueNoConteudo(evento: MouseEvent): void {
        const alvo = evento.target as HTMLElement | null;
        const marca = alvo?.closest?.('mark[data-selecaoid]') as HTMLElement | null;
        if (!marca) return;
        const id = Number(marca.dataset.selecaoid ?? 0);
        if (id > 0) destaqueAtivo = id;
    }

    function limparDestaques(): void {
        if (!visualizacao) return;
        visualizacao.querySelectorAll('mark[data-selecaoid]').forEach((marca) => {
            const pai = marca.parentNode;
            if (!pai) return;
            while (marca.firstChild) {
                pai.insertBefore(marca.firstChild, marca);
            }
            pai.removeChild(marca);
            pai.normalize();
        });
    }

    function aplicarDestaques(): void {
        if (!visualizacao || !detalhe) return;
        limparDestaques();
        const selecoes = [...detalhe.selecoes].sort((a, b) => b.inicio - a.inicio || b.id - a.id);
        for (const selecao of selecoes) {
            envolverIntervalo(selecao);
        }
    }

    function envolverIntervalo(selecao: Selecao): void {
        if (!visualizacao) return;
        const caminhante = document.createTreeWalker(visualizacao, NodeFilter.SHOW_TEXT);
        const partes: Array<{ no: Text; de: number; ate: number }> = [];
        let posicao = 0;
        let no = caminhante.nextNode();
        while (no) {
            const texto = no as Text;
            const tamanho = texto.data.length;
            const inicioNo = posicao;
            const fimNo = posicao + tamanho;
            if (inicioNo < selecao.fim && fimNo > selecao.inicio) {
                partes.push({
                    no: texto,
                    de: Math.max(0, selecao.inicio - inicioNo),
                    ate: Math.min(tamanho, selecao.fim - inicioNo),
                });
            }
            posicao = fimNo;
            no = caminhante.nextNode();
        }
        for (const parte of partes) {
            let alvo = parte.no;
            if (parte.de > 0) {
                alvo = alvo.splitText(parte.de);
            }
            const comprimento = parte.ate - parte.de;
            if (comprimento < alvo.data.length) {
                alvo.splitText(comprimento);
            }
            const marca = document.createElement('mark');
            marca.dataset.selecaoid = String(selecao.id);
            marca.className = 'gs-livro-destaque';
            if (destaqueAtivo === selecao.id) {
                marca.classList.add('gs-livro-destaque-ativa');
            }
            marca.title = selecao.titulo;
            alvo.parentNode?.insertBefore(marca, alvo);
            marca.appendChild(alvo);
        }
    }

    function resumo(texto: string): string {
        const limpo = texto.replace(/\s+/g, ' ').trim();
        return limpo.length > 150 ? `${limpo.slice(0, 150)}…` : limpo;
    }

    // --- Fim das seleções --------------------------------------------------

    async function confirmarExclusao(): Promise<void> {
        if (excluirId === null || excluindo) return;
        const id = excluirId;
        excluirId = null;
        excluindo = true;
        erro = '';
        try {
            const r = await operationApi<{ ok: boolean; error?: string }>(
                config.apiUrl, config.sesskey, 'livro_excluir', { id },
            );
            if (!r.ok) {
                erro = r.error || 'Não foi possível excluir.';
                return;
            }
            aoSalvo('Conteúdo excluído.');
            if (detalhe?.id === id) {
                detalhe = null;
                secao = 'lista';
            }
            await carregar();
        } finally {
            excluindo = false;
        }
    }

    function tamanhoLegivel(bytes: number): string {
        if (bytes < 1024) return `${bytes} B`;
        if (bytes < 1048576) return `${(bytes / 1024).toFixed(1)} KiB`;
        return `${(bytes / 1048576).toFixed(1)} MiB`;
    }

    function voltarLista(): void {
        secao = 'lista';
        detalhe = null;
        alvoRelacao = null;
        selecaoPendente = null;
        destaqueAtivo = null;
        erro = '';
    }
</script>

<div class="gs-livro">
    {#if erro}
    <Alerta tom="erro" papel="alert"><p>{erro}</p></Alerta>
    {/if}

    {#if secao === 'lista'}
    <div class="gs-campos gs-livro-acoes">
        <Botao variante="primario" onclick={() => { secao = 'importar'; erro = ''; }}>
            Importar ODT
        </Botao>
    </div>

    {#if carregando}
    <p class="sys-muted">Carregando conteúdos…</p>
    {:else if livros.length === 0}
    <p class="sys-muted">Nenhum conteúdo cadastrado. Importe um arquivo ODT para começar.</p>
    {:else}
    <div class="overflow-x-auto">
        <Table hoverable={true} striped={true} border={false} class="sys-tabela">
            <thead>
                <tr>
                    <th>Título</th>
                    <th>Nome</th>
                    <th>Arquivo</th>
                    <th>Capítulos</th>
                    <th>Atualizado</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                {#each livros as livro (livro.id)}
                <TableBodyRow>
                    <td><code>{livro.title}</code></td>
                    <td>{livro.nome}</td>
                    <td>
                        <span class="sys-muted">{livro.filename}</span>
                        <span class="sys-muted"> · {tamanhoLegivel(livro.filesize)}</span>
                    </td>
                    <td>{livro.capitulos}</td>
                    <td>{dataHora(livro.timemodified)}</td>
                    <td class="gs-acoes-linha">
                        <Botao variante="contorno" tamanho="sm" onclick={() => abrirDetalhe(livro.id)}>
                            Abrir
                        </Botao>
                        <Botao variante="perigo" tamanho="sm" onclick={() => (excluirId = livro.id)}>
                            Excluir
                        </Botao>
                    </td>
                </TableBodyRow>
                {/each}
            </tbody>
        </Table>
    </div>
    {/if}

    {:else if secao === 'importar'}
    <div class="gs-campos">
        <label class="sys-label" for="livro-nome">Nome do conteúdo</label>
        <input id="livro-nome" class="sys-campo" type="text" bind:value={nome} maxlength="255" placeholder="Ex.: Manual do curso 2026" />

        <label class="sys-label" for="livro-desc">Descrição (opcional)</label>
        <textarea id="livro-desc" class="sys-area-texto" rows="2" bind:value={descricao}></textarea>

        <label class="sys-label" for="livro-arq">Arquivo ODT</label>
        <input id="livro-arq" class="sys-campo" type="file" accept=".odt,application/vnd.oasis.opendocument.text"
            bind:this={entrada} onchange={escolher} />
        {#if arquivo}
        <p class="sys-muted">{arquivo.name} · {tamanhoLegivel(arquivo.size)}</p>
        {/if}

        <div class="gs-acoes-form">
            <Botao variante="contorno" onclick={voltarLista} disabled={importando}>Voltar</Botao>
            <Botao variante="primario" onclick={solicitarImportacao} disabled={importando || !arquivo || !nome.trim()}>
                {importando ? 'Importando…' : 'Importar e gravar'}
            </Botao>
        </div>
    </div>

    {:else if secao === 'ver' && detalhe}
    <div class="gs-livro-cabecalho">
        <div>
            <h3 class="sys-cartao-titulo">{detalhe.nome}</h3>
            <p class="sys-muted">
                <code>{detalhe.title}</code>
                · {detalhe.filename}
                · {tamanhoLegivel(detalhe.filesize)}
                · {detalhe.capitulos.length} capítulo(s)
                · {detalhe.selecoes.length} seleção(ões)
            </p>
        </div>
        <div class="gs-acoes-form">
            <Botao variante="contorno" onclick={voltarLista}>Voltar à lista</Botao>
            {#if detalhe.fileurl}
            <a class="sys-botao sys-botao-contorno sys-botao-sm" href={detalhe.fileurl} target="_blank" rel="noopener">
                Baixar ODT
            </a>
            {/if}
        </div>
    </div>

    {#if carregandoDetalhe}
    <p class="sys-muted">Carregando visualização…</p>
    {:else}
    <div class="gs-livro-grade">
        <aside class="gs-livro-capitulos">
            <h4>Capítulos</h4>
            {#if detalhe.capitulos.length === 0}
            <p class="sys-muted">Nenhum capítulo identificado.</p>
            {:else}
            <ol class="gs-livro-lista-caps">
                {#each detalhe.capitulos as cap (cap.id)}
                <li class:ativo={alvoRelacao?.tipo === 'capitulo' && alvoRelacao.id === cap.id}>
                    <button type="button" class="gs-livro-cap-btn" onclick={() => iniciarRelacao(cap)}>
                        <span class="gs-livro-cap-titulo">{cap.titulo}</span>
                        {#if totalRelacoes(cap)}
                        <span class="gs-livro-cap-selos">
                            {#if cap.conteudos.length}<Selo tom="info" tamanho="sm">{cap.conteudos.length} conteúdo(s)</Selo>{/if}
                            {#if cap.unidades.length}<Selo tom="sucesso" tamanho="sm">{cap.unidades.length} unidade(s)</Selo>{/if}
                            {#if cap.ementas.length}<Selo tom="aviso" tamanho="sm">{cap.ementas.length} ementa(s)</Selo>{/if}
                            {#if cap.avaliacoes.length}<Selo tom="neutro" tamanho="sm">{cap.avaliacoes.length} avaliação(ões)</Selo>{/if}
                        </span>
                        {/if}
                    </button>
                </li>
                {/each}
            </ol>
            {/if}

            <section class="gs-livro-selecoes" aria-labelledby="gs-livro-selecoes-titulo">
                <h4 id="gs-livro-selecoes-titulo">Seleções de texto</h4>
                <p class="sys-muted">Selecione um trecho no conteúdo e clique em “Criar seleção”.</p>
                {#if detalhe.selecoes.length === 0}
                <p class="sys-muted">Nenhuma seleção de texto criada.</p>
                {:else}
                <ul class="gs-livro-lista-selecoes">
                    {#each detalhe.selecoes as selecao (selecao.id)}
                    <li class:ativo={alvoRelacao?.tipo === 'selecao' && alvoRelacao.id === selecao.id}>
                        <button type="button" class="gs-livro-selecao-btn" onclick={() => focarSelecao(selecao.id)}>
                            <span class="gs-livro-selecao-titulo">{selecao.titulo}</span>
                            <span class="gs-livro-selecao-trecho">“{resumo(selecao.texto)}”</span>
                            {#if totalRelacoes(selecao)}
                            <span class="gs-livro-cap-selos">
                                {#if selecao.conteudos.length}<Selo tom="info" tamanho="sm">{selecao.conteudos.length} conteúdo(s)</Selo>{/if}
                                {#if selecao.unidades.length}<Selo tom="sucesso" tamanho="sm">{selecao.unidades.length} unidade(s)</Selo>{/if}
                                {#if selecao.ementas.length}<Selo tom="aviso" tamanho="sm">{selecao.ementas.length} ementa(s)</Selo>{/if}
                                {#if selecao.avaliacoes.length}<Selo tom="neutro" tamanho="sm">{selecao.avaliacoes.length} avaliação(ões)</Selo>{/if}
                            </span>
                            {/if}
                        </button>
                        <div class="gs-livro-selecao-acoes">
                            <Botao variante="contorno" tamanho="sm" onclick={() => iniciarRelacaoSelecao(selecao)}>
                                Relacionar
                            </Botao>
                            <Botao variante="perigo" tamanho="sm" onclick={() => (excluirSelecaoId = selecao.id)}>
                                Excluir
                            </Botao>
                        </div>
                    </li>
                    {/each}
                </ul>
                {/if}
            </section>

            {#if alvoRelacao}
            <div class="gs-livro-relacao">
                <h5>Relacionar {alvoRelacao.tipo === 'capitulo' ? 'capítulo' : 'seleção'}: {alvoRelacao.titulo}</h5>

                <section class="gs-livro-cascata" aria-label="Filtros curriculares">
                    <div class="gs-livro-cascata-nivel">
                        <label class="sys-label" for="gs-livro-curso">Curso</label>
                        <select id="gs-livro-curso" class="sys-selecao" value={cursoFiltro} onchange={escolherCurso}>
                            <option value={0}>Selecione um curso</option>
                            {#each opcoes.cursos as curso (curso.id)}
                            <option value={curso.id}>{curso.title}{curso.sigla ? ` (${curso.sigla})` : ''}</option>
                            {/each}
                        </select>
                    </div>

                    {#if cursoFiltro > 0}
                    <div class="gs-livro-cascata-nivel">
                        <label class="sys-label" for="gs-livro-projeto">Projeto pedagógico</label>
                        <select id="gs-livro-projeto" class="sys-selecao" value={projetoFiltro} onchange={escolherProjeto}>
                            <option value={0}>Selecione um projeto pedagógico</option>
                            {#each projetosVisiveis() as projeto (projeto.id)}
                            <option value={projeto.id}>{projeto.title}{projeto.sigla ? ` (${projeto.sigla})` : ''}</option>
                            {/each}
                        </select>
                        {#if projetosVisiveis().length === 0}
                        <p class="sys-muted">Nenhum projeto pedagógico vinculado a este curso.</p>
                        {/if}
                    </div>
                    {/if}
                </section>

                {#if projetoFiltro > 0 || selecionados.unidades.length > 0}
                <section class="gs-livro-grupo-relacao">
                    <h6>Unidades didáticas</h6>
                    {#if unidadesVisiveis().length === 0}
                    <p class="sys-muted">Nenhuma unidade didática neste projeto pedagógico.</p>
                    {:else}
                    <ul class="gs-livro-conteudos">
                        {#each unidadesVisiveis() as item (item.id)}
                        <li>
                            <label class="gs-livro-opcao">
                                <input class="sys-caixa-selecao" type="checkbox"
                                    checked={selecionados.unidades.includes(item.id)}
                                    onchange={() => alternar('unidades', item.id)} />
                                <span>{item.title}{#if item.sigla} <span class="sys-muted">({item.sigla})</span>{/if}</span>
                            </label>
                        </li>
                        {/each}
                    </ul>
                    {/if}
                </section>

                {#if selecionados.unidades.length > 0}
                <section class="gs-livro-grupo-relacao">
                    <h6>Ementas das unidades selecionadas</h6>
                    {#if ementasVisiveis().length === 0}
                    <p class="sys-muted">Nenhuma ementa nas unidades selecionadas.</p>
                    {:else}
                    <ul class="gs-livro-conteudos">
                        {#each ementasVisiveis() as item (item.id)}
                        <li>
                            <label class="gs-livro-opcao">
                                <input class="sys-caixa-selecao" type="checkbox"
                                    checked={selecionados.ementas.includes(item.id)}
                                    onchange={() => alternar('ementas', item.id)} />
                                <span>{item.title}</span>
                            </label>
                        </li>
                        {/each}
                    </ul>
                    {/if}
                </section>

                <section class="gs-livro-grupo-relacao">
                    <h6>Conteúdos curriculares das ementas selecionadas</h6>
                    {#if selecionados.ementas.length === 0}
                    <p class="sys-muted">Selecione uma ementa para ver os conteúdos curriculares.</p>
                    {:else if conteudosVisiveis().length === 0}
                    <p class="sys-muted">Nenhum conteúdo curricular nas ementas selecionadas.</p>
                    {:else}
                    <ul class="gs-livro-conteudos">
                        {#each conteudosVisiveis() as item (item.id)}
                        <li>
                            <label class="gs-livro-opcao">
                                <input class="sys-caixa-selecao" type="checkbox"
                                    checked={selecionados.conteudos.includes(item.id)}
                                    onchange={() => alternar('conteudos', item.id)} />
                                <span>{item.title}</span>
                            </label>
                        </li>
                        {/each}
                    </ul>
                    {/if}
                </section>

                <section class="gs-livro-grupo-relacao">
                    <h6>Avaliações das unidades selecionadas</h6>
                    {#if avaliacoesVisiveis().length === 0}
                    <p class="sys-muted">Nenhuma avaliação nas unidades selecionadas.</p>
                    {:else}
                    <ul class="gs-livro-conteudos">
                        {#each avaliacoesVisiveis() as item (item.id)}
                        <li>
                            <label class="gs-livro-opcao">
                                <input class="sys-caixa-selecao" type="checkbox"
                                    checked={selecionados.avaliacoes.includes(item.id)}
                                    onchange={() => alternar('avaliacoes', item.id)} />
                                <span>{item.title}{#if item.sigla} <span class="sys-muted">({item.sigla})</span>{/if}</span>
                            </label>
                        </li>
                        {/each}
                    </ul>
                    {/if}
                </section>
                {:else}
                <p class="sys-muted">Selecione uma unidade didática para ver ementas, conteúdos e avaliações.</p>
                {/if}
                {/if}

                <div class="gs-acoes-form">
                    <Botao variante="contorno" tamanho="sm" onclick={() => (alvoRelacao = null)}>Cancelar</Botao>
                    <Botao variante="primario" tamanho="sm" onclick={solicitarRelacoes} disabled={salvandoRel}>
                        {salvandoRel ? 'Salvando…' : 'Salvar relações'}
                    </Botao>
                </div>
            </div>
            {/if}
        </aside>

        <section class="gs-livro-visualizacao sys-cartao">
            <div class="gs-livro-barra-selecao">
                <p class="sys-muted">Selecione um trecho no texto para criar uma seleção com título.</p>
                {#if selecaoPendente}
                <div class="gs-livro-selecao-pendente">
                    <span class="gs-livro-selecao-trecho">“{resumo(selecaoPendente.texto)}”</span>
                    <Botao variante="primario" tamanho="sm" onclick={abrirDialogoSelecao}>
                        Criar seleção
                    </Botao>
                </div>
                {/if}
            </div>
            <div class="sys-cartao-corpo gs-livro-html" bind:this={visualizacao} role="textbox"
                tabindex="0" aria-label="Conteúdo do livro" aria-readonly="true" aria-multiline="true"
                onmouseup={capturarSelecao} onkeyup={capturarSelecao} onclick={cliqueNoConteudo}>
                {@html detalhe.htmlcontent || '<p class="sys-muted">Sem conteúdo visualizável.</p>'}
            </div>
        </section>
    </div>
    {/if}
    {/if}
</div>

{#snippet detalheSelecao()}
<div class="gs-livro-campo-selecao">
    <label class="sys-label" for="gs-selecao-titulo">Título da seleção</label>
    <input id="gs-selecao-titulo" class="sys-campo" type="text" maxlength="255"
        bind:this={campoTitulo} bind:value={tituloSelecao} oninput={() => (erroSelecao = '')} />
    {#if erroSelecao}
    <p class="gs-livro-erro-selecao" role="alert">{erroSelecao}</p>
    {/if}
</div>
{/snippet}

<DialogoConfirmacao
    aberto={confirmarImportacao}
    titulo="Importar conteúdo"
    mensagem={`Importar “${arquivo?.name ?? ''}” como “${nome.trim()}”?`}
    textoConfirmar="Importar"
    aoConfirmar={importar}
    aoCancelar={() => (confirmarImportacao = false)}
/>

<DialogoConfirmacao
    aberto={confirmarSelecao}
    titulo="Criar seleção"
    mensagem="A seleção guarda o trecho marcado e pode ser relacionada aos itens curriculares."
    textoConfirmar={criandoSelecao ? 'Criando…' : 'Criar seleção'}
    detalhe={detalheSelecao}
    aoConfirmar={criarSelecao}
    aoCancelar={() => (confirmarSelecao = false)}
/>

<DialogoConfirmacao
    aberto={confirmarRelacoes}
    titulo="Salvar relações"
    mensagem={`Substituir as relações de “${alvoRelacao?.titulo ?? ''}” com unidades didáticas, ementas, conteúdos curriculares e avaliações?`}
    textoConfirmar="Salvar"
    aoConfirmar={salvarRelacoes}
    aoCancelar={() => (confirmarRelacoes = false)}
/>

<DialogoConfirmacao
    aberto={excluirSelecaoId !== null}
    titulo="Excluir seleção"
    mensagem="A seleção de texto e as suas relações com itens curriculares serão removidas. Esta ação não pode ser desfeita."
    textoConfirmar="Excluir"
    aoConfirmar={excluirSelecao}
    aoCancelar={() => (excluirSelecaoId = null)}
/>

<DialogoConfirmacao
    aberto={excluirId !== null}
    titulo="Excluir conteúdo"
    mensagem="O conteúdo, os capítulos, as seleções e as relações com itens curriculares serão removidos. Esta ação não pode ser desfeita."
    textoConfirmar="Excluir"
    aoConfirmar={confirmarExclusao}
    aoCancelar={() => (excluirId = null)}
/>

<style>
    .gs-livro-acoes {
        margin-bottom: 1rem;
    }
    .gs-livro-cabecalho {
        display: flex;
        flex-wrap: wrap;
        gap: 0.75rem;
        justify-content: space-between;
        align-items: flex-start;
        margin-bottom: 1rem;
    }
    .gs-livro-grade {
        display: grid;
        grid-template-columns: minmax(18rem, 24rem) 1fr;
        gap: 1rem;
        align-items: start;
    }
    @media (max-width: 900px) {
        .gs-livro-grade {
            grid-template-columns: 1fr;
        }
    }
    .gs-livro-capitulos {
        background: var(--sys-fundo-subtil);
        border: 1px solid var(--sys-borda);
        border-radius: 0.5rem;
        padding: 0.75rem 1rem;
        max-height: min(70vh, 40rem);
        overflow: auto;
    }
    .gs-livro-lista-caps,
    .gs-livro-lista-selecoes {
        list-style: none;
        margin: 0.5rem 0 0;
        padding: 0;
    }
    .gs-livro-lista-caps {
        list-style: decimal;
        margin-left: 1.25rem;
    }
    .gs-livro-lista-caps li,
    .gs-livro-lista-selecoes li {
        margin: 0.35rem 0;
    }
    .gs-livro-cap-btn,
    .gs-livro-selecao-btn {
        display: flex;
        flex-direction: column;
        align-items: flex-start;
        gap: 0.25rem;
        width: 100%;
        text-align: left;
        background: transparent;
        border: 0;
        padding: 0.25rem 0.35rem;
        border-radius: 0.35rem;
        cursor: pointer;
        color: inherit;
    }
    .gs-livro-cap-btn:hover,
    .gs-livro-selecao-btn:hover,
    .gs-livro-lista-caps li.ativo .gs-livro-cap-btn,
    .gs-livro-lista-selecoes li.ativo .gs-livro-selecao-btn {
        background: var(--sys-superficie);
        box-shadow: 0 0 0 1px var(--sys-borda);
    }
    .gs-livro-cap-titulo,
    .gs-livro-selecao-titulo {
        font-weight: 600;
        font-size: 0.9rem;
    }
    .gs-livro-selecao-trecho {
        color: var(--sys-muted);
        font-size: 0.8rem;
        line-height: 1.35;
        overflow-wrap: anywhere;
    }
    .gs-livro-selecao-acoes {
        display: flex;
        gap: 0.35rem;
        flex-wrap: wrap;
        padding: 0 0.35rem 0.2rem;
    }
    .gs-livro-selecoes {
        margin-top: 1rem;
        padding-top: 0.75rem;
        border-top: 1px solid var(--sys-borda);
    }
    .gs-livro-cap-selos {
        display: flex;
        flex-wrap: wrap;
        gap: 0.25rem;
    }
    .gs-livro-relacao {
        margin-top: 1rem;
        padding-top: 0.75rem;
        border-top: 1px solid var(--sys-borda);
    }
    .gs-livro-cascata {
        display: grid;
        gap: 0.5rem;
        margin-top: 0.5rem;
    }
    .gs-livro-cascata-nivel {
        display: grid;
        gap: 0.25rem;
    }
    .gs-livro-grupo-relacao {
        margin-top: 0.55rem;
        padding-top: 0.45rem;
        border-top: 1px solid var(--sys-borda);
    }
    .gs-livro-grupo-relacao h6 {
        margin: 0;
        font-size: 0.85rem;
        font-weight: 700;
    }
    .gs-livro-conteudos {
        list-style: none;
        margin: 0.35rem 0;
        padding: 0;
        max-height: 9rem;
        overflow: auto;
        width: 100%;
    }
    .gs-livro-conteudos li {
        margin: 0.25rem 0;
        width: 100%;
    }
    /* O label é a linha inteira da lista, não o checkbox: a classe do controle
       (sys-caixa-selecao) fixa 1rem de largura e prendia o título do item. */
    .gs-livro-opcao {
        display: flex;
        align-items: flex-start;
        gap: 0.5rem;
        width: 100%;
        padding: 0.2rem 0.35rem;
        border-radius: 0.35rem;
        cursor: pointer;
    }
    .gs-livro-opcao:hover {
        background: var(--sys-superficie);
    }
    .gs-livro-opcao > span {
        flex: 1 1 auto;
        min-width: 0;
        overflow-wrap: anywhere;
    }
    .gs-livro-visualizacao {
        max-height: min(70vh, 40rem);
        overflow: auto;
    }
    .gs-livro-barra-selecao {
        display: flex;
        flex-wrap: wrap;
        gap: 0.5rem;
        justify-content: space-between;
        align-items: center;
        padding: 0.6rem 0.85rem;
        border-bottom: 1px solid var(--sys-borda);
        background: var(--sys-fundo-subtil);
    }
    .gs-livro-barra-selecao p {
        margin: 0;
    }
    .gs-livro-selecao-pendente {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.5rem;
        padding: 0.35rem 0.5rem;
        border: 1px solid var(--sys-borda);
        border-radius: var(--sys-raio);
        background: var(--sys-superficie);
    }
    .gs-livro-campo-selecao {
        display: grid;
        gap: 0.35rem;
    }
    .gs-livro-erro-selecao {
        color: var(--color-danger, var(--sys-erro));
        margin: 0;
        font-size: 0.9rem;
    }
    .gs-livro-html :global(img) {
        max-width: 100%;
        height: auto;
    }
    .gs-livro-html :global(h1),
    .gs-livro-html :global(h2),
    .gs-livro-html :global(h3) {
        color: var(--sys-brand);
        margin-top: 1.25rem;
    }
    .gs-livro-html :global(p) {
        margin: 0 0 0.6rem;
    }
    .gs-livro-html :global(ul),
    .gs-livro-html :global(ol) {
        margin: 0.4rem 0 0.75rem;
        padding-left: 1.8rem;
    }
    .gs-livro-html :global(li > p) {
        margin: 0;
    }
    .gs-livro-html :global(.gs-odt-tab) {
        white-space: pre;
    }
    .gs-livro-html :global(.gs-odt-imagem) {
        display: block;
        margin: 0.5rem 0;
    }
    .gs-livro-html :global(mark.gs-livro-destaque) {
        background: color-mix(in srgb, var(--color-warning) 28%, transparent);
        color: inherit;
        border-bottom: 2px solid var(--color-warning);
        border-radius: 0.15rem;
        cursor: pointer;
    }
    .gs-livro-html :global(mark.gs-livro-destaque-ativa) {
        background: color-mix(in srgb, var(--color-warning) 48%, transparent);
        outline: 2px solid var(--sys-brand);
        outline-offset: 1px;
    }
    .gs-acoes-linha {
        display: flex;
        gap: 0.35rem;
        flex-wrap: wrap;
    }
    .gs-acoes-form {
        display: flex;
        gap: 0.5rem;
        flex-wrap: wrap;
        margin-top: 0.75rem;
    }
</style>
