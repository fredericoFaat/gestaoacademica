<script lang="ts">
    import CampoArquivado from '../lib/CampoArquivado.svelte';
    import { estaArquivado } from '../lib/arquivado';
    import { onMount, tick } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import CampoTitulo from '../lib/CampoTitulo.svelte';
    import CadastroModerno from '../gestao/CadastroModerno.svelte';
    import MultiSelect from '../lib/MultiSelect.svelte';
    import { BookOpenOutline, FileDocOutline, ListOutline } from 'flowbite-svelte-icons';
    import type { Opcao } from '../lib/types';
    /** Contexto ocupacional como vem de `estrutura_listar` (com ocupações e competências). */
    type ContextoOcupacional = {
        id: number;
        title: string;
        arquivado?: boolean | string | number;
        ocupacaoids?: number[];
        ocupacoes?: string[];
        competencias?: string[];
    };
    import Alerta from '../lib/ui/Alerta.svelte';
    import AvisoEdicao from '../lib/AvisoEdicao.svelte';
    import type {
        Ementa,
        EntidadeUnidade,
        ProjetoAtividade,
        RegistroUnidade,
        UnidadeCurricular,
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
        aoTipo,
    }: {
        config: ConfigApp;
        entidade: EntidadeUnidade;
        /** Registro em edição; nulo cria um novo. */
        registro?: RegistroUnidade | null;
        /** Muda a cada gravação para a lista embutida recarregar. */
        versao?: number;
        aoSalvo: (mensagem: string) => void;
        aoCancelar?: () => void;
        aoEditar: (registro: RegistroUnidade) => void;
        aoDetalhar: (registro: RegistroUnidade, gatilho: HTMLElement) => void;
        aoErro: (mensagem: string) => void;
        /** Categoria escolhida: o App usa para o título da lista de cadastrados. */
        aoTipo?: (tipo: string) => void;
    } = $props();

    // Tipos fixos da unidade didática (espelhados em unidades::TIPOS_UNIDADE): a
    // etapa oferece estas quatro categorias, sem dropdown de tipos cadastrados.
    const TIPOS_UNIDADE = [
        'Disciplina',
        'Estágio supervisionado',
        'Atividade complementar',
        'Projeto didático',
    ];
    // Título da lista de cadastrados embutida no fim de cada etapa Novo (§13).
    // Categorias fixas do conteúdo curricular (espelho de unidades::TIPOS_CONTEUDO).
    const TIPOS_CONTEUDO = ['Conceitual', 'Procedimental', 'Atitudinal'];
    // Categoria fixa que abre a ficha do projeto didático
    // (espelho de `unidades::TIPO_PROJETO_DIDATICO`).
    const TIPO_PROJETO = 'Projeto didático';
    // Categoria fixa que abre a ficha da atividade complementar
    // (espelho de `unidades::TIPO_ATIVIDADE_COMPLEMENTAR`): a mesma ficha do
    // projeto, sem Relevância nem Problema e com a modalidade da atividade.
    const TIPO_ATIVIDADE = 'Atividade complementar';
    // Categoria fixa que abre a ficha do estágio supervisionado
    // (espelho de `unidades::TIPO_ESTAGIO_SUPERVISIONADO`): a mesma ficha do
    // projeto, sem Relevância nem Problema, com o Nome da organização concedente
    // e sem Recursos nas atividades.
    const TIPO_ESTAGIO = 'Estágio supervisionado';
    // Modalidades da atividade complementar (espelho de `unidades::MODALIDADES_ATIVIDADE`).
    const MODALIDADES_ATIVIDADE: { chave: string; rotulo: string }[] = [
        { chave: 'curso', rotulo: 'Curso' },
        { chave: 'palestra', rotulo: 'Palestra' },
        { chave: 'oficina', rotulo: 'Oficina' },
        { chave: 'evento', rotulo: 'Evento' },
        { chave: 'visita_tecnica', rotulo: 'Visita técnica' },
        { chave: 'outros', rotulo: 'Outros' },
    ];
    // Etapas da ficha do projeto (a barra numerada do conteúdo).
    const ETAPAS_PROJETO = [
        'Caracterização',
        'Atividades',
    ];
    // Título de cada etapa, no topo do card (o nome da ficha entra no fim).
    const TITULOS_FICHA = ['Caracterização', 'Atividades'];
    // Campos de texto da caracterização (espelho de `unidades::PROJETO_CAMPOS`):
    // o rótulo, a altura da área de texto e a dica de preenchimento.
    const CAMPOS_PROJETO: { chave: string; rotulo: string; linhas: number; dica: string }[] = [
        { chave: 'contextualizacao', rotulo: 'Contextualização', linhas: 4,
            dica: 'Onde e com quem o projeto acontece.' },
        { chave: 'relevancia', rotulo: 'Relevância do projeto', linhas: 4,
            dica: 'Por que o projeto é relevante para a aprendizagem dos estudantes.' },
        { chave: 'problema', rotulo: 'Problema identificado', linhas: 4,
            dica: 'A situação ou dificuldade que o projeto responde.' },
    ];
    type TomSelo = 'neutro' | 'info' | 'sucesso' | 'aviso';
    // Campos de texto da caracterização da atividade complementar (espelho de
    // `unidades::ATIVIDADE_CAMPOS`, sem a modalidade, que é o seletor acima dela).
    const CAMPOS_ATIVIDADE = CAMPOS_PROJETO.filter((campo) => campo.chave === 'contextualizacao')
        .map((campo) => ({ ...campo, dica: 'Onde, quando e com quem a atividade acontece.' }));
    // Campos de texto da caracterização do estágio (espelho de
    // `unidades::ESTAGIO_CAMPOS`, sem a organização, que é a linha acima dela).
    const CAMPOS_ESTAGIO = CAMPOS_PROJETO.filter((campo) => campo.chave === 'contextualizacao')
        .map((campo) => ({ ...campo, dica: 'Onde, quando e com quem o estágio acontece.' }));
    /** Ficha vazia: todas as chaves do serviço, para o bind não criar campo solto. */
    function camposProjetoVazios(): Record<string, string> {
        return {
            ...Object.fromEntries(CAMPOS_PROJETO.map((campo) => [campo.chave, ''])),
            recursos: '',
            modalidade: '',
            organizacao: '',
        };
    }
    const ROTULO: Record<EntidadeUnidade, string> = {
        unidade: 'Unidade didática',
        ementa: 'Ementa',
        elemento: 'Conteúdo curricular',
    };

    let nome = $state('');
    let codigo = $state('');
    // Sigla opcional da unidade didática (até 8 caracteres), como nos demais cadastros.
    let sigla = $state('');
    // Cor da unidade didática na matriz da programação (espelho de
    // unidades::CORES e das variáveis --gs-cor-* de styles/theme.css).
    // A tela manda a chave; vazio = sem cor.
    const CORES_UNIDADE = [
        { chave: 'azul', rotulo: 'Azul' },
        { chave: 'verde', rotulo: 'Verde' },
        { chave: 'ambar', rotulo: 'Âmbar' },
        { chave: 'vermelho', rotulo: 'Vermelho' },
        { chave: 'roxo', rotulo: 'Roxo' },
        { chave: 'turquesa', rotulo: 'Turquesa' },
        { chave: 'rosa', rotulo: 'Rosa' },
        { chave: 'cinza', rotulo: 'Cinza' },
    ];
    let cor = $state('');
    let descricao = $state('');
    // Booleano do cadastro, padrão Não (false).
    let arquivado = $state(false);
    let tiponome = $state('');
    let unidadecurricularids = $state<number[]>([]);
    let ementaids = $state<number[]>([]);
    // Contextos ocupacionais do conteúdo curricular (as competências vêm deles).
    let contextoids = $state<number[]>([]);
    // Filtro do multiselect de contextos pela ocupação (0 = todas).
    let ocupacaoFiltro = $state(0);
    let tipoconteudonome = $state('');
    // Te/Pr: a natureza do conteúdo curricular (ao menos uma marcada).
    let teoria = $state(false);
    let pratica = $state(false);
    // Ficha do projeto didático: a etapa aberta da barra, os textos
    // (`projetocampos`: a caracterização e o campo único `recursos`, que vale
    // para todas as atividades) e as atividades (`projetoatividades`, só o
    // título — o projeto não tem etapas nem local).
    let etapaProjeto = $state(0);
    let projetoCampos = $state<Record<string, string>>(camposProjetoVazios());
    let projetoAtividades = $state<ProjetoAtividade[]>([]);

    let unidades = $state<UnidadeCurricular[]>([]);
    let ementas = $state<Ementa[]>([]);
    let contextos = $state<ContextoOcupacional[]>([]);
    let carregando = $state(true);
    let erro = $state('');
    let salvando = $state(false);
    let confirmar = $state(false);

    let editando = $derived(registro?.entidade === entidade);
    // Padrão do formato de curso Moderno (CadastroModerno): prefixo do Título, "Usado
    // por" (ementas da unidade; conteúdos da ementa) e os números da barra.
    const PREFIXO_ETAPA: Record<string, string> = {
        unidade: 'Unidade_didática_',
        ementa: 'Ementa_',
        elemento: 'Conteúdo_curricular_',
    };
    let idEditado = $derived(editando && registro ? Number((registro as { id: number }).id) : 0);
    let ehUnidade = $derived(entidade === 'unidade');
    let ehEmenta = $derived(entidade === 'ementa');
    let ehElemento = $derived(entidade === 'elemento');
    // A ficha (caracterização, atividades e recursos) só existe na unidade
    // didática das categorias "Projeto didático" e "Atividade complementar": o
    // cabeçalho, a barra de etapas e os campos mudam com ela.
    let ehProjeto = $derived(ehUnidade && tiponome === TIPO_PROJETO);
    let ehAtividade = $derived(ehUnidade && tiponome === TIPO_ATIVIDADE);
    let ehEstagio = $derived(ehUnidade && tiponome === TIPO_ESTAGIO);
    let ehFicha = $derived(ehProjeto || ehAtividade || ehEstagio);
    // Nome da ficha no cabeçalho, nos títulos das etapas e nos textos vazios.
    let nomeFicha = $derived(ehAtividade ? 'atividade complementar'
        : ehEstagio ? 'estágio supervisionado' : 'projeto didático');
    let camposCaracterizacao = $derived(ehAtividade ? CAMPOS_ATIVIDADE
        : ehEstagio ? CAMPOS_ESTAGIO : CAMPOS_PROJETO);
    let tituloCabecalho = $derived(editando
        ? `Editar ${ehFicha ? nomeFicha : ROTULO[entidade].toLowerCase()}: ${codigo}`
        : ehProjeto ? 'Novo projeto didático'
            : ehAtividade ? 'Nova atividade complementar'
                : ehEstagio ? 'Novo estágio supervisionado'
                : ehElemento ? 'Novo conteúdo curricular' : `Nova ${ROTULO[entidade].toLowerCase()}`);
    let raizCabecalho = $derived(ehProjeto ? 'Projeto didático'
        : ehAtividade ? 'Atividade complementar'
            : ehEstagio ? 'Estágio supervisionado' : ROTULO[entidade]);
    // Selos do cabeçalho: no projeto, a referência mostra a unidade didática e a
    // ação (Nova unidade didática) no lugar da categoria.
    // O App mostra "Projetos didáticos cadastrados" no fim do formulário quando a
    // categoria é Projeto didático: o título acompanha o tipo escolhido na hora.
    $effect(() => {
        aoTipo?.(tiponome);
    });
    let selosCabecalho = $derived.by((): { texto: string; tom: TomSelo }[] => {
        const lista: { texto: string; tom: TomSelo }[] = [{
            texto: editando ? 'Em edição' : (ehFicha ? 'Nova unidade didática' : 'Novo cadastro'),
            tom: editando ? 'aviso' : 'info',
        }];
        if (ehFicha) {
            lista.push({ texto: 'Unidade didática', tom: 'info' });
            const modalidade = MODALIDADES_ATIVIDADE.find((opcao) => opcao.chave === projetoCampos.modalidade);
            if (ehAtividade && modalidade) {
                lista.push({ texto: modalidade.rotulo, tom: 'neutro' });
            }
        } else if (ehUnidade) {
            lista.push(tiponome
                ? { texto: tiponome, tom: 'info' }
                : { texto: 'Sem tipo', tom: 'aviso' });
        }
        if (ehUnidade && sigla.trim() !== '') {
            lista.push({ texto: `Sigla ${sigla.trim()}`, tom: 'neutro' });
        }
        if (ehElemento && tipoconteudonome !== '') {
            lista.push({ texto: tipoconteudonome, tom: 'info' });
        }
        if (ehElemento && (teoria || pratica)) {
            lista.push({ texto: teoria && pratica ? 'Te/Pr' : teoria ? 'Te' : 'Pr', tom: 'neutro' });
        }
        lista.push({ texto: arquivado ? 'Arquivado' : 'Ativo', tom: arquivado ? 'neutro' : 'sucesso' });
        return lista;
    });
    // A ementa e o conteúdo curricular não têm campo Nome: o código é o rótulo.
    let semNome = $derived(entidade === 'ementa' || entidade === 'elemento');
    // Nome exibido nas confirmações: o registro sem nome é identificado pelo código.
    let rotuloRegistro = $derived(nome.trim() || codigo);
    // Os multiselects mostram só o Título (§6): o nome é o próprio código e
    // repeti-lo no rótulo não acrescenta nada.
    let opcoesUnidades = $derived<Opcao[]>(
        unidades.map((unidade) => ({ id: unidade.id, nome: unidade.title })),
    );
    // As quatro fixas; um tipo antigo do registro em edição entra como opção
    // extra para a gravação não trocar a categoria em silêncio.
    let opcoesTipoUnidade = $derived<string[]>(
        tiponome && !TIPOS_UNIDADE.includes(tiponome) ? [...TIPOS_UNIDADE, tiponome] : TIPOS_UNIDADE,
    );
    let opcoesEmentas = $derived<Opcao[]>(
        ementas.map((ementa) => ({ id: ementa.id, nome: ementa.title })),
    );
    // Ocupações presentes nos contextos carregados, na ordem do nome.
    let ocupacoesContexto = $derived.by(() => {
        const mapa = new Map<number, string>();
        for (const contexto of contextos) {
            (contexto.ocupacaoids ?? []).forEach((id, indice) => {
                if (!mapa.has(id)) {
                    mapa.set(id, contexto.ocupacoes?.[indice] ?? `Ocupação ${id}`);
                }
            });
        }
        return [...mapa.entries()]
            .map(([id, nome]) => ({ id, nome }))
            .sort((a, b) => a.nome.localeCompare(b.nome, 'pt-BR'));
    });
    // Mantém o nome dos contextos já selecionados mesmo quando o filtro os esconde.
    let nomesContextos = $derived<Record<number, string>>(
        Object.fromEntries(contextos.map((contexto) => [contexto.id, contexto.title])),
    );
    // Arquivados só aparecem quando já estão no conteúdo (a gravação os mantém).
    let opcoesContextos = $derived<Opcao[]>(
        contextos
            .filter((contexto) => !estaArquivado(contexto.arquivado) || contextoids.includes(contexto.id))
            .filter((contexto) => ocupacaoFiltro === 0
                || (contexto.ocupacaoids ?? []).includes(ocupacaoFiltro))
            .map((contexto) => ({ id: contexto.id, nome: contexto.title })),
    );
    // Competências herdadas dos contextos escolhidos (só leitura).
    let competenciasHerdadas = $derived.by<string[]>(() => {
        const nomes = new Set<string>();
        for (const contexto of contextos) {
            if (contextoids.includes(contexto.id)) {
                for (const nome of contexto.competencias ?? []) nomes.add(nome);
            }
        }
        return [...nomes].sort((a, b) => a.localeCompare(b, 'pt-BR'));
    });
    // As três fixas; um tipo legado do registro em edição entra como opção extra,
    // para a gravação não trocar a categoria em silêncio.
    let opcoesTipoConteudo = $derived<string[]>(
        tipoconteudonome && !TIPOS_CONTEUDO.includes(tipoconteudonome)
            ? [...TIPOS_CONTEUDO, tipoconteudonome] : TIPOS_CONTEUDO,
    );
    // Sem a base da etapa não há como cadastrar o próximo nível do currículo.
    let semBase = $derived(
        (ehEmenta && unidades.length === 0)
        || (ehElemento && ementas.length === 0),
    );

    let usadoPor = $derived.by<string[]>(() => {
        if (idEditado <= 0) return [];
        if (ehUnidade) return ementas.filter((e) => e.unidadecurricularids.includes(idEditado)).map((e) => e.title || e.name);
        if (ehEmenta) return ementas.find((e) => e.id === idEditado)?.elementos ?? [];
        return [];
    });
    let camposTotal = $derived(ehUnidade ? 3 : ehEmenta ? 2 : 5);
    let camposPreenchidos = $derived(
        (ehUnidade
            ? [tiponome !== '', sigla.trim() !== '', descricao.trim() !== '']
            : ehEmenta
                ? [unidadecurricularids.length > 0, descricao.trim() !== '']
                : [ementaids.length > 0, contextoids.length > 0, tipoconteudonome !== '', teoria || pratica,
                    descricao.trim() !== '']).filter(Boolean).length,
    );
    const escolhidas = (opcoes: Opcao[], ids: number[]): Opcao[] => opcoes.filter((o) => ids.includes(o.id));

    /** Carrega o currículo e, no elemento, também os contextos ocupacionais. */
    onMount(async () => {
        const lista = await operationApi<{
            unidades: UnidadeCurricular[];
            ementas: Ementa[];
        }>(config.apiUrl, config.sesskey, 'unidade_listar');
        if (!lista.ok) {
            carregando = false;
            erro = lista.error;
            return;
        }
        unidades = lista.unidades;
        ementas = lista.ementas;

        // Contextos ocupacionais do conteúdo curricular (com as competências deles).
        if (entidade === 'elemento') {
            const listaEstrutura = await operationApi<{ contextos: ContextoOcupacional[] }>(
                config.apiUrl, config.sesskey, 'estrutura_listar');
            if (!listaEstrutura.ok) {
                carregando = false;
                erro = listaEstrutura.error;
                return;
            }
            contextos = listaEstrutura.contextos ?? [];
        }
        carregando = false;

        if (registro && registro.entidade === entidade) {
            ocupacaoFiltro = 0;
            nome = registro.name;
            codigo = registro.title;
            descricao = registro.description ?? '';
            arquivado = estaArquivado((registro as { arquivado?: unknown }).arquivado);
            if (registro.entidade === 'unidade') {
                tiponome = registro.tiponome;
                sigla = registro.sigla ?? '';
                // A cor chegou depois da listagem: o registro antigo pode não trazer.
                cor = registro.cor ?? '';
                // Ficha do projeto didático (vazia nas unidades de outra categoria).
                projetoCampos = { ...camposProjetoVazios(), ...(registro.projetocampos ?? {}) };
                projetoAtividades = (registro.projetoatividades ?? []).map((atividade) => ({
                    titulo: atividade.titulo ?? '',
                }));
                etapaProjeto = 0;
            }
            if (registro.entidade === 'ementa') {
                unidadecurricularids = [...registro.unidadecurricularids];
            }
            if (registro.entidade === 'elemento') {
                ementaids = [...registro.ementaids];
                contextoids = [...(registro.contextoids ?? [])];
                tipoconteudonome = registro.tiposconteudo?.[0] ?? '';
                teoria = registro.teoria;
                pratica = registro.pratica;
            }
            return;
        }
        await atualizarCodigo();
    });

    /** Evita que uma resposta atrasada sobrescreva o código do registro em edição. */
    let geracaoCodigo = 0;

    /** Código automático da etapa ativa (Unidade_didática_/Ementa_/Conteúdo_curricular_ + 4 números). */
    async function atualizarCodigo(): Promise<void> {
        const minha = ++geracaoCodigo;
        const r = await operationApi<{ codigo: string }>(
            config.apiUrl, config.sesskey, 'unidade_proximo_codigo', { campo: entidade },
        );
        if (minha !== geracaoCodigo) return;
        if (r.ok) {
            codigo = r.codigo;
        } else {
            codigo = '';
            erro = r.error;
        }
    }

    /** Valida os campos e abre a confirmação de gravação/auditoria. */
    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        if (salvando) return;
        erro = '';
        // O Título fica no formulário e vazio é aceito: o serviço gera o próximo (§6).
        if (ehUnidade && !tiponome) {
            erro = 'Selecione o tipo da unidade didática.';
            return;
        }
        if (ehEmenta && unidadecurricularids.length === 0) {
            erro = 'Selecione ao menos uma unidade didática.';
            return;
        }
        if (ehElemento && ementaids.length === 0) {
            erro = 'Selecione ao menos uma ementa.';
            return;
        }
        // Tipo de conteúdo e natureza (Te/Pr) são opcionais: nem toda atividade do
        // plano é classificada por categoria ou por teoria/prática.
        confirmar = true;
    }

    /** Grava a etapa depois do aceite; a API escolhe o nível do currículo. */
    async function salvar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const eraEdicao = editando;
        const dados: Record<string, unknown> = {
            // Etapas sem Nome gravam o código como rótulo. A unidade e a ementa também
            // não têm campo de nome: nascem com o Título (código) e, na edição,
            // preservam o nome já cadastrado para não renomear registros antigos.
            name: ehUnidade || ehEmenta || ehElemento
                ? (editando && nome.trim() !== '' ? nome.trim() : codigo.trim())
                : (semNome ? '' : nome.trim()),
            title: codigo.trim(),
            description: descricao.trim(),
            arquivado,
        };
        if (ehUnidade) {
            dados.tiponome = tiponome;
            dados.sigla = sigla;
            dados.cor = cor;
        }
        if (ehFicha) {
            // A ficha vai junto da unidade: o serviço só a grava com a categoria
            // "Projeto didático" e descarta as atividades sem título.
            dados.projetocampos = projetoCampos;
            dados.projetoatividades = projetoAtividades;
        }
        if (ehEmenta) {
            dados.unidadecurricularids = unidadecurricularids;
        }
        if (ehElemento) {
            dados.ementaids = ementaids;
            dados.contextoids = contextoids;
            dados.tipoconteudonome = tipoconteudonome;
            dados.teoria = teoria;
            dados.pratica = pratica;
        }
        if (registro?.entidade === entidade) {
            dados.id = registro.id;
        }

        const r = await operationApi(config.apiUrl, config.sesskey, 'unidade_salvar', { ...dados, entidade });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        aoSalvo(`${ROTULO[entidade]} ${eraEdicao ? 'atualizado' : 'salvo'}.`);
        if (!eraEdicao) {
            nome = '';
            tiponome = '';
            sigla = '';
            cor = '';
            descricao = '';
            arquivado = false;
            unidadecurricularids = [];
            ementaids = [];
            contextoids = [];
            ocupacaoFiltro = 0;
            tipoconteudonome = '';
            teoria = false;
            pratica = false;
            limparProjeto();
            await atualizarCodigo();
        }
    }

    /** Limpa a etapa e volta ao cadastro novo. */
    function limpar(): void {
        nome = '';
        codigo = '';
        tiponome = '';
        sigla = '';
        cor = '';
        descricao = '';
        arquivado = false;
        unidadecurricularids = [];
        ementaids = [];
        contextoids = [];
        ocupacaoFiltro = 0;
        tipoconteudonome = '';
        teoria = false;
        pratica = false;
        limparProjeto();
        erro = '';
        void atualizarCodigo();
    }

    /** Limpa a ficha do projeto (etapa aberta, textos, atividades e recursos). */
    function limparProjeto(): void {
        etapaProjeto = 0;
        projetoCampos = camposProjetoVazios();
        projetoAtividades = [];
    }

    /** Acrescenta uma atividade em branco e leva o foco para ela. */
    async function novaAtividade(): Promise<void> {
        projetoAtividades = [...projetoAtividades, { titulo: '' }];
        await tick();
        document.getElementById(`ucr-projeto-atividade-${projetoAtividades.length - 1}`)?.focus();
    }

    /** Remove a atividade do projeto. */
    function removerAtividade(indice: number): void {
        projetoAtividades = projetoAtividades.filter((_, posicao) => posicao !== indice);
    }

    /** Cancela a edição: limpa a etapa e devolve o controle ao App. */
    function cancelar(): void {
        limpar();
        aoCancelar?.();
    }
