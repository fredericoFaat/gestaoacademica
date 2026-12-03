<script lang="ts">
    /**
     * Etapa Modalidade de informe do fluxo de informes (§11).
     *
     * A modalidade define a **modalidade de fluxo** (a fila de tarefas do informe) e
     * as **colunas** do formulário: cada coluna tem título e uma lista de campos, e
     * cada campo tem rótulo e tipo — área de texto, texto livre, número (só
     * dígitos), upload de arquivo, data ou lista suspensa das legendas marcadas
     * para o serviço Informe. Os campos são copiados para o informe no
     * encaminhamento (snapshot), então editar a modalidade depois não muda os
     * informes já enviados.
     */
    import { onMount, tick } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import type { CategoriaLegenda, ModalidadeInforme, NaturezaModalidadeInforme, RegistroLegenda, TarefaEnquete, TipoCampoInforme } from '../lib/types';
    import CampoArquivado from '../lib/CampoArquivado.svelte';
    import { estaArquivado } from '../lib/arquivado';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import CampoTitulo from '../lib/CampoTitulo.svelte';
    import CadastroModerno from './CadastroModerno.svelte';
    import PerfisModalidade from './PerfisModalidade.svelte';
    import FluxoTipo from './FluxoTipo.svelte';
    import SeletorChecklist from './SeletorChecklist.svelte';
    import PerguntasModalidade, { validarPerguntas, type PerguntaModalidadeForm, type TipoPergunta } from './PerguntasModalidade.svelte';
    import { contarPerguntas } from '../lib/enquetes';
    import {
        ArrowDownOutline,
        ArrowLeftOutline,
        ArrowRightOutline,
        ArrowUpOutline,
        DotsVerticalOutline,
        FilePenOutline,
    } from 'flowbite-svelte-icons';
    import Alerta from '../lib/ui/Alerta.svelte';
    import AvisoEdicao from '../lib/AvisoEdicao.svelte';

    type TipoInforme = {
        id: number;
        name: string;
        title: string;
        tarefas: TarefaEnquete[];
        /** "Fora do fluxo": habilita a escolha de quem preenche cada campo. */
        forafluxo?: number | string | boolean;
    };
    type ResponsavelCampo = 'encaminhador' | 'acompanhante';
    type CampoNovo = {
        rotulo: string;
        tipo: TipoCampoInforme;
        responsavel: ResponsavelCampo;
        /** Categoria que o campo de legenda herda (0 = todas as categorias de informe). */
        categoriaid: number;
        /** Campo de legenda: várias legendas escolhidas no Novo formulário. */
        multipla: boolean;
    };
    // `linha`: em que linha da grade a coluna fica (linha → colunas → campos).
    type ColunaNova = { titulo: string; linha: number; campos: CampoNovo[] };

    let {
        config,
        aoSalvo,
        registro = null,
        aoCancelar,
    }: {
        config: ConfigApp;
        aoSalvo: (mensagem: string) => void;
        /** Modalidade em edição carregada pela lista; nulo cria uma nova. */
        registro?: ModalidadeInforme | null;
        aoCancelar?: () => void;
        /** Erro e edição vindos da lista embutida de modalidades cadastradas. */
        aoErro?: (mensagem: string) => void;
        aoEditar?: (modalidade: ModalidadeInforme) => void;
    } = $props();

    /** Tipos de campo oferecidos na linha, na ordem do seletor. */
    const TIPOS: { valor: TipoCampoInforme; rotulo: string }[] = [
        { valor: 'texto', rotulo: 'Área de texto' },
        { valor: 'input', rotulo: 'Texto (qualquer caractere)' },
        { valor: 'numero', rotulo: 'Número (somente números)' },
        { valor: 'arquivo', rotulo: 'Upload de arquivo' },
        { valor: 'data', rotulo: 'Data' },
        { valor: 'legenda', rotulo: 'Legenda (lista suspensa)' },
        { valor: 'curricular', rotulo: 'Unidades didáticas, ementas e conteúdos curriculares' },
        { valor: 'rotulo', rotulo: 'Rótulo (texto de apoio)' },
    ];

    let codigo = $state('');
    // Tipo da modalidade: Formulário (grade de colunas e campos) ou Enquete (páginas
    // e perguntas, como a Nova enquete, respondidas pelo usuário que acompanha o fluxo).
    let natureza = $state<NaturezaModalidadeInforme>('formulario');
    let perguntas = $state<PerguntaModalidadeForm[]>([]);
    // Peso da modalidade (tipo Enquete) como instrumento na consolidação das notas.
    let pesoInstrumento = $state('1');
    let totalPaginas = $state(0);
    let ehEnquete = $derived(natureza === 'enquete');
    // Modalidade de fluxo da modalidade: define a fila de tarefas do informe que
    // usar a modalidade. Vazio ('' ) = nada escolhido: a escolha é obrigatória.
    let tipoid = $state<number | ''>('');
    // Modalidade de check-list herdada pelo formulário (0 = sem check-list, §11).
    let informemodalidadeid = $state(0);
    let tipos = $state<TipoInforme[]>([]);
    // Perfis que podem selecionar a modalidade na escolha do informe (vazio = todos).
    let perfis = $state<string[]>([]);
    // Informações pessoais (§11): só com "Fora do fluxo" e tipo Formulário. O
    // conteúdo dos formulários fica com o acompanhante e os perfis marcados.
    let pessoal = $state(false);
    // Booleano do cadastro, padrão Não (false).
    let arquivado = $state(false);
    // Uma coluna nasce com um campo: coluna vazia não passa na validação.
    let colunas = $state<ColunaNova[]>([{ titulo: '', linha: 1, campos: [{ rotulo: '', tipo: 'texto', responsavel: 'encaminhador' as ResponsavelCampo, categoriaid: 0, multipla: false }] }]);
    // Linhas da grade, na ordem: cada uma reúne as colunas dela (lado a lado).
    let linhas = $derived([...new Set(colunas.map((coluna) => coluna.linha))].sort((a, b) => a - b));
    let carregando = $state(true);
    let salvando = $state(false);
    // Quantas legendas estão marcadas para o serviço Informe: é delas que sai a
    // lista suspensa do campo do tipo `legenda` (§16).
    let legendasInforme = $state(0);
    // Categorias que não são de sistema: são as que alimentam o informe e podem
    // ser herdadas por um campo do tipo legenda.
    let categorias = $state<CategoriaLegenda[]>([]);
    let categoriasInforme = $derived(categorias.filter((categoria) => !categoria.tipo || categoria.restrita));
    // Campo de legenda de Acontecimentos pessoais ou profissionais: a modalidade de
    // formulário precisa ter as informações pessoais marcadas (§11).
    let temCampoRestrito = $derived(colunas.some((coluna) => coluna.campos.some((campo) => campo.tipo === 'legenda'
        && categorias.some((categoria) => categoria.restrita && categoria.id === Number(campo.categoriaid)))));
    let erro = $state('');
    let confirmar = $state(false);

    // Arraste das colunas e dos campos (o arraste é só a ordem da tela: o valor
    // gravado é a ordem da lista enviada ao salvar).
    let arrastandoColuna = $state<number | null>(null);
    let alvoColuna = $state<number | null>(null);
    let arrastandoCampo = $state<{ coluna: number; campo: number } | null>(null);
    let alvoCampo = $state<{ coluna: number; campo: number } | null>(null);
    // Anúncio para o leitor de tela depois de reordenar.
    let anuncio = $state('');

    // O id do tipo chega cru do banco (texto) e o da edição, número: compara pelos números.
    let tipoSelecionado = $derived(tipos.find((tipo) => Number(tipo.id) === Number(tipoid)) ?? null);
    let totalCampos = $derived(colunas.reduce((soma, coluna) => soma + coluna.campos.length, 0));
    // Algum campo do tipo Legenda? Sem legenda marcada para o serviço Informe a
    // modalidade não pode ser salva (o servidor recusa pela mesma regra).
    let temCampoLegenda = $derived(colunas.some((coluna) => coluna.campos.some((campo) => campo.tipo === 'legenda')));
    let faltaLegenda = $derived(temCampoLegenda && legendasInforme === 0);
    // Padrão do formato de curso Moderno (CadastroModerno): números da barra e dos indicadores.
    let camposPreenchidos = $derived(
        [Boolean(tipoid), ehEnquete
            ? contarPerguntas(perguntas) > 0
            : totalCampos > 0 && colunas.every((c) => c.campos.every((campo) => campo.rotulo.trim() !== '')),
            Number(informemodalidadeid) > 0].filter(Boolean).length,
    );
    // "Fora do fluxo" é da modalidade de fluxo: só com ela o campo pode ser de
    // responsabilidade do acompanhante (§11). O `forafluxo` chega como 0/1.
    let foraDoFluxo = $derived(!!tipoSelecionado && Number(tipoSelecionado.forafluxo ?? 0) === 1);
    // A opção só existe no formulário fora do fluxo; fora disso ela não é gravada.
    let podePessoal = $derived(foraDoFluxo && !ehEnquete);
    // Tipo Enquete: só as modalidades de fluxo **sem** "Fora do fluxo" (a enquete não
    // tem acompanhante). O servidor recusa pela mesma regra.
    let tiposDisponiveis = $derived(ehEnquete
        ? tipos.filter((tipo) => Number(tipo.forafluxo ?? 0) !== 1)
        : tipos);
    // Trocar para Enquete com uma modalidade "Fora do fluxo" escolhida limpa a escolha.
    $effect(() => {
        if (ehEnquete && foraDoFluxo) {
            tipoid = '';
        }
    });
    // Perfis que leem o conteúdo: os marcados, sem o Gestor (ele só vê que existe).
    let perfisProfissionais = $derived(perfis.filter((perfil) => perfil !== 'gestor'));

    /** Traduz o tipo gravado para o seletor; valor desconhecido cai em texto. */
    function tipoDoCampo(tipo: string | undefined): TipoCampoInforme {
        return TIPOS.some((opcao) => opcao.valor === tipo) ? tipo as TipoCampoInforme : 'texto';
    }

    /** Carrega as modalidades de fluxo e, na criação, o próximo código MINF. */
    onMount(async () => {
        // A modalidade de informe só escolhe modalidade de fluxo da modalidade informe.
        const [t, l] = await Promise.all([
            operationApi<{ tipos: TipoInforme[] }>(config.apiUrl, config.sesskey,
                'fluxo_tipo_listar', { modalidade: 'informe' }),
            operationApi<{ registros: RegistroLegenda[]; categorias?: CategoriaLegenda[] }>(
                config.apiUrl, config.sesskey, 'legenda_listar', { uso: 'informe' }),
        ]);
        if (t.ok) {
            tipos = t.tipos;
        } else {
            erro = t.error;
        }
        if (l.ok) {
            legendasInforme = l.registros.length;
            categorias = l.categorias ?? [];
        }
        if (registro) {
            codigo = registro.title;
            arquivado = estaArquivado((registro as { arquivado?: unknown }).arquivado);
            // Registro antigo sem modalidade de fluxo abre com o seletor vazio, e não
            // com um valor 0 que passaria pelo `required` do formulário.
            tipoid = (registro.tipoid ?? 0) > 0 ? Number(registro.tipoid) : '';
            informemodalidadeid = Number(registro.informemodalidadeid ?? 0);
            perfis = [...(registro.perfis ?? [])];
            pessoal = !!registro.pessoal;
            natureza = registro.natureza === 'enquete' ? 'enquete' : 'formulario';
            perguntas = (registro.perguntas ?? []).map((p) => ({
                tipo: p.tipo as TipoPergunta,
                enunciado: p.enunciado,
                alternativas: [...(p.alternativas ?? [])],
                pagina: Math.max(1, Number(p.pagina ?? 1)),
                // O que a pergunta de escala avalia (característica social, função ou legenda).
                relacao: p.relacao ? { tipo: p.relacao.tipo, id: Number(p.relacao.id) } : null,
                // Usuários avaliados da pergunta (metadado), com os nomes para o seletor.
                avaliadoids: (p.avaliadoids ?? []).map(Number),
                avaliados: (p.avaliados ?? []).map((a) => ({ id: Number(a.id), nome: a.nome })),
                // Metadados curriculares relacionados à pergunta.
                curriculares: p.curriculares ? { ...p.curriculares } : {},
            }));
            pesoInstrumento = String(registro.pesoinstrumento ?? 1);
            totalPaginas = perguntas.reduce((maior, p) => Math.max(maior, p.pagina), 0);
            // Modalidade anterior às colunas: a lista plana vira uma coluna única.
            const gravadas = registro.colunas ?? [];
            colunas = gravadas.length
                ? gravadas.map((coluna) => ({
                    titulo: coluna.titulo,
                    // Modalidade anterior às linhas: tudo na linha 1.
                    linha: Math.max(1, Number(coluna.linha ?? 1)),
                    campos: coluna.campos.map((campo) => ({
                        rotulo: campo.rotulo,
                        tipo: tipoDoCampo(campo.tipo),
                        responsavel: campo.responsavel === 'acompanhante' ? 'acompanhante' : 'encaminhador',
                        categoriaid: Number(campo.categoriaid ?? 0),
                        multipla: !!campo.multipla,
                    })),
                }))
                : [{
                    titulo: 'Formulário',
                    linha: 1,
                    campos: (registro.areas.length
                            ? registro.areas
                            : [{ nome: '', tipo: 'texto' as TipoCampoInforme, responsavel: 'encaminhador' as ResponsavelCampo, categoriaid: 0, multipla: false }])
                        .map((area) => ({
                            rotulo: area.nome,
                            tipo: tipoDoCampo(area.tipo),
                            responsavel: area.responsavel === 'acompanhante' ? 'acompanhante' : 'encaminhador',
                            categoriaid: Number(area.categoriaid ?? 0),
                            multipla: !!area.multipla,
                        })),
                }];
            carregando = false;
            return;
        }
        const c = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey,
            'informe_proximo_codigo', { campo: 'modalidadetexto' });
        carregando = false;
        if (c.ok) {
            codigo = c.codigo;
        } else {
            erro = erro || c.error;
        }
    });

    /**
     * Acrescenta uma coluna com um campo vazio no fim da linha (à direita). Ela
     * entra logo depois da última coluna da linha, para a ordem gravada seguir a
     * grade; a coluna nova entra na vista e o foco vai para o título.
     */
    async function adicionarColuna(linha: number): Promise<void> {
        const nova: ColunaNova = { titulo: '', linha, campos: [{ rotulo: '', tipo: 'texto', responsavel: 'encaminhador' as ResponsavelCampo, categoriaid: 0, multipla: false }] };
        let fim = -1;
        colunas.forEach((coluna, indice) => { if (coluna.linha === linha) fim = indice; });
        const posicao = fim === -1 ? colunas.length : fim + 1;
        colunas = [...colunas.slice(0, posicao), nova, ...colunas.slice(posicao)];
        anuncio = `Coluna ${colunasDaLinha(linha).length} acrescentada na linha ${linhas.indexOf(linha) + 1}.`;
        await focarTituloColuna(posicao);
    }

    /** Acrescenta uma linha nova, embaixo das outras, já com uma coluna e um campo. */
    async function adicionarLinha(): Promise<void> {
        const linha = (linhas.at(-1) ?? 0) + 1;
        colunas = [...colunas, { titulo: '', linha, campos: [{ rotulo: '', tipo: 'texto', responsavel: 'encaminhador' as ResponsavelCampo, categoriaid: 0, multipla: false }] }];
        anuncio = `Linha ${linhas.length} acrescentada.`;
        await focarTituloColuna(colunas.length - 1);
    }

    /** Leva o foco ao título da coluna (e a coluna para a vista). */
    async function focarTituloColuna(indice: number): Promise<void> {
        await tick();
        const titulo = document.getElementById(`gs-im-coluna-${indice}`) as HTMLInputElement | null;
        titulo?.scrollIntoView({ block: 'nearest', inline: 'nearest' });
        titulo?.focus();
    }

    /** Colunas de uma linha, com o índice delas na lista completa. */
    function colunasDaLinha(linha: number): { coluna: ColunaNova; indice: number }[] {
        return colunas
            .map((coluna, indice) => ({ coluna, indice }))
            .filter((item) => item.coluna.linha === linha);
    }

    /** Remove a coluna; sempre sobra ao menos uma. A linha sem coluna some. */
    function removerColuna(indice: number): void {
        if (colunas.length <= 1) return;
        colunas = colunas.filter((_, atual) => atual !== indice);
    }

    /** Remove a linha inteira (com as colunas e os campos); sempre sobra uma. */
    async function removerLinha(linha: number): Promise<void> {
        if (linhas.length <= 1) return;
        const numero = linhas.indexOf(linha) + 1;
        colunas = colunas.filter((coluna) => coluna.linha !== linha);
        anuncio = `Linha ${numero} removida.`;
        await tick();
        (document.getElementById('gs-im-adicionar-linha') as HTMLButtonElement | null)?.focus();
    }

    /** Acrescenta um campo na coluna. */
    function adicionarCampo(indice: number): void {
        colunas[indice].campos = [...colunas[indice].campos, { rotulo: '', tipo: 'texto', responsavel: 'encaminhador' as ResponsavelCampo, categoriaid: 0, multipla: false }];
    }

    /** Remove o campo; a coluna precisa guardar ao menos um. */
    function removerCampo(colunaIndice: number, campoIndice: number): void {
        if (colunas[colunaIndice].campos.length <= 1) return;
        colunas[colunaIndice].campos = colunas[colunaIndice].campos
            .filter((_, atual) => atual !== campoIndice);
    }

    /**
     * Move a coluna de posição (arraste e Subir/Descer), devolvendo o foco ao
     * botão equivalente na nova posição.
     */
    async function moverColuna(de: number, para: number, botao?: 'cima' | 'baixo'): Promise<void> {
        if (para < 0 || para >= colunas.length || de === para) {
            return;
        }
        const copia = [...colunas];
        const [coluna] = copia.splice(de, 1);
        copia.splice(para, 0, coluna);
        colunas = copia;
        anuncio = `Coluna ${para + 1} de ${colunas.length}.`;
        if (!botao) {
            return;
        }
        await tick();
        // Na borda o botão usado fica desabilitado: o foco vai para o outro.
        const preferido = document.getElementById(`gs-im-coluna-${para}-${botao}`) as HTMLButtonElement | null;
        const outro = document.getElementById(
            `gs-im-coluna-${para}-${botao === 'cima' ? 'baixo' : 'cima'}`) as HTMLButtonElement | null;
        (preferido && !preferido.disabled ? preferido : outro)?.focus();
    }

    /**
     * Move o campo dentro da própria coluna (arraste e Subir/Descer).
     */
    async function moverCampo(
        colunaIndice: number,
        de: number,
        para: number,
        botao?: 'cima' | 'baixo',
    ): Promise<void> {
        const campos = colunas[colunaIndice].campos;
        if (para < 0 || para >= campos.length || de === para) {
            return;
        }
        const copia = [...campos];
        const [campo] = copia.splice(de, 1);
        copia.splice(para, 0, campo);
        colunas[colunaIndice].campos = copia;
        anuncio = `${campo.rotulo.trim() || `Campo ${para + 1}`} na posição ${para + 1} de ${copia.length} da coluna ${colunaIndice + 1}.`;
        if (!botao) {
            return;
        }
        await tick();
        const base = `gs-im-campo-${colunaIndice}-${para}`;
        const preferido = document.getElementById(`${base}-${botao}`) as HTMLButtonElement | null;
        const outro = document.getElementById(`${base}-${botao === 'cima' ? 'baixo' : 'cima'}`) as HTMLButtonElement | null;
        (preferido && !preferido.disabled ? preferido : outro)?.focus();
    }

    /** O campo está sendo arrastado (para a classe de origem). */
    function campoArrastando(coluna: number, campo: number): boolean {
        return arrastandoCampo !== null
            && arrastandoCampo.coluna === coluna && arrastandoCampo.campo === campo;
    }

    /** O campo é o alvo do arraste atual (mesma coluna). */
    function campoAlvo(coluna: number, campo: number): boolean {
        return alvoCampo !== null && alvoCampo.coluna === coluna && alvoCampo.campo === campo
            && !campoArrastando(coluna, campo);
    }

    function iniciarArrasteColuna(evento: DragEvent, indice: number): void {
        evento.stopPropagation();
        arrastandoColuna = indice;
        evento.dataTransfer?.setData('text/plain', `coluna:${indice}`);
        if (evento.dataTransfer) {
            evento.dataTransfer.effectAllowed = 'move';
        }
    }

    function sobreColuna(evento: DragEvent, indice: number): void {
        if (arrastandoColuna === null) {
            return;
        }
        evento.preventDefault();
        evento.stopPropagation();
        alvoColuna = indice;
    }

    function soltarColuna(evento: DragEvent, indice: number): void {
        if (arrastandoColuna === null) {
            return;
        }
        evento.preventDefault();
        evento.stopPropagation();
        // Soltar sobre uma coluna de outra linha leva a coluna para aquela linha.
        if (colunas[arrastandoColuna] && colunas[indice]) {
            colunas[arrastandoColuna].linha = colunas[indice].linha;
        }
        void moverColuna(arrastandoColuna, indice);
        encerrarArraste();
    }

    function iniciarArrasteCampo(evento: DragEvent, coluna: number, campo: number): void {
        // O campo fica dentro da coluna arrastável: sem parar a propagação, mover o
        // campo moveria a coluna inteira.
        evento.stopPropagation();
        arrastandoCampo = { coluna, campo };
        evento.dataTransfer?.setData('text/plain', `campo:${coluna}:${campo}`);
        if (evento.dataTransfer) {
            evento.dataTransfer.effectAllowed = 'move';
        }
    }

    function sobreCampo(evento: DragEvent, coluna: number, campo: number): void {
        // A ordem só muda dentro da mesma coluna.
        if (!arrastandoCampo || arrastandoCampo.coluna !== coluna) {
            return;
        }
        evento.preventDefault();
        evento.stopPropagation();
        alvoCampo = { coluna, campo };
    }

    function soltarCampo(evento: DragEvent, coluna: number, campo: number): void {
        if (!arrastandoCampo || arrastandoCampo.coluna !== coluna) {
            return;
        }
        evento.preventDefault();
        evento.stopPropagation();
        void moverCampo(coluna, arrastandoCampo.campo, campo);
        encerrarArraste();
    }

    function encerrarArraste(): void {
        arrastandoColuna = null;
        alvoColuna = null;
        arrastandoCampo = null;
        alvoCampo = null;
    }

    /** Valida código, modalidade de fluxo, colunas e campos antes da confirmação. */
    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        erro = '';
        // O Título fica no formulário e vazio é aceito: o serviço gera o próximo (§6).
        if (!tipoid) {
            erro = 'Escolha a modalidade de fluxo.';
            return;
        }
        if (perfis.length === 0) {
            erro = 'Marque ao menos um perfil em “Perfis que podem selecionar a modalidade”.';
            return;
        }
        if (ehEnquete) {
            // As perguntas ficam no modal, fora do <form>: a validação nativa não as alcança.
            erro = validarPerguntas(perguntas, totalPaginas);
            if (erro) {
                return;
            }
            confirmar = true;
            return;
        }
        if (colunas.some((coluna) => coluna.titulo.trim() === '')) {
            erro = 'Preencha o título de todas as colunas ou remova a coluna em branco.';
            return;
        }
        if (colunas.some((coluna) => coluna.campos.some((campo) => campo.rotulo.trim() === ''))) {
            erro = 'Preencha o rótulo de todos os campos ou remova o campo em branco.';
            return;
        }
        if (faltaLegenda) {
            erro = 'O campo do tipo “Legenda” precisa de ao menos uma legenda de uma modalidade de legenda do formulário.';
            return;
        }
        confirmar = true;
    }

    /** Limpa os campos, mantendo a modalidade de fluxo escolhida. */
    async function limpar(): Promise<void> {
        colunas = [{ titulo: '', linha: 1, campos: [{ rotulo: '', tipo: 'texto', responsavel: 'encaminhador' as ResponsavelCampo, categoriaid: 0, multipla: false }] }];
        perfis = [];
        pessoal = false;
        perguntas = [];
        pesoInstrumento = '1';
        totalPaginas = 0;
        informemodalidadeid = 0;
        arquivado = false;
        erro = '';
        if (tipos.length === 0) {
            tipoid = '';
        }
        const c = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey,
            'informe_proximo_codigo', { campo: 'modalidadetexto' });
        codigo = c.ok ? c.codigo : '';
    }

    /** Grava a modalidade; a API revalida a modalidade de fluxo, as colunas e os campos. */
    async function salvar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const r = await operationApi(config.apiUrl, config.sesskey, 'informe_modalidade_texto_salvar', {
            id: registro?.id ?? 0,
            title: codigo.trim(),
            tipoid: tipoid === '' ? 0 : Number(tipoid),
            informemodalidadeid,
            arquivado,
            perfis,
            pessoal: podePessoal && pessoal,
            natureza,
            // A enquete grava as perguntas e o servidor deriva as colunas delas.
            ...(ehEnquete ? {
                // Só o que a pergunta grava: os nomes dos avaliados são da tela.
                perguntas: perguntas.map(({ avaliados: _nomes, ...p }) =>
                    ({ ...p, avaliadoids: p.tipo !== 'rotulo' ? (p.avaliadoids ?? []) : [] })),
                pesoinstrumento: pesoInstrumento.trim(),
            } : {}),
            colunas: ehEnquete ? [] : colunas.map((coluna) => ({
                titulo: coluna.titulo.trim(),
                linha: coluna.linha,
                campos: coluna.campos.map((campo) => ({
                    rotulo: campo.rotulo.trim(),
                    tipo: campo.tipo,
                    // Fora do "fora do fluxo" a marcação não vale: o servidor também zera.
                    responsavel: foraDoFluxo ? campo.responsavel : 'encaminhador',
                    // Categoria herdada pelo campo de legenda (0 = todas).
                    categoriaid: campo.tipo === 'legenda' ? campo.categoriaid : 0,
                    multipla: campo.tipo === 'legenda' && campo.multipla,
                })),
            })),
        });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        aoSalvo('Modalidade de formulário salva.');
        if (registro) {
            return;
        }
        // Na criação o componente continua montado: limpa os campos e busca o
        // próximo MINF para não tentar gravar o mesmo código de novo. A modalidade de fluxo
        // fica escolhida, porque é comum cadastrar várias modalidades para o mesmo fluxo.
        colunas = [{ titulo: '', linha: 1, campos: [{ rotulo: '', tipo: 'texto', responsavel: 'encaminhador' as ResponsavelCampo, categoriaid: 0, multipla: false }] }];
        perfis = [];
        pessoal = false;
        perguntas = [];
        pesoInstrumento = '1';
        totalPaginas = 0;
        arquivado = false;
        const c = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey,
            'informe_proximo_codigo', { campo: 'modalidadetexto' });
        codigo = c.ok ? c.codigo : '';
    }