</script>

{#snippet iconeEtapa()}
    {#if ehUnidade}<BookOpenOutline />{:else if ehEmenta}<FileDocOutline />{:else}<ListOutline />{/if}
{/snippet}

<div class="gs-acesso">
    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else if semBase}
        {#if erro}
            <Alerta tom="erro" papel="alert">{erro}</Alerta>
        {/if}
        <p class="sys-vazio">
            {#if ehEmenta}
                Nenhuma unidade didática cadastrada. Cadastre uma unidade na etapa
                <strong>Unidade didática</strong> para poder criar uma ementa.
            {:else}
                Cadastre ao menos uma ementa para poder criar um conteúdo curricular.
            {/if}
        </p>
    {:else}
        <!-- Padrão do formato de curso Moderno: casca CadastroModerno (gs-md-*). -->
        <CadastroModerno idTitulo="ucr-titulo" titulo={tituloCabecalho} raiz={raizCabecalho}
            icone={iconeEtapa} selos={selosCabecalho}
            etapas={ehFicha ? ETAPAS_PROJETO : []} etapaAtiva={etapaProjeto}
            aoEtapa={(indice: number) => (etapaProjeto = indice)}
            {conteudo}
            nota={descricao.trim()}
            preenchidos={camposPreenchidos} campos={camposTotal}
            relacoes={ehUnidade ? [] : ehEmenta ? [
                { titulo: 'Unidades didáticas', itens: escolhidas(opcoesUnidades, unidadecurricularids),
                    vazio: '',
                    aoRemover: (id: number) => (unidadecurricularids = unidadecurricularids.filter((x) => x !== id)) },
            ] : [
                { titulo: 'Ementas', itens: escolhidas(opcoesEmentas, ementaids),
                    vazio: '',
                    aoRemover: (id: number) => (ementaids = ementaids.filter((x) => x !== id)) },
                { titulo: 'Contextos ocupacionais', itens: contextoids
                        .map((id) => ({ id, nome: nomesContextos[id] ?? `Contexto ${id}` })),
                    vazio: '',
                    aoRemover: (id: number) => (contextoids = contextoids.filter((x) => x !== id)) },
            ]}
            seletor={ehUnidade ? undefined : seletorRelacoes}
            tituloSeletor={ehUnidade ? '' : ehEmenta ? 'Unidades didáticas da ementa' : 'Ementas e contextos ocupacionais'}
            usadoPor={ehUnidade ? {
                titulo: 'Ementas da unidade didática',
                itens: usadoPor,
                vazio: editando ? 'Nenhuma ementa cita esta unidade.' : '',
            } : ehEmenta ? {
                titulo: 'Conteúdos curriculares da ementa',
                itens: usadoPor,
                vazio: editando ? 'Nenhum conteúdo curricular usa esta ementa.' : '',
            } : null}
            indicadores={[
                ...(ehUnidade ? [{ rotulo: 'Ementas', texto: String(usadoPor.length) }] : []),
                ...(ehEmenta ? [{ rotulo: 'Conteúdos', texto: String(usadoPor.length) }] : []),
                ...(ehElemento ? [{ rotulo: 'Contextos', texto: String(contextoids.length) },
                    { rotulo: 'Competências herdadas', texto: String(competenciasHerdadas.length) }] : []),
                { rotulo: 'Campos', texto: `${camposPreenchidos} / ${camposTotal}`,
                    percentual: Math.round((camposPreenchidos * 100) / camposTotal) },
            ]}
            {topo} {acoes} aoEnviar={pedirConfirmacao}>
            {#snippet dados()}
                <!-- Título no próprio formulário (exceção ao §6). -->
                <CampoTitulo id="ucr-titulo-campo" bind:valor={codigo} prefixo={PREFIXO_ETAPA[entidade]} ajuda={false} />
                {#if ehUnidade}
                    <fieldset class="gs-tipos-unidade">
                        <legend class="sys-label">Tipo de unidade didática</legend>
                        {#each opcoesTipoUnidade as tipo (tipo)}
                            <label class="gs-tipo-unidade">
                                <input type="radio" name="ucr-tipo" value={tipo} required
                                    checked={tiponome === tipo}
                                    onchange={() => (tiponome = tipo)} />
                                <span>{tipo}</span>
                            </label>
                        {/each}
                    </fieldset>
                    <label class="sys-label" for="ucr-sigla">Sigla (opcional)</label>
                    <input id="ucr-sigla" class="sys-campo" type="text" maxlength="8"
                        autocomplete="off" bind:value={sigla} placeholder="Até 8 caracteres" />
                    <label class="sys-label" for="ucr-cor">Cor na matriz da programação</label>
                    <select id="ucr-cor" class="sys-selecao" bind:value={cor}>
                        <option value="">Sem cor</option>
                        {#each CORES_UNIDADE as opcao (opcao.chave)}
                            <option value={opcao.chave}>{opcao.rotulo}</option>
                        {/each}
                    </select>
                {/if}
                {#if ehElemento}
                    <fieldset class="gs-tipos-unidade">
                        <legend class="sys-label">Tipo de conteúdo curricular (opcional)</legend>
                        {#each opcoesTipoConteudo as tipo (tipo)}
                            <label class="gs-tipo-unidade">
                                <input type="radio" name="ucr-tipo-conteudo" value={tipo}
                                    checked={tipoconteudonome === tipo}
                                    onchange={() => (tipoconteudonome = tipo)} />
                                <span>{tipo}</span>
                            </label>
                        {/each}
                    </fieldset>
                    <fieldset class="gs-te-pr">
                        <legend class="sys-label">Abordagem (opcional)</legend>
                        <label class="gs-te-pr-opcao">
                            <input type="checkbox" class="sys-caixa-selecao" bind:checked={teoria} />
                            Te (teoria)
                        </label>
                        <label class="gs-te-pr-opcao">
                            <input type="checkbox" class="sys-caixa-selecao" bind:checked={pratica} />
                            Pr (prática)
                        </label>
                    </fieldset>
                {/if}
                <label class="sys-label" for="ucr-descricao">Descrição</label>
                <textarea id="ucr-descricao" class="sys-area-texto" rows="3"
                    bind:value={descricao}></textarea>
                <CampoArquivado id="ucr-arquivado" bind:arquivado />
            {/snippet}
        </CadastroModerno>
    {/if}
</div>

<!-- Ficha do projeto didático e da atividade complementar: Caracterização e Atividades. -->
{#snippet conteudo()}
    {#if ehFicha}
        <div class="gs-md-painel gs-projeto">
            <h4 class="gs-projeto-titulo">{TITULOS_FICHA[etapaProjeto]} {ehAtividade ? 'da atividade' : ehEstagio ? 'do estágio' : 'do projeto'}</h4>
            <div class="gs-projeto-corpo">
                {#if etapaProjeto === 0}
                    {#if ehAtividade}
                        <!-- A modalidade vem antes da contextualização. -->
                        <label class="sys-label" for="ucr-atividade-modalidade">Modalidade da atividade</label>
                        <select id="ucr-atividade-modalidade" class="sys-selecao"
                            bind:value={projetoCampos.modalidade}>
                            <option value="">Selecione a modalidade…</option>
                            {#each MODALIDADES_ATIVIDADE as opcao (opcao.chave)}
                                <option value={opcao.chave}>{opcao.rotulo}</option>
                            {/each}
                        </select>
                    {/if}
                    {#if ehEstagio}
                        <!-- A organização concedente vem antes da contextualização. -->
                        <label class="sys-label" for="ucr-estagio-organizacao">Nome da organização concedente</label>
                        <input id="ucr-estagio-organizacao" class="sys-campo" type="text"
                            maxlength="255" autocomplete="organization"
                            placeholder="Empresa ou instituição que recebe o estagiário"
                            bind:value={projetoCampos.organizacao} />
                    {/if}
                    {#each camposCaracterizacao as campo (campo.chave)}
                        <label class="sys-label" for={`ucr-projeto-${campo.chave}`}>{campo.rotulo}</label>
                        <textarea id={`ucr-projeto-${campo.chave}`} class="sys-area-texto"
                            rows={campo.linhas} placeholder={campo.dica}
                            bind:value={projetoCampos[campo.chave]}></textarea>
                    {/each}
                {:else}
                    {#if projetoAtividades.length === 0}
                        <p class="sys-vazio">
                            Nenhuma atividade cadastrada. Use <strong>Adicionar atividade</strong> para começar.
                        </p>
                    {:else}
                        <ol class="gs-projeto-atividades" aria-label={`Atividades da ${nomeFicha}`}>
                            {#each projetoAtividades as atividade, indice (indice)}
                                <li class="gs-projeto-atividade">
                                    <label class="sys-label gs-projeto-numero" for={`ucr-projeto-atividade-${indice}`}>
                                        Atividade {indice + 1}
                                    </label>
                                    <input id={`ucr-projeto-atividade-${indice}`} class="sys-campo"
                                        type="text" maxlength="255" autocomplete="off"
                                        placeholder="O que será feito"
                                        bind:value={atividade.titulo} />
                                    <button type="button"
                                        class="sys-botao sys-botao-contorno sys-botao-xs"
                                        aria-label={`Remover atividade ${indice + 1}`}
                                        onclick={() => removerAtividade(indice)}>Remover</button>
                                </li>
                            {/each}
                        </ol>
                    {/if}
                    <div class="gs-projeto-acoes">
                        <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm"
                            onclick={novaAtividade}>Adicionar atividade</button>
                    </div>
                    {#if !ehEstagio}
                        <!-- O estágio supervisionado não tem Recursos: só a lista de atividades. -->
                        <label class="sys-label" for="ucr-projeto-recursos">Recursos</label>
                        <textarea id="ucr-projeto-recursos" class="sys-area-texto" rows="4"
                            placeholder="Materiais, equipamentos, espaços e pessoas necessários para todas as atividades."
                            bind:value={projetoCampos.recursos}></textarea>
                    {/if}
                {/if}
            </div>
        </div>
        <div class="gs-projeto-navegacao">
            <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm"
                disabled={etapaProjeto === 0}
                onclick={() => (etapaProjeto = Math.max(0, etapaProjeto - 1))}>Anterior</button>
            <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm"
                disabled={etapaProjeto === ETAPAS_PROJETO.length - 1}
                onclick={() => (etapaProjeto = Math.min(ETAPAS_PROJETO.length - 1, etapaProjeto + 1))}>
                Próxima
            </button>
        </div>
    {/if}
{/snippet}

{#snippet topo()}
    {#if erro}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {/if}
    {#if registro}
        <!-- O formulário do Novo e o de edição são o mesmo: a faixa vermelha
             avisa que o Salvar substitui o cadastro em edição. -->
        <AvisoEdicao {registro} />
    {/if}
{/snippet}

{#snippet seletorRelacoes()}
    {#if ehEmenta}
        <MultiSelect rotulo="Unidades didáticas" opcoes={opcoesUnidades}
            bind:selecionados={unidadecurricularids} textoVazio="Nenhuma unidade didática cadastrada." />
    {:else}
        <MultiSelect rotulo="Ementas" opcoes={opcoesEmentas}
            bind:selecionados={ementaids} textoVazio="Nenhuma ementa cadastrada." />
        <label class="sys-label" for="ucr-ocupacao-contexto">Ocupação</label>
        <select id="ucr-ocupacao-contexto" class="sys-selecao" bind:value={ocupacaoFiltro}>
            <option value={0}>Todas as ocupações</option>
            {#each ocupacoesContexto as ocupacao (ocupacao.id)}
                <option value={ocupacao.id}>{ocupacao.nome}</option>
            {/each}
        </select>
        <MultiSelect rotulo="Contextos ocupacionais" opcoes={opcoesContextos}
            bind:selecionados={contextoids} nomes={nomesContextos}
            textoVazio={ocupacaoFiltro === 0
                ? 'Nenhum contexto ocupacional cadastrado.'
                : 'Nenhum contexto ocupacional desta ocupação.'} />
        <p class="sys-muted">
            Competências herdadas dos contextos:
            {competenciasHerdadas.length ? competenciasHerdadas.join(', ') : 'nenhuma'}.
        </p>
    {/if}
{/snippet}

{#snippet acoes()}
    {#if editando}
        <button type="button" class="sys-botao sys-botao-contorno" onclick={cancelar}>Cancelar</button>
    {:else}
        <button type="button" class="sys-botao sys-botao-contorno" onclick={limpar}>Limpar</button>
    {/if}
    <button type="submit" class="sys-botao sys-botao-primario" disabled={salvando} aria-busy={salvando}>
        Salvar
    </button>
{/snippet}

<style>
    /* Te/Pr: duas caixas lado a lado, no mesmo padrão dos demais campos. */
    .gs-te-pr {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.5rem 1.25rem;
        margin: 0;
        padding: 0;
        border: 0;
    }
    .gs-te-pr .sys-label {
        flex-basis: 100%;
        margin: 0;
    }
    .gs-te-pr-opcao {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        cursor: pointer;
    }
    /* Tipo da unidade: quatro categorias fixas em seleção única. */
    .gs-tipos-unidade {
        display: grid;
        gap: 0.35rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        padding: 0.6rem 0.75rem;
    }
    .gs-tipo-unidade {
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }
    /* Ficha do projeto didático: card com a faixa do título da etapa e o corpo
       com os campos (a faixa ocupa a largura e o padding fica no corpo). */
    .gs-projeto {
        padding: 0;
    }
    .gs-projeto-titulo {
        margin: 0;
        padding: 0.5rem 0.75rem;
        background: var(--sys-fundo-subtil);
        color: var(--color-primary-800);
        font-size: 1rem;
        font-weight: 700;
    }
    .gs-projeto-corpo {
        display: grid;
        gap: 0.4rem;
        padding: 0.75rem;
    }
    /* Atividades: uma linha por atividade (número, título e Remover). */
    .gs-projeto-atividades {
        display: grid;
        gap: 0.4rem;
        margin: 0;
        padding: 0;
        list-style: none;
    }
    .gs-projeto-atividade {
        display: grid;
        grid-template-columns: 6.5rem minmax(0, 1fr) auto;
        align-items: center;
        gap: 0.5rem;
        padding: 0.4rem 0.6rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-fundo-subtil);
    }
    .gs-projeto-numero {
        margin: 0;
    }
    @media (max-width: 600px) {
        .gs-projeto-atividade {
            grid-template-columns: minmax(0, 1fr) auto;
        }
        .gs-projeto-numero {
            grid-column: 1 / -1;
        }
    }
    .gs-projeto-acoes {
        display: flex;
        flex-wrap: wrap;
        justify-content: flex-end;
        gap: 0.6rem;
    }
    .gs-projeto-navegacao {
        display: flex;
        justify-content: flex-end;
        gap: 0.6rem;
    }
</style>

<DialogoConfirmacao
    aberto={confirmar}
    titulo={editando ? 'Salvar alterações' : `Salvar ${ROTULO[entidade].toLowerCase()}`}
    mensagem={editando
        ? `Confirmar as alterações em "${rotuloRegistro}"? A gravação será registrada no histórico de auditoria.`
        : `Confirmar o cadastro de ${ROTULO[entidade].toLowerCase()} "${rotuloRegistro.trim() || `${PREFIXO_ETAPA[entidade]} (próximo número)`}"? A gravação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={salvar}
    aoCancelar={() => (confirmar = false)}
/>