</script>

{#snippet icone()}<FilePenOutline />{/snippet}

<div class="gs-acesso">
    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else}
        <!-- Padrão do formato de curso Moderno: casca CadastroModerno (gs-md-*). -->
        <CadastroModerno idTitulo="gs-im-titulo"
            titulo={registro ? `Editar modalidade de formulário: ${codigo}` : 'Nova modalidade de formulário'}
            raiz="Modalidade de formulário" {icone}
            selos={[
                { texto: registro ? 'Em edição' : 'Novo cadastro', tom: registro ? 'aviso' : 'info' },
                { texto: ehEnquete ? 'Enquete' : 'Formulário', tom: 'info' },
                tipoSelecionado ? { texto: tipoSelecionado.title, tom: 'info' } : { texto: 'Sem modalidade de fluxo', tom: 'aviso' },
                ...(foraDoFluxo ? [{ texto: 'Fora do fluxo', tom: 'aviso' as const }] : []),
                ...(podePessoal && pessoal ? [{ texto: 'Informações pessoais', tom: 'erro' as const }] : []),
                { texto: Number(informemodalidadeid) > 0 ? 'Com check-list' : 'Sem check-list', tom: 'neutro' },
                { texto: arquivado ? 'Arquivado' : 'Ativo', tom: arquivado ? 'neutro' : 'sucesso' },
            ]}
            preenchidos={camposPreenchidos} campos={3}
            seletor={ehEnquete ? perguntasDaEnquete : gradeDoFormulario}
            tituloSeletor={ehEnquete ? 'Páginas e perguntas da enquete' : 'Colunas e campos do formulário'}
            quadros={[
                { titulo: 'Fluxo herdado, check-list e perfis', conteudo: fluxoChecklistPerfis },
            ]}
            indicadores={ehEnquete ? [
                { rotulo: 'Páginas', texto: String(totalPaginas) },
                { rotulo: 'Perguntas', texto: String(contarPerguntas(perguntas)) },
            ] : [
                { rotulo: 'Linhas', texto: String(linhas.length) },
                { rotulo: 'Colunas', texto: String(colunas.length) },
                { rotulo: 'Campos', texto: String(totalCampos) },
            ]}
            {topo} {acoes} aoEnviar={pedirConfirmacao}>
            {#snippet dados()}
                <!-- Título no próprio formulário (exceção ao §6). -->
                <CampoTitulo id="gs-im-titulo-campo" bind:valor={codigo} prefixo="Modalidade_de_formulário_" ajuda={false} />
                <fieldset class="gs-im-natureza">
                    <legend class="sys-label">Tipo</legend>
                    <label class="gs-im-natureza-opcao">
                        <input type="radio" name="gs-im-natureza" value="formulario" bind:group={natureza} />
                        Formulário
                    </label>
                    <label class="gs-im-natureza-opcao">
                        <input type="radio" name="gs-im-natureza" value="enquete" bind:group={natureza} />
                        Enquete
                    </label>
                </fieldset>
                <label class="sys-label" for="gs-im-tipo">
                    Modalidade de fluxo <span class="sys-muted">(obrigatória)</span>
                </label>
                <select id="gs-im-tipo" class="sys-selecao" required aria-required="true"
                    bind:value={tipoid}>
                    <option value="" disabled>Selecione a modalidade…</option>
                    {#each tiposDisponiveis as tipo (tipo.id)}
                        <option value={Number(tipo.id)}>{tipo.title}</option>
                    {/each}
                </select>
                {#if ehEnquete && tipos.length > 0 && tiposDisponiveis.length === 0}
                    <p class="sys-muted">
                        Nenhuma modalidade de fluxo sem "Fora do fluxo" cadastrada: a enquete precisa de uma.
                    </p>
                {/if}
                {#if tipos.length === 0}
                    <p class="sys-muted">
                        Nenhuma modalidade de fluxo cadastrada. Cadastre uma em
                        <strong>Modalidade de fluxo, check-list e legenda</strong> para poder salvar a modalidade.
                    </p>
                {/if}
                <CampoArquivado id="gs-im-arquivado" bind:arquivado={arquivado} />
            {/snippet}
        </CadastroModerno>
    {/if}
</div>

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

{#snippet gradeDoFormulario()}
    <!-- Quantas legendas o tipo "Legenda (lista suspensa)" vai oferecer. -->
    {#if legendasInforme === 0}
        <Alerta tom="aviso" papel="status">
            Nenhuma legenda de modalidade de legenda do formulário está cadastrada:
            o tipo “Legenda (lista suspensa)” fica sem opções e a modalidade
            não pode ser salva com ele até haver uma legenda em uma modalidade de legenda
            que não seja <strong>Motivos de ausência</strong> ou
            <strong>Fatos observados</strong>.
        </Alerta>
    {/if}

    <!-- Grade da modalidade: as linhas ficam uma embaixo da outra e cada
         linha reúne as suas colunas lado a lado; cada coluna tem os campos. -->
    <div class="gs-im-linhas">
    {#each linhas as linha, linhaIndice (linha)}
    {@const daLinha = colunasDaLinha(linha)}
    <section class="gs-im-linha" aria-labelledby={`gs-im-linha-${linha}`}>
        <div class="gs-im-linha-topo">
            <h4 id={`gs-im-linha-${linha}`} class="gs-acesso-fluxo-titulo">Linha {linhaIndice + 1}</h4>
            {#if linhas.length > 1}
                <button type="button"
                    class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-xs"
                    onclick={() => void removerLinha(linha)}>
                    Remover linha<span class="sr-only"> {linhaIndice + 1}</span>
                </button>
            {/if}
        </div>
    <ol class="gs-im-colunas">
    {#each daLinha as { coluna, indice: colunaIndice }, posicao (colunaIndice)}
        <li class="gs-im-coluna-item"
            class:gs-ordenavel-arrastando={arrastandoColuna === colunaIndice}
            class:gs-ordenavel-alvo={alvoColuna === colunaIndice && arrastandoColuna !== colunaIndice}
            draggable="true"
            ondragstart={(evento) => iniciarArrasteColuna(evento, colunaIndice)}
            ondragover={(evento) => sobreColuna(evento, colunaIndice)}
            ondrop={(evento) => soltarColuna(evento, colunaIndice)}
            ondragend={(evento) => { evento.stopPropagation(); encerrarArraste(); }}>
        <fieldset class="gs-im-coluna">
            <legend>Coluna {posicao + 1}</legend>

            <!-- A alça arrasta a coluna; os botões são o caminho de teclado. -->
            <div class="gs-im-arraste">
                <span class="gs-ordenavel-alca" aria-hidden="true"><DotsVerticalOutline /></span>
                <span class="sys-muted">Arraste a coluna para ordenar</span>
                <div class="gs-ordenavel-mover">
                    <button type="button" id={`gs-im-coluna-${colunaIndice}-cima`}
                        class="sys-botao sys-botao-contorno sys-botao-xs"
                        aria-label={`Mover a coluna ${posicao + 1} da linha ${linhaIndice + 1} para a esquerda`}
                        disabled={posicao === 0}
                        onclick={() => void moverColuna(colunaIndice, daLinha[posicao - 1].indice, 'cima')}>
                        <ArrowLeftOutline />
                    </button>
                    <button type="button" id={`gs-im-coluna-${colunaIndice}-baixo`}
                        class="sys-botao sys-botao-contorno sys-botao-xs"
                        aria-label={`Mover a coluna ${posicao + 1} da linha ${linhaIndice + 1} para a direita`}
                        disabled={posicao === daLinha.length - 1}
                        onclick={() => void moverColuna(colunaIndice, daLinha[posicao + 1].indice, 'baixo')}>
                        <ArrowRightOutline />
                    </button>
                </div>
            </div>

            <label class="sys-label" for={`gs-im-coluna-${colunaIndice}`}>
                Título da coluna
            </label>
            <input id={`gs-im-coluna-${colunaIndice}`} class="sys-campo" type="text"
                required maxlength="80" bind:value={coluna.titulo} />

            <ul class="gs-ordenavel-lista">
                {#each coluna.campos as campo, campoIndice (campoIndice)}
                    <li class="gs-ordenavel-item"
                        class:gs-ordenavel-arrastando={campoArrastando(colunaIndice, campoIndice)}
                        class:gs-ordenavel-alvo={campoAlvo(colunaIndice, campoIndice)}
                        draggable="true"
                        ondragstart={(evento) => iniciarArrasteCampo(evento, colunaIndice, campoIndice)}
                        ondragover={(evento) => sobreCampo(evento, colunaIndice, campoIndice)}
                        ondrop={(evento) => soltarCampo(evento, colunaIndice, campoIndice)}
                        ondragend={(evento) => { evento.stopPropagation(); encerrarArraste(); }}>
                        <span class="gs-ordenavel-alca" aria-hidden="true"><DotsVerticalOutline /></span>
                        <span class="gs-ordenavel-posicao" aria-hidden="true">{campoIndice + 1}</span>
                        <div class="gs-ordenavel-campo">
                            <label class="sys-label" for={`gs-im-campo-${colunaIndice}-${campoIndice}`}>
                                {campo.tipo === 'rotulo' ? 'Texto de apoio' : 'Rótulo do campo'} {campoIndice + 1}
                            </label>
                            {#if campo.tipo === 'rotulo'}
                                <!-- Rótulo: só texto de apoio, sem resposta no formulário. -->
                                <textarea id={`gs-im-campo-${colunaIndice}-${campoIndice}`}
                                    class="sys-area-texto" rows="2" required maxlength="1000"
                                    bind:value={campo.rotulo}></textarea>
                            {:else}
                                <input id={`gs-im-campo-${colunaIndice}-${campoIndice}`}
                                    class="sys-campo" type="text" required maxlength="100"
                                    bind:value={campo.rotulo} />
                            {/if}
                        </div>
                        <div class="gs-ordenavel-campo-curto">
                            <label class="sys-label" for={`gs-im-tipo-${colunaIndice}-${campoIndice}`}>
                                Tipo
                            </label>
                            <select id={`gs-im-tipo-${colunaIndice}-${campoIndice}`}
                                class="sys-selecao" bind:value={campo.tipo}>
                                {#each TIPOS as opcao (opcao.valor)}
                                    <option value={opcao.valor}>{opcao.rotulo}</option>
                                {/each}
                            </select>
                        </div>
                        {#if campo.tipo === 'legenda'}
                            <div class="gs-ordenavel-campo-curto">
                                <label class="sys-label" for={`gs-im-cat-${colunaIndice}-${campoIndice}`}>
                                    Modalidade da legenda
                                </label>
                                <select id={`gs-im-cat-${colunaIndice}-${campoIndice}`}
                                    class="sys-selecao" bind:value={campo.categoriaid}>
                                    <option value={0}>Todas as modalidades de legenda do formulário</option>
                                    {#each categoriasInforme as categoria (categoria.id)}
                                        <option value={categoria.id}>{categoria.title}{categoria.restrita ? ' (informações pessoais)' : ''}</option>
                                    {/each}
                                </select>
                                <label class="gs-im-multipla">
                                    <input type="checkbox" bind:checked={campo.multipla} />
                                    <span>Permitir selecionar várias legendas</span>
                                </label>
                            </div>
                        {/if}
                        {#if foraDoFluxo && campo.tipo !== 'rotulo'}
                            <div class="gs-ordenavel-campo-curto">
                                <label class="sys-label" for={`gs-im-resp-${colunaIndice}-${campoIndice}`}>
                                    Quem preenche
                                </label>
                                <select id={`gs-im-resp-${colunaIndice}-${campoIndice}`}
                                    class="sys-selecao" bind:value={campo.responsavel}>
                                    <option value="encaminhador">Quem encaminha o formulário</option>
                                    <option value="acompanhante">Usuário fora do fluxo</option>
                                </select>
                            </div>
                        {/if}
                        <div class="gs-ordenavel-mover">
                            <button type="button" id={`gs-im-campo-${colunaIndice}-${campoIndice}-cima`}
                                class="sys-botao sys-botao-contorno sys-botao-xs"
                                aria-label={`Subir o campo ${campoIndice + 1}`}
                                disabled={campoIndice === 0}
                                onclick={() => void moverCampo(colunaIndice, campoIndice, campoIndice - 1, 'cima')}>
                                <ArrowUpOutline />
                            </button>
                            <button type="button" id={`gs-im-campo-${colunaIndice}-${campoIndice}-baixo`}
                                class="sys-botao sys-botao-contorno sys-botao-xs"
                                aria-label={`Descer o campo ${campoIndice + 1}`}
                                disabled={campoIndice === coluna.campos.length - 1}
                                onclick={() => void moverCampo(colunaIndice, campoIndice, campoIndice + 1, 'baixo')}>
                                <ArrowDownOutline />
                            </button>
                        </div>
                        <button type="button"
                            class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-sm"
                            disabled={coluna.campos.length <= 1}
                            onclick={() => removerCampo(colunaIndice, campoIndice)}>
                            Remover<span class="sr-only"> o campo {campoIndice + 1} da coluna {colunaIndice + 1}</span>
                        </button>
                    </li>
                {/each}
            </ul>

            <div class="gs-acesso-acoes">
                <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm"
                    onclick={() => adicionarCampo(colunaIndice)}>
                    Acrescentar campo
                </button>
                <button type="button"
                    class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-sm"
                    disabled={colunas.length <= 1}
                    onclick={() => removerColuna(colunaIndice)}>
                    Remover<span class="sr-only"> a coluna {posicao + 1} da linha {linhaIndice + 1}</span>
                </button>
            </div>
        </fieldset>
        </li>
    {/each}
    </ol>
        <div class="gs-acesso-acoes">
            <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm"
                onclick={() => void adicionarColuna(linha)}>
                Acrescentar coluna<span class="sr-only"> na linha {linhaIndice + 1}</span>
            </button>
        </div>
    </section>
    {/each}
    </div>
    <p class="sr-only" role="status" aria-live="polite">{anuncio}</p>

    <div class="gs-acesso-acoes">
        <button type="button" id="gs-im-adicionar-linha" class="sys-botao sys-botao-contorno sys-botao-sm"
            onclick={() => void adicionarLinha()}>
            Acrescentar linha
        </button>
    </div>
{/snippet}

{#snippet perguntasDaEnquete()}
    <!-- Construtor das páginas e perguntas. O "Relacionar com" das perguntas saiu
         daqui: é escolhido no envio, no modal "Nova enquete" (RelacionarPerguntas). -->
    <PerguntasModalidade bind:perguntas bind:totalPaginas idBase="gs-im-enq" {erro} />
    <!-- Peso desta modalidade como instrumento de avaliação: na consolidação das notas
         (Perfil cognitivo), as médias de cada instrumento entram com este peso. -->
    <label class="sys-label" for="gs-im-peso-instrumento">Peso do instrumento</label>
    <input id="gs-im-peso-instrumento" class="sys-campo gs-im-peso" type="text" inputmode="decimal"
        bind:value={pesoInstrumento} aria-describedby="gs-im-peso-ajuda" />
    <p id="gs-im-peso-ajuda" class="sys-muted">
        Quanto as respostas desta modalidade pesam contra as de outras ao consolidar a nota de cada característica
        social, função cognitiva ou legenda relacionada às perguntas (ex.: autoavaliação 1, avaliação docente 2).
    </p>
{/snippet}
{#snippet fluxoChecklistPerfis()}
    {#if tipoSelecionado && tipoSelecionado.tarefas.length}
        <FluxoTipo tarefas={tipoSelecionado.tarefas}
            rotulo={`Fluxo da modalidade de fluxo “${tipoSelecionado.title}”`} />
    {/if}
    <!-- O formulário que escolhe esta modalidade copia os itens da check-list no
         encaminhamento e não escolhe outra (§11). -->
    <SeletorChecklist {config} bind:modalidadeId={informemodalidadeid} sufixoId="im" ajuda={false}
        aoErro={(mensagem) => (erro = mensagem)} />
    <PerfisModalidade idBase="gs-im-perfil" bind:perfis />
    {#if podePessoal}
        <div class="gs-im-pessoal">
            <label class="gs-im-pessoal-opcao">
                <input type="checkbox" bind:checked={pessoal} aria-describedby="gs-im-pessoal-ajuda" />
                <span>Informações pessoais</span>
            </label>
            <p id="gs-im-pessoal-ajuda" class="sys-muted">
                Os formulários desta modalidade e as informações deles (campos, anexos, check-list, informações
                acrescentadas e pareceres) ficam disponíveis <strong>somente</strong> para a pessoa que acompanha
                o fluxo e para os profissionais dos perfis marcados acima. Os demais — inclusive o Gestor — veem
                apenas que o formulário existe e em que etapa está.
            </p>
            {#if pessoal && perfisProfissionais.length === 0}
                <Alerta tom="aviso" papel="status">
                    Marque em “Perfis que podem selecionar a modalidade” os perfis dos profissionais que leem o formulário
                    (o Gestor não conta). Os responsáveis da modalidade de fluxo precisam ter um deles.
                </Alerta>
            {/if}
        </div>
    {/if}
    {#if temCampoRestrito && !(podePessoal && pessoal)}
        <Alerta tom="aviso" papel="status">
            Um campo usa a modalidade de legenda <strong>Acontecimentos pessoais</strong> ou
            <strong>Acontecimentos profissionais</strong>: marque <strong>Informações pessoais</strong>
            {#if !podePessoal}(a opção exige uma modalidade de fluxo “Fora do fluxo” e o tipo Formulário){/if}.
            A gravação recusa a modalidade sem essa opção.
        </Alerta>
    {/if}
{/snippet}

{#snippet acoes()}
    {#if registro && aoCancelar}
        <button type="button" class="sys-botao sys-botao-contorno" onclick={aoCancelar}>Cancelar</button>
    {:else}
        <button type="button" class="sys-botao sys-botao-contorno" onclick={limpar}>Limpar</button>
    {/if}
    <button type="submit" class="sys-botao sys-botao-primario"
        disabled={salvando || !tipoid || (!ehEnquete && faltaLegenda) || (ehEnquete && perguntas.length === 0)} aria-busy={salvando}>
        Salvar
    </button>
{/snippet}

<DialogoConfirmacao
    aberto={confirmar}
    titulo="Salvar modalidade de formulário"
    mensagem={ehEnquete
        ? `Salvar a modalidade "${codigo.trim() || 'Modalidade_de_formulário_ (próximo número)'}" do tipo Enquete com ${totalPaginas} página(s) e ${contarPerguntas(perguntas)} pergunta(s)? A ação será registrada no histórico de auditoria.`
        : `Salvar a modalidade "${codigo.trim() || 'Modalidade_de_formulário_ (próximo número)'}" com ${colunas.length} coluna(s) e ${totalCampos} campo(s)? A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={salvar}
    aoCancelar={() => (confirmar = false)}
/>

<style>
    .gs-im-peso {
        max-width: 8rem;
    }
    .gs-im-multipla {
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
        font-size: 0.85rem;
        cursor: pointer;
    }
    .gs-im-pessoal {
        display: grid;
        gap: 0.35rem;
        padding: 0.6rem 0.75rem;
        border: 1px solid var(--color-base-300);
        border-left: 3px solid var(--color-error);
        background: var(--sys-superficie);
    }
    .gs-im-pessoal-opcao {
        display: inline-flex;
        align-items: center;
        gap: 0.45rem;
        font-weight: 600;
        cursor: pointer;
    }
    .gs-im-pessoal p {
        margin: 0;
        font-size: 0.85rem;
    }
    .gs-im-natureza {
        display: flex;
        flex-wrap: wrap;
        gap: 0.4rem 1rem;
        margin: 0;
        padding: 0;
        border: 0;
    }
    .gs-im-natureza legend {
        width: 100%;
        padding: 0;
    }
    .gs-im-natureza-opcao {
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
    }
    /* As linhas de campo usam o desenho compartilhado `.gs-ordenavel-*`
       (gestao/app.css); aqui fica só a grade de linhas e colunas. */
    .gs-im-coluna {
        /* O <fieldset> tem `min-inline-size: min-content` do navegador: sem zerar,
           a coluna alarga além do card dela e invade a coluna vizinha. */
        min-width: 0;
        display: grid;
        gap: 0.5rem;
        border: 1px solid var(--color-base-200);
        border-radius: var(--sys-raio);
        padding: 0.65rem;
        cursor: grab;
    }
    .gs-im-coluna legend {
        padding: 0 0.35rem;
        font-weight: 600;
        color: var(--sys-texto);
    }
    .gs-im-arraste {
        display: flex;
        align-items: center;
        gap: 0.4rem;
    }
    .gs-im-arraste :global(.gs-ordenavel-mover) {
        margin-left: auto;
    }
    /* As colunas ficam lado a lado, como no formulário do informe: a fileira
       cresce para a direita e rola na horizontal quando não cabe. Sem
       `grid-template-columns`/`grid-auto-flow` a grade empilhava cada coluna
       numa linha nova. No celular volta a empilhar. */
    .gs-im-colunas {
        list-style: none;
        margin: 0;
        padding: 0 0 0.35rem;
        display: grid;
        grid-auto-flow: column;
        grid-auto-columns: minmax(22rem, 1fr);
        gap: 0.75rem;
        align-items: start;
        overflow-x: auto;
    }
    .gs-im-coluna-item {
        border: 1px solid transparent;
        min-width: 0;
    }
    .gs-im-linhas {
        display: grid;
        gap: 0.9rem;
    }
    /* Cada linha é um quadro próprio, com as colunas dela lado a lado. */
    .gs-im-linha {
        display: grid;
        gap: 0.5rem;
        min-width: 0;
        padding: 0.6rem;
        border: 1px dashed var(--color-base-300);
        border-radius: var(--sys-raio);
    }
    .gs-im-linha-topo {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.5rem;
    }
    .gs-im-linha-topo h4 {
        margin: 0;
    }
    @media (max-width: 600px) {
        .gs-im-colunas {
            grid-auto-flow: row;
            grid-auto-columns: auto;
            overflow-x: visible;
        }
    }
    @media (prefers-reduced-motion: no-preference) {
        .gs-im-coluna {
            transition: box-shadow 0.12s ease, opacity 0.12s ease;
        }
    }
</style>
